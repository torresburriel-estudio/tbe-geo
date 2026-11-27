<?php
/**
 * Dashboard screen: report of AI visits and settings.
 *
 * @package TBE_GEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything that happens in the dashboard.
 */
class TBE_GEO_Admin {

	const SLUG = 'tbe-geo';

	const PERIODS = array( 7, 30, 90, 365 );

	/**
	 * Hook suffix of the screen.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_tbe_geo_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TBE_GEO_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability needed to see the report and change the settings.
	 *
	 * @return string
	 */
	public static function capability() {
		return (string) apply_filters( 'tbe_geo_capability', 'manage_options' );
	}

	/**
	 * Adds the screen under Tools.
	 *
	 * @return void
	 */
	public static function menu() {
		self::$hook = (string) add_management_page(
			__( 'AI visits', 'tbe-geo' ),
			__( 'AI visits', 'tbe-geo' ),
			self::capability(),
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Styles of the screen.
	 *
	 * @param string $hook Current screen.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( $hook === self::$hook ) {
			wp_enqueue_style( 'tbe-geo-admin', TBE_GEO_URL . 'admin/admin.css', array(), TBE_GEO_VERSION );
		}
	}

	/**
	 * Link from the list of plugins.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( current_user_can( self::capability() ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'See the AI visits', 'tbe-geo' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * URL of the screen.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra arguments.
	 * @return string
	 */
	public static function url( $tab = 'report', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Saves the settings.
	 *
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'tbe-geo' ), 403 );
		}
		check_admin_referer( 'tbe_geo_save' );
		$input  = isset( $_POST['tbe_geo'] ) && is_array( $_POST['tbe_geo'] ) ? wp_unslash( $_POST['tbe_geo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in TBE_GEO_Settings::validate().
		$result = TBE_GEO_Settings::validate( $input );
		if ( $result['errors'] ) {
			set_transient( 'tbe_geo_draft_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::url( 'settings', array( 'tbe-geo' => 'errors' ) ) );
			exit;
		}
		update_option( TBE_GEO_Settings::OPTION, $result['data'], false );
		delete_transient( 'tbe_geo_draft_' . get_current_user_id() );
		$written = TBE_GEO_Static::write_rules();
		wp_safe_redirect( self::url( 'settings', array( 'tbe-geo' => $written ? 'saved' : 'saved-no-htaccess' ) ) );
		exit;
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		$tab  = isset( $_GET['tab'] ) && 'settings' === $_GET['tab'] ? 'settings' : 'report'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tabs = array(
			'report'   => __( 'Visits', 'tbe-geo' ),
			'settings' => __( 'Settings', 'tbe-geo' ),
		);
		echo '<div class="wrap tbe-geo">';
		echo '<h1>' . esc_html__( 'AI visits', 'tbe-geo' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Sections of AI visits', 'tbe-geo' ) . '">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s"%s>%s</a>',
				esc_url( self::url( $key ) ),
				$key === $tab ? ' nav-tab-active' : '',
				$key === $tab ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		self::health_notices();
		if ( 'settings' === $tab ) {
			self::tab_settings();
		} else {
			self::tab_report();
		}
		echo '</div>';
	}

	/**
	 * Warnings about things that stop the counting from working.
	 *
	 * @return void
	 */
	private static function health_notices() {
		$settings = TBE_GEO_Settings::get();
		if ( $settings['static'] && $settings['static_paths'] && ! TBE_GEO_Static::rules_in_place() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The rules to count visits to static files are not in the .htaccess file of the site root, maybe because WordPress cannot write in it. Save the settings again, or add the rules by hand:', 'tbe-geo' ) . '</p>';
			echo '<pre class="tbe-geo-code">' . esc_html( "# BEGIN TBE GEO\n" . implode( "\n", TBE_GEO_Static::rules() ) . "\n# END TBE GEO" ) . '</pre></div>';
		}
		$missing = self::missing_in_page_cache();
		if ( $missing ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'WP Super Cache serves its cached pages before plugins load, so visits from these bots to cached pages are not counted. In Settings, WP Super Cache, Advanced, add these lines to “Rejected User Agents”:', 'tbe-geo' ) . '</p>';
			echo '<pre class="tbe-geo-code">' . esc_html( implode( "\n", $missing ) ) . '</pre></div>';
		}
	}

	/**
	 * Bots that WP Super Cache would still serve from its cache.
	 *
	 * @return string[]
	 */
	public static function missing_in_page_cache() {
		global $cache_rejected_user_agent, $cache_enabled;
		if ( ! function_exists( 'wp_cache_is_enabled' ) && empty( $cache_enabled ) ) {
			return array();
		}
		$rejected = array_map( 'strtolower', array_filter( (array) $cache_rejected_user_agent ) );
		$missing  = array();
		foreach ( array_keys( TBE_GEO_Bots::all() ) as $token ) {
			$covered = false;
			foreach ( $rejected as $entry ) {
				if ( '' !== $entry && false !== strpos( strtolower( $token ), $entry ) ) {
					$covered = true;
					break;
				}
			}
			if ( ! $covered ) {
				$missing[] = $token;
			}
		}
		return $missing;
	}

	/**
	 * Report tab.
	 *
	 * @return void
	 */
	private static function tab_report() {
		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days = in_array( $days, self::PERIODS, true ) ? $days : 30;

		echo '<form method="get" class="tbe-geo-period">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="report">';
		echo '<label for="tbe-geo-days">' . esc_html__( 'Period', 'tbe-geo' ) . '</label> <select id="tbe-geo-days" name="days">';
		foreach ( self::PERIODS as $period ) {
			/* translators: %d: number of days. */
			printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $period, selected( $days, $period, false ), esc_html( sprintf( _n( 'Last %d day', 'Last %d days', $period, 'tbe-geo' ), $period ) ) );
		}
		echo '</select> ';
		submit_button( __( 'Show', 'tbe-geo' ), 'secondary', '', false );
		echo '</form>';

		$totals = TBE_GEO_Log::totals( $days );
		echo '<ul class="tbe-geo-totals">';
		self::total( __( 'Visits from AI bots', 'tbe-geo' ), $totals['visits'] );
		self::total( __( 'Pages visited', 'tbe-geo' ), $totals['pages'] );
		self::total( __( 'Different bots', 'tbe-geo' ), $totals['bots'] );
		self::total( __( 'Visits to the Markdown version', 'tbe-geo' ), $totals['markdown'] );
		echo '</ul>';

		if ( 0 === $totals['visits'] ) {
			echo '<p>' . esc_html__( 'No AI bot has visited the website in this period yet. Visits are counted from the moment the plugin is active.', 'tbe-geo' ) . '</p>';
			self::explain();
			return;
		}

		// By bot.
		echo '<h2 id="tbe-geo-bots">' . esc_html__( 'Bots', 'tbe-geo' ) . '</h2>';
		echo '<table class="widefat striped tbe-geo-table" aria-labelledby="tbe-geo-bots"><thead><tr>';
		foreach ( array( __( 'Bot', 'tbe-geo' ), __( 'Company', 'tbe-geo' ), __( 'Purpose', 'tbe-geo' ), __( 'Visits', 'tbe-geo' ), __( 'Pages', 'tbe-geo' ), __( 'Last visit', 'tbe-geo' ) ) as $i => $head ) {
			echo '<th scope="col"' . ( $i >= 3 && $i <= 4 ? ' class="num"' : '' ) . '>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( TBE_GEO_Log::by_bot( $days ) as $row ) {
			list( $company, $category ) = TBE_GEO_Bots::info( $row['bot'] );
			printf(
				'<tr><th scope="row">%s</th><td>%s</td><td>%s</td><td class="num">%s</td><td class="num">%s</td><td>%s</td></tr>',
				esc_html( $row['bot'] ),
				esc_html( $company ),
				esc_html( TBE_GEO_Bots::category_label( $category ) ),
				esc_html( number_format_i18n( (int) $row['visits'] ) ),
				esc_html( number_format_i18n( (int) $row['pages'] ) ),
				esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $row['last_seen'] ) )
			);
		}
		echo '</tbody></table>';

		// By page.
		echo '<h2 id="tbe-geo-pages">' . esc_html__( 'Most visited pages', 'tbe-geo' ) . '</h2>';
		echo '<table class="widefat striped tbe-geo-table" aria-labelledby="tbe-geo-pages"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Page', 'tbe-geo' ) . '</th><th scope="col" class="num">' . esc_html__( 'Visits', 'tbe-geo' ) . '</th><th scope="col" class="num">' . esc_html__( 'In Markdown', 'tbe-geo' ) . '</th><th scope="col">' . esc_html__( 'Bots', 'tbe-geo' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( TBE_GEO_Log::by_path( $days ) as $row ) {
			$url = home_url( $row['path'] );
			printf(
				'<tr><th scope="row"><a href="%s">%s</a></th><td class="num">%s</td><td class="num">%s</td><td>%s</td></tr>',
				esc_url( $url ),
				esc_html( $row['path'] ),
				esc_html( number_format_i18n( $row['visits'] ) ),
				esc_html( number_format_i18n( $row['markdown'] ) ),
				esc_html( implode( ', ', array_keys( $row['bots'] ) ) )
			);
		}
		echo '</tbody></table>';

		// By day.
		echo '<h2 id="tbe-geo-days-title">' . esc_html__( 'Visits by day', 'tbe-geo' ) . '</h2>';
		echo '<table class="widefat striped tbe-geo-table" aria-labelledby="tbe-geo-days-title"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Day', 'tbe-geo' ) . '</th>';
		foreach ( array( 'training', 'search', 'user', 'other' ) as $category ) {
			echo '<th scope="col" class="num">' . esc_html( TBE_GEO_Bots::category_label( $category ) ) . '</th>';
		}
		echo '<th scope="col" class="num">' . esc_html__( 'Total', 'tbe-geo' ) . '</th></tr></thead><tbody>';
		foreach ( TBE_GEO_Log::by_day( $days ) as $day => $counts ) {
			echo '<tr><th scope="row">' . esc_html( mysql2date( get_option( 'date_format' ), $day ) ) . '</th>';
			foreach ( array( 'training', 'search', 'user', 'other' ) as $category ) {
				echo '<td class="num">' . esc_html( number_format_i18n( $counts[ $category ] ) ) . '</td>';
			}
			echo '<td class="num">' . esc_html( number_format_i18n( array_sum( $counts ) ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		self::explain();
	}

	/**
	 * One figure of the summary.
	 *
	 * @param string $label Label.
	 * @param int    $value Value.
	 * @return void
	 */
	private static function total( $label, $value ) {
		echo '<li><span class="tbe-geo-total-value">' . esc_html( number_format_i18n( $value ) ) . '</span> <span class="tbe-geo-total-label">' . esc_html( $label ) . '</span></li>';
	}

	/**
	 * How to read the report.
	 *
	 * @return void
	 */
	private static function explain() {
		echo '<h2>' . esc_html__( 'How to read it', 'tbe-geo' ) . '</h2><ul class="tbe-geo-explain">';
		echo '<li><strong>' . esc_html( TBE_GEO_Bots::category_label( 'training' ) ) . ':</strong> ' . esc_html__( 'crawlers that collect content to train language models.', 'tbe-geo' ) . '</li>';
		echo '<li><strong>' . esc_html( TBE_GEO_Bots::category_label( 'search' ) ) . ':</strong> ' . esc_html__( 'crawlers that index content so an AI search engine can cite it.', 'tbe-geo' ) . '</li>';
		echo '<li><strong>' . esc_html( TBE_GEO_Bots::category_label( 'user' ) ) . ':</strong> ' . esc_html__( 'an assistant fetched the page because a person asked it something. It is the closest thing to a real reader.', 'tbe-geo' ) . '</li>';
		echo '</ul><p>' . esc_html__( 'Bots are recognised by their user agent, which anyone can imitate, so take the figures as an indication. No IP address or personal data is stored.', 'tbe-geo' ) . '</p>';
	}

	/**
	 * Settings tab.
	 *
	 * @return void
	 */
	private static function tab_settings() {
		$data   = TBE_GEO_Settings::get();
		$errors = array();
		$flag   = isset( $_GET['tbe-geo'] ) ? sanitize_key( wp_unslash( $_GET['tbe-geo'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'errors' === $flag ) {
			$draft = get_transient( 'tbe_geo_draft_' . get_current_user_id() );
			if ( is_array( $draft ) ) {
				$data   = array_merge( $data, $draft['data'] );
				$errors = $draft['errors'];
			}
		}
		$by_field = array();
		foreach ( $errors as $error ) {
			$by_field[ $error[0] ][] = $error[1];
		}
		if ( $errors ) {
			echo '<div class="notice notice-error inline" id="tbe-geo-error-summary" tabindex="-1" role="alert"><p>' . esc_html__( 'The settings have not been saved:', 'tbe-geo' ) . '</p><ul>';
			foreach ( $errors as $error ) {
				printf( '<li><a href="#%s">%s</a></li>', esc_attr( $error[0] ), esc_html( $error[1] ) );
			}
			echo '</ul></div>';
		} elseif ( 'saved' === $flag ) {
			echo '<div class="notice notice-success inline" role="status"><p>' . esc_html__( 'The settings have been saved.', 'tbe-geo' ) . '</p></div>';
		} elseif ( 'saved-no-htaccess' === $flag ) {
			echo '<div class="notice notice-warning inline" role="status"><p>' . esc_html__( 'The settings have been saved, but WordPress cannot write in the .htaccess file. Add the rules shown above by hand.', 'tbe-geo' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" novalidate>';
		echo '<input type="hidden" name="action" value="tbe_geo_save">';
		wp_nonce_field( 'tbe_geo_save' );

		echo '<section class="tbe-geo-section"><h2>' . esc_html__( 'Markdown version', 'tbe-geo' ) . '</h2>';
		echo '<p class="description" id="tbe-geo-markdown-help">' . esc_html__( 'Each post and page also answers at its address ending in .md, with a clean text version that assistants and agents read better than HTML. The HTML page announces it with a link in its head.', 'tbe-geo' ) . '</p>';
		printf( '<p><input type="checkbox" id="tbe-geo-markdown" name="tbe_geo[markdown]" value="1"%s aria-describedby="tbe-geo-markdown-help"> <label for="tbe-geo-markdown">%s</label></p>', checked( $data['markdown'], true, false ), esc_html__( 'Offer the Markdown version', 'tbe-geo' ) );
		echo '<fieldset><legend>' . esc_html__( 'Content types', 'tbe-geo' ) . '</legend>';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			$id = 'tbe-geo-type-' . $type->name;
			printf( '<p><input type="checkbox" id="%1$s" name="tbe_geo[post_types][]" value="%2$s"%3$s> <label for="%1$s">%4$s</label></p>', esc_attr( $id ), esc_attr( $type->name ), checked( in_array( $type->name, $data['post_types'], true ), true, false ), esc_html( $type->labels->name ) );
		}
		echo '</fieldset></section>';

		echo '<section class="tbe-geo-section"><h2>' . esc_html__( 'Static files', 'tbe-geo' ) . '</h2>';
		echo '<p class="description" id="tbe-geo-static-help">' . esc_html__( 'The web server serves some files without WordPress, such as llms.txt or folders of static pages. To count AI visits to them, the plugin adds a few rules to the .htaccess file of the site root that send only AI bots through WordPress. Everyone else keeps getting the files straight from the server.', 'tbe-geo' ) . '</p>';
		printf( '<p><input type="checkbox" id="tbe-geo-static" name="tbe_geo[static]" value="1"%s aria-describedby="tbe-geo-static-help"> <label for="tbe-geo-static">%s</label></p>', checked( $data['static'], true, false ), esc_html__( 'Count visits to static files', 'tbe-geo' ) );
		self::textarea( 'static_paths', __( 'Files and folders', 'tbe-geo' ), implode( "\n", $data['static_paths'] ), __( 'One per line, relative to the site root. End folders with a slash, for example promo/.', 'tbe-geo' ), $by_field );
		echo '</section>';

		echo '<section class="tbe-geo-section"><h2>' . esc_html__( 'Data', 'tbe-geo' ) . '</h2>';
		$id   = 'tbe-geo-retention_days';
		$errs = isset( $by_field[ $id ] ) ? $by_field[ $id ] : array();
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html__( 'Keep the visits for this many days', 'tbe-geo' ) . '</label><br>';
		foreach ( $errs as $i => $message ) {
			echo '<span class="tbe-geo-error" id="' . esc_attr( $id . '-error-' . $i ) . '"><strong>' . esc_html__( 'Error:', 'tbe-geo' ) . '</strong> ' . esc_html( $message ) . '</span><br>';
		}
		printf( '<input type="number" class="small-text" id="%1$s" name="tbe_geo[retention_days]" min="30" max="3650" value="%2$d"%3$s></p>', esc_attr( $id ), (int) $data['retention_days'], $errs ? ' aria-invalid="true" aria-describedby="' . esc_attr( $id . '-error-0' ) . '"' : '' );
		echo '</section>';

		submit_button( __( 'Save the settings', 'tbe-geo' ) );
		echo '</form>';
	}

	/**
	 * A labelled textarea with help and errors.
	 *
	 * @param string $field    Field.
	 * @param string $label    Label.
	 * @param string $value    Value.
	 * @param string $help     Help text.
	 * @param array  $by_field Errors by field id.
	 * @return void
	 */
	private static function textarea( $field, $label, $value, $help, array $by_field ) {
		$id       = 'tbe-geo-' . $field;
		$errs     = isset( $by_field[ $id ] ) ? $by_field[ $id ] : array();
		$describe = array( $id . '-help' );
		echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br>';
		echo '<span class="description" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $help ) . '</span><br>';
		foreach ( $errs as $i => $message ) {
			$describe[] = $id . '-error-' . $i;
			echo '<span class="tbe-geo-error" id="' . esc_attr( $id . '-error-' . $i ) . '"><strong>' . esc_html__( 'Error:', 'tbe-geo' ) . '</strong> ' . esc_html( $message ) . '</span><br>';
		}
		printf(
			'<textarea id="%1$s" name="tbe_geo[%2$s]" rows="5" class="large-text code" aria-describedby="%3$s"%4$s>%5$s</textarea></p>',
			esc_attr( $id ),
			esc_attr( $field ),
			esc_attr( implode( ' ', $describe ) ),
			$errs ? ' aria-invalid="true"' : '',
			esc_textarea( $value )
		);
	}
}
