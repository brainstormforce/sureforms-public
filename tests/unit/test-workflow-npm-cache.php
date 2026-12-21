<?php
/**
 * Tests for dependency caching in the GitHub Actions workflows.
 *
 * Invariant: a workflow that builds or publishes the plugin, or that runs
 * branch code in the default branch's cache scope, neither restores nor saves
 * a GitHub Actions dependency cache. The shipped build always installs
 * dependencies from the registry against package-lock.json.
 *
 * @package sureforms
 * @since 2.14.7
 */

use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class Test_Workflow_Npm_Cache
 *
 * @since 2.14.7
 */
class Test_Workflow_Npm_Cache extends TestCase {

	/**
	 * Release and default-branch-scope workflows use no dependency cache.
	 *
	 * Release workflows: those that package the plugin (build-zip.sh) or hold
	 * the WordPress.org SVN credentials. Default-branch-scope workflows: those
	 * triggered by issue_comment, pull_request_target or workflow_run.
	 *
	 * @return void
	 */
	public function test_release_and_default_branch_workflows_disable_dependency_cache() {
		$files = glob( SRFM_DIR . '.github/workflows/*.y*ml' );
		$files = is_array( $files ) ? $files : [];

		$checked = [];
		foreach ( $files as $file ) {
			$yaml = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local repository file, not a remote URL.
			$name = basename( $file );

			$is_release        = false !== strpos( $yaml, 'build-zip.sh' ) || false !== strpos( $yaml, 'secrets.SVN_' );
			$is_default_branch = (bool) preg_match( '/^[^#\n]*\b(?:issue_comment|pull_request_target|workflow_run)\b/m', $yaml );
			if ( ! $is_release && ! $is_default_branch ) {
				continue;
			}
			$checked[] = $name;

			$this->assertDoesNotMatchRegularExpression( '/^\s*cache\s*:/m', $yaml, "{$name} must not set a setup-node cache." );
			$this->assertDoesNotMatchRegularExpression( '/uses:\s*[\'"]?actions\/cache\b/', $yaml, "{$name} must not use actions/cache." );

			// setup-node turns caching on by itself when package.json names npm as packageManager; every step must opt out.
			$setup_node_steps = preg_match_all( '/uses:\s*[\'"]?actions\/setup-node@/', $yaml );
			$opted_out        = preg_match_all( '/^\s*package-manager-cache\s*:\s*[\'"]?false[\'"]?\s*$/m', $yaml );
			$this->assertSame( $setup_node_steps, $opted_out, "{$name}: every actions/setup-node step needs package-manager-cache: false." );
		}

		// The release-draft, deploy, asset-update and /i18n workflows must all be found, or this test proves nothing.
		foreach ( [ 'release-tag-draft.yml', 'push-to-deploy.yml', 'push-asset-readme-update.yml', 'update-translations.yml' ] as $expected ) {
			$this->assertContains( $expected, $checked, "{$expected} was not classified as a release or default-branch workflow." );
		}
	}
}
