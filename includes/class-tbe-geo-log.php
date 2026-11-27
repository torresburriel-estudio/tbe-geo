<?php
/**
 * Counts the visits of AI bots, one row per day, bot, path and format.
 * No IP address or other personal data is stored.
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storage and queries of the visit counts.
 */
class TBE_GEO_Log {

	const DB_VERSION = '1';

	/**
	 * Bot of the current request, detected once.
	 *
	 * @var string
	 */
	private static $bot = '';

	/**
	 * Format served in the current request: html or md.
	 *
	 * @var string
	 */
	private static $kind = 'html';

	/**
	 * Whether the current request has already been counted.
	 *
	 * @var bool
	 */
	private static $done = false;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ) );
		add_action( 'tbe_geo_purge', array( __CLASS__, 'purge' ) );
		add_action( 'shutdown', array( __CLASS__, 'on_shutdown' ) );
		self::$bot = TBE_GEO_Bots::detect();
	}

	/**
	 * Name of the table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tbe_geo_hits';
	}

	/**
	 * Creates or updates the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				day date NOT NULL,
				bot varchar(40) NOT NULL,
				path varchar(191) NOT NULL,
				kind varchar(8) NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 0,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (day,bot,path,kind),
				KEY bot_day (bot,day)
			) {$charset};"
		);
		update_option( 'tbe_geo_db_version', self::DB_VERSION, false );
	}

	/**
	 * Creates the table after an update that needs it.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( 'tbe_geo_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * The bot of the current request.
	 *
	 * @return string
	 */
	public static function current_bot() {
		return self::$bot;
	}

	/**
	 * Marks the format served in the current request.
	 *
	 * @param string $kind html or md.
	 * @return void
	 */
	public static function set_kind( $kind ) {
		self::$kind = $kind;
	}

	/**
	 * Counts a WordPress request made by a bot, once the response is known.
	 *
	 * @return void
	 */
	public static function on_shutdown() {
		if ( '' === self::$bot || self::$done ) {
			return;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$status = (int) http_response_code();
		if ( 200 !== $status && 304 !== $status ) {
			return;
		}
		self::record( self::$bot, self::request_path(), self::$kind );
	}

	/**
	 * Adds one visit.
	 *
	 * @param string $bot  Bot token.
	 * @param string $path Path of the URL, without the query string.
	 * @param string $kind html, md or static.
	 * @return void
	 */
	public static function record( $bot, $path, $kind ) {
		global $wpdb;
		self::$done = true;
		$path       = substr( $path, 0, 191 );
		$now        = current_time( 'mysql' );
		$table      = self::table();
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"INSERT INTO {$table} (day, bot, path, kind, hits, last_seen) VALUES (%s, %s, %s, %s, 1, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				substr( $now, 0, 10 ),
				substr( $bot, 0, 40 ),
				$path,
				$kind,
				$now
			)
		);
	}

	/**
	 * Path of the current request, without the query string.
	 *
	 * @return string
	 */
	public static function request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed and cleaned below.
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path = rawurldecode( $path );
		$path = preg_replace( '/[^\P{C}]/u', '', $path );
		return '' === $path ? '/' : $path;
	}

	/**
	 * Deletes the rows older than the retention period.
	 *
	 * @return void
	 */
	public static function purge() {
		global $wpdb;
		$days  = (int) TBE_GEO_Settings::get()['retention_days'];
		$limit = gmdate( 'Y-m-d', strtotime( '-' . $days . ' days', current_time( 'timestamp' ) ) );
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE day < %s", $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * First day of a period that ends today.
	 *
	 * @param int $days Length of the period.
	 * @return string Y-m-d.
	 */
	public static function since( $days ) {
		return gmdate( 'Y-m-d', strtotime( '-' . ( max( 1, (int) $days ) - 1 ) . ' days', current_time( 'timestamp' ) ) );
	}

	/**
	 * Totals of a period.
	 *
	 * @param int $days Length of the period.
	 * @return array { visits, pages, bots, markdown }
	 */
	public static function totals( $days ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COALESCE(SUM(hits),0) AS visits, COUNT(DISTINCT path) AS pages, COUNT(DISTINCT bot) AS bots, COALESCE(SUM(CASE WHEN kind = 'md' THEN hits ELSE 0 END),0) AS markdown FROM {$table} WHERE day >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::since( $days )
			),
			ARRAY_A
		);
		return array_map( 'intval', (array) $row );
	}

	/**
	 * Visits by bot.
	 *
	 * @param int $days Length of the period.
	 * @return array
	 */
	public static function by_bot( $days ) {
		global $wpdb;
		$table = self::table();
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT bot, SUM(hits) AS visits, COUNT(DISTINCT path) AS pages, MAX(last_seen) AS last_seen FROM {$table} WHERE day >= %s GROUP BY bot ORDER BY visits DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::since( $days )
			),
			ARRAY_A
		);
	}

	/**
	 * Most visited paths.
	 *
	 * @param int $days  Length of the period.
	 * @param int $limit Number of rows.
	 * @return array
	 */
	public static function by_path( $days, $limit = 50 ) {
		global $wpdb;
		$table = self::table();
		$rows  = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT path, bot, kind, SUM(hits) AS visits FROM {$table} WHERE day >= %s GROUP BY path, bot, kind", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::since( $days )
			),
			ARRAY_A
		);
		$paths = array();
		foreach ( $rows as $row ) {
			$p = $row['path'];
			if ( ! isset( $paths[ $p ] ) ) {
				$paths[ $p ] = array(
					'path'     => $p,
					'visits'   => 0,
					'markdown' => 0,
					'bots'     => array(),
				);
			}
			$paths[ $p ]['visits']             += (int) $row['visits'];
			$paths[ $p ]['markdown']           += 'md' === $row['kind'] ? (int) $row['visits'] : 0;
			$paths[ $p ]['bots'][ $row['bot'] ] = true;
		}
		usort(
			$paths,
			static function ( $a, $b ) {
				return $b['visits'] <=> $a['visits'] ?: strcmp( $a['path'], $b['path'] );
			}
		);
		return array_slice( $paths, 0, $limit );
	}

	/**
	 * Visits by day and category.
	 *
	 * @param int $days Length of the period.
	 * @return array day => [category => visits]
	 */
	public static function by_day( $days ) {
		global $wpdb;
		$table = self::table();
		$rows  = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT day, bot, SUM(hits) AS visits FROM {$table} WHERE day >= %s GROUP BY day, bot ORDER BY day DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::since( $days )
			),
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $row ) {
			$category = TBE_GEO_Bots::info( $row['bot'] )[1];
			$day      = $row['day'];
			if ( ! isset( $out[ $day ] ) ) {
				$out[ $day ] = array(
					'training' => 0,
					'search'   => 0,
					'user'     => 0,
					'other'    => 0,
				);
			}
			$out[ $day ][ $category ] = ( isset( $out[ $day ][ $category ] ) ? $out[ $day ][ $category ] : 0 ) + (int) $row['visits'];
		}
		return $out;
	}
}
