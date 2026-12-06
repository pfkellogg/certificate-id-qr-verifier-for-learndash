<?php
/**
 * A certificate the moment it is earned: a course completed, a quiz passed, a group completed.
 *
 * LearnDash only draws a certificate when its link is opened. So when one is earned (and "Save it the moment it is
 * earned" is on), a background job a few seconds later opens the link the way the learner would: the capture
 * (class-store-capture.php) then keeps it exactly as LearnDash and this plugin draw it. Then, if chosen, one email
 * goes out with it: to the learner, with copies to their group leaders, the site admin and other addresses.
 *
 * How the job opens it as the learner: a one-time key, made for that learner and that certificate, good for two
 * minutes and one request, that only works on a certificate link. No password, cookie or login session is made.
 * Sites that can't reach themselves (some hosts block it: Tools > Site Health, "loopback request") still get the
 * email, with a link to the certificate instead of the files.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Certificates as they are earned.
 */
class CP_LD_Store_Earned {

	const HOOK = 'cp_ld_store_earned';
	const META = 'cp_ld_store_earned_'; // + post ID (user meta): when it was handled, so it happens once
	const KEY  = 'cp_ld_store_key';

	public function __construct() {
		add_action( 'learndash_course_completed', array( $this, 'on_course' ), 20 );
		add_action( 'learndash_quiz_completed', array( $this, 'on_quiz' ), 20, 2 );
		add_action( 'learndash_group_completed', array( $this, 'on_group' ), 20 );
		add_action( self::HOOK, array( $this, 'process' ), 10, 3 );
		// (The one-time key's filter is added when the plugin loads: the current user can be asked for before this.)
	}

	public function on_course( $data ) {
		if ( ! empty( $data['user']->ID ) && ! empty( $data['course']->ID ) ) {
			$this->earned( 'course', (int) $data['user']->ID, (int) $data['course']->ID );
		}
	}

	public function on_quiz( $quizdata, $user ) {
		if ( empty( $user->ID ) || empty( $quizdata['quiz'] ) || empty( $quizdata['pass'] ) ) {
			return;
		}
		$quiz = $quizdata['quiz'] instanceof WP_Post ? $quizdata['quiz']->ID : (int) $quizdata['quiz'];
		$this->earned( 'quiz', (int) $user->ID, $quiz );
	}

	public function on_group( $data ) {
		if ( ! empty( $data['user']->ID ) && ! empty( $data['group']->ID ) ) {
			$this->earned( 'group', (int) $data['user']->ID, (int) $data['group']->ID );
		}
	}

	/** Earned: handled in the background (the learner's page isn't slowed), once. */
	public function earned( $type, $user_id, $post_id ) {
		if ( ! CP_LD_Store::template_of( $post_id ) || get_user_meta( $user_id, self::META . $post_id, true ) ) {
			return;
		}
		if ( ! CP_LD_Store::get( 'save_on_earn' ) && ! CP_LD_Store::get( 'email' ) ) {
			return;
		}
		$args = array( $type, $user_id, $post_id );
		if ( ! wp_next_scheduled( self::HOOK, $args ) ) {
			wp_schedule_single_event( time(), self::HOOK, $args );
		}
	}

	/** The background job: save it, then email it. */
	public function process( $type, $user_id, $post_id ) {
		$user_id = (int) $user_id;
		$post_id = (int) $post_id;
		if ( get_user_meta( $user_id, self::META . $post_id, true ) || ! CP_LD_Store::template_of( $post_id ) ) {
			return;
		}
		update_user_meta( $user_id, self::META . $post_id, time() );
		$row = CP_LD_Store_DB::get_for( $user_id, $post_id );
		if ( CP_LD_Store::get( 'save_on_earn' ) && ( ! $row || ! CP_LD_Store_DB::files_exist( $row ) ) ) {
			self::fetch( $type, $user_id, $post_id );
			$row = CP_LD_Store_DB::get_for( $user_id, $post_id );
		}
		if ( CP_LD_Store::get( 'email' ) ) {
			CP_LD_Store_Email::send_earned( $type, $user_id, $post_id, $row );
		}
	}

	/** The certificate's own link for this learner, as LearnDash makes it for them. */
	public static function link_for( $type, $user_id, $post_id ) {
		if ( 'quiz' === $type && function_exists( 'learndash_get_certificate_link' ) ) {
			$link = learndash_get_certificate_link( $post_id, $user_id );
		} elseif ( 'group' === $type && function_exists( 'learndash_get_group_certificate_link' ) ) {
			$link = learndash_get_group_certificate_link( $post_id, $user_id );
		} elseif ( function_exists( 'learndash_get_course_certificate_link' ) ) {
			$link = learndash_get_course_certificate_link( $post_id, $user_id );
		} else {
			$link = '';
		}
		if ( $link && preg_match( '/href=["\']([^"\']+)/', $link, $m ) ) {
			$link = $m[1]; // (some versions give an <a> tag for quizzes)
		}
		return html_entity_decode( (string) $link );
	}

	/**
	 * Opens the certificate as the learner, so the capture keeps it. True when the store has it now.
	 */
	public static function fetch( $type, $user_id, $post_id ) {
		// The link and its nonce, made for the learner with no login session (as the key's request will have).
		$was_user   = get_current_user_id();
		$had_cookie = isset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		$cookie     = $had_cookie ? $_COOKIE[ LOGGED_IN_COOKIE ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- put back unchanged below.
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( $user_id );
		$link = self::link_for( $type, $user_id, $post_id );
		wp_set_current_user( $was_user );
		if ( $had_cookie ) {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
		}
		if ( ! $link || false === strpos( $link, 'cert-nonce' ) ) {
			return false; // no certificate link (a photo still needed, or the certificate isn't available)
		}
		$key = wp_generate_password( 40, false, false );
		set_transient( self::KEY . '_' . md5( $key ), array( 'user' => $user_id, 'post' => $post_id ), 2 * MINUTE_IN_SECONDS );
		$r = wp_remote_get(
			add_query_arg( self::KEY, $key, $link ),
			array(
				'timeout'     => 60,
				'redirection' => 0,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for requests to the site itself.
			)
		);
		delete_transient( self::KEY . '_' . md5( $key ) );
		return ! is_wp_error( $r ) && 0 === strpos( wp_remote_retrieve_body( $r ), '%PDF-' );
	}

	/**
	 * The one-time key: on a certificate link of the learner and post it was made for, that learner is the user for
	 * this one request. Anything else (no key, a used or old key, another link) changes nothing.
	 */
	public static function key_user( $user_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the key is the check (one use, two minutes, one learner and certificate); LearnDash still checks its own cert-nonce.
		if ( $user_id || empty( $_GET[ self::KEY ] ) || empty( $_GET['cert-nonce'] ) ) {
			return $user_id;
		}
		$key  = sanitize_text_field( wp_unslash( $_GET[ self::KEY ] ) );
		$name = self::KEY . '_' . md5( $key );
		$made = get_transient( $name );
		if ( ! is_array( $made ) ) {
			return $user_id;
		}
		delete_transient( $name );
		$asked = isset( $_GET['user'] ) ? absint( wp_unslash( $_GET['user'] ) ) : 0;
		$post  = 0;
		foreach ( array( 'course_id', 'quiz', 'group_id' ) as $k ) {
			if ( ! $post && ! empty( $_GET[ $k ] ) ) {
				$post = absint( wp_unslash( $_GET[ $k ] ) );
			}
		}
		// phpcs:enable
		if ( (int) $made['post'] !== $post || ( $asked && (int) $made['user'] !== $asked ) ) {
			return $user_id;
		}
		return (int) $made['user'];
	}
}
