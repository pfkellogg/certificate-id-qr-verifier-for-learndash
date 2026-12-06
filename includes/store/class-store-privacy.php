<?php
/**
 * WordPress's privacy tools (Tools > Export / Erase Personal Data): a learner's saved certificates are listed in
 * their export, and removed (records and files) when their data is erased. Also a note for the privacy policy.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy.
 */
class CP_LD_Store_Privacy {

	public function __construct() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'erasers' ) );
		add_action( 'admin_init', array( $this, 'policy' ) );
		add_action( 'delete_user', array( $this, 'on_delete_user' ) );
	}

	public function exporters( $list ) {
		$list['cp-ld-certificates'] = array(
			'exporter_friendly_name' => __( 'Saved certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			'callback'               => array( $this, 'export' ),
		);
		return $list;
	}

	public function erasers( $list ) {
		$list['cp-ld-certificates'] = array(
			'eraser_friendly_name' => __( 'Saved certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $list;
	}

	/** The learner's certificates. */
	private static function rows_for( $email ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user || ! CP_LD_Store_DB::exists() ) {
			return array();
		}
		return CP_LD_Store_DB::query(
			array(
				'user_id'  => $user->ID,
				'per_page' => 1000,
			)
		)->items;
	}

	public function export( $email, $page = 1 ) {
		$data = array();
		foreach ( self::rows_for( $email ) as $r ) {
			$data[] = array(
				'group_id'    => 'cp-ld-certificates',
				'group_label' => __( 'Saved certificates', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'item_id'     => 'cp-ld-certificate-' . $r->id,
				'data'        => array(
					array(
						'name'  => CP_LD_Store::type_label( $r->post_type ),
						'value' => $r->post_title,
					),
					array(
						'name'  => __( 'Certificate ID', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
						'value' => $r->cert_number,
					),
					array(
						'name'  => __( 'Saved', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
						'value' => $r->created_at,
					),
					array(
						'name'  => __( 'Shared', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
						'value' => $r->is_public ? __( 'Yes', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) : __( 'No', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	public function erase( $email, $page = 1 ) {
		$n = self::remove_rows( self::rows_for( $email ) );
		return array(
			'items_removed'  => $n > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/** A deleted user's certificates go with them. */
	public function on_delete_user( $user_id ) {
		if ( CP_LD_Store_DB::exists() ) {
			self::remove_rows(
				CP_LD_Store_DB::query(
					array(
						'user_id'  => (int) $user_id,
						'per_page' => 1000,
					)
				)->items
			);
		}
	}

	private static function remove_rows( array $rows ) {
		foreach ( $rows as $r ) {
			CP_LD_Store_Files::remove( $r->pdf_file );
			CP_LD_Store_Files::remove( $r->jpg_file );
			CP_LD_Store_DB::delete( $r->id );
		}
		return count( $rows );
	}

	public function policy() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) && CP_LD_Store::on() ) {
			wp_add_privacy_policy_content(
				__( 'AIKellogg Certificate ID & QR Verifier for LearnDash', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				'<p>' . esc_html__( 'When you earn a certificate, this site keeps a copy of it (a PDF and a picture), with your name and the certificate\'s ID. You, the site\'s administrators and, if the site allows it, your group leaders can see it. If you share a certificate, its picture shows on its public verification page until you stop sharing it.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</p>'
			);
		}
	}
}
