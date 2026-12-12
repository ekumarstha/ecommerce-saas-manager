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

/* Renew Plans popup (v1.20.14): monthly/yearly toggle,
   current plan marked + preselected, select then Pay by Stripe. */
(function () {
	'use strict';
	var overlay = document.querySelector('[data-esm-renew-overlay]');
	if (!overlay) { return; }
	var form = overlay.querySelector('[data-esm-renew-form]');
	var subInput = overlay.querySelector('[data-esm-renew-subscription]');
	var cycleInput = overlay.querySelector('[data-esm-renew-cycle]');
	var storeLabel = overlay.querySelector('[data-esm-renew-store]');
	var summary = overlay.querySelector('[data-esm-renew-summary]');
	var cycle = 'monthly';
	var currentPlan = '';
	function selectedCard() { return overlay.querySelector('[data-esm-plan-radio]:checked'); }
	function refresh() {
		Array.prototype.forEach.call(overlay.querySelectorAll('[data-esm-cycle]'), function (btn) {
			btn.classList.toggle('is-active', btn.getAttribute('data-esm-cycle') === cycle);
		});
		cycleInput.value = cycle;
		Array.prototype.forEach.call(overlay.querySelectorAll('[data-esm-plan-card]'), function (card) {
			var isCurrent = card.getAttribute('data-plan-id') === currentPlan;
			var badge = card.querySelector('[data-esm-current-badge]');
			if (badge) { badge.hidden = !isCurrent; }
			card.classList.toggle('is-current', isCurrent);
			var radio = card.querySelector('[data-esm-plan-radio]');
			card.classList.toggle('is-selected', !!(radio && radio.checked));
			Array.prototype.forEach.call(card.querySelectorAll('[data-esm-price]'), function (price) {
				price.hidden = price.getAttribute('data-esm-price') !== cycle;
			});
		});
		var radio = selectedCard();
		if (radio && summary) {
			var card = radio.closest('[data-esm-plan-card]');
			var price = card.querySelector('[data-esm-price="' + cycle + '"]');
			var name = card.querySelector('strong').textContent;
			summary.textContent = price
				? 'Selected: ' + name + ' — ' + price.childNodes[0].textContent.trim() + ' / ' + (cycle === 'monthly' ? 'month' : 'year') + '. Confirm with Pay by Stripe.'
				: 'Selected: ' + name + ' (' + cycle + ' price not available).';
		}
	}
	function open(btn) {
		subInput.value = btn.getAttribute('data-subscription-id') || '';
		currentPlan = btn.getAttribute('data-plan-id') || '';
		cycle = btn.getAttribute('data-cycle') === 'yearly' ? 'yearly' : 'monthly';
		if (storeLabel) { storeLabel.textContent = btn.getAttribute('data-store-name') || ''; }
		Array.prototype.forEach.call(overlay.querySelectorAll('[data-esm-plan-radio]'), function (radio) {
			radio.checked = radio.value === currentPlan;
		});
		if (!selectedCard()) {
			var first = overlay.querySelector('[data-esm-plan-radio]');
			if (first) { first.checked = true; }
		}
		overlay.hidden = false;
		document.body.classList.add('esm-dash-no-scroll');
		refresh();
	}
	function close() {
		overlay.hidden = true;
		document.body.classList.remove('esm-dash-no-scroll');
	}
	Array.prototype.forEach.call(document.querySelectorAll('[data-esm-renew-open]'), function (btn) {
		btn.addEventListener('click', function () { open(btn); });
	});
	Array.prototype.forEach.call(overlay.querySelectorAll('[data-esm-renew-close]'), function (btn) {
		btn.addEventListener('click', close);
	});
	overlay.addEventListener('click', function (e) { if (e.target === overlay) { close(); } });
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !overlay.hidden) { close(); } });
	Array.prototype.forEach.call(overlay.querySelectorAll('[data-esm-cycle]'), function (btn) {
		btn.addEventListener('click', function () { cycle = btn.getAttribute('data-esm-cycle'); refresh(); });
	});
	if (form) { form.addEventListener('change', refresh); }
})();
