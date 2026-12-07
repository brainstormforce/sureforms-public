import { __ } from '@wordpress/i18n';
import { Link, useLocation } from 'react-router-dom';
import { applyFilters } from '@wordpress/hooks';
import { useSelect, useDispatch } from '@wordpress/data';
import { cn } from '@Utils/Helpers';
import { STORE_NAME as SRFM_STORE_NAME } from '../../store/constants';
import {
	ArrowRightLeft,
	Bot,
	Cpu,
	CreditCard,
	MapPin,
	Settings,
	ShieldCheck,
	TriangleAlert,
	Globe,
	ToggleRight,
} from 'lucide-react';
import { Accordion } from '@bsf/force-ui';
import { isFeatureEnabled, withEnabledFeatures } from '@Utils/features';
import ottoKitIcon from '@Image/ottokit.png';

function useQuery() {
	return new URLSearchParams( useLocation().search );
}

const defaultNavigation = [
	{
		name: __( 'General Settings', 'sureforms' ),
		slug: 'general-settings',
		icon: <Settings />,
		helpText: __(
			'Set up email summaries, admin alerts, and data preferences to manage your forms with ease.',
			'sureforms'
		),
	},
	{
		name: __( 'Global Defaults', 'sureforms' ),
		slug: 'global-defaults',
		icon: <Globe />,
		submenu: [
			{
				name: __( 'Email Notification', 'sureforms' ),
				slug: 'email-notifications',
			},
			{
				name: __( 'Form Confirmation', 'sureforms' ),
				slug: 'form-confirmation',
			},
			{
				name: __( 'Form Restrictions', 'sureforms' ),
				slug: 'form-restrictions',
			},
			{
				name: __( 'Compliance Settings', 'sureforms' ),
				slug: 'compliance-settings',
			},
		],
		helpText: __(
			'Configure default settings that apply to newly created forms.',
			'sureforms'
		),
	},
	{
		name: __( 'Form Validation', 'sureforms' ),
		slug: 'validation-settings',
		icon: <ShieldCheck />,
		helpText: __(
			'Customize default error messages shown when users submit invalid or incomplete form entries.',
			'sureforms'
		),
	},
	{
		name: __( 'Spam Protection', 'sureforms' ),
		slug: 'security-settings',
		icon: <TriangleAlert />,
		submenu: [
			{
				name: __( 'reCAPTCHA', 'sureforms' ),
				slug: 'recaptcha',
			},
			{
				name: __( 'hCaptcha', 'sureforms' ),
				slug: 'hcaptcha',
			},
			{
				name: __( 'Turnstile', 'sureforms' ),
				slug: 'turnstile',
			},
			{
				name: __( 'Honeypot', 'sureforms' ),
				slug: 'honeypot',
			},
		],
		helpText: __(
			'Enable spam protection for your forms using CAPTCHA services or honeypot security.',
			'sureforms'
		),
	},
	{
		name: __( 'OttoKit', 'sureforms' ),
		slug: 'ottokit-settings',
		feature: 'ottokit',
		icon: (
			<img
				src={ ottoKitIcon }
				className="size-4"
				alt={ __( 'OttoKit', 'sureforms' ) }
			/>
		),
		hidePageTitle: true, // Hide the page title for the OttoKit tab.
	},
	{
		name: __( 'Integrations', 'sureforms' ),
		slug: 'integration-settings',
		feature: 'native_integrations',
		icon: <Cpu />,
		hidePageTitle: true, // Hide the page title for the Integrations tab.
	},
	{
		name: __( 'Google Maps', 'sureforms' ),
		slug: 'google-maps-settings',
		icon: <MapPin />,
		hidePageTitle: true,
		helpText: __(
			'Configure Google Maps API key for address autocomplete and map preview.',
			'sureforms'
		),
	},
	{
		name: __( 'MCP', 'sureforms' ),
		slug: 'mcp-settings',
		icon: <Bot />,
		helpText: (
			<>
				{ __(
					'Configure AI client permissions and MCP server settings.',
					'sureforms'
				) }{ ' ' }
				<a
					href="https://sureforms.com/docs/sureforms-abilities-connect-ai-clients-to-your-forms/"
					target="_blank"
					rel="noopener noreferrer"
					className="text-field-helper underline"
				>
					{ __( 'View documentation', 'sureforms' ) }
				</a>
			</>
		),
	},
	{
		name: __( 'Manage Features', 'sureforms' ),
		slug: 'features-settings',
		icon: <ToggleRight />,
		helpText: (
			<>
				{ __(
					"Turn off what you don't use. Anything off stops loading on your site, and turning it back on restores its data exactly where you left it.",
					'sureforms'
				) }{ ' ' }
				<a
					href="https://sureforms.com/docs/manage-features/"
					target="_blank"
					rel="noopener noreferrer"
					className="text-field-helper underline"
				>
					{ __( 'Learn more', 'sureforms' ) }
				</a>
			</>
		),
	},
	{
		name: __( 'Payments', 'sureforms' ),
		slug: 'payments-settings',
		feature: 'payments',
		icon: <CreditCard />,
		submenu: [
			{
				name: __( 'General', 'sureforms' ),
				slug: 'general',
			},
			{
				name: __( 'Payment Methods', 'sureforms' ),
				slug: 'payment-methods',
			},
		],
		helpText: __(
			'Connect and manage your payment gateways to securely accept transactions through your forms.',
			'sureforms'
		),
	},
	// region: form-migration — Phase P1 UI.
	{
		name: __( 'Migration', 'sureforms' ),
		slug: 'migration-settings',
		icon: <ArrowRightLeft />,
		helpText: __(
			'Import forms from Contact Form 7, WPForms, Gravity Forms, Fluent Forms, and other plugins into SureForms.',
			'sureforms'
		),
	},
	// endregion: form-migration.
];

// A tab with a `feature` key is hidden while that feature is off; Pro tabs can set it too.
export const getNavigation = () =>
	withEnabledFeatures(
		applyFilters( 'srfm.settings.navigation', defaultNavigation )
	);

/**
 * Whether a tab slug belongs to a tab hidden because its feature is off, so a
 * deep link (or a gateway's return URL) to it never mounts the hidden page.
 *
 * @param {string} slug Tab slug from the `tab` query arg.
 * @return {boolean} True when the tab exists but its feature is off.
 */
export const isHiddenSettingsTab = ( slug ) =>
	applyFilters( 'srfm.settings.navigation', defaultNavigation ).some(
		( item ) =>
			item.slug === slug &&
			!! item.feature &&
			! isFeatureEnabled( item.feature )
	);

const NavLink = ( { label, path, icon: Icon, subPage = '' } ) => {
	const activatedTab = useQuery();
	const addActiveClass = false;

	// Subscribe to the aggregate dirty signals so the click can be
	// intercepted before react-router navigates.
	const { pageDirty, proDirty } = useSelect( ( select ) => {
		const store = select( SRFM_STORE_NAME );
		return {
			pageDirty: store?.selectGlobalSettingsPageDirty
				? store.selectGlobalSettingsPageDirty()
				: false,
			proDirty: store?.selectAnyGlobalSettingsTabAdapterDirty
				? store.selectAnyGlobalSettingsTabAdapterDirty()
				: false,
		};
	}, [] );
	const { requestGlobalSettingsNavigation } = useDispatch( SRFM_STORE_NAME );

	const isActive = () => {
		const currentTab = activatedTab.get( 'tab' );

		if ( subPage ) {
			const currentSubpage = activatedTab.get( 'subpage' );
			// If subpage matches and we're on the correct tab, it's active.
			if ( currentTab === path && currentSubpage === subPage ) {
				return true;
			}
			// Default 'email-notifications' as active when on global-defaults tab with no subpage.
			if (
				currentTab === 'global-defaults' &&
				! currentSubpage &&
				path === 'global-defaults' &&
				subPage === 'email-notifications'
			) {
				return true;
			}
			return false;
		}

		if ( currentTab === path ) {
			return true;
		}
		return false;
	};

	const targetSearch = `?page=sureforms_form_settings&tab=${ path }${
		subPage ? `&subpage=${ subPage }` : ''
	}`;

	const onClick = ( e ) => {
		// Already on this tab — let react-router skip the work.
		if ( isActive() ) {
			return;
		}
		if ( ! pageDirty && ! proDirty ) {
			// Clean state: native react-router click.
			return;
		}
		// Intercept: stash the destination and let `UnsavedChangesGuard`
		// surface the modal. The actual navigation fires on confirm.
		e.preventDefault();
		requestGlobalSettingsNavigation( targetSearch );
	};

	return (
		<Link
			to={ {
				location: `${ srfm_admin.site_url }/wp-admin/admin.php`,
				search: targetSearch,
			} }
			onClick={ onClick }
			className={ cn(
				'flex items-start gap-3.5 px-2.5 py-2 rounded-md transition-[colors,box-shadow] text-text-secondary hover:bg-brand-background-50 no-underline hover:no-underline focus:outline-none focus:ring-1 focus:ring-focus w-full',
				( isActive() ||
					applyFilters(
						'srfm.settings.nav.addActiveClass',
						addActiveClass,
						label,
						activatedTab.get( 'tab' )
					) ) &&
					'active bg-brand-background-50 text-text-primary'
			) }
		>
			<span
				className={ cn(
					'flex-shrink-0 mt-0.5 [&>svg]:size-5 [&>img]:size-5 text-icon-secondary [&>svg]:!text-icon-secondary',
					isActive() &&
						'text-icon-interactive [&>svg]:!text-icon-interactive'
				) }
			>
				{ Icon }
			</span>
			<span className="text-base font-normal break-words">{ label }</span>
		</Link>
	);
};

const SubmenuAccordion = ( { label, path, icon: Icon, submenu } ) => {
	const activatedTab = useQuery();

	const isActive = () => {
		return activatedTab.get( 'tab' ) === path;
	};

	return (
		<Accordion iconType="arrow" type="simple" defaultValue="subpage">
			<Accordion.Item value="subpage" className="w-full">
				<Accordion.Trigger
					iconType="arrow"
					className={ cn(
						'p-2 pl-2.5 text-base font-normal hover:bg-brand-background-50 rounded-md no-underline cursor-pointer focus:outline-none focus:shadow-none transition ease-in-out duration-150',
						'flex items-center gap-2 text-left w-full',
						'[&_svg]:text-icon-secondary [&_svg]:size-5 [&_svg]:block',
						'[&_div]:font-normal [&_div]:text-text-secondary',
						isActive() &&
							'[&_div]:text-text-primary [&>div>svg]:!text-icon-interactive'
					) }
					aria-label={ `${ label } submenu` }
				>
					<span className="flex-shrink-0 mt-0.5">
						{ !! Icon && Icon }
					</span>
					<span className="break-words text-left pl-1 flex-1">
						{ label }
					</span>
				</Accordion.Trigger>
				<Accordion.Content className="p-2 [&>div]:pb-0">
					<div
						className="border-l border-solid border-r-0 border-t-0 border-b-0 border-border-subtle pl-2 ml-1 space-y-2"
						role="menu"
					>
						{ submenu.map(
							( {
								slug: subpage,
								name: subLabel,
								icon: SubIcon,
							} ) => (
								<NavLink
									key={ subpage }
									path={ path }
									label={ subLabel }
									icon={ SubIcon }
									subPage={ subpage }
								/>
							)
						) }
					</div>
				</Accordion.Content>
			</Accordion.Item>
		</Accordion>
	);
};

const Navigation = () => {
	const navigation = getNavigation();

	return (
		<div className="flex-shrink-0 bg-background-primary">
			<div className="px-4 pb-4 pt-2 absolute">
				<nav className="space-y-2 w-[215px]">
					{ navigation.map( ( item ) =>
						item.submenu ? (
							<SubmenuAccordion
								key={ item.name }
								label={ item.name }
								path={ item.slug }
								icon={ item.icon }
								submenu={ item.submenu }
							/>
						) : (
							<NavLink
								key={ item.name }
								label={ item.name }
								path={ item.slug }
								icon={ item.icon }
							/>
						)
					) }
				</nav>
			</div>
		</div>
	);
};

export default Navigation;
