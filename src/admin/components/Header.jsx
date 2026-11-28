import { __ } from '@wordpress/i18n';
import { useEffect, useRef } from '@wordpress/element';

import { config, pro } from '../data.js';
import { proAction } from '../ProUpsell.jsx';

/**
 * TukiFlow mark, the same file as the admin menu icon.
 */
export function Logo() {
	const url = config.brand?.logoUrl;
	if ( ! url ) {
		return null;
	}
	return <img className="tf-logo" src={ url } alt="" width="29" height="24" />;
}

const HELP_ICONS = {
	docs: <path d="M3 3.5A1.5 1.5 0 0 1 4.5 2H13v10H4.5A1.5 1.5 0 0 0 3 13.5m0-10v10m0 0A1.5 1.5 0 0 0 4.5 15H13v-3" />,
	support: <path d="M2.5 4A1.5 1.5 0 0 1 4 2.5h8A1.5 1.5 0 0 1 13.5 4v6a1.5 1.5 0 0 1-1.5 1.5H7l-3 2.5v-2.5A1.5 1.5 0 0 1 2.5 10z" />,
	review: <path d="M8 2l1.8 3.7 4 .6-2.9 2.8.7 4L8 11.2l-3.6 1.9.7-4L2.2 6.3l4-.6z" strokeLinejoin="round" />,
};

/**
 * Small outline icon for a help link.
 *
 * @param {Object} props
 * @param {string} props.name Icon key: `docs`, `support` or `review`.
 */
export function HelpIcon( { name } ) {
	if ( ! HELP_ICONS[ name ] ) {
		return null;
	}
	return (
		<svg className="tf-help__icon" width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.4" aria-hidden="true">
			{ HELP_ICONS[ name ] }
		</svg>
	);
}

/**
 * Plan chip: Free plan with the next Pro step, Pro installed, or Pro plan.
 */
function PlanChip() {
	if ( pro.state === 'pro' ) {
		return <span className="tf-plan tf-plan--pro">{ __( 'Pro plan', 'tukiflow-direct-checkout-woocommerce' ) }</span>;
	}

	const action = proAction();

	return (
		<span className="tf-plan">
			{ pro.state === 'license' || pro.state === 'activate'
				? __( 'Pro installed', 'tukiflow-direct-checkout-woocommerce' )
				: __( 'Free plan', 'tukiflow-direct-checkout-woocommerce' ) }
			{ action && (
				<a href={ action.href } target={ action.external ? '_blank' : undefined } rel={ action.external ? 'noopener noreferrer' : undefined }>
					{ action.short }
				</a>
			) }
		</span>
	);
}

/**
 * Branded bar at the top of every TukiFlow screen, with the same screens as
 * the WordPress submenu.
 */
export default function Header() {
	// The create flow belongs to Landing pages.
	const current = 'create-landing-page' === config.screen ? 'landing-pages' : config.screen;
	const navRef = useRef( null );

	// The menu scrolls sideways when it is long: keep the current screen in view.
	useEffect( () => {
		const item = navRef.current && navRef.current.querySelector( '.is-current' );
		if ( item && navRef.current.scrollWidth > navRef.current.clientWidth ) {
			navRef.current.scrollLeft = item.offsetLeft - ( navRef.current.clientWidth - item.offsetWidth ) / 2;
		}
	}, [] );

	return (
		<header className="tf-topbar">
			<div className="tf-topbar__brand">
				<Logo />
				<span className="tf-wordmark">TukiFlow</span>
			</div>
			<nav className="tf-nav" ref={ navRef } aria-label={ __( 'TukiFlow', 'tukiflow-direct-checkout-woocommerce' ) }>
				{ ( config.menu || [] ).map( ( item ) => (
					<a
						key={ item.screen }
						className={ item.screen === current ? 'tf-nav__item is-current' : 'tf-nav__item' }
						href={ item.url }
						aria-current={ item.screen === current ? 'page' : undefined }
					>
						{ item.title }
					</a>
				) ) }
			</nav>
			<div className="tf-topbar__meta">
				<nav className="tf-help" aria-label={ __( 'Help', 'tukiflow-direct-checkout-woocommerce' ) }>
					{ ( config.helpLinks || [] ).map( ( link ) => (
						<a key={ link.url } href={ link.url } target="_blank" rel="noopener noreferrer" title={ link.label }><HelpIcon name={ link.icon } /><span className="tf-help__label">{ link.label }</span></a>
					) ) }
				</nav>
				<PlanChip />
			</div>
		</header>
	);
}

/**
 * Screen title, description, and primary action.
 *
 * @param {Object}  props
 * @param {string}  props.title       Heading.
 * @param {string}  props.description One-line description.
 * @param {Element} props.children    Actions.
 */
export function PageHeader( { title, description, children } ) {
	return (
		<div className="tf-pagehead">
			<div>
				<h1>{ title }</h1>
				{ description && <p>{ description }</p> }
			</div>
			{ children }
		</div>
	);
}
