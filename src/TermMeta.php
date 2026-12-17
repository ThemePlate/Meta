<?php

/**
 * Setup post meta boxes
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Meta;

use ThemePlate\Core\Helper\BoxHelper;
use ThemePlate\Meta\Traits\HasLocation;
use WP_Screen;
use WP_Term;

class TermMeta extends BaseMeta {

	use HasLocation;


	protected string $object_type = 'term';


	protected function register_box_hooks(): void {

		$priority = BoxHelper::get_priority( $this->config );

		foreach ( $this->locations as $taxonomy ) {
			add_action( $taxonomy . '_add_form', array( $this, 'add_box' ), $priority );
			add_action( $taxonomy . '_edit_form', array( $this, 'add_box' ), $priority );
			add_action( 'saved_' . $taxonomy, array( $this, 'save_data' ), 10, 3 );
		}

	}


	/** @param WP_Term|string $tag */
	public function add_box( $tag ): void {

		if ( ! $this->prepare_box( (string) ( $tag instanceof WP_Term ? $tag->term_id : 0 ) ) ) {
			return;
		}

		$this->layout_postbox( (string) $this->current_id );

	}


	public function save_data( int $term_id, int $tt_id, bool $update ): void {

		$this->save_checked( $update ? $term_id : 0, $term_id, 'edit_term' );

	}


	protected function is_box_screen( WP_Screen $screen ): bool {

		return in_array( $screen->base, array( 'edit-tags', 'term' ), true ) && in_array( $screen->taxonomy, $this->locations, true );

	}

}
