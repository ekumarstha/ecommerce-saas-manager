/* Shopeyai Video Widget editor: paste YouTube link -> video shows. No API key. */
(function (wp) {
  'use strict';
  var el = wp.element.createElement;
  var useState = wp.element.useState;
  var Fragment = wp.element.Fragment;
  var __ = wp.i18n.__;
  var InspectorControls = wp.blockEditor.InspectorControls;
  var PanelBody = wp.components.PanelBody;
  var TextControl = wp.components.TextControl;
  var SelectControl = wp.components.SelectControl;
  var RangeControl = wp.components.RangeControl;
  var ToggleControl = wp.components.ToggleControl;
  var Button = wp.components.Button;
  var Notice = wp.components.Notice;

  function parseVideo(url) {
    url = (url || '').trim();
    if (!url) return null;
    if (!/^https?:\/\//i.test(url) && /^(www\.|m\.)?(youtube\.com|youtu\.be|vimeo\.com)\//i.test(url)) url = 'https://' + url;
    var match;
    match = url.match(/^https?:\/\/(?:www\.|m\.|music\.)?(?:youtube(?:-nocookie)?\.com\/(?:watch\?[^#]*v=|shorts\/|embed\/|live\/|v\/)|youtu\.be\/)([A-Za-z0-9_-]{6,20})/i);
    if (match) return { type: 'youtube', id: match[1], thumb: 'https://i.ytimg.com/vi/' + match[1] + '/hqdefault.jpg' };
    match = url.match(/^https?:\/\/(?:www\.|player\.)?vimeo\.com\/(?:video\/)?(\d{5,15})/i);
    if (match) return { type: 'vimeo', id: match[1], thumb: '' };
    if (/^https?:\/\/\S+\.(mp4|webm)(\?\S*)?$/i.test(url)) return { type: 'file', id: '', thumb: '' };
    return null;
  }

  wp.blocks.registerBlockType('shopeyai/video-widget', {
    apiVersion: 3,
    title: __('Shopeyai Video Widget', 'ecommerce-saas-manager'),
    description: __('Paste a YouTube link and the video shows. Grid, slider or list.', 'ecommerce-saas-manager'),
    category: 'shopeyai',
    icon: 'video-alt3',
    keywords: ['video', 'youtube', 'vimeo', 'slider', 'shopeyai'],
    supports: { align: ['wide', 'full'], html: false },
    attributes: {
      heading: { type: 'string', default: 'Videos' },
      layout: { type: 'string', default: 'grid' },
      columns: { type: 'number', default: 3 },
      autoplay: { type: 'boolean', default: false },
      center: { type: 'boolean', default: true },
      ctaText: { type: 'string', default: '' },
      ctaUrl: { type: 'string', default: '' },
      videos: { type: 'array', default: [], items: { type: 'object', properties: { url: { type: 'string' }, title: { type: 'string' } } } }
    },
    edit: function (props) {
      var attrs = props.attributes;
      var set = props.setAttributes;
      var state = useState('');
      var paste = state[0], setPaste = state[1];
      var errState = useState('');
      var error = errState[0], setError = errState[1];
      var videos = attrs.videos || [];

      function addVideo() {
        var url = paste.trim();
        if (!parseVideo(url)) {
          setError(__('Paste a valid YouTube, Vimeo or MP4 link.', 'ecommerce-saas-manager'));
          return;
        }
        setError('');
        set({ videos: videos.concat([{ url: url, title: '' }]) });
        setPaste('');
      }
      function updateVideo(index, patch) {
        set({ videos: videos.map(function (v, i) { return i === index ? Object.assign({}, v, patch) : v; }) });
      }
      function move(index, dir) {
        var next = videos.slice();
        var target = index + dir;
        if (target < 0 || target >= next.length) return;
        var tmp = next[index]; next[index] = next[target]; next[target] = tmp;
        set({ videos: next });
      }

      return el(Fragment, null,
        el(InspectorControls, null,
          el(PanelBody, { title: __('Video Widget Settings', 'ecommerce-saas-manager'), initialOpen: true },
            el(TextControl, { label: __('Section heading', 'ecommerce-saas-manager'), value: attrs.heading, onChange: function (v) { set({ heading: v }); } }),
            el(SelectControl, {
              label: __('Layout', 'ecommerce-saas-manager'), value: attrs.layout,
              options: [
                { label: __('Grid', 'ecommerce-saas-manager'), value: 'grid' },
                { label: __('Slider', 'ecommerce-saas-manager'), value: 'slider' },
                { label: __('List', 'ecommerce-saas-manager'), value: 'list' }
              ],
              onChange: function (v) { set({ layout: v }); }
            }),
            el(RangeControl, { label: __('Columns', 'ecommerce-saas-manager'), value: attrs.columns, min: 1, max: 3, onChange: function (v) { set({ columns: v }); } }),
            el(ToggleControl, { label: __('Autoplay slider', 'ecommerce-saas-manager'), checked: !!attrs.autoplay, onChange: function (v) { set({ autoplay: v }); } }),
            el(ToggleControl, { label: __('Center align', 'ecommerce-saas-manager'), checked: !!attrs.center, onChange: function (v) { set({ center: v }); } }),
            el(TextControl, { label: __('CTA button text (optional)', 'ecommerce-saas-manager'), value: attrs.ctaText, onChange: function (v) { set({ ctaText: v }); } }),
            el(TextControl, { label: __('CTA button link', 'ecommerce-saas-manager'), value: attrs.ctaUrl, placeholder: 'https://… or /page/', onChange: function (v) { set({ ctaUrl: v }); } })
          )
        ),
        el('section', { className: 'esm-video-widget esm-video-widget--' + attrs.layout + ' esm-video-widget--cols-' + attrs.columns + (attrs.center ? ' is-centered' : '') },
          attrs.heading ? el('h2', { className: 'esm-video-widget__heading' }, attrs.heading) : null,
          el('div', { className: 'esm-video-widget-editor__paste' },
            el(TextControl, {
              label: __('Paste YouTube link', 'ecommerce-saas-manager'),
              help: __('Watch, youtu.be, Shorts or embed link — also Vimeo / MP4. No API key needed.', 'ecommerce-saas-manager'),
              placeholder: 'https://www.youtube.com/watch?v=…',
              value: paste,
              onChange: setPaste,
              onKeyDown: function (e) { if (e.key === 'Enter') { e.preventDefault(); addVideo(); } }
            }),
            el(Button, { variant: 'primary', onClick: addVideo }, __('Add Video', 'ecommerce-saas-manager'))
          ),
          error ? el(Notice, { status: 'error', isDismissible: false }, error) : null,
          videos.length === 0
            ? el('p', null, __('No videos yet — paste a link above and click Add Video.', 'ecommerce-saas-manager'))
            : videos.map(function (video, index) {
                var parsed = parseVideo(video.url) || {};
                return el('div', { className: 'esm-video-widget-editor__item', key: index },
                  parsed.thumb ? el('img', { src: parsed.thumb, alt: '' }) : el('img', { alt: '' }),
                  el('div', { className: 'esm-video-widget-editor__item-main' },
                    el(TextControl, {
                      label: __('Video title (optional)', 'ecommerce-saas-manager'),
                      value: video.title || '',
                      onChange: function (v) { updateVideo(index, { title: v }); }
                    }),
                    el('p', { className: 'esm-video-widget-editor__url' }, video.url)
                  ),
                  el('div', { className: 'esm-video-widget-editor__actions' },
                    el(Button, { icon: 'arrow-up-alt2', label: __('Move up', 'ecommerce-saas-manager'), disabled: index === 0, onClick: function () { move(index, -1); } }),
                    el(Button, { icon: 'arrow-down-alt2', label: __('Move down', 'ecommerce-saas-manager'), disabled: index === videos.length - 1, onClick: function () { move(index, 1); } }),
                    el(Button, { icon: 'trash', isDestructive: true, label: __('Remove video', 'ecommerce-saas-manager'), onClick: function () { set({ videos: videos.filter(function (_, i) { return i !== index; }) }); } })
                  )
                );
              }),
          attrs.ctaText ? el('p', { className: 'esm-video-widget__cta' }, el('span', { className: 'esm-video-widget__cta-button' }, attrs.ctaText)) : null
        )
      );
    },
    save: function () { return null; }
  });
})(window.wp);
