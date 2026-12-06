<?php
/**
 * Sending through wp_mail and the compose screen.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Admin_Email;
use NLWP\Email_Renderer;
use NLWP\Email_Sender;

class EmailSenderTest extends EmailTestCase {

	public function set_up(): void {
		parent::set_up();
		update_post_meta( $this->issue_id, '_nlwp_email_recipients', "one@example.test\ntwo@example.test" );
		Email_Sender::clear_lock( $this->issue_id );
		$this->capture_mail();
	}

	public function test_parse_recipients(): void {
		$this->assertSame(
			array( 'a@example.test', 'b@example.test', 'c@example.test' ),
			Email_Sender::parse_recipients( 'a@example.test, b@example.test; c@example.test bad' )
		);
		$this->assertSame( array( 'one@example.test', 'two@example.test' ), Email_Sender::recipients( $this->issue_id ) );
	}

	public function test_sender_helpers(): void {
		$this->assertSame( 'newsletter@example.test', Email_Sender::from_email( $this->settings ) );
		$this->assertSame( 'Newsletter Test', Email_Sender::from_name( $this->settings ) );
		$this->assertSame( 'reply@example.test', Email_Sender::reply_to( $this->settings ) );
		$this->assertSame( 'newsletter@example.test', Email_Sender::neutral_to( $this->settings ) );
	}

	public function test_send_uses_bcc_and_plain_text(): void {
		$result = Email_Sender::send( $this->issue_id );

		$this->assertTrue( ! empty( $result['success'] ), (string) ( $result['message'] ?? '' ) );
		$this->assertCount( 1, $this->mail );
		$this->assertNotSame( '', (string) get_post_meta( $this->issue_id, '_nlwp_email_last_send', true ) );

		$mail    = $this->mail[0];
		$headers = $this->mail_headers( $mail );
		$this->assertSame( 'newsletter@example.test', $mail['to'] );
		$this->assertStringContainsString( 'November issue', $mail['subject'] );
		$this->assertStringContainsString( 'Bcc: one@example.test, two@example.test', $headers );
		$this->assertStringContainsString( 'Content-Type: text/plain', $headers );
		$this->assertStringContainsString( 'Reply-To: reply@example.test', $headers );
		$this->assertStringContainsString( 'Autumn meeting', $mail['message'] );
	}

	public function test_duplicate_send_is_locked(): void {
		Email_Sender::send( $this->issue_id );
		$second = Email_Sender::send( $this->issue_id );

		$this->assertEmpty( $second['success'] );
		$this->assertCount( 1, $this->mail );
	}

	public function test_send_html(): void {
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );

		$result = Email_Sender::send( $this->issue_id );

		$this->assertTrue( ! empty( $result['success'] ), (string) ( $result['message'] ?? '' ) );
		$this->assertStringContainsString( 'Content-Type: text/html', $this->mail_headers( $this->mail[0] ) );
		$this->assertStringContainsString( '<h1>', $this->mail[0]['message'] );
	}

	public function test_send_test_email(): void {
		$result = Email_Sender::send_test( $this->issue_id, 'test@example.test' );

		$this->assertTrue( ! empty( $result['success'] ), (string) ( $result['message'] ?? '' ) );
		$this->assertSame( 'test@example.test', $this->mail[0]['to'] );
		$this->assertStringContainsString( '[Test] November issue', $this->mail[0]['subject'] );
		$this->assertNotSame( '', (string) get_post_meta( $this->issue_id, '_nlwp_email_last_test', true ) );
	}

	public function test_send_test_rejects_invalid_address(): void {
		$this->assertEmpty( Email_Sender::send_test( $this->issue_id, 'not-an-email' )['success'] );
		$this->assertCount( 0, $this->mail );
	}

	public function test_compose_screen(): void {
		$_GET['page']     = Admin_Email::PAGE;
		$_GET['issue_id'] = $this->issue_id;

		ob_start();
		Admin_Email::render();
		$html = (string) ob_get_clean();

		foreach ( array( 'nlwp-email-form', 'nlwp-send-email', 'one@example.test', 'nlwp-preview-plain', 'nlwp-preview-html', 'nlwp-copy', 'nlwp-download', 'wp_mail()' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		$this->assertStringContainsString( 'page=' . Admin_Email::PAGE, Admin_Email::url( $this->issue_id ) );
	}

	/**
	 * Give e2 (in the issue) and e3 (outside it) real uploaded files.
	 *
	 * @return string[] File paths for e2 and e3.
	 */
	private function attach_files(): array {
		$in  = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$out = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/a2-small.jpg' );
		update_post_meta( $this->e2, '_nlwp_attachment_id', $in );
		update_post_meta( $this->e3, '_nlwp_attachment_id', $out );

		return array( get_attached_file( $in ), get_attached_file( $out ) );
	}

	public function test_event_files_are_attached_to_the_email(): void {
		list( $in, $out ) = $this->attach_files();

		Email_Sender::send( $this->issue_id );

		// e1's fixture file only exists in the database, so it is skipped.
		$this->assertSame( array( $in ), $this->mail[0]['attachments'] );
		$this->assertNotContains( $out, $this->mail[0]['attachments'] );
	}

	public function test_test_email_has_the_same_attachments(): void {
		list( $in ) = $this->attach_files();

		Email_Sender::send_test( $this->issue_id, 'test@example.test' );

		$this->assertSame( array( $in ), $this->mail[0]['attachments'] );
	}

	public function test_no_attachments_when_attachments_are_hidden(): void {
		$this->attach_files();
		$this->update_settings( array( 'show_attachments' => false ) );

		Email_Sender::send( $this->issue_id );

		$this->assertSame( array(), $this->mail[0]['attachments'] );
	}

	public function test_compose_screen_lists_attachments(): void {
		list( $in ) = $this->attach_files();
		$_GET['page']     = Admin_Email::PAGE;
		$_GET['issue_id'] = $this->issue_id;

		ob_start();
		Admin_Email::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<code>' . wp_basename( $in ) . '</code>', $html );
		$this->assertStringContainsString( 'Total:', $html );
	}

	/**
	 * Send through WordPress's mock PHPMailer instead of the pre_wp_mail capture.
	 */
	private function send_with_phpmailer( callable $send ): \MockPHPMailer {
		remove_all_filters( 'pre_wp_mail' );
		reset_phpmailer_instance();
		$result = $send();
		$this->assertTrue( ! empty( $result['success'] ), (string) ( $result['message'] ?? '' ) );
		return tests_retrieve_phpmailer_instance();
	}

	public function test_html_email_includes_the_plain_text_version(): void {
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );
		$plain = Email_Renderer::message( $this->issue_id, 'plain' )['body'];

		$mailer = $this->send_with_phpmailer( fn () => Email_Sender::send( $this->issue_id ) );

		$this->assertSame( trim( $plain ), $mailer->AltBody );
		$this->assertStringContainsString( '<h1>', $mailer->Body );
		$this->assertStringContainsString( 'multipart/alternative', $mailer->get_sent()->header );
		$this->assertFalse( has_action( 'phpmailer_init' ) );
		reset_phpmailer_instance();
	}

	public function test_test_email_includes_the_plain_text_version(): void {
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );

		$mailer = $this->send_with_phpmailer( fn () => Email_Sender::send_test( $this->issue_id, 'test@example.test' ) );

		$this->assertStringContainsString( 'November issue', $mailer->AltBody );
		$this->assertStringNotContainsString( '<', $mailer->AltBody );
		reset_phpmailer_instance();
	}

	public function test_plain_email_has_no_alternative_part(): void {
		$mailer = $this->send_with_phpmailer( fn () => Email_Sender::send( $this->issue_id ) );

		$this->assertSame( '', $mailer->AltBody );
		$this->assertStringNotContainsString( 'multipart/alternative', $mailer->get_sent()->header );
		reset_phpmailer_instance();
	}
}
