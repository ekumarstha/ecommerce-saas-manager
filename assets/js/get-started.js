/**
 * Get Started wizard — [saas_get_started].
 * Dashboard Add Website wizard (Website, Store Setup, Plan, Create)
 * with live subdomain check and provisioning progress polling.
 * The public Get Started page is Google sign-in only (no form).
 */
(function () {
	'use strict';

	var config = window.esmGetStartedConfig || {};
	var REST = (config.restBase || '/wp-json/saas/v1').replace(/\/$/, '');
	var nonce = config.nonce || '';

	var FEATURE_LABELS = {
		custom_domain: 'Custom Domain',
		premium_themes: 'Premium designs',
		premium_plugins: 'Premium plugins',
		product_variations: 'Product variations',
		digital_products: 'Digital / downloadable products',
		import_export: 'Import / export',
		coupons: 'Coupons & discounts',
		gift_cards: 'Gift cards',
		wishlist: 'Wishlist',
		loyalty: 'Loyalty rewards',
		abandoned_cart: 'Abandoned cart recovery',
		advanced_reports: 'Advanced reports',
		basic_reports: 'Basic reports',
		custom_smtp: 'Custom email (SMTP)',
		google_login: 'Google login',
		apple_login: 'Apple login',
		api_access: 'API access',
		webhooks: 'Webhooks',
		custom_css: 'Custom CSS',
		white_label: 'White-label',
		backups: 'Backups',
		priority_support: 'Priority support',
		multi_language: 'Multi-language',
		multi_currency: 'Multi-currency',
		basic_themes: 'Basic Website Templates',
		ai_website_builder: 'AI Website Builder',
		website_hosting_ssl: ['Free SSL included', 'Free Website Hosting included'],
		payment_gateway: 'Payment Gateway Integration',
		inventory_management: 'Inventory Management',
		basic_seo_tools: 'Basic SEO Tools',
		advanced_seo_tools: 'Advanced SEO Tools',
		sales_analytics: 'Sales Analytics',
		advanced_analytics: 'Advanced Sales Analytics',
		email_support: 'Email Support',
		bulk_import_export: 'Bulk Product Import & Export',
		advanced_shipping_rules: 'Advanced Shipping Rules',
		advanced_marketing_tools: 'Advanced Marketing Tools',
		multiple_staff_accounts: 'Multiple Staff Accounts',
		custom_integrations: 'Custom Integrations',
		advanced_security: 'Advanced Security',
		dedicated_infrastructure: 'Dedicated Infrastructure Options',
		custom_api_development: 'Custom API Development',
		dedicated_account_manager: 'Dedicated Account Manager',
		premium_support: 'Premium Support',
		custom_api_access: 'API Access',
		marketing_integrations: 'Marketing Integrations'
	};
	function trialLabel(days) {
		return Number(days) === 30 ? '1 month free trial' : days + '-day free trial';
	}

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;').replace(/'/g, '&#039;');
	}

	function money(amount, currency) {
		var n = Number(amount || 0);
		return (currency === 'USD' || !currency ? '$' : currency + ' ') +
			n.toFixed(2).replace(/\.00$/, '');
	}

	function api(path, options, retried) {
		options = options || {};
		var headers = { 'Content-Type': 'application/json' };
		if (nonce) { headers['X-WP-Nonce'] = nonce; }
		return fetch(REST + path, {
			method: options.method || 'GET',
			headers: headers,
			credentials: 'same-origin',
			body: options.body ? JSON.stringify(options.body) : undefined
		}).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (data) {
				if (!res.ok) {
					// Stale nonce after a logout/login switch in the same
					// browser ("Cookie check failed"): drop it, retry once.
					if (!retried && data.code === 'rest_cookie_invalid_nonce') {
						nonce = '';
						return api(path, options, true);
					}
					var err = new Error(data.message || 'Something went wrong. Please try again.');
					err.data = data;
					err.status = res.status;
					throw err;
				}
				return data;
			});
		});
	}

	function init(root) {
		var addMode = config.mode === 'add-website';
		var firstStep = addMode ? 2 : 1;
		var addContext = config.addContext || null;
		var state = {
			options: null,
			step: firstStep,
			csvRows: [],
			csvHeaders: [],
			cycle: '', // no default: user chooses Monthly/Yearly (v1.20.217)
			planSlug: '',
			startMode: '', // no default: user chooses trial/paid
			subdomainState: '', // '' | checking | ok | bad
			subdomainTouched: false,
			pollTimer: null,
			submitting: false,
			maxStep: firstStep,
			draftReady: false // no autosave until saved draft restored (v1.20.208)
		};

		var $ = function (sel) { return root.querySelector(sel); };
		var $$ = function (sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };

		// Panel visibility (v1.20.216): hidden attribute alone was
		// not enough on the live dashboard -- future panels (e.g.
		// Shipping methods) still showed below the current
		// question. Force inline display:none !important + class
		// on every non-visible panel, cleared only when that
		// panel becomes current / answered history.
		function setStepPanel(panel, hide, isCurrent) {
			if (!panel) { return; }
			panel.hidden = !!hide;
			panel.classList.toggle('esm-gs-panel-hidden', !!hide);
			panel.classList.toggle('esm-gs-panel-current', !!isCurrent && !hide);
			if (hide) { panel.style.setProperty('display', 'none', 'important'); }
			else { panel.style.removeProperty('display'); }
		}

		var alertBox = $('[data-gs-alert]');
		var registerForm = $('[data-gs-panel="register"]');
		if (!registerForm) { return; } // Public Google-only page: no wizard.
		var loginForm = $('[data-gs-panel="login"]');
		var progressPanel = $('[data-gs-panel="progress"]');

		function field(name) {
			return registerForm.querySelector('[name="' + name + '"]') ||
				(loginForm ? loginForm.querySelector('[name="' + name + '"]') : null);
		}
		function value(name) {
			var el = field(name);
			return el ? String(el.value || '').trim() : '';
		}


		// ---- Phone: country auto-format + validation (v1.20.91) ----
		// Mirrors modules/OwnerAuth/PhoneNumber.php. Rules:
		// [dial code, min national digits, max national digits, trunk-0, example]
		var PHONE_RULES = {
			US: ['1', 10, 10, 0, '(626) 555-0100'], CA: ['1', 10, 10, 0, '(416) 555-0100'],
			GB: ['44', 10, 10, 1, '+44 7123 456780'], AU: ['61', 9, 9, 1, '+61 412 345 678'],
			NP: ['977', 8, 10, 1, '+977 984-123-4567'], IN: ['91', 10, 10, 1, '+91 98123 45678'],
			PK: ['92', 9, 10, 1, '+92 300 1234567'], BD: ['880', 8, 10, 1, '+880 1712-345678'],
			AE: ['971', 8, 9, 1, '+971 50 123 4567'], SA: ['966', 8, 9, 1, '+966 50 123 4567'],
			QA: ['974', 8, 8, 0, '+974 3312 3456'], KW: ['965', 8, 8, 0, '+965 5123 4567'],
			MY: ['60', 8, 10, 1, '+60 12-345 6789'], SG: ['65', 8, 8, 0, '+65 8123 4567'],
			JP: ['81', 9, 10, 1, '+81 90-1234-5678'], KR: ['82', 9, 10, 1, '+82 10-1234-5678'],
			DE: ['49', 8, 11, 1, '+49 151 23456789'], FR: ['33', 9, 9, 1, '+33 6 12 34 56 78'],
			ES: ['34', 9, 9, 0, '+34 612 34 56 78'], IT: ['39', 8, 10, 0, '+39 312 345 6789'],
			NL: ['31', 9, 9, 1, '+31 6 1234 5678'], IE: ['353', 8, 9, 1, '+353 87 123 4567'],
			NZ: ['64', 8, 10, 1, '+64 21 123 4567'], ZA: ['27', 9, 9, 1, '+27 82 123 4567'],
			NG: ['234', 8, 10, 1, '+234 803 123 4567'], KE: ['254', 9, 9, 1, '+254 712 345678'],
			BR: ['55', 10, 11, 0, '+55 11 91234-5678'], MX: ['52', 10, 10, 0, '+52 55 1234 5678'],
			PH: ['63', 9, 10, 1, '+63 917 123 4567'], ID: ['62', 9, 12, 1, '+62 812-3456-7890']
		};
		var PHONE_GROUPS = { IN: [5, 5], GB: [4, 6], FR: [1, 2, 2, 2, 2], ES: [3, 2, 2, 2], NP: [3, 3, 4], BD: [4, 6] };
		function phoneCountry() { return (value('country') || 'US').toUpperCase(); }
		function phoneHint(country) {
			var r = PHONE_RULES[country];
			if (!r) { return ''; }
			return '+' + r[0] + ' · ' + (r[1] === r[2] ? r[2] + ' digits' : r[1] + '-' + r[2] + ' digits') + ' · e.g. ' + r[4];
		}
		function phoneSpam(digits) {
			if (digits.length >= 7 && /^(\d)\1+$/.test(digits)) { return true; }
			return digits.length >= 8 && ('01234567890123456789'.indexOf(digits) >= 0 || '98765432109876543210'.indexOf(digits) >= 0);
		}
		function groupNational(country, national) {
			var pattern = PHONE_GROUPS[country];
			var parts = [], rest = national, i;
			if (pattern && pattern.reduce(function (a, b) { return a + b; }, 0) >= national.length) {
				for (i = 0; i < pattern.length && rest.length; i++) {
					parts.push(rest.slice(0, pattern[i])); rest = rest.slice(pattern[i]);
				}
				if (rest) { parts.push(rest); }
				return parts.join(' ');
			}
			while (rest.length > 4) { parts.push(rest.slice(0, 3)); rest = rest.slice(3); }
			if (rest) { parts.push(rest); }
			return parts.join(' ');
		}
		function formatNational(country, national) {
			if (country === 'US' || country === 'CA') {
				var out = '(' + national.slice(0, 3);
				if (national.length >= 3) { out += ') ' + national.slice(3, 6); }
				if (national.length > 6) { out += '-' + national.slice(6, 10); }
				return national.length ? out : '';
			}
			var r = PHONE_RULES[country];
			return national.length ? '+' + r[0] + ' ' + groupNational(country, national) : '';
		}
		// Parse raw input -> {valid, formatted, country, national} (mirrors PHP).
		function parsePhone(raw, country) {
			raw = String(raw || '').trim();
			country = (country || phoneCountry()).toUpperCase();
			if (!raw || !/^\+?[0-9().\-\s]+$/.test(raw)) { return { valid: false, country: country }; }
			var intl = raw.charAt(0) === '+';
			var digits = raw.replace(/\D/g, '');
			if (!intl && digits.indexOf('00') === 0) { intl = true; digits = digits.slice(2); }
			if (!digits || phoneSpam(digits)) { return { valid: false, country: country }; }
			function finish(code, national) {
				var r = PHONE_RULES[code];
				if (!r || national.length < r[1] || national.length > r[2]) { return { valid: false, country: country }; }
				if (code !== 'IT' && national.charAt(0) === '0') { return { valid: false, country: country }; }
				if (phoneSpam(national)) { return { valid: false, country: country }; }
				if ((code === 'US' || code === 'CA') && (national.charAt(0) < '2' || national.charAt(3) < '2')) {
					return { valid: false, country: country };
				}
				return { valid: true, country: code, national: national, formatted: formatNational(code, national) };
			}
			if (intl) {
				var codes = Object.keys(PHONE_RULES).sort(function (a, b) {
					if (a === country) { return -1; }
					if (b === country) { return 1; }
					return PHONE_RULES[b][0].length - PHONE_RULES[a][0].length;
				});
				for (var i = 0; i < codes.length; i++) {
					var r = PHONE_RULES[codes[i]];
					if (digits.indexOf(r[0]) !== 0) { continue; }
					var national = digits.slice(r[0].length);
					if (r[3] && national.charAt(0) === '0') { national = national.slice(1); }
					if (national.length >= r[1] && national.length <= r[2]) { return finish(codes[i], national); }
					return { valid: false, country: country }; // Known dial code, wrong length.
				}
				if (digits.length >= 8 && digits.length <= 15 && digits.charAt(0) !== '0') {
					return { valid: true, country: country, national: digits, formatted: '+' + digits };
				}
				return { valid: false, country: country };
			}
			var rule = PHONE_RULES[country];
			if (!rule) {
				return digits.length >= 7 && digits.length <= 15
					? { valid: true, country: country, national: digits, formatted: digits }
					: { valid: false, country: country };
			}
			if (digits.length > rule[2] && digits.indexOf(rule[0]) === 0 &&
				digits.length - rule[0].length >= rule[1] && digits.length - rule[0].length <= rule[2]) {
				digits = digits.slice(rule[0].length);
			}
			if (rule[3] && digits.charAt(0) === '0') { digits = digits.slice(1); }
			return finish(country, digits);
		}
		function updatePhoneHint() {
			var input = field('phone');
			var hint = root.querySelector('[data-gs-phone-hint]');
			var r = PHONE_RULES[phoneCountry()];
			if (input && r) { input.placeholder = r[4]; }
			if (hint) { hint.textContent = phoneHint(phoneCountry()); }
		}
		// Live auto-format while typing: cap at the country's max digits
		// (extra digits are dropped), group as you type, keep the caret
		// after the same digit it was after.
		function liveFormatPhone() {
			var input = field('phone');
			if (!input) { return; }
			var country = phoneCountry();
			var rule = PHONE_RULES[country];
			if (!rule) { return; }
			var raw = input.value;
			var caret = input.selectionStart == null ? raw.length : input.selectionStart;
			var digitsBeforeCaret = raw.slice(0, caret).replace(/\D/g, '').length;
			var digits = raw.replace(/\D/g, '');
			var intl = raw.trim().charAt(0) === '+';
			if (intl && digits.indexOf(rule[0]) === 0) {
				digits = digits.slice(rule[0].length);
				digitsBeforeCaret = Math.max(0, digitsBeforeCaret - rule[0].length);
			} else if (!intl && digits.length > rule[2] && digits.indexOf(rule[0]) === 0 &&
				digits.length - rule[0].length <= rule[2]) {
				digits = digits.slice(rule[0].length);
				digitsBeforeCaret = Math.max(0, digitsBeforeCaret - rule[0].length);
			}
			if (rule[3] && digits.charAt(0) === '0' && digits.length > 1) {
				digits = digits.slice(1);
				digitsBeforeCaret = Math.max(0, digitsBeforeCaret - 1);
			}
			digits = digits.slice(0, rule[2]);
			var formatted = formatNational(country, digits);
			if (formatted === raw) { return; }
			input.value = formatted;
			var pos = formatted.length, seen = 0;
			for (var i = 0; i < formatted.length; i++) {
				if (/\d/.test(formatted.charAt(i))) {
					seen++;
					if (seen === digitsBeforeCaret) { pos = i + 1; break; }
				}
			}
			if (digitsBeforeCaret === 0) { pos = formatted.search(/\d/); if (pos < 0) { pos = formatted.length; } }
			try { input.setSelectionRange(pos, pos); } catch (e) {}
		}
		function finalizePhone(showError) {
			var input = field('phone');
			if (!input || !input.value.trim()) { updatePhoneHint(); return true; }
			var parsed = parsePhone(input.value, phoneCountry());
			if (parsed.valid) {
				// International number for another known country: switch
				// the country select to match the dial code.
				if (parsed.country !== phoneCountry() && PHONE_RULES[parsed.country]) {
					var select = field('country');
					if (select) { select.value = parsed.country; }
				}
				input.value = parsed.formatted;
				setFieldError('phone', '');
				updatePhoneHint();
				return true;
			}
			if (showError) {
				setFieldError('phone', 'Please enter a valid phone number for your country (' + phoneHint(phoneCountry()) + ').');
			}
			return false;
		}
		(function bindPhone() {
			var input = field('phone');
			var select = field('country');
			if (!input) { return; }
			input.addEventListener('input', function () { liveFormatPhone(); setFieldError('phone', ''); });
			input.addEventListener('blur', function () { finalizePhone(true); queueSave(); });
			if (select) {
				select.addEventListener('change', function () {
					updatePhoneHint();
					setFieldError('phone', '');
					// Reformat existing digits under the new country.
					var digits = input.value.replace(/\D/g, '');
					var old = Object.keys(PHONE_RULES).filter(function (c) {
						return input.value.trim().charAt(0) === '+' && digits.indexOf(PHONE_RULES[c][0]) === 0 &&
							digits.length - PHONE_RULES[c][0].length <= PHONE_RULES[c][2];
					})[0];
					if (old) { digits = digits.slice(PHONE_RULES[old][0].length); }
					var rule = PHONE_RULES[phoneCountry()];
					if (rule && digits) {
						if (rule[3] && digits.charAt(0) === '0') { digits = digits.slice(1); }
						input.value = formatNational(phoneCountry(), digits.slice(0, rule[2]));
					}
					queueSave();
				});
			}
			updatePhoneHint();
		})();

		var storageKey = 'esm-onboarding-' + (addMode ? 'add-' + ((config.owner && config.owner.email) || 'owner') : 'register');
		var saveTimer = null, serverTimer = null;
		// Read chat history early so initChat can restore it
		// immediately, before the options fetch returns.
		try { var earlyDraft = readSavedDraft(); if (earlyDraft && earlyDraft.chat) { state.chatDraft = earlyDraft.chat; } } catch (e) {}

		// ---- Own product rows (v1.20.211) -------------------------
		// Repeatable Image/Name/SKU/Category/Description/Price rows.
		// Categories typed in any row are remembered and suggested
		// (datalist) on every row, and prefilled on a new row.
		state.ownProductCategories = [];
		function ownProductRows() { return $$('[data-gs-own-product-row]'); }
		function ownRowField(row, key) { return row.querySelector('[data-gs-own-product-field="' + key + '"]'); }
		function rememberOwnCategory(category) {
			category = String(category || '').trim();
			if (category && state.ownProductCategories.indexOf(category) < 0) {
				state.ownProductCategories.push(category);
			}
		}
		function updateOwnCategorySuggestions() {
			ownProductRows().forEach(function (row) { rememberOwnCategory(ownRowField(row, 'category').value); });
			value('product_categories').split(',').forEach(rememberOwnCategory);
			var list = $('[data-gs-product-category-list]');
			if (list) {
				list.innerHTML = state.ownProductCategories.map(function (c) {
					return '<option value="' + esc(c) + '"></option>';
				}).join('');
			}
		}
		function collectOwnProducts(namedOnly) {
			var products = ownProductRows().map(function (row) {
				var item = {};
				['image_data', 'image_name', 'name', 'sku', 'category', 'description', 'price'].forEach(function (key) {
					var el = ownRowField(row, key);
					item[key] = el ? String(el.value || '').trim() : '';
				});
				return item;
			});
			return namedOnly ? products.filter(function (item) { return !!item.name; }) : products;
		}
		function updateOwnProductUi() {
			ownProductRows().forEach(function (row, i) {
				var title = row.querySelector('[data-gs-own-product-title]');
				if (title) { title.textContent = 'Product ' + (i + 1); }
				var remove = row.querySelector('[data-gs-own-product-remove]');
				if (remove) { remove.disabled = ownProductRows().length < 2; }
				var data = ownRowField(row, 'image_data').value;
				var preview = row.querySelector('[data-gs-own-product-preview]');
				if (preview) { preview.hidden = !data; if (data) { preview.src = data; } }
				var imageRemove = row.querySelector('[data-gs-own-product-image-remove]');
				if (imageRemove) { imageRemove.hidden = !data; }
			});
			updateOwnCategorySuggestions();
		}
		function addOwnProduct(data, focusName) {
			var template = $('[data-gs-own-product-template]');
			var box = $('[data-gs-own-product-rows]');
			if (!template || !box || ownProductRows().length >= 50) { return null; }
			var row = template.content.firstElementChild.cloneNode(true);
			box.appendChild(row);
			data = data || {};
			['image_data', 'image_name', 'name', 'sku', 'category', 'description', 'price'].forEach(function (key) {
				if (data[key] != null) { ownRowField(row, key).value = data[key]; }
			});
			rememberOwnCategory(data.category);
			updateOwnProductUi();
			if (focusName) { ownRowField(row, 'name').focus(); }
			return row;
		}
		function renderOwnProducts(products) {
			var box = $('[data-gs-own-product-rows]');
			if (!box) { return; }
			box.innerHTML = '';
			(products && products.length ? products.slice(0, 50) : [{}]).forEach(function (item) {
				addOwnProduct(item || {}, false);
			});
			updateOwnProductUi();
		}
		renderOwnProducts([]);
		registerForm.addEventListener('click', function (e) {
			if (e.target.closest('[data-gs-own-product-add]')) {
				var rows = collectOwnProducts(false);
				var lastCategory = rows.length ? rows[rows.length - 1].category : '';
				addOwnProduct({ category: lastCategory }, true);
				queueSave();
				return;
			}
			var remove = e.target.closest('[data-gs-own-product-remove]');
			if (remove && ownProductRows().length > 1) {
				remove.closest('[data-gs-own-product-row]').remove();
				updateOwnProductUi(); queueSave();
				return;
			}
			var imageRemove = e.target.closest('[data-gs-own-product-image-remove]');
			if (imageRemove) {
				var row = imageRemove.closest('[data-gs-own-product-row]');
				ownRowField(row, 'image_data').value = '';
				ownRowField(row, 'image_name').value = '';
				row.querySelector('[data-gs-own-product-file]').value = '';
				updateOwnProductUi(); queueSave();
			}
		});
		registerForm.addEventListener('input', function (e) {
			if (e.target.matches('[data-gs-own-product-field="category"], [name="product_categories"]')) {
				updateOwnCategorySuggestions();
			}
		});
		registerForm.addEventListener('change', function (e) {
			var fileInput = e.target.closest ? e.target.closest('[data-gs-own-product-file]') : null;
			if (!fileInput) { return; }
			var file = fileInput.files && fileInput.files[0];
			var row = fileInput.closest('[data-gs-own-product-row]');
			if (!file || !row) { return; }
			if (!/^image\/(png|jpeg|webp|gif)$/.test(file.type) || file.size > 2 * 1024 * 1024) {
				setFieldError('own_products', 'Please choose a PNG, JPG, WebP or GIF product image up to 2 MB.');
				fileInput.value = ''; return;
			}
			setFieldError('own_products', '');
			var reader = new FileReader();
			reader.onload = function () {
				ownRowField(row, 'image_data').value = String(reader.result || '');
				ownRowField(row, 'image_name').value = file.name;
				updateOwnProductUi(); queueSave();
			};
			reader.readAsDataURL(file);
		});

		// Onboarding draft autosave (v1.20.207): every input + the
		// current chat step/answers are saved to localStorage and,
		// when signed in, to user meta on the server -- refresh or
		// reopen resumes exactly where they left. Cleared when the
		// store is created or they tap Start over.
		function draftPayload() {
			var fields = {};
			$$('input, select, textarea').forEach(function (el) {
				if (!el.name || el.type === 'password' || el.type === 'file') { return; }
				if (el.type === 'checkbox' || el.type === 'radio') {
					fields[el.name] = fields[el.name] || [];
					if (el.checked) { fields[el.name].push(el.value); }
				} else { fields[el.name] = el.value; }
			});
			return {
				fields: fields, step: state.step, maxStep: state.maxStep,
				cycle: state.cycle, planSlug: state.planSlug, startMode: state.startMode,
				subdomainTouched: state.subdomainTouched,
				ownProducts: collectOwnProducts(false),
				ownProductCategories: state.ownProductCategories.slice(),
				chat: state.collectChat ? state.collectChat() : (state.chatDraft || null),
				savedAt: Date.now()
			};
		}
		function saveState() {
			// v1.20.208: init goToStep() queueSave fired 250ms after
			// load, before options/restore returned, overwriting the
			// saved draft with an empty one -- refresh restarted.
			if (!state.draftReady) { return; }
			try {
				var payload = draftPayload();
				localStorage.setItem(storageKey, JSON.stringify(payload));
				syncDraftToServer(payload);
			} catch (e) {}
		}
		function syncDraftToServer(payload) {
			if (!config.loggedIn || !config.draftNonce || !config.aiAjaxUrl || !window.fetch) { return; }
			clearTimeout(serverTimer);
			serverTimer = setTimeout(function () {
				var server = JSON.parse(JSON.stringify(payload));
				delete server.fields.business_logo_data; // logo stays local only
				(server.ownProducts || []).forEach(function (item) { delete item.image_data; }); // product images stay local only
				var body = new URLSearchParams();
				body.set('action', 'esm_onboarding_draft_save');
				body.set('nonce', config.draftNonce);
				body.set('draft', JSON.stringify(server));
				fetch(config.aiAjaxUrl, { method: 'POST', credentials: 'same-origin', keepalive: true,
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() }).catch(function () {});
			}, 1200);
		}
		function queueSave() { clearTimeout(saveTimer); saveTimer = setTimeout(saveState, 250); }
		function clearSavedState() {
			try { localStorage.removeItem(storageKey); } catch (e) {}
			try { sessionStorage.removeItem(storageKey); } catch (e) {}
			state.chatDraft = null;
			if (config.loggedIn && config.draftNonce && config.aiAjaxUrl && window.fetch) {
				var body = new URLSearchParams();
				body.set('action', 'esm_onboarding_draft_clear');
				body.set('nonce', config.draftNonce);
				fetch(config.aiAjaxUrl, { method: 'POST', credentials: 'same-origin', keepalive: true,
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() }).catch(function () {});
			}
		}
		function readSavedDraft() {
			var local = null;
			try { local = JSON.parse(localStorage.getItem(storageKey) || sessionStorage.getItem(storageKey) || 'null'); } catch (e) {}
			var server = (config.draft && config.draft.fields) ? config.draft : null;
			if (local && server) { return (Number(server.savedAt) || 0) > (Number(local.savedAt) || 0) ? server : local; }
			return local || server;
		}
		function restoreState() {
			var saved = readSavedDraft();
			if (!saved || !saved.fields) { return; }
			state.savedFields = saved.fields;
			state.chatDraft = saved.chat || null;
			state.resumedDraft = !!(saved.chat || Number(saved.step) > firstStep);
			Object.keys(saved.fields).forEach(function (name) {
				if (name === 'password' || name === 'password_confirm') { return; }
				var els = $$('[name="' + name + '"]');
				els.forEach(function (el) {
					if (el.type === 'password' || el.type === 'file') { return; }
					if (el.type === 'checkbox' || el.type === 'radio') {
						el.checked = (saved.fields[name] || []).indexOf(el.value) >= 0;
					} else { el.value = saved.fields[name]; }
				});
			});
			// v1.20.217 no defaults: old drafts saved auto-checked
			// shipping/payment/etc. If store-setup step was never
			// completed (step <= 3), clear those choices so the
			// user chooses; completed drafts keep their answers.
			if (!(Number(saved.step) > 3)) {
				['products_mode','shipping_methods','payment_methods','selling_locations','selling_countries','tax_mode'].forEach(function (n) {
					$$('[name="' + n + '"]').forEach(function (el) { el.checked = false; });
				});
			}
			if (!(Number(saved.step) > 2)) {
				$$('[name="color_pattern"]').forEach(function (el) { el.checked = false; });
			}
			state.ownProductCategories = Array.isArray(saved.ownProductCategories) ? saved.ownProductCategories.slice() : [];
			if (Array.isArray(saved.ownProducts) && saved.ownProducts.length) {
				renderOwnProducts(saved.ownProducts);
			} else if (saved.fields.first_product_name) {
				renderOwnProducts([{ name: saved.fields.first_product_name, price: saved.fields.first_product_price || '' }]);
			}
			state.cycle = (saved.cycle === 'yearly' || saved.cycle === 'monthly') && saved.planSlug ? saved.cycle : '';
			state.planSlug = saved.planSlug || '';
			state.startMode = (saved.startMode === 'paid' || saved.startMode === 'trial') && saved.planSlug ? saved.startMode : '';
			state.subdomainTouched = !!saved.subdomainTouched;
			state.maxStep = Math.max(firstStep, Math.min(5, Number(saved.maxStep) || firstStep));
			state.step = Math.max(firstStep, Math.min(state.maxStep, Number(saved.step) || firstStep));
			$$('[data-gs-cycle]').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-gs-cycle') === state.cycle); });
			var flat = $('[data-gs-flat-rate]'); if (flat) { $('[data-gs-flat-cost-wrap]').hidden = !flat.checked; }
			$('[data-gs-first-product]').hidden = radioValue('products_mode') !== 'create';
			$('[data-gs-selling-countries]').hidden = radioValue('selling_locations') !== 'countries';
			$('[data-gs-tax-fields]').hidden = radioValue('tax_mode') !== 'manual';
			syncCustomColors();
			if (subdomainInput.value.trim()) { checkSubdomain(); }
			updatePhoneHint();
			if (value('phone')) { finalizePhone(false); }
		}

		function showAlert(message, type) {
			if (!message) { alertBox.hidden = true; alertBox.textContent = ''; return; }
			alertBox.hidden = false;
			alertBox.className = 'esm-gs-alert ' + (type === 'success' ? 'is-success' : 'is-error');
			alertBox.textContent = message;
			alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
		}

		function setFieldError(name, message) {
			// Both forms have a password field; scope to the visible one.
			var scope = registerForm.hidden && loginForm ? loginForm : registerForm;
			var err = scope.querySelector('[data-error-for="' + name + '"]') ||
				root.querySelector('[data-error-for="' + name + '"]');
			var input = field(name);
			if (err) {
				err.hidden = !message;
				err.textContent = message || '';
			}
			if (input) {
				input.setAttribute('aria-invalid', message ? 'true' : 'false');
				var wrap = input.closest('.esm-gs-field');
				if (wrap) { wrap.classList.toggle('has-error', !!message); }
			}
		}
		function clearErrors() {
			$$('[data-error-for]').forEach(function (err) { err.hidden = true; err.textContent = ''; });
			$$('.esm-gs-field.has-error').forEach(function (w) { w.classList.remove('has-error'); });
		}
		function focusField(name) {
			if (!name) { return; }
			var el = field(name) || root.querySelector('[name="' + name + '"]') ||
				root.querySelector('[data-error-for="' + name + '"]');
			if (el) {
				el.scrollIntoView({ behavior: 'smooth', block: 'center' });
				if (el.focus) { setTimeout(function () { el.focus({ preventScroll: true }); }, 80); }
			}
		}
		function applyServerFieldErrors(fields) {
			if (!fields) { return; }
			var stepFor = {
				name: 1, email: 1, password: 1, password_confirm: 1,
				business_name: 2, business_logo: 2, facebook_url: 2, instagram_url: 2, x_url: 2, tiktok_url: 2, youtube_url: 2, linkedin_url: 2, website_type: 2, website_type_id: 2, custom_website_type: 2, website_subtype: 2, website_subtype_id: 2, business_category: 2,
				template_slug: 2, color_pattern: 2, custom_colors: 2, primary_color: 2, secondary_color: 2, subdomain: 2, address: 2, business_address: 2,
				city: 2, state: 2, postcode: 2, business_postcode: 2, country: 2, phone: 2,
				products_mode: 3, first_product_name: 3, first_product_price: 3, own_products: 3, import_products: 3,
				product_categories: 3, shipping_methods: 3, flat_rate_cost: 3, free_shipping_minimum: 3,
				payment_methods: 3, selling_locations: 3, selling_countries: 3, tax_mode: 3, tax_rate: 3,
				plan_slug: 4, billing_cycle: 4, start_mode: 4
			};
			var alias = { website_type_id: 'website_type', website_subtype_id: 'website_subtype', business_category: 'website_subtype', business_address: 'address', business_postcode: 'postcode' };
			var firstStep = null;
			var firstName = null;
			Object.keys(fields).forEach(function (name) {
				setFieldError(alias[name] || name, fields[name]);
				if (!firstName && stepFor[name]) { firstName = alias[name] || name; }
				if (stepFor[name] && (firstStep === null || stepFor[name] < firstStep)) {
					firstStep = stepFor[name];
				}
			});
			if (firstStep) { goToStep(firstStep); focusField(firstName); }
		}

		// ---- Tabs -------------------------------------------------
		function showTab(tab) {
			$$('[data-gs-tab]').forEach(function (btn) {
				var active = btn.getAttribute('data-gs-tab') === tab;
				btn.classList.toggle('is-active', active);
				btn.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			if (loginForm) { loginForm.hidden = tab !== 'login'; }
			registerForm.hidden = tab !== 'register';
			progressPanel.hidden = true;
			showAlert('');
		}
		$$('[data-gs-tab]').forEach(function (btn) {
			btn.addEventListener('click', function () { showTab(btn.getAttribute('data-gs-tab')); });
		});

		// Show/hide password.
		$$('[data-gs-show-password]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var input = btn.parentElement.querySelector('input');
				var show = input.type === 'password';
				input.type = show ? 'text' : 'password';
				btn.textContent = show ? 'Hide' : 'Show';
			});
		});

		// ---- Options ----------------------------------------------
		function planPrice(plan, cycle) {
			var row = (plan.prices || []).filter(function (p) { return p.billing_cycle === cycle; })[0];
			if (!row) { row = (plan.prices || [])[0]; }
			if (!row) { return null; }
			return {
				amount: row.promo_price != null ? row.promo_price : row.price,
				currency: row.currency,
				trialEnabled: !!row.trial_enabled,
				trialDays: row.trial_days || 0
			};
		}

		function limitLine(plan) {
			var lines = [];
			var limits = plan.limits || {};
			function fmt(key, label, unit) {
				var l = limits[key];
				if (!l) { return; }
				if (l.unlimited) { lines.push('Unlimited ' + label); }
				else if (l.value != null && Number(l.value) > 0) {
					lines.push(Number(l.value).toLocaleString() + (unit || '') + ' ' + label);
				}
			}
			fmt('websites', 'website(s)');
			fmt('products', 'Product SKUs');
			if (limits.storage) {
				var s = limits.storage;
				if (s.unlimited) { lines.push('Unlimited storage'); }
				else if (s.value) {
					var gb = Number(s.value) / 1024;
					lines.push((gb >= 1 ? gb + ' GB' : s.value + ' MB') + ' storage');
				}
			}
			fmt('employees', 'staff accounts');
			return lines;
		}

		function renderMiniPlans() {
			var box = $('[data-gs-mini-plans]');
			if (!box || !state.options) { return; }
			box.innerHTML = state.options.plans.map(function (plan) {
				var p = planPrice(plan, 'monthly');
				return '<div class="esm-gs-mini-plan"><strong>' + esc(plan.name) + '</strong><span>' +
					(p ? esc(money(p.amount, p.currency)) + '/month' : 'Custom pricing') +
					(p && p.trialEnabled ? ' · ' + trialLabel(p.trialDays) : (p ? '' : ' · Custom pricing')) +
					'</span></div>';
			}).join('');
		}

		function planBlocked(plan) {
			// Every plan is a single website and owners can create
			// many websites, each with its own plan — no plan is
			// blocked by website count.
			return false;
		}

		function renderPlanContext() {
			var box = $('[data-gs-plan-context]');
			if (!box) { return; }
			if (!addMode || !addContext) { box.hidden = true; return; }
			var usage = Number(addContext.usage || 0);
			var limit = addContext.website_limit;
			var text;
			if (addContext.can_reuse) {
				text = 'Your current ' + addContext.current_plan_name + ' plan covers this website (' +
					usage + (limit == null ? '' : ' of ' + limit) + ' website(s) used) — keep it selected and there is no new subscription.';
			} else if (addContext.current_plan_name) {
				text = 'You have ' + usage + ' website(s). Every plan covers one website, so choose a plan for this new website — ' +
					(addContext.trial_available === false
						? 'you have used your ' + (addContext.trial_limit || 3) + ' trial websites, so this one starts paid (paid websites have no limit).'
						: 'trial websites: ' + (addContext.trial_used || 0) + ' of ' + (addContext.trial_limit || 3) + ' used; paid websites have no limit.');
			} else {
				text = 'Choose a plan for your new website.';
			}
			box.hidden = false;
			box.textContent = text;
		}

		function selectedTemplate() {
			var slug = value('template_slug');
			if (!slug || !state.options) { return null; }
			return (state.options.templates || []).filter(function (t) { return t.slug === slug; })[0] || null;
		}
		function effectiveTemplate() {
			// Auto resolves server-side and can be premium
			// (Fashion/Jewelry -> Fashion Modern): eligibility must
			// use the resolved design, exactly like the server.
			var chosen = selectedTemplate();
			if (chosen || !state.options) { return chosen; }
			var subtype = currentSubtype();
			var type = currentType();
			var slug = (subtype && subtype.auto_template_slug) || (type && type.auto_template_slug) || '';
			return (state.options.templates || []).filter(function (t) { return t.slug === slug; })[0] || null;
		}
		function planEligibleForTemplate(plan) {
			var template = effectiveTemplate();
			if (!template || !plan) { return true; }
			if (template.is_premium && (plan.features || []).indexOf('premium_themes') < 0) { return false; }
			if ((plan.templates || []).length && plan.templates.indexOf(template.slug) < 0) { return false; }
			return true;
		}
		function renderTemplateNotice() {
			var template = effectiveTemplate();
			var html = '';
			if (template && template.is_premium) {
				html = '<strong>Premium template:</strong> “' + esc(template.name) + '” needs a plan that includes premium designs. ' +
					'Choose an eligible plan in the Plan step, or use a free template. Your entered details stay saved.' +
					'<div class="esm-gs-notice-actions">' +
					'<button type="button" class="esm-gs-btn esm-gs-btn-ghost" data-gs-use-free-template>Use a free template</button>' +
					'<button type="button" class="esm-gs-btn esm-gs-btn-primary" data-gs-choose-eligible-plan>Choose eligible plan</button></div>';
			}
			['[data-gs-template-notice]', '[data-gs-plan-template-notice]'].forEach(function (sel) {
				var box = $(sel);
				if (box) { box.innerHTML = html; box.hidden = !html; }
			});
			$$('[data-gs-use-free-template]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					var select = $('[data-gs-template]');
					var free = Array.prototype.filter.call(select.options, function (o) { return o.value && o.textContent.indexOf('Premium') < 0; })[0];
					select.value = free ? free.value : '';
					setFieldError('template_slug', '');
					updateTemplateCardSelection();
					renderTemplateNotice();
					renderPlans();
					queueSave();
					if (state.step === 4) { showAlert('Free template selected. Choose any plan to continue.', 'success'); }
				});
			});
			$$('[data-gs-choose-eligible-plan]').forEach(function (btn) {
				btn.addEventListener('click', function () { showAlert(''); goToStep(4); });
			});
		}
		function renderPlans() {
			var box = $('[data-gs-plans]');
			if (!box || !state.options) { return; }
			renderPlanContext();
			renderTemplateNotice();
			var template = effectiveTemplate();
			if (template && template.is_premium) {
				var selected = selectedPlan();
				if (selected && !planEligibleForTemplate(selected)) {
					// No default: never auto-switch plan; user chooses an eligible one.
					state.planSlug = '';
				}
			}
			if (!(state.options.plans || []).length) {
				box.innerHTML = '<p class="esm-gs-muted">Plans are loading… if this stays empty, please refresh the page.</p>';
				renderStartChoice();
				return;
			}
			box.innerHTML = state.options.plans.map(function (plan) {
				var p = planPrice(plan, state.cycle || 'monthly');
				var pYear = planPrice(plan, 'yearly');
				var featureKeys = (plan.features || []).slice();
				['website_hosting_ssl', 'custom_domain'].reverse().forEach(function (key) {
					var i = featureKeys.indexOf(key);
					if (i > -1) { featureKeys.splice(i, 1); featureKeys.unshift(key); }
				});
				var features = featureKeys
					.flatMap(function (key) { var label = FEATURE_LABELS[key]; return Array.isArray(label) ? label : (label ? [label] : []); })
					.slice(0, 4);
				var lines = limitLine(plan).concat(features).slice(0, 6);
				var premiumBlocked = !planEligibleForTemplate(plan);
				var blocked = planBlocked(plan) || premiumBlocked || !p;
				var isCurrent = addMode && addContext && plan.slug === addContext.current_plan_slug;
				var badge = isCurrent
					? (addContext.can_reuse ? 'Current plan — included' : 'Current plan')
					: (plan.badge || (plan.is_recommended ? 'Most popular' : ''));
				return '<button type="button" class="esm-gs-plan' +
					(plan.slug === state.planSlug ? ' is-selected' : '') +
					(blocked ? ' is-blocked' : '') +
					'" data-gs-plan="' + esc(plan.slug) + '" aria-pressed="' +
					(plan.slug === state.planSlug ? 'true' : 'false') + '"' +
					(blocked ? ' disabled title="' + (!p ? 'Custom pricing — contact us for Enterprise' : premiumBlocked ? 'Premium template not included in this plan' : 'Not enough websites on this plan') + '"' : '') + '>' +
					(badge ? '<span class="esm-gs-plan-badge">' + esc(badge) + '</span>' : '') +
					'<span class="esm-gs-plan-name">' + esc(plan.name) + '</span>' +
					'<span class="esm-gs-plan-price">' + (p ? (state.cycle ? esc(money(p.amount, p.currency)) + '<small> / ' + (state.cycle === 'yearly' ? 'year' : 'month') + '</small>' : esc(money(p.amount, p.currency)) + '<small> / month</small>' + (pYear ? ' · ' + esc(money(pYear.amount, pYear.currency)) + '<small> / year</small>' : '')) : 'Custom pricing') + '</span>' +
					(premiumBlocked
						? '<span class="esm-gs-plan-trial is-premium-blocked">Premium template not included</span>'
						: template && template.is_premium
							? '<span class="esm-gs-plan-trial">Includes premium template ✓</span>'
							: blocked
								? '<span class="esm-gs-plan-trial">Not enough websites — choose a bigger plan</span>'
						: isCurrent && addContext.can_reuse
							? '<span class="esm-gs-plan-trial">Included in your current plan</span>'
							: p && p.trialEnabled
								? '<span class="esm-gs-plan-trial">' + trialLabel(p.trialDays) + '</span>'
								: '<span class="esm-gs-plan-trial">' + (p ? 'Paid plan' : 'Contact us for Enterprise pricing') + '</span>') +
					'<ul>' + lines.map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('') + '</ul>' +
					'</button>';
			}).join('');
			$$('[data-gs-plan]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					state.planSlug = btn.getAttribute('data-gs-plan');
					setFieldError('plan_slug', '');
					renderPlans();
				});
			});
			renderStartChoice();
		}

		// Trial or Paid choice (v1.20.1): Start free trial (no
		// card) or Pay now (Stripe Checkout). Paid is honestly
		// disabled when Stripe is not configured; trial is
		// disabled when the selected plan has no trial. Hidden
		// when the current plan already covers this website.
		function renderStartChoice() {
			var box = $('[data-gs-start-choice]');
			if (!box || !state.options) { return; }
			var plan = selectedPlan();
			var price = plan ? planPrice(plan, state.cycle) : null;
			var reuse = addMode && addContext && addContext.can_reuse && plan && plan.slug === addContext.current_plan_slug;
			if (reuse || !plan || !state.cycle) { box.innerHTML = ''; box.hidden = true; return; }
			box.hidden = false;
			var trialCapped = addMode && addContext && addContext.trial_available === false;
			var trialOk = !!(price && price.trialEnabled && price.trialDays > 0) && !trialCapped;
			var stripe = state.options.stripe || {};
			var paidOk = !!stripe.configured;
			// No default start mode; invalid saved choice clears.
			if ((state.startMode === 'trial' && !trialOk) || (state.startMode === 'paid' && !paidOk)) { state.startMode = ''; }
			box.innerHTML =
				'<p class="esm-gs-start-title">How do you want to start?</p>' +
				'<div class="esm-gs-start-options">' +
				'<button type="button" class="esm-gs-start-option' + (state.startMode === 'trial' ? ' is-selected' : '') + '" data-gs-start="trial" aria-pressed="' + (state.startMode === 'trial') + '"' + (trialOk ? '' : ' disabled') + '>' +
				'<strong>Start free trial</strong><small>' + (trialOk ? (Number(price.trialDays) === 30 ? '1 month free' : price.trialDays + ' days free') + ' · No payment or card needed' : (trialCapped ? 'Max ' + (addContext.trial_limit || 3) + ' trial websites used' : (price ? 'No free trial on this plan' : 'Custom pricing — contact us'))) + '</small></button>' +
				'<button type="button" class="esm-gs-start-option' + (state.startMode === 'paid' ? ' is-selected' : '') + '" data-gs-start="paid" aria-pressed="' + (state.startMode === 'paid') + '"' + (paidOk ? '' : ' disabled') + '>' +
				'<strong>Pay now</strong><small>' + (paidOk ? 'Secure Stripe Checkout' + (stripe.mode === 'test' ? ' (test mode)' : '') : 'Online payment is not available yet') + '</small></button>' +
				'</div>';
			$$('[data-gs-start]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					state.startMode = btn.getAttribute('data-gs-start');
					setFieldError('start_mode', '');
					renderStartChoice();
				});
			});
		}

		function currentType() {
			var id = Number(value('website_type_id'));
			return (state.options.website_types || []).filter(function (t) { return t.id === id; })[0] || null;
		}
		function currentSubtype() {
			var type = currentType();
			var id = Number(value('website_subtype_id'));
			if (!type || !id) { return null; }
			return (type.subtypes || type.categories || []).filter(function (c) { return c.id === id; })[0] || null;
		}
		function renderSubtypes(keepValue) {
			var select = $('[data-gs-subtype]');
			if (!select) { return; }
			var type = currentType();
			var current = keepValue ? (select.value || (state.savedFields && state.savedFields.website_subtype_id) || '') : '';
			if (!type) {
				select.innerHTML = '<option value="">Select website type first</option>';
				select.disabled = true;
				return;
			}
			var subtypes = type.subtypes || type.categories || [];
			select.disabled = false;
			select.innerHTML = '<option value="">Select website subtype</option>' +
				subtypes.map(function (c) {
					return '<option value="' + c.id + '">' + esc((c.icon ? c.icon + ' ' : '') + c.name) + '</option>';
				}).join('');
			if (current && subtypes.some(function (c) { return String(c.id) === String(current); })) {
				select.value = current;
			} else if (subtypes.length) {
				// Sensible default: first subtype, owner can change.
				select.value = String(subtypes[0].id);
			}
			var hint = $('[data-gs-subtype-hint]');
			var subtype = currentSubtype();
			if (hint) {
				hint.textContent = subtype
					? 'Designs, sample products (' + (subtype.sample_dataset || 'general') + ') and categories adjust for ' + subtype.name + '.'
					: 'Designs, sample products and categories adjust to your subtype.';
			}
			var cats = field('product_categories');
			if (cats && subtype && subtype.suggested_categories && subtype.suggested_categories.length) {
				cats.placeholder = 'Auto: ' + subtype.suggested_categories.join(', ');
			}
		}
		function subtypeKeywords(subtype) {
			if (!subtype) { return []; }
			return subtype.slug.split('-').filter(function (w) { return w.length > 2 && ['restaurant','store','general','products','clothing'].indexOf(w) < 0; });
		}
		function templatePreviewImage(t) {
			return t.preview_image || t.screenshot_url || '';
		}
		function templateDemoUrl(t) {
			return t.demo_url || t.preview_url || '';
		}
		// Preview cards under the design select: screenshot, name,
		// Preview (live demo, new tab) and a clear selected state.
		// The select stays the form value; cards sync both ways.
		function renderTemplateCards(matching, autoLabel) {
			var wrap = $('[data-gs-template-cards]');
			if (!wrap) { return; }
			var selected = $('[data-gs-template]').value;
			function card(slug, name, image, demoUrl, premium, isAuto) {
				var isSelected = slug === selected;
				return '<div class="esm-gs-template-card' + (isSelected ? ' is-selected' : '') + '" role="radio" tabindex="0" aria-checked="' + (isSelected ? 'true' : 'false') + '" data-gs-template-card="' + esc(slug) + '">' +
					(image
						? '<img class="esm-gs-template-thumb" src="' + esc(image) + '" alt="' + esc(name) + ' preview" loading="lazy">'
						: '<span class="esm-gs-template-thumb esm-gs-template-thumb-auto" aria-hidden="true">' + (isAuto ? 'Auto' : 'Preview') + '</span>') +
					'<span class="esm-gs-template-card-name">' + esc(name) + (premium ? ' <span class="esm-gs-template-premium">Premium</span>' : '') + '</span>' +
					'<span class="esm-gs-template-card-actions">' +
						(demoUrl ? '<a class="esm-gs-template-preview-link" href="' + esc(demoUrl) + '" target="_blank" rel="noopener">Preview</a>' : '') +
						'<span class="esm-gs-template-selected-label">' + (isSelected ? 'Selected ✓' : 'Select') + '</span>' +
					'</span></div>';
			}
			wrap.innerHTML = matching.map(function (t) {
				return card(t.slug, t.name, templatePreviewImage(t), templateDemoUrl(t), !!t.is_premium, false);
			}).join('');
			$$('[data-gs-template-card]').forEach(function (el) {
				function choose() {
					var select = $('[data-gs-template]');
					select.value = el.getAttribute('data-gs-template-card');
					select.dispatchEvent(new Event('change', { bubbles: true }));
				}
				el.addEventListener('click', function (e) {
					if (e.target.closest('a')) { return; } // Preview link opens the demo.
					choose();
				});
				el.addEventListener('keydown', function (e) {
					if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(); }
				});
			});
		}
		function updateTemplateCardSelection() {
			var wrap = $('[data-gs-template-cards]');
			if (!wrap) { return; }
			var selected = $('[data-gs-template]').value;
			$$('[data-gs-template-card]').forEach(function (el) {
				var isSelected = el.getAttribute('data-gs-template-card') === selected;
				el.classList.toggle('is-selected', isSelected);
				el.setAttribute('aria-checked', isSelected ? 'true' : 'false');
				var label = el.querySelector('.esm-gs-template-selected-label');
				if (label) { label.textContent = isSelected ? 'Selected ✓' : 'Select'; }
			});
		}
		function renderTemplates() {
			var select = $('[data-gs-template]');
			var type = currentType();
			var subtype = currentSubtype();
			var keywords = subtypeKeywords(subtype);
			var matching = (state.options.templates || []).filter(function (t) {
				return !!(type && t.website_type_slug === type.slug);
			});
			if (!matching.length && type) {
				// Types without a dedicated design use general designs.
				matching = (state.options.templates || []).filter(function (t) { return t.website_type_slug === 'general-ecommerce'; });
			}
			// Subtype-relevant designs first; hide clearly unrelated
			// specialty designs (e.g. Pizza only for pizza subtypes).
			var currentSlug = select.value;
			matching = matching.filter(function (t) {
				// The deep-linked (?template=) and the currently
				// selected design are never hidden: fashion-luxury,
				// grocery-fresh and digital-creator carry specialty
				// categories (luxury/organic/courses) that the default
				// subtype does not match, which broke preselection.
				if (t.slug === state.wantedTemplate || (currentSlug && t.slug === currentSlug)) { return true; }
				// Sports Modern is the free design for every Sports subtype.
				if (type && (type.slug === 'sports-fitness' || type.slug === 'sports') && t.slug === 'sports-modern') { return true; }
				var cats = t.categories || [];
				// Only legacy cuisine specialties hide a design.
				// luxury/organic/courses are the distinguishing
				// categories of current templates (fashion-luxury,
				// all grocery, digital-creator/classic): hiding on
				// them left types with fewer than their 3 designs —
				// grocery with none on the default subtype.
				var specialty = cats.filter(function (c) { return ['pizza','indian','nepali'].indexOf(c) >= 0; });
				if (!specialty.length || !subtype) { return true; }
				return specialty.some(function (c) { return subtype.slug.indexOf(c) >= 0 || keywords.indexOf(c) >= 0; });
			}).sort(function (a, b) {
				function score(t) {
					var cats = t.categories || [];
					var n = 0;
					keywords.forEach(function (k) { if (cats.indexOf(k) >= 0 || t.slug.indexOf(k) >= 0) { n += 2; } });
					if (subtype && t.slug.indexOf(subtype.slug) >= 0) { n += 3; }
					if (type && (type.slug === 'sports-fitness' || type.slug === 'sports') && t.slug === 'sports-modern') { n += 100; }
					return n;
				}
				return score(b) - score(a);
			});
			var current = select.value;
			var autoSlug = (subtype && subtype.auto_template_slug) || (type && type.auto_template_slug) || '';
			var autoTemplate = matching.filter(function (t) { return t.slug === autoSlug; })[0];
			var shortName = function (n) { return String(n || '').replace(/^Shopeyai\s+/i, '').replace(/\s+Store$/i, ''); };
			var autoLabel = autoTemplate ? 'Auto — ' + shortName(autoTemplate.name) : 'Auto — best design';
			select.innerHTML = '<option value="">Select design template</option>' +
				matching.map(function (t) {
					return '<option value="' + esc(t.slug) + '">' + esc(shortName(t.name)) +
						(t.is_premium ? ' — Premium' : '') + '</option>';
				}).join('');
			if (current && matching.some(function (t) { return t.slug === current; })) {
				select.value = current;
			}
			// /templates/ "Use Template" deep link: preselect once.
			if (state.wantedTemplate && matching.some(function (t) { return t.slug === state.wantedTemplate; })) {
				select.value = state.wantedTemplate;
				state.wantedTemplate = '';
			}
			renderTemplateCards(matching, autoLabel);
			renderTemplateNotice();
		}

		function loadOptions() {
			return api('/owner/options').then(function (data) {
				state.options = data;
				if (data.subdomain_suffix) {
					var suffix = $('[data-gs-suffix]');
					if (suffix) { suffix.textContent = data.subdomain_suffix; }
				}
				var typeSelect = $('[data-gs-type]');
				typeSelect.innerHTML = '<option value="">Select website type</option>' +
					(data.website_types || []).map(function (t) {
						return '<option value="' + t.id + '">' + esc((t.icon ? t.icon + ' ' : '') + t.name) + '</option>';
					}).join('');

				var params = new URLSearchParams(window.location.search);
				var wanted = (params.get('plan') || '').toLowerCase();
				var slugs = (data.plans || []).map(function (p) { return p.slug; });
				if (slugs.indexOf(wanted) >= 0) { state.planSlug = wanted; }
				// No default plan (v1.20.217): only an explicit
				// ?plan= link or a saved draft choice preselects.
				if (slugs.indexOf(state.planSlug) < 0) { state.planSlug = ''; }

				// /templates/ "Use Template" deep link (?template=slug):
				// preselect its website type so the design is offered.
				var wantedTemplate = (params.get('template') || '').toLowerCase();
				var wantedTpl = (data.templates || []).filter(function (t) { return t.slug === wantedTemplate; })[0];
				if (wantedTpl) { state.wantedTemplate = wantedTemplate; }
				restoreState(); if (typeof renderLogoPreview === 'function') { renderLogoPreview(); }
				if (wantedTpl) {
					var wantedType = (data.website_types || []).filter(function (t) { return t.slug === wantedTpl.website_type_slug; })[0];
					if (wantedType) { typeSelect.value = String(wantedType.id); }
				}
				renderSubtypes(true);
				renderTemplates();
				renderMiniPlans();
				renderPlans();
				goToStep(state.step);
				if (state.restoreChat) { state.restoreChat(); }
				state.draftReady = true;
				queueSave();
			}).catch(function () {
				try { restoreState(); if (state.restoreChat) { state.restoreChat(); } } catch (e) {}
				state.draftReady = true;
				showAlert('We could not load the signup options. Please refresh the page and try again.');
			});
		}

		$('[data-gs-type]').addEventListener('change', function () {
			setFieldError('website_type', '');
			renderSubtypes(false);
			setFieldError('website_subtype', '');
			renderTemplates();
			renderPlans();
			queueSave();
		});
		var subtypeSelect = $('[data-gs-subtype]');
		if (subtypeSelect) {
			subtypeSelect.addEventListener('change', function () {
				setFieldError('website_subtype', '');
				renderSubtypes(true);
				renderTemplates();
				renderPlans();
				queueSave();
			});
		}
		$('[data-gs-template]').addEventListener('change', function () {
			setFieldError('template_slug', '');
			updateTemplateCardSelection();
			renderTemplateNotice();
			renderPlans();
			queueSave();
		});
		$$('[data-gs-cycle]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.cycle = btn.getAttribute('data-gs-cycle');
				$$('[data-gs-cycle]').forEach(function (b) {
					b.classList.toggle('is-active', b === btn);
				});
				renderPlans();
			});
		});

		// ---- Subdomain --------------------------------------------
		var subdomainInput = $('[data-gs-subdomain]');
		var subdomainStatus = $('[data-gs-subdomain-status]');
		var subdomainTimer = null;

		function setSubdomainStatus(text, cls) {
			subdomainStatus.textContent = text || '';
			subdomainStatus.className = 'esm-gs-hint' + (cls ? ' ' + cls : '');
		}
		function checkSubdomain() {
			var label = subdomainInput.value.trim().toLowerCase();
			if (!label) {
				state.subdomainState = '';
				setSubdomainStatus('');
				return Promise.resolve(false);
			}
			state.subdomainState = 'checking';
			setSubdomainStatus('Checking availability…');
			return api('/owner/subdomain-check?subdomain=' + encodeURIComponent(label))
				.then(function (data) {
					if (subdomainInput.value.trim().toLowerCase() !== label) { return false; }
					state.subdomainState = data.available ? 'ok' : 'bad';
					setSubdomainStatus(data.message, data.available ? 'is-ok' : 'is-bad');
					if (data.available) { setFieldError('subdomain', ''); }
					return data.available;
				})
				.catch(function () {
					state.subdomainState = '';
					setSubdomainStatus('');
					return false;
				});
		}
		subdomainInput.addEventListener('input', function () {
			state.subdomainTouched = true;
			subdomainInput.value = subdomainInput.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
			clearTimeout(subdomainTimer);
			subdomainTimer = setTimeout(checkSubdomain, 450);
		});

		var logoFile = $('[data-gs-logo-file]');
		function renderLogoPreview() {
			var data = value('business_logo_data');
			var wrap = $('[data-gs-logo-preview-wrap]');
			if (wrap) { wrap.hidden = !data; }
			var img = $('[data-gs-logo-preview]'); if (img && data) { img.src = data; }
			var rm = $('[data-gs-logo-remove]'); if (rm) { rm.hidden = !data; }
		}
		if (logoFile) {
			logoFile.addEventListener('change', function () {
				var file = logoFile.files && logoFile.files[0];
				if (!file) { return; }
				if (!/^image\/(png|jpeg|webp|gif)$/.test(file.type) || file.size > 2 * 1024 * 1024) {
					setFieldError('business_logo', 'Please choose a PNG, JPG, WebP or GIF logo up to 2 MB.');
					logoFile.value = ''; return;
				}
				setFieldError('business_logo', '');
				var reader = new FileReader();
				reader.onload = function () {
					field('business_logo_data').value = String(reader.result || '');
					field('business_logo_name').value = file.name;
					renderLogoPreview(); queueSave();
				};
				reader.readAsDataURL(file);
			});
			var logoRemove = $('[data-gs-logo-remove]');
			if (logoRemove) { logoRemove.addEventListener('click', function () {
				field('business_logo_data').value = ''; field('business_logo_name').value = ''; logoFile.value = '';
				renderLogoPreview(); queueSave();
			}); }
			renderLogoPreview();
		}
		// No default web address (v1.20.217): user types their
		// own store address; nothing is auto-filled for them.

		// ---- Steps --------------------------------------------------
		function goToStep(step) {
			state.step = step;
			state.maxStep = Math.max(state.maxStep, step);
			$$('[data-gs-step]').forEach(function (panel) {
				var n = Number(panel.getAttribute('data-gs-step'));
				// Chat (v1.20.213): only the CURRENT step panel is
				// open. Past steps stay visible only as answered
				// Q+A history. Future step panels stay hidden
				// until reached again -- even if maxStep/draft says
				// they were reached before. Using maxStep here
				// leaked e.g. the Shipping methods panel below the
				// type cards after going back / resuming earlier.
				var hidePanel = root.classList.contains('esm-gs-chat')
					? (n > step || (n < step && !panel.querySelector('.esm-chat-turn.is-answered')))
					: n !== step;
				setStepPanel(panel, hidePanel, n === step);
			});
			if (state.syncChatPanels) { state.syncChatPanels(); }
			$$('[data-step-indicator]').forEach(function (item) {
				var n = Number(item.getAttribute('data-step-indicator'));
				var done = n < step || (n <= state.maxStep && n < 5 && n !== step && validateStepQuiet(n));
				item.classList.toggle('is-active', n === step);
				item.classList.toggle('is-done', done);
				var btn = item.querySelector('[data-gs-step-link]');
				var num = item.querySelector('[data-gs-step-number]');
				if (num) { num.textContent = done ? '✓' : String(n - firstStep + 1); }
				if (btn) {
					btn.disabled = !(n < step || n <= state.maxStep);
					btn.setAttribute('aria-current', n === step ? 'step' : 'false');
					btn.title = btn.disabled ? '' : 'Go to this step';
				}
			});
			var total = 5 - firstStep + 1;
			var bar = $('[data-gs-step-progress]');
			if (bar) { bar.style.width = Math.round(((step - firstStep + 1) / total) * 100) + '%'; }
			$('[data-gs-back]').hidden = step === firstStep;
			$('[data-gs-next]').hidden = step === 5;
			$('[data-gs-create]').hidden = step !== 5;
			// Re-sync chat after nav buttons reset above, so
			// the type question keeps its own Continue only
			// (nav Send hidden there, v1.20.214).
			if (state.syncChatPanels) { state.syncChatPanels(); }
			if (step === 5) { renderReview(); }
			queueSave();
		}
		function validateStepQuiet(step) {
			// Lightweight completion check for stepper checkmarks;
			// full validation (with errors) runs on Continue/submit.
			if (step === 1) { return !!(value('name') && value('email')); }
			if (step === 2) { return !!(value('business_name') && value('website_type_id') && value('website_subtype_id') && subdomainInput.value.trim() && value('address') && value('city') && value('state') && value('postcode') && parsePhone(value('phone'), phoneCountry()).valid); }
			if (step === 3) { return !!(radioValue('products_mode') && checkedValues('shipping_methods').length && checkedValues('payment_methods').length && radioValue('selling_locations') && radioValue('tax_mode')); }
			if (step === 4) { return !!state.cycle && !!state.planSlug && planEligibleForTemplate(selectedPlan()); }
			return false;
		}
		$$('[data-gs-step-link]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var target = Number(btn.getAttribute('data-gs-step-link'));
				if (target <= state.maxStep) { showAlert(''); goToStep(target); }
			});
		});

		function normalizeHex(v) { v = String(v || '').trim(); if (/^[0-9a-fA-F]{6}$/.test(v)) { v = '#' + v; } return /^#[0-9a-fA-F]{6}$/.test(v) ? v.toLowerCase() : ''; }
		function validHex(v) { return !!normalizeHex(v); }
		function syncCustomColors() {
			var wrap = $('[data-gs-custom-colors]'); if (!wrap) { return; }
			wrap.hidden = radioValue('color_pattern') !== 'custom';
			['primary_color','secondary_color'].forEach(function (name) {
				var hex = normalizeHex(value(name));
				var picker = root.querySelector('[data-gs-color-picker="' + name + '"]');
				if (hex && picker) { picker.value = hex; }
				var sw = root.querySelector('[data-gs-custom-swatch="' + name.replace('_color','') + '"]');
				if (sw) { sw.style.background = hex || '#ffffff'; }
			});
		}
		$$('[name="color_pattern"]').forEach(function (el) { el.addEventListener('change', syncCustomColors); });
		$$('[data-gs-color-picker]').forEach(function (picker) {
			picker.addEventListener('input', function () {
				var input = field(picker.getAttribute('data-gs-color-picker'));
				if (input) { input.value = picker.value.toUpperCase(); input.dispatchEvent(new Event('input', { bubbles: true })); }
				syncCustomColors();
			});
		});
		$$('[data-gs-color-hex]').forEach(function (input) {
			input.addEventListener('input', syncCustomColors);
			input.addEventListener('blur', function () { var hex = normalizeHex(input.value); if (hex) { input.value = hex.toUpperCase(); } syncCustomColors(); });
		});
		function validateStep(step) {
			clearErrors();
			var ok = true;
			var firstInvalid = null;
			function fail(name, message) { setFieldError(name, message); if (!firstInvalid) { firstInvalid = name; } ok = false; }

			if (step === 1) {
				if (!value('name')) { fail('name', 'Please enter your name.'); }
				var email = value('email');
				if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { fail('email', 'Please enter a valid email address.'); }
				var pw = field('password').value;
				if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/[0-9]/.test(pw)) {
					fail('password', 'Password must be at least 8 characters, with a letter and a number.');
				}
				if (field('password_confirm').value !== pw) {
					fail('password_confirm', 'Passwords do not match.');
				}
			}
			if (step === 2) {
				if (!value('template_slug')) { fail('template_slug', 'Please choose a design template.'); }
				if (!checkedValues('color_pattern').length) { fail('color_pattern', 'Please choose your store colors.'); }
				if (radioValue('color_pattern') === 'custom' && (!validHex(value('primary_color')) || !validHex(value('secondary_color')))) { fail('custom_colors', 'Please fill your Primary color and Secondary color (for example #0866F5).'); }
				if (!value('business_name')) { fail('business_name', 'Please enter your business name.'); }
				if (!value('website_type_id')) { fail('website_type', 'Please choose your website type.'); }
				if (!value('website_subtype_id')) { fail('website_subtype', 'Please choose your website subtype.'); }
				var label = subdomainInput.value.trim();
				if (!label) { fail('subdomain', 'Please choose a website address.'); }
				else if (state.subdomainState === 'bad') {
					fail('subdomain', subdomainStatus.textContent || 'That website address is not available.');
				}
				if (!value('address')) { fail('address', 'Please enter your street address.'); }
				if (!value('city')) { fail('city', 'Please enter your city.'); }
				if (!value('state')) { fail('state', 'Please enter your state or province.'); }
				if (!/^[A-Za-z0-9][A-Za-z0-9 -]{1,9}$/.test(value('postcode'))) { fail('postcode', 'Please enter a valid ZIP or postal code.'); }
				if (!value('country')) { fail('country', 'Please choose your country.'); }
				if (!finalizePhone(false)) {
					fail('phone', 'Please enter a valid phone number for your country (' + phoneHint(phoneCountry()) + ').');
				}
			}
			if (step === 3) {
				if (!radioValue('products_mode')) { fail('products_mode', 'Please choose how to add products.'); }
				if (!radioValue('selling_locations')) { fail('selling_locations', 'Please choose where you will sell.'); }
				if (radioValue('selling_locations') === 'countries' && !checkedValues('selling_countries').length) { fail('selling_countries', 'Please choose at least one country.'); }
				if (!radioValue('tax_mode')) { fail('tax_mode', 'Please choose how to handle tax.'); }
				if (radioValue('products_mode') === 'create' && !value('first_product_name')) {
					fail('first_product_name', 'Please enter your first product name.');
				}
				if (radioValue('products_mode') === 'import' && state.csvRows.length && !mappedProducts()) {
					fail('import_products', 'Please match Name, Category and Price columns.');
				}
				if (!checkedValues('shipping_methods').length) { fail('shipping_methods', 'Please choose at least one shipping method.'); }
				if (!checkedValues('payment_methods').length) { fail('payment_methods', 'Please choose at least one payment method.'); }
			}
			if (step === 4) {
				if (!state.cycle) { fail('billing_cycle', 'Please choose Monthly or Yearly.'); }
				if (!state.planSlug) { fail('plan_slug', 'Please choose a plan.'); }
				var reusePlan = addMode && addContext && addContext.can_reuse && state.planSlug === addContext.current_plan_slug;
				if (state.planSlug && state.cycle && !reusePlan && !state.startMode) { fail('start_mode', 'Please choose how to start: free trial or pay now.'); }
				else if (!planEligibleForTemplate(selectedPlan())) {
					fail('plan_slug', 'This premium template is not included in the selected plan. Choose an eligible plan above, or use a free template. Your details are preserved.');
					renderTemplateNotice();
				}
			}
			if (!ok) { focusField(firstInvalid); }
			return ok;
		}

		$('[data-gs-next]').addEventListener('click', function () {
			showAlert('');
			if (state.step === 2 && state.subdomainState === 'checking') {
				checkSubdomain().then(function () {
					if (validateStep(2)) { goToStep(3); }
				});
				return;
			}
			if (validateStep(state.step)) { goToStep(Math.min(5, state.step + 1)); }
		});
		$('[data-gs-back]').addEventListener('click', function () {
			showAlert('');
			goToStep(Math.max(firstStep, state.step - 1));
		});

		function checkedValues(name) {
			return $$('input[name="' + name + '"]:checked').map(function (el) { return el.value; });
		}
		var methodLabels = {
			free_shipping: 'Free shipping', flat_rate: 'Flat rate', local_pickup: 'Local pickup',
			cash_on_delivery: 'Cash on delivery', bank_transfer: 'Bank transfer',
			stripe: 'Card payments (Stripe)', paypal: 'PayPal'
		};
		function radioValue(name) {
			var el = registerForm.querySelector('input[name="' + name + '"]:checked');
			return el ? el.value : '';
		}
		function methodNames(name) {
			return checkedValues(name).map(function (v) { return methodLabels[v] || v; }).join(', ');
		}
		var flatRateToggle = $('[data-gs-flat-rate]');
		if (flatRateToggle) {
			flatRateToggle.addEventListener('change', function () {
				$('[data-gs-flat-cost-wrap]').hidden = !flatRateToggle.checked;
			});
		}
		$$('input[name="products_mode"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				$('[data-gs-first-product]').hidden = radioValue('products_mode') !== 'create';
				$('[data-gs-import]').hidden = radioValue('products_mode') !== 'import';
			});
		});

		// ---- CSV import: format download, upload, column mapping ----
		var csvTemplateBtn = $('[data-gs-csv-template]');
		if (csvTemplateBtn) {
			csvTemplateBtn.addEventListener('click', function () {
				var csv = 'Name,Category,Price,Description,SKU,Stock\n' +
					'Chicken Burger,Burgers,9.99,Grilled chicken burger,BRG-001,50\n' +
					'Veg Pizza,Pizza,12.99,Fresh veggie pizza,PZA-001,30\n';
				var blob = new Blob([csv], { type: 'text/csv' });
				var a = document.createElement('a');
				a.href = URL.createObjectURL(blob);
				a.download = 'myecommercey-products-format.csv';
				document.body.appendChild(a);
				a.click();
				a.remove();
			});
		}
		function parseCsv(text) {
			var rows = [], row = [], cell = '', quoted = false;
			for (var i = 0; i < text.length; i++) {
				var ch = text[i];
				if (quoted) {
					if (ch === '"' && text[i + 1] === '"') { cell += '"'; i++; }
					else if (ch === '"') { quoted = false; }
					else { cell += ch; }
				} else if (ch === '"') { quoted = true; }
				else if (ch === ',') { row.push(cell); cell = ''; }
				else if (ch === '\n' || ch === '\r') {
					if (ch === '\r' && text[i + 1] === '\n') { i++; }
					row.push(cell); cell = '';
					if (row.length > 1 || row[0].trim() !== '') { rows.push(row); }
					row = [];
				} else { cell += ch; }
			}
			row.push(cell);
			if (row.length > 1 || row[0].trim() !== '') { rows.push(row); }
			return rows;
		}
		function guessColumn(headers, names) {
			for (var i = 0; i < headers.length; i++) {
				if (names.indexOf(headers[i].trim().toLowerCase()) !== -1) { return i; }
			}
			return -1;
		}
		function mappedProducts() {
			var map = {};
			$$('[data-gs-map]').forEach(function (sel) {
				map[sel.getAttribute('data-gs-map')] = sel.value === '' ? -1 : Number(sel.value);
			});
			if (map.name < 0 || map.category < 0 || map.price < 0) { return null; }
			var products = [];
			state.csvRows.forEach(function (row) {
				var name = (row[map.name] || '').trim();
				if (!name) { return; }
				products.push({
					name: name,
					category: (row[map.category] || '').trim(),
					price: (row[map.price] || '').replace(/[^0-9.]/g, ''),
					description: map.description >= 0 ? (row[map.description] || '').trim() : '',
					sku: map.sku >= 0 ? (row[map.sku] || '').trim() : '',
					stock: map.stock >= 0 ? (row[map.stock] || '').replace(/[^0-9]/g, '') : ''
				});
			});
			return products.slice(0, 200);
		}
		function renderCsvPreview() {
			var products = mappedProducts();
			var status = $('[data-gs-csv-status]');
			var preview = $('[data-gs-csv-preview]');
			if (!products) {
				status.textContent = 'Please match Name, Category and Price columns.';
				preview.innerHTML = '';
				return;
			}
			status.textContent = products.length + ' products ready to import.';
			preview.innerHTML = '<table><tr><th>Name</th><th>Category</th><th>Price</th></tr>' +
				products.slice(0, 5).map(function (p) {
					return '<tr><td>' + esc(p.name) + '</td><td>' + esc(p.category) + '</td><td>' + esc(p.price) + '</td></tr>';
				}).join('') + '</table>';
		}
		var csvFile = $('[data-gs-csv-file]');
		if (csvFile) {
			csvFile.addEventListener('change', function () {
				var file = csvFile.files && csvFile.files[0];
				if (!file) { return; }
				var reader = new FileReader();
				reader.onload = function () {
					var rows = parseCsv(String(reader.result || ''));
					if (rows.length < 2) {
						$('[data-gs-csv-status]').textContent = 'That CSV has no product rows. Download the format and try again.';
						return;
					}
					state.csvHeaders = rows[0];
					state.csvRows = rows.slice(1);
					var guesses = {
						name: guessColumn(state.csvHeaders, ['name', 'product name', 'product', 'title']),
						category: guessColumn(state.csvHeaders, ['category', 'categories', 'product category']),
						price: guessColumn(state.csvHeaders, ['price', 'regular price', 'amount', 'cost']),
						description: guessColumn(state.csvHeaders, ['description', 'details']),
						sku: guessColumn(state.csvHeaders, ['sku', 'code']),
						stock: guessColumn(state.csvHeaders, ['stock', 'quantity', 'qty', 'inventory'])
					};
					$$('[data-gs-map]').forEach(function (sel) {
						var key = sel.getAttribute('data-gs-map');
						sel.innerHTML = '<option value="">— Not in my file —</option>' +
							state.csvHeaders.map(function (h, i) {
								return '<option value="' + i + '">' + esc(h) + '</option>';
							}).join('');
						if (guesses[key] >= 0) { sel.value = String(guesses[key]); }
						sel.onchange = renderCsvPreview;
					});
					$('[data-gs-csv-mapping]').hidden = false;
					renderCsvPreview();
				};
				reader.readAsText(file);
			});
		}
		$$('input[name="selling_locations"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				$('[data-gs-selling-countries]').hidden = radioValue('selling_locations') !== 'countries';
			});
		});
		$$('input[name="tax_mode"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				$('[data-gs-tax-fields]').hidden = radioValue('tax_mode') !== 'manual';
			});
		});

		function selectedPlan() {
			return (state.options.plans || []).filter(function (p) { return p.slug === state.planSlug; })[0] || null;
		}
		function renderReview() {
			var type = currentType();
			var plan = selectedPlan();
			var price = plan ? planPrice(plan, state.cycle) : null;
			var templateSelect = $('[data-gs-template]');
			var templateLabel = templateSelect.options[templateSelect.selectedIndex]
				? templateSelect.options[templateSelect.selectedIndex].text : 'Auto';
			var suffix = (state.options && state.options.subdomain_suffix) || config.subdomainSuffix || '';
			var rows = [
				['Name', addMode && config.owner ? config.owner.name : value('name')],
				['Email', addMode && config.owner ? config.owner.email : value('email')],
				['Business', value('business_name')],
				['Logo', value('business_logo_data') ? ('Uploaded logo' + (value('business_logo_name') ? ': ' + value('business_logo_name') : '')) : ('Text logo: ' + value('business_name'))],
				['Type', type ? type.name : ''],
				['Design', templateLabel + (effectiveTemplate() && effectiveTemplate().is_premium ? ' (Premium)' : '')],
				['Color pattern', (function () {
					var checked = $('input[name="color_pattern"]:checked');
					if (checked && checked.value === 'custom') { return 'Custom colors: Primary ' + normalizeHex(value('primary_color')).toUpperCase() + ', Secondary ' + normalizeHex(value('secondary_color')).toUpperCase(); }
					return checked ? (checked.getAttribute('data-gs-pattern-name') || checked.value) : 'Ocean Blue';
				})()],
				['Store address', subdomainInput.value.trim() + suffix],
				['Address', [value('address'), value('city'), value('state'), value('postcode'), value('country')].filter(Boolean).join(', ')],
				['Phone', value('phone')],
				['Products', radioValue('products_mode') === 'import'
					? ((mappedProducts() || []).length ? ('Import ' + mappedProducts().length + ' products from CSV') : 'Import products later')
					: radioValue('products_mode') === 'create' ? ('Create ' + collectOwnProducts(true).length + ' product(s): ' + collectOwnProducts(true).map(function (item) { return item.name; }).join(', '))
					: 'Sample products'],
				['Categories', (function () { var cats = value('product_categories').split(',').map(function (c) { return c.trim(); }).filter(Boolean); collectOwnProducts(true).forEach(function (item) { if (item.category && cats.indexOf(item.category) < 0) { cats.push(item.category); } }); return cats.join(', '); })() || (currentSubtype() && currentSubtype().suggested_categories ? 'Auto: ' + currentSubtype().suggested_categories.join(', ') : 'Auto for my subtype')],
				['Shipping', methodNames('shipping_methods')],
				['Payment', methodNames('payment_methods')],
				['Sell to', radioValue('selling_locations') === 'worldwide' ? 'Worldwide'
					: radioValue('selling_locations') === 'countries' ? checkedValues('selling_countries').join(', ')
					: 'Only my country'],
				['Tax', radioValue('tax_mode') === 'manual' ? ('Charge tax ' + (value('tax_rate') || '0') + '%')
					: radioValue('tax_mode') === 'exempt' ? 'Tax exempt' : 'Set up later'],
				['Plan', plan && price ? plan.name + ' — ' + money(price.amount, price.currency) +
					'/' + (state.cycle === 'yearly' ? 'year' : 'month') +
					(state.startMode === 'paid' ? ' — Pay now with Stripe' : price.trialEnabled ? ' (' + trialLabel(price.trialDays) + ', no payment or card needed)' : '') : (plan ? plan.name : '')]
			];
			var groups = addMode ? [
				['Website', 2, rows.slice(2, 10)],
				['Store setup', 3, rows.slice(10, 16)],
				['Plan', 4, rows.slice(16)]
			] : [
				['Account', 1, rows.slice(0, 2)],
				['Website', 2, rows.slice(2, 10)],
				['Store setup', 3, rows.slice(10, 16)],
				['Plan', 4, rows.slice(16)]
			];
			$('[data-gs-review]').innerHTML = groups.map(function (group) {
				return '<section class="esm-gs-review-group"><div class="esm-gs-review-head"><h4>' + esc(group[0]) + '</h4>' +
					'<button type="button" class="esm-gs-edit-link" data-gs-edit-step="' + group[1] + '">Edit</button></div><dl>' +
					group[2].map(function (row) {
						return '<dt>' + esc(row[0]) + '</dt><dd>' + esc(row[1] || '—') + '</dd>';
					}).join('') + '</dl></section>';
			}).join('');
			$$('[data-gs-edit-step]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					showAlert('');
					goToStep(Number(btn.getAttribute('data-gs-edit-step')));
				});
			});
		}

		// ---- Progress -----------------------------------------------
		function showProgress(title, label, percent, keepState) {
			if (!keepState) { clearSavedState(); }
			registerForm.hidden = true;
			if (loginForm) { loginForm.hidden = true; }
			progressPanel.hidden = false;
			$$('[data-gs-tab]').forEach(function (btn) { btn.disabled = true; });
			$('[data-gs-progress-title]').textContent = title;
			setProgress(percent || 0, label || '');
		}
		function setProgress(percent, label) {
			percent = Math.max(0, Math.min(100, Number(percent) || 0));
			$('[data-gs-progress-fill]').style.width = percent + '%';
			$('[data-gs-progressbar]').setAttribute('aria-valuenow', String(percent));
			if (label) { $('[data-gs-progress-label]').textContent = label; }
		}
		function showResult(html) {
			$('[data-gs-result]').innerHTML = html;
		}

		function pollJob(jobId, store) {
			var started = Date.now();
			var shownPercent = 2; // never move the bar backwards to 0%
			var lastChange = Date.now();
			function elapsed() {
				var s = Math.floor((Date.now() - started) / 1000);
				return s < 60 ? s + 's' : Math.floor(s / 60) + 'm ' + (s % 60) + 's';
			}
			function tick() {
				api('/provisioning/' + jobId).then(function (job) {
					var raw = job.progress_percent != null ? job.progress_percent : job.progress;
					raw = Math.max(0, Math.min(100, Number(raw) || 0));
					if (raw > shownPercent) { shownPercent = raw; lastChange = Date.now(); }
					var percent = shownPercent;
					var label;
					if (job.status === 'queued') {
						label = 'Your website is in the build queue — starting… (' + percent + '%, ' + elapsed() + ' elapsed)';
					} else if (job.current_step) {
						label = job.current_step + '… (' + percent + '%, ' + elapsed() + ' elapsed)';
						if (Date.now() - lastChange > 60 * 1000) {
							label += ' — still working, please keep this tab open.';
						}
					} else {
						label = 'Building your ecommerce website… (' + percent + '%, ' + elapsed() + ' elapsed)';
					}
					setProgress(percent, label);

					if (job.status === 'completed') {
						setProgress(100, 'Your ecommerce website is ready!');
						var storeUrl = (store && store.url) || job.preview_url || '';
						var dashboardUrl = job.dashboard_url || (store && store.dashboard_url) || '';
						var storeId = job.store_id || (store && store.id) || 0;
						var tpl = effectiveTemplate();
						var shot = tpl ? templatePreviewImage(tpl) : '';
						var biz = value('business_name') || 'My Online Store';
						progressPanel.classList.add('esm-gs-success');
						$('[data-gs-progress-title]').innerHTML = 'Your ecommerce website<br>is ready!';
						var confetti = '';
						for (var ci = 0; ci < 28; ci++) { confetti += '<i style="--x:' + ((ci * 37) % 100) + '%;--d:' + ((ci % 7) * 0.12) + 's;--r:' + ((ci * 53) % 360) + 'deg;--c:' + ['#f59e0b','#ec4899','#22c55e','#3b82f6','#a855f7'][ci % 5] + '"></i>'; }
						var previewInner = shot
							? '<img src="' + esc(shot) + '" alt="">'
							: '<span class="esm-gs-success-fallback">' + esc(biz) + '</span>';
						showResult(
							'<div class="esm-gs-confetti" aria-hidden="true">' + confetti + '</div>' +
							'<div class="esm-gs-devices" aria-hidden="true">' +
								'<div class="esm-gs-laptop"><div class="esm-gs-laptop-screen">' + previewInner + '</div><div class="esm-gs-laptop-base"></div></div>' +
								'<div class="esm-gs-phone"><div class="esm-gs-phone-screen">' + previewInner + '</div></div>' +
							'</div>' +
							'<div class="esm-gs-ready-bar" aria-hidden="true"><span class="esm-gs-ready-check">✓</span></div>' +
							'<p class="esm-gs-ready-text">Your ecommerce website ' +
							(storeUrl ? '<a class="esm-gs-store-url" href="' + esc(storeUrl) + '">' + esc(storeUrl) + '</a>' : '') +
							' is generated as <span class="esm-gs-draft-badge" data-gs-draft-badge>Draft</span> (not public yet). ' +
							'Add your real products, then click <span class="esm-gs-publish-pill">Publish Site</span> and connect your custom domain to make it live. A custom domain is required to go live.</p>' +
							'<p class="esm-gs-publish-msg" data-gs-publish-msg aria-live="polite"></p>' +
							'<div class="esm-gs-success-actions">' +
							(dashboardUrl ? '<a class="esm-gs-success-btn is-admin" href="' + esc(dashboardUrl) + '"><span aria-hidden="true">⚙</span> Go to my store admin <b aria-hidden="true">›</b></a>' : '') +
							(dashboardUrl ? '<a class="esm-gs-success-btn is-edit" href="' + esc(dashboardUrl + 'edit.php?post_type=page') + '"><span aria-hidden="true">✎</span> Edit Website <b aria-hidden="true">›</b></a>' : '') +
							(storeId ? '<a class="esm-gs-success-btn is-publish" href="' + esc('/dashboard/?section=custom-domain&store_id=' + storeId + '&from=publish') + '"><span aria-hidden="true">☁</span> Publish Site <b aria-hidden="true">›</b></a>' : '') +
							(storeUrl ? '<a class="esm-gs-success-btn is-view" href="' + esc(storeUrl) + '"><span aria-hidden="true">↗</span> View my ecommerce website <b aria-hidden="true">›</b></a>' : '') +
							'</div>'
						);
						return;
					}
					if (job.status === 'failed') {
						$('[data-gs-progress-title]').textContent = 'Something went wrong';
						setProgress(percent, job.error_message || 'Store generation failed.');
						showResult(
							'<p>Your account was created, but store generation did not finish. ' +
							'Please log in and try again, or contact support and mention your store address.</p>' +
							'<div class="esm-gs-result-actions">' +
							'<a class="esm-gs-btn esm-gs-btn-primary" href="' + esc(window.location.pathname) + '#login">Log in</a></div>'
						);
						return;
					}
					if (Date.now() - started > 10 * 60 * 1000) {
						setProgress(percent, 'This is taking longer than usual (' + percent + '%). Your website is still building in the background — check My Websites in a few minutes; do not create it again.');
						showResult(
							'<div class="esm-gs-result-actions">' +
							'<a class="esm-gs-btn esm-gs-btn-primary" href="' + esc((addMode && config.websitesUrl) || '/dashboard/?section=websites') + '">Go to My Websites</a></div>'
						);
						return;
					}
					state.pollTimer = setTimeout(tick, 2500);
				}).catch(function () {
					if (Date.now() - started > 10 * 60 * 1000) {
						setProgress(shownPercent, 'We lost the progress connection at ' + shownPercent + '%. Your website may still be building — check My Websites; do not create it again.');
						showResult(
							'<div class="esm-gs-result-actions">' +
							'<a class="esm-gs-btn esm-gs-btn-primary" href="' + esc((addMode && config.websitesUrl) || '/dashboard/?section=websites') + '">Go to My Websites</a></div>'
						);
						return;
					}
					setProgress(shownPercent, 'Reconnecting to check progress… (' + shownPercent + '%, ' + elapsed() + ' elapsed)');
					state.pollTimer = setTimeout(tick, 4000);
				});
			}
			tick();
		}

		// ---- Register submit -----------------------------------------
		registerForm.addEventListener('submit', function (event) {
			event.preventDefault();
			if (state.submitting) { return; }
			for (var s = firstStep; s <= 4; s++) {
				if (!validateStep(s)) { goToStep(s); return; }
			}
			showAlert('');
			state.submitting = true;
			var createBtn = $('[data-gs-create]');
			createBtn.disabled = true;
			createBtn.textContent = addMode ? 'Creating your website…' : 'Creating your account…';
			// Show progress from the click, not only after the POST
			// returns a job id (keep saved state until it succeeds).
			showProgress('Building your ecommerce website…', 'Starting your build… (2%)', 2, true);

			api(addMode ? '/owner/websites' : '/owner/register', {
				method: 'POST',
				body: {
					name: addMode && config.owner ? config.owner.name : value('name'),
					email: addMode && config.owner ? config.owner.email : value('email'),
					password: addMode ? '' : field('password').value,
					business_name: value('business_name'),
					business_logo_data: value('business_logo_data'),
					business_logo_name: value('business_logo_name'),
					website_type_id: Number(value('website_type_id')) || 0,
					custom_website_type: value('custom_website_type'),
					website_subtype_id: Number(value('website_subtype_id')) || 0,
					website_subtype_slug: currentSubtype() ? currentSubtype().slug : '',
					business_category_id: Number(value('website_subtype_id')) || 0,
					template_slug: value('template_slug'),
					color_pattern: radioValue('color_pattern') || 'ocean-blue',
					primary_color: radioValue('color_pattern') === 'custom' ? normalizeHex(value('primary_color')) : '',
					secondary_color: radioValue('color_pattern') === 'custom' ? normalizeHex(value('secondary_color')) : '',
					subdomain: subdomainInput.value.trim(),
					address: value('address'),
					country: value('country') || 'US',
					city: value('city'),
					state: value('state'),
					postcode: value('postcode'),
					phone: value('phone'),
					facebook_url: value('facebook_url'), instagram_url: value('instagram_url'), x_url: value('x_url'),
					tiktok_url: value('tiktok_url'), youtube_url: value('youtube_url'), linkedin_url: value('linkedin_url'),
					shipping_methods: checkedValues('shipping_methods'),
					flat_rate_cost: value('flat_rate_cost'),
					free_shipping_minimum: value('free_shipping_minimum'),
					payment_methods: checkedValues('payment_methods'),
					products_mode: radioValue('products_mode') || 'sample',
					product_categories: (function () { var cats = value('product_categories').split(',').map(function (c) { return c.trim(); }).filter(Boolean); collectOwnProducts(true).forEach(function (item) { if (item.category && cats.indexOf(item.category) < 0) { cats.push(item.category); } }); return cats; })(),
					own_products: radioValue('products_mode') === 'create' ? collectOwnProducts(true) : [],
					first_product_name: collectOwnProducts(true).length ? collectOwnProducts(true)[0].name : '',
					first_product_price: collectOwnProducts(true).length ? collectOwnProducts(true)[0].price : '',
					import_products: radioValue('products_mode') === 'import' ? (mappedProducts() || []) : [],
					selling_locations: radioValue('selling_locations') || 'country',
					selling_countries: checkedValues('selling_countries'),
					tax_mode: radioValue('tax_mode') || 'later',
					tax_rate: value('tax_rate'),
					prices_include_tax: checkedValues('prices_include_tax').length > 0,
					plan_slug: state.planSlug,
					billing_cycle: state.cycle,
					start_mode: state.startMode
				}
			}).then(function (data) {
				if (data.rest_nonce) { nonce = data.rest_nonce; }

				if (data.next_step === 'checkout' && data.checkout_url) {
					showProgress('Redirecting to Stripe Checkout…', 'Complete payment to activate your plan. Your website generates automatically after payment.', 100);
					window.location.href = data.checkout_url;
					return;
				}
				if (data.next_step === 'payment_required') {
					showProgress(addMode ? 'Plan created' : 'Account created', 'Payment is required to activate this plan.', 100);
					showResult(
						'<p>' + esc(data.message || 'Complete payment to activate your plan and generate your store.') + '</p>' +
						'<div class="esm-gs-result-actions">' +
						(addMode && config.websitesUrl
							? '<a class="esm-gs-btn esm-gs-btn-primary" href="' + esc(config.websitesUrl) + '">Back to My Websites</a>'
							: '<a class="esm-gs-btn esm-gs-btn-primary" href="' + esc(data.dashboard_url || '/wp-admin/') + '">Go to my store admin</a>') +
						'</div>'
					);
					return;
				}
				if (data.next_step === 'retry_store_creation') {
					showProgress(addMode ? 'Almost there' : 'Account created', data.message || 'Store creation needs another try.', 0);
					saveState();
					showResult(
						'<p>' + (addMode
							? 'We could not start generating your new website. Your details are preserved — go back to the template or plan step and try again.'
							: 'Your account and trial are ready, but we could not start store generation. ' +
								'Please log in and try creating your store again, or contact support.') + '</p>' +
						'<div class="esm-gs-result-actions">' +
						'<button type="button" class="esm-gs-btn esm-gs-btn-primary" data-gs-back-to-step="2">Back to template</button>' +
						'<button type="button" class="esm-gs-btn esm-gs-btn-ghost" data-gs-back-to-step="4">Back to plan</button>' +
						(addMode && config.websitesUrl
							? '<a class="esm-gs-btn esm-gs-btn-ghost" href="' + esc(config.websitesUrl) + '">Back to My Websites</a>'
							: '<a class="esm-gs-btn esm-gs-btn-ghost" href="' + esc(data.dashboard_url || '/wp-admin/') + '">Go to my store admin</a>') +
						'</div>'
					);
					$$('[data-gs-back-to-step]').forEach(function (btn) {
						btn.addEventListener('click', function () {
							progressPanel.hidden = true;
							registerForm.hidden = false;
							state.submitting = false;
							var cb = $('[data-gs-create]'); cb.disabled = false;
							cb.textContent = addMode ? 'Create website' : 'Create my ecommerce website';
							goToStep(Number(btn.getAttribute('data-gs-back-to-step')));
						});
					});
					return;
				}
				if (data.job_id) {
					showProgress('Building your ecommerce website…', 'Starting…', 2);
					pollJob(data.job_id, data.store);
					return;
				}
				showProgress('Account created', 'Your account is ready.', 100);
				showResult('<div class="esm-gs-result-actions">' +
					'<a class="esm-gs-btn esm-gs-btn-primary" href="' + esc(data.dashboard_url || '/wp-admin/') + '">Go to my store admin</a></div>');
			}).catch(function (err) {
				state.submitting = false;
				progressPanel.hidden = true;
				registerForm.hidden = false;
				createBtn.disabled = false;
				createBtn.textContent = addMode ? 'Create website' : 'Create my ecommerce website';
				if (err.data && err.data.data && err.data.data.fields) {
					applyServerFieldErrors(err.data.data.fields);
				}
				showAlert(err.message);
			});
		});

		// ---- Login submit ---------------------------------------------
		if (loginForm) loginForm.addEventListener('submit', function (event) {
			event.preventDefault();
			if (state.submitting) { return; }
			clearErrors();
			showAlert('');
			var login = value('login');
			var password = loginForm.querySelector('[name="password"]').value;
			if (!login) { setFieldError('login', 'Please enter your email.'); return; }
			if (!password) { setFieldError('password', 'Please enter your password.'); return; }

			state.submitting = true;
			var btn = $('[data-gs-login-submit]');
			btn.disabled = true;
			btn.textContent = 'Logging in…';

			api('/owner/login', {
				method: 'POST',
				body: {
					login: login,
					password: password,
					remember: !!loginForm.querySelector('[name="remember"]').checked
				}
			}).then(function (data) {
				if (data.rest_nonce) { nonce = data.rest_nonce; }
				showAlert('Welcome back! Redirecting to your store admin…', 'success');
				window.location.href = data.redirect_url || data.dashboard_url || '/wp-admin/';
			}).catch(function (err) {
				state.submitting = false;
				btn.disabled = false;
				btn.textContent = 'Log in to my store';
				showAlert(err.message);
			});
		});

		registerForm.addEventListener('input', queueSave);
		registerForm.addEventListener('change', queueSave);
		root.addEventListener('click', function (e) {
			if (e.target.closest('[data-gs-plan],[data-gs-start],[data-gs-cycle]')) { queueSave(); }
		});
		window.addEventListener('beforeunload', saveState);

		// ---- Init ------------------------------------------------------
		// ---- Conversational chat onboarding -------------------------
		// Presentation layer only: same fields, validation and
		// provisioning. One question at a time, answers as bubbles.
		function initChat() {
			var steps = $$('[data-gs-step]');
			if (!steps.length) { return; }
			root.classList.add('esm-gs-chat');
			var nextBtn = $('[data-gs-next]'), backBtn = $('[data-gs-back]');
			if (nextBtn) { nextBtn.textContent = 'Send'; }
			var firstName = String(config.firstName || (config.owner && config.owner.name) || '').trim().split(/\s+/)[0] || '';
			var greeting = firstName
				? 'Hello ' + firstName + '! 👋 What type of ecommerce website would you like to build today?'
				: 'Hello! 👋 What type of ecommerce website would you like to build today?';
			var QUESTIONS = {
				'Business name': 'Great choice! Let\'s set up your store. What is your business name?',
				'Business logo (optional)': 'Do you have a logo?',
				'Website type': greeting,
				'Design template': 'Select what design you like for your website.',
				'Color pattern': 'Choose your store colors.',
				'Store web address': 'Choose your store web address.',
				'Phone': 'Perfect! 📞 What is your contact phone number?',
				'Business address': 'Nice! Where is your business located? Please provide the full address, city, state and ZIP code.',
				'Your name': 'Hello! What is your name?',
				'Email': 'What is your email?',
				'Create password': 'Create a password for your account.',
				'Confirm password': 'Please confirm your password.',
				'Your products': 'How do you want to add products?',
				'Shipping methods': 'How will you ship orders?',
				'Payment methods': 'How do you want to get paid?',
				'Where will you sell?': 'Where will you sell?',
				'Tax': 'How do you want to handle tax?'
			};
			var ROBOT = '<svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="24" fill="#0b6ff0"/><circle cx="24" cy="24" r="20" fill="#2f9bf0"/><line x1="24" y1="9" x2="24" y2="14" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/><circle cx="24" cy="8" r="2.6" fill="#fff"/><rect x="12" y="15" width="24" height="19" rx="8" fill="#fff"/><rect x="15.5" y="19" width="17" height="10" rx="5" fill="#0a2a5e"/><circle cx="20" cy="24" r="2.2" fill="#4dd8ff"/><circle cx="28" cy="24" r="2.2" fill="#4dd8ff"/><rect x="9" y="21" width="3.4" height="7" rx="1.7" fill="#fff"/><rect x="35.6" y="21" width="3.4" height="7" rx="1.7" fill="#fff"/><rect x="19" y="36" width="10" height="4.6" rx="2.3" fill="#fff"/></svg>';
			function assistantRow(text) {
				return '<div class="esm-chat-assistant"><span class="esm-chat-avatar" aria-hidden="true">' + ROBOT + '</span><div class="esm-chat-bubble is-assistant"><span class="esm-chat-qtext">' + esc(text) + '</span></div></div>';
			}
			function turnQuestion(turn) {
				var label = turn.querySelector(':scope > label, .esm-gs-group-label, label');
				var text = label ? label.textContent.trim().replace(/\s+/g, ' ') : '';
				if (turn.querySelector('[data-gs-plans]')) { return 'Choose your plan. 1 month free, no card required.'; }
				if (turn.querySelector('[data-gs-review]')) { return 'All set! Please check everything, then create your website.'; }
				return QUESTIONS[text] || (text ? text + '?' : 'Tell me more.');
			}
			function answerText(turn) {
				var parts = [];
				turn.querySelectorAll('input,select,textarea').forEach(function (el) {
					if (el.type === 'hidden' || el.disabled || el.closest('[hidden]')) { return; }
					if ((el.type === 'checkbox' || el.type === 'radio')) {
						if (el.checked) { var l = el.closest('label'); parts.push(l ? l.textContent.trim().replace(/\s+/g, ' ').slice(0, 60) : el.value); }
						return;
					}
					if (el.type === 'password') { if (el.value) { parts.push('••••••••'); } return; }
					if (el.type === 'file') { if (el.files && el.files[0]) { parts.push(el.files[0].name); } return; }
					var v = el.tagName === 'SELECT' ? (el.options[el.selectedIndex] ? el.options[el.selectedIndex].textContent.trim() : '') : el.value.trim();
					if (v) { parts.push(v); }
				});
				return parts.join(' · ');
			}
			steps.forEach(function (panel) {
				// Group direct children into turns.
				var children = Array.prototype.slice.call(panel.children);
				var groups = [], current = null;
				children.forEach(function (child) {
					var starts = child.classList.contains('esm-gs-field') || child.classList.contains('esm-gs-subcard') ||
						child.classList.contains('esm-gs-group-label') || child.classList.contains('esm-gs-plans') ||
						child.classList.contains('esm-gs-review') || child.classList.contains('esm-google-btn') ||
						child.hasAttribute('data-gs-plans') || child.hasAttribute('data-gs-review');
					// Plan step is ONE chat turn (v1.20.210): the
					// context note + Monthly/Yearly toggle belong with
					// the plan cards below them. Grouping them apart
					// showed a "Tell me more." turn with only the
					// toggle and hid the cards in the next turn.
					if (starts && child.hasAttribute('data-gs-plans') && current &&
						current.some(function (c) { return c.classList.contains('esm-gs-cycle') || c.hasAttribute('data-gs-plan-context'); })) {
						starts = false;
					}
					if (starts || !current) { current = []; groups.push(current); }
					current.push(child);
				});
				groups.forEach(function (group) {
					var turn = document.createElement('div');
					turn.className = 'esm-chat-turn';
					panel.insertBefore(turn, group[0]);
					var q = document.createElement('div');
					q.className = 'esm-chat-assistant';
					q.innerHTML = '<span class="esm-chat-avatar" aria-hidden="true">' + ROBOT + '</span><div class="esm-chat-bubble is-assistant"><span class="esm-chat-qtext"></span></div>';
					turn.appendChild(q);
					var body = document.createElement('div');
					body.className = 'esm-chat-body';
					turn.appendChild(body);
					group.forEach(function (child) { body.appendChild(child); });
					q.querySelector('.esm-chat-qtext').textContent = turnQuestion(turn);
					q.querySelector('.esm-chat-bubble')._question = turnQuestion(turn);
					var ans = document.createElement('div');
					ans.className = 'esm-chat-answer';
					ans.hidden = true;
					ans.innerHTML = '<div class="esm-chat-bubble is-user"><span class="esm-chat-ans-icon" aria-hidden="true"></span><span class="esm-chat-ans-text"></span><span class="esm-chat-ans-check" aria-hidden="true">✓</span></div><button type="button" class="esm-chat-edit">Edit</button>';
					turn.appendChild(ans);
					ans.querySelector('.esm-chat-edit').addEventListener('click', function () { openTurn(panel, turn); });
				});
				// Website type first in chat.
				var typeSelect = panel.querySelector('[data-gs-type]');
				if (typeSelect) {
					var typeTurn = typeSelect.closest('.esm-chat-turn');
					panel.insertBefore(typeTurn, panel.firstChild);
				setupTypeChat(typeTurn, typeSelect);
				}
				// Logo Yes/No (v1.20.202): right after business name.
			var logoInput = panel.querySelector('[name=business_logo_file]');
			if (logoInput) {
				var logoTurn = logoInput.closest('.esm-chat-turn');
				var logoBody = logoTurn.querySelector('.esm-chat-body');
				var logoField = logoInput.closest('.esm-gs-field') || logoInput.parentNode;
				logoField.hidden = true;
				var yn = document.createElement('div');
				yn.className = 'esm-chat-confirm';
				// Only two buttons: "No logo yet" IS the skip
				// (v1.20.209) -- no separate Skip button.
				yn.innerHTML = '<button type="button" class="esm-gs-btn esm-gs-btn-primary" data-logo-yes>Yes, upload logo</button>' +
					'<button type="button" class="esm-gs-btn esm-gs-btn-ghost" data-logo-no>No logo yet</button>';
				logoBody.insertBefore(yn, logoBody.firstChild);
				var logoNote = document.createElement('div');
				logoNote.className = 'esm-chat-suggest'; logoNote.hidden = true;
				logoBody.appendChild(logoNote);
				yn.querySelector('[data-logo-yes]').addEventListener('click', function () {
					logoField.hidden = false;
					logoNote.hidden = true;
					logoInput.click();
				});
				// No logo yet = skip: text logo from the
				// business name, upload later anytime. Advance
				// straight to the address question -- no extra
				// Send click (v1.20.206). The answered pill shows
				// "Text logo: <name>", so no waiting note needed.
				function logoTextFallback() {
					if (logoTurn.classList.contains('is-answered')) { return; }
					logoField.hidden = true;
					logoNote.hidden = true;
					// Sync the chat index to this turn first, in
					// case it drifted, so advance() moves from
					// logo to address and not from another turn.
					var idx = turns(panel).indexOf(logoTurn);
					if (idx >= 0) { panel._chatIndex = idx; }
					advance(panel);
				}
				yn.querySelector('[data-logo-no]').addEventListener('click', logoTextFallback);
				logoInput.addEventListener('change', function () {
					setTimeout(function () {
						if (value('business_logo_data')) { advance(panel); }
					}, 900);
				});
			}
				if (Number(panel.getAttribute('data-gs-step')) === 2) {
					var order = ['[data-gs-type]','[name=business_name]','[name=business_logo_file]','[name=address]','[name=phone]','[data-gs-template]','.esm-gs-patterns','[data-gs-subdomain]'];
					Array.prototype.slice.call(panel.querySelectorAll(':scope > .esm-chat-turn'))
						.map(function (t, i) {
							var rank = 99;
							order.forEach(function (sel, r) { if (t.querySelector(sel)) { rank = r; } });
							return { t: t, rank: rank, i: i };
						})
						.sort(function (a, b) { return a.rank - b.rank || a.i - b.i; })
						.forEach(function (x) { panel.appendChild(x.t); });
				}
				// Removed questions (v1.20.203): social links and
				// subtype are not asked in chat. Fields stay in the
				// form with defaults behind the scenes: social blank,
				// subtype = first subtype of the chosen type
				// (renderSubtypes default). Color pattern is asked
				// after the design/template choice.
				panel.querySelectorAll(':scope > .esm-chat-turn').forEach(function (turn) {
					if (turn.querySelector('[name=facebook_url],[data-gs-subtype]')) {
						turn.classList.add('esm-chat-skip');
						turn.hidden = true;
					}
				});
				// One template design selection only (v1.20.204),
				// before the color pattern: if a second template
				// turn ever appears after color, skip it. The
				// select dropdown itself is hidden in chat (CSS);
				// the preview cards are the single picker and
				// sync the select value.
				var templateSeen = false;
				panel.querySelectorAll(':scope > .esm-chat-turn').forEach(function (turn) {
					if (!turn.querySelector('[data-gs-template]')) { return; }
					if (templateSeen) {
						turn.classList.add('esm-chat-skip');
						turn.hidden = true;
					}
					templateSeen = true;
				});
				// Logo question only once, right after business
				// name (order array above): skip any later
				// duplicate logo turn down the flow.
				var logoSeen = false;
				panel.querySelectorAll(':scope > .esm-chat-turn').forEach(function (turn) {
					if (!turn.querySelector('[name=business_logo_file]')) { return; }
					if (logoSeen) {
						turn.classList.add('esm-chat-skip');
						turn.hidden = true;
					}
					logoSeen = true;
				});
				panel.querySelectorAll('[name=facebook_url],[name=instagram_url],[name=x_url],[name=tiktok_url],[name=youtube_url],[name=linkedin_url]').forEach(function (el) { el.value = ''; });
				// No default color pattern: user chooses (v1.20.217).
				panel._chatIndex = 0;
			});
			function turns(panel) { return Array.prototype.slice.call(panel.querySelectorAll(':scope > .esm-chat-turn:not(.esm-chat-skip)')); }
			function setHidden(el, value) {
				// Only touch the attribute on a real change: writing
				// .hidden with the same value still queues a mutation
				// record, which fed the step observer loop below.
				// Inline display:none !important too (v1.20.217):
				// ONLY the current question body may ever be
				// visible -- resumed/edit/back leaked later turn
				// bodies (Shipping/Payment) below the category
				// Continue when hidden attr/CSS scope failed.
				if (!el) { return; }
				if (el.hidden !== value) { el.hidden = value; }
				if (value) { el.style.setProperty('display', 'none', 'important'); }
				else { el.style.removeProperty('display'); }
			}
			function showPanel(panel) {
				var list = turns(panel);
				// Step-by-step chat (v1.20.213): only ONE question
				// is open at a time, and only in the CURRENT step
				// panel. Future step panels (shipping/payment/plan/
				// review...) and their turns stay fully hidden
				// until that step is reached again -- a resumed
				// draft or Back/Edit must never leak them below an
				// earlier question. Past panels show answered
				// history only (question + answer pill, body
				// closed). Edit reopens via openTurn/goToStep.
				var panelStep = Number(panel.getAttribute('data-gs-step'));
				var isCurrentPanel = panelStep === state.step;
				var isFuturePanel = panelStep > state.step;
				var hasAnswered = list.some(function (t) { return t.classList.contains('is-answered'); });
				setStepPanel(panel, isFuturePanel || (!isCurrentPanel && !hasAnswered), isCurrentPanel);
				list.forEach(function (turn, i) {
					var answered = turn.classList.contains('is-answered');
					var current = isCurrentPanel && i === panel._chatIndex;
					setHidden(turn, isFuturePanel || !(answered || current));
					setHidden(turn.querySelector('.esm-chat-body'), !(current && !answered));
					setHidden(turn.querySelector('.esm-chat-answer'), isFuturePanel || !answered);
					turn.classList.toggle('is-current', current);
				});
				var cur = list[panel._chatIndex];
				if (cur && Number(panel.getAttribute('data-gs-step')) === state.step) {
					setTimeout(function () {
						cur.scrollIntoView({ behavior: 'smooth', block: 'center' });
						var input = cur.querySelector('.esm-chat-free, input:not([type=hidden]):not([type=file]):not([type=checkbox]):not([type=radio]), select');
						if (input && window.innerWidth > 640) { input.focus({ preventScroll: true }); }
					}, 60);
				}
				if (backBtn && Number(panel.getAttribute('data-gs-step')) === state.step) { setHidden(backBtn, panel._chatIndex === 0 && state.step === firstStep); }
				// Type question has its own Continue button
				// (v1.20.214); hide the nav Send there only.
				if (nextBtn && isCurrentPanel) { setHidden(nextBtn, !!(cur && cur.querySelector('[data-gs-type]'))); }
			}
			function openTurn(panel, turn) {
				// Editing an answered turn in a past panel moves
				// back to that step first, so later panels hide
				// again and only this one question is open.
				var panelStep = Number(panel.getAttribute('data-gs-step'));
				if (panelStep !== state.step) { goToStep(panelStep); }
				panel._chatIndex = turns(panel).indexOf(turn);
				turn.classList.remove('is-answered');
				steps.forEach(showPanel);
				queueSave();
			}
			function validTurn(turn) {
				var ok = true;
				// No defaults (v1.20.217): every choice question
				// must be chosen by the user before Continue.
				function needChoice(cond, name, msg) {
					if (!cond) { ok = false; setFieldError(name, msg); turn.classList.add('esm-chat-shake'); setTimeout(function(){turn.classList.remove('esm-chat-shake');},500); }
					else { setFieldError(name, ''); }
				}
				if (turn.querySelector('[data-gs-template]')) { needChoice(!!value('template_slug'), 'template_slug', 'Please choose a design template.'); }
				if (turn.querySelector('[name=color_pattern]')) {
					needChoice(!!turn.querySelector('[name=color_pattern]:checked'), 'color_pattern', 'Please choose your store colors.');
					if (radioValue('color_pattern') === 'custom') { needChoice(validHex(value('primary_color')) && validHex(value('secondary_color')), 'custom_colors', 'Please fill your Primary color and Secondary color (for example #0866F5).'); }
				}
				if (turn.querySelector('[name=products_mode]')) { needChoice(!!radioValue('products_mode'), 'products_mode', 'Please choose how to add products.'); }
				if (turn.querySelector('[name=shipping_methods]')) { needChoice(!!checkedValues('shipping_methods').length, 'shipping_methods', 'Please choose at least one shipping method.'); }
				if (turn.querySelector('[name=payment_methods]')) { needChoice(!!checkedValues('payment_methods').length, 'payment_methods', 'Please choose at least one payment method.'); }
				if (turn.querySelector('[name=selling_locations]')) {
					needChoice(!!radioValue('selling_locations'), 'selling_locations', 'Please choose where you will sell.');
					if (radioValue('selling_locations') === 'countries') { needChoice(!!checkedValues('selling_countries').length, 'selling_countries', 'Please choose at least one country.'); }
				}
				if (turn.querySelector('[name=tax_mode]')) { needChoice(!!radioValue('tax_mode'), 'tax_mode', 'Please choose how to handle tax.'); }
				if (turn.querySelector('[data-gs-plans]')) {
					needChoice(!!state.cycle, 'billing_cycle', 'Please choose Monthly or Yearly.');
					needChoice(!!state.planSlug, 'plan_slug', 'Please choose a plan.');
					var reuseP = addMode && addContext && addContext.can_reuse && state.planSlug === addContext.current_plan_slug;
					if (state.planSlug && state.cycle && !reuseP) { needChoice(!!state.startMode, 'start_mode', 'Please choose how to start: free trial or pay now.'); }
				}
				if (turn.querySelector('[data-gs-own-product-rows]') && radioValue('products_mode') === 'create' && !collectOwnProducts(true).length) {
					var firstNameInput = turn.querySelector('[data-gs-own-product-field="name"]');
					if (firstNameInput) { firstNameInput.classList.add('esm-chat-shake'); setTimeout(function(){firstNameInput.classList.remove('esm-chat-shake');},500); }
					setFieldError('own_products', 'Please enter at least one product name.');
					return false;
				}
				turn.querySelectorAll('input[required],select[required]').forEach(function (el) {
					if (el.disabled || el.closest('[hidden]')) { return; }
					if (!el.value.trim()) { ok = false; el.classList.add('esm-chat-shake'); setTimeout(function(){el.classList.remove('esm-chat-shake');},500); }
				});
				return ok;
			}
			function advance(panel) {
				var list = turns(panel), turn = list[panel._chatIndex];
				if (!turn || !validTurn(turn)) { return false; }
				var ans = answerText(turn);
				var ansBox = turn.querySelector('.esm-chat-answer');
				var isType = !!turn.querySelector('[data-gs-type]');
				ansBox.classList.toggle('is-field', !isType);
				var ICONS = [['[name=business_name]','🏪'],['[name=address]','📍'],['[name=phone]','📞'],['[type=email]','✉️'],['[name=facebook_url]','🔗'],['.esm-gs-patterns','🎨'],['[data-gs-template]','🖼️'],['[data-gs-subdomain]','🌐'],['[data-gs-subtype]','🗂️'],['[name=business_logo_file]','🖼️'],['[data-gs-plans]','💳'],['[data-gs-own-product-rows]','🛍️']];
				var icon = '✓';
				ICONS.forEach(function (pair) { if (turn.querySelector(pair[0])) { icon = pair[1]; } });
				ansBox.querySelector('.esm-chat-ans-icon').textContent = isType ? '' : icon;
				if (turn.querySelector('[name=business_logo_file]') && !value('business_logo_data')) { ans = 'Text logo: ' + (value('business_name') || 'business name'); }
				if (turn.querySelector('[data-gs-plans]')) { var selPlan = selectedPlan(); if (selPlan) { ans = selPlan.name + ' plan · ' + (state.cycle === 'yearly' ? 'Yearly' : 'Monthly'); } }
				if (turn.querySelector('[data-gs-own-product-rows]') && radioValue('products_mode') === 'create') {
					var own = collectOwnProducts(true);
					ans = 'Create ' + own.length + ' product(s): ' + own.map(function (item) { return item.name; }).join(', ');
				}
				var customTypeEl = turn.querySelector('[name=custom_website_type]');
				var customType = customTypeEl ? customTypeEl.value.trim() : '';
				ansBox.querySelector('.esm-chat-ans-text').textContent = isType ? ('I want to build a ' + (customType || ans || 'store') + ' website.') : (ans || 'Skip');
				turn.classList.add('is-answered');
				if (panel._chatIndex < list.length - 1) {
					panel._chatIndex++;
					steps.forEach(showPanel);
					queueSave();
					return true;
				}
				steps.forEach(showPanel);
				queueSave();
				return false; // last turn: original step validation runs
			}
			root.addEventListener('click', function (e) {
				var panel = steps.filter(function (p) { return Number(p.getAttribute('data-gs-step')) === state.step; })[0];
				if (!panel) { return; }
				if (e.target.closest('[data-gs-next]')) {
					if (advance(panel)) { e.preventDefault(); e.stopPropagation(); }
				} else if (e.target.closest('[data-gs-back]')) {
					if (panel._chatIndex > 0) {
						e.preventDefault(); e.stopPropagation();
						panel._chatIndex--;
						var t = turns(panel)[panel._chatIndex];
						t.classList.remove('is-answered');
						steps.forEach(showPanel);
					}
				}
			}, true);
			root.addEventListener('keydown', function (e) {
				if (e.key === 'Enter' && !e.target.closest('[data-gs-own-product-row]') && e.target.matches('.esm-gs-field input[type=text],.esm-gs-field input[type=email],.esm-gs-field input[type=password],.esm-gs-field input[type=tel]')) {
					e.preventDefault();
					if (nextBtn && !nextBtn.hidden) { nextBtn.click(); }
				}
			});
			// When step changes, show its first unanswered turn.
			// CRASH FIX (1.20.199): this observer used to react to
			// EVERY hidden change in the subtree, including the
			// turn/body/answer hidden writes showPanel itself makes
			// -- observer -> showPanel -> hidden writes -> observer,
			// an infinite microtask loop that froze/crashed the
			// renderer on page load. React only when a step panel's
			// own hidden attribute changes, and only once per
			// panel becoming visible.
			var lastVisiblePanel = null;
			new MutationObserver(function (mutations) {
				var stepChanged = mutations.some(function (m) { return steps.indexOf(m.target) >= 0; });
				if (!stepChanged) { return; }
				var panel = steps.filter(function (p) { return Number(p.getAttribute('data-gs-step')) === state.step; })[0];
				if (!panel || panel === lastVisiblePanel) { return; }
				lastVisiblePanel = panel;
				var list = turns(panel);
				var idx = list.findIndex(function (t) { return !t.classList.contains('is-answered'); });
				panel._chatIndex = idx >= 0 ? idx : Math.max(0, list.length - 1);
				showPanel(panel);
			}).observe(steps[0].parentNode, { attributes: true, subtree: true, attributeFilter: ['hidden'] });
			// goToStep() calls this so every panel re-syncs on a
			// step change: future panels hide, past panels become
			// answered-history only, current panel opens one turn.
			// Marking lastVisiblePanel stops the observer above
			// from resetting the current turn index afterwards.
			state.syncChatPanels = function () {
				steps.forEach(showPanel);
				lastVisiblePanel = steps.filter(function (p) {
					return Number(p.getAttribute('data-gs-step')) === state.step;
				})[0] || null;
			};
			// Draft autosave hooks (v1.20.207): collect answered
			// turns + current index per panel; restore them after
			// options load so refresh resumes mid-chat with the
			// full answer history visible.
			state.collectChat = function () {
				var out = {};
				steps.forEach(function (panel) {
					var answered = [];
					turns(panel).forEach(function (turn, i) {
						if (!turn.classList.contains('is-answered')) { return; }
						var box = turn.querySelector('.esm-chat-answer');
						answered.push({ i: i,
							text: box.querySelector('.esm-chat-ans-text').textContent,
							icon: box.querySelector('.esm-chat-ans-icon').textContent,
							isField: box.classList.contains('is-field') });
					});
					out[panel.getAttribute('data-gs-step')] = { index: panel._chatIndex || 0, answered: answered };
				});
				return out;
			};
			state.restoreChat = function () {
				if (!state.chatDraft) { return; }
				steps.forEach(function (panel) {
					var saved = state.chatDraft[panel.getAttribute('data-gs-step')];
					if (!saved) { return; }
					var list = turns(panel);
					(saved.answered || []).forEach(function (a) {
						var turn = list[a.i];
						if (!turn) { return; }
						var box = turn.querySelector('.esm-chat-answer');
						box.classList.toggle('is-field', !!a.isField);
						box.querySelector('.esm-chat-ans-icon').textContent = a.icon || '';
						box.querySelector('.esm-chat-ans-text').textContent = a.text || '';
						turn.classList.add('is-answered');
					});
					panel._chatIndex = Math.max(0, Math.min(list.length - 1, Number(saved.index) || 0));
					list.forEach(function (t) { t._typedFor = panel._chatIndex + ':' + (t.querySelector('.esm-chat-qtext') || {}).textContent; });
				});
				// Sync ALL panels, not just saved ones, so a resumed
				// draft never leaks a future panel (v1.20.213).
				steps.forEach(showPanel);
			};
			// Start over: clear the saved draft everywhere, reload fresh.
			var startOver = document.createElement('button');
			startOver.type = 'button';
			startOver.className = 'esm-chat-start-over';
			startOver.textContent = '↺ Start over';
			startOver.hidden = true;
			steps[0].parentNode.insertBefore(startOver, steps[0]);
			startOver.addEventListener('click', function () {
				if (!window.confirm('Start over? Your saved answers will be cleared.')) { return; }
				clearSavedState();
				setTimeout(function () { window.location.reload(); }, 350);
			});
			setInterval(function () {
				var has = false;
				steps.forEach(function (panel) { if (panel.querySelector('.esm-chat-turn.is-answered')) { has = true; } });
				startOver.hidden = !has;
			}, 800);
			if (state.chatDraft) { state.restoreChat(); }
			steps.forEach(showPanel);

			function setupTypeChat(turn, select) {
				// Type question redesign (v1.20.214, user screenshot):
				// greeting bubble, "Type your website category" input,
				// SUGGESTED CATEGORIES list (icon + name + chevron,
				// all 15 types + Other), typing filters the list,
				// tap selects/highlights, Continue enables and
				// advances. Typed text that matches none of the 15
				// types is saved as Other custom_website_type
				// (remembered for grouping) and Continue works.
				var body = turn.querySelector('.esm-chat-body');
				var label = document.createElement('label');
				label.className = 'esm-chat-type-label';
				label.textContent = 'Type your website category';
				var free = document.createElement('input');
				free.type = 'text'; free.className = 'esm-chat-free esm-chat-type-input';
				free.placeholder = 'e.g. Grocery Store';
				free.setAttribute('aria-label', 'Type your website category');
				free.autocomplete = 'off';
				label.htmlFor = free.id = 'esm-chat-type-input';
				var listBox = document.createElement('div');
				listBox.className = 'esm-chat-type-listbox';
				listBox.innerHTML = '<div class="esm-chat-type-listhead">Suggested categories</div>';
				var list = document.createElement('div');
				list.className = 'esm-chat-type-list';
				list.setAttribute('role', 'listbox');
				list.setAttribute('aria-label', 'Suggested categories');
				listBox.appendChild(list);
				var cont = document.createElement('button');
				cont.type = 'button';
				cont.className = 'esm-chat-type-continue';
				cont.innerHTML = 'Continue <span aria-hidden="true">→</span>';
				cont.disabled = true;
				var custom = document.createElement('input');
				custom.type = 'hidden'; custom.name = 'custom_website_type';
				body.appendChild(label);
				body.appendChild(free);
				body.appendChild(listBox);
				body.appendChild(cont);
				body.appendChild(custom);
				var selectedValue = ''; // select option value, or 'other'
				var KEYWORDS = {
					fashion: 'shoe shoes cloth clothes dress boutique apparel wear',
					grocery: 'food vegetable fruit supermarket meat kirana',
					electronics: 'phone mobile laptop computer gadget tv',
					beauty: 'cosmetic makeup salon skincare hair',
					jewelry: 'jewellery gold diamond ring necklace',
					furniture: 'sofa chair table bed',
					digital: 'ebook course download software app',
					pet: 'dog cat animal',
					health: 'wellness vitamin supplement yoga gym',
					sports: 'sport jersey ball athletic fitness',
					gift: 'flower bouquet hamper',
					home: 'garden kitchen decor plant',
					book: 'novel stationery books',
					auto: 'car vehicle tire tyre motor parts',
					general: 'general shop sell product products online'
				};
				var TYPE_META = [
					['general','🛍️'],['grocery','🛒'],['fashion','👗'],
					['electronics','💻'],['beauty','💄'],['jewelry','💎'],
					['furniture','🛋️'],['digital','⬇️'],['pet','🐾'],
					['health','🌿'],['sports','🏋️'],['gift','🎁'],
					['home','🏠'],['book','📚'],['auto','🚗']
				];
				function cleanName(option) {
					return option.textContent.trim().replace(/^[^\p{L}\p{N}]+/u, '');
				}
				function typeMeta(option) {
					var hay = (option.value + ' ' + option.textContent).toLowerCase();
					for (var i = 0; i < TYPE_META.length; i++) {
						if (hay.indexOf(TYPE_META[i][0]) >= 0) { return TYPE_META[i]; }
					}
					return [null, '🛍️'];
				}
				function options() {
					return Array.prototype.slice.call(select.options).filter(function (o) { return o.value; });
				}
				function optionFor(key) {
					return options().filter(function (o) {
						return o.textContent.toLowerCase().indexOf(key) >= 0;
					})[0];
				}
				function exactMatch(text) {
					var q = text.trim().toLowerCase();
					if (!q) { return null; }
					return options().filter(function (o) {
						return cleanName(o).toLowerCase() === q;
					})[0] || null;
				}
				function matches(option, query) {
					if (!query) { return true; }
					var meta = typeMeta(option);
					var hay = (cleanName(option) + ' ' + (KEYWORDS[meta[0]] || '')).toLowerCase();
					return query.toLowerCase().split(/\s+/).every(function (w) {
						return hay.indexOf(w) >= 0;
					});
				}
				function syncContinue() {
					var text = free.value.trim();
					cont.disabled = !(selectedValue === 'other' ? text : (selectedValue || text));
				}
				function renderList() {
					var query = free.value.trim();
					// A selected row stays visible even if the typed
					// text (its own name) would filter it out.
					var shown = options().filter(function (o) {
						return matches(o, query) || o.value === selectedValue;
					});
					list.innerHTML = '';
					shown.forEach(function (o) {
						var meta = typeMeta(o);
						var b = document.createElement('button');
						b.type = 'button';
						b.className = 'esm-chat-type-row' + (selectedValue === o.value ? ' is-selected' : '');
						b.setAttribute('role', 'option');
						b.setAttribute('aria-selected', selectedValue === o.value ? 'true' : 'false');
						b.innerHTML = '<span class="esm-chat-type-row-icon" aria-hidden="true">' + meta[1] + '</span>' +
							'<span class="esm-chat-type-row-name">' + esc(cleanName(o)) + '</span>' +
							'<span class="esm-chat-type-row-chev" aria-hidden="true">›</span>';
						b.addEventListener('click', function () { pick(o); });
						list.appendChild(b);
					});
					if (!shown.length) {
						var none = document.createElement('div');
						none.className = 'esm-chat-type-none';
						none.textContent = 'No match — tap Continue and we will save “' + query + '” as your category.';
						list.appendChild(none);
					}
					var other = document.createElement('button');
					other.type = 'button';
					other.className = 'esm-chat-type-row' + (selectedValue === 'other' ? ' is-selected' : '');
					other.setAttribute('role', 'option');
					other.setAttribute('aria-selected', selectedValue === 'other' ? 'true' : 'false');
					other.innerHTML = '<span class="esm-chat-type-row-icon" aria-hidden="true">✏️</span>' +
						'<span class="esm-chat-type-row-name">Other</span>' +
						'<span class="esm-chat-type-row-chev" aria-hidden="true">›</span>';
					other.addEventListener('click', pickOther);
					list.appendChild(other);
					syncContinue();
				}
				function pick(option) {
					selectedValue = option.value;
					custom.value = '';
					select.value = option.value;
					select.dispatchEvent(new Event('change', { bubbles: true }));
					free.value = cleanName(option);
					renderList();
				}
				function pickOther() {
					selectedValue = 'other';
					if (exactMatch(free.value)) { free.value = ''; }
					free.placeholder = 'Type your own… e.g. Toy store';
					renderList();
					free.focus();
				}
				function commit() {
					var text = free.value.trim();
					var panel = turn.closest('[data-gs-step]');
					if (selectedValue && selectedValue !== 'other') {
						custom.value = '';
						select.value = selectedValue;
						select.dispatchEvent(new Event('change', { bubbles: true }));
					} else if (text) {
						var exact = exactMatch(text);
						if (exact && selectedValue !== 'other') {
							custom.value = '';
							select.value = exact.value;
							select.dispatchEvent(new Event('change', { bubbles: true }));
						} else {
							// No match with our 15 types: save the
							// typed category as Other custom type,
							// remembered for later grouping. The
							// closest design set is General.
							custom.value = text.slice(0, 100);
							var general = optionFor('general') || options()[0];
							if (general) {
								select.value = general.value;
								select.dispatchEvent(new Event('change', { bubbles: true }));
							}
						}
					} else {
						return;
					}
					advance(panel);
				}
				cont.addEventListener('click', commit);
				free.addEventListener('input', function () {
					var exact = exactMatch(free.value);
					if (exact) {
						selectedValue = exact.value;
						custom.value = '';
						select.value = exact.value;
						select.dispatchEvent(new Event('change', { bubbles: true }));
					} else if (selectedValue !== 'other') {
						// Typing away from a picked type: this is
						// now free text (custom category on
						// Continue if it matches nothing).
						selectedValue = '';
					}
					renderList();
					queueSave();
				});
				free.addEventListener('keydown', function (e) {
					if (e.key !== 'Enter') { return; }
					e.preventDefault(); e.stopPropagation();
					if (!cont.disabled) { commit(); }
				});
				// Restore/resume: options arrive async and saved
				// fields restore after; reflect the saved type or
				// custom category without stealing typed text.
				function syncFromSaved() {
					if (document.activeElement === free && free.value.trim()) { renderList(); return; }
					if (custom.value.trim()) {
						selectedValue = 'other';
						free.value = custom.value.trim();
					} else if (select.value) {
						var o = options().filter(function (x) { return x.value === select.value; })[0];
						if (o) { selectedValue = o.value; free.value = cleanName(o); }
					}
					renderList();
				}
				new MutationObserver(syncFromSaved).observe(select, { childList: true });
				renderList();
			}
		}
		initChat();

		goToStep(firstStep);
		if (!addMode && window.location.hash === '#login') { showTab('login'); }
		loadOptions();
	}

	// Public Get Started: Google connect stays disabled until the
	// Terms / Privacy / Disclaimer agreement checkbox is ticked.
	function initGoogleAgreement(root) {
		var checkbox = root.querySelector('[data-gs-agreement]');
		var connect = root.querySelector('[data-gs-google-connect]');
		var error = root.querySelector('[data-gs-agreement-error]');
		if (!checkbox || !connect) { return; }

		function sync() {
			var agreed = checkbox.checked;
			connect.classList.toggle('is-disabled', !agreed);
			connect.setAttribute('aria-disabled', agreed ? 'false' : 'true');
			if (agreed) {
				connect.removeAttribute('tabindex');
				if (error) { error.hidden = true; }
			} else {
				connect.setAttribute('tabindex', '-1');
			}
		}

		checkbox.addEventListener('change', sync);
		['click', 'auxclick'].forEach(function (eventName) {
			connect.addEventListener(eventName, function (event) {
				if (checkbox.checked) { return; }
				event.preventDefault();
				if (error) { error.hidden = false; }
				checkbox.focus();
			});
		});
		sync();
	}

	function boot() {
		document.querySelectorAll('[data-esm-get-started]').forEach(init);
		document.querySelectorAll('[data-gs-google-agreement]').forEach(initGoogleAgreement);
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
