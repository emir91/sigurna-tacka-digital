<?php
namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QR_Visits {
	const SCHEMA_VERSION = '1';
	const SCHEMA_OPTION = 'std_qr_schema_version';
	const PAGE_OPTION = 'std_qr_page_id';
	const CRON_HOOK = 'std_qr_cleanup';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'migrate' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'template_redirect', array( __CLASS__, 'entry' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache' ), 10, 3 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_std_qr_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_std_qr_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_notices', array( __CLASS__, 'storage_notice' ) );
	}

	private static function tokens_table() {
		global $wpdb;
		return $wpdb->prefix . 'std_qr_tokens';
	}

	private static function daily_table() {
		global $wpdb;
		return $wpdb->prefix . 'std_qr_daily';
	}

	public static function activate() {
		self::migrate();
		self::schedule();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Never convert an existing table: a non-transactional installation fails closed.
	 */
	public static function migrate() {
		if ( self::SCHEMA_VERSION === get_option( self::SCHEMA_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$tokens = self::tokens_table();
		$daily = self::daily_table();
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE $tokens (
			token_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			expires_at datetime NOT NULL,
			consumed tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (token_hash),
			KEY expires_at (expires_at)
		) ENGINE=InnoDB $charset;" );
		dbDelta( "CREATE TABLE $daily (
			visit_date date NOT NULL,
			visit_count bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (visit_date)
		) ENGINE=InnoDB $charset;" );
		if ( self::tables_valid() && self::transaction_probe() ) {
			update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, false );
		}
	}

	private static function tables_valid() {
		global $wpdb;
		foreach ( array(
			self::tokens_table() => array( 'token_hash', 'created_at', 'expires_at', 'consumed' ),
			self::daily_table() => array( 'visit_date', 'visit_count' ),
		) as $table => $columns ) {
			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ), ARRAY_A );
			if ( ! $status || ! isset( $status['Engine'] ) || 'innodb' !== strtolower( $status['Engine'] ) ) {
				return false;
			}
			$actual = $wpdb->get_col( "SHOW COLUMNS FROM `$table`", 0 );
			if ( ! is_array( $actual ) || '' !== $wpdb->last_error || array_diff( $columns, $actual ) ) {
				return false;
			}
			$primary = $wpdb->get_results( "SHOW INDEX FROM `$table` WHERE Key_name = 'PRIMARY'", ARRAY_A );
			if ( ! is_array( $primary ) || '' !== $wpdb->last_error || 1 !== count( $primary ) || $primary[0]['Column_name'] !== $columns[0] ) {
				return false;
			}
		}
		return true;
	}

	private static function transaction_probe() {
		global $wpdb;
		try {
			$hash = hash( 'sha256', random_bytes( 32 ) );
		} catch ( \Throwable $error ) {
			return false;
		}
		$table = self::tokens_table();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return false;
		}
		$inserted = $wpdb->query( $wpdb->prepare(
			"INSERT INTO `$table` (token_hash, created_at, expires_at, consumed) VALUES (%s, %s, %s, 0)",
			$hash, gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s', time() + 900 )
		) );
		$rolled_back = $wpdb->query( 'ROLLBACK' );
		if ( false === $inserted || false === $rolled_back ) {
			return false;
		}
		$remaining = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$table` WHERE token_hash = %s", $hash ) );
		return '' === $wpdb->last_error && '0' === (string) $remaining;
	}

	private static function ready() {
		return self::SCHEMA_VERSION === get_option( self::SCHEMA_OPTION ) && self::tables_valid();
	}

	public static function storage_notice() {
		if ( current_user_can( 'manage_options' ) && ! self::ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'QR posjete nisu dostupne: potrebne su ispravne InnoDB tabele i podrška za transakcije. Provjerite bazu podataka i dozvole.', 'sigurna-tacka-digital' ) . '</p></div>';
		}
		if ( current_user_can( 'manage_options' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Čišćenje isteklih QR tokena nije zakazano. Provjerite WordPress cron.', 'sigurna-tacka-digital' ) . '</p></div>';
		}
	}

	public static function cleanup() {
		global $wpdb;
		if ( self::ready() ) {
			$table = self::tokens_table();
			if ( false === $wpdb->query( $wpdb->prepare( "DELETE FROM `$table` WHERE expires_at <= %s", gmdate( 'Y-m-d H:i:s' ) ) ) ) {
				error_log( 'Sigurna tacka Digital: QR token cleanup failed.' );
			}
		}
	}

	private static function valid_page( $id ) {
		$page = get_post( $id );
		return $page instanceof \WP_Post && 'page' === $page->post_type &&
			'publish' === $page->post_status && '' === $page->post_password &&
			Page_Template::TEMPLATE_SLUG === get_page_template_slug( $page );
	}

	private static function same_site( $url ) {
		$target = wp_parse_url( $url );
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $target ) || ! is_array( $home ) || empty( $target['host'] ) || empty( $home['host'] ) ||
			empty( $target['scheme'] ) || empty( $home['scheme'] ) || isset( $target['user'] ) || isset( $target['pass'] ) ) {
			return false;
		}
		$port = static function ( $parts ) {
			return isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === strtolower( $parts['scheme'] ) ? 443 : 80 );
		};
		return in_array( strtolower( $target['scheme'] ), array( 'http', 'https' ), true ) &&
			strtolower( $target['scheme'] ) === strtolower( $home['scheme'] ) &&
			strtolower( $target['host'] ) === strtolower( $home['host'] ) && $port( $target ) === $port( $home );
	}

	public static function entry() {
		if ( isset( $_GET['std_qr_token'] ) ) {
			nocache_headers();
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
			header( 'Referrer-Policy: no-referrer', true );
		}
		if ( ! isset( $_GET['std_qr'] ) || ! is_string( $_GET['std_qr'] ) || 'letak' !== wp_unslash( $_GET['std_qr'] ) ) {
			return;
		}
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return;
		}
		$id = (int) get_option( self::PAGE_OPTION );
		$url = self::valid_page( $id ) ? get_permalink( $id ) : false;
		if ( ! $url || ! self::same_site( $url ) || ! self::ready() ) {
			wp_die( esc_html__( 'QR link trenutno nije dostupan. Pokušajte ponovo kasnije.', 'sigurna-tacka-digital' ), '', array( 'response' => 503 ) );
		}
		try {
			$token = bin2hex( random_bytes( 32 ) );
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'QR link trenutno nije dostupan. Pokušajte ponovo kasnije.', 'sigurna-tacka-digital' ), '', array( 'response' => 503 ) );
		}
		global $wpdb, $wp;
		$table = self::tokens_table();
		$now = time();
		$inserted = $wpdb->query( $wpdb->prepare(
			"INSERT INTO `$table` (token_hash, created_at, expires_at, consumed) VALUES (%s, %s, %s, 0)",
			hash( 'sha256', $token ), gmdate( 'Y-m-d H:i:s', $now ), gmdate( 'Y-m-d H:i:s', $now + 900 )
		) );
		if ( 1 !== $inserted ) {
			wp_die( esc_html__( 'QR link trenutno nije dostupan. Pokušajte ponovo kasnije.', 'sigurna-tacka-digital' ), '', array( 'response' => 503 ) );
		}
		$params = wp_unslash( $_GET );
		// WordPress routing parameters must not override the configured destination.
		$reserved = array_merge( array( 'std_qr', 'std_qr_token', 'rest_route' ), $wp->public_query_vars, $wp->private_query_vars );
		foreach ( $reserved as $key ) {
			unset( $params[ $key ] );
		}
		$destination_query = array();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $destination_query );
		foreach ( array_keys( $destination_query ) as $key ) {
			unset( $params[ $key ] );
		}
		$url = add_query_arg( 'std_qr_token', $token, $url );
		$query = http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		if ( '' !== $query ) {
			$fragment_at = strpos( $url, '#' );
			$fragment = false === $fragment_at ? '' : substr( $url, $fragment_at );
			$url = ( false === $fragment_at ? $url : substr( $url, 0, $fragment_at ) ) . '&' . $query . $fragment;
		}
		if ( ! self::same_site( $url ) || ! wp_safe_redirect( $url, 302, 'Sigurna tacka Digital' ) ) {
			wp_die( esc_html__( 'QR link trenutno nije dostupan. Pokušajte ponovo kasnije.', 'sigurna-tacka-digital' ), '', array( 'response' => 503 ) );
		}
		exit;
	}

	public static function routes() {
		register_rest_route( 'sigurna-tacka/v1', '/qr/confirm', array(
			'methods' => 'POST',
			'callback' => array( __CLASS__, 'confirm' ),
			'permission_callback' => '__return_true',
			'args' => array(
				'token' => array(
					'required' => true,
					'validate_callback' => static function ( $token ) {
						return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $token );
					},
				),
			),
		) );
	}

	public static function no_cache( $response, $server, $request ) {
		if ( '/sigurna-tacka/v1/qr/confirm' === untrailingslashit( $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
			$response->header( 'Expires', 'Wed, 11 Jan 1984 05:00:00 GMT' );
		}
		return $response;
	}

	public static function confirm( $request ) {
		$token = $request['token'];
		if ( ! is_string( $token ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
			return new \WP_Error( 'std_qr_invalid', 'QR potvrda nije važeća ili je istekla.', array( 'status' => 400 ) );
		}
		if ( ! self::ready() ) {
			return new \WP_Error( 'std_qr_unavailable', 'QR potvrda trenutno nije dostupna.', array( 'status' => 503 ) );
		}
		global $wpdb;
		$tokens = self::tokens_table();
		$daily = self::daily_table();
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new \WP_Error( 'std_qr_unavailable', 'QR potvrda trenutno nije dostupna.', array( 'status' => 503 ) );
		}
		$hash = hash( 'sha256', $token );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT expires_at, consumed FROM `$tokens` WHERE token_hash = %s FOR UPDATE", $hash ), ARRAY_A );
		if ( '' !== $wpdb->last_error ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'std_qr_unavailable', 'QR potvrda trenutno nije dostupna.', array( 'status' => 503 ) );
		}
		if ( ! $row || $row['expires_at'] <= gmdate( 'Y-m-d H:i:s' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'std_qr_invalid', 'QR potvrda nije važeća ili je istekla.', array( 'status' => 400 ) );
		}
		if ( ! (int) $row['consumed'] ) {
			$date = ( new \DateTimeImmutable( 'now', new \DateTimeZone( 'Europe/Sarajevo' ) ) )->format( 'Y-m-d' );
			$updated = $wpdb->query( $wpdb->prepare( "UPDATE `$tokens` SET consumed = 1 WHERE token_hash = %s AND consumed = 0", $hash ) );
			$counted = 1 === $updated ? $wpdb->query( $wpdb->prepare(
				"INSERT INTO `$daily` (visit_date, visit_count) VALUES (%s, 1) ON DUPLICATE KEY UPDATE visit_count = visit_count + 1", $date
			) ) : false;
			if ( false === $counted || 0 === $counted ) {
				$wpdb->query( 'ROLLBACK' );
				return new \WP_Error( 'std_qr_unavailable', 'QR potvrda trenutno nije dostupna.', array( 'status' => 503 ) );
			}
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'std_qr_unavailable', 'QR potvrda trenutno nije dostupna.', array( 'status' => 503 ) );
		}
		return rest_ensure_response( array( 'success' => true ) );
	}

	public static function menu() {
		add_management_page( 'QR posjete', 'QR posjete', 'manage_options', 'std-qr-visits', array( __CLASS__, 'screen' ) );
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nemate dozvolu za ovu radnju.', 'sigurna-tacka-digital' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'std_qr_settings' );
		$value = isset( $_POST['page_id'] ) && is_string( $_POST['page_id'] ) ? wp_unslash( $_POST['page_id'] ) : '';
		$valid = ctype_digit( $value ) && (int) $value > 0 && self::valid_page( (int) $value );
		if ( $valid ) {
			update_option( self::PAGE_OPTION, (int) $value, false );
			$valid = (int) get_option( self::PAGE_OPTION ) === (int) $value;
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'std-qr-visits', 'std_qr_saved' => $valid ? '1' : '0' ), admin_url( 'tools.php' ) ) );
		exit;
	}

	private static function valid_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
			return false;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'Europe/Sarajevo' ) );
		return $date && $date->format( 'Y-m-d' ) === $value && (int) substr( $value, 0, 4 ) >= 1000;
	}

	private static function valid_range( $from, $to ) {
		return self::valid_date( $from ) && self::valid_date( $to ) && $from <= $to;
	}

	private static function csv_line( $stream, $fields ) {
		if ( false === fputcsv( $stream, $fields, ';', '"', '' ) || 0 !== fseek( $stream, -1, SEEK_CUR ) ) {
			return false;
		}
		return 2 === fwrite( $stream, "\r\n" );
	}

	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nemate dozvolu za ovu radnju.', 'sigurna-tacka-digital' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Zahtjev nije važeći.', 'sigurna-tacka-digital' ), '', array( 'response' => 405 ) );
		}
		$nonce = isset( $_POST['_std_qr_export_nonce'] ) && is_string( $_POST['_std_qr_export_nonce'] ) ? wp_unslash( $_POST['_std_qr_export_nonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, 'std_qr_export' ) ) {
			wp_die( esc_html__( 'Sigurnosna provjera nije uspjela.', 'sigurna-tacka-digital' ), '', array( 'response' => 403 ) );
		}
		$from = isset( $_POST['from'] ) && is_string( $_POST['from'] ) ? wp_unslash( $_POST['from'] ) : '';
		$to = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? wp_unslash( $_POST['to'] ) : '';
		if ( ! self::valid_range( $from, $to ) ) {
			wp_die( esc_html__( 'Unesite važeći raspon datuma.', 'sigurna-tacka-digital' ), '', array( 'response' => 400 ) );
		}
		if ( ! self::ready() ) {
			wp_die( esc_html__( 'Statistika trenutno nije dostupna.', 'sigurna-tacka-digital' ), '', array( 'response' => 503 ) );
		}
		$stream = fopen( 'php://temp/maxmemory:2097152', 'w+b' );
		if ( false === $stream ) {
			wp_die( esc_html__( 'CSV trenutno nije moguće pripremiti.', 'sigurna-tacka-digital' ), '', array( 'response' => 503 ) );
		}
		$ok = 3 === fwrite( $stream, "\xEF\xBB\xBF" ) && self::csv_line( $stream, array( 'Datum', 'Posjete' ) );
		global $wpdb;
		$table = self::daily_table();
		$cursor = null;
		while ( $ok ) {
			if ( null === $cursor ) {
				$query = $wpdb->prepare(
					"SELECT visit_date, visit_count FROM `$table` WHERE visit_date BETWEEN %s AND %s ORDER BY visit_date ASC LIMIT %d",
					$from, $to, 500
				);
			} else {
				$query = $wpdb->prepare(
					"SELECT visit_date, visit_count FROM `$table` WHERE visit_date BETWEEN %s AND %s AND visit_date > %s ORDER BY visit_date ASC LIMIT %d",
					$from, $to, $cursor, 500
				);
			}
			$rows = $wpdb->get_results( $query, ARRAY_A );
			if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
				$ok = false;
				break;
			}
			foreach ( $rows as $row ) {
				$date = $row['visit_date'] ?? '';
				$count = $row['visit_count'] ?? '';
				if ( is_int( $count ) ) {
					$count = (string) $count;
				}
				if ( ! self::valid_date( $date ) || ! is_string( $count ) || ! ctype_digit( $count ) ||
					! self::csv_line( $stream, array( $date, $count ) ) ) {
					$ok = false;
					break;
				}
				$cursor = $date;
			}
			if ( count( $rows ) < 500 ) {
				break;
			}
		}
		if ( ! $ok || ! rewind( $stream ) || headers_sent() ) {
			fclose( $stream );
			wp_die( esc_html__( 'CSV trenutno nije moguće pripremiti.', 'sigurna-tacka-digital' ), '', array( 'response' => 503 ) );
		}
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="qr-posjete-' . $from . '-do-' . $to . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		if ( false === fpassthru( $stream ) ) {
			error_log( 'Sigurna tacka Digital: QR CSV output failed.' );
		}
		fclose( $stream );
		exit;
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nemate dozvolu za ovu radnju.', 'sigurna-tacka-digital' ), '', array( 'response' => 403 ) );
		}
		$today = new \DateTimeImmutable( 'now', new \DateTimeZone( 'Europe/Sarajevo' ) );
		$from = isset( $_GET['from'] ) ? ( is_string( $_GET['from'] ) ? wp_unslash( $_GET['from'] ) : '' ) : $today->modify( '-29 days' )->format( 'Y-m-d' );
		$to = isset( $_GET['to'] ) ? ( is_string( $_GET['to'] ) ? wp_unslash( $_GET['to'] ) : '' ) : $today->format( 'Y-m-d' );
		$dates_valid = self::valid_range( $from, $to );
		$page_id = (int) get_option( self::PAGE_OPTION );
		$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		?>
		<div class="wrap"><h1>QR posjete</h1>
		<p>Broje se posjete putem QR linka, ne jedinstvene osobe niti potvrđena fizička skeniranja. Vremenska zona: Europe/Sarajevo.</p>
		<?php if ( isset( $_GET['std_qr_saved'] ) && is_string( $_GET['std_qr_saved'] ) ) : ?>
			<div class="notice <?php echo '1' === $_GET['std_qr_saved'] ? 'notice-success' : 'notice-error'; ?>"><p><?php echo '1' === $_GET['std_qr_saved'] ? 'Postavka je sačuvana.' : 'Odaberite objavljenu stranicu bez lozinke s odgovarajućim predloškom.'; ?></p></div>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="std_qr_settings">
			<?php wp_nonce_field( 'std_qr_settings' ); ?>
			<label for="std-qr-page">Stranica aplikacije</label>
			<select id="std-qr-page" name="page_id" required><option value="">Odaberite stranicu</option>
				<?php foreach ( $pages as $page ) : if ( ! self::valid_page( $page->ID ) ) { continue; } ?>
					<option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( $page_id, $page->ID ); ?>><?php echo esc_html( $page->post_title ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( 'Sačuvaj', 'secondary', 'submit', false ); ?>
		</form>
		<p>Stalni QR link: <code><?php echo esc_html( add_query_arg( 'std_qr', 'letak', home_url( '/' ) ) ); ?></code></p>
		<?php if ( ! self::valid_page( $page_id ) ) : ?><p>Odaberite važeću objavljenu stranicu prije korištenja QR linka.</p><?php endif; ?>
		<form method="get">
			<input type="hidden" name="page" value="std-qr-visits">
			<?php wp_nonce_field( 'std_qr_export', '_std_qr_export_nonce', false ); ?>
			<label for="std-qr-from">Od</label> <input id="std-qr-from" type="date" name="from" value="<?php echo esc_attr( $from ); ?>" required>
			<label for="std-qr-to">Do</label> <input id="std-qr-to" type="date" name="to" value="<?php echo esc_attr( $to ); ?>" required>
			<?php submit_button( 'Prikaži', 'secondary', 'submit', false ); ?>
			<button type="submit" class="button" name="action" value="std_qr_export" formmethod="post" formaction="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">Preuzmi CSV</button>
		</form>
		<?php
		if ( ! $dates_valid ) {
			echo '<p>Unesite važeći raspon datuma; početni datum ne smije biti nakon završnog.</p></div>';
			return;
		}
		if ( ! self::ready() ) {
			echo '<p>Statistika trenutno nije dostupna.</p></div>';
			return;
		}
		global $wpdb;
		$table = self::daily_table();
		$totals = $wpdb->get_row( $wpdb->prepare(
			"SELECT COALESCE(SUM(visit_count), 0) AS all_time, COALESCE(SUM(CASE WHEN visit_date = %s THEN visit_count ELSE 0 END), 0) AS today, COALESCE(SUM(CASE WHEN visit_date BETWEEN %s AND %s THEN visit_count ELSE 0 END), 0) AS range_total, SUM(CASE WHEN visit_date BETWEEN %s AND %s THEN 1 ELSE 0 END) AS row_count FROM `$table`",
			$today->format( 'Y-m-d' ), $from, $to, $from, $to
		), ARRAY_A );
		$raw_page = isset( $_GET['paged'] ) && is_string( $_GET['paged'] ) ? wp_unslash( $_GET['paged'] ) : '1';
		$number = ctype_digit( $raw_page ) ? max( 1, min( 1000000, (int) $raw_page ) ) : 1;
		$total_pages = $totals ? max( 1, (int) ceil( (int) $totals['row_count'] / 30 ) ) : 1;
		$number = min( $number, $total_pages );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT visit_date, visit_count FROM `$table` WHERE visit_date BETWEEN %s AND %s ORDER BY visit_date DESC LIMIT %d OFFSET %d",
			$from, $to, 30, ( $number - 1 ) * 30
		), ARRAY_A );
		if ( ! $totals || '' !== $wpdb->last_error ) {
			echo '<p>Statistika trenutno nije dostupna.</p></div>';
			return;
		}
		?>
		<p>Ukupno: <?php echo esc_html( $totals['all_time'] ); ?> | Danas: <?php echo esc_html( $totals['today'] ); ?> | Odabrani raspon: <?php echo esc_html( $totals['range_total'] ); ?></p>
		<table class="widefat striped"><thead><tr><th>Datum</th><th>Posjete</th></tr></thead><tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr><td><?php echo esc_html( $row['visit_date'] ); ?></td><td><?php echo esc_html( $row['visit_count'] ); ?></td></tr>
		<?php endforeach; ?>
		<?php if ( ! $rows ) : ?><tr><td colspan="2">Nema posjeta u odabranom rasponu.</td></tr><?php endif; ?>
		</tbody></table>
		<p>Stranica <?php echo esc_html( $number ); ?> / <?php echo esc_html( $total_pages ); ?>
		<?php
		foreach ( array( $number - 1 => 'Prethodna', $number + 1 => 'Sljedeća' ) as $target => $label ) {
			if ( $target >= 1 && $target <= $total_pages ) {
				$link = add_query_arg( array( 'page' => 'std-qr-visits', 'from' => $from, 'to' => $to, 'paged' => $target ), admin_url( 'tools.php' ) );
				echo ' <a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a>';
			}
		}
		?></p></div><?php
	}
}
