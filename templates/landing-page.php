<?php
/**
 * Isolated landing page template.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

$kklpm_post_id = get_the_ID();

// Reached only through template_include for a landing page: without a current post there is nothing to render.
if ( false === $kklpm_post_id ) {
	return;
}

$kklpm_show_theme_header_footer = KKLPM_Landing_Page_Meta::is_theme_header_footer_enabled( $kklpm_post_id );
$kklpm_load_wp_assets           = KKLPM_Landing_Page_Meta::is_wp_assets_enabled( $kklpm_post_id );

if ( post_password_required( $kklpm_post_id ) ) {
	// Like any WordPress page: never send the stored raw content before the page password is verified.
	$kklpm_html_content = '<section class="kklpm-placeholder">' . get_the_password_form( $kklpm_post_id ) . '</section>';
	$kklpm_css_content  = '';
	$kklpm_js_content   = '';
} else {
	$kklpm_css_content  = KKLPM_Landing_Page_Meta::get_content( $kklpm_post_id, KKLPM_Landing_Page_Meta::CSS );
	$kklpm_js_content   = KKLPM_Landing_Page_Meta::get_content( $kklpm_post_id, KKLPM_Landing_Page_Meta::JS );
	$kklpm_html_content = KKLPM_Landing_Page_View::resolve_html_content(
		KKLPM_Landing_Page_Meta::get_content( $kklpm_post_id, KKLPM_Landing_Page_Meta::HTML ),
		sprintf(
			'<section class="kklpm-placeholder"><h1>%s</h1><p>%s</p></section>',
			esc_html__( 'Landing page ready', 'kk-landing-pages-manager' ),
			esc_html__( 'Add HTML, CSS and JavaScript in the Landing Page box, or start from a template, to build this page.', 'kk-landing-pages-manager' )
		)
	);
}

if ( $kklpm_show_theme_header_footer ) :
	KKLPM_Landing_Page_View::render_theme_header();
else :
	?><!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>" />
		<meta name="viewport" content="width=device-width, initial-scale=1" />
		<?php if ( ! $kklpm_load_wp_assets ) : ?>
			<?php // Without wp_head() WordPress prints no title: the document still needs one (WCAG 2.4.2). ?>
			<title><?php echo esc_html( wp_get_document_title() ); ?></title>
			<?php KKLPM_Domain_Router_Module::render_canonical_tag_for_current_page( $kklpm_post_id ); ?>
		<?php endif; ?>
		<?php if ( $kklpm_load_wp_assets ) : ?>
			<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
				<?php // wp_head() prints a title only for themes with title-tag; the theme header that would print it is not loaded here. ?>
				<title><?php echo esc_html( wp_get_document_title() ); ?></title>
			<?php endif; ?>
			<?php wp_head(); ?>
		<?php endif; ?>
	</head>
	<body>
	<?php
endif;
?>
<?php
// A plain wrapper, not a main landmark: the landing HTML (the starter templates have one) or the theme brings its
// own main element, and a second one here would nest with it.
if ( $kklpm_show_theme_header_footer ) :
	?>
	<div class="kklpm-landing-content">
<?php endif; ?>
<?php if ( '' !== trim( $kklpm_css_content ) ) : ?>
	<style>
		<?php echo $kklpm_css_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw CSS is intentionally stored for users with unfiltered_html. ?>
	</style>
<?php else : ?>
	<style>
		body {
			margin: 0;
			font-family: sans-serif;
			background: #f5f1e8;
			color: #1f1f1f;
		}

		.kklpm-placeholder {
			max-width: 48rem;
			margin: 12vh auto;
			padding: 3rem 1.5rem;
			border-radius: 1rem;
			background: #ffffff;
			box-shadow: 0 1.5rem 4rem rgba( 0, 0, 0, 0.08 );
		}
	</style>
<?php endif; ?>
<?php echo $kklpm_html_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw HTML is intentionally stored for users with unfiltered_html; otherwise core-generated password form markup. ?>
<?php if ( '' !== trim( $kklpm_js_content ) ) : ?>
	<script>
		<?php echo $kklpm_js_content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw JavaScript is intentionally stored for users with unfiltered_html. ?>
	</script>
<?php endif; ?>
<?php if ( $kklpm_show_theme_header_footer ) : ?>
	</div>
<?php endif; ?>
<?php
if ( $kklpm_show_theme_header_footer ) :
	KKLPM_Landing_Page_View::render_theme_footer();
else :
	if ( $kklpm_load_wp_assets ) {
		wp_footer();
	}
	?>
	</body>
	</html>
	<?php
endif;
