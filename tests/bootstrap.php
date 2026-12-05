<?php
/**
 * PHPUnit bootstrap: loads the WordPress test library and the plugin.
 *
 * @package NewsletterPublisher
 */

$nlwp_root = dirname( __DIR__ );

require_once $nlwp_root . '/vendor/autoload.php';

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $nlwp_root . '/vendor/yoast/phpunit-polyfills' );
}

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );

$nlwp_tests_dir = getenv( 'WP_PHPUNIT__DIR' ) ?: $nlwp_root . '/vendor/wp-phpunit/wp-phpunit';

require_once $nlwp_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $nlwp_root ) {
		require $nlwp_root . '/newsletter-wp-plugin.php';
	}
);

// Run the activation routine once, as WordPress would on activation.
tests_add_filter(
	'init',
	static function () {
		\NLWP\Plugin::activate();
	},
	99
);

require $nlwp_tests_dir . '/includes/bootstrap.php';
require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/EmailTestCase.php';
