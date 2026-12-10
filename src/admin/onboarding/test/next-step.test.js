/* eslint-env jest */
/**
 * getNextStep() decides where the guided setup sends the owner to build their
 * first form: imported forms first, then templates for the goal they picked,
 * else the Add New Form screen.
 */
import { GOALS, getAvailableGoals, getNextStep } from '../pages/next-step';

describe( 'getNextStep', () => {
	it( 'opens the imported forms when a migration imported something', () => {
		const step = getNextStep( {
			goal: 'payments',
			migrationResult: { imported: 2, failed: 0 },
		} );
		expect( step.path ).toBe( 'admin.php?page=sureforms_forms' );
	} );

	it( 'ignores a migration that imported nothing', () => {
		const step = getNextStep( {
			goal: 'contact',
			migrationResult: { imported: 0, failed: 1 },
		} );
		expect( step.path ).toBe(
			'admin.php?page=add-new-form&view=templates&category=contact&plan=free'
		);
	} );

	it.each(
		GOALS.filter( ( { id } ) => 'other' !== id ).map( ( { id } ) => [ id ] )
	)( 'opens templates filtered to the %s goal', ( goal ) => {
		expect( getNextStep( { goal }, true ).path ).toBe(
			`admin.php?page=add-new-form&view=templates&category=${ goal }`
		);
		// A free site only sees templates it can use.
		expect( getNextStep( { goal }, false ).path ).toBe(
			`admin.php?page=add-new-form&view=templates&category=${ goal }&plan=free`
		);
	} );

	it( 'marks only the template paths as started from the setup', () => {
		expect( getNextStep( { goal: 'contact' } ).fromSetup ).toBe( true );
		expect( getNextStep( { goal: 'other' } ).fromSetup ).toBeUndefined();
		expect(
			getNextStep( {
				goal: 'contact',
				migrationResult: { imported: 1 },
			} ).fromSetup
		).toBeUndefined();
	} );

	it( 'warns about Stripe only for payments on a site without it', () => {
		const payments = ( connected ) =>
			getNextStep( { goal: 'payments' }, false, undefined, connected )
				.description;
		expect( payments( false ) ).toContain( 'connect Stripe' );
		expect( payments( true ) ).not.toContain( 'Stripe' );
		expect(
			getNextStep( { goal: 'contact' }, false, undefined, false )
				.description
		).not.toContain( 'Stripe' );
	} );

	it( 'falls back to Add New Form when the goal has no usable templates', () => {
		expect(
			getNextStep( { goal: 'quizzes' }, false, { contact: 4 } ).path
		).toBe( 'admin.php?page=add-new-form' );
	} );

	it.each( [ [ 'other' ], [ '' ], [ 'not-a-goal' ], [ undefined ] ] )(
		'falls back to Add New Form for goal %s',
		( goal ) => {
			expect( getNextStep( { goal } ).path ).toBe(
				'admin.php?page=add-new-form'
			);
		}
	);

	it( 'copes with no analytics at all', () => {
		expect( getNextStep( undefined ).path ).toBe(
			'admin.php?page=add-new-form'
		);
	} );
} );

describe( 'getAvailableGoals', () => {
	it( 'hides goals with no usable template, keeps Browse all templates', () => {
		const ids = getAvailableGoals( {
			contact: 6,
			payments: 3,
			quizzes: 0,
		} ).map( ( { id } ) => id );
		expect( ids ).toEqual( [ 'contact', 'payments', 'other' ] );
	} );

	it( 'offers every goal when the counts are missing', () => {
		expect( getAvailableGoals( undefined ) ).toBe( GOALS );
	} );
} );
