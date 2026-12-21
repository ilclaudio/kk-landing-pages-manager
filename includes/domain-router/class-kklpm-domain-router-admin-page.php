<?php
/**
 * Admin CRUD page for domain router mappings.
 *
 * @package KKLPM
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders and processes the Domain Router admin UI.
 *
 * @phpstan-import-type KKLPMMappingRow from KKLPM_Domain_Map_Repository
 * @phpstan-import-type KKLPMTranslationGap from KKLPM_Landing_Page_Meta
 */
class KKLPM_Domain_Router_Admin_Page {

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'kklpm-domain-router';

	/**
	 * Capability required to manage mappings.
	 *
	 * @var string
	 */
	const CAPABILITY = 'kklpm_manage_domain_router';

	/**
	 * Save action nonce name.
	 *
	 * @var string
	 */
	const SAVE_NONCE_NAME = 'kklpm_domain_router_save_nonce';

	/**
	 * Save action nonce action.
	 *
	 * @var string
	 */
	const SAVE_NONCE_ACTION = 'kklpm_domain_router_save_mapping';

	/**
	 * Row action nonce query arg name.
	 *
	 * @var string
	 */
	const ACTION_NONCE_NAME = 'kklpm_domain_router_action_nonce';

	/**
	 * Extra redirect context; form values are kept in a user-bound transient.
	 *
	 * @var array<string, int|string>
	 */
	protected $notice_args = array();

	/**
	 * Hook suffix of the settings page, used to load its script only there.
	 *
	 * @var string
	 */
	protected $page_hook = '';

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_page_script' ) );
		add_action( 'admin_post_kklpm_domain_router_save_mapping', array( $this, 'handle_save_action' ) );
		add_action( 'admin_post_kklpm_domain_router_delete_mapping', array( $this, 'handle_delete_action' ) );
		add_action( 'admin_post_kklpm_domain_router_toggle_mapping', array( $this, 'handle_toggle_action' ) );
	}

	/**
	 * Registers the router screen in the Landing Pages menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		$this->page_hook = (string) add_submenu_page(
			KKLPM_Landing_Pages_Admin::MENU_SLUG,
			__( 'Landing Domain Router', 'kk-landing-pages-manager' ),
			__( 'Landing Domain Router', 'kk-landing-pages-manager' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueues the settings page script and style on that page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_page_script( $hook_suffix ) {
		if ( '' === $this->page_hook || $this->page_hook !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'kklpm-domain-router-admin',
			KKLPM_PLUGIN_URL . 'assets/css/domain-router-admin.css',
			array(),
			KKLPM_VERSION
		);

		wp_enqueue_script(
			'kklpm-domain-router-admin',
			KKLPM_PLUGIN_URL . 'assets/js/domain-router-admin.js',
			array(),
			KKLPM_VERSION,
			array( 'in_footer' => true )
		);
	}

	/**
	 * Placeholder and hint shown for each mapping type.
	 *
	 * @return array<string, array{placeholder: string, hint: string}>
	 */
	public static function get_value_hints() {
		return array(
			'subdomain' => array(
				'placeholder' => 'promo.example.com',
				'hint'        => __( 'Full hostname only — no http:// or https:// prefix, no path.', 'kk-landing-pages-manager' ),
			),
			'external'  => array(
				'placeholder' => 'www.example.org',
				'hint'        => __( 'Full external hostname only — no http:// or https:// prefix, no path.', 'kk-landing-pages-manager' ),
			),
			'subpath'   => array(
				'placeholder' => '/promo',
				'hint'        => __( 'Path starting with / — no http:// or https:// prefix, no host.', 'kk-landing-pages-manager' ),
			),
		);
	}

	/**
	 * Renders the mapping management page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage domain router mappings.', 'kk-landing-pages-manager' ) );
		}

		if ( isset( $_GET['delete'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation screen.
			$mapping_id = is_string( $_GET['delete'] ) ? absint( wp_unslash( $_GET['delete'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only confirmation screen.
			$this->render_delete_confirmation( $mapping_id );
			return;
		}

		$edit_mapping = $this->get_current_edit_mapping();
		$form_mapping = $this->get_saved_form_mapping( $edit_mapping ? (int) $edit_mapping['id'] : 0 );
		$form_mapping = $form_mapping ?? $edit_mapping;
		$notice       = isset( $_GET['kklpm_notice'] ) && is_string( $_GET['kklpm_notice'] ) ? sanitize_key( wp_unslash( $_GET['kklpm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only query arg.
		$error_field  = self::get_error_field( $notice );
		$mappings     = KKLPM_Domain_Map_Repository::get_all_mappings();
		$warnings     = $this->get_translation_gap_warnings_for_mappings( $mappings );
		$duplicates   = KKLPM_Domain_Map_Repository::get_duplicate_active_mappings( $mappings );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Landing Domain Router', 'kk-landing-pages-manager' ); ?></h1>
			<?php $this->render_notice(); ?>
			<?php if ( ! empty( $duplicates ) ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'Multiple active mappings handle the same address. Keep one active mapping per address and disable the others. Existing routing has not been changed.', 'kk-landing-pages-manager' ); ?></p>
					<ul>
						<?php foreach ( $duplicates as $group ) : ?>
							<li>
								<code><?php echo esc_html( KKLPM_Domain_Router_Matcher::normalize_mapping_value( $group[0]['type'], $group[0]['value'] ) ); ?></code>:
								<?php foreach ( $group as $index => $mapping ) : ?>
									<?php echo $index > 0 ? ', ' : ''; ?>
									<a href="<?php echo esc_url( self::get_edit_mapping_url( (int) $mapping['id'] ) ); ?>">
										<?php
										/* translators: %d: mapping ID. */
										printf( esc_html__( 'Mapping #%d', 'kk-landing-pages-manager' ), (int) $mapping['id'] );
										?>
									</a>
								<?php endforeach; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<?php if ( ! empty( $warnings ) ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'Some mapped pages have translations that are not ready as landing pages yet. For those languages, routed requests currently fall back to the mapped source page.', 'kk-landing-pages-manager' ); ?></p>
					<ul>
						<?php foreach ( $warnings as $warning ) : ?>
							<li><?php echo esc_html( $warning ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<h2 id="kklpm-mapping-form"><?php echo $edit_mapping ? esc_html__( 'Edit Mapping', 'kk-landing-pages-manager' ) : esc_html__( 'Add Mapping', 'kk-landing-pages-manager' ); ?></h2>
			<?php if ( $edit_mapping ) : ?>
				<p id="kklpm-mapping-context">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: mapping address (host or path), 2: target page title and ID. */
							esc_html__( 'Editing %1$s → %2$s.', 'kk-landing-pages-manager' ),
							'<code>' . esc_html( (string) $edit_mapping['value'] ) . '</code>',
							esc_html( $this->get_page_label( (int) $edit_mapping['page_id'] ) )
						),
						array( 'code' => array() )
					);
					?>
				</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kklpm_domain_router_save_mapping" />
				<input type="hidden" name="mapping_id" value="<?php echo $edit_mapping ? esc_attr( (string) $edit_mapping['id'] ) : '0'; ?>" />
				<?php wp_nonce_field( self::SAVE_NONCE_ACTION, self::SAVE_NONCE_NAME ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="kklpm-domain-type"><?php esc_html_e( 'Type', 'kk-landing-pages-manager' ); ?></label></th>
							<td>
								<select name="mapping[type]" id="kklpm-domain-type">
									<?php $value_hints = self::get_value_hints(); ?>
									<?php foreach ( KKLPM_Domain_Map_Repository::get_allowed_types() as $type ) : ?>
										<option value="<?php echo esc_attr( $type ); ?>" data-placeholder="<?php echo esc_attr( $value_hints[ $type ]['placeholder'] ?? '' ); ?>" data-hint="<?php echo esc_attr( $value_hints[ $type ]['hint'] ?? '' ); ?>" <?php selected( $form_mapping ? $form_mapping['type'] : 'subdomain', $type ); ?>>
											<?php echo esc_html( self::get_type_label( $type ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr<?php echo 'value' === $error_field ? ' class="form-invalid"' : ''; ?>>
							<th scope="row"><label for="kklpm-domain-value"><?php esc_html_e( 'Value', 'kk-landing-pages-manager' ); ?></label></th>
							<td>
								<input
									type="text"
									class="regular-text"
									name="mapping[value]"
									id="kklpm-domain-value"
									placeholder="promo.example.com"
									value="<?php echo esc_attr( $form_mapping ? $form_mapping['value'] : '' ); ?>"
									<?php if ( 'value' === $error_field ) : ?>
										aria-invalid="true" aria-describedby="kklpm-form-error" autofocus
									<?php elseif ( $edit_mapping && '' === $error_field ) : ?>
										autofocus
									<?php endif; ?>
								/>
								<p class="description" id="kklpm-domain-value-hint"><?php esc_html_e( 'Full hostname only, no http:// or https:// prefix and no path (e.g. promo.example.com) for subdomain/external mappings, or a path starting with / and no host (e.g. /promo) for subpath mappings.', 'kk-landing-pages-manager' ); ?></p>
							</td>
						</tr>
						<tr<?php echo 'page' === $error_field ? ' class="form-invalid"' : ''; ?>>
							<th scope="row"><label for="kklpm-domain-page"><?php esc_html_e( 'Landing Page', 'kk-landing-pages-manager' ); ?></label></th>
							<td>
								<?php
								$selected_page_id = $form_mapping ? (int) $form_mapping['page_id'] : 0;
								$warn_not_public  = self::is_valid_target_page( $selected_page_id ) && ! self::is_public_page( $selected_page_id );

								echo $this->get_page_select( $selected_page_id, 'page' === $error_field, $warn_not_public, $edit_mapping ? (int) $edit_mapping['page_id'] : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup escaped by wp_dropdown_pages(); attributes set by WP_HTML_Tag_Processor.
								?>
								<p id="kklpm-page-status-warning" class="description kklpm-page-status-warning"<?php echo $warn_not_public ? '' : ' hidden'; ?>>
									<?php esc_html_e( 'This page is not published: visitors get a "page not found" error until it is published.', 'kk-landing-pages-manager' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Active', 'kk-landing-pages-manager' ); ?></th>
							<td>
								<label for="kklpm-domain-active">
									<input
										type="checkbox"
										name="mapping[active]"
										id="kklpm-domain-active"
										value="1"
										<?php checked( ! $form_mapping || ! empty( $form_mapping['active'] ) ); ?>
									/>
									<?php esc_html_e( 'Enable this mapping', 'kk-landing-pages-manager' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Canonical', 'kk-landing-pages-manager' ); ?></th>
							<td>
								<label for="kklpm-domain-is-canonical">
									<input
										type="checkbox"
										name="mapping[is_canonical]"
										id="kklpm-domain-is-canonical"
										value="1"
										<?php checked( $form_mapping && ! empty( $form_mapping['is_canonical'] ) ); ?>
									/>
									<?php esc_html_e( 'Use this mapping as the canonical URL for its page', 'kk-landing-pages-manager' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Only one mapping per page can remain canonical; saving this one will unset the flag on the others.', 'kk-landing-pages-manager' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<p class="submit">
					<?php submit_button( $edit_mapping ? __( 'Update Mapping', 'kk-landing-pages-manager' ) : __( 'Add Mapping', 'kk-landing-pages-manager' ), 'primary', 'submit', false ); ?>
					<?php if ( $edit_mapping ) : ?>
						<a href="<?php echo esc_url( self::get_page_url() ); ?>" class="button"><?php esc_html_e( 'Cancel', 'kk-landing-pages-manager' ); ?></a>
					<?php endif; ?>
				</p>
			</form>

			<h2><?php esc_html_e( 'Existing Mappings', 'kk-landing-pages-manager' ); ?></h2>
			<?php if ( empty( $mappings ) ) : ?>
				<p><?php esc_html_e( 'No mappings configured yet.', 'kk-landing-pages-manager' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'ID', 'kk-landing-pages-manager' ); ?></th>
							<th><?php esc_html_e( 'Type', 'kk-landing-pages-manager' ); ?></th>
							<th><?php esc_html_e( 'Value', 'kk-landing-pages-manager' ); ?></th>
							<th><?php esc_html_e( 'Page', 'kk-landing-pages-manager' ); ?></th>
							<th><?php esc_html_e( 'Canonical', 'kk-landing-pages-manager' ); ?></th>
							<th><?php esc_html_e( 'Status', 'kk-landing-pages-manager' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'kk-landing-pages-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $mappings as $mapping ) : ?>
							<?php
							$row_classes = array();
							$is_editing  = $edit_mapping && (int) $edit_mapping['id'] === (int) $mapping['id'];

							if ( empty( $mapping['active'] ) ) {
								$row_classes[] = 'kklpm-mapping--inactive';
							}

							if ( $is_editing ) {
								$row_classes[] = 'kklpm-mapping--editing';
							}
							?>
							<tr<?php echo $row_classes ? ' class="' . esc_attr( implode( ' ', $row_classes ) ) . '"' : ''; ?><?php echo $is_editing ? ' aria-current="true"' : ''; ?>>
								<td><?php echo esc_html( (string) $mapping['id'] ); ?></td>
								<td><?php echo esc_html( self::get_type_label( (string) $mapping['type'] ) ); ?></td>
								<td><code><?php echo esc_html( (string) $mapping['value'] ); ?></code></td>
								<td>
									<?php echo esc_html( $this->get_page_label( (int) $mapping['page_id'] ) ); ?>
									<?php foreach ( self::get_page_badges( (int) $mapping['page_id'] ) as $page_badge ) : ?>
										<span class="kklpm-badge kklpm-badge--warning"><?php echo esc_html( $page_badge ); ?></span>
									<?php endforeach; ?>
								</td>
								<td><?php echo ! empty( $mapping['is_canonical'] ) ? esc_html__( 'Yes', 'kk-landing-pages-manager' ) : esc_html__( 'No', 'kk-landing-pages-manager' ); ?></td>
								<td>
									<?php if ( ! empty( $mapping['active'] ) ) : ?>
										<span class="kklpm-badge kklpm-badge--active"><?php esc_html_e( 'Active', 'kk-landing-pages-manager' ); ?></span>
									<?php else : ?>
										<span class="kklpm-badge kklpm-badge--inactive"><?php esc_html_e( 'Inactive', 'kk-landing-pages-manager' ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<a href="<?php echo esc_url( self::get_edit_mapping_url( (int) $mapping['id'] ) ); ?>"><?php esc_html_e( 'Edit mapping', 'kk-landing-pages-manager' ); ?></a>
									|
									<?php $kklpm_edit_page_url = self::get_edit_page_url( (int) $mapping['page_id'] ); ?>
									<?php if ( '' !== $kklpm_edit_page_url ) : ?>
										<a href="<?php echo esc_url( $kklpm_edit_page_url ); ?>">
											<?php esc_html_e( 'Edit page', 'kk-landing-pages-manager' ); ?>
										</a>
										|
									<?php endif; ?>
									<?php if ( ! empty( $mapping['active'] ) ) : ?>
										<?php
										/* translators: %s: mapping address (host or path). */
										$disable_confirmation = sprintf( __( 'Disable mapping %s? The landing page will stop responding at this address.', 'kk-landing-pages-manager' ), (string) $mapping['value'] );
										?>
										<a href="<?php echo esc_url( $this->get_row_action_url( 'kklpm_domain_router_toggle_mapping', (int) $mapping['id'] ) ); ?>" data-kklpm-confirm="<?php echo esc_attr( $disable_confirmation ); ?>">
											<?php esc_html_e( 'Disable', 'kk-landing-pages-manager' ); ?>
										</a>
									<?php else : ?>
										<a href="<?php echo esc_url( $this->get_row_action_url( 'kklpm_domain_router_toggle_mapping', (int) $mapping['id'] ) ); ?>">
											<?php esc_html_e( 'Enable', 'kk-landing-pages-manager' ); ?>
										</a>
									<?php endif; ?>
									|
									<a href="<?php echo esc_url( self::get_page_url( array( 'delete' => (int) $mapping['id'] ) ) ); ?>">
										<?php esc_html_e( 'Delete', 'kk-landing-pages-manager' ); ?>
									</a>
									|
									<a href="#" class="kklpm-copy-link" data-link="<?php echo esc_url( KKLPM_Domain_Router_Module::build_mapping_url( $mapping ) ); ?>" data-copied-label="<?php esc_attr_e( 'Copied!', 'kk-landing-pages-manager' ); ?>" data-copy-failed-label="<?php esc_attr_e( 'Copy failed', 'kk-landing-pages-manager' ); ?>">
										<?php esc_html_e( 'Copy link', 'kk-landing-pages-manager' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handles create/update submissions.
	 *
	 * @return void
	 */
	public function handle_save_action() {
		$this->assert_manage_capability();
		$this->verify_save_nonce();

		$mapping_id = isset( $_POST['mapping_id'] ) && is_scalar( $_POST['mapping_id'] ) ? absint( wp_unslash( $_POST['mapping_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above.
		$data       = $this->sanitize_mapping_input( self::read_posted_mapping() );
		$existing   = $mapping_id > 0 ? KKLPM_Domain_Map_Repository::get_mapping( $mapping_id ) : null;

		if ( $mapping_id > 0 && ! is_array( $existing ) ) {
			$this->redirect_with_notice( 'not_found' );
			return;
		}

		if ( $mapping_id > 0 ) {
			$data['lang'] = isset( $existing['lang'] ) ? (string) $existing['lang'] : '';
		}

		$validation_error = KKLPM_Domain_Router_Matcher::validate_mapping_value( $data['type'], $data['value'] );

		if ( null !== $validation_error ) {
			$this->reject_save( $mapping_id, $data, 'invalid_' . $validation_error );
			return;
		}

		if ( ! self::is_valid_target_page( $data['page_id'] ) ) {
			$this->reject_save( $mapping_id, $data, 'invalid_page' );
			return;
		}

		// A new mapping, or a new destination, must be a landing page; an existing destination is kept as it is.
		$keeps_destination = is_array( $existing ) && (int) $existing['page_id'] === $data['page_id'];

		if ( ! $keeps_destination && ! KKLPM_Landing_Page_Meta::is_enabled( $data['page_id'] ) ) {
			$this->reject_save( $mapping_id, $data, 'not_landing' );
			return;
		}

		$success = $mapping_id > 0
			? KKLPM_Domain_Map_Repository::update_mapping( $mapping_id, $data )
			: KKLPM_Domain_Map_Repository::insert_mapping( $data );

		if ( ! $success ) {
			$this->reject_save( $mapping_id, $data, $this->get_write_failure_notice() );
			return;
		}

		// The old address keeps the copies of the landing, the new one may hold an old page or a 404.
		$this->purge_mapping_caches( is_array( $existing ) ? array( $existing, $data ) : array( $data ) );

		$this->notice_args['kklpm_mapping'] = $mapping_id > 0 ? $mapping_id : (int) $success;
		$this->redirect_with_notice( $mapping_id > 0 ? 'updated' : 'created' );
	}

	/**
	 * Handles delete requests.
	 *
	 * @return void
	 */
	public function handle_delete_action() {
		$this->assert_manage_capability();
		$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$confirm = isset( $_POST['kklpm_confirm_delete'] ) ? sanitize_text_field( wp_unslash( $_POST['kklpm_confirm_delete'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified below before deletion.
		if ( 'POST' !== $method || '1' !== $confirm ) {
			wp_die( esc_html__( 'Invalid delete request.', 'kk-landing-pages-manager' ) );
		}
		$mapping_id = $this->verify_row_action_request( 'kklpm_domain_router_delete_mapping', true );

		$mapping = $mapping_id > 0 ? KKLPM_Domain_Map_Repository::get_mapping( $mapping_id ) : null;

		if ( null === $mapping ) {
			$this->redirect_with_notice( 'not_found' );
			return;
		}

		$deleted = KKLPM_Domain_Map_Repository::delete_mapping( $mapping_id );

		if ( $deleted ) {
			$this->purge_mapping_caches( array( $mapping ) );
		}

		$this->redirect_with_notice( $deleted ? 'deleted' : 'invalid' );
	}

	/**
	 * Handles active/inactive toggle requests.
	 *
	 * @return void
	 */
	public function handle_toggle_action() {
		$this->assert_manage_capability();
		$mapping_id = $this->verify_row_action_request( 'kklpm_domain_router_toggle_mapping' );
		$mapping    = KKLPM_Domain_Map_Repository::get_mapping( $mapping_id );

		if ( ! is_array( $mapping ) ) {
			$this->redirect_with_notice( 'not_found' );
			return;
		}

		$updated = KKLPM_Domain_Map_Repository::update_mapping(
			$mapping_id,
			array(
				'type'         => $mapping['type'],
				'value'        => $mapping['value'],
				'page_id'      => $mapping['page_id'],
				'active'       => empty( $mapping['active'] ) ? 1 : 0,
				'is_canonical' => empty( $mapping['is_canonical'] ) ? 0 : 1,
				'lang'         => $mapping['lang'],
			)
		);

		if ( ! $updated ) {
			$this->redirect_with_notice( $this->get_write_failure_notice() );
			return;
		}

		$this->purge_mapping_caches( array( $mapping ) );

		$this->notice_args['kklpm_mapping'] = $mapping_id;
		$this->redirect_with_notice( empty( $mapping['active'] ) ? 'enabled' : 'disabled' );
	}

	/**
	 * Clears the caching plugins and the addresses of the changed mappings, whatever the Caching setting says.
	 *
	 * Even when mapped addresses are not cached, the address of a new mapping may hold a copy of what it served
	 * before, and a disabled or deleted mapping leaves the copies of its landing. Mapping changes are rare.
	 *
	 * @param array<int, array<string, mixed>> $mappings Mappings before and after the change.
	 * @return void
	 */
	protected function purge_mapping_caches( array $mappings ) {
		$this->get_purger()->purge( KKLPM_Page_Cache_Purger::get_mapping_urls( $mappings ) );
	}

	/**
	 * Purger of the caching plugins.
	 *
	 * @return KKLPM_Page_Cache_Purger
	 */
	protected function get_purger() {
		return KKLPM_Page_Cache_Purger::shared();
	}

	/**
	 * Maps repository failures to actionable notices without exposing SQL errors.
	 *
	 * @return string
	 */
	protected function get_write_failure_notice() {
		$error = KKLPM_Domain_Map_Repository::get_last_write_error();

		if ( ! $error ) {
			return 'invalid';
		}

		if ( 'mapping_busy' === $error->get_error_code() ) {
			return 'busy';
		}

		$conflict = $error->get_error_data();

		if ( 'mapping_conflict' === $error->get_error_code() && is_array( $conflict ) && isset( $conflict['id'] ) ) {
			$this->notice_args['kklpm_conflict'] = (int) $conflict['id'];
			return 'conflict';
		}

		return 'invalid';
	}

	/**
	 * Redirects after a rejected save, keeping the submitted form and the edit mode.
	 *
	 * @param int    $mapping_id Mapping being edited, or zero for a new mapping.
	 * @param array  $data       Sanitized form fields.
	 * @param string $notice     Notice slug.
	 * @phpstan-param array{type: string, value: string, page_id: int, active: int, is_canonical: int, lang: string} $data
	 * @return void
	 */
	protected function reject_save( $mapping_id, array $data, $notice ) {
		$this->remember_failed_form( $mapping_id, $data );
		$this->redirect_with_notice( $notice );
	}

	/**
	 * Returns the form field that caused an error notice, if the notice is tied to one.
	 *
	 * @param string $notice Notice slug.
	 * @return string 'value', 'page' or an empty string.
	 */
	protected static function get_error_field( $notice ) {
		if ( 'invalid_page' === $notice || 'not_landing' === $notice ) {
			return 'page';
		}

		$value_notices = array( 'conflict', 'invalid_empty', 'invalid_scheme', 'invalid_host_format', 'invalid_path_format', 'invalid_root_path', 'invalid_control_chars', 'invalid_too_long' );

		return in_array( $notice, $value_notices, true ) ? 'value' : '';
	}

	/**
	 * Retains a rejected form for this user, without putting values in URLs.
	 *
	 * @param int   $mapping_id Mapping being edited, or zero for a new mapping.
	 * @param array $data       Sanitized form fields.
	 * @phpstan-param array{type: string, value: string, page_id: int, active: int, is_canonical: int, lang: string} $data
	 * @return void
	 */
	protected function remember_failed_form( $mapping_id, array $data ) {
		$token = wp_generate_password( 24, false, false );
		$key   = 'kklpm_form_' . get_current_user_id() . '_' . $token;

		$state = array(
			'mapping_id' => $mapping_id,
			'mapping'    => self::limit_form_draft( $data ),
		);

		if ( set_transient( $key, $state, 10 * MINUTE_IN_SECONDS ) ) {
			$this->notice_args['kklpm_form'] = $token;
		}

		if ( $mapping_id > 0 ) {
			$this->notice_args['edit'] = $mapping_id;
		}
	}

	/**
	 * Reads only the current user's rejected form for this mapping.
	 *
	 * @param int $mapping_id Mapping being edited, or zero for a new mapping.
	 * @return array|null
	 * @phpstan-return array{type: string, value: string, page_id: int, active: int, is_canonical: int, lang: string}|null
	 */
	protected function get_saved_form_mapping( $mapping_id ) {
		if ( ! isset( $_GET['kklpm_form'] ) || ! is_string( $_GET['kklpm_form'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only user-bound form recovery.
			return null;
		}

		$token = sanitize_text_field( wp_unslash( $_GET['kklpm_form'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only user-bound form recovery.

		if ( ! preg_match( '/^[a-zA-Z0-9]{24}$/', $token ) ) {
			return null;
		}

		$stored = get_transient( 'kklpm_form_' . get_current_user_id() . '_' . $token );

		if ( ! is_array( $stored ) || ! isset( $stored['mapping_id'], $stored['mapping'] ) || (int) $stored['mapping_id'] !== $mapping_id || ! is_array( $stored['mapping'] ) ) {
			return null;
		}

		return self::limit_form_draft( $this->sanitize_mapping_input( $stored['mapping'] ) );
	}

	/**
	 * Keeps in a rejected form only values within the contract of a mapping, so that no value refused for its
	 * content is stored: a type outside the allowed list, or a value with control characters or longer than a
	 * mapping can be, becomes empty. Other rejected values, such as a URL prefix or a malformed host, stay so the
	 * user can correct them; the error notice tells why an emptied field was refused.
	 *
	 * @param array $data Sanitized form fields.
	 * @phpstan-param array{type: string, value: string, page_id: int, active: int, is_canonical: int, lang: string} $data
	 * @return array
	 * @phpstan-return array{type: string, value: string, page_id: int, active: int, is_canonical: int, lang: string}
	 */
	protected static function limit_form_draft( array $data ) {
		if ( ! in_array( $data['type'], KKLPM_Domain_Map_Repository::get_allowed_types(), true ) ) {
			$data['type'] = '';
		}

		if ( preg_match( '/[\x00-\x1F\x7F]/', $data['value'] ) || mb_strlen( $data['value'] ) > KKLPM_Domain_Router_Matcher::MAX_VALUE_LENGTH ) {
			$data['value'] = '';
		}

		return $data;
	}

	/**
	 * Returns the translated label of a mapping type.
	 *
	 * @param string $type Mapping type (subdomain, subpath or external).
	 * @return string Translated label, or the raw type when it is unknown.
	 */
	public static function get_type_label( $type ) {
		$labels = array(
			'subdomain' => __( 'Subdomain', 'kk-landing-pages-manager' ),
			'subpath'   => __( 'Subpath', 'kk-landing-pages-manager' ),
			'external'  => __( 'External', 'kk-landing-pages-manager' ),
		);

		return isset( $labels[ $type ] ) ? $labels[ $type ] : (string) $type;
	}

	/**
	 * Editor URL of a mapped page, or an empty string when the page is missing, in the trash
	 * or not editable by the current user (get_edit_post_link() checks the edit_post capability).
	 *
	 * @param int $page_id Page ID.
	 * @return string
	 */
	protected static function get_edit_page_url( $page_id ) {
		if ( ! self::is_valid_target_page( $page_id ) ) {
			return '';
		}

		return (string) get_edit_post_link( $page_id, 'raw' );
	}

	/**
	 * Whether a mapping can target this page: an existing Page not in the trash, the same rule the router applies.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	protected static function is_valid_target_page( $page_id ) {
		$page = $page_id > 0 ? get_post( $page_id ) : null;

		return $page instanceof WP_Post && 'page' === $page->post_type && 'trash' !== $page->post_status;
	}

	/**
	 * Tells whether a page is published, so visitors can open it.
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	protected static function is_public_page( $page_id ) {
		return 'publish' === get_post_status( $page_id );
	}

	/**
	 * Builds the Landing Page select: only landing pages, plus the current destination of the mapping being edited
	 * even when it is no longer a landing page; status of unpublished pages and disabled landings in the label,
	 * data-public on each option, error and warning references on the select.
	 *
	 * Without any page to offer, a message with the "New landing page" link takes the place of the select: an empty
	 * include list would make wp_dropdown_pages() list every page.
	 *
	 * @param int  $selected_page_id Selected page ID, or zero.
	 * @param bool $has_error        Whether the page field caused the current error.
	 * @param bool $warn_not_public  Whether the not-public warning is visible.
	 * @param int  $current_page_id  Saved destination of the mapping being edited, or zero.
	 * @return string
	 */
	protected function get_page_select( $selected_page_id, $has_error, $warn_not_public, $current_page_id = 0 ) {
		$landing_ids = KKLPM_Landing_Page_Meta::get_enabled_page_ids();
		$page_ids    = $landing_ids;

		if ( $current_page_id > 0 && self::is_valid_target_page( $current_page_id ) && ! in_array( $current_page_id, $page_ids, true ) ) {
			$page_ids[] = $current_page_id;
		}

		$add_status = static function ( $title, $page ) use ( $landing_ids ) {
			if ( ! $page instanceof WP_Post ) {
				return $title;
			}

			$labels = array();

			if ( 'publish' !== $page->post_status ) {
				$status   = get_post_status_object( $page->post_status );
				$labels[] = $status ? $status->label : $page->post_status;
			}

			if ( ! in_array( (int) $page->ID, $landing_ids, true ) ) {
				$labels[] = __( 'Landing disabled', 'kk-landing-pages-manager' );
			}

			if ( ! $labels ) {
				return $title;
			}

			/* translators: 1: page title, 2: comma-separated notes such as Draft, Private or Landing disabled. */
			return sprintf( __( '%1$s (%2$s)', 'kk-landing-pages-manager' ), $title, implode( ', ', $labels ) );
		};

		$page_select = '';

		if ( $page_ids ) {
			// The walker escapes the filtered title.
			add_filter( 'list_pages', $add_status, 10, 2 );
			$page_select = wp_dropdown_pages(
				array(
					'name'              => 'mapping[page_id]',
					'id'                => 'kklpm-domain-page',
					'show_option_none'  => esc_html__( 'Select a page', 'kk-landing-pages-manager' ),
					'option_none_value' => '0',
					'selected'          => absint( $selected_page_id ),
					'include'           => array_map( 'absint', $page_ids ),
					'post_status'       => array( 'publish', 'draft', 'private' ),
					'echo'              => 0,
				)
			);
			remove_filter( 'list_pages', $add_status, 10 );
		}

		if ( '' === $page_select ) {
			return self::get_no_landing_pages_message();
		}

		$tags = new WP_HTML_Tag_Processor( $page_select );

		if ( ! $tags->next_tag( array( 'tag_name' => 'select' ) ) ) {
			return $page_select;
		}

		$described_by = array();

		if ( $has_error ) {
			$described_by[] = 'kklpm-form-error';
			$tags->set_attribute( 'aria-invalid', 'true' );
			$tags->set_attribute( 'autofocus', true );
		}

		if ( $warn_not_public ) {
			$described_by[] = 'kklpm-page-status-warning';
		}

		if ( $described_by ) {
			$tags->set_attribute( 'aria-describedby', implode( ' ', $described_by ) );
		}

		while ( $tags->next_tag( array( 'tag_name' => 'option' ) ) ) {
			$option_page_id = absint( (string) $tags->get_attribute( 'value' ) );

			if ( $option_page_id > 0 ) {
				$tags->set_attribute( 'data-public', self::is_public_page( $option_page_id ) ? '1' : '0' );
			}
		}

		return $tags->get_updated_html();
	}

	/**
	 * Message shown instead of the Landing Page select when there is no landing page to offer.
	 *
	 * @return string
	 */
	protected static function get_no_landing_pages_message() {
		$message = esc_html__( 'There are no landing pages yet. Create a page with Landing Page enabled, then come back to map it.', 'kk-landing-pages-manager' );

		if ( KKLPM_Landing_Page_Module::can_create_landing() ) {
			$message .= sprintf(
				' <a href="%1$s">%2$s</a>',
				esc_url( KKLPM_Landing_Page_Module::get_new_landing_url() ),
				esc_html__( 'New landing page', 'kk-landing-pages-manager' )
			);
		}

		return '<input type="hidden" name="mapping[page_id]" value="0" /><p class="description" id="kklpm-domain-page">' . $message . '</p>';
	}

	/**
	 * Returns the badges shown next to a mapped page: its status when not published, and a disabled landing.
	 *
	 * @param int $page_id Page ID.
	 * @return string[] Translated labels.
	 */
	protected static function get_page_badges( $page_id ) {
		$page = $page_id > 0 ? get_post( $page_id ) : null;

		if ( ! $page instanceof WP_Post ) {
			return array();
		}

		$badges = array();

		if ( 'publish' !== $page->post_status ) {
			$status   = get_post_status_object( $page->post_status );
			$badges[] = $status ? (string) $status->label : $page->post_status;
		}

		if ( ! KKLPM_Landing_Page_Meta::is_enabled( $page_id ) ) {
			$badges[] = __( 'Landing disabled', 'kk-landing-pages-manager' );
		}

		return $badges;
	}

	/**
	 * Reads the mapping fields of the save form one by one, each sanitized where it is read; other keys are ignored.
	 * A field that is not scalar is left out, so sanitize_mapping_input() turns it into an empty value.
	 *
	 * Call only after verify_save_nonce().
	 *
	 * @return array<string, int|string>
	 */
	protected static function read_posted_mapping() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The caller verifies the save nonce first.
		if ( ! isset( $_POST['mapping'] ) || ! is_array( $_POST['mapping'] ) ) {
			return array();
		}

		$input = array(
			'active'       => empty( $_POST['mapping']['active'] ) ? 0 : 1,
			'is_canonical' => empty( $_POST['mapping']['is_canonical'] ) ? 0 : 1,
		);

		if ( isset( $_POST['mapping']['type'] ) && is_scalar( $_POST['mapping']['type'] ) ) {
			$input['type'] = sanitize_key( (string) wp_unslash( $_POST['mapping']['type'] ) );
		}

		if ( isset( $_POST['mapping']['value'] ) && is_scalar( $_POST['mapping']['value'] ) ) {
			// Decode first: sanitize_text_field() strips percent-encoded octets, which would turn /citt%C3%A0 into /citt.
			$input['value'] = sanitize_text_field( rawurldecode( (string) wp_unslash( $_POST['mapping']['value'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by sanitize_text_field() on this line, after the decoding it must follow.
		}

		if ( isset( $_POST['mapping']['page_id'] ) && is_scalar( $_POST['mapping']['page_id'] ) ) {
			// Not absint(): a negative ID must stay invalid instead of turning into another page.
			$input['page_id'] = (int) sanitize_text_field( (string) wp_unslash( $_POST['mapping']['page_id'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $input;
	}

	/**
	 * Sanitizes mapping input coming from the admin form.
	 *
	 * @param array<string, mixed> $input Raw input array.
	 * @return array{type: string, value: string, page_id: int, active: int, is_canonical: int, lang: string}
	 */
	public function sanitize_mapping_input( array $input ) {
		// Non-scalar fields are malformed: they become empty values that validation rejects, never "Array" or ID 1.
		$type    = isset( $input['type'] ) && is_scalar( $input['type'] ) ? (string) $input['type'] : '';
		$value   = isset( $input['value'] ) && is_scalar( $input['value'] ) ? (string) $input['value'] : '';
		$page_id = isset( $input['page_id'] ) && is_scalar( $input['page_id'] ) ? (int) $input['page_id'] : 0;

		return array(
			'type'         => sanitize_key( $type ),
			// Decode first: sanitize_text_field() strips percent-encoded octets, which would turn /citt%C3%A0 into /citt.
			'value'        => sanitize_text_field( rawurldecode( $value ) ),
			'page_id'      => $page_id,
			'active'       => empty( $input['active'] ) ? 0 : 1,
			'is_canonical' => empty( $input['is_canonical'] ) ? 0 : 1,
			'lang'         => '',
		);
	}

	/**
	 * Renders a settings-page notice based on the last action result.
	 *
	 * @return void
	 */
	protected function render_notice() {
		$notice = isset( $_GET['kklpm_notice'] ) && is_string( $_GET['kklpm_notice'] ) ? sanitize_key( wp_unslash( $_GET['kklpm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only query arg.

		if ( '' === $notice ) {
			return;
		}

		if ( 'conflict' === $notice ) {
			$conflict_id = isset( $_GET['kklpm_conflict'] ) && is_scalar( $_GET['kklpm_conflict'] ) ? absint( wp_unslash( $_GET['kklpm_conflict'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only mapping reference.
			$conflict    = KKLPM_Domain_Map_Repository::get_mapping( $conflict_id );

			if ( $conflict ) {
				?>
				<div class="notice notice-error" id="kklpm-form-error"><p>
					<?php
					/* translators: 1: address, 2: mapping ID. */
					printf( esc_html__( 'Address "%1$s" is already handled by active mapping #%2$d.', 'kk-landing-pages-manager' ), esc_html( $conflict['value'] ), (int) $conflict_id );
					?>
					<a href="<?php echo esc_url( self::get_edit_mapping_url( $conflict_id ) ); ?>"><?php esc_html_e( 'Edit existing mapping', 'kk-landing-pages-manager' ); ?></a>
				</p></div>
				<?php
				return;
			}
		}

		$route_messages = array(
			/* translators: %s: mapping address (host or path). */
			'created'  => __( 'Mapping %s created.', 'kk-landing-pages-manager' ),
			/* translators: %s: mapping address (host or path). */
			'updated'  => __( 'Mapping %s updated.', 'kk-landing-pages-manager' ),
			/* translators: %s: mapping address (host or path). */
			'enabled'  => __( 'Mapping %s enabled.', 'kk-landing-pages-manager' ),
			/* translators: %s: mapping address (host or path). */
			'disabled' => __( 'Mapping %s disabled.', 'kk-landing-pages-manager' ),
		);

		if ( isset( $route_messages[ $notice ] ) ) {
			$saved_id = isset( $_GET['kklpm_mapping'] ) && is_string( $_GET['kklpm_mapping'] ) ? absint( wp_unslash( $_GET['kklpm_mapping'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only mapping reference.
			$saved    = $saved_id > 0 ? KKLPM_Domain_Map_Repository::get_mapping( $saved_id ) : null;

			if ( is_array( $saved ) ) {
				?>
				<div class="notice notice-success"><p><?php echo wp_kses( sprintf( esc_html( $route_messages[ $notice ] ), '<code>' . esc_html( (string) $saved['value'] ) . '</code>' ), array( 'code' => array() ) ); ?></p></div>
				<?php
				return;
			}
		}

		$messages = array(
			'created'               => __( 'Mapping created.', 'kk-landing-pages-manager' ),
			'updated'               => __( 'Mapping updated.', 'kk-landing-pages-manager' ),
			'enabled'               => __( 'Mapping enabled.', 'kk-landing-pages-manager' ),
			'disabled'              => __( 'Mapping disabled.', 'kk-landing-pages-manager' ),
			'deleted'               => __( 'Mapping deleted.', 'kk-landing-pages-manager' ),
			'not_found'             => __( 'The mapping no longer exists. It may have been deleted in the meantime; reload the list and try again.', 'kk-landing-pages-manager' ),
			'invalid'               => __( 'Unable to save the mapping. Check the submitted values.', 'kk-landing-pages-manager' ),
			'invalid_empty'         => __( 'The Value field cannot be empty.', 'kk-landing-pages-manager' ),
			'invalid_scheme'        => __( 'Value must not include a URL scheme (http:// or https://). Enter just the host (e.g. promo.example.com) or the path (e.g. /promo).', 'kk-landing-pages-manager' ),
			'invalid_host_format'   => __( 'Value is not a valid hostname. Use letters, digits, hyphens and dots, as in promo.example.com.', 'kk-landing-pages-manager' ),
			'invalid_path_format'   => __( 'Subpath values must not include a query string (?) or a fragment (#). Enter only the path (e.g. /promo).', 'kk-landing-pages-manager' ),
			'invalid_root_path'     => __( 'The root path (/) cannot be mapped: it would replace the front page on every host. To use a landing page as the front page, set it in Settings > Reading.', 'kk-landing-pages-manager' ),
			'invalid_control_chars' => __( 'Value contains control characters, which are not allowed in a host or path.', 'kk-landing-pages-manager' ),
			'invalid_too_long'      => __( 'Value is too long. Enter at most 255 characters.', 'kk-landing-pages-manager' ),
			'invalid_page'          => __( 'Select an existing page that is not in the trash.', 'kk-landing-pages-manager' ),
			'not_landing'           => __( 'Select a landing page. To use another page, enable Landing Page in its editor first.', 'kk-landing-pages-manager' ),
			'conflict'              => __( 'This address is already handled by another active mapping. Reload the list and check the existing mappings.', 'kk-landing-pages-manager' ),
			'busy'                  => __( 'Another mapping change is in progress or the write lock is unavailable. Please try again.', 'kk-landing-pages-manager' ),
		);

		if ( ! isset( $messages[ $notice ] ) ) {
			return;
		}

		$is_error = 0 === strpos( $notice, 'invalid' ) || in_array( $notice, array( 'not_found', 'conflict', 'busy' ), true );
		?>
		<div class="<?php echo esc_attr( $is_error ? 'notice notice-error' : 'notice notice-success' ); ?>"<?php echo $is_error ? ' id="kklpm-form-error"' : ''; ?>><p><?php echo esc_html( $messages[ $notice ] ); ?></p></div>
		<?php
	}

	/**
	 * Returns the mapping being edited, if any.
	 *
	 * @return KKLPMMappingRow|null
	 */
	protected function get_current_edit_mapping() {
		$edit_id = isset( $_GET['edit'] ) && is_scalar( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only query arg.

		if ( $edit_id <= 0 ) {
			return null;
		}

		return KKLPM_Domain_Map_Repository::get_mapping( $edit_id );
	}

	/**
	 * Returns a human-readable label for the mapped page.
	 *
	 * @param int $page_id Page ID.
	 * @return string
	 */
	protected function get_page_label( $page_id ) {
		$page = $page_id > 0 ? get_post( $page_id ) : null;

		if ( ! $page instanceof WP_Post ) {
			return __( 'Missing page', 'kk-landing-pages-manager' );
		}

		return sprintf(
			/* translators: 1: page title, 2: page ID. */
			__( '%1$s (#%2$d)', 'kk-landing-pages-manager' ),
			$page->post_title,
			$page->ID
		);
	}

	/**
	 * Builds admin-warning lines for mapped pages with incomplete translation landing setup.
	 *
	 * @param array $mappings Mapping rows.
	 * @phpstan-param list<KKLPMMappingRow> $mappings
	 * @return string[]
	 */
	protected function get_translation_gap_warnings_for_mappings( array $mappings ) {
		$page_ids = array();
		$warnings = array();

		foreach ( $mappings as $mapping ) {
			if ( empty( $mapping['page_id'] ) ) {
				continue;
			}

			$page_ids[] = (int) $mapping['page_id'];
		}

		$page_ids = array_values( array_unique( array_filter( $page_ids ) ) );

		foreach ( $page_ids as $page_id ) {
			$gaps = KKLPM_Landing_Page_Meta::get_translation_landing_gaps( $page_id );

			if ( empty( $gaps ) ) {
				continue;
			}

			$warnings[] = sprintf(
				/* translators: 1: mapped page label, 2: translation gap summary. */
				__( '%1$s: %2$s', 'kk-landing-pages-manager' ),
				$this->get_page_label( $page_id ),
				$this->format_translation_gap_summary( $gaps )
			);
		}

		return $warnings;
	}

	/**
	 * Formats translation-gap details for admin warnings.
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

	/**
	 * Builds a row-action URL with nonce protection.
	 *
	 * @param string $action    Admin-post action.
	 * @param int    $mapping_id Mapping ID.
	 * @return string
	 */
	protected function get_row_action_url( $action, $mapping_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'     => $action,
					'mapping_id' => $mapping_id,
				),
				admin_url( 'admin-post.php' )
			),
			$action . ':' . $mapping_id,
			self::ACTION_NONCE_NAME
		);
	}

	/**
	 * Redirects back to the settings page with a notice.
	 *
	 * @param string $notice Notice slug.
	 * @return void
	 */
	protected function redirect_with_notice( $notice ) {
		$redirect_url = self::get_page_url(
			array_merge(
				$this->notice_args,
				array(
					'kklpm_notice' => sanitize_key( $notice ),
				)
			)
		);

		// WP_UnitTestCase bootstraps can emit output before admin-post handlers run,
		// so skip the redirect when headers are no longer writable.
		if ( headers_sent() ) {
			return;
		}

		wp_safe_redirect( $redirect_url );
	}

	/**
	 * Builds the URL that opens a mapping in the form, scrolled to the form.
	 *
	 * @param int $mapping_id Mapping ID.
	 * @return string
	 */
	public static function get_edit_mapping_url( $mapping_id ) {
		return self::get_page_url( array( 'edit' => (int) $mapping_id ) ) . '#kklpm-mapping-form';
	}

	/**
	 * Builds the settings page URL with optional query arguments.
	 *
	 * @param array<string, string|int> $args Optional query arguments.
	 * @return string
	 */
	public static function get_page_url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::PAGE_SLUG,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Ensures the current user can manage router mappings.
	 *
	 * @return void
	 */
	protected function assert_manage_capability() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage domain router mappings.', 'kk-landing-pages-manager' ) );
		}
	}

	/**
	 * Verifies the save form nonce.
	 *
	 * @return void
	 */
	protected function verify_save_nonce() {
		$nonce = isset( $_POST[ self::SAVE_NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::SAVE_NONCE_NAME ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verification method.

		if ( ! wp_verify_nonce( $nonce, self::SAVE_NONCE_ACTION ) ) {
			wp_die( esc_html__( 'Invalid save request.', 'kk-landing-pages-manager' ) );
		}
	}

	/**
	 * Renders a read-only confirmation before deleting a mapping.
	 *
	 * @param int $mapping_id Mapping ID.
	 * @return void
	 */
	protected function render_delete_confirmation( $mapping_id ) {
		$mapping = KKLPM_Domain_Map_Repository::get_mapping( $mapping_id );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Delete mapping', 'kk-landing-pages-manager' ); ?></h1>
			<?php if ( null === $mapping ) : ?>
				<p><?php esc_html_e( 'Mapping not found.', 'kk-landing-pages-manager' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Delete this mapping? This cannot be undone. The landing page and its content will be kept.', 'kk-landing-pages-manager' ); ?></p>
				<p><code><?php echo esc_html( $mapping['value'] ); ?></code> &rarr; <?php echo esc_html( $this->get_page_label( (int) $mapping['page_id'] ) ); ?></p>
				<form id="kklpm-delete-confirmation" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kklpm_domain_router_delete_mapping" />
					<input type="hidden" name="mapping_id" value="<?php echo esc_attr( (string) $mapping_id ); ?>" />
					<?php wp_nonce_field( 'kklpm_domain_router_delete_mapping:' . $mapping_id, self::ACTION_NONCE_NAME ); ?>
					<p><button type="submit" name="kklpm_confirm_delete" value="1" class="button button-primary"><?php esc_html_e( 'Delete mapping', 'kk-landing-pages-manager' ); ?></button></p>
				</form>
			<?php endif; ?>
			<p><a class="button" href="<?php echo esc_url( self::get_page_url() ); ?>"><?php esc_html_e( 'Cancel', 'kk-landing-pages-manager' ); ?></a></p>
		</div>
		<?php
	}

	/**
	 * Verifies a nonce-protected row action request and returns the mapping ID.
	 *
	 * @param string $action    Expected action.
	 * @param bool   $post_only Whether to read only POST data.
	 *
	 * @return int
	 */
	protected function verify_row_action_request( $action, $post_only = false ) {
		// phpcs:disable WordPress.Security.NonceVerification -- The nonce read here is verified below.
		if ( $post_only ) {
			$mapping_id = isset( $_POST['mapping_id'] ) && is_scalar( $_POST['mapping_id'] ) ? absint( wp_unslash( $_POST['mapping_id'] ) ) : 0;
			$nonce      = isset( $_POST[ self::ACTION_NONCE_NAME ] ) && is_string( $_POST[ self::ACTION_NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::ACTION_NONCE_NAME ] ) ) : '';
		} else {
			$mapping_id = isset( $_REQUEST['mapping_id'] ) && is_scalar( $_REQUEST['mapping_id'] ) ? absint( wp_unslash( $_REQUEST['mapping_id'] ) ) : 0;
			$nonce      = isset( $_REQUEST[ self::ACTION_NONCE_NAME ] ) && is_string( $_REQUEST[ self::ACTION_NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ self::ACTION_NONCE_NAME ] ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification

		if ( ! wp_verify_nonce( $nonce, $action . ':' . $mapping_id ) ) {
			wp_die( esc_html__( 'Invalid action request.', 'kk-landing-pages-manager' ) );
		}

		return $mapping_id;
	}
}
