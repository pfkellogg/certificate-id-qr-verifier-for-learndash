<?php
/**
 * Certificate layout chooser: a box on the LearnDash certificate edit screen where the QR code (and the learner
 * photo, when photos are on) are dragged into place on a picture of the page, with one-click Landscape and Portrait
 * starting points that use the plugin's navy-and-gold background.
 *
 * Saved per certificate in post meta _cp_ld_layout. Numbers typed in the template's [cp_ld_certificate qr_x=".."]
 * shortcode still win, so existing certificates don't move.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class CP_LD_Layout {

	const META = '_cp_ld_layout';

	/** Bundled backgrounds: file in assets/backgrounds, LearnDash orientation, and where things go on it (mm). */
	public static function presets() {
		return array(
			'landscape' => array(
				'label'       => __( 'Landscape', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'file'        => 'certificate-background-landscape.jpg',
				'orientation' => 'L',
				'qr_x'        => 211,
				'qr_y'        => 148,
				'qr_size'     => 26,
				'photo_x'     => 42.4,
				'photo_y'     => 148,
				'photo_size'  => 26,
			),
			'portrait'  => array(
				'label'       => __( 'Portrait', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'file'        => 'certificate-background-portrait.jpg',
				'orientation' => 'P',
				'qr_x'        => 150,
				'qr_y'        => 212,
				'qr_size'     => 28,
				'photo_x'     => 37.9,
				'photo_y'     => 212,
				'photo_size'  => 28,
			),
		);
	}

	public function __construct() {
		add_action( 'add_meta_boxes_sfwd-certificates', array( $this, 'add_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'save_post_sfwd-certificates', array( $this, 'save' ), 10, 2 );
		add_action( 'wp_ajax_cp_ld_layout_background', array( $this, 'ajax_background' ) );
	}

	/**
	 * The saved layout of a certificate, or an empty array for "automatic".
	 *
	 * @param int $cert_id Certificate post ID.
	 * @return array qr_x, qr_y, qr_size, photo_x, photo_y, photo_size, show_url (mm; show_url 0/1).
	 */
	public static function get( $cert_id ) {
		$l = get_post_meta( (int) $cert_id, self::META, true );
		if ( ! is_array( $l ) || empty( $l['mode'] ) || 'custom' !== $l['mode'] ) {
			return array();
		}
		$out = array();
		foreach ( array( 'qr_x', 'qr_y', 'qr_size', 'photo_x', 'photo_y', 'photo_size', 'show_url' ) as $k ) {
			if ( isset( $l[ $k ] ) && is_numeric( $l[ $k ] ) ) {
				$out[ $k ] = (float) $l[ $k ];
			}
		}
		return $out;
	}

	public function add_box() {
		add_meta_box(
			'cp-ld-layout',
			__( 'Certificate layout: QR code and photo', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			array( $this, 'render' ),
			'sfwd-certificates',
			'normal',
			'high'
		);
	}

	public function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'sfwd-certificates' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'cp-ld-layout', CP_LD_URL . 'assets/css/layout.css', array(), CP_LD_VERSION );
		wp_enqueue_script( 'cp-ld-layout', CP_LD_URL . 'assets/js/layout.js', array(), CP_LD_VERSION, true );
		$presets = array();
		foreach ( self::presets() as $key => $p ) {
			$p['url']        = CP_LD_URL . 'assets/backgrounds/' . $p['file'];
			$presets[ $key ] = $p;
		}
		wp_localize_script(
			'cp-ld-layout',
			'cpLdLayout',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cp_ld_layout_bg' ),
				'presets' => $presets,
				'photoOn' => ! CP_LD_Settings::is_photo_bypassed(),
				'i18n'    => array(
					'scan'    => __( 'Scan to verify', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'photo'   => __( 'Photo', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'working' => __( 'Adding the background…', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'done'    => __( 'Done. Update the certificate to save it.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					'failed'  => __( 'The background could not be added. The positions are set; choose a featured image yourself.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				),
			)
		);
	}

	public function render( $post ) {
		wp_nonce_field( 'cp_ld_layout_' . $post->ID, 'cp_ld_layout_nonce' );
		$saved = get_post_meta( $post->ID, self::META, true );
		$saved = is_array( $saved ) ? $saved : array();
		$mode  = ( isset( $saved['mode'] ) && 'custom' === $saved['mode'] ) ? 'custom' : 'auto';
		$v     = function ( $k, $d ) use ( $saved ) {
			return isset( $saved[ $k ] ) && is_numeric( $saved[ $k ] ) ? (float) $saved[ $k ] : $d;
		};
		$overridden = preg_match( '/\[cp_ld_certificate\b[^\]]*\b(qr_x|qr_y|qr_size|photo_x|photo_y|photo_size)\s*=/', (string) $post->post_content );
		?>
		<div class="cp-ld-layout" data-mode="<?php echo esc_attr( $mode ); ?>">
			<p class="cp-ld-layout-start">
				<strong><?php esc_html_e( 'Start from:', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></strong>
				<?php foreach ( self::presets() as $key => $p ) : ?>
					<button type="button" class="button cp-ld-layout-preset" data-preset="<?php echo esc_attr( $key ); ?>">
						<?php
						/* translators: %s: Landscape or Portrait */
						echo esc_html( sprintf( __( '%s, navy and gold', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $p['label'] ) );
						?>
					</button>
				<?php endforeach; ?>
				<span class="cp-ld-layout-status" aria-live="polite"></span>
			</p>
			<p class="description"><?php esc_html_e( 'A starting point sets the page direction, the background (as the featured image) and where the QR code goes. Then drag to fine-tune.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>

			<fieldset class="cp-ld-layout-mode">
				<label><input type="radio" name="cp_ld_layout[mode]" value="auto" <?php checked( 'auto', $mode ); ?> /> <?php esc_html_e( 'Automatic: QR code in the bottom-right corner', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
				<label><input type="radio" name="cp_ld_layout[mode]" value="custom" <?php checked( 'custom', $mode ); ?> /> <?php esc_html_e( 'Where I place it below', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
			</fieldset>

			<?php if ( $overridden ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'This certificate\'s [cp_ld_certificate] shortcode has its own positions (qr_x, qr_y…). Those still win. Remove them from the shortcode to use this layout.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p></div>
			<?php endif; ?>

			<div class="cp-ld-layout-stage-wrap">
				<div class="cp-ld-layout-stage" role="group" aria-label="<?php esc_attr_e( 'Certificate page', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>">
					<div class="cp-ld-layout-item cp-ld-layout-qr" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'QR code: drag, or use the arrow keys (Shift for 5 mm)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>" data-item="qr">
						<div class="cp-ld-layout-qr-box"></div>
						<div class="cp-ld-layout-label"></div>
						<div class="cp-ld-layout-url">https://…</div>
					</div>
					<div class="cp-ld-layout-item cp-ld-layout-photo" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Learner photo: drag, or use the arrow keys (Shift for 5 mm)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>" data-item="photo"></div>
				</div>
				<p class="cp-ld-layout-page description"></p>
			</div>

			<table class="cp-ld-layout-fields">
				<tr>
					<th scope="row"><?php esc_html_e( 'QR code (mm)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></th>
					<td>
						<label><?php esc_html_e( 'From left', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="number" step="0.1" min="0" name="cp_ld_layout[qr_x]" data-k="qr_x" value="<?php echo esc_attr( $v( 'qr_x', '' ) ); ?>" /></label>
						<label><?php esc_html_e( 'From top', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="number" step="0.1" min="0" name="cp_ld_layout[qr_y]" data-k="qr_y" value="<?php echo esc_attr( $v( 'qr_y', '' ) ); ?>" /></label>
						<label><?php esc_html_e( 'Size', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="number" step="1" min="15" max="80" name="cp_ld_layout[qr_size]" data-k="qr_size" value="<?php echo esc_attr( $v( 'qr_size', 32 ) ); ?>" /></label>
						<label><input type="checkbox" name="cp_ld_layout[show_url]" data-k="show_url" value="1" <?php checked( 1, (int) $v( 'show_url', 0 ) ); ?> /> <?php esc_html_e( 'Print the link under it', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></label>
					</td>
				</tr>
				<tr class="cp-ld-layout-photo-row">
					<th scope="row"><?php esc_html_e( 'Learner photo (mm)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></th>
					<td>
						<label><?php esc_html_e( 'From left', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="number" step="0.1" min="0" name="cp_ld_layout[photo_x]" data-k="photo_x" value="<?php echo esc_attr( $v( 'photo_x', '' ) ); ?>" /></label>
						<label><?php esc_html_e( 'From top', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="number" step="0.1" min="0" name="cp_ld_layout[photo_y]" data-k="photo_y" value="<?php echo esc_attr( $v( 'photo_y', '' ) ); ?>" /></label>
						<label><?php esc_html_e( 'Size', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?> <input type="number" step="1" min="10" max="80" name="cp_ld_layout[photo_size]" data-k="photo_size" value="<?php echo esc_attr( $v( 'photo_size', 24 ) ); ?>" /></label>
					</td>
				</tr>
			</table>
			<p class="description cp-ld-layout-photo-off"><?php esc_html_e( 'Learner photos are off (Settings → Certificate Verifier), so only the QR code is placed.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></p>
		</div>
		<?php
	}

	public function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['cp_ld_layout_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cp_ld_layout_nonce'] ) ), 'cp_ld_layout_' . $post_id )
			|| ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is checked below.
		$in  = isset( $_POST['cp_ld_layout'] ) && is_array( $_POST['cp_ld_layout'] ) ? wp_unslash( $_POST['cp_ld_layout'] ) : array();
		$out = array( 'mode' => ( isset( $in['mode'] ) && 'custom' === $in['mode'] ) ? 'custom' : 'auto' );
		$lim = array(
			'qr_x'       => array( 0, 600 ),
			'qr_y'       => array( 0, 600 ),
			'qr_size'    => array( 15, 80 ),
			'photo_x'    => array( 0, 600 ),
			'photo_y'    => array( 0, 600 ),
			'photo_size' => array( 10, 80 ),
		);
		foreach ( $lim as $k => $r ) {
			if ( isset( $in[ $k ] ) && is_numeric( $in[ $k ] ) ) {
				$out[ $k ] = round( min( $r[1], max( $r[0], (float) $in[ $k ] ) ), 1 );
			}
		}
		$out['show_url'] = empty( $in['show_url'] ) ? 0 : 1;
		update_post_meta( $post_id, self::META, $out );
	}

	/**
	 * Adds a bundled background to the Media Library (once; later calls reuse it) and returns its ID and URL, for the
	 * editor to set as the featured image.
	 */
	public function ajax_background() {
		check_ajax_referer( 'cp_ld_layout_bg', 'nonce' );
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( null, 403 );
		}
		$key     = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$presets = self::presets();
		if ( ! isset( $presets[ $key ] ) ) {
			wp_send_json_error( null, 400 );
		}
		$post_id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0;
		if ( $post_id && ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( null, 403 );
		}
		$option = 'cp_ld_layout_bg_' . $key;
		$id     = (int) get_option( $option );
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			$src = CP_LD_DIR . 'assets/backgrounds/' . $presets[ $key ]['file'];
			$tmp = wp_tempnam( $presets[ $key ]['file'] );
			if ( ! $tmp || ! copy( $src, $tmp ) ) {
				wp_send_json_error( null, 500 );
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$id = media_handle_sideload(
				array(
					'name'     => $presets[ $key ]['file'],
					'tmp_name' => $tmp,
				),
				0,
				/* translators: %s: Landscape or Portrait */
				sprintf( __( 'Certificate background, %s (navy and gold)', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $presets[ $key ]['label'] )
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $tmp );
				wp_send_json_error( null, 500 );
			}
			update_option( $option, (int) $id, false );
		}
		wp_send_json_success(
			array(
				'id'    => (int) $id,
				'url'   => wp_get_attachment_image_url( $id, 'medium' ),
				'thumb' => self::featured_box_html( $id, $post_id ),
			)
		);
	}

	/** The classic editor's featured image box HTML, so the box shows the new image at once. */
	private static function featured_box_html( $id, $post_id ) {
		if ( ! $post_id ) {
			return '';
		}
		if ( ! function_exists( '_wp_post_thumbnail_html' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		return _wp_post_thumbnail_html( $id, $post_id );
	}
}
