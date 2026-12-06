<?php
/**
 * The store's table: one row per learner and course, quiz or group.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the plugin's own table; nothing in WordPress's API reads it.

/**
 * The table.
 */
class CP_LD_Store_DB {

	const VERSION        = 1;
	const VERSION_OPTION = 'cp_ld_store_db_version';

	/** The table's name. */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cp_ld_certificates';
	}

	/** Made (or brought up to date) once after an install or update. */
	public static function maybe_upgrade() {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) < self::VERSION ) {
			self::create();
			update_option( self::VERSION_OPTION, self::VERSION, false );
		}
	}

	/** Creates the table. */
	public static function create() {
		global $wpdb;
		$t       = self::table();
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL,
			cert_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_type varchar(20) NOT NULL DEFAULT 'course',
			cert_number varchar(80) NOT NULL DEFAULT '',
			jpg_file varchar(255) NOT NULL DEFAULT '',
			pdf_file varchar(255) NOT NULL DEFAULT '',
			is_public tinyint(1) unsigned NOT NULL DEFAULT 0,
			qr tinyint(1) unsigned NOT NULL DEFAULT 0,
			earned_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_post (user_id,post_id),
			KEY post_id (post_id),
			KEY created_at (created_at),
			KEY cert_number (cert_number)
			) {$charset};"
		);
	}

	/** Whether the table is there. */
	public static function exists() {
		global $wpdb;
		return self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', self::table() ) );
	}

	/** Adds a record; returns its ID (0: there is one for this learner and post already). */
	public static function insert( array $data ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'user_id'     => (int) $data['user_id'],
				'post_id'     => (int) $data['post_id'],
				'cert_id'     => (int) ( $data['cert_id'] ?? 0 ),
				'post_type'   => sanitize_key( $data['post_type'] ?? 'course' ),
				'cert_number' => sanitize_text_field( $data['cert_number'] ?? '' ),
				'jpg_file'    => (string) ( $data['jpg_file'] ?? '' ),
				'pdf_file'    => (string) ( $data['pdf_file'] ?? '' ),
				'is_public'   => empty( $data['is_public'] ) ? 0 : 1,
				'qr'          => empty( $data['qr'] ) ? 0 : 1,
				'earned_at'   => $data['earned_at'] ?? null,
				'created_at'  => $data['created_at'] ?? current_time( 'mysql' ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/** Changes a record. */
	public static function update( $id, array $data ) {
		global $wpdb;
		return false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/** Removes a record (not its files). */
	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/** One record, with the learner's name and email. */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT c.*, u.display_name, u.user_email FROM %i c LEFT JOIN %i u ON c.user_id = u.ID WHERE c.id = %d', self::table(), $wpdb->users, (int) $id ) );
	}

	/** The record for a learner and course, quiz or group. */
	public static function get_for( $user_id, $post_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d AND post_id = %d LIMIT 1', self::table(), (int) $user_id, (int) $post_id ) );
	}

	/** The record with exactly this certificate ID. */
	public static function get_by_number( $number ) {
		global $wpdb;
		return '' === (string) $number ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE cert_number = %s LIMIT 1', self::table(), (string) $number ) );
	}

	/** How many certificates are kept. */
	public static function count() {
		global $wpdb;
		return self::exists() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ) : 0;
	}

	/**
	 * Certificates, filtered, sorted and paged.
	 *
	 * @param array $args search, post_type, post_id, user_id, user_ids (array), is_public, date_from, date_to (Y-m-d),
	 *                    orderby (created_at, display_name, post_title, cert_number), order, per_page, offset.
	 * @return object { items, total }
	 */
	public static function query( array $args = array() ) {
		global $wpdb;
		$where  = array( '1=1' );
		$values = array( self::table(), $wpdb->users, $wpdb->posts );
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '( c.cert_number LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s OR p.post_title LIKE %s )';
			$values   = array_merge( $values, array( $like, $like, $like, $like ) );
		}
		if ( ! empty( $args['post_type'] ) ) {
			$where[]  = 'c.post_type = %s';
			$values[] = sanitize_key( $args['post_type'] );
		}
		if ( ! empty( $args['post_id'] ) ) {
			$where[]  = 'c.post_id = %d';
			$values[] = (int) $args['post_id'];
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'c.user_id = %d';
			$values[] = (int) $args['user_id'];
		}
		if ( isset( $args['user_ids'] ) ) {
			$ids = array_map( 'intval', (array) $args['user_ids'] );
			if ( ! $ids ) {
				return (object) array( 'items' => array(), 'total' => 0 );
			}
			$where[] = 'c.user_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$values  = array_merge( $values, $ids );
		}
		if ( isset( $args['is_public'] ) ) {
			$where[]  = 'c.is_public = %d';
			$values[] = (int) $args['is_public'];
		}
		if ( ! empty( $args['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['date_from'] ) ) {
			$where[]  = 'c.created_at >= %s';
			$values[] = $args['date_from'] . ' 00:00:00';
		}
		if ( ! empty( $args['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['date_to'] ) ) {
			$where[]  = 'c.created_at <= %s';
			$values[] = $args['date_to'] . ' 23:59:59';
		}
		$sorts   = array(
			'created_at'   => 'c.created_at',
			'display_name' => 'u.display_name',
			'post_title'   => 'p.post_title',
			'cert_number'  => 'c.cert_number',
		);
		$orderby = $sorts[ $args['orderby'] ?? 'created_at' ] ?? 'c.created_at';
		$order   = 'ASC' === strtoupper( (string) ( $args['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC';
		$from    = 'FROM %i c LEFT JOIN %i u ON c.user_id = u.ID LEFT JOIN %i p ON c.post_id = p.ID WHERE ' . implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- every value is a placeholder; $from holds only fixed SQL; ORDER BY and its direction come from the fixed lists above.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$from}", $values ) );
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, u.display_name, u.user_email, p.post_title {$from} ORDER BY {$orderby} {$order}, c.id {$order} LIMIT %d OFFSET %d",
				array_merge( $values, array( max( 1, (int) ( $args['per_page'] ?? 20 ) ), max( 0, (int) ( $args['offset'] ?? 0 ) ) ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (object) array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	/** Whether a record's files are still there (at least one). */
	public static function files_exist( $row ) {
		return ( $row->jpg_file && CP_LD_Store_Files::exists( $row->jpg_file ) ) || ( $row->pdf_file && CP_LD_Store_Files::exists( $row->pdf_file ) );
	}

	/* ---------------- Certificate Library for LearnDash ---------------- */

	/** The old plugin's table, if it is there. */
	public static function old_table() {
		global $wpdb;
		$t = $wpdb->prefix . 'cert_library';
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ? $t : '';
	}

	/** How many of the old plugin's certificates are not in the store yet. */
	public static function old_waiting() {
		global $wpdb;
		$old = self::old_table();
		if ( ! $old || ! self::exists() ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i o WHERE NOT EXISTS (SELECT 1 FROM %i c WHERE c.user_id = o.user_id AND c.post_id = o.post_id)', $old, self::table() ) );
	}

	/**
	 * Brings Certificate Library's certificates in: each record, and a copy of its files (the old plugin's own stay
	 * where they are, untouched). Returns how many came over.
	 */
	public static function import_old( $limit = 200 ) {
		global $wpdb;
		$old = self::old_table();
		if ( ! $old ) {
			return 0;
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT o.* FROM %i o WHERE NOT EXISTS (SELECT 1 FROM %i c WHERE c.user_id = o.user_id AND c.post_id = o.post_id) ORDER BY o.id LIMIT %d', $old, self::table(), (int) $limit ) );
		$up   = wp_upload_dir( null, false );
		$from = trailingslashit( $up['basedir'] ) . 'certificate-library/';
		$n    = 0;
		foreach ( (array) $rows as $o ) {
			$files = array();
			foreach ( array( 'jpg_file' => 'jpg', 'pdf_file' => 'pdf' ) as $col => $ext ) {
				$src           = basename( (string) $o->$col );
				$files[ $col ] = '';
				if ( $src && file_exists( $from . $src ) ) {
					$name = CP_LD_Store_Files::new_name( $o->cert_number ? $o->cert_number : $o->user_id . '-' . $o->post_id, $ext );
					if ( copy( $from . $src, CP_LD_Store_Files::ensure_dir() . $name ) ) {
						$files[ $col ] = $name;
					}
				}
			}
			$id = self::insert(
				array(
					'user_id'     => $o->user_id,
					'post_id'     => $o->post_id,
					'cert_id'     => $o->cert_id,
					'post_type'   => $o->post_type,
					'cert_number' => $o->cert_number,
					'jpg_file'    => $files['jpg_file'],
					'pdf_file'    => $files['pdf_file'],
					'is_public'   => $o->is_public,
					'qr'          => $o->qr ?? 0,
					'created_at'  => $o->created_at,
				)
			);
			if ( $id ) {
				++$n;
			}
		}
		return $n;
	}
}
