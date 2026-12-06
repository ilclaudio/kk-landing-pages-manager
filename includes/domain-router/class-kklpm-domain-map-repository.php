<?php
/**
 * Repository for landing page domain mappings.
 *
 * @package LandingPageManager
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles database persistence for landing page routing rules.
 *
 * @phpstan-type KKLPMMappingRow array{id: string, type: string, value: string, page_id: string, active: string, is_canonical: string, lang: string|null}
 * @phpstan-type KKLPMMappingData array<string, mixed>
 * @phpstan-type KKLPMPreparedMapping array{type: string, value: string, page_id: int, active: int, is_canonical: int, lang: string|null}
 */
class KKLPM_Domain_Map_Repository {

	/**
	 * Supported mapping types for Step 2 exact-match routing.
	 *
	 * @var string[]
	 */
	const ALLOWED_TYPES = array( 'subdomain', 'subpath', 'external' );

	/**
	 * Details of the most recent rejected write, for the admin feedback.
	 *
	 * @var WP_Error|null
	 */
	protected static $last_write_error = null;

	/**
	 * Returns the last write error without changing the existing CRUD return types.
	 *
	 * @return WP_Error|null
	 */
	public static function get_last_write_error() {
		return self::$last_write_error;
	}

	/**
	 * Get all supported mapping types.
	 *
	 * @return string[]
	 */
	public static function get_allowed_types() {
		return self::ALLOWED_TYPES;
	}

	/**
	 * Get the custom table name.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;

		return $wpdb->prefix . 'kklpm_landing_domain_map';
	}

	/**
	 * Get the charset/collation string for table creation.
	 *
	 * @return string
	 */
	public static function get_charset_collate() {
		global $wpdb;

		return $wpdb->get_charset_collate();
	}

	/**
	 * Create or update the domain mapping table.
	 *
	 * @return void
	 */
	public static function create_table() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( self::get_create_table_sql() );
	}

	/**
	 * Build the SQL used by dbDelta to create the domain mapping table.
	 *
	 * @return string
	 */
	public static function get_create_table_sql() {
		$table_name      = self::get_table_name();
		$charset_collate = self::get_charset_collate();

		return "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(20) NOT NULL,
			value varchar(255) NOT NULL,
			page_id bigint(20) unsigned NOT NULL,
			active tinyint(1) NOT NULL DEFAULT 1,
			is_canonical tinyint(1) NOT NULL DEFAULT 0,
			lang varchar(20) NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY type_value (type, value(191)),
			KEY page_id (page_id),
			KEY active (active),
			KEY page_active_canonical (page_id, active, is_canonical)
		) {$charset_collate};";
	}

	/**
	 * Insert a new mapping row.
	 *
	 * @param array $data Mapping data.
	 * @phpstan-param KKLPMMappingData $data
	 * @return int|false
	 */
	public static function insert_mapping( array $data ) {
		return self::save_mapping( 0, $data );
	}

	/**
	 * Update an existing mapping row.
	 *
	 * Returns false when the mapping does not exist, so a stale ID never reports
	 * success nor clears the canonical flag of the page's other mappings. Saving
	 * unchanged values on an existing mapping (0 affected rows) is a success.
	 *
	 * @param int   $id   Mapping ID.
	 * @param array $data Mapping data.
	 * @phpstan-param KKLPMMappingData $data
	 * @return bool
	 */
	public static function update_mapping( $id, array $data ) {
		if ( $id <= 0 ) {
			self::$last_write_error = null;
			return false;
		}

		return false !== self::save_mapping( $id, $data );
	}

	/**
	 * Serializes check-and-write operations on this site's mapping table.
	 *
	 * GET_LOCK is connection-scoped and does not commit the caller's transaction.
	 * Refuse the write if the lock is unavailable; never bypass the conflict check.
	 * Direct SQL writes outside this repository do not participate in this lock.
	 *
	 * @param int   $id   Existing ID, or zero for an insert.
	 * @param array $data Mapping data.
	 * @phpstan-param KKLPMMappingData $data
	 * @return int|false
	 */
	protected static function save_mapping( $id, array $data ) {
		global $wpdb;

		self::$last_write_error = null;
		$prepared               = self::prepare_mapping_data( $data );

		if ( empty( $prepared ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Scope server-wide advisory locks to the actual database and table.
		$database = $wpdb->get_var( 'SELECT DATABASE()' );

		if ( ! is_string( $database ) || '' === $database ) {
			return false;
		}

		$lock_name = 'kklpm_mapping_' . md5( $database . ':' . self::get_table_name() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize administrative writes, not frontend requests.
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) );

		if ( '1' !== (string) $locked ) {
			self::$last_write_error = new WP_Error( 'mapping_busy', __( 'Another mapping change is in progress or the write lock is unavailable. Please try again.', 'kk-landing-pages-manager' ) );
			return false;
		}

		try {
			if ( $id > 0 && null === self::get_mapping( $id ) ) {
				return false;
			}

			if ( ! empty( $prepared['active'] ) ) {
				$mappings = self::get_active_mappings();

				if ( '' !== $wpdb->last_error ) {
					return false;
				}

				$key = self::get_address_key( $prepared );

				foreach ( $mappings as $mapping ) {
					if ( (int) $mapping['id'] !== $id && self::get_address_key( $mapping ) === $key ) {
						self::$last_write_error = new WP_Error( 'mapping_conflict', __( 'This address is already handled by another active mapping.', 'kk-landing-pages-manager' ), $mapping );
						return false;
					}
				}
			}

			if ( $id > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional repository write for plugin-owned table.
				$result = $wpdb->update( self::get_table_name(), $prepared, array( 'id' => $id ), array( '%s', '%s', '%d', '%d', '%d', '%s' ), array( '%d' ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Intentional repository write for plugin-owned table.
				$result = $wpdb->insert( self::get_table_name(), $prepared, array( '%s', '%s', '%d', '%d', '%d', '%s' ) );
				$id     = $result ? (int) $wpdb->insert_id : 0;
			}

			if ( false === $result || $id <= 0 ) {
				return false;
			}

			if ( ! empty( $prepared['is_canonical'] ) ) {
				self::clear_other_canonical_mappings( $prepared['page_id'], $id );
			}

			return $id;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Always release this connection's administrative lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	/**
	 * Groups existing active duplicates for warnings without changing their data.
	 *
	 * @param array $mappings Rows already loaded by the admin screen.
	 * @phpstan-param list<KKLPMMappingRow> $mappings
	 * @return array
	 * @phpstan-return list<list<KKLPMMappingRow>>
	 */
	public static function get_duplicate_active_mappings( array $mappings ) {
		$groups = array();

		foreach ( $mappings as $mapping ) {
			$key = self::get_address_key( $mapping );

			if ( ! empty( $mapping['active'] ) && '' !== $key ) {
				$groups[ $key ][] = $mapping;
			}
		}

		return array_values( array_filter( $groups, static fn( $group ) => count( $group ) > 1 ) );
	}

	/**
	 * Shares the runtime normalizer and keeps path case significant.
	 *
	 * @param array $mapping Mapping type and value.
	 * @phpstan-param array{type: string, value: string} $mapping
	 * @return string
	 */
	protected static function get_address_key( array $mapping ) {
		$type = $mapping['type'];

		if ( ! self::is_allowed_type( $type ) ) {
			return '';
		}

		$group = 'subpath' === $type ? 'path:' : 'host:';

		return $group . KKLPM_Domain_Router_Matcher::normalize_mapping_value( $type, $mapping['value'] );
	}

	/**
	 * Delete a mapping row.
	 *
	 * @param int $id Mapping ID.
	 * @return bool False on database error or when no row was deleted.
	 */
	public static function delete_mapping( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional repository delete for plugin-owned table.
		$result = $wpdb->delete(
			self::get_table_name(),
			array( 'id' => (int) $id ),
			array( '%d' )
		);

		return false !== $result && $result > 0;
	}

	/**
	 * Get a single mapping row by ID.
	 *
	 * @param int $id Mapping ID.
	 * @return KKLPMMappingRow|null
	 */
	public static function get_mapping( $id ) {
		global $wpdb;
		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Intentional repository read for plugin-owned table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
				(int) $id
			),
			ARRAY_A
		);

		return self::to_mapping_row( $row );
	}

	/**
	 * Get all mappings, including inactive ones.
	 *
	 * @return list<KKLPMMappingRow>
	 */
	public static function get_all_mappings() {
		global $wpdb;
		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional repository read for plugin-owned table name.
		$rows = $wpdb->get_results(
			"SELECT * FROM {$table_name} ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
			ARRAY_A
		);

		return self::to_mapping_rows( $rows );
	}

	/**
	 * Get all active mappings.
	 *
	 * @return list<KKLPMMappingRow>
	 */
	public static function get_active_mappings() {
		global $wpdb;
		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional repository read for plugin-owned table name.
		$rows = $wpdb->get_results(
			"SELECT * FROM {$table_name} WHERE active = 1 ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
			ARRAY_A
		);

		return self::to_mapping_rows( $rows );
	}

	/**
	 * Get all active mappings for a specific page.
	 *
	 * @param int $page_id Page ID.
	 * @return list<KKLPMMappingRow>
	 */
	public static function get_active_mappings_for_page( $page_id ) {
		global $wpdb;
		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional repository read for plugin-owned table name.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE page_id = %d AND active = 1 ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
				(int) $page_id
			),
			ARRAY_A
		);

		return self::to_mapping_rows( $rows );
	}

	/**
	 * Get the active canonical mapping for a page, if one exists.
	 *
	 * @param int $page_id Page ID.
	 * @return KKLPMMappingRow|null
	 */
	public static function get_canonical_mapping_for_page( $page_id ) {
		global $wpdb;
		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Intentional repository read for plugin-owned table name.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE page_id = %d AND active = 1 AND is_canonical = 1 ORDER BY id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
				(int) $page_id
			),
			ARRAY_A
		);

		return self::to_mapping_row( $row );
	}

	/**
	 * Find active candidate mappings for a request's host and path in a single query.
	 *
	 * Matches `subdomain` and `external` mappings against the host and `subpath`
	 * mappings against the path, all in one round-trip.
	 *
	 * @param string $normalized_host Normalized request host.
	 * @param string $normalized_path Normalized request path.
	 * @return list<KKLPMMappingRow>
	 */
	public static function find_request_candidates( $normalized_host, $normalized_path ) {
		global $wpdb;
		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional repository read for plugin-owned table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE active = 1 AND ( ( type = 'subdomain' AND value = %s ) OR ( type = 'external' AND value = %s ) OR ( type = 'subpath' AND value = %s ) ) ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
				(string) $normalized_host,
				(string) $normalized_host,
				(string) $normalized_path
			),
			ARRAY_A
		);

		return self::to_mapping_rows( $rows );
	}

	/**
	 * Builds typed mapping rows from a database result.
	 *
	 * @param mixed $rows Database rows (ARRAY_A).
	 * @return list<KKLPMMappingRow>
	 */
	protected static function to_mapping_rows( $rows ) {
		$mappings = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$mapping = self::to_mapping_row( $row );

			if ( null !== $mapping ) {
				$mappings[] = $mapping;
			}
		}

		return $mappings;
	}

	/**
	 * Builds a typed mapping row from a database row.
	 *
	 * $wpdb returns every column as a string and an empty `lang` as null: the values are kept as they are.
	 *
	 * @param mixed $row Database row (ARRAY_A).
	 * @return KKLPMMappingRow|null
	 */
	protected static function to_mapping_row( $row ) {
		if ( ! is_array( $row ) ) {
			return null;
		}

		return array(
			'id'           => self::column_string( $row, 'id' ),
			'type'         => self::column_string( $row, 'type' ),
			'value'        => self::column_string( $row, 'value' ),
			'page_id'      => self::column_string( $row, 'page_id' ),
			'active'       => self::column_string( $row, 'active' ),
			'is_canonical' => self::column_string( $row, 'is_canonical' ),
			'lang'         => isset( $row['lang'] ) ? self::column_string( $row, 'lang' ) : null,
		);
	}

	/**
	 * Reads a column of a database row as a string.
	 *
	 * @param array<mixed> $row Database row.
	 * @param string       $key Column name.
	 * @return string
	 */
	protected static function column_string( array $row, $key ) {
		return isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? (string) $row[ $key ] : '';
	}

	/**
	 * Normalize mapping data before persistence.
	 *
	 * @param array $data Raw mapping data.
	 * @phpstan-param KKLPMMappingData $data
	 * @return KKLPMPreparedMapping|array{}
	 */
	protected static function prepare_mapping_data( array $data ) {
		$type = isset( $data['type'] ) ? sanitize_key( $data['type'] ) : '';

		if ( ! self::is_allowed_type( $type ) ) {
			return array();
		}

		$lang    = isset( $data['lang'] ) ? sanitize_text_field( (string) $data['lang'] ) : '';
		$value   = KKLPM_Domain_Router_Matcher::normalize_mapping_value(
			$type,
			isset( $data['value'] ) ? (string) $data['value'] : ''
		);
		$page_id = isset( $data['page_id'] ) ? (int) $data['page_id'] : 0;

		if ( '' === $value || 0 >= $page_id ) {
			return array();
		}

		return array(
			'type'         => $type,
			'value'        => $value,
			'page_id'      => $page_id,
			'active'       => empty( $data['active'] ) ? 0 : 1,
			'is_canonical' => empty( $data['is_canonical'] ) ? 0 : 1,
			'lang'         => '' === $lang ? null : $lang,
		);
	}

	/**
	 * Clears the canonical flag from other mappings belonging to the same page.
	 *
	 * @param int $page_id            Page ID.
	 * @param int $excluded_mapping_id Mapping ID to keep canonical.
	 * @return void
	 */
	protected static function clear_other_canonical_mappings( $page_id, $excluded_mapping_id ) {
		global $wpdb;
		$table_name = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Intentional repository write for plugin-owned table name.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table_name} SET is_canonical = 0 WHERE page_id = %d AND id != %d AND is_canonical = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
				(int) $page_id,
				(int) $excluded_mapping_id
			)
		);
	}

	/**
	 * Whether a mapping type is supported by the repository.
	 *
	 * @param string $type Mapping type.
	 * @return bool
	 */
	protected static function is_allowed_type( $type ) {
		return in_array( $type, self::ALLOWED_TYPES, true );
	}
}
