/* BS Cenník – bočné menu kategórií: zvýrazní kategóriu, v ktorej práve čítate.
   Aktívna je posledná kategória, ktorej nadpis už prešiel hornou časťou okna; na konci stránky posledná.
   Po kliknutí ostane zvýraznená kliknutá kategória (aj keď je krátka a nedá sa posunúť až hore). */
( function () {
	document.querySelectorAll( '.bs-cennik--menu' ).forEach( function ( box ) {
		var links = [], sections = [];
		box.querySelectorAll( '.bs-cennik__menu a' ).forEach( function ( a ) {
			var s = document.getElementById( a.getAttribute( 'href' ).slice( 1 ) );
			if ( s ) { links.push( a ); sections.push( s ); }
		} );
		if ( ! sections.length ) return;
		var nav = box.querySelector( '.bs-cennik__menu ul' );
		var current = null, lock = false, timer = 0, clicked = -1;

		function activate( i ) {
			var a = links[ i ];
			if ( a === current ) return;
			if ( current ) current.classList.remove( 'is-active' );
			a.classList.add( 'is-active' );
			current = a;
			// na mobile je menu vodorovný riadok – posunúť ho na aktívnu položku (bez posúvania stránky)
			if ( nav.scrollWidth > nav.clientWidth ) {
				nav.scrollTo( { left: a.offsetLeft - ( nav.clientWidth - a.offsetWidth ) / 2, behavior: 'smooth' } );
			}
		}

		function update() {
			if ( lock ) return;
			var hranica = Math.min( 160, window.innerHeight * 0.3 );
			var i = 0;
			for ( var k = 0; k < sections.length; k++ ) {
				if ( sections[ k ].getBoundingClientRect().top - hranica <= 0 ) i = k;
			}
			if ( window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4 ) {
				// koniec stránky: kliknutá kategória, ak je ešte na obrazovke, inak posledná
				var c = clicked >= 0 ? sections[ clicked ].getBoundingClientRect() : null;
				if ( c && c.top < window.innerHeight && c.bottom > 0 ) i = clicked;
				else if ( sections[ sections.length - 1 ].getBoundingClientRect().top < window.innerHeight ) i = sections.length - 1;
			} else {
				clicked = -1;
			}
			activate( i );
		}

		links.forEach( function ( a, i ) {
			a.addEventListener( 'click', function () {
				activate( i );
				clicked = i;
				lock = true;
				clearTimeout( timer );
				timer = setTimeout( function () { lock = false; }, 1200 ); // ak sa stránka vôbec neposunie
			} );
		} );

		window.addEventListener( 'scroll', function () {
			if ( lock ) {
				// po kliknutí: počkať, kým sa posúvanie zastaví, a nechať zvýraznenú kliknutú kategóriu
				clearTimeout( timer );
				timer = setTimeout( function () { lock = false; }, 200 );
				return;
			}
			update(); // len pár výpočtov polohy – netreba obmedzovať
		}, { passive: true } );
		window.addEventListener( 'resize', update );
		update();
	} );
} )();
