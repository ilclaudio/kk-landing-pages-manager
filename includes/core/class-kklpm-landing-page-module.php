<?php
/**
 * Landing page editor and frontend module.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles landing page admin UI and template loading.
 *
 * @phpstan-import-type KKLPMTranslationGap from KKLPM_Landing_Page_Meta
 */
class KKLPM_Landing_Page_Module {

	/**
	 * Meta box nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'kklpm_save_landing_page_meta';

	/**
	 * Meta box nonce field name.
	 *
	 * @var string
	 */
	const NONCE_NAME = 'kklpm_landing_page_nonce';

	/**
	 * Query argument of the "New landing page" link: a new page opens with Landing Page enabled.
	 *
	 * @var string
	 */
	const NEW_LANDING_ARG = 'kklpm_landing';

	/**
	 * Registers module hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_page', array( $this, 'save_meta_box' ), 10, 2 );
		add_filter( 'template_include', array( $this, 'filter_template_include' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_meta_box_script' ) );
		add_action( 'admin_menu', array( $this, 'register_new_landing_menu' ) );
	}

	/**
	 * URL of a new page with Landing Page already enabled.
	 *
	 * @return string
	 */
	public static function get_new_landing_url() {
		return admin_url( 'post-new.php?post_type=page&' . self::NEW_LANDING_ARG . '=1' );
	}

	/**
	 * Whether the current user can create a landing page: create pages and manage landing pages.
	 *
	 * @return bool
	 */
	public static function can_create_landing() {
		return current_user_can( 'edit_pages' ) && current_user_can( 'kklpm_manage_landing_pages' );
	}

	/**
	 * Adds "New landing page" under Pages, after "Add New Page".
	 *
	 * The entry links to post-new.php with the argument that enables Landing Page; WordPress shows a menu slug
	 * that names an admin file as a plain link, without a page callback.
	 *
	 * @return void
	 */
	public function register_new_landing_menu() {
		if ( ! self::can_create_landing() ) {
			return;
		}

		add_submenu_page(
			'edit.php?post_type=page',
			__( 'New landing page', 'kk-landing-pages-manager' ),
			__( 'New landing page', 'kk-landing-pages-manager' ),
			'edit_pages',
			'post-new.php?post_type=page&' . self::NEW_LANDING_ARG . '=1'
		);
	}

	/**
	 * Enqueues the meta box script on the page editor screens only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_meta_box_script( $hook_suffix ) {
		if ( 'post.php' !== $hook_suffix && 'post-new.php' !== $hook_suffix ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || 'page' !== $screen->post_type || ! current_user_can( 'kklpm_manage_landing_pages' ) ) {
			return;
		}

		// The notice is announced when Landing Page is enabled; the block editor stores keep it up to date there, and
		// the API fetch package tells whether the save of the meta boxes succeeded.
		$dependencies = $screen->is_block_editor() ? array( 'wp-a11y', 'wp-api-fetch', 'wp-data' ) : array( 'wp-a11y' );
		$code_editors = $this->enqueue_code_editors();

		if ( ! empty( $code_editors ) ) {
			$dependencies[] = 'code-editor';
		}

		wp_enqueue_script(
			'kklpm-landing-meta-box',
			KKLPM_PLUGIN_URL . 'assets/js/landing-meta-box.js',
			$dependencies,
			KKLPM_VERSION,
			array( 'in_footer' => true )
		);

		if ( ! empty( $code_editors ) ) {
			wp_add_inline_script( 'kklpm-landing-meta-box', 'window.kklpmCodeEditors = ' . wp_json_encode( $code_editors ) . ';', 'before' );
		}

		$templates = $this->get_template_code();

		if ( ! empty( $templates ) ) {
			// wp_json_encode() escapes slashes, so a </script> in a template cannot close this script.
			wp_add_inline_script( 'kklpm-landing-meta-box', 'window.kklpmLandingTemplates = ' . wp_json_encode( $templates ) . ';', 'before' );
		}
	}

	/**
	 * Code of the starter templates for the meta box script, for users who can write raw code.
	 *
	 * @return array<string, array<string, string>> HTML, CSS and JavaScript by template slug; empty for none.
	 */
	protected function get_template_code() {
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			return array();
		}

		$code = array();

		foreach ( KKLPM_Landing_Templates::get_templates() as $slug => $template ) {
			$code[ $slug ] = array(
				'html' => $template['html'],
				'css'  => $template['css'],
				'js'   => $template['js'],
			);
		}

		return $code;
	}

	/**
	 * Whether the meta box is shown for a new page opened from the "New landing page" link.
	 *
	 * Only a page not yet saved (auto-draft) qualifies: the argument only preselects the toggle of the form,
	 * nothing is saved until the user saves the page with the nonce of the meta box.
	 *
	 * @param WP_Post $post Current post object.
	 * @return bool
	 */
	protected function is_new_landing_request( $post ) {
		if ( 'auto-draft' !== $post->post_status || ! isset( $_GET[ self::NEW_LANDING_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preset of a form field; saving checks its own nonce.
			return false;
		}

		$value = wp_unslash( $_GET[ self::NEW_LANDING_ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only preset; type-checked and sanitized below.

		return is_string( $value ) && '1' === sanitize_text_field( $value );
	}

	/**
	 * Enqueues the code editor of WordPress (CodeMirror) for the HTML, CSS and JavaScript fields.
	 *
	 * Only for users who can edit those fields; none when the user disabled syntax highlighting in the profile,
	 * where wp_enqueue_code_editor() returns false. Lint is on for JavaScript only (Espree, which knows modern
	 * syntax). It is off for the HTML field, a fragment of the body that HTMLHint reports as an incomplete
	 * document, and for CSS, where the parser of CSSLint reports valid modern CSS (custom properties, :is(),
	 * nesting, @container, @layer, media ranges) as syntax errors.
	 *
	 * @return array<string, array<string, mixed>> Code editor settings by field (html, css, js); empty for none.
	 */
	protected function enqueue_code_editors() {
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			return array();
		}

		$fields   = array(
			'html' => array(
				'type' => 'text/html',
				'lint' => false,
			),
			'css'  => array(
				'type' => 'text/css',
				'lint' => false,
			),
			'js'   => array(
				'type' => 'text/javascript',
				'lint' => true,
			),
		);
		$settings = array();

		foreach ( $fields as $field => $options ) {
			$editor = wp_enqueue_code_editor(
				array(
					'type'       => $options['type'],
					'codemirror' => array( 'lint' => $options['lint'] ),
				)
			);

			if ( false === $editor ) {
				return array();
			}

			$settings[ $field ] = $this->sync_lint_gutter( $editor, $options['lint'] );
		}

		return $settings;
	}

	/**
	 * Adds or removes the gutter of the lint markers, which WordPress sets from its own lint default before
	 * applying the lint option passed by the caller.
	 *
	 * @param array<string, mixed> $editor Code editor settings.
	 * @param bool                 $lint   Whether lint is on.
	 * @return array<string, mixed>
	 */
	protected function sync_lint_gutter( array $editor, $lint ) {
		$codemirror = isset( $editor['codemirror'] ) && is_array( $editor['codemirror'] ) ? $editor['codemirror'] : array();
		$gutters    = isset( $codemirror['gutters'] ) && is_array( $codemirror['gutters'] ) ? $codemirror['gutters'] : array();
		$gutters    = array_values( array_diff( $gutters, array( 'CodeMirror-lint-markers' ) ) );

		if ( $lint ) {
			$gutters[] = 'CodeMirror-lint-markers';
		}

		$codemirror['gutters'] = $gutters;
		$editor['codemirror']  = $codemirror;

		return $editor;
	}

	/**
	 * Registers the landing page meta box on pages.
	 *
	 * @return void
	 */
	public function register_meta_box() {
		if ( ! current_user_can( 'kklpm_manage_landing_pages' ) ) {
			return;
		}

		add_meta_box(
			'kklpm-landing-page-settings',
			__( 'Landing Page', 'kk-landing-pages-manager' ),
			array( $this, 'render_meta_box' ),
			'page',
			'normal',
			'high'
		);
	}

	/**
	 * Renders the landing page settings UI.
	 *
	 * @param WP_Post $post Current post object.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		$is_new_landing      = $this->is_new_landing_request( $post );
		$enabled             = $is_new_landing || KKLPM_Landing_Page_Meta::is_enabled( $post->ID );
		$theme_header_footer = KKLPM_Landing_Page_Meta::is_theme_header_footer_enabled( $post->ID );
		$wp_assets           = KKLPM_Landing_Page_Meta::is_wp_assets_enabled( $post->ID );
		$wp_assets_disabled  = $theme_header_footer;
		$html_content        = KKLPM_Landing_Page_Meta::get_content( $post->ID, KKLPM_Landing_Page_Meta::HTML );
		$css_content         = KKLPM_Landing_Page_Meta::get_content( $post->ID, KKLPM_Landing_Page_Meta::CSS );
		$js_content          = KKLPM_Landing_Page_Meta::get_content( $post->ID, KKLPM_Landing_Page_Meta::JS );
		$can_edit_raw        = current_user_can( 'unfiltered_html' );
		$templates           = $can_edit_raw ? KKLPM_Landing_Templates::get_templates() : array();
		$translation_gaps    = $enabled ? KKLPM_Landing_Page_Meta::get_translation_landing_gaps( $post->ID ) : array();
		$raw_fields_empty    = '' === trim( $html_content . $css_content . $js_content );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		?>
		<p>
			<label for="kklpm-landing-enabled">
				<input
					type="checkbox"
					name="kklpm_landing_enabled"
					id="kklpm-landing-enabled"
					value="1"
					aria-describedby="kklpm-landing-enabled-description"
					<?php checked( $enabled ); ?>
				/>
				<?php esc_html_e( 'Enable Landing Page', 'kk-landing-pages-manager' ); ?>
			</label>
		</p>
		<?php // What the checkbox does and what disabling keeps, read before unchecking it. ?>
		<p id="kklpm-landing-enabled-description" class="description">
			<?php esc_html_e( 'Visitors see the HTML, CSS and JavaScript below instead of the page content. Disabling keeps your saved code and shows the normal theme page again. Without block content the page will be empty; its routes stay active.', 'kk-landing-pages-manager' ); ?>
		</p>
		<?php
		/*
		 * Shown while Landing Page is enabled, under the checkbox and its description: above them, the notice would push
		 * the checkbox away from the pointer when it appears. It is the only copy in both editors. The meta box script
		 * keeps it in step: the title hint in the block editor, which cannot save a page without title or blocks; the
		 * template hint, offered only to users who get the templates, while the raw fields are empty; the button that
		 * shows or hides the block content (block editor) or the content editor (classic editor).
		 */
		?>
		<div
			id="kklpm-landing-content-notice"
			class="notice notice-info inline"
			data-block-show-label="<?php esc_attr_e( 'Show block content', 'kk-landing-pages-manager' ); ?>"
			data-block-hide-label="<?php esc_attr_e( 'Hide block content', 'kk-landing-pages-manager' ); ?>"
			data-hide-label="<?php esc_attr_e( 'Hide page content', 'kk-landing-pages-manager' ); ?>"
			<?php echo $enabled ? '' : 'hidden'; ?>
		>
			<p>
				<?php esc_html_e( 'Landing page is enabled: the content of this page is not shown on the front end.', 'kk-landing-pages-manager' ); ?>
			</p>
			<p id="kklpm-landing-title-hint" hidden>
				<?php esc_html_e( 'Add a page title to save this page.', 'kk-landing-pages-manager' ); ?>
			</p>
			<?php if ( ! empty( $templates ) ) : ?>
				<p id="kklpm-landing-template-hint" <?php echo $raw_fields_empty ? '' : 'hidden'; ?>>
					<?php esc_html_e( 'Start from a template below.', 'kk-landing-pages-manager' ); ?>
				</p>
			<?php endif; ?>
			<p id="kklpm-landing-content-actions" hidden>
				<button type="button" id="kklpm-landing-content-toggle" class="button-link"><?php esc_html_e( 'Show page content', 'kk-landing-pages-manager' ); ?></button>
			</p>
		</div>
		<?php if ( ! $can_edit_raw ) : ?>
			<p>
				<?php esc_html_e( 'Custom HTML, CSS, and JavaScript fields are available only to users with the unfiltered_html capability.', 'kk-landing-pages-manager' ); ?>
			</p>
		<?php endif; ?>
		<?php if ( ! empty( $translation_gaps ) ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php esc_html_e( 'Some translated pages exist but are not ready to be served as landing pages yet. Until each translation enables Landing Page, routed requests for those languages will fall back to this source page.', 'kk-landing-pages-manager' ); ?>
				</p>
				<p>
					<?php echo esc_html( $this->format_translation_gap_summary( $translation_gaps ) ); ?>
				</p>
			</div>
		<?php endif; ?>
		<div id="kklpm-landing-fields" <?php echo $enabled ? '' : 'hidden'; ?>>
			<?php $this->render_template_picker( $templates, $raw_fields_empty ); ?>
			<?php
			/*
			 * The WordPress CSS/JS option has no effect with the theme header/footer, which loads them anyway: it is
			 * disabled then, and its description says why. The meta box script swaps the two texts with the toggle.
			 */
			$wp_assets_enabled_text  = __( 'Adds the styles and scripts of WordPress and other plugins.', 'kk-landing-pages-manager' );
			$wp_assets_disabled_text = __( 'Already included with the theme header/footer.', 'kk-landing-pages-manager' );
			?>
			<fieldset id="kklpm-landing-display-options">
				<legend><strong><?php esc_html_e( 'Display options', 'kk-landing-pages-manager' ); ?></strong></legend>
				<p>
					<label for="kklpm-landing-theme-header-footer">
						<input
							type="checkbox"
							name="kklpm_landing_theme_header_footer"
							id="kklpm-landing-theme-header-footer"
							value="1"
							aria-describedby="kklpm-landing-theme-header-footer-description"
							<?php checked( $theme_header_footer ); ?>
						/>
						<?php esc_html_e( 'Show theme header/footer', 'kk-landing-pages-manager' ); ?>
					</label>
				</p>
				<p id="kklpm-landing-theme-header-footer-description" class="description"><?php esc_html_e( 'Shows the page inside the header and footer of the active theme.', 'kk-landing-pages-manager' ); ?></p>
				<p>
					<label for="kklpm-landing-wp-assets">
						<input
							type="checkbox"
							name="kklpm_landing_wp_assets"
							id="kklpm-landing-wp-assets"
							value="1"
							aria-describedby="kklpm-landing-wp-assets-description"
							<?php checked( $wp_assets ); ?>
							<?php disabled( $wp_assets_disabled ); ?>
						/>
						<?php esc_html_e( 'Load WordPress CSS/JS (wp_head/wp_footer)', 'kk-landing-pages-manager' ); ?>
					</label>
				</p>
				<p
					id="kklpm-landing-wp-assets-description"
					class="description"
					data-enabled-text="<?php echo esc_attr( $wp_assets_enabled_text ); ?>"
					data-disabled-text="<?php echo esc_attr( $wp_assets_disabled_text ); ?>"
				><?php echo esc_html( $wp_assets_disabled ? $wp_assets_disabled_text : $wp_assets_enabled_text ); ?></p>
			</fieldset>
			<?php if ( $can_edit_raw ) : ?>
				<?php // Shown by the meta box script when the fields become code editors, where Tab inserts a tab. ?>
				<p id="kklpm-code-editor-help" class="description" hidden>
					<?php esc_html_e( 'In the code editors the Tab key inserts a tab: to move to the next field, press Esc and then Tab.', 'kk-landing-pages-manager' ); ?>
				</p>
			<?php endif; ?>
			<?php
			// The landing template prints the CSS and the JavaScript inside its own style and script tags.
			$raw_fields = array(
				'html' => array( __( 'HTML', 'kk-landing-pages-manager' ), __( 'Only the content of the page body.', 'kk-landing-pages-manager' ), 10, $html_content ),
				'css'  => array( __( 'CSS', 'kk-landing-pages-manager' ), __( 'CSS rules only, without a style tag.', 'kk-landing-pages-manager' ), 8, $css_content ),
				'js'   => array( __( 'JavaScript', 'kk-landing-pages-manager' ), __( 'JavaScript only, without a script tag.', 'kk-landing-pages-manager' ), 8, $js_content ),
			);
			foreach ( $raw_fields as $field => list( $label, $help, $rows, $content ) ) :
				?>
				<p>
					<label for="kklpm-landing-<?php echo esc_attr( $field ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
				</p>
				<p id="kklpm-landing-<?php echo esc_attr( $field ); ?>-help" class="description"><?php echo esc_html( $help ); ?></p>
				<textarea
					id="kklpm-landing-<?php echo esc_attr( $field ); ?>"
					name="kklpm_landing_<?php echo esc_attr( $field ); ?>"
					rows="<?php echo esc_attr( (string) $rows ); ?>"
					style="width:100%;"
					aria-describedby="kklpm-landing-<?php echo esc_attr( $field ); ?>-help"
					<?php disabled( ! $can_edit_raw ); ?>
				><?php echo esc_textarea( $content ); ?></textarea>
			<?php endforeach; ?>
			<?php if ( current_user_can( KKLPM_Domain_Router_Admin_Page::CAPABILITY ) ) : ?>
				<p>
					<a href="<?php echo esc_url( KKLPM_Domain_Router_Admin_Page::get_page_url() ); ?>">
						<?php esc_html_e( 'Manage routes', 'kk-landing-pages-manager' ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Renders the starter template picker: a select with the description of the chosen template and an Insert
	 * button. Nothing is chosen at first: the select starts on a neutral entry, the description is empty and Insert
	 * stays disabled until the meta box script, which inserts the code, sees a template chosen. While a raw field has
	 * code, the choice waits behind a "Replace with a template…" button that opens it; the script keeps the two in
	 * step with the fields. Hidden until that script shows it; nothing without templates (users who cannot edit the
	 * raw fields get none).
	 *
	 * @param array<string, array<string, string>> $templates        Templates by slug, from KKLPM_Landing_Templates.
	 * @param bool                                 $raw_fields_empty Whether HTML, CSS and JavaScript are all empty.
	 * @return void
	 */
	protected function render_template_picker( $templates, $raw_fields_empty ) {
		if ( empty( $templates ) ) {
			return;
		}
		?>
		<div id="kklpm-landing-templates" hidden>
			<p id="kklpm-landing-template-replace" <?php echo $raw_fields_empty ? 'hidden' : ''; ?>>
				<button
					type="button"
					class="button-link"
					id="kklpm-landing-template-replace-toggle"
					aria-controls="kklpm-landing-template-choice"
					aria-expanded="false"
				><?php esc_html_e( 'Replace with a template…', 'kk-landing-pages-manager' ); ?></button>
			</p>
			<div id="kklpm-landing-template-choice" <?php echo $raw_fields_empty ? '' : 'hidden'; ?>>
				<p>
					<label for="kklpm-landing-template"><?php esc_html_e( 'Start from a template', 'kk-landing-pages-manager' ); ?></label>
					<select id="kklpm-landing-template" aria-describedby="kklpm-landing-template-description">
						<option value="" selected><?php esc_html_e( '— Choose a template —', 'kk-landing-pages-manager' ); ?></option>
						<?php foreach ( $templates as $slug => $template ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" data-description="<?php echo esc_attr( $template['description'] ); ?>"><?php echo esc_html( $template['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<button
						type="button"
						class="button"
						id="kklpm-landing-template-insert"
						disabled
						data-confirm="<?php esc_attr_e( 'Replace the current HTML, CSS and JavaScript with this template?', 'kk-landing-pages-manager' ); ?>"
					><?php esc_html_e( 'Insert template', 'kk-landing-pages-manager' ); ?></button>
				</p>
				<p id="kklpm-landing-template-description" class="description"></p>
			</div>
		</div>
		<?php
	}

	/**
	 * Saves landing page meta box values.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public function save_meta_box( $post_id, $post ) {
		if ( ! $this->can_save_meta_box( $post_id, $post ) ) {
			return;
		}

		$enabled_input = isset( $_POST['kklpm_landing_enabled'] ) ? sanitize_text_field( wp_unslash( $_POST['kklpm_landing_enabled'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in can_save_meta_box().
		$enabled       = KKLPM_Landing_Page_View::normalize_enabled_value(
			$enabled_input
		);
		update_post_meta( $post_id, KKLPM_Landing_Page_Meta::ENABLED, $enabled );

		$theme_header_footer_input = isset( $_POST['kklpm_landing_theme_header_footer'] ) ? sanitize_text_field( wp_unslash( $_POST['kklpm_landing_theme_header_footer'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in can_save_meta_box().
		$theme_header_footer       = KKLPM_Landing_Page_View::normalize_enabled_value(
			$theme_header_footer_input
		);
		update_post_meta( $post_id, KKLPM_Landing_Page_Meta::THEME_HEADER_FOOTER, $theme_header_footer );

		$wp_assets = get_post_meta( $post_id, KKLPM_Landing_Page_Meta::WP_ASSETS, true );

		if ( '1' !== $theme_header_footer || isset( $_POST['kklpm_landing_wp_assets'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in can_save_meta_box().
			$wp_assets_input = isset( $_POST['kklpm_landing_wp_assets'] ) ? sanitize_text_field( wp_unslash( $_POST['kklpm_landing_wp_assets'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified in can_save_meta_box().
			$wp_assets       = KKLPM_Landing_Page_View::normalize_enabled_value(
				$wp_assets_input
			);
		}

		update_post_meta( $post_id, KKLPM_Landing_Page_Meta::WP_ASSETS, $wp_assets );

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			return;
		}

		$this->update_raw_meta_field( $post_id, KKLPM_Landing_Page_Meta::HTML, 'kklpm_landing_html' );
		$this->update_raw_meta_field( $post_id, KKLPM_Landing_Page_Meta::CSS, 'kklpm_landing_css' );
		$this->update_raw_meta_field( $post_id, KKLPM_Landing_Page_Meta::JS, 'kklpm_landing_js' );
	}

	/**
	 * Replaces the page template when the landing mode is enabled.
	 *
	 * @param string $template Current template path.
	 * @return string
	 */
	public function filter_template_include( $template ) {
		$post_id          = get_queried_object_id();
		$landing_template = KKLPM_PLUGIN_DIR . 'templates/landing-page.php';
		$landing_enabled  = $post_id ? KKLPM_Landing_Page_Meta::is_enabled( $post_id ) : false;

		return KKLPM_Landing_Page_View::resolve_template_path(
			is_singular( 'page' ),
			$post_id,
			$landing_enabled,
			$landing_template,
			file_exists( $landing_template ),
			$template
		);
	}

	/**
	 * Whether the landing meta box data can be saved safely.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return bool
	 */
	protected function can_save_meta_box( $post_id, $post ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Presence check only.
			return false;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return false;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return false;
		}

		if ( 'page' !== $post->post_type ) {
			return false;
		}

		return current_user_can( 'edit_post', $post_id ) && current_user_can( 'kklpm_manage_landing_pages' );
	}

	/**
	 * Updates an unsanitized landing page content field.
	 *
	 * The project intentionally stores raw HTML/CSS/JS only for users with
	 * the unfiltered_html capability.
	 *
	 * @param int    $post_id    Post ID.
	 * @param string $meta_key   Meta key to update.
	 * @param string $input_name Input field name.
	 * @return void
	 */
	protected function update_raw_meta_field( $post_id, $meta_key, $input_name ) {
		$value = array_key_exists( $input_name, $_POST ) ? wp_unslash( $_POST[ $input_name ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is verified in can_save_meta_box(); raw content is intentionally stored for users with unfiltered_html.
		// Reject malformed values, including explicit null, without replacing previously saved code.
		if ( ! is_string( $value ) ) {
			return;
		}
		// update_post_meta() expects slashed data and unslashes it again: re-slash so backslashes in raw code survive.
		update_post_meta( $post_id, $meta_key, wp_slash( $value ) );
	}

	/**
	 * Formats translation-gap details for the landing page editor notice.
	 *
	 * @param array $translation_gaps Translation gap rows.
	 * @phpstan-param list<KKLPMTranslationGap> $translation_gaps
	 * @return string
	 */
	protected function format_translation_gap_summary( array $translation_gaps ) {
		$parts = array();

		foreach ( $translation_gaps as $gap ) {
			$lang    = isset( $gap['lang'] ) ? (string) $gap['lang'] : '';
			$page_id = isset( $gap['page_id'] ) ? (int) $gap['page_id'] : 0;
			$title   = isset( $gap['title'] ) ? (string) $gap['title'] : '';
			$reason  = isset( $gap['reason'] ) ? (string) $gap['reason'] : '';

			if ( 'invalid' === $reason ) {
				$parts[] = sprintf(
					/* translators: 1: language code, 2: translated page ID. */
					__( '%1$s -> page #%2$d is missing or invalid', 'kk-landing-pages-manager' ),
					strtoupper( $lang ),
					$page_id
				);
				continue;
			}

			$parts[] = sprintf(
				/* translators: 1: language code, 2: translated page title, 3: translated page ID. */
				__( '%1$s -> %2$s (#%3$d) has Landing Page disabled', 'kk-landing-pages-manager' ),
				strtoupper( $lang ),
				'' !== $title ? $title : __( 'Untitled page', 'kk-landing-pages-manager' ),
				$page_id
			);
		}

		return implode( '; ', $parts );
	}
}
