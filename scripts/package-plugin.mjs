#!/usr/bin/env node
/**
 * Builds and packages the Sigurna tačka Digital WordPress plugin.
 *
 * Steps (stops immediately if any step fails):
 *   1. Run the frontend checks (lint, typecheck).
 *   2. Run the dedicated production plugin build (vite.wp.config.ts),
 *      which writes into wordpress/sigurna-tacka-digital/dist.
 *   3. Validate that every manifest asset reference points to a real file.
 *   4. Zip wordpress/sigurna-tacka-digital/ into release/sigurna-tacka-digital.zip,
 *      with a single "sigurna-tacka-digital" folder at the archive root.
 *
 * Usage: npm run package:plugin
 */

import { ZipArchive } from 'archiver';
import { spawnSync } from 'node:child_process';
import { createWriteStream, existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';

const rootDir = join(import.meta.dirname, '..');
const pluginDir = join(rootDir, 'wordpress', 'sigurna-tacka-digital');
const distDir = join(pluginDir, 'dist');
const manifestPath = join(distDir, '.vite', 'manifest.json');
const releaseDir = join(rootDir, 'release');
const zipPath = join(releaseDir, 'sigurna-tacka-digital.zip');

// Files that must never ship even though they could appear locally
// (e.g. OS-generated clutter). The plugin folder itself intentionally
// contains no node_modules, source-only files, .git, secrets, or dev config.
const EXCLUDED_BASENAMES = new Set(['.DS_Store', 'Thumbs.db']);

/**
 * Run a Node-executed tool synchronously via the current Node binary
 * (avoids relying on shell-specific .cmd/.ps1 wrappers), and exit
 * immediately on failure.
 */
function run(label, relativeScriptPath, args = []) {
  console.log(`\n> ${label}`);
  const result = spawnSync(process.execPath, [join(rootDir, relativeScriptPath), ...args], {
    cwd: rootDir,
    stdio: 'inherit',
  });

  if (result.error) {
    console.error(`\nFailed to run ${label}: ${result.error.message}`);
    process.exit(1);
  }

  if (result.status !== 0) {
    console.error(`\n${label} failed (exit code ${result.status}). Stopping.`);
    process.exit(result.status ?? 1);
  }
}

function validateManifest() {
  if (!existsSync(manifestPath)) {
    console.error(`\nBuild manifest not found at ${manifestPath}. Stopping.`);
    process.exit(1);
  }

  /** @type {Record<string, { file?: string; css?: string[]; assets?: string[] }>} */
  let manifest;
  try {
    manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
  } catch (error) {
    console.error(`\nBuild manifest is not valid JSON: ${error.message}. Stopping.`);
    process.exit(1);
  }

  if (!manifest['src/main.tsx']) {
    console.error('\nBuild manifest is missing the expected "src/main.tsx" entry. Stopping.');
    process.exit(1);
  }

  const missing = [];
  for (const [key, chunk] of Object.entries(manifest)) {
    const referenced = [chunk.file, ...(chunk.css ?? []), ...(chunk.assets ?? [])].filter(Boolean);
    for (const relativeFile of referenced) {
      if (!existsSync(join(distDir, relativeFile))) {
        missing.push(`${key} -> ${relativeFile}`);
      }
    }
  }

  if (missing.length > 0) {
    console.error('\nBuild manifest references files that are missing from dist/:');
    for (const entry of missing) {
      console.error(`  - ${entry}`);
    }
    process.exit(1);
  }

  console.log(
    `\nManifest validated: ${Object.keys(manifest).length} entr${Object.keys(manifest).length === 1 ? 'y' : 'ies'}, all referenced files present.`,
  );
}

async function createZip() {
  mkdirSync(releaseDir, { recursive: true });
  if (existsSync(zipPath)) {
    rmSync(zipPath);
  }

  await new Promise((resolvePromise, rejectPromise) => {
    const output = createWriteStream(zipPath);
    const archive = new ZipArchive({ zlib: { level: 9 } });

    output.on('close', () => resolvePromise());
    archive.on('warning', (error) => {
      if (error.code !== 'ENOENT') {
        rejectPromise(error);
      }
    });
    archive.on('error', (error) => rejectPromise(error));

    archive.pipe(output);
    archive.directory(pluginDir, 'sigurna-tacka-digital', (entry) => {
      const basename = entry.name.split('/').pop();
      return EXCLUDED_BASENAMES.has(basename) ? false : entry;
    });
    archive.finalize();
  });

  console.log(`\nPackaged plugin to ${zipPath}`);
}

run('Lint (oxlint)', join('node_modules', 'oxlint', 'bin', 'oxlint'));
run('Typecheck (tsc -b)', join('node_modules', 'typescript', 'bin', 'tsc'), ['-b']);
run('Build plugin bundle (vite.wp.config.ts)', join('node_modules', 'vite', 'bin', 'vite.js'), [
  'build',
  '--config',
  'vite.wp.config.ts',
]);

validateManifest();
await createZip();
