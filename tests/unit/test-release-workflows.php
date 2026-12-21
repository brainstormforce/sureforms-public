<?php
/**
 * Tests for the GitHub Actions workflows that publish to WordPress.org.
 *
 * Invariant: every workflow that receives the WordPress.org SVN credentials
 * runs only action code pinned to a full-length commit SHA (or an image
 * digest), so that code cannot change without a reviewed commit here.
 *
 * @package sureforms
 * @since 2.14.7
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class Test_Release_Workflows
 *
 * @since 2.14.7
 */
class Test_Release_Workflows extends TestCase {

	/**
	 * Every `uses:` in a workflow that can read the SVN secrets is pinned to a 40-character commit SHA or a sha256 image digest.
	 *
	 * @return void
	 */
	public function test_svn_credential_workflows_pin_actions_to_commit_sha() {
		if ( ! file_exists( SRFM_DIR . '.github/workflows/push-to-deploy.yml' ) ) {
			$this->markTestSkipped( 'Release workflows are not present in this checkout.' );
		}

		$files = glob( SRFM_DIR . '.github/workflows/*.y*ml' );
		$files = is_array( $files ) ? $files : [];

		$checked = 0;
		foreach ( $files as $file ) {
			$yaml = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local repository file, not a remote URL.
			// Dot and bracket access to SVN_*, the whole secrets object, or inherited secrets.
			if ( ! preg_match( '/secrets\s*(?:\.\s*SVN_|\[\s*[\'"]SVN_)|toJSON\(\s*secrets\s*\)|secrets:\s*inherit/', $yaml ) ) {
				continue;
			}
			$checked++;

			// Matches block-style and flow-style steps.
			preg_match_all( '/(?:^\s*(?:-\s+)?|[{,]\s*)uses:\s*[\'"]?([^\s\'",}#]+)/m', $yaml, $matches );
			$this->assertNotEmpty( $matches[1], basename( $file ) . ' references SVN secrets but no action was found.' );

			foreach ( $matches[1] as $ref ) {
				if ( 0 === strpos( $ref, './' ) ) {
					// Local actions are code from this repository, reviewed with it.
					continue;
				}
				$this->assertMatchesRegularExpression(
					'/@(?:[0-9a-f]{40}|sha256:[0-9a-f]{64})$/',
					$ref,
					basename( $file ) . " runs {$ref} with the SVN credentials; pin it to a full commit SHA."
				);
			}
		}

		// The deploy and asset/readme workflows must be found, or this test proves nothing.
		$this->assertGreaterThanOrEqual( 2, $checked, 'No workflow referencing the SVN secrets was found.' );
	}
}
