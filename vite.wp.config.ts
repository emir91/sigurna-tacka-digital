import react from '@vitejs/plugin-react';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';

const rootDir = import.meta.dirname;

// Dedicated production build for the WordPress plugin bundle.
// This does not change the default dev/preview config in vite.config.ts.
//
// `base: ''` makes Vite resolve emitted asset URLs (images, fonts, and any
// future code-split chunks) relative to the built JS/CSS files themselves
// (via `import.meta.url`) instead of a fixed absolute path. That keeps the
// output portable so it works regardless of which URL WordPress ends up
// serving the plugin's dist/ directory from.
export default defineConfig({
  plugins: [react()],
  base: '',
  // The public/ directory (favicon.svg, icons.svg) is only used by the
  // standalone index.html for local dev/preview; nothing in the app
  // references those files at runtime, so they're excluded here to keep
  // the plugin's dist/ limited to the manifest-tracked build output.
  publicDir: false,
  build: {
    outDir: 'wordpress/sigurna-tacka-digital/dist',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: resolve(rootDir, 'src/main.tsx'),
    },
  },
});
