<?php
// wp eval-file tests/postmeta-test.php — [cp_ld_postmeta] and the old shortcodes it stands in for. Uses course 6; cleans up.
$pass = 0; $fail = 0;
$t = function ( $what, $got, $want ) use ( &$pass, &$fail ) {
	if ( $got === $want ) { $pass++; echo "  ok   $what\n"; } else { $fail++; echo "  FAIL $what\n       got:  " . var_export( $got, true ) . "\n       want: " . var_export( $want, true ) . "\n"; }
};
$c = 6;
update_post_meta( $c, 'pm_test_ceu', '1.5' );
update_post_meta( $c, 'pm_test_zero', '0' );
update_post_meta( $c, 'pm_test_html', '<script>x</script>2 hrs' );
update_post_meta( $c, 'pm_test_list', array( 'Fire', 'Safety' ) );
$_GET['course_id'] = (string) $c;
$t( 'value from the certificate link', do_shortcode( '[cp_ld_postmeta key="pm_test_ceu" before="CEUs: "]' ), 'CEUs: 1.5' );
$t( 'zero is a value', do_shortcode( '[cp_ld_postmeta key="pm_test_zero" before="CEUs: " empty="none"]' ), 'CEUs: 0' );
$t( 'missing -> empty text', do_shortcode( '[cp_ld_postmeta key="pm_test_nope" before="CEUs: " empty="No CEUs"]' ), 'No CEUs' );
$t( 'no key -> empty text, no error', do_shortcode( '[cp_ld_postmeta before="CEUs: "]' ), '' );
$t( 'html escaped', do_shortcode( '[cp_ld_postmeta key="pm_test_html"]' ), '&lt;script&gt;x&lt;/script&gt;2 hrs' );
$t( 'list joined', do_shortcode( '[cp_ld_postmeta key="pm_test_list"]' ), 'Fire, Safety' );
$t( 'after', do_shortcode( '[cp_ld_postmeta key="pm_test_ceu" after=" CEUs"]' ), '1.5 CEUs' );
$t( 'url id made a number', ( function () { $_GET['course_id'] = '6abc'; $r = do_shortcode( '[cp_ld_postmeta key="pm_test_ceu"]' ); $_GET['course_id'] = '6'; return $r; } )(), '1.5' );
unset( $_GET['course_id'] ); $_GET['quiz'] = (string) $c;
$t( 'quiz certificate link', do_shortcode( '[cp_ld_postmeta key="pm_test_ceu"]' ), '1.5' );
unset( $_GET['quiz'] );
$t( 'post_id given', do_shortcode( '[cp_ld_postmeta key="pm_test_ceu" post_id="6"]' ), '1.5' );
$_GET['course_id'] = (string) $c;
do_action( 'init' );
foreach ( array( 'elc_postmeta', 'elc_certificate_course_postmeta', 'pfk_postmeta' ) as $tag ) {
	$t( "[$tag] found", do_shortcode( "[$tag key=\"pm_test_ceu\" label_yes=\"CEUs:\" label_no=\"No CEUs\"]" ), 'CEUs: 1.5' );
	$t( "[$tag] missing", do_shortcode( "[$tag key=\"pm_test_nope\" label_yes=\"CEUs:\" label_no=\"No CEUs\"]" ), 'No CEUs' );
}
$t( '[dvp_postmeta] found', do_shortcode( '[dvp_postmeta key="pm_test_ceu" label_if_found="CEUs:" label_if_null="none"]' ), 'CEUs: 1.5' );
$t( '[elc_postmeta course_id=]', ( function () { unset( $_GET['course_id'] ); $r = do_shortcode( '[elc_postmeta key="pm_test_ceu" label_yes="CEUs:" course_id="6"]' ); $_GET['course_id'] = '6'; return $r; } )(), 'CEUs: 1.5' );
if ( function_exists( 'acf_add_local_field_group' ) ) {
	acf_add_local_field_group( array( 'key' => 'group_pm_test', 'title' => 'PM test', 'fields' => array(
		array( 'key' => 'field_pm_test_level', 'name' => 'pm_test_level', 'type' => 'select', 'choices' => array( 'b' => 'Beginner', 'a' => 'Advanced' ), 'return_format' => 'label' ),
		array( 'key' => 'field_pm_test_tags', 'name' => 'pm_test_tags', 'type' => 'checkbox', 'choices' => array( 'f' => 'Fire', 's' => 'Safety' ), 'return_format' => 'array' ),
	), 'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'sfwd-courses' ) ) ) ) );
	update_field( 'field_pm_test_level', 'a', $c ); update_field( 'field_pm_test_tags', array( 'f', 's' ), $c );
	$t( 'ACF select: its label', do_shortcode( '[cp_ld_postmeta key="pm_test_level"]' ), 'Advanced' );
	$t( 'ACF checkbox (array format): labels', do_shortcode( '[cp_ld_postmeta key="pm_test_tags"]' ), 'Fire, Safety' );
	delete_field( 'field_pm_test_level', $c ); delete_field( 'field_pm_test_tags', $c );
} else { echo "  (ACF not active: ACF checks skipped)\n"; }
foreach ( array( 'pm_test_ceu', 'pm_test_zero', 'pm_test_html', 'pm_test_list' ) as $k ) { delete_post_meta( $c, $k ); }
echo "\n$pass passed, $fail failed\n";
