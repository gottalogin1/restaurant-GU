<?php
/**
 * The restaurant's own Instagram and Facebook posts, embedded.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Photos;

use GuamRestaurants\Core\Content_Types;
use GuamRestaurants\Core\Restaurant_Meta;
use GuamRestaurants\Core\Site\Assets;
use GuamRestaurants\Core\Site\Restaurant_View;

defined( 'ABSPATH' ) || exit;

/**
 * Shows posts from the restaurant's own Instagram and Facebook accounts
 * with the networks' own embed frames, so the photos stay on those
 * accounts and nothing is copied to this site. The frames need no Meta
 * app, token or review: the oEmbed API does (business verification and
 * App Review since November 2025), so it is not used.
 *
 * Sources, in order:
 *
 * - Posts an editor picked (`gr_social_posts`, up to MAX_POSTS links). The
 *   first one is the photo at the top of the page when the restaurant has
 *   no photo of its own.
 * - The Facebook page feed (Facebook's Page Plugin) when the listing has a
 *   Facebook page (`gr_facebook`, from Foursquare or an editor), unless an
 *   editor turned it off. Nobody checked that the link is right, so it
 *   shows only in the Photos section, never at the top.
 *
 * Instagram has no embed for a whole profile without a Meta app, so an
 * Instagram profile alone shows nothing here; an editor picks posts from it.
 * The frames load after the page, only when they come near the screen
 * (assets/site/social.js), so they do not slow the first view. List cards
 * and maps never show them.
 */
final class Social_Embeds {

	public const POSTS   = 'gr_social_posts';
	public const NO_FEED = 'gr_hide_facebook_feed';

	public const MAX_POSTS = 3;

	/**
	 * Hosts the frames load from (Security\Headers allows them in frame-src).
	 */
	public const FRAME_HOSTS = array( 'https://www.instagram.com', 'https://www.facebook.com' );

	private const NONCE_ACTION  = 'gr_social_embeds';
	private const NONCE_FIELD   = 'gr_social_embeds_nonce';
	private const NOTICE        = 'gr_social_embeds_notice_';
	private const REMOVE_STREET = 'gr_remove_street_photo';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_' . Content_Types::POST_TYPE, array( self::class, 'add_box' ) );
		add_action( 'save_post_' . Content_Types::POST_TYPE, array( self::class, 'save_box' ), 30 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * A post link in its standard form, or null when it is not a single
	 * Instagram or Facebook post, reel or video. Tracking parameters and
	 * mobile hosts are dropped.
	 *
	 * @param string $url Link as pasted.
	 * @return array{network: string, kind: string, url: string}|null kind is post or video.
	 */
	public static function parse_post( string $url ): ?array {
		$url = trim( $url );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url;
		}
		$parts   = wp_parse_url( $url );
		$network = is_array( $parts ) ? Restaurant_Meta::social_network( $url ) : null;
		$path    = '/' . trim( (string) ( $parts['path'] ?? '' ), '/' ) . '/';
		parse_str( (string) ( $parts['query'] ?? '' ), $query );

		if ( 'instagram' === $network ) {
			// Share links can carry the account name first: /name/p/CODE/.
			if ( preg_match( '#/(p|reel|reels|tv)/([A-Za-z0-9_-]{5,40})/$#', $path, $m ) ) {
				$type = 'p' === $m[1] ? 'p' : ( 'tv' === $m[1] ? 'tv' : 'reel' );
				return array(
					'network' => 'instagram',
					'kind'    => 'p' === $type ? 'post' : 'video',
					'url'     => "https://www.instagram.com/{$type}/{$m[2]}/",
				);
			}
			return null;
		}

		if ( 'facebook' === $network ) {
			$video = (bool) preg_match( '#/(videos|reel|watch|share/v|share/r)/#', $path );
			$post  = $video || preg_match( '#/(posts|photos|photo|photo\.php|permalink\.php|story\.php|share/p|groups/[^/]+/permalink)/#', $path );
			if ( ! $post || ( '/watch/' === $path && empty( $query['v'] ) ) ) {
				return null;
			}
			$keep = array_intersect_key( (array) $query, array_flip( array( 'fbid', 'story_fbid', 'id', 'v', 'set' ) ) );
			$keep = array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $keep ) ), 'strlen' );
			return array(
				'network' => 'facebook',
				'kind'    => $video ? 'video' : 'post',
				'url'     => add_query_arg( array_map( 'rawurlencode', $keep ), 'https://www.facebook.com' . untrailingslashit( $path ) . ( preg_match( '#\.php/$#', $path ) ? '' : '/' ) ),
			);
		}
		return null;
	}

	/**
	 * Sanitizes the picked posts: one standard link per line, no repeats,
	 * at most MAX_POSTS. Anything that is not a post link is dropped.
	 *
	 * @param mixed $value Lines or a list.
	 * @return string
	 */
	public static function sanitize_posts( $value ): string {
		$lines = is_array( $value ) ? $value : preg_split( '/[\r\n]+/', (string) $value );
		$urls  = array();
		foreach ( (array) $lines as $line ) {
			$post = self::parse_post( (string) $line );
			if ( null !== $post && ! in_array( $post['url'], $urls, true ) ) {
				$urls[] = $post['url'];
			}
		}
		return implode( "\n", array_slice( $urls, 0, self::MAX_POSTS ) );
	}

	/**
	 * The restaurant's embeds: picked posts first, then the Facebook page feed.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return array<int, array{network: string, kind: string, url: string, src: string}> kind is post, video or page.
	 */
	public static function items( int $restaurant_id ): array {
		$items = array();
		foreach ( preg_split( '/\n/', (string) get_post_meta( $restaurant_id, self::POSTS, true ) ) as $line ) {
			$post = self::parse_post( (string) $line );
			if ( null !== $post ) {
				$items[] = $post + array( 'src' => self::src( $post ) );
			}
		}
		$page = (string) get_post_meta( $restaurant_id, Restaurant_Meta::FACEBOOK, true );
		if ( '' !== $page && ! get_post_meta( $restaurant_id, self::NO_FEED, true ) && null === self::parse_post( $page ) ) {
			$feed    = array(
				'network' => 'facebook',
				'kind'    => 'page',
				'url'     => $page,
			);
			$items[] = $feed + array( 'src' => self::src( $feed ) );
		}
		return $items;
	}

	/**
	 * The post shown at the top of the page: the first picked post, when
	 * the restaurant has no photo of its own.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return array{network: string, kind: string, url: string, src: string}|null
	 */
	public static function hero_item( int $restaurant_id ): ?array {
		if ( Restaurant_View::photo_id( $restaurant_id ) > 0 ) {
			return null;
		}
		$items = self::items( $restaurant_id );
		return $items && 'page' !== $items[0]['kind'] ? $items[0] : null;
	}

	/**
	 * Embeds for the Photos section: all but the one at the top of the page.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return array<int, array{network: string, kind: string, url: string, src: string}>
	 */
	public static function more_items( int $restaurant_id ): array {
		$items = self::items( $restaurant_id );
		return null === self::hero_item( $restaurant_id ) ? $items : array_slice( $items, 1 );
	}

	/**
	 * Frame address of an embed. Facebook frames take a width, which
	 * social.js sets to the box width when it loads them.
	 *
	 * @param array{network: string, kind: string, url: string} $item Embed.
	 * @return string
	 */
	public static function src( array $item ): string {
		if ( 'instagram' === $item['network'] ) {
			return $item['url'] . 'embed/';
		}
		if ( 'page' === $item['kind'] ) {
			return add_query_arg(
				array(
					'href'                  => rawurlencode( $item['url'] ),
					'tabs'                  => 'timeline',
					'width'                 => 500,
					'height'                => 640,
					'small_header'          => 'true',
					'adapt_container_width' => 'true',
					'hide_cover'            => 'false',
					'show_facepile'         => 'false',
				),
				'https://www.facebook.com/plugins/page.php'
			);
		}
		return add_query_arg(
			array(
				'href'      => rawurlencode( $item['url'] ),
				'show_text' => 'false',
				'width'     => 500,
			),
			'https://www.facebook.com/plugins/' . ( 'video' === $item['kind'] ? 'video' : 'post' ) . '.php'
		);
	}

	/**
	 * The embed box. The frame is added by social.js; without scripts the
	 * box shows only the link to the post.
	 *
	 * @param array{network: string, kind: string, url: string, src: string} $item          Embed.
	 * @param int                                                            $restaurant_id Restaurant.
	 * @param string                                                         $css_class     Extra classes.
	 * @return string
	 */
	public static function frame( array $item, int $restaurant_id, string $css_class = '' ): string {
		Assets::enqueue( 'social' );
		$instagram = 'instagram' === $item['network'];
		$name      = wp_strip_all_tags( get_the_title( $restaurant_id ) );
		if ( 'page' === $item['kind'] ) {
			/* translators: %s: restaurant name. */
			$title = sprintf( __( 'Facebook page of %s', 'guam-restaurants-core' ), $name );
			$link  = __( 'See their Facebook page', 'guam-restaurants-core' );
		} else {
			/* translators: %s: restaurant name. */
			$title = sprintf( $instagram ? __( 'Instagram post by %s', 'guam-restaurants-core' ) : __( 'Facebook post by %s', 'guam-restaurants-core' ), $name );
			$link  = $instagram ? __( 'See this post on Instagram', 'guam-restaurants-core' ) : __( 'See this post on Facebook', 'guam-restaurants-core' );
		}
		return sprintf(
			'<div class="%1$s" data-gr-embed="%2$s" data-gr-embed-title="%3$s"><a class="gr-embed__link" href="%4$s" rel="noopener nofollow">%5$s</a></div>',
			esc_attr( trim( 'gr-embed gr-embed--' . $item['network'] . ' gr-embed--' . $item['kind'] . ' ' . $css_class ) ),
			esc_url( $item['src'] ),
			esc_attr( $title ),
			esc_url( $item['url'] ),
			esc_html( $link )
		);
	}

	/**
	 * Adds the box to the restaurant edit screen.
	 *
	 * @return void
	 */
	public static function add_box(): void {
		add_meta_box( 'gr-social-embeds', __( 'Instagram, Facebook and street photos', 'guam-restaurants-core' ), array( self::class, 'render_box' ), Content_Types::POST_TYPE, 'normal', 'low' );
	}

	/**
	 * Renders the box.
	 *
	 * @param \WP_Post $post Restaurant.
	 * @return void
	 */
	public static function render_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<p class="description">' . esc_html__( 'Posts from the restaurant\'s own accounts show on its page in Instagram\'s and Facebook\'s own frames. The photos stay on those accounts. Uploaded photos and website photos with permission come first.', 'guam-restaurants-core' ) . '</p>';
		foreach ( array(
			Restaurant_Meta::INSTAGRAM => __( 'Instagram profile', 'guam-restaurants-core' ),
			Restaurant_Meta::FACEBOOK  => __( 'Facebook page', 'guam-restaurants-core' ),
		) as $key => $label ) {
			$value = (string) get_post_meta( $post->ID, $key, true );
			printf(
				'<p><label for="%1$s"><strong>%2$s</strong></label><br /><input type="url" class="widefat" id="%1$s" name="%1$s" value="%3$s" placeholder="https://" />%4$s</p>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $value ),
				'' !== $value ? ' <a href="' . esc_url( $value ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open it to pick posts', 'guam-restaurants-core' ) . '</a>' : ''
			);
		}
		printf(
			'<p><label for="%1$s"><strong>%2$s</strong></label><br /><textarea class="widefat" rows="3" id="%1$s" name="%1$s" placeholder="https://www.instagram.com/p/...">%3$s</textarea><span class="description">%4$s</span></p>',
			esc_attr( self::POSTS ),
			/* translators: %d: maximum number of posts. */
			esc_html( sprintf( __( 'Posts to show, one link per line (up to %d)', 'guam-restaurants-core' ), self::MAX_POSTS ) ),
			esc_textarea( (string) get_post_meta( $post->ID, self::POSTS, true ) ),
			esc_html__( 'Open a post, then copy its address (or use Share, Copy link). Pick photos of the food or the place. The first post is the photo at the top of the page when the restaurant has no photo of its own.', 'guam-restaurants-core' )
		);
		printf(
			'<p><label><input type="checkbox" name="%1$s" value="1"%2$s /> %3$s</label></p>',
			esc_attr( self::NO_FEED ),
			checked( (bool) get_post_meta( $post->ID, self::NO_FEED, true ), true, false ),
			esc_html__( 'Do not show the Facebook page feed (for example when the page is not this restaurant\'s)', 'guam-restaurants-core' )
		);
		$street = Street_Photos::get( $post->ID );
		if ( null !== $street ) {
			printf(
				'<p><strong>%1$s</strong></p><p>%2$s</p><p><label><input type="checkbox" name="%3$s" value="1" /> %4$s</label></p>',
				esc_html__( 'Street photo from Mapillary', 'guam-restaurants-core' ),
				wp_get_attachment_image( $street['id'], 'medium' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes the tag.
				esc_attr( self::REMOVE_STREET ),
				esc_html__( 'Remove this street photo (it does not show the restaurant). It will not be picked again.', 'guam-restaurants-core' )
			);
		}
	}

	/**
	 * Saves the box.
	 *
	 * @param int $post_id Restaurant.
	 * @return void
	 */
	public static function save_box( int $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ), self::NONCE_ACTION )
			|| ! current_user_can( 'edit_post', $post_id ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$ignored = array();
		foreach ( array( Restaurant_Meta::INSTAGRAM, Restaurant_Meta::FACEBOOK ) as $key ) {
			$raw   = isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : '';
			$clean = Restaurant_Meta::sanitize_social_url( $raw );
			if ( '' !== $raw && '' === $clean ) {
				$ignored[] = $raw;
				continue;
			}
			update_post_meta( $post_id, $key, $clean );
		}
		$raw   = isset( $_POST[ self::POSTS ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ self::POSTS ] ) ) : '';
		$clean = self::sanitize_posts( $raw );
		foreach ( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $raw ) ) ) as $line ) {
			if ( null === self::parse_post( $line ) ) {
				$ignored[] = $line;
			}
		}
		update_post_meta( $post_id, self::POSTS, $clean );
		update_post_meta( $post_id, self::NO_FEED, ! empty( $_POST[ self::NO_FEED ] ) );
		if ( ! empty( $_POST[ self::REMOVE_STREET ] ) ) {
			Street_Photos::remove( $post_id, true );
		}
		if ( $ignored ) {
			set_transient( self::NOTICE . get_current_user_id(), __( 'These links were not saved because they are not an Instagram or Facebook profile or post:', 'guam-restaurants-core' ) . ' ' . implode( ', ', $ignored ), 60 );
		}
	}

	/**
	 * Shows the links that were not saved.
	 *
	 * @return void
	 */
	public static function notice(): void {
		$message = get_transient( self::NOTICE . get_current_user_id() );
		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}
		delete_transient( self::NOTICE . get_current_user_id() );
		printf( '<div class="notice notice-warning is-dismissible"><p>%s</p></div>', esc_html( $message ) );
	}
}
