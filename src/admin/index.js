import { createRoot, render } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';
import apiFetch from '@wordpress/api-fetch';

import '@fontsource-variable/manrope';
import './styles/components.css';
import './styles/app.css';

import { config } from './data.js';
import App from './App.jsx';

apiFetch.use( apiFetch.createNonceMiddleware( config.wpNonce ) );

// Wait for the DOM so add-ons such as TukiFlow Pro, which load after this
// bundle, have registered their filters before the first render.
domReady( () => {
	const root = document.getElementById( 'tfdc-admin-root' );
	if ( ! root ) {
		return;
	}

	if ( createRoot ) {
		createRoot( root ).render( <App /> );
	} else {
		render( <App />, root );
	}
} );
