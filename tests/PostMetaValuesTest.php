<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\Meta\PostMeta;
use WP_UnitTestCase;

class PostMetaValuesTest extends WP_UnitTestCase {
	private const KEY = 'num';

	private PostMeta $meta_box;
	private int $post_id;

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->post_id  = self::factory()->post->create();
		$this->meta_box = new PostMeta( 'Values' );

		$this->meta_box->location( 'post' )->fields(
			array(
				self::KEY => array(
					'type'    => 'number',
					'default' => '5',
				),
				'multi'   => array(
					'type'     => 'select',
					'multiple' => true,
					'options'  => array(
						'0' => 'Zero',
						'5' => 'Five',
					),
				),
				'rows'    => array(
					'type'       => 'text',
					'repeatable' => true,
				),
				'grp'     => array(
					'type'   => 'group',
					'fields' => array(
						'n' => array( 'type' => 'number' ),
						't' => array( 'type' => 'text' ),
					),
				),
			)
		);
		$this->meta_box->create();
	}

	public function tear_down(): void {
		$_POST = array();

		parent::tear_down();
	}

	/** @param array<string, mixed> $values */
	private function save( array $values ): void {
		$_POST = array(
			'themeplate_values_' . $this->post_id => wp_create_nonce( 'save_themeplate_values' ),
			'themeplate'                          => $values,
		);

		$post = get_post( $this->post_id );

		$this->assertNotNull( $post );
		$this->meta_box->save_data( $this->post_id, $post );
	}

	/** @return array<string, array{?string, mixed, ?string}> */
	public static function for_single_values(): array {
		return array(
			'string zero, none stored'  => array( null, '0', '0' ),
			'integer zero, none stored' => array( null, 0, '0' ),
			'float zero, none stored'   => array( null, 0.0, '0' ),
			'string zero over seven'    => array( '7', '0', '0' ),
			'integer zero over seven'   => array( '7', 0, '0' ),
			'empty string over zero'    => array( '0', '', null ),
			'empty array over zero'     => array( '0', array(), null ),
			'empty string over seven'   => array( '7', '', null ),
			'empty array over seven'    => array( '7', array(), null ),
			'string seven over zero'    => array( '0', '7', '7' ),
		);
	}

	/**
	 * @param mixed $submitted
	 * @dataProvider for_single_values
	 */
	public function test_saving_a_single_value( ?string $stored, $submitted, ?string $expected ): void {
		if ( null !== $stored ) {
			add_post_meta( $this->post_id, self::KEY, $stored, true );
		}

		$this->save( array( self::KEY => $submitted ) );

		if ( null === $expected ) {
			$this->assertFalse( metadata_exists( 'post', $this->post_id, self::KEY ) );
		} else {
			$this->assertSame( array( $expected ), get_post_meta( $this->post_id, self::KEY, false ) );
		}
	}

	private function rendered_value(): string {
		ob_start();
		$this->meta_box->layout_inside( (string) $this->post_id );
		$html = (string) ob_get_clean();

		$this->assertSame( 1, preg_match( '/name="themeplate\[' . self::KEY . '\]"\s+id="[^"]*"\s+value="([^"]*)"/', $html, $matches ) );

		return $matches[1] ?? '';
	}

	public function test_saving_false_stores_a_null_row_and_renders_the_default(): void {
		global $wpdb;

		$this->save( array( self::KEY => false ) );

		$this->assertTrue( metadata_exists( 'post', $this->post_id, self::KEY ) );
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE post_id = %d AND meta_key = %s", $this->post_id, self::KEY ) ) );
		$this->assertSame( '', get_post_meta( $this->post_id, self::KEY, true ) );
		$this->assertSame( '5', $this->rendered_value() );
	}

	public function test_a_stored_zero_renders_and_saves_back_as_zero(): void {
		add_post_meta( $this->post_id, self::KEY, '0', true );

		$rendered = $this->rendered_value();

		$this->assertSame( '0', $rendered );

		$this->save( array( self::KEY => $rendered ) );

		$this->assertSame( array( '0' ), get_post_meta( $this->post_id, self::KEY, false ) );
	}

	public function test_saving_keeps_zero_entries_in_lists(): void {
		$this->save(
			array(
				'multi' => array( '0', '5' ),
				'rows'  => array(
					'a',
					'0',
					'',
					'i-x' => '',
				),
				'grp'   => array(
					'n' => '0',
					't' => '',
				),
			)
		);

		$this->assertSame( array( '0', '5' ), get_post_meta( $this->post_id, 'multi', true ) );
		$this->assertSame( array( 'a', '0' ), get_post_meta( $this->post_id, 'rows', false ) );
		$this->assertSame( array( 'n' => '0' ), get_post_meta( $this->post_id, 'grp', true ) );
	}

	public function test_saving_keeps_false_inside_a_group(): void {
		$this->save(
			array(
				'grp' => array(
					'n' => false,
					't' => 'x',
				),
			)
		);

		$this->assertSame(
			array(
				'n' => false,
				't' => 'x',
			),
			get_post_meta( $this->post_id, 'grp', true )
		);
	}

	public function test_saving_an_empty_list_clears_repeatable_rows(): void {
		add_post_meta( $this->post_id, 'rows', 'a' );
		add_post_meta( $this->post_id, 'rows', 'b' );

		$this->save( array( 'rows' => array() ) );

		$this->assertFalse( metadata_exists( 'post', $this->post_id, 'rows' ) );
	}

	public function test_leaving_the_field_out_keeps_the_stored_value(): void {
		add_post_meta( $this->post_id, self::KEY, '7', true );

		$this->save( array() );

		$this->assertSame( array( '7' ), get_post_meta( $this->post_id, self::KEY, false ) );
	}
}
