<?php
/**
 * Plugin Name: Shopeyai Variation Filter
 * Description: Search + attribute filter toolbar on the WooCommerce product Variations tab, so a variation is easy to find in a long list (size, colour, SKU or #ID). Install in wp-content/mu-plugins/ so it always loads and WooCommerce/WordPress updates can never override it.
 * Version: 1.0.2
 * Author: Shopeyai
 *
 * Deploy: copy this single file to wp-content/mu-plugins/
 * (create the folder if missing). No activation needed —
 * must-use plugins load automatically on every site.
 * Remove the file to revert instantly.
 * Do NOT install it via Plugins > Add New.
 *
 * Update-safety: this file never patches WooCommerce or
 * WordPress core files and never overrides their templates.
 * It only
 *  - enqueues its own inline JS/CSS on the product edit
 *    screen (admin_enqueue_scripts),
 *  - reads the product's variation attributes through
 *    wc_get_product() / WC_Product_Attribute,
 *  - reuses WooCommerce's own woocommerce_load_variations
 *    AJAX action (with WooCommerce's own nonce) to load all
 *    variations when a filter is first used, because
 *    WooCommerce otherwise pages them 15 at a time and a
 *    filter could only search the loaded page.
 * Saving is untouched: WooCommerce still saves only the
 * variations marked as changed, exactly as before.
 *
 * Behaviour:
 *  - Search box matches variation #ID, attribute values
 *    (e.g. "AL", "RED AND WHITE") and SKU; every word typed
 *    must match.
 *  - One dropdown per variation attribute (Size, Colour, …)
 *    with "All <label>" plus each option; a variation set to
 *    "Any <label>" matches every choice for that attribute.
 *  - "Showing X of Y variations" count + Clear button. Y is
 *    always the real variation total and X the matches for
 *    the current search/filters (no filter = Y of Y), even
 *    before WooCommerce AJAX-loads the first page of rows.
 *  - First filter use loads all variations (up to 500) via
 *    WooCommerce AJAX so the filter searches the whole list,
 *    not just page 1. If there are unsaved variation
 *    changes, it filters the loaded page only and says so —
 *    unsaved edits are never thrown away by a reload.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Duplicate-copy guard: a second installed copy must never
// redeclare constants/functions. The first loaded copy wins.
if ( defined( 'SHOPEYAI_VF_VERSION' ) ) {
	return;
}

define( 'SHOPEYAI_VF_VERSION', '1.0.2' );

/** Max variations loaded at once for filtering. */
define( 'SHOPEYAI_VF_LOAD_CAP', 500 );

/**
 * Clean raw attribute filter definitions for the toolbar:
 * drop attributes with no key/label/options, drop empty
 * option values, de-duplicate options by value (first label
 * wins) and keep the original order.
 *
 * @param array $attributes List of
 *                          array{key:string,label:string,options:array<int,array{value:string,label:string}>}.
 * @return array Cleaned list in the same shape.
 */
function shopeyai_vf_clean_attribute_filters( $attributes ) {
	$clean = array();
	foreach ( (array) $attributes as $attribute ) {
		$key   = isset( $attribute['key'] ) ? trim( (string) $attribute['key'] ) : '';
		$label = isset( $attribute['label'] ) ? trim( (string) $attribute['label'] ) : '';
		if ( '' === $key || '' === $label ) {
			continue;
		}
		$options = array();
		$seen    = array();
		foreach ( (array) ( $attribute['options'] ?? array() ) as $option ) {
			$value = isset( $option['value'] ) ? (string) $option['value'] : '';
			$text  = isset( $option['label'] ) ? trim( (string) $option['label'] ) : '';
			if ( '' === $value || isset( $seen[ $value ] ) ) {
				continue;
			}
			$seen[ $value ] = true;
			$options[]      = array(
				'value' => $value,
				'label' => '' !== $text ? $text : $value,
			);
		}
		if ( ! $options ) {
			continue;
		}
		$clean[] = array(
			'key'     => $key,
			'label'   => $label,
			'options' => $options,
		);
	}
	return $clean;
}

/**
 * Attribute filter definitions for one variable product, read
 * through WooCommerce APIs. The key matches the variation row
 * select name: attribute_<key>[loop] in WooCommerce's own
 * variation admin markup.
 *
 * @param WC_Product $product Variable product.
 * @return array Cleaned filter definitions.
 */
function shopeyai_vf_product_attribute_filters( $product ) {
	$raw = array();
	foreach ( $product->get_attributes() as $attribute ) {
		if ( ! $attribute->get_variation() ) {
			continue;
		}
		$name    = $attribute->get_name();
		$options = array();
		if ( $attribute->is_taxonomy() ) {
			foreach ( (array) $attribute->get_terms() as $term ) {
				$options[] = array(
					'value' => $term->slug,
					'label' => $term->name,
				);
			}
			$key = $name; // e.g. pa_size -> attribute_pa_size.
		} else {
			foreach ( (array) $attribute->get_options() as $option ) {
				$options[] = array(
					'value' => (string) $option,
					'label' => (string) $option,
				);
			}
			$key = sanitize_title( $name );
		}
		$raw[] = array(
			'key'     => $key,
			'label'   => wc_attribute_label( $name ),
			'options' => $options,
		);
	}
	return shopeyai_vf_clean_attribute_filters( $raw );
}

/**
 * Load the toolbar only on a variable product's edit screen,
 * only for users who may edit that product.
 *
 * @param string $hook_suffix Current admin page hook.
 */
function shopeyai_vf_enqueue( $hook_suffix ) {
	if ( 'post.php' !== $hook_suffix || ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen check only.
	$product_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	if ( ! $product_id || 'product' !== get_post_type( $product_id )
		|| ! current_user_can( 'edit_post', $product_id ) ) {
		return;
	}
	$product = wc_get_product( $product_id );
	if ( ! $product || ! $product->is_type( array( 'variable', 'variable-subscription' ) ) ) {
		return;
	}
	$total = count( $product->get_children() );
	if ( $total < 2 ) {
		return;
	}

	$data = array(
		'productId'  => $product_id,
		'total'      => $total,
		'loadCap'    => SHOPEYAI_VF_LOAD_CAP,
		'attributes' => shopeyai_vf_product_attribute_filters( $product ),
		'i18n'       => array(
			'search'      => __( 'Search variations…', 'shopeyai-variation-filter' ),
			'all'         => __( 'All', 'shopeyai-variation-filter' ),
			'clear'       => __( 'Clear', 'shopeyai-variation-filter' ),
			/* translators: 1: variations shown, 2: total variations. */
			'showing'     => __( 'Showing %1$s of %2$s variations', 'shopeyai-variation-filter' ),
			'loading'     => __( 'Loading all variations…', 'shopeyai-variation-filter' ),
			'noMatch'     => __( 'No variations match this filter.', 'shopeyai-variation-filter' ),
			'saveFirst'   => __( 'Save variation changes first to search all variations — filtering this page only.', 'shopeyai-variation-filter' ),
			'loadFailed'  => __( 'Could not load all variations — filtering this page only.', 'shopeyai-variation-filter' ),
		),
	);

	wp_register_style( 'shopeyai-variation-filter', false, array(), SHOPEYAI_VF_VERSION );
	wp_enqueue_style( 'shopeyai-variation-filter' );
	wp_add_inline_style( 'shopeyai-variation-filter', shopeyai_vf_css() );

	wp_register_script( 'shopeyai-variation-filter', false, array( 'jquery' ), SHOPEYAI_VF_VERSION, true );
	wp_enqueue_script( 'shopeyai-variation-filter' );
	wp_add_inline_script(
		'shopeyai-variation-filter',
		'var ShopeyaiVF = ' . wp_json_encode( $data ) . ";\n" . shopeyai_vf_js()
	);
}
add_action( 'admin_enqueue_scripts', 'shopeyai_vf_enqueue' );

/**
 * Toolbar styles (admin colours follow the Shopeyai menu mu).
 *
 * @return string CSS.
 */
function shopeyai_vf_css() {
	return <<<'CSS'
.svf-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:12px;padding:10px 12px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px}
.svf-toolbar .svf-search{min-width:230px;height:32px}
.svf-toolbar select.svf-attr{height:32px;max-width:230px}
.svf-toolbar .svf-count{color:#50575e}
.svf-toolbar .svf-note{color:#b32d2e}
.svf-no-match{margin:0 12px 12px;padding:12px;color:#50575e;background:#fff;border:1px dashed #c3c4c7;border-radius:4px}
CSS;
}

/**
 * Toolbar behaviour. Plain jQuery against WooCommerce's own
 * variation markup/events; no WooCommerce files touched.
 *
 * @return string JavaScript.
 */
function shopeyai_vf_js() {
	return <<<'JS'
(function ($) {
	'use strict';
	var cfg = window.ShopeyaiVF || {};
	var i18n = cfg.i18n || {};
	var total = parseInt(cfg.total, 10) || 0;
	var loadCap = parseInt(cfg.loadCap, 10) || 500;
	var loadedAll = false;
	var loadingAll = false;
	var loadFailed = false;
	var wasFiltered = false;
	var $panel, $wrapper, $toolbar, $search, $count, $note, $noMatch;

	// Count semantics: the total is always the real variation
	// count (never the loaded-page size, never 0 while
	// variations exist — the toolbar is built before
	// WooCommerce AJAX-loads the first page of rows). With no
	// search/filter every variation matches, so shown = total
	// ("55 of 55") even while only page 1 is rendered; with a
	// filter, shown = matching rows ("5 of 55", "0 of 55").
	function countFor(matching, rowCount, active) {
		var ofTotal = Math.max(total, rowCount);
		var shown = active ? matching : ofTotal;
		if (shown > ofTotal) { shown = ofTotal; }
		return { shown: shown, total: ofTotal };
	}
	// Exposed for the count-logic test harness.
	cfg.countFor = countFor;

	function esc(text) {
		return $('<div>').text(text == null ? '' : String(text)).html();
	}

	function rows() {
		return $wrapper.find('.woocommerce_variation');
	}

	function filterActive() {
		if ($.trim($search.val())) { return true; }
		var active = false;
		$toolbar.find('select.svf-attr').each(function () {
			if ($(this).val()) { active = true; }
		});
		return active;
	}

	function rowHaystack($row) {
		var parts = [];
		var id = $row.find('input[name^="variable_post_id"]').val();
		if (id) { parts.push('#' + id); parts.push(String(id)); }
		$row.find('h3 select').each(function () {
			var $sel = $(this);
			parts.push($sel.val() || '');
			parts.push($sel.find('option:selected').text());
		});
		parts.push($row.find('input[name^="variable_sku"]').val() || '');
		return parts.join(' ').toLowerCase();
	}

	function rowMatches($row) {
		var ok = true;
		$toolbar.find('select.svf-attr').each(function () {
			var want = $(this).val();
			if (!want) { return; }
			var prefix = ('attribute_' + $(this).attr('data-key')).toLowerCase();
			var $sel = $row.find('h3 select').filter(function () {
				return 0 === (this.name || '').toLowerCase().indexOf(prefix);
			}).first();
			if (!$sel.length) { ok = false; return; }
			var value = $sel.val() || '';
			// Empty value = "Any <attribute>": matches every choice.
			if (value && value !== want) { ok = false; }
		});
		if (!ok) { return false; }
		var query = $.trim($search.val()).toLowerCase();
		if (!query) { return true; }
		var haystack = rowHaystack($row);
		var words = query.split(/\s+/);
		for (var i = 0; i < words.length; i++) {
			if (haystack.indexOf(words[i]) === -1) { return false; }
		}
		return true;
	}

	function setNote(text) {
		$note.text(text || '');
	}

	function applyFilter() {
		var $rows = rows();
		var active = filterActive();
		var matching = 0;
		// Only show/hide rows while a filter is (or was) active,
		// so a plain list reload never unhides rows WooCommerce
		// itself keeps hidden.
		if (active || wasFiltered) {
			$rows.each(function () {
				var $row = $(this);
				var match = rowMatches($row);
				$row.toggle(match);
				if (match) { matching++; }
			});
		}
		wasFiltered = active;
		$noMatch.toggle(active && $rows.length > 0 && matching === 0);
		var count = countFor(matching, $rows.length, active);
		total = count.total;
		$count.text((i18n.showing || 'Showing %1$s of %2$s variations')
			.replace('%1$s', count.shown).replace('%2$s', count.total));
		if (!active || loadedAll) { setNote(''); }
		if (active) { maybeLoadAll($rows.length); }
	}

	function maybeLoadAll(loadedCount) {
		if (loadedAll || loadingAll) { return; }
		if (loadFailed) {
			setNote(i18n.loadFailed || '');
			return;
		}
		if (!loadedCount) {
			// WooCommerce has not AJAX-loaded the first page
			// yet; its woocommerce_variations_loaded event
			// reapplies the filter (and this load) once rows
			// exist, so the two loads never race.
			setNote(i18n.loading || '');
			return;
		}
		if (loadedCount >= Math.min(total, loadCap)) { return; }
		if ($wrapper.find('.variation-needs-update').length) {
			setNote(i18n.saveFirst || '');
			return;
		}
		var wc = window.woocommerce_admin_meta_boxes_variations;
		if (!wc || !wc.ajax_url || !wc.load_variations_nonce) {
			loadFailed = true;
			setNote(i18n.loadFailed || '');
			return;
		}
		loadingAll = true;
		setNote(i18n.loading || '');
		var perPage = Math.min(total, loadCap);
		$.ajax({
			url: wc.ajax_url,
			type: 'POST',
			data: {
				action: 'woocommerce_load_variations',
				security: wc.load_variations_nonce,
				product_id: cfg.productId,
				attributes: $wrapper.data('attributes'),
				page: 1,
				per_page: perPage
			},
			success: function (response) {
				loadingAll = false;
				loadedAll = true;
				$wrapper.empty().append(response).attr('data-page', 1);
				$panel.find('.variations-pagenav').hide();
				// Fewer rows than requested = every variation is
				// loaded, so the row count is the real total
				// (e.g. 55), whatever the earlier count said.
				if (rows().length < perPage) { total = rows().length; }
				$('#woocommerce-product-data').trigger('woocommerce_variations_loaded');
				setNote('');
				applyFilter();
			},
			error: function () {
				loadingAll = false;
				loadFailed = true;
				setNote(i18n.loadFailed || '');
			}
		});
	}

	function buildToolbar() {
		$panel = $('#variable_product_options');
		$wrapper = $panel.find('.woocommerce_variations');
		if (!$panel.length || !$wrapper.length || $panel.find('.svf-toolbar').length) { return false; }

		var html = '<div class="svf-toolbar">'
			+ '<input type="search" class="svf-search" placeholder="' + esc(i18n.search || 'Search variations…') + '">';
		$.each(cfg.attributes || [], function (_, attr) {
			html += '<select class="svf-attr" data-key="' + esc(attr.key) + '" aria-label="' + esc(attr.label) + '">'
				+ '<option value="">' + esc((i18n.all || 'All') + ' ' + attr.label) + '</option>';
			$.each(attr.options || [], function (_, option) {
				html += '<option value="' + esc(option.value) + '">' + esc(option.label) + '</option>';
			});
			html += '</select>';
		});
		html += '<button type="button" class="button svf-clear">' + esc(i18n.clear || 'Clear') + '</button>'
			+ '<span class="svf-count"></span><span class="svf-note"></span></div>'
			+ '<div class="svf-no-match" style="display:none">' + esc(i18n.noMatch || '') + '</div>';

		$wrapper.before(html);
		$toolbar = $panel.find('.svf-toolbar');
		$search = $toolbar.find('.svf-search');
		$count = $toolbar.find('.svf-count');
		$note = $toolbar.find('.svf-note');
		$noMatch = $panel.find('.svf-no-match');

		var timer = null;
		$search.on('input', function () {
			clearTimeout(timer);
			timer = setTimeout(applyFilter, 150);
		});
		$search.on('keydown', function (event) {
			if (13 === event.which) { event.preventDefault(); applyFilter(); }
		});
		$toolbar.on('change', 'select.svf-attr', applyFilter);
		$toolbar.on('click', '.svf-clear', function () {
			$search.val('');
			$toolbar.find('select.svf-attr').val('');
			setNote('');
			applyFilter();
		});
		applyFilter();
		return true;
	}

	$(function () {
		if (!buildToolbar()) { return; }
		// WooCommerce reloads the list on page change / add /
		// remove / save: keep the filter applied to fresh rows.
		$('#woocommerce-product-data').on('woocommerce_variations_loaded', function () {
			if (loadingAll) { return; }
			var num = $panel.find('.variations-pagenav .displaying-num').text();
			var numbers = (num || '').match(/[0-9][0-9,]*/g);
			var parsed = numbers ? parseInt(numbers[numbers.length - 1].replace(/,/g, ''), 10) : 0;
			if (parsed) { total = parsed; }
			// A paged reload (page change / add / remove / save)
			// means not everything is loaded any more; a full
			// load-all result stays loaded, cap included.
			if (rows().length < Math.min(total, loadCap)) { loadedAll = false; }
			// A fresh WooCommerce reload may retry a failed
			// load-all once.
			loadFailed = false;
			// Always reapply — not only when a filter is active.
			// The toolbar is built before WooCommerce loads the
			// first rows, so without this the count stayed at
			// its initial value ("Showing 0 of 0") with an empty
			// search and "All" filters on a 55-variation product.
			applyFilter();
		});
	});
})(jQuery);
JS;
}
