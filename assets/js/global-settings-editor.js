/**
 * Global settings tab for the Gutenberg editor sidebar.
 *
 * Adds a third "Global" tab next to Page / Block. The owner
 * either uses the default (theme) settings or chooses their
 * own, grouped like the store itself: Site, Header, Footer
 * and Buttons color groups (each color on its own toggle),
 * plus Fonts, Layout and per-store custom CSS. Changes
 * preview live in the editor canvas; Save applies them site-wide on that store only
 * (the same settings the frontend CSS is generated from).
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
	var RadioControl = components.RadioControl;
	var TextareaControl = components.TextareaControl;
	var SelectControl = components.SelectControl;
	var RangeControl = components.RangeControl;
	var Button = components.Button;
	var Notice = components.Notice;

	var DEFAULTS = {
		mode: 'default',
		enabled: false,
		colors_enabled: true,
		primary: '#0866f5',
		primary_enabled: true,
		accent: '#ef233c',
		accent_enabled: true,
		background: '#ffffff',
		background_enabled: true,
		text: '#102344',
		text_enabled: true,
		heading_color: '#09285d',
		heading_color_enabled: true,
		header_background: '#ffffff',
		header_background_enabled: false,
		header_text: '#102344',
		header_text_enabled: false,
		footer_background: '#09285d',
		footer_background_enabled: false,
		footer_text: '#ffffff',
		footer_text_enabled: false,
		button: '#16a34a',
		button_enabled: true,
		button_text: '#ffffff',
		button_text_enabled: true,
		fonts_enabled: true,
		layout_enabled: true,
		content_width: 1200,
		corner_radius: 12,
		button_style: 'rounded',
		header_style: '',
		sticky_header: false,
		header_shadow: false,
		link_underline: false,
		custom_css_enabled: false,
		custom_css: ''
	};
	var FONT_DEFAULTS = { heading: 'theme', body: 'theme', size: 16, weight: 700 };
	// Colors are grouped like the store itself — Site, Header,
	// Footer, Buttons — instead of one long flat list. Each
	// color has its own toggle: off = theme default for that
	// part, on = the color chosen here. The setting keys are
	// unchanged, so saved values carry over as-is.
	var COLOR_GROUPS = [
		{
			title: 'Site',
			description: 'Main store colors: theme, text, headings, page background and prices.',
			colors: [
				[ 'primary', 'Theme color' ],
				[ 'text', 'Font / text color' ],
				[ 'heading_color', 'Heading color' ],
				[ 'background', 'Background color' ],
				[ 'accent', 'Accent / price color' ]
			]
		},
		{
			title: 'Header',
			description: 'Top bar, logo row and menu colors, plus header behavior.',
			colors: [
				[ 'header_background', 'Background color' ],
				[ 'header_text', 'Text color' ]
			]
		},
		{
			title: 'Footer',
			description: 'Bottom footer area colors.',
			colors: [
				[ 'footer_background', 'Background color' ],
				[ 'footer_text', 'Text color' ]
			]
		},
		{
			title: 'Buttons',
			description: 'Button colors and shape across the store.',
			colors: [
				[ 'button', 'Background color' ],
				[ 'button_text', 'Text color' ]
			]
		}
	];
	var COLOR_KEYS = [];
	COLOR_GROUPS.forEach( function ( group ) {
		group.colors.forEach( function ( row ) {
			COLOR_KEYS.push( row[ 0 ] );
		} );
	} );

	// Keep the latest (possibly unsaved) state outside React so
	// closing/reopening the sidebar does not lose edits.
	if ( ! window.__esmGlobalState ) {
		var initialSettings = Object.assign( {}, DEFAULTS, data.settings );
		// Mode and the legacy master toggle always agree.
		if ( 'custom' !== initialSettings.mode && 'default' !== initialSettings.mode ) {
			initialSettings.mode = initialSettings.enabled ? 'custom' : 'default';
		}
		initialSettings.enabled = 'custom' === initialSettings.mode;
		window.__esmGlobalState = {
			settings: initialSettings,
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

	var HEADER_ROOTS = [
		'header.wp-block-template-part',
		'.wp-site-blocks>header',
		'.saas-site-header',
		'.saas-site-header .saas-header-main',
		'.saas-site-header .saas-header-menu'
	];
	var FOOTER_ROOTS = [
		'footer.wp-block-template-part',
		'.wp-site-blocks>footer',
		'.saas-site-footer'
	];

	function colorResetCss() {
		return 'body{background-color:unset!important;color:unset}'
			+ 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-site-title{color:unset}'
			+ 'a{color:unset}.price,.woocommerce-Price-amount{color:unset}'
			+ HEADER_ROOTS.join( ',' ) + '{background-color:unset!important;color:unset!important}'
			+ 'header.wp-block-template-part a,.saas-site-header a{color:unset!important}'
			+ FOOTER_ROOTS.join( ',' ) + '{background-color:unset!important;color:unset!important}'
			+ 'footer.wp-block-template-part a,.saas-site-footer a{color:unset!important}'
			+ '.wp-block-button__link,button[type="submit"],input[type="submit"]{background-color:unset!important;color:unset!important}';
	}

	function previewCss( s, fonts ) {
		if ( ! s.enabled ) {
			if ( ! previewApplied.master ) {
				return '';
			}
			// Back to default settings: undo the custom look.
			return colorResetCss()
				+ 'body{font-family:inherit}'
				+ 'h1,h2,h3,h4,h5,h6,.wp-block-heading{font-family:inherit}'
				+ 'a{text-decoration:inherit}'
				+ '.wp-block-button__link,button[type="submit"],input[type="submit"]{border-radius:unset!important}';
		}
		var css = '';
		if ( s.colors_enabled ) {
			// Each color applies only when its own toggle is on.
			var on = function ( key ) {
				return !! s[ key + '_enabled' ];
			};
			var vars = '';
			[
				[ 'primary', '--esm-primary' ],
				[ 'accent', '--esm-accent' ],
				[ 'background', '--esm-background' ],
				[ 'text', '--esm-text' ],
				[ 'heading_color', '--esm-heading' ],
				[ 'header_background', '--esm-header-background' ],
				[ 'header_text', '--esm-header-text' ],
				[ 'footer_background', '--esm-footer-background' ],
				[ 'footer_text', '--esm-footer-text' ],
				[ 'button', '--esm-button' ],
				[ 'button_text', '--esm-button-text' ]
			].forEach( function ( row ) {
				if ( on( row[ 0 ] ) ) {
					vars += row[ 1 ] + ':' + s[ row[ 0 ] ] + ';';
				}
			} );
			if ( on( 'primary' ) ) {
				vars += '--wp--preset--color--primary:' + s.primary + ';';
			}
			if ( on( 'accent' ) ) {
				vars += '--wp--preset--color--accent:' + s.accent + ';';
			}
			if ( vars ) {
				css += ':root{' + vars + '}';
			}
			// Reset first so turning one color off previews the
			// theme default again, then apply the chosen ones.
			if ( previewApplied.colors ) {
				css += colorResetCss();
			}
			var body = '';
			if ( on( 'background' ) ) {
				body += 'background-color:' + s.background + '!important;';
			}
			if ( on( 'text' ) ) {
				body += 'color:' + s.text + ';';
			}
			if ( body ) {
				css += 'body{' + body + '}';
			}
			if ( on( 'heading_color' ) ) {
				css += 'h1,h2,h3,h4,h5,h6,.wp-block-heading,.wp-block-site-title{color:' + s.heading_color + '}';
			}
			if ( on( 'primary' ) ) {
				css += 'a{color:' + s.primary + '}';
			}
			if ( on( 'accent' ) ) {
				css += '.price,.woocommerce-Price-amount{color:' + s.accent + '}';
			}
			if ( on( 'header_background' ) ) {
				css += HEADER_ROOTS.join( ',' ) + '{background-color:' + s.header_background + '!important}';
			}
			if ( on( 'header_text' ) ) {
				css += HEADER_ROOTS.join( ',' )
					+ ',header.wp-block-template-part a,.saas-site-header a'
					+ ',header.wp-block-template-part .wp-block-navigation-item__content'
					+ '{color:' + s.header_text + '!important}';
			}
			if ( on( 'footer_background' ) ) {
				css += FOOTER_ROOTS.join( ',' ) + '{background-color:' + s.footer_background + '!important}';
			}
			if ( on( 'footer_text' ) ) {
				var footerText = FOOTER_ROOTS.slice();
				FOOTER_ROOTS.forEach( function ( root ) {
					[ 'a', 'p', 'li', 'h1', 'h2', 'h3', 'h4' ].forEach( function ( tag ) {
						footerText.push( root + ' ' + tag );
					} );
				} );
				css += footerText.join( ',' ) + '{color:' + s.footer_text + '!important}';
			}
			var button = '';
			if ( on( 'button' ) ) {
				button += 'background-color:' + s.button + '!important;border-color:' + s.button + '!important;';
			}
			if ( on( 'button_text' ) ) {
				button += 'color:' + s.button_text + '!important;';
			}
			if ( button ) {
				css += '.wp-block-button__link,button[type="submit"],input[type="submit"],.button.alt,.woocommerce a.button.alt'
					+ '{' + button + '}';
			}
		} else if ( previewApplied.colors ) {
			css += colorResetCss();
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
		// Owner custom CSS for this store only, last so it can
		// override the choices above. The server sanitizes it
		// again on save; strip style breakout here too.
		if ( s.custom_css_enabled && s.custom_css ) {
			css += '\n' + String( s.custom_css )
				.replace( /<\/?\s*(style|script|iframe)[^>]*>/gi, '' )
				.replace( /@import\b[^;{]*(;|\{[^}]*\})/gi, '' );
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

	// Header design preview: swap the is-style-header-* class on
	// the rendered header group in the canvas (the saved design
	// applies through the Storefront render swap; '' previews
	// the template's assigned design). Preview only — block
	// attributes are never touched.
	function applyHeaderStylePreview( s, docs ) {
		var chosen = /^header-(0[1-9]|[1-4][0-9]|50)$/.test( s.header_style || '' )
			? s.header_style : '';
		var effective = chosen || data.templateHeaderStyle || '';
		docs.forEach( function ( doc ) {
			if ( ! doc || ! doc.querySelectorAll ) {
				return;
			}
			doc.querySelectorAll( '.saas-site-header' ).forEach( function ( node ) {
				if ( undefined === node.dataset.esmHeaderClassOrig ) {
					node.dataset.esmHeaderClassOrig = node.className;
				}
				var tokens = node.dataset.esmHeaderClassOrig.split( /\s+/ ).filter( function ( token ) {
					return token && 0 !== token.indexOf( 'is-style-header-' );
				} );
				if ( effective ) {
					tokens.push( 'is-style-' + effective );
				}
				node.className = tokens.join( ' ' );
			} );
		} );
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
		applyHeaderStylePreview( s, docs );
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
			if ( 'mode' === key ) {
				// Default = theme default settings; custom =
				// owner chooses their own for this store.
				settings.enabled = 'custom' === value;
				// First time custom is chosen, turn the sections
				// on too so the preview shows the full look.
				if ( settings.enabled && ! s.colors_enabled && ! s.layout_enabled ) {
					settings.colors_enabled = true;
					settings.layout_enabled = true;
				}
			}
			// Turning any group color on turns the colors master
			// on too, so Header/Footer/Buttons work without first
			// hunting for the master switch in the Site group.
			if ( value && COLOR_KEYS.indexOf( key.replace( /_enabled$/, '' ) ) >= 0
				&& /_enabled$/.test( key ) ) {
				settings.colors_enabled = true;
			}
			// Header/button/layout controls live in their own
			// groups now; using one turns the layout master on.
			if ( [ 'sticky_header', 'header_shadow', 'link_underline' ].indexOf( key ) >= 0
				? value
				: [ 'button_style', 'corner_radius', 'content_width' ].indexOf( key ) >= 0 ) {
				settings.layout_enabled = true;
			}
			update( { settings: settings, fonts: fonts } );
		}
		function setFont( key, value ) {
			var nextFonts = Object.assign( {}, fonts );
			nextFonts[ key ] = value;
			var settings = Object.assign( {}, s, { fonts_enabled: true } );
			update( { settings: settings, fonts: nextFonts } );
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

		function colorRow( groupTitle, row ) {
			var key = row[ 0 ];
			var colorOn = !! s[ key + '_enabled' ];
			return h(
				'div',
				{ className: 'esm-global-color-row', key: key },
				toggle( key + '_enabled', row[ 1 ] ),
				colorOn ? h(
					'div',
					{ className: 'esm-global-color' },
					h( 'input', {
						id: 'esm-global-' + key,
						type: 'color',
						value: /^#[0-9a-fA-F]{6}$/.test( s[ key ] ) ? s[ key ] : DEFAULTS[ key ],
						disabled: ! s.enabled,
						'aria-label': groupTitle + ' ' + row[ 1 ].toLowerCase(),
						onChange: function ( event ) {
							setSetting( key, event.target.value );
						}
					} ),
					h( 'input', {
						type: 'text',
						value: /^#[0-9a-fA-F]{6}$/.test( s[ key ] ) ? s[ key ] : DEFAULTS[ key ],
						disabled: ! s.enabled,
						'aria-label': groupTitle + ' ' + row[ 1 ].toLowerCase() + ' hex value',
						onChange: function ( event ) {
							setSetting( key, event.target.value );
						}
					} )
				) : null
			);
		}

		// Non-color controls that belong to a group: header
		// behavior under Header, button shape under Buttons.
		function groupExtras( title ) {
			if ( 'Header' === title ) {
				var headerOptions = [ { value: '', label: 'Template default' } ];
				for ( var n = 1; n <= 50; n++ ) {
					var slug = 'header-' + ( n < 10 ? '0' : '' ) + n;
					headerOptions.push( { value: slug, label: 'Header design ' + slug.slice( 7 ) } );
				}
				return h(
					Fragment,
					null,
					h( SelectControl, {
						label: 'Header style',
						value: s.header_style || '',
						options: headerOptions,
						disabled: ! s.enabled,
						help: 'Pick one of the 50 header designs, or keep your template\u2019s assigned design. Previews here; Save applies it site-wide.',
						onChange: function ( value ) {
							setSetting( 'header_style', value );
						}
					} ),
					toggle( 'sticky_header', 'Sticky header', 'Keep the header visible while scrolling.' ),
					toggle( 'header_shadow', 'Header shadow' )
				);
			}
			if ( 'Buttons' === title ) {
				return h(
					Fragment,
					null,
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
					h( RangeControl, {
						label: 'Corner radius (px)',
						value: Number( s.corner_radius ),
						min: 0,
						max: 32,
						disabled: ! s.enabled,
						onChange: function ( value ) {
							setSetting( 'corner_radius', value );
						}
					} )
				);
			}
			return null;
		}

		function colorGroupPanel( group ) {
			return h(
				PanelBody,
				{ title: group.title, initialOpen: true, key: group.title },
				h( 'p', { className: 'esm-global-group-description' }, group.description ),
				'Site' === group.title
					? toggle( 'colors_enabled', 'Use my colors', 'Master switch for the Site, Header, Footer and Buttons colors. Turn each color on to choose it, or leave it off to keep the theme default for that part.' )
					: null,
				s.colors_enabled
					? group.colors.map( function ( row ) {
						return colorRow( group.title, row );
					} )
					: h( 'p', { className: 'esm-global-group-description' },
						'Colors are off. Turn on "Use my colors" in the Site group to choose ' + group.title.toLowerCase() + ' colors.' ),
				groupExtras( group.title )
			);
		}

		return h(
			'div',
			{ className: 'esm-global-panel' },
			h(
				PanelBody,
				{ title: 'Global Settings', initialOpen: true },
				h( RadioControl, {
					label: 'Settings for this store',
					selected: s.mode,
					options: [
						{
							value: 'default',
							label: 'Use default settings',
							description: 'Theme default colors, fonts, header, footer and background. Nothing is changed.'
						},
						{
							value: 'custom',
							label: 'Choose my own',
							description: 'Pick each color, font and layout below, and add custom CSS for this store only.'
						}
					],
					onChange: function ( value ) {
						setSetting( 'mode', value );
					}
				} ),
				h( 'p', { className: 'esm-global-note', style: { padding: 0 } },
					s.enabled
						? 'Changes preview here instantly. Click Save to apply site-wide on this store only.'
						: 'Your store is using the theme default settings. Choose "Choose my own" to change colors, fonts, header, footer, background or add custom CSS.' )
			),
			COLOR_GROUPS.map( colorGroupPanel ),
			h(
				PanelBody,
				{ title: 'Fonts', initialOpen: true },
				toggle( 'fonts_enabled', 'Use my fonts' ),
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
				{ title: 'Layout', initialOpen: true },
				h( 'p', { className: 'esm-global-group-description' },
					'Page width and links. Header behavior is in the Header group; button shape is in the Buttons group.' ),
				toggle( 'layout_enabled', 'Use my layout' ),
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
					toggle( 'link_underline', 'Underline links' )
				) : null
			),
			h(
				PanelBody,
				{ title: 'Custom CSS', initialOpen: false },
				toggle( 'custom_css_enabled', 'Use custom CSS', 'Your own CSS for this store only. It does not affect other stores.' ),
				s.custom_css_enabled ? h( TextareaControl, {
					label: 'Custom CSS',
					className: 'esm-global-custom-css',
					rows: 10,
					value: s.custom_css || '',
					disabled: ! s.enabled,
					placeholder: '.my-class {\n\tcolor: #0866f5;\n}',
					help: 'Plain CSS only. Previews here instantly; Save applies it site-wide on this store.',
					onChange: function ( value ) {
						setSetting( 'custom_css', value );
					}
				} ) : null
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
	// The editor sidebar markup changed across WordPress
	// versions (TabPanel -> Tabs component), so detection is
	// deliberately generic: any tablist holding Page/Post +
	// Block tabs, with a standalone-button fallback inside the
	// editor settings sidebar so Global always shows.
	var globalActive = false;
	var renderedInto = null;

	function tabLabel( button ) {
		return ( button.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function nativeTabs( list ) {
		var tabs = [];
		list.querySelectorAll( 'button, [role="tab"]' ).forEach( function ( button ) {
			if ( tabs.indexOf( button ) < 0
				&& ! button.classList.contains( 'esm-global-tab' ) ) {
				tabs.push( button );
			}
		} );
		return tabs;
	}

	function isInspectorTabList( list ) {
		var labels = nativeTabs( list ).map( tabLabel );
		return labels.indexOf( 'Block' ) >= 0
			&& ( labels.indexOf( 'Page' ) >= 0 || labels.indexOf( 'Post' ) >= 0 );
	}

	function findInspectorTabs() {
		var lists = document.querySelectorAll(
			'.components-tab-panel__tabs, .components-tabs__tablist, [role="tablist"]'
		);
		for ( var i = 0; i < lists.length; i++ ) {
			if ( isInspectorTabList( lists[ i ] ) ) {
				return lists[ i ];
			}
		}
		// Last resort: a Block button whose parent also holds
		// the Page/Post button, whatever the classes are.
		var buttons = document.querySelectorAll( 'button, [role="tab"]' );
		for ( var j = 0; j < buttons.length; j++ ) {
			if ( 'Block' === tabLabel( buttons[ j ] )
				&& buttons[ j ].parentElement
				&& isInspectorTabList( buttons[ j ].parentElement ) ) {
				return buttons[ j ].parentElement;
			}
		}
		return null;
	}

	function sidebarRoot( node ) {
		var root = node && node.closest
			? node.closest( '.interface-complementary-area, .editor-sidebar' )
			: null;
		return root || ( node ? node.parentElement : null );
	}

	function settingsSidebar() {
		var areas = document.querySelectorAll(
			'.interface-complementary-area, .editor-sidebar'
		);
		for ( var i = 0; i < areas.length; i++ ) {
			var label = ( areas[ i ].getAttribute( 'aria-label' ) || '' ).toLowerCase();
			if ( label.indexOf( 'setting' ) >= 0 || areas[ i ].classList.contains( 'editor-sidebar' ) ) {
				return areas[ i ];
			}
		}
		return null;
	}

	function nativePanels( root ) {
		var panels = [];
		if ( ! root ) {
			return panels;
		}
		root.querySelectorAll(
			'[role="tabpanel"], .components-tab-panel__tab-content, .components-tabs__tab-panel'
		).forEach( function ( panel ) {
			if ( panels.indexOf( panel ) < 0
				&& ! panel.classList.contains( 'esm-global-container' ) ) {
				panels.push( panel );
			}
		} );
		return panels;
	}

	function ensureTab() {
		var tabs = findInspectorTabs();
		var root = tabs ? sidebarRoot( tabs ) : settingsSidebar();
		if ( ! root ) {
			return;
		}
		// Header row = direct child of the sidebar that holds
		// the tablist (or the first child in fallback mode).
		var header = tabs;
		while ( header && header.parentElement !== root ) {
			header = header.parentElement;
		}
		if ( ! header ) {
			header = root.firstElementChild;
		}

		var tab = root.querySelector( '.esm-global-tab' );
		if ( tabs && tab && tab.parentElement !== tabs ) {
			tab.remove();
			tab = null;
		}
		if ( ! tab ) {
			tab = document.createElement( 'button' );
			tab.type = 'button';
			// Clone the Block tab's classes so Global looks
			// native in both the old and new sidebar markup.
			var blockTab = null;
			if ( tabs ) {
				nativeTabs( tabs ).forEach( function ( button ) {
					if ( 'Block' === tabLabel( button ) ) {
						blockTab = button;
					}
				} );
			}
			tab.className = blockTab
				? blockTab.className.replace( /\bis-active\b/g, '' ).trim() + ' esm-global-tab'
				: 'components-button esm-global-tab';
			tab.setAttribute( 'role', 'tab' );
			tab.textContent = 'Global';
			tab.addEventListener( 'click', function () {
				globalActive = true;
				ensureTab();
			} );
			if ( tabs ) {
				// Right after Block.
				if ( blockTab && blockTab.nextSibling ) {
					tabs.insertBefore( tab, blockTab.nextSibling );
				} else {
					tabs.appendChild( tab );
				}
			} else if ( header ) {
				// Fallback: own row under the sidebar header.
				var row = document.createElement( 'div' );
				row.className = 'esm-global-tab-row';
				row.appendChild( tab );
				if ( header.nextSibling ) {
					root.insertBefore( row, header.nextSibling );
				} else {
					root.appendChild( row );
				}
			}
		}
		// Drop the fallback row once the real tablist is found.
		if ( tabs ) {
			root.querySelectorAll( '.esm-global-tab-row' ).forEach( function ( row ) {
				row.remove();
			} );
		}
		// Clicking Page / Block returns to the native inspector.
		// Re-bind every pass: React may replace the buttons.
		if ( tabs ) {
			nativeTabs( tabs ).forEach( function ( button ) {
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

		var container = root.querySelector( ':scope > .esm-global-container' );
		if ( ! container ) {
			container = document.createElement( 'div' );
			container.className = 'esm-global-container';
		}
		var anchor = root.querySelector( '.esm-global-tab-row' ) || header;
		if ( anchor && container.previousSibling !== anchor ) {
			if ( anchor.nextSibling ) {
				root.insertBefore( container, anchor.nextSibling );
			} else {
				root.appendChild( container );
			}
		}

		var selected = globalActive ? 'true' : 'false';
		if ( tab.getAttribute( 'aria-selected' ) !== selected ) {
			tab.setAttribute( 'aria-selected', selected );
		}
		if ( tab.classList.contains( 'is-active' ) !== globalActive ) {
			tab.classList.toggle( 'is-active', globalActive );
		}
		// While Global is open, visually deselect Page/Block
		// (React restores them when they are clicked).
		if ( globalActive && tabs ) {
			nativeTabs( tabs ).forEach( function ( button ) {
				if ( 'true' === button.getAttribute( 'aria-selected' ) ) {
					button.setAttribute( 'aria-selected', 'false' );
				}
				button.classList.remove( 'is-active' );
			} );
		}
		nativePanels( root ).forEach( function ( panel ) {
			if ( globalActive ) {
				if ( 'none' !== panel.style.display ) {
					panel.style.display = 'none';
					panel.dataset.esmGlobalHidden = '1';
				}
			} else if ( panel.dataset.esmGlobalHidden ) {
				// Restore only panels we hid, once — never
				// force the inactive native panel visible.
				panel.style.display = '';
				delete panel.dataset.esmGlobalHidden;
			}
		} );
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
