<?php
/**
 * Multilingual content editor.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the per-language content fields to issue and event editors.
 *
 * Every language is stored in the _nlwp_translations meta. post_title is a
 * derived admin label and post_content stays empty.
 */
class Admin_Translations {

	const NONCE = 'nlwp_translations_nonce';

	/** WordPress user setting that remembers each user's editor choice. */
	const USER_SETTING = 'nlwp_editor';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'sync_post_fields' ), 10, 2 );
		add_action( 'save_post_' . Post_Types::ISSUE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'save_post_' . Post_Types::EVENT, array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * Register the meta box.
	 *
	 * @return void
	 */
	public static function add_meta_boxes(): void {
		foreach ( array( Post_Types::ISSUE, Post_Types::EVENT ) as $post_type ) {
			add_meta_box(
				'nlwp-translations',
				__( 'Content', 'newsletter-wp-plugin' ),
				array( __CLASS__, 'render' ),
				$post_type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * The current user's description editor: rich (visual) or plain.
	 *
	 * Stored as a WordPress user setting, which the switch in the Content
	 * box updates as soon as it is flipped. Users who have not chosen yet
	 * get the old site-wide setting, if one was saved.
	 *
	 * @return string
	 */
	public static function editor_mode(): string {
		$mode = get_user_setting( self::USER_SETTING, '' );
		if ( 'rich' === $mode || 'plain' === $mode ) {
			return $mode;
		}

		$stored = get_option( Settings::OPTION, array() );
		return is_array( $stored ) && 'rich' === ( $stored['editor_mode'] ?? '' ) ? 'rich' : 'plain';
	}

	/**
	 * Body field key for a post type.
	 *
	 * @param string $post_type Post type.
	 * @return string
	 */
	private static function body_field( string $post_type ): string {
		return Post_Types::ISSUE === $post_type ? 'intro' : 'description';
	}

	/**
	 * Render the content fields, one fieldset per enabled language in order.
	 *
	 * @param \WP_Post $post Post object.
	 * @return void
	 */
	public static function render( \WP_Post $post ): void {
		$languages    = Languages::all( true );
		$translations = Translations::get_post_translations( $post->ID );
		$field        = self::body_field( $post->post_type );
		$rich         = 'rich' === self::editor_mode();
		$body_label   = 'intro' === $field ? __( 'Introduction', 'newsletter-wp-plugin' ) : __( 'Description', 'newsletter-wp-plugin' );

		wp_nonce_field( self::NONCE, self::NONCE );
		wp_enqueue_editor();

		echo '<p class="nlwp-editor-switch"><label><input type="checkbox" class="nlwp-editor-toggle" name="nlwp_editor_mode" value="rich"' . checked( $rich, true, false ) . '> ' . esc_html__( 'Visual editor', 'newsletter-wp-plugin' ) . '</label></p>';

		echo '<p class="description">' . esc_html__( 'Each language is stored separately. Empty languages fall back to the next language in the order set under Settings → Languages.', 'newsletter-wp-plugin' ) . '</p>';

		foreach ( $languages as $language ) {
			$code   = (string) $language['code'];
			$values = isset( $translations[ $code ] ) && is_array( $translations[ $code ] ) ? $translations[ $code ] : array();
			$title  = isset( $values['title'] ) ? (string) $values['title'] : '';
			$body   = isset( $values[ $field ] ) ? (string) $values[ $field ] : '';
			$name   = 'nlwp_translations[' . $code . ']';
			$id     = 'nlwp_translation_' . str_replace( '-', '_', $code );

			echo '<fieldset class="nlwp-translation" lang="' . esc_attr( $code ) . '" dir="' . esc_attr( (string) $language['dir'] ) . '">';
			echo '<legend>' . esc_html( (string) $language['label'] ) . ' <code>' . esc_html( $code ) . '</code></legend>';

			echo '<p><label for="' . esc_attr( $id ) . '_title">' . esc_html__( 'Title', 'newsletter-wp-plugin' ) . '</label>';
			echo '<input type="text" class="widefat" id="' . esc_attr( $id ) . '_title" name="' . esc_attr( $name ) . '[title]" value="' . esc_attr( $title ) . '"></p>';

			echo '<div class="nlwp-translation-body"><label for="' . esc_attr( $id ) . '_body">' . esc_html( $body_label ) . '</label>';
			// admin.js turns these into visual editors while the switch is on.
			echo '<textarea class="widefat code nlwp-body-editor" rows="8" id="' . esc_attr( $id ) . '_body" name="' . esc_attr( $name ) . '[' . esc_attr( $field ) . ']">' . esc_textarea( $body ) . '</textarea>';
			echo '</div>';

			echo '</fieldset>';
		}

		echo '<p class="description nlwp-plain-note"' . ( $rich ? ' hidden' : '' ) . '>' . esc_html__( 'HTML is allowed. Line breaks are kept as typed.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<p class="description nlwp-rich-note"' . ( $rich ? '' : ' hidden' ) . '>' . esc_html__( 'Repeated line breaks are saved as paragraph breaks.', 'newsletter-wp-plugin' ) . '</p>';
	}

	/**
	 * Normalize an HTML body field.
	 *
	 * Line endings become \n. In the visual editor mode, runs of <br> and
	 * blank lines become paragraphs, so web and email output match.
	 *
	 * @param string $html HTML.
	 * @param bool   $rich Visual editor mode.
	 * @return string
	 */
	public static function normalize_body( string $html, bool $rich ): string {
		$html = str_replace( array( "\r\n", "\r" ), "\n", $html );
		if ( ! $rich || '' === trim( $html ) ) {
			return $html;
		}

		$html = (string) preg_replace( '/(?:<br\b[^>]*>\s*){2,}/i', "\n\n", $html );
		return trim( wpautop( $html ) );
	}

	/**
	 * Translations posted from the editor, merged over the stored ones so
	 * languages that were not in the form (disabled languages) are kept.
	 *
	 * Returns null when the request carries no valid editor nonce.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 * @return array|null Sanitized translations.
	 */
	public static function posted_translations( int $post_id, string $post_type ): ?array {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return null;
		}

		$raw = isset( $_POST['nlwp_translations'] ) && is_array( $_POST['nlwp_translations'] )
			? wp_unslash( $_POST['nlwp_translations'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below.
			: array();

		$field  = self::body_field( $post_type );
		// The editor the form was actually written in.
		$rich   = isset( $_POST['nlwp_editor_mode'] ) && 'rich' === $_POST['nlwp_editor_mode'];
		$merged = $post_id ? Translations::get_post_translations( $post_id ) : array();

		foreach ( $raw as $code => $values ) {
			if ( ! is_array( $values ) ) {
				continue;
			}
			$values[ $field ]          = self::normalize_body( (string) ( $values[ $field ] ?? '' ), $rich );
			$merged[ (string) $code ] = $values;
		}

		return Post_Types::ISSUE === $post_type
			? Translations::sanitize_issue_translations( $merged )
			: Translations::sanitize_event_translations( $merged );
	}

	/**
	 * Keep post_title as the admin label (first title in the language order)
	 * and post_content empty.
	 *
	 * @param array $data    Slashed post data.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	public static function sync_post_fields( array $data, array $postarr ): array {
		if ( ! in_array( $data['post_type'] ?? '', array( Post_Types::ISSUE, Post_Types::EVENT ), true ) || 'auto-draft' === ( $data['post_status'] ?? '' ) ) {
			return $data;
		}

		$post_id      = isset( $postarr['ID'] ) ? (int) $postarr['ID'] : 0;
		$translations = self::posted_translations( $post_id, (string) $data['post_type'] );

		if ( null === $translations ) {
			// Programmatic saves: derive the title from stored translations
			// when there are any, otherwise leave the data alone.
			$translations = $post_id ? Translations::get_post_translations( $post_id ) : array();
			if ( empty( $translations ) ) {
				return $data;
			}
		}

		$data['post_title']   = wp_slash( Translations::admin_title( $translations ) );
		$data['post_content'] = '';

		return $data;
	}

	/**
	 * Save the content fields.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public static function save( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$clean = self::posted_translations( $post_id, $post->post_type );
		if ( null === $clean ) {
			return;
		}

		update_post_meta( $post_id, '_nlwp_translations', wp_slash( $clean ) );
	}
}
