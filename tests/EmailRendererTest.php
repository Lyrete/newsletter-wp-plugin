<?php
/**
 * Email composition: languages, branding, layout and formats.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Email_Renderer;

class EmailRendererTest extends EmailTestCase {

	private function plain(): array {
		return Email_Renderer::message( $this->issue_id, 'plain', $this->settings );
	}

	private function html(): array {
		return Email_Renderer::message( $this->issue_id, 'html', $this->settings );
	}

	private function override_formatting( array $formatting ): void {
		update_post_meta( $this->issue_id, Email_Renderer::META_FORMATTING, wp_slash( $formatting ) );
	}

	public function test_email_settings_are_stored(): void {
		$this->assertSame( 'plain', $this->settings['email']['format'] );
		$this->assertSame( 'Newsletter Test', $this->settings['email']['from_name'] );
		$this->assertStringContainsString( 'href="https://brand.test"', $this->settings['email']['header'] );
	}

	public function test_formatting_inherits_settings(): void {
		$formatting = Email_Renderer::formatting( $this->issue_id, $this->settings );

		$this->assertSame( array( 'en', 'fi' ), $formatting['languages'] );
		$this->assertSame( 'en', $formatting['primary_language'] );
		$this->assertSame( 'custom', $formatting['description_separator'] );
		$this->assertSame( '---', $formatting['description_custom_separator'] );
		$this->assertTrue( $formatting['show_toc'], 'The event list is on by default.' );
	}

	public function test_formatting_has_no_language_label_options(): void {
		$formatting = Email_Renderer::sanitize_formatting( array( 'title_labels' => '1', 'description_labels' => '1', 'label_format' => 'name' ), $this->settings );

		$this->assertArrayNotHasKey( 'title_labels', $formatting );
		$this->assertArrayNotHasKey( 'description_labels', $formatting );
		$this->assertArrayNotHasKey( 'label_format', $formatting );
	}

	public function test_first_selected_language_is_primary(): void {
		$formatting = Email_Renderer::sanitize_formatting( array( 'languages' => array( 'fi', 'en' ), 'primary_language' => 'en' ), $this->settings );

		$this->assertSame( 'fi', $formatting['primary_language'] );
		$this->assertSame( array( 'fi', 'en' ), $formatting['languages'] );
	}

	public function test_no_selected_language_falls_back_to_primary(): void {
		$formatting = Email_Renderer::sanitize_formatting( array( 'primary_language' => 'fi', 'languages' => array() ), $this->settings );

		$this->assertSame( array( 'fi' ), $formatting['languages'] );
		$this->assertSame( 'fi', $formatting['primary_language'] );
	}

	public function test_event_list_can_be_turned_off(): void {
		$formatting = Email_Renderer::sanitize_formatting( array( 'show_toc' => '0' ), $this->settings );

		$this->assertFalse( $formatting['show_toc'] );
	}

	public function test_subject_uses_primary_issue_title(): void {
		$this->assertSame( 'November issue', $this->plain()['subject'] );
	}

	public function test_subject_override(): void {
		update_post_meta( $this->issue_id, '_nlwp_email_subject', 'Custom subject' );

		$this->assertSame( 'Custom subject', Email_Renderer::subject( $this->issue_id, $this->settings ) );
	}

	public function test_language_order_follows_list(): void {
		$this->override_formatting( array( 'languages' => array( 'fi', 'en' ) ) );
		$message = $this->plain();

		$this->assertLessThan( strpos( $message['body'], 'Autumn meeting' ), strpos( $message['body'], 'Syyskokous' ) );
		$this->assertSame( 'Marraskuun numero', $message['subject'] );
	}

	public function test_single_language_issue_falls_back_for_untranslated_events(): void {
		$this->override_formatting( array( 'languages' => array( 'fi' ), 'primary_language' => 'fi' ) );

		$this->assertSame( array( 'fi' ), Email_Renderer::formatting( $this->issue_id, $this->settings )['languages'] );
		$message = $this->plain();
		$this->assertSame( 'Marraskuun numero', $message['subject'] );
		$this->assertStringContainsString( 'Syyskokous', $message['body'] );
		$this->assertStringContainsString( 'Live concert', $message['body'] );
	}

	public function test_plain_body_content(): void {
		$body = $this->plain()['body'];

		foreach ( array( 'November issue', 'Marraskuun numero', 'Guild events', 'Kilta', 'Autumn meeting', 'Syyskokous', 'Tapaa kilta.', '---', 'https://example.test' ) as $text ) {
			$this->assertStringContainsString( $text, $body );
		}
		$this->assertStringNotContainsString( '<p>', $body );
	}

	public function test_email_has_no_issue_date(): void {
		$this->assertStringNotContainsString( '13.11.2026', $this->plain()['body'] );
		$this->assertStringNotContainsString( '13.11.2026', $this->html()['body'] );
	}

	public function test_plain_body_has_no_language_labels(): void {
		$body = $this->plain()['body'];

		$this->assertStringNotContainsString( 'en: ', $body );
		$this->assertStringNotContainsString( 'fi: ', $body );
	}

	public function test_event_list_comes_first_and_holds_the_categories(): void {
		$body = $this->plain()['body'];

		$list = strpos( $body, "\n1. " );
		$this->assertNotFalse( $list );
		$this->assertLessThan( strpos( $body, 'Tapaa kilta.' ), $list );
		$this->assertSame( 1, substr_count( $body, 'Guild events' ) );
		$this->assertStringContainsString( "\n" . str_repeat( '-', 15 ) . "\n", $body );
	}

	public function test_header_and_footer(): void {
		$this->assertStringContainsString( 'Brand (https://brand.test)', $this->plain()['body'] );
		$this->assertStringContainsString( '<a href="https://brand.test">Brand</a>', $this->html()['body'] );
		$this->assertStringContainsString( "Footer line one\nFooter line two", $this->plain()['body'] );
	}

	public function test_header_per_issue_override(): void {
		update_post_meta( $this->issue_id, '_nlwp_email_header_override', '1' );
		update_post_meta( $this->issue_id, '_nlwp_email_header', '<b>Special</b>' );
		$body = $this->plain()['body'];
		$this->assertStringContainsString( 'Special', $body );
		$this->assertStringNotContainsString( 'brand.test', $body );

		update_post_meta( $this->issue_id, '_nlwp_email_header', '' );
		$this->assertStringNotContainsString( 'brand.test', $this->plain()['body'], 'An empty override removes the header.' );
	}

	public function test_html_body_is_minimal(): void {
		$message = $this->html();
		$body    = $message['body'];

		$this->assertSame( 'html', $message['format'] );
		$this->assertStringContainsString( '<h1>', $body );
		$this->assertStringContainsString( '<hr>', $body );
		$this->assertStringContainsString( '<p><b>1. ', $body );
		foreach ( array( '<h3>', '<table', '<img', '<script' ) as $tag ) {
			$this->assertStringNotContainsString( $tag, $body );
		}
	}

	public function test_export_matches_message(): void {
		$this->assertSame( $this->plain()['body'], Email_Renderer::export( $this->issue_id, 'plain', $this->settings ) );
	}
}
