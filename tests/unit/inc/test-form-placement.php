<?php
/**
 * Class Test_Form_Placement
 *
 * @package sureforms
 */

use SRFM\Inc\Form_Placement;

/**
 * Where forms are shown: blocks, shortcodes, Elementor and Bricks pages.
 */
class Test_Form_Placement extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Forms from other test classes would count in the summary. Their pages
		// can stay: they name other forms' IDs.
		foreach ( get_posts( [ 'post_type' => SRFM_FORMS_POST_TYPE, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ] ) as $id ) {
			wp_delete_post( $id, true );
		}
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * A published form, with Instant Form on or off.
	 *
	 * @param bool $instant Instant Form on.
	 * @return int
	 */
	private function form( $instant = false ) {
		$id = self::factory()->post->create(
			[
				'post_type'   => SRFM_FORMS_POST_TYPE,
				'post_status' => 'publish',
			]
		);
		update_post_meta( $id, '_srfm_instant_form_settings', [ 'enable_instant_form' => $instant ] );
		return $id;
	}

	/**
	 * A page.
	 *
	 * @param string $content Content.
	 * @param string $status  Status.
	 * @return int
	 */
	private function page( $content = '', $status = 'publish' ) {
		return self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => $status,
				'post_content' => $content,
			]
		);
	}

	/**
	 * A form is found by its block or either shortcode.
	 *
	 * @return void
	 */
	public function test_find_by_its_block_or_either_shortcode() {
		$block     = $this->form();
		$double    = $this->form();
		$single    = $this->form();
		$block_on  = $this->page( '<!-- wp:srfm/form {"id":' . $block . ',"formTheme":"inherit"} /-->' );
		$double_on = $this->page( '[sureforms id="' . $double . '"]' );
		$this->page( "[sureforms id='" . $single . "']" );

		$this->assertSame( $block_on, Form_Placement::find( $block )['page_id'] );
		$this->assertSame( 'block', Form_Placement::find( $block )['method'] );
		$this->assertSame( $double_on, Form_Placement::find( $double )['page_id'] );
		$this->assertSame( 'shortcode', Form_Placement::find( $single )['method'] );
	}

	/**
	 * A form only in a synced pattern, template part or menu is not on a page
	 * a visitor can open; once a page has it, that page is found.
	 *
	 * @return void
	 */
	public function test_find_skips_patterns_templates_and_menus() {
		$form  = $this->form();
		$block = '<!-- wp:srfm/form {"id":' . $form . '} /-->';
		foreach ( [ 'wp_block', 'wp_template_part', 'wp_navigation' ] as $type ) {
			self::factory()->post->create(
				[
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_content' => $block,
				]
			);
		}
		$this->assertNull( Form_Placement::find( $form ) );

		$page = $this->page( $block );
		$this->assertSame( $page, Form_Placement::find( $form )['page_id'] );
	}

	public function test_a_block_is_found_whatever_the_order_of_its_attributes() {
		$form  = $this->form();
		$other = $this->form();
		// As the block editor saves it: blockId first, and nested in a group.
		$page = $this->page( '<!-- wp:group --><div class="wp-block-group"><!-- wp:srfm/form {"blockId":"b2ef493f","id":' . $form . '} /--></div><!-- /wp:group -->' );
		// Another form's block, with this form's id only in a title.
		$this->page( wp_slash( '<!-- wp:srfm/form {"formTitle":"Copy of \\"id\\":' . $form . '}","id":' . $other . '} /-->' ) );

		$this->assertSame( $page, Form_Placement::find( $form )['page_id'] );
		$this->assertSame( 'block', Form_Placement::find( $form )['method'] );
		$this->assertTrue( Form_Placement::page_has_form( $page, $form ) );
		$this->assertFalse( Form_Placement::page_has_form( $page, $other ) );
		$this->assertSame( 2, Form_Placement::summary()['block'], 'Both forms are on a page as a block.' );
	}

	public function test_a_form_is_found_in_elementor_and_bricks_pages() {
		$elementor = $this->form();
		$bricks    = $this->form();
		$el_page   = $this->page();
		$br_page   = $this->page();
		update_post_meta( $el_page, '_elementor_data', wp_slash( wp_json_encode( [ [ 'widgetType' => 'sureforms_form', 'settings' => [ 'srfm_form_block' => (string) $elementor ] ] ] ) ) );
		update_post_meta( $br_page, '_bricks_page_content_2', [ [ 'name' => 'sureforms', 'settings' => [ 'form-id' => (string) $bricks ] ] ] );

		$this->assertSame( 'elementor', Form_Placement::find( $elementor )['method'] );
		$this->assertSame( $el_page, Form_Placement::find( $elementor )['page_id'] );
		$this->assertSame( 'bricks', Form_Placement::find( $bricks )['method'] );
		$this->assertTrue( Form_Placement::page_has_form( $el_page, $elementor ) );
		$this->assertTrue( Form_Placement::page_has_form( $br_page, $bricks ) );
		$this->assertFalse( Form_Placement::page_has_form( $br_page, $elementor ) );
	}

	public function test_a_bricks_page_with_an_integer_form_id_is_found() {
		$form  = $this->form();
		$other = $this->form();
		$page  = $this->page();
		// As an imported or code-built Bricks page can store it.
		update_post_meta( $page, '_bricks_page_content_2', [ [ 'name' => 'sureforms', 'settings' => [ 'form-id' => $form ] ] ] );

		$this->assertSame( $page, Form_Placement::find( $form )['page_id'] );
		$this->assertSame( 'bricks', Form_Placement::find( $form )['method'] );
		$this->assertTrue( Form_Placement::page_has_form( $page, $form ) );
		$this->assertFalse( Form_Placement::page_has_form( $page, $other ) );
		$this->assertNull( Form_Placement::find( $other ) );
	}

	public function test_only_published_pages_count_and_ids_do_not_overlap() {
		$form  = $this->form();
		$other = $this->form();
		$this->page( '<!-- wp:srfm/form {"id":' . $form . '} /-->', 'draft' );
		$this->page( '<!-- wp:srfm/form {"id":' . $form . '1} /-->' );

		$this->assertNull( Form_Placement::find( $form ), 'A draft page, or form 51 for form 5, is not this form on the site.' );
		$this->assertNull( Form_Placement::find( $other ) );
	}

	public function test_summary_counts_how_forms_reach_visitors() {
		$instant_only = $this->form( true );
		$both         = $this->form( true );
		$page_only    = $this->form();
		$this->form();
		$this->page( '<!-- wp:srfm/form {"id":' . $both . '} /-->[sureforms id="' . $page_only . '"]' );

		$summary = Form_Placement::summary();

		$this->assertSame( 4, $summary['published'] );
		$this->assertSame( 2, $summary['instant'] );
		$this->assertSame( 2, $summary['embedded'] );
		$this->assertSame( 1, $summary['both'] );
		$this->assertSame( 1, $summary['neither'] );
		$this->assertSame( 1, $summary['block'] );
		$this->assertSame( 1, $summary['shortcode'] );
		$this->assertSame( 0, $summary['elementor'] );
		unset( $instant_only );
	}

	/**
	 * A block editor page is edited in the block editor.
	 *
	 * @return void
	 */
	public function test_edit_url_of_a_block_editor_page() {
		$page = $this->page();
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->assertSame( '', Form_Placement::page_builder( $page ), 'Elementor meta alone, with Elementor inactive, is not a builder page.' );
		$this->assertStringContainsString( 'post.php?post=' . $page . '&action=edit', Form_Placement::edit_url( $page ) );
	}

	/**
	 * The oldest page showing a form is returned, with its title and link.
	 *
	 * @return void
	 */
	public function test_find_returns_the_oldest_page_with_its_title_and_link() {
		$form = $this->form();
		$this->assertNull( Form_Placement::find( 0 ), 'No form ID, no page.' );
		$this->assertNull( Form_Placement::find( $form ), 'A form on no page is not found.' );

		$oldest = $this->page( '[sureforms id="' . $form . '"]' );
		$newer  = $this->page( '<!-- wp:srfm/form {"id":' . $form . '} /-->' );
		$builds = $this->page();
		update_post_meta( $builds, '_elementor_data', wp_slash( wp_json_encode( [ [ 'settings' => [ 'srfm_form_block' => (string) $form ] ] ] ) ) );
		wp_update_post(
			[
				'ID'         => $oldest,
				'post_title' => 'Contact us',
			]
		);

		$found = Form_Placement::find( (string) $form );

		$this->assertSame( [ 'page_id', 'title', 'url', 'method' ], array_keys( $found ) );
		$this->assertSame( $oldest, $found['page_id'], 'The oldest page wins, whatever the way it shows the form.' );
		$this->assertSame( 'shortcode', $found['method'] );
		$this->assertSame( 'Contact us', $found['title'] );
		$this->assertSame( get_permalink( $oldest ), $found['url'] );
		unset( $newer );
	}

	/**
	 * A page has a form by block, shortcode or builder, and only that form.
	 *
	 * @return void
	 */
	public function test_page_has_form_by_block_shortcode_or_builder_only_for_that_form() {
		$form  = $this->form();
		$other = $this->form();
		$block = $this->page( '<!-- wp:srfm/form {"id":' . $form . '} /-->' );
		$short = $this->page( "[sureforms id='" . $form . "']" );
		$empty = $this->page( '<p>No form here, not even form ' . $form . '.</p>' );
		$el    = $this->page();
		update_post_meta( $el, '_elementor_data', wp_slash( wp_json_encode( [ [ 'settings' => [ 'srfm_form_block' => $form . '0' ] ] ] ) ) );

		$this->assertTrue( Form_Placement::page_has_form( $block, $form ) );
		$this->assertTrue( Form_Placement::page_has_form( $short, (string) $form ) );
		$this->assertFalse( Form_Placement::page_has_form( $block, $other ) );
		$this->assertFalse( Form_Placement::page_has_form( $empty, $form ) );
		$this->assertFalse( Form_Placement::page_has_form( $el, $form ), 'Form 50 in Elementor is not form 5.' );
		$this->assertFalse( Form_Placement::page_has_form( 0, $form ) );
	}

	/**
	 * Builder meta alone, with no builder loaded, is the block editor.
	 *
	 * @return void
	 */
	public function test_page_builder_is_empty_without_an_active_builder() {
		$page = $this->page();
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		update_post_meta( $page, '_bricks_editor_mode', 'bricks' );

		$this->assertFalse( defined( 'ELEMENTOR_VERSION' ) || defined( 'BRICKS_VERSION' ), 'This test needs neither builder loaded.' );
		$this->assertSame( '', Form_Placement::page_builder( $page ) );
		$this->assertSame( '', Form_Placement::page_builder( $this->page() ) );
	}

	/**
	 * Defines ELEMENTOR_VERSION, so it runs on its own.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_page_builder_and_edit_url_for_an_elementor_page() {
		define( 'ELEMENTOR_VERSION', '3.0.0' );
		$elementor = $this->page();
		$plain     = $this->page();
		update_post_meta( $elementor, '_elementor_edit_mode', 'builder' );
		// A separate process restarts the factory's login and email sequence,
		// which can clash with users left by earlier tests: keep both unique.
		$login = uniqid( 'srfm_placement_' );
		wp_set_current_user(
			self::factory()->user->create(
				[
					'role'       => 'administrator',
					'user_login' => $login,
					'user_email' => $login . '@example.org',
				]
			)
		);

		$this->assertSame( 'elementor', Form_Placement::page_builder( $elementor ) );
		$this->assertSame( '', Form_Placement::page_builder( $plain ), 'Elementor active, but this page is not built with it.' );
		$this->assertSame( admin_url( 'post.php?post=' . $elementor . '&action=elementor' ), Form_Placement::edit_url( $elementor ) );
		$this->assertStringContainsString( 'post.php?post=' . $plain . '&action=edit', Form_Placement::edit_url( $plain ) );
	}

	/**
	 * Defines BRICKS_VERSION, so it runs on its own.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_page_builder_and_edit_url_for_a_bricks_page() {
		define( 'BRICKS_VERSION', '1.9.0' );
		$bricks = $this->page();
		update_post_meta( $bricks, '_bricks_editor_mode', 'bricks' );
		update_post_meta( $bricks, '_elementor_edit_mode', 'builder' );

		$this->assertSame( 'bricks', Form_Placement::page_builder( $bricks ), 'Elementor meta without Elementor loaded does not count.' );
		$this->assertSame( add_query_arg( 'bricks', 'run', get_permalink( $bricks ) ), Form_Placement::edit_url( $bricks ) );
		$this->assertStringContainsString( 'bricks=run', Form_Placement::edit_url( $bricks ) );
	}

	/**
	 * A user who cannot edit the page gets no edit link.
	 *
	 * @return void
	 */
	public function test_edit_url_is_empty_for_a_user_who_cannot_edit() {
		$page = $this->page();
		wp_set_current_user( 0 );

		$this->assertSame( '', Form_Placement::edit_url( $page ) );
	}

	/**
	 * The newest draft page holding the form's own block, for a user who can
	 * edit it. Another block's "id", a published page, or a user who cannot
	 * edit the page does not count.
	 */
	public function test_find_draft() {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$form  = $this->form();
		$other = $this->form();

		$this->assertNull( Form_Placement::find_draft( $form ), 'No page yet.' );

		// Another block holds the id; the form block is a different form's.
		self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_content' => '<!-- wp:srfm/form {"id":' . $other . '} /--><!-- wp:image {"id":' . $form . '} /-->',
			]
		);
		$this->assertNull( Form_Placement::find_draft( $form ), "Another block's id." );

		self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:srfm/form {"id":' . $form . '} /-->',
			]
		);
		$this->assertNull( Form_Placement::find_draft( $form ), 'Published, not a draft.' );

		$draft = self::factory()->post->create(
			[
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => "Bob's page",
				'post_content' => '<!-- wp:srfm/form {"blockId":"a1","id":' . $form . '} /-->',
			]
		);
		$found = Form_Placement::find_draft( $form );
		$this->assertSame( $draft, $found['id'] );
		$this->assertSame( "Bob\u{2019}s page", $found['title'] );
		$this->assertSame( Form_Placement::edit_url( $draft ), $found['edit_url'] );

		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		$this->assertNull( Form_Placement::find_draft( $form ), 'Cannot edit it.' );
	}
}
