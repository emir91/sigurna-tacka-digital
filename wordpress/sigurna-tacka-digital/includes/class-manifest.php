<?php
/**
 * Reads the Vite production manifest and resolves plugin asset URLs.
 *
 * @package SigurnaTackaDigital
 */

namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Disallow direct access.
}

/**
 * Loads and validates `dist/.vite/manifest.json` and turns manifest entries
 * into absolute, plugin-relative asset URLs.
 */
final class Manifest {

	/**
	 * Manifest key of the application entry point, as emitted by the
	 * dedicated `vite.wp.config.ts` build (input: `src/main.tsx`).
	 */
	const ENTRY = 'src/main.tsx';

	/**
	 * Decoded manifest contents, or null if unavailable/invalid.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static $data = null;

	/**
	 * Whether {@see self::load()} has already run for this request.
	 *
	 * @var bool
	 */
	private static $loaded = false;

	/**
	 * Absolute filesystem path to the plugin's dist directory.
	 */
	public static function dist_path() {
		return SIGURNA_TACKA_DIGITAL_DIR . 'dist/';
	}

	/**
	 * Absolute filesystem path to the manifest file.
	 */
	public static function manifest_path() {
		return self::dist_path() . '.vite/manifest.json';
	}

	/**
	 * Whether a usable manifest with the expected entry was found.
	 */
	public static function is_available() {
		return null !== self::get_entry_assets();
	}

	/**
	 * Resolve the entry script and its associated stylesheet URLs.
	 *
	 * Returns null when the manifest, the entry, or the entry's built file
	 * are missing or malformed, so callers can fail gracefully instead of
	 * enqueuing a broken asset.
	 *
	 * @return array{script: string, styles: string[]}|null
	 */
	public static function get_entry_assets() {
		$manifest = self::load();

		if ( null === $manifest || ! isset( $manifest[ self::ENTRY ] ) ) {
			return null;
		}

		$entry_chunk = $manifest[ self::ENTRY ];

		if ( ! is_array( $entry_chunk ) || empty( $entry_chunk['file'] ) || ! is_string( $entry_chunk['file'] ) ) {
			return null;
		}

		$script_file = $entry_chunk['file'];

		if ( ! self::file_exists_in_dist( $script_file ) ) {
			return null;
		}

		$css_files = array();
		self::collect_css( $manifest, self::ENTRY, $css_files, array() );

		$styles = array();

		foreach ( $css_files as $css_file ) {
			if ( is_string( $css_file ) && self::file_exists_in_dist( $css_file ) ) {
				$styles[] = self::asset_url( $css_file );
			}
		}

		return array(
			'script' => self::asset_url( $script_file ),
			'styles' => array_values( array_unique( $styles ) ),
		);
	}

	/**
	 * Load and decode the manifest file once per request.
	 *
	 * @return array<string, array<string, mixed>>|null
	 */
	private static function load() {
		if ( self::$loaded ) {
			return self::$data;
		}

		self::$loaded = true;
		self::$data   = null;

		$path = self::manifest_path();

		if ( ! is_readable( $path ) ) {
			return null;
		}

		$contents = file_get_contents( $path );

		if ( false === $contents ) {
			return null;
		}

		$decoded = json_decode( $contents, true );

		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			return null;
		}

		self::$data = $decoded;

		return self::$data;
	}

	/**
	 * Recursively collect CSS file references for a manifest chunk and its
	 * statically imported chunks, de-duplicating via the $visited map.
	 *
	 * @param array<string, array<string, mixed>> $manifest Decoded manifest.
	 * @param string                               $key      Manifest key to inspect.
	 * @param string[]                             $css_files Accumulator (by reference).
	 * @param array<string, bool>                  $visited  Keys already visited on this path.
	 */
	private static function collect_css( array $manifest, $key, array &$css_files, array $visited ) {
		if ( isset( $visited[ $key ] ) || ! isset( $manifest[ $key ] ) || ! is_array( $manifest[ $key ] ) ) {
			return;
		}

		$visited[ $key ] = true;
		$chunk            = $manifest[ $key ];

		if ( ! empty( $chunk['css'] ) && is_array( $chunk['css'] ) ) {
			foreach ( $chunk['css'] as $css_file ) {
				if ( is_string( $css_file ) ) {
					$css_files[] = $css_file;
				}
			}
		}

		if ( ! empty( $chunk['imports'] ) && is_array( $chunk['imports'] ) ) {
			foreach ( $chunk['imports'] as $imported_key ) {
				if ( is_string( $imported_key ) ) {
					self::collect_css( $manifest, $imported_key, $css_files, $visited );
				}
			}
		}
	}

	/**
	 * Whether a manifest-referenced file actually exists in dist/.
	 *
	 * @param string $relative_path Path relative to the dist directory.
	 */
	private static function file_exists_in_dist( $relative_path ) {
		$relative_path = ltrim( $relative_path, '/' );

		return is_readable( self::dist_path() . $relative_path );
	}

	/**
	 * Build an absolute URL for a file relative to the plugin's dist
	 * directory, using WordPress URL helpers so it resolves correctly
	 * regardless of where the plugin is installed.
	 *
	 * @param string $relative_path Path relative to the dist directory.
	 */
	public static function asset_url( $relative_path ) {
		$relative_path = ltrim( $relative_path, '/' );

		return plugins_url( 'dist/' . $relative_path, SIGURNA_TACKA_DIGITAL_FILE );
	}
}
