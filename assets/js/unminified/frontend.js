/**
 * Adds a key-value pair to the global `window.srfm` object.
 *
 * This function ensures that an object called `srfm` exists in the global `window` scope, and allows
 * developers to store variables, instances, or functions in that object. These stored values can then
 * be accessed globally across different files and components in the project.
 *
 * @param {string} key   - The key under which the value will be stored in the global `window.srfm` object.
 * @param {*}      value - The value to store under the specified key. Can be any type (e.g., string, object, function).
 *
 *                       * @example
 *                       addGlobalSrfmObject('some_key', 'some_value');
 */
function addGlobalSrfmObject( key, value ) {
	// Retrieve the existing `srfm` object from the global `window` object, or create an empty object if it doesn't exist.
	const obj = window?.srfm || {};

	// Assign the provided key-value pair to the `srfm` object.
	obj[ key ] = value;

	// Update the global `window.srfm` object with the modified `srfm` object.
	window.srfm = obj;
}

// Assign the function to the global `window` object so it can be accessed anywhere in the project.
window.addGlobalSrfmObject = addGlobalSrfmObject;

// Functions used for managing the error state and the equivalent of the sprintf() to replace the values in a translatable string.
/**
 * Toggles the "srfm-error" class on the specified container element based on validation results.
 * Additionally, manages the `id` attribute on the error message element to enable screen reader accessibility.
 *
 * @param {HTMLElement} container - The parent container of the input field to validate.
 * @param {boolean}     hasError  - Determines whether to add or remove the error state.
 *
 *                                Description:
 *                                - When `hasError` is true, the function adds the "srfm-error" class to the container, enabling styling for invalid fields.
 *                                - The error message element gets its `id` (from `data-srfm-id`) and is added to the
 *                                `aria-describedby` of the field controls marked with `data-srfm-error-target`, so screen
 *                                readers announce it. When `hasError` is false, both are removed so that every
 *                                `aria-describedby` reference always points to an element that exists.
 */
function toggleErrorState( container, hasError ) {
	// Check if the current class state already matches the intended state to avoid redundant operations
	if ( container.classList.contains( 'srfm-error' ) === hasError ) {
		return;
	}

	// Toggle the "srfm-error" class based on `hasError` state
	container.classList.toggle( 'srfm-error', hasError );

	const errorMessage = container.querySelector( '.srfm-error-message' );
	if ( errorMessage ) {
		linkErrorMessage( errorMessage, container, hasError );
	}

	syncInvalidState( container );
}

/**
 * Sets `aria-invalid="true"` on the field controls inside `scope` that sit in an
 * error container, and removes it from the rest.
 *
 * The state is read from the DOM rather than from `hasError`, because containers
 * nest: clearing the email wrap must leave a confirm box that is still in error
 * marked invalid. A radio or checkbox group is marked on its `<fieldset>`, not on
 * the option that carries `data-srfm-error-target`.
 *
 * @since 2.14.5
 *
 * @param {HTMLElement} scope - The element containing the field controls.
 */
function syncInvalidState( scope ) {
	scope
		.querySelectorAll( '[data-srfm-error-target]' )
		.forEach( ( control ) => {
			let target = control;
			if ( control.type === 'radio' || control.type === 'checkbox' ) {
				const group = control.closest( 'fieldset' );
				if ( group && scope.contains( group ) ) {
					target = group;
				}
			}
			if ( target.closest( '.srfm-error' ) ) {
				target.setAttribute( 'aria-invalid', 'true' );
			} else {
				target.removeAttribute( 'aria-invalid' );
			}
		} );
}

/**
 * Links or unlinks an error message to the field controls inside `scope`.
 *
 * The message only gets its `id` while it is shown, and the controls marked with
 * `data-srfm-error-target` only reference that `id` while an element has it. The
 * email confirm box shares the main box's `data-srfm-id`, so clearing one keeps
 * the reference while the other is still shown.
 *
 * @param {HTMLElement} errorMessage - The `.srfm-error-message` element.
 * @param {HTMLElement} scope        - The element containing the field controls.
 * @param {boolean}     hasError     - Whether the error is shown.
 */
function linkErrorMessage( errorMessage, scope, hasError ) {
	const errorId = errorMessage.getAttribute( 'data-srfm-id' );
	if ( hasError && errorId ) {
		errorMessage.id = errorId;
	} else {
		errorMessage.removeAttribute( 'id' );
	}
	if ( ! errorId ) {
		return;
	}
	const linked =
		hasError || !! errorMessage.ownerDocument.getElementById( errorId );

	scope
		.querySelectorAll( '[data-srfm-error-target]' )
		.forEach( ( control ) => {
			const ids = ( control.getAttribute( 'aria-describedby' ) || '' )
				.split( /\s+/ )
				.filter( ( id ) => id && id !== errorId );
			if ( linked ) {
				ids.unshift( errorId );
			}
			if ( ids.length ) {
				control.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				control.removeAttribute( 'aria-describedby' );
			}
		} );
}
/**
 * Replaces "%s" or "%1$s", "%2$s", etc., placeholders in a string with provided arguments, in sequence.
 *
 * This function provides basic `sprintf`-style formatting, where each "%s" or "%n$s" placeholder in
 * the `str` parameter is replaced with corresponding values from `args`.
 *
 * @param {string}    str  - The string containing "%s" or "%n$s" placeholders to be replaced.
 * @param {...string} args - Values to replace each "%s" or "%n$s" placeholder in the string.
 *                         Each placeholder is replaced by the respective item in `args`.
 * @return {string} The formatted string with all placeholders replaced by corresponding `args` values.
 *
 * @example
 * srfmSprintfString('You have selected %s', 'Option 2');
 * // Returns: 'You have selected Option 2'
 */
function srfmSprintfString( str, ...args ) {
	// If more than one argument is passed, handle numbered and regular placeholders
	if ( args.length > 1 ) {
		// `_match` is unused but required positionally to access `index`.
		return str.replace( /%(\d*)\$s|%s/g, ( _match, index ) => {
			if ( index ) {
				// Handle numbered placeholders like %1$s, %2$s
				const argIndex = parseInt( index, 10 ) - 1;
				if ( argIndex >= args.length ) {
					return ''; // Or any fallback value you prefer
				}
				return String( args[ argIndex ] );
			}
			// Handle regular %s placeholders
			if ( args.length === 0 ) {
				return ''; // Fallback if no arguments are provided
			}
			return String( args[ 0 ] );
		} );
	}

	// If only one argument is passed, replace %s with that argument
	return str.replace( /%s/g, () => {
		if ( args.length === 0 ) {
			return ''; // Fallback if no arguments are provided
		}
		return String( args[ 0 ] ); // Use the first argument for all %s placeholders
	} );
}

// Add the functions in the srfm global object so they can be accessed from anywhere within the project.
addGlobalSrfmObject( 'toggleErrorState', toggleErrorState );
addGlobalSrfmObject( 'linkErrorMessage', linkErrorMessage );
addGlobalSrfmObject( 'syncInvalidState', syncInvalidState );
addGlobalSrfmObject( 'srfmSprintfString', srfmSprintfString );

// Character counter for textarea/input fields with min or max length configured.
const SRFM_CHAR_COUNTER_FIELD_SELECTOR =
	'textarea.srfm-input-textarea, input.srfm-input-input';

// Refresh a single counter's text and over/under-limit error state from its field's current value.
function updateCharCounter( counter ) {
	const block = counter.closest( '.srfm-block' );
	if ( ! block ) {
		return;
	}
	const field = block.querySelector( SRFM_CHAR_COUNTER_FIELD_SELECTOR );
	if ( ! field ) {
		return;
	}

	const limit = counter.getAttribute( 'data-counter-limit' );
	const min = counter.getAttribute( 'data-counter-min' );
	const len = field.value.length;

	counter.textContent = len + '/' + limit;

	const tooShort = min && len < parseInt( min, 10 );
	const tooLong = limit && len > parseInt( limit, 10 );
	counter.classList.toggle(
		'srfm-char-counter--error',
		Boolean( tooShort || tooLong )
	);
}

// Initial paint for every counter already in the DOM (handles pre-filled default values).
function initCharCounters() {
	document
		.querySelectorAll( '.srfm-char-counter' )
		.forEach( updateCharCounter );
}

// Delegated input handler so counters keep working for fields added or revealed
// after initial paint — multi-step navigation, conditional logic, and AJAX-loaded forms.
document.addEventListener( 'input', ( e ) => {
	const field = e.target;
	if (
		! field ||
		typeof field.matches !== 'function' ||
		! field.matches( SRFM_CHAR_COUNTER_FIELD_SELECTOR )
	) {
		return;
	}
	const block = field.closest( '.srfm-block' );
	if ( ! block ) {
		return;
	}
	const counter = block.querySelector( '.srfm-char-counter' );
	if ( counter ) {
		updateCharCounter( counter );
	}
} );

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initCharCounters );
} else {
	initCharCounters();
}

// Sender's Email.

const emailElements = document.getElementsByClassName(
	'srfm-input-email-container'
);

if ( emailElements.length > 0 ) {
	const emailAddress = document.getElementsByClassName( 'srfm-input-email' );
	emailAddress[ 0 ].addEventListener( 'input', ( e ) => {
		document.querySelector( '#srfm-sender-email' ).value = e.target.value;
	} );
}

//submit-button CSS

const submitButton = document.getElementsByClassName( 'srfm-button' );
if ( submitButton ) {
	// eslint-disable-next-line
	const rootStyles = getComputedStyle( document.documentElement );
	const primaryColorValue = rootStyles.getPropertyValue(
		'--srfm-primary-color'
	);
	const secondaryColorValue = rootStyles.getPropertyValue(
		'--srfm-secondary-color'
	);

	if ( primaryColorValue !== '' ) {
		for ( let i = 0; i < submitButton.length; i++ ) {
			submitButton[ i ].style.backgroundColor = primaryColorValue;
		}
	}
	if ( secondaryColorValue !== '' ) {
		for ( let i = 0; i < submitButton.length; i++ ) {
			submitButton[ i ].style.color = secondaryColorValue;
		}
	}
}
// eslint-disable-next-line
function onSuccess( response ) {
	if ( 0 !== response.length ) {
		document.querySelector( '#captcha-error' ).style.display = 'none';
	}
}

function showErrorMessage( args ) {
	const { form, message = '', position = 'footer' } = args;

	const errorEvent = new CustomEvent( 'srfm_show_common_form_error', {
		detail: {
			form,
			message,
			position,
		},
	} );

	document.dispatchEvent( errorEvent );
}

function showErrorMessageOnRecaptchaError( args ) {
	const { containerSelector, message = '' } = args;

	const getCaptchaContainer = document.querySelectorAll( containerSelector );
	if ( ! getCaptchaContainer ) {
		return;
	}

	getCaptchaContainer.forEach( ( element ) => {
		const getTheForm = element.closest( '.srfm-form' );
		if ( getTheForm ) {
			showErrorMessage( { form: getTheForm, message } );

			// Add class
			element.classList.add( 'captcha-error-added' );
		}
	} );
}

/**
 * Cloudflare Turnstile — on-interaction execution.
 *
 * Only active when the Turnstile settings have "Run the challenge on first
 * interaction" enabled; PHP then marks the widget container with
 * data-srfm-execution="execute" and loads api.js with render=explicit, so
 * Cloudflare renders nothing on its own.
 *
 * The challenge runs on the visitor's first interaction with the form, or on
 * submit if they never interacted (keyboard-only autofill, programmatic
 * submit). Submission waits for the token rather than failing, and an expired
 * token is reset so the next submit asks for a fresh one.
 *
 * Nothing here runs for the default, implicit configuration.
 */
const SRFM_TURNSTILE_TOKEN_WAIT = 15000;

window.srfmTurnstile = window.srfmTurnstile || {
	// Container element -> { id, token, waiting, resolvers[] }.
	states: new WeakMap(),

	isDeferred( container ) {
		return !! container && 'execute' === container.dataset?.srfmExecution;
	},

	/**
	 * Resolve with the widget's token, running the challenge if it has not run.
	 *
	 * @param {Element} container The .cf-turnstile element.
	 * @return {Promise<string>} The token, or '' when it could not be obtained.
	 */
	getToken( container ) {
		const state = this.states.get( container );
		if ( ! state ) {
			return Promise.resolve( '' );
		}
		if ( state.token ) {
			return Promise.resolve( state.token );
		}

		return new Promise( ( resolve ) => {
			state.resolvers.push( resolve );
			this.run( container );

			// A challenge that never calls back must not hold the submission
			// open: resolving empty lets the existing captcha error show.
			setTimeout( () => {
				const index = state.resolvers.indexOf( resolve );
				if ( -1 !== index ) {
					state.resolvers.splice( index, 1 );
					resolve( state.token || '' );
				}
			}, SRFM_TURNSTILE_TOKEN_WAIT );
		} );
	},

	/**
	 * Ask Cloudflare to run the challenge, once per outstanding token.
	 *
	 * @param {Element} container The .cf-turnstile element.
	 * @return {void}
	 */
	run( container ) {
		const state = this.states.get( container );
		if ( ! state || state.waiting || state.token || ! window.turnstile ) {
			return;
		}
		state.waiting = true;
		try {
			window.turnstile.execute( state.id );
		} catch ( e ) {
			state.waiting = false;
		}
	},

	settle( container, token ) {
		const state = this.states.get( container );
		if ( ! state ) {
			return;
		}
		state.token = token;
		state.waiting = false;
		const resolvers = state.resolvers.splice( 0 );
		resolvers.forEach( ( resolve ) => resolve( token ) );
	},
};

/**
 * Render every deferred widget and arm its first-interaction trigger.
 *
 * @return {void}
 */
function srfmRenderDeferredTurnstile() {
	if ( ! window.turnstile?.render ) {
		return;
	}

	document
		.querySelectorAll(
			'.cf-turnstile[data-srfm-execution="execute"]:not([data-srfm-rendered])'
		)
		.forEach( ( container ) => {
			container.setAttribute( 'data-srfm-rendered', 'true' );

			const state = { id: null, token: '', waiting: false, resolvers: [] };
			window.srfmTurnstile.states.set( container, state );

			state.id = window.turnstile.render( container, {
				sitekey: container.dataset.sitekey,
				theme: container.dataset.theme || 'auto',
				// The challenge waits for turnstile.execute(), and the widget
				// only becomes visible if the visitor has to do something.
				execution: 'execute',
				appearance: 'interaction-only',
				callback: ( token ) => {
					window.srfmTurnstile.settle( container, token );
					onSuccess( token );
				},
				'error-callback': () => {
					window.srfmTurnstile.settle( container, '' );
					onTurnstileError();
				},
				'expired-callback': () => {
					window.srfmTurnstile.settle( container, '' );
					window.turnstile.reset( state.id );
				},
				'timeout-callback': () => {
					window.srfmTurnstile.settle( container, '' );
					window.turnstile.reset( state.id );
				},
			} );

			const form = container.closest( '.srfm-form' );
			if ( ! form ) {
				return;
			}

			const trigger = () => window.srfmTurnstile.run( container );
			[ 'focusin', 'keydown', 'touchstart', 'change' ].forEach( ( type ) =>
				form.addEventListener( type, trigger, {
					once: true,
					passive: true,
				} )
			);
		} );
}

/**
 * api.js is deferred and may land before or after this script, and with
 * render=explicit it never calls back on its own. Polling for the global keeps
 * the two independent of load order; it stops as soon as the widgets render.
 *
 * @return {void}
 */
function srfmWatchForTurnstile() {
	if ( ! document.querySelector( '.cf-turnstile[data-srfm-execution="execute"]' ) ) {
		return;
	}

	srfmRenderDeferredTurnstile();

	if ( window.turnstile?.render ) {
		return;
	}

	const started = Date.now();
	const poll = setInterval( () => {
		if ( window.turnstile?.render ) {
			clearInterval( poll );
			srfmRenderDeferredTurnstile();
		} else if ( Date.now() - started > SRFM_TURNSTILE_TOKEN_WAIT ) {
			clearInterval( poll );
		}
	}, 100 );
}

if ( 'loading' === document.readyState ) {
	document.addEventListener( 'DOMContentLoaded', srfmWatchForTurnstile );
} else {
	srfmWatchForTurnstile();
}

// A form can arrive after the page has loaded -- an Elementor popup, a page
// builder preview, anything dispatching srfm_form_initialize. form-submit.js
// re-runs its handlers for those and announces each one here, which is the only
// signal this renderer needs: without it a late form would have no widget, and
// so no way to produce a token.
document.addEventListener( 'srfm_form_after_initialization', srfmWatchForTurnstile );

// eslint-disable-next-line
function onTurnstileError() {
	showErrorMessageOnRecaptchaError( {
		containerSelector: '.cf-turnstile:not(.captcha-error-added)',
		message: srfm_submit?.messages?.srfm_turnstile_error_message,
	} );
}

// eslint-disable-next-line
function onGCaptchaV2CheckBoxError() {
	showErrorMessageOnRecaptchaError( {
		containerSelector:
			'.g-recaptcha[recaptcha-type="v2-checkbox"]:not(.captcha-error-added)',
		message: srfm_submit?.messages?.srfm_google_captcha_error_message,
	} );
}

// eslint-disable-next-line
function onGCaptchaV3Error() {
	showErrorMessageOnRecaptchaError( {
		containerSelector:
			'.g-recaptcha[recaptcha-type="v3-reCAPTCHA"]:not(.captcha-error-added)',
		message: srfm_submit?.messages?.srfm_google_captcha_error_message,
	} );
}

// eslint-disable-next-line
function onHCaptchaError() {
	showErrorMessageOnRecaptchaError( {
		containerSelector: '.h-captcha:not(.captcha-error-added)',
		message: srfm_submit?.messages?.srfm_captcha_h_error_message,
	} );
}

/**
 * An Immediately Invoked Function Expression (IIFE) is a function that is defined
 * and executed immediately after its creation. It is used to create a new scope,
 * avoiding polluting the global namespace and encapsulating variables.
 *
 * Example:
 * (function() {
 *     var localVariable = 'This is local';
 *     console.log(localVariable); // Outputs: This is local
 * })();
 */
( function () {
	/**
	 * Returns translation ready localized string as per the the key.
	 *
	 * @param {string} key Translation key
	 * @since 1.1.0
	 */
	function getTranslatableString( key ) {
		return window?.srfm_submit?.messages?.[ key ] || '';
	}

	// Add 'getTranslatableString' to global scope under srfm object.
	addGlobalSrfmObject( 'getTranslatableString', getTranslatableString );

	/**
	 * Retrieves the computed background color of a given HTML element.
	 *
	 * This function uses the `window.getComputedStyle` method to obtain the computed style of the specified
	 * element and returns the background color. If the background color is not explicitly set, it defaults
	 * to `'transparent'`.
	 *
	 * @param {HTMLElement} element - The HTML element whose computed background color is to be retrieved.
	 * @return {string} The computed background color of the element in CSS color format (e.g., `rgb(255, 255, 255)`, `rgba(0, 0, 0, 0)`, or `transparent`).
	 */
	function getComputedBackgroundColor( element ) {
		const style = element ? window.getComputedStyle( element ) : null;
		return style?.backgroundColor || 'transparent';
	}

	/**
	 * Calculates the luminance of a color given its RGB components.
	 *
	 * The luminance is calculated using the formula specified by the W3C for relative luminance, which
	 * accounts for the perceptual importance of different color channels. The RGB values are first normalized
	 * to the range [0, 1], then converted using gamma correction, and finally combined using the weighted
	 * formula to produce the luminance.
	 *
	 * @param {number} r - The red component of the color, in the range [0, 255].
	 * @param {number} g - The green component of the color, in the range [0, 255].
	 * @param {number} b - The blue component of the color, in the range [0, 255].
	 * @return {number} The luminance of the color, which is a value in the range [0, 1]. A value of 0 represents
	 *   black, and a value of 1 represents white.
	 */
	function rgbToLuminance( r, g, b ) {
		// Convert RGB to the range of [0, 1]
		const [ R, G, B ] = [ r, g, b ].map( ( value ) => {
			value /= 255;
			return value <= 0.03928
				? value / 12.92
				: Math.pow( ( value + 0.055 ) / 1.055, 2.4 );
		} );
		// Calculate luminance
		const red = 0.2126 * R;
		const green = 0.7152 * G;
		const blue = 0.0722 * B;
		return red + green + blue;
	}

	/**
	 * Calculates the luminance of a color given in various formats.
	 *
	 * This function parses a color provided as a string in different formats (e.g., RGB, HEX) and computes its
	 * luminance using the `rgbToLuminance` function. The color can be specified in RGB format (e.g., `rgb(255, 0, 0)`)
	 * or HEX format (e.g., `#ff0000`). If the color format is not recognized, the function defaults to a neutral gray
	 * luminance value of 0.5.
	 *
	 * @param {string} color - The color to be parsed and converted to luminance. It can be in the format:
	 *                       - `rgb(r, g, b)` where `r`, `g`, and `b` are integer values between 0 and 255.
	 *                       - `#rrggbb` or `#rgb` where `rr`, `gg`, `bb` are hexadecimal values or `r`, `g`, `b` are single hexadecimal digits.
	 * @return {number} The luminance of the color, which is a value in the range [0, 1]. A value of 0 represents
	 *   black, and a value of 1 represents white. For unrecognized color formats, a default luminance of 0.5 is returned.
	 */
	function getColorLuminance( color ) {
		// Parse color in different formats
		let r, g, b;
		if ( color.startsWith( 'rgb' ) ) {
			[ r, g, b ] = color.match( /\d+/g ).map( Number );
		} else if ( color.startsWith( '#' ) ) {
			// Convert hex to RGB
			const hex = color.slice( 1 );
			if ( hex.length === 6 ) {
				[ r, g, b ] = [ 0, 2, 4 ].map( ( start ) =>
					parseInt( hex.substr( start, 2 ), 16 )
				);
			} else if ( hex.length === 3 ) {
				[ r, g, b ] = hex
					.split( '' )
					.map( ( char ) => parseInt( char + char, 16 ) );
			}
		} else {
			// Handle other color formats or fall back to default
			return 0.5; // Neutral gray for unknown formats
		}

		return rgbToLuminance( r, g, b );
	}

	/**
	 * Determines whether a color is considered dark based on its luminance.
	 *
	 * This function uses a simple threshold to classify the color as dark or not. A luminance value below 0.5
	 * is considered dark, while a value of 0.5 or above is considered light. This threshold is based on the
	 * standard practice for evaluating color brightness.
	 *
	 * @param {number} luminance - The luminance of the color, which is a value in the range [0, 1]. A value of 0 represents black, and a value of 1 represents white.
	 * @return {boolean} `true` if the luminance value is less than 0.5 (indicating a dark color); otherwise, `false`.
	 */
	function isColorDark( luminance ) {
		return luminance < 0.5; // Threshold for darkness
	}

	/**
	 * Retrieves the primary background color of an HTML element, traversing up the DOM tree if necessary,
	 * and determines whether the color is dark or light.
	 *
	 * This function examines the computed background color of the specified element and, if the color is
	 * transparent or matches the background color of its parent element, it continues to traverse up the
	 * DOM tree until a non-transparent background color is found or it reaches the root element.
	 *
	 * The function then calculates the luminance of the determined background color to assess if it is dark
	 * or light, using appropriate utility functions.
	 *
	 * @param {HTMLElement} element - The HTML element whose primary background color is to be determined.
	 * @return {Object} An object containing:
	 *   - {string} color - The computed background color of the element. If the color is transparent, the
	 *     color of the nearest ancestor with a non-transparent background will be returned.
	 *   - {boolean} isDark - A boolean indicating whether the background color is dark (`true`) or light
	 *     (`false`), based on its luminance.
	 */
	function getPrimaryBackgroundColor( element ) {
		// Get the primary background color
		let color = getComputedBackgroundColor( element );
		let parentColor = getComputedBackgroundColor( element.parentElement );

		let mayBeIsTransparent =
			'rgba(0, 0, 0, 0)' === color && color === parentColor;

		while (
			( color === 'transparent' || mayBeIsTransparent ) &&
			element !== document.documentElement
		) {
			/**
			 * If we are here, then it can mean that the current element is probably transparent.
			 * So lets climb-up the DOM tree, until we find the valid background color.
			 */
			element = element.parentElement;
			color = getComputedBackgroundColor( element );

			parentColor = getComputedBackgroundColor( element.parentElement );
			mayBeIsTransparent =
				'rgba(0, 0, 0, 0)' === color && color === parentColor;

			color = mayBeIsTransparent ? 'transparent' : parentColor;
		}

		// Get luminance of the color
		const luminance = getColorLuminance( color );

		// Check if the color is dark or light
		const isDark = isColorDark( luminance );

		return {
			color,
			isDark,
		};
	}

	/**
	 * Normalizes CSS variables for a form element based on the background color of its container.
	 *
	 * This function first checks if the given element contains a form. If no form is found, it exits early.
	 * It then determines if the background color of the container element is dark. If the background is dark,
	 * it adds a specific class (`'srfm-has-dark-bg'`) to the container element for potential use by other styles or scripts.
	 *
	 * The function can further be used to adjust the form's label color and other related elements (such as dropdowns and calendars)
	 * based on whether the existing text color is dark or light. If the text color is not dark, it updates CSS variables
	 * to ensure proper visibility on a dark background, in a `<style>` tag of its own placed after the form's styles.
	 *
	 * It can run again after the form's colors change (the template preview restyles a form in place): each run
	 * undoes what an earlier run set and the background no longer calls for. A `srfm-has-dark-bg` class the site
	 * added itself is never taken off.
	 *
	 * @param {HTMLElement} element - The container element which includes the form and other related elements. This element should contain a form and be styled appropriately to have a background color that is checked for darkness.
	 * @return {void} This function does not return a value. It modifies the DOM by adding classes and updating styles as needed based on the background color of the container element.
	 */
	function normalizeCSSVariablesForDarkBackground( element ) {
		const form = element.querySelector( 'form' );

		if ( ! form ) {
			// Probably invalid form.
			return;
		}

		const { isDark } = getPrimaryBackgroundColor( element );

		if ( isDark ) {
			// Add a class in the form container if background color is dark, so that it can be used by other developers as well.
			if ( ! element.classList.contains( 'srfm-has-dark-bg' ) ) {
				element.classList.add( 'srfm-has-dark-bg' );
				element.setAttribute( 'data-srfm-dark-bg', 'auto' );
			}
		} else if ( 'auto' === element.getAttribute( 'data-srfm-dark-bg' ) ) {
			element.classList.remove( 'srfm-has-dark-bg' );
			element.removeAttribute( 'data-srfm-dark-bg' );
		}

		/**
		 * Skip the CSS variable adjustment for de-skinned forms. When default styling
		 * is disabled ( the `srfm-styling-none` marker class ), the default stylesheet
		 * that consumes `--srfm-expandable-menu-background` is not enqueued, the
		 * derived variables ( e.g. `--srfm-color-input-text` ) are not printed — so
		 * the luminance check below degenerates and this branch would run for every
		 * form — and the container may have no inline <style> tag at all, which
		 * previously caused an unguarded `querySelector( 'style' ).innerHTML` crash
		 * that also broke initialization of every later form on the page.
		 * The `srfm-has-dark-bg` class above is still applied — it works without the
		 * default stylesheet and is documented as a hook for custom styling.
		 */
		if ( element.classList.contains( 'srfm-styling-none' ) ) {
			return;
		}

		let overrides = element.querySelector(
			'style[data-srfm-dark-bg-overrides]'
		);

		/**
		 * Lets calculate the form's text color.
		 */
		const textColor = window
			.getComputedStyle( element )
			.getPropertyValue( '--srfm-color-input-text' );

		const textLuminance = getColorLuminance( textColor );

		if ( isColorDark( textLuminance ) ) {
			overrides?.remove();
			return;
		}

		const cssVariablesAndColors = {
			'--srfm-expandable-menu-background': '#2e2e2e',
		};

		const cssElements = [];

		Object.keys( cssVariablesAndColors ).forEach( ( cssVariable ) => {
			cssElements.push(
				`${ cssVariable }: ${ cssVariablesAndColors[ cssVariable ] };`
			);
		} );

		if ( ! overrides ) {
			// Right after the form's own styles, so it wins over them as before.
			// The container's inline <style> block is conditional ( it is omitted when
			// default styling is disabled and no custom CSS exists ).
			overrides = document.createElement( 'style' );
			overrides.setAttribute( 'data-srfm-dark-bg-overrides', '' );
			const styleTag = element.querySelector( 'style' );

			if ( styleTag ) {
				styleTag.after( overrides );
			} else {
				element.appendChild( overrides );
			}
		}

		overrides.textContent = `.srfm-form-container-${ form.getAttribute(
			'form-id'
		) } { ${ cssElements.join( ' ' ) } }`;
	}

	/**
	 * Ensures that the element with the class 'srfm-branding' is always fully visible.
	 *
	 * Checks the computed styles of the element with the class 'srfm-branding' on load
	 * and again whenever the page's markup, inline styles or classes change, so that its
	 * opacity is 1, its visibility is 'visible' and its display is not 'none'. While the
	 * form itself is hidden, the branding is hidden with it.
	 *
	 * Inline styles are only written when they differ from the target value, so the
	 * observer's own writes settle instead of re-triggering it.
	 *
	 * Note: This function relies on the presence of the element with the class 'srfm-branding'
	 * in the DOM. If the element is not found, the function exits early without making any changes.
	 */
	function handleInstantFormBranding() {
		const srfmBranding = document.querySelector( '.srfm-branding' );

		if ( ! srfmBranding ) {
			return;
		}

		// Null when the page shows a restriction message instead of the form.
		const srfmForm = document.querySelector( 'form.srfm-form' );

		const setBrandingStyle = ( property, value ) => {
			if ( srfmBranding.style[ property ] !== value ) {
				srfmBranding.style[ property ] = value;
			}
		};

		const enforceBranding = () => {
			if (
				srfmForm &&
				'none' === window.getComputedStyle( srfmForm ).display
			) {
				// Hide the SureForms branding if Form is hidden.
				setBrandingStyle( 'display', 'none' );
				return;
			}

			const { opacity, visibility, display } =
				window.getComputedStyle( srfmBranding );

			if ( opacity < 1 ) {
				setBrandingStyle( 'opacity', '1' );
			}

			if ( 'visible' !== visibility ) {
				setBrandingStyle( 'visibility', 'visible' );
			}

			if ( 'none' === display ) {
				setBrandingStyle( 'display', 'block' );
			}
		};

		enforceBranding();

		new MutationObserver( enforceBranding ).observe(
			document.documentElement,
			{
				attributes: true,
				attributeFilter: [ 'style', 'class' ],
				childList: true,
				subtree: true,
			}
		);
	}

	/**
	 * Adjusts the height of the `.srfm-form-wrapper` element to match the height of the
	 * `.srfm-form-container` element, but only if the current page contains the
	 * `#srfm-single-page-container` element.
	 *
	 * This function is used to ensure that the form wrapper's height dynamically
	 * matches the height of the form container, which can be important for maintaining
	 * layout consistency on pages where the form content may change in size.
	 *
	 * It performs the following steps:
	 * 1. Checks if the `#srfm-single-page-container` element exists in the DOM.
	 *    - If not, the function exits early as it indicates the function is not
	 *      running on the relevant page.
	 * 2. Selects the `.srfm-form-container` element.
	 *    - If this element is found, it sets the height of the `.srfm-form-wrapper`
	 *      element to the height of the `.srfm-form-container` element.
	 *
	 * The height is set using inline CSS, applying the `clientHeight` of the form
	 * container, ensuring the wrapper matches the container's height.
	 */
	function handleInstantFormWrapperHeight() {
		if ( ! document.getElementById( 'srfm-single-page-container' ) ) {
			// Bail if we are not in the Instant Form page.
			return;
		}

		const formContainer = document.querySelector( '.srfm-form-container' );

		if ( formContainer ) {
			if (
				'absolute' === window.getComputedStyle( formContainer ).position
			) {
				document.querySelector(
					'.srfm-form-wrapper'
				).style.height = `${ formContainer.clientHeight }px`;
			}
		}
	}
	window.addEventListener( 'resize', handleInstantFormWrapperHeight ); // Handle wrapper height on window resize.

	window.addEventListener( 'load', function () {
		handleInstantFormWrapperHeight();
		handleInstantFormBranding();

		// Recalculate the wrapper height whenever the form container changes size
		// (textarea resize, conditional fields, validation messages, steps).
		const instantFormContainer = document.querySelector(
			'#srfm-single-page-container .srfm-form-container'
		);

		if ( instantFormContainer && 'ResizeObserver' in window ) {
			new ResizeObserver( handleInstantFormWrapperHeight ).observe(
				instantFormContainer
			);
		}

		const formContainers = document.querySelectorAll(
			'.srfm-form-container'
		);

		formContainers.forEach( ( formContainer ) => {
			normalizeCSSVariablesForDarkBackground( formContainer );
		} );
	} );

	// Adding the `handleInstantFormWrapperHeight` function to the global `srfm` object.
	// This allows the function to be accessed from other parts of the application,
	// enabling consistent handling of the form wrapper height across different modules.
	addGlobalSrfmObject(
		'handleInstantFormWrapperHeight',
		handleInstantFormWrapperHeight
	);

	// Lets a form whose colors changed after load (the template preview
	// restyles one in place) get the same dark-background handling again.
	addGlobalSrfmObject(
		'normalizeCSSVariablesForDarkBackground',
		normalizeCSSVariablesForDarkBackground
	);

	const UTILITY = {
		prepareValue( value = [] ) {
			// Validates the input value to ensure it is an array.
			// If the value is not an array or is empty, return an empty string.
			// Otherwise, join the array elements with " | " as a delimiter.
			if ( ! value?.length || ! Array.isArray( value ) ) {
				return '';
			}

			return value.join( ' | ' );
		},
		extractValue( value = '' ) {
			// Validates the input value to ensure it is a non-empty string.
			// If the value is not a string or is empty, return an empty array.
			// Otherwise, split the string by " | " to return an array of values.
			if ( typeof value !== 'string' || value.trim() === '' ) {
				return [];
			}

			return value.split( ' | ' );
		},
		normalizeDashes( str ) {
			if ( typeof str !== 'string' || str.length === 0 ) {
				return str; // Return original (empty or non-string)
			}

			// Replace dash variants with hyphen
			return str.replace( /[–—−﹘﹣]/g, '-' );
		},
	};

	// Adding the `UTILITY` object to the global `srfm` object.
	// This allows the object to be accessed from other parts of the application,
	// enabling consistent handling of utility functions across different modules.
	addGlobalSrfmObject( 'srfmUtility', UTILITY );
}() );
