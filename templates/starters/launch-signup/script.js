// Keep the year in the footer current.
document.querySelectorAll( '.lp [data-lp-year]' ).forEach( function ( element ) {
	element.textContent = new Date().getFullYear();
} );
