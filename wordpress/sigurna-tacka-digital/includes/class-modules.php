<?php
namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Modules {
	const POST_TYPE = 'std_module';
	const DESCRIPTION = '_std_description';
	const VIDEO = '_std_video_url';
	const ICON = '_std_icon_key';
	const SEED = '_std_seed_id';
	const CAP_VERSION = '1';

	const ICONS = array(
		'eye'           => 'Prepoznati',
		'brain'         => 'Reakcije na stres',
		'shield'        => 'Lične granice',
		'body-heart'    => 'Tijelo i autonomija',
		'signpost'      => 'Odluka i sigurnost',
		'support-group' => 'Gdje potražiti podršku',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'migrate_capabilities' ) );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'initial_order' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'pre_get_posts', array( __CLASS__, 'sort_admin' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'seed_button' ), 10, 2 );
		add_action( 'admin_post_std_seed_modules', array( __CLASS__, 'seed' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	public static function initial_order( $data, $postarr ) {
		if ( self::POST_TYPE === $data['post_type'] && empty( $postarr['ID'] ) && (int) $data['menu_order'] < 1 ) {
			$data['menu_order'] = 1;
		}
		return $data;
	}

	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels' => array(
					'name' => 'Edukativni moduli',
					'singular_name' => 'Edukativni modul',
					'menu_name' => 'Edukativni moduli',
					'add_new' => 'Dodaj novi modul',
					'add_new_item' => 'Dodaj novi modul',
					'edit_item' => 'Uredi modul',
				),
				'public' => false,
				'show_ui' => true,
				'show_in_menu' => true,
				'show_in_nav_menus' => false,
				'show_in_rest' => false,
				'exclude_from_search' => true,
				'publicly_queryable' => false,
				'has_archive' => false,
				'rewrite' => false,
				'query_var' => false,
				'supports' => array( 'title' ),
				'capability_type' => array( 'std_module', 'std_modules' ),
				'capabilities' => array( 'create_posts' => 'create_std_modules' ),
				'map_meta_cap' => true,
				'menu_icon' => 'dashicons-welcome-learn-more',
			)
		);
	}

	public static function migrate_capabilities() {
		if ( self::CAP_VERSION === get_option( 'std_module_cap_version' ) ) {
			return;
		}
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		foreach ( array(
			'edit_std_modules', 'edit_others_std_modules', 'publish_std_modules',
			'read_private_std_modules', 'delete_std_modules', 'delete_private_std_modules',
			'delete_published_std_modules', 'delete_others_std_modules',
			'edit_private_std_modules', 'edit_published_std_modules', 'create_std_modules',
		) as $cap ) {
			$role->add_cap( $cap );
		}
		update_option( 'std_module_cap_version', self::CAP_VERSION );
	}

	public static function add_boxes( $post ) {
		remove_meta_box( 'slugdiv', self::POST_TYPE, 'normal' );
		add_meta_box( 'std_module_fields', 'Podaci o modulu', array( __CLASS__, 'fields' ), self::POST_TYPE, 'normal', 'high' );
	}

	public static function fields( $post ) {
		wp_nonce_field( 'std_save_module', 'std_module_nonce' );
		$description = get_post_meta( $post->ID, self::DESCRIPTION, true );
		$video = get_post_meta( $post->ID, self::VIDEO, true );
		$icon = get_post_meta( $post->ID, self::ICON, true );
		?>
		<p>Slug<br><?php post_slug_meta_box( $post ); ?></p>
		<p><label for="std-description">Kratak opis</label><br>
			<textarea id="std-description" name="std_description" rows="4" class="large-text"><?php echo esc_textarea( $description ); ?></textarea></p>
		<p><label for="std-video">Video (YouTube URL, opcionalno)</label><br>
			<input id="std-video" name="std_video" type="url" class="large-text" value="<?php echo esc_attr( $video ); ?>"></p>
		<p><label for="std-icon">Ikona</label><br>
			<select id="std-icon" name="std_icon">
				<?php foreach ( self::ICONS as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $icon ?: 'eye', $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select></p>
		<p><label for="std-order">Redoslijed</label><br>
			<input id="std-order" name="std_order" type="number" min="1" step="1" value="<?php echo esc_attr( max( 1, (int) $post->menu_order ) ); ?>"></p>
		<p>Promjena sluga mijenja adresu modula u aplikaciji.</p>
		<?php
	}

	public static function valid_video( $url ) {
		if ( '' === $url ) {
			return true;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) ||
			strtolower( $parts['scheme'] ) !== 'https' || isset( $parts['user'] ) ||
			isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== $parts['port'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		$path = $parts['path'] ?? '';
		$id = '';
		if ( 'youtu.be' === $host && preg_match( '~^/([A-Za-z0-9_-]{11})/?$~D', $path, $match ) ) {
			$id = $match[1];
		} elseif ( in_array( $host, array( 'youtube.com', 'www.youtube.com' ), true ) ) {
			if ( '/watch' === $path ) {
				foreach ( explode( '&', $parts['query'] ?? '' ) as $pair ) {
					$pieces = explode( '=', $pair, 2 );
					if ( 'v' === urldecode( $pieces[0] ) ) {
						$id = urldecode( $pieces[1] ?? '' );
						break;
					}
				}
			} elseif ( preg_match( '~^/embed/([A-Za-z0-9_-]{11})/?$~D', $path, $match ) ) {
				$id = $match[1];
			}
		}
		return 1 === preg_match( '/^[A-Za-z0-9_-]{11}$/D', $id );
	}

	public static function save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ||
			( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ||
			! current_user_can( 'edit_post', $post_id ) ||
			! isset( $_POST['std_module_nonce'] ) || ! is_string( $_POST['std_module_nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['std_module_nonce'] ) ), 'std_save_module' ) ) {
			return;
		}
		$errors = array();
		if ( isset( $_POST['std_description'] ) ) {
			if ( is_string( $_POST['std_description'] ) ) {
				update_post_meta( $post_id, self::DESCRIPTION, wp_slash( sanitize_textarea_field( wp_unslash( $_POST['std_description'] ) ) ) );
			} else {
				$errors[] = 'Kratak opis nije važeći.';
			}
		}
		if ( isset( $_POST['std_video'] ) ) {
			$video = is_string( $_POST['std_video'] ) ? trim( wp_unslash( $_POST['std_video'] ) ) : null;
			if ( null !== $video && self::valid_video( $video ) ) {
				update_post_meta( $post_id, self::VIDEO, wp_slash( esc_url_raw( $video, array( 'https' ) ) ) );
			} else {
				$errors[] = 'Video URL nije važeći. Koristite podržanu YouTube adresu.';
			}
		}
		if ( isset( $_POST['std_icon'] ) ) {
			$icon = is_string( $_POST['std_icon'] ) ? sanitize_text_field( wp_unslash( $_POST['std_icon'] ) ) : '';
			if ( isset( self::ICONS[ $icon ] ) ) {
				update_post_meta( $post_id, self::ICON, $icon );
			} else {
				$errors[] = 'Odabrana ikona nije važeća.';
			}
		}
		if ( isset( $_POST['std_order'] ) ) {
			$order = is_string( $_POST['std_order'] ) ? trim( wp_unslash( $_POST['std_order'] ) ) : '';
			if ( preg_match( '/^[1-9][0-9]{0,8}$/D', $order ) ) {
				if ( (int) $order !== (int) $post->menu_order ) {
					remove_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10 );
					$result = wp_update_post( array( 'ID' => $post_id, 'menu_order' => (int) $order ), true );
					add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
					if ( is_wp_error( $result ) || ! $result ) {
						$errors[] = 'Redoslijed nije sačuvan. Pokušajte ponovo.';
					}
				}
			} else {
				$errors[] = 'Redoslijed mora biti pozitivan cijeli broj (najviše 9 cifara).';
			}
		}
		if ( $errors ) {
			self::set_notice( implode( ' ', $errors ), 'error' );
		}
	}

	private static function set_notice( $message, $type ) {
		set_transient( 'std_module_notice_' . get_current_user_id(), array( 'message' => $message, 'type' => $type ), 60 );
	}

	public static function notices() {
		$key = 'std_module_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) && isset( $notice['message'], $notice['type'] ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['message'] ) );
		}
	}

	public static function columns( $columns ) {
		unset( $columns['date'] );
		$columns['std_order'] = 'Redoslijed';
		$columns['std_video'] = 'Video';
		$columns['std_status'] = 'Status';
		return $columns;
	}

	public static function column( $column, $post_id ) {
		if ( 'std_order' === $column ) {
			echo esc_html( max( 1, (int) get_post_field( 'menu_order', $post_id ) ) );
		} elseif ( 'std_video' === $column ) {
			$video = get_post_meta( $post_id, self::VIDEO, true );
			echo esc_html( is_string( $video ) && '' !== $video && self::valid_video( $video ) ? 'Dostupan' : 'Nedostaje' );
		} elseif ( 'std_status' === $column ) {
			$status = get_post_status_object( get_post_status( $post_id ) );
			echo esc_html( $status ? $status->label : '' );
		}
	}

	public static function sort_admin( $query ) {
		if ( is_admin() && $query->is_main_query() && self::POST_TYPE === $query->get( 'post_type' ) && ! $query->get( 'orderby' ) ) {
			$query->set( 'orderby', array( 'menu_order' => 'ASC', 'ID' => 'ASC' ) );
		}
	}

	public static function seed_button( $post_type, $which ) {
		if ( 'top' !== $which || self::POST_TYPE !== $post_type || ! current_user_can( 'create_std_modules' ) ) {
			return;
		}
		// The list already contains a form; submit a separate POST form via its form attribute.
		?>
		<button type="submit" class="button" form="std-seed-form">Kreiraj početne module</button>
		<?php
		add_action( 'admin_footer', array( __CLASS__, 'seed_form' ) );
	}

	public static function seed_form() {
		echo '<form id="std-seed-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="std_seed_modules">';
		wp_nonce_field( 'std_seed_modules' );
		echo '</form>';
	}

	public static function seed() {
		if ( ! current_user_can( 'create_std_modules' ) ) {
			wp_die( esc_html__( 'Nemate dozvolu za kreiranje modula.', 'sigurna-tacka-digital' ), '', array( 'response' => 403 ) );
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Zahtjev mora koristiti POST.', 'sigurna-tacka-digital' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'std_seed_modules' );
		$seeds = array(
			array( 'prepoznati', 'Prepoznati', 'eye', '' ),
			array( 'reakcije-na-stres', 'Reakcije na stres', 'brain', '' ),
			array( 'licne-granice', 'Lične granice', 'shield', 'Saznaj šta su lične granice, zašto su važne i kako ih prepoznati u svakodnevnim situacijama.' ),
			array( 'tijelo-i-autonomija', 'Tijelo i autonomija', 'body-heart', '' ),
			array( 'odluka-i-sigurnost', 'Odluka i sigurnost', 'signpost', '' ),
			array( 'gdje-potraziti-podrsku', 'Gdje potražiti podršku', 'support-group', '' ),
		);
		$known = get_option( 'std_seed_module_ids', array() );
		if ( ! is_array( $known ) ) {
			$known = array();
		}
		$created = 0;
		$skipped = 0;
		$failed = 0;
		foreach ( $seeds as $index => $seed ) {
			list( $slug, $title, $icon, $description ) = $seed;
			$existing = ! empty( $known[ $slug ] ) ? get_post( (int) $known[ $slug ] ) : null;
			if ( ! $existing || self::POST_TYPE !== $existing->post_type ) {
				$found = get_posts( array(
					'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft' ),
					'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => self::SEED, 'meta_value' => $slug,
				) );
				$existing = $found ? get_post( $found[0] ) : null;
			}
			if ( ! $existing ) {
				$found = get_posts( array(
					'post_type' => self::POST_TYPE, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft' ),
					'posts_per_page' => 1, 'fields' => 'ids', 'post_name__in' => array( $slug, $slug . '__trashed' ),
				) );
				$existing = $found ? get_post( $found[0] ) : null;
			}
			if ( ! $existing ) {
				$found = get_posts( array(
					'post_type' => self::POST_TYPE, 'post_status' => 'trash',
					'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_wp_desired_post_slug', 'meta_value' => $slug,
				) );
				$existing = $found ? get_post( $found[0] ) : null;
			}
			if ( $existing ) {
				$known[ $slug ] = $existing->ID;
				++$skipped;
				continue;
			}
			$id = wp_insert_post( array(
				'post_type' => self::POST_TYPE, 'post_status' => 'draft', 'post_title' => $title,
				'post_name' => $slug, 'menu_order' => $index + 1,
				'meta_input' => array( self::SEED => $slug, self::ICON => $icon, self::DESCRIPTION => $description, self::VIDEO => '' ),
			), true );
			if ( is_wp_error( $id ) || ! $id ) {
				++$failed;
			} else {
				$known[ $slug ] = $id;
				++$created;
			}
			update_option( 'std_seed_module_ids', $known, false );
		}
		update_option( 'std_seed_module_ids', $known, false );
		$message = sprintf( 'Kreirano: %1$d. Preskočeno: %2$d.', $created, $skipped );
		if ( $failed ) {
			$message .= sprintf( ' Greške pri kreiranju: %d.', $failed );
		}
		self::set_notice( $message, $failed ? 'error' : 'success' );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::POST_TYPE ) );
		exit;
	}
}
