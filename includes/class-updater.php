<?php
/**
 * Updates from GitHub releases.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Offers new GitHub releases as plugin updates in the WordPress dashboard.
 *
 * The plugin header's Update URI points at the GitHub repository, so
 * WordPress asks the update_plugins_github.com filter instead of
 * WordPress.org. The answer comes from the latest release and its zip asset,
 * which the Publish workflow attaches to every v* tag. WordPress then handles
 * the update, the "Enable auto-updates" toggle and automatic updates itself.
 *
 * WordPress decides how often to check (every 12 hours in the background,
 * hourly on the Plugins screen, every minute on Dashboard → Updates). The
 * short cache here only avoids repeat requests within one visit.
 */
class Updater {

	const REPO      = 'Lyrete/newsletter-wp-plugin';
	const ASSET     = 'newsletter-wp-plugin.zip';
	const SLUG      = 'newsletter-wp-plugin';
	const CACHE     = 'nlwp_update_release';
	const CACHE_TTL = 10 * MINUTE_IN_SECONDS;
	const ERROR_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_upgrade' ), 10, 2 );
		// "Check again" on Dashboard → Updates clears this transient.
		add_action( 'delete_site_transient_update_plugins', array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Repository URL, as in the plugin's Update URI header.
	 *
	 * @return string
	 */
	public static function repo_url(): string {
		return 'https://github.com/' . self::REPO;
	}

	/**
	 * Latest published release with the plugin zip, cached.
	 *
	 * @return array|null version, package, url, body, date, tested; null when unavailable.
	 */
	public static function latest_release(): ?array {
		$cached = get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return empty( $cached['version'] ) ? null : $cached;
		}

		$release = self::fetch_release();
		set_site_transient( self::CACHE, $release ?? array( 'version' => '' ), $release ? self::CACHE_TTL : self::ERROR_TTL );

		return $release;
	}

	/**
	 * Ask the GitHub API for the latest release.
	 *
	 * @return array|null
	 */
	private static function fetch_release(): ?array {
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Newsletter-Publisher-Updater',
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return null;
		}

		$tag     = (string) ( $data['tag_name'] ?? '' );
		$version = ltrim( $tag, 'vV' );
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) ) {
			return null;
		}

		$package = '';
		foreach ( (array) ( $data['assets'] ?? array() ) as $asset ) {
			if ( is_array( $asset ) && self::ASSET === ( $asset['name'] ?? '' ) ) {
				$package = (string) ( $asset['browser_download_url'] ?? '' );
				break;
			}
		}
		if ( '' === $package ) {
			return null;
		}

		return array(
			'version' => $version,
			'package' => $package,
			'url'     => (string) ( $data['html_url'] ?? self::repo_url() . '/releases' ),
			'body'    => (string) ( $data['body'] ?? '' ),
			'date'    => (string) ( $data['published_at'] ?? '' ),
			'tested'  => self::release_tested( $tag ),
		);
	}

	/**
	 * "Tested up to" from the release's readme.txt, falling back to the
	 * installed copy when GitHub's raw file cannot be read.
	 *
	 * @param string $tag Release tag.
	 * @return string
	 */
	private static function release_tested( string $tag ): string {
		$response = wp_remote_get(
			'https://raw.githubusercontent.com/' . self::REPO . '/' . rawurlencode( $tag ) . '/readme.txt',
			array(
				'timeout' => 10,
				'headers' => array( 'User-Agent' => 'Newsletter-Publisher-Updater' ),
			)
		);

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$tested = self::readme_tested( (string) wp_remote_retrieve_body( $response ) );
			if ( '' !== $tested ) {
				return $tested;
			}
		}

		$local = is_readable( NLWP_DIR . 'readme.txt' ) ? (string) file_get_contents( NLWP_DIR . 'readme.txt' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return self::readme_tested( $local );
	}

	/**
	 * Read "Tested up to" from readme.txt contents.
	 *
	 * @param string $readme readme.txt contents.
	 * @return string X.Y or X.Y.Z, or empty.
	 */
	public static function readme_tested( string $readme ): string {
		return preg_match( '/^Tested up to:\s*(\d+\.\d+(?:\.\d+)?)\s*$/mi', $readme, $match ) ? $match[1] : '';
	}

	/**
	 * Answer WordPress's update check for this plugin.
	 *
	 * The answer is returned even when there is no newer version: WordPress
	 * then lists the plugin as up to date and shows the auto-update toggle.
	 *
	 * @param array|false $update      Update data from other filters.
	 * @param array       $plugin_data Plugin header data.
	 * @param string      $plugin_file Plugin file relative to the plugins directory.
	 * @return array|false
	 */
	public static function check( $update, array $plugin_data, string $plugin_file ) {
		if ( plugin_basename( NLWP_FILE ) !== $plugin_file ) {
			return $update;
		}

		$release = self::latest_release();
		if ( null === $release ) {
			return $update;
		}

		return array(
			'id'           => self::repo_url(),
			'slug'         => self::SLUG,
			'version'      => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'tested'       => (string) ( $release['tested'] ?? '' ),
			'requires'     => (string) ( $plugin_data['RequiresWP'] ?? '' ),
			'requires_php' => (string) ( $plugin_data['RequiresPHP'] ?? '' ),
		);
	}

	/**
	 * Fill the "View details" popup for this plugin.
	 *
	 * @param false|object|array $result Result from other filters.
	 * @param string             $action plugins_api action.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	public static function details( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = self::latest_release();
		if ( null === $release ) {
			return $result;
		}

		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin = get_plugin_data( NLWP_FILE, false, false );

		return (object) array(
			'name'          => $plugin['Name'],
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => '<a href="' . esc_url( $plugin['AuthorURI'] ) . '">' . esc_html( $plugin['AuthorName'] ) . '</a>',
			'homepage'      => self::repo_url(),
			'tested'        => (string) ( $release['tested'] ?? '' ),
			'requires'      => $plugin['RequiresWP'],
			'requires_php'  => $plugin['RequiresPHP'],
			'last_updated'  => $release['date'],
			'download_link' => $release['package'],
			'sections'      => array(
				'description' => '<p>' . esc_html( $plugin['Description'] ) . '</p>',
				'changelog'   => self::notes_html( $release['body'] ),
			),
		);
	}

	/**
	 * Release notes (readme.txt changelog lines) as HTML.
	 *
	 * @param string $notes Release body.
	 * @return string
	 */
	public static function notes_html( string $notes ): string {
		$items = array();
		$other = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $notes ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^[*-]\s+(.+)$/', $line, $match ) ) {
				$items[] = '<li>' . esc_html( $match[1] ) . '</li>';
			} else {
				$other[] = '<p>' . esc_html( $line ) . '</p>';
			}
		}

		$html = implode( '', $other ) . ( $items ? '<ul>' . implode( '', $items ) . '</ul>' : '' );
		return '' !== $html ? $html : '<p>' . esc_html__( 'See the release on GitHub for details.', 'newsletter-wp-plugin' ) . '</p>';
	}

	/**
	 * Forget the cached release after this plugin was updated.
	 *
	 * @param object $upgrader Upgrader instance.
	 * @param array  $options  Upgrade details.
	 * @return void
	 */
	public static function after_upgrade( $upgrader, array $options ): void {
		unset( $upgrader );
		$plugins = (array) ( $options['plugins'] ?? array() );
		if ( 'plugin' === ( $options['type'] ?? '' ) && in_array( plugin_basename( NLWP_FILE ), $plugins, true ) ) {
			self::clear_cache();
		}
	}

	/**
	 * Forget the cached release.
	 *
	 * @return void
	 */
	public static function clear_cache(): void {
		delete_site_transient( self::CACHE );
	}
}
