<?php
/**
 * Plugin Name:       AIKellogg Certificate ID & QR Verifier for LearnDash
 * Plugin URI:        https://aikellogg.com/#/certificate-verifier
 * Description:       Puts a unique certificate ID and a scannable QR code on LearnDash certificates. Anyone can scan the code to open a public page that confirms the certificate is genuine. Optional: require a learner photo on certificates, and keep a copy of every certificate (a store to find, email and share them).
 * Version:           1.4.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Patrick Kellogg
 * Author URI:        https://aikellogg.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aikellogg-certificate-id-qr-verifier-for-learndash
 *
 * LearnDash is a trademark of its owner. This plugin is independent: it is not made or endorsed by LearnDash.
 *
 * @package CertificatesPlusLD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_LD_VERSION', '1.4.0' );
define( 'CP_LD_DIR',     plugin_dir_path( __FILE__ ) );
define( 'CP_LD_URL',     plugin_dir_url( __FILE__ ) );

require_once CP_LD_DIR . 'includes/class-qrcode.php';
require_once CP_LD_DIR . 'includes/class-photo-manager.php';
require_once CP_LD_DIR . 'includes/class-certificate-gate.php';
require_once CP_LD_DIR . 'includes/class-verification.php';
require_once CP_LD_DIR . 'includes/class-admin.php';
require_once CP_LD_DIR . 'includes/class-photo-block.php';
require_once CP_LD_DIR . 'includes/class-settings.php';
require_once CP_LD_DIR . 'includes/class-legacy-elc.php';
require_once CP_LD_DIR . 'includes/class-approvals.php';
require_once CP_LD_DIR . 'includes/class-layout.php';
require_once CP_LD_DIR . 'includes/class-postmeta.php';
foreach ( array( '', '-db', '-files', '-images', '-capture', '-earned', '-email', '-settings', '-admin', '-learner', '-privacy' ) as $cp_ld_part ) {
	require_once CP_LD_DIR . 'includes/store/class-store' . $cp_ld_part . '.php';
}

new CP_LD_Photo_Manager();
new CP_LD_Certificate_Gate();
new CP_LD_Verification();
new CP_LD_Admin();
new CP_LD_Photo_Block();
new CP_LD_Legacy_ELC();
new CP_LD_Approvals();
new CP_LD_Layout();
new CP_LD_Postmeta();
new CP_LD_Settings();
add_action( 'plugins_loaded', array( 'CP_LD_Store', 'init' ), 20 ); // (after Certificate Library, if it is there)
add_filter( 'determine_current_user', array( 'CP_LD_Store_Earned', 'key_user' ), 30 ); // the store's one-time key (class-store-earned.php)

register_activation_hook( __FILE__, 'cp_ld_activate' );
function cp_ld_activate() {
	flush_rewrite_rules();
}

register_deactivation_hook( __FILE__, 'cp_ld_deactivate' );
function cp_ld_deactivate() {
	flush_rewrite_rules();
}

/**
 * Notices, only on the Plugins screen and this plugin's own settings page (never across the whole dashboard):
 * LearnDash is not active (the plugin needs it), or a second certificate verifier is (two QR codes on each certificate).
 */
add_action(
	'admin_notices',
	function () {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'settings_page_cp-ld-settings', 'learndash-lms_page_cp-ld-certificate-store' ), true ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( ! cp_ld_learndash_active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'AIKellogg Certificate ID & QR Verifier for LearnDash needs LearnDash. Please install and activate LearnDash: until then, certificates get no ID or QR code.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</p></div>';
		}
		if ( class_exists( 'DVP_LD_QRCode' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'AIKellogg Certificate ID & QR Verifier for LearnDash: another certificate verifier is also active (the toolkit\'s Certificate Verifier module). Use one of them, or certificates will get two QR codes and two IDs.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) . '</p></div>';
		}
	}
);

/**
 * Whether LearnDash is active (checked before any of its functions are used).
 */
function cp_ld_learndash_active() {
	return defined( 'LEARNDASH_VERSION' ) || function_exists( 'learndash_get_setting' );
}
