/* Shopeyai Content Grid editor: owner can add / modify grid items easily. */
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

  var EMPTY = { image: '', icon: '', title: '', text: '', linkText: '', linkUrl: '' };

  wp.blocks.registerBlockType('shopeyai/content-grid', {
    apiVersion: 3,
    title: __('Shopeyai Content Grid', 'ecommerce-saas-manager'),
    description: __('Add and modify content cards in a nice grid or slider.', 'ecommerce-saas-manager'),
    category: 'shopeyai',
    icon: 'grid-view',
    keywords: ['content', 'grid', 'cards', 'projects', 'shopeyai'],
    supports: { align: ['wide', 'full'], html: false },
    attributes: {
      heading: { type: 'string', default: '' },
      layout: { type: 'string', default: 'grid' },
      styleVariant: { type: 'string', default: 'cards' },
      columns: { type: 'number', default: 3 },
      autoplay: { type: 'boolean', default: false },
      center: { type: 'boolean', default: true },
      items: {
        type: 'array', default: [],
        items: { type: 'object', properties: {
          image: { type: 'string' }, icon: { type: 'string' }, title: { type: 'string' },
          text: { type: 'string' }, linkText: { type: 'string' }, linkUrl: { type: 'string' }
        } }
      }
    },
    edit: function (props) {
      var attrs = props.attributes;
      var set = props.setAttributes;
      var items = attrs.items || [];
      var draftState = useState(Object.assign({}, EMPTY));
      var draft = draftState[0], setDraft = draftState[1];
      var errState = useState('');
      var error = errState[0], setError = errState[1];

      function patchDraft(patch) { setDraft(Object.assign({}, draft, patch)); }
      function addItem() {
        if (!draft.title.trim() && !draft.text.trim()) {
          setError(__('Write a title or text first.', 'ecommerce-saas-manager'));
          return;
        }
        setError('');
        set({ items: items.concat([Object.assign({}, draft)]) });
        setDraft(Object.assign({}, EMPTY));
      }
      function updateItem(index, patch) {
        set({ items: items.map(function (t, i) { return i === index ? Object.assign({}, t, patch) : t; }) });
      }
      function move(index, dir) {
        var next = items.slice();
        var target = index + dir;
        if (target < 0 || target >= next.length) return;
        var tmp = next[index]; next[index] = next[target]; next[target] = tmp;
        set({ items: next });
      }
      function imageField(value, onChange) {
        return el(Fragment, null,
          el(TextControl, {
            label: __('Image URL (optional)', 'ecommerce-saas-manager'),
            placeholder: 'https://…',
            value: value || '',
            onChange: onChange
          }),
          MediaUpload ? el(MediaUpload, {
            onSelect: function (media) { onChange(media && media.url ? media.url : ''); },
            allowedTypes: ['image'],
            render: function (obj) {
              return el(Button, { variant: 'secondary', onClick: obj.open },
                __('Choose image from Media Library', 'ecommerce-saas-manager'));
            }
          }) : null
        );
      }
      function itemFields(item, onPatch) {
        return el(Fragment, null,
          imageField(item.image, function (v) { onPatch({ image: v }); }),
          el(TextControl, { label: __('Icon / emoji (optional)', 'ecommerce-saas-manager'), placeholder: '📚', value: item.icon || '', onChange: function (v) { onPatch({ icon: v }); } }),
          el(TextControl, { label: __('Title', 'ecommerce-saas-manager'), value: item.title || '', onChange: function (v) { onPatch({ title: v }); } }),
          el(TextareaControl, { label: __('Text', 'ecommerce-saas-manager'), value: item.text || '', onChange: function (v) { onPatch({ text: v }); } }),
          el(TextControl, { label: __('Link text (optional)', 'ecommerce-saas-manager'), placeholder: __('Learn more', 'ecommerce-saas-manager'), value: item.linkText || '', onChange: function (v) { onPatch({ linkText: v }); } }),
          el(TextControl, { label: __('Link URL', 'ecommerce-saas-manager'), placeholder: 'https://… or /page/', value: item.linkUrl || '', onChange: function (v) { onPatch({ linkUrl: v }); } })
        );
      }

      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Content Grid Settings', 'ecommerce-saas-manager'), initialOpen: true },
            el(TextControl, { label: __('Section heading (optional)', 'ecommerce-saas-manager'), value: attrs.heading, onChange: function (v) { set({ heading: v }); } }),
            el(SelectControl, {
              label: __('Layout', 'ecommerce-saas-manager'), value: attrs.layout,
              options: [
                { label: __('Grid (cards)', 'ecommerce-saas-manager'), value: 'grid' },
                { label: __('Slider', 'ecommerce-saas-manager'), value: 'slider' }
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
            el(RangeControl, { label: __('Columns', 'ecommerce-saas-manager'), value: attrs.columns, min: 2, max: 4, onChange: function (v) { set({ columns: v }); } }),
            el(ToggleControl, { label: __('Autoplay slider', 'ecommerce-saas-manager'), checked: !!attrs.autoplay, onChange: function (v) { set({ autoplay: v }); } }),
            el(ToggleControl, { label: __('Center align', 'ecommerce-saas-manager'), checked: !!attrs.center, onChange: function (v) { set({ center: v }); } })
          )
        ),
        el('section', { className: 'esm-content-grid esm-content-grid--' + attrs.layout + ' esm-content-grid--style-' + attrs.styleVariant + ' esm-content-grid--cols-' + attrs.columns + (attrs.center ? ' is-centered' : '') },
          attrs.heading ? el('h2', { className: 'esm-content-grid__heading' }, attrs.heading) : null,
          items.length === 0
            ? el('p', null, __('No items yet — add your first card below. You can modify every item anytime.', 'ecommerce-saas-manager'))
            : el('div', { className: 'esm-content-grid__viewport' },
                el('div', { className: 'esm-content-grid__track' },
                  items.map(function (item, index) {
                    return el('article', { className: 'esm-content-grid__card', key: index },
                      item.image
                        ? el('img', { className: 'esm-content-grid__image', src: item.image, alt: '' })
                        : (item.icon ? el('span', { className: 'esm-content-grid__icon' }, item.icon) : null),
                      el('div', { className: 'esm-content-grid__body' },
                        item.title ? el('h3', { className: 'esm-content-grid__title' }, item.title) : null,
                        item.text ? el('p', { className: 'esm-content-grid__text' }, item.text) : null,
                        item.linkUrl ? el('span', { className: 'esm-content-grid__link' }, (item.linkText || __('Learn more', 'ecommerce-saas-manager')) + ' →') : null
                      )
                    );
                  })
                )
              ),
          items.map(function (item, index) {
            return el('div', { className: 'esm-content-grid-editor__item', key: 'edit-' + index },
              el('h3', null, __('Modify item', 'ecommerce-saas-manager') + ' ' + (index + 1) + (item.title ? ': ' + item.title : '')),
              itemFields(item, function (patch) { updateItem(index, patch); }),
              el('div', { className: 'esm-content-grid-editor__actions' },
                el(Button, { icon: 'arrow-up-alt2', label: __('Move up', 'ecommerce-saas-manager'), disabled: index === 0, onClick: function () { move(index, -1); } }),
                el(Button, { icon: 'arrow-down-alt2', label: __('Move down', 'ecommerce-saas-manager'), disabled: index === items.length - 1, onClick: function () { move(index, 1); } }),
                el(Button, { icon: 'trash', isDestructive: true, label: __('Remove item', 'ecommerce-saas-manager'), onClick: function () { set({ items: items.filter(function (_, i) { return i !== index; }) }); } })
              )
            );
          }),
          el('div', { className: 'esm-content-grid-editor__add' },
            el('h3', null, __('Add item', 'ecommerce-saas-manager')),
            itemFields(draft, patchDraft),
            error ? el(Notice, { status: 'error', isDismissible: false }, error) : null,
            el(Button, { variant: 'primary', onClick: addItem }, __('Add Item', 'ecommerce-saas-manager'))
          )
        )
      );
    },
    save: function () { return null; }
  });
})(window.wp);
