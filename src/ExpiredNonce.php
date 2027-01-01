<?php

/**
 * Keep the box nonces of an open edit screen fresh, and tell the editor when a save skipped a box
 *
 * @package ThemePlate
 */

namespace ThemePlate\Meta;

/** @internal */
class ExpiredNonce {

	public const RESPONSE_KEY = 'themeplate_meta_nonces';
	public const QUERY_ARG    = 'themeplate_unsaved';
	public const NOTICE_FLAG  = 'themeplate_unsaved_notice';


	/**
	 * Adds a renewed nonce to the Heartbeat response.
	 *
	 * @param array<string, mixed> $response
	 * @return array<string, mixed>
	 */
	public static function renew( array $response, string $name, string $action ): array {

		$nonces = (array) ( $response[ self::RESPONSE_KEY ] ?? array() );

		$nonces[ $name ] = wp_create_nonce( $action );

		$response[ self::RESPONSE_KEY ] = $nonces;

		return $response;

	}


	/**
	 * Marks the page that the edit form redirects to. Both editors read the mark from its URL.
	 */
	public static function report(): void {

		add_filter( 'redirect_post_location', array( self::class, 'mark_location' ) );

	}


	public static function mark_location( string $location ): string {

		return add_query_arg( self::QUERY_ARG, '1', $location );

	}


	/**
	 * @param string[] $query_args
	 * @return string[]
	 */
	public static function removable_query_args( array $query_args ): array {

		$query_args[] = self::QUERY_ARG;

		return $query_args;

	}


	public static function print_notice(): void {

		if ( ! isset( $_GET[ self::QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen || 'post' !== $screen->base || $screen->is_block_editor() ) {
			return;
		}

		// Another plugin can bring its own copy of this class under another namespace.
		if ( isset( $GLOBALS[ self::NOTICE_FLAG ] ) ) {
			return;
		}

		$GLOBALS[ self::NOTICE_FLAG ] = true;

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'Some fields were not saved. Please enter your changes to them again.' ) // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		);

	}


	/**
	 * Printed after every other script, so it also works where a site removes Heartbeat.
	 */
	public static function print_script(): void {

		// phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		$message = __( 'Some fields were not saved. Your changes to them are still on this page: please save again. If this message comes back, copy your changes and reload the page.' );
		// phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		$unsure = __( 'Some fields may not have been saved. Your changes to them are still on this page: please save again. If this message comes back, copy your changes and reload the page.' );
		$script = <<<'JS'
( function( $, wp, config ) {
	$( document ).on( 'heartbeat-tick.' + config.key, function( event, response ) {
		$.each( response[ config.key ] || {}, function( name, nonce ) {
			// Not a selector: the ID holds "%" when the box title has non-Latin letters.
			$( document.getElementById( name ) ).val( nonce );
		} );
	} );

	if ( ! wp || ! wp.apiFetch || ! wp.data ) {
		return;
	}

	wp.apiFetch.use( function( options, next ) {
		if ( ! /[?&]meta-box-loader=/.test( options.url || '' ) ) {
			return next( options );
		}

		function tell( unsaved, message ) {
			var notices = wp.data.dispatch( 'core/notices' );

			if ( ! unsaved ) {
				notices.removeNotice( config.arg );

				return;
			}

			notices.createErrorNotice( message, { id: config.arg } );

			if ( wp.heartbeat ) {
				// WordPress may wait for minutes before it asks for fresh nonces, so ask now. It renews them only if the Heartbeat nonce is old too.
				$( document ).one( 'heartbeat-send', function( event, data ) {
					data['wp-refresh-metabox-loader-nonces'] = { post_id: $( '#post_ID' ).val() };
				} );
				wp.heartbeat.connectNow();
			}
		}

		return next( options ).then( function( response ) {
			tell( -1 !== ( response.url || '' ).indexOf( config.arg + '=' ), config.message );

			return response;
		}, function( error ) {
			// Without a status there was no answer, so the save can have worked.
			tell( true, error && error.status ? config.message : config.unsure );

			throw error;
		} );
	} );
}( window.jQuery, window.wp, %s ) );
JS;

		$config = array(
			'key'     => self::RESPONSE_KEY,
			'arg'     => self::QUERY_ARG,
			'message' => $message,
			'unsure'  => $unsure,
		);

		wp_print_inline_script_tag( str_replace( '%s', (string) wp_json_encode( $config, JSON_HEX_TAG ), $script ) );

	}

}
