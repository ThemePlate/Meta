<?php

/**
 * Setup meta boxes
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Meta;

use ThemePlate\Core\StorageHandler;

class MetaHandler extends StorageHandler {

	protected string $data_type;


	public function __construct( string $data_type ) {

		$this->data_type = $data_type;

	}


	protected function read( string $key, string $current_id, bool $single ): mixed {

		$stored = get_metadata( $this->data_type, (int) $current_id, $key, $single ) ?? '';

		// get_metadata() returns false for object id 0 (add-new screens) and when a short-circuit filter says so.
		return false === $stored ? null : $stored;

	}

}
