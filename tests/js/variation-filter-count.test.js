/**
 * Count-logic tests for mu-plugins/shopeyai-variation-filter.php.
 *
 * Run: node tests/js/variation-filter-count.test.js
 *
 * Extracts the inline JS from the mu-plugin, stubs jQuery (the
 * ready callback is captured, never fired, so no DOM is needed)
 * and exercises the exposed countFor() helper.
 *
 * Regression: 55 variations, empty search, "All" filters showed
 * "Showing 0 of 0 variations" because the toolbar is built
 * before WooCommerce AJAX-loads the first page of rows.
 */
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const php = fs.readFileSync(
	path.join(__dirname, '..', '..', 'mu-plugins', 'shopeyai-variation-filter.php'),
	'utf8'
);
const match = php.match(/<<<'JS'\n([\s\S]*?)\nJS;/);
assert(match, 'inline JS heredoc not found in mu-plugin');
const js = match[1];

function loadCountFor(total) {
	global.window = {
		ShopeyaiVF: { productId: 1, total: total, loadCap: 500, attributes: [], i18n: {} },
	};
	global.jQuery = function () { return { text: () => '', html: () => '' }; };
	global.jQuery.trim = (s) => String(s).trim();
	global.jQuery.each = () => {};
	// eslint-disable-next-line no-eval
	eval(js);
	assert.strictEqual(typeof global.window.ShopeyaiVF.countFor, 'function');
	return global.window.ShopeyaiVF.countFor;
}

const countFor = loadCountFor(55);

// Before WooCommerce loads any row, no filter: 55 of 55, never 0 of 0.
assert.deepStrictEqual(countFor(0, 0, false), { shown: 55, total: 55 });
// Page 1 rendered (15 rows), no filter: still 55 of 55.
assert.deepStrictEqual(countFor(15, 15, false), { shown: 55, total: 55 });
// All rows loaded, no filter: 55 of 55.
assert.deepStrictEqual(countFor(55, 55, false), { shown: 55, total: 55 });
// Filter matching 5 of 55.
assert.deepStrictEqual(countFor(5, 55, true), { shown: 5, total: 55 });
// Filter matching nothing: 0 of 55, never 0 of 0.
assert.deepStrictEqual(countFor(0, 55, true), { shown: 0, total: 55 });
// Filter typed before rows load: 0 of 55 interim, updates on load.
assert.deepStrictEqual(countFor(0, 0, true), { shown: 0, total: 55 });
// Filter active while only page 1 is loaded (load-all pending or
// unsaved changes): matches so far, real total.
assert.deepStrictEqual(countFor(5, 15, true), { shown: 5, total: 55 });
// Rows beyond a stale total raise the total (variation added).
assert.deepStrictEqual(countFor(56, 56, false), { shown: 56, total: 56 });

console.log('variation-filter count: ALL PASS');
