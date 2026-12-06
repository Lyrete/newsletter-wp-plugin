<?php
/**
 * When the mail setup notice is shown.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Email_Sender;
use NLWP\Mail_Status;

class MailStatusTest extends EmailTestCase {

	public function set_up(): void {
		parent::set_up();
		// The test suite has no mail plugin: start from a bare wp_mail().
		remove_all_filters( 'pre_wp_mail' );
		remove_all_actions( 'phpmailer_init' );
		reset_phpmailer_instance();
	}

	public function tear_down(): void {
		remove_all_filters( 'nlwp_mail_transport_configured' );
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_die_ajax_handler' );
		$_POST    = array();
		$_REQUEST = array();
		reset_phpmailer_instance();
		parent::tear_down();
	}

	/** Make sends fail the way wp_mail() reports it. */
	private function fail_mail( string $reason ): void {
		add_filter(
			'pre_wp_mail',
			static function () use ( $reason ) {
				do_action( 'wp_mail_failed', new \WP_Error( 'wp_mail_failed', $reason ) );
				return false;
			}
		);
	}

	public function test_notice_shows_without_a_mail_plugin_until_dismissed(): void {
		$this->assertFalse( Mail_Status::transport_configured() );
		$this->assertStringContainsString( 'no mail plugin was detected', Mail_Status::notice() );
		$this->assertStringContainsString( 'is-dismissible', Mail_Status::notice() );

		Mail_Status::dismiss();
		$this->assertSame( '', Mail_Status::notice() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertNotSame( '', Mail_Status::notice(), 'Each user dismisses it for themselves.' );
	}

	public function test_no_notice_with_a_mail_plugin(): void {
		add_action( 'phpmailer_init', '__return_null' );
		$this->assertTrue( Mail_Status::transport_configured() );
		$this->assertSame( '', Mail_Status::notice() );
		remove_all_actions( 'phpmailer_init' );

		add_filter( 'pre_wp_mail', '__return_null' );
		$this->assertSame( '', Mail_Status::notice() );
		remove_all_filters( 'pre_wp_mail' );

		add_filter( 'nlwp_mail_transport_configured', '__return_true' );
		$this->assertSame( '', Mail_Status::notice() );
	}

	public function test_failed_send_shows_the_error_again(): void {
		add_filter( 'nlwp_mail_transport_configured', '__return_true' );
		Mail_Status::dismiss();
		usleep( 10000 );
		$this->fail_mail( 'SMTP connect() failed.' );

		$result = Email_Sender::send_test( $this->issue_id, 'test@example.test' );
		$this->assertFalse( $result['success'] );

		$notice = Mail_Status::notice();
		$this->assertStringContainsString( 'notice-error', $notice );
		$this->assertStringContainsString( 'SMTP connect() failed.', $notice );

		Mail_Status::dismiss();
		$this->assertSame( '', Mail_Status::notice() );
	}

	public function test_successful_send_clears_the_failure(): void {
		add_filter( 'nlwp_mail_transport_configured', '__return_true' );
		Mail_Status::record_failure( 'Old problem' );
		$this->assertStringContainsString( 'Old problem', Mail_Status::notice() );

		$this->assertTrue( Email_Sender::send_test( $this->issue_id, 'test@example.test' )['success'] );
		$this->assertFalse( get_option( Mail_Status::FAILURE ) );
		$this->assertSame( '', Mail_Status::notice() );
	}

	public function test_ajax_dismiss(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function () {
					throw new \WPAjaxDieContinueException( '' );
				};
			}
		);

		foreach ( array( 'bad' => false, 'good' => true ) as $case => $ok ) {
			$_POST    = array( '_wpnonce' => $ok ? wp_create_nonce( Mail_Status::NONCE ) : 'nope' );
			$_REQUEST = $_POST;
			ob_start();
			try {
				Mail_Status::ajax_dismiss();
			} catch ( \WPAjaxDieContinueException $e ) {
				unset( $e );
			}
			$response = json_decode( (string) ob_get_clean(), true );

			$this->assertSame( $ok, $response['success'], $case );
			$this->assertSame( $ok, '' !== get_user_meta( get_current_user_id(), Mail_Status::DISMISSED, true ), $case );
		}
	}

	public function test_screens_use_the_notice(): void {
		$_GET['page'] = \NLWP\Admin_Email::PAGE;
		ob_start();
		\NLWP\Admin_Email::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'nlwp-mail-notice', $html );

		add_filter( 'nlwp_mail_transport_configured', '__return_true' );
		ob_start();
		\NLWP\Admin_Email::render();
		$this->assertStringNotContainsString( 'nlwp-mail-notice', (string) ob_get_clean() );
	}
}
