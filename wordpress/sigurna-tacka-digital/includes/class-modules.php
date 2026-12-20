<?php
namespace SigurnaTackaDigital;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Modules {
	const POST_TYPE = 'std_module';
	const DESCRIPTION = '_std_description';
	const MODULE_TYPE = '_std_module_type';
	const VIDEO = '_std_video_url';
	const VIDEO_SOURCE = '_std_video_source';
	const VIDEO_ATTACHMENT = '_std_video_attachment';
	const PDF_ATTACHMENT = '_std_pdf_attachment';
	const ICON = '_std_icon_key';
	const SEED = '_std_seed_id';
	const CAP_VERSION = '1';
	const VIDEO_MIMES = array( 'video/mp4', 'video/webm', 'video/ogg' );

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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_media' ) );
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

	public static function enqueue_media( $hook ) {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'std-module-media', SIGURNA_TACKA_DIGITAL_URL . 'assets/module-media.js', array( 'media-views' ), SIGURNA_TACKA_DIGITAL_VERSION, true );
	}

	public static function attachment_video( $id ) {
		return self::attachment_data( $id, self::VIDEO_MIMES );
	}

	private static function attachment_data( $id, $mimes ) {
		if ( ( ! is_string( $id ) && ! is_int( $id ) ) ||
			! preg_match( '/^[1-9][0-9]{0,18}$/D', (string) $id ) || (string) (int) $id !== (string) $id ) {
			return null;
		}
		$post = get_post( (int) $id );
		if ( ! $post || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status ) {
			return null;
		}
		$mime = get_post_mime_type( (int) $id );
		if ( ! in_array( $mime, $mimes, true ) ) {
			return null;
		}
		$url = wp_get_attachment_url( (int) $id );
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ||
			! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ||
			isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		return array( 'url' => $url, 'mime' => $mime );
	}

	public static function attachment_pdf( $id ) {
		$attachment = self::attachment_data( $id, array( 'application/pdf' ) );
		if ( ! $attachment ) {
			return null;
		}
		$file = get_attached_file( (int) $id );
		if ( ! is_string( $file ) || '' === $file ) {
			$file = wp_parse_url( $attachment['url'], PHP_URL_PATH );
		}
		$filename = is_string( $file ) ? wp_basename( $file ) : '';
		return '' !== $filename ? array( 'url' => $attachment['url'], 'filename' => $filename ) : null;
	}

	public static function video_data( $post_id ) {
		$source = get_post_meta( $post_id, self::VIDEO_SOURCE, true );
		if ( '' === $source || 'youtube' === $source ) {
			$url = get_post_meta( $post_id, self::VIDEO, true );
			return array( 'source' => 'youtube', 'url' => is_string( $url ) && self::valid_video( $url ) ? $url : '', 'mime' => '' );
		}
		if ( 'media' === $source ) {
			$video = self::attachment_video( get_post_meta( $post_id, self::VIDEO_ATTACHMENT, true ) );
			return array( 'source' => 'media', 'url' => $video ? $video['url'] : '', 'mime' => $video ? $video['mime'] : '' );
		}
		return array( 'source' => 'none', 'url' => '', 'mime' => '' );
	}

	public static function module_type( $post_id ) {
		return 'support' === get_post_meta( $post_id, self::MODULE_TYPE, true ) ? 'support' : 'educational';
	}

	public static function fields( $post ) {
		wp_nonce_field( 'std_save_module', 'std_module_nonce' );
		$description = get_post_meta( $post->ID, self::DESCRIPTION, true );
		$video = get_post_meta( $post->ID, self::VIDEO, true );
		$source = get_post_meta( $post->ID, self::VIDEO_SOURCE, true );
		$attachment = get_post_meta( $post->ID, self::VIDEO_ATTACHMENT, true );
		$file = self::attachment_video( $attachment ) ? get_attached_file( (int) $attachment ) : '';
		$filename = is_string( $file ) && '' !== $file ? wp_basename( $file ) : '';
		$pdf_attachment = get_post_meta( $post->ID, self::PDF_ATTACHMENT, true );
		$pdf = self::attachment_pdf( $pdf_attachment );
		$icon = get_post_meta( $post->ID, self::ICON, true );
		$module_type = self::module_type( $post->ID );
		?>
		<p>Slug<br><?php post_slug_meta_box( $post ); ?></p>
		<p><label for="std-description">Kratak opis</label><br>
			<textarea id="std-description" name="std_description" rows="4" class="large-text"><?php echo esc_textarea( $description ); ?></textarea></p>
		<p><label for="std-module-type">Tip modula</label><br>
			<select id="std-module-type" name="std_module_type">
				<option value="educational" <?php selected( $module_type, 'educational' ); ?>>Edukativni sadržaj</option>
				<option value="support" <?php selected( $module_type, 'support' ); ?>>Podrška</option>
			</select></p>
		<fieldset id="std-educational-fields" <?php echo 'support' === $module_type ? 'hidden disabled' : ''; ?>>
		<p><label for="std-video-source">Izvor videa</label><br>
			<select id="std-video-source" name="std_video_source">
				<option value="youtube" <?php selected( $source ?: 'youtube', 'youtube' ); ?>>YouTube</option>
				<option value="media" <?php selected( $source, 'media' ); ?>>Media Library</option>
			</select></p>
		<p id="std-youtube-fields"><label for="std-video">Video (YouTube URL, opcionalno)</label><br>
			<input id="std-video" name="std_video" type="url" class="large-text" value="<?php echo esc_attr( $video ); ?>"></p>
		<div id="std-media-fields">
			<input id="std-video-attachment" name="std_video_attachment" type="hidden" value="<?php echo esc_attr( $attachment ); ?>">
			<p><span id="std-video-filename"><?php echo esc_html( $filename ?: 'Video nije odabran ili nije dostupan.' ); ?></span></p>
			<p><button type="button" class="button" id="std-select-video">Odaberi video</button>
			<button type="button" class="button" id="std-remove-video">Ukloni video</button></p>
			<p>Podržani formati: MP4, WebM i Ogg.</p>
		</div>
		<fieldset>
			<legend>PDF radna sveska</legend>
			<input id="std-pdf-attachment" name="std_pdf_attachment" type="hidden" value="<?php echo esc_attr( $pdf_attachment ); ?>">
			<p><span id="std-pdf-filename"><?php echo esc_html( $pdf ? $pdf['filename'] : 'PDF nije odabran ili nije dostupan.' ); ?></span></p>
			<p><button type="button" class="button" id="std-select-pdf">Odaberi PDF</button>
			<button type="button" class="button" id="std-remove-pdf">Ukloni PDF</button></p>
		</fieldset>
		</fieldset>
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
		$module_type = self::module_type( $post_id );
		$type_valid = true;
		if ( isset( $_POST['std_module_type'] ) ) {
			$submitted_type = is_string( $_POST['std_module_type'] ) ? wp_unslash( $_POST['std_module_type'] ) : '';
			if ( in_array( $submitted_type, array( 'educational', 'support' ), true ) ) {
				$module_type = $submitted_type;
				update_post_meta( $post_id, self::MODULE_TYPE, $module_type );
			} else {
				$type_valid = false;
				$errors[] = 'Tip modula nije važeći.';
			}
		}
		if ( isset( $_POST['std_description'] ) ) {
			if ( is_string( $_POST['std_description'] ) ) {
				update_post_meta( $post_id, self::DESCRIPTION, wp_slash( sanitize_textarea_field( wp_unslash( $_POST['std_description'] ) ) ) );
			} else {
				$errors[] = 'Kratak opis nije važeći.';
			}
		}
		if ( $type_valid && 'educational' === $module_type ) {
			if ( isset( $_POST['std_video'] ) ) {
				$video = is_string( $_POST['std_video'] ) ? trim( wp_unslash( $_POST['std_video'] ) ) : null;
				if ( null !== $video && self::valid_video( $video ) ) {
					update_post_meta( $post_id, self::VIDEO, wp_slash( esc_url_raw( $video, array( 'https' ) ) ) );
				} else {
					$errors[] = 'Video URL nije važeći. Koristite podržanu YouTube adresu.';
				}
			}
			$source = isset( $_POST['std_video_source'] ) && is_string( $_POST['std_video_source'] ) ? wp_unslash( $_POST['std_video_source'] ) : null;
			$attachment = isset( $_POST['std_video_attachment'] ) && is_string( $_POST['std_video_attachment'] ) ? wp_unslash( $_POST['std_video_attachment'] ) : null;
			$source_valid = null === $source || in_array( $source, array( 'youtube', 'media' ), true );
			$existing_attachment = get_post_meta( $post_id, self::VIDEO_ATTACHMENT, true );
			$attachment_valid = null === $attachment || '' === $attachment ||
				( preg_match( '/^[1-9][0-9]{0,18}$/D', $attachment ) && (string) (int) $attachment === $attachment &&
					( (string) $existing_attachment === $attachment || self::attachment_video( $attachment ) ) );
			if ( isset( $_POST['std_video_source'] ) && ( null === $source || ! $source_valid ) ) {
				$errors[] = 'Izvor videa nije važeći.';
			} elseif ( isset( $_POST['std_video_attachment'] ) && ( null === $attachment || ! $attachment_valid ) ) {
				$errors[] = 'Odabrani video nije dostupan ili nije podržan. Odaberite MP4, WebM ili Ogg video.';
			} else {
				if ( null !== $source ) {
					update_post_meta( $post_id, self::VIDEO_SOURCE, $source );
				}
				if ( null !== $attachment ) {
					update_post_meta( $post_id, self::VIDEO_ATTACHMENT, '' === $attachment ? '' : (int) $attachment );
				}
			}
			if ( isset( $_POST['std_pdf_attachment'] ) ) {
				$pdf_attachment = is_string( $_POST['std_pdf_attachment'] ) ? wp_unslash( $_POST['std_pdf_attachment'] ) : null;
				$existing_pdf = get_post_meta( $post_id, self::PDF_ATTACHMENT, true );
				if ( null !== $pdf_attachment && ( '' === $pdf_attachment ||
					( preg_match( '/^[1-9][0-9]{0,18}$/D', $pdf_attachment ) &&
						(string) (int) $pdf_attachment === $pdf_attachment &&
						( (string) $existing_pdf === $pdf_attachment || self::attachment_pdf( $pdf_attachment ) ) ) ) ) {
					update_post_meta( $post_id, self::PDF_ATTACHMENT, '' === $pdf_attachment ? '' : (int) $pdf_attachment );
				} else {
					$errors[] = 'Odabrana PDF radna sveska nije dostupna ili nije važeća.';
				}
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
			$video = self::video_data( $post_id );
			echo esc_html( '' !== $video['url'] ? 'Dostupan' : 'Nedostaje' );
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
