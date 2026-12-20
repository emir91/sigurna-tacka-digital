<?php
/**
 * Plugin Name:       Sigurna tačka Digital
 * Description:       Adds a selectable "Sigurna tačka Digital" page template that renders the Sigurna tačka Digital React application. Create a Page and assign this template to publish the app; activation alone does not create or publish any page.
 * Version:           0.6.0
 * Requires at least: 6.7
 * Requires PHP:      8.0
 * Author:            Sigurna tačka Digital
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sigurna-tacka-digital
 *
 * @package SigurnaTackaDigital
 */

namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Disallow direct access.
}

define( 'SIGURNA_TACKA_DIGITAL_VERSION', '0.6.0' );
define( 'SIGURNA_TACKA_DIGITAL_FILE', __FILE__ );
define( 'SIGURNA_TACKA_DIGITAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'SIGURNA_TACKA_DIGITAL_URL', plugin_dir_url( __FILE__ ) );

require_once SIGURNA_TACKA_DIGITAL_DIR . 'includes/class-manifest.php';
require_once SIGURNA_TACKA_DIGITAL_DIR . 'includes/class-page-template.php';
require_once SIGURNA_TACKA_DIGITAL_DIR . 'includes/class-assets.php';
require_once SIGURNA_TACKA_DIGITAL_DIR . 'includes/class-modules.php';
require_once SIGURNA_TACKA_DIGITAL_DIR . 'includes/class-modules-api.php';
require_once SIGURNA_TACKA_DIGITAL_DIR . 'includes/class-qr-visits.php';
require_once SIGURNA_TACKA_DIGITAL_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( Modules::class, 'migrate_capabilities' ) );
register_activation_hook( __FILE__, array( QR_Visits::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( QR_Visits::class, 'deactivate' ) );
Plugin::instance();
