/* Blok „Cenník“ – bez build kroku (wp.element.createElement). */
( function ( wp ) {
	const el = wp.element.createElement;
	const { useState, useEffect, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, ToggleControl, CheckboxControl, Spinner, ExternalLink, Placeholder } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const cfg = window.bsCennikBlock || {};

	let cache = null;
	let pending = null;
	function useTree() {
		const [ tree, setTree ] = useState( cache );
		useEffect( () => {
			if ( cache ) return;
			pending = pending || wp.apiFetch( { path: '/bs-cennik/v1/strom' } );
			pending.then( ( t ) => { cache = t; setTree( t ); } );
		}, [] );
		return tree;
	}

	function options( tree ) {
		const o = [ { label: '— vyberte —', value: '' }, { label: 'Celý cenník', value: 'all' } ];
		tree.kategorie.forEach( ( k ) => {
			o.push( { label: k.nazov, value: 'k:' + k.id } );
			k.podkategorie.forEach( ( p ) => o.push( { label: '   – ' + p.nazov, value: 'p:' + p.id } ) );
		} );
		return o;
	}

	function label( i ) {
		return [ i.nazov, i.popis ].filter( Boolean ).join( ' ' ) + ( i.cena ? ' — ' + i.cena : '' );
	}

	/** Riadky patriace k výberu, zoskupené podľa podkategórie. */
	function groups( tree, vyber ) {
		const out = [];
		const [ typ, idStr ] = ( vyber || '' ).split( ':' );
		const id = parseInt( idStr, 10 );
		tree.kategorie.forEach( ( k ) => {
			if ( typ === 'k' && k.id !== id ) return;
			if ( typ === 'p' ) {
				k.podkategorie.forEach( ( p ) => { if ( p.id === id ) out.push( { nazov: p.nazov, polozky: p.polozky } ); } );
				return;
			}
			if ( typ !== 'k' ) return;
			if ( k.polozky.length ) out.push( { nazov: k.nazov, polozky: k.polozky } );
			k.podkategorie.forEach( ( p ) => out.push( { nazov: p.nazov, polozky: p.polozky } ) );
		} );
		return out;
	}

	function Edit( { attributes, setAttributes, isSelected } ) {
		const tree = useTree();
		const blockProps = useBlockProps();
		const { vyber, polozky, nadpis, platnost, menu } = attributes;

		if ( ! tree ) {
			return el( 'div', blockProps, el( Spinner ) );
		}

		const picker = el( SelectControl, {
			label: 'Čo zobraziť',
			value: vyber,
			options: options( tree ),
			onChange: ( v ) => setAttributes( { vyber: v, polozky: [] } ),
			__nextHasNoMarginBottom: true,
		} );

		const grp = groups( tree, vyber );
		const allIds = grp.reduce( ( a, g ) => a.concat( g.polozky.map( ( i ) => i.id ) ), [] );
		const onlySome = polozky.length > 0;

		const inspector = el( InspectorControls, null,
			el( PanelBody, { title: 'Cenník', initialOpen: true },
				picker,
				el( 'div', { style: { height: 16 } } ),
				el( ToggleControl, {
					label: 'Zobraziť nadpis „' + ( tree.nadpis || 'Cenník' ) + '“',
					checked: nadpis,
					onChange: ( v ) => setAttributes( { nadpis: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				el( 'div', { style: { height: 12 } } ),
				el( ToggleControl, {
					label: 'Zobraziť „Cenník platný od“',
					checked: platnost,
					onChange: ( v ) => setAttributes( { platnost: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				vyber === 'all' && el( 'div', { style: { height: 12 } } ),
				vyber === 'all' && el( ToggleControl, {
					label: 'Bočné menu kategórií',
					help: 'Vedľa cenníka zoznam kategórií na rýchly presun (na mobile riadok nad cenníkom).',
					checked: menu,
					onChange: ( v ) => setAttributes( { menu: v } ),
					__nextHasNoMarginBottom: true,
				} ),
				el( 'p', { style: { marginTop: 16 } },
					el( ExternalLink, { href: cfg.adminUrl }, 'Upraviť ceny v Cenníku' ) )
			),
			vyber && vyber !== 'all' && allIds.length > 0 && el( PanelBody, { title: 'Ktoré riadky', initialOpen: onlySome },
				el( ToggleControl, {
					label: onlySome ? 'Len zaškrtnuté riadky' : 'Všetky riadky (aj budúce nové)',
					checked: onlySome,
					help: onlySome ? 'Nové riadky pridané do Cenníka sa sem nepridajú automaticky.' : 'Keď v Cenníku pridáte riadok, objaví sa tu sám.',
					onChange: ( v ) => setAttributes( { polozky: v ? allIds.slice() : [] } ),
					__nextHasNoMarginBottom: true,
				} ),
				onlySome && grp.map( ( g, gi ) => el( Fragment, { key: gi },
					el( 'p', { style: { fontWeight: 600, margin: '14px 0 6px' } }, g.nazov ),
					g.polozky.map( ( i ) => el( CheckboxControl, {
						key: i.id,
						label: label( i ),
						checked: polozky.indexOf( i.id ) !== -1,
						onChange: ( on ) => {
							const next = on ? polozky.concat( [ i.id ] ) : polozky.filter( ( x ) => x !== i.id );
							setAttributes( { polozky: next.length ? next : [ -1 ] } );
						},
						__nextHasNoMarginBottom: true,
					} ) )
				) )
			)
		);

		if ( ! vyber ) {
			return el( 'div', blockProps, inspector,
				el( Placeholder, { icon: 'tag', label: 'Cenník', instructions: 'Vyberte, ktorú časť cenníka chcete na tejto stránke zobraziť. Ceny sa budú aktualizovať samé.' }, picker ) );
		}

		return el( 'div', blockProps, inspector,
			isSelected && el( 'div', { style: { marginBottom: 12, maxWidth: 420 } }, picker ),
			el( ServerSideRender, { block: 'bs-cennik/cennik', attributes: { vyber, polozky, nadpis, platnost, menu } } )
		);
	}

	wp.blocks.registerBlockType( 'bs-cennik/cennik', {
		edit: Edit,
		save: () => null,
	} );
} )( window.wp );
