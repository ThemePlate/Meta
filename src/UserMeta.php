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
use WP_User;

class UserMeta extends BaseMeta {

	protected string $object_type = 'user';


	protected function register_box_hooks(): void {

		$priority = BoxHelper::get_priority( $this->config );

		add_action( 'show_user_profile', array( $this, 'add_box' ), $priority );
		add_action( 'edit_user_profile', array( $this, 'add_box' ), $priority );
		add_action( 'user_new_form', array( $this, 'add_box' ), $priority );
		add_action( 'personal_options_update', array( $this, 'save_data' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save_data' ) );
		add_action( 'edit_user_created_user', array( $this, 'save_data' ) );

	}


	/** @param WP_User|string $user */
	public function add_box( $user ): void {

		if ( ! $this->prepare_box( (string) ( $user instanceof WP_User ? $user->ID : 0 ) ) ) {
			return;
		}

		$this->layout_postbox( (string) $this->current_id );

	}


	public function save_data( int $object_id ): void {

		$this->current_id = $object_id;

		$nonce_id = 'edit_user_created_user' === current_action() ? 0 : $object_id;

		$this->save_checked( $nonce_id, $object_id, 'edit_user' );

	}


	protected function is_box_screen( WP_Screen $screen ): bool {

		return in_array( $screen->base, array( 'user', 'user-edit', 'profile' ), true );

	}

}
