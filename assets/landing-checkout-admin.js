( function ( $, data ) {
	'use strict';

	function language() {
		return {
			errorLoading: function () {
				return data.error;
			},
			inputTooShort: function () {
				return data.placeholder;
			},
			noResults: function () {
				return data.noResults;
			},
			searching: function () {
				return data.searching;
			},
		};
	}

	function initCouponSearch() {
		if ( ! $.fn.selectWoo ) {
			return;
		}

		$( ':input.tfdc-coupon-search' ).filter( ':not(.enhanced)' ).each( function () {
			var $select = $( this );

			$select.selectWoo( {
				allowClear: Boolean( $select.data( 'allow_clear' ) ),
				placeholder: $select.data( 'placeholder' ) || data.placeholder,
				minimumInputLength: 1,
				language: language(),
				ajax: {
					url: data.ajaxUrl,
					dataType: 'json',
					delay: 250,
					method: 'POST',
					data: function ( params ) {
						return {
							action: data.action,
							security: data.nonce,
							term: params.term || '',
						};
					},
					processResults: function ( response ) {
						var results = Array.isArray( response ) ? response : [];

						return {
							results: results.map( function ( coupon ) {
								return {
									id: String( coupon.id ),
									text: coupon.label,
								};
							} ),
						};
					},
					cache: true,
				},
			} ).addClass( 'enhanced' );
		} );
	}

	// The block editor's data API, or null in the classic editor.
	function blockEditorData() {
		var wp = window.wp;
		return wp && wp.data && wp.blocks && wp.data.select( 'core/editor' ) ? wp : null;
	}

	// Ticking "Enable checkout on this page" adds the [tukiflow] block if the
	// page doesn't have it yet. Pages saved without it get it on save.
	function addCheckoutBlock() {
		var wp = blockEditorData();
		if ( ! wp ) {
			return;
		}

		if ( /\[tukiflow[\s\]]/.test( wp.data.select( 'core/editor' ).getEditedPostContent() ) ) {
			return;
		}

		var blockEditor = wp.data.dispatch( 'core/block-editor' );
		blockEditor.insertBlocks(
			wp.blocks.createBlock( 'core/shortcode', { text: '[tukiflow]' } ),
			wp.data.select( 'core/block-editor' ).getBlockCount()
		);

		if ( data.checkoutAdded ) {
			wp.data.dispatch( 'core/notices' ).createNotice( 'info', data.checkoutAdded, { type: 'snackbar' } );
		}
	}

	// First visit to a page made in the TukiFlow admin.
	function showNewPageTip() {
		if ( ! data.newPageTip ) {
			return;
		}

		var wp = blockEditorData();
		if ( wp ) {
			wp.data.dispatch( 'core/notices' ).createNotice( 'info', data.newPageTip, { isDismissible: true } );
			return;
		}

		// Classic editor.
		$( '<div class="notice notice-info is-dismissible"><p></p></div>' )
			.find( 'p' ).text( data.newPageTip ).end()
			.insertAfter( '.wp-header-end' );
	}

	// A variable product gets a "Starting option" field with its variations.
	function loadVariations() {
		var $field = $( '.tfdc-variation-field' );
		var $select = $( '#tfdc_variation_id' );
		var productId = parseInt( $( '#tfdc_product_id' ).val(), 10 ) || 0;

		$select.find( 'option' ).not( '[value="0"]' ).remove();
		$select.val( '0' );
		$field.prop( 'hidden', true );

		if ( ! productId || ! data.variationsNonce ) {
			return;
		}

		$.post( data.ajaxUrl, {
			action: 'tfdc_landing_variations',
			security: data.variationsNonce,
			product_id: productId,
		} ).done( function ( response ) {
			var options = response && response.success && Array.isArray( response.data ) ? response.data : [];

			// The merchant may have picked another product meanwhile.
			if ( ! options.length || productId !== ( parseInt( $( '#tfdc_product_id' ).val(), 10 ) || 0 ) ) {
				return;
			}

			options.forEach( function ( option ) {
				$select.append( $( '<option></option>' ).val( String( option.id ) ).text( option.label ) );
			} );
			$field.prop( 'hidden', false );
		} );
	}

	// The photo, name, price and stock of the chosen product (and option).
	var summaryRequest = 0;
	function loadSummary() {
		var $summary = $( '#tfdc-product-summary' );
		var productId = parseInt( $( '#tfdc_product_id' ).val(), 10 ) || 0;
		var variationId = parseInt( $( '#tfdc_variation_id' ).val(), 10 ) || 0;
		var request = ++summaryRequest;

		if ( ! $summary.length ) {
			return;
		}

		if ( ! productId || ! data.variationsNonce ) {
			$summary.empty();
			return;
		}

		$summary.addClass( 'is-loading' );
		$.post( data.ajaxUrl, {
			action: 'tfdc_landing_product_summary',
			security: data.variationsNonce,
			product_id: productId,
			variation_id: variationId,
		} ).done( function ( response ) {
			// A newer request (another product or option) wins.
			if ( request === summaryRequest && response && response.success ) {
				$summary.html( response.data.html || '' );
			}
		} ).always( function () {
			if ( request === summaryRequest ) {
				$summary.removeClass( 'is-loading' );
			}
		} );
	}

	$( initCouponSearch );
	$( document ).on( 'change', '#tfdc_product_id', loadSummary );
	$( document ).on( 'change', '#tfdc_variation_id', loadSummary );
	$( showNewPageTip );
	$( document ).on( 'change', '#tfdc_product_id', loadVariations );
	$( document.body ).on( 'wc-enhanced-select-init', initCouponSearch );
	// --- Settings that load only when the switch is turned on. ---

	// The ID of the page being edited (block editor or Classic Editor).
	function currentPostId() {
		var wp = blockEditorData();
		var id = wp ? wp.data.select( 'core/editor' ).getCurrentPostId() : 0;

		return id || parseInt( $( '#post_ID' ).val(), 10 ) || data.postId || 0;
	}

	function addInlineScript( code ) {
		if ( code ) {
			var script = document.createElement( 'script' );
			script.text = code;
			document.head.appendChild( script );
		}
	}

	function loadStyle( item ) {
		return new Promise( function ( resolve ) {
			if ( ! item.src || document.getElementById( item.handle + '-css' ) ) {
				resolve();
				return;
			}

			var link = document.createElement( 'link' );
			link.rel = 'stylesheet';
			link.id = item.handle + '-css';
			link.href = item.src;
			link.onload = link.onerror = function () {
				if ( item.after ) {
					var style = document.createElement( 'style' );
					style.textContent = item.after;
					document.head.appendChild( style );
				}
				resolve();
			};
			document.head.appendChild( link );
		} );
	}

	function loadScript( item ) {
		return new Promise( function ( resolve ) {
			addInlineScript( item.data );
			addInlineScript( item.before );

			if ( ! item.src ) {
				addInlineScript( item.after );
				resolve();
				return;
			}

			var script = document.createElement( 'script' );
			script.src = item.src;
			script.id = item.handle + '-js';
			script.async = false;
			script.onload = script.onerror = function () {
				addInlineScript( item.after );
				resolve();
			};
			document.body.appendChild( script );
		} );
	}

	// Scripts run one after another, in dependency order.
	function loadScripts( items ) {
		return items.reduce( function ( chain, item ) {
			return chain.then( function () {
				return loadScript( item );
			} );
		}, Promise.resolve() );
	}

	var settingsLoading = false;

	function loadSettings( $box ) {
		var $body = $box.find( '.tfdc-lp__body' );
		var deferred = window.tfdcLandingDeferred || { styles: [], scripts: [] };

		if ( settingsLoading || $body.children().length && ! $body.children( '.tfdc-lp__status' ).length ) {
			return;
		}

		settingsLoading = true;
		$body.html( $( '<p class="tfdc-lp__status"></p>' ).text( data.loading ) );

		$.post( data.ajaxUrl, {
			action: 'tfdc_landing_settings',
			security: data.settingsNonce,
			post_id: currentPostId(),
		} ).then( function ( response ) {
			if ( ! response || ! response.success ) {
				return $.Deferred().reject();
			}

			// Styles first, so the fields never show unstyled.
			return Promise.all( deferred.styles.map( loadStyle ) ).then( function () {
				$body.html( response.data.html );
				return loadScripts( deferred.scripts );
			} );
		} ).then( function () {
			window.tfdcLandingDeferred = { styles: [], scripts: [] };
			$( document.body ).trigger( 'wc-enhanced-select-init' );
			initCouponSearch();
			$box.trigger( 'tfdc:landing-settings-loaded' );
		}, function () {
			$body.html( $( '<p class="tfdc-lp__status is-error"></p>' ).text( data.loadError ) );
		} ).always( function () {
			settingsLoading = false;
		} );
	}

	$( document ).on( 'change', 'input[name="tfdc_enabled"]', function () {
		var $box = $( this ).closest( '.tfdc-lp' );

		$box.toggleClass( 'is-off', ! this.checked );

		if ( this.checked ) {
			loadSettings( $box );
			addCheckoutBlock();
		}
	} );
}( jQuery, window.tfdcLandingCouponData || {} ) );
