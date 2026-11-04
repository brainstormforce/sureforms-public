import { __ } from '@wordpress/i18n';
import { createPortal } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Badge, Button, Dialog, Text, Title } from '@bsf/force-ui';
import {
	Calculator,
	ExternalLink,
	GitBranch,
	MessagesSquare,
	PartyPopper,
	Plug,
	Save,
	Signature,
	Star,
} from 'lucide-react';
import { useDialogRoot } from '@Admin/components/share-form/utils';

// What Premium adds, in the words an owner would search for.
const PREMIUM_FEATURES = [
	[
		GitBranch,
		__( 'Conditional logic', 'sureforms' ),
		__( 'Show fields only when they matter.', 'sureforms' ),
	],
	[
		MessagesSquare,
		__( 'Conversational forms', 'sureforms' ),
		__( 'One question at a time, like a chat.', 'sureforms' ),
	],
	[
		Calculator,
		__( 'Calculations', 'sureforms' ),
		__( 'Totals, quotes and scores, worked out live.', 'sureforms' ),
	],
	[
		Signature,
		__( 'Uploads and signatures', 'sureforms' ),
		__( 'Collect files and sign-offs in the form.', 'sureforms' ),
	],
	[
		Save,
		__( 'Save and resume', 'sureforms' ),
		__( 'Visitors finish long forms later.', 'sureforms' ),
	],
	[
		Plug,
		__( 'Integrations', 'sureforms' ),
		__( 'Send responses to your CRM and email tools.', 'sureforms' ),
	],
];

/**
 * Record what the owner did here (Get_Started::PRAISE_ACTIONS). Sent only
 * when the site allows usage tracking.
 *
 * @param {string} praise  review or upgrade.
 * @param {number} form_id Form ID.
 */
const trackPraise = ( praise, form_id ) =>
	apiFetch( {
		path: '/sureforms/v1/get-started/praise',
		method: 'POST',
		data: { praise, form_id },
	} ).catch( () => {} );

/**
 * After an "Easy" answer: congratulations, a 5-star review ask, and what
 * Premium adds when it is not installed.
 *
 * @param {Object}   props            Props.
 * @param {number}   props.formId     Form ID.
 * @param {string}   props.reviewUrl  WordPress.org review page.
 * @param {string}   props.pricingUrl Premium page, or '' to leave it out.
 * @param {Function} props.onClose    Close.
 */
const PraiseDialog = ( { formId, reviewUrl, pricingUrl, onClose } ) => {
	const root = useDialogRoot();
	if ( ! root ) {
		return null;
	}

	return createPortal(
		<Dialog
			design="simple"
			exitOnEsc
			scrollLock
			open
			setOpen={ ( isOpen ) => ! isOpen && onClose() }
			className="z-999999"
		>
			<Dialog.Backdrop />
			<Dialog.Panel className="gap-0 w-[min(600px,calc(100vw-32px))]">
				<Dialog.Header>
					<div className="flex items-start justify-between gap-2">
						<div className="flex items-center gap-3">
							<span className="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-background-50 text-brand-800">
								<PartyPopper className="size-5" aria-hidden="true" />
							</span>
							<Dialog.Title>
								{ __( 'Congratulations, your form is live!', 'sureforms' ) }
							</Dialog.Title>
						</div>
						<Dialog.CloseButton onClick={ onClose } />
					</div>
					<Dialog.Description>
						{ __(
							'You created and published your form. Visitors can start sending responses.',
							'sureforms'
						) }
					</Dialog.Description>
				</Dialog.Header>

				<Dialog.Body className="mt-3 space-y-3">
					<div className="flex flex-col gap-3 rounded-lg border border-solid border-border-subtle bg-background-secondary p-4 sm:flex-row sm:items-center sm:justify-between">
						<div className="flex flex-col gap-1">
							<div
								className="flex gap-0.5 text-[#F5A623]"
								role="img"
								aria-label={ __( '5 stars', 'sureforms' ) }
							>
								{ [ 1, 2, 3, 4, 5 ].map( ( n ) => (
									<Star
										key={ n }
										className="size-4 fill-current"
										aria-hidden="true"
									/>
								) ) }
							</div>
							<Text size={ 14 } weight={ 600 } color="primary">
								{ __( 'Enjoying SureForms?', 'sureforms' ) }
							</Text>
							<Text size={ 12 } color="secondary">
								{ __(
									'A 5-star review on WordPress.org helps other site owners find it. It takes a minute.',
									'sureforms'
								) }
							</Text>
						</div>
						<Button
							size="sm"
							variant="primary"
							tag="a"
							href={ reviewUrl }
							target="_blank"
							rel="noopener noreferrer"
							icon={ <ExternalLink aria-hidden="true" /> }
							iconPosition="right"
							className="shrink-0 self-start no-underline hover:no-underline focus:no-underline sm:self-center"
							onClick={ () => trackPraise( 'review', formId ) }
						>
							{ __( 'Rate us 5 stars', 'sureforms' ) }
						</Button>
					</div>

					{ pricingUrl && (
						<div className="flex flex-col gap-3 rounded-lg border border-solid border-brand-200 bg-gradient-to-br from-brand-background-50 to-background-primary p-4">
							<div className="flex flex-col gap-1">
								<Badge
									size="xs"
									type="pill"
									variant="blue"
									label={ __( 'SureForms Premium', 'sureforms' ) }
									className="w-fit"
								/>
								<Title
									tag="h3"
									size="xs"
									title={ __( 'Do more with your next form', 'sureforms' ) }
								/>
							</div>
							<ul className="m-0 grid list-none grid-cols-1 gap-3 p-0 sm:grid-cols-2">
								{ PREMIUM_FEATURES.map( ( [ Icon, name, line ] ) => (
									<li key={ name } className="m-0 flex items-start gap-2">
										<span className="flex size-7 shrink-0 items-center justify-center rounded-md bg-background-primary text-brand-800 shadow-sm">
											<Icon className="size-4" aria-hidden="true" />
										</span>
										<span className="flex flex-col">
											<Text size={ 14 } weight={ 500 } color="primary">
												{ name }
											</Text>
											<Text size={ 12 } color="secondary">
												{ line }
											</Text>
										</span>
									</li>
								) ) }
							</ul>
							<Button
								size="sm"
								variant="outline"
								tag="a"
								href={ pricingUrl }
								target="_blank"
								rel="noopener noreferrer"
								icon={ <ExternalLink aria-hidden="true" /> }
								iconPosition="right"
								className="self-start no-underline hover:no-underline focus:no-underline"
								onClick={ () => trackPraise( 'upgrade', formId ) }
							>
								{ __( 'See Premium features', 'sureforms' ) }
							</Button>
						</div>
					) }
				</Dialog.Body>

				<Dialog.Footer>
					<Button variant="outline" onClick={ onClose }>
						{ __( 'Close', 'sureforms' ) }
					</Button>
				</Dialog.Footer>
			</Dialog.Panel>
		</Dialog>,
		root
	);
};

export default PraiseDialog;
