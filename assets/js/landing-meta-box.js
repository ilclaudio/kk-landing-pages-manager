/**
 * Landing Page meta box: turns the HTML, CSS and JavaScript fields into code editors, fills them from a starter
 * template, shows them only while landing mode is enabled, disables "Load WordPress CSS/JS"
 * while the theme header/footer is used and, while landing mode is enabled, hides the page content that the
 * landing template does not show (the blocks of the block editor, the content editor of the classic editor),
 * with a notice in the box, right under the checkbox, and a button to show it again. The title stays visible. A page opened with landing mode enabled
 * skips the starter patterns of WordPress. Leaving the editor with unsaved changes of the box asks for confirmation.
 * Translated texts come from data attributes printed by the PHP meta box; template code from
 * window.kklpmLandingTemplates.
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

	const RAW_FIELDS = [ 'html', 'css', 'js' ];
	// Fired on the document whenever the code of a raw field changes, typed or inserted from a template.
	const CODE_CHANGE_EVENT = 'kklpm-landing-code-change';

	const codeEditors = initCodeEditors();

	initTemplatePicker();
	watchPlainFields();
	initUnsavedChangesWarning();

	function getCode( field ) {
		const textarea = document.getElementById( 'kklpm-landing-' + field );
		return textarea ? textarea.value : '';
	}

	function rawFieldsAreEmpty() {
		return RAW_FIELDS.every( function ( field ) {
			return '' === getCode( field ).trim();
		} );
	}

	function notifyCodeChange() {
		document.dispatchEvent( new window.CustomEvent( CODE_CHANGE_EVENT ) );
	}

	/**
	 * Warns before leaving the editor with unsaved changes of the box. WordPress warns only about the post itself:
	 * the meta boxes are a separate form, saved after the post. The values of the box are compared with those of
	 * the last save, so a change set back does not count. The browser shows its own "Leave site?" dialog, whose text
	 * cannot be changed.
	 *
	 * Block editor: the values sent with a save of the meta boxes become the saved ones once that save succeeds. The
	 * editor reports the end of a failed save as it does a successful one (isSavingMetaBoxes() turns false either
	 * way), so the answer is read from the request itself, through a middleware of the API fetch package. A save
	 * refused by the server with a successful answer (nonce, capability) cannot be told apart.
	 * Classic editor: saving reloads the page, so submitting the form stops the warning, except for a preview, which
	 * opens in another tab.
	 */
	function initUnsavedChangesWarning() {
		const options = [ toggle, themeHeaderFooterToggle, wpAssetsToggle ];
		let saved = boxValues();
		let leaving = false;

		function boxValues() {
			return JSON.stringify(
				options.map( function ( option ) {
					return option.checked;
				} ).concat( RAW_FIELDS.map( getCode ) )
			);
		}

		window.addEventListener( 'beforeunload', function ( event ) {
			if ( leaving || boxValues() === saved ) {
				return;
			}

			event.preventDefault();
			// Older browsers show the dialog only when a return value is set.
			event.returnValue = '';
		} );

		const inBlockEditor = document.body.classList.contains( 'block-editor-page' ) && window.wp && window.wp.data;

		if ( inBlockEditor && window.wp.apiFetch ) {
			window.wp.apiFetch.use( function ( options, next ) {
				const result = next( options );
				const metaBoxUrl = window._wpMetaBoxUrl;

				// The editor reads the form of the meta boxes just before this request: those are the values sent.
				if ( metaBoxUrl && 'string' === typeof options.url && 0 === options.url.indexOf( metaBoxUrl ) ) {
					const sent = boxValues();

					result.then(
						function () {
							saved = sent;
						},
						function () {}
					);
				}

				return result;
			} );

			return;
		}

		if ( toggle.form ) {
			toggle.form.addEventListener( 'submit', function ( event ) {
				if ( ! event.submitter || 'post-preview' !== event.submitter.id ) {
					leaving = true;
				}
			} );
		}
	}

	// Plain fields, without a code editor, report typing too.
	function watchPlainFields() {
		RAW_FIELDS.forEach( function ( field ) {
			const textarea = document.getElementById( 'kklpm-landing-' + field );

			if ( textarea && ! codeEditors[ field ] ) {
				textarea.addEventListener( 'input', notifyCodeChange );
			}
		} );
	}

	function syncLandingFieldsVisibility() {
		fields.hidden = ! toggle.checked;
	}

	/**
	 * Turns the HTML, CSS and JavaScript fields into code editors (CodeMirror of WordPress) with the settings
	 * printed by PHP in window.kklpmCodeEditors; absent for users who cannot edit the fields or who disabled syntax
	 * highlighting, who keep the plain fields. The textareas stay in the page, hidden and kept up to date, because
	 * the meta box is saved from them.
	 *
	 * An editor set up while hidden (landing mode disabled, or the meta box pane of the block editor collapsed) has
	 * no size and draws no lines: each one is measured again whenever it is shown or resized. The editors can be
	 * resized by their bottom edge, and a help line, read with each of them, explains how to leave one from the
	 * keyboard (Esc, then Tab).
	 *
	 * @return {Object<string, Object>} The CodeMirror instances by field (html, css, js); empty for none.
	 */
	function initCodeEditors() {
		const settings = window.kklpmCodeEditors;
		const editors = {};

		if ( ! settings || ! window.wp || ! window.wp.codeEditor ) {
			return editors;
		}

		// Measures an editor again when it is shown or resized by its bottom edge.
		const resizes = 'ResizeObserver' in window
			? new window.ResizeObserver( function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( entry.contentRect.height > 0 && entry.target.CodeMirror ) {
						entry.target.CodeMirror.refresh();
					}
				} );
			} )
			: null;
		const heights = { html: '400px', css: '250px', js: '250px' };
		const help = document.getElementById( 'kklpm-code-editor-help' );

		[ 'html', 'css', 'js' ].forEach( function ( field ) {
			const textarea = document.getElementById( 'kklpm-landing-' + field );

			if ( ! textarea || textarea.disabled || ! settings[ field ] ) {
				return;
			}

			const codemirror = window.wp.codeEditor.initialize( textarea, settings[ field ] ).codemirror;
			// initialize() deep-merges the global defaults, which are the settings of the last editor enqueued in PHP:
			// their arrays merge by position, so a lint gutter of the JavaScript field would reach the HTML one.
			codemirror.setOption( 'gutters', settings[ field ].codemirror.gutters || [] );
			const label = document.querySelector( 'label[for="' + textarea.id + '"]' );

			if ( label ) {
				// The label names the editor for screen readers and, clicked, focuses it instead of the hidden field.
				// The input of the editor is an editable div: a name needs a role there.
				const input = codemirror.getInputField();
				if ( 'TEXTAREA' !== input.nodeName ) {
					input.setAttribute( 'role', 'textbox' );
					input.setAttribute( 'aria-multiline', 'true' );
				}
				codemirror.setOption( 'screenReaderLabel', label.textContent.trim() );
				label.addEventListener( 'click', function ( event ) {
					event.preventDefault();
					codemirror.focus();
				} );
			}

			codemirror.on( 'change', function () {
				codemirror.save();
				notifyCodeChange();
			} );

			// Resizable by its bottom edge, as the plain field was.
			const wrapper = codemirror.getWrapperElement();
			codemirror.setSize( null, heights[ field ] );
			wrapper.style.resize = 'vertical';
			wrapper.style.minHeight = '120px';

			if ( resizes ) {
				resizes.observe( wrapper );
			}

			// The help line of the field, then the help on leaving the editor (Tab inserts a tab), read with each editor.
			const describedBy = [ textarea.getAttribute( 'aria-describedby' ), help ? help.id : '' ].filter( Boolean ).join( ' ' );
			if ( describedBy ) {
				codemirror.getInputField().setAttribute( 'aria-describedby', describedBy );
			}

			editors[ field ] = codemirror;
		} );

		if ( help && Object.keys( editors ).length ) {
			help.hidden = false;
		}

		return editors;
	}

	/**
	 * Starter templates: the select shows the description of the chosen template and enables Insert only once a
	 * template is chosen; Insert puts its code in the three fields (through their code editors when present),
	 * after a confirmation if any field has code.
	 *
	 * While the fields are empty the choice is shown; once a field has code, it waits behind a "Replace with a
	 * template…" button, which opens it. The two follow the fields while they change: emptied, the choice comes
	 * back; after an insertion, the button. A choice opened by the button stays open until a template goes in.
	 */
	function initTemplatePicker() {
		const picker = document.getElementById( 'kklpm-landing-templates' );
		const choice = document.getElementById( 'kklpm-landing-template-choice' );
		const replaceRow = document.getElementById( 'kklpm-landing-template-replace' );
		const replace = document.getElementById( 'kklpm-landing-template-replace-toggle' );
		const select = document.getElementById( 'kklpm-landing-template' );
		const insert = document.getElementById( 'kklpm-landing-template-insert' );
		const description = document.getElementById( 'kklpm-landing-template-description' );
		const templates = window.kklpmLandingTemplates;

		if ( ! picker || ! choice || ! replaceRow || ! replace || ! select || ! insert || ! description || ! templates ) {
			return;
		}

		let opened = false;

		function syncPicker() {
			const showChoice = opened || rawFieldsAreEmpty();

			choice.hidden = ! showChoice;
			replaceRow.hidden = showChoice;
			replace.setAttribute( 'aria-expanded', showChoice ? 'true' : 'false' );
		}

		function setCode( field, code ) {
			if ( codeEditors[ field ] ) {
				// The change handler of the editor copies the code into the textarea.
				codeEditors[ field ].setValue( code );
				return;
			}

			const textarea = document.getElementById( 'kklpm-landing-' + field );
			if ( textarea ) {
				textarea.value = code;
				notifyCodeChange();
			}
		}

		function syncChoice() {
			const option = select.options[ select.selectedIndex ];
			description.textContent = option ? option.dataset.description || '' : '';
			insert.disabled = ! templates[ select.value ];
		}

		picker.hidden = false;
		select.addEventListener( 'change', syncChoice );
		// A browser may restore an earlier choice, or earlier code in the fields, when the page is reloaded.
		syncChoice();
		syncPicker();
		document.addEventListener( CODE_CHANGE_EVENT, syncPicker );

		replace.addEventListener( 'click', function () {
			opened = true;
			syncPicker();
			select.focus();
		} );

		insert.addEventListener( 'click', function () {
			const template = templates[ select.value ];

			if ( ! template ) {
				return;
			}

			if ( ! rawFieldsAreEmpty() && ! window.confirm( insert.dataset.confirm ) ) {
				return;
			}

			RAW_FIELDS.forEach( function ( field ) {
				setCode( field, template[ field ] || '' );
			} );

			// The template is in: the choice goes back behind its button (or stays, for a template without code).
			opened = false;
			syncPicker();

			// Show where the code went: the HTML field, ready to edit.
			if ( codeEditors.html ) {
				codeEditors.html.focus();
			} else {
				const html = document.getElementById( 'kklpm-landing-html' );
				if ( html ) {
					html.focus();
				}
			}
		} );
	}

	// The theme header/footer loads the CSS and JavaScript of WordPress anyway: the option is disabled, and its
	// description says why.
	function syncWpAssetsAvailability() {
		const wpAssetsDescription = document.getElementById( 'kklpm-landing-wp-assets-description' );

		wpAssetsToggle.disabled = themeHeaderFooterToggle.checked;

		if ( wpAssetsDescription ) {
			wpAssetsDescription.textContent = wpAssetsToggle.disabled
				? wpAssetsDescription.dataset.disabledText
				: wpAssetsDescription.dataset.enabledText;
		}
	}

	toggle.addEventListener( 'change', syncLandingFieldsVisibility );
	themeHeaderFooterToggle.addEventListener( 'change', syncWpAssetsAvailability );
	syncLandingFieldsVisibility();
	syncWpAssetsAvailability();

	const notice = document.getElementById( 'kklpm-landing-content-notice' );
	const contentToggle = document.getElementById( 'kklpm-landing-content-toggle' );
	const contentActions = document.getElementById( 'kklpm-landing-content-actions' );

	if ( ! notice || ! contentToggle || ! contentActions ) {
		return;
	}

	// Absent for users who do not get the templates.
	const templateHint = document.getElementById( 'kklpm-landing-template-hint' );

	// Shown on request while landing mode is enabled; hidden again each time landing mode is enabled.
	let contentShown = false;

	/**
	 * Shows the notice while landing mode is enabled, and announces it to screen readers when it appears.
	 *
	 * @param {boolean} speak Whether to announce it: on enabling, not on load.
	 */
	function syncNoticeVisibility( speak ) {
		notice.hidden = ! toggle.checked;

		if ( speak && toggle.checked && window.wp && window.wp.a11y ) {
			window.wp.a11y.speak( notice.firstElementChild.textContent.trim() );
		}
	}

	// The template hint stays while the raw fields are empty: the templates are offered just below.
	function syncTemplateHint() {
		if ( templateHint ) {
			templateHint.hidden = ! rawFieldsAreEmpty();
		}
	}

	document.addEventListener( CODE_CHANGE_EVENT, syncTemplateHint );
	syncTemplateHint();
	syncNoticeVisibility( false );

	const isBlockEditor = document.body.classList.contains( 'block-editor-page' ) && window.wp && window.wp.data;

	if ( isBlockEditor ) {
		initBlockEditor();
	} else {
		initClassicEditor();
	}

	/**
	 * Block editor: the notice in the box, a title hint, a button and a style that hides the post content inside
	 * the canvas.
	 *
	 * In the post-only view the post content is the root block list, in the template view it is the Post Content
	 * block: both carry the wp-block-post-content class, the title does not. If a future editor changes that
	 * markup, the style matches nothing and only the notice remains.
	 */
	function initBlockEditor() {
		const STYLE_ID = 'kklpm-hide-block-content';
		const texts = notice.dataset;
		const titleHint = document.getElementById( 'kklpm-landing-title-hint' );

		if ( toggle.checked ) {
			skipStarterPatterns();
		}

		/**
		 * Closes the "Choose a pattern" dialog that WordPress opens on pages without blocks, new or existing: a
		 * landing page is built in the Landing Page box, and a pattern chosen there would only add blocks hidden by
		 * the notice. Only for pages opened with landing mode enabled; pages without it keep the dialog. The dialog
		 * is closed with its own Close button, which keeps the preference of the user; if its markup changes, the
		 * dialog simply stays.
		 */
		function skipStarterPatterns() {
			const observer = new window.MutationObserver( closeDialog );

			function closeDialog() {
				const close = document.querySelector( '.editor-start-page-options__modal .components-modal__header button' );

				if ( close ) {
					observer.disconnect();
					close.click();
				}
			}

			observer.observe( document.body, { childList: true, subtree: true } );
			closeDialog();
			// The dialog opens while the editor starts: stop watching afterwards.
			window.setTimeout( function () {
				observer.disconnect();
			}, 30000 );
		}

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
				syncNotice();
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

		// Updates the title hint and the button; without blocks the button would show nothing.
		function syncNotice() {
			if ( titleHint ) {
				titleHint.hidden = ! needsTitle;
			}

			contentActions.hidden = ! hasBlocks;
			contentToggle.textContent = contentShown ? texts.blockHideLabel : texts.blockShowLabel;
		}

		contentToggle.addEventListener( 'click', function () {
			contentShown = ! contentShown;
			syncNotice();
			syncCanvas();
		} );
		toggle.addEventListener( 'change', function () {
			contentShown = false;
			syncNoticeVisibility( true );
			syncNotice();
			syncCanvas();
		} );
		window.wp.data.subscribe( syncEditor );
		syncNotice();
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

			if ( ! content ) {
				return;
			}

			content.style.display = hide ? 'none' : '';
			contentToggle.textContent = contentShown ? notice.dataset.hideLabel : showLabel;
			contentToggle.setAttribute( 'aria-expanded', hide ? 'false' : 'true' );
		}

		if ( content ) {
			contentActions.hidden = false;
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
			syncNoticeVisibility( true );
			sync();
		} );
		sync();
	}
}() );
