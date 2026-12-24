/* eslint-env jest */
/**
 * HTML handed to a rich text field's editor is sanitized first, whoever hands it
 * over: the field's own default value, or a script that reads the editor from
 * window.srfm (Save & Resume in Pro does).
 */

const pasted = [];
global.Quill = class {
	constructor() {
		this.root = document.createElement( 'div' );
		this.clipboard = {
			dangerouslyPasteHTML: ( ...args ) => pasted.push( args ),
		};
	}
	static import() {
		return {};
	}
	static register() {}
	blur() {}
	on() {}
};

const editors = {};
window.addGlobalSrfmObject = ( id, editor ) => {
	editors[ id ] = editor;
};

const DOMPurify = require( '../../minified/deps/purify.min.js' );
require( '../blocks/textarea.js' );

const WORD_LIST_PAYLOAD =
	'<html xmlns:w=urn:schemas-microsoft-com:office:word><form style=mso-list:l0><input name=parentNode><img src=x onerror=alert(1)>';

let count = 0;
const render = ( value ) => {
	const id = `rich-${ ++count }`;
	document.body.innerHTML = `<div class="srfm-textarea-block"><textarea id="${ id }" data-is-richtext="true"></textarea><div class="quill-editor-container"><div id="quill-${ id }"></div></div></div>`;
	document.getElementById( id ).value = value;
	pasted.length = 0;
	document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
	return id;
};

const parse = ( html ) =>
	new window.DOMParser().parseFromString( html, 'text/html' ).body;

const expectInert = ( html ) => {
	const body = parse( html );
	expect(
		body.querySelector( 'form, input, iframe, script, svg, math, style' )
	).toBeNull();
	body.querySelectorAll( '*' ).forEach( ( node ) => {
		Array.from( node.attributes ).forEach( ( { name, value } ) => {
			expect( name ).not.toMatch( /^on|^name$|^id$/i );
			expect( value ).not.toMatch( /^\s*javascript:/i );
		} );
	} );
};

beforeEach( () => {
	window.DOMPurify = DOMPurify;
} );

describe( 'rich text editor content', () => {
	it.each( [
		[ 'Word list markup with a clobbering input', WORD_LIST_PAYLOAD ],
		[ 'an event handler', '<img src=x onerror=alert(1)>' ],
		[ 'an iframe', '<iframe src="https://example.org"></iframe>' ],
		[ 'a javascript link', '<a href="javascript:alert(1)">x</a>' ],
		[ 'svg', '<svg><script>alert(1)</script></svg>' ],
	] )( 'sanitizes a default value holding %s', ( _label, value ) => {
		render( value );
		expect( pasted ).toHaveLength( 1 );
		expectInert( pasted[ 0 ][ 0 ] );
	} );

	it( 'sanitizes HTML another script pastes, with or without an index', () => {
		const id = render( '' );
		pasted.length = 0;
		editors[ id ].clipboard.dangerouslyPasteHTML( WORD_LIST_PAYLOAD );
		editors[ id ].clipboard.dangerouslyPasteHTML(
			3,
			WORD_LIST_PAYLOAD,
			'api'
		);
		expectInert( pasted[ 0 ][ 0 ] );
		expect( pasted[ 1 ][ 0 ] ).toBe( 3 );
		expectInert( pasted[ 1 ][ 1 ] );
		expect( pasted[ 1 ][ 2 ] ).toBe( 'api' );
	} );

	it( 'falls back to escaped text when the sanitizer is not loaded', () => {
		delete window.DOMPurify;
		render( '<b>Tom</b> &lt;img src=x onerror=alert(1)&gt;' );
		expect( parse( pasted[ 0 ][ 0 ] ).children ).toHaveLength( 0 );
		expect( parse( pasted[ 0 ][ 0 ] ).textContent ).toBe(
			'Tom <img src=x onerror=alert(1)>'
		);
	} );

	it( 'keeps the formatting the editor supports', () => {
		const html =
			'<h2>Hi</h2><p><strong>B</strong> <em>i</em> <u>u</u> <s>s</s> <a href="https://example.org">l</a> <span style="color: rgb(230, 0, 0); background-color: rgb(255, 255, 0);">c</span></p><p style="text-align: center;">m</p><p class="ql-indent-1">n</p><ol><li data-list="bullet">two</li></ol><blockquote>q</blockquote><p>Tom &amp; Jerry 5 &lt; 6</p><p><img src="/a.png" alt="a"></p>';
		render( html );
		expect( pasted[ 0 ][ 0 ] ).toBe( html );
	} );
} );
