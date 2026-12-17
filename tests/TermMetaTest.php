<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\Core\Field\LinkField;
use ThemePlate\Meta\TermMeta;
use WP_UnitTestCase;

class TermMetaTest extends WP_UnitTestCase {
	private const KEY = 'note';

	private TermMeta $meta_box;

	public function setUp(): void {
		parent::setUp();

		$this->meta_box = new TermMeta( 'Test' );
	}

	public function tearDown(): void {
		$_POST = array();

		parent::tearDown();
	}

	/** @return array<string, array{bool}> */
	public static function for_term_ids(): array {
		return array(
			'term_taxonomy_id matches no term'         => array( false ),
			'term_taxonomy_id is another term term_id' => array( true ),
		);
	}

	/** @dataProvider for_term_ids */
	public function test_creating_a_term_saves_under_its_term_id( bool $with_other_term ): void {
		$other_id = $this->prepare_save( $with_other_term );

		$this->post_values( 0 );

		$ids = wp_insert_term( 'Target', 'category' );

		$this->assertIsArray( $ids );
		$this->assert_saved_under_term_id( (int) $ids['term_id'], (int) $ids['term_taxonomy_id'], $other_id );
	}

	/** @dataProvider for_term_ids */
	public function test_updating_a_term_saves_under_its_term_id( bool $with_other_term ): void {
		$other_id = $this->prepare_save( $with_other_term );

		$ids = wp_insert_term( 'Target', 'category' );

		$this->assertIsArray( $ids );
		$this->post_values( (int) $ids['term_id'] );
		$this->assertIsArray( wp_update_term( (int) $ids['term_id'], 'category' ) );
		$this->assert_saved_under_term_id( (int) $ids['term_id'], (int) $ids['term_taxonomy_id'], $other_id );
	}

	/**
	 * Makes the next category term get a term_taxonomy_id that differs from its term_id.
	 * With $with_other_term, that term_taxonomy_id is the term_id of another category
	 * term holding an earlier value, which is returned; otherwise it is no term's id.
	 */
	private function prepare_save( bool $with_other_term ): int {
		global $wpdb;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->meta_box->location( 'category' )->fields( array( self::KEY => array( 'type' => 'text' ) ) );
		$this->meta_box->create();

		$term = array(
			'name' => 'Pad',
			'slug' => 'pad',
		);

		if ( ! $with_other_term ) {
			// A term row with no taxonomy moves the term_id counter ahead.
			$wpdb->insert( $wpdb->terms, $term );

			return 0;
		}

		$taxonomy = array(
			'term_id'     => 0,
			'taxonomy'    => 'pad',
			'description' => '',
		);

		// Read the term_taxonomy_id counter: the other term takes the next id, the target the one after.
		$wpdb->insert( $wpdb->term_taxonomy, $taxonomy );

		$other_id = $wpdb->insert_id + 2;

		$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => $wpdb->insert_id ) );

		$term['term_id']      = $other_id;
		$taxonomy['term_id']  = $other_id;
		$taxonomy['taxonomy'] = 'category';

		$wpdb->insert( $wpdb->terms, $term );
		$wpdb->insert( $wpdb->term_taxonomy, $taxonomy );
		add_term_meta( $other_id, self::KEY, 'old' );

		return $other_id;
	}

	private function post_values( int $nonce_id ): void {
		$_POST = array(
			'themeplate_test_' . $nonce_id => wp_create_nonce( 'save_themeplate_test' ),
			'themeplate'                   => array( self::KEY => 'new' ),
		);
	}

	private function assert_saved_under_term_id( int $term_id, int $tt_id, int $other_id ): void {
		$this->assertNotSame( $term_id, $tt_id );

		if ( 0 === $other_id ) {
			$this->assertNull( get_term( $tt_id, 'category' ) );
		} else {
			$this->assertSame( $other_id, $tt_id );
			$this->assertSame( array( 'old' ), get_term_meta( $other_id, self::KEY, false ) );
		}

		$this->assertSame( array( 'new' ), get_term_meta( $term_id, self::KEY, false ) );
	}

	public function test_firing_create_actually_add_hooks(): void {
		$location = 'test';

		$this->meta_box->location( $location );
		$this->meta_box->create();

		$this->assertSame( 10, has_filter( $location . '_add_form', array( $this->meta_box, 'add_box' ) ) );
		$this->assertSame( 10, has_filter( $location . '_edit_form', array( $this->meta_box, 'add_box' ) ) );
		$this->assertSame( 10, has_filter( 'saved_' . $location, array( $this->meta_box, 'save_data' ) ) );
		$this->assertSame( 10, has_filter( 'admin_footer', array( $this->meta_box, 'maybe_wanted_page' ) ) );
	}

	public function test_get_config(): void {
		$config = $this->meta_box->get_config();

		$this->assertSame( array(), $config->get_fields() );

		$this->meta_box->fields( array( 'test' => array( 'type' => 'link' ) ) );

		$config = $this->meta_box->get_config();
		$fields = $config->get_fields();

		$this->assertArrayHasKey( 'test', $fields );
		$this->assertInstanceOf( LinkField::class, $fields['test'] );
	}
}
