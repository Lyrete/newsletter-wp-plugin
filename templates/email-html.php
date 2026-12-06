<?php
/**
 * Minimal HTML email template.
 *
 * Same layout as the plain-text email: an event list grouped by category at
 * the top, then every event as one numbered run separated by rules.
 *
 * @package NewsletterPublisher
 *
 * @var string $header
 * @var string $title
 * @var string $intro
 * @var array  $groups
 * @var string $footer
 * @var bool   $show_toc
 */

defined( 'ABSPATH' ) || exit;

$nlwp_heading = static function ( array $event, string $title_key, bool $bold_date ): string {
	$line = (string) $event[ $title_key ];
	if ( ! empty( $event['number'] ) ) {
		$line = esc_html( (string) $event['number'] ) . '. ' . $line;
	}
	if ( ! empty( $event['date'] ) ) {
		$line .= ' ' . ( $bold_date ? '<b>' . $event['date'] . '</b>' : $event['date'] );
	}
	return $line;
};

$blocks = array();

if ( '' !== $header ) {
	$blocks[] = '<div class="nlwp-email-header">' . $header . '</div>';
}
if ( '' !== $title ) {
	$blocks[] = '<h1>' . $title . '</h1>';
}
if ( '' !== $intro ) {
	$blocks[] = '<p>' . $intro . '</p>';
}

$has_events = false;
foreach ( $groups as $group ) {
	if ( ! empty( $group['events'] ) ) {
		$has_events = true;
		break;
	}
}

if ( $has_events && ! empty( $show_toc ) ) {
	$blocks[] = '<hr>';

	foreach ( $groups as $group ) {
		if ( empty( $group['events'] ) ) {
			continue;
		}
		if ( ! empty( $group['label'] ) ) {
			$blocks[] = '<p><b>' . $group['label'] . '</b></p>';
		}
		$lines = array();
		foreach ( $group['events'] as $event ) {
			$lines[] = $nlwp_heading( $event, 'toc_title', true );
		}
		$blocks[] = '<p>' . implode( '<br>', $lines ) . '</p>';
	}
}

if ( $has_events ) {
	$blocks[] = '<hr>';

	foreach ( $groups as $group ) {
		foreach ( $group['events'] as $event ) {
			$blocks[] = '<p><b>' . $nlwp_heading( $event, 'title', false ) . '</b></p>';

			if ( ! empty( $event['description'] ) ) {
				$blocks[] = '<p>' . $event['description'] . '</p>';
			}
			if ( ! empty( $event['attachment'] ) ) {
				$attachment = $event['attachment'];
				if ( ! empty( $attachment['image'] ) ) {
					$image    = $attachment['image'];
					$blocks[] = '<p><a href="' . esc_url( $attachment['url'] ) . '"><img src="' . esc_url( $image['src'] ) . '" alt="' . esc_attr( $image['alt'] ) . '" width="' . (int) $image['width'] . '" style="display:block;width:' . (int) $image['width'] . 'px;max-width:100%;height:auto;border:0"></a></p>';
				} else {
					$blocks[] = '<p>' . $attachment['label'] . ': <a href="' . esc_url( $attachment['url'] ) . '">' . $attachment['name'] . '</a></p>';
				}
			}

			$blocks[] = '<hr>';
		}
	}
}

if ( '' !== $footer ) {
	$blocks[] = '<div class="nlwp-email-footer">' . $footer . '</div>';
}

echo implode( "\n", $blocks ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
