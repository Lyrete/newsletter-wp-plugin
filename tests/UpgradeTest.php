<?php
/**
 * Version 2 migration: legacy post fields into translations.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Post_Types;
use NLWP\Settings;
use NLWP\Translations;
use NLWP\Upgrade;

class UpgradeTest extends TestCase {

	private int $legacy = 0;

	public function set_up(): void {
		parent::set_up();

		global $wpdb;
		// A legacy event: default-language text in the post fields, fi in meta.
		$this->legacy = (int) self::factory()->post->create( array( 'post_type' => Post_Types::EVENT, 'post_status' => 'draft' ) );
		update_post_meta( $this->legacy, '_nlwp_translations', wp_slash( array( 'fi' => array( 'title' => 'Vanha otsikko' ) ) ) );
		$wpdb->update( $wpdb->posts, array( 'post_title' => 'Legacy title', 'post_content' => "<p>Legacy body.</p>\r\n" ), array( 'ID' => $this->legacy ) );
		clean_post_cache( $this->legacy );
	}

	public function test_migration_fills_the_source_language(): void {
		Upgrade::migrate( 'en' );
		$translations = Translations::get_post_translations( $this->legacy );

		$this->assertSame( 'Legacy title', $translations['en']['title'] );
		$this->assertSame( '<p>Legacy body.</p>', $translations['en']['description'] );
		$this->assertSame( 'Vanha otsikko', $translations['fi']['title'] );
	}

	public function test_migration_clears_post_content_and_derives_title(): void {
		Upgrade::migrate( 'en' );

		$this->assertSame( '', get_post_field( 'post_content', $this->legacy ) );
		$this->assertSame( 'Legacy title', get_post_field( 'post_title', $this->legacy ) );
		$this->assertSame( Upgrade::DB_VERSION, (int) get_option( Upgrade::OPTION ) );
	}

	public function test_migration_does_not_overwrite_existing_text(): void {
		Upgrade::migrate( 'fi' );

		$this->assertSame( 'Vanha otsikko', Translations::get_post_translations( $this->legacy )['fi']['title'] );
	}

	public function test_migration_moves_old_default_language_first(): void {
		$this->store_settings( array_merge( $this->settings, array( 'default_language' => 'fi' ) ) );

		Upgrade::migrate( 'fi' );
		$saved = get_option( Settings::OPTION );

		$this->assertArrayNotHasKey( 'default_language', $saved );
		$this->assertSame( 'fi', $saved['languages'][0]['code'] );
	}
}
