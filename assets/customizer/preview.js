/**
 * Tells the Buy Now controls what kind of page the preview shows.
 */
( function ( api ) {
	'use strict';

	api.bind( 'preview-ready', function () {
		var type = 'other';

		if ( document.body.classList.contains( 'single-product' ) ) {
			type = 'product';
		} else if ( document.querySelector( '.tfdc-buy-now-btn' ) ) {
			type = 'shop';
		}

		api.preview.send( 'tfdc-page-type', type );
	} );
}( wp.customize ) );
