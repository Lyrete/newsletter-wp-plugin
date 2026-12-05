<?php
/**
 * Data upgrades.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Versioned, idempotent data migrations.
 */
class Upgrade {

	const OPTION     = 'nlwp_db_version';
	const DB_VERSION = 2;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'maybe_run' ) );
	}

	/**
	 * Run pending upgrades.
	 *
	 * @return void
	 */
	public static function maybe_run(): void {
		if ( (int) get_option( self::OPTION, 1 ) >= self::DB_VERSION ) {
			return;
		}

		self::migrate( self::legacy_source_language() );
	}

	/**
	 * Language the legacy post fields were written in: the old default
	 * language setting, or the first configured language.
	 *
	 * @return string
	 */
	public static function legacy_source_language(): string {
		$saved = get_option( Settings::OPTION, array() );
		$code  = is_array( $saved ) ? Languages::sanitize_code( (string) ( $saved['default_language'] ?? '' ) ) : '';
		$codes = array_column( Languages::all(), 'code' );

		return in_array( $code, $codes, true ) ? $code : Languages::default_code();
	}

	/**
	 * Version 2: store every language in translations.
	 *
	 * Copies the legacy default-language text from post_title/post_content
	 * and term names into the translations for $source, without overwriting
	 * anything already stored, then makes post_title a derived admin label
	 * and clears post_content.
	 *
	 * @param string $source Language code of the legacy post fields.
	 * @return array Counts.
	 */
	public static function migrate( string $source ): array {
		global $wpdb;

		$source = Languages::sanitize_code( $source );
		$counts = array(
			'posts'       => 0,
			'filled'      => 0,
			'terms'       => 0,
			'terms_label' => 0,
		);

		$fields = array(
			Post_Types::EVENT => 'description',
			Post_Types::ISSUE => 'intro',
		);

		foreach ( $fields as $post_type => $body_field ) {
			$ids = get_posts(
				array(
					'post_type'      => $post_type,
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);

			foreach ( $ids as $post_id ) {
				$post = get_post( (int) $post_id );
				if ( ! $post ) {
					continue;
				}
				++$counts['posts'];

				$translations = Translations::get_post_translations( $post->ID );
				$entry        = isset( $translations[ $source ] ) && is_array( $translations[ $source ] ) ? $translations[ $source ] : array();
				$changed      = false;

				$title = trim( (string) $post->post_title );
				if ( '' !== $title && '' === trim( (string) ( $entry['title'] ?? '' ) ) && ! self::stored_elsewhere( $translations, $source, 'title', $title ) ) {
					$entry['title'] = $title;
					$changed        = true;
				}

				$body = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $post->post_content ) );
				if ( '' !== $body && '' === trim( (string) ( $entry[ $body_field ] ?? '' ) ) && ! self::stored_elsewhere( $translations, $source, $body_field, $body ) ) {
					$entry[ $body_field ] = $body;
					$changed              = true;
				}

				if ( $changed ) {
					$translations[ $source ] = $entry;
					update_post_meta( $post->ID, '_nlwp_translations', wp_slash( $translations ) );
					$translations = Translations::get_post_translations( $post->ID );
					++$counts['filled'];
				}

				$admin_title = Translations::admin_title( $translations );
				$wpdb->update(
					$wpdb->posts,
					array(
						'post_title'   => '' !== $admin_title ? $admin_title : $title,
						'post_content' => '',
					),
					array( 'ID' => $post->ID )
				);
				clean_post_cache( $post->ID );
			}
		}

		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::TAXONOMY,
				'hide_empty' => false,
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				++$counts['terms'];
				$labels = get_term_meta( $term->term_id, '_nlwp_label_translations', true );
				$labels = is_array( $labels ) ? $labels : array();
				if ( '' === trim( (string) ( $labels[ $source ] ?? '' ) ) && '' !== trim( (string) $term->name ) ) {
					$labels[ $source ] = (string) $term->name;
					update_term_meta( $term->term_id, '_nlwp_label_translations', wp_slash( $labels ) );
					++$counts['terms_label'];
				}
			}
		}

		$saved = get_option( Settings::OPTION, array() );
		if ( is_array( $saved ) && array_key_exists( 'default_language', $saved ) ) {
			// The old default language becomes the first in the language order.
			$legacy_default = Languages::sanitize_code( (string) $saved['default_language'] );
			if ( isset( $saved['languages'] ) && is_array( $saved['languages'] ) ) {
				usort(
					$saved['languages'],
					static function ( $a, $b ) use ( $legacy_default ): int {
						return (int) ( ( $b['code'] ?? '' ) === $legacy_default ) - (int) ( ( $a['code'] ?? '' ) === $legacy_default );
					}
				);
			}
			unset( $saved['default_language'] );
			// Store directly: the settings sanitizer expects form input.
			remove_all_filters( 'sanitize_option_' . Settings::OPTION );
			update_option( Settings::OPTION, $saved );
		}

		update_option( self::OPTION, self::DB_VERSION );

		return $counts;
	}

	/**
	 * Whether a legacy value is already stored for another language. Older
	 * imports copied another language's text into the post fields when the
	 * default language had none; such copies are not migrated.
	 *
	 * @param array  $translations Translations.
	 * @param string $source       Source language.
	 * @param string $field        Field key.
	 * @param string $value        Legacy value.
	 * @return bool
	 */
	private static function stored_elsewhere( array $translations, string $source, string $field, string $value ): bool {
		$normalize = static function ( string $text ): string {
			return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		};
		$needle    = $normalize( $value );

		foreach ( $translations as $code => $entry ) {
			if ( (string) $code === $source || ! is_array( $entry ) ) {
				continue;
			}
			if ( '' !== $needle && $normalize( (string) ( $entry[ $field ] ?? '' ) ) === $needle ) {
				return true;
			}
		}

		return false;
	}
}
