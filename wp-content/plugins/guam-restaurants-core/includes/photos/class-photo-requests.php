<?php
/**
 * Restaurants → Photo requests screen.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Photos;

use GuamRestaurants\Core\Content_Types;
use GuamRestaurants\Core\Restaurant_Meta;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Asking restaurant owners for photos. Lists the restaurants with no photo
 * of their own, with their contact links and a ready message, and keeps who
 * was asked and what they said. A photo an owner sends is added here with a
 * note of the permission (the same record as Website_Photo_Box), and becomes
 * the featured image.
 */
final class Photo_Requests {

	public const PAGE          = 'gr-photo-requests';
	public const CAPABILITY    = 'edit_others_posts';
	public const ACTION        = 'gr_photo_request';
	public const UPLOAD_ACTION = 'gr_photo_request_upload';
	public const PER_PAGE      = 25;
	public const NOTICE        = 'gr_photo_request_error_';

	public const STATUS_META  = '_gr_photo_request';
	public const NOTE_META    = '_gr_photo_request_note';
	public const UPDATED_META = '_gr_photo_request_updated';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::UPLOAD_ACTION, array( self::class, 'handle_upload' ) );
	}

	/**
	 * Request statuses; '' is a restaurant nobody has asked yet.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			''      => __( 'To ask', 'guam-restaurants-core' ),
			'asked' => __( 'Asked', 'guam-restaurants-core' ),
			'yes'   => __( 'Said yes', 'guam-restaurants-core' ),
			'no'    => __( 'Said no', 'guam-restaurants-core' ),
		);
	}

	/**
	 * Adds the submenu under Restaurants.
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Content_Types::POST_TYPE,
			__( 'Photo requests', 'guam-restaurants-core' ),
			__( 'Photo requests', 'guam-restaurants-core' ),
			self::CAPABILITY,
			self::PAGE,
			array( self::class, 'render' )
		);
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
	 * Restaurants with no photo of their own (Photo_Run::places()), by name.
	 *
	 * @param string $status A status key, or 'all'.
	 * @return int[]
	 */
	public static function restaurants( string $status = 'all' ): array {
		$ids = array_column( Photo_Run::places(), 'id' );
		if ( 'all' === $status ) {
			return $ids;
		}
		return array_values(
			array_filter(
				$ids,
				static function ( int $id ) use ( $status ): bool {
					return (string) get_post_meta( $id, self::STATUS_META, true ) === $status;
				}
			)
		);
	}

	/**
	 * The message to send, with the restaurant's name and page.
	 *
	 * @param int $id Restaurant.
	 * @return string
	 */
	public static function message( int $id ): string {
		return sprintf(
			/* translators: 1: restaurant name, 2: this site's name, 3: the restaurant's page on this site. */
			__( "Hafa adai! We list %1\$s on %2\$s, a free guide to places to eat on Guam: %3\$s\n\nYour listing has no photo yet. Could you send us 2 or 3 photos of your food or your place? Or reply \"yes\" and we will use photos from your website, Instagram or Facebook. We use them only to show your restaurant, and there is no charge.\n\nThank you!", 'guam-restaurants-core' ),
			(string) get_post_field( 'post_title', $id, 'raw' ),
			get_bloginfo( 'name' ),
			(string) get_permalink( $id )
		);
	}

	/**
	 * Saves a restaurant's request status and note.
	 *
	 * @param int    $id      Restaurant.
	 * @param string $status  One of statuses().
	 * @param string $note    Private note.
	 * @param int    $user_id Editor.
	 * @return bool
	 */
	public static function save( int $id, string $status, string $note, int $user_id ): bool {
		if ( Content_Types::POST_TYPE !== get_post_type( $id ) || ! array_key_exists( $status, self::statuses() ) || ! user_can( $user_id, self::CAPABILITY ) ) {
			return false;
		}
		if ( '' === $status ) {
			delete_post_meta( $id, self::STATUS_META );
		} else {
			update_post_meta( $id, self::STATUS_META, $status );
		}
		if ( '' === $note ) {
			delete_post_meta( $id, self::NOTE_META );
		} else {
			update_post_meta( $id, self::NOTE_META, $note );
		}
		update_post_meta(
			$id,
			self::UPDATED_META,
			array(
				'user' => $user_id,
				'time' => time(),
			)
		);
		return true;
	}

	/**
	 * Adds a photo the owner sent as the featured image, with the permission
	 * note, and marks the request as answered yes.
	 *
	 * @param int    $id      Restaurant.
	 * @param string $path    Checked image file.
	 * @param string $note    Who gave permission, how and when.
	 * @param int    $user_id Editor.
	 * @return int|WP_Error Attachment ID.
	 */
	public static function add_sent_photo( int $id, string $path, string $note, int $user_id ) {
		if ( '' === trim( $note ) ) {
			return new WP_Error( 'gr_photo_permission', __( 'Write down who gave permission, how and when.', 'guam-restaurants-core' ) );
		}
		$photo = Photo_Run::add_photo( $id, $path );
		if ( is_wp_error( $photo ) ) {
			return $photo;
		}
		update_post_meta(
			$photo,
			Website_Photo_Box::PERMISSION,
			array(
				'note'       => $note,
				'source_url' => '',
				'user_id'    => $user_id,
				'date'       => gmdate( 'Y-m-d' ),
			)
		);
		self::save( $id, 'yes', (string) get_post_meta( $id, self::NOTE_META, true ), $user_id );
		return $photo;
	}

	/**
	 * Handles a row's status form.
	 *
	 * @return void
	 */
	public static function handle(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You cannot update photo requests.', 'guam-restaurants-core' ), 403 );
		}
		$id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $id );
		$status = isset( $_POST['request_status'] ) ? sanitize_key( wp_unslash( $_POST['request_status'] ) ) : '';
		$note   = isset( $_POST['request_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['request_note'] ) ) : '';
		if ( ! self::save( $id, $status, $note, get_current_user_id() ) ) {
			set_transient( self::NOTICE . get_current_user_id(), __( 'That could not be saved.', 'guam-restaurants-core' ), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::back_url() . '#gr-request-' . $id );
		exit;
	}

	/**
	 * Handles a photo an owner sent.
	 *
	 * @return void
	 */
	public static function handle_upload(): void {
		$id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! current_user_can( self::CAPABILITY ) || ! current_user_can( 'upload_files' ) || Content_Types::POST_TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You cannot add photos to this restaurant.', 'guam-restaurants-core' ), 403 );
		}
		check_admin_referer( self::UPLOAD_ACTION . '_' . $id );
		$note = isset( $_POST['permission_note'] ) ? sanitize_text_field( wp_unslash( $_POST['permission_note'] ) ) : '';

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File array: checked by is_uploaded_file() and Photo_Submissions::check_file().
		$file   = isset( $_FILES['photo'] ) && is_array( $_FILES['photo'] ) ? $_FILES['photo'] : array();
		$result = Photo_Submissions::check_file( $file );
		if ( true === $result && ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			$result = new WP_Error( 'gr_photo_file', __( 'Choose a photo to upload.', 'guam-restaurants-core' ) );
		}
		if ( true === $result ) {
			$result = self::add_sent_photo( $id, (string) $file['tmp_name'], $note, get_current_user_id() );
		}
		if ( is_wp_error( $result ) ) {
			set_transient( self::NOTICE . get_current_user_id(), get_the_title( $id ) . ': ' . $result->get_error_message(), MINUTE_IN_SECONDS );
			wp_safe_redirect( self::back_url() . '#gr-request-' . $id );
		} else {
			wp_safe_redirect( add_query_arg( 'gr_added', (string) $id, self::back_url() ) );
		}
		exit;
	}

	/**
	 * The screen URL with the view and page the form was sent from.
	 *
	 * @return string
	 */
	private static function back_url(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called after check_admin_referer().
		return self::url(
			array(
				'view'  => isset( $_POST['view'] ) ? sanitize_key( wp_unslash( $_POST['view'] ) ) : '',
				'paged' => (string) ( isset( $_POST['paged'] ) ? max( 1, absint( $_POST['paged'] ) ) : 1 ),
			)
		);
		// phpcs:enable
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
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only view filters and a notice flag.
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$added = isset( $_GET['gr_added'] ) ? absint( $_GET['gr_added'] ) : 0;
		// phpcs:enable
		$statuses = self::statuses();
		if ( 'all' !== $view && ! isset( $statuses[ $view ] ) ) {
			$view = '';
		}
		$error = (string) get_transient( self::NOTICE . get_current_user_id() );
		delete_transient( self::NOTICE . get_current_user_id() );

		echo '<div class="wrap"><h1>' . esc_html__( 'Photo requests', 'guam-restaurants-core' ) . '</h1>';
		if ( $added > 0 ) {
			echo '<div class="notice notice-success"><p>' . esc_html(
				/* translators: %s: restaurant name. */
				sprintf( __( 'Photo added to %s. It shows on the site now.', 'guam-restaurants-core' ), get_the_title( $added ) )
			) . '</p></div>';
		} elseif ( '' !== $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Restaurants with no photo of their own. Send each one the message (copy it into Facebook, Instagram or a text, or use the email link), then set the status. When an owner sends photos, add one here with a note of the permission; it becomes the main photo and the restaurant leaves this list. When they say yes to using their website or Instagram photos, use "Photo from the restaurant\'s website" on the restaurant\'s edit screen.', 'guam-restaurants-core' ) . '</p>';

		$all    = self::restaurants();
		$counts = array_fill_keys( array_keys( $statuses ), 0 );
		foreach ( $all as $id ) {
			$current = (string) get_post_meta( $id, self::STATUS_META, true );
			++$counts[ isset( $counts[ $current ] ) ? $current : '' ];
		}
		$links = array();
		foreach ( $statuses + array( 'all' => __( 'All', 'guam-restaurants-core' ) ) as $key => $label ) {
			$links[] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( self::url( array( 'view' => (string) $key ) ) ),
				(string) $key === $view ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( 'all' === $key ? count( $all ) : $counts[ $key ] ) )
			);
		}
		echo '<ul class="subsubsub"><li>' . implode( ' | </li><li>', $links ) . '</li></ul><br class="clear" />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.

		$ids   = 'all' === $view ? $all : self::restaurants( $view );
		$total = count( $ids );
		$ids   = array_slice( $ids, ( $paged - 1 ) * self::PER_PAGE, self::PER_PAGE );

		echo '<table class="widefat striped" style="margin-top:1em"><thead><tr>';
		foreach ( array( __( 'Restaurant', 'guam-restaurants-core' ), __( 'Message', 'guam-restaurants-core' ), __( 'Status', 'guam-restaurants-core' ), __( 'Photo they sent', 'guam-restaurants-core' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( ! $ids ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No restaurants here.', 'guam-restaurants-core' ) . '</td></tr>';
		}
		foreach ( $ids as $id ) {
			self::render_row( $id, $view, $paged );
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				(string) paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
		wp_print_inline_script_tag(
			'document.addEventListener("click",function(e){var b=e.target.closest(".gr-request-copy");if(!b){return;}var t=document.getElementById(b.dataset.for);t.select();if(navigator.clipboard){navigator.clipboard.writeText(t.value);}else{document.execCommand("copy");}b.textContent=' . wp_json_encode( __( 'Copied', 'guam-restaurants-core' ) ) . ';});'
		);
	}

	/**
	 * One restaurant's row.
	 *
	 * @param int    $id    Restaurant.
	 * @param string $view  Current view.
	 * @param int    $paged Current page.
	 * @return void
	 */
	private static function render_row( int $id, string $view, int $paged ): void {
		$name     = (string) get_post_field( 'post_title', $id, 'raw' );
		$message  = self::message( $id );
		$phone    = (string) get_post_meta( $id, Restaurant_Meta::PHONE, true );
		$email    = (string) get_post_meta( $id, Restaurant_Meta::EMAIL, true );
		$website  = (string) get_post_meta( $id, Restaurant_Meta::WEBSITE, true );
		$villages = get_the_terms( $id, Content_Types::TAX_VILLAGE );
		$contacts = array_filter(
			array(
				__( 'Facebook', 'guam-restaurants-core' )  => (string) get_post_meta( $id, Restaurant_Meta::FACEBOOK, true ),
				__( 'Instagram', 'guam-restaurants-core' ) => (string) get_post_meta( $id, Restaurant_Meta::INSTAGRAM, true ),
				__( 'Website', 'guam-restaurants-core' )   => $website,
			)
		);
		$status   = (string) get_post_meta( $id, self::STATUS_META, true );
		$note     = (string) get_post_meta( $id, self::NOTE_META, true );
		$updated  = get_post_meta( $id, self::UPDATED_META, true );
		$hidden   = '<input type="hidden" name="post_id" value="' . esc_attr( (string) $id ) . '" /><input type="hidden" name="view" value="' . esc_attr( $view ) . '" /><input type="hidden" name="paged" value="' . esc_attr( (string) $paged ) . '" />';
		$field_id = 'gr-request-message-' . $id;

		echo '<tr id="gr-request-' . esc_attr( (string) $id ) . '"><td><strong><a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( $name ) . '</a></strong>';
		if ( is_array( $villages ) && $villages ) {
			echo '<br><span class="description">' . esc_html( html_entity_decode( $villages[0]->name ) ) . '</span>';
		}
		echo '<br>';
		foreach ( $contacts as $label => $url ) {
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a> ';
		}
		if ( '' !== $phone ) {
			echo '<a href="' . esc_url( 'tel:' . $phone ) . '">' . esc_html( $phone ) . '</a> ';
		}
		if ( '' !== $email ) {
			echo '<a href="' . esc_url(
				'mailto:' . $email . '?subject=' . rawurlencode(
				/* translators: %s: this site's name. */
					sprintf( __( 'Photos for your %s listing', 'guam-restaurants-core' ), get_bloginfo( 'name' ) )
				) . '&body=' . rawurlencode( $message )
			) . '">' . esc_html__( 'Email', 'guam-restaurants-core' ) . '</a>';
		}
		if ( ! $contacts && '' === $phone && '' === $email ) {
			echo '<span class="description">' . esc_html__( 'No contact on file.', 'guam-restaurants-core' ) . '</span> <a href="' . esc_url( 'https://www.google.com/search?q=' . rawurlencode( $name . ' Guam' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Web search', 'guam-restaurants-core' ) . '</a>';
		}
		echo '</td>';

		echo '<td><label class="screen-reader-text" for="' . esc_attr( $field_id ) . '">' . esc_html__( 'Message', 'guam-restaurants-core' ) . '</label><textarea id="' . esc_attr( $field_id ) . '" rows="5" cols="40">' . esc_textarea( $message ) . '</textarea><br><button type="button" class="button button-small gr-request-copy" data-for="' . esc_attr( $field_id ) . '">' . esc_html__( 'Copy', 'guam-restaurants-core' ) . '</button></td>';

		echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION . '_' . $id );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />' . $hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '<label class="screen-reader-text" for="gr-request-status-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Status', 'guam-restaurants-core' ) . '</label><select id="gr-request-status-' . esc_attr( (string) $id ) . '" name="request_status">';
		foreach ( self::statuses() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><br><label class="screen-reader-text" for="gr-request-note-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Note', 'guam-restaurants-core' ) . '</label>';
		echo '<textarea id="gr-request-note-' . esc_attr( (string) $id ) . '" name="request_note" rows="2" cols="24" placeholder="' . esc_attr__( 'Note (only editors see this)', 'guam-restaurants-core' ) . '">' . esc_textarea( $note ) . '</textarea><br>';
		submit_button( __( 'Save', 'guam-restaurants-core' ), 'secondary small', 'submit', false );
		if ( is_array( $updated ) && ! empty( $updated['time'] ) ) {
			echo '<br><span class="description">' . esc_html(
				/* translators: %s: date. */
				sprintf( __( 'Updated %s', 'guam-restaurants-core' ), wp_date( (string) get_option( 'date_format' ), (int) $updated['time'] ) )
			) . '</span>';
		}
		echo '</form></td>';

		echo '<td><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::UPLOAD_ACTION . '_' . $id );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::UPLOAD_ACTION ) . '" />' . $hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		echo '<label class="screen-reader-text" for="gr-request-photo-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Photo', 'guam-restaurants-core' ) . '</label><input type="file" id="gr-request-photo-' . esc_attr( (string) $id ) . '" name="photo" accept="image/jpeg,image/png,image/webp" required /><br>';
		echo '<label for="gr-request-permission-' . esc_attr( (string) $id ) . '">' . esc_html__( 'Who said yes, how and when', 'guam-restaurants-core' ) . '</label><br><input type="text" class="widefat" id="gr-request-permission-' . esc_attr( (string) $id ) . '" name="permission_note" required placeholder="' . esc_attr__( 'e.g. Owner Maria, Facebook message, 5 Dec', 'guam-restaurants-core' ) . '" /><br>';
		submit_button( __( 'Add as main photo', 'guam-restaurants-core' ), 'secondary small', 'submit', false );
		echo '</form></td></tr>';
	}
}
