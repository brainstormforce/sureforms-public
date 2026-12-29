<?php
/**
 * Class Test_Fluent_Importer
 *
 * Coverage for the Fluent Forms importer. Fixtures mirror real Fluent JSON
 * (doc 01 shapes + a kitchen-sink form dumped from a live Fluent 6.2 site in
 * fixtures/fluent-kitchen-sink.json). A couple of tests go through real
 * `fluentform_forms` / `fluentform_form_meta` tables to exercise the loaders.
 *
 * @package sureforms
 */

use SRFM\Inc\Migrator\Importers\Fluent_Importer;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

class Test_Fluent_Importer extends TestCase {

	/**
	 * Whether this test created the Fluent tables.
	 *
	 * @var bool
	 */
	private $tables_created = false;

	/**
	 * @return Fluent_Importer
	 */
	private function make_importer( $in_operators = true ) {
		return new class( $in_operators ) extends Fluent_Importer {
			/**
			 * @var bool
			 */
			private $in_ops;

			/**
			 * @param bool $in_ops Whether Pro's `_IN_` operators are available.
			 */
			public function __construct( $in_ops ) {
				parent::__construct();
				$this->in_ops = $in_ops;
			}

			public function exist() {
				return true;
			}

			/**
			 * Stands in for "Premium active but older than its Fluent overlay".
			 *
			 * @var bool
			 */
			public $outdated = false;

			/**
			 * @return bool
			 */
			protected function in_operators_available() {
				return $this->in_ops;
			}

			/**
			 * @return bool
			 */
			protected function premium_outdated() {
				return $this->outdated;
			}

			/**
			 * @param array<string,mixed> $form Source descriptor.
			 * @return string
			 */
			public function build_form_content_public( array $form ) {
				return $this->build_form_content( $form );
			}

			/**
			 * @param array<string,mixed> $form Source descriptor.
			 * @return array<string,mixed>
			 */
			public function get_form_metas_public( array $form ) {
				$this->build_form_content( $form );
				return $this->get_form_metas( $form );
			}

			/**
			 * @param array<string,mixed> $form Source descriptor.
			 * @return int
			 */
			public function source_id_public( array $form ) {
				return $this->get_source_form_id( $form );
			}

			/**
			 * @param array<string,mixed> $form Source descriptor.
			 * @return string
			 */
			public function source_name_public( array $form ) {
				return $this->get_source_form_name( $form );
			}

			/**
			 * @return array<int,array<string,mixed>>
			 */
			public function source_forms_public() {
				return $this->get_source_forms();
			}

			/**
			 * @param int                 $post_id Post.
			 * @param array<string,mixed> $metas   Metas.
			 * @return int
			 */
			public function update_public( $post_id, array $metas ) {
				return $this->update_form_post( $post_id, [ 'id' => 3, 'name' => 'Contact' ], '', $metas );
			}

			/**
			 * Build a form, then insert it (or update $post_id) as import_forms() would.
			 *
			 * @param array<string,mixed> $form    Source descriptor.
			 * @param int                 $post_id Existing post to update; 0 inserts.
			 * @return int
			 */
			public function save_public( array $form, $post_id = 0 ) {
				$markup = $this->build_form_content( $form );
				$metas  = $this->get_form_metas( $form );
				return $post_id
					? $this->update_form_post( $post_id, $form, $markup, $metas )
					: $this->insert_form_post( $form, $markup, $metas, 'draft' );
			}

			/**
			 * @return array<int,string>
			 */
			public function notes() {
				return $this->unsupported_fields;
			}
		};
	}

	/**
	 * Pre-hydrated descriptor.
	 *
	 * @param array<int,array<string,mixed>> $fields Fluent elements.
	 * @param array<string,mixed>            $meta   Grouped meta.
	 * @param array<string,mixed>            $extra  Extra form_fields root keys.
	 * @return array<string,mixed>
	 */
	private function form( array $fields, array $meta = [], array $extra = [] ) {
		return [
			'id'          => 3,
			'name'        => 'Contact',
			'form_fields' => array_merge( [ 'fields' => $fields ], $extra ),
			'meta'        => $meta,
		];
	}

	/**
	 * Kitchen-sink fixture (real Fluent 6.2 dump).
	 *
	 * @return array{form_fields:array<string,mixed>,meta_rows:array<int,array<string,string>>}
	 */
	private function kitchen_sink() {
		$raw = (string) file_get_contents( __DIR__ . '/fixtures/fluent-kitchen-sink.json' );
		return json_decode( $raw, true );
	}

	/**
	 * Group meta rows the way the importer's loader does.
	 *
	 * @param array<int,array<string,string>> $rows Rows.
	 * @return array<string,mixed>
	 */
	private function group_meta( array $rows ) {
		$out = [];
		foreach ( $rows as $row ) {
			$value = json_decode( $row['value'], true );
			$value = null === $value ? $row['value'] : $value;
			if ( in_array( $row['meta_key'], [ 'notifications', 'confirmations' ], true ) || preg_match( '/_feeds?$/', $row['meta_key'] ) ) {
				$out[ $row['meta_key'] ][] = $value;
			} else {
				$out[ $row['meta_key'] ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Text input element in Fluent's shape.
	 *
	 * @param string              $name  Field name.
	 * @param string              $label Label.
	 * @param array<string,mixed> $extra Merged into the element.
	 * @return array<string,mixed>
	 */
	private function text( $name, $label, array $extra = [] ) {
		return array_replace_recursive(
			[
				'element'    => 'input_text',
				'attributes' => [
					'type'        => 'text',
					'name'        => $name,
					'value'       => '',
					'placeholder' => '',
					'maxlength'   => '',
				],
				'settings'   => [
					'label'              => $label,
					'help_message'       => '',
					'validation_rules'   => [ 'required' => [ 'value' => false, 'message' => 'This field is required', 'global' => true ] ],
					'conditional_logics' => [],
				],
			],
			$extra
		);
	}

	/**
	 * Select element.
	 *
	 * @param string              $name  Name.
	 * @param array<string,mixed> $extra Merged.
	 * @return array<string,mixed>
	 */
	private function select( $name, array $extra = [] ) {
		return array_replace_recursive(
			[
				'element'    => 'select',
				'attributes' => [ 'name' => $name, 'value' => '' ],
				'settings'   => [
					'label'              => 'Department',
					'placeholder'        => '- Select -',
					'advanced_options'   => [
						[ 'label' => 'Sales Team', 'value' => 'sales', 'calc_value' => '' ],
						[ 'label' => 'Support Team', 'value' => 'support', 'calc_value' => '' ],
					],
					'validation_rules'   => [ 'required' => [ 'value' => false ] ],
					'conditional_logics' => [],
				],
			],
			$extra
		);
	}

	/**
	 * Decode block attrs for the first block of the given name.
	 *
	 * @param string $markup Markup.
	 * @param string $block  Block name.
	 * @param int    $nth    Occurrence.
	 * @return array<string,mixed>
	 */
	private function attrs( $markup, $block, $nth = 0 ) {
		$blocks = [];
		foreach ( parse_blocks( $markup ) as $b ) {
			if ( $b['blockName'] === $block ) {
				$blocks[] = $b['attrs'];
			}
			foreach ( $b['innerBlocks'] as $inner ) {
				if ( $inner['blockName'] === $block ) {
					$blocks[] = $inner['attrs'];
				}
			}
		}
		$this->assertArrayHasKey( $nth, $blocks, "No {$block} #{$nth} in markup" );
		return $blocks[ $nth ];
	}

	/**
	 * Metas Pro registers (Conditional Emails + Additional Form Restrictions).
	 * Registered here as stand-ins, so the default case is "Pro active";
	 * tests for a free-only site unregister them.
	 *
	 * @var array<int,string>
	 */
	private const PRO_METAS = [ '_srfm_email_conditional_meta', '_srfm_additional_form_restriction' ];

	/**
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		foreach ( self::PRO_METAS as $key ) {
			register_post_meta(
				SRFM_FORMS_POST_TYPE,
				$key,
				[
					'type'   => 'string',
					'single' => true,
				]
			);
		}
	}

	/**
	 * @return void
	 */
	public function tear_down() {
		foreach ( self::PRO_METAS as $key ) {
			unregister_post_meta( SRFM_FORMS_POST_TYPE, $key );
		}
		remove_all_filters( 'srfm_migrator_preprocess_template' );
		remove_all_filters( 'srfm_migrator_tag_to_template_map' );
		remove_all_filters( 'srfm_migrator_block_template' );
		delete_option( 'srfm_security_settings_options' );
		$this->drop_tables();
		$ids = get_posts(
			[
				'post_type'      => SRFM_FORMS_POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			]
		);
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
		delete_option( 'srfm_imported_forms_map' );
		parent::tear_down();
	}

	/**
	 * Create Fluent's two core tables with the given forms.
	 *
	 * @param array<int,array{id:int,title:string,form_fields:string,meta:array<int,array{0:string,1:string}>}> $forms Forms.
	 * @return void
	 */
	private function create_tables( array $forms ) {
		global $wpdb;
		$f = $wpdb->prefix . 'fluentform_forms';
		$m = $wpdb->prefix . 'fluentform_form_meta';
		// phpcs:disable WordPress.DB
		$wpdb->query( "DROP TABLE IF EXISTS {$f}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$m}" );
		$wpdb->query( "CREATE TABLE {$f} ( id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, status VARCHAR(45) DEFAULT 'Draft', form_fields LONGTEXT NULL, type VARCHAR(45) NULL, has_payment TINYINT(1) DEFAULT 0 )" );
		$wpdb->query( "CREATE TABLE {$m} ( id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, form_id INT UNSIGNED NULL, meta_key VARCHAR(255) NOT NULL, value LONGTEXT NULL )" );
		foreach ( $forms as $form ) {
			$wpdb->insert( $f, [ 'id' => $form['id'], 'title' => $form['title'], 'form_fields' => $form['form_fields'], 'type' => 'form' ] );
			foreach ( $form['meta'] as $row ) {
				$wpdb->insert( $m, [ 'form_id' => $form['id'], 'meta_key' => $row[0], 'value' => $row[1] ] );
			}
		}
		// phpcs:enable
		$this->tables_created = true;
	}

	/**
	 * @return void
	 */
	private function drop_tables() {
		if ( ! $this->tables_created ) {
			return;
		}
		global $wpdb;
		// phpcs:disable WordPress.DB
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fluentform_forms" );
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}fluentform_form_meta" );
		// phpcs:enable
		$this->tables_created = false;
	}

	/**
	 * Kitchen-sink descriptor.
	 *
	 * @return array<string,mixed>
	 */
	private function kitchen_form() {
		$ks = $this->kitchen_sink();
		return [
			'id'          => 74,
			'name'        => 'Kitchen Sink (QA)',
			'form_fields' => $ks['form_fields'],
			'meta'        => $this->group_meta( $ks['meta_rows'] ),
		];
	}

	/**
	 * Find the decoded first block whose slug matches.
	 *
	 * @param string $markup Markup.
	 * @param string $slug   Slug.
	 * @return array<string,mixed>
	 */
	private function by_slug( $markup, $slug ) {
		foreach ( parse_blocks( $markup ) as $b ) {
			if ( ( $b['attrs']['slug'] ?? '' ) === $slug ) {
				return $b;
			}
		}
		$this->fail( "No block with slug {$slug}" );
	}

	/**
	 * Pro-ish subscriber for the filter-routed methods.
	 *
	 * @return void
	 */
	private function fake_pro() {
		add_filter(
			'srfm_migrator_block_template',
			static function ( $markup, $method, $args, $key ) {
				if ( '' !== $markup || 'fluent' !== $key ) {
					return $markup;
				}
				$names = [
					'date_picker'        => 'srfm/date-picker',
					'date_time_picker'   => 'srfm/time-picker',
					'hidden_field'       => 'srfm/hidden',
					'upload'             => 'srfm/upload',
					'rating'             => 'srfm/rating',
					'nps'                => 'srfm/nps',
					'slider'             => 'srfm/slider',
					'html_block'         => 'srfm/html',
					'page_break'         => 'srfm/page-break',
					'repeater_container' => 'srfm/repeater',
				];
				if ( ! isset( $names[ $method ] ) ) {
					return '';
				}
				$attrs = [
					'label'    => (string) ( $args['label'] ?? '' ),
					'slug'     => (string) ( $args['slug'] ?? '' ),
					'block_id' => 'ffffffff',
				];
				if ( 'repeater_container' === $method ) {
					return '<!-- wp:srfm/repeater ' . wp_json_encode( $attrs ) . " -->\n" . $args['children'] . "<!-- /wp:srfm/repeater -->\n";
				}
				if ( isset( $args['date_format'] ) ) {
					$attrs['dateFormat'] = $args['date_format'];
				}
				return '<!-- wp:' . $names[ $method ] . ' ' . wp_json_encode( $attrs ) . " /-->\n";
			},
			10,
			4
		);
	}

	/**
	 * @return void
	 */
	public function test_exist() {
		$importer = new Fluent_Importer();
		if ( defined( 'FLUENTFORM' ) || function_exists( 'wpFluentForm' ) ) {
			$this->assertTrue( $importer->exist() );
			return;
		}
		$this->assertFalse( $importer->exist(), 'No plugin and no tables → not installed.' );

		$this->create_tables( [] );
		$this->assertFalse( ( new Fluent_Importer() )->exist(), 'Empty table → not installed.' );

		$this->create_tables( [ [ 'id' => 1, 'title' => 'A', 'form_fields' => '{"fields":[]}', 'meta' => [] ] ] );
		$this->assertTrue( ( new Fluent_Importer() )->exist(), 'Rows present even with Fluent deactivated → installed.' );
	}

	/**
	 * @return void
	 */
	public function test_default_field_map() {
		$map = ( new Fluent_Importer() )->default_field_map();
		$this->assertSame( 'input', $map['input_text'] );
		$this->assertSame( 'email', $map['input_email'] );
		$this->assertSame( 'dropdown', $map['select'] );
		$this->assertSame( 'multi_choice', $map['input_checkbox'] );
		$this->assertSame( 'date_picker', $map['input_date'] );
		$this->assertSame( 'upload', $map['input_file'] );
		$this->assertSame( 'html_block', $map['custom_html'] );
		$this->assertArrayNotHasKey( 'address', $map, 'Address is a composite handled inline.' );
	}

	/**
	 * Listing is id + title only, read from the real table.
	 *
	 * @return void
	 */
	public function test_get_source_forms() {
		$this->create_tables(
			[
				[ 'id' => 2, 'title' => 'Second', 'form_fields' => '{"fields":[]}', 'meta' => [] ],
				[ 'id' => 1, 'title' => 'First', 'form_fields' => '{"fields":[]}', 'meta' => [] ],
			]
		);
		$forms = $this->make_importer()->source_forms_public();
		$this->assertSame(
			[
				[ 'id' => 1, 'name' => 'First' ],
				[ 'id' => 2, 'name' => 'Second' ],
			],
			$forms
		);
	}

	/**
	 * @return void
	 */
	public function test_get_source_form_id() {
		$importer = $this->make_importer();
		$this->assertSame( 7, $importer->source_id_public( [ 'id' => '7' ] ) );
		$this->assertSame( 0, $importer->source_id_public( [] ) );
	}

	/**
	 * @return void
	 */
	public function test_get_source_form_name() {
		$importer = $this->make_importer();
		$this->assertSame( 'Contact', $importer->source_name_public( [ 'name' => 'Contact' ] ) );
		$this->assertSame( '(untitled Fluent form)', $importer->source_name_public( [] ) );
	}

	/**
	 * Real kitchen-sink form: every element lands where the plan says.
	 *
	 * @return void
	 */
	public function test_build_form_content_kitchen_sink_free_only() {
		$importer = $this->make_importer();
		$markup   = $importer->build_form_content_public( $this->kitchen_form() );

		// Name → visible sub-inputs at 50/50, deterministic ids.
		$first = $this->by_slug( $markup, 'names-first-name' );
		$this->assertSame( 50, $first['attrs']['fieldWidth'] );
		$this->assertSame( substr( md5( 'fluent:74:names:first_name' ), 0, 8 ), $first['attrs']['block_id'] );
		$this->by_slug( $markup, 'names-last-name' );

		// maxlength → textLength; unset maxlength → no textLength (never 0).
		$this->assertSame( 60, $this->by_slug( $markup, 'company' )['attrs']['textLength'] );
		$this->assertArrayNotHasKey( 'textLength', $this->by_slug( $markup, 'col-left' )['attrs'] );
		$this->assertStringNotContainsString( '"textLength":0', $markup );

		// Mask → custom-mask with translated tokens.
		$masked = $this->by_slug( $markup, 'masked' )['attrs'];
		$this->assertSame( 'custom-mask', $masked['inputMask'] );
		$this->assertSame( '(999) 999-9999', $masked['customInputMask'] );

		// Container columns → fieldWidth.
		$this->assertSame( 50, $this->by_slug( $markup, 'website' )['attrs']['fieldWidth'] );

		// Multi-select dropdown with option labels.
		$dropdown = $this->by_slug( $markup, 'dropdown' )['attrs'];
		$this->assertTrue( $dropdown['multiSelect'] );
		$this->assertSame( 'Sales', $dropdown['options'][0]['label'] );

		// Decimal number bounds kept.
		$qty = $this->by_slug( $markup, 'quantity' )['attrs'];
		$this->assertSame( 0.5, $qty['minValue'] );
		$this->assertSame( 99.5, $qty['maxValue'] );
		$this->assertTrue( $qty['isConditionalLogic'] );

		// Address → free srfm/address with reserved child slugs + countries.
		$address = $this->by_slug( $markup, 'address-1' );
		$this->assertSame( 'srfm/address', $address['blockName'] );
		$child_slugs = array_map( static fn( $b ) => $b['attrs']['slug'], $address['innerBlocks'] );
		$this->assertContains( 'address-1-city', $child_slugs );
		$this->assertContains( 'address-1-country', $child_slugs );
		$this->assertStringContainsString( '"slug":"address-2-city"', $markup );

		// Section break → advanced heading; consent mapping.
		$this->assertStringContainsString( 'wp:srfm/advanced-heading', $markup );
		$this->assertSame( 'srfm/checkbox', $this->by_slug( $markup, 'terms' )['blockName'] );
		$this->assertSame( 'srfm/gdpr', $this->by_slug( $markup, 'gdpr' )['blockName'] );
		$this->assertArrayNotHasKey( 'required', $this->by_slug( $markup, 'gdpr' )['attrs'] );

		// Without Pro: date → text input + note; uploads etc. → notes.
		$this->assertSame( 'srfm/input', $this->by_slug( $markup, 'date' )['blockName'] );
		$notes = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( "Kitchen Sink (QA) (Fluent #74): Chained Select 'Chained Select'", $notes );
		$this->assertStringContainsString( "File upload (needs SureForms Premium) 'File Upload'", $notes );
		$this->assertStringContainsString( 'Multi-step layout', $notes );
		$this->assertStringContainsString( "Repeater (needs SureForms Premium; columns imported as separate fields) 'Repeater Field'", $notes );
		$this->assertStringNotContainsString( 'time part dropped', $notes, 'No double note when the date fell back to text.' );

		// All block ids unique.
		preg_match_all( '/"block_id":"([a-f0-9]{8})"/', $markup, $m );
		$this->assertSame( count( $m[1] ), count( array_unique( $m[1] ) ) );
	}

	/**
	 * With a Pro subscriber: date/time/hidden/upload/page-break/repeater are emitted.
	 *
	 * @return void
	 */
	public function test_build_form_content_kitchen_sink_with_pro() {
		$this->fake_pro();
		$importer = $this->make_importer();
		$markup   = $importer->build_form_content_public( $this->kitchen_form() );
		$this->assertSame( 'srfm/date-picker', $this->by_slug( $markup, 'date' )['blockName'] );
		$this->assertSame( 'srfm/time-picker', $this->by_slug( $markup, 'time-only' )['blockName'] );
		$this->assertSame( 2, substr_count( $markup, 'wp:srfm/page-break' ) );
		$this->assertStringContainsString( 'wp:srfm/repeater', $markup );
		$this->assertStringContainsString( 'wp:srfm/upload', $markup );
		// Deterministic id replaces the emitter's.
		$this->assertStringNotContainsString( 'ffffffff', $markup );
		$this->assertStringContainsString( "time part dropped; imported as a date picker) 'Date and Time'", implode( "\n", $importer->notes() ) );

		$metas = $importer->get_form_metas_public( $this->kitchen_form() );
		$pb    = $metas['_srfm_page_break_settings'];
		$this->assertTrue( $pb['is_page_break'] );
		$this->assertSame( 'Basics', $pb['first_page_label'] );
		$this->assertStringContainsString( '"label":"Choices"', $markup );
	}

	/**
	 * Re-import of a form whose Fluent version dropped its routing,
	 * conditional confirmation and captcha: what the import wrote is
	 * cleared (stale email conditions are keyed by notification id and
	 * would gate the wrong notification after renumbering).
	 *
	 * @return void
	 */
	public function test_reimport_clears_what_the_import_wrote() {
		update_option( 'srfm_security_settings_options', [ 'srfm_cf_turnstile_site_key' => 'k', 'srfm_cf_turnstile_secret_key' => 's' ] );
		$good  = [ 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ];
		$rich  = $this->form(
			[ $this->select( 'dept' ), [ 'element' => 'turnstile', 'attributes' => [ 'name' => 'cf-turnstile-response' ], 'settings' => [] ] ],
			[
				'confirmations' => [
					[
						'name'          => 'Sales',
						'active'        => true,
						'redirectTo'    => 'customUrl',
						'customUrl'     => 'https://example.com/s',
						'messageToShow' => '',
						'conditionals'  => $this->conditionals( 'all', [ $good ] ),
					],
				],
				'notifications' => [
					[
						'name'    => 'Routed',
						'enabled' => true,
						'sendTo'  => [
							'type'    => 'routing',
							'routing' => [ [ 'input_value' => 's@example.com', 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ] ],
						],
						'subject' => 'Hi',
						'message' => '{all_data}',
					],
				],
			]
		);
		$post_id = $this->make_importer()->save_public( $rich );
		foreach ( [ '_srfm_email_conditional_meta', '_srfm_conditional_confirmation', '_srfm_captcha_security_type' ] as $key ) {
			$this->assertTrue( metadata_exists( 'post', $post_id, $key ), $key );
		}

		$this->make_importer()->save_public( $this->form( [ $this->select( 'dept' ) ], [ 'notifications' => [] ] ), $post_id );
		foreach ( [ '_srfm_email_conditional_meta', '_srfm_conditional_confirmation', '_srfm_captcha_security_type' ] as $key ) {
			$this->assertFalse( metadata_exists( 'post', $post_id, $key ), $key . ' written by the import is cleared.' );
		}
	}

	/**
	 * Styling the admin set is kept on a re-import when the import never
	 * wrote styling (Fluent's submit button stays left-aligned).
	 *
	 * @return void
	 */
	public function test_reimport_keeps_styling_when_import_never_wrote_it() {
		$form    = [
			'id'          => 4,
			'name'        => 'Plain',
			'form_fields' => [
				'fields'       => [],
				'submitButton' => [ 'settings' => [ 'align' => 'left', 'button_ui' => [ 'text' => 'Send' ] ] ],
			],
			'meta'        => [],
		];
		$post_id = $this->make_importer()->save_public( $form );
		$this->assertNotContains( '_srfm_forms_styling', get_post_meta( $post_id, '_srfm_migrator_written_metas', true ) );

		update_post_meta( $post_id, '_srfm_forms_styling', [ 'submit_button_alignment' => 'center', 'primary_color' => '#123456' ] );
		$this->make_importer()->save_public( $form, $post_id );
		$after = get_post_meta( $post_id, '_srfm_forms_styling', true );
		$this->assertSame( 'center', $after['submit_button_alignment'], 'The import never owned the alignment.' );
		$this->assertSame( '#123456', $after['primary_color'] );
	}

	/**
	 * Fluent Pro's Admin Approval / Double Opt-in send no notification at
	 * submit (only once approved / confirmed); SureForms has neither, so the
	 * notifications are stored off.
	 *
	 * @return void
	 */
	public function test_notifications_held_by_approval_or_optin_are_stored_off() {
		$meta = static fn( array $extra ) => array_merge(
			[
				'notifications' => [
					[
						'name'    => 'Admin',
						'enabled' => true,
						'sendTo'  => [ 'type' => 'email', 'email' => 'a@example.com' ],
						'subject' => 'Hi',
						'message' => '{all_data}',
					],
				],
			],
			$extra
		);
		$cases = [
			'approval' => [ [ 'admin_approval_settings' => [ 'status' => true ] ], false, 'only after admin approval in Fluent Forms' ],
			'optin'    => [ [ 'double_optin_settings' => [ 'status' => true ] ], false, 'only after double opt-in confirmation in Fluent Forms' ],
			'neither'  => [ [ 'admin_approval_settings' => [ 'status' => false ] ], true, '' ],
		];
		foreach ( $cases as $label => [ $extra, $on, $note ] ) {
			$importer = $this->make_importer();
			$metas    = wp_unslash( $importer->get_form_metas_public( $this->rules_form( $meta( $extra ) ) ) );
			$this->assertSame( $on, $metas['_srfm_email_notification'][0]['status'], $label );
			if ( '' !== $note ) {
				$this->assertStringContainsString( 'notification "Admin" is sent ' . $note, implode( "\n", $importer->notes() ), $label );
			}
		}
	}

	/**
	 * No Premium: `_IN_` is unavailable (unknown operators would match).
	 *
	 * @return void
	 */
	public function test_in_operators_available() {
		$this->assertFalse( defined( 'SRFM_PRO_VER' ) );
		$this->assertFalse( $this->call_private( new Fluent_Importer(), 'in_operators_available', [] ) );
	}

	/**
	 * Premium 2.7.1+ evaluates `_IN_`; older builds don't.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_in_operators_available_by_premium_version() {
		define( 'SRFM_PRO_VER', '2.7.1' );
		$this->assertTrue( $this->call_private( new Fluent_Importer(), 'in_operators_available', [] ) );
	}

	/**
	 * Not outdated when Premium is missing (the note says "needs").
	 *
	 * @return void
	 */
	public function test_premium_outdated() {
		$this->assertFalse( $this->call_private( new Fluent_Importer(), 'premium_outdated', [] ) );
	}

	/**
	 * Premium active without its Fluent overlay is outdated.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 *
	 * @return void
	 */
	public function test_premium_outdated_without_overlay() {
		define( 'SRFM_PRO_VER', '2.13.1' );
		$this->assertFalse( class_exists( 'SRFM_Pro\\Inc\\Extensions\\Migrator_Fluent' ) );
		$this->assertTrue( $this->call_private( new Fluent_Importer(), 'premium_outdated', [] ) );
	}

	/**
	 * Without Premium a signature is noted by name, not as the raw key.
	 *
	 * @return void
	 */
	public function test_signature_without_premium_is_named() {
		$importer = $this->make_importer();
		$importer->build_form_content_public(
			$this->form(
				[
					[
						'element'    => 'signature',
						'attributes' => [ 'name' => 'sig' ],
						'settings'   => [ 'label' => 'Sign here' ],
					],
				]
			)
		);
		$notes = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( "Signature (needs SureForms Premium) 'Sign here'", $notes );
	}

	/**
	 * Fluent restrictForm with IP / country / keyword rules.
	 *
	 * @param bool $enabled Master toggle.
	 * @return array<string,mixed>
	 */
	private function guarded_meta( $enabled = true ) {
		return [
			'formSettings' => [
				'restrictions' => [
					'restrictForm' => [
						'enabled' => $enabled,
						'fields'  => [
							'ip'       => [ 'status' => true, 'values' => '10.0.0.1, 10.0.0.2', 'message' => '<b>No</b> IP', 'validation_type' => 'fail_on_condition_met' ],
							'country'  => [ 'status' => true, 'values' => [ 'us', 'CA' ], 'message' => 'Region', 'validation_type' => 'success_on_condition_met' ],
							'keywords' => [ 'status' => true, 'values' => 'spam, casino', 'message' => '' ],
						],
					],
				],
			],
		];
	}

	/**
	 * IP / country / keyword restrictions map onto Premium's restriction
	 * slices (block vs allow follows Fluent's validation_type).
	 *
	 * @return void
	 */
	public function test_guard_restrictions_are_imported() {
		$key      = '_srfm_additional_form_restriction';
		$importer = $this->make_importer();
		$post_id  = $importer->save_public( $this->rules_form( $this->guarded_meta() ) );
		$row      = json_decode( (string) get_post_meta( $post_id, $key, true ), true );

		$this->assertSame( [ 'status' => true, 'mode' => 'block', 'ips' => '10.0.0.1, 10.0.0.2', 'message' => 'No IP' ], $row['ip'] );
		$this->assertSame( [ 'status' => true, 'mode' => 'allow', 'countries' => 'US, CA', 'message' => 'Region' ], $row['country'] );
		$this->assertSame( [ 'status' => true, 'keywords' => 'spam, casino' ], $row['keyword'], 'Empty Fluent message keeps the Premium default.' );
		$written = get_post_meta( $post_id, '_srfm_migrator_written_metas', true );
		$this->assertContains( $key . ':ip', $written );
		$this->assertContains( $key . ':keyword', $written );
		$this->assertStringNotContainsString( 'IP / country / keyword', implode( "\n", $importer->notes() ) );

		// Admin adds a password; Fluent turns the restrictions off: the
		// imported slices switch off, the password stays.
		$row['password'] = [ 'status' => true, 'password' => 's' ];
		update_post_meta( $post_id, $key, wp_slash( (string) wp_json_encode( $row ) ) );
		$this->make_importer()->save_public( $this->rules_form( $this->guarded_meta( false ) ), $post_id );
		$row = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
		$this->assertFalse( $row['ip']['status'] );
		$this->assertFalse( $row['country']['status'] );
		$this->assertFalse( $row['keyword']['status'] );
		$this->assertSame( '10.0.0.1, 10.0.0.2', $row['ip']['ips'] );
		$this->assertSame( [ 'status' => true, 'password' => 's' ], $row['password'] );
	}

	/**
	 * An IP rule the admin set in SureForms (never written by the import)
	 * survives a re-import whose Fluent form has no restrictions.
	 *
	 * @return void
	 */
	public function test_reimport_keeps_guard_the_admin_set() {
		$key     = '_srfm_additional_form_restriction';
		$post_id = $this->make_importer()->save_public( $this->rules_form( [] ) );
		update_post_meta( $post_id, $key, wp_slash( (string) wp_json_encode( [ 'ip' => [ 'status' => true, 'mode' => 'block', 'ips' => '1.2.3.4' ] ] ) ) );
		$this->make_importer()->save_public( $this->rules_form( [] ), $post_id );
		$row = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
		$this->assertTrue( $row['ip']['status'] );
	}

	/**
	 * Without Premium the restrictions are noted, nothing is written, and on
	 * re-import slices an earlier import wrote stay on and stay owned.
	 *
	 * @return void
	 */
	public function test_guard_restrictions_without_premium() {
		$key     = '_srfm_additional_form_restriction';
		$post_id = $this->make_importer()->save_public( $this->rules_form( $this->guarded_meta() ) );
		$this->assertTrue( json_decode( (string) get_post_meta( $post_id, $key, true ), true )['ip']['status'] );

		unregister_post_meta( SRFM_FORMS_POST_TYPE, $key );
		$importer = $this->make_importer();
		$importer->save_public( $this->rules_form( $this->guarded_meta() ), $post_id );
		$this->assertStringContainsString( 'IP / country / keyword restrictions (needs SureForms Premium; not imported)', implode( "\n", $importer->notes() ) );
		$this->assertTrue( json_decode( (string) get_post_meta( $post_id, $key, true ), true )['ip']['status'], 'Premium missing must not open the form.' );
		$this->assertContains( $key . ':ip', get_post_meta( $post_id, '_srfm_migrator_written_metas', true ) );

		$fresh = $this->make_importer()->save_public( $this->rules_form( $this->guarded_meta() ) );
		$this->assertFalse( metadata_exists( 'post', $fresh, $key ) );
	}

	/**
	 * Upload limits: whole MB pass through; anything else rounds up (never
	 * rejects a file Fluent accepted) with a note.
	 *
	 * @return void
	 */
	public function test_upload_size_limit_rounding_is_noted() {
		$importer = $this->make_importer();
		$upload   = static fn( $bytes ) => [
			'label'            => 'CV',
			'validation_rules' => [ 'max_file_size' => [ 'value' => $bytes ] ],
		];

		$exact = $this->call_private( $importer, 'upload_args', [ $upload( 2 * 1048576 ), 'input_file' ] );
		$this->assertSame( 2, $exact['file_size_limit'] );
		$this->assertStringNotContainsString( 'rounded up', implode( "\n", $importer->notes() ) );

		$small = $this->call_private( $importer, 'upload_args', [ $upload( 512000 ), 'input_file' ] );
		$this->assertSame( 1, $small['file_size_limit'] );
		$this->assertStringContainsString( "Maximum file size rounded up to 1 MB (SureForms sets limits in whole MB) 'CV'", implode( "\n", $importer->notes() ) );
	}

	/**
	 * `revision` rows (full form snapshots) are not loaded; other repeating
	 * rows still group into lists.
	 *
	 * @return void
	 */
	public function test_load_form_meta_skips_revisions() {
		$this->create_tables(
			[
				[
					'id'          => 7,
					'title'       => 'R',
					'form_fields' => '{"fields":[]}',
					'meta'        => [
						[ 'revision', '{"fields":[]}' ],
						[ 'revision', '{"fields":[]}' ],
						[ 'notifications', '{"name":"A"}' ],
						[ 'notifications', '{"name":"B"}' ],
						[ 'formSettings', '{"layout":{}}' ],
					],
				],
			]
		);
		$meta = $this->call_private( $this->make_importer(), 'load_form_meta', [ 7 ] );
		$this->assertArrayNotHasKey( 'revision', $meta );
		$this->assertSame( [ [ 'name' => 'A' ], [ 'name' => 'B' ] ], $meta['notifications'] );
		$this->assertArrayHasKey( 'formSettings', $meta );
	}

	/**
	 * Fluent never runs shortcodes in custom HTML; srfm/html does. Brackets
	 * are encoded so an imported `[shortcode]` stays text.
	 *
	 * @return void
	 */
	public function test_custom_html_shortcodes_are_not_executable() {
		$seen = '';
		add_filter(
			'srfm_migrator_block_template',
			static function ( $markup, $method, $args ) use ( &$seen ) {
				if ( 'html_block' === $method ) {
					$seen = (string) ( $args['content'] ?? '' );
				}
				return $markup;
			},
			10,
			3
		);
		$this->make_importer()->build_form_content_public(
			$this->form(
				[
					[
						'element'    => 'custom_html',
						'attributes' => [ 'name' => 'html_1' ],
						'settings'   => [ 'html_codes' => '<p>Hi [user_email] and [gallery ids="1"]</p>' ],
					],
				]
			)
		);
		$this->assertSame( '<p>Hi &#091;user_email&#093; and &#091;gallery ids="1"&#093;</p>', $seen );
		$this->assertSame( '<p>Hi &#091;user_email&#093; and &#091;gallery ids="1"&#093;</p>', do_shortcode( $seen ), 'Nothing left for do_shortcode() to run.' );
	}

	/**
	 * Range slider: Fluent's step 1 / start-at-min defaults are carried over
	 * when unset, and an explicit start value wins.
	 *
	 * @return void
	 */
	public function test_build_form_content_slider_defaults() {
		$seen = [];
		add_filter(
			'srfm_migrator_block_template',
			static function ( $markup, $method, $args ) use ( &$seen ) {
				if ( 'slider' === $method ) {
					$seen[ (string) ( $args['slug'] ?? '' ) ] = $args;
				}
				return $markup;
			},
			10,
			3
		);
		$slider = static function ( $name, array $attrs, array $settings = [] ) {
			return [
				'element'    => 'rangeslider',
				'attributes' => array_merge( [ 'name' => $name, 'type' => 'range' ], $attrs ),
				'settings'   => array_merge( [ 'label' => ucfirst( $name ) ], $settings ),
			];
		};
		$this->make_importer()->build_form_content_public(
			$this->form(
				[
					$slider( 'plain', [ 'min' => 5, 'max' => 50 ] ),
					$slider( 'preset', [ 'min' => 0, 'max' => 10, 'value' => '7' ], [ 'number_step' => '0.5' ] ),
				]
			)
		);
		$this->assertSame( 1, $seen['plain']['step'] );
		$this->assertSame( '5', $seen['plain']['default_value'] );
		$this->assertSame( 0.5, $seen['preset']['step'] );
		$this->assertSame( '7', $seen['preset']['default_value'] );
	}

	/**
	 * A dropped smart code alone in brackets leaves no empty `[]` behind
	 * (Fluent's default subject on a form without a Name field).
	 *
	 * @return void
	 */
	public function test_get_form_metas_dropped_code_brackets_are_tidied() {
		$form  = $this->form(
			[ $this->text( 'email', 'Email' ) ],
			[
				'notifications' => [
					[
						'name'    => 'Admin',
						'sendTo'  => [ 'type' => 'email', 'email' => '{wp.admin_email}' ],
						'subject' => '[{inputs.names}] New Form Submission',
						'message' => '<p>{all_data}</p>',
						'enabled' => true,
					],
				],
			]
		);
		$metas = $this->make_importer()->get_form_metas_public( $form );
		$this->assertSame( 'New Form Submission', $metas['_srfm_email_notification'][0]['subject'] );
	}

	/**
	 * No Fluent notification → the SureForms admin email is stored disabled,
	 * so no email is sent (the registered default would be enabled).
	 *
	 * @return void
	 */
	public function test_get_form_metas_no_notifications_stores_disabled_default() {
		$metas = $this->make_importer()->get_form_metas_public(
			$this->form( [ $this->text( 'email', 'Email' ) ], [ 'notifications' => [] ] )
		);
		$list  = $metas['_srfm_email_notification'];
		$this->assertCount( 1, $list );
		$this->assertFalse( $list[0]['status'] );
		$this->assertSame( '{admin_email}', $list[0]['email_to'] );
	}

	/**
	 * Review follow-ups: public-only post selection, calculation decimals,
	 * case-preserving query parameter names.
	 *
	 * @return void
	 */
	public function test_review_followups_cpt_calc_query() {
		$post_id  = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Visible post' ] );
		$cpt      = static function ( $name, $type ) {
			return [
				'element'    => 'cpt_selection',
				'attributes' => [ 'name' => $name ],
				'settings'   => [ 'label' => ucfirst( $name ), 'post_type_selection' => $type ],
			];
		};
		$number   = static function ( $name, $format ) {
			return [
				'element'    => 'input_number',
				'attributes' => [ 'name' => $name, 'type' => 'number' ],
				'settings'   => [
					'label'                => ucfirst( $name ),
					'numeric_formatter'    => $format,
					'calculation_settings' => [ 'status' => true, 'formula' => '{input.qty} * 9.99' ],
				],
			];
		};
		$importer = $this->make_importer();
		$form     = $this->form(
			[
				$cpt( 'posts', 'post' ),
				$cpt( 'coupons', 'shop_coupon' ),
				$number( 'qty', '' ),
				$number( 'total', '' ),
				$number( 'whole', 'comma_dot_style_zero' ),
			],
			[
				'formSettings'  => [
					'confirmation' => [
						'redirectTo'          => 'customUrl',
						'customUrl'           => 'https://example.com/thanks',
						'enable_query_string' => 'yes',
						'query_strings'       => 'utm_Campaign=spring&firstName={inputs.qty}',
					],
				],
				'notifications' => [],
			]
		);
		$markup   = $importer->build_form_content_public( $form );
		wp_delete_post( (int) $post_id, true );

		$this->assertStringContainsString( 'Visible post', (string) wp_json_encode( $this->by_slug( $markup, 'posts' )['attrs'] ) );
		$this->assertStringNotContainsString( 'Visible post', (string) wp_json_encode( $this->by_slug( $markup, 'coupons' )['attrs'] ) );
		$this->assertStringContainsString( 'non-public post type "shop_coupon"', implode( "\n", $importer->notes() ) );

		$this->assertSame( 2, $this->by_slug( $markup, 'total' )['attrs']['calculationRound'] );
		$this->assertSame( 0, $this->by_slug( $markup, 'whole' )['attrs']['calculationRound'] );

		$metas = $importer->get_form_metas_public( $form );
		$this->assertSame( [ [ 'utm_Campaign' => 'spring' ], [ 'firstName' => '{form:qty}' ] ], $metas['_srfm_form_confirmation'][0]['query_params'] );
	}

	/**
	 * Re-import of a form imported by an older build (no written-metas
	 * record): Fluent-only metas the new import no longer produces are
	 * dropped, the restriction row is kept with login switched off, and
	 * unrelated metas are left alone.
	 *
	 * @return void
	 */
	public function test_update_form_post_clears_stale_managed_metas() {
		$post_id = (int) wp_insert_post( [ 'post_type' => 'sureforms_form', 'post_status' => 'draft', 'post_title' => 'Old' ] );
		update_post_meta( $post_id, '_srfm_conditional_logic', [ [ 'x' => 1 ] ] );
		update_post_meta( $post_id, '_srfm_additional_form_restriction', '{"login":{"status":true},"password":{"status":true,"password":"p"}}' );
		update_post_meta( $post_id, '_srfm_unrelated_user_meta', 'keep' );

		$this->assertSame( $post_id, $this->make_importer()->update_public( $post_id, [ '_srfm_submit_button_text' => 'Go' ] ) );

		$this->assertFalse( metadata_exists( 'post', $post_id, '_srfm_conditional_logic' ) );
		$restriction = json_decode( (string) get_post_meta( $post_id, '_srfm_additional_form_restriction', true ), true );
		$this->assertFalse( $restriction['login']['status'], 'Login the old import turned on is switched off.' );
		$this->assertSame( [ 'status' => true, 'password' => 'p' ], $restriction['password'], 'The rest of the row stays.' );
		$this->assertSame( 'keep', get_post_meta( $post_id, '_srfm_unrelated_user_meta', true ) );
		$this->assertSame( 'Go', get_post_meta( $post_id, '_srfm_submit_button_text', true ) );
		wp_delete_post( $post_id, true );
	}

	/**
	 * Comparison follow-ups: date placeholder, submit alignment, and notes for
	 * Fluent styling that SureForms has no equivalent for.
	 *
	 * @return void
	 */
	public function test_comparison_followups_placeholder_alignment_notes() {
		$this->fake_pro();
		add_filter(
			'srfm_migrator_block_template',
			static function ( $markup, $method, $args ) {
				return 'date_picker' === $method ? '<!-- wp:srfm/date-picker {"label":"Date","slug":"' . $args['slug'] . '"} /-->' . "\n" : $markup;
			},
			5,
			3
		);
		$date     = [
			'element'    => 'input_date',
			'attributes' => [ 'name' => 'dob', 'type' => 'text', 'placeholder' => 'dd/mm/yy' ],
			'settings'   => [ 'label' => 'Date of birth', 'date_format' => 'd/m/Y' ],
		];
		$side     = $this->text( 'nick', 'Nickname', [ 'settings' => [ 'label_placement' => 'left' ] ] );
		$importer = $this->make_importer();
		$form     = $this->form(
			[ $date, $side ],
			[
				'formSettings'                 => [ 'layout' => [ 'labelPlacement' => 'top' ] ],
				'_ff_form_styles'              => [ 'container_styles' => [ 'backgroundColor' => '#fff' ] ],
				'step_data_persistency_status' => 'yes',
				'notifications'                => [],
			],
			[ 'submitButton' => [ 'settings' => [ 'align' => 'center', 'button_ui' => [ 'text' => 'Send' ] ] ] ]
		);
		$markup   = $importer->build_form_content_public( $form );
		$this->assertSame( 'dd/mm/yy', $this->by_slug( $markup, 'dob' )['attrs']['placeholder'] );

		$metas = $importer->get_form_metas_public( $form );
		$this->assertSame( 'center', $metas['_srfm_forms_styling']['submit_button_alignment'] );
		$this->assertSame( 'Send', $metas['_srfm_submit_button_text'] );

		$notes = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( 'Form styles (colours, fonts, spacing)', $notes );
		$this->assertStringContainsString( 'Save progress between steps', $notes );
		$this->assertStringContainsString( 'Labels beside fields', $notes );

		// Left (the SureForms default) writes no styling meta.
		$form['form_fields']['submitButton']['settings']['align'] = 'left';
		$this->assertArrayNotHasKey( '_srfm_forms_styling', $this->make_importer()->get_form_metas_public( $form ) );
	}

	/**
	 * Re-import yields identical markup (stable block ids).
	 *
	 * @return void
	 */
	public function test_build_form_content_is_deterministic() {
		$a = $this->make_importer()->build_form_content_public( $this->kitchen_form() );
		$b = $this->make_importer()->build_form_content_public( $this->kitchen_form() );
		$this->assertSame( $a, $b );
	}

	/**
	 * CL any / all / group → OR singles / one AND / OR-of-AND, list values re-keyed.
	 *
	 * @return void
	 */
	public function test_build_form_content_conditional_logic_shapes() {
		$importer = $this->make_importer();
		$metas    = $importer->get_form_metas_public( $this->kitchen_form() );
		$cl       = $metas['_srfm_conditional_logic'];
		$by_id    = [];
		foreach ( $cl as $entry ) {
			$by_id[ (string) key( $entry ) ] = current( $entry );
		}
		$dropdown = substr( md5( 'fluent:74:dropdown' ), 0, 8 );

		$any = $by_id[ substr( md5( 'fluent:74:checkbox' ), 0, 8 ) ];
		$this->assertSame( 'show', $any['action'] );
		$this->assertCount( 2, $any['logic'] );
		$this->assertSame(
			[ 'field' => $dropdown, 'operator' => '==', 'value' => 'Sales', 'type' => 'list' ],
			$any['logic'][0][0]
		);

		$all = $by_id[ substr( md5( 'fluent:74:support_details' ), 0, 8 ) ];
		$this->assertCount( 1, $all['logic'] );
		$this->assertCount( 2, $all['logic'][0] );
		$this->assertSame( 'includes', $all['logic'][0][1]['operator'] );

		$group = $by_id[ substr( md5( 'fluent:74:quantity' ), 0, 8 ) ];
		$this->assertCount( 2, $group['logic'] );
		$this->assertCount( 2, $group['logic'][0] );
		$this->assertSame( 'startWith', $group['logic'][0][1]['operator'] );
		$this->assertSame( 'isSelected', $group['logic'][1][0]['operator'], '"!= empty" on a list → isSelected.' );
	}

	/**
	 * Container CL cascades to children (AND with the child's own) and
	 * name sub-field refs resolve; untranslatable operators are noted.
	 *
	 * @return void
	 */
	public function test_build_form_content_container_cl_cascades() {
		$importer  = $this->make_importer();
		$container = [
			'element'    => 'container',
			'attributes' => [],
			'settings'   => [
				'conditional_logics' => [
					'status'     => true,
					'type'       => 'all',
					'conditions' => [ [ 'field' => 'names[first_name]', 'operator' => '=', 'value' => 'Jo' ] ],
				],
			],
			'columns'    => [
				[ 'width' => 33.33, 'fields' => [ $this->text( 'a', 'A' ), $this->text( 'c', 'C' ) ] ],
				[
					'width'  => 66.67,
					'fields' => [
						$this->text(
							'b',
							'B',
							[
								'settings' => [
									'conditional_logics' => [
										'status'     => true,
										'type'       => 'any',
										'conditions' => [
											[ 'field' => 'a', 'operator' => 'length_equal', 'value' => '3' ],
											[ 'field' => 'a', 'operator' => '!=', 'value' => '' ],
										],
									],
								],
							]
						),
					],
				],
			],
		];
		$name      = [
			'element'    => 'input_name',
			'attributes' => [ 'name' => 'names' ],
			'settings'   => [ 'admin_field_label' => 'Name', 'conditional_logics' => [] ],
			'fields'     => [
				'first_name' => [ 'element' => 'input_text', 'attributes' => [ 'name' => 'first_name' ], 'settings' => [ 'label' => 'First', 'visible' => true ] ],
				'last_name'  => [ 'element' => 'input_text', 'attributes' => [ 'name' => 'last_name' ], 'settings' => [ 'label' => 'Last', 'visible' => false ] ],
			],
		];
		$form      = $this->form( [ $name, $container ] );
		$markup    = $importer->build_form_content_public( $form );
		$metas     = $importer->get_form_metas_public( $form );

		// Row-wise interleave: A, B, C.
		$this->assertLessThan( strpos( $markup, '"slug":"c"' ), strpos( $markup, '"slug":"b"' ) );
		$this->assertSame( 33.33, $this->by_slug( $markup, 'a' )['attrs']['fieldWidth'] );
		$this->assertSame( 66.66, $this->by_slug( $markup, 'b' )['attrs']['fieldWidth'] );
		// Only the visible name part, full width.
		$this->assertArrayNotHasKey( 'fieldWidth', $this->by_slug( $markup, 'names-first-name' )['attrs'] );
		$this->assertStringNotContainsString( 'names-last-name', $markup );

		$first = substr( md5( 'fluent:3:names:first_name' ), 0, 8 );
		$b_id  = substr( md5( 'fluent:3:b' ), 0, 8 );
		$rules = null;
		foreach ( $metas['_srfm_conditional_logic'] as $entry ) {
			if ( isset( $entry[ $b_id ] ) ) {
				$rules = $entry[ $b_id ]['logic'];
			}
		}
		$this->assertNotNull( $rules );
		// Child (any: [len], [!= '']) × container (all: [first == Jo]); length op dropped.
		$this->assertCount( 2, $rules );
		$this->assertSame( $first, $rules[1][1]['field'] );
		$this->assertSame( '!null', $rules[1][0]['operator'] );
		$this->assertTrue( $this->by_slug( $markup, 'c' )['attrs']['isConditionalLogic'] );
		$this->assertStringContainsString( "Conditional logic (some rules could not be translated) 'B'", implode( "\n", $importer->notes() ) );
	}

	/**
	 * conditional_logics `[]` and `{status:false}` mean "no logic".
	 *
	 * @return void
	 */
	public function test_build_form_content_disabled_cl_is_ignored() {
		$importer = $this->make_importer();
		$form     = $this->form(
			[
				$this->text( 'a', 'A' ),
				$this->text(
					'b',
					'B',
					[ 'settings' => [ 'conditional_logics' => [ 'type' => 'any', 'status' => false, 'conditions' => [ [ 'field' => '', 'value' => '', 'operator' => '' ] ] ] ] ]
				),
			]
		);
		$markup = $importer->build_form_content_public( $form );
		$metas  = $importer->get_form_metas_public( $form );
		$this->assertStringNotContainsString( 'isConditionalLogic', $markup );
		$this->assertArrayNotHasKey( '_srfm_conditional_logic', $metas );
	}

	/**
	 * Legacy `options` map, radio "Other" note, preselection, checkbox limits,
	 * grid rows, country list filter, phone settings.
	 *
	 * @return void
	 */
	public function test_build_form_content_choices_grid_country_phone() {
		$importer = $this->make_importer();
		$form     = $this->form(
			[
				[
					'element'    => 'input_radio',
					'attributes' => [ 'type' => 'radio', 'name' => 'size', 'value' => 'm' ],
					'settings'   => [ 'label' => 'Size', 'enable_other_option' => 'yes' ],
					'options'    => [ 's' => 'Small', 'm' => 'Medium' ],
				],
				[
					'element'    => 'input_checkbox',
					'attributes' => [ 'type' => 'checkbox', 'name' => 'toppings', 'value' => [ 'b' ] ],
					'settings'   => [
						'label'            => 'Toppings',
						'advanced_options' => [
							[ 'label' => 'Ham', 'value' => 'a' ],
							[ 'type' => 'group', 'label' => 'Veg', 'options' => [ [ 'label' => 'Olives', 'value' => 'b' ] ] ],
						],
						'validation_rules' => [ 'max_selection' => [ 'value' => 2 ], 'min_selection' => [ 'value' => '' ] ],
					],
				],
				[
					'element'    => 'tabular_grid',
					'attributes' => [ 'name' => 'grid' ],
					'settings'   => [
						'label'              => 'Rate',
						'tabular_field_type' => 'radio',
						'grid_rows'          => [ 'r1' => 'Speed', 'r2' => 'Price' ],
						'grid_columns'       => [ 'c1' => 'Bad', 'c2' => 'Good' ],
					],
				],
				[
					'element'    => 'select_country',
					'attributes' => [ 'name' => 'country' ],
					'settings'   => [ 'label' => 'Country', 'country_list' => [ 'active_list' => 'visible_list', 'visible_list' => [ 'IN', 'US' ] ] ],
				],
				[
					'element'    => 'phone',
					'attributes' => [ 'name' => 'phone', 'placeholder' => 'Mobile Number' ],
					'settings'   => [ 'auto_select_country' => 'no', 'default_country' => 'GB', 'phone_country_list' => [ 'active_list' => 'hidden_list', 'hidden_list' => [ 'FR' ] ] ],
				],
			]
		);
		$markup = $importer->build_form_content_public( $form );

		$size = $this->by_slug( $markup, 'size' )['attrs'];
		$this->assertTrue( $size['singleSelection'] );
		$this->assertSame( [ 1 ], $size['preselectedOptions'] );
		$this->assertSame( 'Medium', $size['options'][1]['optionTitle'] );

		$top = $this->by_slug( $markup, 'toppings' )['attrs'];
		$this->assertFalse( $top['singleSelection'] );
		$this->assertSame( 'Olives', $top['options'][1]['optionTitle'] );
		$this->assertSame( [ 1 ], $top['preselectedOptions'] );
		$this->assertSame( 2, $top['maxValue'] );
		$this->assertArrayNotHasKey( 'minValue', $top );

		$row = $this->by_slug( $markup, 'grid-r2' )['attrs'];
		$this->assertSame( 'Rate — Price', $row['label'] );
		$this->assertTrue( $row['singleSelection'] );

		$country = $this->by_slug( $markup, 'country' )['attrs'];
		$this->assertSame( [ [ 'label' => 'India' ], [ 'label' => 'United States' ] ], $country['options'] );

		$phone = $this->by_slug( $markup, 'phone' )['attrs'];
		$this->assertFalse( $phone['autoCountry'] );
		$this->assertSame( 'gb', $phone['defaultCountry'] );
		$this->assertSame( 'exclude', $phone['countryFilterType'] );
		$this->assertSame( [ 'fr' ], $phone['excludeCountries'] );

		$this->assertStringContainsString( "Contact (Fluent #3): \"Other\" option (not imported) 'Size'", implode( "\n", $importer->notes() ) );

		$map = $importer->get_form_metas_public( $form )['_srfm_migrator_field_map'];
		$this->assertSame( [ 's' => 'Small', 'm' => 'Medium' ], $map['size']['options'] );
		$this->assertSame( [ 'r1' => 'Speed', 'r2' => 'Price' ], $map['grid']['grid']['rows'] );
		$this->assertSame( substr( md5( 'fluent:3:grid:r1' ), 0, 8 ), $map['grid']['subs']['r1']['block_id'] );
	}

	/**
	 * Labels with `-->` / script cannot break out of the block comment.
	 *
	 * @return void
	 */
	public function test_build_form_content_xss_in_label_is_escaped_through_json() {
		$importer = $this->make_importer();
		$markup   = $importer->build_form_content_public(
			$this->form( [ $this->text( 'x', 'Hi --><script>alert(1)</script>' ) ] )
		);
		$this->assertStringNotContainsString( '<script>', $markup );
		$this->assertStringNotContainsString( '--><', $markup );
		$this->assertSame( 'Hi --><script>alert(1)</script>', $this->by_slug( $markup, 'x' )['attrs']['label'] );
	}

	/**
	 * Unknown elements and nesting beyond the guard are noted, not fatal.
	 *
	 * @return void
	 */
	public function test_build_form_content_unknown_and_deep_nesting() {
		$importer = $this->make_importer();
		$deep     = $this->text( 'leaf', 'Leaf' );
		for ( $i = 0; $i < 8; $i++ ) {
			$deep = [ 'element' => 'container', 'columns' => [ [ 'width' => 100, 'fields' => [ $deep ] ] ] ];
		}
		$markup = $importer->build_form_content_public(
			$this->form( [ [ 'element' => 'mystery_widget', 'settings' => [ 'label' => 'M' ] ], $deep ] )
		);
		$this->assertSame( '', $markup );
		$notes = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( "mystery_widget 'M'", $notes );
		$this->assertStringContainsString( 'Contact (Fluent #3): Nested field', $notes );
		$this->assertStringNotContainsString( '"slug":"leaf"', $markup );
		$this->assertSame( '', $importer->build_form_content_public( [ 'id' => 1, 'form_fields' => 'not json' ] ) );
	}

	/**
	 * Settings: confirmation, conditional confirmation, notifications (incl.
	 * routing with the old `email` key), restrictions, compliance, smart codes.
	 *
	 * @return void
	 */
	public function test_get_form_metas() {
		$importer = $this->make_importer();
		$metas    = wp_unslash( $importer->get_form_metas_public( $this->kitchen_form() ) );

		// The in-form custom_submit_button ("Submit") replaces the bottom button ("Send It"), as in Fluent.
		$this->assertSame( 'Submit', $metas['_srfm_submit_button_text'] );

		$conf = $metas['_srfm_form_confirmation'][0];
		$this->assertSame( 'custom url', $conf['confirmation_type'] );
		$this->assertSame( 'https://example.com/thanks', $conf['custom_url'] );
		$this->assertSame( 'reset form', $conf['submission_action'] );
		$this->assertTrue( $conf['enable_query_params'] );
		$this->assertSame( [ [ 'name' => '{form:names-first-name}' ], [ 'id' => '{entry_id}' ] ], $conf['query_params'] );

		$cc = json_decode( $metas['_srfm_conditional_confirmation'], true );
		$this->assertSame( 'success_message', $cc[0]['confirmationType'] );
		$this->assertStringContainsString( '{form:names-first-name}', $cc[0]['confirmationMessage'] );
		$this->assertTrue( $cc[0]['conditionalLogic']['status'] );
		$this->assertSame( '{form:dropdown}', $cc[0]['conditionalLogic']['rules'][0]['field'] );
		$this->assertSame( 'Support', $cc[0]['conditionalLogic']['rules'][0]['value'] );

		$notes = $metas['_srfm_email_notification'];
		$this->assertSame( [ 1, 2, 3, 4 ], array_column( $notes, 'id' ) );
		$this->assertSame( '{admin_email}, ops@example.com', $notes[0]['email_to'] );
		$this->assertSame( '{form:email}', $notes[0]['email_reply_to'] );
		$this->assertSame( '[{form:names-first-name} {form:names-last-name}] New submission on {form_title}', $notes[0]['subject'] );
		$this->assertStringContainsString( '{all_data}', $notes[0]['email_body'] );
		$this->assertStringContainsString( '{embed_post_url}', $notes[0]['email_body'] );
		$this->assertSame( '{form:email}', $notes[1]['email_to'] );
		$this->assertTrue( $notes[1]['is_raw_format'] );
		$this->assertSame( 'sales@example.com', $notes[2]['email_to'], 'Old routing key `email` is read.' );
		$this->assertSame( 'help@example.com, l2@example.com', $notes[3]['email_to'] );

		$cond = json_decode( $metas['_srfm_email_conditional_meta'], true );
		$ids  = array_map( static fn( $c ) => $c['conditionalLogic']['id'], $cond );
		$this->assertContains( 2, $ids );
		$this->assertContains( 3, $ids );
		$this->assertContains( 4, $ids );
		foreach ( $cond as $c ) {
			if ( 3 === $c['conditionalLogic']['id'] ) {
				// The kitchen-sink `dropdown` is a multi-select (`multiple: true`).
				$this->assertSame( [ 'field' => '{form:dropdown}', 'operator' => '_IN_', 'value' => 'Sales' ], $c['conditionalLogic']['rules'][0] );
			}
		}

		$restriction = json_decode( $metas['_srfm_form_restriction'], true );
		$this->assertTrue( $restriction['status'] );
		$this->assertSame( 500, $restriction['maxEntries'] );
		$this->assertTrue( $restriction['schedulingStatus'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}$/', $restriction['startDate'] );
		$this->assertContains( $restriction['meridiem'], [ 'AM', 'PM' ] );

		$this->assertArrayNotHasKey( '_srfm_additional_form_restriction', $metas, 'Login restriction is written after the post exists.' );
		$this->assertTrue( $metas['_srfm_compliance'][0]['gdpr'] );
		$this->assertTrue( $metas['_srfm_compliance'][0]['auto_delete_entries'] );
		$this->assertArrayNotHasKey( '_srfm_captcha_security_type', $metas, 'No SureForms keys → captcha not enabled.' );
		$this->assertArrayNotHasKey( '_srfm_page_break_settings', $metas, 'No page-break blocks without Pro.' );

		$map = $metas['_srfm_migrator_field_map'];
		$this->assertSame( 'input_name', $map['names']['type'] );
		$this->assertSame( 'names-first-name', $map['names']['subs']['first_name']['slug'] );
		$this->assertSame( 'address', $map['address_1']['type'] );
		$this->assertSame( 'address-1-zip', $map['address_1']['subs']['zip']['slug'] );

		$all = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( 'settings not imported: Double opt-in, Custom CSS, Webhooks (1)', $all );
		$this->assertStringContainsString( '{submission.serial_number}', $all );
		$this->assertStringContainsString( 'CAPTCHA', $all );
	}

	/**
	 * Captcha is enabled only when SureForms has keys; page confirmations use the permalink.
	 *
	 * @return void
	 */
	public function test_get_form_metas_captcha_and_page_confirmation() {
		update_option( 'srfm_security_settings_options', [ 'srfm_cf_turnstile_site_key' => 'k', 'srfm_cf_turnstile_secret_key' => 's' ] );
		$page     = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Thanks' ] );
		$importer = $this->make_importer();
		$form     = $this->form(
			[ [ 'element' => 'turnstile', 'attributes' => [ 'name' => 'cf-turnstile-response' ], 'settings' => [] ] ],
			[
				'formSettings'  => [
					'confirmation' => [ 'redirectTo' => 'customPage', 'customPage' => $page, 'messageToShow' => '' ],
					'restrictions' => [ 'limitNumberOfEntries' => [ 'enabled' => true, 'numberOfEntries' => '5', 'period' => 'day' ] ],
				],
				'notifications' => [],
			]
		);
		$metas    = $importer->get_form_metas_public( $form );
		wp_delete_post( (int) $page, true );
		$this->assertSame( 'cf-turnstile', $metas['_srfm_captcha_security_type'] );
		$this->assertSame( 'different page', $metas['_srfm_form_confirmation'][0]['confirmation_type'] );
		$this->assertNotSame( '', $metas['_srfm_form_confirmation'][0]['page_url'] );
		$this->assertFalse( $metas['_srfm_email_notification'][0]['status'], 'No rows → default stored disabled.' );
		$this->assertSame( '{"period":"day"}', wp_unslash( $metas['_srfm_recurring_entry_limit'] ) );
	}

	/**
	 * Real tables → real import: meta survives the slash round-trip, the
	 * descriptor is hydrated from the DB, and dry runs surface settings notes.
	 *
	 * @return void
	 */
	public function test_import_forms_round_trip_through_real_tables() {
		$ks     = $this->kitchen_sink();
		$fields = $ks['form_fields'];
		// Hostile/escaped characters in a label.
		$fields['fields'][2]['settings']['label'] = 'Com"pa\\ny é <b>';
		$meta   = array_map( static fn( $r ) => [ $r['meta_key'], $r['value'] ], $ks['meta_rows'] );
		$this->create_tables( [ [ 'id' => 74, 'title' => 'Kitchen Sink (QA)', 'form_fields' => (string) wp_json_encode( $fields ), 'meta' => $meta ] ] );

		$importer = new Fluent_Importer();
		$this->assertTrue( $importer->exist() );

		$dry = $importer->import_forms( [ 74 ], true );
		$this->assertArrayHasKey( '74', $dry['preview'] );
		$this->assertNotEmpty( array_filter( $dry['unsupported_fields'], static fn( $n ) => false !== strpos( $n, 'settings not imported' ) ), 'Dry run lists meta-level notes.' );

		$result = $importer->import_forms( [ 74 ], false, [], 'draft' );
		$this->assertCount( 1, $result['imported'] );
		$post_id = (int) $result['imported'][0]['srfm_id'];

		$content = (string) get_post_field( 'post_content', $post_id );
		$block   = $this->by_slug( $content, 'company' );
		$this->assertSame( 'Com"pa\\ny é <b>', $block['attrs']['label'] );

		$cond = get_post_meta( $post_id, '_srfm_email_conditional_meta', true );
		$this->assertIsArray( json_decode( (string) $cond, true ), 'JSON-string meta survives update_metadata() unslash.' );
		$notifications = get_post_meta( $post_id, '_srfm_email_notification', true );
		$this->assertCount( 4, $notifications );
		$map = get_post_meta( $post_id, '_srfm_migrator_field_map', true );
		$this->assertSame( substr( md5( 'fluent:74:email' ), 0, 8 ), $map['email']['block_id'] );
		$this->assertNotEmpty( get_post_meta( $post_id, '_srfm_form_confirmation', true ) );

		// Re-import keeps ids stable (update in place).
		$again = $importer->import_forms( [ 74 ], false );
		$this->assertSame( $post_id, (int) $again['imported'][0]['srfm_id'] );
		$this->assertSame( $content, (string) get_post_field( 'post_content', $post_id ) );
	}

	/**
	 * Fluent `conditionals` shape.
	 *
	 * @param string                           $type       `all` / `any`.
	 * @param array<int,array<string,string>>  $conditions Conditions.
	 * @return array<string,mixed>
	 */
	private function conditionals( $type, array $conditions ) {
		return [
			'status'     => true,
			'type'       => $type,
			'conditions' => $conditions,
		];
	}

	/**
	 * Form with a department select + name field and the given settings meta.
	 *
	 * @param array<string,mixed> $meta Grouped meta.
	 * @return array<string,mixed>
	 */
	private function rules_form( array $meta ) {
		return $this->form( [ $this->select( 'dept' ), $this->text( 'full_name', 'Name' ) ], $meta );
	}

	/**
	 * H1: a conditional confirmation whose rules were lost (all of them, or
	 * one under AND) is stored switched off; dropping an OR branch only
	 * narrows the match and stays on.
	 *
	 * @return void
	 */
	public function test_conditional_confirmation_with_untranslatable_rules_is_stored_off() {
		$good  = [ 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ];
		$bad   = [ 'field' => 'dept', 'operator' => 'unknown_op', 'value' => 'x' ];
		$gone  = [ 'field' => 'no_such_field', 'operator' => '=', 'value' => 'x' ];
		$row   = static fn( $name, $cl ) => [
			'name'          => $name,
			'active'        => true,
			'redirectTo'    => 'customUrl',
			'customUrl'     => 'https://example.com/sales',
			'messageToShow' => '',
			'conditionals'  => $cl,
		];
		$form  = $this->rules_form(
			[
				'confirmations' => [
					$row( 'All dropped', $this->conditionals( 'all', [ $bad ] ) ),
					$row( 'AND partial', $this->conditionals( 'all', [ $good, $gone ] ) ),
					$row( 'OR partial', $this->conditionals( 'any', [ $good, $bad ] ) ),
					$row( 'Clean', $this->conditionals( 'all', [ $good ] ) ),
				],
			]
		);
		$importer = $this->make_importer();
		$cc       = json_decode( wp_unslash( $importer->get_form_metas_public( $form ) )['_srfm_conditional_confirmation'], true );
		$by_name  = array_column( $cc, null, 'name' );

		$this->assertFalse( $by_name['All dropped']['status'], 'No rule left would match everyone.' );
		$this->assertFalse( $by_name['All dropped']['conditionalLogic']['status'] );
		$this->assertFalse( $by_name['AND partial']['status'], 'Dropping half of an AND loosens it.' );
		$this->assertTrue( $by_name['OR partial']['status'], 'Dropping an OR branch only narrows it.' );
		$this->assertSame( '_OR_', $by_name['OR partial']['conditionalLogic']['logic'] );
		$this->assertCount( 1, $by_name['OR partial']['conditionalLogic']['rules'] );
		$this->assertTrue( $by_name['Clean']['status'] );
		$this->assertTrue( $by_name['Clean']['conditionalLogic']['status'] );

		$notes = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( 'confirmation "All dropped" was imported switched off', $notes );
		$this->assertStringContainsString( 'confirmation "AND partial" was imported switched off', $notes );
		$this->assertStringNotContainsString( 'confirmation "OR partial" was imported switched off', $notes );
	}

	/**
	 * H2 + M4: notifications that would reach more people than in Fluent are
	 * stored switched off — an untranslatable routing rule, own conditions
	 * that were lost, "any" conditions combined with routing, and a "send to
	 * field" whose field is missing.
	 *
	 * @return void
	 */
	public function test_notifications_that_would_widen_are_stored_off() {
		$good  = [ 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ];
		$name  = [ 'field' => 'full_name', 'operator' => '!=', 'value' => '' ];
		$bad   = [ 'field' => 'dept', 'operator' => 'unknown_op', 'value' => 'x' ];
		$notif = static fn( $title, $send_to, $cl = [] ) => [
			'name'         => $title,
			'enabled'      => true,
			'sendTo'       => $send_to,
			'subject'      => 'Hi',
			'message'      => '{all_data}',
			'conditionals' => $cl,
		];
		$form  = $this->rules_form(
			[
				'notifications' => [
					$notif(
						'Routed',
						[
							'type'    => 'routing',
							'routing' => [
								[ 'input_value' => 'sales@example.com', 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ],
								[ 'input_value' => 'support@example.com', 'field' => 'dept', 'operator' => 'unknown_op', 'value' => 'support' ],
							],
						]
					),
					$notif( 'Own dropped', [ 'type' => 'email', 'email' => 'ops@example.com' ], $this->conditionals( 'all', [ $bad ] ) ),
					$notif(
						'Any plus route',
						[
							'type'    => 'routing',
							'routing' => [ [ 'input_value' => 'a@example.com', 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ] ],
						],
						$this->conditionals( 'any', [ $good, $name ] )
					),
					$notif( 'Missing field', [ 'type' => 'field', 'field' => 'no_such_field' ] ),
					$notif( 'Clean', [ 'type' => 'email', 'email' => 'ok@example.com' ], $this->conditionals( 'all', [ $good ] ) ),
					// N2: a smart code that no longer resolves must not fall back to the admin.
					$notif( 'Lost email', [ 'type' => 'email', 'email' => '{inputs.no_such_field}' ] ),
					// Fluent sends nothing to an empty recipient, or without `enabled`.
					$notif( 'No recipient', [ 'type' => 'email', 'email' => '' ] ),
					[
						'name'    => 'No enabled key',
						'sendTo'  => [ 'type' => 'email', 'email' => 'x@example.com' ],
						'subject' => 'Hi',
						'message' => '{all_data}',
					],
					$notif(
						'Lost route',
						[
							'type'    => 'routing',
							'routing' => [ [ 'input_value' => '{inputs.no_such_field}', 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ] ],
						]
					),
				],
			]
		);
		$importer = $this->make_importer();
		$metas    = wp_unslash( $importer->get_form_metas_public( $form ) );
		$by_name  = array_column( $metas['_srfm_email_notification'], null, 'name' );

		$this->assertTrue( $by_name['Routed (1)']['status'], 'Translated route stays on.' );
		$this->assertSame( 'sales@example.com', $by_name['Routed (1)']['email_to'] );
		$this->assertFalse( $by_name['Routed (2)']['status'], 'Untranslated route would get every submission.' );
		$this->assertFalse( $by_name['Own dropped']['status'] );
		$this->assertFalse( $by_name['Any plus route']['status'] );
		$this->assertFalse( $by_name['Missing field']['status'] );
		$this->assertSame( '{admin_email}', $by_name['Missing field']['email_to'] );
		$this->assertTrue( $by_name['Clean']['status'] );
		$this->assertFalse( $by_name['Lost email']['status'], 'Unresolved email code must not go to the admin enabled.' );
		$this->assertSame( '{admin_email}', $by_name['Lost email']['email_to'] );
		$this->assertFalse( $by_name['Lost route']['status'], 'Unresolved route recipient must not go to the admin enabled.' );
		$this->assertSame( '{admin_email}', $by_name['Lost route']['email_to'] );
		$this->assertFalse( $by_name['No recipient']['status'], 'Empty To must not become an enabled admin email.' );
		$this->assertFalse( $by_name['No enabled key']['status'], 'Fluent sends only rows with enabled = true.' );

		$cond = json_decode( $metas['_srfm_email_conditional_meta'], true );
		$ids  = array_map( static fn( $c ) => $c['conditionalLogic']['id'], $cond );
		$this->assertContains( $by_name['Routed (1)']['id'], $ids );
		$this->assertContains( $by_name['Clean']['id'], $ids );

		$notes = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( 'a routing rule on notification "Routed" could not be translated; that recipient was imported switched off', $notes );
		$this->assertStringContainsString( 'notification "Own dropped" was imported switched off', $notes );
		$this->assertStringContainsString( 'notification "Any plus route" combines "any" conditions with a routing rule', $notes );
		$this->assertStringContainsString( 'the "send to" field of notification "Missing field" could not be found', $notes );
		$this->assertStringContainsString( 'the "send to" address of notification "Lost email" could not be resolved', $notes );
		$this->assertStringContainsString( 'a routing recipient of notification "Lost route" could not be resolved', $notes );
		$this->assertStringContainsString( 'notification "No recipient" has no recipient in Fluent Forms', $notes );
		$this->assertStringNotContainsString( 'need Conditional Emails in SureForms Premium', $notes, 'Pro is active here.' );
	}

	/**
	 * N1: on a site where nothing reads `_srfm_email_conditional_meta` (free
	 * only, or Pro's Conditional Emails off), routed and conditional
	 * notifications are stored off; unconditional ones stay on. "Require
	 * login" writes no restriction row (it would hide Pro's site-wide
	 * defaults once Pro is activated) and leaves a note.
	 *
	 * @return void
	 */
	public function test_without_pro_gated_notifications_and_login_are_not_left_open() {
		foreach ( self::PRO_METAS as $key ) {
			unregister_post_meta( SRFM_FORMS_POST_TYPE, $key );
		}
		$this->assertFalse( registered_meta_key_exists( 'post', '_srfm_email_conditional_meta', SRFM_FORMS_POST_TYPE ) );

		$good  = [ 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ];
		$notif = static fn( $title, $send_to, $cl = [] ) => [
			'name'         => $title,
			'enabled'      => true,
			'sendTo'       => $send_to,
			'subject'      => 'Hi',
			'message'      => '{all_data}',
			'conditionals' => $cl,
		];
		$form  = $this->rules_form(
			[
				'formSettings'  => [ 'restrictions' => [ 'requireLogin' => [ 'enabled' => true, 'requireLoginMsg' => 'Members' ] ] ],
				'notifications' => [
					$notif(
						'Routed',
						[
							'type'    => 'routing',
							'routing' => [
								[ 'input_value' => 'sales@example.com', 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ],
								[ 'input_value' => 'support@example.com', 'field' => 'dept', 'operator' => '=', 'value' => 'support' ],
							],
						]
					),
					$notif( 'Conditional', [ 'type' => 'email', 'email' => 'ops@example.com' ], $this->conditionals( 'all', [ $good ] ) ),
					$notif( 'Plain', [ 'type' => 'email', 'email' => 'ok@example.com' ] ),
				],
			]
		);

		$importer = $this->make_importer();
		$metas    = wp_unslash( $importer->get_form_metas_public( $form ) );
		$by_name  = array_column( $metas['_srfm_email_notification'], null, 'name' );

		$this->assertFalse( $by_name['Routed (1)']['status'], 'Would email sales@ on every submission.' );
		$this->assertFalse( $by_name['Routed (2)']['status'], 'Would email support@ on every submission.' );
		$this->assertFalse( $by_name['Conditional']['status'] );
		$this->assertTrue( $by_name['Plain']['status'], 'No conditions: nothing to gate.' );
		// Rules are still stored, so they apply once Pro is turned on.
		$this->assertCount( 3, json_decode( $metas['_srfm_email_conditional_meta'], true ) );

		$notes = implode( "\n", $importer->notes() );
		$this->assertStringContainsString( 'notification "Routed (1)" has conditions, which need Conditional Emails in SureForms Premium; it was imported switched off', $notes );
		$this->assertStringContainsString( 'notification "Conditional" has conditions, which need Conditional Emails in SureForms Premium', $notes );
		$this->assertStringNotContainsString( 'notification "Plain"', $notes );
		$this->assertStringContainsString( 'require login (needs SureForms Premium; not imported)', $notes );

		$post_id = $this->make_importer()->save_public( $form );
		$this->assertGreaterThan( 0, $post_id );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_srfm_additional_form_restriction' ), 'No login-only row without Pro.' );
		$this->assertContains( '_srfm_additional_form_restriction', get_post_meta( $post_id, '_srfm_migrator_written_metas', true ), 'Still owned by the import, so a later re-import can turn it off.' );
	}

	/**
	 * A form imported with Pro active, then re-imported while Pro is
	 * inactive: Fluent still requires login, so the existing login gate is
	 * left on (switching it off would open the form once Pro is back).
	 *
	 * @return void
	 */
	public function test_reimport_without_pro_keeps_existing_login() {
		$key  = '_srfm_additional_form_restriction';
		$form = $this->rules_form(
			[ 'formSettings' => [ 'restrictions' => [ 'requireLogin' => [ 'enabled' => true, 'requireLoginMsg' => 'Members' ] ] ] ]
		);

		$post_id = $this->make_importer()->save_public( $form );
		$this->assertTrue( json_decode( (string) get_post_meta( $post_id, $key, true ), true )['login']['status'] );

		unregister_post_meta( SRFM_FORMS_POST_TYPE, $key );
		$importer = $this->make_importer();
		$this->assertSame( $post_id, $importer->save_public( $form, $post_id ) );

		$row = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
		$this->assertTrue( $row['login']['status'], 'Pro missing must not switch an existing login gate off.' );
		$this->assertSame( 'Members', $row['login']['message'] );
		$this->assertContains( $key, get_post_meta( $post_id, '_srfm_migrator_written_metas', true ) );
		$this->assertStringContainsString( 'require login (needs SureForms Premium; not imported)', implode( "\n", $importer->notes() ) );
	}

	/**
	 * Login the admin turned on in SureForms (the import never wrote it) is
	 * left alone when a re-import has no Fluent login.
	 *
	 * @return void
	 */
	public function test_reimport_keeps_login_the_admin_enabled() {
		$key     = '_srfm_additional_form_restriction';
		$post_id = $this->make_importer()->save_public( $this->rules_form( [] ) );
		$this->assertNotContains( $key, get_post_meta( $post_id, '_srfm_migrator_written_metas', true ) );

		update_post_meta( $post_id, $key, wp_slash( (string) wp_json_encode( [ 'login' => [ 'status' => true, 'message' => 'Staff only' ] ] ) ) );
		$this->make_importer()->save_public( $this->rules_form( [] ), $post_id );

		$row = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
		$this->assertTrue( $row['login']['status'], 'The import never owned this gate.' );
		$this->assertSame( 'Staff only', $row['login']['message'] );
	}

	/**
	 * An "any" group whose every rule is dropped would match every
	 * submission; confirmations and notifications are stored off.
	 *
	 * @return void
	 */
	public function test_any_conditions_all_untranslatable_are_stored_off() {
		$bad  = [ 'field' => 'dept', 'operator' => 'unknown_op', 'value' => 'x' ];
		$gone = [ 'field' => 'no_such_field', 'operator' => '=', 'value' => 'x' ];
		$cl   = $this->conditionals( 'any', [ $bad, $gone ] );
		$form = $this->rules_form(
			[
				'confirmations' => [
					[
						'name'          => 'Any lost',
						'active'        => true,
						'redirectTo'    => 'customUrl',
						'customUrl'     => 'https://example.com/x',
						'messageToShow' => '',
						'conditionals'  => $cl,
					],
				],
				'notifications' => [
					[
						'name'         => 'Any lost mail',
						'enabled'      => true,
						'sendTo'       => [ 'type' => 'email', 'email' => 'ops@example.com' ],
						'subject'      => 'Hi',
						'message'      => '{all_data}',
						'conditionals' => $cl,
					],
				],
			]
		);
		$metas = wp_unslash( $this->make_importer()->get_form_metas_public( $form ) );

		$notif = array_column( $metas['_srfm_email_notification'], null, 'name' );
		$this->assertFalse( $notif['Any lost mail']['status'] );
		$conf = array_column( json_decode( $metas['_srfm_conditional_confirmation'], true ), null, 'name' );
		$this->assertFalse( $conf['Any lost']['status'], 'Confirmation with every "any" rule lost must not match all submissions.' );
	}

	/**
	 * Entry limits and scheduling are also edited in SureForms: a re-import
	 * clears them only when the previous import wrote them.
	 *
	 * @return void
	 */
	public function test_reimport_keeps_entry_limit_the_admin_set() {
		$limited = [
			'formSettings' => [
				'restrictions' => [
					'limitNumberOfEntries' => [ 'enabled' => true, 'numberOfEntries' => 50, 'period' => 'day' ],
				],
			],
		];

		// Imported limit, then Fluent drops it: cleared.
		$post_id = $this->make_importer()->save_public( $this->rules_form( $limited ) );
		$this->assertTrue( metadata_exists( 'post', $post_id, '_srfm_form_restriction' ) );
		$this->assertTrue( metadata_exists( 'post', $post_id, '_srfm_recurring_entry_limit' ) );
		$this->make_importer()->save_public( $this->rules_form( [] ), $post_id );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_srfm_form_restriction' ), 'Limit the import wrote is cleared.' );
		$this->assertFalse( metadata_exists( 'post', $post_id, '_srfm_recurring_entry_limit' ) );

		// Admin sets a cap in SureForms; re-import keeps it.
		$cap = (string) wp_json_encode( [ 'status' => true, 'maxEntries' => 100 ] );
		update_post_meta( $post_id, '_srfm_form_restriction', wp_slash( $cap ) );
		update_post_meta( $post_id, '_srfm_recurring_entry_limit', wp_slash( '{"period":"week"}' ) );
		$this->make_importer()->save_public( $this->rules_form( [] ), $post_id );
		$kept = json_decode( (string) get_post_meta( $post_id, '_srfm_form_restriction', true ), true );
		$this->assertTrue( $kept['status'], 'Cap the admin set is kept.' );
		$this->assertSame( 100, $kept['maxEntries'] );
		$this->assertSame( '{"period":"week"}', get_post_meta( $post_id, '_srfm_recurring_entry_limit', true ) );
	}

	/**
	 * Routing on a checkbox field: Fluent's `=` / `!=` test whether the value
	 * is among the picks, so they become `_IN_` / `_NOT_IN_` (a strict
	 * `_EQUAL_` would miss "Sales | Support", and `_NOT_EQUAL_` would send
	 * to it). A label with a comma can't be expressed: that route is off.
	 *
	 * @return void
	 */
	public function test_rules_on_multi_value_fields_use_in_operators() {
		$interests = $this->select(
			'interests',
			[
				'element'  => 'input_checkbox',
				'settings' => [
					'label'            => 'Interests',
					'advanced_options' => [
						[ 'label' => 'Sales Team', 'value' => 'sales', 'calc_value' => '' ],
						[ 'label' => 'Support Team', 'value' => 'support', 'calc_value' => '' ],
						[ 'label' => 'Sales, EMEA', 'value' => 'emea', 'calc_value' => '' ],
					],
				],
			]
		);
		$route     = static fn( $to, $op, $value ) => [ 'input_value' => $to, 'field' => 'interests', 'operator' => $op, 'value' => $value ];
		$form      = $this->form(
			[ $interests, $this->select( 'dept' ) ],
			[
				'notifications' => [
					[
						'name'    => 'Routed',
						'enabled' => true,
						'sendTo'  => [
							'type'    => 'routing',
							'routing' => [
								$route( 'sales@example.com', '=', 'sales' ),
								$route( 'others@example.com', '!=', 'sales' ),
								$route( 'emea@example.com', '=', 'emea' ),
								[ 'input_value' => 'dept@example.com', 'field' => 'dept', 'operator' => '=', 'value' => 'sales' ],
							],
						],
						'subject' => 'Hi',
						'message' => '{all_data}',
					],
				],
			]
		);
		$importer = $this->make_importer();
		$metas    = wp_unslash( $importer->get_form_metas_public( $form ) );
		$by_name  = array_column( $metas['_srfm_email_notification'], null, 'name' );
		$rules    = [];
		foreach ( json_decode( $metas['_srfm_email_conditional_meta'], true ) as $c ) {
			$rules[ $c['conditionalLogic']['id'] ] = $c['conditionalLogic']['rules'][0];
		}

		$this->assertSame( '_IN_', $rules[ $by_name['Routed (1)']['id'] ]['operator'] );
		$this->assertSame( 'Sales Team', $rules[ $by_name['Routed (1)']['id'] ]['value'] );
		$this->assertTrue( $by_name['Routed (1)']['status'] );
		$this->assertSame( '_NOT_IN_', $rules[ $by_name['Routed (2)']['id'] ]['operator'] );
		$this->assertFalse( $by_name['Routed (3)']['status'], 'A label with a comma would be split by _IN_.' );
		$this->assertSame( '_EQUAL_', $rules[ $by_name['Routed (4)']['id'] ]['operator'], 'Single-value fields keep strict equality.' );

		// Pro missing or older than 2.7.1: `_IN_` would match everyone, so the
		// multi-value routes are not converted and are stored off.
		$metas   = wp_unslash( $this->make_importer( false )->get_form_metas_public( $form ) );
		$by_name = array_column( $metas['_srfm_email_notification'], null, 'name' );
		$this->assertFalse( $by_name['Routed (1)']['status'] );
		$this->assertFalse( $by_name['Routed (2)']['status'] );
		$this->assertTrue( $by_name['Routed (4)']['status'], 'Single-value route is unaffected.' );
	}

	/**
	 * Fluent holds `payment_success` notifications on a form with a Payment
	 * Method field until the payment settles. Payments are not imported, so
	 * they are stored off. Without a payment method Fluent sends on submit,
	 * and so does the import.
	 *
	 * @return void
	 */
	public function test_payment_success_notification_is_held_on_payment_forms() {
		$notif = static fn( $title, $trigger ) => [
			'name'               => $title,
			'enabled'            => true,
			'sendTo'             => [ 'type' => 'email', 'email' => 'shop@example.com' ],
			'subject'            => 'Hi',
			'message'            => '{all_data}',
			'feed_trigger_event' => $trigger,
		];
		$meta  = [
			'notifications' => [
				$notif( 'Receipt', 'payment_success' ),
				$notif( 'On submit', 'payment_form_submit' ),
			],
		];
		$pay   = [
			'element'    => 'payment_method',
			'attributes' => [ 'name' => 'payment_method' ],
			'settings'   => [ 'label' => 'Payment Method' ],
		];

		$importer = $this->make_importer();
		$metas    = wp_unslash( $importer->get_form_metas_public( $this->form( [ $this->text( 'full_name', 'Name' ), $pay ], $meta ) ) );
		$by_name  = array_column( $metas['_srfm_email_notification'], null, 'name' );
		$this->assertFalse( $by_name['Receipt']['status'], 'Would send a receipt with no payment.' );
		$this->assertTrue( $by_name['On submit']['status'] );
		$this->assertStringContainsString( 'notification "Receipt" is sent after a successful payment in Fluent Forms', implode( "\n", $importer->notes() ) );

		$importer = $this->make_importer();
		$metas    = wp_unslash( $importer->get_form_metas_public( $this->form( [ $this->text( 'full_name', 'Name' ) ], $meta ) ) );
		$by_name  = array_column( $metas['_srfm_email_notification'], null, 'name' );
		$this->assertTrue( $by_name['Receipt']['status'], 'No payment method: Fluent sends on submit too.' );
		$this->assertStringNotContainsString( 'successful payment', implode( "\n", $importer->notes() ) );
	}

	/**
	 * H3: "require login" is merged into the restriction value the form
	 * already reads (registered default + site-wide IP / country / keyword
	 * settings via `default_post_metadata`), and an empty Fluent message
	 * falls back to the default one. On re-import the admin's settings stay.
	 *
	 * @return void
	 */
	public function test_login_restriction_keeps_site_wide_restrictions() {
		$key     = '_srfm_additional_form_restriction';
		$default = static function ( $value, $object_id, $meta_key ) use ( $key ) {
			if ( $key !== $meta_key || 'sureforms_form' !== get_post_type( $object_id ) ) {
				return $value;
			}
			// Stands in for Pro: registered default + Advanced_Restriction_Defaults.
			return (string) wp_json_encode(
				[
					'login'    => [ 'status' => false, 'message' => 'Please sign in.' ],
					'password' => [ 'status' => false, 'password' => '' ],
					'ip'       => [ 'status' => true, 'list' => '10.0.0.1' ],
				]
			);
		};
		add_filter( 'default_post_metadata', $default, 20, 3 );
		$post_id = 0;
		try {
			$form = $this->rules_form(
				[ 'formSettings' => [ 'restrictions' => [ 'requireLogin' => [ 'enabled' => true, 'requireLoginMsg' => '' ] ] ] ]
			);

			$post_id = $this->make_importer()->save_public( $form );
			$this->assertGreaterThan( 0, $post_id );
			$this->assertTrue( metadata_exists( 'post', $post_id, $key ) );
			$saved = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
			$this->assertTrue( $saved['login']['status'] );
			$this->assertSame( 'Please sign in.', $saved['login']['message'], 'Empty Fluent message falls back to the default.' );
			$this->assertSame( [ 'status' => true, 'list' => '10.0.0.1' ], $saved['ip'], 'Site-wide IP rule is kept.' );
			$this->assertArrayHasKey( 'password', $saved );

			// Admin adds a password in SureForms, then re-imports with a custom message.
			$saved['password'] = [ 'status' => true, 'password' => 'secret' ];
			update_post_meta( $post_id, $key, wp_slash( (string) wp_json_encode( $saved ) ) );
			$form['meta']['formSettings']['restrictions']['requireLogin']['requireLoginMsg'] = 'Members only';
			$this->assertSame( $post_id, $this->make_importer()->save_public( $form, $post_id ) );

			$again = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
			$this->assertSame( 'Members only', $again['login']['message'] );
			$this->assertTrue( $again['login']['status'] );
			$this->assertSame( [ 'status' => true, 'password' => 'secret' ], $again['password'], 'Re-import keeps SureForms-only settings.' );
		} finally {
			// Runs on failure too, so the stand-in filter and post never leak.
			remove_filter( 'default_post_metadata', $default, 20 );
			if ( $post_id ) {
				wp_delete_post( $post_id, true );
			}
		}
	}

	/**
	 * With an empty Fluent message and no `login.message` in the form's
	 * current value, the message falls back to the registered default.
	 *
	 * @return void
	 */
	public function test_login_message_falls_back_to_registered_default() {
		$key = '_srfm_additional_form_restriction';
		unregister_post_meta( SRFM_FORMS_POST_TYPE, $key );
		register_post_meta(
			SRFM_FORMS_POST_TYPE,
			$key,
			[
				'type'    => 'string',
				'single'  => true,
				'default' => (string) wp_json_encode( [ 'login' => [ 'status' => false, 'message' => 'Registered default.' ] ] ),
			]
		);

		$post_id = $this->make_importer()->save_public( $this->rules_form( [] ) );
		// The admin set only a password: the row exists but has no `login` key.
		update_post_meta( $post_id, $key, wp_slash( (string) wp_json_encode( [ 'password' => [ 'status' => true, 'password' => 'p' ] ] ) ) );

		$form = $this->rules_form(
			[ 'formSettings' => [ 'restrictions' => [ 'requireLogin' => [ 'enabled' => true, 'requireLoginMsg' => '' ] ] ] ]
		);
		$this->make_importer()->save_public( $form, $post_id );

		$row = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
		$this->assertTrue( $row['login']['status'] );
		$this->assertSame( 'Registered default.', $row['login']['message'] );
		$this->assertSame( [ 'status' => true, 'password' => 'p' ], $row['password'] );
	}

	/**
	 * insert_form_post() creates the form and writes the restriction meta only
	 * when Fluent requires login (no row otherwise, so Pro's default applies).
	 *
	 * @return void
	 */
	public function test_insert_form_post() {
		$key      = '_srfm_additional_form_restriction';
		$importer = $this->make_importer();

		$plain = $importer->save_public( $this->rules_form( [] ) );
		$this->assertGreaterThan( 0, $plain );
		$this->assertSame( 'sureforms_form', get_post_type( $plain ) );
		$this->assertFalse( metadata_exists( 'post', $plain, $key ), 'No login → no row; the registered default keeps applying.' );

		$login = $importer->save_public(
			$this->rules_form( [ 'formSettings' => [ 'restrictions' => [ 'requireLogin' => [ 'enabled' => true, 'requireLoginMsg' => 'Sign in <b>first</b>' ] ] ] ] )
		);
		$saved = json_decode( (string) get_post_meta( $login, $key, true ), true );
		$this->assertTrue( $saved['login']['status'] );
		$this->assertSame( 'Sign in first', $saved['login']['message'], 'Message is stripped of tags.' );

		wp_delete_post( $plain, true );
		wp_delete_post( $login, true );
	}

	/**
	 * M1: re-import keeps settings the admin added in SureForms. Compliance
	 * the previous import wrote is cleared when Fluent drops it; compliance
	 * the admin set (not written by the import) is kept. Login turned off in
	 * Fluent switches only `login.status` off.
	 *
	 * @return void
	 */
	public function test_update_form_post_keeps_sureforms_settings() {
		$key  = '_srfm_additional_form_restriction';
		$gdpr = [ 'formSettings' => [ 'delete_after_x_days' => 'yes', 'auto_delete_days' => '30', 'restrictions' => [ 'requireLogin' => [ 'enabled' => true, 'requireLoginMsg' => 'Members' ] ] ] ];

		$post_id = $this->make_importer()->save_public( $this->rules_form( $gdpr ) );
		$written = get_post_meta( $post_id, '_srfm_migrator_written_metas', true );
		$this->assertContains( '_srfm_compliance', $written );
		$this->assertContains( $key, $written );

		// Admin adds a password and a per-form IP rule; Fluent drops auto-delete and login.
		$row             = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
		$row['password'] = [ 'status' => true, 'password' => 'secret' ];
		$row['ip']       = [ 'status' => true, 'list' => '203.0.113.7' ];
		update_post_meta( $post_id, $key, wp_slash( (string) wp_json_encode( $row ) ) );
		$this->make_importer()->save_public( $this->rules_form( [] ), $post_id );

		$this->assertFalse( metadata_exists( 'post', $post_id, '_srfm_compliance' ), 'Compliance the import wrote is cleared.' );
		$this->assertTrue( metadata_exists( 'post', $post_id, $key ), 'Login off in Fluent must not delete the restriction row.' );
		$row = json_decode( (string) get_post_meta( $post_id, $key, true ), true );
		$this->assertFalse( $row['login']['status'] );
		$this->assertSame( 'Members', $row['login']['message'] );
		$this->assertSame( [ 'status' => true, 'password' => 'secret' ], $row['password'] );
		$this->assertSame( [ 'status' => true, 'list' => '203.0.113.7' ], $row['ip'], 'Per-form IP rule set in SureForms survives a login-off re-import.' );
		$this->assertNotContains( '_srfm_compliance', get_post_meta( $post_id, '_srfm_migrator_written_metas', true ) );

		// Admin now sets compliance and a captcha in SureForms; re-import keeps both.
		update_post_meta( $post_id, '_srfm_compliance', [ [ 'id' => 'gdpr', 'gdpr' => true ] ] );
		update_post_meta( $post_id, '_srfm_captcha_security_type', 'hcaptcha' );
		$this->make_importer()->save_public( $this->rules_form( [] ), $post_id );
		$kept = get_post_meta( $post_id, '_srfm_compliance', true );
		$this->assertSame( 'gdpr', $kept[0]['id'], 'Compliance the admin set is kept.' );
		$this->assertTrue( $kept[0]['gdpr'] );
		$this->assertSame( 'hcaptcha', get_post_meta( $post_id, '_srfm_captcha_security_type', true ) );
		$this->assertFalse( json_decode( (string) get_post_meta( $post_id, $key, true ), true )['login']['status'], 'Not touched again.' );

		wp_delete_post( $post_id, true );
	}

	/**
	 * M2: re-import keeps the form's styling and changes only the submit
	 * alignment; going back to left in Fluent resets the alignment only.
	 *
	 * @return void
	 */
	public function test_update_form_post_merges_styling() {
		$form = static function ( $align ) {
			return [
				'id'          => 3,
				'name'        => 'Contact',
				'form_fields' => [
					'fields'       => [],
					'submitButton' => [ 'settings' => [ 'align' => $align, 'button_ui' => [ 'text' => 'Send' ] ] ],
				],
				'meta'        => [],
			];
		};
		$importer = $this->make_importer();
		$post_id  = $importer->save_public( $form( 'center' ) );
		$styling  = get_post_meta( $post_id, '_srfm_forms_styling', true );
		$this->assertSame( 'center', $styling['submit_button_alignment'] );

		$styling['primary_color'] = '#123456';
		update_post_meta( $post_id, '_srfm_forms_styling', $styling );

		$this->make_importer()->save_public( $form( 'right' ), $post_id );
		$after = get_post_meta( $post_id, '_srfm_forms_styling', true );
		$this->assertSame( 'right', $after['submit_button_alignment'] );
		$this->assertSame( '#123456', $after['primary_color'], 'Admin styling is kept.' );

		$this->make_importer()->save_public( $form( 'left' ), $post_id );
		$after = get_post_meta( $post_id, '_srfm_forms_styling', true );
		$this->assertSame( 'left', $after['submit_button_alignment'] );
		$this->assertSame( '#123456', $after['primary_color'] );

		wp_delete_post( $post_id, true );
	}

	/**
	 * Call a private importer method.
	 *
	 * @param object       $importer Importer.
	 * @param string       $method   Method name.
	 * @param array<mixed> $args     Arguments.
	 * @return mixed
	 */
	private function call_private( $importer, $method, array $args ) {
		$ref = new ReflectionMethod( Fluent_Importer::class, $method );
		$ref->setAccessible( true );
		return $ref->invokeArgs( $importer, $args );
	}

	/**
	 * combine_groups() notes "partially imported" only when a combination is
	 * actually dropped, not when the cross product is exactly the cap.
	 *
	 * @return void
	 */
	public function test_combine_groups_notes_only_real_drops() {
		$group = static fn( $n ) => array_fill( 0, $n, [ [ 'field' => 'a', 'operator' => '=', 'value' => '1' ] ] );

		$importer = $this->make_importer();
		$exact    = $this->call_private( $importer, 'combine_groups', [ $group( 10 ), $group( 5 ), 'Exact' ] );
		$this->assertCount( 50, $exact );
		$this->assertStringNotContainsString( 'partially imported', implode( "\n", $importer->notes() ) );

		$importer = $this->make_importer();
		$over     = $this->call_private( $importer, 'combine_groups', [ $group( 17 ), $group( 3 ), 'Over' ] );
		$this->assertCount( 50, $over );
		$this->assertStringContainsString( 'partially imported', implode( "\n", $importer->notes() ) );
	}

	/**
	 * Repeater column slugs: label when it slugifies cleanly, `col-N` for a
	 * label that would become percent-encoded, `attributes.name` when set.
	 *
	 * @return void
	 */
	public function test_repeater_column_slugs_avoid_percent_encoding() {
		$importer = $this->make_importer();
		$repeater = [
			'element'    => 'repeater_field',
			'attributes' => [ 'name' => 'repeater_field' ],
			'settings'   => [ 'label' => 'Guests' ],
			'fields'     => [
				[ 'element' => 'input_text', 'attributes' => [ 'type' => 'text' ], 'settings' => [ 'label' => 'Size' ] ],
				[ 'element' => 'input_text', 'attributes' => [ 'type' => 'text' ], 'settings' => [ 'label' => '名前' ] ],
				[ 'element' => 'input_text', 'attributes' => [ 'type' => 'text', 'name' => 'guest_email' ], 'settings' => [ 'label' => 'Email' ] ],
			],
		];
		$metas = $importer->get_form_metas_public( $this->form( [ $repeater ] ) );
		$slugs = array_column( $metas['_srfm_migrator_field_map']['repeater_field']['repeater_cols'], 'slug' );
		$this->assertSame( [ 'repeater-field-size', 'repeater-field-col-2', 'repeater-field-guest-email' ], $slugs );
		foreach ( $slugs as $slug ) {
			$this->assertStringNotContainsString( '%', $slug );
		}
	}

	/**
	 * pro_label() names a Signature field instead of showing the raw key.
	 *
	 * @return void
	 */
	public function test_pro_label_signature() {
		$this->assertSame( 'Signature (needs SureForms Premium)', $this->call_private( $this->make_importer(), 'pro_label', [ 'signature' ] ) );

		// Premium active but older than its Fluent overlay: the fields drop
		// too, and the note says to update rather than to buy.
		$old           = $this->make_importer();
		$old->outdated = true;
		$this->assertSame( 'Signature (update SureForms Premium to import it)', $this->call_private( $old, 'pro_label', [ 'signature' ] ) );
	}
}
