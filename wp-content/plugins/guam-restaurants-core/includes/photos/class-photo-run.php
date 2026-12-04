<?php
/**
 * Restaurants → Photo run screen.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Photos;

use GuamRestaurants\Core\Content_Types;
use GuamRestaurants\Core\Restaurant_Meta;
use GuamRestaurants\Core\Security\Headers;
use GuamRestaurants\Core\Site\Cache;
use GuamRestaurants\Core\Site\Restaurant_View;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * A phone page for taking our own photos: it lists the restaurants that have
 * no photo of their own, nearest first, and each photo taken there becomes
 * the restaurant's featured image at once. We own these photos, so no
 * permission record or credit is needed. Only a reduced copy without camera
 * or location data is kept.
 */
final class Photo_Run {

	public const PAGE       = 'gr-photo-run';
	public const CAPABILITY = 'edit_others_posts';
	public const ACTION     = 'gr_photo_run';
	public const NOTICE     = 'gr_photo_run_error_';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Adds the submenu under Restaurants.
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . Content_Types::POST_TYPE,
			__( 'Photo run', 'guam-restaurants-core' ),
			__( 'Photo run', 'guam-restaurants-core' ),
			self::CAPABILITY,
			self::PAGE,
			array( self::class, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'allow_location' ) );
		}
	}

	/**
	 * The site's Permissions-Policy turns location off everywhere; this
	 * screen sorts by distance from the phone, so it may ask for it.
	 *
	 * @return void
	 */
	public static function allow_location(): void {
		if ( headers_sent() || ! Headers::enabled() ) {
			return;
		}
		header( 'Permissions-Policy: ' . str_replace( 'geolocation=()', 'geolocation=(self)', Headers::base( is_ssl() )['Permissions-Policy'] ) );
	}

	/**
	 * Screen URL.
	 *
	 * @param array<string, string> $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => Content_Types::POST_TYPE,
					'page'      => self::PAGE,
				),
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Published, not permanently closed restaurants with no photo of their
	 * own, by name.
	 *
	 * @return array<int, array{id: int, name: string, place: string, lat: float|null, lng: float|null}>
	 */
	public static function places(): array {
		$ids = array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Content_Types::POST_TYPE,
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'no_found_rows'  => true,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			)
		);
		Restaurant_View::prime( $ids );

		$out = array();
		foreach ( $ids as $id ) {
			if ( 'permanently_closed' === get_post_meta( $id, Restaurant_Meta::STATUS, true ) || Restaurant_View::photo_id( $id ) > 0 ) {
				continue;
			}
			$lat     = get_post_meta( $id, Restaurant_Meta::LATITUDE, true );
			$lng     = get_post_meta( $id, Restaurant_Meta::LONGITUDE, true );
			$village = get_the_terms( $id, Content_Types::TAX_VILLAGE );
			$out[]   = array(
				'id'    => $id,
				'name'  => get_the_title( $id ),
				'place' => implode( ' · ', array_filter( array( is_array( $village ) && $village ? $village[0]->name : '', (string) get_post_meta( $id, Restaurant_Meta::ADDRESS, true ) ) ) ),
				'lat'   => is_numeric( $lat ) ? (float) $lat : null,
				'lng'   => is_numeric( $lng ) ? (float) $lng : null,
			);
		}
		return $out;
	}

	/**
	 * Makes a reduced copy of an image without camera or location data and
	 * sets it as the restaurant's featured image.
	 *
	 * @param int    $restaurant_id Restaurant.
	 * @param string $path          Checked image file (deleted by PHP after the request when it is an upload).
	 * @return int|WP_Error Attachment ID.
	 */
	public static function add_photo( int $restaurant_id, string $path ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return new WP_Error( 'gr_photo_read', __( 'That image could not be read. Try a different photo.', 'guam-restaurants-core' ) );
		}
		$name = get_the_title( $restaurant_id );
		$dir  = wp_upload_dir();
		$editor->maybe_exif_rotate();
		$editor->resize( Photo_Submissions::MAX_EDGE, Photo_Submissions::MAX_EDGE, false );
		$editor->set_quality( Photo_Submissions::QUALITY );
		$saved = $editor->save( untrailingslashit( (string) $dir['path'] ) . '/' . sanitize_title( $name ) . '-' . strtolower( wp_generate_password( 8, false, false ) ) . '.jpg', 'image/jpeg' );
		if ( is_wp_error( $saved ) || ! Photo_Submissions::strip_metadata( (string) $saved['path'] ) ) {
			if ( ! is_wp_error( $saved ) ) {
				wp_delete_file( (string) $saved['path'] );
			}
			return new WP_Error( 'gr_photo_reduce', __( 'That image could not be processed. Try a different photo.', 'guam-restaurants-core' ) );
		}

		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $name,
				'post_status'    => 'inherit',
				'post_content'   => '',
			),
			(string) $saved['path'],
			$restaurant_id,
			true
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( (string) $saved['path'] );
			return $id;
		}
		add_filter( 'big_image_size_threshold', '__return_false' );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, (string) $saved['path'] ) );
		remove_filter( 'big_image_size_threshold', '__return_false' );
		update_post_meta( $id, '_wp_attachment_image_alt', $name );

		set_post_thumbnail( $restaurant_id, $id );
		Cache::flush();
		return (int) $id;
	}

	/**
	 * Handles a photo from the screen.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! current_user_can( self::CAPABILITY ) || ! current_user_can( 'upload_files' ) || Content_Types::POST_TYPE !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You cannot add photos to this restaurant.', 'guam-restaurants-core' ), 403 );
		}
		check_admin_referer( self::ACTION . '_' . $post_id );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File array: checked by is_uploaded_file() and Photo_Submissions::check_file().
		$file   = isset( $_FILES['photo'] ) && is_array( $_FILES['photo'] ) ? $_FILES['photo'] : array();
		$result = Photo_Submissions::check_file( $file );
		if ( true === $result && ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			$result = new WP_Error( 'gr_photo_file', __( 'Choose a photo to upload.', 'guam-restaurants-core' ) );
		}
		if ( true === $result ) {
			$result = self::add_photo( $post_id, (string) $file['tmp_name'] );
		}

		if ( is_wp_error( $result ) ) {
			set_transient( self::NOTICE . get_current_user_id(), get_the_title( $post_id ) . ': ' . $result->get_error_message(), MINUTE_IN_SECONDS );
			wp_safe_redirect( self::url() );
		} else {
			wp_safe_redirect( self::url( array( 'gr_added' => (string) $post_id ) ) );
		}
		exit;
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$added = isset( $_GET['gr_added'] ) ? absint( $_GET['gr_added'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Notice flag after the redirect.
		$error = (string) get_transient( self::NOTICE . get_current_user_id() );
		delete_transient( self::NOTICE . get_current_user_id() );
		$places = self::places();

		echo '<div class="wrap gr-run"><h1>' . esc_html__( 'Photo run', 'guam-restaurants-core' ) . '</h1>';
		if ( $added > 0 ) {
			echo '<div class="notice notice-success"><p>' . esc_html(
				/* translators: %s: restaurant name. */
				sprintf( __( 'Photo added to %s. It shows on the site now.', 'guam-restaurants-core' ), get_the_title( $added ) )
			) . ' <a href="' . esc_url( (string) get_permalink( $added ) ) . '">' . esc_html__( 'See it', 'guam-restaurants-core' ) . '</a></p></div>';
		} elseif ( '' !== $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %d: number of restaurants. */
				_n( '%d place has no photo of its own.', '%d places have no photo of their own.', count( $places ), 'guam-restaurants-core' ),
				count( $places )
			)
		) . ' ' . esc_html__( 'Take the photo from the street, with the sign in view and no faces up close. It becomes the restaurant\'s main photo straight away; replace it on the restaurant\'s edit screen.', 'guam-restaurants-core' ) . '</p>';
		echo '<p><button type="button" class="button" id="gr-run-locate" hidden>' . esc_html__( 'Sort by distance from me', 'guam-restaurants-core' ) . '</button> <span id="gr-run-status" aria-live="polite"></span></p>';

		echo '<ul class="gr-run__list" id="gr-run-list">';
		foreach ( $places as $item ) {
			$coords = null !== $item['lat'] && null !== $item['lng'];
			echo '<li class="gr-run__place"' . ( $coords ? ' data-lat="' . esc_attr( (string) $item['lat'] ) . '" data-lng="' . esc_attr( (string) $item['lng'] ) . '"' : '' ) . '>';
			echo '<p class="gr-run__name"><strong>' . esc_html( $item['name'] ) . '</strong> <span class="gr-run__distance"></span><br /><span class="description">' . esc_html( $item['place'] ) . '</span></p>';
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" /><input type="hidden" name="post_id" value="' . esc_attr( (string) $item['id'] ) . '" />';
			wp_nonce_field( self::ACTION . '_' . $item['id'] );
			echo '<label class="screen-reader-text" for="gr-run-photo-' . esc_attr( (string) $item['id'] ) . '">' . esc_html__( 'Photo', 'guam-restaurants-core' ) . '</label>';
			echo '<input type="file" name="photo" id="gr-run-photo-' . esc_attr( (string) $item['id'] ) . '" accept="image/jpeg,image/png,image/webp" required /> ';
			echo '<button type="submit" class="button button-primary">' . esc_html__( 'Upload', 'guam-restaurants-core' ) . '</button>';
			if ( $coords ) {
				echo ' <a class="button" href="' . esc_url( 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $item['lat'] . ',' . $item['lng'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Directions', 'guam-restaurants-core' ) . '</a>';
			}
			echo ' <a href="' . esc_url( (string) get_edit_post_link( $item['id'] ) ) . '">' . esc_html__( 'Edit', 'guam-restaurants-core' ) . '</a>';
			echo '</form></li>';
		}
		echo '</ul></div>';
		self::print_assets();
	}

	/**
	 * Small style and script: sorts the list by distance from the phone and
	 * sends a photo as soon as it is chosen.
	 *
	 * @return void
	 */
	private static function print_assets(): void {
		$text = array(
			'locating'  => __( 'Finding your location…', 'guam-restaurants-core' ),
			'sorted'    => __( 'Nearest first.', 'guam-restaurants-core' ),
			'denied'    => __( 'Location is off, so the list is by name.', 'guam-restaurants-core' ),
			'uploading' => __( 'Uploading…', 'guam-restaurants-core' ),
		);
		echo '<style>.gr-run__list{margin:0;max-width:40rem}.gr-run__place{background:#fff;border:1px solid #dcdcde;border-radius:4px;margin:0 0 .75rem;padding:.5rem .75rem}.gr-run__name{margin:0 0 .5rem}.gr-run__place input[type=file]{max-width:100%;margin-bottom:.5rem}.gr-run__distance{color:#50575e}</style>';
		wp_print_inline_script_tag(
			'(function(){var t=' . wp_json_encode( $text ) . ';var list=document.getElementById("gr-run-list"),btn=document.getElementById("gr-run-locate"),status=document.getElementById("gr-run-status");'
			. 'list.addEventListener("change",function(e){if(e.target.type==="file"&&e.target.files.length){var f=e.target.form;f.querySelector("button[type=submit]").disabled=true;f.insertAdjacentText("beforeend"," "+t.uploading);f.submit();}});'
			. 'if(!navigator.geolocation){return;}btn.hidden=false;'
			. 'function km(a,b,c,d){var r=Math.PI/180,x=Math.sin((c-a)*r/2),y=Math.sin((d-b)*r/2);return 12742*Math.asin(Math.sqrt(x*x+Math.cos(a*r)*Math.cos(c*r)*y*y));}'
			. 'function sort(p){var items=[].slice.call(list.children);items.forEach(function(li){li._d=li.dataset.lat?km(p.coords.latitude,p.coords.longitude,+li.dataset.lat,+li.dataset.lng):Infinity;var s=li.querySelector(".gr-run__distance");s.textContent=li._d===Infinity?"":(li._d<1?Math.round(li._d*1000)+" m":li._d.toFixed(1)+" km");});items.sort(function(a,b){return a._d-b._d;}).forEach(function(li){list.appendChild(li);});status.textContent=t.sorted;}'
			. 'function locate(){status.textContent=t.locating;navigator.geolocation.getCurrentPosition(sort,function(){status.textContent=t.denied;},{enableHighAccuracy:true,timeout:15000,maximumAge:60000});}'
			. 'btn.addEventListener("click",locate);locate();})();'
		);
	}
}
