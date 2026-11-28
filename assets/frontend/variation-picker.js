/**
 * TukiFlow variation picker.
 *
 * Matches the options chosen in markup from TFDC_Variations::render_picker()
 * against the product's variations. It does not change the cart: the caller
 * decides what a change does through `onChange`.
 *
 * window.tfdcVariationPicker.init( rootElement, { variations, onChange } )
 *
 * - rootElement: the `.tfdc-variation-picker` element, or an element that contains one.
 * - variations:  optional; defaults to the root's `data-variations`.
 * - onChange:    optional; called as onChange( variation, attributes, picker ).
 *                `variation` is `{ id, attributes, price_html, max }`, or null
 *                when the chosen combination does not exist.
 *
 * Returns a picker object with getVariation(), getAttributes(),
 * setAttributes( attributes ), showError( message ), clearError() and
 * destroy(), or null when there is no picker. A `tfdc:variation-change`
 * event with the same details also bubbles from the root.
 *
 * @since 1.4.0
 */
( function ( window, document ) {
	'use strict';

	var l10n = window.tfdcVariationPickerL10n || {};

	function parseVariations( root ) {
		try {
			var parsed = JSON.parse( root.getAttribute( 'data-variations' ) || '[]' );
			return Array.isArray( parsed ) ? parsed : [];
		} catch ( e ) {
			return [];
		}
	}

	function init( element, options ) {
		var root = element;
		options = options || {};

		if ( root && root.classList && ! root.classList.contains( 'tfdc-variation-picker' ) ) {
			root = root.querySelector( '.tfdc-variation-picker' );
		}

		if ( ! root ) {
			return null;
		}

		if ( root.tfdcPicker ) {
			return root.tfdcPicker;
		}

		var variations = Array.isArray( options.variations ) ? options.variations : parseVariations( root );
		var onChange = 'function' === typeof options.onChange ? options.onChange : null;
		var notice = root.querySelector( '.tfdc-variation-picker__notice' );
		var current = null;

		function selects() {
			return Array.prototype.slice.call( root.querySelectorAll( '.tfdc-variation-picker__select' ) );
		}

		function getAttributes() {
			var attributes = {};
			selects().forEach( function ( select ) {
				attributes[ select.getAttribute( 'data-attribute' ) ] = select.value;
			} );
			return attributes;
		}

		/**
		 * A variation attribute left empty in WooCommerce means "any value".
		 *
		 * @param {Object} chosen Attribute values.
		 * @return {Object|null} Matching variation.
		 */
		function match( chosen ) {
			for ( var i = 0; i < variations.length; i++ ) {
				var fits = true;
				var attributes = variations[ i ].attributes || {};

				for ( var key in attributes ) {
					if ( Object.prototype.hasOwnProperty.call( attributes, key ) && '' !== attributes[ key ] && String( chosen[ key ] ) !== String( attributes[ key ] ) ) {
						fits = false;
						break;
					}
				}

				if ( fits ) {
					return variations[ i ];
				}
			}

			return null;
		}

		function showError( message ) {
			if ( notice ) {
				notice.textContent = message || '';
				notice.hidden = ! message;
			}
		}

		function clearError() {
			showError( '' );
		}

		function update( silent ) {
			var attributes = getAttributes();
			current = match( attributes );

			if ( current ) {
				clearError();
				root.setAttribute( 'data-variation-id', String( current.id ) );
			} else {
				showError( l10n.unavailable || '' );
			}

			if ( silent ) {
				return;
			}

			if ( onChange ) {
				onChange( current, attributes, picker );
			}

			var event;
			var detail = { variation: current, attributes: attributes, picker: picker };
			if ( 'function' === typeof window.CustomEvent ) {
				event = new window.CustomEvent( 'tfdc:variation-change', { bubbles: true, detail: detail } );
			} else {
				event = document.createEvent( 'CustomEvent' );
				event.initCustomEvent( 'tfdc:variation-change', true, false, detail );
			}
			root.dispatchEvent( event );
		}

		function handleChange( event ) {
			if ( event.target && event.target.classList && event.target.classList.contains( 'tfdc-variation-picker__select' ) ) {
				update( false );
			}
		}

		var picker = {
			root: root,
			getVariation: function () {
				return current;
			},
			getAttributes: getAttributes,
			setAttributes: function ( attributes ) {
				attributes = attributes || {};
				selects().forEach( function ( select ) {
					var key = select.getAttribute( 'data-attribute' );
					if ( Object.prototype.hasOwnProperty.call( attributes, key ) ) {
						select.value = attributes[ key ];
					}
				} );
				update( true );
			},
			showError: showError,
			clearError: clearError,
			destroy: function () {
				root.removeEventListener( 'change', handleChange );
				delete root.tfdcPicker;
			},
		};

		root.addEventListener( 'change', handleChange );
		root.tfdcPicker = picker;
		update( true );

		return picker;
	}

	window.tfdcVariationPicker = { init: init };
}( window, document ) );
