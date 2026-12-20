<?php
namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Modules_API {
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache' ), 10, 3 );
	}

	public static function no_cache( $response, $server, $request ) {
		if ( preg_match( '~^/sigurna-tacka/v1/modules(?:/[^/]+)?/?$~D', $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
			$response->header( 'Expires', 'Wed, 11 Jan 1984 05:00:00 GMT' );
		}
		return $response;
	}

	public static function register_routes() {
		register_rest_route( 'sigurna-tacka/v1', '/modules', array(
			'methods' => 'GET',
			'callback' => array( __CLASS__, 'list_modules' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( 'sigurna-tacka/v1', '/modules/(?P<slug>[^/]+)', array(
			'methods' => 'GET',
			'callback' => array( __CLASS__, 'get_module' ),
			'permission_callback' => '__return_true',
			'args' => array(
				'slug' => array(
					'required' => true,
					'validate_callback' => static function ( $value ) {
						return is_string( $value ) && strlen( $value ) <= 200 && false === strpos( $value, '/' ) && '' !== sanitize_title( $value );
					},
				),
			),
		) );
	}

	private static function public_query( $args = array() ) {
		return new \WP_Query( array_merge( array(
			'post_type' => Modules::POST_TYPE,
			'post_status' => 'publish',
			'has_password' => false,
			'posts_per_page' => -1,
			'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
			'ignore_sticky_posts' => true,
			'no_found_rows' => true,
		), $args ) );
	}

	private static function format( $post ) {
		$description = get_post_meta( $post->ID, Modules::DESCRIPTION, true );
		$video = Modules::video_data( $post->ID );
		$icon = get_post_meta( $post->ID, Modules::ICON, true );
		return array(
			'id' => (int) $post->ID,
			'slug' => $post->post_name,
			'title' => wp_strip_all_tags( $post->post_title ),
			'description' => is_string( $description ) ? wp_strip_all_tags( $description ) : '',
			'moduleType' => Modules::module_type( $post->ID ),
			'videoUrl' => $video['url'],
			'videoSource' => $video['source'],
			'videoMimeType' => $video['mime'],
			'workbook' => Modules::attachment_pdf( get_post_meta( $post->ID, Modules::PDF_ATTACHMENT, true ) ),
			'iconKey' => is_string( $icon ) && isset( Modules::ICONS[ $icon ] ) ? $icon : 'eye',
			'order' => max( 1, (int) $post->menu_order ),
		);
	}

	public static function list_modules() {
		$query = self::public_query();
		$items = array_map( array( __CLASS__, 'format' ), $query->posts );
		usort( $items, static function ( $a, $b ) {
			return ( $a['order'] <=> $b['order'] ) ?: ( $a['id'] <=> $b['id'] );
		} );
		return rest_ensure_response( array( 'items' => $items, 'total' => count( $items ) ) );
	}

	public static function get_module( $request ) {
		$slug = sanitize_title( $request['slug'] );
		$query = self::public_query( array( 'name' => $slug, 'posts_per_page' => 1 ) );
		if ( ! $query->posts || $query->posts[0]->post_name !== $slug ) {
			return new \WP_Error( 'std_module_not_found', 'Modul nije pronađen.', array( 'status' => 404 ) );
		}
		return rest_ensure_response( self::format( $query->posts[0] ) );
	}
}
