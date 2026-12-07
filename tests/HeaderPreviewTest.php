<?php
/**
 * Branding header preview on the Email settings tab.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Settings;
use NLWP\Settings_Page;

class HeaderPreviewTest extends EmailTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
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

	private function preview( array $header, string $nonce = '' ): array {
		$post = array(
			'action'          => 'nlwp_header_preview',
			'_ajax_nonce'     => '' !== $nonce ? $nonce : wp_create_nonce( 'nlwp_header_preview' ),
			Settings::OPTION => array( 'email' => array( 'header' => $header ) ),
		);
		$_POST    = $post;
		$_REQUEST = $post;

		ob_start();
		try {
			Settings_Page::ajax_header_preview();
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		return (array) json_decode( (string) ob_get_clean(), true );
	}

	public function test_preview_renders_the_unsaved_header(): void {
		$before   = get_option( Settings::OPTION );
		$response = $this->preview( array( 'text' => 'Unsaved <b>brand</b>', 'background' => '#00ff00', 'text_color' => '#000000' ) );

		$this->assertTrue( $response['success'] );
		$this->assertStringContainsString( 'Unsaved <b>brand</b>', $response['data']['document'] );
		$this->assertStringContainsString( 'bgcolor="#00ff00"', $response['data']['document'] );
		$this->assertStringContainsString( '<base target="_blank">', $response['data']['document'] );
		$this->assertSame( $before, get_option( Settings::OPTION ), 'Nothing is saved.' );
	}

	public function test_empty_header_says_so(): void {
		$response = $this->preview( array( 'text' => '' ) );
		$this->assertStringContainsString( 'The header is empty.', $response['data']['document'] );
	}

	public function test_bad_nonce_is_rejected(): void {
		$this->assertFalse( $this->preview( array( 'text' => 'x' ), 'nope' )['success'] );
	}

	public function test_non_admins_are_rejected(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $this->preview( array( 'text' => 'x' ) )['success'] );
	}

	public function test_settings_tab_has_the_header_fields_and_preview(): void {
		$_GET['page'] = Settings::PAGE;
		$_GET['tab']  = 'email';
		ob_start();
		Settings_Page::render();
		$html = (string) ob_get_clean();
		unset( $_GET['page'], $_GET['tab'] );

		$this->assertStringContainsString( 'name="' . Settings::OPTION . '[email][header][text]"', $html );
		$this->assertStringContainsString( 'name="' . Settings::OPTION . '[email][header][background]"', $html );
		$this->assertStringContainsString( 'name="' . Settings::OPTION . '[email][header][image_id]"', $html );
		$this->assertStringContainsString( '<details class="nlwp-header-preview"', $html );
		$this->assertStringContainsString( 'name="' . Settings::OPTION . '[email][header][image_width]"', $html );
		$this->assertStringContainsString( 'name="' . Settings::OPTION . '[email][header][image_width_preset]"', $html );
		$this->assertStringContainsString( 'name="' . Settings::OPTION . '[email][header][image_align]"', $html );
		$this->assertStringContainsString( 'name="' . Settings::OPTION . '[email][header][layout]"', $html );
		$this->assertStringContainsString( 'data-label="Background colour"', $html );
	}
}
