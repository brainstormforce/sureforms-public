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

	public function test_a_form_is_found_by_its_block_or_either_shortcode() {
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

	public function test_a_block_editor_page_is_edited_in_the_block_editor() {
		$page = $this->page();
		update_post_meta( $page, '_elementor_edit_mode', 'builder' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$this->assertSame( '', Form_Placement::page_builder( $page ), 'Elementor meta alone, with Elementor inactive, is not a builder page.' );
		$this->assertStringContainsString( 'post.php?post=' . $page . '&action=edit', Form_Placement::edit_url( $page ) );
	}
}
