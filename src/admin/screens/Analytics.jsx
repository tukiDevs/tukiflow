import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

import { PageHeader } from '../components/Header.jsx';
import { ProActionButton, ProBadge } from '../ProUpsell.jsx';

// Bar heights for the decorative chart. Shapes only: no numbers, no store data.
const CHART_BARS = [ 38, 52, 44, 66, 58, 74, 62, 88, 70, 80, 92, 76 ];

/**
 * A blurred outline of TukiFlow Pro's report, with no numbers in it. Shown
 * until Pro replaces this screen through the `tukiflow.admin.tabs` filter.
 */
function AnalyticsPreview() {
	return (
		<div className="tf-stack" style={ { maxWidth: 960 } }>
			<div className="tf-card tf-locked">
				<div className="tf-locked__blur" aria-hidden="true">
					<div className="tf-locked__tiles">
						{ [ 0, 1, 2, 3 ].map( ( i ) => (
							<div key={ i } className="tf-locked__tile">
								<span className="tf-locked__line tf-locked__line--short" />
								<span className="tf-locked__line tf-locked__line--big" />
							</div>
						) ) }
					</div>
					<div className="tf-locked__chart">
						{ CHART_BARS.map( ( height, i ) => (
							<span key={ i } style={ { height: `${ height }%` } } />
						) ) }
					</div>
					{ [ 0, 1, 2 ].map( ( i ) => (
						<div key={ i } className="tf-locked__row">
							<span className="tf-locked__line" />
							<span className="tf-locked__line tf-locked__line--short" />
							<span className="tf-locked__line tf-locked__line--short" />
						</div>
					) ) }
				</div>
				<div className="tf-locked__panel">
					<h2>{ __( 'Know which pages sell', 'tukiflow-direct-checkout-woocommerce' ) } <ProBadge /></h2>
					<p className="tf-muted">
						{ __( 'TukiFlow Pro shows views, checkouts started, paid orders and revenue for every landing page and Buy Now product.', 'tukiflow-direct-checkout-woocommerce' ) }
					</p>
					<ProActionButton />
					<span className="tf-muted tf-small">{ __( 'Everything you set up in the free plugin keeps working.', 'tukiflow-direct-checkout-woocommerce' ) }</span>
				</div>
			</div>
		</div>
	);
}

/**
 * Analytics screen. TukiFlow Pro replaces the content through the
 * `tukiflow.admin.tabs` filter (entry name `analytics`).
 */
export default function Analytics() {
	/**
	 * Filters the TukiFlow admin panels that add-ons can replace.
	 *
	 * Each entry is `{ name, title, Component, hideSave }`.
	 */
	const panels = applyFilters( 'tukiflow.admin.tabs', [
		{ name: 'analytics', title: __( 'Analytics', 'tukiflow-direct-checkout-woocommerce' ), Component: AnalyticsPreview },
	] );
	const panel = Array.isArray( panels ) ? panels.find( ( item ) => item && item.name === 'analytics' ) : null;
	const Component = panel?.Component || AnalyticsPreview;
	const isPreview = Component === AnalyticsPreview;

	return (
		<div>
			{ isPreview && (
				<PageHeader
					title={ __( 'Analytics', 'tukiflow-direct-checkout-woocommerce' ) }
					description={ __( 'Checkouts and paid orders from TukiFlow.', 'tukiflow-direct-checkout-woocommerce' ) }
				/>
			) }
			<Component />
		</div>
	);
}
