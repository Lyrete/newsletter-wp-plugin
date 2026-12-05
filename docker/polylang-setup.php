<?php
/**
 * Configure Polylang for the local Docker test stack.
 *
 * Run through WP-CLI: wp eval-file /scripts/polylang-setup.php
 *
 * This is idempotent: existing languages are left alone, missing test
 * languages are added, and the Polylang default is aligned with the
 * newsletter plugin's first enabled language.
 *
 * @package NewsletterPublisher
 */

if ( ! defined( 'WP_CLI' ) ) {
	fwrite( STDERR, "Run with WP-CLI.\n" );
	exit( 1 );
}

if ( ! function_exists( 'PLL' ) || ! function_exists( 'pll_languages_list' ) ) {
	WP_CLI::warning( 'Polylang is not active; skipping language setup.' );
	return;
}

$targets = array(
	array(
		'name'       => 'English',
		'slug'       => 'en',
		'locale'     => 'en_US',
		'rtl'        => false,
		'term_group' => 0,
		'flag'       => 'us',
	),
	array(
		'name'       => 'Suomi',
		'slug'       => 'fi',
		'locale'     => 'fi',
		'rtl'        => false,
		'term_group' => 1,
		'flag'       => 'fi',
	),
);

$existing = array();
foreach ( PLL()->model->get_languages_list() as $language ) {
	$existing[ $language->slug ] = true;
}

foreach ( $targets as $args ) {
	if ( isset( $existing[ $args['slug'] ] ) ) {
		continue;
	}

	$result = PLL()->model->add_language( $args );
	if ( is_wp_error( $result ) ) {
		WP_CLI::warning(
			sprintf(
				'Could not add Polylang language %s: %s',
				$args['slug'],
				$result->get_error_message()
			)
		);
		continue;
	}

	WP_CLI::log( sprintf( 'Added Polylang language %s.', $args['slug'] ) );
}

// Keep Polylang's default aligned with the newsletter plugin's default.
$default = 'en';
if ( class_exists( '\\NLWP\\Languages' ) ) {
	$resolved = \NLWP\Languages::default_code();
	if ( '' !== $resolved ) {
		$default = $resolved;
	}
}

$current = (string) PLL()->model->options->get( 'default_lang' );
if ( $default !== $current ) {
	$set = PLL()->model->options->set( 'default_lang', $default );
	if ( is_wp_error( $set ) && '' !== $set->get_error_message() ) {
		WP_CLI::warning( 'Could not set Polylang default language: ' . $set->get_error_message() );
	} else {
		WP_CLI::log( sprintf( 'Polylang default language set to %s.', $default ) );
	}
}

PLL()->model->options->save();

$list = array();
foreach ( PLL()->model->get_languages_list() as $language ) {
	$list[] = $language->slug . ( $language->is_default ? '*' : '' );
}

WP_CLI::success( 'Polylang languages: ' . implode( ', ', $list ) );
