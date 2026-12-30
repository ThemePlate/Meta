<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use Error;
use ThemePlate\Meta\ExpiredNonce;
use ThemePlate\Meta\PostMeta;
use WP_Post;
use WP_Screen;
use WP_UnitTestCase;

class PostMetaExpiredNonceTest extends WP_UnitTestCase {
	private const KEY = 'open_long';

	/** @var array<string, mixed> */
	private array $globals = array();

	private int $post_id;

	public function set_up(): void {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/admin.php';

		foreach ( array( 'current_screen', 'post', 'wp_meta_boxes', ExpiredNonce::NOTICE_FLAG ) as $name ) {
			$this->globals[ $name ] = $GLOBALS[ $name ] ?? null;
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
	}

	public function tear_down(): void {
		$_POST = array();
		$_GET  = array();

		foreach ( $this->globals as $name => $value ) {
			$GLOBALS[ $name ] = $value; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		parent::tear_down();
	}

	/** @param array<string, mixed> $config */
	private function box( string $title = 'Open Long', array $config = array() ): PostMeta {
		$meta_box = new PostMeta( $title, $config );

		$meta_box->location( 'page' )->fields( array( self::KEY => array( 'type' => 'text' ) ) );
		$meta_box->create();

		return $meta_box;
	}

	/** @return array<string, string> */
	private function renewed( string $request, ?int $post_id = null ): array {
		$response = apply_filters( 'wp_refresh_nonces', array(), array( $request => array( 'post_id' => $post_id ?? $this->post_id ) ), 'page' );

		return $response[ ExpiredNonce::RESPONSE_KEY ] ?? array();
	}

	private function submit( string $nonce ): string {
		$_POST = array(
			'themeplate'                             => array( self::KEY => 'typed' ),
			'themeplate_open-long_' . $this->post_id => $nonce,
		);

		wp_update_post( array( 'ID' => $this->post_id ) );

		return apply_filters( 'redirect_post_location', 'http://example.org/wp-admin/post.php?post=1&action=edit&message=1', $this->post_id );
	}

	/** @return array<string, array{string}> */
	public static function for_editors(): array {
		return array(
			'classic editor' => array( 'wp-refresh-post-nonces' ),
			'block editor'   => array( 'wp-refresh-metabox-loader-nonces' ),
		);
	}

	/** @dataProvider for_editors */
	public function test_the_nonce_is_renewed_with_those_of_wordpress( string $request ): void {
		$this->box();

		$nonces = $this->renewed( $request );

		$this->assertSame( array( 'themeplate_open-long_' . $this->post_id ), array_keys( $nonces ) );
		$this->submit( (string) reset( $nonces ) );
		$this->assertSame( 'typed', get_post_meta( $this->post_id, self::KEY, true ) );
	}

	public function test_every_box_is_renewed(): void {
		$this->box();
		$this->box( 'Second' );
		$this->box( "\u{65E5}\u{672C}" );

		$this->assertSame(
			array(
				'themeplate_open-long_' . $this->post_id,
				'themeplate_second_' . $this->post_id,
				'themeplate_%e6%97%a5%e6%9c%ac_' . $this->post_id,
			),
			array_keys( $this->renewed( 'wp-refresh-post-nonces' ) )
		);
	}

	public function test_nothing_is_renewed_unless_wordpress_renews(): void {
		$this->box();

		$this->assertSame( array(), $this->renewed( 'something-else' ) );
	}

	public function test_nothing_is_renewed_for_someone_who_cannot_edit_the_post(): void {
		$this->box();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$this->assertSame( array(), $this->renewed( 'wp-refresh-post-nonces' ) );
	}

	public function test_nothing_is_renewed_for_another_post_type_or_no_post(): void {
		$this->box();

		$this->assertSame( array(), $this->renewed( 'wp-refresh-post-nonces', self::factory()->post->create() ) );
		$this->assertSame( array(), $this->renewed( 'wp-refresh-post-nonces', 0 ) );
	}

	public function test_nothing_is_renewed_for_the_global_post_when_no_post_is_named(): void {
		$this->box();

		$GLOBALS['post'] = get_post( $this->post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$this->assertSame( array(), $this->renewed( 'wp-refresh-post-nonces', 0 ) );
		$this->assertSame( array(), $this->renewed( 'something-else' ) );
	}

	public function test_a_callback_that_throws_keeps_the_answer_for_the_other_boxes(): void {
		$throws = static function (): bool {
			throw new Error( 'No screen here.' );
		};

		$this->box( 'Throws', array( 'show_on' => array( $throws ) ) );
		$this->box( 'Shown' );

		$this->assertSame( array( 'themeplate_shown_' . $this->post_id ), array_keys( $this->renewed( 'wp-refresh-post-nonces' ) ) );
	}

	public function test_nothing_is_renewed_for_a_hidden_box(): void {
		$this->box( 'Hidden', array( 'show_on' => array( '__return_false' ) ) );
		$this->box( 'Shown', array( 'show_on' => array( fn( string $id ): bool => (string) $this->post_id === $id ) ) );

		$this->assertSame( array( 'themeplate_shown_' . $this->post_id ), array_keys( $this->renewed( 'wp-refresh-post-nonces' ) ) );
	}

	public function test_an_expired_nonce_saves_nothing_and_marks_the_redirect(): void {
		$this->box();

		$this->assertStringContainsString( '&message=1&themeplate_unsaved=1', $this->submit( 'expired' ) );
		$this->assertSame( '', get_post_meta( $this->post_id, self::KEY, true ) );
	}

	public function test_a_valid_nonce_does_not_mark_the_redirect(): void {
		$this->box();

		$this->assertStringNotContainsString( 'themeplate_unsaved', $this->submit( wp_create_nonce( 'save_themeplate_open-long' ) ) );
	}

	public function test_a_save_from_elsewhere_does_not_mark_the_redirect(): void {
		$this->box();
		wp_update_post( array( 'ID' => $this->post_id ) );

		$this->assertFalse( has_filter( 'redirect_post_location', array( ExpiredNonce::class, 'mark_location' ) ) );
	}

	private function notice( string $base, bool $block_editor, bool $marked ): string {
		$screen       = clone WP_Screen::get( 'dashboard' );
		$screen->base = $base;
		$screen->is_block_editor( $block_editor );
		$GLOBALS['current_screen'] = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$_GET = $marked ? array( ExpiredNonce::QUERY_ARG => '1' ) : array();

		unset( $GLOBALS[ ExpiredNonce::NOTICE_FLAG ] );

		ob_start();
		ExpiredNonce::print_notice();

		return (string) ob_get_clean();
	}

	public function test_only_the_marked_classic_screen_shows_the_notice(): void {
		$this->assertStringContainsString( 'Some fields were not saved. Please enter your changes to them again.', $this->notice( 'post', false, true ) );
		$this->assertSame( '', $this->notice( 'post', false, false ) );
		$this->assertSame( '', $this->notice( 'post', true, true ) );
		$this->assertSame( '', $this->notice( 'edit', false, true ) );
	}

	public function test_a_second_copy_of_the_package_does_not_repeat_the_notice(): void {
		$this->assertNotSame( '', $this->notice( 'post', false, true ) );

		ob_start();
		ExpiredNonce::print_notice();

		$this->assertSame( '', ob_get_clean() );
	}

	public function test_the_mark_is_removed_from_the_address_bar(): void {
		$this->box();

		$this->assertContains( ExpiredNonce::QUERY_ARG, wp_removable_query_args() );
	}

	public function test_two_boxes_share_one_notice_and_one_script(): void {
		$post = get_post( $this->post_id );

		$this->assertInstanceOf( WP_Post::class, $post );

		set_current_screen( 'page' );

		foreach ( array( 'One', 'Two' ) as $title ) {
			$this->box( $title )->add_box( $post );
		}

		$this->assertCount( 1, array_filter( array_keys( $GLOBALS['wp_filter']['admin_notices'][10] ), fn( $id ): bool => false !== strpos( (string) $id, 'ExpiredNonce' ) ) );
		$this->assertCount( 1, $GLOBALS['wp_filter']['admin_print_footer_scripts'][99] );
	}

	public function test_a_hidden_box_prints_no_script(): void {
		$post = get_post( $this->post_id );

		$this->assertInstanceOf( WP_Post::class, $post );
		$this->box( 'Hidden', array( 'hide_on' => array( '__return_true' ) ) )->add_box( $post );

		$this->assertFalse( has_action( 'admin_print_footer_scripts', array( ExpiredNonce::class, 'print_script' ) ) );
	}

	public function test_the_script_carries_its_settings(): void {
		ob_start();
		ExpiredNonce::print_script();
		$script = (string) ob_get_clean();

		$this->assertStringContainsString( '"key":"' . ExpiredNonce::RESPONSE_KEY . '","arg":"' . ExpiredNonce::QUERY_ARG . '"', $script );
		$this->assertStringNotContainsString( '%s', $script );
		$this->assertStringContainsString( '"unsure":"Some fields may not have been saved.', $script );
	}
}
