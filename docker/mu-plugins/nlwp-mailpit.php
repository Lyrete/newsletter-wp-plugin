<?php
/**
 * Plugin Name: NLWP local Mailpit transport
 * Description: Routes wp_mail() to the Mailpit container in the local Docker stack. Development only.
 *
 * Mounted into wp-content/mu-plugins by docker-compose.yml. It does nothing
 * unless NLWP_SMTP_HOST is set in the container environment.
 *
 * @package NewsletterPublisher
 */

defined( 'ABSPATH' ) || exit;

$nlwp_smtp_host = getenv( 'NLWP_SMTP_HOST' );

if ( false === $nlwp_smtp_host || '' === $nlwp_smtp_host ) {
	return;
}

add_action(
	'phpmailer_init',
	static function ( $phpmailer ) use ( $nlwp_smtp_host ): void {
		$port = (int) getenv( 'NLWP_SMTP_PORT' );

		$phpmailer->isSMTP();
		$phpmailer->Host        = $nlwp_smtp_host;
		$phpmailer->Port        = $port > 0 ? $port : 1025;
		$phpmailer->SMTPAuth    = false;
		$phpmailer->SMTPAutoTLS = false;
		$phpmailer->SMTPSecure  = '';
	}
);

// PHPMailer rejects WordPress's default wordpress@localhost sender, because
// the domain has no dot. The plugin's own From filters run at priority 99 and
// still win when a From address is configured.
add_filter(
	'wp_mail_from',
	static function ( string $from ): string {
		return 'wordpress@localhost' === $from ? 'wordpress@example.test' : $from;
	}
);
