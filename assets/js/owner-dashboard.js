/* Owner dashboard (v1.13.0 standalone layout).
   Jobs: log out through the existing owner endpoint
   (POST /saas/v1/owner/logout, wp_rest nonce), then go home;
   toggle the sidebar on mobile. Sections are server-rendered
   (?section=), so everything else works without JS. */
(function () {
	'use strict';

	var config = window.esmOwnerDashboardConfig || {};
	var buttons = document.querySelectorAll('[data-esm-logout]');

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

	function goHome() {
		window.location.href = config.homeUrl || '/';
	}

	Array.prototype.forEach.call(buttons, function (button) {
		button.addEventListener('click', function () {
			button.disabled = true;
			if (!config.logoutUrl) {
				goHome();
				return;
			}
			fetch(config.logoutUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': config.nonce || ''
				},
				body: '{}'
			}).then(goHome).catch(goHome);
		});
	});
})();
