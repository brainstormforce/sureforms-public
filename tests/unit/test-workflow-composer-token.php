<?php
/**
 * Tests for how pull_request workflows handle the Composer GitHub token.
 *
 * Invariant: a pull_request workflow that holds secrets.BSF_PRODUCTS_REPO_TOKEN
 * passes it only as the COMPOSER_AUTH env of a composer install step that runs
 * no Composer scripts, never writes it to Composer's config on disk, and
 * limits the job's GITHUB_TOKEN to contents: read.
 *
 * @package sureforms
 * @since 2.14.7
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class Test_Workflow_Composer_Token
 *
 * @since 2.14.7
 */
class Test_Workflow_Composer_Token extends TestCase {

	/**
	 * The repo token is scoped to the Composer install step of PR workflows.
	 *
	 * @return void
	 */
	public function test_pull_request_workflows_scope_composer_token_to_install_step() {
		$files = glob( SRFM_DIR . '.github/workflows/*.y*ml' );
		$files = is_array( $files ) ? $files : [];

		$checked = [];
		foreach ( $files as $file ) {
			$yaml = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local repository file, not a remote URL.
			$name = basename( $file );

			if ( false === strpos( $yaml, 'secrets.BSF_PRODUCTS_REPO_TOKEN' ) || ! preg_match( '/^[^#\n]*\bpull_request\b(?!_)/m', $yaml ) ) {
				continue;
			}
			$checked[] = $name;

			// Workflow-level permissions block, read-only contents.
			$this->assertMatchesRegularExpression( '/^permissions:\s*\n\s+contents:\s*read\s*$/m', $yaml, "{$name} must declare top-level permissions: contents: read." );

			// The token appears only as the value of a COMPOSER_AUTH env key, so it is never written to disk by `composer config`.
			preg_match_all( '/^.*secrets\.BSF_PRODUCTS_REPO_TOKEN.*$/m', $yaml, $uses );
			foreach ( $uses[0] as $line ) {
				$this->assertMatchesRegularExpression( '/^\s*COMPOSER_AUTH:/', $line, "{$name}: the token may only be passed as COMPOSER_AUTH env, found: " . trim( $line ) );
			}

			// Every composer install in these workflows skips Composer scripts; YAML comment lines are not counted.
			$installs   = preg_match_all( '/^[^#\n]*\bcomposer install\b/m', $yaml );
			$no_scripts = preg_match_all( '/^[^#\n]*\bcomposer install\b[^\n]*--no-scripts\b/m', $yaml );
			$this->assertGreaterThan( 0, $installs, "{$name} holds the token but runs no composer install." );
			$this->assertSame( $installs, $no_scripts, "{$name}: every composer install must pass --no-scripts." );
		}

		// Each workflow that installs the private packages on a PR must be found, or this test proves nothing.
		foreach ( [ 'phpunit.yml', 'code-analysis.yml', 'insights.yml' ] as $expected ) {
			$this->assertContains( $expected, $checked, "{$expected} was not classified as a pull_request workflow holding the token." );
		}
	}
}
