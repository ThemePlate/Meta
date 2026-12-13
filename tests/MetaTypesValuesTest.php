<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\Meta\BaseMeta;
use ThemePlate\Meta\MenuMeta;
use ThemePlate\Meta\TermMeta;
use ThemePlate\Meta\UserMeta;
use WP_UnitTestCase;

class MetaTypesValuesTest extends WP_UnitTestCase {
	private const FIELDS = array(
		'num'  => array(
			'type'    => 'number',
			'default' => '5',
		),
		'rows' => array(
			'type'       => 'number',
			'default'    => '3',
			'repeatable' => true,
		),
	);

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_POST = array();

		parent::tear_down();
	}

	private function term_meta(): TermMeta {
		$meta_box = new TermMeta( 'Values' );

		$meta_box->location( 'category' )->fields( self::FIELDS );
		$meta_box->create();

		return $meta_box;
	}

	private function user_meta(): UserMeta {
		$meta_box = new UserMeta( 'Values' );

		$meta_box->fields( self::FIELDS );
		$meta_box->create();

		return $meta_box;
	}

	private function submit( string $group_key, int $object_id, string $value ): void {
		$_POST = array(
			$group_key . '_values_' . $object_id => wp_create_nonce( 'save_' . $group_key . '_values' ),
			$group_key                           => array( 'num' => $value ),
		);
	}

	/** @param TermMeta|UserMeta $meta_box */
	private function assert_add_new_renders_the_defaults( BaseMeta $meta_box, string $placeholder ): void {
		ob_start();
		$meta_box->add_box( $placeholder );
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '/name="themeplate\[num\]"\s+id="[^"]*"\s+value="5"/', $html );
		$this->assertMatchesRegularExpression( '/name="themeplate\[rows\]\[0\]"\s+id="[^"]*"\s+value="3"/', $html );
	}

	public function test_term_meta_saves_zero_over_a_stored_value(): void {
		$term = wp_insert_term( 'Values', 'category' );

		$this->assertIsArray( $term );
		$this->assertSame( (int) $term['term_id'], (int) $term['term_taxonomy_id'] );

		$term_id  = (int) $term['term_id'];
		$meta_box = $this->term_meta();

		add_term_meta( $term_id, 'num', '7', true );
		$this->submit( 'themeplate', $term_id, '0' );
		$meta_box->save_data( $term_id, (int) $term['term_taxonomy_id'], true );

		$this->assertSame( array( '0' ), get_term_meta( $term_id, 'num', false ) );
	}

	public function test_user_meta_saves_zero_over_a_stored_value(): void {
		$user_id  = self::factory()->user->create();
		$meta_box = $this->user_meta();

		add_user_meta( $user_id, 'num', '7', true );
		$this->submit( 'themeplate', $user_id, '0' );
		$meta_box->save_data( $user_id );

		$this->assertSame( array( '0' ), get_user_meta( $user_id, 'num', false ) );
	}

	public function test_menu_meta_saves_zero_over_a_stored_value(): void {
		$item_id  = self::factory()->post->create( array( 'post_type' => 'nav_menu_item' ) );
		$meta_box = new MenuMeta( 'Values' );

		$meta_box->fields( self::FIELDS );
		$meta_box->create();

		add_post_meta( $item_id, 'num', '7', true );
		$this->submit( 'themeplate_' . $item_id, $item_id, '0' );
		$meta_box->save_data( $item_id );

		$this->assertSame( array( '0' ), get_post_meta( $item_id, 'num', false ) );
	}

	public function test_add_new_term_renders_the_defaults(): void {
		$this->assert_add_new_renders_the_defaults( $this->term_meta(), 'category' );
	}

	public function test_add_new_user_renders_the_defaults(): void {
		$this->assert_add_new_renders_the_defaults( $this->user_meta(), 'add-new-user' );
	}
}
