/* Owner dashboard (v1.13.0 standalone layout).
   Jobs: toggle the sidebar on mobile; filter My Websites search.
   Logout is a plain wp_logout_url link (v1.15.4). Sections are
   server-rendered (?section=), so everything else works without JS. */
(function () {
	'use strict';


	var menuBtn = document.querySelector('[data-esm-menu-toggle]');
	var sidebar = document.querySelector('[data-esm-sidebar]');
	if (menuBtn && sidebar) {
		menuBtn.addEventListener('click', function () {
			var open = sidebar.classList.toggle('is-open');
			menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
	}

	var search = document.querySelector('[data-esm-website-search]');
	if (search) {
		search.addEventListener('input', function () {
			var q = search.value.trim().toLowerCase();
			var visible = 0;
			Array.prototype.forEach.call(document.querySelectorAll('[data-esm-website-row]'), function (row) {
				var match = !q || (row.getAttribute('data-search') || '').indexOf(q) !== -1;
				row.style.display = match ? '' : 'none';
				if (match) { visible++; }
			});
			var none = document.querySelector('[data-esm-website-none]');
			if (none) { none.hidden = visible > 0; }
		});
	}

})();
