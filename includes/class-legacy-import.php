<?php
/**
 * Import of events from the old newsletter system.
 *
 * TEMPORARY: delete this file, its require_once in newsletter-wp-plugin.php,
 * the Legacy_Import::init() call in class-plugin.php, the render_panel() call
 * in class-settings-page.php, tests/LegacyImportTest.php and the
 * .nlwp-legacy-* styles and script once the legacy events are imported.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Settings → Advanced: upload the legacy-events.jsonl dump, preview the
 * events in a dialog and import the selected ones as nlwp_event posts.
 *
 * Each JSONL line is a row of the old newsletter.event table:
 * id, name, start_date, end_date, show_date, category, description,
 * attachment. Titles and descriptions hold every language in one string,
 * separated by "//" (e.g. "Finnish // English").
 */
class Legacy_Import {

	const META      = '_nlwp_legacy_event_id';
	const TRANSIENT = 'nlwp_legacy_import_';
	const MAX_BYTES = 5 * MB_IN_BYTES;

	/** Old category => default category slug. */
	const CATEGORIES = array(
		'atiedotus' => 'announcements',
		'kilta'     => 'guild-events',
		'muu'       => 'other-events',
		'ylim'      => 'miscellaneous',
	);

	/** @var array<string,int>|null Lower-case file name => attachment ID. */
	private static ?array $media = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_post_nlwp_legacy_preview', array( __CLASS__, 'preview' ) );
		add_action( 'admin_post_nlwp_legacy_import', array( __CLASS__, 'import' ) );
	}

	/**
	 * Transient key for the current user's pending import.
	 *
	 * @return string
	 */
	private static function key(): string {
		return self::TRANSIENT . get_current_user_id();
	}

	/**
	 * Language orders to offer: every ordered pair of configured languages.
	 *
	 * @return array<string,string> "fi,en" => "Suomi // English".
	 */
	public static function language_orders(): array {
		$languages = Languages::all();
		$orders    = array();

		if ( count( $languages ) < 2 ) {
			foreach ( $languages as $language ) {
				$orders[ $language['code'] ] = $language['label'];
			}
			return $orders;
		}

		foreach ( $languages as $first ) {
			foreach ( $languages as $second ) {
				if ( $first['code'] !== $second['code'] ) {
					$orders[ $first['code'] . ',' . $second['code'] ] = $first['label'] . ' // ' . $second['label'];
				}
			}
		}

		// The old texts are "Finnish // English": offer that first when possible.
		if ( isset( $orders['fi,en'] ) ) {
			$orders = array( 'fi,en' => $orders['fi,en'] ) + $orders;
		}

		return $orders;
	}

	/**
	 * Language codes for a posted order, or the default order.
	 *
	 * @param string $order Comma-separated codes.
	 * @return string[]
	 */
	private static function langs_for( string $order ): array {
		$orders = self::language_orders();
		if ( ! isset( $orders[ $order ] ) ) {
			$order = (string) array_key_first( $orders );
		}

		return array_values( array_filter( explode( ',', $order ) ) );
	}

	/**
	 * Settings → Advanced section, plus the preview dialog when an upload
	 * is waiting for confirmation.
	 *
	 * @return void
	 */
	public static function render_panel(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::notice();

		echo '<div class="nlwp-panel nlwp-legacy-import">';
		echo '<h2>' . esc_html__( 'Legacy events (temporary)', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p>' . esc_html__( 'Import events from the old newsletter system. Upload the legacy-events.jsonl dump; you can review the events before anything is created. Events imported earlier are recognised and skipped.', 'newsletter-wp-plugin' ) . '</p>';

		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nlwp_legacy_preview">';
		wp_nonce_field( 'nlwp_legacy_preview' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="nlwp-legacy-file">' . esc_html__( 'Event dump (.jsonl)', 'newsletter-wp-plugin' ) . '</label></th>';
		echo '<td><input type="file" id="nlwp-legacy-file" name="nlwp_legacy_file" accept=".jsonl,.json,.txt,application/json" required></td></tr>';
		echo '<tr><th scope="row"><label for="nlwp-legacy-langs">' . esc_html__( 'Language order in the old text', 'newsletter-wp-plugin' ) . '</label></th><td>';
		echo '<select id="nlwp-legacy-langs" name="nlwp_legacy_langs">';
		foreach ( self::language_orders() as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Text before "//" goes to the first language, text after it to the second. Text without "//" goes to the first language.', 'newsletter-wp-plugin' ) . '</p>';
		echo '</td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Preview import', 'newsletter-wp-plugin' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '</div>';

		$pending = get_transient( self::key() );
		if ( isset( $_GET['nlwp_legacy'] ) && 'preview' === $_GET['nlwp_legacy'] && is_array( $pending ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::render_dialog( $pending );
		}
	}

	/**
	 * Result notice after an upload or import.
	 *
	 * @return void
	 */
	private static function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['nlwp_legacy_error'] ) ) {
			$messages = array(
				'upload'  => __( 'The file could not be read. Choose the legacy-events.jsonl file (at most 5 MB).', 'newsletter-wp-plugin' ),
				'empty'   => __( 'The file has no events.', 'newsletter-wp-plugin' ),
				'expired' => __( 'The preview expired. Upload the file again.', 'newsletter-wp-plugin' ),
			);
			$code     = sanitize_key( wp_unslash( (string) $_GET['nlwp_legacy_error'] ) );
			echo '<div class="notice notice-error"><p>' . esc_html( $messages[ $code ] ?? $messages['upload'] ) . '</p></div>';
		}

		if ( isset( $_GET['nlwp_legacy_done'] ) ) {
			$counts = array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( (string) $_GET['nlwp_legacy_done'] ) ) ) );
			list( $created, $skipped, $failed ) = array_pad( $counts, 3, 0 );
			$class  = $failed ? 'notice-warning' : 'notice-success';
			$text   = sprintf(
				/* translators: 1: created events, 2: skipped events, 3: failed events. */
				__( 'Legacy import finished: %1$d created, %2$d skipped, %3$d failed.', 'newsletter-wp-plugin' ),
				$created,
				$skipped,
				$failed
			);
			echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * The preview dialog.
	 *
	 * @param array $pending Parsed upload: langs, rows.
	 * @return void
	 */
	private static function render_dialog( array $pending ): void {
		$langs    = (array) ( $pending['langs'] ?? array() );
		$rows     = (array) ( $pending['rows'] ?? array() );
		$imported = self::imported_ids( array_column( $rows, 'legacy_id' ) );
		$new      = 0;
		foreach ( $rows as $row ) {
			if ( '' === $row['error'] && ! isset( $imported[ $row['legacy_id'] ] ) ) {
				++$new;
			}
		}

		echo '<dialog id="nlwp-legacy-dialog" class="nlwp-dialog nlwp-legacy-dialog" data-autoopen aria-labelledby="nlwp-legacy-title">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nlwp_legacy_import">';
		wp_nonce_field( 'nlwp_legacy_import' );

		echo '<h2 id="nlwp-legacy-title">' . esc_html__( 'Import legacy events', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="nlwp-legacy-summary">' . esc_html(
			sprintf(
				/* translators: 1: events in the file, 2: new events, 3: events not importable. */
				__( '%1$d events in the file: %2$d new, %3$d already imported or not importable.', 'newsletter-wp-plugin' ),
				count( $rows ),
				$new,
				count( $rows ) - $new
			)
		);
		echo ' <button type="button" class="button-link nlwp-legacy-all">' . esc_html__( 'Select all', 'newsletter-wp-plugin' ) . '</button>';
		echo ' | <button type="button" class="button-link nlwp-legacy-none">' . esc_html__( 'Select none', 'newsletter-wp-plugin' ) . '</button></p>';

		echo '<div class="nlwp-legacy-scroll"><table class="widefat striped nlwp-legacy-table"><thead><tr>';
		echo '<td class="check-column"><span class="screen-reader-text">' . esc_html__( 'Import', 'newsletter-wp-plugin' ) . '</span></td>';
		echo '<th>' . esc_html__( 'Event', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Dates', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Category', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Attachment', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'newsletter-wp-plugin' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$id      = (int) $row['legacy_id'];
			$done    = isset( $imported[ $id ] );
			$blocked = $done || '' !== $row['error'];
			$box_id  = 'nlwp-legacy-' . $id;

			echo '<tr class="' . ( $blocked ? 'nlwp-legacy-blocked' : '' ) . '">';
			echo '<th scope="row" class="check-column"><input type="checkbox" id="' . esc_attr( $box_id ) . '" name="nlwp_legacy_ids[]" value="' . esc_attr( (string) $id ) . '"' . ( $blocked ? ' disabled' : ' checked' ) . '></th>';

			echo '<td><label for="' . esc_attr( $box_id ) . '">';
			foreach ( $langs as $lang ) {
				$text = $row['translations'][ $lang ] ?? array();
				if ( empty( $text ) ) {
					continue;
				}
				$language = Languages::get( $lang );
				echo '<span class="nlwp-legacy-lang"><span class="nlwp-legacy-code">' . esc_html( $language ? $language['short'] : strtoupper( $lang ) ) . '</span> ';
				echo '<strong>' . esc_html( (string) ( $text['title'] ?? '' ) ) . '</strong>';
				$excerpt = self::excerpt( (string) ( $text['description'] ?? '' ) );
				if ( '' !== $excerpt ) {
					echo '<span class="nlwp-legacy-excerpt">' . esc_html( $excerpt ) . '</span>';
				}
				echo '</span>';
			}
			echo '<span class="nlwp-legacy-id">#' . esc_html( (string) $id ) . '</span>';
			echo '</label></td>';

			$dates = '' === $row['end'] || $row['end'] === $row['start'] ? $row['start'] : $row['start'] . ' – ' . $row['end'];
			echo '<td>' . esc_html( $dates );
			if ( '0' === $row['show_date'] ) {
				echo '<br><span class="nlwp-legacy-excerpt">' . esc_html__( 'date hidden', 'newsletter-wp-plugin' ) . '</span>';
			}
			echo '</td>';

			$term = get_term_by( 'slug', $row['category'], Taxonomy::TAXONOMY );
			echo '<td>' . esc_html( $term ? $term->name : $row['category'] ) . '<br><span class="nlwp-legacy-excerpt">' . esc_html( $row['legacy_category'] ) . '</span></td>';

			echo '<td>';
			if ( '' === $row['attachment'] ) {
				echo '—';
			} elseif ( self::attachment_id( $row['attachment'] ) ) {
				/* translators: %s: file name. */
				echo esc_html( sprintf( __( 'Found: %s', 'newsletter-wp-plugin' ), $row['attachment'] ) );
			} else {
				/* translators: %s: file name. */
				echo '<span class="nlwp-warning">' . esc_html( sprintf( __( 'Not in the media library: %s', 'newsletter-wp-plugin' ), $row['attachment'] ) ) . '</span>';
			}
			echo '</td>';

			if ( $done ) {
				$status = __( 'Already imported', 'newsletter-wp-plugin' );
			} elseif ( '' !== $row['error'] ) {
				$status = $row['error'];
			} else {
				$status = __( 'New', 'newsletter-wp-plugin' );
			}
			echo '<td>' . esc_html( $status ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';

		echo '<p class="nlwp-dialog-actions">';
		echo '<button type="submit" name="nlwp_legacy_discard" value="1" class="button" formnovalidate>' . esc_html__( 'Cancel', 'newsletter-wp-plugin' ) . '</button>';
		echo '<button type="submit" class="button button-primary nlwp-legacy-submit">' . esc_html__( 'Import selected events', 'newsletter-wp-plugin' ) . '</button>';
		echo '</p>';
		echo '</form>';
		echo '</dialog>';
	}

	/**
	 * Plain-text start of a description.
	 *
	 * @param string $html Description HTML.
	 * @return string
	 */
	private static function excerpt( string $html ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) );
		return mb_strlen( $text ) > 100 ? rtrim( mb_substr( $text, 0, 100 ) ) . '…' : $text;
	}

	/**
	 * Step 1: read the upload and show the preview.
	 *
	 * @return void
	 */
	public static function preview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import events.', 'newsletter-wp-plugin' ) );
		}
		check_admin_referer( 'nlwp_legacy_preview' );

		$back = Settings_Page::url( 'advanced' );
		$file = $_FILES['nlwp_legacy_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path = is_array( $file ) && UPLOAD_ERR_OK === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ? (string) $file['tmp_name'] : '';

		if ( '' === $path || ! is_readable( $path ) || filesize( $path ) > self::MAX_BYTES ) {
			wp_safe_redirect( add_query_arg( 'nlwp_legacy_error', 'upload', $back ) );
			exit;
		}

		$langs = self::langs_for( isset( $_POST['nlwp_legacy_langs'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nlwp_legacy_langs'] ) ) : '' );
		$rows  = self::parse_file( (string) file_get_contents( $path ), $langs ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( empty( $rows ) ) {
			wp_safe_redirect( add_query_arg( 'nlwp_legacy_error', 'empty', $back ) );
			exit;
		}

		set_transient(
			self::key(),
			array(
				'langs' => $langs,
				'rows'  => $rows,
			),
			HOUR_IN_SECONDS
		);

		wp_safe_redirect( add_query_arg( 'nlwp_legacy', 'preview', $back ) );
		exit;
	}

	/**
	 * Step 2: import the selected events.
	 *
	 * @return void
	 */
	public static function import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to import events.', 'newsletter-wp-plugin' ) );
		}
		check_admin_referer( 'nlwp_legacy_import' );

		$back    = Settings_Page::url( 'advanced' );
		$pending = get_transient( self::key() );
		delete_transient( self::key() );

		if ( ! empty( $_POST['nlwp_legacy_discard'] ) ) {
			wp_safe_redirect( $back );
			exit;
		}

		if ( ! is_array( $pending ) ) {
			wp_safe_redirect( add_query_arg( 'nlwp_legacy_error', 'expired', $back ) );
			exit;
		}

		$selected = isset( $_POST['nlwp_legacy_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['nlwp_legacy_ids'] ) ) : array();
		$selected = array_flip( array_filter( $selected ) );
		$rows     = (array) ( $pending['rows'] ?? array() );
		$imported = self::imported_ids( array_column( $rows, 'legacy_id' ) );
		$counts   = array( 0, 0, 0 );

		foreach ( $rows as $row ) {
			$id = (int) $row['legacy_id'];
			if ( ! isset( $selected[ $id ] ) ) {
				continue;
			}
			if ( isset( $imported[ $id ] ) || '' !== $row['error'] ) {
				++$counts[1];
				continue;
			}

			$result = self::import_row( $row );
			++$counts[ is_wp_error( $result ) ? 2 : 0 ];
		}

		wp_safe_redirect( add_query_arg( 'nlwp_legacy_done', implode( ',', $counts ), $back ) );
		exit;
	}

	/**
	 * Parse a JSONL dump.
	 *
	 * @param string   $contents File contents.
	 * @param string[] $langs    Language codes in old-text order.
	 * @return array[] Parsed rows, see parse_row().
	 */
	public static function parse_file( string $contents, array $langs ): array {
		$rows = array();
		$seen = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $contents ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$data = json_decode( $line, true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$row = self::parse_row( $data, $langs );
			if ( $row['legacy_id'] <= 0 || isset( $seen[ $row['legacy_id'] ] ) ) {
				continue;
			}
			$seen[ $row['legacy_id'] ] = true;
			$rows[]                    = $row;
		}

		return $rows;
	}

	/**
	 * Turn one legacy row into event data.
	 *
	 * @param array    $row   Decoded JSONL row.
	 * @param string[] $langs Language codes in old-text order.
	 * @return array legacy_id, translations, start, end, show_date, category,
	 *               legacy_category, attachment (file name), error ('' when importable).
	 */
	public static function parse_row( array $row, array $langs ): array {
		$langs = array_values( $langs );
		$start = self::date( $row['start_date'] ?? '' );
		$end   = self::date( $row['end_date'] ?? '' );
		if ( '' !== $end && '' !== $start && $end < $start ) {
			$end = $start;
		}

		$titles       = self::split( (string) ( $row['name'] ?? '' ), count( $langs ) );
		$descriptions = self::split( (string) ( $row['description'] ?? '' ), count( $langs ) );
		$translations = array();
		foreach ( $langs as $index => $lang ) {
			$title       = sanitize_text_field( $titles[ $index ] ?? '' );
			$description = self::description( $descriptions[ $index ] ?? '' );
			if ( '' !== $title || '' !== $description ) {
				$translations[ $lang ] = array_filter(
					array(
						'title'       => $title,
						'description' => $description,
					),
					'strlen'
				);
			}
		}

		$legacy_category = sanitize_key( (string) ( $row['category'] ?? '' ) );
		$attachment      = (string) ( $row['attachment'] ?? '' );
		$attachment      = '' === $attachment ? '' : sanitize_file_name( basename( urldecode( (string) wp_parse_url( $attachment, PHP_URL_PATH ) ) ) );

		$error = '';
		if ( '' === Translations::admin_title( $translations ) ) {
			$error = __( 'No title', 'newsletter-wp-plugin' );
		} elseif ( '' === $start ) {
			$error = __( 'No start date', 'newsletter-wp-plugin' );
		}

		return array(
			'legacy_id'       => (int) ( $row['id'] ?? 0 ),
			'translations'    => $translations,
			'start'           => $start,
			'end'             => $end,
			'show_date'       => empty( $row['show_date'] ) ? '0' : '1',
			'category'        => self::CATEGORIES[ $legacy_category ] ?? 'other-events',
			'legacy_category' => $legacy_category,
			'attachment'      => $attachment,
			'error'           => $error,
		);
	}

	/**
	 * Create the event for a parsed row.
	 *
	 * @param array $row Parsed row.
	 * @return int|\WP_Error Post ID.
	 */
	public static function import_row( array $row ) {
		$translations = Translations::sanitize_event_translations( $row['translations'] );
		$post_id      = wp_insert_post(
			array(
				'post_type'    => Post_Types::EVENT,
				'post_status'  => 'publish',
				'post_title'   => Translations::admin_title( $translations ),
				'post_content' => '',
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, '_nlwp_translations', wp_slash( $translations ) );
		update_post_meta( $post_id, '_nlwp_start_date', $row['start'] );
		update_post_meta( $post_id, '_nlwp_end_date', $row['end'] );
		update_post_meta( $post_id, '_nlwp_show_date', $row['show_date'] );
		update_post_meta( $post_id, '_nlwp_attachment_id', '' === $row['attachment'] ? 0 : self::attachment_id( $row['attachment'] ) );
		update_post_meta( $post_id, '_nlwp_attachment_size', 'medium' );
		update_post_meta( $post_id, self::META, (int) $row['legacy_id'] );

		$term = get_term_by( 'slug', $row['category'], Taxonomy::TAXONOMY );
		if ( ! $term ) {
			Taxonomy::create_default_terms();
			$term = get_term_by( 'slug', $row['category'], Taxonomy::TAXONOMY );
		}
		if ( $term ) {
			wp_set_object_terms( $post_id, (int) $term->term_id, Taxonomy::TAXONOMY );
		}

		return (int) $post_id;
	}

	/**
	 * Legacy IDs that already have an event (in any status, also trash).
	 *
	 * @param int[] $ids Legacy IDs.
	 * @return array<int,true>
	 */
	public static function imported_ids( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND pm.meta_value IN ($placeholders)", array_merge( array( self::META, Post_Types::EVENT ), $ids ) ) );

		return array_fill_keys( array_map( 'intval', $found ), true );
	}

	/**
	 * Media library item with this file name.
	 *
	 * @param string $filename File name.
	 * @return int Attachment ID or 0.
	 */
	private static function attachment_id( string $filename ): int {
		if ( null === self::$media ) {
			self::$media = array();
			$ids         = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$stored = basename( (string) get_post_meta( $id, '_wp_attached_file', true ) );
				if ( '' !== $stored ) {
					self::$media[ strtolower( $stored ) ]                       = (int) $id;
					self::$media[ strtolower( sanitize_file_name( $stored ) ) ] = (int) $id;
				}
			}
		}

		return self::$media[ strtolower( $filename ) ] ?? 0;
	}

	/**
	 * Forget the media lookup (tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$media = null;
	}

	/**
	 * Y-m-d or empty.
	 *
	 * @param mixed $value Legacy date.
	 * @return string
	 */
	private static function date( $value ): string {
		$value = substr( trim( (string) $value ), 0, 10 );
		if ( '' === $value || '0000-00-00' === $value ) {
			return '';
		}

		return nlwp_sanitize_date( $value );
	}

	/**
	 * Split "Finnish // English" into one part per language.
	 *
	 * @param string $text Legacy text.
	 * @param int    $max  Number of languages.
	 * @return string[]
	 */
	public static function split( string $text, int $max ): array {
		$max  = max( 1, $max );
		$text = trim( str_replace( "\\'", "'", $text ) );
		if ( '' === $text ) {
			return array_fill( 0, $max, '' );
		}

		// Prefer a separator with whitespace on at least one side, so URLs survive.
		$parts = preg_split( '/(?:\s+\/\/\s*|\s*\/\/\s+)/u', $text, $max );

		// Unspaced "foo//bar", unless the text has URLs.
		if ( ( ! is_array( $parts ) || count( $parts ) < 2 ) && false === strpos( $text, '://' ) ) {
			$parts = preg_split( '/(?<!:)\/\//u', $text, $max );
		}

		if ( ! is_array( $parts ) ) {
			$parts = array( $text );
		}

		return array_pad( array_map( 'trim', $parts ), $max, '' );
	}

	/**
	 * Legacy description as stored HTML. Plain text keeps its line breaks.
	 *
	 * @param string $text Legacy description part.
	 * @return string
	 */
	private static function description( string $text ): string {
		$text = trim( str_replace( array( "\r\n", "\r" ), "\n", $text ) );
		if ( '' !== $text && ! preg_match( '/<[a-z][^>]*>/i', $text ) ) {
			$text = nl2br( $text, false );
		}

		return wp_kses_post( $text );
	}
}
