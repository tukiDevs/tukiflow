import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';

import { config, urls } from '../data.js';
import { PageHeader } from '../components/Header.jsx';
import { ProSpot, isProActive } from '../ProUpsell.jsx';

const home = config.home || {};

function dismiss( id ) {
	return apiFetch( { url: config.homeDismissUrl, method: 'POST', data: { id } } ).catch( () => {} );
}

function Hero() {
	return (
		<div className="tf-hero">
			<div>
				<h2>{ __( 'Sell your product from a page built for it', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
				<p>{ __( 'Pick a product and TukiFlow makes a page with your product and WooCommerce checkout together. Shoppers pay without visiting the cart.', 'tukiflow-direct-checkout-woocommerce' ) }</p>
				<a className="tf-btn tf-btn--primary" href={ urls[ 'create-landing-page' ] }>
					{ __( 'Create your first landing page', 'tukiflow-direct-checkout-woocommerce' ) }
				</a>
			</div>
			<div className="tf-illo" aria-hidden="true">
				<div className="tf-illo__card" style={ { left: '4%', top: 18, width: '46%' } }>
					<div className="tf-illo__thumb" />
					<div className="tf-illo__bar" style={ { width: '80%' } } />
					<div className="tf-illo__bar" style={ { width: '45%' } } />
					<div className="tf-illo__btn" />
				</div>
				<div className="tf-illo__card" style={ { right: '4%', top: 0, width: '48%' } }>
					<div style={ { fontSize: 11, fontWeight: 700 } }>{ __( 'Checkout', 'tukiflow-direct-checkout-woocommerce' ) }</div>
					<div className="tf-illo__bar" />
					<div className="tf-illo__bar" />
					<div className="tf-illo__bar" style={ { width: '70%' } } />
					<div className="tf-illo__bar" />
					<div className="tf-illo__bar" style={ { width: '55%' } } />
					<div className="tf-illo__btn" style={ { background: '#00a32a' } } />
				</div>
			</div>
		</div>
	);
}

function Checklist( { onDismiss } ) {
	const items = home.checklist || [];
	const done = items.filter( ( item ) => item.done ).length;
	// Offer one next step at a time.
	const next = items.find( ( item ) => ! item.done );

	return (
		<div className="tf-card">
			<div className="tf-card__head">
				<h2>{ __( 'Get set up', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
				<button type="button" className="tf-btn tf-btn--tertiary" onClick={ onDismiss }>
					{ __( 'Dismiss', 'tukiflow-direct-checkout-woocommerce' ) }
				</button>
			</div>
			<div className="tf-card__body" style={ { paddingTop: 10 } }>
				<div className="tf-muted tf-small">
					{ /* translators: 1: completed steps, 2: total steps. */ sprintf( __( '%1$d of %2$d done', 'tukiflow-direct-checkout-woocommerce' ), done, items.length ) }
				</div>
				<div className="tf-progress" aria-hidden="true">
					<span style={ { width: `${ items.length ? ( done / items.length ) * 100 : 0 }%` } } />
				</div>
				<ul className="tf-list">
					{ items.map( ( item ) => (
						<li key={ item.id }>
							<span className={ `tf-dot${ item.done ? ' tf-dot--done' : '' }` } aria-hidden="true">
								{ item.done && (
									<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#fff" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round"><path d="M5 12l5 5L20 7" /></svg>
								) }
							</span>
							<div className="tf-list__main">
								<strong>
									{ item.title }
									{ item.done && <span className="screen-reader-text"> { __( '(done)', 'tukiflow-direct-checkout-woocommerce' ) }</span> }
								</strong>
								<span className="tf-muted">{ item.description }</span>
							</div>
							{ item === next && (
								<a className="tf-btn tf-btn--secondary" href={ item.url }>{ item.action }</a>
							) }
						</li>
					) ) }
				</ul>
			</div>
		</div>
	);
}

function Suggestions( { items, onDismiss } ) {
	return (
		<div className="tf-card">
			<div className="tf-card__head">
				<h2>{ __( 'Worth a look', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
				<span className="tf-muted tf-small">{ __( 'Based on your store today', 'tukiflow-direct-checkout-woocommerce' ) }</span>
			</div>
			<div className="tf-card__body" style={ { paddingTop: 4, paddingBottom: 4 } }>
				{ items.length ? (
					<ul className="tf-list">
						{ items.map( ( item ) => (
							<li key={ item.id }>
								<span className="tf-sugicon" aria-hidden="true">!</span>
								<div className="tf-list__main">
									<strong>{ item.title }</strong>
									<span className="tf-muted">{ item.description }</span>
									<div><a href={ item.url }>{ item.action }</a></div>
								</div>
								<button
									type="button"
									className="tf-dismiss"
									aria-label={ /* translators: %s: suggestion title. */ sprintf( __( 'Dismiss: %s', 'tukiflow-direct-checkout-woocommerce' ), item.title ) }
									onClick={ () => onDismiss( item.id ) }
								>
									×
								</button>
							</li>
						) ) }
					</ul>
				) : (
					<p className="tf-muted" style={ { margin: '14px 0' } }>{ __( 'Nothing needs your attention right now.', 'tukiflow-direct-checkout-woocommerce' ) }</p>
				) }
			</div>
		</div>
	);
}

function RecentPages() {
	const pages = home.recent || [];

	return (
		<div className="tf-card">
			<div className="tf-card__head">
				<h2>{ __( 'Recent landing pages', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
				<a className="tf-btn tf-btn--tertiary" href={ urls[ 'landing-pages' ] }>{ __( 'All landing pages', 'tukiflow-direct-checkout-woocommerce' ) }</a>
			</div>
			<div className="tf-card__body" style={ { paddingTop: 4, paddingBottom: 4 } }>
				<ul className="tf-list">
					{ pages.map( ( page ) => (
						<li key={ page.id } style={ { alignItems: 'center' } }>
							<div className="tf-list__main">
								<a className="tf-table__title" href={ page.editUrl }>{ page.title || __( '(no title)', 'tukiflow-direct-checkout-woocommerce' ) }</a>
								<div className="tf-muted tf-small">{ [ page.product, page.modified ].filter( Boolean ).join( ' · ' ) }</div>
							</div>
							<span className={ `tf-badge tf-badge--${ page.status }` }>{ page.statusLabel }</span>
						</li>
					) ) }
				</ul>
			</div>
		</div>
	);
}

/**
 * Paid orders tagged by TukiFlow (Buy Now, landing pages, [tukiflow] pages)
 * in the last 30 days.
 */
function OrdersCard() {
	const orders = home.orders || {};
	const count = orders.orders || 0;

	return (
		<div className="tf-card tf-stat">
			<span className="tf-muted">{ __( 'Orders from TukiFlow', 'tukiflow-direct-checkout-woocommerce' ) }</span>
			<span className="tf-stat__value">
				{ /* translators: %d: number of paid orders. */ sprintf( _n( '%d order', '%d orders', count, 'tukiflow-direct-checkout-woocommerce' ), count ) }
			</span>
			<span className="tf-muted tf-small">
				{ /* translators: 1: revenue, 2: number of days. */ sprintf( __( '%1$s in the last %2$d days', 'tukiflow-direct-checkout-woocommerce' ), orders.revenueFormatted || '0', orders.days || 30 ) }
			</span>
			{ isProActive() && urls.analytics ? (
				<a className="tf-small" href={ urls.analytics }>{ __( 'See which page sells best →', 'tukiflow-direct-checkout-woocommerce' ) }</a>
			) : (
				<ProSpot
					label={ __( 'See which page sells best →', 'tukiflow-direct-checkout-woocommerce' ) }
					description={ __( 'TukiFlow Pro breaks these orders down by landing page and Buy Now product, with views, checkouts started and conversion.', 'tukiflow-direct-checkout-woocommerce' ) }
					badge={ false }
				/>
			) }
		</div>
	);
}

export default function Home() {
	const [ showChecklist, setShowChecklist ] = useState( !! home.showChecklist );
	const [ suggestions, setSuggestions ] = useState( home.suggestions || [] );
	const stats = home.stats || {};

	function hideChecklist() {
		setShowChecklist( false );
		dismiss( 'checklist' );
	}

	function hideSuggestion( id ) {
		setSuggestions( ( current ) => current.filter( ( item ) => item.id !== id ) );
		dismiss( id );
	}

	if ( home.isNew ) {
		return (
			<div className="tf-stack">
				<PageHeader
					title={ __( 'Home', 'tukiflow-direct-checkout-woocommerce' ) }
					description={ __( 'Welcome to TukiFlow. Let’s get your first product selling.', 'tukiflow-direct-checkout-woocommerce' ) }
				/>
				<Hero />
				{ showChecklist && <Checklist onDismiss={ hideChecklist } /> }
			</div>
		);
	}

	return (
		<div className="tf-stack">
			<PageHeader
				title={ __( 'Home', 'tukiflow-direct-checkout-woocommerce' ) }
				description={ __( 'What’s happening with your landing pages and Buy Now.', 'tukiflow-direct-checkout-woocommerce' ) }
			>
				<a className="tf-btn tf-btn--primary" href={ urls[ 'create-landing-page' ] }>
					{ __( 'Create landing page', 'tukiflow-direct-checkout-woocommerce' ) }
				</a>
			</PageHeader>

			<div className="tf-stats">
				<div className="tf-card tf-stat">
					<span className="tf-muted">{ __( 'Landing pages', 'tukiflow-direct-checkout-woocommerce' ) }</span>
					<span className="tf-stat__value">
						{ /* translators: %d: number of published landing pages. */ sprintf( _n( '%d published', '%d published', stats.published || 0, 'tukiflow-direct-checkout-woocommerce' ), stats.published || 0 ) }
					</span>
					<span className="tf-muted tf-small">
						{ /* translators: %d: number of unpublished landing pages. */ sprintf( _n( '%d not published', '%d not published', stats.drafts || 0, 'tukiflow-direct-checkout-woocommerce' ), stats.drafts || 0 ) }
					</span>
				</div>
				<div className="tf-card tf-stat">
					<span className="tf-muted">{ __( 'Buy Now', 'tukiflow-direct-checkout-woocommerce' ) }</span>
					<span className="tf-stat__value" style={ { fontSize: 17 } }>{ stats.buyNow }</span>
					<a className="tf-small" href={ urls[ 'buy-now' ] }>{ __( 'Change where it shows', 'tukiflow-direct-checkout-woocommerce' ) }</a>
				</div>
				<OrdersCard />
			</div>

			{ showChecklist && <Checklist onDismiss={ hideChecklist } /> }

			<div className="tf-grid2">
				<Suggestions items={ suggestions } onDismiss={ hideSuggestion } />
				<RecentPages />
			</div>
		</div>
	);
}
