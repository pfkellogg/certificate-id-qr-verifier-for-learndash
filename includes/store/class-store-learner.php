<?php
/**
 * The learners' side: "My Certificates" (the block, or [cp_ld_my_certificates]), sharing, and a shared certificate's
 * picture on its verification page.
 *
 * A learner sees each certificate they earned: its picture, a PDF download, and a Share switch. Shared, its picture
 * shows on its verification page (the one the QR code on it opens), and "Copy link" gives that page's address.
 * Certificates earned before the store was on are listed too, with a link that opens (and so saves) them.
 * A group leader also gets a "My learners" tab: their learners' certificates, with a search box.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Learners.
 */
class CP_LD_Store_Learner {

	const LEADER_MAX = 500; // certificates shown on a group leader's tab (newest first)

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'init', array( $this, 'legacy_links' ), 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'wp_ajax_cp_ld_store_share', array( $this, 'ajax_share' ) );
		add_action( 'cp_ld_verify_after_status', array( $this, 'verify_picture' ), 10, 2 );
	}

	public function register() {
		add_shortcode( 'cp_ld_my_certificates', array( $this, 'render' ) );
		if ( ! shortcode_exists( 'certlib_my_certificates' ) ) {
			add_shortcode( 'certlib_my_certificates', array( $this, 'render' ) ); // Certificate Library's pages keep working
		}
		wp_register_script( 'cp-ld-store-block', CP_LD_URL . 'assets/store/block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ), CP_LD_VERSION, true );
		wp_set_script_translations( 'cp-ld-store-block', 'aikellogg-certificate-id-qr-verifier-for-learndash' );
		$args = array(
			'api_version'     => 3,
			'title'           => __( 'My Certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			'category'        => 'widgets',
			'icon'            => 'awards',
			'editor_script'   => 'cp-ld-store-block',
			'render_callback' => array( $this, 'render' ),
			'supports'        => array( 'html' => false, 'align' => array( 'wide', 'full' ) ),
		);
		register_block_type( 'cp-ld/my-certificates', $args );
		if ( ! WP_Block_Type_Registry::get_instance()->is_registered( 'cert-library-ld/library' ) ) {
			register_block_type( 'cert-library-ld/library', array_merge( $args, array( 'supports' => array( 'inserter' => false, 'html' => false ) ) ) );
		}
	}

	/** The style and script, on a page that shows the list. */
	public function maybe_enqueue() {
		$post = get_post();
		if ( $post && ( has_block( 'cp-ld/my-certificates', $post ) || has_block( 'cert-library-ld/library', $post ) || has_shortcode( $post->post_content, 'cp_ld_my_certificates' ) || has_shortcode( $post->post_content, 'certlib_my_certificates' ) ) ) {
			self::enqueue();
		}
	}

	public static function enqueue() {
		wp_enqueue_style( 'cp-ld-store-learner', CP_LD_URL . 'assets/store/learner.css', array(), CP_LD_VERSION );
		wp_enqueue_script( 'cp-ld-store-learner', CP_LD_URL . 'assets/store/learner.js', array(), CP_LD_VERSION, true );
		wp_localize_script(
			'cp-ld-store-learner',
			'cpLdLearner',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'cp_ld_store_share' ),
				'i18n'  => array(
					'copied'   => __( 'Link copied', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'shared'   => __( 'Shared: its picture shows on its verification page.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'private'  => __( 'Private: its verification page shows only that it is genuine.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'failed'   => __( 'That did not work. Please try again.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					/* translators: %s: number of certificates */
					'showing'  => __( '%s shown', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				),
			)
		);
		CP_LD_Store_Images::enqueue();
	}

	/** The list. */
	public function render() {
		self::enqueue();
		if ( ! is_user_logged_in() ) {
			return '<div class="cp-ld-my cp-ld-my--out"><p>' . esc_html__( 'Log in to see your certificates.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</p><p><a class="cp-ld-my__btn cp-ld-my__btn--primary" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</a></p></div>';
		}
		if ( ! CP_LD_Store::on() || ! CP_LD_Store_DB::exists() ) {
			return current_user_can( 'manage_options' )
				? '<div class="cp-ld-my"><p>' . esc_html__( 'The certificate store is off. Turn it on in Settings > Certificate Verifier > Certificate store.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</p></div>'
				: '';
		}
		$me   = get_current_user_id();
		$mine = CP_LD_Store_DB::query(
			array(
				'user_id'  => $me,
				'per_page' => 500,
			)
		)->items;
		$waiting = self::not_saved_yet( $me, $mine );
		$learners = CP_LD_Store::get( 'leaders_see' ) ? CP_LD_Store::led_learners( $me ) : array();
		$theirs   = $learners ? CP_LD_Store_DB::query(
			array(
				'user_ids' => $learners,
				'per_page' => self::LEADER_MAX,
			)
		) : null;
		$uid      = wp_unique_id( 'cp-ld-my-' );
		$first    = ! $theirs || $mine || $waiting; // a group leader with none of their own starts on "My learners"

		ob_start();
		?>
		<div class="cp-ld-my" id="<?php echo esc_attr( $uid ); ?>">
			<?php if ( $theirs ) : ?>
				<div class="cp-ld-my__tabs" role="tablist">
					<button type="button" role="tab" id="<?php echo esc_attr( $uid ); ?>-t1" aria-controls="<?php echo esc_attr( $uid ); ?>-p1" aria-selected="<?php echo $first ? 'true' : 'false'; ?>" <?php echo $first ? '' : 'tabindex="-1"'; ?>><?php esc_html_e( 'Mine', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <span class="cp-ld-my__n"><?php echo esc_html( number_format_i18n( count( $mine ) ) ); ?></span></button>
					<button type="button" role="tab" id="<?php echo esc_attr( $uid ); ?>-t2" aria-controls="<?php echo esc_attr( $uid ); ?>-p2" aria-selected="<?php echo $first ? 'false' : 'true'; ?>" <?php echo $first ? 'tabindex="-1"' : ''; ?>><?php esc_html_e( 'My learners', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <span class="cp-ld-my__n"><?php echo esc_html( number_format_i18n( $theirs->total ) ); ?></span></button>
				</div>
			<?php endif; ?>

			<div class="cp-ld-my__panel" id="<?php echo esc_attr( $uid ); ?>-p1" <?php echo $theirs ? 'role="tabpanel" aria-labelledby="' . esc_attr( $uid ) . '-t1"' : ''; ?> <?php echo $first ? '' : 'hidden'; ?>>
				<?php if ( ! $mine && ! $waiting ) : ?>
					<div class="cp-ld-my__empty">
						<span class="cp-ld-my__empty-icon" aria-hidden="true"></span>
						<p><strong><?php esc_html_e( 'No certificates yet.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></strong></p>
						<p><?php esc_html_e( 'When you earn one, it appears here.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
					</div>
				<?php else : ?>
					<ul class="cp-ld-my__grid">
						<?php
						foreach ( $mine as $row ) {
							self::card( $row, true, false );
						}
						foreach ( $waiting as $w ) {
							self::waiting_card( $w );
						}
						?>
					</ul>
				<?php endif; ?>
			</div>

			<?php if ( $theirs ) : ?>
				<div class="cp-ld-my__panel" id="<?php echo esc_attr( $uid ); ?>-p2" role="tabpanel" aria-labelledby="<?php echo esc_attr( $uid ); ?>-t2" <?php echo $first ? 'hidden' : ''; ?>>
					<?php if ( ! $theirs->items ) : ?>
						<div class="cp-ld-my__empty"><p><?php esc_html_e( 'Your learners have no saved certificates yet.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p></div>
					<?php else : ?>
						<div class="cp-ld-my__search">
							<label for="<?php echo esc_attr( $uid ); ?>-q" class="screen-reader-text"><?php esc_html_e( 'Search your learners\' certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
							<input type="search" id="<?php echo esc_attr( $uid ); ?>-q" placeholder="<?php esc_attr_e( 'Search by name, course or certificate ID', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>">
							<span class="cp-ld-my__shown" role="status"></span>
						</div>
						<ul class="cp-ld-my__grid">
							<?php
							foreach ( $theirs->items as $row ) {
								self::card( $row, false, true );
							}
							?>
						</ul>
						<?php if ( $theirs->total > self::LEADER_MAX ) : ?>
							<p class="cp-ld-my__more">
								<?php
								/* translators: %s: number of certificates */
								echo esc_html( sprintf( __( 'The newest %s are shown.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), number_format_i18n( self::LEADER_MAX ) ) );
								?>
							</p>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<dialog class="cp-ld-my__viewer" aria-label="<?php esc_attr_e( 'Certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>">
				<button type="button" class="cp-ld-my__close" aria-label="<?php esc_attr_e( 'Close', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>">×</button>
				<img alt="">
			</dialog>
		</div>
		<?php
		return ob_get_clean();
	}

	/** One certificate. */
	private static function card( $row, $own, $show_name ) {
		$title  = $row->post_title ? $row->post_title : '#' . $row->post_id;
		$jpg    = $row->jpg_file && CP_LD_Store_Files::exists( $row->jpg_file ) ? CP_LD_Store_Files::url( $row, 'jpg' ) : '';
		$pdf    = $row->pdf_file && CP_LD_Store_Files::exists( $row->pdf_file ) ? CP_LD_Store_Files::url( $row, 'pdf', true ) : '';
		$verify = class_exists( 'CP_LD_Verification' ) ? CP_LD_Verification::get_verify_url( (int) $row->user_id, (int) $row->post_id ) : '';
		$date   = CP_LD_Store::date( $row->earned_at ? $row->earned_at : $row->created_at );
		$name   = $row->display_name ? $row->display_name : '';
		$share  = $own && CP_LD_Store::get( 'sharing' ) && $jpg;
		$search = strtolower( $name . ' ' . $title . ' ' . $row->cert_number );
		?>
		<li class="cp-ld-my__card" data-search="<?php echo esc_attr( $search ); ?>">
			<?php if ( $jpg ) : ?>
				<button type="button" class="cp-ld-my__pic" data-view="<?php echo esc_url( $jpg ); ?>">
					<img src="<?php echo esc_url( $jpg ); ?>" alt="" loading="lazy">
					<span class="screen-reader-text">
						<?php
						/* translators: %s: course, quiz or group name */
						echo esc_html( sprintf( __( 'View the certificate for %s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $title ) );
						?>
					</span>
				</button>
			<?php else : ?>
				<div class="cp-ld-my__pic cp-ld-my__pic--none"<?php echo CP_LD_Store_Images::attrs( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in attrs(). ?> data-img-class="">
					<span class="cp-ld-my__pdf" aria-hidden="true">PDF</span>
				</div>
			<?php endif; ?>
			<div class="cp-ld-my__body">
				<?php if ( $show_name && $name ) : ?>
					<p class="cp-ld-my__who"><?php echo esc_html( $name ); ?></p>
				<?php endif; ?>
				<h3 class="cp-ld-my__title"><?php echo esc_html( $title ); ?></h3>
				<p class="cp-ld-my__meta">
					<span class="cp-ld-my__type"><?php echo esc_html( CP_LD_Store::type_label( $row->post_type ) ); ?></span>
					<?php if ( $date ) : ?>
						<span><?php echo esc_html( $date ); ?></span>
					<?php endif; ?>
				</p>
				<?php if ( $row->cert_number ) : ?>
					<p class="cp-ld-my__id"><span class="screen-reader-text"><?php esc_html_e( 'Certificate ID', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>: </span><?php echo esc_html( $row->cert_number ); ?></p>
				<?php endif; ?>
				<div class="cp-ld-my__actions">
					<?php if ( $pdf ) : ?>
						<a class="cp-ld-my__btn cp-ld-my__btn--primary" href="<?php echo esc_url( $pdf ); ?>"><?php esc_html_e( 'Download PDF', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
					<?php endif; ?>
					<?php if ( $verify && ! $own ) : ?>
						<a class="cp-ld-my__btn" href="<?php echo esc_url( $verify ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Verify', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
					<?php endif; ?>
				</div>
				<?php if ( $share ) : ?>
					<div class="cp-ld-my__share" data-id="<?php echo (int) $row->id; ?>">
						<label class="cp-ld-my__switch">
							<input type="checkbox" role="switch" <?php checked( (bool) $row->is_public ); ?>>
							<span class="cp-ld-my__track" aria-hidden="true"></span>
							<span><?php esc_html_e( 'Share', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						</label>
						<button type="button" class="cp-ld-my__copy" data-link="<?php echo esc_url( $verify ); ?>" <?php echo $row->is_public ? '' : 'hidden'; ?>><?php esc_html_e( 'Copy link', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button>
						<p class="cp-ld-my__share-note" role="status"></p>
					</div>
				<?php endif; ?>
			</div>
		</li>
		<?php
	}

	/** A certificate earned before the store was on: its own link opens it (and the store keeps it). */
	private static function waiting_card( array $w ) {
		?>
		<li class="cp-ld-my__card cp-ld-my__card--waiting">
			<div class="cp-ld-my__pic cp-ld-my__pic--none"><span class="cp-ld-my__pdf" aria-hidden="true">PDF</span></div>
			<div class="cp-ld-my__body">
				<h3 class="cp-ld-my__title"><?php echo esc_html( $w['title'] ); ?></h3>
				<p class="cp-ld-my__meta"><span class="cp-ld-my__type"><?php echo esc_html( CP_LD_Store::type_label( $w['type'] ) ); ?></span><?php echo $w['date'] ? '<span>' . esc_html( $w['date'] ) . '</span>' : ''; ?></p>
				<div class="cp-ld-my__actions">
					<a class="cp-ld-my__btn cp-ld-my__btn--primary" href="<?php echo esc_url( $w['link'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a>
				</div>
			</div>
		</li>
		<?php
	}

	/**
	 * Course certificates this learner earned that the store doesn't have yet (earned before it was on).
	 *
	 * @return array[] { type, post_id, title, date, link }
	 */
	private static function not_saved_yet( $user_id, array $mine ) {
		if ( ! function_exists( 'learndash_user_get_enrolled_courses' ) || ! function_exists( 'learndash_course_completed' ) ) {
			return array();
		}
		$have = array();
		foreach ( $mine as $r ) {
			$have[ (int) $r->post_id ] = CP_LD_Store_DB::files_exist( $r );
		}
		$out = array();
		foreach ( array_slice( (array) learndash_user_get_enrolled_courses( $user_id ), 0, 200 ) as $cid ) {
			$cid = (int) $cid;
			if ( ! empty( $have[ $cid ] ) || ! CP_LD_Store::template_of( $cid ) || ! learndash_course_completed( $user_id, $cid ) ) {
				continue;
			}
			$link = CP_LD_Store_Earned::link_for( 'course', $user_id, $cid );
			if ( ! $link ) {
				continue;
			}
			$when  = CP_LD_Certificate_Gate::get_completion_timestamp( $user_id, $cid );
			$out[] = array(
				'type'    => 'course',
				'post_id' => $cid,
				'title'   => get_the_title( $cid ),
				'date'    => $when ? wp_date( get_option( 'date_format' ), $when ) : '',
				'link'    => $link,
			);
		}
		return $out;
	}

	/** A learner shares (or stops sharing) one of their certificates. */
	public function ajax_share() {
		check_ajax_referer( 'cp_ld_store_share', 'nonce' );
		$id  = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$row = $id ? CP_LD_Store_DB::get( $id ) : null;
		if ( ! $row || (int) $row->user_id !== get_current_user_id() || ! CP_LD_Store::get( 'sharing' ) ) {
			wp_send_json_error( __( 'That did not work. Please try again.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 403 );
		}
		$on = ! empty( $_POST['public'] );
		CP_LD_Store_DB::update( $id, array( 'is_public' => $on ? 1 : 0 ) );
		wp_send_json_success( array( 'public' => $on ) );
	}

	/** A shared certificate's picture, on its verification page. */
	public function verify_picture( $user_id, $post_id ) {
		if ( ! $user_id || ! $post_id || ! CP_LD_Store::on() || ! CP_LD_Store::get( 'sharing' ) || ! CP_LD_Store_DB::exists() ) {
			return;
		}
		$row = CP_LD_Store_DB::get_for( $user_id, $post_id );
		if ( ! $row || empty( $row->is_public ) || ! $row->jpg_file || ! CP_LD_Store_Files::exists( $row->jpg_file ) ) {
			return;
		}
		$url = CP_LD_Store_Files::url( $row, 'jpg' );
		echo '<figure class="vc-picture"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url ) . '" alt="' . esc_attr__( 'The certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '"></a>';
		echo '<figcaption class="vc-picture__note">' . esc_html__( 'Shared by its owner.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</figcaption></figure>';
	}

	/**
	 * Links Certificate Library made keep working: ?certlib_view=<certificate ID> opens the verification page;
	 * ?certlib_file=<its record>&f=jpg|pdf sends the same certificate from this store.
	 */
	public function legacy_links() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only links; the file is still sent only to those allowed.
		if ( isset( $_GET['certlib_view'] ) && class_exists( 'CP_LD_Verification' ) ) {
			$row = CP_LD_Store_DB::exists() ? CP_LD_Store_DB::get_by_number( sanitize_text_field( wp_unslash( $_GET['certlib_view'] ) ) ) : null;
			if ( $row ) {
				wp_safe_redirect( CP_LD_Verification::get_verify_url( (int) $row->user_id, (int) $row->post_id ) );
				exit;
			}
		}
		if ( isset( $_GET['certlib_file'] ) ) {
			global $wpdb;
			$old = CP_LD_Store_DB::old_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Certificate Library's own table.
			$o   = $old ? $wpdb->get_row( $wpdb->prepare( 'SELECT user_id, post_id FROM %i WHERE id = %d', $old, absint( wp_unslash( $_GET['certlib_file'] ) ) ) ) : null;
			$row = $o ? CP_LD_Store_DB::get_for( $o->user_id, $o->post_id ) : null;
			if ( $row ) {
				$kind = ( isset( $_GET['f'] ) && 'pdf' === sanitize_key( wp_unslash( $_GET['f'] ) ) ) ? 'pdf' : 'jpg';
				wp_safe_redirect( CP_LD_Store_Files::url( $row, $kind ) );
				exit;
			}
		}
		// phpcs:enable
	}
}
