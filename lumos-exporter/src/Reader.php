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
		'advanced-custom-fields'   => 'ACF_VERSION',
		'contact-form-7'           => 'WPCF7_VERSION',
		'flamingo'                 => 'FLAMINGO_VERSION',
		'wpforms'                  => 'WPFORMS_VERSION',
		'woocommerce'              => 'WC_VERSION',
	);

	/** Post types without an admin screen of their own that hold what a site is made of: field and form definitions, messages, translated strings, code snippets. */
	private const EXTRA_TYPES = array( 'acf-field-group', 'acf-field', 'wpcf7_contact_form', 'wpforms', 'flamingo_inbound', 'polylang_mo', 'wpcode' );

	/** Meta sent in its own shape (elementor), or only the editor's bookkeeping: left out of an entry's raw meta. */
	private const HEAVY_META = array( '_elementor_data', '_elementor_css', '_elementor_element_cache', '_elementor_page_assets', '_elementor_controls_usage', '_edit_lock', '_edit_last' );

	/** Keys of settings that may hold a credential: never sent, at any depth. */
	private const SECRET = '/pass|secret|token|api_?key|licen[cs]e|auth|salt/i';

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
				'formats'      => array(
					'date'        => (string) get_option( 'date_format' ),
					'time'        => (string) get_option( 'time_format' ),
					'week_starts' => (int) get_option( 'start_of_week' ),
				),
				'per_page'     => (int) get_option( 'posts_per_page' ),
				'indexed'      => '1' === (string) get_option( 'blog_public' ),
				'sticky'       => array_values( array_map( 'intval', (array) get_option( 'sticky_posts', array() ) ) ),
				'css'          => wp_get_custom_css(),
				'registration' => array(
					'open' => (bool) get_option( 'users_can_register' ),
					'role' => (string) get_option( 'default_role' ),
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
			'users'      => count_users()['total_users'],
			'types'      => self::described_types(),
			'taxonomies' => self::taxonomies(),
			'languages'  => self::languages(),
			'active'     => self::active_plugins(),
			'options'    => array(
				'theme_mods' => self::redact( get_theme_mods() ),
				// The theme's own settings, where a theme keeps them outside its mods: its type, colours and header.
				'theme'      => self::redact( self::theme_settings() ),
				'widgets'    => self::redact( self::widgets() ),
				// Code a plugin adds to every page's head or foot, such as an analytics tag (Insert Headers and Footers).
				'scripts'    => array(
					'head' => (string) get_option( 'ihaf_insert_header' ),
					'body' => (string) get_option( 'ihaf_insert_body' ),
					'foot' => (string) get_option( 'ihaf_insert_footer' ),
				),
				'seo'        => self::redact(
					array(
						'yoast_titles'      => get_option( 'wpseo_titles' ),
						'yoast_social'      => get_option( 'wpseo_social' ),
						'rank_math_titles'  => get_option( 'rank-math-options-titles' ),
						'rank_math_general' => get_option( 'rank-math-options-general' ),
					)
				),
			),
		);
	}

	/**
	 * Each post type read, with its names and the address its entries and archive live at.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function described_types(): array {
		$all = array();
		foreach ( self::types() as $name ) {
			$type = get_post_type_object( $name );
			if ( null === $type ) {
				continue;
			}
			$rewrite      = is_array( $type->rewrite ) ? $type->rewrite : array();
			$base         = isset( $rewrite['slug'] ) ? (string) $rewrite['slug'] : null;
			$all[ $name ] = array(
				'label'        => (string) $type->labels->name,
				'singular'     => (string) $type->labels->singular_name,
				'public'       => (bool) $type->public,
				'hierarchical' => (bool) $type->hierarchical,
				'base'         => $base,
				'archive'      => true === $type->has_archive ? ( $base ?? $name ) : ( is_string( $type->has_archive ) ? $type->has_archive : null ),
				'taxonomies'   => get_object_taxonomies( $name ),
			);
		}

		return $all;
	}

	/**
	 * Each taxonomy with an admin screen, with its names, the types it sorts and the address its archives live at.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function taxonomies(): array {
		$all = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $name => $taxonomy ) {
			$rewrite              = is_array( $taxonomy->rewrite ) ? $taxonomy->rewrite : array();
			$count                = wp_count_terms( array( 'taxonomy' => $name, 'hide_empty' => false ) );
			$all[ (string) $name ] = array(
				'label'        => (string) $taxonomy->labels->name,
				'singular'     => (string) $taxonomy->labels->singular_name,
				'public'       => (bool) $taxonomy->public,
				'hierarchical' => (bool) $taxonomy->hierarchical,
				'types'        => array_values( (array) $taxonomy->object_type ),
				'base'         => isset( $rewrite['slug'] ) ? (string) $rewrite['slug'] : null,
				'count'        => is_numeric( $count ) ? (int) $count : 0,
			);
		}

		return $all;
	}

	/**
	 * The site's languages from Polylang or WPML, the default first named.
	 *
	 * @return array{plugin: string|null, default: string|null, list: list<string>}
	 */
	private static function languages(): array {
		if ( function_exists( 'pll_languages_list' ) && function_exists( 'pll_default_language' ) ) {
			$default = pll_default_language( 'slug' );

			return array(
				'plugin'  => 'polylang',
				'default' => is_string( $default ) ? $default : null,
				'list'    => array_values( array_map( 'strval', (array) pll_languages_list( array( 'fields' => 'slug' ) ) ) ),
			);
		}
		if ( has_filter( 'wpml_active_languages' ) ) {
			$default = apply_filters( 'wpml_default_language', null );

			return array(
				'plugin'  => 'wpml',
				'default' => is_string( $default ) ? $default : null,
				'list'    => array_map( 'strval', array_keys( (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ) ) ),
			);
		}

		return array(
			'plugin'  => null,
			'default' => null,
			'list'    => array(),
		);
	}

	/**
	 * The active plugins with their names and versions, for Lumos to say what it leaves behind.
	 *
	 * @return list<array{file: string, name: string, version: string}>
	 */
	private static function active_plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$installed = get_plugins();
		$list      = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$file   = (string) $file;
			$list[] = array(
				'file'    => $file,
				'name'    => (string) ( $installed[ $file ]['Name'] ?? $file ),
				'version' => (string) ( $installed[ $file ]['Version'] ?? '' ),
			);
		}

		return $list;
	}

	/**
	 * The classic theme's sidebars and the settings of the widgets in them.
	 *
	 * @return array{sidebars: mixed, settings: array<string, mixed>}
	 */
	private static function widgets(): array {
		$sidebars = get_option( 'sidebars_widgets', array() );
		$settings = array();
		foreach ( is_array( $sidebars ) ? $sidebars : array() as $ids ) {
			foreach ( is_array( $ids ) ? $ids : array() as $id ) {
				$base              = (string) preg_replace( '/-\\d+$/', '', (string) $id );
				$settings[ $base ] = get_option( 'widget_' . $base );
			}
		}

		return array(
			'sidebars' => $sidebars,
			'settings' => $settings,
		);
	}

	/**
	 * A setting without the keys that may hold a credential (SECRET), at any depth.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	private static function redact( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$kept = array();
		foreach ( $value as $key => $item ) {
			if ( is_string( $key ) && 1 === preg_match( self::SECRET, $key ) ) {
				continue;
			}
			$kept[ $key ] = self::redact( $item );
		}

		return $kept;
	}

	/**
	 * The active theme's own settings, by the option it keeps them in, with the theme's defaults for those it left
	 * alone: GeneratePress and Astra store only what was changed. Nothing for a theme that keeps its settings in its
	 * mods, which the manifest sends already.
	 *
	 * @return array<string, array<mixed>>
	 */
	private static function theme_settings(): array {
		$settings = array();
		if ( 'generatepress' === get_template() ) {
			$defaults = array();
			foreach ( array( 'generate_get_defaults', 'generate_get_color_defaults', 'generate_get_default_fonts' ) as $function ) {
				if ( function_exists( $function ) ) {
					$defaults = array_merge( $defaults, (array) call_user_func( $function ) );
				}
			}
			$settings['generate_settings'] = array_merge( $defaults, (array) get_option( 'generate_settings', array() ) );
		}
		if ( 'astra' === get_template() ) {
			$defaults = is_callable( array( 'Astra_Theme_Options', 'defaults' ) )
				? (array) call_user_func( array( 'Astra_Theme_Options', 'defaults' ) ) : array();
			$settings['astra-settings'] = array_merge( $defaults, (array) get_option( 'astra-settings', array() ) );
		}

		return $settings;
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
		foreach ( self::EXTRA_TYPES as $extra ) {
			if ( post_type_exists( $extra ) ) {
				$types[] = $extra;
			}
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
		$meta  = self::unserialized( (array) get_post_meta( $post->ID ) );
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
			'author_id'    => (int) $post->post_author,
			'password'     => $post->post_password,
			'format'       => get_post_format( $post ) ?: null,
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
				// What each shortcode a text is filled with draws here: Lumos cannot run them.
				'shortcodes' => is_array( $elementor ) ? self::shortcodes( $post, $elementor ) : array(),
			),
			'seo'          => $seo,
			'fields'       => $fields,
			// Everything else WordPress and its plugins keep on the entry, as stored, for a later mapping to read.
			'meta'         => array_diff_key( $meta, array_flip( self::HEAVY_META ) ),
		);
	}

	/**
	 * The shortcodes an Elementor layout fills texts with (its Shortcode dynamic tag), each with what it draws on the
	 * entry, as Elementor would draw it there.
	 *
	 * @param array<mixed> $elements
	 * @return array<string, string>
	 */
	private static function shortcodes( \WP_Post $post, array $elements ): array {
		$codes = array();
		$walk  = static function ( $node ) use ( &$walk, &$codes ): void {
			if ( ! is_array( $node ) ) {
				return;
			}
			$tags = isset( $node['settings']['__dynamic__'] ) && is_array( $node['settings']['__dynamic__'] ) ? $node['settings']['__dynamic__'] : array();
			foreach ( $tags as $tag ) {
				if ( is_string( $tag ) && 1 === preg_match( '/name="shortcode" settings="([^"]*)"/', $tag, $found ) ) {
					$options = json_decode( rawurldecode( $found[1] ), true );
					$code    = is_array( $options ) && isset( $options['shortcode'] ) && is_string( $options['shortcode'] ) ? trim( $options['shortcode'] ) : '';
					if ( '' !== $code ) {
						$codes[ $code ] = '';
					}
				}
			}
			foreach ( isset( $node['elements'] ) && is_array( $node['elements'] ) ? $node['elements'] : array() as $child ) {
				$walk( $child );
			}
		};
		foreach ( $elements as $element ) {
			$walk( $element );
		}
		if ( array() === $codes ) {
			return array();
		}
		// The entry the shortcodes draw for, as WordPress sets it while it shows the entry; put back below.
		$GLOBALS['post'] = $post;
		setup_postdata( $post );
		foreach ( array_keys( $codes ) as $code ) {
			$codes[ $code ] = trim( (string) do_shortcode( $code ) );
		}
		wp_reset_postdata();

		return $codes;
	}

	/**
	 * Meta as get_*_meta() gives it, each value unserialized.
	 *
	 * @param array<mixed> $stored
	 * @return array<string, list<mixed>>
	 */
	private static function unserialized( array $stored ): array {
		$meta = array();
		foreach ( $stored as $key => $values ) {
			$meta[ (string) $key ] = array_values(
				array_map(
					static function ( $value ) {
						return is_string( $value ) ? maybe_unserialize( $value ) : $value;
					},
					(array) $values
				)
			);
		}

		return $meta;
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
		$yoast = get_option( 'wpseo_taxonomy_meta' );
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
				'meta'        => self::unserialized( (array) get_term_meta( $term->term_id ) ),
				'seo'         => is_array( $yoast ) && is_array( $yoast[ $taxonomy ][ $term->term_id ] ?? null ) ? $yoast[ $taxonomy ][ $term->term_id ] : array(),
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
				'description' => $post->post_content,
				'parent'  => (int) $post->post_parent,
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
				'user'    => (int) $comment->user_id,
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
	 * Users in id order, with their roles on this site. The password hash comes as WordPress keeps it (phpass, or
	 * bcrypt from WordPress 6.8), for Lumos to check a first sign-in against and replace, and only over HTTPS.
	 * Nothing else of a user's credentials or sessions is sent.
	 *
	 * @return array{items: list<array<string, mixed>>, more: bool}
	 */
	public static function users( int $page, bool $secure ): array {
		$found = get_users(
			array(
				'orderby' => 'ID',
				'order'   => 'ASC',
				'number'  => self::PER_PAGE + 1,
				'offset'  => ( $page - 1 ) * self::PER_PAGE,
			)
		);
		$types = self::types();
		$items = array();
		foreach ( $found as $user ) {
			$meta    = static function ( string $key ) use ( $user ) {
				return get_user_meta( $user->ID, $key, true );
			};
			$local   = $meta( 'simple_local_avatar' );
			$items[] = array(
				'id'          => (int) $user->ID,
				'login'       => $user->user_login,
				'email'       => $user->user_email,
				'name'        => $user->display_name,
				'first_name'  => (string) $meta( 'first_name' ),
				'last_name'   => (string) $meta( 'last_name' ),
				'nickname'    => (string) $meta( 'nickname' ),
				'description' => (string) $meta( 'description' ),
				'locale'      => (string) $meta( 'locale' ),
				'url'         => $user->user_url,
				'registered'  => self::utc( $user->user_registered ),
				'roles'       => array_values( (array) $user->roles ),
				'posts'       => (int) count_user_posts( $user->ID, $types ),
				'avatar'      => is_array( $local ) && isset( $local['media_id'] ) ? (int) $local['media_id'] : (int) $meta( 'wp_user_avatar' ),
				'password'    => $secure ? $user->user_pass : null,
			);
		}

		return self::page( $items );
	}

	/**
	 * Elementor Pro's form submissions, in id order, with their values; never the sender's IP address or browser.
	 *
	 * @return array{items: list<array<string, mixed>>, more: bool}
	 */
	public static function submissions( int $page ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'e_submissions';
		if ( ! self::exists( $table ) || ! self::exists( $table . '_values' ) ) {
			return self::page( array() );
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is the site's own prefix.
				"SELECT id, post_id, element_id, form_name, referer, user_id, status, created_at_gmt FROM {$table} WHERE status <> 'trash' ORDER BY id LIMIT %d OFFSET %d",
				self::PER_PAGE + 1,
				( $page - 1 ) * self::PER_PAGE
			),
			ARRAY_A
		);
		$rows   = is_array( $rows ) ? $rows : array();
		$values = array();
		$ids    = array_map( 'intval', array_column( $rows, 'id' ) );
		if ( array() !== $ids ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is the site's own prefix and the ids are integers.
			$found = $wpdb->get_results( "SELECT submission_id, `key`, value FROM {$table}_values WHERE submission_id IN (" . implode( ',', $ids ) . ') ORDER BY id', ARRAY_A );
			foreach ( is_array( $found ) ? $found : array() as $value ) {
				$values[ (int) $value['submission_id'] ][ (string) $value['key'] ] = (string) $value['value'];
			}
		}
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array(
				'id'      => (int) $row['id'],
				'post'    => (int) $row['post_id'],
				'element' => (string) $row['element_id'],
				'form'    => (string) $row['form_name'],
				'page'    => (string) $row['referer'],
				'user'    => (int) $row['user_id'],
				'status'  => (string) $row['status'],
				'date'    => self::utc( (string) $row['created_at_gmt'] ),
				'values'  => $values[ (int) $row['id'] ] ?? array(),
			);
		}

		return self::page( $items );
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
