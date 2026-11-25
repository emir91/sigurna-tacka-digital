<?php
/**
 * Enqueues the built application script/styles, scoped to the app page only.
 *
 * @package SigurnaTackaDigital
 */

namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Disallow direct access.
}

/**
 * Frontend asset loading for the app page template.
 */
final class Assets {

	/**
	 * Script/style handle prefix used for all enqueued app assets.
	 */
	const HANDLE = 'sigurna-tacka-digital-app';

	/**
	 * Body class added only on the app page, so theme/plugin CSS can be
	 * scoped against it if a conflict needs to be addressed later.
	 */
	const BODY_CLASS = 'sigurna-tacka-digital-app';

	/**
	 * Register hooks. Both hooks are no-ops on every page except the one
	 * assigned the plugin's page template, and neither runs in wp-admin.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'body_class', array( __CLASS__, 'add_body_class' ) );
	}

	/**
	 * Add a scoping body class on the app page only.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public static function add_body_class( $classes ) {
		if ( Page_Template::is_app_page() ) {
			$classes[] = self::BODY_CLASS;
		}

		return $classes;
	}

	/**
	 * Enqueue the built entry script (as an ES module) and its CSS, only on
	 * the page using the plugin's page template, and only when the manifest
	 * resolves to real, existing files.
	 */
	public static function enqueue() {
		if ( ! Page_Template::is_app_page() ) {
			return;
		}

		$assets = Manifest::get_entry_assets();

		if ( null === $assets ) {
			// Missing/invalid build: templates/app.php renders the visitor
			// and admin fallback messaging instead of a broken page.
			return;
		}

		wp_enqueue_script( self::HANDLE, $assets['script'], array(), null, true );
		add_filter( 'script_loader_tag', array( __CLASS__, 'make_module_script' ), 10, 2 );

		foreach ( $assets['styles'] as $index => $style_url ) {
			wp_enqueue_style( self::HANDLE . '-style-' . $index, $style_url, array(), null );
		}
	}

	/**
	 * Rewrite only this plugin's script tag to `type="module"`.
	 *
	 * Scoped strictly to self::HANDLE so other plugins' and the theme's
	 * script tags are never touched.
	 *
	 * @param string $tag    Existing <script> tag markup.
	 * @param string $handle Script handle being printed.
	 */
	public static function make_module_script( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}

		if ( false !== strpos( $tag, 'type=' ) ) {
			return (string) preg_replace( '/type=([\'"])[^\'"]*\1/', 'type="module"', $tag, 1 );
		}

		return str_replace( ' src=', ' type="module" src=', $tag );
	}
}
