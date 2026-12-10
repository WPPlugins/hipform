/**
 * The "HIPAA Form" block in the editor. Plain JavaScript (no build step).
 *
 * Connected sites pick a form by name; others paste a form ID or link. A preview of the live form is shown in the
 * editor: it is not interactive, and is not counted as a visit.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var c = wp.components;
	var be = wp.blockEditor;
	var host = ( window.hipaaformBlock && window.hipaaformBlock.host ) || 'https://app.hipaaform.ai';
	var ID_RE = /^[a-z0-9]{6,32}$/;

	function parseId( value ) {
		var v = String( value || '' ).trim();
		var match = v.match( /\/f\/([a-z0-9]{6,32})/ ) || v.match( /\bid=["']?([a-z0-9]{6,32})/ );
		return match ? match[ 1 ] : v;
	}

	// One request per editor session, shared by every block on the page.
	var cache = null;
	function loadForms( refresh ) {
		if ( cache && ! refresh ) return cache;
		cache = wp.apiFetch( { path: '/hipaaform/v1/forms' + ( refresh ? '?refresh=1' : '' ) } ).catch( function () {
			return { connected: false, forms: [], error: '', settings_url: '' };
		} );
		return cache;
	}

	function useForms() {
		var state = useState( null );
		var reload = useState( 0 );
		useEffect( function () {
			var live = true;
			loadForms( reload[ 0 ] > 0 ).then( function ( result ) { if ( live ) state[ 1 ]( result ); } );
			return function () { live = false; };
		}, [ reload[ 0 ] ] );
		return { data: state[ 0 ], refresh: function () { state[ 1 ]( null ); reload[ 1 ]( reload[ 0 ] + 1 ); } };
	}

	function Picker( props ) {
		var data = props.forms.data;
		var manual = useState( false );
		if ( ! data ) return el( c.Spinner );
		var children = [];
		if ( data.error ) children.push( el( c.Notice, { status: 'warning', isDismissible: false, key: 'e' }, data.error ) );
		if ( data.connected && data.forms.length && ! manual[ 0 ] ) {
			var options = [ { label: __( 'Choose a form…', 'hipform' ), value: '' } ].concat( data.forms.map( function ( f ) {
				return { label: f.status === 'published' ? f.name : sprintf( __( '%s (draft)', 'hipform' ), f.name ), value: f.id };
			} ) );
			if ( props.id && ! data.forms.some( function ( f ) { return f.id === props.id; } ) ) options.push( { label: props.id, value: props.id } );
			children.push( el( c.SelectControl, {
				key: 's', label: __( 'Form', 'hipform' ), value: props.id, options: options, __nextHasNoMarginBottom: true,
				onChange: function ( value ) { props.onChange( value ); },
			} ) );
			children.push( el( 'div', { className: 'hipaaform-picker__row', key: 'r' },
				el( c.Button, { variant: 'link', onClick: props.forms.refresh }, __( 'Refresh list', 'hipform' ) ),
				el( c.Button, { variant: 'link', onClick: function () { manual[ 1 ]( true ); } }, __( 'Paste an ID instead', 'hipform' ) )
			) );
		} else {
			children.push( el( c.TextControl, {
				key: 't', label: __( 'Form ID or link', 'hipform' ), value: props.id, placeholder: 'k7m2xq9pd4tw', __nextHasNoMarginBottom: true,
				help: __( 'From the Share tab of your form in hipaaform.ai.', 'hipform' ),
				onChange: function ( value ) { props.onChange( parseId( value ) ); },
			} ) );
			if ( data.connected && data.forms.length ) {
				children.push( el( c.Button, { key: 'b', variant: 'link', onClick: function () { manual[ 1 ]( false ); } }, __( 'Choose from your forms', 'hipform' ) ) );
			} else if ( ! data.connected && data.settings_url ) {
				children.push( el( 'p', { key: 'p', style: { margin: 0 } },
					__( 'Connect the plugin to pick forms by name. ', 'hipform' ),
					el( 'a', { href: data.settings_url, target: '_blank', rel: 'noopener noreferrer' }, __( 'Settings → hipaaform.ai', 'hipform' ) )
				) );
			}
		}
		return el( 'div', { className: 'hipaaform-picker' }, children );
	}

	/** What the editor should know about the chosen form before publishing the page. */
	function warnings( id, data ) {
		var out = [];
		if ( ! ID_RE.test( id ) || ! data || ! data.connected || data.error ) return out;
		var form = data.forms.filter( function ( f ) { return f.id === id; } )[ 0 ];
		if ( ! form ) {
			out.push( __( 'This form is not in the connected workspace. Check the ID, or connect the workspace it belongs to.', 'hipform' ) );
			return out;
		}
		if ( form.status !== 'published' ) out.push( __( 'This form is a draft. Visitors see “This form is not available” until you publish it in hipaaform.ai.', 'hipform' ) );
		if ( ! form.allowed_here ) {
			out.push( sprintf(
				__( 'This form may only be shown on %s, so it will not appear on this site. Add this site under Share → Allowed websites in hipaaform.ai.', 'hipform' ),
				form.allowed_domains.join( ', ' )
			) );
		}
		return out;
	}

	function Preview( props ) {
		var frame = wp.element.useRef( null );
		// Start short and grow: the form reports its page height, which is never less than its frame's.
		var height = useState( 320 );
		// The form reports its height, as it does to the embed loader on a live page.
		useEffect( function () {
			var node = frame.current;
			var view = node && node.ownerDocument && node.ownerDocument.defaultView;
			if ( ! view ) return undefined;
			var origin = new URL( host ).origin;
			function onMessage( event ) {
				var data = event.data;
				if ( event.origin !== origin || ! node.contentWindow || event.source !== node.contentWindow ) return;
				if ( ! data || data.source !== 'hipaaform' || data.type !== 'height' || ! isFinite( Number( data.height ) ) ) return;
				height[ 1 ]( Math.min( 3000, Math.max( 160, Math.ceil( Number( data.height ) ) ) ) );
			}
			view.addEventListener( 'message', onMessage );
			return function () { view.removeEventListener( 'message', onMessage ); };
		}, [ props.id ] );
		return el( 'div', { className: 'hipaaform-preview' },
			el( 'iframe', {
				ref: frame,
				src: host + '/f/' + props.id + '?hf_editor=1',
				title: props.title || __( 'Secure form', 'hipform' ),
				loading: 'lazy',
				tabIndex: -1,
				style: { height: height[ 0 ] + 'px' },
			} ),
			el( 'div', { className: 'hipaaform-preview__shield', 'aria-hidden': true } ),
			el( 'span', { className: 'hipaaform-preview__tag' }, __( 'Preview', 'hipform' ) )
		);
	}

	wp.blocks.registerBlockType( 'hipaaform/form', {
		edit: function ( props ) {
			var id = props.attributes.id;
			var valid = ID_RE.test( id );
			var forms = useForms();
			var blockProps = be.useBlockProps( { className: 'hipaaform-block' } );
			var set = function ( value ) { props.setAttributes( { id: value } ); };

			var inspector = el( be.InspectorControls, null,
				el( c.PanelBody, { title: __( 'Form', 'hipform' ) },
					el( Picker, { id: id, forms: forms, onChange: set } ),
					el( c.TextControl, {
						label: __( 'Accessible name', 'hipform' ),
						help: __( 'Read out by screen readers for the form’s frame.', 'hipform' ),
						value: props.attributes.title,
						onChange: function ( value ) { props.setAttributes( { title: value } ); },
						__nextHasNoMarginBottom: true,
					} )
				)
			);

			if ( ! valid ) {
				return el( 'div', blockProps, inspector,
					el( c.Placeholder, {
						icon: 'shield',
						label: __( 'HIPAA Form', 'hipform' ),
						instructions: __( 'Choose the form to show here. Submissions go straight to hipaaform.ai and are never stored in WordPress.', 'hipform' ),
					}, el( Picker, { id: id, forms: forms, onChange: set } ) )
				);
			}
			var known = forms.data && forms.data.connected ? forms.data.forms.filter( function ( f ) { return f.id === id; } )[ 0 ] : null;
			return el( 'div', blockProps, inspector,
				warnings( id, forms.data ).map( function ( text, i ) {
					return el( c.Notice, { status: 'warning', isDismissible: false, key: i }, text );
				} ),
				// A browser refuses to show a form on a site it is not allowed on, so there is nothing to preview.
				known && ! known.allowed_here
					? el( c.Placeholder, { icon: 'shield', label: known.name, instructions: __( 'No preview: this site is not one of the form’s allowed websites.', 'hipform' ) } )
					: el( Preview, { id: id, title: props.attributes.title } )
			);
		},
		save: function () {
			return null;
		},
		transforms: {
			from: [
				{
					type: 'shortcode',
					tag: 'hipaaform',
					attributes: {
						id: { type: 'string', shortcode: function ( a ) { return parseId( a.named.id || '' ); } },
						title: { type: 'string', shortcode: function ( a ) { return a.named.title || 'Secure form'; } },
					},
				},
				{
					type: 'block',
					blocks: [ 'core/shortcode' ],
					isMatch: function ( attributes ) { return /\[hipaaform\b[^\]]*\bid=/.test( attributes.text || '' ); },
					transform: function ( attributes ) {
						var text = attributes.text || '';
						var title = text.match( /\btitle=["']([^"']*)["']/ );
						return wp.blocks.createBlock( 'hipaaform/form', { id: parseId( text ), title: title ? title[ 1 ] : 'Secure form' } );
					},
				},
			],
			to: [
				{
					type: 'block',
					blocks: [ 'core/shortcode' ],
					transform: function ( attributes ) {
						var id = ID_RE.test( attributes.id ) ? attributes.id : '';
						return wp.blocks.createBlock( 'core/shortcode', { text: '[hipaaform id="' + id + '"]' } );
					},
				},
			],
		},
	} );
} )( window.wp );
