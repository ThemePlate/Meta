<?php

/**
 * Setup meta boxes
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Meta;

use ThemePlate\Core\Fields;
use ThemePlate\Core\Form;
use ThemePlate\Core\Handler;
use ThemePlate\Core\Helper\BoxHelper;
use ThemePlate\Core\Helper\FieldsHelper;
use ThemePlate\Core\Helper\FormHelper;
use ThemePlate\Core\Helper\MetaHelper;
use WP_Screen;

abstract class BaseMeta extends Form {

	protected int $current_id = 0;

	protected string $object_type = '';


	public function create(): void {

		$this->register_box_hooks();
		add_action( 'admin_footer', array( $this, 'maybe_wanted_page' ) );

		$this->register();

	}


	/**
	 * Hooks the box into its screens and its save action.
	 */
	protected function register_box_hooks(): void {
	}


	protected function register(): void {

		$this->defer_to_init( array( $this, 'register_meta' ) );

	}


	public function maybe_wanted_page(): void {

		$screen = get_current_screen();

		if ( null === $screen || ! $this->is_box_screen( $screen ) ) {
			return;
		}

		if ( ! MetaHelper::should_display( $this->config, (string) $this->current_id ) ) {
			return;
		}

		FormHelper::enqueue_assets( $screen->base . '.php' );

	}


	/**
	 * Whether the box belongs on the screen, so its assets load there.
	 */
	protected function is_box_screen( WP_Screen $screen ): bool {

		return false;

	}


	/**
	 * Sets the current object, then tells whether its box shows.
	 *
	 * @param string $object_id Checked as given, after setting the current object to its integer value.
	 */
	protected function prepare_box( string $object_id ): bool {

		$this->current_id = (int) $object_id;

		return MetaHelper::should_display( $this->config, $object_id );

	}


	protected function get_handler(): Handler {

		return new MetaHandler( $this->object_type );

	}


	protected function fields_group_key(): string {

		return 'themeplate';

	}


	/** @return array{action: string, name: string} */
	protected function get_nonce_data( int $object_id ): array {

		$form_id = $this->config['form_id'];
		$action  = 'save_' . $this->fields_group_key() . '_' . $form_id;
		$name    = $this->fields_group_key() . '_' . $form_id . '_' . $object_id;

		return compact( 'action', 'name' );

	}


	protected function maybe_nonce_fields( string $current_id ): void {

		$data = $this->get_nonce_data( (int) $current_id );

		wp_nonce_field( $data['action'], $data['name'] );

	}


	protected function can_save( int $object_id ): bool {

		if ( ! $this->fields instanceof Fields || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return false;
		}

		$data = $this->get_nonce_data( $object_id );

		return isset( $_POST[ $data['name'] ] ) && wp_verify_nonce( $_POST[ $data['name'] ], $data['action'] );

	}


	/**
	 * Saves the submitted values once the nonce and every capability check pass.
	 *
	 * @param int    $nonce_id        The id the form's nonce was made for: 0 on add-new screens.
	 * @param int    $object_id       The object whose capabilities are checked and whose values are saved.
	 * @param string ...$capabilities Checked in order against the object id.
	 */
	protected function save_checked( int $nonce_id, int $object_id, string ...$capabilities ): void {

		if ( ! $this->can_save( $nonce_id ) ) {
			return;
		}

		foreach ( $capabilities as $capability ) {
			if ( ! current_user_can( $capability, $object_id ) ) {
				return;
			}
		}

		$this->save( $object_id );

	}


	protected function save( int $object_id ): void {

		if ( ! $this->fields instanceof Fields ) {
			return;
		}

		$config = $this->config;

		foreach ( $this->fields->get_collection() as $field ) {
			$key = $field->data_key( $this->config['data_prefix'] );

			if ( ! isset( $_POST[ $this->fields_group_key() ][ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				continue;
			}

			$stored  = get_metadata( $this->object_type, $object_id, $key, ! $field->get_config( 'repeatable' ) );
			$updated = $_POST[ $this->fields_group_key() ][ $key ]; // phpcs:ignore WordPress.Security.NonceVerification

			if ( is_array( $updated ) ) {
				$updated = BoxHelper::prepare_save( $updated );
				$updated = array_filter( $updated, fn( $value ) => ! MetaHelpers::is_empty_value( $value ) );
			}

			if ( $field->get_config( 'repeatable' ) ) {
				delete_metadata( $this->object_type, absint( $object_id ), $key );

				foreach ( $updated as $i => $value ) {
					if ( 'i-x' === $i ) {
						continue;
					}

					add_metadata( $this->object_type, $object_id, $key, $value );
				}
			} else {
				if ( MetaHelpers::is_empty_value( $updated ) ) {
					if ( ! MetaHelpers::is_empty_value( $stored ) ) {
						delete_metadata( $this->object_type, absint( $object_id ), $key, $stored );
					}

					continue;
				}

				if ( $stored === $updated ) {
					continue;
				}

				update_metadata( $this->object_type, $object_id, $key, $updated, $stored );
			}
		}

	}


	public function register_meta(): void {

		if ( ! $this->fields instanceof Fields ) {
			return;
		}

		$prefix = $this->config['data_prefix'];
		$types  = $this->locations ?? array( '' );

		add_filter( "default_{$this->object_type}_metadata", array( MetaHelpers::class, 'default' ), 10, 5 );

		foreach ( $this->fields->get_collection() as $field ) {
			$args = FieldsHelper::get_schema( $field );

			unset( $args['default'] );

			$args['show_in_rest'] = array( 'schema' => $args );

			$args['single'] = ! $field->get_config( 'repeatable' );

			foreach ( $types as $type ) {
				$args['object_subtype'] = $type;

				add_filter( "themeplate_{$this->object_type}_meta_{$field->data_key( $prefix )}_schema", array( $this, 'build_schema' ) );

				register_meta( $this->object_type, $field->data_key( $prefix ), $args );
			}
		}

	}

}
