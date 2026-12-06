<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>
		<?php
		if ( $valid && $user ) {
			printf(
				/* translators: %s: the site's name */
				esc_html__( 'Certificate Verification — %s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
				esc_html( $user->display_name )
			);
		} else {
			esc_html_e( 'Certificate Verification', 'aikellogg-certificate-id-qr-verifier-for-learndash' );
		}
		?>
	</title>
	<?php wp_print_styles( 'cp-ld-verify' ); ?>
</head>
<body>
<div class="vc">

	<!-- Header -->
	<div class="vc-header">
		<div class="vc-header__logo">🎓</div>
		<div>
			<div class="vc-header__site"><?php bloginfo( 'name' ); ?></div>
			<div class="vc-header__title"><?php esc_html_e( 'Certificate Verification', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
		</div>
	</div>

	<div class="vc-body">

	<?php if ( $valid && $user ) :
		$cp_ld_bypass_photo = CP_LD_Settings::is_photo_bypassed();
		$cp_ld_photo_url    = '';
		if ( ! $cp_ld_bypass_photo ) {
			$cp_ld_photo_url = CP_LD_Certificate_Gate::get_snapshot_photo_url( $user->ID, $course_id );
			if ( ! $cp_ld_photo_url ) {
				$cp_ld_photo_url = CP_LD_Photo_Manager::get_photo_url( $user->ID, 'medium' );
			}
		}
	?>

		<!-- Identity -->
		<div class="vc-identity">
			<?php if ( $cp_ld_photo_url ) : ?>
				<img class="vc-photo"
					src="<?php echo esc_url( $cp_ld_photo_url ); ?>"
					alt="<?php echo esc_attr( $user->display_name ); ?>" />
			<?php elseif ( ! $cp_ld_bypass_photo ) : ?>
				<div class="vc-no-photo" aria-hidden="true">👤</div>
			<?php endif; ?>
			<div>
				<?php
				$cp_ld_full_name = trim( $user->first_name . ' ' . $user->last_name );
				?>
				<div class="vc-identity__name"><?php echo esc_html( $cp_ld_full_name ?: $user->display_name ); ?></div>
				<?php /* (no email: this page is public, anyone who sees the certificate can open it) */ ?>
				<div class="vc-identity__since">
					<?php
					printf(
						/* translators: %s: the date the learner joined */
						esc_html__( 'Member since %s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
						esc_html( date_i18n( get_option( 'date_format' ), strtotime( $user->user_registered ) ) )
					);
					?>
				</div>
			</div>
		</div>

		<!-- Certificate ID -->
		<?php
		$cp_ld_cert_code = ! empty( $cert_code_from_id ) ? $cert_code_from_id : CP_LD_Certificate_Gate::certificate_id( $user_id, $course_id ); // (the same ID as on the certificate)
		if ( $cp_ld_cert_code ) : ?>
		<div style="text-align:center;padding:14px 28px;border-bottom:1px solid #e8edf2;font-family:'Courier New',Courier,monospace;font-size:15px;font-weight:700;color:#1a202c;letter-spacing:.03em;">
			<?php echo esc_html( $cp_ld_cert_code ); ?>
		</div>
		<?php endif; ?>

		<!-- Status -->
		<?php
		$cp_ld_vc_state = $cert_status ? $cert_status['status'] : 'valid';
		$cp_ld_vc_df    = get_option( 'date_format' );
		if ( 'valid' === $cp_ld_vc_state ) : ?>
		<div class="vc-status vc-status--valid">
			<span class="vc-status__icon">✅</span>
			<?php esc_html_e( 'Certificate Verified', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
			<?php if ( $cert_status && null !== $cert_status['end'] ) : ?>
			<span class="vc-status__note"><?php
				/* translators: %s: the last day the certificate is valid */
				echo esc_html( sprintf( __( 'Valid until %s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), wp_date( $cp_ld_vc_df, $cert_status['end'] - 1 ) ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php else : ?>
		<div class="vc-status vc-status--expired">
			<span class="vc-status__icon">⏰</span>
			<?php 'expired' === $cp_ld_vc_state ? esc_html_e( 'Certificate Expired', 'aikellogg-certificate-id-qr-verifier-for-learndash' ) : esc_html_e( 'Certificate Not Active', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
			<span class="vc-status__note"><?php
			if ( 'expired' === $cp_ld_vc_state && null !== $cert_status['end'] && time() >= $cert_status['end'] ) {
				/* translators: %s: the last day the certificate was valid */
				echo esc_html( sprintf( __( 'A genuine certificate, valid until %s.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), wp_date( $cp_ld_vc_df, $cert_status['end'] - 1 ) ) );
			} elseif ( 'expired' === $cp_ld_vc_state ) {
				/* translators: %s: the first day of the current period */
				echo esc_html( sprintf( __( 'A genuine certificate, completed before the current period began (%s).', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), wp_date( $cp_ld_vc_df, $cert_status['start'] ) ) );
			} else {
				/* translators: %s: the last day of the period */
				echo esc_html( sprintf( __( 'A genuine certificate, completed after its period ended (%s).', 'aikellogg-certificate-id-qr-verifier-for-learndash' ), wp_date( $cp_ld_vc_df, $cert_status['end'] - 1 ) ) );
			}
			?></span>
		</div>
		<?php endif; ?>

		<?php
		/**
		 * After the status on a genuine certificate's verification page (the certificate store shows a shared
		 * certificate's picture here).
		 *
		 * @param int $user_id   The learner.
		 * @param int $course_id The course, quiz or group.
		 */
		do_action( 'cp_ld_verify_after_status', (int) $user_id, (int) $course_id );
		?>

		<?php if ( $post ) : ?>
		<!-- Content details -->
		<div class="vc-section">
			<div class="vc-section__heading">
				<?php
				switch ( $post_type ) {
					case 'quiz':  esc_html_e( 'Quiz Details', 'aikellogg-certificate-id-qr-verifier-for-learndash' );   break;
					case 'group': esc_html_e( 'Group Details', 'aikellogg-certificate-id-qr-verifier-for-learndash' );  break;
					default:      esc_html_e( 'Course Details', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); break;
				}
				?>
			</div>
			<div class="vc-rows">
				<div class="vc-row">
					<span class="vc-row__label">
						<?php
						switch ( $post_type ) {
							case 'quiz':  esc_html_e( 'Quiz', 'aikellogg-certificate-id-qr-verifier-for-learndash' );   break;
							case 'group': esc_html_e( 'Group', 'aikellogg-certificate-id-qr-verifier-for-learndash' );  break;
							default:      esc_html_e( 'Course', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); break;
						}
						?>
					</span>
					<span class="vc-row__value"><?php echo esc_html( get_the_title( $post ) ); ?></span>
				</div>

				<?php
				$cp_ld_excerpt = get_the_excerpt( $post );
				if ( $cp_ld_excerpt ) : ?>
				<div class="vc-row">
					<span class="vc-row__label"><?php esc_html_e( 'Description', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
					<span class="vc-row__value" style="font-weight:400;color:#4a5568;"><?php echo esc_html( wp_trim_words( $cp_ld_excerpt, 20 ) ); ?></span>
				</div>
				<?php endif; ?>

				<div class="vc-row">
					<span class="vc-row__label"><?php esc_html_e( 'Issued by', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
					<span class="vc-row__value"><?php bloginfo( 'name' ); ?></span>
				</div>
			</div>
		</div>
		<?php endif; ?>

		<!-- Completion details -->
		<?php if ( ! empty( $completion ) ) : ?>
		<div class="vc-section">
			<div class="vc-section__heading"><?php esc_html_e( 'Completion Details', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
			<div class="vc-rows">

				<?php if ( ! empty( $completion['completed_date'] ) ) : ?>
				<div class="vc-row">
					<span class="vc-row__label"><?php esc_html_e( 'Completed', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
					<span class="vc-row__value">
						<?php echo esc_html( $completion['completed_date'] ); ?>
						<?php if ( ! empty( $completion['completed_time'] ) ) : ?>
							<span style="font-weight:400;color:#64748b;">&nbsp;<?php echo esc_html( $completion['completed_time'] ); ?></span>
						<?php endif; ?>
					</span>
				</div>
				<?php endif; ?>

				<?php if ( ! empty( $completion['approval_number'] ) ) : ?>
				<div class="vc-row">
					<span class="vc-row__label"><?php esc_html_e( 'Approval number', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
					<span class="vc-row__value"><?php echo esc_html( $completion['approval_number'] ); ?></span>
				</div>
				<?php endif; ?>

				<?php if ( $post_type === 'course' ) : ?>

					<?php if ( isset( $completion['steps_total'] ) && $completion['steps_total'] ) : ?>
					<div class="vc-row">
						<span class="vc-row__label"><?php esc_html_e( 'Steps', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						<span class="vc-row__value">
							<?php echo esc_html( $completion['steps_completed'] . ' / ' . $completion['steps_total'] ); ?>
						</span>
					</div>
					<div class="vc-row" style="flex-direction:column;align-items:stretch;gap:4px;">
						<div style="display:flex;justify-content:space-between;">
							<span class="vc-row__label"><?php esc_html_e( 'Progress', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
							<span class="vc-row__value"><?php echo esc_html( $completion['percent'] ); ?>%</span>
						</div>
						<div class="vc-score-bar">
							<div class="vc-score-bar__fill" style="width:<?php echo esc_attr( $completion['percent'] ); ?>%;"></div>
						</div>
					</div>
					<?php endif; ?>

					<?php if ( ! empty( $completion['categories'] ) ) : ?>
					<div class="vc-row">
						<span class="vc-row__label"><?php esc_html_e( 'Category', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						<span class="vc-row__value"><?php echo esc_html( $completion['categories'] ); ?></span>
					</div>
					<?php endif; ?>

				<?php elseif ( $post_type === 'quiz' ) : ?>

					<div class="vc-row">
						<span class="vc-row__label"><?php esc_html_e( 'Result', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						<span class="vc-row__value">
							<?php if ( $completion['pass'] ) : ?>
								<span class="vc-pill vc-pill--pass"><?php esc_html_e( 'PASSED', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
							<?php else : ?>
								<span class="vc-pill vc-pill--fail"><?php esc_html_e( 'FAILED', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
							<?php endif; ?>
						</span>
					</div>
					<div class="vc-row">
						<span class="vc-row__label"><?php esc_html_e( 'Score', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						<span class="vc-row__value">
							<?php echo esc_html( $completion['score'] . ' / ' . $completion['total_points'] ); ?>
							&nbsp;<span style="color:#64748b;font-weight:400;">(<?php echo esc_html( $completion['percentage'] ); ?>%)</span>
						</span>
					</div>
					<div class="vc-row" style="flex-direction:column;align-items:stretch;gap:4px;">
						<div style="display:flex;justify-content:space-between;">
							<span class="vc-row__label"><?php esc_html_e( 'Score', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
							<span class="vc-row__value"><?php echo esc_html( $completion['percentage'] ); ?>%</span>
						</div>
						<div class="vc-score-bar">
							<div class="vc-score-bar__fill <?php echo $completion['pass'] ? '' : 'vc-score-bar__fill--fail'; ?>"
								style="width:<?php echo esc_attr( $completion['percentage'] ); ?>%;"></div>
						</div>
					</div>
					<?php if ( $completion['attempts'] ) : ?>
					<div class="vc-row">
						<span class="vc-row__label"><?php esc_html_e( 'Attempts', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						<span class="vc-row__value"><?php echo esc_html( $completion['attempts'] ); ?></span>
					</div>
					<?php endif; ?>

				<?php elseif ( $post_type === 'group' ) : ?>

					<div class="vc-row">
						<span class="vc-row__label"><?php esc_html_e( 'Courses', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></span>
						<span class="vc-row__value">
							<?php echo esc_html( count( $completion['completed_courses'] ) . ' / ' . $completion['total_courses'] ); ?>
							<?php esc_html_e( 'completed', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
						</span>
					</div>
					<?php if ( ! empty( $completion['completed_courses'] ) ) : ?>
					<div style="padding: 6px 0;">
						<div class="vc-section__heading" style="margin-bottom:6px;"><?php esc_html_e( 'Completed courses', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?></div>
						<ul class="vc-course-list">
							<?php foreach ( $completion['completed_courses'] as $cp_ld_c ) : ?>
								<li><span>✅</span><?php echo esc_html( $cp_ld_c ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
					<?php endif; ?>

				<?php endif; ?>

			</div>
		</div>
		<?php endif; ?>

	<?php else : ?>

		<!-- Invalid -->
		<div class="vc-identity" style="justify-content:center;">
			<div class="vc-no-photo" aria-hidden="true">❌</div>
		</div>
		<div class="vc-status vc-status--invalid">
			<span class="vc-status__icon">⚠️</span>
			<?php esc_html_e( 'Certificate could not be verified. This certificate does not exist or this QR code may be invalid.', 'aikellogg-certificate-id-qr-verifier-for-learndash' ); ?>
		</div>

	<?php endif; ?>

	</div><!-- .vc-body -->

	<div class="vc-footer">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a>
		&nbsp;·&nbsp;
		<?php printf(
			/* translators: %s: the date and time of this check */
			esc_html__( 'Verified on %s', 'aikellogg-certificate-id-qr-verifier-for-learndash' ),
			esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) )
		); ?>
	</div>

</div><!-- .vc -->
</body>
</html>
