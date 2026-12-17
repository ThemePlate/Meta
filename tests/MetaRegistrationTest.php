<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\Meta\BaseMeta;
use ThemePlate\Meta\MenuMeta;
use ThemePlate\Meta\PostMeta;
use ThemePlate\Meta\TermMeta;
use ThemePlate\Meta\UserMeta;
use WP_UnitTestCase;

class MetaRegistrationTest extends WP_UnitTestCase {
	private const KEY = 'registered_note';

	private int $init_count;

	public function set_up(): void {
		parent::set_up();

		$this->init_count = did_action( 'init' );
	}

	public function tear_down(): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_actions']['init'] = $this->init_count;

		foreach ( array( array( 'post', 'post' ), array( 'term', 'category' ), array( 'user', '' ), array( 'post', 'nav_menu_item' ) ) as $type ) {
			unregister_meta_key( $type[0], self::KEY, $type[1] );
		}

		parent::tear_down();
	}

	/** @return array<string, array{string, string, string}> */
	public static function for_types(): array {
		return array(
			'post' => array( PostMeta::class, 'post', 'post' ),
			'term' => array( TermMeta::class, 'term', 'category' ),
			'user' => array( UserMeta::class, 'user', '' ),
			'menu' => array( MenuMeta::class, 'post', 'nav_menu_item' ),
		);
	}

	/** @param class-string<BaseMeta> $class_name */
	private function meta_box( string $class_name, string $subtype ): BaseMeta {
		$meta_box = new $class_name( 'Registered' );

		if ( $meta_box instanceof PostMeta || $meta_box instanceof TermMeta ) {
			$meta_box->location( $subtype );
		}

		return $meta_box->fields( array( self::KEY => array( 'type' => 'text' ) ) );
	}

	/**
	 * @param class-string<BaseMeta> $class_name
	 * @dataProvider for_types
	 */
	public function test_creating_before_init_registers_the_meta_on_init( string $class_name, string $object_type, string $subtype ): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_actions']['init'] = 0;

		$meta_box = $this->meta_box( $class_name, $subtype );
		$meta_box->create();

		$this->assertSame( 10, has_action( 'init', array( $meta_box, 'register_meta' ) ) );
		$this->assertFalse( registered_meta_key_exists( $object_type, self::KEY, $subtype ) );
	}

	/**
	 * @param class-string<BaseMeta> $class_name
	 * @dataProvider for_types
	 */
	public function test_creating_after_init_registers_the_meta_at_once( string $class_name, string $object_type, string $subtype ): void {
		$meta_box = $this->meta_box( $class_name, $subtype );
		$meta_box->create();

		$this->assertFalse( has_action( 'init', array( $meta_box, 'register_meta' ) ) );
		$this->assertTrue( registered_meta_key_exists( $object_type, self::KEY, $subtype ) );
	}
}
