<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 * Sign-in page. No map, no Google script or key, no store data, no portal script.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$title = $brand['title'] . ' - Sign in';
include __DIR__ . '/head.php';
$mode = isset( $mode ) ? $mode : 'login'; $msg = isset( $msg ) ? $msg : '';
?>
<body class="mdrv-login" data-mdrv-screen="login" data-mdrv-clock-state="none">
<main class="mdrv-card mdrv-narrow">
	<?php if ( $brand['logo'] ) : ?><img class="mdrv-logo" src="<?php echo esc_url( $brand['logo'] ); ?>" alt=""><?php endif; ?>
	<h1><?php echo esc_html( $brand['title'] ); ?></h1>
	<?php if ( $brand['subtitle'] ) : ?><p class="mdrv-sub"><?php echo esc_html( $brand['subtitle'] ); ?></p><?php endif; ?>
	<?php if ( $msg ) : ?><p class="mdrv-msg" role="alert" data-mdrv-message="error"><?php echo esc_html( $msg ); ?></p><?php endif; ?>
	<?php if ( 'not_driver' === $mode ) : ?>
		<p>This account is not a driver account.</p>
		<a class="mdrv-btn" href="<?php echo esc_url( $logout ); ?>">Sign out</a>
	<?php elseif ( 'forgot' === $mode || ( isset( $_GET['mdrv_forgot'] ) && 'forgot_done' !== $mode ) /* phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows the form only */ ) : ?>
		<form method="post" action="<?php echo esc_url( Mdrv_Dlv_Util::portal_url() ); ?>">
			<input type="hidden" name="mdrv_act" value="forgot"><input type="hidden" name="_mdrv" value="<?php echo esc_attr( wp_create_nonce( 'mdrv_forgot' ) ); ?>">
			<label>Email<input type="email" name="email" autocomplete="username" required></label>
			<button class="mdrv-btn" type="submit">Send reset link</button>
		</form>
		<a href="<?php echo esc_url( Mdrv_Dlv_Util::portal_url() ); ?>">Back to sign in</a>
	<?php elseif ( 'forgot_done' === $mode ) : ?>
		<a href="<?php echo esc_url( Mdrv_Dlv_Util::portal_url() ); ?>">Back to sign in</a>
	<?php elseif ( 'reset' === $mode ) : ?>
		<form method="post" action="<?php echo esc_url( Mdrv_Dlv_Util::portal_url() ); ?>">
			<input type="hidden" name="mdrv_act" value="reset"><input type="hidden" name="_mdrv" value="<?php echo esc_attr( wp_create_nonce( 'mdrv_reset' ) ); ?>">
			<input type="hidden" name="key" value="<?php echo esc_attr( $reset_key ); ?>"><input type="hidden" name="login" value="<?php echo esc_attr( $reset_login ); ?>">
			<label>New password<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
			<button class="mdrv-btn" type="submit">Set password</button>
		</form>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( Mdrv_Dlv_Util::portal_url() ); ?>">
			<input type="hidden" name="mdrv_act" value="login"><input type="hidden" name="_mdrv" value="<?php echo esc_attr( wp_create_nonce( 'mdrv_login' ) ); ?>">
			<label>Email<input type="email" name="email" autocomplete="username" required></label>
			<label>Password<input type="password" name="password" autocomplete="current-password" required></label>
			<button class="mdrv-btn" type="submit">Sign in</button>
		</form>
		<a href="<?php echo esc_url( Mdrv_Dlv_Util::portal_url( array( 'mdrv_forgot' => 1 ) ) ); ?>">Forgot password?</a>
	<?php endif; ?>
</main>
</body></html>
