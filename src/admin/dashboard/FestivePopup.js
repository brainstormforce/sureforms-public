/**
 * Festive templates pop-up on the SureForms dashboard, December 1 to January 1.
 *
 * Opens once per user: closing it, or opening the template library from it,
 * retires it and the festive admin notice for good. While
 * Admin::FESTIVE_POPUP_TESTING is on in PHP it opens on every visit instead.
 *
 * TODO: Remove after the 2026 holiday season (see Admin::FESTIVE_NOTICE_ID in
 * admin/admin.php), with its mount in Dashboard.js.
 *
 * @since x.x.x
 */
import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Dialog, Badge, Button } from '@bsf/force-ui';
import { ArrowRight, Sparkles } from 'lucide-react';

const NOTICE_ID = 'srfm-festive-notice-2026';

// The festive notice's snow and string of lights, drawn behind the cards.
const SNOW =
	"url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 530 530' fill='none' stroke='%23fff' stroke-width='1.15' stroke-linecap='round'%3E%3Cdefs%3E%3Cpath id='a' d='M0 0V-10M0-5.6l-2.9-2.9M0-5.6l2.9-2.9M0-2.6l-1.6-1.6M0-2.6l1.6-1.6'/%3E%3Cg id='f'%3E%3Cuse href='%23a'/%3E%3Cuse href='%23a' transform='rotate(60)'/%3E%3Cuse href='%23a' transform='rotate(120)'/%3E%3Cuse href='%23a' transform='rotate(180)'/%3E%3Cuse href='%23a' transform='rotate(240)'/%3E%3Cuse href='%23a' transform='rotate(300)'/%3E%3C/g%3E%3C/defs%3E%3Cuse href='%23f' transform='translate(64 88) rotate(12) scale(1.3)' opacity='0.6'/%3E%3Cuse href='%23f' transform='translate(338 52) rotate(34) scale(0.95)' opacity='0.42'/%3E%3Cuse href='%23f' transform='translate(452 246) rotate(5) scale(1.15)' opacity='0.5'/%3E%3Cuse href='%23f' transform='translate(188 318) rotate(48) scale(1.0)' opacity='0.44'/%3E%3Cuse href='%23f' transform='translate(96 470) rotate(22) scale(0.9)' opacity='0.38'/%3E%3Cuse href='%23f' transform='translate(372 438) rotate(15) scale(1.25)' opacity='0.55'/%3E%3C/svg%3E\") 0 0/530px 530px";
const LIGHTS =
	"url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 260 56'%3E%3Ccircle cx='26' cy='27' r='11' fill='%23FFD166' opacity='.2'/%3E%3Ccircle cx='65' cy='32' r='11' fill='%23FFFFFF' opacity='.2'/%3E%3Ccircle cx='104' cy='27' r='11' fill='%237BD389' opacity='.2'/%3E%3Ccircle cx='156' cy='27' r='11' fill='%23FF9FB0' opacity='.2'/%3E%3Ccircle cx='195' cy='32' r='11' fill='%23FFD166' opacity='.2'/%3E%3Ccircle cx='234' cy='27' r='11' fill='%23FFFFFF' opacity='.2'/%3E%3Cpath d='M0 6 Q65 34 130 6 Q195 34 260 6' fill='none' stroke='%23D9B46A' stroke-width='1.8' stroke-linecap='round'/%3E%3Crect x='23.6' y='13.5' width='4.8' height='5.5' rx='1' fill='%23E8CF9A'/%3E%3Cellipse cx='26' cy='25.5' rx='4.6' ry='6.6' fill='%23FFD166'/%3E%3Crect x='62.6' y='18.5' width='4.8' height='5.5' rx='1' fill='%23E8CF9A'/%3E%3Cellipse cx='65' cy='30.5' rx='4.6' ry='6.6' fill='%23FFFFFF'/%3E%3Crect x='101.6' y='13.5' width='4.8' height='5.5' rx='1' fill='%23E8CF9A'/%3E%3Cellipse cx='104' cy='25.5' rx='4.6' ry='6.6' fill='%237BD389'/%3E%3Crect x='153.6' y='13.5' width='4.8' height='5.5' rx='1' fill='%23E8CF9A'/%3E%3Cellipse cx='156' cy='25.5' rx='4.6' ry='6.6' fill='%23FF9FB0'/%3E%3Crect x='192.6' y='18.5' width='4.8' height='5.5' rx='1' fill='%23E8CF9A'/%3E%3Cellipse cx='195' cy='30.5' rx='4.6' ry='6.6' fill='%23FFD166'/%3E%3Crect x='231.6' y='13.5' width='4.8' height='5.5' rx='1' fill='%23E8CF9A'/%3E%3Cellipse cx='234' cy='25.5' rx='4.6' ry='6.6' fill='%23FFFFFF'/%3E%3C/svg%3E\") top left/260px 56px repeat-x";

/**
 * Tell the server what happened, through the shared notice-response endpoint.
 * Closing also retires the pop-up there, unless it is being tested.
 *
 * @param {string} button Button name, as listed for the festive notice in PHP.
 */
const record = ( button ) => {
	const ajaxUrl = window.srfm_admin?.ajax_url;
	const nonce = window.srfm_admin?.notice_response_nonce;
	if ( ! ajaxUrl || ! nonce ) {
		return;
	}
	window
		.fetch( ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: true,
			body: new URLSearchParams( {
				action: 'srfm_notice_response',
				nonce,
				notice_id: NOTICE_ID,
				button,
			} ),
		} )
		.catch( () => {} );
};

const FestivePopup = () => {
	const popup = window.srfm_admin?.festive_popup;
	const [ open, setOpen ] = useState( false );

	// Opens a moment after the dashboard, so it lands on a settled page.
	useEffect( () => {
		if ( ! popup?.show ) {
			return;
		}
		const timer = setTimeout( () => {
			setOpen( true );
			record( 'popup_shown' );
		}, 600 );
		return () => clearTimeout( timer );
	}, [] );

	if ( ! popup?.show ) {
		return null;
	}

	const close = () => {
		setOpen( false );
		record( 'popup_closed' );
	};

	const explore = () => {
		record( 'popup_explore' );
		window.location.href = popup.library;
	};

	const templates = [
		{
			name: __( 'Donation Form', 'sureforms' ),
			detail: __( 'Christmas theme', 'sureforms' ),
			color: '#B3122B',
		},
		{
			name: __( 'RSVP', 'sureforms' ),
			detail: __( 'Christmas and New Year themes', 'sureforms' ),
			color: '#B3122B',
		},
		{
			name: __( 'Secret Santa Sign-Up', 'sureforms' ),
			detail: __( 'New template', 'sureforms' ),
			color: '#0F5132',
		},
	];

	return (
		<Dialog
			design="simple"
			open={ open }
			setOpen={ ( value ) => ( value ? setOpen( true ) : close() ) }
			exitOnEsc
			exitOnClickOutside
			scrollLock
		>
			<Dialog.Backdrop />
			<Dialog.Panel className="gap-0 w-[32.5rem] max-w-[calc(100vw-2rem)]">
				<div
					className="relative mx-2 mt-2 h-[232px] rounded-lg overflow-hidden flex items-end justify-center"
					style={ {
						background:
							'radial-gradient(ellipse at 50% -20%, #9A1F30 0%, #5E101C 50%, #33080F 100%)',
					} }
				>
					<span
						aria-hidden="true"
						className="absolute inset-0 opacity-50"
						style={ { background: SNOW } }
					/>
					<span
						aria-hidden="true"
						className="absolute inset-x-0 top-0 h-14"
						style={ { background: LIGHTS } }
					/>
					{ /* Sits low and runs off the bottom edge, clear of the lights. */ }
					<img
						src={ popup.image }
						alt=""
						className="relative w-[340px] max-w-[85%] h-auto -mb-11 drop-shadow-[0_8px_18px_rgba(0,0,0,0.35)]"
					/>
					<div className="absolute top-2 right-2 rounded-md bg-background-primary/90">
						<Dialog.CloseButton onClick={ close } />
					</div>
				</div>
				<Dialog.Header className="pt-5">
					<div>
						<Badge
							label={ __( 'New for the holidays', 'sureforms' ) }
							icon={ <Sparkles /> }
							size="sm"
							type="pill"
							variant="yellow"
							className="w-fit mb-2.5 bg-brand-background-50 border-brand-200 text-brand-hover-700"
						/>
					</div>
					<Dialog.Title className="text-lg">
						{ __( 'Festive templates are here', 'sureforms' ) }
					</Dialog.Title>
					<Dialog.Description>
						{ __(
							'Christmas and New Year themes are ready for your season’s forms. Pick one, publish in minutes, and give your visitors something festive to fill in.',
							'sureforms'
						) }
					</Dialog.Description>
				</Dialog.Header>
				<Dialog.Body className="pb-4">
					<ul className="m-0 p-0 list-none flex flex-col gap-2">
						{ templates.map( ( template ) => (
							<li
								key={ template.name }
								className="m-0 flex items-center gap-2.5 px-3 py-2.5 border border-solid border-border-subtle rounded-lg text-sm font-medium text-text-primary"
							>
								<span
									aria-hidden="true"
									className="size-2 rounded-full shrink-0"
									style={ { background: template.color } }
								/>
								{ template.name }
								<span className="ml-auto text-xs font-normal text-text-secondary">
									{ template.detail }
								</span>
							</li>
						) ) }
					</ul>
				</Dialog.Body>
				<Dialog.Footer>
					<Button variant="outline" onClick={ close }>
						{ __( 'Close', 'sureforms' ) }
					</Button>
					<Button
						variant="primary"
						icon={ <ArrowRight /> }
						iconPosition="right"
						onClick={ explore }
					>
						{ __( 'Explore festive templates', 'sureforms' ) }
					</Button>
				</Dialog.Footer>
			</Dialog.Panel>
		</Dialog>
	);
};

export default FestivePopup;
