import GetStarted from './GetStarted';
import GetStartedList from './GetStartedList';
import FirstEntryQuestion from './FirstEntryQuestion';
import ResumeSetup from './ResumeSetup';

import { Container } from '@bsf/force-ui';
import ExtendTab from './ExtendTab';
import ActionItems from './ActionItems';

import Header from '../components/Header';
import QuickAccessTab from './QuickAccessTab';
import UpgradeToPro from './UpgradeToPro';
import FormsOverview from './FormsOverview';
import AdminNotice from '../components/AdminNotice';
import { cn } from '@Utils/Helpers';
import { isFeatureEnabled } from '@Utils/features';
// Holiday 2026: remove after the holiday season (see FestivePopup.js).
import FestivePopup from './FestivePopup';

export default () => {
	const nav = <Header />;

	const isFirstFormCreated = srfm_admin?.is_first_form_created || false;
	const isProActive = srfm_admin?.is_pro_active || false;
	// Distraction Free (SureForms Pro): drop Quick Access and lay the page out
	// in one full-width column. Action items are alerts, not promotions, so
	// they stay, above everything else.
	const hidePromotions = srfm_admin?.hide_promotions || false;

	// Until the first form is built, published, tested and has a real entry,
	// the Get started list takes the welcome card's place.
	const showGetStartedList = Boolean( srfm_admin?.get_started?.show );

	const leftSidebar = (
		<>
			<ResumeSetup />
			<FirstEntryQuestion />
			{ showGetStartedList ? <GetStartedList /> : <GetStarted /> }
			{ /* The chart reads stored entries, through a route that is gone while Entries is off. */ }
			{ isFeatureEnabled( 'entries' ) && <FormsOverview /> }
			{ ! isProActive && isFirstFormCreated && <ExtendTab /> }
		</>
	);

	const rightSidebar = (
		<>
			{ /* Above the rest: anything needing attention outranks the promos. */ }
			<ActionItems />
			{ isProActive || ! isFirstFormCreated ? <ExtendTab /> : null }
			{ ! isProActive && isFirstFormCreated && <UpgradeToPro /> }
			<QuickAccessTab />
		</>
	);

	return (
		<Container className="h-full" direction="column" gap={ 0 }>
			{ /* Festive templates pop-up, December 1 to January 1. Holiday 2026: remove after the holiday season. */ }
			<FestivePopup />
			{ /* top banner */ }
			{ /* nav */ }
			{ nav }
			<Container.Item className="px-5 pb-8 xl:px-8 w-full bg-background-secondary">
				{ /* Admin Notices - only render if notices exist */ }
				{ window.srfm_admin?.notices?.length > 0 && (
					<div className="py-4">
						<AdminNotice currentPage="sureforms_menu" />
					</div>
				) }
				<Container
					className={ cn(
						! window.srfm_admin?.notices?.length && 'pt-5 xl:pt-8'
					) }
					containerType="grid"
					cols={ 12 }
					gap="2xl"
				>
					{ hidePromotions ? (
						<Container.Item className="flex flex-col gap-8 col-span-12">
							<ActionItems />
							{ leftSidebar }
						</Container.Item>
					) : (
						<>
							<Container.Item className="flex flex-col gap-8 col-span-12 xl:col-span-8">
								{ leftSidebar }
							</Container.Item>
							<Container.Item className="flex flex-col gap-8 col-span-12 xl:col-span-4">
								{ rightSidebar }
							</Container.Item>
						</>
					) }
				</Container>
			</Container.Item>
		</Container>
	);
};
