import { __ } from '@wordpress/i18n';

// Settings the Customizer can also change.
const CUSTOMIZER_KEYS = /^(btn_|button_style$|loop_same_style$|buy_now_text$)/;

function conflictMessage( keys ) {
	if ( keys.length && keys.every( ( key ) => CUSTOMIZER_KEYS.test( key ) ) ) {
		return __( 'The Buy Now button was changed in the Customizer after you opened this page.', 'tukiflow-direct-checkout-woocommerce' );
	}
	return __( 'Some of these settings were changed somewhere else after you opened this page.', 'tukiflow-direct-checkout-woocommerce' );
}

/**
 * Sticky bar shown while there are unsaved changes, an error, or a conflict.
 *
 * @param {Object} props
 * @param {Object} props.state    Return value of useSettings().
 * @param {number} props.maxWidth Width of the card above, so the bar lines up with it.
 */
export default function SaveBar( { state, maxWidth } ) {
	const style = maxWidth ? { maxWidth } : undefined;
	const { dirty, saving, error, conflict, save, discard, takeTheirs, keepMine } = state;

	if ( conflict ) {
		return (
			<div className="tf-savebar tf-savebar--conflict" style={ style } role="alert">
				<span>
					<strong>{ conflictMessage( conflict.keys ) }</strong>{ ' ' }
					<span className="tf-muted">{ __( 'Choose which version to keep.', 'tukiflow-direct-checkout-woocommerce' ) }</span>
				</span>
				<span className="tf-savebar__actions">
					<button type="button" className="tf-btn tf-btn--secondary" onClick={ takeTheirs } disabled={ saving }>
						{ __( 'Use the latest values', 'tukiflow-direct-checkout-woocommerce' ) }
					</button>
					<button type="button" className="tf-btn tf-btn--primary" onClick={ keepMine } disabled={ saving }>
						{ saving ? __( 'Saving…', 'tukiflow-direct-checkout-woocommerce' ) : __( 'Keep my changes', 'tukiflow-direct-checkout-woocommerce' ) }
					</button>
				</span>
			</div>
		);
	}

	if ( ! dirty && ! error ) {
		return null;
	}

	return (
		<div className="tf-savebar" style={ style } role="region" aria-label={ __( 'Unsaved changes', 'tukiflow-direct-checkout-woocommerce' ) }>
			<span>
				{ error ? (
					<strong style={ { color: '#b32d2e' } }>{ error }</strong>
				) : (
					<strong>{ __( 'You have unsaved changes.', 'tukiflow-direct-checkout-woocommerce' ) }</strong>
				) }
			</span>
			<span className="tf-savebar__actions">
				<button type="button" className="tf-btn tf-btn--tertiary" onClick={ discard } disabled={ saving }>
					{ __( 'Discard', 'tukiflow-direct-checkout-woocommerce' ) }
				</button>
				<button type="button" className="tf-btn tf-btn--primary" onClick={ save } disabled={ saving || ! dirty }>
					{ saving ? __( 'Saving…', 'tukiflow-direct-checkout-woocommerce' ) : __( 'Save changes', 'tukiflow-direct-checkout-woocommerce' ) }
				</button>
			</span>
		</div>
	);
}
