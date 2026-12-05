<?php
/**
 * Shared fixtures for the plugin test suite.
 *
 * Every test starts from the same small newsletter: English and Finnish,
 * two categories, three events (one outside the issue period) and a November
 * issue. WP_UnitTestCase rolls the database back after each test.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Admin_Events;
use NLWP\Admin_Issues;
use NLWP\Admin_Translations;
use NLWP\Post_Types;
use NLWP\Settings;
use NLWP\Taxonomy;

abstract class TestCase extends \WP_UnitTestCase {

	/** @var array Settings stored for the fixture. */
	protected array $settings = array();

	protected int $guild_id = 0;
	protected int $music_id = 0;
	protected int $attachment_id = 0;

	/** Autumn meeting: guild, en + fi, with attachment, 1.–3.11. */
	protected int $e1 = 0;

	/** Live concert: music, en only, 10.11. */
	protected int $e2 = 0;

	/** Winter trip: music, en + fi, 15.12. (outside the issue period). */
	protected int $e3 = 0;

	protected int $issue_id = 0;

	/** @var array Mail captured through pre_wp_mail. */
	protected array $mail = array();

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->settings = $this->store_settings( $this->base_settings() );
		$this->make_categories();
		$this->attachment_id = $this->make_attachment();

		$this->e1 = $this->make_event(
			'Autumn meeting',
			'<p>Meet the guild. Visit https://example.test for details.</p>',
			'2026-11-01',
			'2026-11-03',
			$this->guild_id,
			array( 'fi' => array( 'title' => 'Syyskokous', 'description' => '<p>Tapaa kilta.</p>' ) ),
			$this->attachment_id
		);
		$this->e2 = $this->make_event( 'Live concert', '<p>Music all night.</p>', '2026-11-10', '', $this->music_id );
		$this->e3 = $this->make_event( 'Winter trip', '<p>Too late for this issue.</p>', '2026-12-15', '', $this->music_id, array( 'fi' => array( 'title' => 'Talviretki', 'description' => '<p>Myöhäinen.</p>' ) ) );

		$this->issue_id = $this->make_issue(
			array(
				'en' => array( 'title' => 'November issue', 'intro' => '<p>Welcome to November.</p>' ),
				'fi' => array( 'title' => 'Marraskuun numero', 'intro' => '<p>Tervetuloa marraskuuhun.</p>' ),
			),
			'2026-11-01',
			'2026-11-30'
		);
	}

	public function tear_down(): void {
		$_POST    = array();
		$_GET     = array();
		$_REQUEST = array();
		remove_all_filters( 'pre_wp_mail' );
		parent::tear_down();
	}

	/**
	 * Fixture settings: en + fi, stacked mode, translated interface strings.
	 */
	protected function base_settings(): array {
		$settings              = Settings::defaults();
		$settings['languages'] = array(
			array( 'code' => 'en', 'label' => 'English', 'short' => 'EN', 'locale' => 'en_US', 'dir' => 'ltr', 'enabled' => true, 'date_format' => '' ),
			array( 'code' => 'fi', 'label' => 'Suomi', 'short' => 'FI', 'locale' => 'fi_FI', 'dir' => 'ltr', 'enabled' => true, 'date_format' => 'j.n.Y' ),
		);
		$settings['display_mode'] = 'stacked';
		$settings['stacked']      = array(
			'title_layout'          => 'inline',
			'separator'             => ' / ',
			'description_separator' => 'line',
		);

		$flags = array(
			'hide_untranslated_events' => false,
			'show_intro'               => true,
			'show_issue_date'          => true,
			'show_numbers'             => true,
			'accordion'                => true,
			'show_categories'          => true,
			'show_dates'               => true,
			'show_end_dates'           => true,
			'show_attachments'         => true,
		);
		$settings = array_merge(
			$settings,
			$flags,
			array(
				'title_source'     => 'issue',
				'date_format'      => 'j.n.Y',
				'numbering'        => 'continuous',
				'attachment_style' => 'button',
			)
		);

		$settings['strings']['fixed_title']         = array( 'en' => 'Bulletin', 'fi' => 'Tiedote' );
		$settings['strings']['issue_date_label']    = array( 'en' => 'Date', 'fi' => 'Päivä' );
		$settings['strings']['attachment_label']    = array( 'en' => 'File', 'fi' => 'Tiedosto' );
		$settings['strings']['uncategorized_label'] = array( 'en' => 'Other', 'fi' => 'Muut' );
		$settings['strings']['empty_text']          = array( 'en' => '<p>No events.</p>', 'fi' => '<p>Ei tapahtumia.</p>' );

		return $settings;
	}

	/**
	 * Store settings directly (the option sanitizer expects form input) and
	 * return them as the plugin reads them.
	 */
	protected function store_settings( array $settings ): array {
		remove_all_filters( 'sanitize_option_' . Settings::OPTION );
		update_option( Settings::OPTION, $settings );
		return Settings::get_settings();
	}

	/**
	 * Change some settings on top of the fixture settings.
	 */
	protected function update_settings( array $changes ): array {
		return $this->store_settings( array_replace_recursive( $this->settings, $changes ) );
	}

	protected function make_categories(): void {
		Taxonomy::create_default_terms();

		$guild = get_term_by( 'slug', 'guild-events', Taxonomy::TAXONOMY );
		$music = wp_insert_term( 'Music', Taxonomy::TAXONOMY, array( 'slug' => 'music' ) );

		$this->guild_id = (int) $guild->term_id;
		$this->music_id = (int) $music['term_id'];

		update_term_meta( $this->guild_id, '_nlwp_label_translations', wp_slash( array( 'en' => 'Guild events', 'fi' => 'Kilta' ) ) );
		update_term_meta( $this->music_id, '_nlwp_label_translations', wp_slash( array( 'en' => 'Music', 'fi' => 'Musiikki' ) ) );
		update_term_meta( $this->guild_id, '_nlwp_order', 1 );
		update_term_meta( $this->music_id, '_nlwp_order', 2 );
	}

	protected function make_attachment(): int {
		return (int) self::factory()->attachment->create(
			array(
				'post_title'     => 'Programme',
				'post_mime_type' => 'text/plain',
				'file'           => 'nlwp-test-file.txt',
			)
		);
	}

	/**
	 * Create an event through the real editor save handlers.
	 *
	 * @param array $translations Extra languages, merged over the en text.
	 */
	protected function make_event( string $title, string $content, string $start, string $end, int $term_id, array $translations = array(), int $attachment = 0, string $status = 'publish' ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => Post_Types::EVENT,
				'post_status'  => $status,
				'post_title'   => $title,
				'post_content' => '',
			)
		);
		if ( $term_id ) {
			wp_set_object_terms( $id, array( $term_id ), Taxonomy::TAXONOMY );
		}

		$_POST = array(
			Admin_Events::NONCE  => wp_create_nonce( Admin_Events::NONCE ),
			'nlwp_start_date'    => $start,
			'nlwp_end_date'      => $end,
			'nlwp_show_date'     => '1',
			'nlwp_attachment_id' => (string) $attachment,
		);
		Admin_Events::save( $id, get_post( $id ) );

		$_POST = array(
			Admin_Translations::NONCE => wp_create_nonce( Admin_Translations::NONCE ),
			'nlwp_translations'       => array_merge( array( 'en' => array( 'title' => $title, 'description' => $content ) ), $translations ),
		);
		Admin_Translations::save( $id, get_post( $id ) );
		$_POST = array();

		return $id;
	}

	/**
	 * Create an issue through the real editor save handlers.
	 */
	protected function make_issue( array $translations, string $period_start, string $period_end, string $mode = 'auto', array $event_ids = array() ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => Post_Types::ISSUE,
				'post_status'  => 'publish',
				'post_title'   => (string) ( reset( $translations )['title'] ?? 'Issue' ),
				'post_content' => '',
			)
		);

		$_POST = array(
			Admin_Translations::NONCE => wp_create_nonce( Admin_Translations::NONCE ),
			'nlwp_translations'       => $translations,
		);
		Admin_Translations::save( $id, get_post( $id ) );

		$this->save_issue_selection( $id, $period_start, $period_end, $mode, $event_ids );

		return $id;
	}

	protected function save_issue_selection( int $issue_id, string $period_start, string $period_end, string $mode = 'auto', array $event_ids = array() ): void {
		$_POST = array(
			Admin_Issues::NONCE   => wp_create_nonce( Admin_Issues::NONCE ),
			'nlwp_issue_date'     => '2026-11-13',
			'nlwp_period_start'   => $period_start,
			'nlwp_period_end'     => $period_end,
			'nlwp_selection_mode' => $mode,
			'nlwp_event_ids'      => array_map( 'strval', $event_ids ),
		);
		Admin_Issues::save( $issue_id, get_post( $issue_id ) );
		$_POST = array();
	}

	protected function render( string $attributes = '' ): string {
		return do_shortcode( '[nlwp_newsletter issue_id="' . $this->issue_id . '" ' . $attributes . ']' );
	}

	/**
	 * Capture outgoing mail instead of sending it.
	 */
	protected function capture_mail(): void {
		$this->mail = array();
		add_filter(
			'pre_wp_mail',
			function ( $result, $atts ) {
				$this->mail[] = $atts;
				return true;
			},
			10,
			2
		);
	}

	/**
	 * Headers of a captured mail as one string.
	 */
	protected function mail_headers( array $mail ): string {
		$headers = $mail['headers'] ?? '';
		return is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;
	}

	/**
	 * Run an admin-post style handler and return the URL it redirects to.
	 */
	protected function capture_redirect( callable $handler ): string {
		$location = '';
		$filter   = static function ( $url ) use ( &$location ) {
			$location = $url;
			throw new RedirectException( 'redirect' );
		};
		add_filter( 'wp_redirect', $filter, 1 );

		try {
			$handler();
		} catch ( RedirectException $e ) {
			// Expected: handlers exit after redirecting.
		} finally {
			remove_filter( 'wp_redirect', $filter, 1 );
		}

		return $location;
	}
}

/**
 * Thrown from the wp_redirect filter to stop a handler before exit.
 */
class RedirectException extends \RuntimeException {}
