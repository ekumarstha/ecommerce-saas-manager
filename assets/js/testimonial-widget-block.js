/* Shopeyai Testimonial Widget editor: add testimonial -> card shows in grid. */
(function (wp) {
  'use strict';
  var el = wp.element.createElement;
  var useState = wp.element.useState;
  var Fragment = wp.element.Fragment;
  var __ = wp.i18n.__;
  var InspectorControls = wp.blockEditor.InspectorControls;
  var MediaUpload = wp.blockEditor.MediaUpload;
  var PanelBody = wp.components.PanelBody;
  var TextControl = wp.components.TextControl;
  var TextareaControl = wp.components.TextareaControl;
  var SelectControl = wp.components.SelectControl;
  var RangeControl = wp.components.RangeControl;
  var ToggleControl = wp.components.ToggleControl;
  var Button = wp.components.Button;
  var Notice = wp.components.Notice;

  function stars(rating) {
    var out = '';
    for (var i = 1; i <= 5; i++) out += i <= rating ? '★' : '☆';
    return out;
  }
  function initials(name) {
    var parts = (name || '').trim().split(/\s+/).filter(Boolean);
    return parts.slice(0, 2).map(function (p) { return p.charAt(0).toUpperCase(); }).join('') || '?';
  }

  wp.blocks.registerBlockType('shopeyai/testimonial-widget', {
    apiVersion: 3,
    title: __('Shopeyai Testimonial Widget', 'ecommerce-saas-manager'),
    description: __('Show customer testimonials in a nice card grid, slider or list.', 'ecommerce-saas-manager'),
    category: 'shopeyai',
    icon: 'format-quote',
    keywords: ['testimonial', 'reviews', 'stars', 'grid', 'shopeyai'],
    supports: { align: ['wide', 'full'], html: false },
    attributes: {
      heading: { type: 'string', default: 'Testimonials' },
      layout: { type: 'string', default: 'grid' },
      styleVariant: { type: 'string', default: 'cards' },
      columns: { type: 'number', default: 3 },
      autoplay: { type: 'boolean', default: false },
      center: { type: 'boolean', default: true },
      ctaText: { type: 'string', default: '' },
      ctaUrl: { type: 'string', default: '' },
      testimonials: {
        type: 'array', default: [],
        items: { type: 'object', properties: {
          quote: { type: 'string' }, name: { type: 'string' }, role: { type: 'string' },
          rating: { type: 'number' }, photo: { type: 'string' }
        } }
      }
    },
    edit: function (props) {
      var attrs = props.attributes;
      var set = props.setAttributes;
      var items = attrs.testimonials || [];
      var draftState = useState({ quote: '', name: '', role: '', rating: 5, photo: '' });
      var draft = draftState[0], setDraft = draftState[1];
      var errState = useState('');
      var error = errState[0], setError = errState[1];

      function patchDraft(patch) { setDraft(Object.assign({}, draft, patch)); }
      function addTestimonial() {
        if (!draft.quote.trim() && !draft.name.trim()) {
          setError(__('Write a quote or a name first.', 'ecommerce-saas-manager'));
          return;
        }
        setError('');
        set({ testimonials: items.concat([Object.assign({}, draft)]) });
        setDraft({ quote: '', name: '', role: '', rating: 5, photo: '' });
      }
      function updateItem(index, patch) {
        set({ testimonials: items.map(function (t, i) { return i === index ? Object.assign({}, t, patch) : t; }) });
      }
      function move(index, dir) {
        var next = items.slice();
        var target = index + dir;
        if (target < 0 || target >= next.length) return;
        var tmp = next[index]; next[index] = next[target]; next[target] = tmp;
        set({ testimonials: next });
      }
      function photoField(value, onChange) {
        return el(Fragment, null,
          el(TextControl, {
            label: __('Photo URL (optional)', 'ecommerce-saas-manager'),
            placeholder: 'https://…',
            value: value || '',
            onChange: onChange
          }),
          MediaUpload ? el(MediaUpload, {
            onSelect: function (media) { onChange(media && media.url ? media.url : ''); },
            allowedTypes: ['image'],
            render: function (obj) {
              return el(Button, { variant: 'secondary', onClick: obj.open },
                __('Choose photo from Media Library', 'ecommerce-saas-manager'));
            }
          }) : null
        );
      }
      function ratingField(value, onChange) {
        return el(SelectControl, {
          label: __('Star rating', 'ecommerce-saas-manager'),
          value: String(value || 5),
          options: [5, 4, 3, 2, 1].map(function (n) {
            return { label: stars(n) + ' (' + n + ')', value: String(n) };
          }),
          onChange: function (v) { onChange(parseInt(v, 10)); }
        });
      }

      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Testimonial Widget Settings', 'ecommerce-saas-manager'), initialOpen: true },
            el(TextControl, { label: __('Section heading', 'ecommerce-saas-manager'), value: attrs.heading, onChange: function (v) { set({ heading: v }); } }),
            el(SelectControl, {
              label: __('Layout', 'ecommerce-saas-manager'), value: attrs.layout,
              options: [
                { label: __('Grid (cards)', 'ecommerce-saas-manager'), value: 'grid' },
                { label: __('Slider', 'ecommerce-saas-manager'), value: 'slider' },
                { label: __('List', 'ecommerce-saas-manager'), value: 'list' }
              ],
              onChange: function (v) { set({ layout: v }); }
            }),
            el(SelectControl, {
              label: __('Card style', 'ecommerce-saas-manager'), value: attrs.styleVariant,
              options: [
                { label: __('Cards (shadow)', 'ecommerce-saas-manager'), value: 'cards' },
                { label: __('Minimal', 'ecommerce-saas-manager'), value: 'minimal' },
                { label: __('Dark maroon', 'ecommerce-saas-manager'), value: 'dark' }
              ],
              onChange: function (v) { set({ styleVariant: v }); }
            }),
            el(RangeControl, { label: __('Columns', 'ecommerce-saas-manager'), value: attrs.columns, min: 1, max: 3, onChange: function (v) { set({ columns: v }); } }),
            el(ToggleControl, { label: __('Autoplay slider', 'ecommerce-saas-manager'), checked: !!attrs.autoplay, onChange: function (v) { set({ autoplay: v }); } }),
            el(ToggleControl, { label: __('Center align', 'ecommerce-saas-manager'), checked: !!attrs.center, onChange: function (v) { set({ center: v }); } }),
            el(TextControl, { label: __('CTA button text (optional)', 'ecommerce-saas-manager'), value: attrs.ctaText, onChange: function (v) { set({ ctaText: v }); } }),
            el(TextControl, { label: __('CTA button link', 'ecommerce-saas-manager'), value: attrs.ctaUrl, placeholder: 'https://… or /page/', onChange: function (v) { set({ ctaUrl: v }); } })
          )
        ),
        el('section', { className: 'esm-testimonial-widget esm-testimonial-widget--' + attrs.layout + ' esm-testimonial-widget--style-' + attrs.styleVariant + ' esm-testimonial-widget--cols-' + attrs.columns + (attrs.center ? ' is-centered' : '') },
          attrs.heading ? el('h2', { className: 'esm-testimonial-widget__heading' }, attrs.heading) : null,
          items.length === 0
            ? el('p', null, __('No testimonials yet — add your first one below. They show as a nice card grid.', 'ecommerce-saas-manager'))
            : el('div', { className: 'esm-testimonial-widget__viewport' },
                el('div', { className: 'esm-testimonial-widget__track' },
                  items.map(function (item, index) {
                    return el('figure', { className: 'esm-testimonial-widget__card', key: index },
                      el('span', { className: 'esm-testimonial-widget__quote-mark', 'aria-hidden': true }, '“'),
                      el('span', { className: 'esm-testimonial-widget__stars' }, stars(item.rating || 5)),
                      item.quote ? el('blockquote', { className: 'esm-testimonial-widget__quote' }, item.quote) : null,
                      el('figcaption', { className: 'esm-testimonial-widget__person' },
                        item.photo
                          ? el('img', { className: 'esm-testimonial-widget__avatar', src: item.photo, alt: '' })
                          : el('span', { className: 'esm-testimonial-widget__avatar esm-testimonial-widget__avatar--initials' }, initials(item.name)),
                        el('span', { className: 'esm-testimonial-widget__meta' },
                          item.name ? el('strong', { className: 'esm-testimonial-widget__name' }, item.name) : null,
                          item.role ? el('span', { className: 'esm-testimonial-widget__role' }, item.role) : null
                        )
                      )
                    );
                  })
                )
              ),
          items.map(function (item, index) {
            return el('div', { className: 'esm-testimonial-widget-editor__item', key: 'edit-' + index },
              el(TextareaControl, { label: __('Quote', 'ecommerce-saas-manager'), value: item.quote || '', onChange: function (v) { updateItem(index, { quote: v }); } }),
              el(TextControl, { label: __('Name', 'ecommerce-saas-manager'), value: item.name || '', onChange: function (v) { updateItem(index, { name: v }); } }),
              el(TextControl, { label: __('Role / location', 'ecommerce-saas-manager'), value: item.role || '', onChange: function (v) { updateItem(index, { role: v }); } }),
              ratingField(item.rating, function (v) { updateItem(index, { rating: v }); }),
              photoField(item.photo, function (v) { updateItem(index, { photo: v }); }),
              el('div', { className: 'esm-testimonial-widget-editor__actions' },
                el(Button, { icon: 'arrow-up-alt2', label: __('Move up', 'ecommerce-saas-manager'), disabled: index === 0, onClick: function () { move(index, -1); } }),
                el(Button, { icon: 'arrow-down-alt2', label: __('Move down', 'ecommerce-saas-manager'), disabled: index === items.length - 1, onClick: function () { move(index, 1); } }),
                el(Button, { icon: 'trash', isDestructive: true, label: __('Remove testimonial', 'ecommerce-saas-manager'), onClick: function () { set({ testimonials: items.filter(function (_, i) { return i !== index; }) }); } })
              )
            );
          }),
          el('div', { className: 'esm-testimonial-widget-editor__add' },
            el('h3', null, __('Add testimonial', 'ecommerce-saas-manager')),
            el(TextareaControl, { label: __('Quote', 'ecommerce-saas-manager'), placeholder: __('What did they say?', 'ecommerce-saas-manager'), value: draft.quote, onChange: function (v) { patchDraft({ quote: v }); } }),
            el(TextControl, { label: __('Name', 'ecommerce-saas-manager'), value: draft.name, onChange: function (v) { patchDraft({ name: v }); } }),
            el(TextControl, { label: __('Role / location', 'ecommerce-saas-manager'), placeholder: __('e.g. Reader, Boston', 'ecommerce-saas-manager'), value: draft.role, onChange: function (v) { patchDraft({ role: v }); } }),
            ratingField(draft.rating, function (v) { patchDraft({ rating: v }); }),
            photoField(draft.photo, function (v) { patchDraft({ photo: v }); }),
            error ? el(Notice, { status: 'error', isDismissible: false }, error) : null,
            el(Button, { variant: 'primary', onClick: addTestimonial }, __('Add Testimonial', 'ecommerce-saas-manager'))
          ),
          attrs.ctaText ? el('p', { className: 'esm-testimonial-widget__cta' }, el('span', { className: 'esm-testimonial-widget__cta-button' }, attrs.ctaText)) : null
        )
      );
    },
    save: function () { return null; }
  });
})(window.wp);
