<?php
// Test data for the certificate store: a learner and a group leader in a group with course 6. Run once.
$ids = array();
foreach ( array( 'cpst_learner' => 'subscriber', 'cpst_leader' => 'group_leader', 'cpst_other' => 'subscriber' ) as $login => $role ) {
	$u = get_user_by( 'login', $login );
	$ids[ $login ] = $u ? $u->ID : wp_insert_user( array( 'user_login' => $login, 'user_email' => $login . '@example.test', 'user_pass' => wp_generate_password( 24 ), 'display_name' => ucwords( str_replace( array( 'cpst_', '_' ), array( 'Store ', ' ' ), $login ) ), 'role' => $role ) );
}
$g = get_page_by_path( 'store-test-group', OBJECT, 'groups' );
$gid = $g ? $g->ID : wp_insert_post( array( 'post_type' => 'groups', 'post_status' => 'publish', 'post_title' => 'Store test group', 'post_name' => 'store-test-group' ) );
ld_update_group_access( $ids['cpst_learner'], $gid );
ld_update_leader_group_access( $ids['cpst_leader'], $gid );
ld_update_course_group_access( 6, $gid );
foreach ( array( 'cpst_learner', 'cpst_other' ) as $l ) {
	ld_update_course_access( $ids[ $l ], 6 );
}
echo wp_json_encode( $ids + array( 'group' => $gid ) ), "\n";
