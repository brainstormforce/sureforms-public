/* eslint-env jest */
import { useQueryClient } from '@tanstack/react-query';
import { toast } from '@bsf/force-ui';
import { useTrashEntries, useUpdateEntriesReadStatus } from '../useEntriesQuery';

jest.mock( '@tanstack/react-query', () => ( {
	useQuery: jest.fn(),
	useMutation: ( options ) => options,
	useQueryClient: jest.fn(),
} ) );
jest.mock( '@bsf/force-ui', () => ( {
	toast: { success: jest.fn(), error: jest.fn() },
} ) );
jest.mock( '../../api/entriesApi', () => ( {} ) );

let queryClient;
beforeEach( () => {
	jest.clearAllMocks();
	queryClient = { invalidateQueries: jest.fn(), removeQueries: jest.fn() };
	useQueryClient.mockReturnValue( queryClient );
} );

describe( 'useUpdateEntriesReadStatus', () => {
	it( 'does not claim success when the only entry is in trash', () => {
		const onSuccess = jest.fn();
		useUpdateEntriesReadStatus().onSuccess(
			{ updated: 0, skipped: [ 5 ] },
			{ entry_ids: [ '5' ], action: 'unread', onSuccess }
		);
		expect( toast.success ).not.toHaveBeenCalled();
		expect( toast.error ).toHaveBeenCalledTimes( 1 );
		expect( onSuccess ).not.toHaveBeenCalled();
	} );

	it( 'names only the entry that changed', () => {
		useUpdateEntriesReadStatus().onSuccess(
			{ updated: 1, skipped: [ 5 ] },
			{ entry_ids: [ 5, 6 ], action: 'read' }
		);
		expect( toast.success ).toHaveBeenCalledWith( 'Entry #6 marked as read.' );
	} );

	it( 'stays silent for the automatic mark-as-read', () => {
		useUpdateEntriesReadStatus().onSuccess(
			{ updated: 0, skipped: [ 5 ] },
			{ entry_ids: [ 5 ], action: 'read', skipToast: true }
		);
		expect( toast.success ).not.toHaveBeenCalled();
		expect( toast.error ).not.toHaveBeenCalled();
	} );
} );

it( 'drops cached entries on trash, so their previous/next IDs cannot be stale', () => {
	useTrashEntries().onSuccess( {}, { entry_ids: [ 5 ], action: 'trash' } );
	expect( queryClient.removeQueries ).toHaveBeenCalledWith( {
		queryKey: [ 'entries', 'detail' ],
		type: 'inactive',
	} );
} );
