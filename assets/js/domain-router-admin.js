/**
 * Landing Domain Router settings page: value hint per mapping type, warning for unpublished pages, confirmation of
 * Disable and "Copy link".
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

	// Warning under the Landing Page select when the chosen page is not published.
	const pageField = document.getElementById( 'kklpm-domain-page' );
	const pageWarning = document.getElementById( 'kklpm-page-status-warning' );

	if ( pageField && pageWarning ) {
		pageField.addEventListener( 'change', function () {
			const option = pageField.options[ pageField.selectedIndex ];
			const notPublic = !! option && '0' === option.dataset.public;
			// A hidden element referenced by aria-describedby is still read: reference it only while visible.
			const describedBy = ( pageField.getAttribute( 'aria-describedby' ) || '' )
				.split( ' ' )
				.filter( function ( id ) {
					return id && id !== pageWarning.id;
				} );

			pageWarning.hidden = ! notPublic;

			if ( notPublic ) {
				describedBy.push( pageWarning.id );
			}

			if ( describedBy.length ) {
				pageField.setAttribute( 'aria-describedby', describedBy.join( ' ' ) );
			} else {
				pageField.removeAttribute( 'aria-describedby' );
			}
		} );
	}

	// Row actions that need a confirmation (Disable): the translated message comes from data-kklpm-confirm.
	document.addEventListener( 'click', function ( event ) {
		const link = event.target.closest ? event.target.closest( 'a[data-kklpm-confirm]' ) : null;

		if ( link && ! window.confirm( link.dataset.kklpmConfirm ) ) {
			event.preventDefault();
		}
	} );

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
