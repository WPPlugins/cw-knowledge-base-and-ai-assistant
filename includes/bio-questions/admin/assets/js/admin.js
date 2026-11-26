/**
 * BIO Questions admin JavaScript.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var buttons = document.querySelectorAll( '.bio-confirm' );

		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].addEventListener( 'click', function ( event ) {
				var message = this.getAttribute( 'data-confirm' );

				if ( message && ! window.confirm( message ) ) {
					event.preventDefault();
				}
			} );
		}
	} );
}() );
