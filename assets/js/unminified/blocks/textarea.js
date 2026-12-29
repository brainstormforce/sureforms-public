/* global srfm_quill_i18n */
// Textareas that already have their listeners and editor.
// A WeakSet rather than a marker attribute: Elementor Pro renders each opened
// popup from an outerHTML copy, which would carry the attribute onto nodes
// that have no listeners.
const srfmBoundTextareas = new WeakSet();

function initializeTextarea( root = document ) {
	const textAreaContainer = Array.from(
		root.getElementsByClassName( 'srfm-textarea-block' )
	);
	if ( textAreaContainer ) {
		for ( const areaInput of textAreaContainer ) {
			const areaField = areaInput.querySelector( 'textarea' );
			if ( areaField && ! srfmBoundTextareas.has( areaField ) ) {
				srfmBoundTextareas.add( areaField );

				areaField.addEventListener( 'input', function () {
					const textAreaValue = areaField.value;
					const maxLength = areaField.getAttribute( 'maxLength' );
					if ( maxLength !== '' ) {
						const counterDiv =
							areaInput.querySelector( '.srfm-text-counter' );
						if ( counterDiv ) {
							const remainingLength =
								maxLength - textAreaValue.length;
							counterDiv.innerText =
								remainingLength + '/' + maxLength;
						}
					}
				} );

				/**
				 * Initializes the Quill editor for a textarea if it is marked as a rich text field.
				 *
				 * This function checks if the given textarea has the `data-is-richtext` attribute set to "true".
				 * If the attribute is set to "true", it will call the `addQuillEditor` function to add a Quill editor
				 * instance to the corresponding textarea.
				 *
				 * @param {HTMLElement} areaField - The textarea element to be enhanced with the Quill editor if applicable.
				 */
				const isRichText = areaField.getAttribute( 'data-is-richtext' );

				// Check if the textarea is marked as a rich text field
				if ( isRichText === 'true' ) {
					// Initialize Quill editor on the textarea
					addQuillEditor( areaField );
					localizeQuillToolbar( areaField );
					// Handle the screen readraccessibility of the Quill editor for screen reader.
					handleQuillEditorA11Y( areaField );

					const quillEditorContainer =
						areaField?.parentElement?.querySelector(
							'.quill-editor-container'
						);
					const quillEditor =
						quillEditorContainer?.querySelector( '.ql-editor' );
					quillEditor?.addEventListener( 'focus', function () {
						// Add focus class to the textarea block wrapper.
						quillEditorContainer.parentElement.classList.add(
							'srfm-quill-editor-focused'
						);
					} );
					quillEditor?.addEventListener( 'click', function () {
						// Add focus class to the textarea block wrapper.
						quillEditorContainer.parentElement.classList.add(
							'srfm-quill-editor-focused'
						);
					} );
					quillEditor?.addEventListener( 'blur', function () {
						// Remove focus class from the textarea block wrapper.
						quillEditorContainer.parentElement.classList.remove(
							'srfm-quill-editor-focused'
						);
					} );
				}
			}
		}
	}
}

// This file's own DOMPurify, so settings or hooks another plugin puts on the
// shared window.DOMPurify do not apply here.
const srfmPurifier = window.DOMPurify?.( window );

/**
 * What may enter the rich text editor. Iframes are left out on purpose, and so
 * is `name`, which can shadow DOM properties. Quill needs `id` and `style` to
 * recognise content pasted from Google Docs and Word.
 */
const srfmRichTextAllowed = {
	ALLOWED_TAGS:
		'p div br h1 h2 h3 h4 h5 h6 span strong b em i u s strike del sub sup a img ol ul li blockquote pre code table thead tbody tr th td section article header footer main nav figure figcaption dl dt dd'.split(
			' '
		),
	ALLOWED_ATTR:
		'href target rel src alt width height class style dir id data-list data-checked'.split(
			' '
		),
	ALLOW_DATA_ATTR: false,
	ALLOW_ARIA_ATTR: false,
};

/**
 * Sanitize HTML for the rich text editor.
 *
 * @param {string} html - HTML from a default value, a smart tag, a saved draft or a paste.
 * @return {string} Safe HTML, or the plain text in paragraphs when DOMPurify is not available.
 * @since 2.14.8
 */
function srfmSanitizeRichText( html ) {
	if ( srfmPurifier?.isSupported ) {
		return (
			srfmGetWordListInfo( html ) +
			srfmPurifier.sanitize( html, srfmRichTextAllowed )
		);
	}

	const template = document.createElement( 'template' );
	template.innerHTML = html;
	template.content
		.querySelectorAll( 'style, script' )
		.forEach( ( node ) => node.remove() );
	template.content
		.querySelectorAll( 'p, div, br, li, h1, h2, h3, h4, h5, h6, blockquote, section, tr' )
		.forEach( ( node ) => node.after( '\n' ) );
	const paragraph = document.createElement( 'p' );
	return template.content.textContent
		.split( '\n' )
		.filter( ( line ) => line.trim() )
		.map( ( line ) => {
			paragraph.textContent = line;
			return paragraph.outerHTML;
		} )
		.join( '' );
}

/**
 * Get the markup Quill needs in front of content pasted from Word to turn its
 * list paragraphs into lists. Sanitizing removes the `html` tag and the style
 * sheet that hold it. Built from fixed text and digits only, so nothing from the
 * input is copied into it.
 *
 * @param {string} html - The HTML before sanitizing.
 * @return {string} The markup, or an empty string for content not from Word.
 * @since 2.14.8
 */
function srfmGetWordListInfo( html ) {
	const wordNamespace = 'urn:schemas-microsoft-com:office:word';
	if ( ! html.includes( wordNamespace ) ) {
		return '';
	}

	const bullets = Array.from(
		html.matchAll(
			/@list l(\d+):level(\d+)\s*\{[^}]*mso-level-number-format:\s*bullet/gi
		),
		( [ , list, level ] ) =>
			`@list l${ list }:level${ level } {mso-level-number-format:bullet}`
	);
	return `<html xmlns:w="${ wordNamespace }"><!-- ${ bullets.join( ' ' ) } -->`;
}

/**
 * Adds a Quill editor to a given textarea field with inline styles for alignment and direction.
 *
 * @param {HTMLElement} areaField - The textarea element that will be enhanced by Quill editor.
 */
function addQuillEditor( areaField ) {
	// Get the ID of the textarea element to use for Quill editor container
	const getQuillId = areaField.getAttribute( 'id' );

	// Import the Style Attributors for inline styling (align and direction)
	const AlignStyle = Quill.import( 'attributors/style/align' ); // Import align style attributor
	const DirectionStyle = Quill.import( 'attributors/style/direction' ); // Import direction style attributor
	const icons = Quill.import( 'ui/icons' ); // Import Quill icons for toolbar
	icons.undo =
		'<svg viewBox="0 0 18 18"><polygon class="ql-fill ql-stroke" points="6 10 4 12 2 10 6 10" /><path class="ql-stroke" d="M8.09,13.91A4.6,4.6,0,0,0,9,14,5,5,0,1,0,4,9" /></svg>';
	icons.redo =
		'<svg viewBox="0 0 18 18"><polygon class="ql-fill ql-stroke" points="12 10 14 12 16 10 12 10" /><path class="ql-stroke" d="M9.91,13.91A4.6,4.6,0,0,1,9,14a5,5,0,1,1,5-5"/></svg>';

	// Register the imported Attributors for inline styles
	Quill.register( AlignStyle, true ); // Register align style
	Quill.register( DirectionStyle, true ); // Register direction style

	const quillId = `quill-${ getQuillId }`;
	const colorsArray = [
		'#000000',
		'#e60000',
		'#ff9900',
		'#ffff00',
		'#008a00',
		'#0066cc',
		'#9933ff',
		'#ffffff',
		'#facccc',
		'#ffebcc',
		'#ffffcc',
		'#cce8cc',
		'#cce0f5',
		'#ebd6ff',
		'#bbbbbb',
		'#f06666',
		'#ffc266',
		'#ffff66',
		'#66b966',
		'#66a3e0',
		'#c285ff',
		'#888888',
		'#a10000',
		'#b26b00',
		'#b2b200',
		'#006100',
		'#0047b2',
		'#6b24b2',
		'#444444',
		'#5c0000',
		'#663d00',
		'#666600',
		'#003700',
		'#002966',
		'#3d1466',
	];

	// A copy of an initialised field, such as the one an Elementor Pro popup
	// renders, keeps Quill's toolbar and editor markup but not the instance behind
	// them. Clear it so Quill builds one working editor in its place.
	const quillTarget = document.getElementById( quillId );
	quillTarget?.parentElement
		?.querySelectorAll( '.ql-toolbar' )
		.forEach( ( toolbar ) => toolbar.remove() );
	quillTarget?.removeAttribute( 'class' );
	quillTarget?.replaceChildren();

	// Initialize Quill editor with a toolbar configuration
	const quillEditor = new Quill( `#${ quillId }`, {
		theme: 'snow', // Use the 'snow' theme for a sleek look
		modules: {
			toolbar: {
				container: [
					[ { header: [ 1, 2, 3, 4, 5, 6, false ] } ], // Header levels
					[ 'bold', 'italic', 'underline', 'strike' ], // Text formatting
					[ { list: 'ordered' }, { list: 'bullet' } ], // Ordered and bullet lists
					[ 'blockquote' ], // Blockquote
					[ { align: [] } ], // Alignment (registered as inline style)
					[
						{ color: colorsArray }, // Text color options.
						{ background: colorsArray }, // Background color options.
					], // Color and background
					[ 'link' ], // Add links and images
					[ 'clean' ], // Remove formatting
					[ 'undo', 'redo' ], // Undo and redo actions
				],
				handlers: {
					undo() {
						this.quill.history.undo(); // Undo action
					},
					redo() {
						this.quill.history.redo(); // Redo action
					},
				},
			},
			keyboard: {
				bindings: {
					tab: true, // Allow tab key for exiting the editor.
				},
			},
			history: {
				delay: 1000, // Delay for history actions
				maxStack: 100, // Maximum number of history actions to keep
				userOnly: true, // Only user-initiated changes are recorded
			},
		},
	} );

	// Quill leaves sanitizing to the caller. All HTML that enters an editor goes
	// through convertHTML(): dangerouslyPasteHTML(), which other scripts also call
	// through window.srfm, and the visitor's own paste. Guard it on this editor only.
	const { clipboard } = quillEditor;
	const convertHTML = clipboard.convertHTML;
	clipboard.convertHTML = ( html ) =>
		convertHTML.call( clipboard, srfmSanitizeRichText( html ) );

	// Add Quill editor instance to the global window.srfm object for future reference.
	window?.addGlobalSrfmObject( getQuillId, quillEditor );

	// Set default content from the textarea to the Quill editor
	const quillDefaultContent = areaField.value;
	quillEditor.clipboard.dangerouslyPasteHTML( quillDefaultContent ); // Populate Quill with initial content

	quillEditor.blur(); // Ensure the editor is not focused initially.

	// Listen for changes in the Quill editor and update the corresponding textarea
	quillEditor.on( 'text-change', function () {
		const updatedContent = quillEditor.root.innerHTML;
		const lengthOfContent = quillEditor.getLength();

		areaField.value = lengthOfContent > 1 ? updatedContent : ''; // Update the textarea with the Quill content

		// Due to we are adding the Quill editor to the textarea, we need to trigger the input event
		// to ensure the textarea's value is updated in the DOM.
		areaField.dispatchEvent( new Event( 'input' ) );
	} );
}

/**
 * Function to handle a11y for the rich text editor.
 *
 * It is responsible to add the aria-labelledby attribute to the Quill editor container.
 * This will ensure the label is read by the screen reader.
 *
 * @param {HTMLElement} areaField - The textarea element.
 */
function handleQuillEditorA11Y( areaField ) {
	const block = areaField.closest( '.srfm-textarea-block' );
	// If block is not found, return early.
	if ( ! block ) {
		return;
	}
	const quillEditorContainer = block.querySelector(
		'.quill-editor-container'
	);
	const qlContainer = block.querySelector( '.ql-container' );
	const label = block.querySelector( 'label' );
	const labelID = label?.getAttribute( 'id' );
	qlContainer?.setAttribute( 'aria-labelledby', labelID );
	quillEditorContainer?.setAttribute( 'aria-labelledby', labelID );
}

/**
 * Localizes the Quill editor toolbar labels using WordPress translations.
 *
 * @param {HTMLElement} areaField - The textarea element enhanced by Quill editor.
 * @since 2.8.0
 */
function localizeQuillToolbar( areaField ) {
	if ( typeof srfm_quill_i18n === 'undefined' ) {
		return;
	}

	const block = areaField.closest( '.srfm-textarea-block' );
	if ( ! block ) {
		return;
	}

	// Translate the header picker dropdown labels using Quill's data-label mechanism.
	const headerPicker = block.querySelector( '.ql-header.ql-picker' );
	if ( headerPicker ) {
		const labelMap = {
			1: srfm_quill_i18n.heading_1,
			2: srfm_quill_i18n.heading_2,
			3: srfm_quill_i18n.heading_3,
			4: srfm_quill_i18n.heading_4,
			5: srfm_quill_i18n.heading_5,
			6: srfm_quill_i18n.heading_6,
		};

		const pickerItems = headerPicker.querySelectorAll( '.ql-picker-item' );
		pickerItems.forEach( function( item ) {
			const value = item.getAttribute( 'data-value' );
			if ( value && labelMap[ value ] ) {
				item.setAttribute( 'data-label', labelMap[ value ] );
			} else {
				item.setAttribute( 'data-label', srfm_quill_i18n.normal );
			}
		} );

		// Set on the visible picker label (shows currently selected format).
		const pickerLabel = headerPicker.querySelector( '.ql-picker-label' );
		if ( pickerLabel ) {
			pickerLabel.setAttribute( 'data-label', srfm_quill_i18n.normal );
		}
	}

	// Translate the link tooltip strings via CSS override.
	// These are rendered by Quill CSS `content` properties on .ql-tooltip pseudo-elements.
	// We inject a scoped <style> block with translated strings to override them.
	if ( ! document.getElementById( 'srfm-quill-i18n-css' ) ) {
		// Escape strings for safe use inside CSS content: "..." values.
		const escapeCSSString = ( str ) =>
			str.replace( /\\/g, '\\\\' ).replace( /"/g, '\\"' ).replace( /\n/g, '\\n' );

		const style = document.createElement( 'style' );
		style.id = 'srfm-quill-i18n-css';
		style.textContent =
			'.ql-snow .ql-tooltip::before { content: "' + escapeCSSString( srfm_quill_i18n.visit_url ) + '" !important; }' +
			'.ql-snow .ql-tooltip a.ql-action::after { content: "' + escapeCSSString( srfm_quill_i18n.edit ) + '" !important; }' +
			'.ql-snow .ql-tooltip a.ql-remove::before { content: "' + escapeCSSString( srfm_quill_i18n.remove ) + '" !important; }' +
			'.ql-snow .ql-tooltip.ql-editing a.ql-action::after { content: "' + escapeCSSString( srfm_quill_i18n.save ) + '" !important; }' +
			'.ql-snow .ql-tooltip[data-mode=link]::before { content: "' + escapeCSSString( srfm_quill_i18n.enter_link ) + '" !important; }';
		document.head.appendChild( style );
	}
}

document.addEventListener( 'DOMContentLoaded', () => initializeTextarea() );

// Bind forms rendered after page load, such as the copy of the form an Elementor
// Pro popup builds each time it opens.
document.addEventListener( 'srfm_form_before_submission', ( e ) => {
	if ( e.detail?.form ) {
		initializeTextarea( e.detail.form );
	}
} );
