<?php
/**
 * Where the certificate files live, and who may open them.
 *
 * In wp-content/uploads/aikellogg-certificates/ (never the plugin's folder, which an update replaces), under names
 * with a random part nobody can guess, in a folder that refuses direct requests (.htaccess on Apache and LiteSpeed;
 * on Nginx the random names keep them private). Every link goes through WordPress instead,
 * ?cp_ld_cert=<id>&f=jpg|pdf, and the file is sent only to:
 *   - the learner it belongs to, an administrator, or a group leader of that learner (if allowed in the settings);
 *   - anyone, for the image of a certificate its learner chose to share.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The files.
 */
class CP_LD_Store_Files {

	const FOLDER = 'aikellogg-certificates';

	public function __construct() {
		add_action( 'init', array( $this, 'maybe_serve' ), 1 );
	}

	/** The folder (with a trailing slash). */
	public static function dir() {
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . self::FOLDER . '/';
	}

	/** WordPress's file system, ready (direct access: the folder is the site's own uploads). */
	public static function fs() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem;
	}

	/** The folder, made and closed to direct requests. */
	public static function ensure_dir() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$fs = self::fs();
		if ( $fs && ! file_exists( $dir . 'index.php' ) ) {
			$fs->put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
		if ( $fs && ! file_exists( $dir . '.htaccess' ) ) {
			$fs->put_contents(
				$dir . '.htaccess',
				"# AIKellogg Certificate ID & QR Verifier: certificates are sent by WordPress, never directly.\n" .
				"<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n" .
				"<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
				FS_CHMOD_FILE
			);
		}
		return $dir;
	}

	/** Writes a file into the folder. */
	public static function write( $name, $bytes ) {
		$fs = self::fs();
		return $fs && $fs->put_contents( self::ensure_dir() . basename( $name ), $bytes, FS_CHMOD_FILE );
	}

	/** A stored file's path ('' if none). */
	public static function path( $file ) {
		$file = basename( (string) $file );
		return $file ? self::dir() . $file : '';
	}

	/** Whether a stored file is there. */
	public static function exists( $file ) {
		$p = self::path( $file );
		return $p && file_exists( $p );
	}

	/** Deletes a stored file. */
	public static function remove( $file ) {
		if ( self::exists( $file ) ) {
			wp_delete_file( self::path( $file ) );
		}
	}

	/** A new file name: the certificate ID (or the record's parts) and a random part. */
	public static function new_name( $base, $ext ) {
		return sanitize_file_name( (string) $base ) . '-' . strtolower( wp_generate_password( 16, false, false ) ) . '.' . $ext;
	}

	/** The link to a certificate's image or PDF ('' if it has none). */
	public static function url( $row, $kind, $download = false ) {
		$file = 'pdf' === $kind ? $row->pdf_file : $row->jpg_file;
		if ( ! $file ) {
			return '';
		}
		$args = array(
			'cp_ld_cert' => (int) $row->id,
			'f'          => 'pdf' === $kind ? 'pdf' : 'jpg',
		);
		if ( $download ) {
			$args['download'] = 1;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/** Whether the current visitor may open this certificate (its image, or its PDF). */
	public static function can_view( $row, $kind = 'jpg' ) {
		if ( 'jpg' === $kind && ! empty( $row->is_public ) && CP_LD_Store::get( 'sharing' ) ) {
			return true; // its learner shared it
		}
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$me = get_current_user_id();
		if ( (int) $row->user_id === $me || current_user_can( 'manage_options' ) ) {
			return true;
		}
		return CP_LD_Store::get( 'leaders_see' ) && CP_LD_Store::leads( $me, (int) $row->user_id );
	}

	/** ?cp_ld_cert=<id>&f=jpg|pdf: the file, to those allowed. */
	public function maybe_serve() {
		if ( ! isset( $_GET['cp_ld_cert'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only link, allowed by can_view().
			return;
		}
		$id   = absint( wp_unslash( $_GET['cp_ld_cert'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$kind = ( isset( $_GET['f'] ) && 'pdf' === sanitize_key( wp_unslash( $_GET['f'] ) ) ) ? 'pdf' : 'jpg'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$row  = $id ? CP_LD_Store_DB::get( $id ) : null;
		$file = $row ? ( 'pdf' === $kind ? $row->pdf_file : $row->jpg_file ) : '';
		if ( ! $row || ! $file || ! self::exists( $file ) || ! self::can_view( $row, $kind ) ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html__( 'Certificate not found.', 'aikellogg-certificate-id-qr-verifier-for-learndash' );
			exit;
		}
		$path = self::path( $file );
		$name = sanitize_file_name( ( $row->cert_number ? $row->cert_number : 'certificate-' . $row->id ) . '.' . $kind );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		$public = 'jpg' === $kind && ! empty( $row->is_public );
		header( 'Content-Type: ' . ( 'pdf' === $kind ? 'application/pdf' : 'image/jpeg' ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: ' . ( empty( $_GET['download'] ) ? 'inline' : 'attachment' ) . '; filename="' . $name . '"' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: ' . ( $public ? 'public, max-age=3600' : 'private, no-store' ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams a stored PDF or JPEG as it is.
		exit;
	}
}
