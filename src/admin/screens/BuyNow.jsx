import { __ } from '@wordpress/i18n';

import { config } from '../data.js';
import { PageHeader } from '../components/Header.jsx';
import Option from '../components/Option.jsx';
import SaveBar from '../components/SaveBar.jsx';
import useSettings from '../components/useSettings.js';

/**
 * Button look: a short summary and links to the Customizer, where colors,
 * size and spacing are edited with a live preview of the store.
 *
 * @param {Object}  props
 * @param {Object}  props.settings Settings.
 * @param {boolean} props.dirty    Whether there are unsaved changes.
 */
function ButtonLook( { settings, dirty } ) {
	const links = config.customize;
	const product = settings.buy_now_enabled && links?.product;
	const shop = settings.buy_now_on_loop && links?.shop;
	const custom = settings.button_style === 'custom';

	return (
		<div className="tf-look">
			<span className="tf-look__text">
				<strong>{ custom ? __( 'Using your own colors and shape', 'tukiflow-direct-checkout-woocommerce' ) : __( 'Using the same look as your theme’s buttons', 'tukiflow-direct-checkout-woocommerce' ) }</strong>
				<span className="tf-muted tf-small">
					{ __( 'Want to change it? Open the Customizer and watch the button update on your store as you edit.', 'tukiflow-direct-checkout-woocommerce' ) }
				</span>
			</span>
			{ ( product || shop ) && (
				<span className="tf-look__links">
					{ product && (
						<a className="tf-btn tf-btn--secondary" href={ links.product }>
							{ __( 'Customize on a product page', 'tukiflow-direct-checkout-woocommerce' ) }
						</a>
					) }
					{ shop && (
						<a className="tf-btn tf-btn--secondary" href={ links.shop }>
							{ __( 'Customize on the shop page', 'tukiflow-direct-checkout-woocommerce' ) }
						</a>
					) }
				</span>
			) }
			{ dirty && ( product || shop ) && (
				<span className="tf-muted tf-small tf-look__note">
					{ __( 'Save your changes first so the Customizer shows them.', 'tukiflow-direct-checkout-woocommerce' ) }
				</span>
			) }
		</div>
	);
}

export default function BuyNow() {
	const state = useSettings();
	const { settings, update } = state;

	return (
		<div>
			<PageHeader
				title={ __( 'Buy Now', 'tukiflow-direct-checkout-woocommerce' ) }
				description={ __( 'A button that takes shoppers straight to checkout from product and shop pages.', 'tukiflow-direct-checkout-woocommerce' ) }
			/>

			<div className="tf-card tf-narrow">
				<div className="tf-section">
					<h2>{ __( 'Where Buy Now shows', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
					<Option
						label={ __( 'Product pages', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ __( 'Shows Buy Now next to Add to cart on every product page.', 'tukiflow-direct-checkout-woocommerce' ) }
						checked={ settings.buy_now_enabled }
						onChange={ ( value ) => update( { buy_now_enabled: value } ) }
					/>
					<Option
						label={ __( 'Shop and category pages', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ __( 'Adds Buy Now to product cards in your shop grid.', 'tukiflow-direct-checkout-woocommerce' ) }
						checked={ settings.buy_now_on_loop }
						disabled={ ! settings.buy_now_enabled }
						onChange={ ( value ) => update( { buy_now_on_loop: value } ) }
					/>
					<Option
						label={ __( 'Sticky Buy Now bar', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ __( 'Keeps Buy Now in reach after shoppers scroll past the product form.', 'tukiflow-direct-checkout-woocommerce' ) }
					>
						<select
							className="tf-select"
							aria-label={ __( 'Sticky Buy Now bar', 'tukiflow-direct-checkout-woocommerce' ) }
							value={ settings.sticky_buy_now || 'disabled' }
							disabled={ ! settings.buy_now_enabled }
							onChange={ ( event ) => update( { sticky_buy_now: event.target.value } ) }
						>
							<option value="disabled">{ __( 'Off', 'tukiflow-direct-checkout-woocommerce' ) }</option>
							<option value="mobile">{ __( 'Phones only', 'tukiflow-direct-checkout-woocommerce' ) }</option>
							<option value="all">{ __( 'Phones and computers', 'tukiflow-direct-checkout-woocommerce' ) }</option>
						</select>
					</Option>
				</div>

				<div className="tf-section">
					<h2>{ __( 'What happens on click', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
					<Option
						label={ __( 'Empty the cart first', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ __( 'Shoppers check out with only this product. Turn off to keep other items in the cart.', 'tukiflow-direct-checkout-woocommerce' ) }
						checked={ settings.buy_now_clear_cart }
						onChange={ ( value ) => update( { buy_now_clear_cart: value } ) }
					/>
					<Option
						label={ __( 'Hide Add to cart', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ __( 'Only Buy Now shows wherever it appears.', 'tukiflow-direct-checkout-woocommerce' ) }
						checked={ settings.hide_add_to_cart }
						onChange={ ( value ) => update( { hide_add_to_cart: value } ) }
					/>
				</div>

				<div className="tf-section">
					<h2>{ __( 'Add to cart', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
					<Option
						label={ __( 'Add to cart goes straight to checkout', 'tukiflow-direct-checkout-woocommerce' ) }
						help={ __( 'WooCommerce’s Add to cart button skips the cart page and opens checkout, on product and shop pages. You can change this for one product in its TukiFlow tab.', 'tukiflow-direct-checkout-woocommerce' ) }
						checked={ settings.skip_cart_enabled }
						onChange={ ( value ) => update( { skip_cart_enabled: value } ) }
					/>
					{ settings.skip_cart_enabled && (
						<p className="tf-muted tf-small" style={ { margin: '8px 0 0' } }>
							{ settings.buy_now_enabled
								? __( 'Buy Now and Add to cart now both go to checkout. You can keep both, hide Add to cart, or turn Buy Now off.', 'tukiflow-direct-checkout-woocommerce' )
								: __( 'Add to cart now goes to checkout.', 'tukiflow-direct-checkout-woocommerce' ) }
						</p>
					) }
				</div>

				<div className="tf-section">
					<h2>{ __( 'Button', 'tukiflow-direct-checkout-woocommerce' ) }</h2>
					<div className="tf-grid2" style={ { gap: 12 } }>
						<div className="tf-field">
							<label htmlFor="tf-button-text">{ __( 'Button text', 'tukiflow-direct-checkout-woocommerce' ) }</label>
							<input
								id="tf-button-text"
								className="tf-input"
								type="text"
								value={ settings.buy_now_text || '' }
								onChange={ ( event ) => update( { buy_now_text: event.target.value } ) }
							/>
						</div>
						<div className="tf-field">
							<label htmlFor="tf-button-position">{ __( 'Position', 'tukiflow-direct-checkout-woocommerce' ) }</label>
							<select
								id="tf-button-position"
								className="tf-select"
								value={ settings.buy_now_position || 'after_cart' }
								onChange={ ( event ) => update( { buy_now_position: event.target.value } ) }
							>
								<option value="after_cart">{ __( 'After Add to cart', 'tukiflow-direct-checkout-woocommerce' ) }</option>
								<option value="before_cart">{ __( 'Before Add to cart', 'tukiflow-direct-checkout-woocommerce' ) }</option>
							</select>
						</div>
					</div>


					<div className="tf-field">
						<span className="tf-field__label">{ __( 'Button design', 'tukiflow-direct-checkout-woocommerce' ) }</span>
						<ButtonLook settings={ settings } dirty={ state.dirty } />
					</div>
				</div>
			</div>

			<SaveBar state={ state } maxWidth={ 860 } />
		</div>
	);
}
