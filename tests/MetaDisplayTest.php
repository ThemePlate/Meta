<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\Meta\MenuMeta;
use ThemePlate\Meta\PostMeta;
use ThemePlate\Meta\TermMeta;
use ThemePlate\Meta\UserMeta;
use WP_Post;
use WP_UnitTestCase;

class MetaDisplayTest extends WP_UnitTestCase {
	/** @var array<string, mixed> */
	private array $globals = array();

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';

		foreach ( array( 'current_screen', 'wp_meta_boxes' ) as $name ) {
			$this->globals[ $name ] = $GLOBALS[ $name ] ?? null;
		}

		set_current_screen( 'post' );
	}

	public function tear_down(): void {
		foreach ( $this->globals as $name => $value ) {
			$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		parent::tear_down();
	}

	/** @return array<string, mixed> */
	private function config( int $wanted_id ): array {
		return array(
			'show_on' => array(
				'key'   => 'id',
				'value' => $wanted_id,
			),
		);
	}

	private function post( string $post_type = 'post' ): WP_Post {
		$post = get_post( self::factory()->post->create( array( 'post_type' => $post_type ) ) );

		$this->assertInstanceOf( WP_Post::class, $post );

		return $post;
	}

	private function has_post_box(): bool {
		global $wp_meta_boxes;

		return isset( $wp_meta_boxes['post']['normal']['default']['themeplate_display'] );
	}

	public function test_a_post_box_is_added_for_a_wanted_post(): void {
		$post = $this->post();

		( new PostMeta( 'Display', $this->config( $post->ID ) ) )->location( 'post' )->add_box( $post );

		$this->assertTrue( $this->has_post_box() );
	}

	public function test_a_post_box_is_not_added_for_another_post(): void {
		$post = $this->post();

		( new PostMeta( 'Display', $this->config( $post->ID + 1 ) ) )->location( 'post' )->add_box( $post );

		$this->assertFalse( $this->has_post_box() );
	}

	private function rendered( callable $add_box ): string {
		ob_start();
		$add_box();

		return (string) ob_get_clean();
	}

	public function test_a_term_box_shows_only_for_the_wanted_term(): void {
		$term = get_term( self::factory()->category->create() );

		$this->assertInstanceOf( \WP_Term::class, $term );

		$wanted = new TermMeta( 'Display', $this->config( $term->term_id ) );
		$other  = new TermMeta( 'Display', $this->config( $term->term_id + 1 ) );

		$this->assertStringContainsString( 'id="themeplate_display"', $this->rendered( fn() => $wanted->add_box( $term ) ) );
		$this->assertSame( '', $this->rendered( fn() => $other->add_box( $term ) ) );
	}

	public function test_an_add_new_term_box_checks_object_id_zero(): void {
		$wanted = new TermMeta(
			'Display',
			array(
				'show_on' => array(
					'key'   => 'id',
					'value' => '0',
				),
			)
		);

		$this->assertStringContainsString( 'id="themeplate_display"', $this->rendered( fn() => $wanted->add_box( 'category' ) ) );
	}

	public function test_a_user_box_shows_only_for_the_wanted_user(): void {
		$user = get_userdata( self::factory()->user->create() );

		$this->assertInstanceOf( \WP_User::class, $user );

		$wanted = new UserMeta( 'Display', $this->config( $user->ID ) );
		$other  = new UserMeta( 'Display', $this->config( $user->ID + 1 ) );

		$this->assertStringContainsString( 'id="themeplate_display"', $this->rendered( fn() => $wanted->add_box( $user ) ) );
		$this->assertSame( '', $this->rendered( fn() => $other->add_box( $user ) ) );
	}

	public function test_an_add_new_user_box_checks_object_id_zero(): void {
		$wanted = new UserMeta(
			'Display',
			array(
				'show_on' => array(
					'key'   => 'id',
					'value' => '0',
				),
			)
		);

		$this->assertStringContainsString( 'id="themeplate_display"', $this->rendered( fn() => $wanted->add_box( 'add-new-user' ) ) );
	}

	public function test_a_menu_item_box_checks_the_item_id_as_given(): void {
		$seen     = array();
		$meta_box = new MenuMeta(
			'Display',
			array(
				'show_on' => array(
					function ( string $item_id ) use ( &$seen ): bool {
						$seen[] = $item_id;

						return '07' === $item_id;
					},
				),
			)
		);

		$html = $this->rendered( fn() => $meta_box->add_box( '07' ) );

		$this->assertSame( array( '07' ), $seen );
		$this->assertStringContainsString( 'id="themeplate_display"', $html );
		$this->assertStringContainsString( 'name="themeplate_7_display_7"', $html );
	}

	public function test_a_menu_item_box_is_hidden_for_another_item(): void {
		$meta_box = new MenuMeta( 'Display', $this->config( 8 ) );

		$this->assertSame( '', $this->rendered( fn() => $meta_box->add_box( '7' ) ) );
	}
}
