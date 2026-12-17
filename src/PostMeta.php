<?php

/**
 * Setup post meta boxes
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Meta;

use ThemePlate\Meta\Traits\HasLocation;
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

	}


	public function add_box( WP_Post $post ): void {

		if ( ! $this->prepare_box( (string) $post->ID ) ) {
			return;
		}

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

		$capabilities = 'page' === $post->post_type ? array( 'edit_page', 'edit_post' ) : array( 'edit_post' );

		$this->save_checked( $object_id, $object_id, ...$capabilities );

	}


	protected function is_box_screen( WP_Screen $screen ): bool {

		return 'post' === $screen->base && in_array( $screen->post_type, $this->locations, true );

	}

}
