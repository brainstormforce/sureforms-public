/* eslint-env jest */
/**
 * The one "N of M done" rule the dashboard list and the editor share.
 */
import { countsTowardsDone, isRequiredStep } from '../step-copy';

describe( 'countsTowardsDone', () => {
	it( 'leaves out optional steps and the test response', () => {
		expect( isRequiredStep( { id: 'ai', optional: true } ) ).toBe( false );
		expect( isRequiredStep( { id: 'test' } ) ).toBe( false );
		expect( isRequiredStep( { id: 'site' } ) ).toBe( true );
		expect( countsTowardsDone( { id: 'test' }, true ) ).toBe( false );
		expect( countsTowardsDone( { id: 'ai', optional: true }, true ) ).toBe(
			false
		);
		expect( countsTowardsDone( { id: 'publish' }, false ) ).toBe( true );
	} );

	it( 'counts email delivery only once it needed work', () => {
		expect( countsTowardsDone( { id: 'mail', done: true }, false ) ).toBe(
			false
		);
		expect( countsTowardsDone( { id: 'mail', done: false }, true ) ).toBe(
			true
		);
		// Fixed after needing work: still counted, now done.
		expect( countsTowardsDone( { id: 'mail', done: true }, true ) ).toBe(
			true
		);
	} );
} );
