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

	Array.prototype.forEach.call(document.querySelectorAll('[data-esm-start-trial]'), function (form) {
		form.addEventListener('submit', function (event) {
			var days = parseInt(form.getAttribute('data-trial-days') || '30', 10);
			var label = days === 30 ? '1 month' : days + ' days';
			if (!window.confirm('Start your ' + label + ' free trial instead of paying now?\n\nNo card required.')) {
				event.preventDefault();
				return;
			}
			var btn = form.querySelector('button[type="submit"]');
			if (btn) { btn.disabled = true; btn.textContent = 'Starting trial…'; }
		});
	});

})();

/* Plans page (v1.20.16): Renew opens the dashboard Plans
   section — no popup. Monthly/yearly toggle + selected
   summary; current plan preselected server-side. */
(function () {
	'use strict';
	var page = document.querySelector('[data-esm-plans-page]');
	if (!page) { return; }
	var form = page.querySelector('[data-esm-renew-form]');
	var cycleInput = page.querySelector('[data-esm-renew-cycle]');
	var summary = page.querySelector('[data-esm-renew-summary]');
	var cycle = cycleInput && cycleInput.value === 'yearly' ? 'yearly' : 'monthly';
	function refresh() {
		Array.prototype.forEach.call(page.querySelectorAll('[data-esm-cycle]'), function (btn) {
			btn.classList.toggle('is-active', btn.getAttribute('data-esm-cycle') === cycle);
		});
		if (cycleInput) { cycleInput.value = cycle; }
		Array.prototype.forEach.call(page.querySelectorAll('[data-esm-plan-card]'), function (card) {
			var radio = card.querySelector('[data-esm-plan-radio]');
			card.classList.toggle('is-selected', !!(radio && radio.checked));
			Array.prototype.forEach.call(card.querySelectorAll('[data-esm-price]'), function (price) {
				price.hidden = price.getAttribute('data-esm-price') !== cycle;
			});
		});
		var radio = page.querySelector('[data-esm-plan-radio]:checked');
		if (radio && summary) {
			var card = radio.closest('[data-esm-plan-card]');
			var price = card.querySelector('[data-esm-price="' + cycle + '"]');
			var quote = card.querySelector('[data-esm-quote="' + cycle + '"]');
			var name = card.querySelector('strong').textContent;
			var quoteText = quote ? quote.textContent.trim() : '';
			summary.textContent = price
				? 'Selected: ' + name + ' — ' + price.childNodes[0].textContent.trim() + ' / ' + (cycle === 'monthly' ? 'month' : 'year') + '.' + (quoteText ? ' ' + quoteText + '.' : ' Click Pay by Stripe to continue.')
				: 'Selected: ' + name + ' (' + cycle + ' price not available).';
			var payBtn = page.querySelector('[data-esm-renew-pay]');
			if (payBtn && quote) {
				var due = parseFloat(quote.getAttribute('data-due') || '0');
				payBtn.textContent = due <= 0 ? 'Switch plan' : (quoteText.indexOf('extra') !== -1 ? 'Pay extra by Stripe' : 'Pay by Stripe');
			}
		}
	}
	Array.prototype.forEach.call(page.querySelectorAll('[data-esm-cycle]'), function (btn) {
		btn.addEventListener('click', function () { cycle = btn.getAttribute('data-esm-cycle'); refresh(); });
	});
	if (form) { form.addEventListener('change', refresh); }
	refresh();
})();

/* Custom Domain (v1.20.76): copy DNS values, confirm remove.
   Tabs (v1.20.223): Info / Website Connection on mobile —
   toggle in place, tab links still work without JS. */
(function () {
	'use strict';
	Array.prototype.forEach.call(document.querySelectorAll('[data-esm-domain-tab]'), function (tab) {
		tab.addEventListener('click', function (event) {
			var name = tab.getAttribute('data-esm-domain-tab');
			var panels = document.querySelectorAll('[data-esm-domain-panel]');
			if (!name || !panels.length) { return; }
			event.preventDefault();
			Array.prototype.forEach.call(document.querySelectorAll('[data-esm-domain-tab]'), function (other) {
				var active = other === tab;
				other.classList.toggle('is-active', active);
				other.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			Array.prototype.forEach.call(panels, function (panel) {
				panel.classList.toggle('is-active', panel.getAttribute('data-esm-domain-panel') === name);
			});
			try {
				var url = new URL(window.location.href);
				url.searchParams.set('domain_tab', name);
				window.history.replaceState(null, '', url.toString());
			} catch (e) {}
		});
	});
	Array.prototype.forEach.call(document.querySelectorAll('[data-esm-copy]'), function (btn) {
		btn.addEventListener('click', function () {
			var value = btn.getAttribute('data-esm-copy') || '';
			var done = function () {
				var old = btn.textContent;
				btn.textContent = 'Copied ✓';
				setTimeout(function () { btn.textContent = old; }, 1600);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(value).then(done, done);
			} else {
				var ta = document.createElement('textarea');
				ta.value = value;
				document.body.appendChild(ta);
				ta.select();
				try { document.execCommand('copy'); } catch (e) {}
				document.body.removeChild(ta);
				done();
			}
		});
	});
	Array.prototype.forEach.call(document.querySelectorAll('[data-esm-remove-domain]'), function (form) {
		form.addEventListener('submit', function (event) {
			var domain = form.getAttribute('data-domain') || 'this domain';
			if (!window.confirm('Remove custom domain "' + domain + '"?\n\nYour store keeps working on its subdomain.')) {
				event.preventDefault();
			}
		});
	});
})();
