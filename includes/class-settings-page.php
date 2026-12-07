<?php
/**
 * Settings screen.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the tabbed settings screen and category editor.
 */
class Settings_Page {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_nlwp_save_categories', array( __CLASS__, 'save_categories' ) );
		add_action( 'admin_post_nlwp_delete_category', array( __CLASS__, 'delete_category' ) );
		add_action( 'wp_ajax_nlwp_header_preview', array( __CLASS__, 'ajax_header_preview' ) );
	}

	/**
	 * Render the branding header from the unsaved settings form.
	 *
	 * @return void
	 */
	public static function ajax_header_preview(): void {
		if ( ! check_ajax_referer( 'nlwp_header_preview', '_ajax_nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The page has expired. Reload it to continue.', 'newsletter-wp-plugin' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change these settings.', 'newsletter-wp-plugin' ) ), 403 );
		}

		$input  = isset( $_POST[ Settings::OPTION ] ) && is_array( $_POST[ Settings::OPTION ] ) ? wp_unslash( $_POST[ Settings::OPTION ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_header().
		$header = Email_Renderer::sanitize_header( $input['email']['header'] ?? array() );
		$html   = Email_Renderer::header_html( $header );

		wp_send_json_success(
			array(
				'document' => Admin_Email::preview_document(
					'' !== $html ? $html : '<p style="color:#646970">' . esc_html__( 'The header is empty.', 'newsletter-wp-plugin' ) . '</p>',
					'html'
				),
			)
		);
	}

	/**
	 * Register the settings submenu.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Post_Types::ISSUE,
			__( 'Newsletter settings', 'newsletter-wp-plugin' ),
			__( 'Settings', 'newsletter-wp-plugin' ),
			'manage_options',
			Settings::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Available tabs.
	 *
	 * @return array<string,string>
	 */
	public static function tabs(): array {
		return array(
			'general'    => __( 'General', 'newsletter-wp-plugin' ),
			'languages'  => __( 'Languages', 'newsletter-wp-plugin' ),
			'layout'     => __( 'Layout', 'newsletter-wp-plugin' ),
			'appearance' => __( 'Appearance', 'newsletter-wp-plugin' ),
			'categories' => __( 'Categories', 'newsletter-wp-plugin' ),
			'email'      => __( 'Email', 'newsletter-wp-plugin' ),
			'advanced'   => __( 'Advanced', 'newsletter-wp-plugin' ),
		);
	}

	/**
	 * Current tab key.
	 *
	 * @return string
	 */
	public static function current_tab(): string {
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = self::tabs();

		return isset( $tabs[ $tab ] ) ? $tab : 'general';
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	public static function url( string $tab = 'general' ): string {
		return add_query_arg(
			array(
				'post_type' => Post_Types::ISSUE,
				'page'      => Settings::PAGE,
				'tab'       => $tab,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs = self::tabs();
		$tab  = self::current_tab();
		$settings = Settings::get_settings();

		echo '<div class="wrap nlwp-settings">';
		echo '<h1>' . esc_html__( 'Newsletter settings', 'newsletter-wp-plugin' ) . '</h1>';

		if ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'newsletter-wp-plugin' ) . '</p></div>';
		}

		self::category_delete_notice();

		echo '<nav class="nav-tab-wrapper nlwp-tabs">';
		foreach ( $tabs as $key => $label ) {
			$class = 'nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' );
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( self::url( $key ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		if ( 'categories' === $tab ) {
			self::render_categories( $settings );
		} else {
			self::render_settings_form( $tab, $settings );
		}

		// TEMPORARY: remove with the legacy import. Outside the settings form,
		// because it has forms of its own.
		if ( 'advanced' === $tab ) {
			Legacy_Import::render_panel();
		}

		echo '</div>';
	}

	/**
	 * Render a settings form for the active tab.
	 *
	 * @param string $tab      Tab key.
	 * @param array  $settings Current settings.
	 * @return void
	 */
	private static function render_settings_form( string $tab, array $settings ): void {
		echo '<form method="post" action="options.php" class="nlwp-settings-form">';
		settings_fields( Settings::GROUP );
		echo '<input type="hidden" name="' . esc_attr( Settings::OPTION ) . '[nlwp_tab]" value="' . esc_attr( $tab ) . '">';

		echo '<div class="nlwp-panel">';
		switch ( $tab ) {
			case 'languages':
				self::panel_languages( $settings );
				break;
			case 'layout':
				self::panel_layout( $settings );
				break;
			case 'appearance':
				self::panel_appearance( $settings );
				break;
			case 'email':
				self::panel_email( $settings );
				break;
			case 'advanced':
				self::panel_advanced( $settings );
				break;
			default:
				self::panel_general( $settings );
				break;
		}
		echo '</div>';

		submit_button( __( 'Save changes', 'newsletter-wp-plugin' ) );
		echo '</form>';
	}

	/**
	 * General panel.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function panel_general( array $settings ): void {
		echo '<h2>' . esc_html__( 'Content defaults', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		self::select_row(
			'title_source',
			__( 'Newsletter title', 'newsletter-wp-plugin' ),
			$settings['title_source'],
			array(
				'issue' => __( 'Use the issue title', 'newsletter-wp-plugin' ),
				'fixed' => __( 'Use a fixed title', 'newsletter-wp-plugin' ),
				'none'  => __( 'Do not show a title', 'newsletter-wp-plugin' ),
			),
			__( 'Applies to the title rendered above the newsletter.', 'newsletter-wp-plugin' )
		);

		self::select_row(
			'title_tag',
			__( 'Title HTML tag', 'newsletter-wp-plugin' ),
			$settings['title_tag'],
			self::heading_tags(),
			''
		);

		self::checkbox_row( 'show_intro', __( 'Show the issue introduction', 'newsletter-wp-plugin' ), ! empty( $settings['show_intro'] ) );
		self::checkbox_row( 'show_issue_date', __( 'Show the issue date', 'newsletter-wp-plugin' ), ! empty( $settings['show_issue_date'] ) );

		self::text_row(
			'default_period_days',
			__( 'Default period length', 'newsletter-wp-plugin' ),
			(string) $settings['default_period_days'],
			'number',
			__( 'Days used to prefill the period end date on new issues.', 'newsletter-wp-plugin' )
		);

		self::text_row(
			'date_format',
			__( 'Date format', 'newsletter-wp-plugin' ),
			(string) $settings['date_format'],
			'text',
			__( 'PHP date format, for example j.n.Y.', 'newsletter-wp-plugin' )
		);

		self::text_row(
			'end_date_separator',
			__( 'Date range separator', 'newsletter-wp-plugin' ),
			(string) $settings['end_date_separator'],
			'text',
			''
		);

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Interface strings', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Leave a field empty to use the next language in the order, or the built-in text.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<table class="form-table nlwp-string-table" role="presentation"><thead><tr><th>' . esc_html__( 'String', 'newsletter-wp-plugin' ) . '</th>';
		foreach ( $settings['languages'] as $language ) {
			echo '<th><span title="' . esc_attr( $language['label'] ) . '">' . esc_html( $language['short'] ) . '</span></th>';
		}
		echo '</tr></thead><tbody>';

		$labels = array(
			'attachment_label'    => __( 'Attachment link text', 'newsletter-wp-plugin' ),
			'empty_text'          => __( 'Empty newsletter text', 'newsletter-wp-plugin' ),
			'fixed_title'         => __( 'Fixed newsletter title', 'newsletter-wp-plugin' ),
			'issue_date_label'    => __( 'Issue date label', 'newsletter-wp-plugin' ),
			'uncategorized_label' => __( 'Uncategorized events label', 'newsletter-wp-plugin' ),
		);

		foreach ( $labels as $key => $label ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '<div class="nlwp-string-key"><code>' . esc_html( $key ) . '</code></div></th>';
			foreach ( $settings['languages'] as $language ) {
				$code  = $language['code'];
				$value = isset( $settings['strings'][ $key ][ $code ] ) ? (string) $settings['strings'][ $key ][ $code ] : '';
				echo '<td>';
				if ( 'empty_text' === $key ) {
					echo '<textarea rows="2" class="large-text" name="' . esc_attr( Settings::OPTION . '[strings][' . $key . '][' . $code . ']' ) . '">' . esc_textarea( $value ) . '</textarea>';
				} else {
					echo '<input type="text" class="regular-text" name="' . esc_attr( Settings::OPTION . '[strings][' . $key . '][' . $code . ']' ) . '" value="' . esc_attr( $value ) . '">';
				}
				echo '</td>';
			}
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Languages panel.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function panel_languages( array $settings ): void {
		echo '<h2>' . esc_html__( 'Languages', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Drag to set the language order. The top enabled language is used when no language is requested, and missing text falls back down the list. Clear the code, name and locale fields in a row to remove that language.', 'newsletter-wp-plugin' ) . '</p>';

		echo '<table class="widefat striped nlwp-language-table" id="nlwp-languages"><thead><tr>';
		echo '<th class="nlwp-drag-column"><span class="screen-reader-text">' . esc_html__( 'Order', 'newsletter-wp-plugin' ) . '</span></th>';
		echo '<th>' . esc_html__( 'Code', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Name', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Short label', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Locale', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Direction', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Date format', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Enabled', 'newsletter-wp-plugin' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $settings['languages'] as $index => $language ) {
			$base       = Settings::OPTION . '[languages][' . (int) $index . ']';
			$drag_label = sprintf(
				/* translators: %s: language name. */
				__( 'Reorder %s. Drag, or use the up and down arrow keys.', 'newsletter-wp-plugin' ),
				(string) $language['label']
			);
			echo '<tr class="nlwp-language-row">';
			echo '<td class="nlwp-drag-column"><span class="nlwp-drag-handle dashicons dashicons-menu" role="button" tabindex="0" aria-keyshortcuts="ArrowUp ArrowDown" aria-label="' . esc_attr( $drag_label ) . '" title="' . esc_attr__( 'Drag to reorder', 'newsletter-wp-plugin' ) . '"></span></td>';
			echo '<td><input type="text" class="small-text" name="' . esc_attr( $base . '[code]' ) . '" value="' . esc_attr( $language['code'] ) . '" required></td>';
			echo '<td><input type="text" class="regular-text" name="' . esc_attr( $base . '[label]' ) . '" value="' . esc_attr( $language['label'] ) . '"></td>';
			echo '<td><input type="text" class="small-text" name="' . esc_attr( $base . '[short]' ) . '" value="' . esc_attr( $language['short'] ) . '"></td>';
			echo '<td><input type="text" class="regular-text" name="' . esc_attr( $base . '[locale]' ) . '" value="' . esc_attr( $language['locale'] ) . '" placeholder="en_US"></td>';
			echo '<td><select name="' . esc_attr( $base . '[dir]' ) . '"><option value="ltr"' . selected( $language['dir'], 'ltr', false ) . '>ltr</option><option value="rtl"' . selected( $language['dir'], 'rtl', false ) . '>rtl</option></select></td>';
			echo '<td><input type="text" class="regular-text" name="' . esc_attr( $base . '[date_format]' ) . '" value="' . esc_attr( $language['date_format'] ) . '" placeholder="' . esc_attr( $settings['date_format'] ) . '"></td>';
			echo '<td><input type="checkbox" name="' . esc_attr( $base . '[enabled]' ) . '" value="1"' . checked( ! empty( $language['enabled'] ), true, false ) . '></td>';
			echo '</tr>';
		}

		$next = count( $settings['languages'] );
		echo '<tr class="nlwp-language-new">';
		echo '<td class="nlwp-drag-column"></td>';
		echo '<td><input type="text" class="small-text" name="' . esc_attr( Settings::OPTION . '[languages][' . $next . '][code]' ) . '" placeholder="fi"></td>';
		echo '<td><input type="text" class="regular-text" name="' . esc_attr( Settings::OPTION . '[languages][' . $next . '][label]' ) . '" placeholder="' . esc_attr__( 'Language name', 'newsletter-wp-plugin' ) . '"></td>';
		echo '<td><input type="text" class="small-text" name="' . esc_attr( Settings::OPTION . '[languages][' . $next . '][short]' ) . '" placeholder="FI"></td>';
		echo '<td><input type="text" class="regular-text" name="' . esc_attr( Settings::OPTION . '[languages][' . $next . '][locale]' ) . '" placeholder="fi_FI"></td>';
		echo '<td><select name="' . esc_attr( Settings::OPTION . '[languages][' . $next . '][dir]' ) . '"><option value="ltr">ltr</option><option value="rtl">rtl</option></select></td>';
		echo '<td><input type="text" class="regular-text" name="' . esc_attr( Settings::OPTION . '[languages][' . $next . '][date_format]' ) . '"></td>';
		echo '<td><input type="checkbox" name="' . esc_attr( Settings::OPTION . '[languages][' . $next . '][enabled]' ) . '" value="1"></td>';
		echo '</tr>';
		echo '</tbody></table>';

		echo '<table class="form-table" role="presentation" style="margin-top:1.5rem"><tbody>';

		self::select_row(
			'display_mode',
			__( 'Display mode', 'newsletter-wp-plugin' ),
			$settings['display_mode'],
			array(
				'site'    => __( 'Site language', 'newsletter-wp-plugin' ),
				'stacked' => __( 'All languages, back to back', 'newsletter-wp-plugin' ),
			),
			__( 'Site language shows only the active language. Back to back shows every configured language together.', 'newsletter-wp-plugin' )
		);

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Per-field display mode', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Inherit uses the global display mode above.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';

		$fields = array(
			'category_labels'    => __( 'Category labels', 'newsletter-wp-plugin' ),
			'event_titles'       => __( 'Event titles', 'newsletter-wp-plugin' ),
			'event_descriptions' => __( 'Event descriptions', 'newsletter-wp-plugin' ),
			'issue_title'        => __( 'Issue title', 'newsletter-wp-plugin' ),
			'issue_intro'        => __( 'Issue introduction', 'newsletter-wp-plugin' ),
			'ui_strings'         => __( 'Interface strings', 'newsletter-wp-plugin' ),
		);

		$mode_options = array(
			'inherit' => __( 'Inherit', 'newsletter-wp-plugin' ),
			'site'    => __( 'Site language', 'newsletter-wp-plugin' ),
			'stacked' => __( 'Back to back', 'newsletter-wp-plugin' ),
		);

		foreach ( $fields as $key => $label ) {
			$value = isset( $settings['field_modes'][ $key ] ) ? $settings['field_modes'][ $key ] : 'inherit';
			self::select_row( 'field_modes[' . $key . ']', $label, $value, $mode_options, '' );
		}

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Back-to-back formatting', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		self::select_row( 'stacked[title_layout]', __( 'Title layout', 'newsletter-wp-plugin' ), $settings['stacked']['title_layout'], array( 'inline' => __( 'Inline', 'newsletter-wp-plugin' ), 'block' => __( 'Own line per language', 'newsletter-wp-plugin' ) ), '' );
		self::text_row( 'stacked[separator]', __( 'Title separator', 'newsletter-wp-plugin' ), (string) $settings['stacked']['separator'], 'text', '' );

		$desc = isset( $settings['stacked']['description_separator'] ) ? $settings['stacked']['description_separator'] : 'none';
		self::select_row( 'stacked[description_separator]', __( 'Description separator', 'newsletter-wp-plugin' ), $desc, array( 'none' => __( 'No separator', 'newsletter-wp-plugin' ), 'line' => __( 'Horizontal line', 'newsletter-wp-plugin' ) ), '' );

		self::checkbox_row( 'hide_untranslated_events', __( 'Hide events without a translation for the active language', 'newsletter-wp-plugin' ), ! empty( $settings['hide_untranslated_events'] ) );

		echo '</tbody></table>';
	}

	/**
	 * Layout panel.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function panel_layout( array $settings ): void {
		echo '<table class="form-table nlwp-compact-table" role="presentation"><tbody>';

		self::control_group_row(
			__( 'Style', 'newsletter-wp-plugin' ),
			array(
				array( 'select', 'layout_style', '', $settings['layout_style'], array( 'classic' => __( 'Classic (flat list)', 'newsletter-wp-plugin' ), 'cards' => __( 'Cards', 'newsletter-wp-plugin' ) ) ),
			)
		);

		self::control_group_row(
			__( 'Numbering', 'newsletter-wp-plugin' ),
			array(
				array( 'checkbox', 'show_numbers', __( 'Number events', 'newsletter-wp-plugin' ), ! empty( $settings['show_numbers'] ) ),
				array( 'select', 'numbering', '', $settings['numbering'], array( 'continuous' => __( 'Continuous across categories', 'newsletter-wp-plugin' ), 'per_category' => __( 'Restart for each category', 'newsletter-wp-plugin' ) ) ),
			)
		);

		self::control_group_row(
			__( 'Categories', 'newsletter-wp-plugin' ),
			array(
				array( 'checkbox', 'show_categories', __( 'Show headings', 'newsletter-wp-plugin' ), ! empty( $settings['show_categories'] ) ),
				array( 'checkbox', 'show_empty_categories', __( 'Show empty categories', 'newsletter-wp-plugin' ), ! empty( $settings['show_empty_categories'] ) ),
				array( 'select', 'category_heading_tag', __( 'Heading tag', 'newsletter-wp-plugin' ), $settings['category_heading_tag'], self::heading_tags() ),
			)
		);

		self::control_group_row(
			__( 'Accordion', 'newsletter-wp-plugin' ),
			array(
				array( 'checkbox', 'accordion', __( 'Collapse events', 'newsletter-wp-plugin' ), ! empty( $settings['accordion'] ) ),
				array( 'checkbox', 'open_first', __( 'Open the first event', 'newsletter-wp-plugin' ), ! empty( $settings['open_first'] ) ),
				array( 'checkbox', 'open_all', __( 'Open all events', 'newsletter-wp-plugin' ), ! empty( $settings['open_all'] ) ),
				array( 'checkbox', 'exclusive_accordion', __( 'Only one open at a time', 'newsletter-wp-plugin' ), ! empty( $settings['exclusive_accordion'] ) ),
			)
		);

		self::control_group_row(
			__( 'Dates', 'newsletter-wp-plugin' ),
			array(
				array( 'checkbox', 'show_dates', __( 'Show event dates', 'newsletter-wp-plugin' ), ! empty( $settings['show_dates'] ) ),
				array( 'checkbox', 'show_end_dates', __( 'Show end dates', 'newsletter-wp-plugin' ), ! empty( $settings['show_end_dates'] ) ),
			)
		);

		self::control_group_row(
			__( 'Attachments', 'newsletter-wp-plugin' ),
			array(
				array( 'checkbox', 'show_attachments', __( 'Show attachments', 'newsletter-wp-plugin' ), ! empty( $settings['show_attachments'] ) ),
				array( 'checkbox', 'attachment_new_tab', __( 'Open in a new tab', 'newsletter-wp-plugin' ), ! empty( $settings['attachment_new_tab'] ) ),
				array( 'select', 'attachment_style', __( 'Style', 'newsletter-wp-plugin' ), $settings['attachment_style'], array( 'link' => __( 'Text link', 'newsletter-wp-plugin' ), 'button' => __( 'Button', 'newsletter-wp-plugin' ) ) ),
			)
		);

		self::control_group_row(
			__( 'Links', 'newsletter-wp-plugin' ),
			array(
				array( 'checkbox', 'autolink', __( 'Automatically link URLs in descriptions', 'newsletter-wp-plugin' ), ! empty( $settings['autolink'] ) ),
			)
		);

		echo '</tbody></table>';
	}

	/**
	 * Appearance panel.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function panel_appearance( array $settings ): void {
		$appearance = $settings['appearance'];

		echo '<h2>' . esc_html__( 'Theme', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';

		self::select_row(
			'appearance[preset]',
			__( 'Color preset', 'newsletter-wp-plugin' ),
			$appearance['preset'],
			array(
				'light'  => __( 'Light', 'newsletter-wp-plugin' ),
				'dark'   => __( 'Dark', 'newsletter-wp-plugin' ),
				'custom' => __( 'Custom colors', 'newsletter-wp-plugin' ),
			),
			''
		);

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Colors', 'newsletter-wp-plugin' ) . '</h3>';
		echo '<table class="form-table nlwp-color-table" role="presentation"><tbody>';

		$color_labels = array(
			'background' => __( 'Newsletter background', 'newsletter-wp-plugin' ),
			'surface'    => __( 'Cards and summaries', 'newsletter-wp-plugin' ),
			'text'       => __( 'Body text', 'newsletter-wp-plugin' ),
			'muted'      => __( 'Muted text', 'newsletter-wp-plugin' ),
			'accent'     => __( 'Accent', 'newsletter-wp-plugin' ),
			'border'     => __( 'Borders', 'newsletter-wp-plugin' ),
			'heading'    => __( 'Headings', 'newsletter-wp-plugin' ),
		);

		foreach ( $color_labels as $key => $label ) {
			$value = isset( $appearance['colors'][ $key ] ) ? $appearance['colors'][ $key ] : '';
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
			echo '<input type="color" name="' . esc_attr( Settings::OPTION . '[appearance][colors][' . $key . ']' ) . '" value="' . esc_attr( $value ) . '"> ';
			echo '<code>' . esc_html( $value ) . '</code>';
			echo '</td></tr>';
		}

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Typography and spacing', 'newsletter-wp-plugin' ) . '</h3>';
		echo '<table class="form-table" role="presentation"><tbody>';

		self::text_row( 'appearance[font_family]', __( 'Font family', 'newsletter-wp-plugin' ), (string) $appearance['font_family'], 'text', __( 'Any CSS font-family value, or inherit.', 'newsletter-wp-plugin' ) );
		self::text_row( 'appearance[font_size]', __( 'Base font size', 'newsletter-wp-plugin' ), (string) $appearance['font_size'], 'text', __( 'For example 16px.', 'newsletter-wp-plugin' ) );
		self::text_row( 'appearance[max_width]', __( 'Maximum width', 'newsletter-wp-plugin' ), (string) $appearance['max_width'], 'text', '' );
		self::text_row( 'appearance[border_radius]', __( 'Border radius', 'newsletter-wp-plugin' ), (string) $appearance['border_radius'], 'text', '' );
		self::text_row( 'appearance[gap]', __( 'Spacing between events', 'newsletter-wp-plugin' ), (string) $appearance['gap'], 'text', '' );

		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Logo', 'newsletter-wp-plugin' ) . '</h3>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Logo image', 'newsletter-wp-plugin' ) . '</th><td>';
		nlwp_admin_media_field( Settings::OPTION . '[appearance][logo_id]', (int) $appearance['logo_id'], '' );
		echo '</td></tr>';
		self::text_row( 'appearance[logo_size]', __( 'Logo width', 'newsletter-wp-plugin' ), (string) $appearance['logo_size'], 'text', '' );
		self::select_row( 'appearance[logo_align]', __( 'Logo alignment', 'newsletter-wp-plugin' ), $appearance['logo_align'], array( 'left' => __( 'Left', 'newsletter-wp-plugin' ), 'center' => __( 'Center', 'newsletter-wp-plugin' ), 'right' => __( 'Right', 'newsletter-wp-plugin' ) ), '' );
		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Custom CSS', 'newsletter-wp-plugin' ) . '</h3>';
		echo '<p><textarea rows="8" class="large-text code" name="' . esc_attr( Settings::OPTION . '[appearance][custom_css]' ) . '">' . esc_textarea( (string) $appearance['custom_css'] ) . '</textarea></p>';
	}

	/**
	 * Email panel.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function panel_email( array $settings ): void {
		$email      = $settings['email'];
		$formatting = Email_Renderer::settings_formatting( $settings );

		echo Mail_Status::notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<h2>' . esc_html__( 'Delivery', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<table class="form-table nlwp-compact-table" role="presentation"><tbody>';

		self::control_group_row(
			__( 'Sender', 'newsletter-wp-plugin' ),
			array(
				array( 'text', 'email[from_name]', __( 'Name', 'newsletter-wp-plugin' ), (string) $email['from_name'], __( 'WordPress default', 'newsletter-wp-plugin' ) ),
				array( 'text', 'email[from_email]', __( 'Email', 'newsletter-wp-plugin' ), (string) $email['from_email'], '', 'email' ),
				array( 'text', 'email[reply_to]', __( 'Reply-To', 'newsletter-wp-plugin' ), (string) $email['reply_to'], '', 'email' ),
			),
			__( 'Use a sender address your mail provider allows.', 'newsletter-wp-plugin' )
		);

		self::control_group_row(
			__( 'Format', 'newsletter-wp-plugin' ),
			array(
				array( 'select', 'email[format]', '', (string) $email['format'], array( 'plain' => __( 'Plain text', 'newsletter-wp-plugin' ), 'html' => __( 'Minimal HTML', 'newsletter-wp-plugin' ) ) ),
			)
		);

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Default composition', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'These defaults prefill each issue. They can be changed per issue on the Email screen.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<table class="form-table nlwp-compact-table" role="presentation"><tbody>';

		Admin_Fields::language_order_row( __( 'Languages', 'newsletter-wp-plugin' ), self::field_name( 'email[formatting][languages]' ), $settings['languages'], $formatting['languages'] );
		self::composition_rows( $formatting, static function ( string $name ): string {
			return self::field_name( 'email[formatting][' . $name . ']' );
		} );

		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Branding', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Permanent content added to every email. The header is a branding band (logo, text, colours) at the top of HTML emails. The footer, such as contact details, allows HTML and plain-text emails get a text version. Use the issue introduction for issue-specific text.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<table class="form-table nlwp-compact-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Header', 'newsletter-wp-plugin' ) . '</th><td>';
		Admin_Fields::header_fields( self::field_name( 'email[header]' ), (array) $email['header'] );
		echo '<details class="nlwp-header-preview" data-nonce="' . esc_attr( wp_create_nonce( 'nlwp_header_preview' ) ) . '">';
		echo '<summary>' . esc_html__( 'Preview', 'newsletter-wp-plugin' ) . ' <span class="nlwp-header-preview-status" role="status" aria-live="polite"></span></summary>';
		// Sandboxed like the email preview: no scripts, no same-origin access.
		echo '<iframe class="nlwp-header-preview-frame" title="' . esc_attr__( 'Header preview', 'newsletter-wp-plugin' ) . '" sandbox="allow-popups allow-popups-to-escape-sandbox" srcdoc=""></iframe>';
		echo '</details>';
		echo '</td></tr>';
		Admin_Fields::textarea_row( __( 'Footer', 'newsletter-wp-plugin' ), self::field_name( 'email[footer]' ), (string) $email['footer'] );
		echo '</tbody></table>';

		echo '<p><a class="button" href="' . esc_url( Admin_Email::url() ) . '">' . esc_html__( 'Compose and send an issue', 'newsletter-wp-plugin' ) . '</a></p>';
	}

	/**
	 * Shared composition rows (event list, titles, descriptions).
	 *
	 * @param array    $formatting Formatting values.
	 * @param callable $name       Maps a formatting key to a full field name.
	 * @return void
	 */
	public static function composition_rows( array $formatting, callable $name ): void {
		Admin_Fields::group_row(
			__( 'Event list', 'newsletter-wp-plugin' ),
			array(
				array( 'checkbox', $name( 'show_toc' ), __( 'Show a numbered list of events at the top', 'newsletter-wp-plugin' ), ! empty( $formatting['show_toc'] ), true ),
			)
		);

		Admin_Fields::group_row(
			__( 'Titles', 'newsletter-wp-plugin' ),
			array(
				array( 'select', $name( 'title_layout' ), __( 'Layout', 'newsletter-wp-plugin' ), (string) $formatting['title_layout'], array( 'inline' => __( 'Inline', 'newsletter-wp-plugin' ), 'block' => __( 'Own line per language', 'newsletter-wp-plugin' ) ) ),
				array( 'text', $name( 'title_separator' ), __( 'Separator', 'newsletter-wp-plugin' ), (string) $formatting['title_separator'] ),
			),
			__( 'Applies to the issue title, category labels and event titles.', 'newsletter-wp-plugin' )
		);

		Admin_Fields::group_row(
			__( 'Descriptions', 'newsletter-wp-plugin' ),
			array(
				array( 'select', $name( 'description_separator' ), __( 'Separator', 'newsletter-wp-plugin' ), (string) $formatting['description_separator'], array( 'none' => __( 'Blank line', 'newsletter-wp-plugin' ), 'line' => __( 'Horizontal line', 'newsletter-wp-plugin' ), 'custom' => __( 'Custom', 'newsletter-wp-plugin' ) ) ),
				array( 'text', $name( 'description_custom_separator' ), __( 'Custom', 'newsletter-wp-plugin' ), (string) $formatting['description_custom_separator'] ),
			),
			__( 'Applies to the issue introduction and event descriptions.', 'newsletter-wp-plugin' )
		);
	}

	/**
	 * Advanced panel.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function panel_advanced( array $settings ): void {
		echo '<h2>' . esc_html__( 'Data', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		self::checkbox_row( 'delete_data_on_uninstall', __( 'Delete all newsletter data when the plugin is uninstalled', 'newsletter-wp-plugin' ), ! empty( $settings['delete_data_on_uninstall'] ) );
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Issues, events, categories and settings are removed permanently when this option is enabled and the plugin is deleted.', 'newsletter-wp-plugin' ) . '</p>';

		echo '<h2>' . esc_html__( 'Shortcode and block', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p>' . esc_html__( 'Place a newsletter with the shortcode below or with the Newsletter block.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<p><code>[nlwp_newsletter]</code></p>';
		echo '<p class="description">' . esc_html__( 'Optional attributes: issue_id, language, display_mode, show_title, show_intro, class.', 'newsletter-wp-plugin' ) . '</p>';
	}

	/**
	 * Category editor panel.
	 *
	 * @param array $settings Current settings.
	 * @return void
	 */
	private static function render_categories( array $settings ): void {
		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::TAXONOMY,
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			echo '<p>' . esc_html( $terms->get_error_message() ) . '</p>';
			return;
		}

		$terms = Issue_Selection::sort_terms( $terms );

		echo '<p>' . esc_html__( 'Control the order of categories, hide categories from the newsletter, and translate category labels.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Drag the handle to reorder categories, or edit the order number directly. Lower numbers appear first.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nlwp_save_categories">';
		wp_nonce_field( 'nlwp_save_categories' );

		echo '<table class="widefat striped nlwp-category-table"><thead><tr>';
		echo '<th class="nlwp-drag-column"><span class="screen-reader-text">' . esc_html__( 'Reorder', 'newsletter-wp-plugin' ) . '</span></th>';
		echo '<th>' . esc_html__( 'Admin name', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Slug', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Order', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Visible', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Events', 'newsletter-wp-plugin' ) . '</th>';
		foreach ( $settings['languages'] as $language ) {
			echo '<th><span title="' . esc_attr( $language['label'] ) . '">' . esc_html( $language['short'] ) . '</span></th>';
		}
		echo '<th><span class="screen-reader-text">' . esc_html__( 'Actions', 'newsletter-wp-plugin' ) . '</span></th>';
		echo '</tr></thead><tbody>';

		foreach ( $terms as $term ) {
			$order   = (int) get_term_meta( $term->term_id, '_nlwp_order', true );
			$enabled = get_term_meta( $term->term_id, '_nlwp_enabled', true );
			$enabled = '' === $enabled ? true : (bool) $enabled;
			$labels  = get_term_meta( $term->term_id, '_nlwp_label_translations', true );
			$labels  = is_array( $labels ) ? $labels : array();
			$count   = count( self::category_event_ids( (int) $term->term_id ) );

			$drag_label = sprintf(
				/* translators: %s: category name. */
				__( 'Reorder %s. Drag, or use the up and down arrow keys.', 'newsletter-wp-plugin' ),
				$term->name
			);

			echo '<tr class="nlwp-category-row">';
			echo '<td class="nlwp-drag-cell"><span class="nlwp-drag-handle dashicons dashicons-menu" role="button" tabindex="0" aria-keyshortcuts="ArrowUp ArrowDown" aria-label="' . esc_attr( $drag_label ) . '" title="' . esc_attr__( 'Drag to reorder', 'newsletter-wp-plugin' ) . '"></span></td>';
			echo '<td><strong>' . esc_html( $term->name ) . '</strong></td>';
			echo '<td><code>' . esc_html( $term->slug ) . '</code></td>';
			echo '<td><input type="number" class="small-text nlwp-order-input" min="0" step="1" name="nlwp_order[' . (int) $term->term_id . ']" value="' . esc_attr( (string) $order ) . '"></td>';
			echo '<td><input type="checkbox" name="nlwp_enabled[' . (int) $term->term_id . ']" value="1"' . checked( $enabled, true, false ) . '></td>';
			echo '<td class="nlwp-category-count">' . esc_html( number_format_i18n( $count ) ) . '</td>';

			foreach ( $settings['languages'] as $language ) {
				$code  = $language['code'];
				$value = isset( $labels[ $code ] ) ? (string) $labels[ $code ] : '';
				echo '<td><input type="text" class="regular-text" placeholder="' . esc_attr( $term->name ) . '" name="nlwp_labels[' . (int) $term->term_id . '][' . esc_attr( $code ) . ']" value="' . esc_attr( $value ) . '"></td>';
			}
			echo '<td><button type="button" class="button-link button-link-delete nlwp-category-delete" data-term-id="' . (int) $term->term_id . '" data-name="' . esc_attr( $term->name ) . '" data-count="' . (int) $count . '">' . esc_html__( 'Delete', 'newsletter-wp-plugin' ) . '</button></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		submit_button( __( 'Save categories', 'newsletter-wp-plugin' ) );
		echo '</form>';

		self::render_delete_dialog( $terms );

		echo '<p class="description">' . esc_html__( 'Labels are shown per language. An empty label falls back to the next language in the order, then to the admin name.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=' . Taxonomy::TAXONOMY . '&post_type=' . Post_Types::EVENT ) ) . '">' . esc_html__( 'Add or rename categories', 'newsletter-wp-plugin' ) . '</a></p>';
	}

	/**
	 * Event IDs in a category, in any status except auto-draft.
	 *
	 * @param int $term_id Term ID.
	 * @return int[]
	 */
	public static function category_event_ids( int $term_id ): array {
		$statuses = array_values( array_diff( array_keys( get_post_stati() ), array( 'auto-draft', 'inherit' ) ) );

		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => Post_Types::EVENT,
					'post_status'      => $statuses,
					'posts_per_page'   => -1,
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => true,
					'tax_query'        => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
						array(
							'taxonomy'         => Taxonomy::TAXONOMY,
							'field'            => 'term_id',
							'terms'            => $term_id,
							'include_children' => false,
						),
					),
				)
			)
		);
	}

	/**
	 * Delete confirmation dialog for the categories tab.
	 *
	 * @param \WP_Term[] $terms Categories.
	 * @return void
	 */
	private static function render_delete_dialog( array $terms ): void {
		/* translators: %s: category name. */
		$msg_empty = __( 'Delete the category “%s”?', 'newsletter-wp-plugin' );
		/* translators: 1: category name, 2: number of events. */
		$msg_one = __( '“%1$s” has %2$s event. Move it to:', 'newsletter-wp-plugin' );
		/* translators: 1: category name, 2: number of events. */
		$msg_many = __( '“%1$s” has %2$s events. Move them to:', 'newsletter-wp-plugin' );

		echo '<dialog id="nlwp-category-delete-dialog" class="nlwp-dialog" data-msg-empty="' . esc_attr( $msg_empty ) . '" data-msg-one="' . esc_attr( $msg_one ) . '" data-msg-many="' . esc_attr( $msg_many ) . '">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nlwp_delete_category">';
		wp_nonce_field( 'nlwp_delete_category' );
		echo '<input type="hidden" name="term_id" value="">';
		echo '<h2>' . esc_html__( 'Delete category', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="nlwp-dialog-message"></p>';
		echo '<p class="nlwp-dialog-target"><label class="screen-reader-text" for="nlwp-delete-target">' . esc_html__( 'Move events to', 'newsletter-wp-plugin' ) . '</label>';
		echo '<select id="nlwp-delete-target" name="target">';
		foreach ( $terms as $term ) {
			echo '<option value="' . (int) $term->term_id . '">' . esc_html( $term->name ) . '</option>';
		}
		echo '<option value="0">' . esc_html__( 'No category (shown under the Other heading)', 'newsletter-wp-plugin' ) . '</option>';
		echo '</select></p>';
		echo '<p class="nlwp-dialog-actions">';
		echo '<button type="button" class="button nlwp-dialog-cancel">' . esc_html__( 'Cancel', 'newsletter-wp-plugin' ) . '</button> ';
		echo '<button type="submit" class="button button-primary nlwp-button-danger">' . esc_html__( 'Delete category', 'newsletter-wp-plugin' ) . '</button>';
		echo '</p>';
		echo '</form>';
		echo '</dialog>';
	}

	/**
	 * Notice after deleting a category.
	 *
	 * @return void
	 */
	private static function category_delete_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['nlwp_delete_error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'The category could not be deleted.', 'newsletter-wp-plugin' ) . '</p></div>';
			return;
		}
		if ( ! isset( $_GET['nlwp_deleted'] ) ) {
			return;
		}

		$name   = sanitize_text_field( wp_unslash( (string) $_GET['nlwp_deleted'] ) );
		$moved  = isset( $_GET['moved'] ) ? absint( $_GET['moved'] ) : 0;
		$target = isset( $_GET['target'] ) ? absint( $_GET['target'] ) : 0;
		// phpcs:enable

		/* translators: %s: category name. */
		$message = sprintf( __( 'Category “%s” deleted.', 'newsletter-wp-plugin' ), $name );
		if ( $moved ) {
			$term = $target ? get_term( $target, Taxonomy::TAXONOMY ) : null;
			if ( $term instanceof \WP_Term ) {
				/* translators: 1: number of events, 2: category name. */
				$message .= ' ' . sprintf( _n( '%1$s event moved to “%2$s”.', '%1$s events moved to “%2$s”.', $moved, 'newsletter-wp-plugin' ), number_format_i18n( $moved ), $term->name );
			} else {
				/* translators: %s: number of events. */
				$message .= ' ' . sprintf( _n( '%s event no longer has a category.', '%s events no longer have a category.', $moved, 'newsletter-wp-plugin' ), number_format_i18n( $moved ) );
			}
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Delete a category, moving its events to another category first.
	 *
	 * @return void
	 */
	public static function delete_category(): void {
		if ( ! current_user_can( 'manage_categories' ) ) {
			wp_die( esc_html__( 'You are not allowed to delete categories.', 'newsletter-wp-plugin' ) );
		}

		check_admin_referer( 'nlwp_delete_category' );

		$error   = add_query_arg( 'nlwp_delete_error', '1', self::url( 'categories' ) );
		$term_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
		$target  = isset( $_POST['target'] ) ? absint( $_POST['target'] ) : 0;
		$term    = $term_id ? get_term( $term_id, Taxonomy::TAXONOMY ) : null;

		if ( ! $term instanceof \WP_Term || $target === $term_id ) {
			wp_safe_redirect( $error );
			exit;
		}
		if ( $target && ! get_term( $target, Taxonomy::TAXONOMY ) instanceof \WP_Term ) {
			wp_safe_redirect( $error );
			exit;
		}

		$event_ids = self::category_event_ids( $term_id );
		if ( $target ) {
			foreach ( $event_ids as $event_id ) {
				wp_set_object_terms( $event_id, $target, Taxonomy::TAXONOMY, true );
			}
		}

		$deleted = wp_delete_term( $term_id, Taxonomy::TAXONOMY );
		if ( true !== $deleted ) {
			wp_safe_redirect( $error );
			exit;
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'nlwp_deleted' => rawurlencode( $term->name ),
					'moved'        => count( $event_ids ),
					'target'       => $target,
				),
				self::url( 'categories' )
			)
		);
		exit;
	}

	/**
	 * Save category settings.
	 *
	 * @return void
	 */
	public static function save_categories(): void {
		if ( ! current_user_can( 'manage_categories' ) ) {
			wp_die( esc_html__( 'You are not allowed to edit categories.', 'newsletter-wp-plugin' ) );
		}

		check_admin_referer( 'nlwp_save_categories' );

		$settings = Settings::get_settings();
		$orders   = isset( $_POST['nlwp_order'] ) ? (array) wp_unslash( $_POST['nlwp_order'] ) : array();
		$enabled  = isset( $_POST['nlwp_enabled'] ) ? (array) wp_unslash( $_POST['nlwp_enabled'] ) : array();
		$labels   = isset( $_POST['nlwp_labels'] ) ? (array) wp_unslash( $_POST['nlwp_labels'] ) : array();

		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term_id ) {
				$term_id = (int) $term_id;
				update_term_meta( $term_id, '_nlwp_order', isset( $orders[ $term_id ] ) ? absint( $orders[ $term_id ] ) : 0 );
				update_term_meta( $term_id, '_nlwp_enabled', ! empty( $enabled[ $term_id ] ) ? '1' : '0' );

				// Keep stored labels for languages that were not in the form.
				$term_labels = get_term_meta( $term_id, '_nlwp_label_translations', true );
				$term_labels = is_array( $term_labels ) ? $term_labels : array();
				$raw_labels  = isset( $labels[ $term_id ] ) && is_array( $labels[ $term_id ] ) ? $labels[ $term_id ] : array();
				foreach ( $settings['languages'] as $language ) {
					$code = $language['code'];
					if ( isset( $raw_labels[ $code ] ) ) {
						$term_labels[ $code ] = (string) $raw_labels[ $code ];
					}
				}
				update_term_meta( $term_id, '_nlwp_label_translations', wp_slash( Translations::sanitize_term_label_translations( $term_labels ) ) );
			}
		}

		wp_safe_redirect( add_query_arg( 'settings-updated', '1', self::url( 'categories' ) ) );
		exit;
	}

	/**
	 * Build a full option field name, expanding nested keys.
	 *
	 * @param string $name Option-relative field name.
	 * @return string
	 */
	private static function field_name( string $name ): string {
		$parts = preg_split( '/[\[\]]+/', $name, -1, PREG_SPLIT_NO_EMPTY );
		$parts = is_array( $parts ) ? $parts : array();
		return Settings::OPTION . '[' . implode( '][', $parts ) . ']';
	}

	/**
	 * Heading tag choices.
	 *
	 * @return array<string,string>
	 */
	private static function heading_tags(): array {
		$tags = array();
		for ( $i = 1; $i <= 6; $i++ ) {
			$tags[ 'h' . $i ] = 'h' . $i;
		}
		return $tags;
	}

	/**
	 * Render a text input row.
	 *
	 * @param string $name  Option-relative field name.
	 * @param string $label Field label.
	 * @param string $value Current value.
	 * @param string $type  Input type.
	 * @param string $help  Help text.
	 * @return void
	 */
	private static function text_row( string $name, string $label, string $value, string $type = 'text', string $help = '' ): void {
		echo '<tr><th scope="row"><label for="nlwp-' . esc_attr( sanitize_html_class( $name ) ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input type="' . esc_attr( $type ) . '" class="regular-text" id="nlwp-' . esc_attr( sanitize_html_class( $name ) ) . '" name="' . esc_attr( self::field_name( $name ) ) . '" value="' . esc_attr( $value ) . '">';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Render a select row.
	 *
	 * @param string $name    Option-relative field name.
	 * @param string $label   Field label.
	 * @param string $value   Current value.
	 * @param array  $options Choice map.
	 * @param string $help    Help text.
	 * @return void
	 */
	private static function select_row( string $name, string $label, string $value, array $options, string $help = '' ): void {
		echo '<tr><th scope="row"><label for="nlwp-' . esc_attr( sanitize_html_class( $name ) ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select id="nlwp-' . esc_attr( sanitize_html_class( $name ) ) . '" name="' . esc_attr( self::field_name( $name ) ) . '">';
		foreach ( $options as $key => $option_label ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( (string) $option_label ) . '</option>';
		}
		echo '</select>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Render a checkbox row.
	 *
	 * @param string $name    Option-relative field name.
	 * @param string $label   Field label.
	 * @param bool   $checked Whether checked.
	 * @return void
	 */
	private static function checkbox_row( string $name, string $label, bool $checked ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		echo '<input type="checkbox" id="nlwp-' . esc_attr( sanitize_html_class( $name ) ) . '" name="' . esc_attr( self::field_name( $name ) ) . '" value="1"' . checked( $checked, true, false ) . '>';
		echo '</td></tr>';
	}

	/**
	 * Render a row of related controls side by side.
	 *
	 * Each control is array( 'checkbox', name, label, checked ) or
	 * array( 'select', name, label, value, options ). An empty select label
	 * falls back to the row label for screen readers.
	 *
	 * @param string $label    Row label.
	 * @param array  $controls Controls.
	 * @return void
	 */
	private static function control_group_row( string $label, array $controls, string $help = '' ): void {
		foreach ( $controls as $i => $control ) {
			$controls[ $i ][1] = self::field_name( (string) $control[1] );
		}
		Admin_Fields::group_row( $label, $controls, $help );
	}

}
