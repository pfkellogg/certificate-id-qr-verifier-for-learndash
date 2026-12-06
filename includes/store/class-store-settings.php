<?php
/**
 * Settings > Certificate Verifier > Certificate store: one switch to turn it on, then a few plain choices.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The store's settings tab.
 */
class CP_LD_Store_Settings {

	public function __construct() {
		add_action( 'admin_post_cp_ld_store_save', array( $this, 'save' ) );
		add_action( 'admin_post_cp_ld_store_page', array( $this, 'make_page' ) );
		add_action( 'admin_post_cp_ld_store_test', array( $this, 'test_email' ) );
		add_action( 'admin_post_cp_ld_store_import', array( $this, 'import' ) );
	}

	public static function enqueue() {
		wp_enqueue_style( 'cp-ld-settings', CP_LD_URL . 'assets/css/settings.css', array(), CP_LD_VERSION );
		wp_enqueue_style( 'cp-ld-store-admin', CP_LD_URL . 'assets/store/admin.css', array(), CP_LD_VERSION );
		wp_enqueue_script( 'cp-ld-store-settings', CP_LD_URL . 'assets/store/settings.js', array(), CP_LD_VERSION, true );
	}

	/** Back to the tab, with a message. */
	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'cp_ld_msg', $msg, CP_LD_Settings::url( 'store' ) ) );
		exit;
	}

	/** Checks a form post from the tab. */
	private static function check( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can do this.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 403 );
		}
		check_admin_referer( $action );
	}

	public function save() {
		self::check( 'cp_ld_store_save' );
		$was = CP_LD_Store::get( 'enabled' );
		$v   = array();
		foreach ( CP_LD_Store::defaults() as $k => $default ) {
			if ( is_bool( $default ) ) {
				$v[ $k ] = ! empty( $_POST[ $k ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
			}
		}
		$v['email_other'] = isset( $_POST['email_other'] ) ? sanitize_textarea_field( wp_unslash( $_POST['email_other'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		CP_LD_Store::save( $v );
		if ( $v['enabled'] ) {
			CP_LD_Store_DB::maybe_upgrade();
			CP_LD_Store_Files::ensure_dir();
		}
		self::back( $v['enabled'] && ! $was ? 'on' : 'saved' );
	}

	/** Makes the learners' "My Certificates" page (a draft is never left: it is published, ready to add to a menu). */
	public function make_page() {
		self::check( 'cp_ld_store_page' );
		$have = (int) CP_LD_Store::get( 'page_id' );
		if ( $have && 'publish' === get_post_status( $have ) ) {
			self::back( 'page' );
		}
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'My Certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'post_content' => '<!-- wp:cp-ld/my-certificates /-->',
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			CP_LD_Store::save( array( 'page_id' => $id ) );
		}
		self::back( 'page' );
	}

	/** A test email, to the admin, with the newest certificate (or a sample). */
	public function test_email() {
		self::check( 'cp_ld_store_test' );
		$me     = wp_get_current_user();
		$latest = CP_LD_Store_DB::exists() ? CP_LD_Store_DB::query( array( 'per_page' => 1 ) )->items : array();
		if ( $latest ) {
			$row = $latest[0];
		} else {
			$row             = CP_LD_Store_Email::placeholder( $me->ID, 0, 'course' );
			$row->post_title = __( 'Sample course', 'aikellogg-certificate-id-qr-verifier-for-learndash' );
			$row->cert_number = 'CERT-SAMPLE';
		}
		self::back( CP_LD_Store_Email::send( $row, array( $me->user_email ), array(), 'test' ) ? 'test' : 'test_failed' );
	}

	/** Brings Certificate Library's certificates in. */
	public function import() {
		self::check( 'cp_ld_store_import' );
		CP_LD_Store_DB::maybe_upgrade();
		$n = 0;
		do {
			$got = CP_LD_Store_DB::import_old( 200 );
			$n  += $got;
		} while ( $got && $n < 5000 );
		set_transient( 'cp_ld_store_imported', $n, MINUTE_IN_SECONDS );
		self::back( 'imported' );
	}

	/** A switch row. */
	private static function toggle( $key, $label, $help = '', $disabled = false ) {
		$id = 'cp-ld-store-' . str_replace( '_', '-', $key );
		?>
		<div class="cp-ld-store-row">
			<label class="cp-ld-switch" for="<?php echo esc_attr( $id ); ?>">
				<input type="checkbox" role="switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( (bool) CP_LD_Store::get( $key ) ); ?> <?php disabled( $disabled ); ?><?php echo $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?>>
				<span class="cp-ld-switch__track" aria-hidden="true"></span>
				<span class="cp-ld-switch__label"><?php echo esc_html( $label ); ?></span>
			</label>
			<?php if ( $help ) : ?>
				<p class="cp-ld-help" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** The messages after an action. */
	private static function message() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which message to show.
		$msg  = isset( $_GET['cp_ld_msg'] ) ? sanitize_key( wp_unslash( $_GET['cp_ld_msg'] ) ) : '';
		$list = array(
			'on'          => array( 'success', __( 'The certificate store is on. Every certificate is now saved when it is earned or opened.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ),
			'saved'       => array( 'success', __( 'Settings saved.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ),
			'page'        => array( 'success', __( 'The My Certificates page is ready. Add it to your menu so learners can find it.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ),
			'test'        => array( 'success', __( 'Test email sent to you. If it does not arrive, this site cannot send email yet: an SMTP plugin fixes that.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ),
			'test_failed' => array( 'error', __( 'The test email could not be sent: this site cannot send email yet. An SMTP plugin fixes that.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ),
			/* translators: %s: number of certificates */
			'imported'    => array( 'success', sprintf( __( '%s certificates brought in from Certificate Library.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), number_format_i18n( (int) get_transient( 'cp_ld_store_imported' ) ) ) ),
		);
		if ( isset( $list[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $list[ $msg ][0] ), esc_html( $list[ $msg ][1] ) );
		}
	}

	public static function render() {
		$s     = CP_LD_Store::all();
		$other = CP_LD_Store::other_plugin_active();
		$on    = CP_LD_Store::on();
		$count = CP_LD_Store_DB::count();
		$page  = (int) $s['page_id'];
		$page  = $page && 'publish' === get_post_status( $page ) ? $page : 0;
		$post  = admin_url( 'admin-post.php' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Certificate ID & QR Verifier', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h1>
			<?php CP_LD_Settings::tabs(); ?>
			<?php self::message(); ?>

			<div class="cp-ld-settings cp-ld-store-settings">

			<?php if ( $other ) : ?>
				<div class="cp-ld-store-card cp-ld-store-card--note">
					<h2><?php esc_html_e( 'Certificate Library for LearnDash is active', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h2>
					<p><?php esc_html_e( 'It already keeps your certificates, so this store stays off while it is active. To use this store instead: turn the store on below, bring in your certificates, then deactivate Certificate Library. Its own files are not touched.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( $post ); ?>" id="cp-ld-store-form">
				<input type="hidden" name="action" value="cp_ld_store_save">
				<?php wp_nonce_field( 'cp_ld_store_save' ); ?>

				<div class="cp-ld-mode cp-ld-store-hero <?php echo $on ? 'cp-ld-mode--required' : 'cp-ld-store-hero--off'; ?>">
					<div class="cp-ld-mode__icon"><span class="dashicons dashicons-awards" aria-hidden="true"></span></div>
					<div class="cp-ld-store-hero__text">
						<div class="cp-ld-mode__title"><?php esc_html_e( 'Keep a copy of every certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
						<div class="cp-ld-mode__desc"><?php esc_html_e( 'Each certificate your learners earn is saved as a PDF and a picture: to find, email and share, even if the course or certificate template changes later.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
						<?php if ( $other && $s['enabled'] ) : ?>
							<div class="cp-ld-store-paused"><?php esc_html_e( 'Paused: Certificate Library is active.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
						<?php endif; ?>
					</div>
					<label class="cp-ld-switch cp-ld-switch--big" for="cp-ld-store-enabled">
						<input type="checkbox" role="switch" id="cp-ld-store-enabled" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>>
						<span class="cp-ld-switch__track" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Certificate store on', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
					</label>
				</div>

				<div class="cp-ld-store-more" <?php echo $s['enabled'] ? '' : 'hidden'; ?>>

					<?php if ( $on ) : ?>
					<div class="cp-ld-store-stats">
						<a class="cp-ld-store-stat" href="<?php echo esc_url( CP_LD_Store_Admin::url() ); ?>">
							<strong><?php echo esc_html( number_format_i18n( $count ) ); ?></strong>
							<span><?php echo esc_html( _n( 'certificate saved', 'certificates saved', $count, 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ); ?></span>
							<em><?php esc_html_e( 'Open the Certificate Store →', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></em>
						</a>
						<div class="cp-ld-store-stat">
							<?php if ( $page ) : ?>
								<strong><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span></strong>
								<span><?php esc_html_e( 'Learners\' page is ready', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
								<em><a href="<?php echo esc_url( get_permalink( $page ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a> · <a href="<?php echo esc_url( get_edit_post_link( $page ) ); ?>"><?php esc_html_e( 'Edit', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></a></em>
							<?php else : ?>
								<strong><span class="dashicons dashicons-media-document" aria-hidden="true"></span></strong>
								<span><?php esc_html_e( 'Learners see theirs on a page', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
								<em><button type="submit" class="button button-small" form="cp-ld-store-page-form"><?php esc_html_e( 'Create the My Certificates page', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button></em>
							<?php endif; ?>
						</div>
						<div class="cp-ld-store-stat">
							<?php if ( CP_LD_Store_Images::server_can() ) : ?>
								<strong><span class="dashicons dashicons-format-image" aria-hidden="true"></span></strong>
								<span><?php esc_html_e( 'Pictures made on this server', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
							<?php else : ?>
								<strong><span class="dashicons dashicons-format-image" aria-hidden="true"></span></strong>
								<span><?php esc_html_e( 'Pictures made in your browser', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
								<em><?php esc_html_e( 'This server can\'t turn PDFs into pictures, so they are made when you open the Certificate Store.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></em>
							<?php endif; ?>
						</div>
					</div>
					<?php endif; ?>

					<section class="cp-ld-store-card" aria-labelledby="cp-ld-store-when">
						<h2 id="cp-ld-store-when"><?php esc_html_e( 'When certificates are saved', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h2>
						<?php
						self::toggle( 'save_on_earn', __( 'Save it the moment it is earned', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), __( 'When a learner completes a course or group, or passes a quiz. Off: saved the first time the certificate is opened.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) );
						?>
					</section>

					<section class="cp-ld-store-card" aria-labelledby="cp-ld-store-mail">
						<h2 id="cp-ld-store-mail"><?php esc_html_e( 'Email', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h2>
						<?php self::toggle( 'email', __( 'Email the certificate when it is earned', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), __( 'One email, with the PDF and picture attached.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ); ?>
						<fieldset class="cp-ld-store-who" <?php echo $s['email'] ? '' : 'disabled'; ?>>
							<legend><?php esc_html_e( 'Send it to', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></legend>
							<label><input type="checkbox" name="email_learner" value="1" <?php checked( $s['email_learner'] ); ?>> <?php esc_html_e( 'The learner', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
							<label><input type="checkbox" name="email_leaders" value="1" <?php checked( $s['email_leaders'] ); ?>> <?php esc_html_e( 'Their group leaders (a copy)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
							<label>
								<input type="checkbox" name="email_admin" value="1" <?php checked( $s['email_admin'] ); ?>>
								<?php
								/* translators: %s: the site admin's email address */
								echo esc_html( sprintf( __( 'The site admin, %s (a copy)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), get_option( 'admin_email' ) ) );
								?>
							</label>
							<label class="cp-ld-store-other"><?php esc_html_e( 'Also send a copy to (comma separated)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
								<input type="text" name="email_other" value="<?php echo esc_attr( $s['email_other'] ); ?>" placeholder="registrar@example.com" autocomplete="off">
							</label>
						</fieldset>
						<p class="cp-ld-store-inline">
							<button type="submit" class="button" form="cp-ld-store-test-form"><?php esc_html_e( 'Send me a test email', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button>
						</p>
					</section>

					<section class="cp-ld-store-card" aria-labelledby="cp-ld-store-who">
						<h2 id="cp-ld-store-who"><?php esc_html_e( 'Who sees them', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h2>
						<p class="cp-ld-help cp-ld-help--top"><?php esc_html_e( 'Learners always see their own. Administrators see all of them.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
						<?php
						self::toggle( 'leaders_see', __( 'Group leaders see their learners\' certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) );
						self::toggle( 'sharing', __( 'Learners can share a certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), __( 'Shared: its picture shows on its verification page (the one the QR code opens), for an employer or anyone with the link.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) );
						?>
					</section>

					<?php if ( ! $page ) : ?>
					<section class="cp-ld-store-card" aria-labelledby="cp-ld-store-learners">
						<h2 id="cp-ld-store-learners"><?php esc_html_e( 'Learners\' page', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h2>
						<p><?php esc_html_e( 'A page where each learner sees, downloads and shares their certificates (group leaders also see their learners\').', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
						<p class="cp-ld-store-inline">
							<button type="submit" class="button" form="cp-ld-store-page-form"><?php esc_html_e( 'Create the My Certificates page', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button>
							<span class="cp-ld-help">
								<?php
								/* translators: %s: the shortcode */
								printf( esc_html__( 'Or add the "My Certificates" block, or %s, to any page.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), '<code>[cp_ld_my_certificates]</code>' );
								?>
							</span>
						</p>
					</section>
					<?php endif; ?>

					<details class="cp-ld-store-card cp-ld-store-advanced">
						<summary><?php esc_html_e( 'Advanced', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></summary>
						<?php self::toggle( 'delete_on_uninstall', __( 'Delete the saved certificates when this plugin is deleted', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), __( 'Off: they stay on the site (in uploads/aikellogg-certificates), safe if the plugin is ever removed.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) ); ?>
						<p class="cp-ld-help">
							<?php
							/* translators: %s: Tools > Site Health */
							printf( esc_html__( 'Saving a certificate the moment it is earned needs this site to be able to reach itself (%s, "loopback request"). If it can\'t, certificates are still saved the first time they are opened.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), '<a href="' . esc_url( admin_url( 'site-health.php' ) ) . '">' . esc_html__( 'Tools > Site Health', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</a>' );
							?>
						</p>
					</details>
				</div>

				<p class="submit cp-ld-store-submit"><button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button></p>
			</form>

			<?php if ( $s['enabled'] && CP_LD_Store_DB::exists() && CP_LD_Store_DB::old_waiting() ) : ?>
				<form method="post" action="<?php echo esc_url( $post ); ?>" class="cp-ld-store-card cp-ld-store-card--note">
					<input type="hidden" name="action" value="cp_ld_store_import">
					<?php wp_nonce_field( 'cp_ld_store_import' ); ?>
					<h2><?php esc_html_e( 'Bring in your Certificate Library certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></h2>
					<p>
						<?php
						$n = CP_LD_Store_DB::old_waiting();
						/* translators: %s: number of certificates */
						echo esc_html( sprintf( _n( '%s certificate saved by Certificate Library is not in this store yet. Bring it in (a copy: Certificate Library\'s own files are not touched).', '%s certificates saved by Certificate Library are not in this store yet. Bring them in (copies: Certificate Library\'s own files are not touched).', $n, 'aikellogg-certificate-id-qr-verifier-for-learndash' ), number_format_i18n( $n ) ) );
						?>
					</p>
					<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Bring them in', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></button></p>
				</form>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( $post ); ?>" id="cp-ld-store-page-form" hidden><input type="hidden" name="action" value="cp_ld_store_page"><?php wp_nonce_field( 'cp_ld_store_page' ); ?></form>
			<form method="post" action="<?php echo esc_url( $post ); ?>" id="cp-ld-store-test-form" hidden><input type="hidden" name="action" value="cp_ld_store_test"><?php wp_nonce_field( 'cp_ld_store_test' ); ?></form>
			</div>
		</div>
		<?php
	}
}
