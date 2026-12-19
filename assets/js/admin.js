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

	// Help Requests delete uses an in-page modal instead of the
	// native confirm dialog (auto-dismissed by some automation).
	var helpDeleteModal = document.getElementById( 'esm-help-delete-modal' );
	if ( helpDeleteModal ) {
		var helpDeleteMessage = document.getElementById( 'esm-help-delete-modal-message' );
		var helpDeleteConfirm = helpDeleteModal.querySelector( '.esm-help-delete-confirm' );
		var pendingHelpDeleteForm = null;
		var pendingHelpDeleteButton = null;
		var helpDeleteConfirmed = false;
		var closeHelpDeleteModal = function () {
			helpDeleteModal.hidden = true;
			if ( pendingHelpDeleteButton ) { pendingHelpDeleteButton.focus(); }
			pendingHelpDeleteForm = null;
			pendingHelpDeleteButton = null;
		};
		document.addEventListener( 'click', function ( event ) {
			var opener = event.target.closest( '.esm-help-delete-open' );
			if ( opener ) {
				event.preventDefault();
				pendingHelpDeleteButton = opener;
				pendingHelpDeleteForm = opener.closest( 'form' );
				helpDeleteConfirmed = false;
				if ( helpDeleteMessage ) {
					var label = opener.getAttribute( 'data-request-label' );
					helpDeleteMessage.textContent = label ? 'Delete help request ' + label + '?' : 'Delete this help request?';
				}
				helpDeleteModal.hidden = false;
				if ( helpDeleteConfirm ) { helpDeleteConfirm.focus(); }
				return;
			}
			if ( event.target.closest( '[data-esm-help-delete-cancel]' ) ) {
				event.preventDefault();
				closeHelpDeleteModal();
			}
		} );
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && ! helpDeleteModal.hidden ) {
				closeHelpDeleteModal();
			}
		} );
		if ( helpDeleteConfirm ) {
			helpDeleteConfirm.addEventListener( 'click', function () {
				if ( ! pendingHelpDeleteForm ) { closeHelpDeleteModal(); return; }
				var form = pendingHelpDeleteForm;
				var button = pendingHelpDeleteButton;
				helpDeleteConfirmed = true;
				helpDeleteModal.hidden = true;
				pendingHelpDeleteForm = null;
				pendingHelpDeleteButton = null;
				if ( form.requestSubmit ) {
					form.requestSubmit( button );
				} else {
					var action = document.createElement( 'input' );
					action.type = 'hidden';
					action.name = 'esm_help_network_action';
					action.value = 'delete';
					form.appendChild( action );
					form.submit();
				}
			} );
		}
		document.addEventListener( 'submit', function ( event ) {
			if ( event.target.classList && event.target.classList.contains( 'esm-help-delete-form' ) && ! helpDeleteConfirmed ) {
				event.preventDefault();
			}
		} );
	}
})();

/* Native Network Sites: status + owner + Filter + search in
   one clean inline toolbar row (v1.20.67, fixed v1.20.69).
   Core puts search in its own GET form (?s=&action=blogs, which
   LiteSpeed WAF 403s) and the owner filter + Filter button in
   the separate POST list form, so saas_owner_id never reached
   the query. Everything is moved into the GET search form,
   and the hidden action=blogs input is dropped. Plain search
   terms containing e.g. "test" (?s=slicetest, ?site_q=slicetest)
   403 on LiteSpeed WAF, so the term is submitted base64url-
   encoded as site_qe (decoded server-side) and every link
   carries the encoded form. Status/owner/search/pagination
   are preserved. */
(function () {
	'use strict';
	if ( ! document.body.classList.contains( 'sites-php' ) ) { return; }
	var searchBox = document.querySelector( '.wrap .search-box' );
	if ( ! searchBox ) { return; }
	var form = searchBox.closest( 'form' );
	if ( ! form ) { return; }
	form.method = 'get';
	if ( ! form.id ) { form.id = 'esm-sites-toolbar-form'; }
	searchBox.classList.add( 'esm-sites-toolbar' );
	/* Drop WAF-triggering hidden action=blogs from the GET form. */
	form.querySelectorAll( 'input[name="action"]' ).forEach( function ( input ) { input.remove(); } );
	var params = new URLSearchParams( window.location.search );
	function encodeSearch( term ) {
		return btoa( unescape( encodeURIComponent( term ) ) ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	}
	function decodeSearch( encoded ) {
		try {
			var b64 = encoded.replace( /-/g, '+' ).replace( /_/g, '/' );
			while ( b64.length % 4 ) { b64 += '='; }
			return decodeURIComponent( escape( atob( b64 ) ) );
		} catch ( e ) { return ''; }
	}
	var searchInput = searchBox.querySelector( 'input[type="search"], input[name="s"], input[name="site_q"], input[name="site_qe"]' );
	/* Encoded carrier: visible input never submits plain text. */
	var searchHidden = document.createElement( 'input' );
	searchHidden.type = 'hidden';
	searchHidden.name = 'site_qe';
	searchHidden.setAttribute( 'form', form.id );
	searchBox.appendChild( searchHidden );
	if ( searchInput ) {
		searchInput.removeAttribute( 'name' );
		if ( params.has( 'site_qe' ) ) { searchInput.value = decodeSearch( params.get( 'site_qe' ) ); }
		else if ( params.has( 'site_q' ) ) { searchInput.value = params.get( 'site_q' ); }
		else if ( params.has( 's' ) ) { searchInput.value = params.get( 's' ); }
		if ( ! searchInput.getAttribute( 'placeholder' ) ) {
			searchInput.setAttribute( 'placeholder', 'Search sites\u2026' );
		}
		searchInput.setAttribute( 'form', form.id );
	}
	var searchButton = searchBox.querySelector( '#search-submit, input[type="submit"], button[type="submit"]' );
	if ( searchButton ) { searchButton.setAttribute( 'form', form.id ); }
	/* Owner select moves from the POST list form into this GET
	   form, so Filter/Search submit saas_owner_id. */
	var owner = document.getElementById( 'saas-owner-filter' );
	if ( owner ) {
		var ownerLabel = document.querySelector( 'label[for="saas-owner-filter"]' );
		owner.classList.add( 'esm-sites-owner-select' );
		owner.setAttribute( 'form', form.id );
		if ( ownerLabel && searchInput ) { searchBox.insertBefore( ownerLabel, searchInput ); }
		if ( searchInput ) { searchBox.insertBefore( owner, searchInput ); } else { searchBox.appendChild( owner ); }
	}
	/* Filter button inline in the same row, after owner, before
	   search. Move core's button; create one if core rendered
	   none (e.g. no owners yet). */
	var filterButton = document.getElementById( 'post-query-submit' );
	if ( ! filterButton ) {
		filterButton = document.createElement( 'input' );
		filterButton.type = 'submit';
		filterButton.id = 'post-query-submit';
		filterButton.value = 'Filter';
	}
	filterButton.type = 'submit';
	filterButton.removeAttribute( 'name' );
	filterButton.classList.add( 'button', 'esm-sites-filter-button' );
	filterButton.setAttribute( 'form', form.id );
	if ( searchInput ) { searchBox.insertBefore( filterButton, searchInput ); } else { searchBox.appendChild( filterButton ); }
	/* Status tabs become a named select at the start of the row;
	   changing it submits the whole toolbar (owner+search kept). */
	var filters = document.querySelector( '.wrap > ul.subsubsub' );
	if ( filters ) {
		var label = document.createElement( 'label' );
		label.className = 'esm-design-filter-select esm-sites-filter-select';
		var select = document.createElement( 'select' );
		select.id = 'esm-site-status-filter';
		select.name = 'saas_status';
		select.setAttribute( 'aria-label', 'Filter sites by status' );
		select.setAttribute( 'form', form.id );
		filters.querySelectorAll( 'li > a' ).forEach( function ( link ) {
			var option = document.createElement( 'option' );
			try {
				option.value = new URL( link.href ).searchParams.get( 'saas_status' ) || '';
			} catch ( e ) { option.value = ''; }
			option.textContent = link.textContent.replace( /\s+/g, ' ' ).trim();
			option.selected = link.classList.contains( 'current' );
			select.appendChild( option );
		} );
		if ( select.options.length ) {
			label.appendChild( select );
			searchBox.insertBefore( label, searchBox.firstChild );
			filters.remove();
			var clear = document.querySelector( '.wrap > br.clear' );
			if ( clear ) { clear.remove(); }
			select.addEventListener( 'change', function () {
				if ( form.requestSubmit ) { form.requestSubmit( filterButton ); } else { form.submit(); }
			} );
		}
	}
	/* Hidden duplicates left in the POST form must not override. */
	document.querySelectorAll( 'input[type="hidden"][name="saas_status"], input[type="hidden"][name="site_q"], input[type="hidden"][name="site_qe"]' ).forEach( function ( input ) {
		if ( ! searchBox.contains( input ) ) { input.remove(); }
	} );
	/* Links (pagination/status/owner): plain s/site_q ->
	   encoded site_qe, drop action=blogs (WAF). Preserve the
	   current search on pagination links core built without it. */
	var currentSearch = searchInput ? searchInput.value.trim() : '';
	document.querySelectorAll( '.wrap a[href]' ).forEach( function ( link ) {
		try {
			var url = new URL( link.href );
			if ( ! /\/sites\.php$/.test( url.pathname ) ) { return; }
			var changed = false;
			var plain = url.searchParams.get( 'site_q' ) || url.searchParams.get( 's' );
			if ( plain && ! url.searchParams.has( 'site_qe' ) ) {
				url.searchParams.set( 'site_qe', encodeSearch( plain ) );
				changed = true;
			}
			[ 's', 'site_q' ].forEach( function ( key ) {
				if ( url.searchParams.has( key ) ) { url.searchParams.delete( key ); changed = true; }
			} );
			if ( currentSearch && ! url.searchParams.has( 'site_qe' )
				&& ( url.searchParams.has( 'paged' ) || link.closest( '.tablenav-pages' ) ) ) {
				url.searchParams.set( 'site_qe', encodeSearch( currentSearch ) );
				changed = true;
			}
			if ( 'blogs' === url.searchParams.get( 'action' ) ) { url.searchParams.delete( 'action' ); changed = true; }
			if ( changed ) { link.href = url.toString(); }
		} catch ( e ) { /* leave link as-is */ }
	} );
	/* Clean URL: omit empty status/owner/search; encode term. */
	form.addEventListener( 'submit', function () {
		[ [ 'esm-site-status-filter', '' ], [ 'saas-owner-filter', '0' ] ].forEach( function ( pair ) {
			var el = document.getElementById( pair[0] );
			if ( el && el.value === pair[1] ) { el.removeAttribute( 'name' ); }
		} );
		var term = searchInput ? searchInput.value.trim() : '';
		if ( term ) {
			searchHidden.name = 'site_qe';
			searchHidden.value = encodeSearch( term );
		} else {
			searchHidden.removeAttribute( 'name' );
		}
	} );
})();

/* Native Network Sites compact dates (v1.20.72): core renders
   Last Updated / Registered with full date + time, which makes
   those columns wide and rows tall. Shorten to e.g. Dec 15, 2026
   (full value kept as the cell title). Sorting is server-side
   and untouched. */
(function () {
	'use strict';
	if ( ! document.body.classList.contains( 'sites-php' ) ) { return; }
	var months = [ 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ];
	document.querySelectorAll( '.wp-list-table td.column-lastupdated, .wp-list-table td.column-registered' ).forEach( function ( cell ) {
		var text = cell.textContent.replace( /\s+/g, ' ' ).trim();
		var match = text.match( /^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})\b/ )
			|| text.match( /^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/ );
		if ( ! match ) { return; }
		var year, month, day;
		if ( 4 === match[1].length ) { year = +match[1]; month = +match[2]; day = +match[3]; }
		else { month = +match[1]; day = +match[2]; year = +match[3]; }
		if ( month < 1 || month > 12 || day < 1 || day > 31 ) { return; }
		cell.title = text;
		cell.textContent = months[ month - 1 ] + ' ' + day + ', ' + year;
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

/* Shared admin design layout (v1.19.0): same hero / toolbar /
   table / popup pattern as Website Types + Onboarding Questions,
   applied to all remaining SaaS Manager admin pages. Existing
   forms, actions and nonces are moved/fetched as-is — never rebuilt. */
(function () {
	'use strict';
	var wraps = document.querySelectorAll(
		'.wrap.esm-design-page,.wrap.esm-plans,.wrap.esm-plan-form,.wrap.esm-subscriptions,' +
		'.wrap.esm-payments,.wrap.esm-invoices,.wrap.esm-coupons,.wrap.esm-websites,' +
		'.wrap.esm-customers,.wrap.esm-dashboard,.wrap.esm-onboarding'
	);
	if ( ! wraps.length ) { return; }

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) { node.className = className; }
		if ( text !== undefined ) { node.textContent = text; }
		return node;
	}

	/* ---- Modal shell (one per page, reused) ---- */
	var backdrop = null, modalTitle = null, modalBody = null, lastFocus = null;
	function ensureModal() {
		if ( backdrop ) { return; }
		backdrop = el( 'div', 'esm-design-backdrop' );
		backdrop.hidden = true;
		var modal = el( 'section', 'esm-design-modal' );
		modal.setAttribute( 'role', 'dialog' );
		modal.setAttribute( 'aria-modal', 'true' );
		var head = el( 'div', 'esm-design-modal-head' );
		head.appendChild( el( 'span', 'esm-design-modal-icon', '+' ) );
		modalTitle = el( 'h2', '', '' );
		head.appendChild( modalTitle );
		var close = el( 'button', 'esm-design-modal-close', '×' );
		close.type = 'button';
		close.setAttribute( 'aria-label', 'Close' );
		close.addEventListener( 'click', closeModal );
		head.appendChild( close );
		modalBody = el( 'div', 'esm-design-modal-body' );
		var foot = el( 'div', 'esm-design-modal-foot' );
		var cancel = el( 'button', 'button', 'Cancel' );
		cancel.type = 'button';
		cancel.addEventListener( 'click', closeModal );
		foot.appendChild( cancel );
		modal.appendChild( head );
		modal.appendChild( modalBody );
		modal.appendChild( foot );
		backdrop.appendChild( modal );
		backdrop.addEventListener( 'click', function ( event ) {
			if ( event.target === backdrop ) { closeModal(); }
		} );
		document.body.appendChild( backdrop );
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && backdrop && ! backdrop.hidden ) { closeModal(); }
		} );
	}
	function openModal( title, contentNodes, trigger ) {
		ensureModal();
		lastFocus = trigger || document.activeElement;
		modalTitle.textContent = title;
		modalBody.innerHTML = '';
		contentNodes.forEach( function ( node ) { modalBody.appendChild( node ); } );
		groupFormSections( modalBody );
		backdrop.hidden = false;
		document.body.classList.add( 'esm-design-modal-open' );
		var first = modalBody.querySelector( 'input:not([type=hidden]),select,textarea' );
		if ( first ) { first.focus(); }
	}
	function closeModal() {
		if ( ! backdrop ) { return; }
		backdrop.hidden = true;
		document.body.classList.remove( 'esm-design-modal-open' );
		/* Return moved popup sections to their hidden home. */
		modalBody.querySelectorAll( '[data-esm-design-home]' ).forEach( function ( node ) {
			var home = document.getElementById( node.getAttribute( 'data-esm-design-home' ) );
			if ( home ) { home.appendChild( node ); }
		} );
		modalBody.innerHTML = '';
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}

	/* ---- Delete confirm modal ---- */
	var deleteBackdrop = null, pendingForm = null, pendingSubmitter = null;
	function ensureDeleteModal() {
		if ( deleteBackdrop ) { return; }
		deleteBackdrop = el( 'div', 'esm-design-backdrop esm-design-delete-backdrop' );
		deleteBackdrop.hidden = true;
		var modal = el( 'section', 'esm-design-modal esm-design-delete-modal' );
		modal.setAttribute( 'role', 'alertdialog' );
		modal.setAttribute( 'aria-modal', 'true' );
		var icon = el( 'div', 'esm-type-delete-icon', '!' );
		var title = el( 'h2', '', 'Delete?' );
		var text = el( 'p', 'esm-design-delete-text', '' );
		var actions = el( 'div', 'esm-design-delete-actions' );
		var cancel = el( 'button', 'button', 'Cancel' );
		cancel.type = 'button';
		var confirm = el( 'button', 'button esm-design-delete-confirm', 'Delete' );
		confirm.type = 'button';
		actions.appendChild( cancel );
		actions.appendChild( confirm );
		modal.appendChild( icon );
		modal.appendChild( title );
		modal.appendChild( text );
		modal.appendChild( actions );
		deleteBackdrop.appendChild( modal );
		cancel.addEventListener( 'click', closeDelete );
		deleteBackdrop.addEventListener( 'click', function ( event ) {
			if ( event.target === deleteBackdrop ) { closeDelete(); }
		} );
		confirm.addEventListener( 'click', function () {
			var form = pendingForm, submitter = pendingSubmitter;
			pendingForm = null; pendingSubmitter = null;
			deleteBackdrop.hidden = true;
			document.body.classList.remove( 'esm-design-modal-open' );
			if ( ! form ) { return; }
			form.removeAttribute( 'onsubmit' );
			if ( form.requestSubmit ) {
				try { form.requestSubmit( submitter || undefined ); return; } catch ( e ) { /* fall through */ }
			}
			form.submit();
		} );
		document.body.appendChild( deleteBackdrop );
	}
	function closeDelete() {
		if ( deleteBackdrop ) { deleteBackdrop.hidden = true; }
		pendingForm = null; pendingSubmitter = null;
		document.body.classList.remove( 'esm-design-modal-open' );
		if ( lastFocus && lastFocus.focus ) { lastFocus.focus(); }
	}
	document.addEventListener( 'click', function ( event ) {
		var trigger = event.target.closest( '[data-confirm]' );
		if ( ! trigger ) {
			var candidate = event.target.closest( 'button[type=submit],input[type=submit]' );
			if ( candidate && /^\s*Delete\b/i.test( candidate.textContent || candidate.value || '' )
				&& candidate.closest( '.wrap.esm-design-page,.wrap.esm-plans,.wrap.esm-coupons,.wrap.esm-websites,.wrap.esm-customers' ) ) {
				trigger = candidate;
			}
		}
		if ( ! trigger ) { return; }
		var form = trigger.closest( 'form' );
		if ( ! form ) { return; }
		event.preventDefault();
		event.stopPropagation();
		ensureDeleteModal();
		lastFocus = trigger;
		pendingForm = form;
		pendingSubmitter = trigger;
		var message = trigger.getAttribute( 'data-confirm' )
			|| 'Delete this item? This cannot be undone.';
		deleteBackdrop.querySelector( '.esm-design-delete-text' ).textContent = message;
		deleteBackdrop.hidden = false;
		document.body.classList.add( 'esm-design-modal-open' );
		var cancel = deleteBackdrop.querySelector( '.esm-design-delete-actions .button' );
		if ( cancel ) { cancel.focus(); }
	}, true );

	/* ---- Grouped form cards: wrap each h2 section ---- */
	function groupFormSections( root ) {
		Array.prototype.slice.call( root.querySelectorAll( ':scope > h2, :scope > form > h2' ) ).forEach( function ( heading ) {
			if ( heading.closest( '.esm-design-form-card' ) ) { return; }
			var card = el( 'section', 'esm-design-form-card' );
			heading.parentNode.insertBefore( card, heading );
			card.appendChild( heading );
			var next = card.nextSibling;
			while ( next && ! ( 1 === next.nodeType && 'H2' === next.tagName ) ) {
				var move = next;
				next = next.nextSibling;
				if ( 1 === move.nodeType && move.classList && move.classList.contains( 'submit' ) ) { break; }
				card.appendChild( move );
			}
		} );
	}

	/* ---- Table search + pagination (12/page) ---- */
	function enhanceTable( table, noun ) {
		if ( table.getAttribute( 'data-esm-design-enhanced' ) ) { return; }
		table.setAttribute( 'data-esm-design-enhanced', '1' );
		table.classList.add( 'esm-design-table' );
		table.classList.remove( 'wp-list-table', 'fixed' );
		var wrap = el( 'div', 'esm-design-table-wrap' );
		table.parentNode.insertBefore( wrap, table );
		wrap.appendChild( table );
		var toolbar = el( 'div', 'esm-design-toolbar' );
		var searchLabel = el( 'label', 'esm-design-search' );
		var search = document.createElement( 'input' );
		search.type = 'search';
		search.placeholder = 'Search ' + noun + '…';
		search.setAttribute( 'aria-label', 'Search ' + noun );
		searchLabel.appendChild( search );
		var count = el( 'span', 'esm-design-count', '' );
		toolbar.appendChild( searchLabel );
		toolbar.appendChild( count );
		wrap.parentNode.insertBefore( toolbar, wrap );
		var empty = el( 'div', 'esm-design-empty', 'No ' + noun + ' match your search.' );
		empty.hidden = true;
		wrap.parentNode.insertBefore( empty, wrap.nextSibling );
		var pagination = el( 'nav', 'esm-design-pagination' );
		pagination.setAttribute( 'aria-label', noun + ' pagination' );
		empty.parentNode.insertBefore( pagination, empty.nextSibling );

		var bodyRows = Array.prototype.slice.call( table.querySelectorAll( 'tbody > tr' ) );
		var rows = bodyRows.filter( function ( row ) {
			return ! row.querySelector( 'td[colspan]' ) || row.children.length > 1;
		} );
		var emptyRow = rows.length ? null : ( bodyRows[0] || null );
		var perPage = 12, page = 1;
		function pageButton( label, target, options ) {
			var button = el( 'button', 'esm-types-page-button' + ( options && options.current ? ' is-current' : '' ), label );
			button.type = 'button';
			if ( options && options.label ) { button.setAttribute( 'aria-label', options.label ); }
			if ( options && options.current ) { button.setAttribute( 'aria-current', 'page' ); }
			if ( options && options.disabled ) { button.disabled = true; }
			button.addEventListener( 'click', function () {
				page = target;
				apply();
				toolbar.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			} );
			return button;
		}
		function apply() {
			var q = search.value.trim().toLowerCase();
			var matches = rows.filter( function ( row ) {
				return ! q || row.textContent.toLowerCase().indexOf( q ) !== -1;
			} );
			var totalPages = Math.max( 1, Math.ceil( matches.length / perPage ) );
			if ( page > totalPages ) { page = totalPages; }
			if ( page < 1 ) { page = 1; }
			var start = ( page - 1 ) * perPage;
			var visible = matches.slice( start, start + perPage );
			rows.forEach( function ( row ) { row.hidden = visible.indexOf( row ) === -1; } );
			if ( emptyRow ) { emptyRow.hidden = matches.length !== 0 || !! q; }
			empty.hidden = ! ( q && matches.length === 0 );
			count.textContent = matches.length
				? 'Showing ' + ( start + 1 ) + '–' + ( start + visible.length ) + ' of ' + matches.length + ' ' + noun
				: '0 of ' + rows.length + ' ' + noun;
			pagination.innerHTML = '';
			pagination.hidden = totalPages <= 1;
			if ( totalPages > 1 ) {
				pagination.appendChild( pageButton( '‹ Prev', page - 1, { disabled: page <= 1, label: 'Previous page' } ) );
				var previous = 0;
				for ( var i = 1; i <= totalPages; i++ ) {
					if ( 1 !== i && totalPages !== i && Math.abs( i - page ) > 1 ) { continue; }
					if ( previous && i - previous > 1 ) {
						var ellipsis = el( 'span', 'esm-types-page-ellipsis', '…' );
						ellipsis.setAttribute( 'aria-hidden', 'true' );
						pagination.appendChild( ellipsis );
					}
					pagination.appendChild( pageButton( String( i ), i, { current: i === page, label: 'Page ' + i } ) );
					previous = i;
				}
				pagination.appendChild( pageButton( 'Next ›', page + 1, { disabled: page >= totalPages, label: 'Next page' } ) );
			}
		}
		search.addEventListener( 'input', function () { page = 1; apply(); } );
		apply();
	}

	/* ---- Fetch a same-page form/detail into the popup ---- */
	function fetchIntoModal( url, fallbackTitle, trigger ) {
		trigger.setAttribute( 'aria-busy', 'true' );
		fetch( url, { credentials: 'same-origin' } )
			.then( function ( response ) { return response.text(); } )
			.then( function ( html ) {
				var doc = new DOMParser().parseFromString( html, 'text/html' );
				/* Plans create/edit renders inside the Subscriptions
				   tab wrap (v1.20.112): the popup gets the plan form
				   itself, not the whole tab page around it. */
				var source = doc.querySelector( '.wrap.esm-plan-form' ) || doc.querySelector( '.wrap' );
				if ( ! source ) { window.location.href = url; return; }
				var heading = source.querySelector( 'h1' ) || source.querySelector( ':scope > h2' );
				var title = heading ? heading.textContent.trim() : fallbackTitle;
				if ( heading ) { heading.remove(); }
				source.querySelectorAll( '.notice, hr.wp-header-end' ).forEach( function ( node ) { node.remove(); } );
				var children = Array.prototype.slice.call( source.childNodes ).filter( function ( node ) {
					return 1 === node.nodeType;
				} );
				/* List+form pages (Coupons, Add Website): popup gets only
				   the form section, not the whole list again. */
				var formHeading = children.filter( function ( node ) {
					return 'H2' === node.tagName && /^(Create|Edit|Add|Record)/i.test( node.textContent.trim() );
				} )[0];
				if ( formHeading && children.some( function ( node ) { return 'TABLE' === node.tagName; } ) ) {
					children = children.slice( children.indexOf( formHeading ) );
					title = formHeading.textContent.trim();
				}
				var nodes = children.map( function ( node ) { return document.importNode( node, true ); } );
				/* Detail tables inside the popup get the same table design. */
				openModal( title, nodes, trigger );
				modalBody.querySelectorAll( 'table.wp-list-table' ).forEach( function ( table ) {
					table.classList.add( 'esm-design-table' );
					table.classList.remove( 'wp-list-table', 'fixed' );
					var wrap = el( 'div', 'esm-design-table-wrap' );
					table.parentNode.insertBefore( wrap, table );
					wrap.appendChild( table );
				} );
				groupFormSections( modalBody );
			} )
			.catch( function () { window.location.href = url; } )
			.finally( function () { trigger.removeAttribute( 'aria-busy' ); } );
	}

	/* ---- Per-page transform ---- */
	wraps.forEach( function ( wrap ) {
		if ( wrap.querySelector( ':scope > .esm-types-hero' ) ) { return; } /* already designed */
		wrap.classList.add( 'esm-design-page' );
		var h1 = wrap.querySelector( ':scope > h1' );
		if ( ! h1 ) { return; }
		var titleAction = h1.querySelector( '.page-title-action' ) || wrap.querySelector( ':scope > .page-title-action' );
		var description = null;
		var sibling = h1.nextElementSibling;
		/* Skip notices, the title action and the header rule: the
		   intro paragraph can sit after any of them (Plans page). */
		while ( sibling && ( sibling.classList.contains( 'notice' ) || sibling.classList.contains( 'page-title-action' ) || 'HR' === sibling.tagName ) ) { sibling = sibling.nextElementSibling; }
		if ( sibling && 'P' === sibling.tagName && sibling.classList.contains( 'description' ) ) {
			description = sibling;
		}
		var hero = el( 'div', 'esm-design-hero' );
		var main = el( 'div', 'esm-design-hero-main' );
		var actions = el( 'div', 'esm-design-hero-actions' );
		wrap.insertBefore( hero, h1 );
		main.appendChild( h1 );
		if ( description ) { description.remove(); } /* no intro text in hero (v1.19.1) */
		hero.appendChild( main );
		hero.appendChild( actions );
		wrap.querySelectorAll( ':scope > hr.wp-header-end' ).forEach( function ( node ) { node.remove(); } );

		/* Status filter links become pill tabs. */
		var filters = wrap.querySelector( ':scope > ul.subsubsub' );
		if ( filters ) {
			filters.classList.add( 'esm-design-filters' );
			filters.querySelectorAll( 'li' ).forEach( function ( li ) {
				li.childNodes.forEach( function ( node ) {
					if ( 3 === node.nodeType ) { node.textContent = node.textContent.replace( /\|/g, '' ); }
				} );
			} );
			var clear = filters.nextElementSibling;
			if ( clear && clear.classList.contains( 'clear' ) ) { clear.remove(); }
		}

		/* Popup form sections below the list (create/record/settings). */
		var popupSections = [];
		Array.prototype.slice.call( wrap.querySelectorAll( ':scope > h2' ) ).forEach( function ( heading ) {
			var text = heading.textContent.trim();
			if ( ! /^(Create|Edit|Add|Record|Stripe Settings)/i.test( text ) ) { return; }
			var nodes = [ heading ];
			var next = heading.nextElementSibling;
			while ( next && 'H2' !== next.tagName ) {
				nodes.push( next );
				next = next.nextElementSibling;
			}
			if ( ! nodes.some( function ( node ) { return node.querySelector && node.querySelector( 'form' ) || 'FORM' === node.tagName; } ) ) { return; }
			var home = el( 'div', '' );
			home.hidden = true;
			home.id = 'esm-design-home-' + Math.random().toString( 36 ).slice( 2, 9 );
			heading.parentNode.insertBefore( home, heading );
			nodes.forEach( function ( node ) {
				node.setAttribute( 'data-esm-design-home', home.id );
				home.appendChild( node );
			} );
			popupSections.push( { title: text, nodes: nodes } );
		} );

		var addLabel = wrap.getAttribute( 'data-esm-add-label' );
		popupSections.forEach( function ( section, index ) {
			var label = section.title
				.replace( /^Create\s+/i, '+ ' )
				.replace( /^Record Manual\s+/i, '+ ' )
				.replace( /^Add\s+/i, '+ ' )
				.replace( /^Edit\s+/i, '+ ' );
			if ( 0 === index && addLabel ) { label = addLabel; }
			var button = el( 'a', 'button button-primary button-small esm-design-add' + ( index ? ' is-secondary' : '' ), label );
			button.href = '#';
			button.setAttribute( 'aria-label', section.title );
			button.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				openModal( section.title, section.nodes, button );
			} );
			actions.appendChild( button );
		} );

		/* Existing title action (Create Plan / Add Website) opens popup. */
		if ( titleAction ) {
			var actionLabel = addLabel || ( '+ ' + titleAction.textContent.trim().replace( /^(Create|Add)\s+/i, '' ) );
			var addButton = el( 'a', 'button button-primary button-small esm-design-add', actionLabel );
			addButton.href = titleAction.href;
			addButton.setAttribute( 'aria-label', titleAction.textContent.trim() );
			addButton.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				fetchIntoModal( titleAction.href, titleAction.textContent.trim(), addButton );
			} );
			actions.insertBefore( addButton, actions.firstChild );
			titleAction.remove();
		}

		/* Server-rendered add links (placeholder pages). */
		wrap.querySelectorAll( '[data-esm-design-add-link]' ).forEach( function ( link ) {
			link.classList.add( 'button', 'button-primary', 'button-small', 'esm-design-add' );
			actions.appendChild( link );
		} );
		wrap.querySelectorAll( '[data-esm-design-popup]' ).forEach( function ( trigger ) {
			trigger.classList.add( 'button', 'button-primary', 'button-small', 'esm-design-add' );
			actions.appendChild( trigger );
			trigger.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				var target = document.getElementById( trigger.getAttribute( 'data-esm-design-popup' ) );
				if ( target ) {
					openModal( trigger.getAttribute( 'data-esm-design-title' ) || trigger.textContent.trim(),
						Array.prototype.slice.call( target.childNodes ).filter( function ( n ) { return 1 === n.nodeType; } ),
						trigger );
				}
			} );
		} );

		/* Edit/detail links open in the popup (form fetched with nonce). */
		wrap.querySelectorAll( 'table a[href*="action=edit"]:not([data-esm-no-popup]), table a[href*="coupon_id="]:not([data-esm-no-popup]), table a[href*="subscription_id="]:not([data-esm-no-popup]), table a[href*="invoice_id="]:not([data-esm-no-popup]), table a[href*="template_id="]:not([data-esm-no-popup]), table a[href*="view=detail"]:not([data-esm-no-popup])' )
			.forEach( function ( link ) {
				link.addEventListener( 'click', function ( event ) {
					event.preventDefault();
					fetchIntoModal( link.href, link.textContent.trim(), link );
				} );
			} );

		/* Main list table(s): search + pagination. Detail/form tables skip. */
		var noun = wrap.getAttribute( 'data-esm-noun' ) || 'items';
		wrap.querySelectorAll( ':scope > table.wp-list-table, :scope > .esm-design-table-wrap > table, :scope > table.esm-design-table' )
			.forEach( function ( table, index ) {
				enhanceTable( table, 0 === index ? noun : 'items' );
			} );

		/* Filter select dropdown(s) sit inline with the search
		   (same toolbar row), replacing the tab rows. Logs keeps
		   its dropdown in its server toolbar beside its search. */
		var toolbar = wrap.querySelector( ':scope > .esm-design-toolbar:not(.esm-logs-toolbar)' ) || wrap.querySelector( ':scope > .esm-design-toolbar' );
		var filterSelects = Array.prototype.slice.call( wrap.querySelectorAll( ':scope > .esm-design-filter-select' ) );
		if ( toolbar ) {
			filterSelects.slice().reverse().forEach( function ( filterSelect ) {
				toolbar.insertBefore( filterSelect, toolbar.firstChild );
			} );
		}
		wrap.querySelectorAll( '.esm-design-filter-select select' ).forEach( function ( select ) {
			select.addEventListener( 'change', function () {
				if ( this.value ) { window.location.href = this.value; }
			} );
		} );

		/* Server search box duplicates the toolbar search. */
		wrap.querySelectorAll( ':scope > form .search-box' ).forEach( function ( node ) {
			var form = node.closest( 'form' );
			if ( form ) { form.remove(); }
		} );

		/* Remaining page forms (settings/defaults/detail) grouped cards. */
		groupFormSections( wrap );
		wrap.querySelectorAll( ':scope > form' ).forEach( function ( form ) {
			if ( ! form.querySelector( 'table.wp-list-table' ) ) {
				form.classList.add( 'esm-design-form-card' );
			}
		} );

		/* Email template preview: subject/body update as you type. */
	(function () {
		var frame = document.getElementById( 'esm-template-preview' );
		var subject = document.getElementById( 'esm-template-subject' );
		var body = document.getElementById( 'esm-template-body' );
		if ( ! frame || ! subject || ! body ) { return; }
		function update() {
			var doc = frame.contentDocument;
			if ( ! doc ) { return; }
			var heading = doc.querySelector( '[data-esm-preview-subject]' );
			if ( heading && subject.value.trim() ) { heading.textContent = subject.value; }
			var content = doc.querySelector( '[data-esm-preview-body]' );
			if ( content && body.value.trim() ) {
				content.innerHTML = '';
				body.value.trim().split( /\n\s*\n/ ).forEach( function ( paragraph ) {
					var p = doc.createElement( 'p' );
					p.setAttribute( 'style', 'margin:0 0 16px;font-size:15px;line-height:1.65;color:#24304d;white-space:pre-line;' );
					p.textContent = paragraph.trim();
					content.appendChild( p );
				} );
			}
		}
		subject.addEventListener( 'input', update );
		body.addEventListener( 'input', update );
	})();

	/* Tables start at the first column (not scrolled sideways). */
		wrap.querySelectorAll( '.esm-design-table-wrap, .esm-types-table-wrap' ).forEach( function ( scroller ) { scroller.scrollLeft = 0; } );
		window.requestAnimationFrame( function () {
			wrap.querySelectorAll( '.esm-design-table-wrap, .esm-types-table-wrap' ).forEach( function ( scroller ) { scroller.scrollLeft = 0; } );
		} );

		/* Editing via direct URL auto-opens its popup. */
		if ( /[?&](coupon_id|question_id|template_id)=\d+/.test( window.location.search ) && popupSections.length ) {
			openModal( popupSections[0].title, popupSections[0].nodes, null );
		}
	} );
})();

/* Plan settings tabs (v1.20.105): General, Pricing, Resource
   Limits, Features, Themes, Plugins and Delete each get their
   own tab. Pricing (v1.20.106) has one subtab per billing cycle
   (Free, Monthly, Quarterly, Six months, Yearly, One-time) with
   an On/Off badge that follows its enable checkbox. All editable
   sections stay in the one save form, so switching tabs or
   subtabs never loses entered values and Save Plan Settings
   (always visible below the panels) saves everything. Deep
   links: #plan-pricing and #plan-pricing-monthly. Without JS
   every panel stays visible. */
(function () {
	'use strict';
	var wrap = document.querySelector( '.wrap.esm-plan-form' );
	if ( ! wrap ) { return; }
	var tabs = Array.prototype.slice.call( wrap.querySelectorAll( '[data-esm-plan-tab]' ) );
	var panels = Array.prototype.slice.call( wrap.querySelectorAll( '[data-esm-plan-panel]' ) );
	if ( ! tabs.length || ! panels.length ) { return; }
	var subtabs = Array.prototype.slice.call( wrap.querySelectorAll( '[data-esm-price-subtab]' ) );
	var subpanels = Array.prototype.slice.call( wrap.querySelectorAll( '[data-esm-price-panel]' ) );
	var currentCycle = '';
	subtabs.forEach( function ( subtab ) {
		if ( subtab.classList.contains( 'is-active' ) ) {
			currentCycle = subtab.getAttribute( 'data-esm-price-subtab' );
		}
	} );
	if ( ! currentCycle && subtabs.length ) {
		currentCycle = subtabs[0].getAttribute( 'data-esm-price-subtab' );
	}

	function cycleExists( cycle ) {
		return subtabs.some( function ( subtab ) {
			return subtab.getAttribute( 'data-esm-price-subtab' ) === cycle;
		} );
	}

	/* Returns { tab, cycle }: cycle only for the Pricing tab. */
	function locationTarget() {
		var raw = window.location.hash.replace( /^#/, '' );
		if ( 0 === raw.indexOf( 'plan-' ) ) { raw = raw.slice( 5 ); }
		else if ( 0 === raw.indexOf( 'esm-plan-panel-' ) ) { raw = raw.slice( 15 ); }
		else if ( 0 === raw.indexOf( 'esm-price-panel-' ) ) { raw = 'pricing-' + raw.slice( 16 ); }
		else { raw = new URLSearchParams( window.location.search ).get( 'plan_tab' ) || ''; }
		if ( 0 === raw.indexOf( 'pricing-' ) && cycleExists( raw.slice( 8 ) ) ) {
			return { tab: 'pricing', cycle: raw.slice( 8 ) };
		}
		return { tab: raw, cycle: '' };
	}

	function setHash( key ) {
		if ( window.history && window.history.replaceState ) {
			var hash = '#plan-' + key;
			if ( 'pricing' === key && currentCycle ) { hash += '-' + currentCycle; }
			window.history.replaceState( null, '', hash );
		}
	}

	function activateCycle( cycle, focusTab, updateHash, scrollTab ) {
		if ( ! subtabs.length ) { return currentCycle; }
		if ( ! cycleExists( cycle ) ) { cycle = currentCycle; }
		currentCycle = cycle;
		subtabs.forEach( function ( subtab ) {
			var active = subtab.getAttribute( 'data-esm-price-subtab' ) === cycle;
			subtab.classList.toggle( 'is-active', active );
			subtab.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			subtab.tabIndex = active ? 0 : -1;
			if ( active ) {
				if ( focusTab ) { subtab.focus(); }
				if ( scrollTab && subtab.scrollIntoView ) {
					subtab.scrollIntoView( { block: 'nearest', inline: 'nearest' } );
				}
			}
		} );
		subpanels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-esm-price-panel' ) !== cycle;
		} );
		if ( updateHash ) { setHash( 'pricing' ); }
		return cycle;
	}

	function activate( key, focusTab, updateHash, scrollTab, cycle ) {
		var found = tabs.some( function ( tab ) {
			return tab.getAttribute( 'data-esm-plan-tab' ) === key;
		} );
		if ( ! found ) { key = tabs[0].getAttribute( 'data-esm-plan-tab' ); }
		tabs.forEach( function ( tab ) {
			var active = tab.getAttribute( 'data-esm-plan-tab' ) === key;
			tab.classList.toggle( 'is-active', active );
			tab.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			tab.tabIndex = active ? 0 : -1;
			if ( active ) {
				if ( focusTab ) { tab.focus(); }
				if ( scrollTab && tab.scrollIntoView ) {
					tab.scrollIntoView( { block: 'nearest', inline: 'nearest' } );
				}
			}
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-esm-plan-panel' ) !== key;
		} );
		if ( 'pricing' === key ) { activateCycle( cycle || currentCycle, false, false, false ); }
		if ( updateHash ) { setHash( key ); }
		return key;
	}

	function arrowTarget( list, index, event ) {
		if ( 'ArrowRight' === event.key ) { return list[( index + 1 ) % list.length]; }
		if ( 'ArrowLeft' === event.key ) { return list[( index - 1 + list.length ) % list.length]; }
		if ( 'Home' === event.key ) { return list[0]; }
		if ( 'End' === event.key ) { return list[list.length - 1]; }
		return null;
	}

	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function () {
			activate( tab.getAttribute( 'data-esm-plan-tab' ), false, true, true );
		} );
		tab.addEventListener( 'keydown', function ( event ) {
			var target = arrowTarget( tabs, index, event );
			if ( ! target ) { return; }
			event.preventDefault();
			activate( target.getAttribute( 'data-esm-plan-tab' ), true, true, true );
		} );
	} );

	subtabs.forEach( function ( subtab, index ) {
		subtab.addEventListener( 'click', function () {
			activateCycle( subtab.getAttribute( 'data-esm-price-subtab' ), false, true, true );
		} );
		subtab.addEventListener( 'keydown', function ( event ) {
			var target = arrowTarget( subtabs, index, event );
			if ( ! target ) { return; }
			event.preventDefault();
			activateCycle( target.getAttribute( 'data-esm-price-subtab' ), true, true, true );
		} );
	} );

	/* The subtab On/Off badge follows its enable checkbox live. */
	wrap.querySelectorAll( '[data-esm-price-enabled]' ).forEach( function ( checkbox ) {
		checkbox.addEventListener( 'change', function () {
			var cycle = checkbox.getAttribute( 'data-esm-price-enabled' );
			subtabs.forEach( function ( subtab ) {
				if ( subtab.getAttribute( 'data-esm-price-subtab' ) !== cycle ) { return; }
				subtab.classList.toggle( 'is-enabled', checkbox.checked );
				var state = subtab.querySelector( '.esm-price-subtab-state' );
				var nav = subtab.closest ? subtab.closest( '.esm-price-subtabs' ) : null;
				if ( state ) {
					state.textContent = checkbox.checked
						? ( nav && nav.getAttribute( 'data-esm-on-label' ) || 'On' )
						: ( nav && nav.getAttribute( 'data-esm-off-label' ) || 'Off' );
				}
			} );
		} );
	} );

	/* A required field in a hidden tab/subtab must not block Save
	   silently: open its tab (and billing-cycle subtab) so the
	   browser can show the error. */
	wrap.addEventListener( 'invalid', function ( event ) {
		if ( ! event.target.closest ) { return; }
		var subpanel = event.target.closest( '[data-esm-price-panel]' );
		if ( subpanel && subpanel.hidden ) {
			activate( 'pricing', false, true, false, subpanel.getAttribute( 'data-esm-price-panel' ) );
			return;
		}
		var panel = event.target.closest( '[data-esm-plan-panel]' );
		if ( panel && panel.hidden ) {
			activate( panel.getAttribute( 'data-esm-plan-panel' ), false, true );
		}
	}, true );

	window.addEventListener( 'hashchange', function () {
		var target = locationTarget();
		activate( target.tab, false, false, false, target.cycle );
	} );

	wrap.classList.add( 'esm-plan-tabs-ready' );
	var initial = locationTarget();
	activate( initial.tab, false, false, false, initial.cycle );
})();

/* Plan Themes / Plugins allowed-list pickers (v1.20.178):
   installed list, checkbox select/remove, search, selected-only
   filter and pagination (10 per page) because the lists grow.
   Checkboxes stay in the one plan save form, so selections on
   other pages/tabs are kept. Without JS all rows show. */
(function () {
	'use strict';
	document.querySelectorAll( '[data-esm-allow-picker]' ).forEach( function ( picker ) {
		var rows = Array.prototype.slice.call( picker.querySelectorAll( '[data-esm-allow-row]' ) );
		var search = picker.querySelector( '[data-esm-allow-search]' );
		var selectedOnly = picker.querySelector( '[data-esm-allow-selected-only]' );
		var count = picker.querySelector( '[data-esm-allow-count]' );
		var empty = picker.querySelector( '[data-esm-allow-empty]' );
		var pager = picker.querySelector( '[data-esm-allow-pagination]' );
		var perPage = parseInt( picker.getAttribute( 'data-esm-per-page' ), 10 ) || 10;
		var page = 1;

		function checkbox( row ) { return row.querySelector( 'input[type="checkbox"]' ); }
		function filtered() {
			var q = search ? search.value.trim().toLowerCase() : '';
			return rows.filter( function ( row ) {
				if ( selectedOnly && selectedOnly.checked && ! checkbox( row ).checked ) { return false; }
				return ! q || row.getAttribute( 'data-esm-search' ).indexOf( q ) !== -1;
			} );
		}
		function pageButton( label, target, disabled, current ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'button esm-allow-page' + ( current ? ' is-current' : '' );
			btn.textContent = label;
			btn.disabled = !! disabled;
			if ( current ) { btn.setAttribute( 'aria-current', 'page' ); }
			btn.addEventListener( 'click', function () { page = target; render(); } );
			return btn;
		}
		function render() {
			var list = filtered();
			var pages = Math.max( 1, Math.ceil( list.length / perPage ) );
			if ( page > pages ) { page = pages; }
			var start = ( page - 1 ) * perPage;
			var visible = list.slice( start, start + perPage );
			rows.forEach( function ( row ) {
				row.hidden = visible.indexOf( row ) === -1;
				row.classList.toggle( 'is-selected', checkbox( row ).checked );
			} );
			if ( empty ) { empty.hidden = list.length !== 0; }
			if ( count ) {
				var selected = rows.filter( function ( row ) { return checkbox( row ).checked; } ).length;
				var noun = picker.getAttribute( 'data-esm-allow-picker' );
				count.textContent = selected + ' of ' + rows.length + ' ' + noun + ' selected' +
					( list.length ? ' · Showing ' + ( start + 1 ) + '–' + ( start + visible.length ) + ' of ' + list.length : '' );
			}
			if ( pager ) {
				pager.innerHTML = '';
				if ( pages > 1 ) {
					pager.appendChild( pageButton( '‹ Prev', page - 1, page <= 1, false ) );
					var from = Math.max( 1, Math.min( page - 2, pages - 4 ) );
					var to = Math.min( pages, from + 4 );
					for ( var i = from; i <= to; i++ ) {
						pager.appendChild( pageButton( String( i ), i, false, i === page ) );
					}
					pager.appendChild( pageButton( 'Next ›', page + 1, page >= pages, false ) );
				}
			}
		}
		if ( search ) {
			search.addEventListener( 'input', function () { page = 1; render(); } );
		}
		if ( selectedOnly ) {
			selectedOnly.addEventListener( 'change', function () { page = 1; render(); } );
		}
		rows.forEach( function ( row ) {
			checkbox( row ).addEventListener( 'change', render );
		} );
		var selectPage = picker.querySelector( '[data-esm-allow-select-page]' );
		if ( selectPage ) {
			selectPage.addEventListener( 'click', function () {
				filtered().slice( ( page - 1 ) * perPage, page * perPage ).forEach( function ( row ) {
					checkbox( row ).checked = true;
				} );
				render();
			} );
		}
		var clear = picker.querySelector( '[data-esm-allow-clear]' );
		if ( clear ) {
			clear.addEventListener( 'click', function () {
				rows.forEach( function ( row ) { checkbox( row ).checked = false; } );
				render();
			} );
		}
		picker.classList.add( 'is-ready' );
		render();
	} );
})();

/* Network Settings > Apps tab search + pagination (v1.20.183):
   same pattern as the plan Themes/Plugins pickers above. Every
   app row stays in the one save form (hidden rows still post),
   so saving from any page keeps the other apps' allowed/price
   settings. Search + page are kept across save via hidden
   fields. Without JS all rows show. */
(function () {
	'use strict';
	document.querySelectorAll( '[data-esm-apps-settings]' ).forEach( function ( wrap ) {
		var rows = Array.prototype.slice.call( wrap.querySelectorAll( '[data-esm-apps-row]' ) );
		var search = wrap.querySelector( '[data-esm-apps-search]' );
		var clear = wrap.querySelector( '[data-esm-apps-clear]' );
		var count = wrap.querySelector( '[data-esm-apps-count]' );
		var empty = wrap.querySelector( '[data-esm-apps-empty]' );
		var pager = wrap.querySelector( '[data-esm-apps-pagination]' );
		var returnQ = wrap.querySelector( '[data-esm-apps-return-q]' );
		var returnPaged = wrap.querySelector( '[data-esm-apps-return-paged]' );
		var perPage = parseInt( wrap.getAttribute( 'data-esm-per-page' ), 10 ) || 10;
		var page = parseInt( wrap.getAttribute( 'data-esm-initial-page' ), 10 ) || 1;

		function filtered() {
			var words = search ? search.value.trim().toLowerCase().split( /\s+/ ).filter( Boolean ) : [];
			if ( ! words.length ) { return rows; }
			return rows.filter( function ( row ) {
				var haystack = row.getAttribute( 'data-esm-search' ) || '';
				return words.every( function ( word ) { return haystack.indexOf( word ) !== -1; } );
			} );
		}
		function pageButton( label, target, disabled, current ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'button esm-apps-settings-page' + ( current ? ' is-current' : '' );
			btn.textContent = label;
			btn.disabled = !! disabled;
			if ( current ) { btn.setAttribute( 'aria-current', 'page' ); }
			btn.addEventListener( 'click', function () { page = target; render(); } );
			return btn;
		}
		function render() {
			var list = filtered();
			var pages = Math.max( 1, Math.ceil( list.length / perPage ) );
			if ( page > pages ) { page = pages; }
			if ( page < 1 ) { page = 1; }
			var start = ( page - 1 ) * perPage;
			var visible = list.slice( start, start + perPage );
			rows.forEach( function ( row ) {
				row.hidden = visible.indexOf( row ) === -1;
			} );
			if ( empty ) { empty.hidden = list.length !== 0; }
			if ( clear ) { clear.hidden = ! ( search && search.value.trim() ); }
			if ( count ) {
				count.textContent = list.length
					? 'Showing ' + ( start + 1 ) + '–' + ( start + visible.length ) + ' of ' + list.length + ( 1 === list.length ? ' app' : ' apps' )
					: 'No apps match your search';
			}
			if ( returnQ ) { returnQ.value = search ? search.value.trim() : ''; }
			if ( returnPaged ) { returnPaged.value = page; }
			if ( pager ) {
				pager.innerHTML = '';
				if ( pages > 1 ) {
					pager.appendChild( pageButton( '‹ Prev', page - 1, page <= 1, false ) );
					var from = Math.max( 1, Math.min( page - 2, pages - 4 ) );
					var to = Math.min( pages, from + 4 );
					for ( var i = from; i <= to; i++ ) {
						pager.appendChild( pageButton( String( i ), i, false, i === page ) );
					}
					pager.appendChild( pageButton( 'Next ›', page + 1, page >= pages, false ) );
				}
			}
		}
		if ( search ) {
			search.addEventListener( 'input', function () { page = 1; render(); } );
			/* Enter in search must not submit (save) the form. */
			search.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key ) { event.preventDefault(); }
			} );
		}
		if ( clear ) {
			clear.addEventListener( 'click', function () {
				if ( search ) { search.value = ''; search.focus(); }
				page = 1;
				render();
			} );
		}
		/* Plan column follows the price as the admin types,
		   matching StoreApps::price_label() on save. */
		rows.forEach( function ( row ) {
			var price = row.querySelector( '[data-esm-apps-price]' );
			var plan = row.querySelector( '[data-esm-apps-plan]' );
			if ( price && plan ) {
				price.addEventListener( 'input', function () {
					var value = parseFloat( price.value );
					plan.textContent = ( isNaN( value ) || value <= 0 )
						? 'Free'
						: '$' + value.toFixed( 2 ) + '/month';
				} );
			}
		} );
		wrap.classList.add( 'is-ready' );
		render();
	} );
})();
