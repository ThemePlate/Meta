<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\Core\Field\InputField;
use ThemePlate\Meta\MetaHandler;
use WP_UnitTestCase;

class MetaHandlerValuesTest extends WP_UnitTestCase {
	private const KEY = 'num';

	private MetaHandler $handler;
	private int $post_id;

	public function set_up(): void {
		parent::set_up();

		$this->handler = new MetaHandler( 'post' );
		$this->post_id = self::factory()->post->create();
	}

	private function field( bool $repeatable ): InputField {
		return new InputField(
			self::KEY,
			array(
				'default'    => '5',
				'repeatable' => $repeatable,
			)
		);
	}

	/** @return array<string, array{bool}> */
	public static function for_fields(): array {
		return array(
			'single'     => array( false ),
			'repeatable' => array( true ),
		);
	}

	public function test_a_stored_zero_is_returned_as_zero(): void {
		add_post_meta( $this->post_id, self::KEY, '0', true );

		$this->assertSame( '0', $this->handler->get_value( $this->field( false ), '', (string) $this->post_id ) );
	}

	public function test_the_object_id_is_read_as_an_integer(): void {
		add_post_meta( $this->post_id, self::KEY, '7', true );

		$this->assertSame( '7', $this->handler->get_value( $this->field( false ), '', $this->post_id . 'abc' ) );
	}

	public function test_a_stored_empty_string_returns_the_default(): void {
		add_post_meta( $this->post_id, self::KEY, '', true );

		$this->assertSame( '5', $this->handler->get_value( $this->field( false ), '', (string) $this->post_id ) );
	}

	public function test_no_stored_value_returns_the_default(): void {
		$this->assertSame( '5', $this->handler->get_value( $this->field( false ), '', (string) $this->post_id ) );
	}

	/** @dataProvider for_fields */
	public function test_object_id_zero_returns_the_default( bool $repeatable ): void {
		$field = $this->field( $repeatable );

		$this->assertSame( $field->get_config( 'default' ), $this->handler->get_value( $field, '', '0' ) );
	}

	/** @dataProvider for_fields */
	public function test_a_short_circuited_false_returns_the_default( bool $repeatable ): void {
		$field = $this->field( $repeatable );

		add_post_meta( $this->post_id, self::KEY, '7' );
		add_filter( 'get_post_metadata', '__return_false' );

		$this->assertSame( $field->get_config( 'default' ), $this->handler->get_value( $field, '', (string) $this->post_id ) );
	}
}
