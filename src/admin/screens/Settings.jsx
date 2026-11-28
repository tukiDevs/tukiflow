import { __, sprintf } from '@wordpress/i18n';

import { config, pro } from '../data.js';
import { HelpIcon, PageHeader } from '../components/Header.jsx';
import Option from '../components/Option.jsx';
import SaveBar from '../components/SaveBar.jsx';
import useSettings from '../components/useSettings.js';
import { ProActionButton } from '../ProUpsell.jsx';

function planDescription() {
	switch ( pro.state ) {
		case 'pro':
			return __( 'TukiFlow Pro is active on this site.', 'tukiflow-direct-checkout-woocommerce' );
		case 'license':
			return __( 'TukiFlow Pro is installed. Activate your licence to turn on its features.', 'tukiflow-direct-checkout-woocommerce' );
		case 'activate':
			return __( 'TukiFlow Pro is installed but not active.', 'tukiflow-direct-checkout-woocommerce' );
		default:
			return __( 'Upgrade to TukiFlow Pro for multi-product landing pages, order bumps, quantity offers, short checkout, analytics, popup checkout, incomplete checkout recovery and fake order protection.', 'tukiflow-direct-checkout-woocommerce' );
	}
}

export default function Settings() {
	const state = useSettings();
	const { settings, update } = state;

	return (
		<div>
			<PageHeader
				title={ __( 'Settings', 'tukiflow-direct-checkout-woocommerce' ) }
				description={ __( 'Store-wide options for TukiFlow.', 'tukiflow-direct-checkout-woocommerce' ) }
			/>

			<div className="tf-card tf-narrow">
				<div className="tf-section">
					<h2>{ __( 'Plan', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
					<Option
						label={ pro.state === 'pro' ? __( 'Pro plan', 'tukiflow-direct-checkout-woocommerce' ) : __( 'Free plan', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ planDescription() }
					>
						{ pro.state === 'pro' ? (
							<a className="tf-btn tf-btn--secondary" href={ pro.accountUrl }>{ __( 'Manage licence', 'tukiflow-direct-checkout-woocommerce' ) }</a>
						) : (
							<ProActionButton variant="secondary" />
						) }
					</Option>
				</div>

				<div className="tf-section">
					<h2>{ __( 'Data', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
					<Option
						label={ __( 'Remove TukiFlow data when the plugin is deleted', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ __( 'Deletes TukiFlow settings and page options. Your pages, products and orders are never deleted.', 'tukiflow-direct-checkout-woocommerce' ) }
						checked={ settings.remove_data_on_uninstall }
						onChange={ ( value ) => update( { remove_data_on_uninstall: value } ) }
					/>
				</div>

				<div className="tf-section">
					<h2>{ __( 'Help', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
					<p className="tf-helplinks">
						{ ( config.helpLinks || [] ).map( ( link ) => (
							<a key={ link.url } className="tf-help__link" href={ link.url } target="_blank" rel="noopener noreferrer"><HelpIcon name={ link.icon } />{ link.label }</a>
						) ) }
					</p>
					<p className="tf-muted tf-small" style={ { margin: '8px 0 0' } }>
						{ /* translators: %s: plugin version number. */ sprintf( __( 'TukiFlow version %s', 'tukiflow-direct-checkout-woocommerce' ), config.version ) }
					</p>
				</div>
			</div>

			<SaveBar state={ state } maxWidth={ 860 } />
		</div>
	);
}
