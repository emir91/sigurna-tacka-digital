<?php
namespace SigurnaTackaDigital {
	function header( $header, $replace = true ) {
		fwrite( STDERR, "HEADER: $header\n" );
	}
}

namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'ARRAY_A', 'ARRAY_A' );

	function current_user_can( $cap ) {
		fwrite( STDERR, "CAP: $cap\n" );
		return 'unauthorized' !== ( $GLOBALS['scenario'] ?? '' );
	}
	function wp_verify_nonce( $nonce, $action ) {
		fwrite( STDERR, "NONCE: $action\n" );
		return 'valid' === $nonce && 'std_qr_export' === $action;
	}
	function wp_unslash( $value ) { return stripslashes( $value ); }
	function esc_html__( $text, $domain ) { return $text; }
	function wp_die( $message, $title, $args ) { throw new \RuntimeException( 'HTTP ' . $args['response'] ); }
	function get_option( $name ) { return 'std_qr_schema_version' === $name ? '1' : null; }
	function nocache_headers() { fwrite( STDERR, "NO-CACHE\n" ); }

	class Export_DB {
		public $prefix = 'wp_';
		public $last_error = '';
		public $queries = 0;
		public $rows = array();

		public function prepare( $query, ...$args ) {
			foreach ( $args as $arg ) {
				$value = is_int( $arg ) ? (string) $arg : "'" . addslashes( $arg ) . "'";
				$query = preg_replace_callback( '/%[sd]/', static function () use ( $value ) { return $value; }, $query, 1 );
			}
			return $query;
		}
		public function get_row( $query, $format ) {
			$this->last_error = '';
			return array( 'Engine' => 'InnoDB' );
		}
		public function get_col( $query, $column ) {
			$this->last_error = '';
			return false !== strpos( $query, 'tokens' ) ? array( 'token_hash', 'created_at', 'expires_at', 'consumed' ) : array( 'visit_date', 'visit_count' );
		}
		public function get_results( $query, $format ) {
			$this->last_error = '';
			if ( 0 === strpos( $query, 'SHOW INDEX' ) ) {
				return array( array( 'Column_name' => false !== strpos( $query, 'tokens' ) ? 'token_hash' : 'visit_date' ) );
			}
			$this->queries++;
			fwrite( STDERR, "QUERY\n" );
			if ( 'query-failure' === $GLOBALS['scenario'] && 2 === $this->queries ) {
				$this->last_error = 'Database error';
				return null;
			}
			if ( ! preg_match( "/BETWEEN '([0-9-]+)' AND '([0-9-]+)'/", $query, $matches ) ) {
				throw new \RuntimeException( 'Missing inclusive date bounds' );
			}
			$from = $matches[1];
			$to = $matches[2];
			$cursor = preg_match( "/visit_date > '([0-9-]+)'/", $query, $after ) ? $after[1] : '';
			if ( ! preg_match( '/LIMIT ([0-9]+)/', $query, $limit ) ) {
				throw new \RuntimeException( 'Missing batch limit' );
			}
			$rows = array_values( array_filter( $this->rows, static function ( $row ) use ( $from, $to, $cursor ) {
				return $row['visit_date'] >= $from && $row['visit_date'] <= $to && $row['visit_date'] > $cursor;
			} ) );
			return array_slice( $rows, 0, (int) $limit[1] );
		}
	}

	require __DIR__ . '/../wordpress/sigurna-tacka-digital/includes/class-qr-visits.php';

	function run_child( $scenario ) {
		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$process = proc_open( array( PHP_BINARY, __FILE__, $scenario ), $descriptors, $pipes );
		if ( ! is_resource( $process ) ) {
			throw new \RuntimeException( 'Cannot start export test' );
		}
		fclose( $pipes[0] );
		$output = stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );
		$diagnostics = stream_get_contents( $pipes[2] );
		fclose( $pipes[2] );
		$status = proc_close( $process );
		return array( $status, $output, $diagnostics );
	}

	function expect_export( $condition, $message ) {
		if ( ! $condition ) {
			throw new \RuntimeException( $message );
		}
	}

	if ( isset( $argv[1] ) ) {
		$scenario = $argv[1];
		$wpdb = new Export_DB();
		$start = new \DateTimeImmutable( '2024-01-01', new \DateTimeZone( 'Europe/Sarajevo' ) );
		for ( $i = 0; $i < 550; $i++ ) {
			$wpdb->rows[] = array( 'visit_date' => $start->modify( "+$i days" )->format( 'Y-m-d' ), 'visit_count' => (string) ( $i + 1 ) );
		}
		$_SERVER['REQUEST_METHOD'] = 'GET' === $scenario ? 'GET' : 'POST';
		$_POST = array(
			'_std_qr_export_nonce' => 'invalid-nonce' === $scenario ? 'invalid' : 'valid',
			'from' => $start->modify( '+1 day' )->format( 'Y-m-d' ),
			'to' => $start->modify( '+520 days' )->format( 'Y-m-d' ),
		);
		if ( 'invalid-date' === $scenario ) { $_POST['from'] = '2024-02-30'; }
		if ( 'array-date' === $scenario ) { $_POST['from'] = array( '2024-01-01' ); }
		if ( 'reversed' === $scenario ) { $_POST['from'] = '2026-01-01'; }
		if ( 'empty' === $scenario ) { $_POST['from'] = '2030-01-01'; $_POST['to'] = '2030-01-31'; }
		try {
			\SigurnaTackaDigital\QR_Visits::export();
		} catch ( \RuntimeException $error ) {
			echo $error->getMessage();
		}
		exit;
	}

	foreach ( array(
		'unauthorized' => 'HTTP 403',
		'invalid-nonce' => 'HTTP 403',
		'GET' => 'HTTP 405',
		'invalid-date' => 'HTTP 400',
		'array-date' => 'HTTP 400',
		'reversed' => 'HTTP 400',
	) as $scenario => $expected ) {
		list( $status, $output, $diagnostics ) = run_child( $scenario );
		expect_export( 0 === $status && $expected === $output, $scenario . ' was not rejected' );
		expect_export( false === strpos( $diagnostics, 'QUERY' ) && false === strpos( $diagnostics, 'HEADER:' ), $scenario . ' accessed export data or sent CSV headers' );
		if ( 'unauthorized' === $scenario ) {
			expect_export( false === strpos( $diagnostics, 'NONCE:' ), 'Unauthorized request passed capability check' );
		}
	}

	list( $status, $output, $diagnostics ) = run_child( 'valid' );
	$start = new \DateTimeImmutable( '2024-01-01', new \DateTimeZone( 'Europe/Sarajevo' ) );
	$expected = "\xEF\xBB\xBF" . "Datum;Posjete\r\n";
	for ( $i = 1; $i <= 520; $i++ ) {
		$expected .= $start->modify( "+$i days" )->format( 'Y-m-d' ) . ';' . ( $i + 1 ) . "\r\n";
	}
	expect_export( 0 === $status && $expected === $output, 'CSV contents, inclusive bounds, or CRLF formatting incorrect' );
	expect_export( 2 === substr_count( $diagnostics, "QUERY\n" ), 'Export did not fetch all batches' );
	expect_export( false !== strpos( $diagnostics, 'NO-CACHE' ) && false !== strpos( $diagnostics, 'Content-Type: text/csv; charset=UTF-8' ), 'CSV headers missing' );
	$filename = 'qr-posjete-' . $start->modify( '+1 day' )->format( 'Y-m-d' ) . '-do-' . $start->modify( '+520 days' )->format( 'Y-m-d' ) . '.csv';
	expect_export( false !== strpos( $diagnostics, 'filename="' . $filename . '"' ), 'CSV filename incorrect' );

	list( $status, $output ) = run_child( 'empty' );
	expect_export( 0 === $status && "\xEF\xBB\xBF" . "Datum;Posjete\r\n" === $output, 'Empty export should contain only headers' );
	list( $status, $output, $diagnostics ) = run_child( 'query-failure' );
	expect_export( 0 === $status && 'HTTP 503' === $output && false === strpos( $diagnostics, 'HEADER:' ), 'Database failure produced a partial CSV' );
	echo "QR CSV export mock tests passed.\n";
}
