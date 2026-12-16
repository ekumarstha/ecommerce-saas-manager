/**
 * Global settings tab for the Gutenberg editor sidebar.
 *
 * Adds a third "Global" tab next to Page / Block with toggles
 * for global colors, fonts and layout. Changes preview live in
 * the editor canvas; Save applies them site-wide (the same
 * settings the frontend CSS is generated from).
 */
( function () {
	'use strict';
	var data = window.esmGlobalSettings || {};
	var el = window.wp && wp.element;
	var components = window.wp && wp.components;
	if ( ! el || ! components || ! data.settings ) {
		return;
	}
	var h = el.createElement;
	var Fragment = el.Fragment;
	var useState = el.useState;
	var useEffect = el.useEffect;
	var PanelBody = components.PanelBody;
	var ToggleControl = components.ToggleControl;
	var SelectControl = components.SelectControl;
	var RangeControl = components.RangeControl;
	var Button = components.Button;
	var Notice = components.Notice;

	var DEFAULTS = {
		enabled: false,
		colors_enabled: true,
		primary: '#0866f5',
		accent: '#ef233c',
		background: '#ffffff',
		text: '#102344',
		heading_color: '#09285d',
		button: '#16a34a',
		button_text: '#ffffff',
		fonts_enabled: true,
		layout_enabled: true,
		content_width: 1200,
		corner_radius: 12,
		button_style: 'rounded',
		sticky_header: false,
		header_shadow: false,
		link_underline: false
	};
	var FONT_DEFAULTS = { heading: 'theme', body: 'theme', size: 16, weight: 700 };
	var COLORS = [
		[ 'primary', 'Primary color' ],
		[ 'accent', 'Accent / price color' ],
		[ 'background', 'Background color' ],
		[ 'text', 'Text color' ],
		[ 'heading_color', 'Heading color' ],
		[ 'button', 'Button color' ],
		[ 'button_text', 'Button text color' ]
	];

	// Keep the latest (possibly unsaved) state outside React so
	// closing/reopening the sidebar does not lose edits.
	if ( ! window.__esmGlobalState ) {
		window.__esmGlobalState = {
			settings: Object.assign( {}, DEFAULTS, data.settings ),
			fonts: Object.assign( {}, FONT_DEFAULTS, data.fonts )
		};
	}

	function fontByKey( key ) {
		var found = null;
		( data.catalog || [] ).forEach( function ( font ) {
			if ( font.value === key ) {
				found = font;
			}
		} );
		return found;
	}

	// Mirror of FontSettings::global_css() for the live preview,
	// plus resets so turning a toggle off previews correctly
	// even though the previously saved CSS is still in the canvas.
	// Only reset a section in preview if it was actually applied
	// (saved on, or turned on during this session) — otherwise
	// opening the editor would strip theme colors/fonts.
	var previewApplied = {
		master: !! ( data.settings && data.settings.enabled ),
		colors: !! ( data.settings && data.settings.enabled && data.settings.colors_enabled ),
		fonts: !! ( data.settings && data.settings.enabled && data.settings.fonts_enabled )
	};

	function previewCss( s, fonts ) {
		if ( ! s.enabled ) {
			if ( ! previewApplied.master ) {
				return '';
			}
			return 'body{background-color:unset!important;color:unset;font-family:inherit}'
				+ 'h1,h2,h3,h4,h5,h6,.wp-block-heading{color:unset;font-family:inherit}'
				+ 'a{color:unset;text-decoration:inherit}'
				+ '.wp-block-button__link,button[type="submit"],input[type="submit"]{background-color:unset!important;color:unset!important;border-radius:unset!important}';
		}
		var css = '';
		if ( s.colors_enabled ) {
			css += ':root{--esm-primary:' + s.primary + ';--esm-accent:' + s.accent
				+ ';--esm-background:' + s.background + ';--esm-text:' + s.text
				+ ';--esm-heading:' + s.heading_color + ';--esm-button:' + s.button
				+ ';--esm-button-text:' + s.button_text
				+ ';--wp--preset--color--primary:' + s.primary
				+ ';--wp--preset--color--accent:' + s.accent + '}'
				+ 'body{background-color:' + s.background + '!important;color:' + s.text + '}'
				+ 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-site-title{color:' + s.heading_color + '}'
				+ 'a{color:' + s.primary + '}'
				+ '.price,.woocommerce-Price-amount{color:' + s.accent + '}'
				+ '.wp-block-button__link,button[type="submit"],input[type="submit"],.button.alt,.woocommerce a.button.alt'
				+ '{background-color:' + s.button + '!important;color:' + s.button_text + '!important;border-color:' + s.button + '!important}';
		} else if ( previewApplied.colors ) {
			css += 'body{background-color:unset!important;color:unset}'
				+ 'h1,h2,h3,h4,h5,h6,.wp-block-heading{color:unset}a{color:unset}'
				+ '.wp-block-button__link,button[type="submit"],input[type="submit"]{background-color:unset!important;color:unset!important}';
		}
		if ( s.fonts_enabled ) {
			var bodyFont = fontByKey( fonts.body );
			var headingFont = fontByKey( fonts.heading );
			if ( bodyFont && bodyFont.stack ) {
				css += 'body{font-family:' + bodyFont.stack + '!important;font-size:' + fonts.size + 'px}';
			} else if ( 16 !== Number( fonts.size ) ) {
				css += 'body{font-size:' + fonts.size + 'px}';
			}
			if ( headingFont && headingFont.stack ) {
				css += 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-site-title,'
					+ '.woocommerce-loop-product__title,.product_title{font-family:' + headingFont.stack
					+ '!important;font-weight:' + fonts.weight + '}';
			}
		} else if ( previewApplied.fonts ) {
			css += 'body{font-family:inherit}h1,h2,h3,h4,h5,h6,.wp-block-heading{font-family:inherit}';
		}
		if ( s.layout_enabled ) {
			var buttonRadius = 'pill' === s.button_style ? 999
				: ( 'square' === s.button_style ? 0 : s.corner_radius );
			css += ':root{--wp--style--global--content-size:' + s.content_width + 'px;'
				+ '--wp--style--global--wide-size:' + ( Number( s.content_width ) + 200 ) + 'px;'
				+ '--esm-radius:' + s.corner_radius + 'px}'
				+ '.wp-block-button__link,button[type="submit"],input[type="submit"],.button{border-radius:' + buttonRadius + 'px!important}'
				+ '.wp-block-image img,.woocommerce ul.products li.product img{border-radius:' + s.corner_radius + 'px}';
			if ( s.sticky_header ) {
				css += '.wp-site-blocks>header,header.wp-block-template-part{position:sticky;top:0;z-index:999}';
			}
			if ( s.header_shadow ) {
				css += '.wp-site-blocks>header,header.wp-block-template-part{box-shadow:0 2px 14px rgba(9,40,93,.14)}';
			}
			if ( s.link_underline ) {
				css += 'a{text-decoration:underline;text-underline-offset:2px}';
			}
		}
		return css;
	}

	function googleFontsUrl( s, fonts ) {
		if ( ! s.enabled || ! s.fonts_enabled ) {
			return '';
		}
		var families = [];
		[ fonts.heading, fonts.body ].forEach( function ( key ) {
			var font = fontByKey( key );
			if ( font && font.google && families.indexOf( font.google ) < 0 ) {
				families.push( font.google );
			}
		} );
		return families.length
			? 'https://fonts.googleapis.com/css2?family=' + families.join( '&family=' ) + '&display=swap'
			: '';
	}

	function applyPreview( s, fonts ) {
		var css = previewCss( s, fonts );
		var url = googleFontsUrl( s, fonts );
		var docs = [ document ];
		var frame = document.querySelector( 'iframe[name="editor-canvas"]' );
		if ( frame ) {
			try {
				if ( frame.contentDocument ) {
					docs.push( frame.contentDocument );
				}
			} catch ( e ) {}
		}
		docs.forEach( function ( doc ) {
			if ( ! doc || ! doc.head ) {
				return;
			}
			var style = doc.getElementById( 'esm-global-settings-preview' );
			if ( ! style ) {
				style = doc.createElement( 'style' );
				style.id = 'esm-global-settings-preview';
				doc.head.appendChild( style );
			}
			style.textContent = css;
			var link = doc.getElementById( 'esm-global-settings-fonts' );
			if ( url ) {
				if ( ! link ) {
					link = doc.createElement( 'link' );
					link.id = 'esm-global-settings-fonts';
					link.rel = 'stylesheet';
					doc.head.appendChild( link );
				}
				if ( link.href !== url ) {
					link.href = url;
				}
			} else if ( link ) {
				link.remove();
			}
		} );
	}

	function GlobalPanel() {
		var statePair = useState( window.__esmGlobalState );
		var state = statePair[ 0 ];
		var setState = statePair[ 1 ];
		var statusPair = useState( '' );
		var status = statusPair[ 0 ];
		var setStatus = statusPair[ 1 ];
		var busyPair = useState( false );
		var busy = busyPair[ 0 ];
		var setBusy = busyPair[ 1 ];
		var s = state.settings;
		var fonts = state.fonts;

		useEffect( function () {
			applyPreview( s, fonts );
		} );

		function update( next ) {
			if ( next.settings.enabled ) {
				previewApplied.master = true;
				if ( next.settings.colors_enabled ) {
					previewApplied.colors = true;
				}
				if ( next.settings.fonts_enabled ) {
					previewApplied.fonts = true;
				}
			}
			window.__esmGlobalState = next;
			setState( next );
			applyPreview( next.settings, next.fonts );
		}
		function setSetting( key, value ) {
			var settings = Object.assign( {}, s );
			settings[ key ] = value;
			// First time the master switch goes on, turn the
			// sections on too so the preview shows the full look.
			if ( 'enabled' === key && value && ! s.colors_enabled && ! s.layout_enabled ) {
				settings.colors_enabled = true;
				settings.layout_enabled = true;
			}
			update( { settings: settings, fonts: fonts } );
		}
		function setFont( key, value ) {
			var nextFonts = Object.assign( {}, fonts );
			nextFonts[ key ] = value;
			update( { settings: s, fonts: nextFonts } );
		}
		function toggle( key, label, help ) {
			return h( ToggleControl, {
				label: label,
				help: help || undefined,
				checked: !! s[ key ],
				disabled: 'enabled' !== key && ! s.enabled,
				onChange: function ( value ) {
					setSetting( key, value );
				}
			} );
		}
		function save() {
			setBusy( true );
			setStatus( '' );
			var body = new FormData();
			body.append( 'action', 'esm_global_settings_save' );
			body.append( '_ajax_nonce', data.nonce );
			body.append( 'settings', JSON.stringify( Object.assign( {}, s, { fonts: fonts } ) ) );
			fetch( data.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					setBusy( false );
					if ( result && result.success ) {
						setStatus( ( result.data && result.data.message ) || 'Global settings saved.' );
					} else {
						setStatus( ( result && result.data && result.data.message ) || 'Could not save. Please try again.' );
					}
				} )
				.catch( function () {
					setBusy( false );
					setStatus( 'Could not save. Please try again.' );
				} );
		}
		function reset() {
			update( {
				settings: Object.assign( {}, DEFAULTS ),
				fonts: Object.assign( {}, FONT_DEFAULTS )
			} );
			setStatus( 'Reset in preview — click Save to apply.' );
		}

		var fontOptions = ( data.catalog || [] ).map( function ( font ) {
			return { value: font.value, label: font.label };
		} );

		return h(
			'div',
			{ className: 'esm-global-panel' },
			h(
				PanelBody,
				{ title: 'Global Settings', initialOpen: true },
				toggle( 'enabled', 'Global styles', 'Master switch for global colors, fonts and layout on the whole store.' ),
				h( 'p', { className: 'esm-global-note', style: { padding: 0 } },
					'Changes preview here instantly. Click Save to apply site-wide.' )
			),
			h(
				PanelBody,
				{ title: 'Global Colors', initialOpen: true },
				toggle( 'colors_enabled', 'Use global colors' ),
				s.colors_enabled ? h(
					Fragment,
					null,
					COLORS.map( function ( row ) {
						var key = row[ 0 ];
						return h(
							'div',
							{ className: 'esm-global-color', key: key },
							h( 'label', { htmlFor: 'esm-global-' + key }, row[ 1 ] ),
							h( 'input', {
								id: 'esm-global-' + key,
								type: 'color',
								value: /^#[0-9a-fA-F]{6}$/.test( s[ key ] ) ? s[ key ] : DEFAULTS[ key ],
								disabled: ! s.enabled,
								onChange: function ( event ) {
									setSetting( key, event.target.value );
								}
							} ),
							h( 'input', {
								type: 'text',
								value: /^#[0-9a-fA-F]{6}$/.test( s[ key ] ) ? s[ key ] : DEFAULTS[ key ],
								disabled: ! s.enabled,
								'aria-label': row[ 1 ] + ' hex value',
								onChange: function ( event ) {
									setSetting( key, event.target.value );
								}
							} )
						);
					} )
				) : null
			),
			h(
				PanelBody,
				{ title: 'Global Fonts', initialOpen: true },
				toggle( 'fonts_enabled', 'Use global fonts' ),
				s.fonts_enabled ? h(
					Fragment,
					null,
					h( SelectControl, {
						label: 'Heading font',
						value: fonts.heading,
						options: fontOptions,
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setFont( 'heading', value );
						}
					} ),
					h( SelectControl, {
						label: 'Body font',
						value: fonts.body,
						options: fontOptions,
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setFont( 'body', value );
						}
					} ),
					h( RangeControl, {
						label: 'Base text size (px)',
						value: Number( fonts.size ),
						min: 14,
						max: 20,
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setFont( 'size', value );
						}
					} ),
					h( SelectControl, {
						label: 'Heading weight',
						value: String( fonts.weight ),
						options: [
							{ value: '400', label: 'Regular' },
							{ value: '500', label: 'Medium' },
							{ value: '600', label: 'Semi Bold' },
							{ value: '700', label: 'Bold' },
							{ value: '800', label: 'Extra Bold' }
						],
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setFont( 'weight', Number( value ) );
						}
					} )
				) : null
			),
			h(
				PanelBody,
				{ title: 'Layout & Buttons', initialOpen: true },
				toggle( 'layout_enabled', 'Use global layout' ),
				s.layout_enabled ? h(
					Fragment,
					null,
					h( RangeControl, {
						label: 'Content width (px)',
						value: Number( s.content_width ),
						min: 900,
						max: 1400,
						step: 20,
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setSetting( 'content_width', value );
						}
					} ),
					h( RangeControl, {
						label: 'Corner radius (px)',
						value: Number( s.corner_radius ),
						min: 0,
						max: 32,
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setSetting( 'corner_radius', value );
						}
					} ),
					h( SelectControl, {
						label: 'Button style',
						value: s.button_style,
						options: [
							{ value: 'rounded', label: 'Rounded' },
							{ value: 'pill', label: 'Pill' },
							{ value: 'square', label: 'Square' }
						],
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setSetting( 'button_style', value );
						}
					} ),
					toggle( 'sticky_header', 'Sticky header' ),
					toggle( 'header_shadow', 'Header shadow' ),
					toggle( 'link_underline', 'Underline links' )
				) : null
			),
			status ? h(
				'div',
				{ className: 'esm-global-status' },
				h( Notice, { status: 'info', isDismissible: false }, status )
			) : null,
			h(
				'div',
				{ className: 'esm-global-actions' },
				h( Button, {
					variant: 'primary',
					isBusy: busy,
					disabled: busy,
					onClick: save
				}, busy ? 'Saving…' : 'Save Global Settings' ),
				h( Button, {
					variant: 'secondary',
					disabled: busy,
					onClick: reset
				}, 'Reset' )
			)
		);
	}

	// --- Inject the Global tab next to Page / Block. ---
	var globalActive = false;
	var renderedInto = null;

	function findInspectorTabs() {
		var lists = document.querySelectorAll( '.components-tab-panel__tabs' );
		for ( var i = 0; i < lists.length; i++ ) {
			var buttons = lists[ i ].querySelectorAll( 'button' );
			var labels = [];
			buttons.forEach( function ( button ) {
				labels.push( ( button.textContent || '' ).trim() );
			} );
			if ( labels.indexOf( 'Block' ) >= 0
				&& ( labels.indexOf( 'Page' ) >= 0 || labels.indexOf( 'Post' ) >= 0 ) ) {
				return lists[ i ];
			}
		}
		return null;
	}

	function ensureTab() {
		var tabs = findInspectorTabs();
		if ( ! tabs ) {
			return;
		}
		var panel = tabs.parentElement;
		if ( ! panel ) {
			return;
		}
		var content = panel.querySelector( ':scope > .components-tab-panel__tab-content' );
		var tab = tabs.querySelector( '.esm-global-tab' );
		if ( ! tab ) {
			tab = document.createElement( 'button' );
			tab.type = 'button';
			tab.className = 'components-button components-tab-panel__tabs-item esm-global-tab';
			tab.setAttribute( 'role', 'tab' );
			tab.textContent = 'Global';
			tab.addEventListener( 'click', function () {
				globalActive = true;
				ensureTab();
			} );
			tabs.appendChild( tab );
			// Clicking Page / Block returns to the native inspector.
			tabs.querySelectorAll( 'button:not(.esm-global-tab)' ).forEach( function ( button ) {
				if ( button.dataset.esmGlobalBound ) {
					return;
				}
				button.dataset.esmGlobalBound = '1';
				button.addEventListener( 'click', function () {
					globalActive = false;
					ensureTab();
				} );
			} );
		}
		var container = panel.querySelector( ':scope > .esm-global-container' );
		if ( ! container ) {
			container = document.createElement( 'div' );
			container.className = 'esm-global-container';
			if ( content && content.nextSibling ) {
				panel.insertBefore( container, content.nextSibling );
			} else {
				panel.appendChild( container );
			}
		}
		var selected = globalActive ? 'true' : 'false';
		if ( tab.getAttribute( 'aria-selected' ) !== selected ) {
			tab.setAttribute( 'aria-selected', selected );
		}
		if ( tab.classList.contains( 'is-active' ) !== globalActive ) {
			tab.classList.toggle( 'is-active', globalActive );
		}
		if ( content && content.style.display !== ( globalActive ? 'none' : '' ) ) {
			content.style.display = globalActive ? 'none' : '';
		}
		if ( container.style.display !== ( globalActive ? '' : 'none' ) ) {
			container.style.display = globalActive ? '' : 'none';
		}
		if ( globalActive && renderedInto !== container ) {
			renderedInto = container;
			if ( el.createRoot ) {
				el.createRoot( container ).render( h( GlobalPanel ) );
			} else {
				el.render( h( GlobalPanel ), container );
			}
		}
	}

	ensureTab();
	if ( window.MutationObserver ) {
		var scheduled = false;
		var observer = new MutationObserver( function () {
			if ( scheduled ) {
				return;
			}
			scheduled = true;
			window.requestAnimationFrame( function () {
				scheduled = false;
				ensureTab();
			} );
		} );
		observer.observe( document.body, { childList: true, subtree: true } );
	}
	window.setInterval( ensureTab, 1500 );
} )();
