<?php
/**
 * Fixture settings for email tests.
 *
 * @package NewsletterPublisher
 */

namespace NLWP\Tests;

abstract class EmailTestCase extends TestCase {

	public function set_up(): void {
		parent::set_up();

		$this->settings = $this->update_settings(
			array(
				'email' => array(
					'from_name'  => 'Newsletter Test',
					'from_email' => 'newsletter@example.test',
					'reply_to'   => 'reply@example.test',
					'format'     => 'plain',
					'header'     => array(
						'image_id'   => 0,
						'text'       => '<a href="https://brand.test">Brand</a>',
						'background' => '#123456',
						'text_color' => '',
					),
					'footer'     => "Footer line one\nFooter line two",
					'formatting' => array(
						'languages'                    => array( 'en', 'fi' ),
						'primary_language'             => 'en',
						'title_layout'                 => 'block',
						'title_separator'              => ' | ',
						'description_separator'        => 'custom',
						'description_custom_separator' => '---',
					),
				),
			)
		);
	}
}
