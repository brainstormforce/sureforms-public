/* eslint-env jest */
/**
 * Trashing from the entry page must wait for confirmation, then keep the user
 * reading: older entry first (the list is newest first), then newer, then back.
 */
import { useNavigate } from 'react-router-dom';
import { useTrashEntries } from '../../hooks/useEntriesQuery';
import TrashEntryButton from '../TrashEntryButton';

// Components use classic-runtime JSX; webpack provides React globally.
global.React = require( '@wordpress/element' );

jest.mock( 'react-router-dom', () => ( { useNavigate: jest.fn() } ) );
jest.mock( '../../hooks/useEntriesQuery', () => ( {
	useTrashEntries: jest.fn(),
} ) );
jest.mock( '@bsf/force-ui', () => ( { Button: () => null } ) );
jest.mock( 'lucide-react', () => ( { Trash: () => null } ) );

const setup = ( entry, mutateAsync = jest.fn().mockResolvedValue( {} ) ) => {
	const navigate = jest.fn();
	const onBack = jest.fn();
	const onConfirmation = jest.fn();
	useNavigate.mockReturnValue( navigate );
	useTrashEntries.mockReturnValue( { mutateAsync } );
	const button = TrashEntryButton( { entry, onConfirmation, onBack } );
	return { button, navigate, onBack, onConfirmation, mutateAsync };
};

const entryWith = ( previousEntryId, nextEntryId, status = 'read' ) => ( {
	id: 5,
	status,
	navigation: { previousEntryId, nextEntryId },
} );

beforeEach( () => {
	window.location.hash = '#/entry/5?read=true';
} );

it( 'does not trash anything until the dialog is confirmed', async () => {
	const { button, onConfirmation, mutateAsync } = setup( entryWith( 4, 6 ) );

	button.props.onClick();
	expect( onConfirmation ).toHaveBeenCalledTimes( 1 );
	expect( mutateAsync ).not.toHaveBeenCalled();

	await onConfirmation.mock.calls[ 0 ][ 0 ].onConfirm();
	expect( mutateAsync ).toHaveBeenCalledWith( {
		entry_ids: [ 5 ],
		action: 'trash',
	} );
} );

it.each( [
	[ 'older entry when both exist', 4, 6, '/entry/4' ],
	[ 'newer entry when it is the oldest', null, 6, '/entry/6' ],
	[ 'previous screen when it is the only one', null, null, null ],
] )( 'opens the %s', async ( _label, previous, next, path ) => {
	const { button, navigate, onBack, onConfirmation } = setup(
		entryWith( previous, next )
	);

	button.props.onClick();
	await onConfirmation.mock.calls[ 0 ][ 0 ].onConfirm();

	if ( path ) {
		expect( navigate ).toHaveBeenCalledWith( path, { replace: true } );
		expect( onBack ).not.toHaveBeenCalled();
	} else {
		expect( navigate ).not.toHaveBeenCalled();
		expect( onBack ).toHaveBeenCalledTimes( 1 );
	}
} );

it( 'stays on the entry when the request fails', async () => {
	const { button, navigate, onBack, onConfirmation } = setup(
		entryWith( 4, 6 ),
		jest.fn().mockRejectedValue( new Error( 'nope' ) )
	);

	button.props.onClick();
	await expect(
		onConfirmation.mock.calls[ 0 ][ 0 ].onConfirm()
	).rejects.toThrow( 'nope' );
	expect( navigate ).not.toHaveBeenCalled();
	expect( onBack ).not.toHaveBeenCalled();
} );

it( 'sends one request when confirm is clicked twice, and allows a retry', async () => {
	const mutateAsync = jest
		.fn()
		.mockRejectedValueOnce( new Error( 'nope' ) )
		.mockResolvedValue( {} );
	const { button, onBack, onConfirmation } = setup(
		entryWith( null, null ),
		mutateAsync
	);
	button.props.onClick();
	const { onConfirm } = onConfirmation.mock.calls[ 0 ][ 0 ];

	await expect( onConfirm() ).rejects.toThrow( 'nope' );
	await Promise.all( [ onConfirm(), onConfirm() ] );

	expect( mutateAsync ).toHaveBeenCalledTimes( 2 );
	expect( onBack ).toHaveBeenCalledTimes( 1 );
} );

it( 'does not move a user who left the entry during the request', async () => {
	const { button, navigate, onBack, onConfirmation } = setup(
		entryWith( 4, 6 )
	);
	button.props.onClick();
	const request = onConfirmation.mock.calls[ 0 ][ 0 ].onConfirm();
	window.location.hash = '#/entry/50';
	await request;

	expect( navigate ).not.toHaveBeenCalled();
	expect( onBack ).not.toHaveBeenCalled();
} );

it( 'moves on from every URL form the router opens the entry with', async () => {
	for ( const hash of [ '#/entry/5', '#/entry/5/', '#entry/5', '#/Entry/5' ] ) {
		window.location.hash = hash;
		const { button, navigate, onConfirmation } = setup( entryWith( 4, 6 ) );
		button.props.onClick();
		await onConfirmation.mock.calls[ 0 ][ 0 ].onConfirm();
		expect( navigate ).toHaveBeenCalledWith( '/entry/4', {
			replace: true,
		} );
	}
} );

it.each( [
	[ 'no entry', null ],
	[ 'an already trashed entry', entryWith( 4, 6, 'trash' ) ],
] )( 'renders nothing for %s', ( _label, entry ) => {
	expect( setup( entry ).button ).toBeNull();
} );
