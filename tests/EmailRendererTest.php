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
		$this->assertStringContainsString( 'href="https://brand.test"', $this->settings['email']['header']['text'] );
		$this->assertSame( '#123456', $this->settings['email']['header']['background'] );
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
		$plain = $this->plain()['body'];
		$html  = $this->html()['body'];

		$this->assertStringNotContainsString( 'brand.test', $plain, 'The header is for HTML emails only.' );
		$this->assertStringContainsString( '<a href="https://brand.test">Brand</a>', $html );
		$this->assertStringContainsString( 'bgcolor="#123456"', $html );
		$this->assertStringContainsString( 'background-color:#123456', $html );
		$this->assertLessThan( strpos( $html, '<hr>' ), strpos( $html, 'brand.test' ), 'The header comes first.' );
		$this->assertStringContainsString( "Footer line one\nFooter line two", $plain );
		$this->assertStringContainsString( 'Footer line one', $html );
	}

	public function test_header_text_colour_reaches_links(): void {
		$this->settings = $this->update_settings( array( 'email' => array( 'header' => array( 'text_color' => '#ffffff' ) ) ) );
		$html           = $this->html()['body'];

		$this->assertStringContainsString( '<a style="color:#ffffff" href="https://brand.test">Brand</a>', $html );
		$this->assertStringContainsString( 'color:#ffffff', $html );
	}

	public function test_header_without_background_has_no_band(): void {
		$this->settings = $this->update_settings( array( 'email' => array( 'header' => array( 'background' => '' ) ) ) );
		$html           = $this->html()['body'];

		$this->assertStringContainsString( 'brand.test', $html );
		$this->assertStringNotContainsString( 'bgcolor', $html );
	}

	public function test_header_image_is_embedded(): void {
		$image_id = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $image_id, '_wp_attachment_image_alt', 'Logo' );
		$this->settings = $this->update_settings( array( 'email' => array( 'header' => array( 'image_id' => $image_id ) ) ) );

		$message = $this->html();
		$src     = wp_get_attachment_image_src( $image_id, 'large' );

		$this->assertStringContainsString( '<img src="' . esc_url( $src[0] ) . '" alt="Logo"', $message['body'] );
		$this->assertArrayHasKey( $src[0], $message['images'] );
		$this->assertFileExists( $message['images'][ $src[0] ] );
		$this->assertSame( array(), $this->plain()['images'] );
	}

	private function header_with_image( array $header ): string {
		$image_id = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->settings = $this->update_settings( array( 'email' => array( 'header' => array_merge( array( 'image_id' => $image_id ), $header ) ) ) );
		return $this->html()['body'];
	}

	public function test_header_image_width(): void {
		$html = $this->header_with_image( array( 'image_width' => 180 ) );
		$this->assertStringContainsString( 'width="180" style="display:block;margin:0 auto;width:180px;', $html );

		$html = $this->header_with_image( array( 'image_width' => 0 ) );
		$this->assertStringContainsString( 'width="600"', $html, 'Original size is capped for email.' );
	}

	public function test_header_width_presets_and_custom(): void {
		$this->assertSame( 200, Email_Renderer::sanitize_header( array( 'image_width_preset' => 'medium', 'image_width' => '75' ) )['image_width'] );
		$this->assertSame( 75, Email_Renderer::sanitize_header( array( 'image_width_preset' => 'custom', 'image_width' => '75' ) )['image_width'] );
		$this->assertSame( 0, Email_Renderer::sanitize_header( array( 'image_width_preset' => 'auto', 'image_width' => '75' ) )['image_width'] );
		$this->assertSame( Email_Renderer::MAX_IMAGE_WIDTH, Email_Renderer::sanitize_header( array( 'image_width' => 5000 ) )['image_width'] );
		$this->assertSame( 0, Email_Renderer::sanitize_header( array( 'image_width_preset' => 'custom', 'image_width' => '' ) )['image_width'] );

		$this->assertSame( 'auto', Email_Renderer::header_width_preset( 0 ) );
		$this->assertSame( 'medium', Email_Renderer::header_width_preset( 200 ) );
		$this->assertSame( 'custom', Email_Renderer::header_width_preset( 75 ) );
	}

	public function test_header_image_position_and_text_placement(): void {
		$html = $this->header_with_image( array( 'image_width' => 100, 'image_align' => 'right' ) );
		$this->assertStringContainsString( '<td align="right"', $html );
		$this->assertStringContainsString( 'margin:0 0 0 auto', $html );
		$this->assertLessThan( strpos( $html, 'brand.test' ), strpos( $html, '<img' ), 'Stacked: the image comes first.' );

		// Beside: two inline blocks that wrap when narrow, a table for Outlook.
		$html = $this->header_with_image( array( 'image_width' => 100, 'image_align' => 'left', 'layout' => 'side' ) );
		$this->assertStringContainsString( '<td align="left"', $html );
		$this->assertStringContainsString( 'display:inline-block;vertical-align:middle;max-width:100%;box-sizing:border-box;padding-right:16px', $html );
		$this->assertStringContainsString( 'max-width:452px;text-align:left', $html, '600 minus band padding, image and gap.' );
		$this->assertStringContainsString( '<!--[if mso]><table role="presentation" align="left"', $html );
		$this->assertLessThan( strpos( $html, 'brand.test' ), strpos( $html, '<img' ), 'Beside, left: the image comes first.' );

		$html = $this->header_with_image( array( 'image_width' => 100, 'image_align' => 'center', 'layout' => 'side' ) );
		$this->assertStringContainsString( '<td align="center"', $html );
		$this->assertStringContainsString( 'text-align:center', $html, 'Centre aligns the pair and the text.' );
		$this->assertStringContainsString( '<!--[if mso]><table role="presentation" align="center"', $html );

		$html = $this->header_with_image( array( 'image_width' => 100, 'image_align' => 'right', 'layout' => 'side' ) );
		$this->assertStringContainsString( 'box-sizing:border-box;padding-left:16px', $html );
		$this->assertStringContainsString( 'text-align:right', $html );
		$this->assertGreaterThan( strpos( $html, 'brand.test' ), strpos( $html, '<img' ), 'Beside, right: the text comes first.' );

		$header = Email_Renderer::sanitize_header( array( 'image_align' => 'middle', 'layout' => 'grid' ) );
		$this->assertSame( 'center', $header['image_align'] );
		$this->assertSame( 'stacked', $header['layout'] );
	}

	public function test_header_text_keeps_editor_font_sizes(): void {
		$this->settings = $this->update_settings( array( 'email' => array( 'header' => array( 'text' => '<span style="font-size: 24px;">Big</span>' ) ) ) );
		$this->assertStringContainsString( '<span style="font-size: 24px">Big</span>', $this->html()['body'] );
	}

	public function test_header_beside_without_text_is_just_the_image(): void {
		$html = $this->header_with_image( array( 'image_width' => 100, 'layout' => 'side', 'text' => '' ) );
		$this->assertStringContainsString( '<img', $html );
		$this->assertStringNotContainsString( 'valign="middle"', $html );
	}

	public function test_legacy_string_header_still_renders(): void {
		$settings                    = $this->settings;
		$settings['email']['header'] = '<b>Old header</b>';
		$this->settings              = $this->store_settings( $settings );

		$this->assertSame( '<b>Old header</b>', $this->settings['email']['header']['text'] );
		$this->assertStringContainsString( '<b>Old header</b>', $this->html()['body'] );

		update_post_meta( $this->issue_id, '_nlwp_email_header_override', '1' );
		update_post_meta( $this->issue_id, '_nlwp_email_header', '<i>Old override</i>' );
		$this->assertStringContainsString( '<i>Old override</i>', $this->html()['body'] );
	}

	public function test_header_per_issue_override(): void {
		update_post_meta( $this->issue_id, '_nlwp_email_header_override', '1' );
		update_post_meta( $this->issue_id, '_nlwp_email_header', array( 'text' => '<b>Special</b>', 'background' => '#abcdef' ) );
		$body = $this->html()['body'];
		$this->assertStringContainsString( '<b>Special</b>', $body );
		$this->assertStringContainsString( 'bgcolor="#abcdef"', $body );
		$this->assertStringNotContainsString( 'brand.test', $body );

		update_post_meta( $this->issue_id, '_nlwp_email_header', array( 'text' => '', 'background' => '#abcdef' ) );
		$body = $this->html()['body'];
		$this->assertStringNotContainsString( 'brand.test', $body, 'An empty override removes the header.' );
		$this->assertStringNotContainsString( 'bgcolor', $body, 'A colour alone is no header.' );
	}

	public function test_html_body_is_minimal(): void {
		// The branding header is a table band on purpose; the rest is minimal.
		$this->settings = $this->update_settings( array( 'email' => array( 'header' => array( 'text' => '' ) ) ) );
		$message        = $this->html();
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
