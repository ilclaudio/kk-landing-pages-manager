<?php
/**
 * Pure helpers for landing page view decisions.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Provides pure helpers that are easy to unit test.
 */
class KKLPM_Landing_Page_View {

	/**
	 * Block theme footer markup rendered ahead of wp_head(), consumed by render_theme_footer().
	 *
	 * @var string|null
	 */
	protected static $block_theme_footer_html = null;

	/**
	 * Normalizes the landing page enabled flag.
	 *
	 * @param mixed $submitted_value Submitted toggle value.
	 * @return string
	 */
	public static function normalize_enabled_value( $submitted_value ) {
		return empty( $submitted_value ) ? '0' : '1';
	}

	/**
	 * Resolves which template path should be used.
	 *
	 * @param bool   $is_page_request       Whether the current request is for a singular page.
	 * @param int    $post_id               Queried post ID.
	 * @param bool   $landing_enabled       Whether landing mode is enabled for the page.
	 * @param string $landing_template_path Plugin landing template path.
	 * @param bool   $template_exists       Whether the plugin template exists.
	 * @param string $fallback_template     Theme or fallback template path.
	 * @return string
	 */
	public static function resolve_template_path( $is_page_request, $post_id, $landing_enabled, $landing_template_path, $template_exists, $fallback_template ) {
		if ( ! $is_page_request || ! $post_id || ! $landing_enabled || ! $template_exists ) {
			return $fallback_template;
		}

		return $landing_template_path;
	}

	/**
	 * Resolves the frontend HTML to render.
	 *
	 * @param string $html_content      Stored HTML content.
	 * @param string $placeholder_html  Placeholder markup.
	 * @return string
	 */
	public static function resolve_html_content( $html_content, $placeholder_html ) {
		return '' === trim( (string) $html_content ) ? $placeholder_html : (string) $html_content;
	}

	/**
	 * Whether the current theme should be treated as a block theme.
	 *
	 * @return bool
	 */
	public static function is_block_theme() {
		$is_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		if ( ! function_exists( 'apply_filters' ) ) {
			return $is_block_theme;
		}

		/**
		 * Filters whether the landing page should use block-theme template parts.
		 *
		 * @param bool $is_block_theme Whether the active theme is a block theme.
		 */
		return (bool) apply_filters( 'kklpm_is_block_theme', $is_block_theme );
	}

	/**
	 * Render the active theme header in a theme-compatible way.
	 *
	 * @return void
	 */
	public static function render_theme_header() {
		if ( self::is_block_theme() && function_exists( 'block_template_part' ) ) {
			self::render_block_theme_document_start();
			return;
		}

		get_header();
	}

	/**
	 * Opens a complete document for block themes, mirroring core's template-canvas.php.
	 *
	 * Both template parts are rendered before wp_head() so the block assets they
	 * enqueue are printed in the head; the footer markup is kept for render_theme_footer().
	 *
	 * @return void
	 */
	protected static function render_block_theme_document_start() {
		$header_html                   = self::capture_block_template_part( 'header' );
		self::$block_theme_footer_html = self::capture_block_template_part( 'footer' );
		?><!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<?php if ( ! has_action( 'wp_head', '_block_template_viewport_meta_tag' ) ) : ?>
				<meta name="viewport" content="width=device-width, initial-scale=1" />
			<?php endif; ?>
			<?php wp_head(); ?>
		</head>
		<body <?php body_class(); ?>>
		<?php wp_body_open(); ?>
		<div class="wp-site-blocks">
		<header class="kklpm-theme-header"><?php echo $header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core-rendered block template part markup. ?></header>
		<?php
	}

	/**
	 * Renders a block template part and returns its markup.
	 *
	 * @param string $part Template part slug.
	 * @return string
	 */
	protected static function capture_block_template_part( $part ) {
		ob_start();
		block_template_part( $part );
		return (string) ob_get_clean();
	}

	/**
	 * Render the active theme footer in a theme-compatible way.
	 *
	 * @return void
	 */
	public static function render_theme_footer() {
		if ( self::is_block_theme() && function_exists( 'block_template_part' ) ) {
			$footer_html = null !== self::$block_theme_footer_html ? self::$block_theme_footer_html : self::capture_block_template_part( 'footer' );

			self::$block_theme_footer_html = null;
			?>
			<footer class="kklpm-theme-footer"><?php echo $footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core-rendered block template part markup. ?></footer>
			</div>
			<?php wp_footer(); ?>
			</body>
			</html>
			<?php
			return;
		}

		get_footer();
	}

	/**
	 * Prints CSS of the landing page in a style element, through the WordPress styles API.
	 *
	 * The handle has no file: it carries only the inline CSS and is printed here, also in the isolated document
	 * where wp_head() does not run. The handle is registered again on each call, so a second rendering in the same
	 * request prints its own CSS. Core escapes a closing style tag inside the CSS.
	 *
	 * @param string $css CSS code; raw CSS of the landing page is written only by users with unfiltered_html.
	 * @return void
	 */
	public static function print_inline_style( $css ) {
		$handle = 'kklpm-landing';

		wp_deregister_style( $handle );
		wp_register_style( $handle, false, array(), KKLPM_VERSION );
		wp_add_inline_style( $handle, $css );
		wp_styles()->print_inline_style( $handle );
	}

	/**
	 * Prints JavaScript of the landing page in a script element, through the WordPress inline script API.
	 *
	 * Core escapes "<script" and "</script" inside the code, so they cannot end the element early, and applies the
	 * wp_inline_script_attributes filter, for example for a Content Security Policy nonce.
	 *
	 * @param string $js JavaScript code; raw JavaScript of the landing page is written only by users with unfiltered_html.
	 * @return void
	 */
	public static function print_inline_script( $js ) {
		wp_print_inline_script_tag( $js );
	}
}
