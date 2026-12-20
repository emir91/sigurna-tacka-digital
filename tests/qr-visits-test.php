<?php
// Focused tests with a simulated database; this is not a concurrency test.
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

function get_option( $name ) { return 'std_qr_schema_version' === $name ? '1' : null; }
function rest_ensure_response( $value ) { return $value; }
function untrailingslashit( $value ) { return rtrim( $value, '/' ); }

class WP_Error {
	public $code;
	public function __construct( $code, $message, $data ) { $this->code = $code; }
}

class Fake_QR_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $tokens = array();
	public $counts = array();
	public $fail_count = false;
	public $engine = 'InnoDB';
	private $snapshot;

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$quoted = is_int( $arg ) ? (string) $arg : "'" . addslashes( $arg ) . "'";
			$query = preg_replace_callback( '/%[sd]/', static function () use ( $quoted ) { return $quoted; }, $query, 1 );
		}
		return $query;
	}

	public function get_col( $query, $column ) {
		return false !== strpos( $query, 'tokens' ) ? array( 'token_hash', 'created_at', 'expires_at', 'consumed' ) : array( 'visit_date', 'visit_count' );
	}

	public function get_results( $query, $format ) {
		return array( array( 'Column_name' => false !== strpos( $query, 'tokens' ) ? 'token_hash' : 'visit_date' ) );
	}

	public function get_row( $query, $format ) {
		$this->last_error = '';
		if ( 0 === strpos( $query, 'SHOW TABLE STATUS' ) ) {
			return array( 'Engine' => $this->engine );
		}
		preg_match( "/token_hash = '([a-f0-9]{64})'/", $query, $matches );
		return $this->tokens[ $matches[1] ] ?? null;
	}

	public function query( $query ) {
		if ( 'START TRANSACTION' === $query ) {
			$this->snapshot = array( $this->tokens, $this->counts );
			return 0;
		}
		if ( 'ROLLBACK' === $query ) {
			list( $this->tokens, $this->counts ) = $this->snapshot;
			return 0;
		}
		if ( 'COMMIT' === $query ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'UPDATE' ) ) {
			preg_match( "/token_hash = '([a-f0-9]{64})'/", $query, $matches );
			$this->tokens[ $matches[1] ]['consumed'] = 1;
			return 1;
		}
		if ( 0 === strpos( $query, 'INSERT INTO `wp_std_qr_daily`' ) ) {
			if ( $this->fail_count ) {
				return false;
			}
			preg_match( "/VALUES \\('([0-9-]+)', 1\\)/", $query, $matches );
			$date = $matches[1];
			$this->counts[ $date ] = ( $this->counts[ $date ] ?? 0 ) + 1;
			return 1;
		}
		throw new RuntimeException( 'Unexpected query: ' . $query );
	}
}

require __DIR__ . '/../wordpress/sigurna-tacka-digital/includes/class-qr-visits.php';

function expect_qr( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

use SigurnaTackaDigital\QR_Visits;

$wpdb = new Fake_QR_DB();
$token = str_repeat( 'a', 64 );
$hash = hash( 'sha256', $token );
$wpdb->tokens[ $hash ] = array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 900 ), 'consumed' => 0 );
$date = ( new DateTimeImmutable( 'now', new DateTimeZone( 'Europe/Sarajevo' ) ) )->format( 'Y-m-d' );
expect_qr( array( 'success' => true ) === QR_Visits::confirm( array( 'token' => $token ) ), 'First confirmation failed' );
expect_qr( 1 === $wpdb->counts[ $date ] && 1 === $wpdb->tokens[ $hash ]['consumed'], 'Confirmation did not count once' );
expect_qr( array( 'success' => true ) === QR_Visits::confirm( array( 'token' => $token ) ), 'Duplicate confirmation failed' );
expect_qr( 1 === $wpdb->counts[ $date ], 'Duplicate confirmation counted again' );

$second = str_repeat( 'b', 64 );
$second_hash = hash( 'sha256', $second );
$wpdb->tokens[ $second_hash ] = array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 900 ), 'consumed' => 0 );
$wpdb->fail_count = true;
$error = QR_Visits::confirm( array( 'token' => $second ) );
expect_qr( 'std_qr_unavailable' === $error->code && 0 === $wpdb->tokens[ $second_hash ]['consumed'], 'Counter failure did not roll back' );
$wpdb->fail_count = false;
QR_Visits::confirm( array( 'token' => $second ) );
expect_qr( 2 === $wpdb->counts[ $date ], 'Distinct arrival not counted' );
$wpdb->tokens[ $second_hash ]['expires_at'] = gmdate( 'Y-m-d H:i:s', time() - 1 );
expect_qr( 'std_qr_invalid' === QR_Visits::confirm( array( 'token' => $second ) )->code, 'Expired consumed token accepted' );
expect_qr( 'std_qr_invalid' === QR_Visits::confirm( array( 'token' => str_repeat( 'c', 64 ) ) )->code, 'Unknown token accepted' );
expect_qr( 'std_qr_invalid' === QR_Visits::confirm( array( 'token' => 'bad' ) )->code, 'Malformed token accepted' );
$wpdb->engine = 'MyISAM';
expect_qr( 'std_qr_unavailable' === QR_Visits::confirm( array( 'token' => $token ) )->code, 'Non-transactional table accepted' );

$response = new class {
	public $headers = array();
	public function header( $name, $value ) { $this->headers[ $name ] = $value; }
};
$request = new class {
	public $route = '/sigurna-tacka/v1/qr/confirm';
	public function get_route() { return $this->route; }
};
QR_Visits::no_cache( $response, null, $request );
expect_qr( false !== strpos( $response->headers['Cache-Control'], 'no-store' ), 'Confirmation not marked no-store' );
$response->headers = array();
$request->route = '/other/v1/route';
QR_Visits::no_cache( $response, null, $request );
expect_qr( array() === $response->headers, 'Cache headers affected an unrelated route' );
echo "QR visit mock tests passed.\n";
