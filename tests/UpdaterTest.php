<?php
/**
 * Updates from GitHub releases. GitHub is mocked with pre_http_request.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

use NLWP\Updater;

class UpdaterTest extends TestCase {

	/** @var array|\WP_Error Mocked response for the GitHub API. */
	private $response;

	private int $requests = 0;

	/** @var array|\WP_Error Mocked response for the release's raw readme.txt. */
	private $readme;

	private int $readme_requests = 0;

	public function set_up(): void {
		parent::set_up();
		Updater::clear_cache();
		$this->requests        = 0;
		$this->readme_requests = 0;
		$this->response        = $this->release( 'v9.9.9' );
		$this->readme          = $this->http( "=== Newsletter Publisher ===\nRequires at least: 6.4\nTested up to: 7.1.5\nStable tag: 9.9.9\n" );

		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				if ( 0 === strpos( $url, 'https://raw.githubusercontent.com/' . Updater::REPO . '/' ) ) {
					++$this->readme_requests;
					return $this->readme;
				}
				if ( 0 !== strpos( $url, 'https://api.github.com/repos/' . Updater::REPO . '/releases/latest' ) ) {
					return $pre;
				}
				++$this->requests;
				return $this->response;
			},
			10,
			3
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'pre_http_request' );
		Updater::clear_cache();
		parent::tear_down();
	}

	private function http( string $body, int $code = 200 ): array {
		return array(
			'response' => array( 'code' => $code, 'message' => 200 === $code ? 'OK' : 'Error' ),
			'headers'  => array(),
			'cookies'  => array(),
			'body'     => $body,
		);
	}

	private function release( string $tag, bool $with_zip = true, array $extra = array() ): array {
		$assets = $with_zip
			? array( array( 'name' => Updater::ASSET, 'browser_download_url' => 'https://github.com/' . Updater::REPO . '/releases/download/' . $tag . '/' . Updater::ASSET ) )
			: array( array( 'name' => 'source.tar.gz', 'browser_download_url' => 'https://example.test/source.tar.gz' ) );

		return array(
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'headers'  => array(),
			'cookies'  => array(),
			'body'     => wp_json_encode(
				array_merge(
					array(
						'tag_name'     => $tag,
						'html_url'     => 'https://github.com/' . Updater::REPO . '/releases/tag/' . $tag,
						'body'         => "* Added: Pictures.\n* Fixed: Something.",
						'published_at' => '2026-12-06T10:00:00Z',
						'draft'        => false,
						'prerelease'   => false,
						'assets'       => $assets,
					),
					$extra
				)
			),
		);
	}

	private function check( string $installed = '0.3.1' ) {
		return Updater::check( false, array( 'Version' => $installed, 'RequiresWP' => '6.4', 'RequiresPHP' => '8.5' ), plugin_basename( NLWP_FILE ) );
	}

	public function test_plugin_header_points_at_the_repository(): void {
		$data = get_file_data( NLWP_FILE, array( 'uri' => 'Update URI' ) );
		$this->assertSame( Updater::repo_url(), $data['uri'] );
		$this->assertSame( 10, has_filter( 'update_plugins_github.com', array( Updater::class, 'check' ) ) );
	}

	public function test_latest_release_is_offered(): void {
		$update = $this->check();

		$this->assertSame( '9.9.9', $update['version'] );
		$this->assertSame( 'https://github.com/' . Updater::REPO . '/releases/download/v9.9.9/' . Updater::ASSET, $update['package'] );
		$this->assertSame( Updater::repo_url(), $update['id'] );
		$this->assertSame( '8.5', $update['requires_php'] );
	}

	public function test_same_version_is_still_answered_so_auto_updates_can_be_enabled(): void {
		$this->response = $this->release( 'v0.3.1' );
		$this->assertSame( '0.3.1', $this->check( '0.3.1' )['version'] );
	}

	public function test_other_plugins_are_left_alone(): void {
		$this->assertSame( 'untouched', Updater::check( 'untouched', array(), 'other/other.php' ) );
		$this->assertSame( 0, $this->requests );
	}

	public function test_release_without_the_zip_is_ignored(): void {
		$this->response = $this->release( 'v9.9.9', false );
		$this->assertFalse( $this->check() );
	}

	public function test_drafts_prereleases_and_odd_tags_are_ignored(): void {
		foreach ( array( $this->release( 'v9.9.9', true, array( 'prerelease' => true ) ), $this->release( 'nightly' ) ) as $response ) {
			Updater::clear_cache();
			$this->response = $response;
			$this->assertFalse( $this->check() );
		}
	}

	public function test_github_errors_are_cached_briefly(): void {
		$this->response = new \WP_Error( 'http_request_failed', 'Timeout' );

		$this->assertFalse( $this->check() );
		$this->assertFalse( $this->check() );
		$this->assertSame( 1, $this->requests );
	}

	public function test_release_is_cached_until_cleared(): void {
		$this->check();
		$this->check();
		$this->assertSame( 1, $this->requests );

		// "Check again" on Dashboard → Updates deletes the core transient.
		delete_site_transient( 'update_plugins' );
		$this->check();
		$this->assertSame( 2, $this->requests );
	}

	public function test_view_details_shows_the_changelog(): void {
		$info = Updater::details( false, 'plugin_information', (object) array( 'slug' => Updater::SLUG ) );

		$this->assertSame( '9.9.9', $info->version );
		$this->assertSame( '<ul><li>Added: Pictures.</li><li>Fixed: Something.</li></ul>', $info->sections['changelog'] );
		$this->assertStringContainsString( 'lyrete.dev', $info->author );

		$this->assertFalse( Updater::details( false, 'plugin_information', (object) array( 'slug' => 'akismet' ) ) );
		$this->assertFalse( Updater::details( false, 'query_plugins', (object) array( 'slug' => Updater::SLUG ) ) );
	}

	public function test_notes_with_multibyte_characters_stay_on_one_line(): void {
		$this->assertSame( '<ul><li>Added: 🎅 Åland.</li></ul>', Updater::notes_html( "* Added: 🎅 Åland." ) );
	}

	public function test_tested_version_comes_from_the_release_readme(): void {
		$this->assertSame( '7.1.5', $this->check()['tested'] );
		$this->assertSame( 1, $this->readme_requests );

		$info = Updater::details( false, 'plugin_information', (object) array( 'slug' => Updater::SLUG ) );
		$this->assertSame( '7.1.5', $info->tested );
		$this->assertSame( 1, $this->readme_requests, 'The popup reuses the cached release.' );
	}

	public function test_tested_version_falls_back_to_the_installed_readme(): void {
		$this->readme = $this->http( 'Not found', 404 );

		$installed = Updater::readme_tested( (string) file_get_contents( NLWP_DIR . 'readme.txt' ) );
		$this->assertNotSame( '', $installed );
		$this->assertSame( $installed, $this->check()['tested'] );
	}

	public function test_readme_tested_parsing(): void {
		$this->assertSame( '7.1.5', Updater::readme_tested( "Requires at least: 6.4\nTested up to: 7.1.5\n" ) );
		$this->assertSame( '6.9', Updater::readme_tested( "Tested up to: 6.9\r\n" ) );
		$this->assertSame( '', Updater::readme_tested( "Tested up to: latest\n" ) );
	}

	public function test_cache_is_short(): void {
		$this->check();
		$timeout = (int) get_site_option( '_site_transient_timeout_' . Updater::CACHE );
		$this->assertLessThanOrEqual( time() + 10 * MINUTE_IN_SECONDS, $timeout );
		$this->assertGreaterThan( time(), $timeout );
	}

	public function test_old_cache_entries_without_tested_still_work(): void {
		set_site_transient( Updater::CACHE, array( 'version' => '9.9.9', 'package' => 'https://example.test/p.zip', 'url' => '', 'body' => '', 'date' => '' ), 600 );
		$this->assertSame( '', $this->check()['tested'] );
	}
}
