/* eslint-env jest */
/**
 * WordPress core can live in a subdirectory of the site (Bedrock, `/wp/`
 * installs), so wp-admin is at `<host>/wp/wp-admin/`, not `<host>/wp-admin/`.
 * Every admin link has to be built from the localized site_url, never from a
 * root-relative path or window.location.origin.
 */
import fs from 'fs';
import path from 'path';
import { getAdminUrl } from '../admin-url';

describe( 'getAdminUrl', () => {
	afterEach( () => {
		delete window.srfm_admin;
	} );

	it( 'keeps the subdirectory WordPress core is installed in', () => {
		window.srfm_admin = { site_url: 'https://x.test/wp' };
		expect( getAdminUrl( 'admin.php?page=sureforms_menu' ) ).toBe(
			'https://x.test/wp/wp-admin/admin.php?page=sureforms_menu'
		);
	} );

	it( 'normalises slashes on both sides of the join', () => {
		window.srfm_admin = { site_url: 'https://x.test/wp/' };
		expect( getAdminUrl( '/admin.php?page=sureforms_menu' ) ).toBe(
			'https://x.test/wp/wp-admin/admin.php?page=sureforms_menu'
		);
	} );

	it( 'returns the admin root when no path is given', () => {
		window.srfm_admin = { site_url: 'https://x.test' };
		expect( getAdminUrl() ).toBe( 'https://x.test/wp-admin/' );
	} );

	it( 'falls back to a document-relative path, never a root-relative one', () => {
		// Resolved by the browser against the current wp-admin page, which
		// keeps the subdirectory; a leading slash would drop it.
		expect( getAdminUrl( '/admin.php?page=sureforms_menu' ) ).toBe(
			'admin.php?page=sureforms_menu'
		);
		window.srfm_admin = { site_url: '' };
		expect( getAdminUrl( 'admin.php' ) ).toBe( 'admin.php' );
	} );
} );

describe( 'admin URLs in src/', () => {
	const SRC = path.resolve( __dirname, '../..' );
	// A root-relative '/wp-admin/…' literal, or one appended to location.origin.
	const ROOT_RELATIVE = /(['"`])\/wp-admin\/|location\.origin\s*\}?\s*\+?\s*['"`]?\/wp-admin\//;

	const sourceFiles = ( dir ) =>
		fs.readdirSync( dir, { withFileTypes: true } ).flatMap( ( entry ) => {
			const full = path.join( dir, entry.name );
			if ( entry.isDirectory() ) {
				return 'test' === entry.name ? [] : sourceFiles( full );
			}
			return /\.(js|jsx|ts|tsx)$/.test( entry.name ) ? [ full ] : [];
		} );

	it( 'never builds a wp-admin URL that drops a core subdirectory', () => {
		const offenders = sourceFiles( SRC ).flatMap( ( file ) =>
			fs
				.readFileSync( file, 'utf8' )
				.split( '\n' )
				.map( ( line, i ) => ( { line, i } ) )
				.filter( ( { line } ) => ROOT_RELATIVE.test( line ) )
				.map(
					( { line, i } ) =>
						`${ path.relative( SRC, file ) }:${ i + 1 }: ${ line.trim() }`
				)
		);
		// Use getAdminUrl() from src/utils/admin-url.js instead.
		expect( offenders ).toEqual( [] );
	} );
} );
