<?php
/**
 * The picture of each certificate (its first page as a JPEG).
 *
 * Made on the server when PHP's Imagick can read PDFs. When it can't (many hosts), the administrator's browser makes
 * it with pdf.js the next time the Certificate Store page is open: each certificate without a picture is drawn,
 * checked here (a real JPEG of a sensible size) and kept. Only administrators can send one.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pictures.
 */
class CP_LD_Store_Images {

	const MAX_BYTES = 8388608; // 8 MB

	public function __construct() {
		add_action( 'wp_ajax_cp_ld_store_image', array( $this, 'ajax_save' ) );
	}

	/** This server can turn a PDF into a picture (PHP's Imagick, with Ghostscript behind it). */
	public static function server_can() {
		static $can = null;
		if ( null === $can ) {
			$can = false;
			if ( class_exists( 'Imagick' ) ) {
				try {
					$can = (bool) Imagick::queryFormats( 'PDF' );
				} catch ( Exception $e ) {
					$can = false;
				}
			}
		}
		return $can;
	}

	/** The first page of a PDF as a JPEG, on the server. */
	public static function from_pdf( $pdf_path, $jpg_path ) {
		if ( ! self::server_can() ) {
			return false;
		}
		try {
			$im = new Imagick();
			$im->setResolution( 200, 200 );
			$im->readImage( $pdf_path . '[0]' );
			$im->setImageBackgroundColor( 'white' );
			$im->setImageAlphaChannel( Imagick::ALPHACHANNEL_REMOVE );
			$im = $im->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
			$im->setImageFormat( 'jpeg' );
			$im->setImageCompressionQuality( 90 );
			$im->writeImage( $jpg_path );
			$im->clear();
			return file_exists( $jpg_path );
		} catch ( Exception $e ) {
			return false;
		}
	}

	/** The attributes that ask the admin's browser to make a certificate's picture ('' when not needed). */
	public static function attrs( $row ) {
		if ( ! current_user_can( 'manage_options' ) || $row->jpg_file || ! $row->pdf_file || ! CP_LD_Store_Files::exists( $row->pdf_file ) ) {
			return '';
		}
		return ' data-cp-ld-make="' . (int) $row->id . '" data-pdf="' . esc_url( CP_LD_Store_Files::url( $row, 'pdf' ) ) . '"';
	}

	/** pdf.js and the script that uses it, for an admin. */
	public static function enqueue() {
		if ( ! current_user_can( 'manage_options' ) || self::server_can() ) {
			return;
		}
		wp_enqueue_script( 'cp-ld-store-images', CP_LD_URL . 'assets/store/images.js', array(), CP_LD_VERSION, true );
		wp_localize_script(
			'cp-ld-store-images',
			'cpLdStoreImages',
			array(
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'cp_ld_store_image' ),
				'pdfjs'  => CP_LD_URL . 'assets/vendor/pdfjs/pdf.min.js',
				'worker' => CP_LD_URL . 'assets/vendor/pdfjs/pdf.worker.min.js',
				'fonts'  => CP_LD_URL . 'assets/vendor/pdfjs/standard_fonts/',
				'making' => __( 'Making the picture…', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			)
		);
	}

	/** A picture the admin's browser made: checked, kept, and linked to its certificate. */
	public function ajax_save() {
		check_ajax_referer( 'cp_ld_store_image', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Only administrators can do this.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 403 );
		}
		$id  = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$row = $id ? CP_LD_Store_DB::get( $id ) : null;
		if ( ! $row || ! $row->pdf_file || ! CP_LD_Store_Files::exists( $row->pdf_file ) ) {
			wp_send_json_error( __( 'Certificate not found.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 404 );
		}
		if ( $row->jpg_file && CP_LD_Store_Files::exists( $row->jpg_file ) ) {
			wp_send_json_success( array( 'url' => CP_LD_Store_Files::url( $row, 'jpg' ) ) );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- an uploaded file: checked below (uploaded, size, a real JPEG of certificate size).
		$f = isset( $_FILES['image'] ) ? $_FILES['image'] : null;
		if ( ! $f || ! empty( $f['error'] ) || ! is_uploaded_file( $f['tmp_name'] ) || $f['size'] < 1024 || $f['size'] > self::MAX_BYTES ) {
			wp_send_json_error( __( 'The picture did not arrive.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 400 );
		}
		$info = wp_getimagesize( $f['tmp_name'] );
		if ( ! $info || IMAGETYPE_JPEG !== $info[2] || $info[0] < 300 || $info[1] < 200 || $info[0] > 6000 || $info[1] > 6000 ) {
			wp_send_json_error( __( 'That is not a certificate picture.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 400 );
		}
		$name = CP_LD_Store_Files::new_name( $row->cert_number ? $row->cert_number : $row->user_id . '-' . $row->post_id, 'jpg' );
		CP_LD_Store_Files::ensure_dir();
		$fs = CP_LD_Store_Files::fs();
		if ( ! $fs || ! $fs->move( $f['tmp_name'], CP_LD_Store_Files::dir() . $name, true ) ) {
			wp_send_json_error( __( 'The picture could not be saved.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), 500 );
		}
		CP_LD_Store_DB::update( $id, array( 'jpg_file' => $name ) );
		$row->jpg_file = $name;
		wp_send_json_success( array( 'url' => CP_LD_Store_Files::url( $row, 'jpg' ) ) );
	}
}
