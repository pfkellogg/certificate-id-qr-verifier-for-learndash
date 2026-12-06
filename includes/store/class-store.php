<?php
/**
 * The certificate store: a copy of every certificate a learner earns, kept on the site as a PDF and an image.
 *
 * It is switched on in Settings > Certificate Verifier > Certificate store (off until then). Once on:
 *   - every LearnDash certificate is saved the first time it is opened (class-store-capture.php), and, if chosen,
 *     the moment it is earned (class-store-earned.php), then emailed to the learner and whoever the admin picks;
 *   - LearnDash LMS > Certificate Store lists them all (class-store-admin.php);
 *   - learners (and group leaders, for their groups) see theirs with [cp_ld_my_certificates] or the
 *     "My Certificates" block (class-store-learner.php), and can share one: the Verifier's own page then shows it.
 *
 * Certificate Library for LearnDash (the paid plugin this grew from) keeps its own copies: while it is active, the
 * store stays off, and its certificates can be brought over with one click.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and start-up.
 */
class CP_LD_Store {

	const OPTION = 'cp_ld_store_settings';

	/** Settings for this request. */
	private static $cache = null;

	/** Starts the store's parts (the settings tab always; the rest when it is on). */
	public static function init() {
		new CP_LD_Store_Settings();
		if ( self::other_plugin_active() ) {
			return; // Certificate Library is doing it.
		}
		add_action( 'init', array( 'CP_LD_Store_DB', 'maybe_upgrade' ), 5 );
		new CP_LD_Store_Files();
		new CP_LD_Store_Admin();
		new CP_LD_Store_Images();
		new CP_LD_Store_Learner();
		new CP_LD_Store_Privacy();
		if ( self::on() ) {
			new CP_LD_Store_Capture();
			new CP_LD_Store_Earned();
		}
	}

	/** Certificate Library for LearnDash (the separate plugin) is active. */
	public static function other_plugin_active() {
		return class_exists( 'CertLib_DB' );
	}

	/** The defaults. */
	public static function defaults() {
		return array(
			'enabled'         => false, // keep a copy of every certificate
			'save_on_earn'    => true,  // save it the moment it is earned (not only when it is opened)
			'email'           => false, // email it when it is earned
			'email_learner'   => true,
			'email_leaders'   => true,
			'email_admin'     => false,
			'email_other'     => '',    // more addresses, comma separated
			'sharing'         => true,  // learners may make a certificate public (shown on its verify page)
			'leaders_see'     => true,  // group leaders see their learners' certificates
			'delete_on_uninstall' => false,
			'page_id'         => 0,     // the learners' "My Certificates" page, once made
		);
	}

	/** All settings. */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/** One setting. */
	public static function get( $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/** Saves settings (merged with the current ones). */
	public static function save( array $values ) {
		$all = array_merge( self::all(), $values );
		$out = array();
		foreach ( self::defaults() as $k => $default ) {
			$v = $all[ $k ] ?? $default;
			if ( is_bool( $default ) ) {
				$out[ $k ] = (bool) $v;
			} elseif ( is_int( $default ) ) {
				$out[ $k ] = absint( $v );
			} else {
				$out[ $k ] = implode( ', ', self::addresses( (string) $v ) );
			}
		}
		update_option( self::OPTION, $out, false );
		self::$cache = null;
		return $out;
	}

	/** The store is on (and not left to Certificate Library). */
	public static function on() {
		return ! self::other_plugin_active() && (bool) self::get( 'enabled' );
	}

	/** Email addresses from a comma, space or line separated list. */
	public static function addresses( $text ) {
		$list = array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) $text ) );
		return array_values( array_unique( array_filter( $list, 'is_email' ) ) );
	}

	/** What a course, quiz or group is called on the screen. */
	public static function type_label( $type ) {
		$labels = array(
			'course' => __( 'Course', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			'quiz'   => __( 'Quiz', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			'group'  => __( 'Group', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
		);
		return $labels[ $type ] ?? ucfirst( (string) $type );
	}

	/** course, quiz or group, from a post. */
	public static function type_of( $post_id ) {
		$map = array(
			'sfwd-courses' => 'course',
			'sfwd-quiz'    => 'quiz',
			'groups'       => 'group',
		);
		return $map[ get_post_type( $post_id ) ] ?? '';
	}

	/** The certificate template a course, quiz or group gives (0: none). */
	public static function template_of( $post_id ) {
		if ( ! function_exists( 'learndash_get_setting' ) ) {
			return 0;
		}
		$cert = (int) learndash_get_setting( $post_id, 'certificate' );
		if ( ! $cert && 'sfwd-courses' === get_post_type( $post_id ) ) {
			$cert = (int) get_post_meta( $post_id, '_ld_certificate', true );
		}
		return ( $cert && 'sfwd-certificates' === get_post_type( $cert ) ) ? $cert : 0;
	}

	/** A date, the site's way. */
	public static function date( $mysql ) {
		return $mysql ? date_i18n( get_option( 'date_format' ), strtotime( $mysql ) ) : '';
	}

	/** Whether the current user leads a LearnDash group that this learner is in. */
	public static function leads( $leader_id, $user_id ) {
		return function_exists( 'learndash_is_group_leader_of_user' ) && learndash_is_group_leader_of_user( $leader_id, $user_id );
	}

	/** The learners in the groups this user leads. */
	public static function led_learners( $leader_id ) {
		if ( ! function_exists( 'learndash_get_administrators_group_ids' ) || ! function_exists( 'learndash_get_groups_user_ids' ) ) {
			return array();
		}
		$ids = array();
		foreach ( (array) learndash_get_administrators_group_ids( $leader_id ) as $gid ) {
			$ids = array_merge( $ids, array_map( 'intval', (array) learndash_get_groups_user_ids( $gid ) ) );
		}
		return array_values( array_unique( array_diff( $ids, array( (int) $leader_id ) ) ) );
	}
}
