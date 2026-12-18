/**
 * Preview Styling Handler
 *
 * Handles PostMessage styling updates from the block editor
 * for real-time preview in the iframe.
 *
 * Uses a dynamic <style> tag to override the server-rendered CSS variables.
 * This avoids issues with container.style.setProperty() silently failing
 * for certain CSS custom properties (e.g. --srfm-color-input-label,
 * --srfm-color-input-text, --srfm-color-input-description) when the same
 * properties are defined in a <style> tag nested inside the container.
 *
 * @package
 * @since 2.7.0
 */
( function () {
	'use strict';

	// Get container ID from localized data and validate it as a safe CSS class name.
	const containerId = window.srfmPreviewStyling?.containerId;
	if ( ! containerId || ! /^[a-zA-Z0-9_-]+$/.test( containerId ) ) {
		return;
	}

	const container = document.querySelector( '.' + containerId );
	if ( ! container ) {
		return;
	}

	// Store original classes for reset functionality.
	const originalClasses = container.className;

	// Create a dynamic <style> element for CSS variable overrides.
	// Placed inside the container after the server-rendered <style> so it wins
	// in the cascade with the same selector specificity (later declaration wins).
	const overrideStyle = document.createElement( 'style' );
	overrideStyle.id = 'srfm-preview-override-style';
	container.appendChild( overrideStyle );

	/**
	 * Sanitize a CSS value so it stays inside its own declaration.
	 *
	 * Mirrors Helper::sanitize_css_value() (inc/helper.php), which the server
	 * render path applies to the same block attributes. The result never
	 * contains a comment marker (`/*` or `*\/`), so a value cannot comment out
	 * the declarations that follow it.
	 *
	 * @param {*} value Raw CSS value.
	 * @return {string} Sanitized CSS value.
	 * @since 2.14.7
	 */
	function sanitizeCssValue( value ) {
		let sanitized = String( value ).replace( /[{}<>;\\"'`]/g, '' );
		while ( /\/\*|\*\//.test( sanitized ) ) {
			sanitized = sanitized.replace(
				/\/\*|\*\//g,
				( marker ) => marker[ 0 ] + ' ' + marker[ 1 ]
			);
		}
		return sanitized.replace(
			/\b(url|expression|import|javascript)\s*\(/gi,
			'('
		);
	}

	// Holds a raw URL; applyCssVarOverrides() wraps it in url("") itself.
	const BG_IMAGE_VAR = '--srfm-bg-image';

	// Server allowlist for padding/border-radius units (Form_Styling::map_dimension_attrs()).
	const CSS_UNITS = [ 'px', 'em', 'rem', '%', 'vw', 'vh' ];

	// Server allowlists for the background image keywords (Form_Styling, inc/form-styling.php).
	const BG_IMAGE_ENUMS = {
		bgImageSize: [ 'auto', 'cover', 'contain' ],
		bgImageRepeat: [ 'repeat', 'no-repeat', 'repeat-x', 'repeat-y' ],
		bgImageAttachment: [ 'scroll', 'fixed', 'local' ],
	};

	/**
	 * Build CSS text for all variable overrides and apply via the dynamic <style> tag.
	 *
	 * Every value is sanitized here, so each one stays a single declaration of
	 * the container rule whatever the caller put in cssVars.
	 *
	 * @param {Object} cssVars Key-value pairs of CSS variable names to values.
	 * @since 2.7.0
	 */
	function applyCssVarOverrides( cssVars ) {
		let cssText = '.' + containerId + ' {\n';
		for ( const key in cssVars ) {
			if ( cssVars[ key ] === undefined || cssVars[ key ] === null ) {
				continue;
			}
			let value;
			if ( key === BG_IMAGE_VAR ) {
				// Quotes, backslashes and line breaks are the only ways out of a quoted CSS
				// string; braces, `;` and `*` are percent-encoded so the URL holds no
				// character that can close a comment or a rule opened before it.
				value =
					'url("' +
					String( cssVars[ key ] )
						.replace( /["\\\n\r\f]/g, '' )
						.replace(
							/[{};*]/g,
							( c ) =>
								'%' + c.charCodeAt( 0 ).toString( 16 ).toUpperCase()
						) +
					'")';
			} else {
				value = sanitizeCssValue( cssVars[ key ] );
			}
			cssText += '\t' + key + ': ' + value + ';\n';
		}
		cssText += '}\n';
		overrideStyle.textContent = cssText;
	}

	/**
	 * Report our rendered height to the embedding editor.
	 *
	 * The block editor used to measure this document directly, but from WP 7.1 its
	 * canvas is cross-origin isolated, so the embed is opaque to it and the iframe
	 * stayed at its default height. Pushing the height out is the only channel that
	 * works in both cases.
	 *
	 * targetOrigin is '*' deliberately: the embedder can be an opaque/blob origin
	 * under WP 7.1, so no specific origin can be computed, and the payload is a
	 * single layout number with nothing sensitive in it. The editor side verifies
	 * the sender by comparing against its own iframe's contentWindow.
	 *
	 * @since 2.12.5
	 */
	let lastReportedHeight = 0;

	function reportHeight() {
		const height = container.offsetHeight;

		// Skip unchanged heights. The embedder applies what we send to the frame,
		// which reflows this document — so re-reporting the same measurement is how
		// a height feedback loop starts. The tolerance also absorbs sub-pixel
		// rounding that would otherwise oscillate between two neighbouring values.
		if ( ! height || Math.abs( height - lastReportedHeight ) < 4 ) {
			return;
		}

		lastReportedHeight = height;

		const message = { type: 'srfm-preview-height', height };

		// The editor's React tree runs in the top window while the canvas is a
		// separate document, so parent and top can differ — post to both.
		[ window.parent, window.top ].forEach( function ( target ) {
			if ( target && target !== window ) {
				target.postMessage( message, '*' );
			}
		} );
	}

	// Only meaningful when framed; a directly-loaded preview has no embedder.
	//
	// Deliberately not a ResizeObserver on the container: the embedder resizes the
	// frame in response, which resizes this container, which fires the observer
	// again — an unbounded loop that froze the editor tab. Reporting on load and on
	// viewport resize matches what the previous same-origin measurement did.
	if ( window.parent !== window ) {
		reportHeight();
		window.addEventListener( 'load', reportHeight );
		window.addEventListener( 'resize', reportHeight );
	}

	window.addEventListener( 'message', function ( event ) {
		if ( event.origin !== window.location.origin ) {
			return;
		}

		if ( ! event.data ) {
			return;
		}

		// Handle reset styling - clear overrides to use original CSS from style block.
		if ( event.data.type === 'srfm-reset-styling' ) {
			overrideStyle.textContent = '';
			container.className = originalClasses;

			// Reset button container styles.
			const resetSubmitContainer = container.querySelector(
				'.srfm-submit-container .wp-block-button'
			);
			if ( resetSubmitContainer ) {
				resetSubmitContainer.removeAttribute( 'style' );
				const resetBtn = resetSubmitContainer.querySelector( 'button' );
				if ( resetBtn ) {
					resetBtn.removeAttribute( 'style' );
				}
			}
			return;
		}

		if ( event.data.type !== 'srfm-update-styling' ) {
			return;
		}

		const styling = event.data.styling;
		if ( ! styling ) {
			return;
		}

		// Collect all CSS variable overrides into a single object,
		// then apply them all at once via the dynamic <style> tag.
		const cssVars = {};

		// Primary color variables.
		if ( styling.primaryColor ) {
			const primaryHsl = 'hsl(from ' + styling.primaryColor + ' h s l / ';
			cssVars[ '--srfm-color-scheme-primary' ] = styling.primaryColor;
			cssVars[ '--srfm-quill-editor-color' ] = styling.primaryColor;
			cssVars[ '--srfm-color-input-border-hover' ] = primaryHsl + '0.65)';
			cssVars[ '--srfm-color-input-border-focus-glow' ] =
				primaryHsl + '0.15)';
			cssVars[ '--srfm-color-input-selected' ] = primaryHsl + '0.1)';
			cssVars[ '--srfm-btn-color-hover' ] = primaryHsl + '0.9)';
			cssVars[ '--srfm-btn-color-disabled' ] = primaryHsl + '0.25)';
		}

		// Text color variables.
		if ( styling.textColor ) {
			const textHsl = 'hsl(from ' + styling.textColor + ' h s l / ';
			cssVars[ '--srfm-color-scheme-text' ] = styling.textColor;
			cssVars[ '--srfm-color-input-label' ] = styling.textColor;
			cssVars[ '--srfm-color-input-text' ] = styling.textColor;
			cssVars[ '--srfm-color-input-description' ] = textHsl + '0.65)';
			cssVars[ '--srfm-color-input-placeholder' ] = textHsl + '0.5)';
			cssVars[ '--srfm-color-input-prefix' ] = textHsl + '0.65)';
			cssVars[ '--srfm-color-input-background' ] = textHsl + '0.02)';
			cssVars[ '--srfm-color-input-background-hover' ] =
				textHsl + '0.05)';
			cssVars[ '--srfm-color-input-background-disabled' ] =
				textHsl + '0.07)';
			cssVars[ '--srfm-color-input-border' ] = textHsl + '0.25)';
			cssVars[ '--srfm-color-input-border-disabled' ] = textHsl + '0.15)';
			cssVars[ '--srfm-color-multi-choice-svg' ] = textHsl + '0.7)';
		}

		// Text on primary color.
		if ( styling.textOnPrimaryColor ) {
			cssVars[ '--srfm-color-scheme-text-on-primary' ] =
				styling.textOnPrimaryColor;
		}

		// Padding and border radius.
		const paddingUnit = CSS_UNITS.includes( styling.formPaddingUnit )
			? styling.formPaddingUnit
			: 'px';
		const borderRadiusUnit = CSS_UNITS.includes(
			styling.formBorderRadiusUnit
		)
			? styling.formBorderRadiusUnit
			: 'px';

		if ( styling.formPaddingTop !== undefined ) {
			cssVars[ '--srfm-form-padding-top' ] =
				styling.formPaddingTop + paddingUnit;
		}
		if ( styling.formPaddingRight !== undefined ) {
			cssVars[ '--srfm-form-padding-right' ] =
				styling.formPaddingRight + paddingUnit;
		}
		if ( styling.formPaddingBottom !== undefined ) {
			cssVars[ '--srfm-form-padding-bottom' ] =
				styling.formPaddingBottom + paddingUnit;
		}
		if ( styling.formPaddingLeft !== undefined ) {
			cssVars[ '--srfm-form-padding-left' ] =
				styling.formPaddingLeft + paddingUnit;
		}
		if ( styling.formBorderRadiusTop !== undefined ) {
			cssVars[ '--srfm-form-border-radius-top' ] =
				styling.formBorderRadiusTop + borderRadiusUnit;
		}
		if ( styling.formBorderRadiusRight !== undefined ) {
			cssVars[ '--srfm-form-border-radius-right' ] =
				styling.formBorderRadiusRight + borderRadiusUnit;
		}
		if ( styling.formBorderRadiusBottom !== undefined ) {
			cssVars[ '--srfm-form-border-radius-bottom' ] =
				styling.formBorderRadiusBottom + borderRadiusUnit;
		}
		if ( styling.formBorderRadiusLeft !== undefined ) {
			cssVars[ '--srfm-form-border-radius-left' ] =
				styling.formBorderRadiusLeft + borderRadiusUnit;
		}

		// Background.
		container.classList.remove(
			'srfm-bg-color',
			'srfm-bg-gradient',
			'srfm-bg-image'
		);

		if ( styling.bgType === 'color' ) {
			container.classList.add( 'srfm-bg-color' );
			if ( styling.bgColor ) {
				cssVars[ '--srfm-bg-color' ] = styling.bgColor;
			}
		} else if ( styling.bgType === 'gradient' ) {
			container.classList.add( 'srfm-bg-gradient' );
			if ( styling.bgGradient ) {
				cssVars[ '--srfm-bg-gradient' ] = styling.bgGradient;
			}
		} else if ( styling.bgType === 'image' ) {
			container.classList.add( 'srfm-bg-image' );
			if ( styling.bgImage ) {
				// Only http(s) URLs; applyCssVarOverrides() quotes and escapes it.
				const bgImageUrl = String( styling.bgImage );
				if (
					bgImageUrl.startsWith( 'https://' ) ||
					bgImageUrl.startsWith( 'http://' )
				) {
					cssVars[ BG_IMAGE_VAR ] = bgImageUrl;
				}
			}
			if ( styling.bgImagePosition ) {
				const posX = ( styling.bgImagePosition.x ?? 0.5 ) * 100;
				const posY = ( styling.bgImagePosition.y ?? 0.5 ) * 100;
				cssVars[ '--srfm-bg-position' ] = posX + '% ' + posY + '%';
			}
			if ( BG_IMAGE_ENUMS.bgImageSize.includes( styling.bgImageSize ) ) {
				cssVars[ '--srfm-bg-size' ] = styling.bgImageSize;
			}
			if (
				BG_IMAGE_ENUMS.bgImageRepeat.includes( styling.bgImageRepeat )
			) {
				cssVars[ '--srfm-bg-repeat' ] = styling.bgImageRepeat;
			}
			if (
				BG_IMAGE_ENUMS.bgImageAttachment.includes(
					styling.bgImageAttachment
				)
			) {
				cssVars[ '--srfm-bg-attachment' ] = styling.bgImageAttachment;
			}
		}

		// Field spacing.
		if ( styling.fieldSpacing ) {
			const fieldSpacingVars =
				window.srfmPreviewStyling?.fieldSpacingVars;
			if ( fieldSpacingVars ) {
				// Merge base (small) with size-specific overrides, same approach as StyleSettings.js.
				const baseSize = fieldSpacingVars.small || {};
				const overrideSize =
					fieldSpacingVars[ styling.fieldSpacing ] || {};
				const finalSize = Object.assign( {}, baseSize, overrideSize );

				for ( const key in finalSize ) {
					if ( key.startsWith( '--' ) ) {
						cssVars[ key ] = finalSize[ key ];
					}
				}
			}
		}

		// Apply all CSS variable overrides at once via the dynamic <style> tag.
		applyCssVarOverrides( cssVars );

		// Button alignment uses direct inline styles on the button element itself
		// (not a CSS variable on the container), so this stays as style manipulation.
		if ( styling.buttonAlignment ) {
			const submitContainer = container.querySelector(
				'.srfm-submit-container .wp-block-button'
			);
			if ( submitContainer ) {
				submitContainer.style.textAlign =
					styling.buttonAlignment === 'justify'
						? 'center'
						: styling.buttonAlignment;
				const btn = submitContainer.querySelector( 'button' );
				if ( btn ) {
					btn.style.width =
						styling.buttonAlignment === 'justify' ? '100%' : '';
				}
			}
		}

		// Allow Pro to extend styling via custom event. Listeners apply these
		// values directly, so every string goes out already through sanitizeCssValue().
		const sanitizedStyling = {};
		for ( const key in styling ) {
			sanitizedStyling[ key ] =
				typeof styling[ key ] === 'string'
					? sanitizeCssValue( styling[ key ] )
					: styling[ key ];
		}
		const customEvent = new CustomEvent( 'srfm-preview-styling-update', {
			detail: {
				styling: sanitizedStyling,
				container,
			},
		} );
		document.dispatchEvent( customEvent );
	} );
}() );
