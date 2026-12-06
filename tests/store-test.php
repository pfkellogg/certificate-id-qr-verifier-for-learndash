<?php
// End-to-end test of the certificate store on the fastdash site: earned -> saved (loopback with a one-time key) -> emailed;
// who may open the files; the learners' page; privacy export. Restores nothing it didn't make.
$pass = 0; $fail = 0;
function ok( $c, $what ) { if ( $c ) { $GLOBALS["pass"] = ( $GLOBALS["pass"] ?? 0 ) + 1; echo "  ok   $what\n"; } else { $GLOBALS["fail"] = ( $GLOBALS["fail"] ?? 0 ) + 1; echo "  FAIL $what\n"; } }
$L  = get_user_by( 'login', 'cpst_learner' )->ID;
$GL = get_user_by( 'login', 'cpst_leader' )->ID;
$O  = get_user_by( 'login', 'cpst_other' )->ID;
$A  = 1;
$C  = 6;

$mails = array();
add_filter( 'pre_wp_mail', function ( $r, $a ) use ( &$mails ) { $mails[] = $a; return true; }, 10, 2 );

// Fresh state for the test users.
foreach ( array( $L, $O ) as $u ) {
	if ( CP_LD_Store_DB::exists() && ( $r = CP_LD_Store_DB::get_for( $u, $C ) ) ) { CP_LD_Store_Files::remove( $r->pdf_file ); CP_LD_Store_Files::remove( $r->jpg_file ); CP_LD_Store_DB::delete( $r->id ); }
	delete_user_meta( $u, CP_LD_Store_Earned::META . $C );
	learndash_delete_course_progress( $C, $u );
	delete_user_meta( $u, 'course_completed_' . $C );
	global $wpdb;
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}learndash_user_activity WHERE user_id = %d AND course_id = %d AND activity_type <> 'access'", $u, $C ) );
}

echo "settings\n";
$s = CP_LD_Store::save( array( 'enabled' => true, 'save_on_earn' => true, 'email' => true, 'email_learner' => true, 'email_leaders' => true, 'email_admin' => false, 'email_other' => "registrar@example.test, not-an-email;  boss@example.test" ) );
ok( $s['email_other'] === 'registrar@example.test, boss@example.test', 'other addresses cleaned: ' . $s['email_other'] );
CP_LD_Store_DB::maybe_upgrade();
ok( CP_LD_Store_DB::exists(), 'table made' );
ok( file_exists( CP_LD_Store_Files::ensure_dir() . '.htaccess' ) && file_exists( CP_LD_Store_Files::dir() . 'index.php' ), 'folder closed (.htaccess, index.php)' );
// The store's hooks for this request (init ran before the settings were on).
new CP_LD_Store_Earned();

echo "earned\n";
learndash_user_course_complete_all_steps( $L, $C );
ok( learndash_course_completed( $L, $C ), 'learner completed the course' );
$args = array( 'course', $L, $C );
ok( (bool) wp_next_scheduled( CP_LD_Store_Earned::HOOK, $args ), 'background job scheduled' );
wp_unschedule_event( wp_next_scheduled( CP_LD_Store_Earned::HOOK, $args ), CP_LD_Store_Earned::HOOK, $args );
$t0 = microtime( true );
do_action( CP_LD_Store_Earned::HOOK, 'course', $L, $C );
echo '       (job took ' . round( microtime( true ) - $t0, 1 ) . " s)\n";
$row = CP_LD_Store_DB::get_for( $L, $C );
ok( (bool) $row, 'certificate saved' );
if ( $row ) {
	$pdf = CP_LD_Store_Files::path( $row->pdf_file );
	ok( $row->pdf_file && 0 === strpos( file_get_contents( $pdf ), '%PDF-' ), 'PDF stored (' . size_format( filesize( $pdf ) ) . ')' );
	ok( (bool) preg_match( '/-[a-z0-9]{16}\.pdf$/', $row->pdf_file ), 'file name has a random part: ' . $row->pdf_file );
	ok( $row->cert_number === CP_LD_Certificate_Gate::certificate_id( $L, $C ), 'certificate ID matches the Verifier: ' . $row->cert_number );
	ok( 'course' === $row->post_type && 7 === (int) $row->cert_id && 1 === (int) $row->qr, 'type, template, QR flag' );
	ok( ! empty( $row->earned_at ), 'earned date: ' . $row->earned_at );
	ok( CP_LD_Store_Images::server_can() ? (bool) $row->jpg_file : '' === $row->jpg_file, 'picture: ' . ( CP_LD_Store_Images::server_can() ? 'made on the server' : 'left to the browser (no Imagick PDF here)' ) );
}
ok( 1 === count( $mails ), 'one email (' . count( $mails ) . ')' );
if ( $mails ) {
	$m = $mails[0];
	ok( array( 'cpst_learner@example.test' ) === (array) $m['to'], 'to the learner' );
	$cc = implode( ' ', preg_grep( '/^Cc:/', $m['headers'] ) );
	ok( false !== strpos( $cc, 'cpst_leader@example.test' ) && false !== strpos( $cc, 'registrar@example.test' ) && false !== strpos( $cc, 'boss@example.test' ), 'copies: leader + other addresses' );
	ok( false === strpos( $cc, get_option( 'admin_email' ) ), 'no admin copy (off)' );
	ok( 1 <= count( $m['attachments'] ) && file_exists( $m['attachments'][0] ), 'PDF attached' );
	ok( false !== strpos( $m['subject'], 'Your certificate' ) && false !== strpos( $m['message'], 'Congratulations' ), 'subject + body: ' . $m['subject'] );
	ok( false !== strpos( $m['message'], 'cp_ld_verify' ), 'verify link in the email' );
}
$mails = array();
do_action( CP_LD_Store_Earned::HOOK, 'course', $L, $C );
ok( 0 === count( $mails ), 'second run: nothing again' );

echo "one-time key\n";
$_GET = array( CP_LD_Store_Earned::KEY => 'made-up-key', 'cert-nonce' => 'x', 'course_id' => $C );
ok( 0 === CP_LD_Store_Earned::key_user( 0 ), 'made-up key: nobody' );
set_transient( CP_LD_Store_Earned::KEY . '_' . md5( 'k1' ), array( 'user' => $L, 'post' => $C ), 60 );
$_GET = array( CP_LD_Store_Earned::KEY => 'k1', 'cert-nonce' => 'x', 'course_id' => 99 );
ok( 0 === CP_LD_Store_Earned::key_user( 0 ), 'key on another course: nobody' );
ok( false === get_transient( CP_LD_Store_Earned::KEY . '_' . md5( 'k1' ) ), 'key used up even then' );
set_transient( CP_LD_Store_Earned::KEY . '_' . md5( 'k2' ), array( 'user' => $L, 'post' => $C ), 60 );
$_GET = array( CP_LD_Store_Earned::KEY => 'k2', 'course_id' => $C );
ok( 0 === CP_LD_Store_Earned::key_user( 0 ), 'key without a certificate link: nobody' );
$_GET = array( CP_LD_Store_Earned::KEY => 'k2', 'cert-nonce' => 'x', 'course_id' => $C, 'user' => $O );
ok( 0 === CP_LD_Store_Earned::key_user( 0 ), 'key for another learner: nobody' );
set_transient( CP_LD_Store_Earned::KEY . '_' . md5( 'k3' ), array( 'user' => $L, 'post' => $C ), 60 );
$_GET = array( CP_LD_Store_Earned::KEY => 'k3', 'cert-nonce' => 'x', 'course_id' => $C );
ok( $L === CP_LD_Store_Earned::key_user( 0 ), 'right key: the learner' );
ok( 0 === CP_LD_Store_Earned::key_user( 0 ), 'same key again: nobody' );
ok( 5 === CP_LD_Store_Earned::key_user( 5 ), 'a logged-in user is never changed' );
$_GET = array();

echo "who may open it\n";
if ( $row ) {
	$who = function ( $u, $kind ) use ( $row ) { wp_set_current_user( $u ); $r = CP_LD_Store_Files::can_view( $row, $kind ); wp_set_current_user( 0 ); return $r; };
	ok( $who( $L, 'pdf' ), 'learner: yes' );
	ok( $who( $GL, 'pdf' ), 'their group leader: yes' );
	ok( $who( $A, 'pdf' ), 'admin: yes' );
	ok( ! $who( $O, 'pdf' ) && ! $who( $O, 'jpg' ), 'another learner: no' );
	ok( ! $who( 0, 'pdf' ) && ! $who( 0, 'jpg' ), 'visitor: no' );
	CP_LD_Store::save( array( 'leaders_see' => false ) );
	ok( ! $who( $GL, 'pdf' ), 'group leader when leaders_see is off: no' );
	CP_LD_Store::save( array( 'leaders_see' => true ) );
	CP_LD_Store_DB::update( $row->id, array( 'is_public' => 1 ) );
	$row->is_public = 1;
	ok( $who( 0, 'jpg' ) && ! $who( 0, 'pdf' ), 'shared: visitor sees the picture, not the PDF' );
	CP_LD_Store::save( array( 'sharing' => false ) );
	ok( ! $who( 0, 'jpg' ), 'sharing switched off site-wide: picture private again' );
	CP_LD_Store::save( array( 'sharing' => true ) );
	CP_LD_Store_DB::update( $row->id, array( 'is_public' => 0 ) );
	$row->is_public = 0;
}

echo "learners' page\n";
$page = new CP_LD_Store_Learner();
wp_set_current_user( $L );
$h = $page->render();
ok( false !== strpos( $h, 'Fire Safety Basics' ) && false !== strpos( $h, 'cp_ld_cert=' . $row->id ), 'learner sees their certificate' );
ok( false === strpos( $h, 'role="tablist"' ), 'learner: no learners tab' );
wp_set_current_user( $GL );
$h = $page->render();
ok( false !== strpos( $h, 'My learners' ) && false !== strpos( $h, 'Store Learner' ), 'leader: My learners tab with the learner' );
wp_set_current_user( $O );
learndash_user_course_complete_all_steps( $O, $C ); // earned while... the job not run: shown as "Open certificate"
$h = $page->render();
ok( false !== strpos( $h, 'Open certificate' ) && false !== strpos( $h, 'cert-nonce' ), 'earned but not saved yet: an Open certificate link' );
wp_set_current_user( 0 );
ok( false !== strpos( $page->render(), 'Log in' ), 'visitor: log in' );
wp_unschedule_hook( CP_LD_Store_Earned::HOOK );

echo "privacy\n";
$p = new CP_LD_Store_Privacy();
$e = $p->export( 'cpst_learner@example.test' );
ok( 1 === count( $e['data'] ) && $row->cert_number === $e['data'][0]['data'][1]['value'], 'export lists the certificate' );

echo "admin list + CSV query\n";
$q = CP_LD_Store_DB::query( array( 'search' => 'cpst_learner@' ) );
ok( 1 === $q->total, 'search by email' );
$q = CP_LD_Store_DB::query( array( 'search' => 'Fire Safety', 'orderby' => 'post_title', 'order' => 'ASC' ) );
ok( $q->total >= 1, 'search by course title' );
$q = CP_LD_Store_DB::query( array( 'user_ids' => array() ) );
ok( 0 === $q->total, 'empty learner list: none (not all)' );

echo "\n" . ( $GLOBALS["pass"] ?? 0 ) . " passed, " . ( $GLOBALS["fail"] ?? 0 ) . " failed\n";
