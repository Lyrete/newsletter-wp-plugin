<?php
/**
 * Image attachments shown as pictures, with a per-event size.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Admin_Events;
use NLWP\Content;
use NLWP\Admin_Email;
use NLWP\Email_Renderer;
use NLWP\Email_Sender;

class AttachmentImageTest extends EmailTestCase {

	private int $image_id = 0;

	public function set_up(): void {
		parent::set_up();

		$this->image_id = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $this->image_id, '_wp_attachment_image_alt', 'Canola field' );
	}

	/**
	 * Save Event details for e2 with the image and a picture size.
	 */
	private function save_details( int $attachment, string $size ): void {
		$_POST = array(
			Admin_Events::NONCE    => wp_create_nonce( Admin_Events::NONCE ),
			'nlwp_start_date'      => '2026-11-10',
			'nlwp_end_date'        => '',
			'nlwp_show_date'       => '1',
			'nlwp_attachment_id'   => (string) $attachment,
			'nlwp_attachment_size' => $size,
		);
		Admin_Events::save( $this->e2, get_post( $this->e2 ) );
		$_POST = array();
	}

	public function test_size_is_saved_and_sanitized(): void {
		$this->save_details( $this->image_id, 'small' );
		$this->assertSame( 'small', get_post_meta( $this->e2, '_nlwp_attachment_size', true ) );

		$this->save_details( $this->image_id, 'enormous' );
		$this->assertSame( 'medium', get_post_meta( $this->e2, '_nlwp_attachment_size', true ) );

		$this->assertSame( 'link', Content::attachment_size( 'link' ) );
		$this->assertSame( 'medium', Content::attachment_size( null ) );
	}

	public function test_image_is_shown_as_a_picture(): void {
		$this->save_details( $this->image_id, 'small' );
		$html = $this->render();

		$this->assertStringContainsString( '<figure class="nlwp-attachment-image nlwp-image-small">', $html );
		$this->assertMatchesRegularExpression( '/<img[^>]+alt="Canola field"/', $html );
		$this->assertStringContainsString( '(max-width: 240px) 100vw, 240px"', $html );
		$this->assertStringContainsString( 'href="' . wp_get_attachment_url( $this->image_id ) . '"', $html );

		// e1 still has its text file as a link; e2 has no file link.
		$this->assertSame( 1, substr_count( $html, 'nlwp-attachment-name' ) );
	}

	public function test_existing_image_attachments_default_to_medium(): void {
		update_post_meta( $this->e2, '_nlwp_attachment_id', $this->image_id );
		delete_post_meta( $this->e2, '_nlwp_attachment_size' );

		$this->assertStringContainsString( 'nlwp-image-medium', $this->render() );
	}

	public function test_link_choice_keeps_the_file_link(): void {
		$this->save_details( $this->image_id, 'link' );
		$html = $this->render();

		$this->assertStringNotContainsString( 'nlwp-attachment-image', $html );
		$this->assertSame( 2, substr_count( $html, 'nlwp-attachment-name' ) );
	}

	public function test_other_files_ignore_the_size(): void {
		update_post_meta( $this->e1, '_nlwp_attachment_size', 'large' );
		$html = $this->render();

		$this->assertStringNotContainsString( 'nlwp-attachment-image', $html );
		$this->assertStringContainsString( 'nlwp-attachment-name', $html );
	}

	public function test_html_email_shows_the_picture_at_the_chosen_width(): void {
		$this->save_details( $this->image_id, 'small' );
		$body = Email_Renderer::message( $this->issue_id, 'html', $this->settings )['body'];

		$this->assertMatchesRegularExpression( '/<img src="[^"]+canola[^"]*" alt="Canola field" width="240"/', $body );
	}

	public function test_full_width_is_capped_for_email(): void {
		$this->save_details( $this->image_id, 'full' );
		$body = Email_Renderer::message( $this->issue_id, 'html', $this->settings )['body'];

		// Full width is capped at the 600px email column (and the image's own width).
		$this->assertSame( 1, preg_match( '/alt="Canola field" width="(\d+)"/', $body, $match ) );
		$this->assertLessThanOrEqual( 600, (int) $match[1] );
	}

	public function test_plain_email_keeps_the_file_line(): void {
		$this->save_details( $this->image_id, 'small' );
		$body = Email_Renderer::message( $this->issue_id, 'plain', $this->settings )['body'];

		$this->assertStringContainsString( wp_get_attachment_url( $this->image_id ), $body );
		$this->assertStringNotContainsString( '<img', $body );
	}

	public function test_html_email_embeds_the_picture_instead_of_attaching_it(): void {
		$this->save_details( $this->image_id, 'medium' );
		$message = Email_Renderer::message( $this->issue_id, 'html', $this->settings );

		$file = get_attached_file( $this->image_id );
		$src  = wp_get_attachment_image_src( $this->image_id, 'large' )[0];
		$this->assertSame( array( $src => $file ), $message['images'] );
		$this->assertNotContains( $file, $message['attachments'] );
		// The preview, copy and download keep the website URL.
		$this->assertStringContainsString( 'src="' . esc_url( $src ) . '"', $message['body'] );
	}

	public function test_plain_email_still_attaches_the_picture(): void {
		$this->save_details( $this->image_id, 'medium' );
		$message = Email_Renderer::message( $this->issue_id, 'plain', $this->settings );

		$this->assertSame( array(), $message['images'] );
		$this->assertContains( get_attached_file( $this->image_id ), $message['attachments'] );
	}

	public function test_sent_html_points_at_the_embedded_picture(): void {
		$this->save_details( $this->image_id, 'medium' );
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );
		$this->capture_mail();

		Email_Sender::send_test( $this->issue_id, 'test@example.test' );

		$body = $this->mail[0]['message'];
		$this->assertMatchesRegularExpression( '/<img src="cid:nlwp-[0-9a-f]{32}@[^"]+" alt="Canola field"/', $body );
		$this->assertStringNotContainsString( 'src="' . esc_url( wp_get_attachment_image_src( $this->image_id, 'large' )[0] ) . '"', $body );
		$this->assertNotContains( get_attached_file( $this->image_id ), $this->mail[0]['attachments'] );
	}

	public function test_phpmailer_gets_the_picture_as_an_inline_part(): void {
		$this->save_details( $this->image_id, 'medium' );
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );
		remove_all_filters( 'pre_wp_mail' );
		reset_phpmailer_instance();

		$this->assertTrue( Email_Sender::send_test( $this->issue_id, 'test@example.test' )['success'] );

		$mailer = tests_retrieve_phpmailer_instance();
		$parts  = $mailer->getAttachments();
		$this->assertCount( 1, $parts );
		$this->assertSame( get_attached_file( $this->image_id ), $parts[0][0] );
		$this->assertSame( 'inline', $parts[0][6] );
		$this->assertStringContainsString( 'src="cid:' . $parts[0][7] . '"', $mailer->Body );
		$this->assertFalse( has_action( 'phpmailer_init' ), 'The embed hook is removed after sending.' );
		reset_phpmailer_instance();
	}

	public function test_picture_that_is_not_in_the_body_is_attached(): void {
		$this->save_details( $this->image_id, 'medium' );
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );
		$this->capture_mail();
		add_filter( 'nlwp_email_html', static function ( $body ) {
			return preg_replace( '/<img[^>]*>/', '', $body );
		} );

		Email_Sender::send_test( $this->issue_id, 'test@example.test' );

		$this->assertContains( get_attached_file( $this->image_id ), $this->mail[0]['attachments'] );
		remove_all_filters( 'nlwp_email_html' );
	}

	public function test_compose_screen_lists_the_embedded_picture(): void {
		$this->save_details( $this->image_id, 'medium' );
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );
		$_GET['page']     = Admin_Email::PAGE;
		$_GET['issue_id'] = $this->issue_id;

		ob_start();
		Admin_Email::render();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/<code>canola[^<]*<\/code> \([^)]*, picture in the email\)/', $html );
	}
}
