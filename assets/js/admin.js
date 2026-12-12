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
