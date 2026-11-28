/**
 * Landing page and [tukiflow] page option picker: puts the chosen variation
 * in the cart and refreshes the WooCommerce checkout without a reload.
 *
 * @since 1.4.0
 */
( function ( $, data ) {
	'use strict';

	if ( ! data || ! data.ajaxUrl || ! window.tfdcVariationPicker ) {
		return;
	}

	var i18n = data.i18n || {};

	function init() {
		var $box = $( '.tfdc-landing-options' ).first();
		if ( ! $box.length ) {
			return;
		}

		var $notice = $box.find( '.tfdc-landing-options__notice' );
		var $price = $box.find( '.tfdc-landing-options__price' );
		var request = null;
		var picker;
		var lastGood;
		var unavailable = false;

		function showError( message ) {
			$notice.text( message || '' ).prop( 'hidden', ! message );
		}

		function setBusy( busy ) {
			var $form = $( 'form.checkout' );

			$box.toggleClass( 'is-loading', busy ).attr( 'aria-busy', busy ? 'true' : 'false' );

			// Keep Place order unavailable until the cart matches the visible choice.
			if ( $.fn.block && $.fn.unblock && $form.length ) {
				if ( busy ) {
					$form.block( { message: null, overlayCSS: { background: '#fff', opacity: 0.6 } } );
				} else {
					$form.unblock();
				}
			}
		}

		// Hidden checkout fields the server compares with the cart (TFDC_Landing_Variations::validate_choice()).
		function syncChoice() {
			var attributes = picker.getAttributes();
			$( 'form.checkout input.tfdc-variation-choice' ).each( function () {
				var key = this.getAttribute( 'data-attribute' );
				this.value = Object.prototype.hasOwnProperty.call( attributes, key ) ? attributes[ key ] : '';
			} );
		}

		// While the selects show a combination that cannot be bought, the cart
		// still holds the last valid one: grey out the summary and stop Place order.
		function applyUnavailable() {
			var $form = $( 'form.checkout' );
			var $button = $form.find( '#place_order' );

			$form.toggleClass( 'tfdc-choice-unavailable', unavailable );
			$form.find( '.tfdc-choice-unavailable__notice' ).remove();
			$button.prop( 'disabled', unavailable ).attr( 'aria-disabled', unavailable ? 'true' : null );

			if ( unavailable && i18n.chooseOption ) {
				$( '<p class="tfdc-choice-unavailable__notice" role="alert"></p>' ).text( i18n.chooseOption ).insertBefore( $button );
			}
		}

		function setUnavailable( value ) {
			unavailable = value;
			applyUnavailable();
		}

		function restore( state ) {
			if ( state ) {
				picker.setAttributes( state.attributes );
				$price.html( state.priceHtml );
			}
			syncChoice();
		}

		function send( variation, attributes ) {
			if ( request ) {
				request.abort();
			}

			showError( '' );
			setBusy( true );

			request = $.ajax( {
				type: 'POST',
				url: data.ajaxUrl,
				dataType: 'json',
				data: {
					security: data.nonce,
					page_id: data.objectId,
					variation_id: variation.id,
					attributes: attributes,
				},
			} );

			request
				.done( function ( response ) {
					if ( response && response.success ) {
						lastGood = {
							attributes: response.data.attributes || attributes,
							priceHtml: response.data.price_html || variation.price_html,
						};
						restore( lastGood );
						$( document.body ).trigger( 'update_checkout' );
					} else {
						restore( lastGood );
						showError( ( response && response.data && response.data.message ) || i18n.genericError );
					}
				} )
				.fail( function ( xhr, status ) {
					if ( 'abort' === status ) {
						return;
					}
					restore( lastGood );
					showError( ( xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) || i18n.genericError );
				} )
				.always( function ( response, status ) {
					if ( 'abort' !== status ) {
						request = null;
						setBusy( false );
					}
				} );
		}

		picker = window.tfdcVariationPicker.init( $box.get( 0 ), {
			onChange: function ( variation, attributes ) {
				syncChoice();

				if ( ! variation ) {
					// The picker shows why. Drop a pending change so it cannot
					// reset the selects, and block checkout until a valid choice.
					if ( request ) {
						request.abort();
						request = null;
						setBusy( false );
					}
					showError( '' );
					$price.empty();
					setUnavailable( true );
					return;
				}

				setUnavailable( false );
				$price.html( variation.price_html );
				send( variation, attributes );
			},
		} );

		if ( ! picker ) {
			return;
		}

		lastGood = { attributes: picker.getAttributes(), priceHtml: $price.html() };
		syncChoice();

		// WooCommerce re-renders the payment box (and Place order) on every refresh.
		$( document.body ).on( 'updated_checkout', applyUnavailable );
		$( 'form.checkout' ).on( 'checkout_place_order', function () {
			return ! unavailable;
		} );
	}

	$( init );
}( jQuery, window.tfdcLandingSelect ) );
