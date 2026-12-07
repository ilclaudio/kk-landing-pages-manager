<?php
/**
 * Starter templates for new landing pages.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads the starter templates bundled in templates/starters/ and lets themes and plugins change the list.
 *
 * Each bundled template is a folder with index.html (content of the body), style.css and script.js. The list
 * passes through the `kklpm_landing_templates` filter as an array of slug => {label, description, html, css, js}.
 *
 * @phpstan-type KKLPMLandingTemplate array{label: string, description: string, html: string, css: string, js: string}
 */
class KKLPM_Landing_Templates {

	/**
	 * Filter that receives and returns the templates.
	 *
	 * @var string
	 */
	const FILTER = 'kklpm_landing_templates';

	/**
	 * Slugs of the bundled templates, in display order; each one is a folder of templates/starters/.
	 *
	 * @var string[]
	 */
	const BUNDLED = array( 'blank', 'product-launch' );

	/**
	 * Files of a template folder, by code field.
	 *
	 * @var array<string, string>
	 */
	const FILES = array(
		'html' => 'index.html',
		'css'  => 'style.css',
		'js'   => 'script.js',
	);

	/**
	 * Returns the starter templates offered in the Landing Page meta box.
	 *
	 * @return array<string, array<string, string>> Templates by slug.
	 * @phpstan-return array<string, KKLPMLandingTemplate>
	 */
	public static function get_templates() {
		$templates = array();
		$texts     = self::get_bundled_texts();

		foreach ( self::BUNDLED as $slug ) {
			$code = self::read_folder( self::get_folder( $slug ) );

			if ( null === $code || ! isset( $texts[ $slug ] ) ) {
				continue;
			}

			$templates[ $slug ] = array_merge( $texts[ $slug ], $code );
		}

		/**
		 * Filters the starter templates of the Landing Page meta box.
		 *
		 * @param array<string, array<string, string>> $templates Templates by slug (lowercase letters, digits,
		 *                                                        hyphens, underscores): label, description, html
		 *                                                        (content of the body), css, js.
		 */
		return self::normalize( apply_filters( 'kklpm_landing_templates', $templates ) );
	}

	/**
	 * Absolute path of the folder of a bundled template.
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	public static function get_folder( $slug ) {
		return dirname( __DIR__, 2 ) . '/templates/starters/' . $slug;
	}

	/**
	 * Reads the code files of a template folder.
	 *
	 * @param string $folder Absolute folder path.
	 * @return array<string, string>|null Code by field (html, css, js); null when a file is missing or unreadable.
	 */
	public static function read_folder( $folder ) {
		$code = array();

		foreach ( self::FILES as $field => $file ) {
			$path = $folder . '/' . $file;

			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				return null;
			}

			// Local file of the plugin, not a remote URL.
			$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

			if ( false === $content ) {
				return null;
			}

			$code[ $field ] = $content;
		}

		return $code;
	}

	/**
	 * Keeps only well-formed templates, as a filter may return anything.
	 *
	 * A template needs a slug of lowercase letters, digits, hyphens or underscores and a non-empty label; the
	 * description and the code fields default to an empty string. Values of other types are dropped.
	 *
	 * @param mixed $templates Templates by slug.
	 * @return array<string, array<string, string>>
	 * @phpstan-return array<string, KKLPMLandingTemplate>
	 */
	public static function normalize( $templates ) {
		if ( ! is_array( $templates ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $templates as $slug => $template ) {
			if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9_-]+$/', $slug ) || ! is_array( $template ) ) {
				continue;
			}

			if ( ! isset( $template['label'] ) || ! is_string( $template['label'] ) || '' === trim( $template['label'] ) ) {
				continue;
			}

			$entry = array(
				'label'       => $template['label'],
				'description' => '',
				'html'        => '',
				'css'         => '',
				'js'          => '',
			);

			foreach ( array( 'description', 'html', 'css', 'js' ) as $key ) {
				if ( isset( $template[ $key ] ) && is_string( $template[ $key ] ) ) {
					$entry[ $key ] = $template[ $key ];
				}
			}

			$normalized[ $slug ] = $entry;
		}

		return $normalized;
	}

	/**
	 * Translated label and description of each bundled template.
	 *
	 * @return array<string, array<string, string>>
	 */
	protected static function get_bundled_texts() {
		return array(
			'blank'          => array(
				'label'       => __( 'Blank', 'kk-landing-pages-manager' ),
				'description' => __( 'A minimal page: a headline, a paragraph and a button, with colors in CSS variables.', 'kk-landing-pages-manager' ),
			),
			'product-launch' => array(
				'label'       => __( 'Product launch', 'kk-landing-pages-manager' ),
				'description' => __( 'A complete page: header, hero with calls to action, three benefits, a sign-up section and a footer.', 'kk-landing-pages-manager' ),
			),
		);
	}
}
