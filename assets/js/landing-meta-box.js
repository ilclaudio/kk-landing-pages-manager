/**
 * Landing Page meta box: shows the code fields only while landing mode is enabled, disables "Load WordPress CSS/JS"
 * while the theme header/footer is used and, while landing mode is enabled, hides the page content that the
 * landing template does not show (the blocks of the block editor, the content editor of the classic editor),
 * with a notice and a button to show it again. The title stays visible.
 * Translated texts come from data attributes printed by the PHP meta box.
 *
 * @package KKLPM
 */

( function () {
	const toggle = document.getElementById( 'kklpm-landing-enabled' );
	const fields = document.getElementById( 'kklpm-landing-fields' );
	const themeHeaderFooterToggle = document.getElementById( 'kklpm-landing-theme-header-footer' );
	const wpAssetsToggle = document.getElementById( 'kklpm-landing-wp-assets' );

	if ( ! toggle || ! fields || ! themeHeaderFooterToggle || ! wpAssetsToggle ) {
		return;
	}

	function syncLandingFieldsVisibility() {
		fields.hidden = ! toggle.checked;
	}

	function syncWpAssetsAvailability() {
		wpAssetsToggle.disabled = themeHeaderFooterToggle.checked;
	}

	toggle.addEventListener( 'change', syncLandingFieldsVisibility );
	themeHeaderFooterToggle.addEventListener( 'change', syncWpAssetsAvailability );
	syncLandingFieldsVisibility();
	syncWpAssetsAvailability();

	const notice = document.getElementById( 'kklpm-landing-content-notice' );
	const contentToggle = document.getElementById( 'kklpm-landing-content-toggle' );

	if ( ! notice || ! contentToggle ) {
		return;
	}

	// Shown on request while landing mode is enabled; hidden again each time landing mode is enabled.
	let contentShown = false;

	const isBlockEditor = document.body.classList.contains( 'block-editor-page' ) && window.wp && window.wp.data;

	if ( isBlockEditor ) {
		initBlockEditor();
	} else {
		initClassicEditor();
	}

	/**
	 * Block editor: a notice above the canvas and a style that hides the post content inside the canvas.
	 *
	 * In the post-only view the post content is the root block list, in the template view it is the Post Content
	 * block: both carry the wp-block-post-content class, the title does not. If a future editor changes that
	 * markup, the style matches nothing and only the notice remains.
	 */
	function initBlockEditor() {
		const NOTICE_ID = 'kklpm-landing-content-hidden';
		const STYLE_ID = 'kklpm-hide-block-content';
		const notices = window.wp.data.dispatch( 'core/notices' );
		const texts = notice.dataset;

		// The notice above the canvas replaces the one in the meta box, which stays at the bottom of the screen.
		notice.hidden = true;

		function canvasDocuments() {
			const documents = [ document ];
			const frame = document.querySelector( 'iframe[name="editor-canvas"]' );

			if ( frame && frame.contentDocument ) {
				documents.push( frame.contentDocument );
			}

			return documents;
		}

		// Whether the page has blocks to show: a new page has none, or only the empty paragraph of the editor.
		function pageHasBlocks() {
			const editor = window.wp.data.select( 'core/editor' );
			const blocks = editor && editor.getEditorBlocks ? editor.getEditorBlocks() : [];
			const isEmptyDefault = window.wp.blocks && window.wp.blocks.isUnmodifiedDefaultBlock;

			return blocks.some( function ( block ) {
				return ! isEmptyDefault || ! isEmptyDefault( block );
			} );
		}

		// The editor saves a page only with a title or blocks: without both, the notice explains the disabled button.
		function pageNeedsTitle( withBlocks ) {
			const editor = window.wp.data.select( 'core/editor' );
			const title = editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute( 'title' ) : '';

			return ! withBlocks && ! ( title || '' ).trim();
		}

		let hasBlocks = pageHasBlocks();
		let needsTitle = pageNeedsTitle( hasBlocks );

		// Called on every change of the editor stores: a canvas created again gets the style back, and the notice
		// is updated when the page gains or loses its blocks (button) or its title (hint).
		function syncEditor() {
			const nowHasBlocks = pageHasBlocks();
			const nowNeedsTitle = pageNeedsTitle( nowHasBlocks );

			if ( nowHasBlocks !== hasBlocks || nowNeedsTitle !== needsTitle ) {
				hasBlocks = nowHasBlocks;
				needsTitle = nowNeedsTitle;
				syncNotice( false );
			}

			syncCanvas();
		}

		function syncCanvas() {
			const hide = toggle.checked && ! contentShown;

			canvasDocuments().forEach( function ( canvasDocument ) {
				const style = canvasDocument.getElementById( STYLE_ID );

				if ( hide && ! style && canvasDocument.head ) {
					const newStyle = canvasDocument.createElement( 'style' );
					newStyle.id = STYLE_ID;
					newStyle.textContent = '.wp-block-post-content { display: none !important; }';
					canvasDocument.head.appendChild( newStyle );
				} else if ( ! hide && style ) {
					style.remove();
				}
			} );
		}

		/**
		 * Creates, updates or removes the notice. A notice with the same id replaces the previous one.
		 *
		 * @param {boolean} speak Whether screen readers announce it: only when it appears, not on updates.
		 */
		function syncNotice( speak ) {
			if ( ! toggle.checked ) {
				notices.removeNotice( NOTICE_ID );
				return;
			}

			// Without blocks the button would show nothing: only the message remains.
			const actions = hasBlocks
				? [
					{
						label: contentShown ? texts.blockHideLabel : texts.blockShowLabel,
						onClick: function () {
							contentShown = ! contentShown;
							syncNotice( false );
							syncCanvas();
						},
					},
				]
				: [];

			notices.createInfoNotice( needsTitle ? texts.blockMessage + ' ' + texts.blockTitleHint : texts.blockMessage, {
				id: NOTICE_ID,
				isDismissible: false,
				speak,
				actions,
			} );
		}

		toggle.addEventListener( 'change', function () {
			contentShown = false;
			syncNotice( true );
			syncCanvas();
		} );
		window.wp.data.subscribe( syncEditor );
		syncNotice( true );
		syncCanvas();
	}

	/**
	 * Classic editor: the notice in the meta box and a button that shows or hides the content editor.
	 */
	function initClassicEditor() {
		const content = document.getElementById( 'postdivrich' );
		const showLabel = contentToggle.textContent;

		function sync() {
			const hide = toggle.checked && ! contentShown;

			notice.hidden = ! toggle.checked;

			if ( ! content ) {
				return;
			}

			content.style.display = hide ? 'none' : '';
			contentToggle.textContent = contentShown ? notice.dataset.hideLabel : showLabel;
			contentToggle.setAttribute( 'aria-expanded', hide ? 'false' : 'true' );
		}

		if ( content ) {
			contentToggle.hidden = false;
			contentToggle.setAttribute( 'aria-controls', 'postdivrich' );
			contentToggle.addEventListener( 'click', function () {
				contentShown = ! contentShown;
				sync();

				// The visual editor measures itself when the window is resized: let it do so after being shown.
				window.dispatchEvent( new Event( 'resize' ) );
			} );
		}

		toggle.addEventListener( 'change', function () {
			contentShown = false;
			sync();
		} );
		sync();
	}
}() );
