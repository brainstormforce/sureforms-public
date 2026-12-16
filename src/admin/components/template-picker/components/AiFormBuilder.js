import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useState, useEffect } from '@wordpress/element';
import {
	handleAddNewPost,
	initiateAuth,
	cn,
	addQueryParam,
} from '@Utils/Helpers';
import Header from './Header.js';
import LimitReachedPopup from './LimitReachedPopup.js';
import ErrorPopup from './ErrorPopup.js';
import { AuthErrorPopup } from './AuthErrorPopup.js';
import { applyFilters } from '@wordpress/hooks';
import { Container, Toaster } from '@bsf/force-ui';
import AiFormBuilderForm from '../ai-form-builder-components/AiFormBuilderForm.js';
import AiFormProgressPage from '../ai-form-builder-components/AiFormProgressPage.js';
import useOpenTemplateLibrary from '../use-open-template-library.js';
import {
	getStartChoice,
	reloadAddNewForm,
	trackStartStep,
} from '@Utils/form-start';

const AiFormBuilder = () => {
	const [ message, setMessage ] = useState(
		__( 'Connecting to AI service', 'sureforms' )
	);
	const [ percentBuild, setPercentBuild ] = useState( 0 );
	const [ formCreationErr, setFormCreationErr ] = useState( '' );
	const [ errNeedsReconnect, setErrNeedsReconnect ] = useState( false );
	const [ showAuthErrorPopup, setShowAuthErrorPopup ] = useState( false );

	const handleFormCreationError = ( errorMessage ) => {
		trackStartStep( 'ai_error' );
		setFormCreationErr(
			errorMessage ||
				__( 'Something went wrong. Please try again.', 'sureforms' )
		);
		setIsBuildingForm( false );
		setPercentBuild( 0 );
	};

	const resetFormCreationError = () => {
		setFormCreationErr( '' );
		setPercentBuild( 0 );
	};
	const [ formTypeObj, setFormTypeObj ] = useState( {} );
	const [ formType, setFormType ] = useState( 'simple' );

	const [ showCreditDetailsPopup, setShowCreditDetailsPopup ] = useState(
		localStorage.getItem( 'srfm_ai_banner_closed' ) !== 'true'
	);

	const urlParams = new URLSearchParams( window.location.search );
	const accessKey = urlParams.get( 'access_key' );
	const dashboardPromptFromWidget = (
		urlParams.get( 'srfm_ai_dashboard_prompt' ) || ''
	).trim();
	// Typed in for the visitor to send, e.g. a template library search that
	// found nothing. Unlike the dashboard widget's prompt, it never generates
	// on its own: that would spend a credit.
	const [ prefillPrompt ] = useState( () =>
		( urlParams.get( 'srfm_ai_prompt' ) || '' ).trim()
	);
	const [ initialPromptFromWidget ] = useState( dashboardPromptFromWidget );
	const [ hasHandledWidgetPrompt, setHasHandledWidgetPrompt ] =
		useState( false );
	const [ isBuildingForm, setIsBuildingForm ] = useState(
		Boolean( dashboardPromptFromWidget )
	);

	const isRTL = srfm_admin?.is_rtl;
	const toasterPosition = isRTL ? 'bottom-left' : 'bottom-right';

	// Templates still work when AI generations run out, so the limit popup
	// offers the template library instead.
	const isAiLimited =
		srfm_admin?.srfm_ai_usage_details?.remaining === 0 ||
		Boolean( srfm_admin?.srfm_ai_usage_details?.code );
	const openTemplateLibrary = useOpenTemplateLibrary();
	const openTemplatesInstead =
		srfm_admin?.form_templates?.length > 0
			? openTemplateLibrary
			: undefined;

	const handleCreateAiForm = async (
		userCommand,
		previousMessages,
		useSystemMessage,
		starterInfo = {}
	) => {
		// Check if the user has permission to create posts.
		if ( '1' !== srfm_admin.capability ) {
			handleFormCreationError(
				__( 'You do not have permission to create forms.', 'sureforms' )
			);
			return;
		}

		// Prepare the data to be sent to the API.
		const messageArray =
			previousMessages?.map( ( chat ) => ( {
				role: chat.role,
				content: chat.message,
			} ) ) || [];
		messageArray.push( { role: 'user', content: userCommand } );
		const postData = {
			message_array: messageArray,
			use_system_message: useSystemMessage,
			is_conversional: formTypeObj?.isConversationalForm,
			form_type: formType,
		};

		trackStartStep( 'ai_generate' );
		setErrNeedsReconnect( false );
		setIsBuildingForm( true );
		setPercentBuild( 50 );
		setMessage( __( 'Generating fields', 'sureforms' ) );

		let response;
		try {
			response = await apiFetch( {
				path: 'sureforms/v1/generate-form',
				method: 'POST',
				data: postData,
			} );
		} catch ( error ) {
			console.error( 'Error generating AI form:', error );
			handleFormCreationError(
				error?.message ||
					__(
						'Unable to reach the SureForms AI service. Please check your connection and try again.',
						'sureforms'
					)
			);
			return;
		}

		if ( ! response ) {
			handleFormCreationError(
				__(
					'The AI service did not return a response. Please try again.',
					'sureforms'
				)
			);
			return;
		}

		setMessage( __( 'Finalizing your form', 'sureforms' ) );
		setPercentBuild( 75 );

		if ( response?.success === false ) {
			setErrNeedsReconnect(
				'reconnect_required' === response?.data?.code
			);
			handleFormCreationError(
				response?.data?.message ||
					response?.message ||
					__(
						'Form generation failed. Please try again.',
						'sureforms'
					)
			);
			return;
		}

		const content = response?.data;

		if ( ! content ) {
			handleFormCreationError(
				__(
					'The AI response was empty. Please refine your prompt and try again.',
					'sureforms'
				)
			);
			return;
		}

		let postContent;
		try {
			postContent = await apiFetch( {
				path: 'sureforms/v1/map-fields',
				method: 'POST',
				data: {
					form_data: content,
					is_conversional: formTypeObj?.isConversationalForm,
				},
			} );
		} catch ( error ) {
			console.error( 'Error mapping AI form fields:', error );
			handleFormCreationError(
				error?.message ||
					__(
						'Unable to build form fields from the AI response.',
						'sureforms'
					)
			);
			return;
		}

		// field-mapping returns a WP_Error serialised as { code, message } on failure.
		if (
			postContent &&
			typeof postContent === 'object' &&
			postContent.code
		) {
			handleFormCreationError(
				postContent.message ||
					__(
						'Unable to build form fields from the AI response.',
						'sureforms'
					)
			);
			return;
		}

		if ( ! postContent ) {
			handleFormCreationError(
				__(
					'Unable to build form fields from the AI response.',
					'sureforms'
				)
			);
			return;
		}

		setMessage( __( 'Opening form editor', 'sureforms' ) );
		setPercentBuild( 100 );
		const formTitle = content?.form?.formTitle;
		const metasToUpdate = applyFilters(
			'srfm.aiFormScreen.metasToUpdate',
			{},
			formTypeObj,
			content
		);
		handleAddNewPost(
			postContent,
			formTitle,
			metasToUpdate,
			formTypeObj?.isConversationalForm,
			formType,
			handleFormCreationError,
			{
				ai_starter: starterInfo?.starterId || '',
				ai_starter_edited: Boolean( starterInfo?.starterEdited ),
				start_choice: getStartChoice(),
			}
		);
	};

	const handleAccessKey = async () => {
		// if access key is present, handle it by decrypting it and redirecting to form builder
		const response = await apiFetch( {
			path: '/sureforms/v1/handle-access-key',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': srfm_admin.template_picker_nonce,
			},
			method: 'POST',
			body: JSON.stringify( {
				accessKey,
			} ),
		} );

		if ( response?.success ) {
			reloadAddNewForm(
				srfm_admin.site_url + `/wp-admin/admin.php?page=add-new-form&view=ai`
			);
		} else {
			setShowAuthErrorPopup( true );
			console.error( 'Error handling access key: ', response.message );
		}
	};

	// Handle access key on component mount
	useEffect( () => {
		if ( accessKey ) {
			handleAccessKey();
		}
	}, [ accessKey ] );

	const type = srfm_admin?.srfm_ai_usage_details?.type;
	const formCreationleft = srfm_admin?.srfm_ai_usage_details?.remaining ?? 0;
	const errorCode = srfm_admin?.srfm_ai_usage_details?.code;
	const resetAt = srfm_admin?.srfm_ai_usage_details?.resetAt;

	useEffect( () => {
		if ( ! prefillPrompt ) {
			return;
		}
		const url = new URL( window.location.href );
		url.searchParams.delete( 'srfm_ai_prompt' );
		window.history.replaceState( window.history.state, '', url.toString() );
	}, [ prefillPrompt ] );

	useEffect( () => {
		if ( ! initialPromptFromWidget || hasHandledWidgetPrompt ) {
			return;
		}

		setHasHandledWidgetPrompt( true );

		const normalizedUrl = new URL( window.location.href );
		normalizedUrl.searchParams.delete( 'srfm_ai_dashboard_prompt' );
		window.history.replaceState( {}, '', normalizedUrl.toString() );

		const shouldProceedWithGeneration =
			formCreationleft > 0 && ! errorCode && ! accessKey;

		if ( shouldProceedWithGeneration ) {
			handleCreateAiForm( initialPromptFromWidget, [], true );
			setIsBuildingForm( true );
			return;
		}

		setIsBuildingForm( false );
		// Fires once for the dashboard widget prompt with the default form type. handleCreateAiForm
		// is intentionally omitted — adding it (a new ref each render) would risk re-triggering
		// generation.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [
		accessKey,
		errorCode,
		formCreationleft,
		hasHandledWidgetPrompt,
		initialPromptFromWidget,
	] );

	const isRegistered =
		srfm_admin?.srfm_ai_usage_details?.type === 'registered';
	const finalFormCreationCountRemaining =
		isRegistered && formCreationleft > 20 ? 20 : formCreationleft;

	const features = [
		__( 'Create Unlimited Forms with AI', 'sureforms' ),
		__( 'Add Advanced Field Types', 'sureforms' ),
		__( 'Create Calculators, Surveys, etc.', 'sureforms' ),
		__( 'Design Multistep Forms', 'sureforms' ),
		__( 'Send Form Entries to Your CRM or Any App', 'sureforms' ),
	];

	const getLimitReachedPopup = () => {
		// shows when the user has encountered an error.
		if ( errorCode ) {
			// The credits service rejected the stored account: reconnecting is the fix.
			const needsReconnect = 'reconnect_required' === errorCode;
			return (
				<LimitReachedPopup
					onUseTemplate={ openTemplatesInstead }
					title={ srfm_admin?.srfm_ai_usage_details?.title }
					paraOne={ srfm_admin?.srfm_ai_usage_details?.message }
					buttonText={
						needsReconnect
							? __( 'Reconnect', 'sureforms' )
							: __( 'Try Again', 'sureforms' )
					}
					onclick={
						needsReconnect
							? initiateAuth
							: () =>
								reloadAddNewForm(
									srfm_admin.site_url +
											'/wp-admin/admin.php?page=add-new-form&view=ai'
								)
					}
				/>
			);
		}

		// Check if the user has a premium plan and not activated the license
		const deactivatedLicense =
			srfm_admin?.is_pro_active && ! srfm_admin?.is_pro_license_active;

		//When pro limit is consumed with deactivated license
		if (
			srfm_admin?.is_pro_active &&
			! srfm_admin?.is_pro_license_active &&
			formCreationleft === 0
		) {
			return (
				<LimitReachedPopup
					onUseTemplate={ openTemplatesInstead }
					deactivatedLicense={ deactivatedLicense }
				/>
			);
		}

		// When pro limit is consumed
		if (
			type === 'subscribed' &&
			srfm_admin?.is_pro_active &&
			srfm_admin?.is_pro_license_active &&
			formCreationleft === 0 &&
			resetAt &&
			resetAt > Date.now() / 1000
		) {
			return (
				<LimitReachedPopup
					onUseTemplate={ openTemplatesInstead }
					title={ __( 'Form Generation Limit Reached', 'sureforms' ) }
					paraTitle={ __(
						"You've reached your daily generation limit.",
						'sureforms'
					) }
					paraOne={ __(
						"You've reached your daily limit for AI form generations.",
						'sureforms'
					) }
					paraTwo={ sprintf(
						/* translators: %s: reset time */
						__( 'Please try again after %s.', 'sureforms' ),
						new Date( resetAt * 1000 ).toLocaleString()
					) }
					buttonText={ __( 'Try Again', 'sureforms' ) }
					onclick={ () =>
						reloadAddNewForm(
							srfm_admin.site_url +
								'/wp-admin/admin.php?page=add-new-form&view=ai'
						)
					}
				/>
			);
		}

		// When registered limit is consumed
		if ( type === 'registered' && formCreationleft === 0 ) {
			return (
				<LimitReachedPopup
					onUseTemplate={ openTemplatesInstead }
					paraOne={ __(
						'You have reached the maximum number of form generations in your Free Plan. SureForms Premium allows:',
						'sureforms'
					) }
					paraTitle={ sprintf(
						/* translators: %s: form creation count */
						__( '%s AI Generations Left.', 'sureforms' ),
						finalFormCreationCountRemaining
					) }
					buttonText={ __( 'Upgrade Now', 'sureforms' ) }
					onclick={ () => {
						window.open(
							addQueryParam(
								srfm_admin?.pricing_page_url,
								'limit-reached-popup-cta'
							),
							'_blank',
							'noreferrer'
						);
					} }
					title={ __( 'Unlock Unlimited Generations', 'sureforms' ) }
					features={ features }
					showFeatures={ true }
					setShowCreditDetailsPopup={ setShowCreditDetailsPopup }
				/>
			);
		}

		// when initial 3 forms are consumed
		if ( type === 'non-registered' && formCreationleft === 0 ) {
			return (
				<LimitReachedPopup
					onUseTemplate={ openTemplatesInstead }
					title={ __( 'Connect to SureForms AI', 'sureforms' ) }
					paraTitle={ __(
						'You Have Hit Your Free Limit.',
						'sureforms'
					) }
					paraOne={ __(
						'You have reached the maximum number of form generations in your Free Plan.',
						'sureforms'
					) }
					paraTwo={ __(
						'Connect to SureForms AI to Get 10 More.',
						'sureforms'
					) }
					onclick={ initiateAuth }
					buttonText={ __( 'Connect Now', 'sureforms' ) }
				/>
			);
		}
	};

	// Null when no limit applies, or none of the limit states matches.
	const limitPopup = isAiLimited ? getLimitReachedPopup() : null;

	// Count the limit popup once per visit as a step of the AI path.
	const showsLimitPopup = Boolean( limitPopup );
	useEffect( () => {
		if ( showsLimitPopup ) {
			trackStartStep( 'ai_limit' );
		}
	}, [ showsLimitPopup ] );

	// shows while the form is being built. The error popup is intentionally
	// rendered only at the bottom of the component (outer return) — when
	// handleFormCreationError fires it sets isBuildingForm=false in the same
	// batch as setFormCreationErr, so the early-return here never coincides
	// with a non-empty formCreationErr; an inner ErrorPopup would be dead code.
	if ( isBuildingForm ) {
		return (
			<Container className="h-screen bg-background-secondary p-8 gap-8">
				<AiFormProgressPage
					message={ message }
					percentBuild={ percentBuild }
				/>
			</Container>
		);
	}

	// show auth error popup when access key is not present while authenticating
	if ( showAuthErrorPopup ) {
		return <AuthErrorPopup initiateAuth={ initiateAuth } />;
	}

	return (
		<div className="h-screen overflow-y-auto">
			<Toaster
				className={ cn(
					'z-[999999]',
					isRTL
						? '[&>li>div>div.absolute]:right-auto [&>li>div>div.absolute]:left-[0.75rem!important]'
						: ''
				) }
				position={ toasterPosition }
				design="stack"
				theme="light"
				dismissAfter={ 5000 }
			/>
			<Header />
			<div className="mt-14">
				<AiFormBuilderForm
					handleCreateAiForm={ handleCreateAiForm }
					prefilledPrompt={ initialPromptFromWidget || prefillPrompt }
					formTypeObj={ formTypeObj }
					setFormTypeObj={ setFormTypeObj }
					setFormType={ setFormType }
					formType={ formType }
					type={ type }
					showCreditDetailsPopup={ showCreditDetailsPopup }
					setShowCreditDetailsPopup={ setShowCreditDetailsPopup }
					features={ features }
				/>
			</div>

			{ limitPopup }

			{ formCreationErr && (
				<ErrorPopup
					errorMessage={ formCreationErr }
					onRetry={ resetFormCreationError }
					onReconnect={
						errNeedsReconnect ? () => initiateAuth() : undefined
					}
				/>
			) }
		</div>
	);
};

export default AiFormBuilder;
