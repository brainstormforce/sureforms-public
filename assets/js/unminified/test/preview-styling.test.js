/* eslint-env jest */
/**
 * preview-styling.js writes block-editor styling into a <style> element inside
 * the form preview. Every value must stay inside its own declaration of the one
 * container rule, mirroring Helper::sanitize_css_value() and the enum
 * allowlists in Form_Styling on the server render path.
 */

const CONTAINER = 'srfm-form-container-1';
let overrideStyle;

const send = ( styling ) => {
	window.dispatchEvent(
		new MessageEvent( 'message', {
			origin: window.location.origin,
			data: { type: 'srfm-update-styling', styling },
		} )
	);
	return overrideStyle.textContent;
};

beforeAll( () => {
	document.body.innerHTML = `<div class="${ CONTAINER }"></div>`;
	window.srfmPreviewStyling = { containerId: CONTAINER };
	require( '../preview-styling.js' );
	overrideStyle = document.getElementById( 'srfm-preview-override-style' );
} );

describe( 'Preview styling overrides', () => {
	it( 'keeps every value inside the single container rule', () => {
		const breakout = 'red;}html{outline:5px solid lime}.x{a:b';
		const css = send( {
			primaryColor: breakout,
			textColor: breakout,
			textOnPrimaryColor: breakout,
			formPaddingTop: 10,
			formPaddingUnit: 'px;}html{a:b',
			formBorderRadiusTop: '4;}html{a:b',
			bgType: 'color',
			bgColor: breakout,
		} );

		expect( css.match( /[{}]/g ) ).toEqual( [ '{', '}' ] );
		expect( css.startsWith( '.' + CONTAINER + ' {' ) ).toBe( true );
		expect( css ).not.toMatch( /html\s*\{/ );
		// Units outside the server allowlist fall back to px.
		expect( css ).toContain( '--srfm-form-padding-top: 10px;' );
		// One declaration per line: no value adds its own `;`.
		css.split( '\n' )
			.filter( ( line ) => line.startsWith( '\t' ) )
			.forEach( ( line ) => {
				expect( line.match( /;/g ) ).toHaveLength( 1 );
			} );
	} );

	it( 'neutralises url() and other loaders in free-form values', () => {
		const css = send( {
			bgType: 'gradient',
			bgGradient:
				'url(http://127.0.0.1:8000/beacon), linear-gradient(red, blue)',
			primaryColor: 'expression(alert(1))',
		} );

		expect( css ).not.toMatch( /\b(url|expression|import|javascript)\s*\(/i );
	} );

	it( 'drops background image keywords outside the server allowlists', () => {
		const css = send( {
			bgType: 'image',
			bgImageSize: 'cover;}html{a:b',
			bgImageRepeat: 'url(http://127.0.0.1:8000/beacon)',
			bgImageAttachment: 'fixed',
		} );

		expect( css ).not.toContain( '--srfm-bg-size' );
		expect( css ).not.toContain( '--srfm-bg-repeat' );
		expect( css ).toContain( '--srfm-bg-attachment: fixed;' );
	} );

	it( 'keeps the bg image inside one quoted url() after a comment opener in an earlier value', () => {
		const css = send( {
			primaryColor: 'red/*',
			textColor: 'red/;*',
			bgType: 'image',
			bgImage: 'https://x.test/*/;}html{a:b}\n\\"/c.png',
		} );

		expect( css ).not.toContain( '/*' );
		const m = css.match( /--srfm-bg-image: url\("([^"]*)"\);\n/ );
		expect( m ).not.toBeNull();
		expect( m[ 1 ] ).not.toMatch( /[{};*"\\\n\r\f]/ );
	} );

	it( 'leaves no comment marker when one is rebuilt from the stripped characters', () => {
		const css = send( {
			primaryColor: 'red//**',
			textColor: 'red*//*/',
			bgType: 'gradient',
			bgGradient: 'linear-gradient(red, blue)/*/',
		} );

		expect( css ).not.toContain( '/*' );
		expect( css ).not.toContain( '*/' );
	} );

	it( 'passes the localized field spacing values through unchanged', () => {
		// Values from Helper::get_css_vars() (inc/helper.php) and the Pro
		// hsl( from … ) derivations (sureforms-pro inc/helper.php).
		const vars = {
			'--srfm-row-gap-between-blocks': '16px',
			'--srfm-dropdown-padding-right-icon':
				'calc( var( --srfm-dropdown-padding-right ) + 20px )',
			'--srfm-dropdown-multiselect-padding':
				'8px var( --srfm-dropdown-padding-right-icon ) 8px 8px',
			'--srfm-color-input-background-hover':
				'hsl( from var( --srfm-color-scheme-text ) h s l / 0.05 )',
		};
		window.srfmPreviewStyling.fieldSpacingVars = { small: vars };
		const css = send( { fieldSpacing: 'small' } );
		delete window.srfmPreviewStyling.fieldSpacingVars;

		Object.keys( vars ).forEach( ( key ) => {
			expect( css ).toContain( '\t' + key + ': ' + vars[ key ] + ';\n' );
		} );
	} );

	it( 'keeps valid styling unchanged', () => {
		const css = send( {
			primaryColor: '#0284c7',
			textColor: 'rgba(30, 41, 59, 0.9)',
			formPaddingTop: 12,
			formPaddingUnit: 'rem',
			bgType: 'image',
			bgImage: 'https://example.com/a b.png',
			bgImageSize: 'cover',
			bgImageRepeat: 'no-repeat',
		} );

		expect( css ).toContain( '--srfm-color-scheme-primary: #0284c7;' );
		expect( css ).toContain(
			'--srfm-color-input-border-hover: hsl(from #0284c7 h s l / 0.65);'
		);
		expect( css ).toContain(
			'--srfm-color-scheme-text: rgba(30, 41, 59, 0.9);'
		);
		expect( css ).toContain( '--srfm-form-padding-top: 12rem;' );
		expect( css ).toContain(
			'--srfm-bg-image: url("https://example.com/a b.png");'
		);
		expect( css ).toContain( '--srfm-bg-size: cover;' );
		expect( css ).toContain( '--srfm-bg-repeat: no-repeat;' );

		const gradient = send( {
			bgType: 'gradient',
			bgGradient: 'linear-gradient(90deg, #fff 0%, #000 100%)',
		} );
		expect( gradient ).toContain(
			'--srfm-bg-gradient: linear-gradient(90deg, #fff 0%, #000 100%);'
		);
	} );
} );

describe( 'srfm-preview-styling-update event', () => {
	// Pro's listener applies these values with style.setProperty(), so the
	// event detail must carry them already through sanitizeCssValue().
	const sendForEvent = ( styling ) => {
		let detail;
		const listener = ( e ) => {
			detail = e.detail;
		};
		document.addEventListener( 'srfm-preview-styling-update', listener );
		send( styling );
		document.removeEventListener( 'srfm-preview-styling-update', listener );
		return detail;
	};

	it( 'sends string values to listeners already sanitised', () => {
		const detail = sendForEvent( {
			buttonBackgroundGradientNormal:
				'url(https://attacker.example/beacon)',
			errorColor: 'red;background:url(x)',
			buttonPaddingTop: 10,
		} );

		expect( detail.container ).toBeInstanceOf( window.HTMLElement );
		expect( detail.styling.buttonBackgroundGradientNormal ).not.toMatch(
			/url\s*\(/i
		);
		expect( detail.styling.errorColor ).not.toMatch( /;|url\s*\(/i );
		expect( detail.styling.buttonPaddingTop ).toBe( 10 );
	} );

	it( 'leaves legitimate gradients and colours unchanged in the event', () => {
		const gradient = 'linear-gradient(90deg, #fff 0%, rgba(0,0,0,.5) 100%)';
		const detail = sendForEvent( {
			buttonBackgroundGradientNormal: gradient,
			errorColor: '#d32f2f',
		} );

		expect( detail.styling.buttonBackgroundGradientNormal ).toBe(
			gradient
		);
		expect( detail.styling.errorColor ).toBe( '#d32f2f' );
	} );
} );
