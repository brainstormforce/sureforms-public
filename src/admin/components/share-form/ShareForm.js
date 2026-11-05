import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useCopyToClipboard } from '@wordpress/compose';
import { Button, Input, Switch, Text } from '@bsf/force-ui';
import { Check, Copy, ExternalLink, FilePlus, Files } from 'lucide-react';
import AddToPageDialog from './AddToPageDialog';
import { formShortcode, trackShare } from './utils';

/**
 * Copies a text, then says so for a moment. Works on http sites too, where
 * the browser's clipboard API is missing.
 *
 * @param {Object}   props        Props.
 * @param {string}   props.text   What to copy.
 * @param {string}   props.label  Button text.
 * @param {Function} props.onCopy Called after copying.
 */
const CopyButton = ( { text, label, onCopy = () => {} } ) => {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( text, () => {
		setCopied( true );
		onCopy();
		setTimeout( () => setCopied( false ), 2000 );
	} );
	return (
		<Button
			ref={ ref }
			size="sm"
			variant="outline"
			icon={ copied ? <Check aria-hidden="true" /> : <Copy aria-hidden="true" /> }
			className="shrink-0"
		>
			{ copied ? __( 'Copied', 'sureforms' ) : label }
		</Button>
	);
};

/**
 * One way to share, with its title and help.
 *
 * @param {Object}      props          Props.
 * @param {string}      props.title    Title.
 * @param {string}      props.text     Help.
 * @param {JSX.Element} props.children Its controls.
 */
const Way = ( { title, text, children } ) => (
	<div className="flex flex-col gap-2 py-3 first:pt-0 last:pb-0 border-0 border-t border-solid border-border-subtle first:border-t-0">
		{ title && (
			<div className="flex flex-col gap-0.5">
				<Text size={ 14 } weight={ 600 } color="primary">
					{ title }
				</Text>
				{ text && (
					<Text size={ 12 } color="secondary">
						{ text }
					</Text>
				) }
			</div>
		) }
		{ children }
	</div>
);

/**
 * The ways to put a published form in front of visitors: its own Instant
 * Form page, a page of the site, or a shortcode. Each is tracked
 * (Analytics::track_share_action).
 *
 * @since x.x.x
 * @param {Object}   props                 Props.
 * @param {number}   props.formId          Form ID.
 * @param {string}   props.formTitle       Form title.
 * @param {string}   props.url             The form's own link.
 * @param {boolean}  props.instant         Whether Instant Form is on.
 * @param {Function} props.onToggleInstant Switches Instant Form; returns a promise.
 * @param {string}   props.surface         editor or dashboard.
 * @param {Object}   props.embeddedOn      { title, url } of a page the form is on.
 * @param {Function} props.onCustomize     Opens the Instant Form design settings.
 */
const ShareForm = ( {
	formId,
	formTitle,
	url,
	instant,
	onToggleInstant,
	surface,
	embeddedOn,
	onCustomize,
} ) => {
	const [ switching, setSwitching ] = useState( false );
	const [ pageDialog, setPageDialog ] = useState( '' );
	// The page just made or opened from here, shown until the next reload.
	const [ addedTo, setAddedTo ] = useState( null );

	const toggle = ( enabled ) => {
		setSwitching( true );
		Promise.resolve( onToggleInstant( enabled ) ).finally( () =>
			setSwitching( false )
		);
	};

	let pageText = __(
		'Show it inside one of your pages, where visitors already are.',
		'sureforms'
	);
	if ( addedTo ) {
		pageText = __(
			'The page opened in a new tab. Update or publish it there to show the form.',
			'sureforms'
		);
	} else if ( embeddedOn?.title ) {
		pageText = sprintf(
			/* translators: %s: page title. */
			__( 'It is on %s. Add it to another page too.', 'sureforms' ),
			embeddedOn.title
		);
	}

	return (
		<div className="flex flex-col">
			<Way>
				<Switch
					size="sm"
					value={ !! instant }
					disabled={ switching }
					onChange={ toggle }
					label={ {
						heading: __( 'Instant Form', 'sureforms' ),
						description: __(
							'Your form on its own page, with no page or theme needed. Share the link anywhere.',
							'sureforms'
						),
					} }
				/>
				{ instant && url && (
					<>
						<div className="flex items-center gap-2">
							<div className="min-w-0 flex-1">
								<Input
									size="sm"
									value={ url }
									readOnly
									aria-label={ __( 'Instant Form link', 'sureforms' ) }
									className="w-full"
									onChange={ () => {} }
								/>
							</div>
							<CopyButton
								text={ url }
								label={ __( 'Copy', 'sureforms' ) }
								onCopy={ () => trackShare( 'link_copied', surface ) }
							/>
						</div>
						<div className="flex flex-wrap items-center gap-x-4 gap-y-1">
							<Button
								tag="a"
								href={ url }
								target="_blank"
								rel="noopener noreferrer"
								size="sm"
								variant="link"
								icon={ <ExternalLink aria-hidden="true" /> }
								iconPosition="right"
								className="no-underline hover:no-underline focus:no-underline"
								onClick={ () => trackShare( 'live_viewed', surface ) }
							>
								{ __( 'View live form', 'sureforms' ) }
							</Button>
							{ onCustomize && (
								<Button
									size="sm"
									variant="link"
									className="text-text-secondary no-underline hover:no-underline"
									onClick={ onCustomize }
								>
									{ __( 'Customize its look', 'sureforms' ) }
								</Button>
							) }
						</div>
					</>
				) }
			</Way>

			<Way title={ __( 'Add to a page', 'sureforms' ) } text={ pageText }>
				<div className="flex flex-wrap gap-2">
					<Button
						size="sm"
						variant="outline"
						icon={ <FilePlus aria-hidden="true" /> }
						onClick={ () => setPageDialog( 'new' ) }
					>
						{ __( 'New page', 'sureforms' ) }
					</Button>
					<Button
						size="sm"
						variant="outline"
						icon={ <Files aria-hidden="true" /> }
						onClick={ () => setPageDialog( 'existing' ) }
					>
						{ __( 'Existing page', 'sureforms' ) }
					</Button>
				</div>
			</Way>

			<Way
				title={ __( 'Shortcode', 'sureforms' ) }
				text={ __( 'For page builders and classic pages.', 'sureforms' ) }
			>
				<div className="flex items-center gap-2">
					<div className="min-w-0 flex-1">
						<Input
							size="sm"
							value={ formShortcode( formId ) }
							readOnly
							aria-label={ __( 'Form shortcode', 'sureforms' ) }
							className="w-full"
							onChange={ () => {} }
						/>
					</div>
					<CopyButton
						text={ formShortcode( formId ) }
						label={ __( 'Copy', 'sureforms' ) }
						onCopy={ () => trackShare( 'shortcode_copied', surface ) }
					/>
				</div>
			</Way>

			{ pageDialog && (
				<AddToPageDialog
					mode={ pageDialog }
					formId={ formId }
					formTitle={ formTitle }
					surface={ surface }
					onClose={ () => setPageDialog( '' ) }
					onAdded={ setAddedTo }
				/>
			) }
		</div>
	);
};

export default ShareForm;
