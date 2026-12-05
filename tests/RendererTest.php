<?php
/**
 * Website output: shortcode, block, stacked and site modes.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Post_Types;

class RendererTest extends TestCase {

	public function test_stacked_mode_shows_every_language(): void {
		$html = $this->render( 'display_mode="stacked"' );

		$this->assertStringContainsString( 'nlwp-mode-stacked', $html );
		foreach ( array( 'November issue', 'Marraskuun numero', 'Welcome to November.', 'Tervetuloa marraskuuhun.', 'Guild events', 'Kilta', 'Autumn meeting', 'Syyskokous', 'Tapaa kilta.' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	public function test_stacked_mode_has_no_language_labels(): void {
		$this->assertStringNotContainsString( 'nlwp-lang-label', $this->render( 'display_mode="stacked"' ) );
	}

	public function test_stacked_mode_layout_details(): void {
		$html = $this->render( 'display_mode="stacked"' );

		$this->assertStringContainsString( 'nlwp-lang-separator', $html );
		$this->assertStringContainsString( '1.11.2026', $html );
		$this->assertStringContainsString( '3.11.2026', $html );
		$this->assertStringContainsString( 'File / Tiedosto:', $html );
		$this->assertStringContainsString( 'Programme', $html );
		$this->assertStringContainsString( 'Date', $html );
		$this->assertStringContainsString( '13.11.2026', $html );
		$this->assertStringContainsString( '<details class="nlwp-event', $html );
		$this->assertStringContainsString( '>2.</span>', $html, 'Continuous numbering.' );
		$this->assertStringContainsString( '<a href="https://example.test"', $html, 'URLs are autolinked.' );
	}

	public function test_site_mode_shows_requested_language(): void {
		$html = $this->render( 'display_mode="site" language="fi"' );

		$this->assertStringContainsString( 'nlwp-mode-site', $html );
		foreach ( array( 'Marraskuun numero', 'Tervetuloa marraskuuhun.', 'Kilta', 'Syyskokous', '13.11.2026' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
		$this->assertStringNotContainsString( 'November issue', $html );
	}

	public function test_site_mode_falls_back_and_keeps_text_language(): void {
		$html = $this->render( 'display_mode="site" language="fi"' );

		$this->assertStringContainsString( 'Live concert', $html );
		$this->assertStringContainsString( 'lang="en"', $html );
	}

	public function test_hide_untranslated_events(): void {
		$this->update_settings( array( 'hide_untranslated_events' => true ) );
		$html = $this->render( 'display_mode="site" language="fi"' );

		$this->assertStringNotContainsString( 'Live concert', $html );
		$this->assertStringContainsString( 'Syyskokous', $html );
	}

	public function test_hide_untranslated_applies_to_the_first_language_too(): void {
		$this->make_issue_event_fi_only();
		$this->update_settings( array( 'hide_untranslated_events' => true ) );

		$html = $this->render( 'display_mode="site" language="en"' );

		$this->assertStringNotContainsString( 'Vain suomeksi', $html );
		$this->assertStringContainsString( 'Autumn meeting', $html );
	}

	private function make_issue_event_fi_only(): void {
		$id = $this->make_event( '', '', '2026-11-05', '', $this->guild_id );
		update_post_meta( $id, '_nlwp_translations', wp_slash( array( 'fi' => array( 'title' => 'Vain suomeksi' ) ) ) );
		$this->save_issue_selection( $this->issue_id, '2026-11-01', '2026-11-30' );
	}

	public function test_block_renders_with_alignment(): void {
		$block = do_blocks( '<!-- wp:newsletter-wp-plugin/newsletter {"issueId":' . $this->issue_id . ',"displayMode":"stacked"} /-->' );
		$this->assertStringContainsString( 'class="nlwp ', $block );
		$this->assertStringContainsString( 'Marraskuun numero', $block );

		$aligned = do_blocks( '<!-- wp:newsletter-wp-plugin/newsletter {"issueId":' . $this->issue_id . ',"align":"wide"} /-->' );
		$this->assertStringContainsString( 'alignwide', $aligned );
		$this->assertStringContainsString( 'wp-block-newsletter-wp-plugin-newsletter', $aligned );
	}

	public function test_shortcode_can_hide_title_and_intro(): void {
		$html = $this->render( 'show_title="0" show_intro="0"' );

		$this->assertStringNotContainsString( 'November issue', $html );
		$this->assertStringNotContainsString( 'Welcome to November.', $html );
	}

	public function test_empty_issue_shows_empty_text(): void {
		$this->issue_id = $this->make_issue( array( 'en' => array( 'title' => 'Empty issue' ) ), '2027-01-01', '2027-01-31' );

		$this->assertStringContainsString( '<p>No events.</p>', $this->render( 'display_mode="site"' ) );
	}

	public function test_uncategorized_events_use_the_other_label(): void {
		$this->make_event( 'Uncategorised event', '<p>No category.</p>', '2027-01-10', '', 0 );
		$this->issue_id = $this->make_issue( array( 'en' => array( 'title' => 'January' ) ), '2027-01-01', '2027-01-31' );

		$html = $this->render( 'display_mode="site"' );
		$this->assertStringContainsString( 'Other', $html );
		$this->assertStringContainsString( 'Uncategorised event', $html );
	}

	public function test_fixed_title_is_translated(): void {
		$this->update_settings( array( 'title_source' => 'fixed' ) );

		$this->assertStringContainsString( 'Bulletin', $this->render( 'display_mode="site" language="en"' ) );
		$this->assertStringContainsString( 'Tiedote', $this->render( 'display_mode="site" language="fi"' ) );
	}

	public function test_draft_issue_is_hidden_from_visitors(): void {
		wp_update_post( array( 'ID' => $this->issue_id, 'post_status' => 'draft' ) );
		wp_set_current_user( 0 );

		$this->assertSame( '', $this->render() );
	}

	public function test_content_types_are_not_exposed_over_rest(): void {
		$server = rest_get_server();
		foreach ( array( '/wp/v2/' . Post_Types::ISSUE, '/wp/v2/' . Post_Types::EVENT, '/wp/v2/nlwp_category' ) as $route ) {
			$status = $server->dispatch( new \WP_REST_Request( 'GET', $route ) )->get_status();
			$this->assertContains( $status, array( 401, 403, 404 ), $route );
		}
	}
}
