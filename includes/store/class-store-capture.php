<?php
/**
 * Saves a certificate the first time it is opened: the PDF exactly as LearnDash (and this plugin's QR code, photo
 * and ID) drew it, and an image of its first page.
 *
 * LearnDash makes a certificate's PDF when its link is opened. Just before (template_redirect, priority 4: LearnDash
 * draws at 5), an output buffer starts; when the request ends, the buffer holds the finished PDF, which is copied
 * into the store and sent on unchanged. Nothing about the download changes for the learner.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The capture.
 */
class CP_LD_Store_Capture {

	/** This request's certificate: user_id, post_id, type, cert_id. */
	private static $context = null;

	public function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_start' ), 4 );
		add_action( 'learndash_delete_user_data', array( $this, 'on_user_data_deleted' ) );
	}

	/** A certificate link: note which one, and start the buffer. */
	public function maybe_start() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- LearnDash checks its own cert-nonce on this request; these only say which certificate it is.
		if ( empty( $_GET['cert-nonce'] ) ) {
			return;
		}
		$user_id = isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : get_current_user_id();
		$post_id = 0;
		foreach ( array( 'course_id', 'quiz', 'group_id' ) as $key ) {
			if ( ! $post_id && ! empty( $_GET[ $key ] ) ) {
				$post_id = absint( wp_unslash( $_GET[ $key ] ) );
			}
		}
		// phpcs:enable
		$type = $post_id ? CP_LD_Store::type_of( $post_id ) : '';
		if ( ! $user_id || ! $type ) {
			return;
		}
		self::$context = array(
			'user_id' => $user_id,
			'post_id' => $post_id,
			'type'    => $type,
			'cert_id' => CP_LD_Store::template_of( $post_id ),
		);
		ob_start( array( __CLASS__, 'on_output' ) );
	}

	/** The request's output: a PDF is saved; everything is passed on unchanged. */
	public static function on_output( $buffer ) {
		if ( self::$context && strlen( $buffer ) > 100 && 0 === strpos( $buffer, '%PDF-' ) ) {
			try {
				self::save( $buffer, self::$context );
			} catch ( Exception $e ) {
				unset( $e ); // never break the learner's download
			}
		}
		return $buffer;
	}

	/**
	 * Keeps a certificate: once per learner and course, quiz or group. A copy saved before the QR code was on it is
	 * replaced the next time it is opened, so the store always holds the verifiable one.
	 *
	 * @return int The record's ID (0: not saved).
	 */
	public static function save( $pdf, array $c ) {
		$have = CP_LD_Store_DB::get_for( $c['user_id'], $c['post_id'] );
		if ( $have && CP_LD_Store_DB::files_exist( $have ) && ! empty( $have->qr ) ) {
			return (int) $have->id;
		}
		$number = CP_LD_Certificate_Gate::certificate_id( $c['user_id'], $c['post_id'] );
		$base   = $number ? $number : $c['user_id'] . '-' . $c['type'] . '-' . $c['post_id'];
		$pdf_f  = CP_LD_Store_Files::new_name( $base, 'pdf' );
		if ( ! CP_LD_Store_Files::write( $pdf_f, $pdf ) ) {
			return 0;
		}
		$jpg_f = CP_LD_Store_Files::new_name( $base, 'jpg' );
		if ( ! CP_LD_Store_Images::from_pdf( CP_LD_Store_Files::path( $pdf_f ), CP_LD_Store_Files::dir() . $jpg_f ) ) {
			$jpg_f = ''; // no image on this server: the admin's browser makes it later (class-store-images.php)
		}
		$earned = CP_LD_Certificate_Gate::get_completion_timestamp( $c['user_id'], $c['post_id'] );
		if ( $have ) {
			CP_LD_Store_DB::update(
				$have->id,
				array(
					'pdf_file'    => $pdf_f,
					'jpg_file'    => $jpg_f,
					'qr'          => 1,
					'cert_number' => $number,
				)
			);
			CP_LD_Store_Files::remove( $have->pdf_file );
			CP_LD_Store_Files::remove( $have->jpg_file );
			return (int) $have->id;
		}
		$id = CP_LD_Store_DB::insert(
			array(
				'user_id'     => $c['user_id'],
				'post_id'     => $c['post_id'],
				'cert_id'     => $c['cert_id'],
				'post_type'   => $c['type'],
				'cert_number' => $number,
				'pdf_file'    => $pdf_f,
				'jpg_file'    => $jpg_f,
				'qr'          => 1,
				'earned_at'   => $earned ? wp_date( 'Y-m-d H:i:s', $earned ) : null,
			)
		);
		if ( ! $id ) { // another request saved it first
			CP_LD_Store_Files::remove( $pdf_f );
			CP_LD_Store_Files::remove( $jpg_f );
			$again = CP_LD_Store_DB::get_for( $c['user_id'], $c['post_id'] );
			return $again ? (int) $again->id : 0;
		}
		/**
		 * A certificate was saved in the store.
		 *
		 * @param int $id The record's ID.
		 */
		do_action( 'cp_ld_store_saved', $id );
		return $id;
	}

	/** LearnDash cleared a learner's data (Reset): their saved files go; the records stay, marked "files deleted". */
	public function on_user_data_deleted( $user_id ) {
		$all = CP_LD_Store_DB::query(
			array(
				'user_id'  => (int) $user_id,
				'per_page' => 1000,
			)
		);
		foreach ( $all->items as $row ) {
			CP_LD_Store_Files::remove( $row->pdf_file );
			CP_LD_Store_Files::remove( $row->jpg_file );
		}
	}
}
