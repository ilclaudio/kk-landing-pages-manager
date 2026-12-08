<?php
/**
 * Starter templates for new landing pages.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Finds the starter templates in their folders and lets themes and plugins change the list.
 *
 * A template is a folder named after its slug, with index.html (content of the body) and, optionally, style.css,
 * script.js and template.json (label, description, order). The folders are looked up under kklpm-templates/ of the
 * child theme, of the parent theme and of uploads, then in templates/starters/ of the plugin: for a slug, the first
 * folder found wins, so a site can replace an official template. The `kklpm_landing_template_paths` filter changes
 * the folders scanned; the list then passes through the `kklpm_landing_templates` filter as an array of
 * slug => {label, description, html, css, js}. These two filters are the API for developers; the helpers below are
 * internal.
 *
 * The code of the templates is raw HTML, CSS and JavaScript, offered only to users with unfiltered_html and inserted
 * only on their request. Uploads is writable by the web server: a site that does not want templates there can drop
 * that folder through the paths filter.
 *
 * @phpstan-type KKLPMLandingTemplate array{label: string, description: string, html: string, css: string, js: string}
 * @phpstan-type KKLPMLandingTemplateMeta array{label?: string, description?: string, order?: int}
 */
class KKLPM_Landing_Templates {

	/**
	 * Filter that receives and returns the templates.
	 *
	 * @var string
	 */
	const FILTER = 'kklpm_landing_templates';

	/**
	 * Filter that receives and returns the folders scanned for templates, first wins.
	 *
	 * @var string
	 */
	const PATHS_FILTER = 'kklpm_landing_template_paths';

	/**
	 * Folder of the templates of a site, inside a theme or uploads.
	 *
	 * @var string
	 */
	const SITE_FOLDER = 'kklpm-templates';

	/**
	 * Metadata file of a template folder.
	 *
	 * @var string
	 */
	const METADATA_FILE = 'template.json';

	/**
	 * Files of a template folder, by code field; only the HTML is required.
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
		$templates = self::build(
			self::find_folders( self::get_template_paths() ),
			self::get_bundled_texts(),
			self::get_bundled_root()
		);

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
	 * Folders scanned for templates, first wins: the child theme, the parent theme, uploads, then the plugin.
	 *
	 * @return string[] Absolute folder paths.
	 */
	public static function get_template_paths() {
		$uploads = wp_upload_dir( null, false );
		$paths   = array(
			get_stylesheet_directory() . '/' . self::SITE_FOLDER,
			get_template_directory() . '/' . self::SITE_FOLDER,
		);

		if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
			$paths[] = $uploads['basedir'] . '/' . self::SITE_FOLDER;
		}

		$paths[] = self::get_bundled_root();

		/**
		 * Filters the folders scanned for starter templates, in order of precedence: for a slug, the first folder
		 * that has it wins. Each folder holds one subfolder per template.
		 *
		 * @param string[] $paths Absolute folder paths: child theme, parent theme and uploads (each with a
		 *                        kklpm-templates subfolder), then templates/starters/ of the plugin.
		 */
		$paths = apply_filters( 'kklpm_landing_template_paths', $paths );

		if ( ! is_array( $paths ) ) {
			return array();
		}

		$paths = array_filter(
			$paths,
			static function ( $path ) {
				return is_string( $path ) && '' !== $path;
			}
		);

		return array_values( array_unique( array_map( 'untrailingslashit', $paths ) ) );
	}

	/**
	 * Absolute path of the folder of the official templates, in the plugin.
	 *
	 * @return string
	 */
	public static function get_bundled_root() {
		return dirname( __DIR__, 2 ) . '/templates/starters';
	}

	/**
	 * Template folders of the given roots, by slug. For a slug the first root wins; folders whose name is not a
	 * valid slug or that have no index.html are skipped, so they hide no template of a later root. Missing roots
	 * are ignored.
	 *
	 * @param string[] $roots Absolute folder paths, in order of precedence.
	 * @return array<string, string> Folder by slug.
	 */
	public static function find_folders( $roots ) {
		$folders = array();

		foreach ( $roots as $root ) {
			$entries = is_dir( $root ) ? scandir( $root ) : false;

			if ( false === $entries ) {
				continue;
			}

			foreach ( $entries as $slug ) {
				$folder = $root . '/' . $slug;

				if ( isset( $folders[ $slug ] ) || ! preg_match( '/^[a-z0-9_-]+$/', $slug ) || ! is_file( $folder . '/' . self::FILES['html'] ) ) {
					continue;
				}

				$folders[ $slug ] = $folder;
			}
		}

		return $folders;
	}

	/**
	 * Builds the templates of the given folders, sorted by order, then by label; templates without an order come
	 * last. Label and description come from the translated texts for the official templates (folders of the
	 * plugin), otherwise from template.json; without a label the slug is made readable.
	 *
	 * @param array<string, string>                $folders       Folder by slug.
	 * @param array<string, array<string, string>> $texts         Translated label and description by slug.
	 * @param string                               $official_root Folder of the official templates.
	 * @return array<string, array<string, string>> Templates by slug.
	 * @phpstan-return array<string, KKLPMLandingTemplate>
	 */
	public static function build( $folders, $texts, $official_root ) {
		$templates = array();
		$orders    = array();

		foreach ( $folders as $slug => $folder ) {
			$code = self::read_folder( $folder );

			if ( null === $code ) {
				continue;
			}

			$meta        = self::read_metadata( $folder );
			$label       = isset( $meta['label'] ) ? $meta['label'] : self::label_from_slug( $slug );
			$description = isset( $meta['description'] ) ? $meta['description'] : '';

			// The translated texts of an official template win over its template.json, not over a replacement.
			if ( dirname( $folder ) === $official_root && isset( $texts[ $slug ] ) ) {
				$label       = isset( $texts[ $slug ]['label'] ) ? $texts[ $slug ]['label'] : $label;
				$description = isset( $texts[ $slug ]['description'] ) ? $texts[ $slug ]['description'] : $description;
			}

			$templates[ $slug ] = array(
				'label'       => $label,
				'description' => $description,
				'html'        => $code['html'],
				'css'         => $code['css'],
				'js'          => $code['js'],
			);
			$orders[ $slug ]    = isset( $meta['order'] ) ? $meta['order'] : PHP_INT_MAX;
		}

		uksort(
			$templates,
			static function ( $a, $b ) use ( $templates, $orders ) {
				$by_order = $orders[ $a ] <=> $orders[ $b ];

				return 0 !== $by_order ? $by_order : strnatcasecmp( $templates[ $a ]['label'], $templates[ $b ]['label'] );
			}
		);

		return $templates;
	}

	/**
	 * Reads the code files of a template folder. index.html is required; style.css and script.js are optional.
	 *
	 * @param string $folder Absolute folder path.
	 * @return array<string, string>|null Code by field (html, css, js); null without a readable index.html.
	 * @phpstan-return array{html: string, css: string, js: string}|null
	 */
	public static function read_folder( $folder ) {
		$code = array(
			'html' => '',
			'css'  => '',
			'js'   => '',
		);

		foreach ( self::FILES as $field => $file ) {
			$content = self::read_file( $folder . '/' . $file );

			if ( null === $content ) {
				if ( 'html' === $field ) {
					return null;
				}

				continue;
			}

			$code[ $field ] = $content;
		}

		return $code;
	}

	/**
	 * Reads the optional template.json of a folder: label and description (non-empty strings) and order (integer).
	 * Other keys and values of other types are dropped; a missing or invalid file gives no metadata.
	 *
	 * @param string $folder Absolute folder path.
	 * @return array<string, string|int> Metadata.
	 * @phpstan-return KKLPMLandingTemplateMeta
	 */
	public static function read_metadata( $folder ) {
		$json = self::read_file( $folder . '/' . self::METADATA_FILE );
		$data = null === $json ? null : json_decode( $json, true );
		$meta = array();

		if ( ! is_array( $data ) || array_is_list( $data ) ) {
			return $meta;
		}

		foreach ( array( 'label', 'description' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && '' !== trim( $data[ $key ] ) ) {
				$meta[ $key ] = $data[ $key ];
			}
		}

		if ( isset( $data['order'] ) && is_int( $data['order'] ) ) {
			$meta['order'] = $data['order'];
		}

		return $meta;
	}

	/**
	 * Readable label of a slug: "thank-you" becomes "Thank you".
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	public static function label_from_slug( $slug ) {
		$words = preg_split( '/[-_]+/', $slug, -1, PREG_SPLIT_NO_EMPTY );

		return ucfirst( implode( ' ', false === $words ? array( $slug ) : $words ) );
	}

	/**
	 * Reads a local file of a template folder.
	 *
	 * @param string $path Absolute file path.
	 * @return string|null Content; null when the file is missing or unreadable.
	 */
	private static function read_file( $path ) {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		// Local file of a template folder, not a remote URL.
		$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return false === $content ? null : $content;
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
			'simple-cta'            => array(
				'label'       => __( 'Simple call to action', 'kk-landing-pages-manager' ),
				'description' => __( 'A minimal page: a headline, a paragraph and a button, with colors in CSS variables.', 'kk-landing-pages-manager' ),
			),
			'launch-signup'         => array(
				'label'       => __( 'Launch with sign-up', 'kk-landing-pages-manager' ),
				'description' => __( 'A complete page: header, hero with calls to action, three benefits, a sign-up section and a footer.', 'kk-landing-pages-manager' ),
			),
			'plugin-showcase'       => array(
				'label'       => __( 'Plugin showcase', 'kk-landing-pages-manager' ),
				'description' => __( 'A WordPress plugin already available: screenshot, benefits, features, compatibility, optional plans, FAQ and download.', 'kk-landing-pages-manager' ),
			),
			'consultant-quote'      => array(
				'label'       => __( 'Consultant – request a quote', 'kk-landing-pages-manager' ),
				'description' => __( 'A professional or a service: introduction, benefits, method, sample testimonials and a request for a quote.', 'kk-landing-pages-manager' ),
			),
			'workshop-registration' => array(
				'label'       => __( 'Workshop with registration', 'kk-landing-pages-manager' ),
				'description' => __( 'A workshop page: date and time zone, a countdown, program, speaker and registration.', 'kk-landing-pages-manager' ),
			),
			'mobile-link-card'      => array(
				'label'       => __( 'Mobile link card', 'kk-landing-pages-manager' ),
				'description' => __( 'A business card for phones: photo, a short introduction, large link buttons and contacts.', 'kk-landing-pages-manager' ),
			),
			'thank-you-next-steps'  => array(
				'label'       => __( 'Thank you – next steps', 'kk-landing-pages-manager' ),
				'description' => __( 'A confirmation after a form or a purchase: what happens next, when, and one link to continue.', 'kk-landing-pages-manager' ),
			),
		);
	}
}
