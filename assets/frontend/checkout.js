/* global CECFM_Frontend, jQuery */
( function ( $ ) {
	'use strict';

	var CA = window.CECFM_Frontend || {};

	// Track the active customer type in JS so updated_checkout can re-apply
	// the correct visibility even if WC replaces parts of the page HTML.
	var currentType = '';

	/* ---------------------------------------------------------------
	 * Hide a custom section's heading when none of its fields shows.
	 *
	 * Runs after anything that can change which fields are visible: the
	 * customer-type switcher, a WooCommerce checkout refresh, or an add-on
	 * announcing it changed the visibility (cecfm_visibility_changed).
	 * A section with no fields at all is left alone.
	 * ------------------------------------------------------------- */
	function syncSections() {
		$( '.cecfm-section' ).each( function () {
			var $fields = $( this ).find( '.cecfm-field' );
			if ( ! $fields.length ) {
				return;
			}
			var anyShown = false;
			$fields.each( function () {
				if ( $( this ).css( 'display' ) !== 'none' ) {
					anyShown = true;
					return false;
				}
			} );
			$( this ).toggleClass( 'cecfm-section--empty', ! anyShown );
		} );
	}

	/* ---------------------------------------------------------------
	 * Apply customer-type field visibility.
	 *
	 * Custom fields: rendered with data-cecfm-types="slug1,slug2" on the
	 *   <p id="fieldkey_field"> wrapper. Empty = show for all types.
	 *
	 * Native WC fields: restriction map passed via CECFM_Frontend.native_types
	 *   e.g. { billing_company: ['company'], billing_vat: ['company'] }
	 * ------------------------------------------------------------- */
	function applyTypeVisibility( slug ) {
		if ( ! slug ) {
			return;
		}

		// 1. Custom CA fields with data-cecfm-types attribute.
		$( '[data-cecfm-types]' ).each( function () {
			var raw   = String( $( this ).attr( 'data-cecfm-types' ) || '' );
			var types = raw.split( ',' ).filter( Boolean );
			if ( types.length === 0 ) {
				return; // No restriction — always visible.
			}
			$( this ).toggle( types.indexOf( slug ) !== -1 );
		} );

		// 2. Native WC fields with type restrictions from PHP.
		var nativeTypes = CA.native_types || {};
		$.each( nativeTypes, function ( fieldKey, types ) {
			if ( ! types || ! types.length ) {
				return;
			}
			$( '#' + fieldKey + '_field' ).toggle( types.indexOf( slug ) !== -1 );
		} );

		syncSections();
	}

	/* ---------------------------------------------------------------
	 * Customer type switcher — click handler.
	 * Only syncs to server (no update_checkout) — field visibility is
	 * handled entirely client-side to avoid the WC AJAX update loop.
	 * ------------------------------------------------------------- */
	$( document ).on( 'click', '.cecfm-type-btn', function () {
		var $btn = $( this );
		var slug = String( $btn.data( 'type' ) || '' );
		if ( ! slug ) {
			return;
		}

		currentType = slug;
		$( '.cecfm-type-btn' ).removeClass( 'is-active active' );
		$btn.addClass( 'is-active' );

		// Keep the hidden form input in sync so the server always knows the
		// active type during wc-ajax=checkout without relying on the session.
		$( '#cecfm-current-type-input' ).val( slug );

		// Apply visibility immediately — no page flash or waiting for server.
		applyTypeVisibility( slug );

		// Sync customer type to server session (fire-and-forget).
		$.post( CA.ajax_url, {
			action:         'cecfm_set_customer_type',
			type:           slug,
			_cecfm_type_nonce: CA.type_nonce,
		} );
	} );

	/* ---------------------------------------------------------------
	 * On page load — apply visibility for the initially-active type.
	 * Also re-apply after any WC checkout update so that fragments
	 * rebuilt by WC do not reveal fields that should be hidden.
	 * ------------------------------------------------------------- */
	$( function () {
		var $active = $( '.cecfm-type-btn.is-active' );
		if ( $active.length ) {
			currentType = String( $active.data( 'type' ) || '' );
		}
		if ( currentType ) {
			applyTypeVisibility( currentType );
		}
		syncSections();

		// An add-on that shows or hides fields by rule calls this when it is done.
		$( document.body ).on( 'cecfm_visibility_changed', syncSections );

		// Re-apply after WC rebuilds order-review fragments.
		// Use currentType (not the DOM) to be safe if WC replaced the switcher HTML.
		$( document.body ).on( 'updated_checkout', function () {
			if ( currentType ) {
				applyTypeVisibility( currentType );
			}
			applyHiddenFields();
			syncSections();
		} );
	} );

	/* ---------------------------------------------------------------
	 * Custom price field — trigger fee recalculation on input.
	 * ------------------------------------------------------------- */
	var customPriceTimer;
	$( document ).on( 'input', '[data-field-type="custom_price"]', function () {
		clearTimeout( customPriceTimer );
		customPriceTimer = setTimeout( function () {
			$( 'body' ).trigger( 'update_checkout' );
		}, 500 );
	} );

	/* ---------------------------------------------------------------
	 * Hide server-rendered hidden fields (conditional logic).
	 * ------------------------------------------------------------- */
	function applyHiddenFields() {
		$( '.cecfm-field-hidden' ).closest( '.form-row' ).hide();
	}

	applyHiddenFields();

	/* ---------------------------------------------------------------
	 * File Upload — add multipart/form-data to checkout form.
	 * ------------------------------------------------------------- */
	if ( $( 'input[type="file"]' ).length ) {
		$( 'form.woocommerce-checkout' ).attr( 'enctype', 'multipart/form-data' );
	}

	/* ---------------------------------------------------------------
	 * Repeater Field — Add/Remove rows.
	 * ------------------------------------------------------------- */
	$( document ).on( 'click', '.cecfm-repeater-add', function ( e ) {
		e.preventDefault();
		var $wrap = $( this ).closest( '.cecfm-repeater-wrap' );
		var $rows = $wrap.find( '.cecfm-repeater-rows' );
		var max   = parseInt( $wrap.data( 'max-rows' ), 10 ) || 999;

		if ( $rows.children( '.cecfm-repeater-row' ).length >= max ) {
			return;
		}

		var tmpl = $wrap.data( 'template' );
		var idx  = $wrap.data( 'next-idx' ) || 1;
		if ( ! tmpl ) {
			return;
		}

		var html = tmpl.replace( /__IDX__/g, String( idx ) );
		$rows.append( html );
		$wrap.data( 'next-idx', idx + 1 );
	} );

	$( document ).on( 'click', '.cecfm-repeater-remove', function ( e ) {
		e.preventDefault();
		$( this ).closest( '.cecfm-repeater-row' ).remove();
	} );

}( jQuery ) );

