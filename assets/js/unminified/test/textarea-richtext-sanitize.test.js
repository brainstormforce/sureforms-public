/* eslint-env jest */
/**
 * HTML is sanitized before Quill works on it, whichever way it enters a rich text
 * field: the default value, a script that reads the editor from window.srfm (Save
 * & Resume in Pro does), or the visitor's own paste. Runs the bundled Quill, so an
 * upgrade that moves the guarded method fails here.
 */

const WORD = '<html xmlns:w="urn:schemas-microsoft-com:office:word">';
const HOSTILE = [
	[
		'Word list markup with a clobbering input',
		`${ WORD }<form style=mso-list:l0><input name=parentNode><img src=x onerror=alert(1)>`,
	],
	[
		'an event handler in a Word list',
		`${ WORD }<p style="mso-list:l0 level1"><img src=x onerror=alert(1)></p>`,
	],
	[
		'a template in a Word list',
		`${ WORD }<head><template style="mso-list:l0 level1"><img src=x onerror=alert(1)></template></head>`,
	],
	[ 'an event handler', '<img src=x onerror=alert(1)>' ],
	[ 'an iframe', '<iframe src="https://example.org"></iframe>' ],
	[ 'a javascript link', '<a href="javascript:alert(1)">x</a>' ],
];

// Everything any element is given as innerHTML while an editor converts content.
const written = [];
const innerHTML = Object.getOwnPropertyDescriptor(
	window.Element.prototype,
	'innerHTML'
);

beforeAll( () => {
	Object.defineProperty( window.Element.prototype, 'innerHTML', {
		...innerHTML,
		set( html ) {
			// A template's content is inert, so handlers in it cannot run.
			if ( ! ( this instanceof window.HTMLTemplateElement ) ) {
				written.push( html );
			}
			innerHTML.set.call( this, html );
		},
	} );
} );

afterAll( () => {
	Object.defineProperty( window.Element.prototype, 'innerHTML', innerHTML );
} );

const setUp = ( value = '', purifier = true ) => {
	jest.resetModules();
	window.Quill = require( '../../minified/deps/quill.min.js' );
	window.Quill.debug( false );
	window.DOMPurify = purifier
		? require( '../../minified/deps/purify.min.js' )
		: undefined;
	const editors = {};
	window.addGlobalSrfmObject = ( id, editor ) => ( editors[ id ] = editor );

	document.body.innerHTML =
		'<div class="srfm-textarea-block"><textarea id="rich" data-is-richtext="true"></textarea><div class="quill-editor-container"><div id="quill-rich"></div></div></div>';
	document.getElementById( 'rich' ).value = value;
	written.length = 0;

	// Run this copy's handler only: the ones from earlier tests stay on document.
	const listen = jest.spyOn( document, 'addEventListener' );
	jest.isolateModules( () => require( '../blocks/textarea.js' ) );
	const [ , initialize ] = listen.mock.calls.find(
		( [ type ] ) => type === 'DOMContentLoaded'
	);
	listen.mockRestore();
	initialize();
	return editors.rich;
};

const expectSafe = ( editor ) => {
	expect( written.join( '\n' ) ).not.toMatch( /onerror|<iframe|javascript:/ );
	expect( editor.root.innerHTML ).not.toMatch(
		/onerror|<iframe|javascript:/
	);
};

describe.each( [ true, false ] )( 'with DOMPurify loaded: %s', ( loaded ) => {
	it.each( HOSTILE )( 'a default value with %s is safe', ( _label, html ) => {
		expectSafe( setUp( html, loaded ) );
	} );

	it.each( HOSTILE )( 'a script pasting %s is safe', ( _label, html ) => {
		const editor = setUp( 'text', loaded );
		editor.clipboard.dangerouslyPasteHTML( html );
		editor.clipboard.dangerouslyPasteHTML( 0, html, 'api' );
		expectSafe( editor );
	} );

	it.each( HOSTILE )( 'a visitor pasting %s is safe', ( _label, html ) => {
		const editor = setUp( '', loaded );
		editor.clipboard.convert( { html, text: '' } );
		expectSafe( editor );
	} );
} );

describe( 'content the editor supports', () => {
	it( 'keeps its formatting', () => {
		const html =
			'<h2>Hi</h2><p><strong>B</strong> <em>i</em> <u>u</u> <s>s</s> <a href="https://example.org" rel="noopener noreferrer" target="_blank">l</a> <span style="color: rgb(230, 0, 0);">c</span></p><p style="text-align: center;">m</p><p class="ql-indent-1">n</p><blockquote>q</blockquote><p>Tom &amp; Jerry 5 &lt; 6</p><p><img src="/a.png" alt="a" height="5" width="4"></p>';
		expect( setUp( html ).root.innerHTML ).toBe( html );
	} );

	it( 'keeps bullet and numbered lists pasted from Word', () => {
		const { ops } = setUp().clipboard.convert( {
			html: `${ WORD }<head><style><!-- @list l0:level1 {mso-level-number-format:bullet;} --></style></head><body><p style="mso-list:l0 level1 lfo1">a</p><p style="mso-list:l1 level1 lfo2">b</p></body></html>`,
			text: '',
		} );
		expect(
			ops.filter( ( op ) => op.attributes ).map( ( op ) => op.attributes )
		).toEqual( [ { list: 'bullet' }, { list: 'ordered' } ] );
	} );

	it( 'does not make text pasted from Google Docs bold', () => {
		const { ops } = setUp().clipboard.convert( {
			html: '<b style="font-weight:normal" id="docs-internal-guid-1"><p>plain</p></b>',
			text: '',
		} );
		expect( ops ).toEqual( [ { insert: 'plain' } ] );
	} );

	it( 'keeps the text and its paragraphs without DOMPurify', () => {
		expect(
			setUp( '<p><b>a</b> &lt;i&gt;</p><p>b</p>', false ).root.innerHTML
		).toBe( '<p>a &lt;i&gt;</p><p>b</p>' );
	} );

	it( 'ignores settings another plugin puts on window.DOMPurify', () => {
		window.DOMPurify = undefined;
		const editor = setUp();
		window.DOMPurify.setConfig( { ADD_TAGS: [ 'iframe' ] } );
		editor.clipboard.dangerouslyPasteHTML(
			'<iframe src="https://example.org"></iframe>'
		);
		expectSafe( editor );
	} );
} );
