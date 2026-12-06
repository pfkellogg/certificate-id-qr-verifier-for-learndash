<?php
$who = array( 'admin' => 1, 'learner' => get_user_by( 'login', 'cpst_learner' )->ID, 'leader' => get_user_by( 'login', 'cpst_leader' )->ID, 'other' => get_user_by( 'login', 'cpst_other' )->ID );
$out = array();
foreach ( $who as $k => $id ) {
	$exp = time() + DAY_IN_SECONDS;
	$out[ $k ] = array( 'logged_in' => array( LOGGED_IN_COOKIE, wp_generate_auth_cookie( $id, $exp, 'logged_in' ) ), 'auth' => array( AUTH_COOKIE, wp_generate_auth_cookie( $id, $exp, 'auth' ) ) );
}
file_put_contents( $args[0], wp_json_encode( $out ) );
echo "ok\n";
