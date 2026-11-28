import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { pro } from './data.js';

/**
 * The single action that is accurate for the site's current Pro state.
 *
 * Neutral upsell only: the free plugin holds no Pro code (WordPress.org
 * guideline 5). Mirrors tfdc_pro_action() in PHP.
 *
 * @return {{label: string, short: string, href: string, external: boolean}|null} Action, or null when Pro is running with a licence.
 */
export function proAction() {
	switch ( pro.state ) {
		case 'license':
			// Before the site connects to Freemius this opens the Plugins screen,
			// where Freemius shows "Activate License" under TukiFlow.
			return {
				label: __( 'Activate your licence', 'tukiflow-direct-checkout-woocommerce' ),
				short: __( 'Activate', 'tukiflow-direct-checkout-woocommerce' ),
				href: pro.accountUrl,
				external: false,
			};
		case 'activate':
			return {
				label: __( 'Activate TukiFlow Pro', 'tukiflow-direct-checkout-woocommerce' ),
				short: __( 'Activate', 'tukiflow-direct-checkout-woocommerce' ),
				href: pro.pluginsUrl,
				external: false,
			};
		case 'buy':
			return {
				label: __( 'See Pro plans', 'tukiflow-direct-checkout-woocommerce' ),
				short: __( 'Upgrade', 'tukiflow-direct-checkout-woocommerce' ),
				href: pro.upgradeUrl,
				external: ! /\/wp-admin\//.test( pro.upgradeUrl || '' ),
			};
		default:
			return null;
	}
}

/** Whether an add-on reports its features active (tfdc_addon_features_active), so its own screens replace the upgrade spots. */
export function isProActive() {
	return pro.state === 'pro';
}

export function ProBadge() {
	return <span className="tf-pro">{ __( 'PRO', 'tukiflow-direct-checkout-woocommerce' ) }</span>;
}

/**
 * A link styled as a button for the current Pro action.
 *
 * @param {Object} props
 * @param {string} props.variant Button variant class suffix.
 */
export function ProActionButton( { variant = 'primary' } ) {
	const action = proAction();
	if ( ! action ) {
		return null;
	}

	return (
		<a
			className={ `tf-btn tf-btn--${ variant }` }
			href={ action.href }
			target={ action.external ? '_blank' : undefined }
			rel={ action.external ? 'noopener noreferrer' : undefined }
		>
			{ action.label }
		</a>
	);
}

/**
 * A small upgrade spot: a link that opens a short panel with one line about
 * the Pro feature and the next step. Renders nothing when Pro is active.
 *
 * @param {Object} props
 * @param {string} props.label       Link text.
 * @param {string} props.description One line about the feature.
 * @param {boolean} props.badge      Whether to show the PRO badge.
 */
export function ProSpot( { label, description, badge = true } ) {
	const [ open, setOpen ] = useState( false );
	const action = proAction();

	if ( isProActive() || ! action ) {
		return null;
	}

	return (
		<div className={ `tf-prospot${ open ? ' is-open' : '' }` }>
			<button type="button" className="tf-prospot__toggle" aria-expanded={ open } onClick={ () => setOpen( ! open ) }>
				{ label } { badge && <ProBadge /> }
			</button>
			{ open && (
				<div className="tf-prospot__panel">
					<p>{ description }</p>
					<div className="tf-prospot__actions">
						<ProActionButton variant="secondary" />
						<button type="button" className="tf-btn tf-btn--tertiary" onClick={ () => setOpen( false ) }>
							{ __( 'Close', 'tukiflow-direct-checkout-woocommerce' ) }
						</button>
					</div>
				</div>
			) }
		</div>
	);
}
