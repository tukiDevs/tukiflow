import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';

import { config, urls } from '../data.js';
import { PageHeader } from '../components/Header.jsx';
import { useToast } from '../components/Snackbars.jsx';

const PER_PAGE = 20;

const FILTERS = [
	{ id: 'all', label: __( 'All', 'tukiflow-direct-checkout-woocommerce' ), match: () => true },
	{ id: 'publish', label: __( 'Published', 'tukiflow-direct-checkout-woocommerce' ), match: ( page ) => page.status === 'publish' },
	{ id: 'unpublished', label: __( 'Not published', 'tukiflow-direct-checkout-woocommerce' ), match: ( page ) => page.status !== 'publish' },
];

async function copyText( text ) {
	if ( window.navigator?.clipboard?.writeText ) {
		await window.navigator.clipboard.writeText( text );
		return;
	}

	const field = document.createElement( 'textarea' );
	field.value = text;
	field.setAttribute( 'readonly', '' );
	field.style.position = 'absolute';
	field.style.left = '-9999px';
	document.body.appendChild( field );
	field.select();
	document.execCommand( 'copy' );
	field.remove();
}

function productSummary( page ) {
	const products = page.products?.length ? page.products : ( page.product ? [ page.product ] : [] );
	if ( ! products.length ) {
		return null;
	}

	const first = products[ 0 ];
	const more = products.length - 1;

	return {
		image: first.image,
		name: first.name.replace( /\s*\(.*\)\s*$/, '' ),
		detail: more > 0
			? /* translators: 1: quantity, 2: number of other products. */ sprintf( _n( 'Qty %1$d · %2$d more product', 'Qty %1$d · %2$d more products', more, 'tukiflow-direct-checkout-woocommerce' ), first.quantity, more )
			: /* translators: %d: quantity. */ sprintf( __( 'Qty %d', 'tukiflow-direct-checkout-woocommerce' ), first.quantity ),
	};
}

function SkeletonRows() {
	return [ 0, 1, 2 ].map( ( row ) => (
		<tr key={ row } aria-hidden="true">
			<td><span className="tf-skeleton" style={ { width: '60%' } } /><span className="tf-skeleton" style={ { width: '30%', marginTop: 8 } } /></td>
			<td><span className="tf-skeleton" style={ { width: '70%' } } /></td>
			<td><span className="tf-skeleton" style={ { width: '50%' } } /></td>
			<td><span className="tf-skeleton" style={ { width: '60%' } } /></td>
			<td><span className="tf-skeleton" style={ { width: '70%' } } /></td>
		</tr>
	) );
}

function EmptyState() {
	return (
		<div className="tf-card tf-empty">
			<div className="tf-empty__icon" aria-hidden="true">
				<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#6f43df" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
					<rect x="3" y="4" width="18" height="16" rx="2" />
					<path d="M3 9h18M8 14h4M8 17h7" />
				</svg>
			</div>
			<h2>{ __( 'No landing pages yet', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
			<p>{ __( 'A landing page puts one product and WooCommerce checkout on the same page, ready to link from ads, emails or social posts.', 'tukiflow-direct-checkout-woocommerce' ) }</p>
			<a className="tf-btn tf-btn--primary" href={ urls[ 'create-landing-page' ] }>
				{ __( 'Create your first landing page', 'tukiflow-direct-checkout-woocommerce' ) }
			</a>
		</div>
	);
}

export default function LandingPages() {
	const [ pages, setPages ] = useState( [] );
	const [ loading, setLoading ] = useState( true );
	const [ loadError, setLoadError ] = useState( null );
	const [ filter, setFilter ] = useState( 'all' );
	const [ query, setQuery ] = useState( '' );
	const [ pageNumber, setPageNumber ] = useState( 1 );
	const [ confirmTrash, setConfirmTrash ] = useState( null );
	const [ busy, setBusy ] = useState( null );
	const toast = useToast();

	useEffect( () => {
		apiFetch( { url: config.landingPagesUrl } )
			.then( ( data ) => setPages( Array.isArray( data ) ? data : [] ) )
			.catch( ( err ) => setLoadError( err?.message || __( 'Landing pages could not be loaded.', 'tukiflow-direct-checkout-woocommerce' ) ) )
			.finally( () => setLoading( false ) );
	}, [] );

	const counts = useMemo( () => FILTERS.reduce( ( acc, item ) => {
		acc[ item.id ] = pages.filter( item.match ).length;
		return acc;
	}, {} ), [ pages ] );

	const filtered = useMemo( () => {
		const active = FILTERS.find( ( item ) => item.id === filter ) || FILTERS[ 0 ];
		const term = query.trim().toLowerCase();

		return pages.filter( ( page ) => active.match( page ) && (
			! term
			|| ( page.title || '' ).toLowerCase().includes( term )
			|| ( page.products || [] ).some( ( product ) => product.name.toLowerCase().includes( term ) )
		) );
	}, [ pages, filter, query ] );

	const totalPages = Math.max( 1, Math.ceil( filtered.length / PER_PAGE ) );
	const current = Math.min( pageNumber, totalPages );
	const visible = filtered.slice( ( current - 1 ) * PER_PAGE, current * PER_PAGE );

	async function copy( text, message ) {
		try {
			await copyText( text );
			toast.success( message );
		} catch ( err ) {
			toast.error( __( 'Copying failed. Select the text and copy it instead.', 'tukiflow-direct-checkout-woocommerce' ) );
		}
	}

	async function duplicate( page ) {
		setBusy( page.id );
		try {
			const copyPage = await apiFetch( { url: `${ config.landingPagesUrl }/${ page.id }/duplicate`, method: 'POST' } );
			setPages( ( current ) => [ copyPage, ...current ] );
			/* translators: %s: landing page title. */
			toast.success( sprintf( __( '“%s” duplicated as a draft.', 'tukiflow-direct-checkout-woocommerce' ), page.title ) );
		} catch ( err ) {
			toast.error( err?.message || __( 'The landing page could not be duplicated.', 'tukiflow-direct-checkout-woocommerce' ) );
		} finally {
			setBusy( null );
		}
	}

	async function trash( page ) {
		setBusy( page.id );
		try {
			await apiFetch( { url: `${ config.landingPagesUrl }/${ page.id }/trash`, method: 'POST' } );
			setPages( ( current ) => current.filter( ( item ) => item.id !== page.id ) );
			/* translators: %s: landing page title. */
			toast.success( sprintf( __( '“%s” moved to the trash.', 'tukiflow-direct-checkout-woocommerce' ), page.title ) );
		} catch ( err ) {
			toast.error( err?.message || __( 'The landing page could not be moved to the trash.', 'tukiflow-direct-checkout-woocommerce' ) );
		} finally {
			setBusy( null );
			setConfirmTrash( null );
		}
	}

	const showList = loading || pages.length > 0;

	return (
		<div>
			<PageHeader
				title={ __( 'Landing pages', 'tukiflow-direct-checkout-woocommerce' ) }
				description={ __( 'Pages that sell with WooCommerce checkout. Link to them from ads, emails and social posts.', 'tukiflow-direct-checkout-woocommerce' ) }
			>
				{ pages.length > 0 && (
					<a className="tf-btn tf-btn--primary" href={ urls[ 'create-landing-page' ] }>
						{ __( 'Create landing page', 'tukiflow-direct-checkout-woocommerce' ) }
					</a>
				) }
			</PageHeader>

			{ loadError && <div className="tf-notice" role="alert">{ loadError }</div> }

			{ ! loading && ! loadError && pages.length === 0 && <EmptyState /> }

			{ showList && ! loadError && (
				<>
					<div className="tf-toolbar">
						<div className="tf-chips" role="group" aria-label={ __( 'Filter by status', 'tukiflow-direct-checkout-woocommerce' ) }>
							{ FILTERS.map( ( item ) => (
								<button
									key={ item.id }
									type="button"
									className={ `tf-chip${ filter === item.id ? ' is-active' : '' }` }
									aria-pressed={ filter === item.id }
									onClick={ () => {
										setFilter( item.id );
										setPageNumber( 1 );
									} }
								>
									{ item.label } ({ counts[ item.id ] || 0 })
								</button>
							) ) }
						</div>
						<div className="tf-search">
							<svg className="tf-search__icon" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><circle cx="7" cy="7" r="4.75" stroke="currentColor" strokeWidth="1.5" /><path d="M10.5 10.5L14 14" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" /></svg>
							<label className="screen-reader-text" htmlFor="tf-pages-search">{ __( 'Search landing pages', 'tukiflow-direct-checkout-woocommerce' ) }</label>
							<input
								id="tf-pages-search"
								className="tf-input"
								type="search"
								placeholder={ __( 'Search landing pages', 'tukiflow-direct-checkout-woocommerce' ) }
								value={ query }
								onChange={ ( event ) => {
									setQuery( event.target.value );
									setPageNumber( 1 );
								} }
							/>
						</div>
					</div>

					<div className="tf-card tf-tablewrap">
						<table className="tf-table" aria-busy={ loading }>
							<thead>
								<tr>
									<th scope="col">{ __( 'Landing page', 'tukiflow-direct-checkout-woocommerce' ) }</th>
									<th scope="col">{ __( 'Product', 'tukiflow-direct-checkout-woocommerce' ) }</th>
									<th scope="col">{ __( 'Coupon', 'tukiflow-direct-checkout-woocommerce' ) }</th>
									<th scope="col">{ __( 'Status', 'tukiflow-direct-checkout-woocommerce' ) }</th>
									<th scope="col">{ __( 'Updated', 'tukiflow-direct-checkout-woocommerce' ) }</th>
								</tr>
							</thead>
							<tbody>
								{ loading && <SkeletonRows /> }
								{ ! loading && visible.map( ( page ) => {
									const product = productSummary( page );
									const isConfirming = confirmTrash === page.id;

									return (
										<tr key={ page.id }>
											<td>
												<a className="tf-table__title" href={ page.edit_url }>{ page.title || __( '(no title)', 'tukiflow-direct-checkout-woocommerce' ) }</a>
												{ page.slug && <div className="tf-muted tf-small">/{ page.slug }</div> }
												{ page.source === 'shortcode' && (
													<div className="tf-muted tf-small">{ __( 'Shortcode page', 'tukiflow-direct-checkout-woocommerce' ) }</div>
												) }
												<div className="tf-rowactions">
													<a href={ page.edit_url }>{ __( 'Edit', 'tukiflow-direct-checkout-woocommerce' ) }</a>
													<a href={ page.preview_url || page.view_url } target="_blank" rel="noopener noreferrer">
														{ page.status === 'publish' ? __( 'View', 'tukiflow-direct-checkout-woocommerce' ) : __( 'Preview', 'tukiflow-direct-checkout-woocommerce' ) }
													</a>
													<button type="button" className="tf-linkbtn" onClick={ () => copy( page.view_url, __( 'Link copied.', 'tukiflow-direct-checkout-woocommerce' ) ) }>
														{ __( 'Copy link', 'tukiflow-direct-checkout-woocommerce' ) }
													</button>
													<button type="button" className="tf-linkbtn" disabled={ busy === page.id } onClick={ () => duplicate( page ) }>
														{ __( 'Duplicate', 'tukiflow-direct-checkout-woocommerce' ) }
													</button>
													{ isConfirming ? (
														<span>
															<button type="button" className="tf-linkbtn tf-linkbtn--danger" disabled={ busy === page.id } onClick={ () => trash( page ) }>
																{ __( 'Confirm trash', 'tukiflow-direct-checkout-woocommerce' ) }
															</button>
															{ ' · ' }
															<button type="button" className="tf-linkbtn" onClick={ () => setConfirmTrash( null ) }>
																{ __( 'Keep', 'tukiflow-direct-checkout-woocommerce' ) }
															</button>
														</span>
													) : (
														<button type="button" className="tf-linkbtn tf-linkbtn--danger" onClick={ () => setConfirmTrash( page.id ) }>
															{ __( 'Trash', 'tukiflow-direct-checkout-woocommerce' ) }
														</button>
													) }
												</div>
											</td>
											<td>
												{ product ? (
													<div className="tf-product-cell">
														{ product.image ? <img className="tf-thumb" src={ product.image } alt="" /> : <span className="tf-thumb" aria-hidden="true" /> }
														<span>{ product.name }<br /><span className="tf-muted tf-small">{ product.detail }</span></span>
													</div>
												) : (
													<span className="tf-muted">
														{ page.source === 'shortcode'
															? __( 'No product in the shortcode', 'tukiflow-direct-checkout-woocommerce' )
															: __( 'No product', 'tukiflow-direct-checkout-woocommerce' ) }
													</span>
												) }
											</td>
											<td>{ page.coupon ? ( page.coupon.code || page.coupon.label ) : <span className="tf-muted">—</span> }</td>
											<td><span className={ `tf-badge tf-badge--${ page.status }` }>{ page.status_label }</span></td>
											<td className="tf-muted">{ page.modified }</td>
										</tr>
									);
								} ) }
							</tbody>
						</table>
						{ ! loading && filtered.length === 0 && (
							<div className="tf-empty">
								<h2>{ __( 'No landing pages match', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
								<p>{ __( 'Try another status or search term.', 'tukiflow-direct-checkout-woocommerce' ) }</p>
							</div>
						) }
					</div>

					{ ! loading && (
						<div className="tf-pagination">
							<span className="tf-muted">
								{ /* translators: %d: number of landing pages. */ sprintf( _n( '%d landing page', '%d landing pages', filtered.length, 'tukiflow-direct-checkout-woocommerce' ), filtered.length ) }
							</span>
							{ totalPages > 1 && (
								<span style={ { display: 'flex', gap: 8, alignItems: 'center' } }>
									<button type="button" className="tf-btn tf-btn--secondary" disabled={ current <= 1 } onClick={ () => setPageNumber( current - 1 ) }>
										{ __( 'Previous', 'tukiflow-direct-checkout-woocommerce' ) }
									</button>
									<span className="tf-muted">
										{ /* translators: 1: current page number, 2: total pages. */ sprintf( __( 'Page %1$d of %2$d', 'tukiflow-direct-checkout-woocommerce' ), current, totalPages ) }
									</span>
									<button type="button" className="tf-btn tf-btn--secondary" disabled={ current >= totalPages } onClick={ () => setPageNumber( current + 1 ) }>
										{ __( 'Next', 'tukiflow-direct-checkout-woocommerce' ) }
									</button>
								</span>
							) }
						</div>
					) }
				</>
			) }
		</div>
	);
}
