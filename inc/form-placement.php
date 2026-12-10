<?php
/**
 * Where forms are shown on the site.
 *
 * A form reaches visitors on its own Instant Form page, or on a page of the
 * site: as a block, a shortcode, an Elementor widget or a Bricks element.
 * The after-publish step, the page picker and the `form_display` event all
 * read that from here.
 *
 * @package sureforms
 * @since 2.14.5
 */

namespace SRFM\Inc;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Finds the pages a form is on, and how a page is built.
 *
 * @since 2.14.5
 */
class Form_Placement {
	/**
	 * How many posts a site-wide count reads at most, per kind of content.
	 *
	 * @since 2.14.5
	 */
	private const SCAN_LIMIT = 2000;

	/**
	 * How many candidate posts a single form's lookup reads at most.
	 *
	 * @since 2.14.5
	 */
	private const FIND_LIMIT = 50;

	/**
	 * The first published page (or post) that shows a form.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return array{page_id:int,title:string,url:string,method:string}|null
	 */
	public static function find( $form_id ) {
		global $wpdb;

		$form_id = absint( $form_id );
		// Pages visitors can open: not synced patterns, templates or menus,
		// whose permalinks lead nowhere.
		$types = self::viewable_types();
		if ( ! $form_id || empty( $types ) ) {
			return null;
		}
		$in = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		$found = [];

		// Candidates only: the block's attributes can come in any order
		// ({"blockId":"…","id":12}), so each one is read before it counts.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Editor panel and dashboard checklist; the IN list is placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				WHERE post_status = 'publish'
				AND post_type IN ( {$in} )
				AND (
					( post_content LIKE %s AND ( post_content LIKE %s OR post_content LIKE %s ) )
					OR post_content LIKE %s OR post_content LIKE %s
				)
				ORDER BY ID ASC LIMIT %d",
				array_merge(
					$types,
					[
						'%' . $wpdb->esc_like( 'wp:srfm/form' ) . '%',
						'%' . $wpdb->esc_like( '"id":' . $form_id . '}' ) . '%',
						'%' . $wpdb->esc_like( '"id":' . $form_id . ',' ) . '%',
						'%' . $wpdb->esc_like( '[sureforms id="' . $form_id . '"' ) . '%',
						'%' . $wpdb->esc_like( "[sureforms id='" . $form_id . "'" ) . '%',
						self::FIND_LIMIT,
					]
				)
			)
		);
		// phpcs:enable
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$content = Helper::get_string_value( $row->post_content );
			if ( in_array( $form_id, self::block_ids( $content ), true ) ) {
				$found[] = [ absint( $row->ID ), 'block' ];
				break;
			}
			if ( in_array( $form_id, self::shortcode_ids( $content ), true ) ) {
				$found[] = [ absint( $row->ID ), 'shortcode' ];
				break;
			}
		}

		foreach ( self::meta_patterns( $form_id ) as $method => [ $meta_key, $patterns ] ) {
			foreach ( $patterns as $pattern ) {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Editor panel and dashboard checklist; the IN list is placeholders.
				$page_id = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT p.ID FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
						WHERE p.post_status = 'publish'
						AND p.post_type IN ( {$in} )
						AND pm.meta_key = %s
						AND pm.meta_value LIKE %s
						ORDER BY p.ID ASC LIMIT 1",
						array_merge( $types, [ $meta_key, '%' . $wpdb->esc_like( $pattern ) . '%' ] )
					)
				);
				// phpcs:enable
				if ( $page_id ) {
					$found[] = [ absint( $page_id ), $method ];
					break;
				}
			}
		}

		if ( empty( $found ) ) {
			return null;
		}

		// The oldest page: most likely the one the owner set up for it.
		usort(
			$found,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		[ $page_id, $method ] = $found[0];

		return [
			'page_id' => $page_id,
			'title'   => Helper::plain_title( $page_id ),
			'url'     => Helper::get_string_value( get_permalink( $page_id ) ),
			'method'  => $method,
		];
	}

	/**
	 * The newest draft or pending page (or other viewable post) that holds a
	 * form's block, such as the one "Create a new page" makes, and that the
	 * current user can edit.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return array{id:int,title:string,edit_url:string}|null
	 */
	public static function find_draft( $form_id ) {
		global $wpdb;

		$form_id = absint( $form_id );
		$types   = self::viewable_types();
		if ( ! $form_id || empty( $types ) ) {
			return null;
		}

		// Candidates only, as in find(): each one's blocks are read before it counts.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Editor panel only; the IN list is placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				WHERE post_status IN ( 'draft', 'pending' )
				AND post_type IN ( " . implode( ', ', array_fill( 0, count( $types ), '%s' ) ) . ' )
				AND post_content LIKE %s
				AND ( post_content LIKE %s OR post_content LIKE %s )
				ORDER BY ID DESC LIMIT %d',
				array_merge(
					$types,
					[
						'%' . $wpdb->esc_like( 'wp:srfm/form' ) . '%',
						'%' . $wpdb->esc_like( '"id":' . $form_id . '}' ) . '%',
						'%' . $wpdb->esc_like( '"id":' . $form_id . ',' ) . '%',
						self::FIND_LIMIT,
					]
				)
			)
		);
		// phpcs:enable

		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$page_id = absint( $row->ID );
			if ( in_array( $form_id, self::block_ids( Helper::get_string_value( $row->post_content ) ), true ) && current_user_can( 'edit_post', $page_id ) ) {
				return [
					'id'       => $page_id,
					'title'    => Helper::plain_title( $page_id ),
					'edit_url' => self::edit_url( $page_id ),
				];
			}
		}
		return null;
	}

	/**
	 * Whether a page shows a form, in any of the ways.
	 *
	 * @param int $page_id Page ID.
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return bool
	 */
	public static function page_has_form( $page_id, $form_id ) {
		$form_id = absint( $form_id );
		$content = Helper::get_string_value( get_post_field( 'post_content', $page_id ) );

		if ( in_array( $form_id, self::ids_in_content( $content ), true ) ) {
			return true;
		}

		foreach ( self::meta_patterns( $form_id ) as [ $meta_key, $patterns ] ) {
			$meta = get_post_meta( $page_id, $meta_key, true );
			// Bricks' elements come back unserialized: match them as stored.
			$meta = is_array( $meta ) ? maybe_serialize( $meta ) : $meta;
			if ( ! is_string( $meta ) ) {
				continue;
			}
			foreach ( $patterns as $pattern ) {
				if ( false !== strpos( $meta, $pattern ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The page builder a page is edited with, when it is not the block editor.
	 *
	 * @param int $page_id Page ID.
	 * @since 2.14.5
	 * @return string `elementor`, `bricks` or '' for the block editor.
	 */
	public static function page_builder( $page_id ) {
		if ( defined( 'ELEMENTOR_VERSION' ) && 'builder' === get_post_meta( $page_id, '_elementor_edit_mode', true ) ) {
			return 'elementor';
		}
		if ( defined( 'BRICKS_VERSION' ) && 'bricks' === get_post_meta( $page_id, '_bricks_editor_mode', true ) ) {
			return 'bricks';
		}
		return '';
	}

	/**
	 * Where a page is edited: in its page builder when it has one.
	 *
	 * @param int $page_id Page ID.
	 * @since 2.14.5
	 * @return string
	 */
	public static function edit_url( $page_id ) {
		$builder = self::page_builder( $page_id );
		if ( 'elementor' === $builder ) {
			return admin_url( 'post.php?post=' . absint( $page_id ) . '&action=elementor' );
		}
		if ( 'bricks' === $builder ) {
			return add_query_arg( 'bricks', 'run', Helper::get_string_value( get_permalink( $page_id ) ) );
		}
		return Helper::get_string_value( get_edit_post_link( $page_id, 'raw' ) );
	}

	/**
	 * How the site's published forms reach visitors, for the `form_display`
	 * event: counts only.
	 *
	 * @since 2.14.5
	 * @return array<string,int>
	 */
	public static function summary() {
		$published = get_posts(
			[
				'post_type'      => SRFM_FORMS_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			]
		);
		$published = array_map( 'absint', is_array( $published ) ? $published : [] );

		$by_method = self::all();
		$embedded  = array_intersect( $published, array_keys( $by_method ) );
		$instant   = array_filter(
			$published,
			static function ( $form_id ) {
				return Get_Started::is_instant_form( $form_id );
			}
		);

		$summary = [
			'published' => count( $published ),
			'instant'   => count( $instant ),
			'embedded'  => count( $embedded ),
			'both'      => count( array_intersect( $instant, $embedded ) ),
			'neither'   => count( array_diff( $published, $instant, $embedded ) ),
		];
		foreach ( [ 'block', 'shortcode', 'elementor', 'bricks' ] as $method ) {
			$summary[ $method ] = count(
				array_filter(
					$embedded,
					static function ( $form_id ) use ( $by_method, $method ) {
						return in_array( $method, $by_method[ $form_id ], true );
					}
				)
			);
		}

		return $summary;
	}

	/**
	 * Every form shown on a published page, with the ways it is shown.
	 *
	 * @since 2.14.5
	 * @return array<int,array<string>> Form ID => methods.
	 */
	private static function all() {
		global $wpdb;

		$found = [];
		$add   = static function ( $form_id, $method ) use ( &$found ) {
			$form_id = absint( $form_id );
			if ( $form_id && ( empty( $found[ $form_id ] ) || ! in_array( $method, $found[ $form_id ], true ) ) ) {
				$found[ $form_id ][] = $method;
			}
		};

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs at most daily, for the usage event.
		$contents = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_content FROM {$wpdb->posts}
				WHERE post_status = 'publish'
				AND post_type NOT IN ( %s, 'revision' )
				AND ( post_content LIKE %s OR post_content LIKE %s )
				LIMIT %d",
				SRFM_FORMS_POST_TYPE,
				'%' . $wpdb->esc_like( 'wp:srfm/form' ) . '%',
				'%' . $wpdb->esc_like( '[sureforms' ) . '%',
				self::SCAN_LIMIT
			)
		);
		foreach ( $contents as $content ) {
			$content = Helper::get_string_value( $content );
			foreach ( self::block_ids( $content ) as $form_id ) {
				$add( $form_id, 'block' );
			}
			foreach ( self::shortcode_ids( $content ) as $form_id ) {
				$add( $form_id, 'shortcode' );
			}
		}

		$builders = [
			'elementor' => [ '_elementor_data', '/"srfm_form_block":"(\d+)"/' ],
			'bricks'    => [ '_bricks_page_content_2', '/s:7:"form-id";(?:s:\d+:"(\d+)"|i:(\d+);)/' ],
		];
		foreach ( $builders as $method => $builder ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Runs at most daily, for the usage event.
			$metas = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT pm.meta_value FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE p.post_status = 'publish'
					AND pm.meta_key = %s
					AND ( pm.meta_value LIKE %s OR pm.meta_value LIKE %s )
					LIMIT %d",
					$builder[0],
					'%' . $wpdb->esc_like( 'srfm_form_block' ) . '%',
					'%' . $wpdb->esc_like( 'form-id' ) . '%',
					self::SCAN_LIMIT
				)
			);
			foreach ( $metas as $meta ) {
				if ( preg_match_all( $builder[1], Helper::get_string_value( $meta ), $matches ) ) {
					foreach ( array_merge( $matches[1], $matches[2] ?? [] ) as $form_id ) {
						$add( $form_id, $method );
					}
				}
			}
		}

		return $found;
	}

	/**
	 * Post types a visitor can open, where a placed form counts as on the
	 * site: public ones, less forms and attachments.
	 *
	 * @since 2.14.5
	 * @return array<string>
	 */
	private static function viewable_types() {
		return array_values( array_diff( get_post_types( [ 'public' => true ] ), [ SRFM_FORMS_POST_TYPE, 'attachment' ] ) );
	}

	/**
	 * Form IDs in a page's content: blocks and shortcodes.
	 *
	 * @param string $content Post content.
	 * @since 2.14.5
	 * @return array<int>
	 */
	private static function ids_in_content( $content ) {
		return array_values( array_unique( array_merge( self::block_ids( $content ), self::shortcode_ids( $content ) ) ) );
	}

	/**
	 * Form IDs of the SureForms blocks in a page's content.
	 *
	 * The id can be anywhere in the attributes: the block editor saves
	 * {"blockId":"…","id":12}. Attribute strings never hold "--" (the editor
	 * escapes it), so the attributes end at the first "} -->" or "} /-->".
	 *
	 * @param string $content Post content.
	 * @since 2.14.5
	 * @return array<int>
	 */
	private static function block_ids( $content ) {
		$ids = [];
		if ( preg_match_all( '/<!--\s+wp:srfm\/form\s+(\{.*?\})\s+\/?-->/s', $content, $matches ) ) {
			foreach ( $matches[1] as $json ) {
				$attrs = json_decode( $json, true );
				if ( is_array( $attrs ) && isset( $attrs['id'] ) && is_numeric( $attrs['id'] ) && absint( $attrs['id'] ) ) {
					$ids[] = absint( $attrs['id'] );
				}
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Form IDs of the [sureforms] shortcodes in a page's content.
	 *
	 * @param string $content Post content.
	 * @since 2.14.5
	 * @return array<int>
	 */
	private static function shortcode_ids( $content ) {
		$ids = [];
		if ( preg_match_all( '/\[sureforms\s+id=["\'](\d+)["\']/', $content, $matches ) ) {
			$ids = array_filter( array_map( 'absint', $matches[1] ) );
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * How the page builders store a form on a page: meta key and the text
	 * that names this form in it.
	 *
	 * @param int $form_id Form ID.
	 * @since 2.14.5
	 * @return array<string,array{0:string,1:array<int,string>}> Method => [ meta key, patterns ].
	 */
	private static function meta_patterns( $form_id ) {
		$id = (string) absint( $form_id );
		return [
			'elementor' => [ '_elementor_data', [ '"srfm_form_block":"' . $id . '"' ] ],
			// Bricks keeps its elements serialized. Its editor saves a string id;
			// imported or code-built pages can hold an integer (as all() accepts).
			'bricks'    => [
				'_bricks_page_content_2',
				[
					's:7:"form-id";s:' . strlen( $id ) . ':"' . $id . '"',
					's:7:"form-id";i:' . $id . ';',
				],
			],
		];
	}
}
