<?php
/**
 * Markdown version of posts and pages, at the same address ending in .md.
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves and announces the Markdown version of the content.
 */
class TBE_GEO_Markdown {

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'maybe_serve_md_path' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_query' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'alternate_link' ), 5 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'keep_md_urls' ), 10, 2 );
	}

	/**
	 * Address of the Markdown version of a post.
	 *
	 * @param int|WP_Post $post Post.
	 * @return string
	 */
	public static function url( $post ) {
		$link = get_permalink( $post );
		if ( ! $link ) {
			return '';
		}
		$parts = wp_parse_url( $link );
		if ( ! empty( $parts['query'] ) ) {
			return add_query_arg( 'format', 'md', $link );
		}
		return untrailingslashit( $link ) . '.md';
	}

	/**
	 * Whether a post can be served as Markdown.
	 *
	 * @param WP_Post|null $post Post.
	 * @return bool
	 */
	public static function allowed( $post ) {
		$settings = TBE_GEO_Settings::get();
		if ( ! $settings['markdown'] || ! $post instanceof WP_Post ) {
			return false;
		}
		if ( 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, $settings['post_types'], true ) ) {
			return false;
		}
		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID && 'page' === get_option( 'show_on_front' ) && '' === trim( $post->post_content ) ) {
			return false;
		}
		$robots = get_post_meta( $post->ID, 'rank_math_robots', true );
		if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
			return false;
		}
		$allowed = '' !== trim( $post->post_content );

		/**
		 * Filters whether a post has a Markdown version.
		 *
		 * @param bool    $allowed Whether it has one.
		 * @param WP_Post $post    Post.
		 */
		return (bool) apply_filters( 'tbe_geo_markdown_allowed', $allowed, $post );
	}

	/**
	 * Serves addresses that end in .md.
	 *
	 * @param WP $wp Current request.
	 * @return void
	 */
	public static function maybe_serve_md_path( $wp ) {
		$path = TBE_GEO_Log::request_path();
		if ( '.md' !== strtolower( substr( $path, -3 ) ) ) {
			return;
		}
		$post = self::find_post( substr( $path, 0, -3 ) );
		if ( $post && self::allowed( $post ) ) {
			self::serve( $post );
		}
	}

	/**
	 * Serves ?format=md on any post or page.
	 *
	 * @return void
	 */
	public static function maybe_serve_query() {
		if ( ! isset( $_GET['format'] ) || ! in_array( $_GET['format'], array( 'md', 'markdown' ), true ) || ! is_singular() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput -- read-only, compared with fixed values.
			return;
		}
		$post = get_queried_object();
		if ( self::allowed( $post ) ) {
			self::serve( $post );
		}
	}

	/**
	 * Keeps WordPress from redirecting .md addresses to the HTML page.
	 *
	 * @param string $redirect New address.
	 * @param string $requested Requested address.
	 * @return string|false
	 */
	public static function keep_md_urls( $redirect, $requested ) {
		$path = (string) wp_parse_url( $requested, PHP_URL_PATH );
		return '.md' === strtolower( substr( $path, -3 ) ) ? false : $redirect;
	}

	/**
	 * Finds the post behind a path, with or without the language prefix
	 * of Polylang.
	 *
	 * @param string $path Path without .md.
	 * @return WP_Post|null
	 */
	private static function find_post( $path ) {
		$path = preg_replace( '#/index$#', '', $path );
		$path = '/' . trim( $path, '/' );
		if ( '/' === $path ) {
			return null;
		}
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$relative  = '/' . ltrim( substr( $path, strlen( rtrim( $home_path, '/' ) ) ), '/' );
		$candidates = array( $relative );
		if ( function_exists( 'pll_languages_list' ) ) {
			foreach ( (array) pll_languages_list( array( 'fields' => 'slug' ) ) as $slug ) {
				if ( 0 === strpos( $relative, '/' . $slug . '/' ) ) {
					$candidates[] = substr( $relative, strlen( $slug ) + 1 );
				}
			}
		}
		foreach ( $candidates as $candidate ) {
			$id = url_to_postid( home_url( user_trailingslashit( $candidate ) ) );
			if ( $id ) {
				return get_post( $id );
			}
		}
		foreach ( $candidates as $candidate ) {
			$page = get_page_by_path( trim( $candidate, '/' ), OBJECT, TBE_GEO_Settings::get()['post_types'] );
			if ( $page ) {
				return $page;
			}
		}
		return null;
	}

	/**
	 * Builds the Markdown document of a post.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function document( WP_Post $post ) {
		$previous_post   = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restored below.
		setup_postdata( $post );

		$html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$link = get_permalink( $post );
		$body = ( new TBE_GEO_HTML_To_Markdown( $link ) )->convert( $html );

		$description = (string) get_post_meta( $post->ID, 'rank_math_description', true );
		if ( '' === $description || false !== strpos( $description, '%' ) ) {
			$description = has_excerpt( $post ) ? get_the_excerpt( $post ) : '';
		}
		$language = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $post->ID, 'locale' ) : get_locale();

		$meta = array(
			'title'     => wp_strip_all_tags( get_the_title( $post ) ),
			'url'       => $link,
			'site'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'author'    => 'post' === $post->post_type ? get_the_author_meta( 'display_name', $post->post_author ) : '',
			'published' => get_post_time( 'Y-m-d', false, $post ),
			'modified'  => get_post_modified_time( 'Y-m-d', false, $post ),
			'language'  => str_replace( '_', '-', $language ),
		);
		if ( 'post' === $post->post_type ) {
			$terms = get_the_category( $post->ID );
			if ( $terms ) {
				$meta['categories'] = implode( ', ', wp_list_pluck( $terms, 'name' ) );
			}
		}
		$meta['description'] = wp_strip_all_tags( html_entity_decode( $description, ENT_QUOTES, 'UTF-8' ) );

		$front = "---\n";
		foreach ( $meta as $key => $value ) {
			$value = trim( preg_replace( '/\s+/', ' ', (string) $value ) );
			if ( '' !== $value ) {
				$front .= $key . ': "' . str_replace( array( '\\', '"' ), array( '\\\\', '\"' ), $value ) . "\"\n";
			}
		}
		$front .= "---\n\n";

		$document = $front . '# ' . $meta['title'] . "\n\n" . $body;

		if ( $previous_post ) {
			$GLOBALS['post'] = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $previous_post );
		} else {
			wp_reset_postdata();
		}

		/**
		 * Filters the Markdown document of a post.
		 *
		 * @param string  $document Markdown.
		 * @param WP_Post $post     Post.
		 */
		return (string) apply_filters( 'tbe_geo_markdown', $document, $post );
	}

	/**
	 * Sends the Markdown document and stops.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	private static function serve( WP_Post $post ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // Page caches must not store it as the HTML page.
		}
		$document = self::document( $post );
		TBE_GEO_Log::set_kind( 'md' );
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		header( 'Link: <' . esc_url_raw( get_permalink( $post ) ) . '>; rel="canonical"' );
		header( 'Last-Modified: ' . get_post_modified_time( 'D, d M Y H:i:s', true, $post ) . ' GMT' );
		header( 'Content-Length: ' . strlen( $document ) );
		if ( 'HEAD' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			echo $document; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text document.
		}
		exit;
	}

	/**
	 * Announces the Markdown version in the head of the HTML page.
	 *
	 * @return void
	 */
	public static function alternate_link() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! self::allowed( $post ) ) {
			return;
		}
		printf( '<link rel="alternate" type="text/markdown" title="%s" href="%s">' . "\n", esc_attr__( 'Markdown version', 'tbe-geo' ), esc_url( self::url( $post ) ) );
	}
}
