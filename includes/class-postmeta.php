<?php
/**
 * Smart postmeta: print a course's (quiz's, group's) own field on its certificate, such as CEUs, credit hours or an
 * instructor. Works with Advanced Custom Fields (its formatting, its choice labels) and with plain custom fields.
 *
 * [cp_ld_postmeta key="ceu" before="CEUs: " after="" empty="" post_id=""]
 *
 * The older shortcodes Patrick Kellogg wrote for this keep working, with the same attributes, when their own plugins
 * are no longer active: [elc_postmeta], [elc_certificate_course_postmeta], [pfk_postmeta] (eLearning Complete) and
 * [dvp_postmeta] (SlashDash). Unlike the old code, values are escaped, a value of 0 counts as a value, list fields
 * print as a list, and nothing prints an error message on a learner's certificate.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class CP_LD_Postmeta {

	public function __construct() {
		add_shortcode( 'cp_ld_postmeta', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'legacy' ), 99 ); // after the old plugins, so an active one keeps its own
	}

	/** The old shortcodes, when nothing else answers to them. */
	public function legacy() {
		$old = array(
			'elc_postmeta'                    => 'elc',
			'elc_certificate_course_postmeta' => 'elc',
			'pfk_postmeta'                    => 'pfk',
			'dvp_postmeta'                    => 'dvp',
		);
		foreach ( $old as $tag => $kind ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode(
					$tag,
					function ( $atts ) use ( $kind ) {
						return CP_LD_Postmeta::legacy_shortcode( $kind, (array) $atts );
					}
				);
			}
		}
	}

	/** [cp_ld_postmeta]. */
	public function shortcode( $atts ) {
		$a = shortcode_atts(
			array(
				'key'     => '',
				'before'  => '',
				'after'   => '',
				'empty'   => '',
				'post_id' => '',
				'sep'     => ', ',
			),
			$atts,
			'cp_ld_postmeta'
		);
		$value = self::value( $a['key'], self::post_id( $a['post_id'] ), $a['sep'] );
		if ( null === $value ) {
			return wp_kses_post( $a['empty'] );
		}
		return wp_kses_post( $a['before'] ) . esc_html( $value ) . wp_kses_post( $a['after'] );
	}

	/**
	 * The old shortcodes: label_yes / label_no (eLearning Complete, PFK) or label_if_found / label_if_null (SlashDash),
	 * printed as before: the label, a space, the value.
	 */
	public static function legacy_shortcode( $kind, array $atts ) {
		$yes = 'dvp' === $kind ? ( $atts['label_if_found'] ?? '' ) : ( $atts['label_yes'] ?? '' );
		$no  = 'dvp' === $kind ? ( $atts['label_if_null'] ?? '' ) : ( $atts['label_no'] ?? '' );
		$id  = $atts['post_id'] ?? ( $atts['course_id'] ?? ( $atts['lesson_id'] ?? '' ) );
		$value = self::value( $atts['key'] ?? '', self::post_id( $id ), ', ' );
		if ( null === $value ) {
			return wp_kses_post( $no );
		}
		return wp_kses_post( $yes ) . ' ' . esc_html( $value );
	}

	/**
	 * Which post's field: the post_id given, else the certificate's course, quiz or group (LearnDash's certificate
	 * links carry course_id, quiz or group_id), else the post being shown.
	 */
	public static function post_id( $given ) {
		$id = absint( $given );
		if ( ! $id ) {
			foreach ( array( 'course_id', 'quiz', 'group_id' ) as $param ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which certificate is shown.
				if ( ! empty( $_GET[ $param ] ) ) {
					$id = absint( $_GET[ $param ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					break;
				}
			}
		}
		if ( ! $id ) {
			$id = (int) get_the_ID();
		}
		return $id;
	}

	/**
	 * The field's value as text, or null when there is none. With ACF active and the key one of its fields, ACF's
	 * formatted value (choice labels, formatted numbers and dates); otherwise the custom field itself.
	 */
	public static function value( $key, $post_id, $sep = ', ' ) {
		$key = trim( sanitize_text_field( (string) $key ) );
		if ( '' === $key || ! $post_id || ! get_post( $post_id ) ) {
			return null;
		}
		$raw = null;
		if ( function_exists( 'get_field_object' ) ) {
			$field = get_field_object( $key, $post_id );
			if ( is_array( $field ) && array_key_exists( 'value', $field ) ) {
				$raw = $field['value'];
			}
		}
		if ( null === $raw ) {
			if ( ! metadata_exists( 'post', $post_id, $key ) ) {
				return null;
			}
			$raw = get_post_meta( $post_id, $key, true );
		}
		$text = self::text( $raw, $sep );
		return '' === $text ? null : $text;
	}

	/** Any field value as plain text: lists joined, ACF choice arrays by their label, objects by their title. */
	private static function text( $raw, $sep ) {
		if ( is_bool( $raw ) ) {
			return $raw ? __( 'Yes', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) : '';
		}
		if ( is_scalar( $raw ) ) {
			return trim( (string) $raw );
		}
		if ( $raw instanceof WP_Post ) {
			return get_the_title( $raw );
		}
		if ( is_array( $raw ) ) {
			if ( isset( $raw['label'] ) && is_scalar( $raw['label'] ) ) {
				return trim( (string) $raw['label'] ); // an ACF choice returned as value and label
			}
			$parts = array();
			foreach ( $raw as $item ) {
				$t = self::text( $item, $sep );
				if ( '' !== $t ) {
					$parts[] = $t;
				}
			}
			return implode( $sep, $parts );
		}
		return '';
	}
}
