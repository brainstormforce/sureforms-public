import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Container, Label } from '@bsf/force-ui';
import {
	ListChecks,
	Ticket,
	CircleHelp,
	MessagesSquare,
	Star,
	Settings,
} from 'lucide-react';

// Bring back a Get started list the owner hid, then show it.
const showChecklist = ( event ) => {
	event.preventDefault();
	apiFetch( { path: '/sureforms/v1/get-started/show', method: 'POST' } )
		.catch( () => {} )
		.then( () => window.location.reload() );
};

export default () => {
	const quickAccessOptions = [
		// Only while a hidden list still has steps left.
		...( srfm_admin?.get_started?.can_restore
			? [
				{
					key: 'get-started',
					label: __( 'Show setup checklist', 'sureforms' ),
					icon: <ListChecks size={ 16 } />,
					link: '#',
					onClick: showChecklist,
				},
			  ]
			: [] ),
		{
			key: 'onboarding',
			label: __( 'Guided Setup', 'sureforms' ),
			icon: <Settings size={ 16 } />,
			link: `${ srfm_admin.sureforms_dashboard_url }&srfm-activation-redirect=1`,
		},
		{
			key: 'support-ticket',
			label: __( 'Open Support Ticket', 'sureforms' ),
			icon: <Ticket size={ 16 } />,
			link: 'https://sureforms.com/contact/',
		},
		{
			key: 'help-center',
			label: __( 'Help Center', 'sureforms' ),
			icon: <CircleHelp size={ 16 } />,
			link: 'https://sureforms.com/docs/',
		},
		{
			key: 'join-community',
			label: __( 'Join our Community on Facebook', 'sureforms' ),
			icon: <MessagesSquare size={ 16 } />,
			link: 'https://www.facebook.com/groups/surecrafted',
		},
		{
			key: 'rate-us',
			label: __( 'Leave Us a Review', 'sureforms' ),
			icon: <Star size={ 16 } />,
			link: 'https://wordpress.org/support/plugin/sureforms/reviews/?rate=5#new-post',
		},
	];

	const QuickAccessButtons = () => {
		return quickAccessOptions.map( ( { key, label, icon, link, onClick } ) => (
			<Container
				key={ key }
				align="center"
				className="gap-1 p-3 rounded-md bg-background-primary shadow-sm-blur-1"
			>
				<Container align="center" className="gap-1">
					<Container.Item className="flex">{ icon }</Container.Item>
					<Container.Item className="flex px-1 gap-2">
						<a
							className="no-underline hover:underline"
							href={ link }
							onClick={ onClick }
							target={
								[ 'onboarding', 'get-started' ].includes( key )
									? '_self'
									: '_blank'
							}
							rel="noreferrer"
							aria-label={ label }
						>
							<Label size="sm" className="cursor-pointer">
								{ label }
							</Label>
						</a>
					</Container.Item>
				</Container>
			</Container>
		) );
	};

	return (
		<Container
			className="w-full bg-background-primary border-0.5 border-solid rounded-xl border-border-subtle p-3 gap-2 shadow-sm"
			direction="column"
		>
			<Container.Item className="p-1 gap-2">
				<Label size="sm" className="font-semibold">
					{ __( 'Quick Access', 'sureforms' ) }
				</Label>
			</Container.Item>
			<Container.Item className="flex flex-col bg-background-secondary gap-1 p-1 rounded-lg">
				<QuickAccessButtons />
			</Container.Item>
		</Container>
	);
};
