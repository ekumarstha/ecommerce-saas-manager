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

/* Website Types table search/filter + pagination (12/page). */
(function () {
	'use strict';
	var table = document.getElementById( 'esm-types-table' );
	if ( ! table ) { return; }
	var search = document.getElementById( 'esm-types-search' );
	var status = document.getElementById( 'esm-types-status' );
	var category = document.getElementById( 'esm-types-category' );
	var count = document.getElementById( 'esm-types-count' );
	var empty = document.getElementById( 'esm-types-no-results' );
	var pagination = document.getElementById( 'esm-types-pagination' );
	var rows = Array.prototype.slice.call( table.querySelectorAll( '.esm-type-row' ) );
	var perPage = 12;
	var page = 1;
	function filtered() {
		var q = search ? search.value.trim().toLowerCase() : '';
		var s = status ? status.value : '';
		var c = category ? category.value : '';
		return rows.filter( function ( card ) {
			return ( ! q || ( card.getAttribute( 'data-search' ) || '' ).indexOf( q ) !== -1 )
				&& ( ! s || card.getAttribute( 'data-status' ) === s )
				&& ( ! c || card.getAttribute( 'data-category' ) === c );
		} );
	}
	function pageButton( label, target, options ) {
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'esm-types-page-button' + ( options && options.current ? ' is-current' : '' );
		button.textContent = label;
		if ( options && options.label ) { button.setAttribute( 'aria-label', options.label ); }
		if ( options && options.current ) { button.setAttribute( 'aria-current', 'page' ); }
		if ( options && options.disabled ) { button.disabled = true; }
		button.addEventListener( 'click', function () {
			page = target;
			apply();
			table.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );
		return button;
	}
	function renderPagination( totalPages ) {
		if ( ! pagination ) { return; }
		pagination.innerHTML = '';
		pagination.hidden = totalPages <= 1;
		if ( totalPages <= 1 ) { return; }
		pagination.appendChild( pageButton( '‹ Prev', page - 1, { disabled: page <= 1, label: 'Previous page' } ) );
		var pages = [];
		for ( var i = 1; i <= totalPages; i++ ) {
			if ( 1 === i || totalPages === i || Math.abs( i - page ) <= 1 ) { pages.push( i ); }
		}
		var previous = 0;
		pages.forEach( function ( number ) {
			if ( previous && number - previous > 1 ) {
				var ellipsis = document.createElement( 'span' );
				ellipsis.className = 'esm-types-page-ellipsis';
				ellipsis.textContent = '…';
				ellipsis.setAttribute( 'aria-hidden', 'true' );
				pagination.appendChild( ellipsis );
			}
			pagination.appendChild( pageButton( String( number ), number, { current: number === page, label: 'Page ' + number } ) );
			previous = number;
		} );
		pagination.appendChild( pageButton( 'Next ›', page + 1, { disabled: page >= totalPages, label: 'Next page' } ) );
	}
	function apply() {
		var matches = filtered();
		var totalPages = Math.max( 1, Math.ceil( matches.length / perPage ) );
		if ( page > totalPages ) { page = totalPages; }
		if ( page < 1 ) { page = 1; }
		var start = ( page - 1 ) * perPage;
		var visible = matches.slice( start, start + perPage );
		rows.forEach( function ( card ) { card.hidden = visible.indexOf( card ) === -1; } );
		if ( count ) {
			count.textContent = matches.length
				? 'Showing ' + ( start + 1 ) + '–' + ( start + visible.length ) + ' of ' + matches.length + ' types'
				: '0 of ' + rows.length + ' types';
		}
		if ( empty ) { empty.hidden = matches.length !== 0; }
		renderPagination( totalPages );
	}
	[ search, status, category ].forEach( function ( el ) {
		if ( el ) {
			el.addEventListener( 'input', function () { page = 1; apply(); } );
			el.addEventListener( 'change', function () { page = 1; apply(); } );
		}
	} );
	apply();
})();

/* Website Types delete modal (v1.18.4) — replaces the native confirm. */
(function () {
	'use strict';
	var backdrop = document.getElementById( 'esm-type-delete-backdrop' );
	if ( ! backdrop ) { return; }
	var text = document.getElementById( 'esm-type-delete-text' );
	var cancel = backdrop.querySelector( '[data-esm-type-delete-cancel]' );
	var confirmButton = backdrop.querySelector( '[data-esm-type-delete-confirm]' );
	var pendingForm = null;
	var lastFocus = null;
	function open( trigger ) {
		pendingForm = trigger.closest( 'form' );
		lastFocus = trigger;
		if ( text ) {
			text.textContent = 'Delete website type “' + ( trigger.getAttribute( 'data-name' ) || '' ) + '”? This cannot be undone.';
		}
		backdrop.hidden = false;
		document.body.classList.add( 'esm-type-modal-open' );
		if ( cancel ) { cancel.focus(); }
	}
	function close() {
		backdrop.hidden = true;
		pendingForm = null;
		document.body.classList.remove( 'esm-type-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	document.addEventListener( 'click', function ( event ) {
		var trigger = event.target.closest( '[data-esm-type-delete]' );
		if ( trigger ) {
			event.preventDefault();
			open( trigger );
			return;
		}
		if ( event.target.closest( '[data-esm-type-delete-cancel]' ) || event.target === backdrop ) {
			close();
		}
	} );
	if ( confirmButton ) {
		confirmButton.addEventListener( 'click', function () {
			if ( ! pendingForm ) { close(); return; }
			var form = pendingForm;
			pendingForm = null;
			if ( form.requestSubmit ) { form.requestSubmit(); } else { form.submit(); }
		} );
	}
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! backdrop.hidden ) { close(); }
	} );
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

/* Onboarding Questions table search/group filter + pagination (12/page). */
(function () {
	'use strict';
	var table = document.getElementById( 'esm-questions-table' );
	if ( ! table ) { return; }
	var search = document.getElementById( 'esm-questions-search' );
	var group = document.getElementById( 'esm-questions-group' );
	var count = document.getElementById( 'esm-questions-count' );
	var empty = document.getElementById( 'esm-questions-no-results' );
	var pagination = document.getElementById( 'esm-questions-pagination' );
	var rows = Array.prototype.slice.call( table.querySelectorAll( '.esm-question-row' ) );
	var perPage = 12;
	var page = 1;
	function filtered() {
		var q = search ? search.value.trim().toLowerCase() : '';
		var g = group ? group.value : '';
		return rows.filter( function ( row ) {
			return ( ! q || ( row.getAttribute( 'data-search' ) || '' ).indexOf( q ) !== -1 )
				&& ( ! g || row.getAttribute( 'data-group' ) === g );
		} );
	}
	function pageButton( label, target, options ) {
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'esm-types-page-button' + ( options && options.current ? ' is-current' : '' );
		button.textContent = label;
		if ( options && options.label ) { button.setAttribute( 'aria-label', options.label ); }
		if ( options && options.current ) { button.setAttribute( 'aria-current', 'page' ); }
		if ( options && options.disabled ) { button.disabled = true; }
		button.addEventListener( 'click', function () {
			page = target;
			apply();
			table.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );
		return button;
	}
	function renderPagination( totalPages ) {
		if ( ! pagination ) { return; }
		pagination.innerHTML = '';
		pagination.hidden = totalPages <= 1;
		if ( totalPages <= 1 ) { return; }
		pagination.appendChild( pageButton( '‹ Prev', page - 1, { disabled: page <= 1, label: 'Previous page' } ) );
		var pages = [];
		for ( var i = 1; i <= totalPages; i++ ) {
			if ( 1 === i || totalPages === i || Math.abs( i - page ) <= 1 ) { pages.push( i ); }
		}
		var previous = 0;
		pages.forEach( function ( number ) {
			if ( previous && number - previous > 1 ) {
				var ellipsis = document.createElement( 'span' );
				ellipsis.className = 'esm-types-page-ellipsis';
				ellipsis.textContent = '…';
				ellipsis.setAttribute( 'aria-hidden', 'true' );
				pagination.appendChild( ellipsis );
			}
			pagination.appendChild( pageButton( String( number ), number, { current: number === page, label: 'Page ' + number } ) );
			previous = number;
		} );
		pagination.appendChild( pageButton( 'Next ›', page + 1, { disabled: page >= totalPages, label: 'Next page' } ) );
	}
	function apply() {
		var matches = filtered();
		var totalPages = Math.max( 1, Math.ceil( matches.length / perPage ) );
		if ( page > totalPages ) { page = totalPages; }
		if ( page < 1 ) { page = 1; }
		var start = ( page - 1 ) * perPage;
		var visible = matches.slice( start, start + perPage );
		rows.forEach( function ( row ) { row.hidden = visible.indexOf( row ) === -1; } );
		if ( count ) {
			count.textContent = matches.length
				? 'Showing ' + ( start + 1 ) + '–' + ( start + visible.length ) + ' of ' + matches.length + ' questions'
				: '0 of ' + rows.length + ' questions';
		}
		if ( empty ) { empty.hidden = matches.length !== 0; }
		renderPagination( totalPages );
	}
	[ search, group ].forEach( function ( el ) {
		if ( el ) {
			el.addEventListener( 'input', function () { page = 1; apply(); } );
			el.addEventListener( 'change', function () { page = 1; apply(); } );
		}
	} );
	apply();
})();

/* Onboarding Questions delete modal (v1.18.15). */
(function () {
	'use strict';
	var backdrop = document.getElementById( 'esm-question-delete-backdrop' );
	if ( ! backdrop ) { return; }
	var text = document.getElementById( 'esm-question-delete-text' );
	var cancel = backdrop.querySelector( '[data-esm-question-delete-cancel]' );
	var confirmButton = backdrop.querySelector( '[data-esm-question-delete-confirm]' );
	var pendingForm = null;
	var lastFocus = null;
	function open( trigger ) {
		pendingForm = trigger.closest( 'form' );
		lastFocus = trigger;
		if ( text ) {
			text.textContent = 'Delete question “' + ( trigger.getAttribute( 'data-name' ) || '' ) + '”? This cannot be undone.';
		}
		backdrop.hidden = false;
		document.body.classList.add( 'esm-type-modal-open' );
		if ( cancel ) { cancel.focus(); }
	}
	function close() {
		backdrop.hidden = true;
		pendingForm = null;
		document.body.classList.remove( 'esm-type-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	document.addEventListener( 'click', function ( event ) {
		var trigger = event.target.closest( '[data-esm-question-delete]' );
		if ( trigger ) {
			event.preventDefault();
			open( trigger );
			return;
		}
		if ( event.target.closest( '[data-esm-question-delete-cancel]' ) || event.target === backdrop ) {
			close();
		}
	} );
	if ( confirmButton ) {
		confirmButton.addEventListener( 'click', function () {
			if ( ! pendingForm ) { close(); return; }
			var form = pendingForm;
			pendingForm = null;
			if ( form.requestSubmit ) { form.requestSubmit(); } else { form.submit(); }
		} );
	}
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! backdrop.hidden ) { close(); }
	} );
})();

/* Onboarding Questions Add/Edit popup (v1.18.15). */
(function () {
	'use strict';
	var backdrop = document.getElementById( 'esm-question-modal-backdrop' );
	var modal = document.getElementById( 'esm-question-form' );
	if ( ! backdrop || ! modal ) { return; }
	var form = modal.querySelector( 'form' );
	var title = document.getElementById( 'esm-question-form-title' );
	var submit = form ? form.querySelector( 'input[type="submit"]' ) : null;
	var lastFocus = null;
	var fields = [ 'title', 'field_name', 'field_type', 'group_key', 'description', 'placeholder', 'help_text', 'default_value', 'options', 'min_value', 'max_value', 'validation_json', 'website_type_id', 'business_category_id', 'conditional_rules', 'woocommerce_mapping', 'wordpress_mapping', 'custom_mapping', 'display_order', 'status' ];
	function field( name ) { return form ? form.querySelector( '[name="question[' + name + ']"]' ) : null; }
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
		var required = field( 'is_required' );
		if ( required ) { required.checked = !! data.is_required; }
		var editing = !! data.id;
		if ( title ) { title.textContent = editing ? 'Edit Question' : 'Add Question'; }
		if ( submit ) { submit.value = editing ? 'Save Question' : 'Add Question'; }
	}
	function open( trigger ) {
		lastFocus = trigger || document.activeElement;
		backdrop.hidden = false;
		modal.hidden = false;
		document.body.classList.add( 'esm-type-modal-open' );
		var first = field( 'title' );
		if ( first ) { first.focus(); }
	}
	function close() {
		backdrop.hidden = true;
		modal.hidden = true;
		document.body.classList.remove( 'esm-type-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest( '[data-esm-question-add]' );
		if ( add ) {
			event.preventDefault();
			fill( { id: 0, nonce: add.getAttribute( 'data-nonce' ) || '', field_type: 'text', group_key: 'business_information', is_required: 0, display_order: 0, status: 'active' } );
			open( add );
			return;
		}
		var edit = event.target.closest( '[data-esm-question-edit]' );
		if ( edit ) {
			event.preventDefault();
			try { fill( JSON.parse( edit.getAttribute( 'data-esm-question-edit' ) ) ); } catch ( e ) { return; }
			open( edit );
			return;
		}
		if ( event.target.closest( '[data-esm-question-close]' ) || event.target === backdrop ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! backdrop.hidden ) { close(); }
	} );
	if ( modal.getAttribute( 'data-auto-open' ) ) { open( null ); }
})();

/* Onboarding Question Groups popup (+ Group, v1.18.18). */
(function () {
	'use strict';
	var backdrop = document.getElementById( 'esm-group-modal-backdrop' );
	var modal = document.getElementById( 'esm-group-form' );
	if ( ! backdrop || ! modal ) { return; }
	var form = modal.querySelector( 'form' );
	var heading = document.getElementById( 'esm-group-form-heading' );
	var submit = form ? form.querySelector( 'input[type="submit"]' ) : null;
	var lastFocus = null;
	function field( name ) { return form ? form.querySelector( '[name="group[' + name + ']"]' ) : null; }
	function fill( data ) {
		var label = field( 'label' ), key = field( 'key' ), order = field( 'display_order' );
		if ( label ) { label.value = data.label || ''; }
		if ( key ) { key.value = data.key || ''; key.readOnly = !! data.key; }
		if ( order ) { order.value = ( data.display_order === undefined ) ? 200 : data.display_order; }
		if ( heading ) { heading.textContent = data.key ? 'Edit Group' : 'Add Group'; }
		if ( submit ) { submit.value = data.key ? 'Save Group' : 'Add Group'; }
	}
	function open( trigger ) {
		lastFocus = trigger || document.activeElement;
		backdrop.hidden = false;
		modal.hidden = false;
		document.body.classList.add( 'esm-type-modal-open' );
		var label = field( 'label' );
		if ( label ) { label.focus(); }
	}
	function close() {
		backdrop.hidden = true;
		modal.hidden = true;
		document.body.classList.remove( 'esm-type-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest( '[data-esm-group-add]' );
		if ( add ) {
			event.preventDefault();
			fill( {} );
			open( add );
			return;
		}
		var edit = event.target.closest( '[data-esm-group-edit]' );
		if ( edit ) {
			event.preventDefault();
			try { fill( JSON.parse( edit.getAttribute( 'data-esm-group-edit' ) ) ); } catch ( e ) { return; }
			var label = field( 'label' );
			if ( label ) { label.focus(); label.select(); }
			return;
		}
		if ( event.target.closest( '[data-esm-group-close]' ) || event.target === backdrop ) {
			close();
		}
	} );
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && ! backdrop.hidden ) { close(); }
	} );
})();

/* Conditional tab rules table search/filter + pagination (12/page). */
(function () {
	'use strict';
	var table = document.getElementById( 'esm-rules-table' );
	if ( ! table ) { return; }
	var search = document.getElementById( 'esm-rules-search' );
	var type = document.getElementById( 'esm-rules-type' );
	var count = document.getElementById( 'esm-rules-count' );
	var empty = document.getElementById( 'esm-rules-no-results' );
	var pagination = document.getElementById( 'esm-rules-pagination' );
	var rows = Array.prototype.slice.call( table.querySelectorAll( '.esm-rule-row' ) );
	var perPage = 12;
	var page = 1;
	function filtered() {
		var q = search ? search.value.trim().toLowerCase() : '';
		var t = type ? type.value : '';
		return rows.filter( function ( row ) {
			return ( ! q || ( row.getAttribute( 'data-search' ) || '' ).indexOf( q ) !== -1 )
				&& ( ! t || row.getAttribute( 'data-rule-type' ) === t );
		} );
	}
	function pageButton( label, target, options ) {
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'esm-types-page-button' + ( options && options.current ? ' is-current' : '' );
		button.textContent = label;
		if ( options && options.label ) { button.setAttribute( 'aria-label', options.label ); }
		if ( options && options.current ) { button.setAttribute( 'aria-current', 'page' ); }
		if ( options && options.disabled ) { button.disabled = true; }
		button.addEventListener( 'click', function () {
			page = target;
			apply();
			table.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		} );
		return button;
	}
	function renderPagination( totalPages ) {
		if ( ! pagination ) { return; }
		pagination.innerHTML = '';
		pagination.hidden = totalPages <= 1;
		if ( totalPages <= 1 ) { return; }
		pagination.appendChild( pageButton( '‹ Prev', page - 1, { disabled: page <= 1, label: 'Previous page' } ) );
		var pages = [];
		for ( var i = 1; i <= totalPages; i++ ) {
			if ( 1 === i || totalPages === i || Math.abs( i - page ) <= 1 ) { pages.push( i ); }
		}
		var previous = 0;
		pages.forEach( function ( number ) {
			if ( previous && number - previous > 1 ) {
				var ellipsis = document.createElement( 'span' );
				ellipsis.className = 'esm-types-page-ellipsis';
				ellipsis.textContent = '…';
				ellipsis.setAttribute( 'aria-hidden', 'true' );
				pagination.appendChild( ellipsis );
			}
			pagination.appendChild( pageButton( String( number ), number, { current: number === page, label: 'Page ' + number } ) );
			previous = number;
		} );
		pagination.appendChild( pageButton( 'Next ›', page + 1, { disabled: page >= totalPages, label: 'Next page' } ) );
	}
	function apply() {
		var matches = filtered();
		var totalPages = Math.max( 1, Math.ceil( matches.length / perPage ) );
		if ( page > totalPages ) { page = totalPages; }
		if ( page < 1 ) { page = 1; }
		var start = ( page - 1 ) * perPage;
		var visible = matches.slice( start, start + perPage );
		rows.forEach( function ( row ) { row.hidden = visible.indexOf( row ) === -1; } );
		if ( count ) {
			count.textContent = matches.length
				? 'Showing ' + ( start + 1 ) + '–' + ( start + visible.length ) + ' of ' + matches.length + ' rules'
				: '0 of ' + rows.length + ' rules';
		}
		if ( empty ) { empty.hidden = matches.length !== 0; }
		renderPagination( totalPages );
	}
	[ search, type ].forEach( function ( el ) {
		if ( el ) {
			el.addEventListener( 'input', function () { page = 1; apply(); } );
			el.addEventListener( 'change', function () { page = 1; apply(); } );
		}
	} );
	apply();
})();

/* Conditional tab Add/Edit popup + Delete modal (v1.18.19). */
(function () {
	'use strict';
	var backdrop = document.getElementById( 'esm-rule-modal-backdrop' );
	var modal = document.getElementById( 'esm-rule-form' );
	var deleteBackdrop = document.getElementById( 'esm-rule-delete-backdrop' );
	if ( ! backdrop || ! modal ) { return; }
	var form = modal.querySelector( 'form' );
	var title = document.getElementById( 'esm-rule-form-title' );
	var submit = form ? form.querySelector( 'input[type="submit"]' ) : null;
	var lastFocus = null;
	var pendingForm = null;
	var fields = [ 'question_id', 'rule_type', 'source_field', 'operator', 'comparison_value', 'logic' ];
	function field( name ) { return form ? form.querySelector( '[name="rule[' + name + ']"]' ) : null; }
	function fill( data ) {
		if ( ! form ) { return; }
		var record = form.querySelector( '[name="record_id"]' );
		var nonce = form.querySelector( '[name="_wpnonce"]' );
		if ( record ) { record.value = data.id || 0; }
		if ( nonce && data.nonce ) { nonce.value = data.nonce; }
		fields.forEach( function ( name ) {
			var el = field( name );
			if ( el && data[ name ] !== undefined && data[ name ] !== null ) { el.value = data[ name ]; }
		} );
		if ( title ) { title.textContent = data.id ? 'Edit Conditional Rule' : 'Add Conditional Rule'; }
		if ( submit ) { submit.value = data.id ? 'Save Rule' : 'Add Rule'; }
	}
	function open( trigger ) {
		lastFocus = trigger || document.activeElement;
		backdrop.hidden = false;
		modal.hidden = false;
		document.body.classList.add( 'esm-type-modal-open' );
		var first = field( 'question_id' );
		if ( first ) { first.focus(); }
	}
	function close() {
		backdrop.hidden = true;
		modal.hidden = true;
		document.body.classList.remove( 'esm-type-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	function closeDelete() {
		if ( deleteBackdrop ) { deleteBackdrop.hidden = true; }
		pendingForm = null;
		document.body.classList.remove( 'esm-type-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	document.addEventListener( 'click', function ( event ) {
		var add = event.target.closest( '[data-esm-rule-add]' );
		if ( add ) {
			event.preventDefault();
			fill( { id: 0, nonce: add.getAttribute( 'data-nonce' ) || '', rule_type: 'show', source_field: '', comparison_value: '', logic: 'and' } );
			open( add );
			return;
		}
		var edit = event.target.closest( '[data-esm-rule-edit]' );
		if ( edit ) {
			event.preventDefault();
			try { fill( JSON.parse( edit.getAttribute( 'data-esm-rule-edit' ) ) ); } catch ( e ) { return; }
			open( edit );
			return;
		}
		var del = event.target.closest( '[data-esm-rule-delete]' );
		if ( del && deleteBackdrop ) {
			event.preventDefault();
			pendingForm = del.closest( 'form' );
			lastFocus = del;
			var text = document.getElementById( 'esm-rule-delete-text' );
			if ( text ) { text.textContent = 'Delete conditional rule for “' + ( del.getAttribute( 'data-name' ) || '' ) + '”? This cannot be undone.'; }
			deleteBackdrop.hidden = false;
			document.body.classList.add( 'esm-type-modal-open' );
			var cancel = deleteBackdrop.querySelector( '[data-esm-rule-delete-cancel]' );
			if ( cancel ) { cancel.focus(); }
			return;
		}
		if ( event.target.closest( '[data-esm-rule-delete-cancel]' ) || event.target === deleteBackdrop ) {
			closeDelete();
			return;
		}
		if ( event.target.closest( '[data-esm-rule-close]' ) || event.target === backdrop ) {
			close();
		}
	} );
	if ( deleteBackdrop ) {
		var confirmButton = deleteBackdrop.querySelector( '[data-esm-rule-delete-confirm]' );
		if ( confirmButton ) {
			confirmButton.addEventListener( 'click', function () {
				if ( ! pendingForm ) { closeDelete(); return; }
				var pending = pendingForm;
				pendingForm = null;
				if ( pending.requestSubmit ) { pending.requestSubmit(); } else { pending.submit(); }
			} );
		}
	}
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' !== event.key ) { return; }
		if ( deleteBackdrop && ! deleteBackdrop.hidden ) { closeDelete(); }
		else if ( ! backdrop.hidden ) { close(); }
	} );
})();
