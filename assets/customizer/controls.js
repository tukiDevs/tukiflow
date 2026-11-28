/**
 * Buy Now Customizer controls.
 *
 * Binds the markup from includes/class-tfdc-customize-controls.php to the
 * Customizer settings, and moves the preview to a product or shop page when
 * the matching section opens.
 */
( function ( api, $ ) {
	'use strict';

	var config = window.tfdcCustomize || {};

	var PRESETS = {
		'solid-square': { outline: false, radius: 0 },
		'solid-soft': { outline: false, radius: 6 },
		'solid-round': { outline: false, radius: 100 },
		'outline-square': { outline: true, radius: 0 },
		'outline-soft': { outline: true, radius: 6 },
		'outline-round': { outline: true, radius: 100 },
	};

	var RADIUS_KEYS = [ 'radius_top_left', 'radius_top_right', 'radius_bottom_right', 'radius_bottom_left' ];

	/**
	 * Darken a #rrggbb color, for hover states.
	 *
	 * @param {string} hex Color.
	 * @return {string} Darker color.
	 */
	function darken( hex ) {
		var value = parseInt( hex.replace( '#', '' ), 16 );
		if ( isNaN( value ) || hex.length !== 7 ) {
			return hex;
		}
		return '#' + [ 16, 8, 0 ].map( function ( shift ) {
			return ( '0' + Math.round( ( ( value >> shift ) & 255 ) * 0.82 ).toString( 16 ) ).slice( -2 );
		} ).join( '' );
	}

	/**
	 * Keep a segmented group in step with a value and report clicks.
	 *
	 * @param {jQuery}   $group   Group element.
	 * @param {Object}   setting  Customizer setting.
	 * @param {Function} [alias]  Maps a stored value to the button that shows it.
	 */
	function bindSegmented( $group, setting, alias ) {
		var $items = $group.find( '.tfdc-cz-segmented__item' );

		function sync( value ) {
			var shown = alias ? alias( value ) : value;
			$items.each( function () {
				$( this ).attr( 'aria-checked', String( $( this ).attr( 'data-value' ) === String( shown ) ) );
			} );
		}

		sync( setting.get() );
		setting.bind( sync );
		$items.on( 'click', function () {
			setting.set( $( this ).attr( 'data-value' ) );
		} );
	}

	api.controlConstructor.tfdc_segmented = api.Control.extend( {
		ready: function () {
			bindSegmented( this.container.find( '.tfdc-cz-segmented' ), this.setting );
		},
	} );

	api.controlConstructor.tfdc_button_design = api.Control.extend( {
		ready: function () {
			var control = this;
			var $c = control.container;
			var s = control.settings;
			var defaults = control.params.defaults || {};

			// Color circles.
			$c.find( '[data-color]' ).each( function () {
				var $swatch = $( this );
				var setting = s[ $swatch.attr( 'data-color' ) ];
				var input = $swatch.find( 'input' )[ 0 ];

				function sync( value ) {
					$swatch.toggleClass( 'is-empty', ! value );
					$swatch.css( 'background-color', value || '' );
					if ( value ) {
						input.value = value;
					}
				}

				sync( setting.get() );
				setting.bind( sync );
				input.addEventListener( 'input', function () {
					setting.set( input.value );
				} );
			} );

			$c.find( '[data-reset]' ).on( 'click', function () {
				$( this ).attr( 'data-reset' ).split( ',' ).forEach( function ( key ) {
					s[ key ].set( undefined !== defaults[ key ] ? defaults[ key ] : '' );
				} );
			} );

			// Number, text and select fields. Four-side groups set every side
			// while their link button is on.
			$c.find( 'input[data-field], select[data-field]' ).each( function () {
				var el = this;
				var setting = s[ el.getAttribute( 'data-field' ) ];
				var $sides = $( el ).closest( '.tfdc-cz-sides' );

				function sync( value ) {
					if ( document.activeElement !== el ) {
						el.value = null === value || undefined === value ? '' : String( value );
					}
				}

				sync( setting.get() );
				setting.bind( sync );
				$( el ).on( 'input change', function () {
					if ( $sides.length && 'true' === $sides.find( '.tfdc-cz-link' ).attr( 'aria-pressed' ) ) {
						$sides.find( '[data-side]' ).each( function () {
							s[ this.getAttribute( 'data-field' ) ].set( el.value );
						} );
						return;
					}
					setting.set( el.value );
				} );
			} );

			// Start linked when all four sides already match.
			$c.find( '.tfdc-cz-sides' ).each( function () {
				var $sides = $( this );
				var values = $sides.find( '[data-side]' ).map( function () {
					return String( s[ this.getAttribute( 'data-field' ) ].get() );
				} ).get();
				var linked = values.every( function ( value ) {
					return value === values[ 0 ];
				} );

				$sides.find( '.tfdc-cz-link' ).attr( 'aria-pressed', String( linked ) ).on( 'click', function () {
					$( this ).attr( 'aria-pressed', String( 'true' !== $( this ).attr( 'aria-pressed' ) ) );
				} );
			} );

			// Width: "Auto" from older settings shows as "Fit".
			bindSegmented( $c.find( '.tfdc-cz-segmented[data-field="width"]' ), s.width, function ( value ) {
				return 'auto' === value ? 'fit-content' : value;
			} );

			function syncWidth( value ) {
				$c.find( '.tfdc-cz-width-custom' ).toggle( 'custom' === value );
			}
			syncWidth( s.width.get() );
			s.width.bind( syncWidth );

			// Presets use the current button color.
			function baseColor() {
				return s.border_color.get() || s.bg.get() || defaults.bg || '#6f43df';
			}

			function syncPresets() {
				var color = baseColor();
				var outline = '#ffffff' === String( s.bg.get() ).toLowerCase() && parseInt( s.border_width.get(), 10 ) > 0;
				var radius = String( s.radius_top_left.get() );
				var even = RADIUS_KEYS.every( function ( key ) {
					return String( s[ key ].get() ) === radius;
				} );

				$c.find( '[data-preset]' ).each( function () {
					var preset = PRESETS[ $( this ).attr( 'data-preset' ) ];
					$( this )
						.css( '--tfdc-preset', color )
						.attr( 'aria-pressed', String( even && preset.outline === outline && String( preset.radius ) === radius ) );
				} );
			}

			syncPresets();
			[ 'bg', 'border_color', 'border_width' ].concat( RADIUS_KEYS ).forEach( function ( key ) {
				s[ key ].bind( syncPresets );
			} );

			$c.find( '[data-preset]' ).on( 'click', function () {
				var preset = PRESETS[ $( this ).attr( 'data-preset' ) ];
				var color = baseColor();
				var values = preset.outline
					? { bg: '#ffffff', bg_hover: color, color: color, color_hover: '#ffffff', border_color: color, border_color_hover: color, border_width: 2 }
					: { bg: color, bg_hover: darken( color ), color: '#ffffff', color_hover: '#ffffff', border_color: color, border_color_hover: darken( color ), border_width: '' };

				RADIUS_KEYS.forEach( function ( key ) {
					values[ key ] = preset.radius;
				} );
				Object.keys( values ).forEach( function ( key ) {
					s[ key ].set( values[ key ] );
				} );
			} );
		},
	} );

	// Show a product page or a shop page when the matching section opens,
	// unless the preview is already on that kind of page. The preview reports
	// its page type after it loads, which can be after a section opens (for
	// example through autofocus), so an early check waits for that report.
	var pageType = '';
	var wanted = '';

	function showPage( type ) {
		var url = config.previewUrls && config.previewUrls[ type ];
		if ( url && pageType !== type ) {
			api.previewer.previewUrl.set( url );
		}
	}

	api.bind( 'ready', function () {
		api.previewer.bind( 'tfdc-page-type', function ( type ) {
			pageType = type;
			if ( wanted ) {
				showPage( wanted );
				wanted = '';
			}
		} );

		[ 'product', 'shop' ].forEach( function ( type ) {
			if ( ! config.sections ) {
				return;
			}

			api.section( config.sections[ type ], function ( section ) {
				section.expanded.bind( function ( expanded ) {
					if ( ! expanded ) {
						return;
					}
					if ( pageType ) {
						showPage( type );
					} else {
						wanted = type;
					}
				} );
			} );
		} );
	} );
}( wp.customize, jQuery ) );
