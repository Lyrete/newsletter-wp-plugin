<?php
/**
 * WordPress test library configuration.
 *
 * Database settings come from the environment so the same file works in the
 * Docker test runner and in GitHub Actions. The test database is emptied on
 * every run: never point it at a real site.
 *
 * @package NewsletterPublisher
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/vendor/johnpbloch/wordpress-core/' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );

define( 'DB_NAME', getenv( 'WP_TESTS_DB_NAME' ) ?: 'wordpress_test' );
define( 'DB_USER', getenv( 'WP_TESTS_DB_USER' ) ?: 'root' );
define( 'DB_PASSWORD', false !== getenv( 'WP_TESTS_DB_PASSWORD' ) ? getenv( 'WP_TESTS_DB_PASSWORD' ) : 'root' );
define( 'DB_HOST', getenv( 'WP_TESTS_DB_HOST' ) ?: '127.0.0.1' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

define( 'AUTH_KEY', 'nlwp-tests' );
define( 'SECURE_AUTH_KEY', 'nlwp-tests' );
define( 'LOGGED_IN_KEY', 'nlwp-tests' );
define( 'NONCE_KEY', 'nlwp-tests' );
define( 'AUTH_SALT', 'nlwp-tests' );
define( 'SECURE_AUTH_SALT', 'nlwp-tests' );
define( 'LOGGED_IN_SALT', 'nlwp-tests' );
define( 'NONCE_SALT', 'nlwp-tests' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Newsletter Publisher Tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );
