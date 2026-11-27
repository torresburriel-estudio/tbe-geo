<?php
/**
 * Counts AI bot visits to static files that WordPress does not serve,
 * such as llms.txt or folders of static HTML pages.
 *
 * The plugin adds a block to the .htaccess file of the site root. Only
 * requests whose user agent is an AI bot, and whose path is in the list,
 * are sent to WordPress; the plugin counts them and serves the same file.
 * People keep getting the files straight from the web server.
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Server rules and serving of static files to bots.
 */
class TBE_GEO_Static {

	const MARKER = 'TBE GEO';

	const TYPES = array(
		'html' => 'text/html; charset=utf-8',
		'htm'  => 'text/html; charset=utf-8',
		'md'   => 'text/markdown; charset=utf-8',
		'txt'  => 'text/plain; charset=utf-8',
		'xml'  => 'application/xml; charset=utf-8',
		'json' => 'application/json; charset=utf-8',
	);

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_serve' ), -100 );
	}

	/**
	 * Serves a static file to a bot when the server rules send it here.
	 *
	 * @return void
	 */
	public static function maybe_serve() {
		if ( ! isset( $_GET['tbe_geo_static'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- set by the server rules.
			return;
		}
		$settings = TBE_GEO_Settings::get();
		$path     = TBE_GEO_Log::request_path();
		$file     = $settings['static'] ? self::resolve( $path, $settings['static_paths'] ) : '';
		if ( '' === $file ) {
			return; // WordPress goes on and answers as usual, normally with a 404.
		}

		$bot = TBE_GEO_Log::current_bot();
		if ( '' !== $bot ) {
			TBE_GEO_Log::record( $bot, $path, 'static' );
		}

		$ext   = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
		$mtime = (int) filemtime( $file );
		status_header( 200 );
		header( 'Content-Type: ' . self::TYPES[ $ext ] );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT' );
		header( 'Cache-Control: public, max-age=600' );
		header( 'Vary: User-Agent' );
		if ( 'md' === $ext ) {
			header( 'X-Robots-Tag: noindex, follow' );
		}
		if ( 'HEAD' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		}
		exit;
	}

	/**
	 * Maps a request path to a file inside the site, if it is in the list.
	 *
	 * @param string $path  Request path.
	 * @param array  $paths Allowed paths: files, or folders ending in a slash.
	 * @return string Absolute file path, or an empty string.
	 */
	public static function resolve( $path, array $paths ) {
		$home_path = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path && 0 === strpos( $path, $home_path . '/' ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}
		$relative = ltrim( $path, '/' );
		if ( '' === $relative || false !== strpos( $relative, '..' ) || false !== strpos( $relative, "\0" ) ) {
			return '';
		}
		$match = false;
		foreach ( $paths as $allowed ) {
			if ( '/' === substr( $allowed, -1 ) ? 0 === strpos( $relative, $allowed ) || $relative . '/' === $allowed : $relative === $allowed ) {
				$match = true;
				break;
			}
		}
		if ( ! $match ) {
			return '';
		}
		$root = realpath( ABSPATH );
		$file = ABSPATH . $relative;
		if ( '/' === substr( $relative, -1 ) || is_dir( $file ) ) {
			$file = rtrim( $file, '/' ) . '/index.html';
		}
		$real = realpath( $file );
		if ( ! $real || ! $root || 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) || ! is_file( $real ) || ! is_readable( $real ) ) {
			return '';
		}
		$ext = strtolower( pathinfo( $real, PATHINFO_EXTENSION ) );
		return isset( self::TYPES[ $ext ] ) ? $real : '';
	}

	/**
	 * The lines of the server rules for the current settings.
	 *
	 * @return string[]
	 */
	public static function rules() {
		$settings = TBE_GEO_Settings::get();
		if ( ! $settings['static'] || empty( $settings['static_paths'] ) ) {
			return array();
		}
		$home_path = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$patterns  = array();
		foreach ( $settings['static_paths'] as $path ) {
			$quoted     = preg_quote( $path, '#' );
			$patterns[] = '/' === substr( $path, -1 ) ? $quoted . '.*' : $quoted;
		}
		return array(
			'# Sends requests from AI bots for these static files to WordPress, so',
			'# TBE GEO can count them. Everyone else gets the files from the server.',
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteCond %{HTTP_USER_AGENT} ' . TBE_GEO_Bots::regex() . ' [NC]',
			'RewriteCond %{REQUEST_URI} ^' . $home_path . '/(' . implode( '|', $patterns ) . ')$',
			'RewriteCond %{REQUEST_URI} (/|\\.(' . implode( '|', array_keys( self::TYPES ) ) . '))$ [NC]',
			'RewriteCond %{REQUEST_FILENAME} -f [OR]',
			'RewriteCond %{REQUEST_FILENAME}/index.html -f',
			'RewriteRule ^ ' . $home_path . '/index.php?tbe_geo_static=1 [L,QSA]',
			'</IfModule>',
		);
	}

	/**
	 * Path of the .htaccess file of the site root.
	 *
	 * @return string
	 */
	public static function htaccess() {
		return ABSPATH . '.htaccess';
	}

	/**
	 * Writes the rules before the WordPress block of the .htaccess file.
	 *
	 * @return bool Whether the file is up to date.
	 */
	public static function write_rules() {
		$file  = self::htaccess();
		$rules = self::rules();
		if ( ! file_exists( $file ) && ! $rules ) {
			return true;
		}
		if ( ( file_exists( $file ) && ! is_writable( $file ) ) || ( ! file_exists( $file ) && ! is_writable( ABSPATH ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
			return false;
		}
		$current = file_exists( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$block   = '';
		if ( $rules ) {
			$block = '# BEGIN ' . self::MARKER . "\n" . implode( "\n", $rules ) . "\n# END " . self::MARKER . "\n\n";
		}
		// Takes out any previous block, then puts the new one at the top, so
		// it runs before the rules of WordPress and of page caches.
		$pattern = '/# BEGIN ' . preg_quote( self::MARKER, '/' ) . '\n.*?# END ' . preg_quote( self::MARKER, '/' ) . "\n*/s";
		$clean   = preg_replace( $pattern, '', $current );
		$new     = $block . ltrim( $clean, "\n" );
		if ( $new === $current ) {
			return true;
		}
		$tmp = $file . '.tbe-geo-' . wp_generate_password( 8, false );
		if ( false === file_put_contents( $tmp, $new ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}
		if ( file_exists( $file ) ) {
			@chmod( $tmp, fileperms( $file ) & 0777 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}
		if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.rename_rename
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.unlink_unlink
			return false;
		}
		return true;
	}

	/**
	 * Takes the rules out of the .htaccess file.
	 *
	 * @return bool
	 */
	public static function remove_rules() {
		$settings = get_option( TBE_GEO_Settings::OPTION, array() );
		update_option( TBE_GEO_Settings::OPTION, array_merge( (array) $settings, array( 'static' => false ) ), false );
		$ok = self::write_rules();
		update_option( TBE_GEO_Settings::OPTION, $settings, false );
		return $ok;
	}

	/**
	 * Whether the .htaccess file has the current rules.
	 *
	 * @return bool
	 */
	public static function rules_in_place() {
		$file  = self::htaccess();
		$rules = self::rules();
		$text  = file_exists( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! $rules ) {
			return false === strpos( $text, '# BEGIN ' . self::MARKER );
		}
		return false !== strpos( $text, implode( "\n", $rules ) );
	}
}
