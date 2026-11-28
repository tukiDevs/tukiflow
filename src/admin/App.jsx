import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';

import { config } from './data.js';
import Header from './components/Header.jsx';
import Snackbars from './components/Snackbars.jsx';
import Home from './screens/Home.jsx';
import LandingPages from './screens/LandingPages.jsx';
import CreateLandingPage from './screens/CreateLandingPage.jsx';
import BuyNow from './screens/BuyNow.jsx';
import Settings from './screens/Settings.jsx';
import Analytics from './screens/Analytics.jsx';
import { ProActionButton } from './ProUpsell.jsx';

const SCREENS = {
	home: { title: __( 'Home', 'tukiflow-direct-checkout-woocommerce' ), Component: Home },
	'landing-pages': { title: __( 'Landing pages', 'tukiflow-direct-checkout-woocommerce' ), Component: LandingPages },
	'create-landing-page': { title: __( 'Landing pages', 'tukiflow-direct-checkout-woocommerce' ), Component: CreateLandingPage },
	'buy-now': { title: __( 'Buy Now', 'tukiflow-direct-checkout-woocommerce' ), Component: BuyNow },
	analytics: { title: __( 'Analytics', 'tukiflow-direct-checkout-woocommerce' ), Component: Analytics },
	settings: { title: __( 'Settings', 'tukiflow-direct-checkout-woocommerce' ), Component: Settings },
};

/**
 * One closable notice after the store's 25th paid TukiFlow order. The server
 * only sends it on TukiFlow screens, once per user, and never with Pro licensed.
 */
function MilestoneNotice() {
	const milestone = config.milestone;
	const [ open, setOpen ] = useState( !! milestone );

	if ( ! open ) {
		return null;
	}

	function close() {
		setOpen( false );
		apiFetch( { url: config.homeDismissUrl, method: 'POST', data: { id: milestone.dismissId } } ).catch( () => {} );
	}

	return (
		<div className="tf-card tf-milestone" role="status">
			<div>
				<strong>
					{ /* translators: %d: number of paid orders, e.g. 25. */ sprintf( __( '%d paid orders came through TukiFlow. Nice work!', 'tukiflow-direct-checkout-woocommerce' ), milestone.count ) }
				</strong>{ ' ' }
				<span className="tf-muted">{ __( 'TukiFlow Pro shows which pages and buttons bring them in, and adds order bumps and multi-product pages to grow each order.', 'tukiflow-direct-checkout-woocommerce' ) }</span>
			</div>
			<div className="tf-milestone__actions">
				<ProActionButton variant="secondary" />
				<button type="button" className="tf-dismiss" aria-label={ __( 'Dismiss', 'tukiflow-direct-checkout-woocommerce' ) } onClick={ close }>×</button>
			</div>
		</div>
	);
}

/**
 * Shared layout for every TukiFlow admin screen.
 *
 * The screen comes from the WordPress submenu page being viewed, so the
 * WordPress menu stays the only navigation.
 */
export default function App() {
	/**
	 * Filters the admin screen components, keyed by screen name.
	 *
	 * Add-ons register the WordPress page with the `tfdc_admin_screens` PHP
	 * filter and its component here. Each entry is `{ title, Component }`.
	 */
	const screens = applyFilters( 'tukiflow.admin.screens', { ...SCREENS } );
	const screen = screens[ config.screen ] || SCREENS.home;
	const { Component } = screen;

	return (
		<div className="tf-app">
			<Header />
			<main className="tf-main">
				<div className="tf-wrap">
					<MilestoneNotice />
					<Component />
				</div>
			</main>
			<Snackbars />
		</div>
	);
}
