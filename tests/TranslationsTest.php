<?php
/**
 * Stored translations, fallback through the language order, category labels.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Translations;

class TranslationsTest extends TestCase {

	public function test_default_categories_exist_and_are_enabled(): void {
		$this->assertGreaterThan( 0, $this->guild_id );
		$this->assertGreaterThan( 0, $this->music_id );
		$this->assertSame( '1', (string) get_term_meta( $this->guild_id, '_nlwp_enabled', true ) );
	}

	public function test_category_label_per_language(): void {
		$this->assertSame( 'Kilta', Translations::get_term_label( $this->guild_id, 'fi' ) );
		$this->assertSame( 'Guild events', Translations::get_term_label( $this->guild_id, 'en' ) );
	}

	public function test_category_label_falls_back_through_order_then_admin_name(): void {
		update_term_meta( $this->guild_id, '_nlwp_label_translations', wp_slash( array( 'en' => 'Guild events' ) ) );
		$this->assertSame( array( 'Guild events', 'en' ), Translations::get_term_label_lang( $this->guild_id, 'fi' ) );

		delete_term_meta( $this->guild_id, '_nlwp_label_translations' );
		$this->assertSame( 'Guild events', Translations::get_term_label( $this->guild_id, 'fi' ), 'Falls back to the term name.' );
		$this->assertSame( '', Translations::get_term_label( $this->guild_id, 'fi', false ) );
	}

	public function test_event_meta_is_saved(): void {
		$this->assertSame( '2026-11-01', get_post_meta( $this->e1, '_nlwp_start_date', true ) );
		$this->assertSame( '2026-11-03', get_post_meta( $this->e1, '_nlwp_end_date', true ) );
		$this->assertSame( $this->attachment_id, (int) get_post_meta( $this->e1, '_nlwp_attachment_id', true ) );
		$this->assertNotFalse( wp_get_attachment_url( $this->attachment_id ) );
	}

	public function test_every_language_is_stored_in_translations(): void {
		$translations = Translations::get_post_translations( $this->e1 );

		$this->assertSame( 'Autumn meeting', $translations['en']['title'] );
		$this->assertSame( 'Syyskokous', $translations['fi']['title'] );
		$this->assertSame( 'Marraskuun numero', Translations::get_post_translations( $this->issue_id )['fi']['title'] );
	}

	public function test_missing_text_falls_back_and_reports_its_language(): void {
		$this->assertSame( array( 'Live concert', 'en' ), Translations::get_post_text_lang( $this->e2, 'title', 'fi' ) );
		$this->assertSame( '', Translations::get_post_text( $this->e2, 'title', 'fi', false ) );
	}

	public function test_has_translation_works_for_every_language(): void {
		$this->assertTrue( Translations::has_translation( $this->e1, 'en' ) );
		$this->assertTrue( Translations::has_translation( $this->e1, 'fi' ) );
		$this->assertFalse( Translations::has_translation( $this->e2, 'fi' ) );
	}

	public function test_sanitizer_drops_unknown_languages_and_empty_fields(): void {
		$clean = Translations::sanitize_event_translations(
			array(
				'en' => array( 'title' => ' Title ', 'description' => '<script>x</script><p>Ok</p>' ),
				'fi' => array( 'title' => '', 'description' => '' ),
				'xx' => array( 'title' => 'Unknown' ),
			)
		);

		$this->assertSame( array( 'en' ), array_keys( $clean ) );
		$this->assertSame( 'Title', $clean['en']['title'] );
		$this->assertStringNotContainsString( '<script', $clean['en']['description'] );
	}

	public function test_admin_title_uses_first_title_in_order(): void {
		$translations = array(
			'fi' => array( 'title' => 'Suomeksi' ),
			'en' => array( 'title' => 'In English' ),
		);
		$this->assertSame( 'In English', Translations::admin_title( $translations ) );

		unset( $translations['en'] );
		$this->assertSame( 'Suomeksi', Translations::admin_title( $translations ) );
	}
}
