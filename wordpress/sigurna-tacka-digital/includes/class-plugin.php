<?php
/**
 * Plugin bootstrap: wires up the page template and asset loading.
 *
 * @package SigurnaTackaDigital
 */

namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Disallow direct access.
}

/**
 * Single entry point that registers all plugin functionality.
 */
final class Plugin {

	/**
	 * Shared instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get (and lazily create) the shared instance.
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register hooks. Private: use {@see self::instance()}.
	 */
	private function __construct() {
		Page_Template::init();
		Assets::init();
		Modules::init();
		Modules_API::init();
		QR_Visits::init();
	}
}
