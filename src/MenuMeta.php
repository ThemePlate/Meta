<?php

/**
 * Setup post meta boxes
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Meta;

use ThemePlate\Core\Helper\BoxHelper;
use WP_Screen;

class MenuMeta extends BaseMeta {

	/** @var string[] */
	protected array $locations = array();

	protected string $object_type = 'post';


	protected function initialize( array &$config ): void {

		$this->locations = array( 'nav_menu_item' );

	}


	protected function fields_group_key(): string {

		return parent::fields_group_key() . '_' . $this->current_id;

	}


	protected function register_box_hooks(): void {

		$priority = BoxHelper::get_priority( $this->config );

		add_action( 'wp_nav_menu_item_custom_fields', array( $this, 'add_box' ), $priority );
		add_action( 'save_post_nav_menu_item', array( $this, 'save_data' ) );

	}


	public function add_box( string $item_id ): void {

		if ( ! $this->prepare_box( $item_id ) ) {
			return;
		}

		$this->layout_postbox( $item_id );

	}


	public function save_data( int $object_id ): void {

		$this->current_id = $object_id;

		$this->save_checked( $object_id, $object_id, 'edit_theme_options' );

	}


	protected function is_box_screen( WP_Screen $screen ): bool {

		return 'nav-menus' === $screen->base;

	}

}
