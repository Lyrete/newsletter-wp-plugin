<?php
/**
 * Mail setup notice.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Decides when to warn about the site's mail setup.
 *
 * A plugin cannot prove that email gets delivered without sending one, but it
 * can see whether anything has taken over wp_mail(): every SMTP or delivery
 * plugin replaces wp_mail(), short-circuits it with pre_wp_mail or configures
 * PHPMailer on phpmailer_init. Without any of these, WordPress falls back to
 * PHP's mail(), which often fails or lands in spam.
 *
 * - Mail plugin detected, no failures: no notice.
 * - No mail plugin: an info notice each user can dismiss.
 * - A newsletter email failed: an error notice with the reason, shown again
 *   even if dismissed before, until dismissed or a later send succeeds.
 */
class Mail_Status {

	const FAILURE   = 'nlwp_mail_failure';
	const DISMISSED = 'nlwp_mail_notice_dismissed';
	const NONCE     = 'nlwp_dismiss_mail_notice';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wp_ajax_nlwp_dismiss_mail_notice', array( __CLASS__, 'ajax_dismiss' ) );
	}

	/**
	 * Whether something other than core handles wp_mail().
	 *
	 * @return bool
	 */
	public static function transport_configured(): bool {
		$configured = has_filter( 'pre_wp_mail' ) || has_action( 'phpmailer_init' );

		if ( ! $configured && function_exists( 'wp_mail' ) ) {
			try {
				$file       = (string) ( new \ReflectionFunction( 'wp_mail' ) )->getFileName();
				$configured = wp_normalize_path( $file ) !== wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' );
			} catch ( \ReflectionException $e ) {
				unset( $e );
			}
		}

		/**
		 * Whether the site has a mail plugin or other mail setup, which hides
		 * the mail setup notice.
		 *
		 * @param bool $configured Detected value.
		 */
		return (bool) apply_filters( 'nlwp_mail_transport_configured', $configured );
	}

	/**
	 * Remember a failed send.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	public static function record_failure( string $message ): void {
		update_option(
			self::FAILURE,
			array(
				'time'    => microtime( true ),
				'message' => $message,
			),
			false
		);
	}

	/**
	 * Forget the last failure after a successful send.
	 *
	 * @return void
	 */
	public static function record_success(): void {
		delete_option( self::FAILURE );
	}

	/**
	 * Hide the current notice for the current user.
	 *
	 * @return void
	 */
	public static function dismiss(): void {
		update_user_meta( get_current_user_id(), self::DISMISSED, (string) microtime( true ) );
	}

	/**
	 * The notice to show the current user, or an empty string.
	 *
	 * @return string
	 */
	public static function notice(): string {
		$dismissed = (float) get_user_meta( get_current_user_id(), self::DISMISSED, true );
		$failure   = get_option( self::FAILURE );

		if ( is_array( $failure ) && (float) ( $failure['time'] ?? 0 ) > $dismissed ) {
			$when    = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $failure['time'] );
			$message = trim( (string) ( $failure['message'] ?? '' ) );
			$text    = sprintf(
				/* translators: 1: date and time, 2: error message. */
				__( 'The last newsletter email could not be sent (%1$s): %2$s Check the site\'s mail setup; an SMTP or email delivery plugin usually fixes this.', 'newsletter-wp-plugin' ),
				$when,
				'' !== $message ? $message : __( 'WordPress could not send the email.', 'newsletter-wp-plugin' )
			);
			return self::box( 'error', $text );
		}

		if ( $dismissed > 0 || self::transport_configured() ) {
			return '';
		}

		return self::box( 'info', __( 'Email is sent with the WordPress wp_mail() function, and no mail plugin was detected. Install and configure an SMTP or email delivery plugin for reliable sending. Newsletter Publisher does not configure mail transport.', 'newsletter-wp-plugin' ) );
	}

	/**
	 * Notice markup.
	 *
	 * @param string $type error or info.
	 * @param string $text Text.
	 * @return string
	 */
	private static function box( string $type, string $text ): string {
		return '<div class="notice notice-' . esc_attr( $type ) . ' inline is-dismissible nlwp-mail-notice"><p>' . esc_html( $text ) . '</p></div>';
	}

	/**
	 * AJAX: dismiss the notice.
	 *
	 * @return void
	 */
	public static function ajax_dismiss(): void {
		if ( ! check_ajax_referer( self::NONCE, '_wpnonce', false ) || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( null, 403 );
		}

		self::dismiss();
		wp_send_json_success();
	}
}
