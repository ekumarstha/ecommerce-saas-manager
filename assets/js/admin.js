/* eCommerce SaaS Manager — network admin scripts (Phase 1). */
(function () {
	'use strict';

	// Confirm destructive actions marked with data-confirm.
	document.addEventListener( 'click', function ( event ) {
		var target = event.target.closest( '[data-confirm]' );
		if ( ! target ) {
			return;
		}
		if ( ! window.confirm( target.getAttribute( 'data-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
})();

/* Website Types search/filter (v1.18.3). */
(function () {
	'use strict';
	var grid = document.getElementById( 'esm-types-grid' );
	if ( ! grid ) { return; }
	var search = document.getElementById( 'esm-types-search' );
	var status = document.getElementById( 'esm-types-status' );
	var category = document.getElementById( 'esm-types-category' );
	var count = document.getElementById( 'esm-types-count' );
	var empty = document.getElementById( 'esm-types-no-results' );
	var cards = Array.prototype.slice.call( grid.querySelectorAll( '.esm-type-card' ) );
	function apply() {
		var q = search ? search.value.trim().toLowerCase() : '';
		var s = status ? status.value : '';
		var c = category ? category.value : '';
		var shown = 0;
		cards.forEach( function ( card ) {
			var ok = ( ! q || ( card.getAttribute( 'data-search' ) || '' ).indexOf( q ) !== -1 )
				&& ( ! s || card.getAttribute( 'data-status' ) === s )
				&& ( ! c || card.getAttribute( 'data-category' ) === c );
			card.hidden = ! ok;
			if ( ok ) { shown++; }
		} );
		if ( count ) { count.textContent = shown + ' of ' + cards.length + ' types'; }
		if ( empty ) { empty.hidden = shown !== 0; }
	}
	[ search, status, category ].forEach( function ( el ) {
		if ( el ) { el.addEventListener( 'input', apply ); el.addEventListener( 'change', apply ); }
	} );
	apply();
})();

/* Website Types Add/Edit popup (v1.18.3). */
(function () {
	'use strict';
	var backdrop = document.getElementById( 'esm-type-modal-backdrop' );
	var modal = document.getElementById( 'esm-type-form' );
	if ( ! backdrop || ! modal ) { return; }
	var form = modal.querySelector( 'form' );
	var title = document.getElementById( 'esm-type-form-title' );
	var submit = form ? form.querySelector( 'input[type="submit"]' ) : null;
	var lastFocus = null;
	var fields = [ 'name', 'slug', 'description', 'icon', 'preview_image', 'product_types', 'shipping_methods', 'default_homepage_pattern', 'default_template_category', 'default_sample_dataset', 'required_plugins', 'required_blocks', 'allowed_plan_ids', 'display_order', 'status' ];
	function field( name ) { return form ? form.querySelector( '[name="type[' + name + ']"]' ) : null; }
	function fill( data ) {
		if ( ! form ) { return; }
		var record = form.querySelector( '[name="record_id"]' );
		var nonce = form.querySelector( '[name="_wpnonce"]' );
		if ( record ) { record.value = data.id || 0; }
		if ( nonce && data.nonce ) { nonce.value = data.nonce; }
		fields.forEach( function ( name ) {
			var el = field( name );
			if ( el ) { el.value = ( data[ name ] === undefined || data[ name ] === null ) ? '' : data[ name ]; }
		} );
		var editing = !! data.id;
		if ( title ) { title.textContent = editing ? 'Edit Website Type' : 'Add Website Type'; }
		if ( submit ) { submit.value = editing ? 'Save Website Type' : 'Add Website Type'; }
	}
	function open( trigger ) {
		lastFocus = trigger || document.activeElement;
		backdrop.hidden = false;
		modal.hidden = false;
		document.body.classList.add( 'esm-type-modal-open' );
		var first = field( 'name' );
		if ( first ) { first.focus(); }
	}
	function close() {
		backdrop.hidden = true;
		modal.hidden = true;
		document.body.classList.remove( 'esm-type-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest( '[data-esm-type-add]' );
		if ( add ) {
			event.preventDefault();
			fill( { id: 0, nonce: add.getAttribute( 'data-nonce' ) || '', display_order: 0, status: 'active' } );
			open( add );
			return;
		}
		var edit = event.target.closest( '[data-esm-type-edit]' );
		if ( edit ) {
			event.preventDefault();
			try { fill( JSON.parse( edit.getAttribute( 'data-esm-type-edit' ) ) ); } catch ( e ) { return; }
			open( edit );
			return;
		}
		if ( event.target.closest( '[data-esm-type-close]' ) || event.target === backdrop ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! backdrop.hidden ) { close(); }
	} );
	if ( modal.getAttribute( 'data-auto-open' ) ) { open( null ); }
})();
