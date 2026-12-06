<?php
/**
 * Settings — plugin settings page under the WordPress Settings menu.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CP_LD_Settings {

	const OPTION_BYPASS   = 'cp_ld_bypass_photo';
	const OPTION_GRAVATAR = 'cp_ld_use_gravatar';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_ajax_cp_ld_save_bypass', array( $this, 'ajax_save_bypass' ) );
		add_action( 'wp_ajax_cp_ld_save_gravatar', array( $this, 'ajax_save_gravatar' ) );
		add_action( 'wp_ajax_cp_ld_get_photo_logs', array( $this, 'ajax_get_photo_logs' ) );
		add_action( 'wp_ajax_cp_ld_delete_user_log', array( $this, 'ajax_delete_user_log' ) );
	}

	/** The settings page's address (a tab: '' for Photo & QR, 'store' for the certificate store). */
	public static function url( $tab = '' ) {
		$url = admin_url( 'options-general.php?page=cp-ld-settings' );
		return $tab ? add_query_arg( 'tab', $tab, $url ) : $url;
	}

	/** The open tab. */
	public static function tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to show.
		return ( isset( $_GET['tab'] ) && 'store' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) ? 'store' : '';
	}

	/** The tabs above both. */
	public static function tabs() {
		$tab = self::tab();
		echo '<nav class="nav-tab-wrapper cp-ld-tabs" aria-label="' . esc_attr__( 'Certificate Verifier settings', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '">';
		foreach ( array(
			''      => __( 'Photo & QR', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			'store' => __( 'Certificate store', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
		) as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $key ) ),
				$tab === $key ? ' nav-tab-active' : '',
				$tab === $key ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
	}

	public function add_menu() {
		add_options_page(
			__( 'Certificate ID & QR Verifier', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			__( 'Certificate Verifier', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			'manage_options',
			'cp-ld-settings',
			array( $this, 'render_page' )
		);
	}

	public function register_settings() {
		register_setting( 'cp_ld_settings', self::OPTION_GRAVATAR, array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => false, // no contact with gravatar.com unless the admin switches it on
		) );
		register_setting( 'cp_ld_settings', self::OPTION_BYPASS, array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true, // photo off unless switched on
		) );
	}

	/**
	 * The settings page's own style and script, on that page only.
	 */
	public function enqueue( $hook ) {
		if ( 'settings_page_cp-ld-settings' !== $hook ) {
			return;
		}
		if ( 'store' === self::tab() ) {
			CP_LD_Store_Settings::enqueue();
			return;
		}
		wp_enqueue_style( 'cp-ld-settings', CP_LD_URL . 'assets/css/settings.css', array(), CP_LD_VERSION );
		wp_enqueue_script( 'cp-ld-settings', CP_LD_URL . 'assets/js/settings.js', array(), CP_LD_VERSION, true );
		wp_localize_script( 'cp-ld-settings', 'cpLdSettings', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'cp_ld_bypass_nonce' ),
			't'       => array(
				'requiredTitle' => __( 'Photo Required', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'requiredDesc' => __( 'Learners must have a photo on file before viewing any certificate. The verification page displays their photo.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'bypassedTitle' => __( 'Photo Not Required', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'bypassedDesc' => __( 'Learners can view certificates without a photo. The verification page does not display a photo.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'date' => __( 'Date', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'user' => __( 'User', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'changes' => __( 'Changes', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'lastChange' => __( 'Last Change', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'action' => __( 'Action', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'previous' => __( 'Previous', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'newPhoto' => __( 'New', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'by' => __( 'By', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'ip' => __( 'IP', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'profile' => __( 'Profile', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'viewProfile' => __( 'View', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'prev' => __( 'Previous', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'next' => __( 'Next', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				/* translators: 1: users shown, 2: all users */ 'showing' => __( 'Showing %1$s of %2$s users', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'noResults' => __( 'No photo changes found.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				/* translators: %s: a number of users */ 'usersWithChanges' => __( '%s users', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'deleteBtn' => __( 'Delete History', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'deleteTitle' => __( 'Delete all photo change history?', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'deleteMsg' => __( 'This will permanently delete all photo change log entries and their snapshot files for this user. This cannot be undone.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'deleteConfirm' => __( 'Yes, delete history', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'deleteCancel' => __( 'Cancel', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'deleting' => __( 'Deleting...', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			),
		) );
	}

	/**
	 * Gravatar is asked only when the admin switches it on here (and photos are required): until then the plugin
	 * never contacts gravatar.com.
	 */
	public static function use_gravatar() {
		return (bool) get_option( self::OPTION_GRAVATAR, false );
	}

	public function ajax_save_gravatar() {
		check_ajax_referer( 'cp_ld_bypass_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ) );
		}
		$value = isset( $_POST['gravatar'] ) ? rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_POST['gravatar'] ) ) ) : false;
		update_option( self::OPTION_GRAVATAR, $value );
		wp_send_json_success();
	}

	public static function is_photo_bypassed() {
		return (bool) get_option( self::OPTION_BYPASS, true ); // photo off unless switched on
	}

	public function ajax_save_bypass() {
		check_ajax_referer( 'cp_ld_bypass_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ) );
		}
		$value = isset( $_POST['bypass'] ) ? rest_sanitize_boolean( sanitize_text_field( wp_unslash( $_POST['bypass'] ) ) ) : false;
		update_option( self::OPTION_BYPASS, $value );
		wp_send_json_success();
	}

	/**
	 * AJAX — return paginated, sortable user photo change data.
	 */
	public function ajax_get_photo_logs() {
		check_ajax_referer( 'cp_ld_bypass_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ) );
		}

		$page     = isset( $_POST['page'] )     ? max( 1, (int) $_POST['page'] ) : 1;
		$per_page = isset( $_POST['per_page'] )  ? max( 1, min( 50, (int) $_POST['per_page'] ) ) : 10;
		$sort     = isset( $_POST['sort'] )      ? sanitize_text_field( wp_unslash( $_POST['sort'] ) ) : 'recent';
		$search   = isset( $_POST['search'] )    ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		// Get all user IDs that have a photo log.
		$meta_query_args = array(
			'meta_key'   => CP_LD_Photo_Manager::LOG_META_KEY,
			'meta_compare' => 'EXISTS',
			'fields'     => 'ID',
			'number'     => -1,
		);
		if ( $search ) {
			$meta_query_args['search']         = '*' . $search . '*';
			$meta_query_args['search_columns']  = array( 'user_login', 'user_email', 'display_name' );
		}
		$user_query = new WP_User_Query( $meta_query_args );
		$all_ids    = $user_query->get_results();

		// Build data array with log counts and latest change time for sorting.
		$users_data = array();
		foreach ( $all_ids as $uid ) {
			$log = CP_LD_Photo_Manager::get_log( (int) $uid );
			if ( empty( $log ) ) {
				continue;
			}
			$latest = 0;
			foreach ( $log as $entry ) {
				if ( $entry['time'] > $latest ) {
					$latest = $entry['time'];
				}
			}
			$users_data[] = array(
				'user_id'    => (int) $uid,
				'changes'    => count( $log ),
				'latest'     => $latest,
			);
		}

		// Sort.
		switch ( $sort ) {
			case 'changes_desc':
				usort( $users_data, function( $a, $b ) { return $b['changes'] - $a['changes']; } );
				break;
			case 'changes_asc':
				usort( $users_data, function( $a, $b ) { return $a['changes'] - $b['changes']; } );
				break;
			case 'name_asc':
				usort( $users_data, function( $a, $b ) {
					$ua = get_userdata( $a['user_id'] );
					$ub = get_userdata( $b['user_id'] );
					return strcasecmp( $ua ? $ua->display_name : '', $ub ? $ub->display_name : '' );
				} );
				break;
			case 'name_desc':
				usort( $users_data, function( $a, $b ) {
					$ua = get_userdata( $a['user_id'] );
					$ub = get_userdata( $b['user_id'] );
					return strcasecmp( $ub ? $ub->display_name : '', $ua ? $ua->display_name : '' );
				} );
				break;
			case 'oldest':
				usort( $users_data, function( $a, $b ) { return $a['latest'] - $b['latest']; } );
				break;
			default: // 'recent'
				usort( $users_data, function( $a, $b ) { return $b['latest'] - $a['latest']; } );
				break;
		}

		$total       = count( $users_data );
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$offset      = ( $page - 1 ) * $per_page;
		$paged       = array_slice( $users_data, $offset, $per_page );

		// Build response rows.
		$rows = array();
		$date_fmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		foreach ( $paged as $item ) {
			$user = get_userdata( $item['user_id'] );
			if ( ! $user ) {
				continue;
			}
			$photo_url    = CP_LD_Photo_Manager::get_photo_url( $item['user_id'], 'thumbnail' );
			$gravatar_url = CP_LD_Photo_Manager::get_gravatar_url( $item['user_id'], 'thumbnail' );

			// Build log entries.
			$log     = CP_LD_Photo_Manager::get_log( $item['user_id'] );
			$entries = array();
			foreach ( array_reverse( $log ) as $entry ) {
				$old_snap = ! empty( $entry['old_snapshot'] )
					? CP_LD_Photo_Manager::get_log_snapshot_url( $entry['old_snapshot'] )
					: '';
				$new_snap = ! empty( $entry['new_snapshot'] )
					? CP_LD_Photo_Manager::get_log_snapshot_url( $entry['new_snapshot'] )
					: '';

				// Gravatar fallbacks.
				if ( ! $old_snap && $gravatar_url && $entry['action'] === 'upload' && empty( $entry['old_id'] ) ) {
					$old_snap = $gravatar_url;
				}
				if ( ! $new_snap && $gravatar_url && $entry['action'] === 'revert_gravatar' ) {
					$new_snap = $gravatar_url;
				}

				$action_label = '';
				switch ( $entry['action'] ) {
					case 'upload':          $action_label = __( 'Uploaded', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); break;
					case 'revert_gravatar': $action_label = __( 'Reverted to Gravatar', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); break;
					default:                $action_label = __( 'Deleted', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); break;
				}

				$entries[] = array(
					'date'       => date_i18n( $date_fmt, $entry['time'] ),
					'action'     => $action_label,
					'old_snap'   => $old_snap,
					'new_snap'   => $new_snap,
					'changed_by' => $entry['changed_by'] === 'admin' ? __( 'Admin', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) : __( 'Self', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'ip'         => $entry['ip'],
				);
			}

			$rows[] = array(
				'user_id'      => $item['user_id'],
				'display_name' => $user->display_name,
				'email'        => $user->user_email,
				'photo_url'    => $photo_url ?: '',
				'changes'      => $item['changes'],
				'latest'       => date_i18n( $date_fmt, $item['latest'] ),
				'profile_url'  => get_edit_user_link( $item['user_id'] ) . '#cp-ld-photo',
				'entries'      => $entries,
			);
		}

		wp_send_json_success( array(
			'rows'        => $rows,
			'total'       => $total,
			'total_pages' => $total_pages,
			'page'        => $page,
		) );
	}

	/**
	 * AJAX — delete all photo change history for a user.
	 */
	public function ajax_delete_user_log() {
		check_ajax_referer( 'cp_ld_bypass_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ) );
		}

		$user_id = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		if ( ! $user_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid user.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ) );
		}

		$log = CP_LD_Photo_Manager::get_log( $user_id );

		// Clean up all snapshot files.
		if ( ! empty( $log ) ) {
			$upload_dir = wp_upload_dir();
			$dir        = $upload_dir['basedir'] . '/cp-ld-photo-log';
			foreach ( $log as $entry ) {
				if ( ! empty( $entry['old_snapshot'] ) ) {
					$path = $dir . '/' . $entry['old_snapshot'];
					wp_delete_file( $path );
				}
				if ( ! empty( $entry['new_snapshot'] ) ) {
					$path = $dir . '/' . $entry['new_snapshot'];
					wp_delete_file( $path );
				}
			}
		}

		delete_user_meta( $user_id, CP_LD_Photo_Manager::LOG_META_KEY );
		wp_send_json_success();
	}

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( 'store' === self::tab() ) {
			CP_LD_Store_Settings::render();
			return;
		}

		$bypass   = self::is_photo_bypassed();
		$gravatar = self::use_gravatar();
		?>

		<div class="wrap">
			<h1><?php esc_html_e( 'Certificate ID & QR Verifier', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h1>
			<?php self::tabs(); ?>

			<div class="cp-ld-settings">

				<!-- Current mode panel -->
				<div id="cp-ld-mode-panel" class="cp-ld-mode <?php echo $bypass ? 'cp-ld-mode--bypassed' : 'cp-ld-mode--required'; ?>">
					<div class="cp-ld-mode__icon">
						<span id="cp-ld-mode-icon"><?php echo $bypass ? '&#9888;' : '&#9989;'; ?></span>
					</div>
					<div>
						<div class="cp-ld-mode__label"><?php esc_html_e( 'Current Mode', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
						<div class="cp-ld-mode__title" id="cp-ld-mode-title">
							<?php echo $bypass
								? esc_html__( 'Photo Not Required', 'aikellogg-certificate-id-qr-verifier-for-learndash' )
								: esc_html__( 'Photo Required', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
						</div>
						<div class="cp-ld-mode__desc" id="cp-ld-mode-desc">
							<?php echo $bypass
								? esc_html__( 'Learners can view certificates without a photo. The verification page does not display a photo.', 'aikellogg-certificate-id-qr-verifier-for-learndash' )
								: esc_html__( 'Learners must have a photo on file before viewing any certificate. The verification page displays their photo.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
						</div>
					</div>
					<div class="cp-ld-mode__saved" id="cp-ld-saved-toast"><?php esc_html_e( 'Saved', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
				</div>

				<!-- Checkbox -->
				<div class="cp-ld-option">
					<label for="cp_ld_bypass_photo">
						<input type="checkbox"
							id="cp_ld_bypass_photo"
							value="1"
							<?php checked( $bypass ); ?> />
						<?php esc_html_e( 'No learner photo (QR code and ID only)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
					</label>
				</div>

				<div class="cp-ld-option">
					<label for="cp_ld_use_gravatar">
						<input type="checkbox"
							id="cp_ld_use_gravatar"
							value="1"
							<?php checked( $gravatar ); ?> />
						<?php esc_html_e( 'Use a learner\'s Gravatar as their photo when they have not uploaded one', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Off by default. When on, the plugin sends a hash of the learner\'s email address to gravatar.com (Automattic) to check for a picture. Tell your learners in your privacy policy.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
				</div>

				<!-- Warning -->
				<div id="cp-ld-bypass-warning" style="display:none;">
					<div class="cp-ld-warning">
						<div class="cp-ld-warning__header">
							<span>&#9888;</span>
							<strong><?php esc_html_e( 'Are you sure you want to do this?', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></strong>
						</div>
						<div class="cp-ld-warning__body">
							<p><?php esc_html_e( 'This will no longer require a user to have a photo when viewing a certificate and will not display a photo on the verification page landed on by the QR code.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
							<div class="cp-ld-warning__detail">
								<p><?php esc_html_e( 'Specifically, this means:', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
								<ul>
									<li><?php esc_html_e( 'Users can view and download certificates without uploading a photo.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></li>
									<li><?php esc_html_e( 'The QR code verification page will not show a photo for the learner.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></li>
									<li><?php esc_html_e( 'Certificates generated while bypassed will have no photo snapshot on file.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></li>
								</ul>
							</div>
							<div class="cp-ld-warning__actions">
								<button type="button" class="cp-ld-warning__btn cp-ld-warning__btn--confirm" id="cp-ld-confirm-bypass">
									<?php esc_html_e( 'Yes, bypass photo requirement', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
								</button>
								<button type="button" class="cp-ld-warning__btn cp-ld-warning__btn--cancel" id="cp-ld-cancel-bypass">
									<?php esc_html_e( 'Cancel', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
								</button>
							</div>
						</div>
					</div>
				</div>

				<!-- User photo changes log -->
				<div class="cp-ld-logs" id="cp-ld-logs">
					<button type="button" class="cp-ld-logs__toggle" id="cp-ld-logs-toggle">
						<span class="cp-ld-logs__toggle-arrow" id="cp-ld-logs-arrow">&#9654;</span>
						<?php esc_html_e( 'View User Photo Changes', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
						<span class="cp-ld-logs__toggle-count" id="cp-ld-logs-count" style="display:none;"></span>
					</button>
					<div class="cp-ld-logs__body" id="cp-ld-logs-body">
						<div class="cp-ld-logs__toolbar">
							<input type="text" class="cp-ld-logs__search" id="cp-ld-logs-search"
								placeholder="<?php esc_attr_e( 'Search users...', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>" />
							<select class="cp-ld-logs__sort" id="cp-ld-logs-sort">
								<option value="recent"><?php esc_html_e( 'Most Recent Change', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></option>
								<option value="oldest"><?php esc_html_e( 'Oldest Change', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></option>
								<option value="changes_desc"><?php esc_html_e( 'Most Changes', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></option>
								<option value="changes_asc"><?php esc_html_e( 'Fewest Changes', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></option>
								<option value="name_asc"><?php esc_html_e( 'Name A-Z', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></option>
								<option value="name_desc"><?php esc_html_e( 'Name Z-A', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></option>
							</select>
							<span class="cp-ld-logs__loading" id="cp-ld-logs-loading" style="display:none;"><?php esc_html_e( 'Loading...', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						</div>
						<div id="cp-ld-logs-table-wrap"></div>
						<div id="cp-ld-logs-pagination" class="cp-ld-logs__pagination" style="display:none;"></div>
					</div>
				</div>

			</div>
		</div>

		<?php
	}
}
