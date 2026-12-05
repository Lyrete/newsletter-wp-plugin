<?php
/**
 * Deleting categories from the settings page, moving their events.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Settings_Page;
use NLWP\Taxonomy;

class CategoryDeleteTest extends TestCase {

	private int $draft = 0;

	public function set_up(): void {
		parent::set_up();
		$this->draft = $this->make_event( 'Draft event', '', '2026-11-12', '', $this->music_id, array(), 0, 'draft' );
	}

	private function delete( int $term_id, int $target ): string {
		$_POST    = array(
			'term_id'  => (string) $term_id,
			'target'   => (string) $target,
			'_wpnonce' => wp_create_nonce( 'nlwp_delete_category' ),
		);
		$_REQUEST = $_POST;

		return $this->capture_redirect( array( Settings_Page::class, 'delete_category' ) );
	}

	private function names( int $post_id ): array {
		return wp_get_object_terms( $post_id, Taxonomy::TAXONOMY, array( 'fields' => 'names' ) );
	}

	public function test_event_count_includes_drafts(): void {
		$ids = Settings_Page::category_event_ids( $this->music_id );
		sort( $ids );

		$expected = array( $this->e2, $this->e3, $this->draft );
		sort( $expected );
		$this->assertSame( $expected, $ids );
	}

	public function test_delete_moves_events_to_target(): void {
		wp_set_object_terms( $this->e2, array( $this->music_id, $this->guild_id ), Taxonomy::TAXONOMY );
		$announcements = get_term_by( 'slug', 'announcements', Taxonomy::TAXONOMY );

		$redirect = $this->delete( $this->music_id, (int) $announcements->term_id );

		$this->assertNull( term_exists( $this->music_id, Taxonomy::TAXONOMY ) );
		$this->assertSame( array( 'Announcements' ), $this->names( $this->draft ) );
		$this->assertEqualsCanonicalizing( array( 'Announcements', 'Guild events' ), $this->names( $this->e2 ), 'Other categories are kept.' );
		$this->assertStringContainsString( 'moved=3', $redirect );
	}

	public function test_delete_without_target_leaves_events_uncategorized(): void {
		$this->delete( $this->music_id, 0 );

		$this->assertSame( array(), $this->names( $this->e2 ) );
		$this->assertSame( array(), $this->names( $this->draft ) );
	}

	public function test_cannot_move_events_into_the_deleted_category(): void {
		$redirect = $this->delete( $this->music_id, $this->music_id );

		$this->assertStringContainsString( 'nlwp_delete_error=1', $redirect );
		$this->assertNotNull( term_exists( $this->music_id, Taxonomy::TAXONOMY ) );
	}

	public function test_delete_requires_a_valid_nonce(): void {
		$_POST    = array( 'term_id' => (string) $this->music_id, 'target' => '0', '_wpnonce' => 'bad' );
		$_REQUEST = $_POST;

		$this->expectException( \WPDieException::class );
		Settings_Page::delete_category();
	}

	public function test_notice_after_delete(): void {
		$_GET = array( 'nlwp_deleted' => 'Music', 'moved' => '2', 'target' => (string) $this->guild_id );

		$method = new \ReflectionMethod( Settings_Page::class, 'category_delete_notice' );
		ob_start();
		$method->invoke( null );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Category “Music” deleted. 2 events moved to “Guild events”.', $html );
	}
}
