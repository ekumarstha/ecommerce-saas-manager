/* Owner dashboard (v1.13.0 standalone layout).
   Jobs: slide the sidebar drawer in/out on mobile (v1.15.11 —
   left/right drawer, never drop-down); filter My Websites search.
   Logout is a plain wp_logout_url link (v1.15.4). Sections are
   server-rendered (?section=), so everything else works without JS. */
(function () {
	'use strict';

	var menuBtn = document.querySelector('[data-esm-menu-toggle]');
	var sidebar = document.querySelector('[data-esm-sidebar]');
	var backdrop = document.querySelector('[data-esm-backdrop]');
	var closeBtn = document.querySelector('[data-esm-menu-close]');
	if (menuBtn && sidebar) {
		var isOpen = function () { return sidebar.classList.contains('is-open'); };
		var setOpen = function (open) {
			if (open === isOpen()) { return; }
			sidebar.classList.toggle('is-open', open);
			if (backdrop) { backdrop.classList.toggle('is-open', open); }
			document.body.classList.toggle('esm-dash-no-scroll', open);
			menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (open && closeBtn) { closeBtn.focus(); }
			if (!open) { menuBtn.focus(); }
		};

		menuBtn.addEventListener('click', function () { setOpen(!isOpen()); });
		if (backdrop) {
			backdrop.addEventListener('click', function () { setOpen(false); });
		}
		if (closeBtn) {
			closeBtn.addEventListener('click', function () { setOpen(false); });
		}
		Array.prototype.forEach.call(sidebar.querySelectorAll('a'), function (link) {
			link.addEventListener('click', function () { setOpen(false); });
		});
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && isOpen()) { setOpen(false); }
		});
		window.addEventListener('resize', function () {
			if (window.innerWidth > 991 && isOpen()) { setOpen(false); }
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


	Array.prototype.forEach.call(document.querySelectorAll('[data-esm-delete-website]'), function (form) {
		form.addEventListener('submit', function (event) {
			var name = form.getAttribute('data-store-name') || 'this website';
			var message = 'Delete "' + name + '" from live view?\n\nIt will be kept as Draft — not permanently deleted.';
			if (!window.confirm(message)) { event.preventDefault(); }
		});
	});

})();
