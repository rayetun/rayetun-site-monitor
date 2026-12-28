/**
 * Runs in the page (and in same-origin iframes such as the block editor
 * canvas) before every capture, and again after every step, so nothing from
 * the development site leaks into a listing screenshot.
 *
 * Driven by the "tidy" object in jobs.json:
 *   strip         regex source; removed from all text, inputs and the title
 *                 e.g. "\\s*\\((?:[a-z-]+ )*(?:demo|test list)\\)" drops "(demo)" labels
 *   names         [ [ regex source, replacement ], ... ] for test users and
 *                 addresses: [ "pinspot_tester", "Alex" ], [ "priya\\.test@", "priya.nair@" ]
 *   swapImages    regex source matched against img src/srcset and inline
 *                 background images; matches are replaced by neutralImage.
 *                 Use it for anything personal-looking (portraits, ID photos).
 *   neutralImage  URL of a landscape or object photo on the same site
 */
module.exports = ( cfg ) => {
	cfg = cfg || {};
	const strip = cfg.strip ? new RegExp( cfg.strip, 'gi' ) : null;
	const names = ( cfg.names || [] ).map( ( [ a, b ] ) => [ new RegExp( a, 'g' ), b ] );
	const swap = cfg.swapImages ? new RegExp( cfg.swapImages, 'i' ) : null;
	const neutral = cfg.neutralImage || '';

	const fix = ( v ) => {
		if ( strip ) v = v.replace( strip, '' );
		for ( const [ a, b ] of names ) v = v.replace( a, b );
		return v;
	};

	const docs = [ document ];
	document.querySelectorAll( 'iframe' ).forEach( ( f ) => {
		try {
			if ( f.contentDocument && f.contentDocument.body ) docs.push( f.contentDocument );
		} catch ( e ) {}
	} );

	for ( const doc of docs ) {
		const walk = doc.createTreeWalker( doc.body, NodeFilter.SHOW_TEXT );
		let n;
		while ( ( n = walk.nextNode() ) ) {
			const v = fix( n.nodeValue );
			if ( v !== n.nodeValue ) n.nodeValue = v;
		}
		doc.querySelectorAll( 'input, textarea' ).forEach( ( el ) => {
			const v = fix( el.value );
			if ( v !== el.value ) el.value = v;
		} );
		doc.title = fix( doc.title );

		if ( swap && neutral ) {
			doc.querySelectorAll( 'img' ).forEach( ( img ) => {
				if ( swap.test( img.src ) || swap.test( img.srcset || '' ) ) {
					img.removeAttribute( 'srcset' );
					img.src = neutral;
				}
			} );
			doc.querySelectorAll( '[style*="url("]' ).forEach( ( el ) => {
				if ( swap.test( el.style.backgroundImage ) ) el.style.backgroundImage = 'url(' + neutral + ')';
			} );
		}
	}
};
