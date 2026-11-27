<?php
/**
 * Known AI crawlers and assistants.
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Recognises AI bots by their user agent.
 */
class TBE_GEO_Bots {

	/**
	 * Known bots: user agent token => [company, category].
	 * Categories: training (collects content to train models), search
	 * (indexes content for AI search) and user (fetches a page because a
	 * person asked an assistant to).
	 *
	 * @return array
	 */
	public static function all() {
		$bots = array(
			'GPTBot'                        => array( 'OpenAI', 'training' ),
			'OAI-SearchBot'                 => array( 'OpenAI', 'search' ),
			'ChatGPT-User'                  => array( 'OpenAI', 'user' ),
			'ClaudeBot'                     => array( 'Anthropic', 'training' ),
			'Claude-SearchBot'              => array( 'Anthropic', 'search' ),
			'Claude-User'                   => array( 'Anthropic', 'user' ),
			'PerplexityBot'                 => array( 'Perplexity', 'search' ),
			'Perplexity-User'               => array( 'Perplexity', 'user' ),
			'Google-NotebookLM'             => array( 'Google', 'user' ),
			'Google-CloudVertexBot'         => array( 'Google', 'user' ),
			'meta-externalagent'            => array( 'Meta', 'training' ),
			'meta-externalfetcher'          => array( 'Meta', 'user' ),
			'Applebot'                      => array( 'Apple', 'search' ),
			'Amazonbot'                     => array( 'Amazon', 'training' ),
			'MistralAI-User'                => array( 'Mistral AI', 'user' ),
			'DuckAssistBot'                 => array( 'DuckDuckGo', 'search' ),
			'YouBot'                        => array( 'You.com', 'search' ),
			'cohere-training-data-crawler'  => array( 'Cohere', 'training' ),
			'cohere-ai'                     => array( 'Cohere', 'user' ),
			'CCBot'                         => array( 'Common Crawl', 'training' ),
			'Bytespider'                    => array( 'ByteDance', 'training' ),
			'Diffbot'                       => array( 'Diffbot', 'training' ),
			'AI2Bot'                        => array( 'Allen Institute for AI', 'training' ),
		);

		/**
		 * Filters the list of AI bots. Keys are user agent tokens, matched
		 * without regard to case; values are [company, category].
		 *
		 * @param array $bots Bots.
		 */
		return (array) apply_filters( 'tbe_geo_bots', $bots );
	}

	/**
	 * The bot that sent the current request, or an empty string.
	 *
	 * @param string|null $user_agent User agent, or null for the current request.
	 * @return string The bot token.
	 */
	public static function detect( $user_agent = null ) {
		if ( null === $user_agent ) {
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		}
		if ( '' === $user_agent ) {
			return '';
		}
		foreach ( array_keys( self::all() ) as $token ) {
			if ( false !== stripos( $user_agent, $token ) ) {
				return $token;
			}
		}
		return '';
	}

	/**
	 * Company and category of a bot.
	 *
	 * @param string $token Bot token.
	 * @return array [company, category]
	 */
	public static function info( $token ) {
		$all = self::all();
		return isset( $all[ $token ] ) ? $all[ $token ] : array( '', 'other' );
	}

	/**
	 * Readable name of a category.
	 *
	 * @param string $category Category.
	 * @return string
	 */
	public static function category_label( $category ) {
		switch ( $category ) {
			case 'training':
				return __( 'Model training', 'tbe-geo' );
			case 'search':
				return __( 'AI search', 'tbe-geo' );
			case 'user':
				return __( 'Asked by a person', 'tbe-geo' );
			default:
				return __( 'Other', 'tbe-geo' );
		}
	}

	/**
	 * Regular expression for the server rules, with every token escaped.
	 *
	 * @return string
	 */
	public static function regex() {
		$tokens = array_map(
			static function ( $token ) {
				return preg_replace( '/[^A-Za-z0-9.-]/', '', $token );
			},
			array_keys( self::all() )
		);
		$tokens = array_filter( $tokens );
		return '(' . implode( '|', array_map( 'preg_quote', $tokens ) ) . ')';
	}
}
