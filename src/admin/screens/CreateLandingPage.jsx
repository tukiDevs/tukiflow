import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';

import { config, urls } from '../data.js';
import { PageHeader } from '../components/Header.jsx';
import { ProSpot, isProActive } from '../ProUpsell.jsx';

function slugify( value ) {
	return value.toLowerCase().trim().replace( /[^a-z0-9]+/g, '-' ).replace( /^-+|-+$/g, '' );
}

function cleanName( name ) {
	return ( name || '' ).replace( /\s*\(.*\)\s*$/, '' );
}

/**
 * Debounced search through one of TukiFlow's admin-ajax search actions.
 *
 * @param {string} action   AJAX action.
 * @param {string} security Nonce.
 * @param {string} term     Search term.
 * @return {{results: Array, searching: boolean, error: string|null}} Search state.
 */
function useAjaxSearch( action, security, term ) {
	const [ state, setState ] = useState( { results: [], searching: false, error: null } );

	useEffect( () => {
		if ( ! term.trim() ) {
			setState( { results: [], searching: false, error: null } );
			return undefined;
		}

		setState( ( current ) => ( { ...current, searching: true, error: null } ) );
		const controller = new window.AbortController();
		const timer = setTimeout( async () => {
			try {
				const response = await window.fetch( config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					signal: controller.signal,
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: new window.URLSearchParams( { action, security, term } ),
				} );
				const data = await response.json();
				if ( ! response.ok ) {
					throw new Error( data?.data?.message || __( 'Search failed. Please try again.', 'tukiflow-direct-checkout-woocommerce' ) );
				}
				setState( { results: Array.isArray( data ) ? data : [], searching: false, error: null } );
			} catch ( err ) {
				if ( err?.name !== 'AbortError' ) {
					setState( { results: [], searching: false, error: err?.message || __( 'Search failed. Please try again.', 'tukiflow-direct-checkout-woocommerce' ) } );
				}
			}
		}, 250 );

		return () => {
			clearTimeout( timer );
			controller.abort();
		};
	}, [ action, security, term ] );

	return state;
}

/**
 * A search result as a selected product.
 *
 * @param {Object} item Product from the search or `config.preselectedProduct`.
 * @return {Object} Selected product.
 */
function toSelected( item ) {
	return {
		id: parseInt( item.id, 10 ),
		name: item.name,
		image: item.image,
		regularPrice: item.regular_price,
		salePrice: item.sale_price,
		variations: Array.isArray( item.variations ) ? item.variations : [],
		variationId: 0,
		quantity: 1,
	};
}

function Price( { regular, sale } ) {
	if ( sale ) {
		return <span className="tukiflow-product-price"><del>{ regular }</del> <ins>{ sale }</ins></span>;
	}
	return regular ? <span className="tukiflow-product-price">{ regular }</span> : null;
}

function Steps( { step } ) {
	const steps = [ __( 'Product', 'tukiflow-direct-checkout-woocommerce' ), __( 'Details', 'tukiflow-direct-checkout-woocommerce' ) ];

	return (
		<ol className="tf-steps" aria-label={ __( 'Progress', 'tukiflow-direct-checkout-woocommerce' ) }>
			{ steps.map( ( label, index ) => {
				const number = index + 1;
				let state = '';
				if ( number === step ) {
					state = ' is-current';
				} else if ( number < step ) {
					state = ' is-done';
				}

				return (
					<li key={ label } className={ `tf-step${ state }` } aria-current={ number === step ? 'step' : undefined }>
						<b>{ number }</b>
						{ label }
						{ index < steps.length - 1 && <span className="tf-step__sep" aria-hidden="true" /> }
					</li>
				);
			} ) }
		</ol>
	);
}

export default function CreateLandingPage() {
	/**
	 * Filters how many products one landing page can offer.
	 *
	 * The free plugin sells one product per page; TukiFlow Pro raises the limit.
	 */
	const maxProducts = useMemo( () => Math.max( 1, parseInt( applyFilters( 'tukiflow.landingPages.maxProducts', 1 ), 10 ) || 1 ), [] );
	const isMulti = maxProducts > 1;

	/**
	 * Filters the help line under the product step heading.
	 */
	const productHint = useMemo( () => String( applyFilters(
		'tukiflow.landingPages.productHint',
		__( 'For products with options such as size, shoppers choose on the page. You can change the product later in the page editor.', 'tukiflow-direct-checkout-woocommerce' )
	) ), [] );

	/**
	 * Filters an optional component rendered next to each selected product's
	 * quantity. It receives `{ product, index, update }`; `update( changes )`
	 * merges extra keys into that product.
	 */
	const ProductControls = useMemo( () => {
		const component = applyFilters( 'tukiflow.landingPages.ProductControls', null );
		return 'function' === typeof component ? component : null;
	}, [] );

	/**
	 * Filters extra field components shown on the Details step.
	 *
	 * Each receives `{ extra, setExtra, products, coupon, setCoupon }`.
	 * `setExtra( changes )` merges values that are sent with the create
	 * request, so `tfdc_rest_landing_page_validate` and
	 * `tfdc_rest_landing_page_created` can read them from the body.
	 */
	const extraFields = useMemo( () => {
		const fields = applyFilters( 'tukiflow.landingPages.createFields', [] );
		return Array.isArray( fields ) ? fields.filter( ( field ) => 'function' === typeof field ) : [];
	}, [] );

	const [ step, setStep ] = useState( 1 );
	const [ productTerm, setProductTerm ] = useState( '' );
	// The product screens open this flow with `product_id`, already chosen.
	const [ selected, setSelected ] = useState( () => ( config.preselectedProduct ? [ toSelected( config.preselectedProduct ) ] : [] ) );
	const [ title, setTitle ] = useState( '' );
	const [ slug, setSlug ] = useState( '' );
	const [ slugEdited, setSlugEdited ] = useState( false );
	const [ couponTerm, setCouponTerm ] = useState( '' );
	const [ coupon, setCoupon ] = useState( null );
	const [ extra, setExtra ] = useState( {} );
	const [ creating, setCreating ] = useState( false );
	const [ error, setError ] = useState( null );

	const products = useAjaxSearch( 'tfdc_search_products', config.wcSearchNonce, productTerm );
	const coupons = useAjaxSearch( 'tfdc_search_coupons', config.couponSearchNonce, couponTerm );

	useEffect( () => {
		if ( ! slugEdited ) {
			setSlug( slugify( title ) );
		}
	}, [ title, slugEdited ] );

	function toggleProduct( item ) {
		const id = parseInt( item.id, 10 );
		setError( null );
		setSelected( ( current ) => {
			if ( current.some( ( product ) => product.id === id ) ) {
				return current.filter( ( product ) => product.id !== id );
			}

			const product = toSelected( item );

			if ( ! isMulti ) {
				return [ product ];
			}

			return current.length >= maxProducts ? current : [ ...current, product ];
		} );
	}

	function updateProduct( id, changes ) {
		setSelected( ( current ) => current.map( ( product ) => ( product.id === id ? { ...product, ...changes } : product ) ) );
	}

	function updateExtra( changes ) {
		setExtra( ( current ) => ( { ...current, ...changes } ) );
	}

	function goToDetails() {
		if ( ! selected.length ) {
			setError( __( 'Choose a product to continue.', 'tukiflow-direct-checkout-woocommerce' ) );
			return;
		}

		if ( ! title ) {
			setTitle( cleanName( selected[ 0 ].name ) );
		}
		setError( null );
		setStep( 2 );
	}

	async function create() {
		if ( ! title.trim() ) {
			setError( __( 'Enter a page title.', 'tukiflow-direct-checkout-woocommerce' ) );
			return;
		}

		setCreating( true );
		setError( null );

		try {
			/**
			 * Filters the body sent to create the landing page.
			 *
			 * The context holds every selected product, with any keys that
			 * `ProductControls` added, and the extra field values.
			 */
			const data = applyFilters(
				'tukiflow.landingPages.createRequest',
				{
					...extra,
					title,
					slug,
					product_id: selected[ 0 ].id,
					quantity: selected[ 0 ].quantity,
					variation_id: selected[ 0 ].variationId || 0,
					coupon_id: coupon?.id || 0,
				},
				{ products: selected, extra }
			);

			const created = await apiFetch( {
				url: config.landingPagesUrl,
				method: 'POST',
				data,
			} );

			window.location.href = created.edit_url;
		} catch ( err ) {
			setError( err?.message || __( 'The landing page could not be created. Please try again.', 'tukiflow-direct-checkout-woocommerce' ) );
			setCreating( false );
		}
	}

	const selectedIds = selected.map( ( product ) => product.id );

	return (
		<div className="tf-flow">
			<PageHeader
				title={ __( 'Create landing page', 'tukiflow-direct-checkout-woocommerce' ) }
				description={ __( 'TukiFlow creates a draft page with your product and WooCommerce checkout, then opens it in the editor.', 'tukiflow-direct-checkout-woocommerce' ) }
			>
				<a className="tf-btn tf-btn--tertiary" href={ urls[ 'landing-pages' ] }>{ __( 'Cancel', 'tukiflow-direct-checkout-woocommerce' ) }</a>
			</PageHeader>

			<Steps step={ step } />

			<div className="tf-card">
				<div className="tf-card__body" style={ { padding: 24 } }>
					{ error && <div className="tf-notice" role="alert">{ error }</div> }

					{ step === 1 && (
						<>
							<h2 style={ { margin: '0 0 4px', fontSize: 18 } }>
								{ isMulti
									? __( 'Which products should this page offer?', 'tukiflow-direct-checkout-woocommerce' )
									: __( 'Which product is this page for?', 'tukiflow-direct-checkout-woocommerce' ) }
							</h2>
							<p className="tf-muted" style={ { margin: 0 } }>{ productHint }</p>

							<div className="tf-field">
								<label htmlFor="tf-product-search">{ __( 'Search products', 'tukiflow-direct-checkout-woocommerce' ) }</label>
								<input
									id="tf-product-search"
									className="tf-input"
									type="search"
									value={ productTerm }
									onChange={ ( event ) => setProductTerm( event.target.value ) }
									placeholder={ __( 'Search by name or SKU', 'tukiflow-direct-checkout-woocommerce' ) }
									autoComplete="off"
								/>
							</div>

							<div aria-live="polite" className="tf-muted tf-small" style={ { marginTop: 8 } }>
								{ products.searching && __( 'Searching…', 'tukiflow-direct-checkout-woocommerce' ) }
								{ products.error }
								{ productTerm && ! products.searching && ! products.error && ! products.results.length && __( 'No matching products in stock.', 'tukiflow-direct-checkout-woocommerce' ) }
							</div>

							{ !! products.results.length && (
								<div className="tf-picks">
									{ products.results.map( ( item ) => {
										const id = parseInt( item.id, 10 );
										return (
											<button
												key={ id }
												type="button"
												className="tf-pick"
												aria-pressed={ selectedIds.includes( id ) }
												onClick={ () => toggleProduct( item ) }
											>
												{ item.image ? <img className="tf-thumb" src={ item.image } alt="" /> : <span className="tf-thumb" aria-hidden="true" /> }
												<span style={ { flex: 1, minWidth: 0 } }>{ cleanName( item.name ) }</span>
												<Price regular={ item.regular_price } sale={ item.sale_price } />
											</button>
										);
									} ) }
								</div>
							) }

							{ !! selected.length && (
								<div style={ { marginTop: 20 } }>
									<div className="tf-field__label">{ isMulti ? __( 'Selected products', 'tukiflow-direct-checkout-woocommerce' ) : __( 'Selected product', 'tukiflow-direct-checkout-woocommerce' ) }</div>
									<div className="tukiflow-selected-products">
										{ selected.map( ( product, index ) => (
											<div className="tukiflow-selected-product" key={ product.id }>
												<div className="tukiflow-product-thumb" aria-hidden="true">
													{ product.image ? <img src={ product.image } alt="" /> : <span>{ product.name.charAt( 0 ).toUpperCase() }</span> }
												</div>
												<div className="tukiflow-product-info">
													<span className="tukiflow-product-name">{ cleanName( product.name ) }</span>
													<Price regular={ product.regularPrice } sale={ product.salePrice } />
												</div>
												<div className="tukiflow-product-actions">
													{ !! product.variations?.length && (
														<div className="tukiflow-product-qty tukiflow-product-variation">
															<label htmlFor={ `tf-variation-${ product.id }` }>{ __( 'Default option', 'tukiflow-direct-checkout-woocommerce' ) }</label>
															<select
																id={ `tf-variation-${ product.id }` }
																value={ String( product.variationId || 0 ) }
																onChange={ ( event ) => updateProduct( product.id, { variationId: parseInt( event.target.value, 10 ) || 0 } ) }
															>
																<option value="0">{ __( 'Store default', 'tukiflow-direct-checkout-woocommerce' ) }</option>
																{ product.variations.map( ( variation ) => (
																	<option key={ variation.id } value={ String( variation.id ) }>{ variation.label }</option>
																) ) }
															</select>
														</div>
													) }
													<div className="tukiflow-product-qty">
														<label htmlFor={ `tf-qty-${ product.id }` }>{ __( 'Quantity', 'tukiflow-direct-checkout-woocommerce' ) }</label>
														<input
															id={ `tf-qty-${ product.id }` }
															type="number"
															min="1"
															value={ String( product.quantity ) }
															onChange={ ( event ) => updateProduct( product.id, { quantity: Math.max( 1, parseInt( event.target.value, 10 ) || 1 ) } ) }
														/>
													</div>
													{ ProductControls && (
														<ProductControls product={ product } index={ index } update={ ( changes ) => updateProduct( product.id, changes ) } />
													) }
													<button
														type="button"
														className="tukiflow-remove"
														onClick={ () => toggleProduct( { id: product.id } ) }
														aria-label={ /* translators: %s: product name. */ sprintf( __( 'Remove %s', 'tukiflow-direct-checkout-woocommerce' ), cleanName( product.name ) ) }
													>
														<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4.5 4.5l7 7M11.5 4.5l-7 7" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" /></svg>
													</button>
												</div>
											</div>
										) ) }
									</div>
								</div>
							) }

							{ ! isMulti && (
								<div style={ { marginTop: 16 } }>
									<ProSpot
										label={ __( '+ Add another product', 'tukiflow-direct-checkout-woocommerce' ) }
										description={ __( 'Sell several products on one page and let shoppers choose what goes in their order.', 'tukiflow-direct-checkout-woocommerce' ) }
									/>
								</div>
							) }
						</>
					) }

					{ step === 2 && (
						<div className="tf-grid2">
							<div>
								<h2 style={ { margin: '0 0 4px', fontSize: 18 } }>{ __( 'Page details', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
								<div className="tf-field">
									<label htmlFor="tf-page-title">{ __( 'Page title', 'tukiflow-direct-checkout-woocommerce' ) }</label>
									<input id="tf-page-title" className="tf-input" type="text" value={ title } onChange={ ( event ) => setTitle( event.target.value ) } />
								</div>
								<div className="tf-field">
									<label htmlFor="tf-page-slug">{ __( 'Page address', 'tukiflow-direct-checkout-woocommerce' ) }</label>
									<input
										id="tf-page-slug"
										className="tf-input"
										type="text"
										value={ slug }
										onChange={ ( event ) => {
											setSlugEdited( true );
											setSlug( event.target.value.toLowerCase().replace( /[^a-z0-9-]+/g, '' ).replace( /-+/g, '-' ) );
										} }
									/>
									<span className="tf-muted tf-small">{ `${ config.siteUrl || '/' }${ slug }` }</span>
								</div>
								<div className="tf-field">
									<label htmlFor="tf-coupon-search">{ __( 'Coupon (optional)', 'tukiflow-direct-checkout-woocommerce' ) }</label>
									{ coupon ? (
										<div className="tukiflow-selected-product tukiflow-selected-coupon">
											<div className="tukiflow-coupon-badge" aria-hidden="true">%</div>
											<div className="tukiflow-product-info">
												<span className="tukiflow-product-name">{ coupon.code }</span>
												{ coupon.details && <span className="tukiflow-coupon-details">{ coupon.details }</span> }
											</div>
											<button
												type="button"
												className="tukiflow-remove"
												onClick={ () => setCoupon( null ) }
												aria-label={ /* translators: %s: coupon code. */ sprintf( __( 'Remove coupon %s', 'tukiflow-direct-checkout-woocommerce' ), coupon.code ) }
											>
												<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4.5 4.5l7 7M11.5 4.5l-7 7" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" /></svg>
											</button>
										</div>
									) : (
										<>
											<input
												id="tf-coupon-search"
												className="tf-input"
												type="search"
												value={ couponTerm }
												onChange={ ( event ) => setCouponTerm( event.target.value ) }
												placeholder={ __( 'Search coupons', 'tukiflow-direct-checkout-woocommerce' ) }
												autoComplete="off"
											/>
											<div aria-live="polite" className="tf-muted tf-small">
												{ coupons.searching && __( 'Searching…', 'tukiflow-direct-checkout-woocommerce' ) }
												{ coupons.error }
												{ couponTerm && ! coupons.searching && ! coupons.error && ! coupons.results.length && __( 'No coupons found.', 'tukiflow-direct-checkout-woocommerce' ) }
											</div>
											{ !! coupons.results.length && (
												<div className="tf-picks" style={ { marginTop: 4 } }>
													{ coupons.results.map( ( item ) => (
														<button
															key={ item.id }
															type="button"
															className="tf-pick"
															onClick={ () => {
																setCoupon( item );
																setCouponTerm( '' );
															} }
														>
															<span className="tukiflow-coupon-result-badge" aria-hidden="true">%</span>
															<span>{ item.label }</span>
														</button>
													) ) }
												</div>
											) }
											<span className="tf-muted tf-small">{ __( 'Applied automatically when the page loads, if the cart qualifies.', 'tukiflow-direct-checkout-woocommerce' ) }</span>
										</>
									) }
								</div>
								{ extraFields.map( ( Field, index ) => (
									<Field key={ index } extra={ extra } setExtra={ updateExtra } products={ selected } coupon={ coupon } setCoupon={ setCoupon } />
								) ) }
								{ ! isProActive() && (
								<div className="tf-field">
									<ProSpot
										label={ __( '+ Add an order bump', 'tukiflow-direct-checkout-woocommerce' ) }
										description={ __( 'Offer one extra product at checkout that shoppers add with a tick.', 'tukiflow-direct-checkout-woocommerce' ) }
									/>
								</div>
								) }
							</div>
							<div className="tf-card" style={ { marginTop: 34, background: '#faf9fd' } }>
								<div className="tf-card__body" style={ { display: 'grid', gap: 10 } }>
									<strong>{ __( 'Summary', 'tukiflow-direct-checkout-woocommerce' ) }</strong>
									<div>
										<span className="tf-muted tf-small">{ __( 'Products', 'tukiflow-direct-checkout-woocommerce' ) }</span><br />
										{ selected.map( ( product ) => `${ cleanName( product.name ) } × ${ product.quantity }` ).join( ', ' ) }
									</div>
									<div className="tf-muted tf-small">{ __( 'The page is saved as a draft, so you can review it before publishing.', 'tukiflow-direct-checkout-woocommerce' ) }</div>
								</div>
							</div>
						</div>
					) }

					<div className="tf-flow__footer">
						{ step === 1 ? (
							<a className="tf-btn tf-btn--tertiary" href={ urls[ 'landing-pages' ] }>{ __( 'Cancel', 'tukiflow-direct-checkout-woocommerce' ) }</a>
						) : (
							<button type="button" className="tf-btn tf-btn--secondary" onClick={ () => setStep( 1 ) } disabled={ creating }>
								{ __( 'Back', 'tukiflow-direct-checkout-woocommerce' ) }
							</button>
						) }
						{ step === 1 ? (
							<button type="button" className="tf-btn tf-btn--primary" onClick={ goToDetails }>
								{ __( 'Continue', 'tukiflow-direct-checkout-woocommerce' ) }
							</button>
						) : (
							<button type="button" className="tf-btn tf-btn--primary" onClick={ create } disabled={ creating }>
								{ creating ? __( 'Creating…', 'tukiflow-direct-checkout-woocommerce' ) : __( 'Create draft page', 'tukiflow-direct-checkout-woocommerce' ) }
							</button>
						) }
					</div>
				</div>
			</div>
		</div>
	);
}
