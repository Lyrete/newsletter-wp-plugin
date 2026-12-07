<?php
/**
 * Live preview on the email compose screen, and the suggested test address.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Admin_Email;
use NLWP\Email_Renderer;

class EmailPreviewTest extends EmailTestCase {

	public function set_up(): void {
		parent::set_up();
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function ( $message ) {
					throw new \WPAjaxDieContinueException( (string) $message );
				};
			}
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_doing_ajax' );
		remove_all_filters( 'wp_die_ajax_handler' );
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * The compose form as the browser would post it.
	 */
	private function form( array $extra = array() ): array {
		return array_merge(
			array(
				'issue_id'   => (string) $this->issue_id,
				'_wpnonce'   => wp_create_nonce( Admin_Email::NONCE . '_' . $this->issue_id ),
				'subject'    => '',
				'recipients' => 'one@example.test',
				'formatting' => array(
					'languages'        => array( 'en', 'fi' ),
					'primary_language' => 'en',
				),
			),
			$extra
		);
	}

	private function preview( array $post ): array {
		$_POST    = $post;
		$_REQUEST = $post;

		ob_start();
		try {
			Admin_Email::ajax_preview();
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		return (array) json_decode( (string) ob_get_clean(), true );
	}

	public function test_nonce_name_matches_the_form(): void {
		$_GET['page']     = Admin_Email::PAGE;
		$_GET['issue_id'] = $this->issue_id;
		ob_start();
		Admin_Email::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'value="' . wp_create_nonce( Admin_Email::NONCE . '_' . $this->issue_id ) . '"', $html );
	}

	public function test_preview_follows_the_unsaved_form(): void {
		$before = get_post_meta( $this->issue_id );

		$response = $this->preview(
			$this->form(
				array(
					'subject'         => 'Unsaved subject',
					'formatting'      => array( 'languages' => array( 'fi' ), 'primary_language' => 'fi' ),
					'header_override' => '1',
					'header'          => array( 'text' => 'Draft header' ),
				)
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'Unsaved subject', $response['data']['subject'] );
		$this->assertStringNotContainsString( 'Draft header', $response['data']['plain'], 'The header is HTML only.' );
		$this->assertStringContainsString( 'Draft header', $response['data']['html'] );
		$this->assertStringContainsString( 'Syyskokous', $response['data']['plain'] );
		$this->assertStringNotContainsString( 'Autumn meeting', $response['data']['plain'] );
		$this->assertStringContainsString( 'nlwp-attachments-row', $response['data']['attachments'] );

		// Nothing was saved, and the saved values render as before.
		$this->assertSame( $before, get_post_meta( $this->issue_id ) );
		$this->assertStringContainsString( 'Autumn meeting', Email_Renderer::message( $this->issue_id, 'plain' )['body'] );
	}

	public function test_turning_off_a_saved_override_shows_the_default(): void {
		update_post_meta( $this->issue_id, '_nlwp_email_footer_override', '1' );
		update_post_meta( $this->issue_id, '_nlwp_email_footer', 'Saved footer' );

		$response = $this->preview( $this->form() );

		$this->assertStringNotContainsString( 'Saved footer', $response['data']['plain'] );
		$this->assertStringContainsString( 'Footer line one', $response['data']['plain'] );
	}

	public function test_preview_matches_what_saving_renders(): void {
		$form     = $this->form( array( 'subject' => 'Same', 'footer_override' => '1', 'footer' => 'Custom footer' ) );
		$response = $this->preview( $form );

		foreach ( Admin_Email::posted_meta( $form, $this->settings ) as $key => $value ) {
			null === $value ? delete_post_meta( $this->issue_id, $key ) : update_post_meta( $this->issue_id, $key, wp_slash( $value ) );
		}

		$this->assertSame( Email_Renderer::message( $this->issue_id, 'plain' )['body'], $response['data']['plain'] );
		$this->assertSame( Email_Renderer::message( $this->issue_id, 'html' )['body'], $response['data']['html'] );
	}

	public function test_bad_nonce_is_rejected(): void {
		$response = $this->preview( $this->form( array( '_wpnonce' => 'nope' ) ) );
		$this->assertFalse( $response['success'] );
	}

	public function test_users_who_cannot_edit_the_issue_are_rejected(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$response = $this->preview( $this->form() );
		$this->assertFalse( $response['success'] );
	}

	public function test_test_address_is_the_current_users(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator', 'user_email' => 'me@example.test' ) ) );
		$this->assertSame( 'me@example.test', Admin_Email::test_address() );

		wp_set_current_user( 0 );
		$this->assertSame( get_option( 'admin_email' ), Admin_Email::test_address() );
	}

	private function compose_screen(): string {
		$_GET['page']     = Admin_Email::PAGE;
		$_GET['issue_id'] = $this->issue_id;
		ob_start();
		Admin_Email::render();
		return (string) ob_get_clean();
	}

	public function test_compose_screen_renders_the_html_email_in_a_sandboxed_frame(): void {
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );
		$html = $this->compose_screen();

		$this->assertSame( 1, preg_match( '/<iframe class="nlwp-preview-frame"[^>]*sandbox="([^"]*)"[^>]*srcdoc="([^"]*)"/', $html, $frame ) );
		$this->assertStringNotContainsString( 'allow-scripts', $frame[1] );
		$this->assertStringNotContainsString( 'allow-same-origin', $frame[1] );

		$document = html_entity_decode( $frame[2], ENT_QUOTES );
		$this->assertStringContainsString( Email_Renderer::message( $this->issue_id, 'html' )['body'], $document );
		$this->assertStringContainsString( '<base target="_blank">', $document );

		foreach ( array( 'nlwp-compose-grid', 'nlwp-compose-settings', 'nlwp-compose-preview', 'HTML source' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	public function test_plain_format_frame_shows_the_plain_text(): void {
		$html = $this->compose_screen();

		$this->assertSame( 1, preg_match( '/srcdoc="([^"]*)"/', $html, $frame ) );
		$document = html_entity_decode( $frame[1], ENT_QUOTES );
		$this->assertStringContainsString( '<pre>' . esc_html( Email_Renderer::message( $this->issue_id, 'plain' )['body'] ) . '</pre>', $document );
	}

	public function test_preview_returns_the_rendered_document(): void {
		$this->update_settings( array( 'email' => array( 'format' => 'html' ) ) );
		$response = $this->preview( $this->form( array( 'header_override' => '1', 'header' => array( 'text' => 'Draft <b>header</b>' ) ) ) );

		$this->assertStringContainsString( '<p>Draft <b>header</b></p>', $response['data']['document'] );
		$this->assertStringContainsString( $response['data']['html'], $response['data']['document'] );
	}
}
