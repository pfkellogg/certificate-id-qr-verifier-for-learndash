<?php
/**
 * Certificate emails: when one is earned (to the learner, with copies), and sent by hand from the Certificate Store.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The emails.
 */
class CP_LD_Store_Email {

	/**
	 * Just earned: one email to the learner, with copies to the people chosen in the settings, the certificate
	 * attached (or linked, if it couldn't be saved).
	 *
	 * @param string      $type    course, quiz or group.
	 * @param int         $user_id The learner.
	 * @param int         $post_id The course, quiz or group.
	 * @param object|null $row     Its record, if it was saved.
	 */
	public static function send_earned( $type, $user_id, $post_id, $row ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$s  = CP_LD_Store::all();
		$to = array();
		$cc = self::copies( $user_id, $post_id, $type );
		if ( $s['email_learner'] && is_email( $user->user_email ) ) {
			$to[] = $user->user_email;
		}
		$cc = array_values( array_diff( $cc, array_map( 'strtolower', $to ) ) );
		if ( ! $to ) {
			if ( ! $cc ) {
				return false;
			}
			$to[] = array_shift( $cc ); // (the learner isn't sent one: the first copy is the recipient)
		}
		if ( ! $row ) {
			$row = self::placeholder( $user_id, $post_id, $type );
		}
		return self::send( $row, $to, $cc, 'earned' );
	}

	/** The copies the settings ask for: the learner's own group leaders, the admin, other addresses. */
	public static function copies( $user_id, $post_id, $type ) {
		$s  = CP_LD_Store::all();
		$cc = array();
		if ( $s['email_leaders'] ) {
			foreach ( self::leaders_for( $user_id, $post_id, $type ) as $l ) {
				$cc[] = $l->user_email;
			}
		}
		if ( $s['email_admin'] ) {
			$cc[] = get_option( 'admin_email' );
		}
		$cc = array_merge( $cc, CP_LD_Store::addresses( $s['email_other'] ) );
		return array_values( array_unique( array_filter( array_map( 'strtolower', $cc ), 'is_email' ) ) );
	}

	/** A record for a certificate that isn't saved (the email then links to it). */
	public static function placeholder( $user_id, $post_id, $type ) {
		return (object) array(
			'id'          => 0,
			'user_id'     => $user_id,
			'post_id'     => $post_id,
			'post_type'   => $type,
			'cert_number' => CP_LD_Certificate_Gate::certificate_id( $user_id, $post_id ),
			'jpg_file'    => '',
			'pdf_file'    => '',
			'is_public'   => 0,
			'created_at'  => current_time( 'mysql' ),
		);
	}

	/**
	 * The learner's own group leaders: of the group (a group certificate), else of the learner's groups that include
	 * the course (or the quiz's course), else of all the learner's groups.
	 *
	 * @return WP_User[]
	 */
	public static function leaders_for( $user_id, $post_id, $type ) {
		if ( ! function_exists( 'learndash_get_groups_administrator_ids' ) ) {
			return array();
		}
		if ( 'group' === $type ) {
			$groups = array( (int) $post_id );
		} else {
			$groups = function_exists( 'learndash_get_users_group_ids' ) ? array_map( 'intval', (array) learndash_get_users_group_ids( $user_id ) ) : array();
			$course = 'quiz' === $type && function_exists( 'learndash_get_course_id' ) ? (int) learndash_get_course_id( $post_id ) : (int) $post_id;
			if ( $groups && $course && function_exists( 'learndash_get_course_groups' ) ) {
				$with = array_values( array_intersect( $groups, array_map( 'intval', (array) learndash_get_course_groups( $course ) ) ) );
				if ( $with ) {
					$groups = $with;
				}
			}
		}
		$out = array();
		foreach ( $groups as $gid ) {
			foreach ( (array) learndash_get_groups_administrator_ids( $gid ) as $lid ) {
				$u = get_userdata( $lid );
				if ( $u && (int) $u->ID !== (int) $user_id ) {
					$out[ $u->ID ] = $u;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Sends a certificate email.
	 *
	 * @param object $row     The record.
	 * @param array  $to      Addresses.
	 * @param array  $cc      Copies.
	 * @param string $kind    'earned' (to the learner who just earned it), 'sent' (sent by hand) or 'test'.
	 * @param string $message A note to add.
	 * @return bool
	 */
	public static function send( $row, array $to, array $cc = array(), $kind = 'sent', $message = '' ) {
		$files = array();
		foreach ( array( $row->pdf_file, $row->jpg_file ) as $f ) {
			if ( $f && CP_LD_Store_Files::exists( $f ) ) {
				$files[] = CP_LD_Store_Files::path( $f );
			}
		}
		$user  = get_userdata( $row->user_id );
		$name  = $user ? $user->display_name : '#' . $row->user_id;
		$title = ! empty( $row->post_title ) ? $row->post_title : ( $row->post_id ? get_the_title( $row->post_id ) : '' );
		$title = $title ? wp_strip_all_tags( $title ) : '#' . $row->post_id;
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$date  = CP_LD_Store::date( ! empty( $row->earned_at ) ? $row->earned_at : $row->created_at );

		if ( 'earned' === $kind ) {
			/* translators: 1: site name, 2: course, quiz or group name */
			$subject = sprintf( __( '[%1$s] Your certificate: %2$s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $site, $title );
			/* translators: %s: the learner's name */
			$head = sprintf( __( 'Congratulations, %s!', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $name );
			/* translators: %s: course, quiz or group name */
			$lead = sprintf( __( 'You earned your certificate for %s.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $title );
		} else {
			/* translators: 1: site name, 2: the learner's name, 3: course, quiz or group name */
			$subject = sprintf( __( '[%1$s] Certificate: %2$s, %3$s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $site, $name, $title );
			$head    = 'test' === $kind ? __( 'A test of your certificate emails', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) : __( 'A certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' );
			/* translators: 1: the learner's name, 2: course, quiz or group name */
			$lead = sprintf( __( '%1$s earned a certificate for %2$s.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $name, $title );
		}

		$rows = array(
			__( 'Learner', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) => $name,
			CP_LD_Store::type_label( $row->post_type ) => $title,
			__( 'Certificate ID', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) => (string) $row->cert_number,
			__( 'Earned', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) => $date,
		);
		$verify = $row->post_id && class_exists( 'CP_LD_Verification' ) ? CP_LD_Verification::get_verify_url( (int) $row->user_id, (int) $row->post_id ) : '';

		$b  = '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;max-width:600px;margin:0 auto;color:#1d2327;">';
		$b .= '<h2 style="margin:0 0 8px;color:#1d2327;">' . esc_html( $head ) . '</h2>';
		$b .= '<p style="font-size:15px;margin:0 0 16px;">' . esc_html( $lead ) . '</p>';
		$b .= '<table style="border-collapse:collapse;margin:0 0 16px;">';
		foreach ( $rows as $label => $value ) {
			if ( '' !== $value ) {
				$b .= '<tr><td style="padding:4px 16px 4px 0;color:#646970;font-size:13px;">' . esc_html( $label ) . '</td><td style="padding:4px 0;font-size:14px;font-weight:600;">' . esc_html( $value ) . '</td></tr>';
			}
		}
		$b .= '</table>';
		if ( '' !== trim( $message ) ) {
			$b .= '<div style="padding:12px 16px;background:#f6f7f7;border-left:4px solid #2271b1;margin:0 0 16px;">' . nl2br( esc_html( $message ) ) . '</div>';
		}
		if ( $files ) {
			$b .= '<p style="font-size:14px;">' . esc_html__( 'The certificate is attached (PDF and image).', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</p>';
		} elseif ( $row->post_id ) {
			$b .= '<p style="font-size:14px;"><a href="' . esc_url( get_permalink( $row->post_id ) ) . '">' . esc_html__( 'Log in to download the certificate', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</a></p>';
		}
		if ( $verify ) {
			$b .= '<p style="font-size:14px;"><a href="' . esc_url( $verify ) . '">' . esc_html__( 'Check that it is genuine', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</a></p>';
		}
		/* translators: %s: site name */
		$b .= '<p style="color:#8c8f94;font-size:12px;margin-top:24px;">' . esc_html( sprintf( __( 'Sent by %s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), $site ) ) . '</p></div>';

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		foreach ( $cc as $c ) {
			$headers[] = 'Cc: ' . $c;
		}
		/**
		 * Filters a certificate email before it is sent.
		 *
		 * @param array  $mail { to, subject, body, headers, attachments }.
		 * @param object $row  The certificate.
		 * @param string $kind earned, sent or test.
		 */
		$mail = apply_filters(
			'cp_ld_store_email',
			array(
				'to'          => $to,
				'subject'     => $subject,
				'body'        => $b,
				'headers'     => $headers,
				'attachments' => $files,
			),
			$row,
			$kind
		);
		return wp_mail( $mail['to'], $mail['subject'], $mail['body'], $mail['headers'], $mail['attachments'] );
	}
}
