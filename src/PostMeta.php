<?php

/**
 * Setup post meta boxes
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Meta;

use ThemePlate\Core\Fields;
use ThemePlate\Core\Helper\MetaHelper;
use ThemePlate\Meta\Traits\HasLocation;
use Throwable;
use WP_Post;
use WP_Screen;

class PostMeta extends BaseMeta {

	use HasLocation;


	protected string $object_type = 'post';


	protected function register_box_hooks(): void {

		foreach ( $this->locations as $post_type ) {
			add_action( 'add_meta_boxes_' . $post_type, array( $this, 'add_box' ) );
			add_action( 'save_post_' . $post_type, array( $this, 'save_data' ), 10, 2 );
		}

		add_filter( 'wp_refresh_nonces', array( $this, 'renew_nonce' ), 10, 2 );
		add_filter( 'removable_query_args', array( ExpiredNonce::class, 'removable_query_args' ) );
		add_action( 'admin_notices', array( ExpiredNonce::class, 'print_notice' ) );

	}


	public function add_box( WP_Post $post ): void {

		if ( ! $this->prepare_box( (string) $post->ID ) ) {
			return;
		}

		add_action( 'admin_print_footer_scripts', array( ExpiredNonce::class, 'print_script' ), 99 );

		$config = $this->config;

		add_meta_box(
			$this->fields_group_key() . '_' . $config['form_id'],
			$this->title,
			function ( WP_Post $post ): void {
				$this->layout_inside( (string) $post->ID );
			},
			null,
			$config['context'],
			$config['priority'],
		);

	}


	public function save_data( int $object_id, WP_Post $post ): void {

		if ( $this->has_expired_nonce( $object_id ) ) {
			ExpiredNonce::report();

			return;
		}

		$capabilities = 'page' === $post->post_type ? array( 'edit_page', 'edit_post' ) : array( 'edit_post' );

		$this->save_checked( $object_id, $object_id, ...$capabilities );

	}


	/**
	 * Renews the nonce of an open edit screen whenever WordPress renews its own.
	 *
	 * @param array<string, mixed> $response
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	public function renew_nonce( array $response, array $data ): array {

		$request = $data['wp-refresh-post-nonces'] ?? $data['wp-refresh-metabox-loader-nonces'] ?? array();
		$post_id = absint( $request['post_id'] ?? 0 );

		// Without an ID, WordPress would fall back to the global post.
		if ( 0 === $post_id || ! in_array( get_post_type( $post_id ), $this->locations, true ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return $response;
		}

		// The page hands out no nonce for a hidden box, so neither does this.
		// A callback that fails without a current screen must not cost WordPress its own answer.
		try {
			$shown = MetaHelper::should_display( $this->config, (string) $post_id );
		} catch ( Throwable $error ) {
			$shown = false;
		}

		if ( ! $shown ) {
			return $response;
		}

		$nonce = $this->get_nonce_data( $post_id );

		return ExpiredNonce::renew( $response, $nonce['name'], $nonce['action'] );

	}


	private function has_expired_nonce( int $post_id ): bool {

		$nonce = $this->get_nonce_data( $post_id );

		return $this->fields instanceof Fields && isset( $_POST[ $nonce['name'] ] ) && ! wp_verify_nonce( $_POST[ $nonce['name'] ], $nonce['action'] );

	}


	protected function is_box_screen( WP_Screen $screen ): bool {

		return 'post' === $screen->base && in_array( $screen->post_type, $this->locations, true );

	}

}
