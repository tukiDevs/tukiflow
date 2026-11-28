( function () {
	'use strict';

	function removeError( button ) {
		var previous = button.nextElementSibling;
		if ( previous && previous.classList.contains( 'tfdc-buy-now-error' ) ) {
			previous.remove();
		}
	}

	function showError( button, message ) {
		removeError( button );

		var notice = document.createElement( 'div' );
		notice.className = 'tfdc-buy-now-error';
		notice.setAttribute( 'role', 'alert' );
		notice.textContent = message || window.tfdcBuyNow.genericError;
		button.insertAdjacentElement( 'afterend', notice );
	}

	function setLoading( button, loading ) {
		button.classList.toggle( 'loading', loading );
		button.setAttribute( 'aria-busy', loading ? 'true' : 'false' );
		button.setAttribute( 'aria-disabled', loading ? 'true' : 'false' );
		if ( 'disabled' in button ) {
			button.disabled = loading;
		}
	}

	function normalizeText( value ) {
		return ( value || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function getPriceText( container ) {
		if ( ! container ) {
			return '';
		}

		var saleAmount = container.querySelector( 'ins .woocommerce-Price-amount' );
		if ( saleAmount ) {
			return normalizeText( saleAmount.textContent );
		}

		var amounts = Array.prototype.map.call(
			container.querySelectorAll( '.woocommerce-Price-amount' ),
			function ( amount ) {
				return normalizeText( amount.textContent );
			}
		).filter( function ( amount, index, values ) {
			return amount && values.indexOf( amount ) === index;
		} );

		if ( amounts.length ) {
			return amounts.join( ' - ' );
		}

		return normalizeText( container.textContent );
	}

	function initStickyBuyNow() {
		var config = window.tfdcBuyNow || {};
		var mode = config.stickyMode || 'disabled';
		if ( 'disabled' === mode || ! document.body.classList.contains( 'single-product' ) ) {
			return;
		}

		var originalButton = document.querySelector( 'form.cart .tfdc-buy-now-btn' );
		if ( ! originalButton || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}

		var bar = document.createElement( 'div' );
		bar.className = 'tfdc-sticky-buy-now';
		bar.setAttribute( 'aria-hidden', 'true' );

		var inner = document.createElement( 'div' );
		inner.className = 'tfdc-sticky-buy-now__inner';

		var details = document.createElement( 'div' );
		details.className = 'tfdc-sticky-buy-now__details';

		var productName = document.createElement( 'span' );
		productName.className = 'tfdc-sticky-buy-now__name';

		var productPrice = document.createElement( 'span' );
		productPrice.className = 'tfdc-sticky-buy-now__price';
		productPrice.setAttribute( 'aria-live', 'polite' );

		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = originalButton.className + ' tfdc-sticky-buy-now__button';
		button.textContent = originalButton.textContent.trim();
		button.tabIndex = -1;
		button.tfdcOriginalButton = originalButton;

		var spacer = document.createElement( 'div' );
		spacer.className = 'tfdc-sticky-buy-now__spacer';
		spacer.setAttribute( 'aria-hidden', 'true' );

		details.appendChild( productName );
		details.appendChild( productPrice );
		inner.appendChild( details );
		inner.appendChild( button );
		bar.appendChild( inner );
		document.body.appendChild( spacer );
		document.body.appendChild( bar );

		var breakpoint = parseInt( config.stickyBreakpoint, 10 ) || 782;
		var mobileQuery = window.matchMedia( '(max-width: ' + breakpoint + 'px)' );
		var originalPassed = false;
		var visible = false;

		var avoid = Array.isArray( config.stickyAvoid ) ? config.stickyAvoid : [];

		// Height of theme bars fixed to the bottom of the screen, so the sticky bar sits above them.
		function bottomOffset() {
			var offset = 0;

			avoid.forEach( function ( selector ) {
				var elements;
				try {
					elements = document.querySelectorAll( selector );
				} catch ( error ) {
					return;
				}

				Array.prototype.forEach.call( elements, function ( element ) {
					var style = window.getComputedStyle( element );
					var rect = element.getBoundingClientRect();
					if ( 'fixed' === style.position && 'none' !== style.display && 'hidden' !== style.visibility && rect.height > 0 && Math.abs( rect.bottom - window.innerHeight ) < 2 ) {
						offset = Math.max( offset, rect.height );
					}
				} );
			} );

			return offset;
		}

		function updateOffset() {
			var offset = bottomOffset();
			// A separate variable, so a theme's own --tfdc-sticky-buy-now-offset still adds up.
			bar.style.setProperty( '--tfdc-sticky-buy-now-avoid', offset + 'px' );
			return offset;
		}

		function isEnabledForViewport() {
			return 'all' === mode || mobileQuery.matches;
		}

		function updateSpacerHeight() {
			if ( ! visible ) {
				return;
			}
			spacer.style.setProperty( '--tfdc-sticky-buy-now-height', ( bar.offsetHeight + 40 + updateOffset() ) + 'px' );
		}

		function updateVisibility() {
			var nextVisible = originalPassed && isEnabledForViewport();
			if ( nextVisible === visible ) {
				if ( visible ) {
					updateSpacerHeight();
				}
				return;
			}

			visible = nextVisible;
			if ( visible ) {
				updateOffset();
			}
			bar.classList.toggle( 'is-visible', visible );
			bar.setAttribute( 'aria-hidden', visible ? 'false' : 'true' );
			button.tabIndex = visible ? 0 : -1;
			spacer.classList.toggle( 'is-visible', visible );

			if ( visible ) {
				window.requestAnimationFrame( updateSpacerHeight );
			}
		}

		var observer = new IntersectionObserver( function ( entries ) {
			var entry = entries[ 0 ];
			originalPassed = ! entry.isIntersecting && entry.boundingClientRect.bottom <= 0;
			updateVisibility();
		}, { threshold: 0 } );
		observer.observe( originalButton );

		// The observer only reports changes; a jump from above the button to below it (an anchor link, the End key) crosses none.
		var scrollQueued = false;
		window.addEventListener( 'scroll', function () {
			if ( scrollQueued ) {
				return;
			}
			scrollQueued = true;
			window.requestAnimationFrame( function () {
				scrollQueued = false;
				originalPassed = originalButton.getBoundingClientRect().bottom <= 0;
				updateVisibility();
			} );
		}, { passive: true } );

		function syncButtonState() {
			button.textContent = originalButton.textContent.trim();
			setLoading( button, originalButton.getAttribute( 'aria-busy' ) === 'true' );
		}

		function syncProductDetails() {
			var title = document.querySelector( '.woocommerce div.product .product_title' );
			var variationPrice = originalButton.closest( 'form.cart' ).querySelector( '.woocommerce-variation-price .price' );
			var summaryPrice = document.querySelector( '.woocommerce div.product .summary > .price' ) || document.querySelector( '.woocommerce div.product .summary .price' );
			var currentPrice = getPriceText( variationPrice ) || getPriceText( summaryPrice ) || normalizeText( originalButton.dataset.productPrice );

			productName.textContent = normalizeText( title ? title.textContent : originalButton.dataset.productName );
			productName.title = productName.textContent;
			productPrice.textContent = currentPrice;
			productPrice.hidden = ! currentPrice;
		}

		var buttonObserver = new MutationObserver( syncButtonState );
		buttonObserver.observe( originalButton, {
			attributes: true,
			attributeFilter: [ 'aria-busy' ],
			childList: true,
			characterData: true,
			subtree: true,
		} );
		syncButtonState();
		syncProductDetails();

		var productForm = originalButton.closest( 'form.cart' );
		var productObserver = new MutationObserver( syncProductDetails );
		productObserver.observe( productForm, {
			attributes: true,
			childList: true,
			characterData: true,
			subtree: true,
		} );

		if ( 'ResizeObserver' in window ) {
			var barObserver = new ResizeObserver( updateSpacerHeight );
			barObserver.observe( bar );
		}

		if ( mobileQuery.addEventListener ) {
			mobileQuery.addEventListener( 'change', updateVisibility );
		} else {
			mobileQuery.addListener( updateVisibility );
		}

		window.addEventListener( 'resize', updateSpacerHeight, { passive: true } );
	}

	if ( window.location.search.indexOf( 'tfdc_buy_now=1' ) !== -1 ) {
		var cartForm = document.querySelector( 'form.cart' );
		if ( cartForm ) {
			cartForm.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			var firstChoice = cartForm.querySelector( 'select[name^="attribute_"], input[name^="attribute_"]' );
			if ( firstChoice ) {
				firstChoice.focus();
			}
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var stickyButton = event.target.closest( '.tfdc-sticky-buy-now__button' );
		var button = stickyButton ? stickyButton.tfdcOriginalButton : event.target.closest( '.tfdc-buy-now-btn' );
		if ( ! button ) {
			return;
		}

		event.preventDefault();
		if ( button.classList.contains( 'loading' ) || ( stickyButton && stickyButton.classList.contains( 'loading' ) ) ) {
			return;
		}

		removeError( button );
		if ( stickyButton ) {
			removeError( stickyButton );
		}

		var productUrl = button.dataset.productUrl;
		var form = button.closest( 'form.cart' );
		if ( productUrl && ! form ) {
			window.location.href = productUrl;
			return;
		}

		var variationId = 0;
		if ( form ) {
			var variationInput = form.querySelector( 'input[name="variation_id"]' );
			if ( variationInput ) {
				variationId = parseInt( variationInput.value, 10 ) || 0;
				if ( ! variationId ) {
					showError( button, window.tfdcBuyNow.variationRequired );
					var variationChoice = form.querySelector( 'select[name^="attribute_"], input[name^="attribute_"]' );
					if ( stickyButton ) {
						form.scrollIntoView( { behavior: 'smooth', block: 'center' } );
					}
					if ( variationChoice ) {
						variationChoice.focus( { preventScroll: !! stickyButton } );
					}
					return;
				}
			}
		}

		var quantity = button.dataset.defaultQuantity || 1;
		if ( form ) {
			var quantityInput = form.querySelector( 'input[name="quantity"]' );
			if ( quantityInput ) {
				quantity = quantityInput.value || 1;
			}
		}

		var formData = new FormData();
		formData.append( 'product_id', button.dataset.productId );
		formData.append( 'quantity', quantity );

		if ( variationId ) {
			formData.append( 'variation_id', variationId );
			form.querySelectorAll( 'select[name^="attribute_"], input[name^="attribute_"]' ).forEach( function ( element ) {
				formData.append( element.name, element.value );
			} );
		}

		setLoading( button, true );
		if ( stickyButton ) {
			setLoading( stickyButton, true );
		}

		fetch( window.tfdcBuyNow.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData,
		} )
			.then( function ( response ) {
				return response.json().then( function ( data ) {
					return { ok: response.ok, data: data };
				} );
			} )
			.then( function ( result ) {
				if ( result.ok && result.data.success && result.data.data && result.data.data.redirect ) {
					// Add-ons can call preventDefault() to handle checkout themselves.
					var added = new CustomEvent( 'tfdc:buy-now-added', {
						bubbles: true,
						cancelable: true,
						detail: {
							redirect: result.data.data.redirect,
							productId: button.dataset.productId,
							button: button,
						},
					} );

					if ( button.dispatchEvent( added ) ) {
						window.location.href = result.data.data.redirect;
						return;
					}

					setLoading( button, false );
					if ( stickyButton ) {
						setLoading( stickyButton, false );
					}
					return;
				}

				setLoading( button, false );
				if ( stickyButton ) {
					setLoading( stickyButton, false );
				}
				showError( stickyButton || button, result.data && result.data.data && result.data.data.message );
			} )
			.catch( function () {
				setLoading( button, false );
				if ( stickyButton ) {
					setLoading( stickyButton, false );
				}
				showError( stickyButton || button, window.tfdcBuyNow.genericError );
			} );
	} );

	// WooCommerce announces a chosen variation with a jQuery event, so clear the
	// "choose product options" error as soon as the shopper picks one.
	function clearErrorOnVariation() {
		if ( ! window.jQuery ) {
			return;
		}
		window.jQuery( document.body ).on( 'found_variation', 'form.variations_form', function () {
			this.querySelectorAll( '.tfdc-buy-now-btn' ).forEach( removeError );
		} );
	}

	// "Match my theme": some themes (Astra, for one) size WooCommerce's own Add to
	// cart through its `single_add_to_cart_button` class, which Buy Now can't
	// carry. Copy that button's size so the two match in the product form.
	var SIZE_PROPS = [ 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform' ];

	function matchAddToCartSize() {
		if ( ! window.tfdcBuyNow || ! window.tfdcBuyNow.matchTheme ) {
			return;
		}

		document.querySelectorAll( 'form.cart .tfdc-buy-now-btn--single' ).forEach( function ( button ) {
			var native = button.closest( 'form.cart' ).querySelector( '.single_add_to_cart_button:not(.tfdc-buy-now-btn)' );
			if ( ! native ) {
				return;
			}

			SIZE_PROPS.forEach( function ( prop ) {
				button.style[ prop ] = '';
			} );

			var nativeStyle = window.getComputedStyle( native );
			var ownStyle = window.getComputedStyle( button );
			SIZE_PROPS.forEach( function ( prop ) {
				if ( nativeStyle[ prop ] && nativeStyle[ prop ] !== ownStyle[ prop ] ) {
					button.style[ prop ] = nativeStyle[ prop ];
				}
			} );
		} );
	}

	function init() {
		matchAddToCartSize();
		initStickyBuyNow();
		clearErrorOnVariation();

		var resizeTimer;
		window.addEventListener( 'resize', function () {
			window.clearTimeout( resizeTimer );
			resizeTimer = window.setTimeout( matchAddToCartSize, 150 );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
