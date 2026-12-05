<?php
/**
 * Automatic and manual event selection for issues, and resyncing.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Admin_Events;
use NLWP\Issue_Selection;

class IssueSelectionTest extends TestCase {

	private function selected(): array {
		return Issue_Selection::sort_event_ids( get_post_meta( $this->issue_id, '_nlwp_event_ids', true ) );
	}

	public function test_auto_selection_takes_events_in_the_period_ordered_by_category(): void {
		$this->assertSame( array( $this->e1, $this->e2 ), $this->selected() );
		$this->assertNotContains( $this->e3, $this->selected() );
	}

	public function test_auto_selection_saves_sync_timestamp(): void {
		$this->assertNotSame( '', (string) get_post_meta( $this->issue_id, '_nlwp_events_synced_at', true ) );
	}

	public function test_manual_selection_is_saved_and_rendered(): void {
		$this->save_issue_selection( $this->issue_id, '2026-11-01', '2026-11-30', 'manual', array( $this->e2 ) );

		$this->assertSame( array( $this->e2 ), $this->selected() );

		$html = $this->render();
		$this->assertStringNotContainsString( 'Autumn meeting', $html );
		$this->assertStringContainsString( 'Live concert', $html );
	}

	public function test_saving_an_event_into_the_period_resyncs_auto_issues(): void {
		$_POST = array(
			Admin_Events::NONCE  => wp_create_nonce( Admin_Events::NONCE ),
			'nlwp_start_date'    => '2026-11-20',
			'nlwp_end_date'      => '',
			'nlwp_show_date'     => '1',
			'nlwp_attachment_id' => '0',
		);
		wp_update_post( array( 'ID' => $this->e3 ) );
		$_POST = array();

		$this->assertContains( $this->e3, $this->selected() );
	}

	public function test_trash_untrash_and_republish_resync(): void {
		wp_trash_post( $this->e1 );
		$this->assertNotContains( $this->e1, $this->selected(), 'Trashed events leave the issue.' );

		wp_untrash_post( $this->e1 );
		$this->assertNotContains( $this->e1, $this->selected(), 'Untrashed events come back as drafts.' );

		wp_update_post( array( 'ID' => $this->e1, 'post_status' => 'publish' ) );
		$this->assertContains( $this->e1, $this->selected() );
	}

	public function test_deleting_an_event_removes_it(): void {
		wp_delete_post( $this->e1, true );

		$this->assertNotContains( $this->e1, $this->selected() );
	}
}
