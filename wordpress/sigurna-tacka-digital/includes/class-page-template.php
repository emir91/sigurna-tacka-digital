<?php
/**
 * Registers the "Sigurna tačka Digital" page template and loads it instead
 * of the active theme's template on pages that are explicitly assigned it.
 *
 * Two registration paths are used so the template is selectable regardless
 * of theme type:
 *   - `register_block_template()` (WP 6.7+) makes it appear in the block
 *     editor's "Change template" / "Create new template" dialog, used by
 *     block themes (e.g. the themes bundled with WordPress Playground).
 *   - `theme_page_templates` keeps it available in the classic Page
 *     Attributes "Template" dropdown used by classic themes.
 *
 * Both paths ultimately store the same bare slug (self::TEMPLATE_SLUG) in
 * the page's `_wp_page_template` meta, which `is_app_page()` checks before
 * `template_include` swaps in the standalone app shell. The actual
 * front-end rendering always goes through `template_include` (see
 * `maybe_override_template()`), regardless of which registration path
 * WordPress used to resolve the template, so the React app shell and its
 * rendering are unaffected by which theme type is active.
 *
 * @package SigurnaTackaDigital
 */

namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Disallow direct access.
}

/**
 * Plugin-provided page template integration.
 */
final class Page_Template {

	/**
	 * Namespace prefix required by `register_block_template()`, in the
	 * form `plugin_uri//template_name`.
	 */
	const TEMPLATE_NAMESPACE = 'sigurna-tacka-digital';

	/**
	 * Bare template identifier. Used as-is for the classic
	 * `theme_page_templates` key and as the slug half of the block
	 * template name, so both paths write/compare the exact same value
	 * in `_wp_page_template` post meta.
	 */
	const TEMPLATE_SLUG = 'app';

	/**
	 * Human-readable template name, as requested: "Sigurna tačka Digital".
	 */
	const TEMPLATE_LABEL = 'Sigurna tačka Digital';

	/**
	 * Register the WordPress hooks for this feature.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block_template_entry' ) );
		add_filter( 'theme_page_templates', array( __CLASS__, 'register_template' ) );
		add_filter( 'template_include', array( __CLASS__, 'maybe_override_template' ) );
	}

	/**
	 * Full block template name expected by `register_block_template()` /
	 * `unregister_block_template()`.
	 */
	public static function block_template_name() {
		return self::TEMPLATE_NAMESPACE . '//' . self::TEMPLATE_SLUG;
	}

	/**
	 * Register the block-theme-visible template entry so it appears in the
	 * editor's "Change template" / "Create new template" dialog without the
	 * administrator having to create anything manually.
	 *
	 * Guarded by `function_exists()` so sites on WordPress older than 6.7
	 * (where this API does not exist) simply fall back to the classic
	 * `theme_page_templates` registration below instead of a fatal error.
	 */
	public static function register_block_template_entry() {
		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}

		register_block_template(
			self::block_template_name(),
			array(
				'title'       => self::TEMPLATE_LABEL,
				'description' => __(
					'Renders the Sigurna tačka Digital React application. This template has no editable block content; assigning it to a Page renders the app instead.',
					'sigurna-tacka-digital'
				),
				'post_types'  => array( 'page' ),
				'content'     => '<!-- wp:paragraph --><p>' . esc_html__(
					'Sigurna tačka Digital is rendered on the front end. This editor preview is not used.',
					'sigurna-tacka-digital'
				) . '</p><!-- /wp:paragraph -->',
			)
		);
	}

	/**
	 * Add the plugin template to the classic Page Attributes template list.
	 *
	 * @param string[] $templates Existing page templates, keyed by identifier.
	 * @return string[]
	 */
	public static function register_template( $templates ) {
		$templates[ self::TEMPLATE_SLUG ] = self::TEMPLATE_LABEL;

		return $templates;
	}

	/**
	 * Swap in the plugin's standalone template on pages that use it.
	 *
	 * Only affects singular Pages with this exact template assigned; every
	 * other request (including all of wp-admin) falls through unchanged.
	 *
	 * @param string $template Absolute path to the template WordPress resolved.
	 * @return string
	 */
	public static function maybe_override_template( $template ) {
		if ( ! self::is_app_page() ) {
			return $template;
		}

		$plugin_template = SIGURNA_TACKA_DIGITAL_DIR . 'templates/app.php';

		if ( is_readable( $plugin_template ) ) {
			return $plugin_template;
		}

		return $template;
	}

	/**
	 * Whether the currently queried object is a Page with this template
	 * assigned. Safe to call from frontend hooks such as
	 * `wp_enqueue_scripts`, which run after the main query is resolved.
	 */
	public static function is_app_page() {
		if ( is_admin() || ! is_singular( 'page' ) ) {
			return false;
		}

		$post = get_queried_object();

		if ( ! ( $post instanceof \WP_Post ) ) {
			return false;
		}

		return self::TEMPLATE_SLUG === get_page_template_slug( $post );
	}
}
