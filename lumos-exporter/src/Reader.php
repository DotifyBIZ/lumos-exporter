<?php

namespace Dotify\LumosExporter;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the site as Lumos ADR 0004 describes it: raw, as WordPress stores it,
 * so that Lumos can map it and map it again later. Nothing here writes.
 * Lists come PER_PAGE items at a time, in id order, with whether more follow.
 */
final class Reader {

	public const PER_PAGE = 50;

	/** Statuses an import brings over: everything but trash, auto-drafts and revisions. */
	private const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** Plugins whose data the import reads, by the constant that holds their version. */
	private const PLUGINS = array(
		'elementor'                => 'ELEMENTOR_VERSION',
		'elementor-pro'            => 'ELEMENTOR_PRO_VERSION',
		'essential-addons'         => 'EAEL_PLUGIN_VERSION',
		'essential-addons-pro'     => 'EAEL_PRO_PLUGIN_VERSION',
		'wordpress-seo'            => 'WPSEO_VERSION',
		'seo-by-rank-math'         => 'RANK_MATH_VERSION',
		'redirection'              => 'REDIRECTION_VERSION',
		'polylang'                 => 'POLYLANG_VERSION',
		'sitepress-multilingual-cms' => 'ICL_SITEPRESS_VERSION',
	);

	/** @return array<string, mixed> */
	public static function manifest(): array {
		$plugins = array();
		foreach ( self::PLUGINS as $slug => $constant ) {
			$plugins[ $slug ] = defined( $constant ) ? (string) constant( $constant ) : null;
		}
		$counts = array();
		foreach ( self::types() as $type ) {
			$counted         = (array) wp_count_posts( $type );
			$counts[ $type ] = array_sum( array_intersect_key( $counted, array_flip( self::STATUSES ) ) );
		}
		$attachments = (array) wp_count_posts( 'attachment' );

		return array(
			'site'     => array(
				'name'        => get_bloginfo( 'name' ),
				'description' => get_bloginfo( 'description' ),
				'address'     => home_url( '/' ),
				'language'    => get_locale(),
				'timezone'    => wp_timezone_string(),
				'permalinks'  => (string) get_option( 'permalink_structure' ),
				'front'       => array(
					'shows' => (string) get_option( 'show_on_front' ),
					'page'  => (int) get_option( 'page_on_front' ),
					'posts' => (int) get_option( 'page_for_posts' ),
				),
				'icon'        => (int) get_option( 'site_icon' ),
				'logo'        => (int) get_theme_mod( 'custom_logo' ),
				'theme'       => get_stylesheet(),
				'comments'    => array(
					'open'       => 'open' === get_option( 'default_comment_status' ),
					'registered' => (bool) get_option( 'comment_registration' ),
				),
			),
			'versions' => array(
				'exporter'  => Plugin::VERSION,
				'wordpress' => get_bloginfo( 'version' ),
				'php'       => PHP_VERSION,
				'plugins'   => $plugins,
			),
			'kit'      => (int) get_option( 'elementor_active_kit' ),
			'counts'   => $counts,
			'media'    => (int) ( $attachments['inherit'] ?? 0 ) + (int) ( $attachments['private'] ?? 0 ),
		);
	}

	/**
	 * The post types an import reads: those with an admin screen, Elementor's templates among them.
	 *
	 * @return list<string>
	 */
	public static function types(): array {
		$types = get_post_types( array( 'show_ui' => true ) );
		// Elementor's templates and kit stay readable while Elementor is switched off: its pages still point at them.
		if ( get_option( 'elementor_active_kit' ) ) {
			$types[] = 'elementor_library';
		}

		return array_values( array_unique( array_diff( $types, array( 'attachment' ) ) ) );
	}

	/**
	 * Entries of one post type, any status but trash.
	 *
	 * @return array{items: list<array<string, mixed>>, more: bool}|\WP_Error
	 */
	public static function entries( string $type, int $page ) {
		if ( ! in_array( $type, self::types(), true ) ) {
			return new \WP_Error( 'lumos_export_unknown_type', 'No such post type.', array( 'status' => 404 ) );
		}
		$query = new \WP_Query(
			array(
				'post_type'              => $type,
				'post_status'            => self::STATUSES,
				'posts_per_page'         => self::PER_PAGE + 1,
				'offset'                 => ( $page - 1 ) * self::PER_PAGE,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				// Every language: WPML filters by the current one unless filters are off, Polylang unless lang is empty.
				'suppress_filters'       => true,
				'lang'                   => '',
			)
		);
		/** @var list<\WP_Post> $posts */
		$posts = $query->posts;

		return self::page( array_map( array( self::class, 'entry' ), $posts ) );
	}

	/** @return array<string, mixed> */
	private static function entry( \WP_Post $post ): array {
		$meta = array();
		foreach ( (array) get_post_meta( $post->ID ) as $key => $values ) {
			$meta[ (string) $key ] = array_map(
				static function ( $value ) {
					return is_string( $value ) ? maybe_unserialize( $value ) : $value;
				},
				(array) $values
			);
		}
		$first = static function ( string $key ) use ( $meta ) {
			return $meta[ $key ][0] ?? null;
		};
		$terms = array();
		$found = wp_get_object_terms( $post->ID, get_object_taxonomies( $post->post_type ) );
		foreach ( is_array( $found ) ? $found : array() as $term ) {
			$terms[ $term->taxonomy ][] = $term->term_id;
		}
		$seo    = array();
		$fields = array();
		foreach ( $meta as $key => $values ) {
			if ( 0 === strpos( $key, '_yoast_wpseo_' ) || 0 === strpos( $key, 'rank_math_' ) ) {
				$seo[ $key ] = $values[0];
			} elseif ( '_' !== substr( $key, 0, 1 ) ) {
				// Custom fields, ACF's among them: one value, or a list when the key repeats.
				$fields[ $key ] = 1 === count( $values ) ? $values[0] : $values;
			}
		}
		$data      = $first( '_elementor_data' );
		$elementor = is_string( $data ) ? json_decode( $data, true ) : null;

		return array(
			'id'           => $post->ID,
			'type'         => $post->post_type,
			'status'       => $post->post_status,
			'slug'         => $post->post_name,
			'parent'       => $post->post_parent,
			'order'        => $post->menu_order,
			'title'        => $post->post_title,
			'excerpt'      => $post->post_excerpt,
			'content'      => $post->post_content,
			'date'         => self::utc( $post->post_date_gmt ),
			'modified'     => self::utc( $post->post_modified_gmt ),
			'author'       => get_the_author_meta( 'display_name', (int) $post->post_author ),
			'address'      => get_permalink( $post ),
			'image'        => (int) get_post_thumbnail_id( $post ),
			'comments'     => 'open' === $post->comment_status,
			'terms'        => $terms,
			'template'     => (string) $first( '_wp_page_template' ),
			'language'     => self::language( $post ),
			'elementor'    => null === $first( '_elementor_edit_mode' ) && null === $elementor ? null : array(
				'mode'       => $first( '_elementor_edit_mode' ),
				'version'    => $first( '_elementor_version' ),
				'data'       => $elementor,
				'settings'   => $first( '_elementor_page_settings' ),
				'type'       => $first( '_elementor_template_type' ),
				'conditions' => $first( '_elementor_conditions' ),
				'popup'      => $first( '_elementor_popup_display_settings' ),
			),
			'seo'          => $seo,
			'fields'       => $fields,
		);
	}

	/**
	 * The entry's language and its translations by language, from Polylang or WPML; empty without either.
	 *
	 * @return array{code: string|null, translations: array<string, int>}
	 */
	private static function language( \WP_Post $post ): array {
		if ( function_exists( 'pll_get_post_language' ) && function_exists( 'pll_get_post_translations' ) ) {
			$code = pll_get_post_language( $post->ID, 'slug' );

			return array(
				'code'         => is_string( $code ) ? $code : null,
				'translations' => array_map( 'intval', (array) pll_get_post_translations( $post->ID ) ),
			);
		}
		if ( has_filter( 'wpml_post_language_details' ) ) {
			$details      = apply_filters( 'wpml_post_language_details', null, $post->ID );
			$element      = 'post_' . $post->post_type;
			$trid         = apply_filters( 'wpml_element_trid', null, $post->ID, $element );
			$translations = array();
			foreach ( (array) apply_filters( 'wpml_get_element_translations', null, $trid, $element ) as $code => $translation ) {
				$translations[ (string) $code ] = (int) ( $translation->element_id ?? 0 );
			}

			return array(
				'code'         => is_array( $details ) && is_string( $details['language_code'] ?? null ) ? $details['language_code'] : null,
				'translations' => $translations,
			);
		}

		return array(
			'code'         => null,
			'translations' => array(),
		);
	}

	/**
	 * Terms of one taxonomy, in id order.
	 *
	 * @return array{items: list<array<string, mixed>>, more: bool}|\WP_Error
	 */
	public static function terms( string $taxonomy, int $page ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return new \WP_Error( 'lumos_export_unknown_taxonomy', 'No such taxonomy.', array( 'status' => 404 ) );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'term_id',
				'order'      => 'ASC',
				'number'     => self::PER_PAGE + 1,
				'offset'     => ( $page - 1 ) * self::PER_PAGE,
				'lang'       => '',
			)
		);
		$items = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$language = function_exists( 'pll_get_term_language' ) ? pll_get_term_language( $term->term_id, 'slug' ) : null;
			$link     = get_term_link( $term );
			$items[]  = array(
				'id'          => $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'parent'      => $term->parent,
				'description' => $term->description,
				'language'    => is_string( $language ) ? $language : null,
				'link'        => is_string( $link ) ? $link : null,
			);
		}

		return self::page( $items );
	}

	/**
	 * Attachments, in id order. Lumos downloads each file from its address.
	 *
	 * @return array{items: list<array<string, mixed>>, more: bool}
	 */
	public static function media( int $page ): array {
		$query = new \WP_Query(
			array(
				'post_type'        => 'attachment',
				'post_status'      => array( 'inherit', 'private' ),
				'posts_per_page'   => self::PER_PAGE + 1,
				'offset'           => ( $page - 1 ) * self::PER_PAGE,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'lang'             => '',
			)
		);
		$items = array();
		/** @var list<\WP_Post> $posts */
		$posts = $query->posts;
		foreach ( $posts as $post ) {
			$sizes   = wp_get_attachment_metadata( $post->ID );
			$items[] = array(
				'id'      => $post->ID,
				'address' => (string) wp_get_attachment_url( $post->ID ),
				'file'    => (string) get_post_meta( $post->ID, '_wp_attached_file', true ),
				'type'    => $post->post_mime_type,
				'width'   => is_array( $sizes ) && isset( $sizes['width'] ) ? (int) $sizes['width'] : null,
				'height'  => is_array( $sizes ) && isset( $sizes['height'] ) ? (int) $sizes['height'] : null,
				'alt'     => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
				'title'   => $post->post_title,
				'caption' => $post->post_excerpt,
				'date'    => self::utc( $post->post_date_gmt ),
			);
		}

		return self::page( $items );
	}

	/**
	 * Approved comments in id order, never pingbacks or trackbacks, and never the author's email or address.
	 *
	 * @return array{items: list<array<string, mixed>>, more: bool}
	 */
	public static function comments( int $page ): array {
		$found = get_comments(
			array(
				'status'   => 'approve',
				'type__in' => array( 'comment', '' ),
				'orderby'  => 'comment_ID',
				'order'    => 'ASC',
				'number'   => self::PER_PAGE + 1,
				'offset'   => ( $page - 1 ) * self::PER_PAGE,
			)
		);
		$items = array();
		foreach ( $found as $comment ) {
			$items[] = array(
				'id'      => (int) $comment->comment_ID,
				'post'    => (int) $comment->comment_post_ID,
				'parent'  => (int) $comment->comment_parent,
				'author'  => $comment->comment_author,
				'url'     => $comment->comment_author_url,
				'date'    => self::utc( $comment->comment_date_gmt ),
				'content' => $comment->comment_content,
			);
		}

		return self::page( $items );
	}

	/** @return array<string, mixed> every menu with its items, and the theme locations each fills */
	public static function menus(): array {
		$registered = get_registered_nav_menus();
		$locations  = array();
		foreach ( get_nav_menu_locations() as $location => $menu ) {
			$locations[] = array(
				'location' => (string) $location,
				'name'     => (string) ( $registered[ $location ] ?? $location ),
				'menu'     => (int) $menu,
			);
		}
		$menus = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = array();
			foreach ( wp_get_nav_menu_items( $menu->term_id ) ?: array() as $item ) {
				$items[] = array(
					'id'        => (int) $item->ID,
					'parent'    => (int) $item->menu_item_parent,
					'order'     => (int) $item->menu_order,
					'title'     => (string) $item->title,
					'url'       => (string) $item->url,
					'type'      => (string) $item->type,
					'object'    => (string) $item->object,
					'object_id' => (int) $item->object_id,
					'target'    => (string) $item->target,
					'classes'   => array_values( array_filter( (array) $item->classes ) ),
				);
			}
			$menus[] = array(
				'id'    => $menu->term_id,
				'name'  => $menu->name,
				'slug'  => $menu->slug,
				'items' => $items,
			);
		}

		return array(
			'locations' => $locations,
			'menus'     => $menus,
		);
	}

	/**
	 * Redirects from Redirection, Rank Math and Yoast Premium, as each stores them.
	 *
	 * @return array{items: list<array<string, mixed>>, more: bool}
	 */
	public static function redirects( int $page ): array {
		global $wpdb;
		$all = array();

		$table = $wpdb->prefix . 'redirection_items';
		if ( self::exists( $table ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is the site's own prefix.
			$rows = $wpdb->get_results( "SELECT url, action_data, action_code, regex FROM {$table} WHERE status = 'enabled' AND action_type = 'url' ORDER BY id", ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$all[] = array(
					'source' => 'redirection',
					'from'   => (string) $row['url'],
					'match'  => $row['regex'] ? 'regex' : 'exact',
					'to'     => (string) $row['action_data'],
					'code'   => (int) $row['action_code'],
				);
			}
		}

		$table = $wpdb->prefix . 'rank_math_redirections';
		if ( self::exists( $table ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is the site's own prefix.
			$rows = $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$table} WHERE status = 'active' ORDER BY id", ARRAY_A );
			foreach ( (array) $rows as $row ) {
				foreach ( (array) maybe_unserialize( $row['sources'] ) as $source ) {
					$all[] = array(
						'source' => 'rank-math',
						'from'   => (string) ( $source['pattern'] ?? '' ),
						'match'  => (string) ( $source['comparison'] ?? 'exact' ),
						'to'     => (string) $row['url_to'],
						'code'   => (int) $row['header_code'],
					);
				}
			}
		}

		foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $redirect ) {
			if ( is_array( $redirect ) ) {
				$all[] = array(
					'source' => 'yoast',
					'from'   => (string) ( $redirect['origin'] ?? '' ),
					'match'  => 'regex' === ( $redirect['format'] ?? '' ) ? 'regex' : 'exact',
					'to'     => (string) ( $redirect['url'] ?? '' ),
					'code'   => (int) ( $redirect['type'] ?? 301 ),
				);
			}
		}

		return self::page( array_slice( $all, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE + 1 ) );
	}

	/**
	 * One page of a list read with one item more than a page, which says whether more follow.
	 *
	 * @param list<array<string, mixed>> $items
	 * @return array{items: list<array<string, mixed>>, more: bool}
	 */
	private static function page( array $items ): array {
		return array(
			'items' => array_slice( $items, 0, self::PER_PAGE ),
			'more'  => count( $items ) > self::PER_PAGE,
		);
	}

	/** A date WordPress keeps in UTC, or null for the zero date it gives a draft that was never dated. */
	private static function utc( string $date ): ?string {
		return '0000-00-00 00:00:00' === $date ? null : $date;
	}

	private static function exists( string $table ): bool {
		global $wpdb;

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}
}
