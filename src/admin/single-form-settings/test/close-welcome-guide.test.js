/* eslint-env jest */
/**
 * closeWelcomeGuide() closes the block editor's welcome tour on a form, and
 * leaves the preference alone when it is already closed.
 */
const set = jest.fn();
let welcomeGuide = true;

global.wp = {
	data: {
		select: ( store ) =>
			'core/preferences' === store
				? { get: () => welcomeGuide }
				: undefined,
		dispatch: () => ( { set } ),
	},
};

const { closeWelcomeGuide } = require( '../utils' );

beforeEach( () => set.mockClear() );

describe( 'closeWelcomeGuide', () => {
	it( 'closes the tour when it is open', () => {
		welcomeGuide = true;
		closeWelcomeGuide();
		expect( set ).toHaveBeenCalledWith(
			'core/edit-post',
			'welcomeGuide',
			false
		);
	} );

	it( 'does nothing when it is already closed', () => {
		welcomeGuide = false;
		closeWelcomeGuide();
		expect( set ).not.toHaveBeenCalled();
	} );
} );
