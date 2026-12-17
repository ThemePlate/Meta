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

class MetaSaveGuardsTest extends WP_UnitTestCase {
	private const KEY = 'guarded';

	private const FIELDS = array( self::KEY => array( 'type' => 'text' ) );

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_POST = array();

		parent::tear_down();
	}

	private function submit( string $group_key, ?int $nonce_id ): void {
		$_POST = array( $group_key => array( self::KEY => 'saved' ) );

		if ( null !== $nonce_id ) {
			$_POST[ $group_key . '_guards_' . $nonce_id ] = wp_create_nonce( 'save_' . $group_key . '_guards' );
		}
	}

	private function deny( string $capability ): void {
		add_filter(
			'map_meta_cap',
			fn( array $caps, string $cap ): array => $capability === $cap ? array( 'do_not_allow' ) : $caps,
			10,
			2
		);
	}

	private function save_post( string $post_type, ?int $nonce_id = null ): bool {
		$meta_box = new PostMeta( 'Guards' );
		$post     = get_post( self::factory()->post->create( array( 'post_type' => $post_type ) ) );

		$this->assertInstanceOf( WP_Post::class, $post );

		$meta_box->location( $post_type )->fields( self::FIELDS );
		$this->submit( 'themeplate', $nonce_id ?? $post->ID );
		$meta_box->save_data( $post->ID, $post );

		return 'saved' === get_post_meta( $post->ID, self::KEY, true );
	}

	public function test_a_post_saves_with_its_nonce_and_capability(): void {
		$this->assertTrue( $this->save_post( 'post' ) );
	}

	public function test_a_post_does_not_save_with_another_posts_nonce(): void {
		$this->assertFalse( $this->save_post( 'post', 0 ) );
	}

	public function test_a_post_does_not_save_without_edit_post(): void {
		$this->deny( 'edit_post' );

		$this->assertFalse( $this->save_post( 'post' ) );
	}

	public function test_a_page_does_not_save_without_edit_page(): void {
		$this->deny( 'edit_page' );

		$this->assertFalse( $this->save_post( 'page' ) );
	}

	public function test_a_post_does_not_check_edit_page(): void {
		$this->deny( 'edit_page' );

		$this->assertTrue( $this->save_post( 'post' ) );
	}

	public function test_a_post_does_not_save_without_a_nonce(): void {
		$meta_box = new PostMeta( 'Guards' );
		$post     = get_post( self::factory()->post->create() );

		$this->assertInstanceOf( WP_Post::class, $post );

		$meta_box->location( 'post' )->fields( self::FIELDS );
		$this->submit( 'themeplate', null );
		$meta_box->save_data( $post->ID, $post );

		$this->assertSame( '', get_post_meta( $post->ID, self::KEY, true ) );
	}

	private function save_term( bool $update, int $nonce_id ): bool {
		$meta_box = new TermMeta( 'Guards' );
		$term_id  = self::factory()->category->create();

		$meta_box->location( 'category' )->fields( self::FIELDS );
		$this->submit( 'themeplate', -1 === $nonce_id ? $term_id : $nonce_id );
		$meta_box->save_data( $term_id, $term_id, $update );

		return 'saved' === get_term_meta( $term_id, self::KEY, true );
	}

	/** @return array<string, array{bool, int, bool}> */
	public static function for_term_nonces(): array {
		return array(
			'create with the add-new nonce' => array( false, 0, true ),
			'create with the term nonce'    => array( false, -1, false ),
			'update with the term nonce'    => array( true, -1, true ),
			'update with the add-new nonce' => array( true, 0, false ),
		);
	}

	/**
	 * @param int $nonce_id -1 for the term's own id.
	 * @dataProvider for_term_nonces
	 */
	public function test_a_term_checks_the_nonce_of_its_screen( bool $update, int $nonce_id, bool $expected ): void {
		$this->assertSame( $expected, $this->save_term( $update, $nonce_id ) );
	}

	public function test_a_term_does_not_save_without_edit_term(): void {
		$this->deny( 'edit_term' );

		$this->assertFalse( $this->save_term( true, -1 ) );
	}

	private function save_user( string $action, int $nonce_id ): bool {
		$meta_box = new UserMeta( 'Guards' );
		$user_id  = self::factory()->user->create();

		// Only the box's own callback runs: core's profile callbacks expect a full profile form.
		remove_all_actions( $action );

		$meta_box->fields( self::FIELDS );
		$meta_box->create();
		$this->submit( 'themeplate', -1 === $nonce_id ? $user_id : $nonce_id );
		do_action( $action, $user_id );

		return 'saved' === get_user_meta( $user_id, self::KEY, true );
	}

	/** @return array<string, array{string, int, bool}> */
	public static function for_user_nonces(): array {
		return array(
			'own profile with the user nonce'     => array( 'personal_options_update', -1, true ),
			'user edit with the user nonce'       => array( 'edit_user_profile_update', -1, true ),
			'user edit with the add-new nonce'    => array( 'edit_user_profile_update', 0, false ),
			'created user with the add-new nonce' => array( 'edit_user_created_user', 0, true ),
			'created user with the user nonce'    => array( 'edit_user_created_user', -1, false ),
		);
	}

	/**
	 * @param int $nonce_id -1 for the user's own id.
	 * @dataProvider for_user_nonces
	 */
	public function test_a_user_checks_the_nonce_of_its_screen( string $action, int $nonce_id, bool $expected ): void {
		$this->assertSame( $expected, $this->save_user( $action, $nonce_id ) );
	}

	public function test_a_created_user_does_not_save_without_edit_user(): void {
		$this->deny( 'edit_user' );

		$this->assertFalse( $this->save_user( 'edit_user_created_user', 0 ) );
	}

	private function save_menu_item( bool $keyed_by_item ): bool {
		$meta_box = new MenuMeta( 'Guards' );
		$item_id  = self::factory()->post->create( array( 'post_type' => 'nav_menu_item' ) );

		$meta_box->fields( self::FIELDS );
		$this->submit( $keyed_by_item ? 'themeplate_' . $item_id : 'themeplate_0', $item_id );
		$meta_box->save_data( $item_id );

		return 'saved' === get_post_meta( $item_id, self::KEY, true );
	}

	public function test_a_menu_item_saves_from_its_own_group(): void {
		$this->assertTrue( $this->save_menu_item( true ) );
	}

	public function test_a_menu_item_does_not_save_from_another_group(): void {
		$this->assertFalse( $this->save_menu_item( false ) );
	}

	public function test_a_menu_item_does_not_save_without_edit_theme_options(): void {
		$this->deny( 'edit_theme_options' );

		$this->assertFalse( $this->save_menu_item( true ) );
	}
}
