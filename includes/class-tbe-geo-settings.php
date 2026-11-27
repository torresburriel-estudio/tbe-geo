<?php
/**
 * Settings of the plugin.
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and saves the settings.
 */
class TBE_GEO_Settings {

	const OPTION = 'tbe_geo_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'markdown'       => true,
			'post_types'     => array( 'post', 'page' ),
			'static'         => true,
			'static_paths'   => array( 'llms.txt', 'llms-full.txt' ),
			'retention_days' => 400,
		);
	}

	/**
	 * Current settings over the defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Validates the settings form.
	 *
	 * @param array $input Raw input, unslashed.
	 * @return array { data: array, errors: array }
	 */
	public static function validate( array $input ) {
		$errors = array();
		$data   = self::defaults();

		$data['markdown'] = ! empty( $input['markdown'] );
		$public           = get_post_types( array( 'public' => true ) );
		$types            = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$data['post_types'] = array_values( array_intersect( $types, $public ) );

		$data['static'] = ! empty( $input['static'] );
		$paths          = array();
		$raw            = isset( $input['static_paths'] ) ? (string) $input['static_paths'] : '';
		foreach ( preg_split( '/[\r\n]+/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$clean = self::clean_path( $line );
			if ( '' === $clean ) {
				$errors[] = array(
					'tbe-geo-static_paths',
					/* translators: %s: what the person typed. */
					sprintf( __( '“%s” is not a valid path. Use paths inside your site, such as llms.txt or promo/.', 'tbe-geo' ), $line ),
				);
				continue;
			}
			$paths[] = $clean;
		}
		$data['static_paths'] = array_values( array_unique( $paths ) );

		$days = isset( $input['retention_days'] ) ? (int) $input['retention_days'] : 400;
		if ( $days < 30 || $days > 3650 ) {
			$errors[] = array( 'tbe-geo-retention_days', __( 'Keep the data between 30 and 3,650 days.', 'tbe-geo' ) );
			$days     = min( 3650, max( 30, $days ) );
		}
		$data['retention_days'] = $days;

		return array(
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/**
	 * Cleans a path relative to the site root. Folders end with a slash.
	 * Returns an empty string when the path is not allowed.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	public static function clean_path( $path ) {
		$path = ltrim( str_replace( '\\', '/', trim( $path ) ), '/' );
		if ( '' === $path || false !== strpos( $path, '..' ) || ! preg_match( '#^[A-Za-z0-9._/-]+$#', $path ) ) {
			return '';
		}
		$first = strtok( $path, '/' );
		if ( in_array( $first, array( 'wp-admin', 'wp-includes', 'wp-content' ), true ) || preg_match( '/\.php$/i', $path ) ) {
			return '';
		}
		return $path;
	}
}
