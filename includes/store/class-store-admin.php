<?php
/**
 * LearnDash LMS > Certificate Store: every saved certificate, to find, look at, download, email, or delete; and a
 * CSV of them.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin library.
 */
class CP_LD_Store_Admin {

	const PAGE     = 'cp-ld-certificate-store';
	const PER_PAGE = 20;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 110 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_cp_ld_store_recipients', array( $this, 'ajax_recipients' ) );
		add_action( 'wp_ajax_cp_ld_store_send', array( $this, 'ajax_send' ) );
		add_action( 'wp_ajax_cp_ld_store_delete', array( $this, 'ajax_delete' ) );
		add_action( 'admin_post_cp_ld_store_csv', array( $this, 'csv' ) );
	}

	/** The page's address. */
	public static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	public function menu() {
		$parent = cp_ld_learndash_active() ? 'learndash-lms' : 'options-general.php';
		add_submenu_page( $parent, __( 'Certificate Store', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), __( 'Certificate Store', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'cp-ld-store-admin', CP_LD_URL . 'assets/store/admin.css', array(), CP_LD_VERSION );
		wp_enqueue_script( 'cp-ld-store-admin', CP_LD_URL . 'assets/store/admin.js', array(), CP_LD_VERSION, true );
		wp_localize_script(
			'cp-ld-store-admin',
			'cpLdStore',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'cp_ld_store_admin' ),
				'i18n'  => array(
					'sending'   => __( 'Sending…', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'sent'      => __( 'Sent.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'notSent'   => __( 'Not sent: check that this site can send email.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'pick'      => __( 'Choose at least one person.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'confirm'   => __( 'Delete this saved certificate? Its PDF and picture are removed from the store. The learner keeps their certificate in LearnDash and can open it again (it is then saved again).', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'loading'   => __( 'Loading…', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'noLeaders' => __( 'No group leaders for this learner.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				),
			)
		);
		CP_LD_Store_Images::enqueue();
	}

	/** The filters in the address. */
	private static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters for a read-only list.
		$g = function ( $k ) {
			return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : '';
		};
		$f = array(
			'search'    => $g( 's' ),
			'post_type' => in_array( $g( 'type' ), array( 'course', 'quiz', 'group' ), true ) ? $g( 'type' ) : '',
			'post_id'   => absint( $g( 'item' ) ),
			'date_from' => $g( 'from' ),
			'date_to'   => $g( 'to' ),
			'orderby'   => in_array( $g( 'orderby' ), array( 'created_at', 'display_name', 'post_title', 'cert_number' ), true ) ? $g( 'orderby' ) : 'created_at',
			'order'     => 'asc' === strtolower( $g( 'order' ) ) ? 'ASC' : 'DESC',
			'paged'     => max( 1, absint( $g( 'paged' ) ) ),
		);
		// phpcs:enable
		return $f;
	}

	/** The courses, quizzes and groups that have saved certificates (for the filter). */
	private static function items_with_certificates() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i', CP_LD_Store_DB::table() ) );
		$out = array();
		foreach ( $ids as $id ) {
			$type = CP_LD_Store::type_of( $id );
			if ( $type ) {
				$out[ (int) $id ] = array( $type, get_the_title( $id ) );
			}
		}
		uasort( $out, fn( $a, $b ) => strcasecmp( $a[1], $b[1] ) );
		return $out;
	}

	/** A sortable column heading. */
	private static function th( $col, $label, array $f ) {
		$on   = $f['orderby'] === $col;
		$next = $on && 'ASC' === $f['order'] ? 'desc' : 'asc';
		$url  = self::url( array_filter( array( 's' => $f['search'], 'type' => $f['post_type'], 'item' => $f['post_id'], 'from' => $f['date_from'], 'to' => $f['date_to'], 'orderby' => $col, 'order' => $next ) ) );
		$sort = $on ? ( 'ASC' === $f['order'] ? 'ascending' : 'descending' ) : 'none';
		printf(
			'<th scope="col" aria-sort="%1$s" class="%2$s"><a href="%3$s"><span>%4$s</span><span class="cp-ld-sort" aria-hidden="true">%5$s</span></a></th>',
			esc_attr( $sort ),
			$on ? 'is-sorted' : '',
			esc_url( $url ),
			esc_html( $label ),
			$on ? ( 'ASC' === $f['order'] ? '▲' : '▼' ) : ''
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$f        = self::filters();
		$on       = CP_LD_Store::on();
		$settings = CP_LD_Settings::url( 'store' );
		$result   = CP_LD_Store_DB::exists() ? CP_LD_Store_DB::query( $f + array( 'per_page' => self::PER_PAGE, 'offset' => ( $f['paged'] - 1 ) * self::PER_PAGE ) ) : (object) array( 'items' => array(), 'total' => 0 );
		$filtered = $f['search'] || $f['post_type'] || $f['post_id'] || $f['date_from'] || $f['date_to'];
		$all      = $filtered ? CP_LD_Store_DB::count() : $result->total;
		$verifier = class_exists( 'CP_LD_Verification' );
		?>
		<div class="wrap cp-ld-store">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Certificate Store', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Settings', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
			<?php if ( $all ) : ?>
				<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_filter( array( 'action' => 'cp_ld_store_csv', 's' => $f['search'], 'type' => $f['post_type'], 'item' => $f['post_id'], 'from' => $f['date_from'], 'to' => $f['date_to'] ) ), admin_url( 'admin-post.php' ) ), 'cp_ld_store_csv' ) ); ?>"><?php esc_html_e( 'Download CSV', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">

			<?php if ( ! $on ) : ?>
				<div class="cp-ld-store-off">
					<div>
						<strong><?php esc_html_e( 'The certificate store is off.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></strong>
						<?php esc_html_e( 'Turn it on to keep a copy of every certificate your learners earn: a PDF and a picture, to find, email and share.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
					</div>
					<a class="button button-primary" href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Turn it on', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
				</div>
			<?php endif; ?>

			<?php if ( $all || $filtered ) : ?>
			<form method="get" class="cp-ld-store-filters" role="search">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
				<label class="screen-reader-text" for="cp-ld-store-s"><?php esc_html_e( 'Search certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
				<input type="search" id="cp-ld-store-s" name="s" value="<?php echo esc_attr( $f['search'] ); ?>" placeholder="<?php esc_attr_e( 'Name, email, course or certificate ID', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>">
				<label class="screen-reader-text" for="cp-ld-store-item"><?php esc_html_e( 'Course, quiz or group', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
				<select id="cp-ld-store-item" name="item">
					<option value=""><?php esc_html_e( 'All courses, quizzes and groups', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></option>
					<?php foreach ( self::items_with_certificates() as $id => $it ) : ?>
						<option value="<?php echo (int) $id; ?>" <?php selected( $f['post_id'], $id ); ?>><?php echo esc_html( $it[1] . ' (' . CP_LD_Store::type_label( $it[0] ) . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
				<label class="cp-ld-store-date"><?php esc_html_e( 'From', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $f['date_from'] ); ?>"></label>
				<label class="cp-ld-store-date"><?php esc_html_e( 'to', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $f['date_to'] ); ?>"></label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button>
				<?php if ( $filtered ) : ?>
					<a class="button-link" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Clear', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
				<?php endif; ?>
				<span class="cp-ld-store-count">
					<?php
					echo esc_html(
						$filtered
							/* translators: 1: certificates found, 2: all certificates */
							? sprintf( _n( '%1$s of %2$s certificate', '%1$s of %2$s certificates', $all, 'aikellogg-certificate-id-qr-verifier-for-learndash' ), number_format_i18n( $result->total ), number_format_i18n( $all ) )
							/* translators: %s: number of certificates */
							: sprintf( _n( '%s certificate', '%s certificates', $all, 'aikellogg-certificate-id-qr-verifier-for-learndash' ), number_format_i18n( $all ) )
					);
					?>
				</span>
			</form>
			<?php endif; ?>

			<?php if ( ! $result->items ) : ?>
				<div class="cp-ld-store-empty">
					<span class="dashicons dashicons-awards" aria-hidden="true"></span>
					<?php if ( $filtered ) : ?>
						<p><?php esc_html_e( 'No certificates match.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
					<?php else : ?>
						<p><strong><?php esc_html_e( 'No certificates saved yet.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></strong></p>
						<p><?php esc_html_e( 'They appear here as learners earn them, or the first time a certificate is opened.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
			<table class="widefat striped cp-ld-store-table">
				<thead><tr>
					<th scope="col" class="cp-ld-col-pic"><span class="screen-reader-text"><?php esc_html_e( 'Picture', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span></th>
					<?php
					self::th( 'display_name', __( 'Learner', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $f );
					self::th( 'post_title', __( 'Course, quiz or group', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $f );
					self::th( 'cert_number', __( 'Certificate ID', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $f );
					self::th( 'created_at', __( 'Saved', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $f );
					?>
					<th scope="col" class="cp-ld-col-actions"><?php esc_html_e( 'Actions', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $result->items as $row ) :
					$ok    = CP_LD_Store_DB::files_exist( $row );
					$jpg   = $ok && $row->jpg_file && CP_LD_Store_Files::exists( $row->jpg_file ) ? CP_LD_Store_Files::url( $row, 'jpg' ) : '';
					$pdf   = $ok && $row->pdf_file && CP_LD_Store_Files::exists( $row->pdf_file ) ? CP_LD_Store_Files::url( $row, 'pdf' ) : '';
					$title = $row->post_title ? $row->post_title : '#' . $row->post_id;
					$name  = $row->display_name ? $row->display_name : '#' . $row->user_id;
					?>
					<tr data-id="<?php echo (int) $row->id; ?>" class="<?php echo $ok ? '' : 'is-gone'; ?>">
						<td class="cp-ld-col-pic">
							<?php if ( $jpg ) : ?>
								<button type="button" class="cp-ld-store-pic" data-view="<?php echo esc_url( $jpg ); ?>" data-title="<?php echo esc_attr( $name . ' · ' . $title ); ?>" aria-label="<?php esc_attr_e( 'View the certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>"><img src="<?php echo esc_url( $jpg ); ?>" alt="" loading="lazy"></button>
							<?php elseif ( $pdf ) : ?>
								<a class="cp-ld-store-pic is-pdf" href="<?php echo esc_url( $pdf ); ?>" target="_blank" rel="noopener" data-alt=""<?php echo CP_LD_Store_Images::attrs( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in attrs(). ?>><span class="dashicons dashicons-pdf" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Open the PDF', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span></a>
							<?php else : ?>
								<span class="cp-ld-store-pic is-gone" title="<?php esc_attr_e( 'Its files were deleted (the learner\'s progress was reset).', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>"><span class="dashicons dashicons-dismiss" aria-hidden="true"></span></span>
							<?php endif; ?>
						</td>
						<td>
							<strong><a href="<?php echo esc_url( get_edit_user_link( $row->user_id ) ); ?>"><?php echo esc_html( $name ); ?></a></strong>
							<div class="cp-ld-sub"><?php echo esc_html( (string) $row->user_email ); ?></div>
						</td>
						<td>
							<?php echo esc_html( $title ); ?>
							<div class="cp-ld-sub"><span class="cp-ld-type cp-ld-type--<?php echo esc_attr( $row->post_type ); ?>"><?php echo esc_html( CP_LD_Store::type_label( $row->post_type ) ); ?></span></div>
						</td>
						<td>
							<code class="cp-ld-id"><?php echo esc_html( $row->cert_number ? $row->cert_number : '—' ); ?></code>
							<div class="cp-ld-sub">
								<?php if ( $verifier ) : ?>
									<a href="<?php echo esc_url( CP_LD_Verification::get_verify_url( (int) $row->user_id, (int) $row->post_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Verify page', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
								<?php endif; ?>
								<?php if ( $row->is_public ) : ?>
									· <span class="cp-ld-shared"><?php esc_html_e( 'Shared by the learner', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
								<?php endif; ?>
							</div>
						</td>
						<td>
							<?php echo esc_html( CP_LD_Store::date( $row->created_at ) ); ?>
							<?php if ( ! $ok ) : ?>
								<div class="cp-ld-sub cp-ld-gone"><?php esc_html_e( 'Files deleted', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
							<?php endif; ?>
						</td>
						<td class="cp-ld-col-actions">
							<?php if ( $pdf ) : ?>
								<a class="button button-small" href="<?php echo esc_url( CP_LD_Store_Files::url( $row, 'pdf', true ) ); ?>"><?php esc_html_e( 'PDF', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
							<?php endif; ?>
							<?php if ( $ok ) : ?>
								<button type="button" class="button button-small cp-ld-store-email" data-id="<?php echo (int) $row->id; ?>" data-name="<?php echo esc_attr( $name ); ?>" data-title="<?php echo esc_attr( $title ); ?>"><?php esc_html_e( 'Email', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button>
							<?php endif; ?>
							<button type="button" class="button-link cp-ld-store-delete" data-id="<?php echo (int) $row->id; ?>"><?php esc_html_e( 'Delete', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name . ', ' . $title ); ?></span></button>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php
			$pages = (int) ceil( $result->total / self::PER_PAGE );
			if ( $pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $f['paged'],
							'total'   => $pages,
						)
					)
				) . '</div></div>';
			}
			endif;
			?>

			<dialog id="cp-ld-store-viewer" class="cp-ld-dialog cp-ld-viewer" aria-labelledby="cp-ld-viewer-title">
				<div class="cp-ld-dialog__head"><h2 id="cp-ld-viewer-title"></h2><button type="button" class="cp-ld-dialog__close" data-close aria-label="<?php esc_attr_e( 'Close', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>">×</button></div>
				<img alt="">
			</dialog>

			<dialog id="cp-ld-store-mail" class="cp-ld-dialog" aria-labelledby="cp-ld-mail-title">
				<form method="dialog">
					<div class="cp-ld-dialog__head"><h2 id="cp-ld-mail-title"><?php esc_html_e( 'Email this certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h2><button type="button" class="cp-ld-dialog__close" data-close aria-label="<?php esc_attr_e( 'Close', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>">×</button></div>
					<p class="cp-ld-mail-what"></p>
					<fieldset class="cp-ld-mail-to">
						<legend><?php esc_html_e( 'Send it to', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></legend>
						<div class="cp-ld-mail-people"></div>
						<label class="cp-ld-mail-other"><?php esc_html_e( 'Other addresses (comma separated)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?><input type="text" name="other" autocomplete="off" placeholder="registrar@example.com"></label>
					</fieldset>
					<label class="cp-ld-mail-note"><?php esc_html_e( 'A note (optional)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?><textarea name="message" rows="3"></textarea></label>
					<p class="cp-ld-mail-status" role="status"></p>
					<div class="cp-ld-dialog__foot">
						<button type="button" class="button" data-close><?php esc_html_e( 'Cancel', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button>
						<button type="submit" class="button button-primary" value="send"><?php esc_html_e( 'Send', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button>
					</div>
				</form>
			</dialog>
		</div>
		<?php
	}

	/** Checks an admin AJAX request and returns its certificate. */
	private static function row_from_request() {
		check_ajax_referer( 'cp_ld_store_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Only administrators can do this.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 403 );
		}
		$id  = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$row = $id ? CP_LD_Store_DB::get( $id ) : null;
		if ( ! $row ) {
			wp_send_json_error( __( 'Certificate not found.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 404 );
		}
		return $row;
	}

	/** Who the email dialog offers: the learner, their group leaders, the admin. */
	public function ajax_recipients() {
		$row     = self::row_from_request();
		$people  = array();
		$learner = get_userdata( $row->user_id );
		if ( $learner && is_email( $learner->user_email ) ) {
			$people[] = array(
				'email' => $learner->user_email,
				/* translators: %s: the learner's name */
				'label' => sprintf( __( '%s (the learner)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $learner->display_name ),
				'on'    => true,
			);
		}
		foreach ( CP_LD_Store_Email::leaders_for( $row->user_id, $row->post_id, $row->post_type ) as $l ) {
			$people[] = array(
				'email' => $l->user_email,
				/* translators: %s: a group leader's name */
				'label' => sprintf( __( '%s (group leader)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $l->display_name ),
				'on'    => false,
			);
		}
		$me = wp_get_current_user();
		$people[] = array(
			'email' => $me->user_email,
			/* translators: %s: the admin's name */
			'label' => sprintf( __( '%s (you)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $me->display_name ),
			'on'    => false,
		);
		$seen = array();
		$out  = array();
		foreach ( $people as $p ) {
			$k = strtolower( $p['email'] );
			if ( ! isset( $seen[ $k ] ) ) {
				$seen[ $k ] = true;
				$out[]      = $p;
			}
		}
		wp_send_json_success( $out );
	}

	/** Sends a certificate by hand: one email to the people chosen. */
	public function ajax_send() {
		$row = self::row_from_request();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in row_from_request().
		$to  = CP_LD_Store::addresses( isset( $_POST['to'] ) ? implode( ',', array_map( 'sanitize_email', (array) wp_unslash( $_POST['to'] ) ) ) : '' );
		$to  = array_values( array_unique( array_merge( $to, CP_LD_Store::addresses( isset( $_POST['other'] ) ? sanitize_text_field( wp_unslash( $_POST['other'] ) ) : '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$msg = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $to ) {
			wp_send_json_error( __( 'Choose at least one person.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 400 );
		}
		$first = array_shift( $to );
		if ( ! CP_LD_Store_Email::send( $row, array( $first ), $to, 'sent', $msg ) ) {
			wp_send_json_error( __( 'Not sent: check that this site can send email.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 500 );
		}
		wp_send_json_success();
	}

	/** Deletes a saved certificate (record and files). */
	public function ajax_delete() {
		$row = self::row_from_request();
		CP_LD_Store_Files::remove( $row->pdf_file );
		CP_LD_Store_Files::remove( $row->jpg_file );
		CP_LD_Store_DB::delete( $row->id );
		delete_user_meta( $row->user_id, CP_LD_Store_Earned::META . $row->post_id );
		wp_send_json_success();
	}

	/** The certificates (as filtered) as a CSV file. */
	public function csv() {
		check_admin_referer( 'cp_ld_store_csv' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can do this.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 403 );
		}
		$f   = self::filters();
		$all = CP_LD_Store_DB::query( $f + array( 'per_page' => 100000 ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="certificates-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark for spreadsheets.
		$cell = fn( $v ) => preg_match( '/^[=+\-@\t\r]/', (string) $v ) ? "'" . $v : (string) $v; // never a formula
		fputcsv( $out, array( 'Learner', 'Email', 'User ID', 'Type', 'Course, quiz or group', 'Certificate ID', 'Earned', 'Saved', 'Shared', 'Verify page', 'PDF', 'Picture' ) );
		foreach ( $all->items as $r ) {
			fputcsv(
				$out,
				array_map(
					$cell,
					array(
						$r->display_name,
						$r->user_email,
						$r->user_id,
						$r->post_type,
						$r->post_title,
						$r->cert_number,
						(string) $r->earned_at,
						$r->created_at,
						$r->is_public ? 'yes' : 'no',
						class_exists( 'CP_LD_Verification' ) ? CP_LD_Verification::get_verify_url( (int) $r->user_id, (int) $r->post_id ) : '',
						$r->pdf_file && CP_LD_Store_Files::exists( $r->pdf_file ) ? CP_LD_Store_Files::url( $r, 'pdf' ) : '',
						$r->jpg_file && CP_LD_Store_Files::exists( $r->jpg_file ) ? CP_LD_Store_Files::url( $r, 'jpg' ) : '',
					)
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
