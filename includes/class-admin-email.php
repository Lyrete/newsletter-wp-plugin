<?php
/**
 * Newsletter email admin screen.
 *
 * @package NewsletterPublisher
 */

namespace NLWP;

defined( 'ABSPATH' ) || exit;

/**
 * Provides the issue email list, compose form and send handlers.
 */
class Admin_Email {

	const PAGE  = 'nlwp-email';
	const NONCE = 'nlwp_email_nonce';

	/** Warn on the compose screen when attachments add up to more than this. */
	const ATTACHMENT_WARNING_BYTES = 10 * MB_IN_BYTES;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_nlwp_send_email', array( __CLASS__, 'handle' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
	}

	/**
	 * Register the email submenu.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Post_Types::ISSUE,
			__( 'Newsletter email', 'newsletter-wp-plugin' ),
			__( 'Email', 'newsletter-wp-plugin' ),
			'edit_posts',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Email screen URL.
	 *
	 * @param int $issue_id Issue ID.
	 * @return string
	 */
	public static function url( int $issue_id = 0 ): string {
		$args = array(
			'post_type' => Post_Types::ISSUE,
			'page'      => self::PAGE,
		);

		if ( $issue_id ) {
			$args['issue_id'] = $issue_id;
		}

		return add_query_arg( $args, admin_url( 'edit.php' ) );
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$issue_id = isset( $_GET['issue_id'] ) ? absint( $_GET['issue_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap nlwp-email">';
		echo '<h1>' . esc_html__( 'Newsletter email', 'newsletter-wp-plugin' ) . '</h1>';
		self::render_notice();

		if ( $issue_id ) {
			$issue = get_post( $issue_id );
			if ( ! $issue || Post_Types::ISSUE !== $issue->post_type ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Invalid newsletter issue.', 'newsletter-wp-plugin' ) . '</p></div>';
			} elseif ( ! current_user_can( 'edit_post', $issue_id ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'You are not allowed to edit this issue.', 'newsletter-wp-plugin' ) . '</p></div>';
			} else {
				self::render_compose( $issue );
			}
		} else {
			self::render_list();
		}

		echo '</div>';
	}

	/**
	 * Render the issue list.
	 *
	 * @return void
	 */
	private static function render_list(): void {
		echo self::smtp_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$issues = get_posts(
			array(
				'post_type'      => Post_Types::ISSUE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => -1,
				'no_found_rows'  => true,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( empty( $issues ) ) {
			echo '<p>' . esc_html__( 'No newsletter issues have been created yet.', 'newsletter-wp-plugin' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped nlwp-email-list"><thead><tr>';
		echo '<th>' . esc_html__( 'Issue', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Issue date', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Recipients', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Last sent', 'newsletter-wp-plugin' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'newsletter-wp-plugin' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $issues as $issue ) {
			$recipients = count( Email_Sender::recipients( $issue->ID ) );
			$last_send  = (string) get_post_meta( $issue->ID, '_nlwp_email_last_send', true );
			$issue_date = (string) get_post_meta( $issue->ID, '_nlwp_issue_date', true );

			echo '<tr>';
			echo '<td><strong>' . esc_html( get_the_title( $issue ) ) . '</strong></td>';
			echo '<td>' . esc_html( get_post_status_object( $issue->post_status )->label ?? $issue->post_status ) . '</td>';
			echo '<td>' . esc_html( $issue_date ) . '</td>';
			echo '<td>' . esc_html( (string) $recipients ) . '</td>';
			echo '<td>' . esc_html( '' !== $last_send ? $last_send : __( 'Not sent', 'newsletter-wp-plugin' ) ) . '</td>';
			echo '<td><a class="button button-small" href="' . esc_url( self::url( $issue->ID ) ) . '">' . esc_html__( 'Compose', 'newsletter-wp-plugin' ) . '</a></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * List the files that are attached to the email.
	 *
	 * @param string[] $files  File paths.
	 * @param string[] $images Pictures embedded in an HTML email.
	 * @return void
	 */
	private static function attachments_row( array $files, array $images = array() ): void {
		echo '<tr><th scope="row">' . esc_html__( 'Attachments', 'newsletter-wp-plugin' ) . '</th><td>';

		if ( empty( $files ) && empty( $images ) ) {
			echo '<p class="description">' . esc_html__( 'None. Files attached to the events in this issue are sent with the email.', 'newsletter-wp-plugin' ) . '</p>';
			echo '</td></tr>';
			return;
		}

		$total = 0;
		echo '<ul class="nlwp-email-attachments">';
		foreach ( $files as $file ) {
			$size   = (int) filesize( $file );
			$total += $size;
			echo '<li><code>' . esc_html( wp_basename( $file ) ) . '</code> (' . esc_html( size_format( $size ) ) . ')</li>';
		}
		foreach ( array_unique( $images ) as $file ) {
			$size   = (int) filesize( $file );
			$total += $size;
			echo '<li><code>' . esc_html( wp_basename( $file ) ) . '</code> (' . esc_html( size_format( $size ) ) . ', ' . esc_html__( 'picture in the email', 'newsletter-wp-plugin' ) . ')</li>';
		}
		echo '</ul>';

		echo '<p class="description">';
		echo esc_html(
			sprintf(
				/* translators: %s: total file size. */
				__( 'Files attached to the events in this issue are sent with the email. Total: %s.', 'newsletter-wp-plugin' ),
				size_format( $total )
			)
		);
		echo '</p>';

		if ( $total > self::ATTACHMENT_WARNING_BYTES ) {
			echo '<p class="nlwp-warning">' . esc_html__( 'Large emails may be rejected by mail servers, which commonly allow 10–25 MB including encoding overhead. Consider linking large files instead.', 'newsletter-wp-plugin' ) . '</p>';
		}

		echo '</td></tr>';
	}

	/**
	 * Render the compose form for an issue.
	 *
	 * @param \WP_Post $issue Issue post.
	 * @return void
	 */
	private static function render_compose( \WP_Post $issue ): void {
		$settings   = Settings::get_settings();
		$formatting = Email_Renderer::formatting( $issue->ID, $settings );
		$format     = Email_Renderer::format( $settings );
		$recipients = (string) get_post_meta( $issue->ID, '_nlwp_email_recipients', true );
		$subject    = (string) get_post_meta( $issue->ID, '_nlwp_email_subject', true );
		$last_send  = (string) get_post_meta( $issue->ID, '_nlwp_email_last_send', true );
		$last_test  = (string) get_post_meta( $issue->ID, '_nlwp_email_last_test', true );
		$plain      = Email_Renderer::message( $issue->ID, 'plain', $settings );
		$html       = Email_Renderer::message( $issue->ID, 'html', $settings );
		$languages  = Languages::all();

		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All issues', 'newsletter-wp-plugin' ) . '</a></p>';
		echo '<h2>' . esc_html( get_the_title( $issue ) ) . '</h2>';

		echo self::smtp_notice(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo '<p class="description">';
		echo esc_html__( 'The compose form saves the email settings and sends from the same values, so the sent email matches this preview. Plain text and minimal HTML are always generated.', 'newsletter-wp-plugin' );
		echo '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="nlwp-email-form">';
		echo '<input type="hidden" name="action" value="nlwp_send_email">';
		echo '<input type="hidden" name="issue_id" value="' . esc_attr( (string) $issue->ID ) . '">';
		wp_nonce_field( self::NONCE . '_' . $issue->ID );

		echo '<table class="form-table nlwp-compact-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="nlwp-email-recipients">' . esc_html__( 'Recipients', 'newsletter-wp-plugin' ) . '</label></th><td>';
		echo '<textarea id="nlwp-email-recipients" class="large-text code" rows="3" name="recipients">' . esc_textarea( $recipients ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'One address per line, or separated with commas. Recipients are sent as Bcc.', 'newsletter-wp-plugin' ) . '</p>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="nlwp-email-subject">' . esc_html__( 'Subject', 'newsletter-wp-plugin' ) . '</label></th><td>';
		echo '<input type="text" id="nlwp-email-subject" class="large-text" name="subject" value="' . esc_attr( $subject ) . '" placeholder="' . esc_attr( $plain['subject'] ) . '">';
		echo '<p class="description">';
		echo esc_html(
			sprintf(
				/* translators: %s: email format name. */
				__( 'Leave empty to use the issue title in the primary language. Sent as %s (change on the Email settings tab).', 'newsletter-wp-plugin' ),
				'html' === $format ? __( 'minimal HTML with a plain-text version', 'newsletter-wp-plugin' ) : __( 'plain text', 'newsletter-wp-plugin' )
			)
		);
		echo '</p></td></tr>';

		$sent = 'html' === $format ? $html : $plain;
		self::attachments_row( $sent['attachments'], array_values( $sent['images'] ) );

		Admin_Fields::language_order_row( __( 'Languages', 'newsletter-wp-plugin' ), 'formatting[languages]', $languages, $formatting['languages'] );
		Settings_Page::composition_rows( $formatting, static function ( string $name ): string {
			return 'formatting[' . $name . ']';
		} );

		foreach ( array( 'header' => __( 'Header', 'newsletter-wp-plugin' ), 'footer' => __( 'Footer', 'newsletter-wp-plugin' ) ) as $part => $label ) {
			$default  = (string) ( $settings['email'][ $part ] ?? '' );
			$override = '1' === (string) get_post_meta( $issue->ID, '_nlwp_email_' . $part . '_override', true );
			$value    = $override ? (string) get_post_meta( $issue->ID, '_nlwp_email_' . $part, true ) : $default;
			$id       = 'nlwp-email-' . $part;

			echo '<tr class="nlwp-branding-row"><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			echo '<label class="nlwp-branding-toggle"><input type="checkbox" name="' . esc_attr( $part ) . '_override" value="1"' . checked( $override, true, false ) . '> ' . esc_html__( 'Override for this issue', 'newsletter-wp-plugin' ) . '</label>';
			echo '<div class="nlwp-branding-default"' . ( $override ? ' hidden' : '' ) . '>';
			echo '' !== trim( $default )
				? '<pre class="nlwp-branding-preview">' . esc_html( $default ) . '</pre>'
				: '<p class="description">' . esc_html__( 'No default set on the Email settings tab.', 'newsletter-wp-plugin' ) . '</p>';
			echo '</div>';
			echo '<div class="nlwp-branding-custom"' . ( $override ? '' : ' hidden' ) . '>';
			echo '<textarea id="' . esc_attr( $id ) . '" class="large-text code" rows="3" name="' . esc_attr( $part ) . '">' . esc_textarea( $value ) . '</textarea>';
			echo '<p class="description">' . esc_html__( 'HTML is allowed. Leave empty to send this issue without it.', 'newsletter-wp-plugin' ) . '</p>';
			echo '</div>';
			echo '</td></tr>';
		}

		echo '</tbody></table>';

		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary nlwp-send-email" name="nlwp_email_action" value="send">' . esc_html__( 'Send email', 'newsletter-wp-plugin' ) . '</button> ';
		echo '<button type="submit" class="button" name="nlwp_email_action" value="preview">' . esc_html__( 'Save and preview', 'newsletter-wp-plugin' ) . '</button>';
		echo '</p>';

		echo '<h2>' . esc_html__( 'Send a test', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p>';
		echo '<input type="email" class="regular-text" name="test_email" value="' . esc_attr( (string) get_option( 'admin_email', '' ) ) . '" aria-label="' . esc_attr__( 'Test email address', 'newsletter-wp-plugin' ) . '"> ';
		echo '<button type="submit" class="button" name="nlwp_email_action" value="test">' . esc_html__( 'Send test', 'newsletter-wp-plugin' ) . '</button>';
		echo '</p>';

		echo '</form>';

		echo '<h2>' . esc_html__( 'Preview and export', 'newsletter-wp-plugin' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The preview uses the saved email settings. Choose Save and preview after changing the form.', 'newsletter-wp-plugin' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Subject:', 'newsletter-wp-plugin' ) . '</strong> ' . esc_html( $plain['subject'] ) . '</p>';

		$plain_target = 'nlwp-preview-plain';
		echo '<details class="nlwp-email-preview" open>';
		echo '<summary>' . esc_html__( 'Plain text', 'newsletter-wp-plugin' ) . '</summary>';
		echo '<textarea id="' . esc_attr( $plain_target ) . '" class="large-text code nlwp-preview-text" rows="18" readonly>' . esc_textarea( $plain['body'] ) . '</textarea>';
		echo '<p>';
		echo '<button type="button" class="button nlwp-copy" data-target="#' . esc_attr( $plain_target ) . '">' . esc_html__( 'Copy plain text', 'newsletter-wp-plugin' ) . '</button> ';
		echo '<button type="button" class="button nlwp-download" data-target="#' . esc_attr( $plain_target ) . '" data-filename="newsletter-' . esc_attr( (string) $issue->ID ) . '.txt" data-mime="text/plain">' . esc_html__( 'Download .txt', 'newsletter-wp-plugin' ) . '</button>';
		echo '</p>';
		echo '</details>';

		$html_target = 'nlwp-preview-html';
		echo '<details class="nlwp-email-preview">';
		echo '<summary>' . esc_html__( 'Minimal HTML', 'newsletter-wp-plugin' ) . '</summary>';
		echo '<textarea id="' . esc_attr( $html_target ) . '" class="large-text code nlwp-preview-text" rows="18" readonly>' . esc_textarea( $html['body'] ) . '</textarea>';
		echo '<p>';
		echo '<button type="button" class="button nlwp-copy" data-target="#' . esc_attr( $html_target ) . '">' . esc_html__( 'Copy HTML', 'newsletter-wp-plugin' ) . '</button> ';
		echo '<button type="button" class="button nlwp-download" data-target="#' . esc_attr( $html_target ) . '" data-filename="newsletter-' . esc_attr( (string) $issue->ID ) . '.html" data-mime="text/html">' . esc_html__( 'Download .html', 'newsletter-wp-plugin' ) . '</button>';
		echo '</p>';
		echo '</details>';

		echo '<p class="description">';
		echo esc_html(
			sprintf(
				/* translators: 1: last send time, 2: last test time. */
				__( 'Last sent: %1$s. Last test: %2$s.', 'newsletter-wp-plugin' ),
				'' !== $last_send ? $last_send : __( 'never', 'newsletter-wp-plugin' ),
				'' !== $last_test ? $last_test : __( 'never', 'newsletter-wp-plugin' )
			)
		);
		echo '</p>';
	}

	/**
	 * Handle the compose form.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$issue_id = isset( $_POST['issue_id'] ) ? absint( $_POST['issue_id'] ) : 0;

		check_admin_referer( self::NONCE . '_' . $issue_id );

		if ( ! $issue_id || Post_Types::ISSUE !== get_post_type( $issue_id ) ) {
			wp_die( esc_html__( 'Invalid newsletter issue.', 'newsletter-wp-plugin' ) );
		}
		if ( ! current_user_can( 'edit_post', $issue_id ) ) {
			wp_die( esc_html__( 'You are not allowed to edit this issue.', 'newsletter-wp-plugin' ) );
		}

		$settings   = Settings::get_settings();
		$formatting = isset( $_POST['formatting'] ) && is_array( $_POST['formatting'] )
			? Email_Renderer::sanitize_formatting( wp_unslash( $_POST['formatting'] ), $settings )
			: Email_Renderer::sanitize_formatting( array(), $settings );

		update_post_meta( $issue_id, Email_Renderer::META_FORMATTING, wp_slash( $formatting ) );
		update_post_meta( $issue_id, '_nlwp_email_recipients', sanitize_textarea_field( wp_unslash( (string) ( $_POST['recipients'] ?? '' ) ) ) );
		update_post_meta( $issue_id, '_nlwp_email_subject', sanitize_text_field( wp_unslash( (string) ( $_POST['subject'] ?? '' ) ) ) );

		foreach ( array( 'header', 'footer' ) as $part ) {
			if ( ! empty( $_POST[ $part . '_override' ] ) ) {
				update_post_meta( $issue_id, '_nlwp_email_' . $part . '_override', '1' );
				update_post_meta( $issue_id, '_nlwp_email_' . $part, wp_slash( wp_kses_post( wp_unslash( (string) ( $_POST[ $part ] ?? '' ) ) ) ) );
			} else {
				delete_post_meta( $issue_id, '_nlwp_email_' . $part . '_override' );
				delete_post_meta( $issue_id, '_nlwp_email_' . $part );
			}
		}

		$action = sanitize_key( wp_unslash( (string) ( $_POST['nlwp_email_action'] ?? 'preview' ) ) );

		if ( 'send' === $action ) {
			$result = Email_Sender::send( $issue_id );
		} elseif ( 'test' === $action ) {
			$result = Email_Sender::send_test( $issue_id, wp_unslash( (string) ( $_POST['test_email'] ?? '' ) ) );
		} else {
			$result = array(
				'success' => true,
				'message' => __( 'Email settings saved.', 'newsletter-wp-plugin' ),
			);
		}

		self::set_notice( ! empty( $result['success'] ) ? 'success' : 'error', (string) ( $result['message'] ?? '' ) );

		wp_safe_redirect( self::url( $issue_id ) );
		exit;
	}

	/**
	 * Register the email status meta box.
	 *
	 * @return void
	 */
	public static function add_meta_boxes(): void {
		add_meta_box(
			'nlwp-email-status',
			__( 'Email', 'newsletter-wp-plugin' ),
			array( __CLASS__, 'render_meta_box' ),
			Post_Types::ISSUE,
			'side',
			'default'
		);
	}

	/**
	 * Render the email status meta box.
	 *
	 * @param \WP_Post $post Issue post.
	 * @return void
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$recipients = count( Email_Sender::recipients( $post->ID ) );
		$last_send  = (string) get_post_meta( $post->ID, '_nlwp_email_last_send', true );
		$last_test  = (string) get_post_meta( $post->ID, '_nlwp_email_last_test', true );

		echo '<p><strong>' . esc_html__( 'Subject:', 'newsletter-wp-plugin' ) . '</strong> ' . esc_html( Email_Renderer::subject( $post->ID ) ) . '</p>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of recipients. */
				_n( '%d recipient configured.', '%d recipients configured.', $recipients, 'newsletter-wp-plugin' ),
				$recipients
			)
		) . '</p>';
		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: last send time, 2: last test time. */
				__( 'Last sent: %1$s. Last test: %2$s.', 'newsletter-wp-plugin' ),
				'' !== $last_send ? $last_send : __( 'never', 'newsletter-wp-plugin' ),
				'' !== $last_test ? $last_test : __( 'never', 'newsletter-wp-plugin' )
			)
		) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Compose email', 'newsletter-wp-plugin' ) . '</a></p>';
	}

	/**
	 * Add an email action to issue rows.
	 *
	 * @param array    $actions Existing actions.
	 * @param \WP_Post $post    Post object.
	 * @return array
	 */
	public static function row_actions( array $actions, \WP_Post $post ): array {
		if ( Post_Types::ISSUE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$actions['nlwp_email'] = '<a href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Email', 'newsletter-wp-plugin' ) . '</a>';

		return $actions;
	}

	/**
	 * External mail transport notice.
	 *
	 * @return string
	 */
	public static function smtp_notice(): string {
		return '<div class="notice notice-info inline nlwp-smtp-notice"><p>' . esc_html__( 'Email is sent with the WordPress wp_mail() function. Install and configure an SMTP or email delivery plugin for reliable sending. Newsletter Publisher does not configure mail transport.', 'newsletter-wp-plugin' ) . '</p></div>';
	}

	/**
	 * Store a notice for the current user.
	 *
	 * @param string $type    success or error.
	 * @param string $message Message.
	 * @return void
	 */
	private static function set_notice( string $type, string $message ): void {
		set_transient(
			'nlwp_email_notice_' . get_current_user_id(),
			array(
				'type'    => 'error' === $type ? 'error' : 'success',
				'message' => $message,
			),
			60
		);
	}

	/**
	 * Render and clear the current user's notice.
	 *
	 * @return void
	 */
	private static function render_notice(): void {
		$key    = 'nlwp_email_notice_' . get_current_user_id();
		$notice = get_transient( $key );

		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}

		delete_transient( $key );

		$class = 'error' === ( $notice['type'] ?? '' ) ? 'notice-error' : 'notice-success';
		echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( (string) $notice['message'] ) . '</p></div>';
	}
}
