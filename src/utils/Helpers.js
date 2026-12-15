import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Toaster, ToastBar } from 'react-hot-toast';
import { store as editorStore } from '@wordpress/editor';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { select, useSelect } from '@wordpress/data';
import { addQueryArgs, cleanForSlug } from '@wordpress/url';
import clsx from 'clsx';
import { twMerge } from 'tailwind-merge';
import { format as format_date } from 'date-fns';
import { clearStartChoice } from './form-start';
import { toast } from '@bsf/force-ui';
import { applyFilters } from '@wordpress/hooks';
import { store as blocksStore } from '@wordpress/blocks';

/**
 * Get Image Sizes and return an array of Size.
 *
 * @param {Object} sizes - The sizes object.
 * @return {Object} sizeArr - The sizeArr object.
 */
export function getImageSize( sizes ) {
	const sizeArr = [];
	for ( const size in sizes ) {
		if ( sizes.hasOwnProperty( size ) ) {
			const p = { value: size, label: size };
			sizeArr.push( p );
		}
	}
	return sizeArr;
}

export function getIdFromString( label ) {
	return label
		? label
			.toLowerCase()
			.replace( /[^a-zA-Z ]/g, '' )
			.replace( /\s+/g, '-' )
		: '';
}

export function getPanelIdFromRef( ref ) {
	if ( ref.current ) {
		const parentElement = ref.current.parentElement.closest(
			'.components-panel__body'
		);
		if (
			parentElement &&
			parentElement.querySelector( '.components-panel__body-title' )
		) {
			return getIdFromString(
				parentElement.querySelector( '.components-panel__body-title' )
					.textContent
			);
		}
	}
	return null;
}

export const srfmClassNames = ( classes ) =>
	classes.filter( Boolean ).join( ' ' );

export const srfmDeepClone = ( arrayOrObject ) =>
	JSON.parse( JSON.stringify( arrayOrObject ) );

export const handleAddNewPost = async (
	formData,
	templateName,
	templateMetas,
	isConversational = false,
	formType = '',
	onError,
	extraData = {}
) => {
	const reportError = ( message ) => {
		if ( typeof onError === 'function' ) {
			onError( message );
		}
	};

	if ( '1' !== srfm_admin.capability ) {
		const message = __(
			'You do not have permission to create forms.',
			'sureforms'
		);
		console.error( message );
		reportError( message );
		return;
	}

	try {
		const response = await apiFetch( {
			path: 'sureforms/v1/create-new-form',
			method: 'POST',
			headers: {
				'Content-Type': 'text/html',
				'X-WP-Nonce': srfm_admin.template_picker_nonce,
			},
			data: {
				// First, so extra data can't overwrite the form itself.
				...extraData,
				form_data: formData,
				template_name: templateName,
				template_metas: templateMetas,
				is_conversational: isConversational,
				form_type: formType,
			},
		} );

		if ( response?.id ) {
			const postId = response.id;

			// The start screen attempt ends with this form.
			clearStartChoice();

			// Store the post ID so the Learn section Lesson 2 can open this form directly.
			const urlParams = new URLSearchParams( window.location.search );
			if ( urlParams.get( 'source' ) === 'learn' ) {
				localStorage.setItem( 'srfmLearnFormId', String( postId ) );
			}

			// Redirect to the newly created post
			window.location.href = `${ srfm_admin.site_url }/wp-admin/post.php?post=${ postId }&action=edit`;
			return;
		}

		const message =
			response?.message ||
			__( 'The form could not be saved. Please try again.', 'sureforms' );
		console.error( 'Error creating sureforms_form:', message );
		reportError( message );
	} catch ( error ) {
		console.error( 'Error creating sureforms_form:', error );
		reportError(
			error?.message ||
				__(
					'The form could not be saved. Please try again.',
					'sureforms'
				)
		);
	}
};

export const initiateAuth = async ( source = 'default' ) => {
	// No manual X-WP-Nonce header: apiFetch's nonce middleware adds the REST
	// nonce on every screen, whereas template_picker_nonce is only localized
	// on the template-picker page and would be sent as "undefined" elsewhere.
	const response = await apiFetch( {
		path: `/sureforms/v1/initiate-auth?source=${ source }`,
		method: 'GET',
	} );

	if ( response?.success ) {
		window.location.href = response.data;
	}
};

export const randomNiceColor = () => {
	const randomInt = ( min, max ) => {
		return Math.floor( Math.random() * ( max - min + 1 ) ) + min;
	};

	const h = randomInt( 0, 360 );
	const s = randomInt( 42, 98 );
	const l = randomInt( 40, 90 );
	return `hsl(${ h },${ s }%,${ l }%)`;
};

export const generateDropDownOptions = (
	setInputData,
	optionsArray = [],
	arrayHeader = ''
) => {
	let data = optionsArray.map( ( [ key, val ] ) => {
		return {
			title: val,
			onClick: () => {
				setInputData( key );
			},
		};
	} );

	if ( 0 === data.length ) {
		data = [ { title: __( 'No tags available', 'sureforms' ) } ];
	}

	if ( 0 !== arrayHeader.length ) {
		data = [
			{
				title: arrayHeader,
				isDisabled: true,
				onclick: () => false,
			},
			...data,
		];
	}

	return data;
};

// Creates excerpt.
export function trimTextToWords( text, wordLimit, ending = '...' ) {
	// Callers pass block attributes straight in, and not every block that reaches
	// them declares a label -- srfm/register and srfm/login carry a slug but no
	// label attribute, so text arrives undefined. Always resolve to a string
	// before splitting: this helper must never throw, whatever a block hands it.
	const safeText = String( text ?? '' );

	// Split the text into words
	const words = safeText.split( /\s+/ );

	// If the text has fewer words than the limit, return it as is
	if ( words.length <= wordLimit ) {
		return safeText;
	}

	// Slice the array to the limit and join it back into a string and append the ending if there are more words than the limit
	return words.slice( 0, wordLimit ).join( ' ' ) + ending;
}

const pushSmartTagToArray = (
	blocks,
	blockSlugs,
	tagsArray,
	uniqueSlugs = [],
	allowedBlocks = []
) => {
	if ( Array.isArray( blocks ) && 0 === blocks.length ) {
		return;
	}

	blocks.forEach( ( block ) => {
		/**
		 * Allows external packages to process smart tags for specific blocks before default processing.
		 * For example, business blocks like repeater fields need custom smart tag handling.
		 * If a block is processed externally, it will skip the default processing in this function.
		 *
		 * srfm.smartTags.isBlockProcessedExternally - filter to process smart tags for specific blocks before default processing.
		 * @param {boolean}  isProcessedExternally Whether block was processed by external code
		 * @param {Object}   args                  Arguments passed to the filter
		 * @param {Object}   args.block            The block object being processed
		 * @param {Object}   args.blockSlugs       Mapping of block IDs to their field slugs
		 * @param {Array}    args.tagsArray        Array where smart tags are collected
		 * @param {Array}    args.uniqueSlugs      Array of unique field slugs already processed
		 * @param {Function} args.trimTextToWords  Function to trim text to words
		 * @return {boolean} True if block was processed externally, false to use default processing
		 */
		const isBlockProcessedExternally = applyFilters(
			'srfm.smartTags.isBlockProcessedExternally',
			false,
			{
				block,
				blockSlugs,
				tagsArray,
				uniqueSlugs,
				trimTextToWords,
			}
		);

		// Skip further processing if block was already handled externally
		if ( isBlockProcessedExternally ) {
			return;
		}

		const isInnerBlock =
			Array.isArray( block?.innerBlocks ) &&
			0 !== block?.innerBlocks.length;

		if ( isInnerBlock ) {
			// If is inner block, process inner block recursively.
			return pushSmartTagToArray(
				block.innerBlocks,
				blockSlugs,
				tagsArray,
				uniqueSlugs,
				allowedBlocks
			);
		}

		const isAllowedBlock = !! allowedBlocks.length
			? allowedBlocks.includes( block?.name )
			: true;

		if ( ! isAllowedBlock ) {
			return;
		}

		// Special handling for payment blocks - generate payment-specific smart tags
		if ( block?.name === 'srfm/payment' ) {
			const fieldSlug = blockSlugs[ block.attributes.block_id ];

			// Skip if no slug or already processed
			if (
				! fieldSlug ||
				fieldSlug === '-1' ||
				uniqueSlugs.includes( fieldSlug )
			) {
				return;
			}

			const blockLabel = trimTextToWords(
				block.attributes.label || __( 'Payment', 'sureforms' ),
				5
			);

			// Generate payment smart tags
			const paymentTags = [
				// Translators: %s is replaced by the Payment block label.
				[
					`{form-payment:${ fieldSlug }:order-id}`,
					sprintf(
						/* translators: %s is replaced by the Payment block label. */
						__( '%s - Order ID', 'sureforms' ),
						blockLabel
					),
				],
				// Translators: %s is replaced by the Payment block label.
				[
					`{form-payment:${ fieldSlug }:amount}`,
					sprintf(
						/* translators: %s is replaced by the Payment block label. */
						__( '%s - Amount', 'sureforms' ),
						blockLabel
					),
				],
				// Translators: %s is replaced by the Payment block label.
				[
					`{form-payment:${ fieldSlug }:email}`,
					sprintf(
						/* translators: %s is replaced by the Payment block label. */
						__( '%s - Customer Email', 'sureforms' ),
						blockLabel
					),
				],
				// Translators: %s is replaced by the Payment block label.
				[
					`{form-payment:${ fieldSlug }:name}`,
					sprintf(
						/* translators: %s is replaced by the Payment block label. */
						__( '%s - Customer Name', 'sureforms' ),
						blockLabel
					),
				],
				// Translators: %s is replaced by the Payment block label.
				[
					`{form-payment:${ fieldSlug }:status}`,
					sprintf(
						/* translators: %s is replaced by the Payment block label. */
						__( '%s - Status', 'sureforms' ),
						blockLabel
					),
				],
				// Translators: %s is replaced by the Payment block label.
				[
					`{form-payment:${ fieldSlug }:description}`,
					sprintf(
						/* translators: %s is replaced by the Payment block label. */
						__( '%s - Description', 'sureforms' ),
						blockLabel
					),
				],
			];

			// Add all payment tags to the array
			paymentTags.forEach( ( tag ) => {
				tagsArray.push( tag );
			} );

			// Mark this slug as processed
			uniqueSlugs.push( fieldSlug );
			return;
		}

		// Verify if `block.attributes.block_id` is defined and not empty.
		if ( ! block?.attributes?.block_id ) {
			return;
		}

		const fieldSlug = blockSlugs[ block.attributes.block_id ];

		/**
		 * Added the '-1' === fieldSlug to avoid the error when login block is added in the form.
		 * This is because the field slug gets set to -1 for the inline button in the login block.
		 *
		 * @since 1.8.0
		 */
		if (
			'undefined' === typeof fieldSlug ||
			! fieldSlug ||
			'-1' === fieldSlug
		) {
			// If we are here, then field is invalid and we don't need to process it.
			return;
		}

		if ( uniqueSlugs.includes( fieldSlug ) ) {
			return;
		}

		/**
		 * Compose field tag and label.
		 */
		const fieldTag = '{form:' + fieldSlug + '}';
		let fieldLabel = trimTextToWords( block.attributes.label, 5 ); // Limit the label to 5 words, maximum. It does not affect the slug.

		if ( 'srfm/gdpr' === block?.name ) {
			// If we have GDPR field, lets add a GDPR prefix to make it clear to the users.
			fieldLabel = `[GDPR] ${ fieldLabel }`;
		}

		tagsArray.push( [ fieldTag, fieldLabel ] );
		uniqueSlugs.push( fieldSlug );
	} );
};

export const getWithoutSlugBlocks = () =>
	applyFilters( 'srfm.withoutSlugBlocks', [
		'srfm/inline-button',
		'srfm/page-break',
		'srfm/separator',
		'srfm/advanced-heading',
		'srfm/image',
		'srfm/icon',
		'srfm/link',
		'srfm/html',
	] );

/**
 * Recursively flatten a block tree into a single list (parents + all descendants).
 *
 * Lets consumers enumerate fields nested inside container blocks (e.g. User Registration
 * `srfm/register`, Address `srfm/address`) instead of just the top-level blocks.
 *
 * @param {Array}    blocks                      Block list (each may have an `innerBlocks` array).
 * @param {Object}   [options]                   Options.
 * @param {string[]} [options.excludeChildrenOf] Block names whose innerBlocks are NOT descended
 *                                               into (the parent itself is still included). E.g.
 *                                               `[ 'srfm/repeater' ]` — repeater children share one
 *                                               slug class and submit as indexed arrays, so they
 *                                               can't resolve to a single value.
 * @return {Array} Flat list of all blocks.
 */
export const flattenBlocks = ( blocks, { excludeChildrenOf = [] } = {} ) =>
	( blocks || [] ).reduce( ( acc, block ) => {
		acc.push( block );
		if (
			! excludeChildrenOf.includes( block?.name ) &&
			block?.innerBlocks?.length
		) {
			acc.push( ...flattenBlocks( block.innerBlocks, { excludeChildrenOf } ) );
		}
		return acc;
	}, [] );

export const setFormSpecificSmartTags = ( updateBlockAttributes ) => {
	// Read the block list from core/block-editor rather than core/editor: WP 7.1
	// deprecates the getBlocks() forwarder on core/editor (TC-004), and this call
	// destructures it without optional chaining, so a removed forwarder would be a
	// hard TypeError. core/block-editor returns the same list here.
	const { getBlocks } = select( blockEditorStore );
	let savedBlocks = getBlocks();
	const blockSlugs = prepareBlockSlugs( updateBlockAttributes, savedBlocks );

	if ( ! Object.keys( blockSlugs )?.length ) {
		return;
	}

	const formSmartTags = [];
	const formEmailSmartTags = [];
	const formUploadSmartTags = [];
	const formSmartTagsUniqueSlugs = [];
	const formEmailSmartTagsUniqueSlugs = [];
	const formUploadSmartTagsUniqueSlugs = [];

	if ( typeof window.sureforms === 'undefined' ) {
		window.sureforms = {};
	}

	window.sureforms.formSpecificSmartTags = formSmartTags;
	window.sureforms.formSpecificEmailSmartTags = formEmailSmartTags;
	window.sureforms.formSpecificUploadSmartTags = formUploadSmartTags;

	if ( ! savedBlocks?.length ) {
		return;
	}

	savedBlocks = savedBlocks.filter(
		( savedBlock ) => ! getWithoutSlugBlocks().includes( savedBlock?.name )
	);

	pushSmartTagToArray(
		savedBlocks,
		blockSlugs,
		formSmartTags,
		formSmartTagsUniqueSlugs
	);
	pushSmartTagToArray(
		savedBlocks,
		blockSlugs,
		formEmailSmartTags,
		formEmailSmartTagsUniqueSlugs,
		[ 'srfm/email' ]
	);

	pushSmartTagToArray(
		savedBlocks,
		blockSlugs,
		formUploadSmartTags,
		formUploadSmartTagsUniqueSlugs,
		[ 'srfm/upload' ]
	);

	window.sureforms.formSpecificSmartTags = formSmartTags;
	window.sureforms.formSpecificEmailSmartTags = formEmailSmartTags;
	window.sureforms.formSpecificUploadSmartTags = formUploadSmartTags;
};

/**
 * A function to check if an object is not empty.
 *
 * @function
 *
 * @param {Object} obj - The object to check.
 *
 * @return {boolean} Returns true if the object is not empty, otherwise returns false.
 */
export const isObjectNotEmpty = ( obj ) => {
	return (
		obj &&
		Object.keys( obj ).length > 0 &&
		Object.getPrototypeOf( obj ) === Object.prototype
	);
};

/**
 * Formats a number to display in a human-readable format.
 *
 * @param {number} num - The number to format.
 * @return {string} The formatted number.
 */
export const formatNumber = ( num ) => {
	if ( ! num ) {
		return '0';
	}
	const thresholds = [
		{ magnitude: 1e12, suffix: 'T' },
		{ magnitude: 1e9, suffix: 'B' },
		{ magnitude: 1e6, suffix: 'M' },
		{ magnitude: 1e3, suffix: 'K' },
		{ magnitude: 1, suffix: '' },
	];

	const { magnitude, suffix } = thresholds.find(
		( { magnitude: magnitudeValue } ) => num >= magnitudeValue
	);

	const formattedNum = ( num / magnitude ).toFixed( 1 ).replace( /\.0$/, '' );

	return num < 1000
		? num.toString()
		: formattedNum + suffix + ( num % magnitude > 0 ? '+' : '' );
};

export const SRFMToaster = ( {
	containerClassName,
	containerStyle,
	position = 'top-right',
} ) => {
	return (
		<Toaster
			containerClassName={ containerClassName }
			position={ position }
			containerStyle={ containerStyle }
		>
			{ ( t ) => (
				<ToastBar
					toast={ t }
					style={ {
						...t.style,
						animation: t.visible
							? 'slide-in-left 0.5s ease'
							: 'slide-out-right 0.5s ease',
					} }
				/>
			) }
		</Toaster>
	);
};

// Using for the icon picker component.
export const uagbClassNames = ( classes ) =>
	classes.filter( Boolean ).join( ' ' );

export const addQueryParam = ( url, paramValue, paramKey = 'utm_medium' ) => {
	try {
		const urlObj = new URL( url );
		urlObj.searchParams.set( paramKey, paramValue );

		// Keep SureForms attribution deterministic for outbound marketing links.
		if ( 'utm_medium' === paramKey ) {
			if ( ! urlObj.searchParams.get( 'utm_source' ) ) {
				urlObj.searchParams.set( 'utm_source', 'sureforms_plugin' );
			}
			if ( ! urlObj.searchParams.get( 'utm_campaign' ) ) {
				urlObj.searchParams.set( 'utm_campaign', 'core_plugin' );
			}
		}

		return urlObj.toString();
	} catch ( error ) {
		console.error( 'Invalid URL:', error );
		return url; // Return the original URL in case of error
	}
};

/**
 * Utility function to merge Tailwind CSS and conditional class names.
 *
 * @param {...any} args
 * @return {string} - The concatenated class string.
 */
export const cn = ( ...args ) => twMerge( clsx( ...args ) );

/**
 * Formats a given date string based on the provided options.
 *
 * @param {string}  dateString       - The date string to format.
 * @param {Object}  options          - Formatting options to customize the output.
 * @param {boolean} [options.day]    - Whether to include the day in the output.
 * @param {boolean} [options.month]  - Whether to include the month in the output.
 * @param {boolean} [options.year]   - Whether to include the year in the output.
 * @param {boolean} [options.hour]   - Whether to include the hour in the output.
 * @param {boolean} [options.minute] - Whether to include the minute in the output.
 * @param {boolean} [options.hour12] - Whether to use a 12-hour clock format.
 * @return {string} - The formatted date string or a fallback if the input is invalid.
 */
export const formatDate = ( dateString, options = {} ) => {
	if ( ! dateString || isNaN( new Date( dateString ).getTime() ) ) {
		return __( 'No Date', 'sureforms' );
	}

	const optionMap = {
		day: '2-digit',
		month: 'short',
		year: 'numeric',
		hour: '2-digit',
		minute: '2-digit',
		hour12: true, // Note: hour12 is a boolean directly
	};

	const formattingOptions = Object.keys( optionMap ).reduce( ( acc, key ) => {
		if ( options[ key ] === true ) {
			acc[ key ] = optionMap[ key ];
		} else if ( options[ key ] === false ) {
		} else if ( options[ key ] !== undefined ) {
			acc[ key ] = options[ key ];
		}
		return acc;
	}, {} );

	return new Intl.DateTimeFormat( 'en-US', formattingOptions ).format(
		new Date( dateString )
	);
};

/**
 *
 * @return {string} - The formatted date string.
 */
export const getDatePlaceholder = () => {
	const currentDate = new Date();
	const pastDate = new Date();
	pastDate.setDate( currentDate.getDate() - 30 ); // Set to 30 days ago

	const formattedPastDate = formatDate( pastDate, 'MM/dd/yyyy' );
	const formattedCurrentDate = formatDate( currentDate, 'MM/dd/yyyy' );

	return `${ formattedPastDate } - ${ formattedCurrentDate }`;
};

/**
 * Formats a given date string based on the provided options.
 * If no options are provided, it defaults to 'yyyy-MM-dd' format.
 *
 * @param {string|Date} date                      - The date string or Date object to format.
 * @param {string}      [dateFormat='yyyy-MM-dd'] - The date format string for `date-fns`.
 * @return {string} - The formatted date string or a fallback if the input is invalid.
 */
export const format = ( date, dateFormat = 'yyyy-MM-dd' ) => {
	try {
		if ( ! date || isNaN( new Date( date ).getTime() ) ) {
			throw new Error( __( 'Invalid Date', 'sureforms' ) );
		}
		return format_date( new Date( date ), dateFormat );
	} catch ( error ) {
		return __( 'No Date', 'sureforms' );
	}
};

/**
 * Returns selected date in string format
 *
 * @param {*} selectedDates
 * @return {string} - Formatted string.
 */
export const getSelectedDate = ( selectedDates ) => {
	if ( ! selectedDates.from ) {
		return '';
	}
	if ( ! selectedDates.to ) {
		return `${ format( selectedDates.from, 'MM/dd/yyyy' ) }`;
	}
	return `${ format( selectedDates.from, 'MM/dd/yyyy' ) } - ${ format(
		selectedDates.to,
		'MM/dd/yyyy'
	) }`;
};

/**
 *
 * @param {Object} dates - The date object.
 * @return {string} - The formatted date string.
 */
export const getLastNDays = ( dates ) => {
	const { from, to } = dates;

	if ( ! from || ! to ) {
		const currentDate = new Date();
		const pastDate = new Date();
		pastDate.setDate( currentDate.getDate() - 30 );

		return {
			from: pastDate,
			to: currentDate,
		};
	}

	return {
		from: new Date( from ),
		to: new Date( to ),
	};
};

const generateSlug = ( label, existingSlugs, blockName = '' ) => {
	let baseSlug = cleanForSlug( label );

	// If the label contains non-Latin characters (e.g. Japanese, Chinese),
	// cleanForSlug() preserves them but PHP sanitize_title() will percent-encode them,
	// causing slug mismatch. Fall back to block name for a stable ASCII slug.
	if ( /[^\x00-\x7F]/.test( baseSlug ) ) {
		baseSlug = blockName
			? cleanForSlug( blockName.replace( /^srfm\//, '' ) )
			: '';
	}

	let slug = baseSlug;
	let counter = 1;

	while ( existingSlugs.has( slug ) ) {
		slug = `${ baseSlug }-${ counter }`;
		counter++;
	}

	return slug;
};

// Tracks which slugs were auto-generated in this session and the label used.
// Stored on window so all webpack bundles (core + pro) share the same Map instance.
// Cleared on page reload. Enables re-derivation when the label changes.
if ( typeof window._srfmSlugAutoLabels === 'undefined' ) {
	window._srfmSlugAutoLabels = new Map();
}
const _slugAutoLabels = window._srfmSlugAutoLabels;

// Returns true when the block carries a slug attribute and is not excluded.
const isSlugEligible = ( block, withoutSlugBlocks ) =>
	! withoutSlugBlocks.includes( block.name ) &&
	Object.prototype.hasOwnProperty.call( block.attributes, 'slug' );

export const prepareBlockSlugs = ( updateBlockAttributes, srfmBlocks ) => {
	const blockSlugs = {};
	const existingSlugs = new Set();
	const withoutSlugBlocks = getWithoutSlugBlocks();

	// Pre-pass: seed existingSlugs with all slugs that will NOT be regenerated.
	const seedExisting = ( blocks ) => {
		for ( const block of blocks ) {
			if ( ! isSlugEligible( block, withoutSlugBlocks ) ) {
				continue;
			}
			const { slug, label, block_id } = block.attributes;
			const isAutoAndChanged =
				slug &&
				_slugAutoLabels.has( block_id ) &&
				_slugAutoLabels.get( block_id ) !== label;
			// Only add stable slugs (not ones about to be regenerated).
			if ( slug && ! isAutoAndChanged ) {
				existingSlugs.add( slug );
			}
			if (
				Array.isArray( block.innerBlocks ) &&
				block.innerBlocks.length > 0
			) {
				seedExisting( block.innerBlocks );
			}
		}
	};
	seedExisting( srfmBlocks );

	const processBlocks = ( blocks ) => {
		for ( const block of blocks ) {
			if ( ! isSlugEligible( block, withoutSlugBlocks ) ) {
				continue;
			}
			let { slug, label, block_id } = block.attributes;

			if ( ! slug ) {
				slug = generateSlug( label, existingSlugs, block.name );
				// Update the block attributes with the generated slug.
				updateBlockAttributes( block.clientId, { slug } );
				_slugAutoLabels.set( block_id, label );
			} else if (
				_slugAutoLabels.has( block_id ) &&
				_slugAutoLabels.get( block_id ) !== label
			) {
				// Auto-generated slug AND label has since changed: re-derive.
				slug = generateSlug( label, existingSlugs, block.name );
				updateBlockAttributes( block.clientId, { slug } );
				_slugAutoLabels.set( block_id, label );
			}
			// else: stable slug from a previous session → leave untouched.

			blockSlugs[ block_id ] = slug;
			existingSlugs.add( slug );

			if (
				Array.isArray( block.innerBlocks ) &&
				block.innerBlocks.length > 0
			) {
				processBlocks( block.innerBlocks );
			}
		}
	};

	processBlocks( srfmBlocks );

	return blockSlugs;
};

/**
 * Lock a block's slug by block_id so it is no longer subject to label-change re-derivation.
 *
 * Called when the user manually edits a slug via the SlugControl component.
 *
 * @param {string} blockId - The block_id attribute of the block to lock.
 * @since 2.7.1
 */
export const lockBlockSlugByBlockId = ( blockId ) => {
	_slugAutoLabels.delete( blockId );
};

/**
 * Lock a block's slug so it is no longer subject to label-change re-derivation.
 *
 * Called when the user picks a {form:slug} shortcode from the smart tag picker.
 * Deleting the block_id from _slugAutoLabels prevents prepareBlockSlugs from
 * regenerating the slug if the block's label changes later in the same session.
 *
 * @param {string} slug - The slug portion extracted from the {form:slug} shortcode.
 * @since 2.7.0
 */
export const lockBlockSlugBySlug = ( slug ) => {
	const { getBlocks } = select( 'core/block-editor' );

	const findBlock = ( blocks ) => {
		for ( const block of blocks ) {
			if ( block.attributes?.slug === slug ) {
				return block;
			}
			if ( block.innerBlocks?.length ) {
				const found = findBlock( block.innerBlocks );
				if ( found ) {
					return found;
				}
			}
		}
		return null;
	};

	const block = findBlock( getBlocks() );
	if ( block?.attributes?.block_id ) {
		_slugAutoLabels.delete( block.attributes.block_id );
	}
};

/**
 * Check if the given element is a valid React element.
 *
 * @param {Object} element - The element to check.
 * @return {boolean} Returns true if the element is a valid React element, otherwise returns false.
 */
export const isValidReactElement = ( element ) => {
	if ( ! element || typeof element !== 'object' ) {
		return false;
	}
	return Symbol.for( 'react.element' ) === element.$$typeof;
};

// Add the CSS properties to the root element.
export const addStyleInRoot = ( root, cssProperties ) => {
	if ( Object.keys( cssProperties ).length > 0 ) {
		for ( const [ key, objValue ] of Object.entries( cssProperties ) ) {
			root.style.setProperty( key, objValue );
		}
	}
};

// Constants for plugin action types
export const PLUGIN_ACTIONS = {
	ACTIVATE: 'sureforms_recommended_plugin_activate',
	INSTALL: 'sureforms_recommended_plugin_install',
};

// Get plugin button text
export const getPluginStatusText = ( plugin_data ) => {
	const statusTextMap = {
		Installed: srfm_admin.plugin_activate_text,
		Install: __( 'Install & Activate', 'sureforms' ),
		Activated: srfm_admin.plugin_activated_text,
	};

	return statusTextMap[ plugin_data.status ] || plugin_data.status;
};

// Get action type based on plugin status
export const getAction = ( status ) => {
	return status === 'Installed'
		? PLUGIN_ACTIONS.ACTIVATE
		: status === 'Activated'
			? ''
			: PLUGIN_ACTIONS.INSTALL;
};

// Helper function for API requests
export const performApiAction = async ( {
	url,
	formData,
	successCallback,
	errorCallback,
} ) => {
	try {
		const response = await apiFetch( {
			url,
			method: 'POST',
			body: formData,
		} );

		if ( response.success ) {
			successCallback( response );
		} else {
			errorCallback( response );
		}
	} catch ( error ) {
		console.error( 'API Error:', error );
		toast.error(
			__( 'Unable to complete action. Please try again.', 'sureforms' ),
			{
				duration: 5000,
			}
		);
	}
};

// Function to activate a plugin
export function activatePlugin( { plugin, event } ) {
	const formData = new window.FormData();
	formData.append( 'action', PLUGIN_ACTIONS.ACTIVATE );
	formData.append(
		'security',
		srfm_admin.sfPluginManagerNonce ?? srfm_admin.sf_plugin_manager_nonce
	);
	formData.append( 'init', plugin.path );
	formData.append( 'slug', plugin.slug );

	event.target.innerText = srfm_admin.plugin_activating_text;

	performApiAction( {
		url: srfm_admin.ajax_url,
		formData,
		successCallback: () => {
			if ( srfm_admin?.current_screen_id === 'sureforms_menu' ) {
				const button = event.target.closest?.( 'button' );
				if ( button ) {
					button.style.backgroundColor = '#F0FDF4';
				}
			}
			event.target.innerText = srfm_admin.plugin_activated_text;
		},
		errorCallback: () => {
			toast.error(
				__(
					'Plugin activation failed, Please try again later.',
					'sureforms'
				),
				{
					duration: 5000,
				}
			);
			event.target.innerText = srfm_admin.plugin_activate_text;
		},
	} );
}

/**
 * Install (when it is not there yet) and activate a recommended plugin,
 * resolving only once it is really active.
 *
 * Promise-based sibling of handlePluginActionTrigger, which reports progress by
 * writing into a button's innerText and reports install failure through
 * alert(). Onboarding can use neither: it has to await the result to decide
 * whether the wizard may advance, and a modal alert inside the wizard blocks
 * the step. Both read the same statuses, nonces and AJAX actions.
 *
 * @param {Object}   plugin     Plugin descriptor, as srfm_admin.integrations holds it.
 * @param {Function} onProgress Called with 'installing', then 'activating'.
 * @return {Promise<void>} Resolves once active; rejects with the server's message.
 */
export const installAndActivatePlugin = async (
	plugin,
	onProgress = () => {}
) => {
	// Already active: nothing to do, and activating again would error.
	if ( plugin?.status === 'Activated' ) {
		return;
	}

	const post = async ( formData ) => {
		const response = await apiFetch( {
			url: srfm_admin.ajax_url,
			method: 'POST',
			body: formData,
		} );

		// Both handlers answer 200 with success:false on refusal, so the
		// status code alone never tells us whether this worked.
		if ( ! response?.success ) {
			throw new Error(
				response?.data?.errorMessage || response?.data?.message || ''
			);
		}

		return response;
	};

	if ( getAction( plugin?.status ) === PLUGIN_ACTIONS.INSTALL ) {
		onProgress( 'installing' );

		const installData = new window.FormData();
		installData.append( 'action', PLUGIN_ACTIONS.INSTALL );
		installData.append( '_ajax_nonce', srfm_admin.plugin_installer_nonce );
		installData.append( 'slug', plugin.slug );
		await post( installData );
	}

	onProgress( 'activating' );

	const activateData = new window.FormData();
	activateData.append( 'action', PLUGIN_ACTIONS.ACTIVATE );
	activateData.append(
		'security',
		srfm_admin.sfPluginManagerNonce ?? srfm_admin.sf_plugin_manager_nonce
	);
	activateData.append( 'init', plugin.path );
	activateData.append( 'slug', plugin.slug );
	await post( activateData );
};

export function handlePluginActionTrigger( { plugin, event } ) {
	const action = getAction( plugin.status );
	if ( ! action ) {
		return;
	}

	const formData = new window.FormData();

	if ( action === PLUGIN_ACTIONS.INSTALL ) {
		formData.append( 'action', PLUGIN_ACTIONS.INSTALL );
		formData.append( '_ajax_nonce', srfm_admin.plugin_installer_nonce );
		formData.append( 'slug', plugin.slug );

		event.target.innerText = srfm_admin.plugin_installing_text;

		performApiAction( {
			url: srfm_admin.ajax_url,
			formData,
			successCallback: () => {
				event.target.innerText = srfm_admin.plugin_installed_text;
				activatePlugin( { plugin, event } );
			},
			errorCallback: () => {
				event.target.innerText = __( 'Install', 'sureforms' );
				alert(
					__(
						'Plugin Installation failed, Please try again later.',
						'sureforms'
					)
				);
			},
		} );
	} else if ( action === PLUGIN_ACTIONS.ACTIVATE ) {
		activatePlugin( { plugin, event } );
	}
}

/**
 * Sets a cookie with the specified name, value, and expiration days.
 *
 * @param {string} name  - The name of the cookie.
 * @param {string} value - The value of the cookie.
 * @param {number} days  - The number of days until the cookie expires.
 */
export function setCookie( name, value, days ) {
	const date = new Date();
	const additionalDuration = days * 24 * 60 * 60 * 1000;
	date.setTime( date.getTime() + additionalDuration );
	document.cookie = `${ name }=${ value }; expires=${ date.toUTCString() }; path=/`;
}

/**
 * Retrieves the value of a cookie by its name.
 *
 * @param {string} name - The name of the cookie to retrieve.
 * @return {string|null} - The value of the cookie, or null if not found.
 */
export function getCookie( name ) {
	const value = `; ${ document.cookie }`;
	const parts = value.split( `; ${ name }=` );
	return parts.length === 2 ? parts.pop().split( ';' ).shift() : null;
}

// Remove the CSS properties from the root element.
export const removeStylesFromRoot = ( root, cssProperties ) => {
	if ( Object.keys( cssProperties ).length > 0 ) {
		for ( const [ key ] of Object.entries( cssProperties ) ) {
			root.style.removeProperty( key );
		}
	}
};

// Get the advanced gradient css styles.
export const getGradientCSS = (
	type = 'linear',
	color1 = '#FFC9B2',
	color2 = '#C7CBFF',
	loc1 = 0,
	loc2 = 100,
	angle = 90
) => {
	if ( type === 'radial' ) {
		return `radial-gradient(${ color1 } ${ loc1 }%, ${ color2 } ${ loc2 }% )`;
	}
	return `linear-gradient( ${ angle }deg, ${ color1 } ${ loc1 }%, ${ color2 } ${ loc2 }%)`;
};

/**
 * Sets default values for form attributes in the post meta object.
 *
 * This helper function iterates over the provided `formAttributes` object and checks
 * if each attribute key is present in the `postMeta` object. If a key is missing,
 * it assigns the corresponding default value from `formAttributes` to `postMeta`.
 *
 * @param {Object} formAttributes - An object containing form attribute definitions,
 *                                where each key maps to an object that includes a `default` property.
 * @param {Object} postMeta       - The metadata object to be updated with default values
 *                                for any missing attributes.
 */
export const setDefaultFormAttributes = ( formAttributes, postMeta ) => {
	if ( ! formAttributes ) {
		return;
	}
	Object.keys( formAttributes ).forEach( ( key ) => {
		if ( ! ( key in postMeta ) ) {
			postMeta[ key ] = formAttributes[ key ].default;
		}
	} );
};

/**
 * Dispatches a custom event responsible for displaying the error message.
 *
 * @param {Object} args
 */
export const showErrorMessage = ( args ) => {
	if ( ! args ) {
		return;
	}
	const { form, message = '', position = 'footer' } = args;

	const errorEvent = new CustomEvent( 'srfm_show_common_form_error', {
		detail: {
			form,
			message,
			position,
		},
	} );

	document.dispatchEvent( errorEvent );
};

/**
 * Search WordPress pages for async dropdowns.
 *
 * @param {Object}        [options={}]              Search options.
 * @param {string}        [options.search='']       Search keyword.
 * @param {number}        [options.page=1]          Current page.
 * @param {number}        [options.perPage=20]      Items per page.
 * @param {string}        [options.selectedUrl='']  Selected page URL to ensure it's available in options.
 * @param {Array<string>} [options.selectedUrls=[]] Multiple selected page URLs to ensure availability.
 * @return {Promise<{items:Array<{label:string,value:string}>, pagination:{page:number, per_page:number, has_more:boolean}}>} A page options result object with pagination metadata.
 */
export const searchWordPressPages = async ( options = {} ) => {
	const {
		search = '',
		page = 1,
		perPage = 20,
		selectedUrl = '',
		selectedUrls = [],
		signal = null,
	} = options;

	const queryArgs = {
		search,
		page,
		per_page: perPage,
	};

	if ( selectedUrl ) {
		queryArgs.selected_url = selectedUrl;
	}

	if ( Array.isArray( selectedUrls ) && selectedUrls.length > 0 ) {
		queryArgs.selected_urls = selectedUrls.join( ',' );
	}

	const path = addQueryArgs( '/sureforms/v1/pages/search', queryArgs );
	const fetchOptions = { path, method: 'GET' };
	if ( signal ) {
		fetchOptions.signal = signal;
	}
	const response = await apiFetch( fetchOptions );
	const items = Array.isArray( response?.items ) ? response.items : [];

	return {
		items: items.map( ( item ) => ( {
			label: item?.label || '',
			value: item?.value || '',
		} ) ),
		pagination: {
			page: response?.pagination?.page || page,
			per_page: response?.pagination?.per_page || perPage,
			has_more: !! response?.pagination?.has_more,
		},
	};
};

/**
 * Fetch WordPress pages and set dropdown options.
 *
 * @param {Function} setPageOptions Function to update page options state.
 * @param {Object}   [options={}]   Search options.
 * @return {Promise<{items:Array<{label:string,value:string}>, pagination:{page:number, per_page:number, has_more:boolean}}>} A page options result object with pagination metadata.
 */
export const getWordPressPages = async ( setPageOptions, options = {} ) => {
	try {
		const result = await searchWordPressPages( options );

		if ( 'function' === typeof setPageOptions ) {
			setPageOptions( result.items );
		}

		return result;
	} catch ( error ) {
		// An aborted request was superseded by a newer one, which owns the options.
		if (
			! options?.signal?.aborted &&
			'function' === typeof setPageOptions
		) {
			setPageOptions( [] );
		}
		return {
			items: [],
			pagination: {
				page: options?.page || 1,
				per_page: options?.perPage || 20,
				has_more: false,
			},
		};
	}
};

/**
 * Converts a JSON-encoded string to an object if valid, otherwise returns null.
 *
 * @param {string} obj - The JSON-encoded string to decode.
 * @return {Object|null} The decoded object value for the given key, or null if invalid JSON or key not found.
 */
export const decodeJson = ( obj ) => {
	if ( ! obj ) {
		return null;
	}

	try {
		const decoded = JSON.parse( obj );
		if ( decoded && typeof decoded === 'object' ) {
			return decoded;
		}
	} catch ( e ) {
		console.warn( 'SRFM message: Invalid JSON string:', obj, e );
	}
	return null;
};

/**
 * * Creates a deep copy of an array or object using JSON serialization.
 *
 * @param {Array|Object} arrayOrObject - The array or object to copy.
 * @return {Array|Object} - A deep copy of the input array or object.
 */
export const deepCopy = ( arrayOrObject ) => {
	return JSON.parse( JSON.stringify( arrayOrObject, null, 2 ) );
};

/**
 * Formats date and time into short and full formats to display.
 * @param {number | string} dateString     - The date string timestamp to format.
 * @param {boolean}         submissionInfo - Whether to format for submission info.
 * @return {Object} An object containing shortFormat and fullFormat strings.
 */
export const formatDateTime = ( dateString, submissionInfo = false ) => {
	const options = {
		month: 'short',
		day: 'numeric',
		hour: 'numeric',
		minute: '2-digit',
		hour12: true,
	};
	if ( submissionInfo ) {
		if ( ! dateString ) {
			return '-';
		}

		try {
			const date = new Date( dateString.replace( ' ', 'T' ) );
			return date.toLocaleString( 'en-US', options );
		} catch ( error ) {
			return dateString;
		}
	}
	const date = new Date( dateString );

	// Short format for display: Nov 7, 10:20 AM
	const shortFormat = date.toLocaleString( 'en-US', options );

	// Full format for tooltip: Nov 7, 2025, 10:20 AM
	const fullFormat = date.toLocaleString( 'en-US', {
		year: 'numeric',
		month: 'short',
		day: 'numeric',
		hour: 'numeric',
		minute: '2-digit',
		hour12: true,
	} );

	return { shortFormat, fullFormat };
};

/**
 * Internal dependencies
 */
export function useShouldIframe() {
	const isGutenbergPlugin = window.globalThis.IS_GUTENBERG_PLUGIN
		? true
		: false;

	return useSelect( ( _select ) => {
		const { getEditorSettings, getCurrentPostType, getDeviceType } =
			_select( editorStore );

		// Only consider core and SureForms blocks for the apiVersion check —
		// third-party plugins (e.g. ThirstyAffiliates' ta/image at apiVersion
		// 1) globally register legacy blocks that would otherwise flip this
		// heuristic and force a non-iframe path, breaking the editor because
		// WP itself still iframes the form editor canvas.
		const relevantBlocks = _select( blocksStore )
			.getBlockTypes()
			.filter(
				( type ) =>
					type.name?.startsWith( 'srfm/' ) ||
					type.name?.startsWith( 'core/' )
			);

		return (
			// If the theme is block based and the Gutenberg plugin is active,
			// we ALWAYS use the iframe for consistency across the post and site
			// editor.
			( isGutenbergPlugin &&
				getEditorSettings().__unstableIsBlockBasedTheme ) ||
			// We also still want to iframe all the special
			// editor features and modes such as device previews, zoom out, and
			// template/pattern editing.
			getDeviceType() !== 'Desktop' ||
			[ 'wp_template', 'wp_block' ].includes( getCurrentPostType() ) ||
			// Finally, still iframe the editor if all blocks are v3 (which means
			// they are marked as iframe-compatible). Guard against the empty
			// case — `[].every()` returns true vacuously and would force the
			// iframe path before any blocks have registered.
			( relevantBlocks.length > 0 &&
				relevantBlocks.every( ( type ) => type.apiVersion >= 3 ) )
		);
	}, [] );
}

/**
 * Free emails a new SureContact account comes with, as localized by the
 * server (Status::get_offer()); 0 hides the offer.
 *
 * @since 2.12.9
 * @return {number} Free emails.
 */
export const getFreeEmails = () =>
	Math.max(
		0,
		Number( window.srfm_admin?.email_delivery_offer?.free_emails ?? 0 ) || 0
	);
