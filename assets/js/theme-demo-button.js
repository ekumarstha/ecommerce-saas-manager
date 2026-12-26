/**
 * Themes screen: View Template button + category dropdown +
 * inline pagination (top bar and bottom footer bar).
 *
 * Works on Network Admin > Themes and store Appearance > Themes.
 * WP renders the grid/modal with Backbone and re-renders on search
 * typing and modal prev/next, so a MutationObserver re-applies
 * everything idempotently after each render.
 *
 * Modal prev/next note: WP's Backbone collection still contains
 * every theme, so prev/next can land on a card hidden by the
 * category filter/pagination. The View Template button is
 * re-derived from the modal's own action links on every render,
 * so it always points at the theme currently shown.
 */
(function () {
	'use strict';

	var cfg = window.esmThemeDemo || {};
	var themes = cfg.themes || {};
	var categories = cfg.categories || {};
	var labels = cfg.labels || {};
	var perPage = cfg.perPage || 8;

	var state = { category: 'all', page: 1, lastClickedSlug: '' };
	var pagerSignature = '';

	function demoFor(slug) {
		return slug && themes[slug] ? themes[slug].demo : '';
	}

	function categoryFor(slug) {
		return slug && themes[slug] ? themes[slug].category : '';
	}

	function makeButton(slug, extraClass) {
		var a = document.createElement('a');
		a.className = 'button button-primary esm-view-template' + (extraClass ? ' ' + extraClass : '');
		a.href = demoFor(slug);
		a.target = '_blank';
		a.rel = 'noopener noreferrer';
		a.textContent = labels.viewTemplate || 'View Template';
		a.addEventListener('click', function (e) {
			e.stopPropagation();
		});
		return a;
	}

	function cards() {
		return Array.prototype.slice.call(
			document.querySelectorAll('.theme-browser .themes .theme:not(.add-new-theme)')
		);
	}

	function slugOf(card) {
		return card.getAttribute('data-slug') || '';
	}

	/* ---------- toolbar: category dropdown + inline pagination ---------- */

	function ensureToolbar() {
		var browser = document.querySelector('.theme-browser');
		if (!browser) {
			return null;
		}
		var bar = document.querySelector('.esm-theme-toolbar');
		if (!bar) {
			bar = document.createElement('div');
			bar.className = 'esm-theme-toolbar';

			// Category dropdown (replaces the button row).
			var wrap = document.createElement('label');
			wrap.className = 'esm-theme-catwrap';
			var label = document.createElement('span');
			label.className = 'esm-theme-catlabel';
			label.textContent = labels.category || 'Theme category';
			wrap.appendChild(label);
			var select = document.createElement('select');
			select.className = 'esm-theme-catselect';
			select.setAttribute('aria-label', labels.category || 'Theme category');
			var all = [{ key: 'all', label: labels.all || 'All' }];
			Object.keys(categories).forEach(function (key) {
				all.push({ key: key, label: categories[key] });
			});
			all.forEach(function (cat) {
				var opt = document.createElement('option');
				opt.value = cat.key;
				opt.textContent = cat.label;
				select.appendChild(opt);
			});
			select.value = state.category;
			select.addEventListener('change', function () {
				state.category = select.value;
				state.page = 1;
				apply();
			});
			wrap.appendChild(select);
			bar.appendChild(wrap);

			// Inline pagination, same bar as the dropdown.
			var pager = document.createElement('div');
			pager.className = 'esm-theme-pager';
			bar.appendChild(pager);

			browser.parentNode.insertBefore(bar, browser);
		}
		ensureFooterPager(browser);
		return bar;
	}

	// Pagination repeated in a footer bar below the theme list,
	// so users can page from the bottom too.
	function ensureFooterPager(browser) {
		if (document.querySelector('.esm-theme-footer')) {
			return;
		}
		var footer = document.createElement('div');
		footer.className = 'esm-theme-footer';
		var pager = document.createElement('div');
		pager.className = 'esm-theme-pager';
		footer.appendChild(pager);
		browser.parentNode.insertBefore(footer, browser.nextSibling);
		// Force the next renderPager() to fill the new footer.
		pagerSignature = '';
	}

	function renderPagerInto(pager, total, pages, from, to, scrollToTop) {
		pager.innerHTML = '';

		var count = document.createElement('span');
		count.className = 'esm-count';
		count.textContent = total
			? (labels.showing || 'Showing %1$s–%2$s of %3$s themes')
					.replace('%1$s', from)
					.replace('%2$s', to)
					.replace('%3$s', total)
			: labels.none || 'No themes match.';
		pager.appendChild(count);

		if (pages < 2) {
			return;
		}
		function pageButton(text, page, disabled, active) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'button' + (active ? ' esm-active' : '');
			b.textContent = text;
			b.disabled = !!disabled;
			b.addEventListener('click', function () {
				state.page = page;
				apply();
				if (scrollToTop) {
					var bar = document.querySelector('.esm-theme-toolbar');
					if (bar && bar.scrollIntoView) {
						bar.scrollIntoView({ behavior: 'smooth', block: 'start' });
					}
				}
			});
			pager.appendChild(b);
		}
		pageButton(labels.prev || 'Prev', state.page - 1, state.page <= 1, false);
		for (var p = 1; p <= pages; p++) {
			pageButton(String(p), p, false, p === state.page);
		}
		pageButton(labels.next || 'Next', state.page + 1, state.page >= pages, false);
	}

	function renderPager(total, pages, from, to) {
		var bar = ensureToolbar();
		if (!bar) {
			return;
		}
		// Keep the dropdown in sync with state.
		var select = bar.querySelector('.esm-theme-catselect');
		if (select && select.value !== state.category) {
			select.value = state.category;
		}
		var sig = [state.category, state.page, total, pages].join('|');
		if (sig === pagerSignature) {
			return;
		}
		pagerSignature = sig;
		renderPagerInto(bar.querySelector('.esm-theme-pager'), total, pages, from, to, false);
		var footer = document.querySelector('.esm-theme-footer .esm-theme-pager');
		if (footer) {
			renderPagerInto(footer, total, pages, from, to, true);
		}
	}

	/* ---------- grid cards ---------- */

	function applyGrid() {
		var all = cards();
		if (!all.length) {
			return;
		}
		ensureToolbar();

		var matching = all.filter(function (card) {
			return state.category === 'all' || categoryFor(slugOf(card)) === state.category;
		});
		var total = matching.length;
		var pages = Math.max(1, Math.ceil(total / perPage));
		if (state.page > pages) {
			state.page = pages;
		}
		var start = (state.page - 1) * perPage;
		var visible = matching.slice(start, start + perPage);

		all.forEach(function (card) {
			var show = visible.indexOf(card) !== -1;
			card.classList.toggle('esm-theme-hidden', !show);

			// View Template on the card hover actions.
			var slug = slugOf(card);
			var actions = card.querySelector('.theme-actions');
			if (actions && demoFor(slug) && !actions.querySelector('.esm-view-template')) {
				actions.insertBefore(makeButton(slug), actions.firstChild);
			}
		});

		// "Add new theme" card: only on the last page of All.
		var addNew = document.querySelector('.theme-browser .themes .add-new-theme');
		if (addNew) {
			addNew.classList.toggle(
				'esm-theme-hidden',
				!(state.category === 'all' && state.page === pages)
			);
		}

		renderPager(total, pages, total ? start + 1 : 0, Math.min(start + perPage, total));
	}

	/* ---------- details modal ---------- */

	function modalSlug(overlay) {
		// Activate / Live Preview / Delete links carry the slug.
		var links = overlay.querySelectorAll('.theme-actions a[href]');
		for (var i = 0; i < links.length; i++) {
			var href = links[i].getAttribute('href') || '';
			var m = href.match(/[?&](?:stylesheet|theme)=([^&]+)/);
			if (m) {
				return decodeURIComponent(m[1]);
			}
		}
		// Active theme: Customize link has no slug — match by name.
		var nameEl = overlay.querySelector('.theme-name');
		if (nameEl) {
			var name = nameEl.textContent.replace(/^\s*Active:\s*/i, '').trim();
			var slugs = Object.keys(themes);
			for (var j = 0; j < slugs.length; j++) {
				if (themes[slugs[j]].name && themes[slugs[j]].name === name) {
					return slugs[j];
				}
			}
		}
		return state.lastClickedSlug;
	}

	function applyModal() {
		var overlay = document.querySelector('.theme-overlay');
		if (!overlay) {
			return;
		}
		var actions = overlay.querySelector('.theme-actions');
		if (!actions) {
			return;
		}
		var slug = modalSlug(overlay);
		var demo = demoFor(slug);
		var existing = actions.querySelector('.esm-view-template');
		if (!demo) {
			if (existing) {
				existing.remove();
			}
			return;
		}
		if (existing) {
			if (existing.getAttribute('href') !== demo) {
				existing.setAttribute('href', demo);
			}
			return;
		}
		actions.insertBefore(makeButton(slug), actions.firstChild);
	}

	/* ---------- wiring ---------- */

	var scheduled = false;
	function apply() {
		applyGrid();
		applyModal();
	}
	function schedule() {
		if (scheduled) {
			return;
		}
		scheduled = true;
		window.requestAnimationFrame(function () {
			scheduled = false;
			apply();
		});
	}

	// Remember which card opened the modal (active-theme fallback).
	document.addEventListener('click', function (e) {
		var card = e.target.closest ? e.target.closest('.theme-browser .theme[data-slug]') : null;
		if (card) {
			state.lastClickedSlug = slugOf(card);
		}
	});

	// WP native search: reset to page 1; WP re-renders the grid
	// and the observer re-applies filter/pagination on top.
	document.addEventListener('input', function (e) {
		if (e.target && 'wp-filter-search-input' === e.target.id) {
			state.page = 1;
			schedule();
		}
	});

	new MutationObserver(schedule).observe(document.body, {
		childList: true,
		subtree: true,
	});

	apply();
})();
