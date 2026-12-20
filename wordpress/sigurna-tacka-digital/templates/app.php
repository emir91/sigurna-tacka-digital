<?php
/**
 * Standalone HTML shell for the Sigurna tačka Digital application.
 *
 * Loaded via `template_include` only for Pages that have the plugin's
 * "Sigurna tačka Digital" page template assigned (see class-page-template.php).
 * Intentionally does not call get_header()/get_footer() or render the active
 * theme's title, sidebar, or content wrapper — the React app owns the whole
 * page. Standard wp_head()/wp_body_open()/wp_footer() hooks are still fired
 * so other plugins (analytics, security, etc.) keep working normally.
 *
 * @package SigurnaTackaDigital
 */

namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Disallow direct access.
}

$sigurna_tacka_build_ready = Manifest::is_available();
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html( wp_get_document_title() ); ?></title>
<script id="std-api-config" type="application/json"><?php
	$config = wp_json_encode(
		array(
			'modulesUrl' => rest_url( 'sigurna-tacka/v1/modules' ),
			'moduleUrlTemplate' => rest_url( 'sigurna-tacka/v1/modules/__STD_MODULE_SLUG__' ),
			'qrConfirmUrl' => rest_url( 'sigurna-tacka/v1/qr/confirm' ),
		),
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
	);
	echo false !== $config ? $config : 'null';
?></script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div id="root"></div>
<noscript>
	<p style="font-family: sans-serif; padding: 24px; text-align: center;">
		<?php esc_html_e( 'Za prikaz ove stranice potrebno je omogućiti JavaScript u vašem internet pregledniku.', 'sigurna-tacka-digital' ); ?>
	</p>
</noscript>
<?php if ( ! $sigurna_tacka_build_ready ) : ?>
	<div style="font-family: sans-serif; padding: 24px; text-align: center;">
		<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<p>
				<?php
				esc_html_e(
					'Administratorska napomena: build aplikacije Sigurna tačka Digital nije pronađen ili nije važeći. Pokrenite "npm run package:plugin" i ponovo instalirajte generisani ZIP dodatka.',
					'sigurna-tacka-digital'
				);
				?>
			</p>
		<?php else : ?>
			<p>
				<?php esc_html_e( 'Sadržaj trenutno nije dostupan. Pokušajte ponovo kasnije.', 'sigurna-tacka-digital' ); ?>
			</p>
		<?php endif; ?>
	</div>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>
