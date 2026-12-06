/**
 * Landing Domain Router settings page: value hint per mapping type and "Copy link".
 * Translated texts come from data attributes printed by the PHP page.
 *
 * @package KKLPM
 */

( function () {
	const typeField = document.getElementById( 'kklpm-domain-type' );
	const valueField = document.getElementById( 'kklpm-domain-value' );
	const hintField = document.getElementById( 'kklpm-domain-value-hint' );

	if ( typeField && valueField && hintField ) {
		const syncValueHint = function () {
			const option = typeField.options[ typeField.selectedIndex ];

			if ( ! option || ! option.dataset.hint ) {
				return;
			}

			valueField.placeholder = option.dataset.placeholder || '';
			hintField.textContent = option.dataset.hint;
		};

		typeField.addEventListener( 'change', syncValueHint );
		syncValueHint();
	}

	function copyText( text ) {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			return navigator.clipboard.writeText( text );
		}

		const textarea = document.createElement( 'textarea' );
		textarea.value = text;
		textarea.style.position = 'fixed';
		textarea.style.opacity = '0';
		document.body.appendChild( textarea );
		textarea.focus();
		textarea.select();

		try {
			document.execCommand( 'copy' );
		} catch ( error ) {
			// Nothing more we can do here; the user can still select the link manually.
		}

		document.body.removeChild( textarea );

		return Promise.resolve();
	}

	document.querySelectorAll( '.kklpm-copy-link' ).forEach( function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			event.preventDefault();

			const originalText = link.textContent;

			copyText( link.getAttribute( 'data-link' ) ).then( function () {
				link.textContent = link.dataset.copiedLabel || originalText;

				setTimeout( function () {
					link.textContent = originalText;
				}, 1500 );
			} );
		} );
	} );
}() );
