<?php
/**
 * Shared admin form fields.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Compact form rows shared by the settings screen and the email compose screen.
 *
 * All names are full form field names, for example nlwp_settings[email][format]
 * or formatting[show_toc].
 */
class Admin_Fields {

	/**
	 * Render a row of related controls side by side.
	 *
	 * Controls:
	 * - array( 'checkbox', name, label, checked, with_hidden_zero = false )
	 * - array( 'select', name, label, value, options )
	 * - array( 'text', name, label, value, placeholder = '', type = 'text' )
	 *
	 * An empty control label falls back to the row label for screen readers.
	 *
	 * @param string $label    Row label.
	 * @param array  $controls Controls.
	 * @param string $help     Optional help text under the controls.
	 * @return void
	 */
	public static function group_row( string $label, array $controls, string $help = '' ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		echo '<fieldset class="nlwp-inline-controls"><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';

		foreach ( $controls as $control ) {
			$type = (string) $control[0];
			$name = (string) $control[1];
			$text = (string) $control[2];
			$id   = self::id( $name );

			if ( 'checkbox' === $type ) {
				if ( ! empty( $control[4] ) ) {
					echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
				}
				echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $control[3], true, false ) . '> ' . esc_html( $text ) . '</label>';
				continue;
			}

			echo '<label for="' . esc_attr( $id ) . '">';
			echo '' !== $text ? esc_html( $text ) . ' ' : '<span class="screen-reader-text">' . esc_html( $label ) . '</span>';

			if ( 'select' === $type ) {
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( (array) $control[4] as $key => $option_label ) {
					echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $control[3], (string) $key, false ) . '>' . esc_html( (string) $option_label ) . '</option>';
				}
				echo '</select>';
			} else {
				$input_type  = isset( $control[5] ) ? (string) $control[5] : 'text';
				$placeholder = isset( $control[4] ) ? (string) $control[4] : '';
				echo '<input type="' . esc_attr( $input_type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $control[3] ) . '" placeholder="' . esc_attr( $placeholder ) . '">';
			}

			echo '</label>';
		}

		echo '</fieldset>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Render an orderable language checklist.
	 *
	 * Checked languages come first in their saved order; the first checked
	 * language is the primary email language.
	 *
	 * @param string   $label     Row label.
	 * @param string   $name      Field name without the trailing [].
	 * @param array    $languages Configured languages.
	 * @param string[] $selected  Selected codes, in order.
	 * @return void
	 */
	public static function language_order_row( string $label, string $name, array $languages, array $selected ): void {
		$by_code = array();
		foreach ( $languages as $language ) {
			$by_code[ (string) $language['code'] ] = $language;
		}

		$ordered = array();
		foreach ( $selected as $code ) {
			if ( isset( $by_code[ $code ] ) ) {
				$ordered[ $code ] = $by_code[ $code ];
			}
		}
		$ordered += $by_code;

		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		echo '<fieldset><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
		echo '<ul class="nlwp-language-order">';

		$primary_shown = false;
		foreach ( $ordered as $code => $language ) {
			$code       = (string) $code;
			$is_checked = in_array( $code, $selected, true );
			$is_primary = $is_checked && ! $primary_shown;
			$primary_shown = $primary_shown || $is_primary;
			$id         = self::id( $name . '-' . $code );
			$drag_label = sprintf(
				/* translators: %s: language name. */
				__( 'Reorder %s. Drag, or use the up and down arrow keys.', 'newsletter-wp-plugin' ),
				(string) $language['label']
			);

			echo '<li class="nlwp-language-order-item">';
			echo '<span class="nlwp-drag-handle dashicons dashicons-menu" role="button" tabindex="0" aria-keyshortcuts="ArrowUp ArrowDown" aria-label="' . esc_attr( $drag_label ) . '" title="' . esc_attr__( 'Drag to reorder', 'newsletter-wp-plugin' ) . '"></span>';
			echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '[]" value="' . esc_attr( $code ) . '"' . checked( $is_checked, true, false ) . '> ';
			echo esc_html( (string) $language['label'] ) . ' <code>' . esc_html( $code ) . '</code></label>';
			echo '<span class="nlwp-primary-badge"' . ( $is_primary ? '' : ' hidden' ) . '>' . esc_html__( 'Primary', 'newsletter-wp-plugin' ) . '</span>';
			echo '</li>';
		}

		echo '</ul></fieldset>';
		echo '<p class="description">' . esc_html__( 'Drag to set the order. The first checked language comes first in the email and sets the subject and labels.', 'newsletter-wp-plugin' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * Render a textarea row.
	 *
	 * @param string $label Row label.
	 * @param string $name  Field name.
	 * @param string $value Value.
	 * @param string $help  Help text.
	 * @param int    $rows  Rows.
	 * @return void
	 */
	public static function textarea_row( string $label, string $name, string $value, string $help = '', int $rows = 3 ): void {
		$id = self::id( $name );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<textarea id="' . esc_attr( $id ) . '" class="large-text code" rows="' . esc_attr( (string) $rows ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Build an HTML id from a field name.
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	public static function id( string $name ): string {
		return 'nlwp-' . trim( (string) preg_replace( '/[^a-z0-9]+/i', '-', $name ), '-' );
	}
}
