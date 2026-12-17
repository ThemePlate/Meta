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
use WP_Screen;
use WP_UnitTestCase;

class MetaScreenTest extends WP_UnitTestCase {
	/** @var array<string, mixed> */
	private array $globals = array();

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';

		foreach ( array( 'current_screen', 'wp_scripts', 'wp_styles' ) as $name ) {
			$this->globals[ $name ] = $GLOBALS[ $name ] ?? null;
		}

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['current_screen'] = null;
		$GLOBALS['wp_scripts']     = null;
		$GLOBALS['wp_styles']      = null;
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public function tear_down(): void {
		foreach ( $this->globals as $name => $value ) {
			$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		parent::tear_down();
	}

	private function screen( string $base, string $post_type = '', string $taxonomy = '' ): void {
		$screen = clone WP_Screen::get( 'dashboard' );

		$screen->base      = $base;
		$screen->post_type = $post_type;
		$screen->taxonomy  = $taxonomy;

		$GLOBALS['current_screen'] = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/** @param array<string, mixed> $config */
	private function meta_box( string $type, array $config = array() ): BaseMeta {
		switch ( $type ) {
			case 'post':
				return ( new PostMeta( 'Screen', $config ) )->location( 'page' );
			case 'term':
				return ( new TermMeta( 'Screen', $config ) )->location( 'category' );
			case 'user':
				return new UserMeta( 'Screen', $config );
			default:
				return new MenuMeta( 'Screen', $config );
		}
	}

	/** @return array<string, array{string, string, string, string}> */
	public static function for_wanted_screens(): array {
		return array(
			'post on its post type' => array( 'post', 'post', 'page', '' ),
			'term on the term list' => array( 'term', 'edit-tags', '', 'category' ),
			'term on the term edit' => array( 'term', 'term', '', 'category' ),
			'user on add new'       => array( 'user', 'user', '', '' ),
			'user on user edit'     => array( 'user', 'user-edit', '', '' ),
			'user on profile'       => array( 'user', 'profile', '', '' ),
			'menu on the menus'     => array( 'menu', 'nav-menus', '', '' ),
		);
	}

	/** @return array<string, array{string, string, string, string}> */
	public static function for_unwanted_screens(): array {
		return array(
			'post on another post type' => array( 'post', 'post', 'post', '' ),
			'post on the post list'     => array( 'post', 'edit', 'page', '' ),
			'term on another taxonomy'  => array( 'term', 'term', '', 'post_tag' ),
			'term on the post screen'   => array( 'term', 'post', '', 'category' ),
			'user on the menus'         => array( 'user', 'nav-menus', '', '' ),
			'menu on profile'           => array( 'menu', 'profile', '', '' ),
		);
	}

	/** @dataProvider for_wanted_screens */
	public function test_the_wanted_screen_loads_the_assets( string $type, string $base, string $post_type, string $taxonomy ): void {
		$this->screen( $base, $post_type, $taxonomy );
		$this->meta_box( $type )->maybe_wanted_page();

		$this->assertTrue( wp_script_is( 'themeplate-script' ) );
	}

	/** @dataProvider for_wanted_screens */
	public function test_a_hidden_box_loads_no_assets( string $type, string $base, string $post_type, string $taxonomy ): void {
		$this->screen( $base, $post_type, $taxonomy );
		$hidden = array(
			'key'   => 'id',
			'value' => PHP_INT_MAX,
		);

		$this->meta_box( $type, array( 'show_on' => $hidden ) )->maybe_wanted_page();

		$this->assertFalse( wp_script_is( 'themeplate-script' ) );
	}

	/** @dataProvider for_unwanted_screens */
	public function test_another_screen_loads_no_assets( string $type, string $base, string $post_type, string $taxonomy ): void {
		$this->screen( $base, $post_type, $taxonomy );
		$this->meta_box( $type )->maybe_wanted_page();

		$this->assertFalse( wp_script_is( 'themeplate-script' ) );
	}

	/** @return array<string, array{string}> */
	public static function for_types(): array {
		return array(
			'post' => array( 'post' ),
			'term' => array( 'term' ),
			'user' => array( 'user' ),
			'menu' => array( 'menu' ),
		);
	}

	/** @dataProvider for_types */
	public function test_no_screen_loads_no_assets( string $type ): void {
		$this->meta_box( $type )->maybe_wanted_page();

		$this->assertFalse( wp_script_is( 'themeplate-script' ) );
	}
}
