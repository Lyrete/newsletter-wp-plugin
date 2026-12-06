<?php
/**
 * Content editor: merge on save, derived admin label, body normalization.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Admin_Translations;
use NLWP\Settings;
use NLWP\Translations;

class AdminTranslationsTest extends TestCase {

	public function tear_down(): void {
		unset( $GLOBALS['_updated_user_settings'] );
		parent::tear_down();
	}

	private function post_translations( int $post_id, array $translations, array $extra = array() ): void {
		$_POST = array_merge(
			array(
				Admin_Translations::NONCE => wp_create_nonce( Admin_Translations::NONCE ),
				'nlwp_translations'       => $translations,
			),
			$extra
		);
		wp_update_post( array( 'ID' => $post_id ) );
		$_POST = array();
	}

	public function test_saving_one_language_keeps_the_others(): void {
		$this->post_translations( $this->issue_id, array( 'fi' => array( 'title' => 'Marraskuun numero', 'intro' => '<p>Uusi.</p>' ) ) );

		$merged = Translations::get_post_translations( $this->issue_id );
		$this->assertSame( 'November issue', $merged['en']['title'] );
		$this->assertSame( '<p>Uusi.</p>', $merged['fi']['intro'] );
	}

	public function test_post_title_is_derived_and_post_content_is_cleared(): void {
		$this->post_translations( $this->issue_id, array( 'en' => array( 'title' => 'Renamed issue', 'intro' => '' ) ) );

		$this->assertSame( 'Renamed issue', get_post_field( 'post_title', $this->issue_id ) );
		$this->assertSame( '', get_post_field( 'post_content', $this->issue_id ) );
	}

	public function test_post_title_follows_language_order(): void {
		$languages = array_reverse( $this->settings['languages'] );
		$this->store_settings( array_merge( $this->settings, array( 'languages' => $languages ) ) );

		$this->post_translations( $this->e1, array() );

		$this->assertSame( 'Syyskokous', get_post_field( 'post_title', $this->e1 ) );
	}

	public function test_programmatic_update_derives_title_from_stored_translations(): void {
		wp_update_post( array( 'ID' => $this->e1, 'post_title' => 'Something else' ) );

		$this->assertSame( 'Autumn meeting', get_post_field( 'post_title', $this->e1 ) );
	}

	public function test_save_without_nonce_changes_nothing(): void {
		$_POST = array( 'nlwp_translations' => array( 'en' => array( 'title' => 'Hacked' ) ) );
		Admin_Translations::save( $this->e1, get_post( $this->e1 ) );

		$this->assertSame( 'Autumn meeting', Translations::get_post_translations( $this->e1 )['en']['title'] );
	}

	public function test_visual_editor_turns_line_breaks_into_paragraphs(): void {
		$this->assertSame( "<p>One</p>\n<p>Two</p>", Admin_Translations::normalize_body( "One<br><br>\r\nTwo", true ) );
	}

	public function test_plain_editor_only_normalizes_line_endings(): void {
		$this->assertSame( "One<br><br>\nTwo", Admin_Translations::normalize_body( "One<br><br>\r\nTwo", false ) );
	}

	private function choose_editor( string $mode ): void {
		update_user_option( get_current_user_id(), 'user-settings', Admin_Translations::USER_SETTING . '=' . $mode, false );
		unset( $GLOBALS['_updated_user_settings'] );
	}

	private function render_box( int $post_id ): string {
		ob_start();
		Admin_Translations::render( get_post( $post_id ) );
		return (string) ob_get_clean();
	}

	public function test_editor_defaults_to_plain(): void {
		$this->assertSame( 'plain', Admin_Translations::editor_mode() );
	}

	public function test_editor_falls_back_to_the_old_site_setting(): void {
		$this->update_settings( array( 'editor_mode' => 'rich' ) );
		$this->assertSame( 'rich', Admin_Translations::editor_mode() );

		$this->choose_editor( 'plain' );
		$this->assertSame( 'plain', Admin_Translations::editor_mode() );
	}

	public function test_users_choice_sets_the_switch(): void {
		$html = $this->render_box( $this->e1 );
		$this->assertMatchesRegularExpression( '/<input type="checkbox" class="nlwp-editor-toggle" name="nlwp_editor_mode" value="rich">/', $html );
		$this->assertStringContainsString( 'class="widefat code nlwp-body-editor"', $html );

		$this->choose_editor( 'rich' );
		$html = $this->render_box( $this->e1 );
		$this->assertStringContainsString( "value=\"rich\" checked='checked'", $html );
		$this->assertStringContainsString( 'class="widefat code nlwp-body-editor"', $html );
	}

	public function test_saving_uses_the_editor_the_form_was_written_in(): void {
		$this->choose_editor( 'rich' );
		$this->post_translations( $this->e2, array( 'en' => array( 'title' => 'Live concert', 'description' => "One\n\nTwo" ) ) );
		$this->assertSame( "One\n\nTwo", Translations::get_post_translations( $this->e2 )['en']['description'] );

		$this->choose_editor( 'plain' );
		$this->post_translations( $this->e2, array( 'en' => array( 'title' => 'Live concert', 'description' => "One\n\nTwo" ) ), array( 'nlwp_editor_mode' => 'rich' ) );
		$this->assertSame( "<p>One</p>\n<p>Two</p>", Translations::get_post_translations( $this->e2 )['en']['description'] );
	}

	public function test_editor_setting_is_gone_from_settings(): void {
		$this->assertArrayNotHasKey( 'editor_mode', Settings::defaults() );
	}
}
