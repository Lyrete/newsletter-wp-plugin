<?php
/**
 * Plain-text email template.
 *
 * Layout: header, title, date and intro; an event list grouped by category;
 * then every event as one numbered run, each followed by a divider; footer.
 *
 * @package NewsletterPublisher
 *
 * @var string $header
 * @var string $title
 * @var string $date
 * @var string $intro
 * @var array  $groups
 * @var string $footer
 * @var bool   $show_toc
 */

defined( 'ABSPATH' ) || exit;

$nlwp_section_divider = str_repeat( '-', 14 );
$nlwp_event_divider   = str_repeat( '-', 15 );

$nlwp_heading = static function ( array $event, string $title_key ): string {
	$line = (string) $event[ $title_key ];
	if ( ! empty( $event['number'] ) ) {
		$line = $event['number'] . '. ' . $line;
	}
	if ( ! empty( $event['date'] ) ) {
		$line .= ' ' . $event['date'];
	}
	return $line;
};

$blocks = array();

$top = array_filter( array( $title, $date ), 'strlen' );
foreach ( array( $header, implode( "\n", $top ), $intro ) as $piece ) {
	if ( '' !== $piece ) {
		$blocks[] = $piece;
	}
}

$has_events = false;
foreach ( $groups as $group ) {
	if ( ! empty( $group['events'] ) ) {
		$has_events = true;
		break;
	}
}

if ( $has_events && ! empty( $show_toc ) ) {
	$blocks[] = $nlwp_section_divider;

	foreach ( $groups as $group ) {
		if ( empty( $group['events'] ) ) {
			continue;
		}
		if ( ! empty( $group['label'] ) ) {
			$blocks[] = $group['label'];
		}
		$lines = array();
		foreach ( $group['events'] as $event ) {
			$lines[] = $nlwp_heading( $event, 'toc_title' );
		}
		$blocks[] = implode( "\n", $lines );
	}
}

if ( $has_events ) {
	$blocks[] = $nlwp_section_divider;

	foreach ( $groups as $group ) {
		foreach ( $group['events'] as $event ) {
			$blocks[] = $nlwp_heading( $event, 'title' );

			if ( ! empty( $event['description'] ) ) {
				$blocks[] = $event['description'];
			}
			if ( ! empty( $event['attachment'] ) ) {
				$attachment = $event['attachment'];
				$blocks[]   = $attachment['label'] . ': ' . $attachment['name'] . ' (' . $attachment['url'] . ')';
			}

			$blocks[] = $nlwp_event_divider;
		}
	}
}

if ( '' !== $footer ) {
	$blocks[] = $footer;
}

echo implode( "\n\n", $blocks ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
