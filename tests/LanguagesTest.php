<?php
/**
 * Language settings and fallback order.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Languages;
use NLWP\Settings;

class LanguagesTest extends TestCase {

	public function test_settings_normalize_languages_without_default_language(): void {
		$this->assertCount( 2, $this->settings['languages'] );
		$this->assertArrayNotHasKey( 'default_language', $this->settings );
	}

	public function test_first_language_in_order_is_the_default(): void {
		$this->assertSame( 'en', Languages::default_code() );
		$this->assertSame( array( 'en', 'fi' ), Languages::fallback_order() );
	}

	public function test_reordering_languages_changes_the_default(): void {
		$languages = $this->settings['languages'];
		$this->store_settings( array_merge( $this->settings, array( 'languages' => array_reverse( $languages ) ) ) );

		$this->assertSame( 'fi', Languages::default_code() );
		$this->assertSame( array( 'fi', 'en' ), Languages::fallback_order() );
	}

	public function test_disabled_languages_are_left_out_of_the_order(): void {
		$languages                 = $this->settings['languages'];
		$languages[0]['enabled']   = false;
		$this->store_settings( array_merge( $this->settings, array( 'languages' => $languages ) ) );

		$this->assertSame( array( 'fi' ), Languages::fallback_order() );
		$this->assertSame( 'fi', Languages::default_code() );
	}

	public function test_saving_with_no_enabled_language_enables_the_first(): void {
		$saved = Settings::sanitize(
			array(
				'nlwp_tab'  => 'languages',
				'languages' => array(
					array( 'code' => 'fi', 'label' => 'Suomi' ),
					array( 'code' => 'en', 'label' => 'English' ),
				),
			)
		);

		$this->assertSame( 'fi', $saved['languages'][0]['code'] );
		$this->assertTrue( $saved['languages'][0]['enabled'] );
		$this->assertFalse( $saved['languages'][1]['enabled'] );
	}
}
