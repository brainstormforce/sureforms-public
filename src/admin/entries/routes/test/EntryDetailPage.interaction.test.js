/* eslint-env jest */
/**
 * The page instance is reused when only the entry ID changes, so state and late
 * responses that belong to one entry must not reach the next one.
 */
import { createElement } from '@wordpress/element';
import { useParams } from 'react-router-dom';
import ConfirmationDialog from '@Admin/components/ConfirmationDialog';
import TrashEntryButton from '../../components/TrashEntryButton';
import EntryDetailPage from '../EntryDetailPage';

// Components use classic-runtime JSX; webpack provides React globally.
global.React = require( '@wordpress/element' );
global.IS_REACT_ACT_ENVIRONMENT = true;
const { createRoot } = require( 'react-dom/client' );
// eslint-disable-next-line import/no-extraneous-dependencies -- @wordpress/element does not export act.
const { act } = require( 'react' );

const mockNavigate = jest.fn();
const mockSetSearchParams = jest.fn();
const mockMarkRead = jest.fn();
let mockStatus;

jest.mock( 'react-router-dom', () => ( {
	useParams: jest.fn(),
	useNavigate: () => mockNavigate,
	useSearchParams: () => [
		new URLSearchParams( 'read=true' ),
		mockSetSearchParams,
	],
} ) );
jest.mock( '@wordpress/hooks', () => ( { applyFilters: () => null } ) );
jest.mock( '../../hooks/useEntriesQuery', () => ( {
	useEntryDetail: ( id ) => ( { data: id, isLoading: false } ),
	useUpdateEntriesReadStatus: () => ( { mutate: mockMarkRead } ),
} ) );
jest.mock( '../../utils/entryHelpers', () => ( {
	...jest.requireActual( '../../utils/entryHelpers' ),
	transformEntryDetail: ( id ) => ( { id, status: mockStatus } ),
} ) );
jest.mock( '@bsf/force-ui', () => ( { Button: () => null, Text: () => null } ) );
jest.mock( 'lucide-react', () => ( { ArrowLeft: () => null } ) );
jest.mock( '@Utils/Helpers', () => ( { cn: () => '' } ), { virtual: true } );
jest.mock(
	'@Admin/components/ConfirmationDialog',
	() => jest.fn( () => null ),
	{ virtual: true }
);
jest.mock( '../../components/NotesSection', () => {
	const element = require( '@wordpress/element' );
	const MockNotes = ( { entryId } ) => {
		const [ draftFor ] = element.useState( entryId );
		return element.createElement( 'i', { id: 'notes' }, draftFor );
	};
	return MockNotes;
} );
jest.mock( '../../components/EntryDataSection', () => () => null );
jest.mock( '../../components/SubmissionInfoSection', () => () => null );
jest.mock( '../../components/PdfFilesSection', () => () => null );
jest.mock( '../../components/EntryLogsSection', () => () => null );
jest.mock( '../../components/EntryDetailSkeleton', () => () => null );
jest.mock( '../../components/EntryNavigation', () => () => null );
jest.mock( '../../components/TrashEntryButton', () => jest.fn( () => null ) );
jest.mock( '../../components/UpgradeTooltip', () => () => null );

let root, container;
const show = ( id ) => {
	window.location.hash = `#/entry/${ id }`;
	useParams.mockReturnValue( { id: String( id ) } );
	act( () => root.render( createElement( EntryDetailPage ) ) );
};
const dialog = () => ConfirmationDialog.mock.calls.at( -1 )[ 0 ];
const trashProps = () => TrashEntryButton.mock.calls.at( -1 )[ 0 ];

beforeEach( () => {
	jest.clearAllMocks();
	mockStatus = 'read';
	container = document.createElement( 'div' );
	root = createRoot( container );
} );
afterEach( () => act( () => root.unmount() ) );

it( 'connects the trash button to the dialog and to going back', () => {
	show( 5 );
	act( () => trashProps().onConfirmation( { title: 'Trash?' } ) );
	expect( dialog() ).toMatchObject( { isOpen: true, title: 'Trash?' } );

	trashProps().onBack();
	expect( mockNavigate ).toHaveBeenCalledWith( '/' );
} );

it( 'closes an open dialog when another entry is shown', () => {
	show( 5 );
	act( () => trashProps().onConfirmation( { title: 'Trash?' } ) );
	show( 9 );
	expect( dialog().isOpen ).toBe( false );
} );

it( 'starts the notes section fresh for each entry', () => {
	show( 5 );
	show( 9 );
	expect( container.querySelector( '#notes' ).textContent ).toBe( '9' );
} );

it( 'ignores a mark-as-read response for an entry the user has left', () => {
	mockStatus = 'unread';
	show( 5 );
	const { onSuccess } = mockMarkRead.mock.calls[ 0 ][ 1 ];

	window.location.hash = '#/entry/4';
	onSuccess();
	expect( mockSetSearchParams ).not.toHaveBeenCalled();

	window.location.hash = '#/entry/5?read=true';
	onSuccess();
	expect( mockSetSearchParams ).toHaveBeenCalledTimes( 1 );
} );
