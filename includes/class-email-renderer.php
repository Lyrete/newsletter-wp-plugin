<?php
/**
 * Newsletter email renderer.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Builds plain-text and minimal HTML email messages from newsletter issues.
 */
class Email_Renderer {

	const META_FORMATTING = '_nlwp_email_formatting';

	/**
	 * Default per-issue email formatting.
	 *
	 * @return array
	 */
	public static function default_formatting(): array {
		$defaults = Settings::defaults();
		return $defaults['email']['formatting'];
	}

	/**
	 * Global email formatting from settings.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	public static function settings_formatting( array $settings ): array {
		$formatting = isset( $settings['email']['formatting'] ) && is_array( $settings['email']['formatting'] )
			? $settings['email']['formatting']
			: array();

		return self::sanitize_formatting( $formatting, $settings );
	}

	/**
	 * Resolve the formatting used for an issue.
	 *
	 * @param int        $issue_id Issue ID.
	 * @param array|null $settings Settings.
	 * @return array
	 */
	public static function formatting( int $issue_id, ?array $settings = null ): array {
		$settings = null === $settings ? Settings::get_settings() : $settings;
		$base     = self::settings_formatting( $settings );
		$stored   = get_post_meta( $issue_id, self::META_FORMATTING, true );

		if ( is_array( $stored ) ) {
			$base = array_merge( $base, $stored );
		}

		return self::sanitize_formatting( $base, $settings );
	}

	/**
	 * Sanitize email formatting.
	 *
	 * @param mixed      $value    Raw formatting.
	 * @param array|null $settings Settings.
	 * @return array
	 */
	public static function sanitize_formatting( $value, ?array $settings = null ): array {
		$settings   = null === $settings ? Settings::get_settings() : $settings;
		$defaults   = self::default_formatting();
		$value      = is_array( $value ) ? $value : array();
		$codes      = self::configured_codes( $settings );
		$default    = self::default_code( $settings );
		$primary    = Languages::sanitize_code( (string) ( $value['primary_language'] ?? '' ) );
		$languages  = array();
		$raw_langs  = $value['languages'] ?? array();

		if ( is_string( $raw_langs ) ) {
			$raw_langs = preg_split( '/[\s,;]+/', $raw_langs );
		}
		$raw_langs = is_array( $raw_langs ) ? $raw_langs : array();

		foreach ( $raw_langs as $code ) {
			$code = Languages::sanitize_code( (string) $code );
			if ( '' !== $code && in_array( $code, $codes, true ) ) {
				$languages[] = $code;
			}
		}
		$languages = array_values( array_unique( $languages ) );

		// The first selected language is the primary language. With nothing
		// selected, fall back to a valid primary language or the site default.
		if ( ! empty( $languages ) ) {
			$primary = $languages[0];
		} else {
			if ( '' === $primary || ! in_array( $primary, $codes, true ) ) {
				$primary = $default;
			}
			$languages = array( $primary );
		}

		$title_layout = sanitize_key( (string) ( $value['title_layout'] ?? $defaults['title_layout'] ) );
		$desc_sep     = sanitize_key( (string) ( $value['description_separator'] ?? $defaults['description_separator'] ) );
		$title_sep    = isset( $value['title_separator'] ) ? nlwp_sanitize_separator( $value['title_separator'] ) : (string) $defaults['title_separator'];
		$custom_sep   = isset( $value['description_custom_separator'] ) ? sanitize_textarea_field( (string) $value['description_custom_separator'] ) : '';

		return array(
			'languages'                    => $languages,
			'primary_language'             => $primary,
			'title_layout'                 => in_array( $title_layout, array( 'inline', 'block' ), true ) ? $title_layout : 'inline',
			'title_separator'              => '' !== trim( $title_sep ) ? $title_sep : (string) $defaults['title_separator'],
			'description_separator'        => in_array( $desc_sep, array( 'none', 'line', 'custom' ), true ) ? $desc_sep : 'none',
			'description_custom_separator' => $custom_sep,
			'show_toc'                     => isset( $value['show_toc'] ) ? ! empty( $value['show_toc'] ) : ! empty( $defaults['show_toc'] ),
		);
	}

	/**
	 * Build a rendered email message.
	 *
	 * @param int        $issue_id Issue ID.
	 * @param string     $format   plain or html.
	 * @param array|null $settings Settings.
	 * @return array
	 */
	public static function message( int $issue_id, string $format = '', ?array $settings = null ): array {
		$settings = null === $settings ? Settings::get_settings() : $settings;
		$format   = in_array( $format, array( 'plain', 'html' ), true ) ? $format : self::format( $settings );
		$data     = self::build_data( $issue_id, $format, $settings );
		$body     = self::template( 'email-' . $format, $data );

		if ( 'html' === $format ) {
			$body = (string) apply_filters( 'nlwp_email_html', $body, $issue_id, $data, $settings );
		} else {
			$body = (string) apply_filters( 'nlwp_email_plain_text', $body, $issue_id, $data, $settings );
		}

		return array(
			'subject'     => $data['subject'],
			'body'        => $body,
			'format'      => $format,
			'attachments' => (array) apply_filters( 'nlwp_email_attachments', $data['files'], $issue_id, $settings ),
			/*
			 * Pictures to embed in an HTML email: image URL in the body => file.
			 * The body keeps the URLs (for the preview, copy and download);
			 * Email_Sender points them at the embedded copies when sending.
			 */
			'images'      => (array) apply_filters( 'nlwp_email_inline_images', $data['images'], $issue_id, $settings ),
		);
	}

	/**
	 * Export the rendered body in a format.
	 *
	 * @param int        $issue_id Issue ID.
	 * @param string     $format   plain or html.
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function export( int $issue_id, string $format, ?array $settings = null ): string {
		$message = self::message( $issue_id, $format, $settings );
		return $message['body'];
	}

	/**
	 * Build the email subject.
	 *
	 * @param int        $issue_id Issue ID.
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function subject( int $issue_id, ?array $settings = null ): string {
		$settings   = null === $settings ? Settings::get_settings() : $settings;
		$formatting = self::formatting( $issue_id, $settings );
		$subject    = trim( (string) get_post_meta( $issue_id, '_nlwp_email_subject', true ) );

		if ( '' === $subject ) {
			$subject = Content::to_plain( Translations::get_post_text( $issue_id, 'title', $formatting['primary_language'], false ) );
		}
		if ( '' === $subject ) {
			$subject = (string) get_bloginfo( 'name' );
		}
		if ( '' === $subject ) {
			$subject = __( 'Newsletter', 'newsletter-wp-plugin' );
		}

		return (string) apply_filters( 'nlwp_email_subject', $subject, $issue_id, $settings );
	}

	/**
	 * Build the data passed to the email templates.
	 *
	 * @param int    $issue_id Issue ID.
	 * @param string $format   plain or html.
	 * @param array  $settings Settings.
	 * @return array
	 */
	private static function build_data( int $issue_id, string $format, array $settings ): array {
		$formatting = self::formatting( $issue_id, $settings );
		$codes      = $formatting['languages'];
		$primary    = $formatting['primary_language'];
		$context    = Content::email_context( $codes, $primary );

		$title_items = Content::post_field_items( $issue_id, 'title', $codes, $primary, false, $settings );
		$intro_items = Content::post_field_items( $issue_id, 'intro', $codes, $primary, true, $settings );

		$groups = Content::build_groups( $issue_id, $context, $settings );

		// List lines at the top always keep each title on one line.
		$toc_formatting                 = $formatting;
		$toc_formatting['title_layout'] = 'inline';

		$data_groups = array();
		$files       = array();
		$images      = array();
		foreach ( $groups as $group ) {
			$events = array();
			foreach ( $group['events'] as $event ) {
				$attachment = null;
				if ( ! empty( $event['attachment'] ) ) {
					$image = self::email_image( $event['attachment']['image'] ?? null );

					// HTML emails embed the picture, so its file is not attached as well.
					if ( 'html' === $format && $image && '' !== $image['file'] ) {
						$images[ $image['src'] ] = $image['file'];
					} else {
						$file = self::attachment_file( (int) ( $event['attachment']['id'] ?? 0 ) );
						if ( '' !== $file ) {
							$files[ $file ] = $file;
						}
					}

					$attachment = array(
						'label' => self::compose_title_items( $event['attachment']['label_items'], $formatting, $format ),
						'name'  => self::clean_text( (string) ( $event['attachment']['name'] ?? '' ), $format ),
						'url'   => (string) ( $event['attachment']['url'] ?? '' ),
						'image' => $image,
					);
				}

				$events[] = array(
					'number'      => (int) $event['number'],
					'title'       => self::compose_title_items( $event['title_items'], $formatting, $format ),
					'toc_title'   => self::compose_title_items( $event['title_items'], $toc_formatting, $format ),
					'description' => self::compose_description_items( $event['description_items'], $formatting, $format ),
					'date'        => self::clean_text( self::date_text( $event['date'], $primary, $settings ), $format ),
					'attachment'  => $attachment,
				);
			}

			$data_groups[] = array(
				'label'  => self::compose_title_items( $group['label_items'], $formatting, $format ),
				'events' => $events,
			);
		}

		$header = self::branding( $issue_id, 'header', $format, $settings );
		$footer = self::branding( $issue_id, 'footer', $format, $settings );
		$title  = self::compose_title_items( $title_items, $formatting, $format );
		$intro  = self::compose_description_items( $intro_items, $formatting, $format );

		return array(
			'subject'    => self::subject( $issue_id, $settings ),
			'header'     => $header,
			'title'      => $title,
			'intro'      => $intro,
			'groups'     => $data_groups,
			'footer'     => $footer,
			'formatting' => $formatting,
			'show_toc'   => ! empty( $formatting['show_toc'] ),
			'site_name'  => (string) get_bloginfo( 'name' ),
			'files'      => array_values( $files ),
			'images'     => $images,
		);
	}

	/**
	 * Compose title-like items.
	 *
	 * @param array  $items      Content items.
	 * @param array  $formatting Formatting.
	 * @param string $format     plain or html.
	 * @return string
	 */
	private static function compose_title_items( array $items, array $formatting, string $format ): string {
		$items = self::dedupe_items( $items );
		if ( empty( $items ) ) {
			return '';
		}

		$parts = array();
		foreach ( $items as $item ) {
			$text = self::clean_text( (string) ( $item['text'] ?? '' ), $format );
			if ( '' === $text ) {
				continue;
			}

			$parts[] = $text;
		}

		if ( empty( $parts ) ) {
			return '';
		}

		if ( 'block' === $formatting['title_layout'] ) {
			return implode( 'html' === $format ? '<br>' : "\n", $parts );
		}

		$separator = (string) $formatting['title_separator'];
		return implode( 'html' === $format ? esc_html( $separator ) : $separator, $parts );
	}

	/**
	 * Compose description-like items.
	 *
	 * @param array  $items      Content items.
	 * @param array  $formatting Formatting.
	 * @param string $format     plain or html.
	 * @return string
	 */
	private static function compose_description_items( array $items, array $formatting, string $format ): string {
		$items = self::dedupe_items( $items );
		if ( empty( $items ) ) {
			return '';
		}

		$parts = array();
		foreach ( $items as $item ) {
			$text = self::clean_text( (string) ( $item['text'] ?? '' ), $format );
			if ( '' === $text ) {
				continue;
			}

			$parts[] = $text;
		}

		if ( empty( $parts ) ) {
			return '';
		}

		$separator = (string) $formatting['description_separator'];
		if ( 'custom' === $separator ) {
			$custom = (string) $formatting['description_custom_separator'];
			if ( '' === trim( $custom ) ) {
				$separator = 'none';
			} else {
				$glue = 'html' === $format
					? '<br><br>' . nl2br( esc_html( $custom ) ) . '<br><br>'
					: "\n\n" . $custom . "\n\n";
				return implode( $glue, $parts );
			}
		}

		if ( 'line' === $separator ) {
			$glue = 'html' === $format ? '<br><br><hr><br>' : "\n\n" . str_repeat( '-', 40 ) . "\n\n";
			return implode( $glue, $parts );
		}

		return implode( 'html' === $format ? '<br><br>' : "\n\n", $parts );
	}

	/**
	 * Convert raw text for a format.
	 *
	 * @param string $text   Raw text.
	 * @param string $format plain or html.
	 * @return string
	 */
	private static function clean_text( string $text, string $format ): string {
		$plain = Content::to_plain( $text );

		if ( 'html' === $format ) {
			$safe = esc_html( $plain );
			$safe = make_clickable( $safe );
			return nl2br( $safe );
		}

		return $plain;
	}

	/**
	 * Remove duplicate items by plain text.
	 *
	 * @param array $items Content items.
	 * @return array
	 */
	private static function dedupe_items( array $items ): array {
		$out  = array();
		$seen = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$key = Content::to_plain( (string) ( $item['text'] ?? '' ) );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $item;
		}

		return $out;
	}

	/**
	 * Path of an event's attachment file, for attaching it to the email.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string Empty when the file is missing.
	 */
	private static function attachment_file( int $attachment_id ): string {
		if ( ! $attachment_id ) {
			return '';
		}

		$file = get_attached_file( $attachment_id );
		return is_string( $file ) && is_readable( $file ) ? $file : '';
	}

	/**
	 * Picture for an HTML email: source, alt text and display width. Email
	 * columns are about 600px wide, so larger sizes are capped there.
	 *
	 * @param array|null $image Image data from Content.
	 * @return array|null
	 */
	private static function email_image( ?array $image ): ?array {
		if ( ! is_array( $image ) || empty( $image['src'] ) ) {
			return null;
		}

		$max   = (int) $image['max_width'];
		$width = min( $max ? $max : 600, 600 );
		if ( (int) $image['width'] > 0 ) {
			$width = min( $width, (int) $image['width'] );
		}

		return array(
			'src'   => (string) $image['src'],
			'alt'   => (string) $image['alt'],
			'width' => $width,
			'file'  => self::image_file( (int) ( $image['id'] ?? 0 ) ),
		);
	}

	/**
	 * Path of the 'large' image file (the one the src URL points to), or
	 * the original when there is no large size.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string Empty when the file is missing.
	 */
	private static function image_file( int $attachment_id ): string {
		$original = self::attachment_file( $attachment_id );
		if ( '' === $original ) {
			return '';
		}

		$large = image_get_intermediate_size( $attachment_id, 'large' );
		if ( is_array( $large ) && ! empty( $large['file'] ) ) {
			$path = trailingslashit( dirname( $original ) ) . wp_basename( (string) $large['file'] );
			if ( is_readable( $path ) ) {
				return $path;
			}
		}

		return $original;
	}

	/**
	 * Format an event date range.
	 *
	 * @param array|null $date     Date array.
	 * @param string     $lang     Language code.
	 * @param array      $settings Settings.
	 * @return string
	 */
	private static function date_text( ?array $date, string $lang, array $settings ): string {
		if ( empty( $date['start'] ) ) {
			return '';
		}

		$start = (string) $date['start'];
		$end   = isset( $date['end'] ) ? (string) $date['end'] : '';
		$text  = Content::format_date( $start, $lang, $settings );

		if ( ! empty( $settings['show_end_dates'] ) && '' !== $end && $end !== $start ) {
			$separator = isset( $settings['end_date_separator'] ) ? (string) $settings['end_date_separator'] : '–';
			$text     .= ' ' . $separator . ' ' . Content::format_date( $end, $lang, $settings );
		}

		return $text;
	}

	/**
	 * Raw branding HTML for an issue: the per-issue override when enabled,
	 * otherwise the global setting. An empty override removes it.
	 *
	 * @param int    $issue_id Issue ID.
	 * @param string $part     header or footer.
	 * @param array  $settings Settings.
	 * @return string
	 */
	public static function branding_source( int $issue_id, string $part, array $settings ): string {
		$part = 'footer' === $part ? 'footer' : 'header';

		if ( '1' === (string) get_post_meta( $issue_id, '_nlwp_email_' . $part . '_override', true ) ) {
			return (string) get_post_meta( $issue_id, '_nlwp_email_' . $part, true );
		}

		return (string) ( $settings['email'][ $part ] ?? '' );
	}

	/**
	 * Branding header or footer rendered for a format.
	 *
	 * @param int    $issue_id Issue ID.
	 * @param string $part     header or footer.
	 * @param string $format   plain or html.
	 * @param array  $settings Settings.
	 * @return string
	 */
	private static function branding( int $issue_id, string $part, string $format, array $settings ): string {
		$html = trim( wp_kses_post( self::branding_source( $issue_id, $part, $settings ) ) );
		if ( '' === $html ) {
			return '';
		}

		if ( 'html' === $format ) {
			// Text without block markup keeps its line breaks.
			return preg_match( '/<(p|div|br|table|ul|ol|h[1-6])\b/i', $html ) ? $html : nl2br( $html );
		}

		// Plain text: keep link targets visible and drop images.
		$text = preg_replace_callback(
			'/<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is',
			static function ( array $m ): string {
				$url   = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$label = trim( wp_strip_all_tags( $m[3] ) );
				return ( '' === $label || $label === $url ) ? $url : $label . ' (' . $url . ')';
			},
			$html
		);
		$text = preg_replace( '/<img\b[^>]*>/i', '', (string) $text );

		return Content::to_plain( (string) $text );
	}

	/**
	 * Email body format.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function format( array $settings ): string {
		$format = (string) ( $settings['email']['format'] ?? 'plain' );
		return in_array( $format, array( 'plain', 'html' ), true ) ? $format : 'plain';
	}

	/**
	 * Load an email template, allowing theme overrides.
	 *
	 * @param string $name Template name without extension.
	 * @param array  $data Template data.
	 * @return string
	 */
	public static function template( string $name, array $data ): string {
		$name = sanitize_file_name( $name );
		$file = locate_template( array( 'nlwp/' . $name . '.php' ) );

		if ( ! $file ) {
			$file = NLWP_DIR . 'templates/' . $name . '.php';
		}
		if ( ! is_readable( $file ) ) {
			return '';
		}

		extract( $data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

		ob_start();
		include $file;
		return (string) ob_get_clean();
	}

	/**
	 * Configured language codes.
	 *
	 * @param array $settings Settings.
	 * @return string[]
	 */
	private static function configured_codes( array $settings ): array {
		$codes = array();
		foreach ( (array) ( $settings['languages'] ?? array() ) as $language ) {
			if ( is_array( $language ) && ! empty( $language['code'] ) ) {
				$codes[] = (string) $language['code'];
			}
		}

		return array_values( array_unique( $codes ) );
	}

	/**
	 * Default language code: the first enabled language in the order.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function default_code( array $settings ): string {
		$languages = isset( $settings['languages'] ) && is_array( $settings['languages'] ) ? $settings['languages'] : array();
		foreach ( $languages as $language ) {
			$code = Languages::sanitize_code( (string) ( $language['code'] ?? '' ) );
			if ( '' !== $code && ! empty( $language['enabled'] ) ) {
				return $code;
			}
		}

		$codes = self::configured_codes( $settings );
		return ! empty( $codes ) ? $codes[0] : Languages::default_code();
	}
}
