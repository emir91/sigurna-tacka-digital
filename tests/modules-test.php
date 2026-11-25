<?php
// Standalone checks for validation and save behavior; no WordPress runtime required.
define( 'ABSPATH', __DIR__ );
$meta = array();
$notice = null;
$can_edit = true;
$order_update = null;

function wp_parse_url( $url ) { return parse_url( $url ); }
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
function current_user_can( ...$args ) { global $can_edit; return $can_edit; }
function wp_unslash( $value ) { return stripslashes( $value ); }
function wp_slash( $value ) { return addslashes( $value ); }
function wp_verify_nonce( $nonce, $action ) { return 'valid' === $nonce; }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( $value ) ); }
function esc_url_raw( $value, $protocols ) { return $value; }
function update_post_meta( $id, $key, $value ) { global $meta; $meta[ $key ] = stripslashes( $value ); }
function remove_action( ...$args ) {}
function add_action( ...$args ) {}
function wp_update_post( $data, $error ) { global $order_update; $order_update = $data['menu_order']; return $data['ID']; }
function is_wp_error( $value ) { return false; }
function set_transient( $key, $value, $duration ) { global $notice; $notice = $value; }
function get_current_user_id() { return 1; }
function get_post_meta( $id, $key, $single ) { global $api_meta; return $api_meta[ $id ][ $key ] ?? ''; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_title( $value ) { return strtolower( trim( $value ) ); }
function rest_ensure_response( $value ) { return $value; }
class WP_Error {
	public $code;
	public $data;
	public function __construct( $code, $message, $data ) { $this->code = $code; $this->data = $data; }
}
class WP_Query {
	public $posts;
	public function __construct( $args ) {
		global $fixtures;
		expect( 'std_module' === $args['post_type'] && 'publish' === $args['post_status'] && false === $args['has_password'], 'Public query lacks required filters' );
		$this->posts = array_values( array_filter( $fixtures, static function ( $post ) use ( $args ) {
			return 'publish' === $post->post_status && '' === $post->post_password &&
				( ! isset( $args['name'] ) || $args['name'] === $post->post_name );
		} ) );
		expect( array( 'menu_order' => 'ASC', 'ID' => 'ASC' ) === $args['orderby'], 'Public query lacks deterministic ordering' );
		usort( $this->posts, static function ( $a, $b ) {
			return ( $a->menu_order <=> $b->menu_order ) ?: ( $a->ID <=> $b->ID );
		} );
		if ( $args['posts_per_page'] > 0 ) {
			$this->posts = array_slice( $this->posts, 0, $args['posts_per_page'] );
		}
	}
}

require __DIR__ . '/../wordpress/sigurna-tacka-digital/includes/class-modules.php';
require __DIR__ . '/../wordpress/sigurna-tacka-digital/includes/class-modules-api.php';

function expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

use SigurnaTackaDigital\Modules;
use SigurnaTackaDigital\Modules_API;

$response = new class {
	public $headers = array();
	public function header( $name, $value ) { $this->headers[ $name ] = $value; }
};
$request = new class {
	public $route = '/sigurna-tacka/v1/modules/licne-granice';
	public function get_route() { return $this->route; }
};
Modules_API::no_cache( $response, null, $request );
expect( false !== strpos( $response->headers['Cache-Control'], 'no-store' ), 'Module response lacks no-store' );
$response->headers = array();
$request->route = '/other/v1/modules';
Modules_API::no_cache( $response, null, $request );
expect( array() === $response->headers, 'Cache headers affected an unrelated endpoint' );

foreach ( array(
	'' => true,
	'https://www.youtube.com/watch?v=abcDEF12_-3' => true,
	'https://youtube.com/watch?v=abcDEF12_-3&other=1' => true,
	'https://youtu.be/abcDEF12_-3' => true,
	'https://www.youtube.com/embed/abcDEF12_-3/' => true,
	'https://www.youtube.com:443/watch?v=abcDEF12_-3' => true,
	'https://youtube.com.evil.example/watch?v=abcDEF12_-3' => false,
	'https://youtube.com@evil.example/watch?v=abcDEF12_-3' => false,
	'http://youtu.be/abcDEF12_-3' => false,
	'https://youtu.be/short' => false,
	'https://youtu.be/abcDEF12_-3/extra' => false,
	'https://www.youtube.com/watch?v=short&v=abcDEF12_-3' => false,
	'https://www.youtube.com:444/watch?v=abcDEF12_-3' => false,
) as $url => $expected ) {
	expect( Modules::valid_video( $url ) === $expected, 'URL validation failed: ' . $url );
}

$post = (object) array( 'menu_order' => 3 );
$meta = array( Modules::VIDEO => 'https://youtu.be/abcDEF12_-3', Modules::ICON => 'shield' );
$_POST = array(
	'std_module_nonce' => 'valid',
	'std_video' => 'https://youtube.com.evil.example/watch?v=abcDEF12_-3',
	'std_icon' => 'unknown',
	'std_order' => '-1',
);
Modules::save( 1, $post );
expect( $meta[ Modules::VIDEO ] === 'https://youtu.be/abcDEF12_-3', 'Invalid video overwrote old value' );
expect( $meta[ Modules::ICON ] === 'shield', 'Invalid icon overwrote old value' );
expect( null === $order_update && 'error' === $notice['type'], 'Invalid input did not report an error' );

$notice = null;
$_POST = array( 'std_module_nonce' => 'valid', 'std_description' => wp_slash( "Opis\\tekst\nDrugi red" ), 'std_video' => '', 'std_order' => '4' );
Modules::save( 1, $post );
expect( $meta[ Modules::DESCRIPTION ] === "Opis\\tekst\nDrugi red", 'Description not saved' );
expect( '' === $meta[ Modules::VIDEO ] && 'shield' === $meta[ Modules::ICON ], 'Empty video or absent icon not handled' );
expect( 4 === $order_update && null === $notice, 'Valid order was not saved' );

$can_edit = false;
$_POST = array( 'std_module_nonce' => 'valid', 'std_video' => 'https://youtu.be/abcDEF12_-3' );
Modules::save( 1, $post );
expect( '' === $meta[ Modules::VIDEO ], 'Unauthorized save changed metadata' );
$can_edit = true;
$_POST['std_module_nonce'] = 'invalid';
Modules::save( 1, $post );
expect( '' === $meta[ Modules::VIDEO ], 'Invalid nonce changed metadata' );

$fixtures = array();
$api_meta = array();
expect( array( 'items' => array(), 'total' => 0 ) === Modules_API::list_modules(), 'Empty list contract failed' );
foreach ( array(
	array( 9, 'last', 'publish', '', 3 ),
	array( 4, 'first', 'publish', '', 1 ),
	array( 2, 'tie', 'publish', '', 1 ),
	array( 20, 'legacy-zero', 'publish', '', 0 ),
	array( 7, 'draft', 'draft', '', 1 ),
	array( 8, 'private', 'private', '', 1 ),
	array( 10, 'future', 'future', '', 1 ),
	array( 11, 'trash', 'trash', '', 1 ),
	array( 12, 'protected', 'publish', 'secret', 1 ),
) as $item ) {
	$fixtures[] = (object) array(
		'ID' => $item[0], 'post_name' => $item[1], 'post_status' => $item[2],
		'post_password' => $item[3], 'menu_order' => $item[4], 'post_title' => '<b>Title</b>',
	);
}
$api_meta[2] = array( Modules::ICON => 'invalid', Modules::DESCRIPTION => '<b>Plain</b>' );
$list = Modules_API::list_modules();
expect( 4 === $list['total'] && array( 2, 4, 20, 9 ) === array_column( $list['items'], 'id' ), 'Public filtering or ordering failed' );
expect( 'eye' === $list['items'][0]['iconKey'] && 'Plain' === $list['items'][0]['description'] && 'Title' === $list['items'][0]['title'], 'Public response sanitization failed' );
foreach ( array( 'draft', 'private', 'future', 'trash', 'protected', 'missing' ) as $slug ) {
	$result = Modules_API::get_module( array( 'slug' => $slug ) );
	expect( $result instanceof WP_Error && 404 === $result->data['status'], 'Non-public slug did not return 404: ' . $slug );
}
expect( 2 === Modules_API::get_module( array( 'slug' => 'tie' ) )['id'], 'Public detail failed' );

echo "Module validation, save, and API contract checks passed (mock WordPress).\n";
