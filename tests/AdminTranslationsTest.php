<?php
/**
 * Content editor: merge on save, derived admin label, body normalization.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Admin_Translations;
use NLWP\Translations;

class AdminTranslationsTest extends TestCase {

	private function post_translations( int $post_id, array $translations ): void {
		$_POST = array(
			Admin_Translations::NONCE => wp_create_nonce( Admin_Translations::NONCE ),
			'nlwp_translations'       => $translations,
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
}
