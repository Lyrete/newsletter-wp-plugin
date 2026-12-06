<?php
/**
 * TEMPORARY: legacy event import on Settings → Advanced. Delete together
 * with includes/class-legacy-import.php.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Legacy_Import;
use NLWP\Post_Types;
use NLWP\Settings_Page;
use NLWP\Taxonomy;

class LegacyImportTest extends TestCase {

	/** @var string[] Temp files to delete. */
	private array $files = array();

	public function set_up(): void {
		parent::set_up();
		Taxonomy::create_default_terms();
		Legacy_Import::reset();
	}

	public function tear_down(): void {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
		$_FILES = array();
		Legacy_Import::reset();
		parent::tear_down();
	}

	private function row( array $extra = array() ): array {
		return array_merge(
			array(
				'id'          => 9030592,
				'name'        => 'Pikkujoulusitsit // Christmas-sitz',
				'start_date'  => '2026-11-28',
				'end_date'    => null,
				'show_date'   => 1,
				'category'    => 'kilta',
				'description' => "Tervetuloa sitseille!\r\nLiput https://example.test/liput // Welcome to the sitz!\r\nTickets https://example.test/tickets",
				'attachment'  => null,
			),
			$extra
		);
	}

	private function jsonl( array ...$rows ): string {
		return implode( "\n", array_map( 'wp_json_encode', $rows ) ) . "\n";
	}

	private function upload( string $contents, string $langs = 'fi,en' ): string {
		$file          = wp_tempnam( 'legacy.jsonl' );
		$this->files[] = $file;
		file_put_contents( $file, $contents );

		$_FILES   = array(
			'nlwp_legacy_file' => array(
				'name'     => 'legacy-events.jsonl',
				'type'     => 'application/json',
				'tmp_name' => $file,
				'error'    => UPLOAD_ERR_OK,
				'size'     => strlen( $contents ),
			),
		);
		$_POST    = array(
			'nlwp_legacy_langs' => $langs,
			'_wpnonce'          => wp_create_nonce( 'nlwp_legacy_preview' ),
		);
		$_REQUEST = $_POST;

		return $this->capture_redirect( array( Legacy_Import::class, 'preview' ) );
	}

	private function confirm( array $ids, array $extra = array() ): string {
		$_POST    = array_merge(
			array(
				'nlwp_legacy_ids' => array_map( 'strval', $ids ),
				'_wpnonce'        => wp_create_nonce( 'nlwp_legacy_import' ),
			),
			$extra
		);
		$_REQUEST = $_POST;

		return $this->capture_redirect( array( Legacy_Import::class, 'import' ) );
	}

	private function panel(): string {
		ob_start();
		Legacy_Import::render_panel();
		return (string) ob_get_clean();
	}

	private function legacy_event( int $legacy_id ): ?\WP_Post {
		$posts = get_posts(
			array(
				'post_type'   => Post_Types::EVENT,
				'post_status' => 'any',
				'meta_key'    => Legacy_Import::META,
				'meta_value'  => $legacy_id,
			)
		);
		return $posts[0] ?? null;
	}

	public function test_titles_and_descriptions_are_split_by_language(): void {
		$row = Legacy_Import::parse_row( $this->row(), array( 'fi', 'en' ) );

		$this->assertSame( '', $row['error'] );
		$this->assertSame( 'Pikkujoulusitsit', $row['translations']['fi']['title'] );
		$this->assertSame( 'Christmas-sitz', $row['translations']['en']['title'] );
		$this->assertSame( "Tervetuloa sitseille!<br>\nLiput https://example.test/liput", $row['translations']['fi']['description'] );
		$this->assertSame( "Welcome to the sitz!<br>\nTickets https://example.test/tickets", $row['translations']['en']['description'] );
		$this->assertSame( 'guild-events', $row['category'] );
		$this->assertSame( '1', $row['show_date'] );
	}

	public function test_language_order_can_be_reversed(): void {
		$row = Legacy_Import::parse_row( $this->row(), array( 'en', 'fi' ) );
		$this->assertSame( 'Pikkujoulusitsit', $row['translations']['en']['title'] );
		$this->assertSame( 'Christmas-sitz', $row['translations']['fi']['title'] );
	}

	public function test_text_without_separator_goes_to_the_first_language(): void {
		$row = Legacy_Import::parse_row( $this->row( array( 'name' => 'Hauki Cup', 'description' => 'See https://example.test//path' ) ), array( 'fi', 'en' ) );

		$this->assertSame( array( 'fi' ), array_keys( $row['translations'] ) );
		$this->assertSame( 'See https://example.test//path', $row['translations']['fi']['description'] );
	}

	public function test_dates_and_categories_are_normalised(): void {
		$row = Legacy_Import::parse_row( $this->row( array( 'end_date' => '0000-00-00', 'category' => 'unknown', 'show_date' => 0 ) ), array( 'fi', 'en' ) );
		$this->assertSame( '', $row['end'] );
		$this->assertSame( 'other-events', $row['category'] );
		$this->assertSame( '0', $row['show_date'] );

		$row = Legacy_Import::parse_row( $this->row( array( 'end_date' => '2026-11-01' ) ), array( 'fi', 'en' ) );
		$this->assertSame( '2026-11-28', $row['end'], 'An end before the start becomes the start.' );

		foreach ( array( 'atiedotus' => 'announcements', 'muu' => 'other-events', 'ylim' => 'miscellaneous' ) as $old => $new ) {
			$this->assertSame( $new, Legacy_Import::parse_row( $this->row( array( 'category' => $old ) ), array( 'fi', 'en' ) )['category'] );
		}
	}

	public function test_rows_without_title_or_start_are_not_importable(): void {
		$this->assertNotSame( '', Legacy_Import::parse_row( $this->row( array( 'name' => '', 'description' => '' ) ), array( 'fi', 'en' ) )['error'] );
		$this->assertNotSame( '', Legacy_Import::parse_row( $this->row( array( 'start_date' => '0000-00-00' ) ), array( 'fi', 'en' ) )['error'] );
	}

	public function test_multibyte_characters_do_not_break_lines(): void {
		// 🎅 and Å contain the byte 0x85, which /\R/ without /u treats as a line break.
		$rows = Legacy_Import::parse_file( $this->jsonl( $this->row( array( 'name' => '🎅 Joulu // Åland 🎅' ) ), $this->row( array( 'id' => 2 ) ) ), array( 'fi', 'en' ) );

		$this->assertCount( 2, $rows );
		$this->assertSame( 'Åland 🎅', $rows[0]['translations']['en']['title'] );
	}

	public function test_preview_stores_the_rows_and_shows_the_dialog(): void {
		$done = self::factory()->post->create( array( 'post_type' => Post_Types::EVENT ) );
		update_post_meta( $done, Legacy_Import::META, 111 );

		$redirect = $this->upload( $this->jsonl( $this->row(), $this->row( array( 'id' => 111, 'name' => 'Vanha // Old' ) ), $this->row( array( 'id' => 222, 'start_date' => '' ) ) ) );
		$this->assertStringContainsString( 'nlwp_legacy=preview', $redirect );

		$_GET['nlwp_legacy'] = 'preview';
		$html                = $this->panel();
		unset( $_GET['nlwp_legacy'] );

		$this->assertStringContainsString( '<dialog id="nlwp-legacy-dialog"', $html );
		$this->assertStringContainsString( 'Pikkujoulusitsit', $html );
		$this->assertStringContainsString( 'Christmas-sitz', $html );
		$this->assertSame( 3, substr_count( $html, 'name="nlwp_legacy_ids[]"' ) );
		$this->assertMatchesRegularExpression( '/value="9030592" checked/', $html );
		$this->assertMatchesRegularExpression( '/value="111" disabled/', $html );
		$this->assertMatchesRegularExpression( '/value="222" disabled/', $html );
		$this->assertStringContainsString( 'Already imported', $html );
		$this->assertStringContainsString( '3 events in the file: 1 new', $html );
	}

	public function test_no_dialog_without_a_pending_upload(): void {
		$_GET['nlwp_legacy'] = 'preview';
		$html                = $this->panel();
		unset( $_GET['nlwp_legacy'] );

		$this->assertStringContainsString( 'name="nlwp_legacy_file"', $html );
		$this->assertStringNotContainsString( '<dialog', $html );
	}

	public function test_bad_upload_is_rejected(): void {
		$this->assertStringContainsString( 'nlwp_legacy_error=empty', $this->upload( "not json\n" ) );

		$_FILES['nlwp_legacy_file']['error'] = UPLOAD_ERR_NO_FILE;
		$this->assertStringContainsString( 'nlwp_legacy_error=upload', $this->capture_redirect( array( Legacy_Import::class, 'preview' ) ) );
	}

	public function test_import_creates_events_in_the_current_structure(): void {
		$this->upload( $this->jsonl( $this->row(), $this->row( array( 'id' => 333, 'name' => 'Ei valittu // Not selected' ) ) ) );
		$redirect = $this->confirm( array( 9030592, 999 ) );

		$this->assertStringContainsString( 'nlwp_legacy_done=1,0,0', $redirect );
		$this->assertNull( $this->legacy_event( 333 ), 'Unselected rows are not imported.' );
		$this->assertFalse( get_transient( 'nlwp_legacy_import_' . get_current_user_id() ) );

		$event = $this->legacy_event( 9030592 );
		$this->assertInstanceOf( \WP_Post::class, $event );
		$this->assertSame( 'publish', $event->post_status );
		$this->assertSame( '', $event->post_content );

		$translations = get_post_meta( $event->ID, '_nlwp_translations', true );
		$this->assertSame( 'Pikkujoulusitsit', $translations['fi']['title'] );
		$this->assertSame( 'Christmas-sitz', $translations['en']['title'] );
		$this->assertStringContainsString( 'Welcome to the sitz!<br>', $translations['en']['description'] );
		// The fixture's language order is en, fi: the admin label is English.
		$this->assertSame( 'Christmas-sitz', $event->post_title );

		$this->assertSame( '2026-11-28', get_post_meta( $event->ID, '_nlwp_start_date', true ) );
		$this->assertSame( '', get_post_meta( $event->ID, '_nlwp_end_date', true ) );
		$this->assertSame( '1', get_post_meta( $event->ID, '_nlwp_show_date', true ) );
		$this->assertSame( 'medium', get_post_meta( $event->ID, '_nlwp_attachment_size', true ) );
		$this->assertSame( array( 'guild-events' ), wp_get_object_terms( $event->ID, Taxonomy::TAXONOMY, array( 'fields' => 'slugs' ) ) );
	}

	public function test_importing_again_skips_existing_events(): void {
		$this->upload( $this->jsonl( $this->row() ) );
		$this->confirm( array( 9030592 ) );

		$this->upload( $this->jsonl( $this->row() ) );
		$this->assertStringContainsString( 'nlwp_legacy_done=0,1,0', $this->confirm( array( 9030592 ) ) );
		$this->assertCount( 1, get_posts( array( 'post_type' => Post_Types::EVENT, 'meta_key' => Legacy_Import::META, 'meta_value' => 9030592 ) ) );
	}

	public function test_attachment_is_matched_by_file_name(): void {
		$file = basename( (string) get_post_meta( $this->attachment_id, '_wp_attached_file', true ) );
		$this->upload( $this->jsonl( $this->row( array( 'attachment' => '/uploads/old/' . $file ) ) ) );
		$this->confirm( array( 9030592 ) );

		$this->assertSame( $this->attachment_id, (int) get_post_meta( $this->legacy_event( 9030592 )->ID, '_nlwp_attachment_id', true ) );
	}

	public function test_cancel_discards_the_preview(): void {
		$this->upload( $this->jsonl( $this->row() ) );
		$this->assertStringNotContainsString( 'nlwp_legacy_done', $this->confirm( array( 9030592 ), array( 'nlwp_legacy_discard' => '1' ) ) );
		$this->assertNull( $this->legacy_event( 9030592 ) );
		$this->assertFalse( get_transient( 'nlwp_legacy_import_' . get_current_user_id() ) );
	}

	public function test_expired_preview_imports_nothing(): void {
		$this->assertStringContainsString( 'nlwp_legacy_error=expired', $this->confirm( array( 9030592 ) ) );
	}

	public function test_editors_cannot_import(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->expectException( \WPDieException::class );
		Legacy_Import::preview();
	}

	public function test_panel_is_on_the_advanced_tab(): void {
		$_GET['tab'] = 'advanced';
		ob_start();
		Settings_Page::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );

		$this->assertStringContainsString( 'nlwp_legacy_preview', $html );
		// Not nested inside the options.php form.
		$before = substr( $html, 0, (int) strpos( $html, 'nlwp_legacy_preview' ) );
		$this->assertSame( substr_count( $before, '<form' ) - 1, substr_count( $before, '</form>' ) );
	}
}
