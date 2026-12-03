<?php
/**
 * Plain facts about a restaurant, formatted for display.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Site;

use GuamRestaurants\Core\Awards\Repository as Awards;
use GuamRestaurants\Core\Content_Types;
use GuamRestaurants\Core\Monitoring\Queries;
use GuamRestaurants\Core\Owners\Owner_Content;
use GuamRestaurants\Core\Photos\Photo_Submissions;
use GuamRestaurants\Core\Photos\Social_Embeds;
use GuamRestaurants\Core\Photos\Street_Photos;
use GuamRestaurants\Core\Restaurant_Meta;
use GuamRestaurants\Core\Saved\View as Saved_View;
use GuamRestaurants\Core\Term_Meta;
use GuamRestaurants\Core\Translation\Languages;
use GuamRestaurants\Core\Vocabulary;

defined( 'ABSPATH' ) || exit;

/**
 * Formatting shared by cards, the restaurant page and the map. Every value
 * comes from our own stored facts (OSM, owners, editors); nothing from
 * Google or Yelp is read here.
 */
final class Restaurant_View {

	/**
	 * Terms of one taxonomy on a restaurant, from the object term cache.
	 *
	 * @param int    $restaurant_id Restaurant.
	 * @param string $taxonomy      Taxonomy.
	 * @return \WP_Term[]
	 */
	public static function terms( int $restaurant_id, string $taxonomy ): array {
		$terms = get_the_terms( $restaurant_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		if ( Content_Types::TAX_MALL === $taxonomy ) {
			// get_the_terms() does not pass through get_terms_args, so hide unverified malls here.
			$terms = array_filter(
				$terms,
				static function ( \WP_Term $term ): bool {
					return \GuamRestaurants\Core\Mall_Verification::is_verified( (int) $term->term_id ) || \GuamRestaurants\Core\Mall_Verification::can_see_unverified();
				}
			);
		}
		return array_values( $terms );
	}

	/**
	 * Term names joined with commas.
	 *
	 * @param int    $restaurant_id Restaurant.
	 * @param string $taxonomy      Taxonomy.
	 * @return string Plain text.
	 */
	public static function term_names( int $restaurant_id, string $taxonomy ): string {
		return implode( ', ', wp_list_pluck( self::terms( $restaurant_id, $taxonomy ), 'name' ) );
	}

	/**
	 * Term links joined with commas.
	 *
	 * @param int    $restaurant_id Restaurant.
	 * @param string $taxonomy      Taxonomy.
	 * @return string HTML.
	 */
	public static function term_links( int $restaurant_id, string $taxonomy ): string {
		$links = array();
		foreach ( self::terms( $restaurant_id, $taxonomy ) as $term ) {
			$url     = get_term_link( $term );
			$name    = self::is_place_taxonomy( $taxonomy ) ? Languages::keep( esc_html( $term->name ) ) : esc_html( $term->name );
			$links[] = is_wp_error( $url ) ? $name : sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), $name );
		}
		return implode( ', ', $links );
	}

	/**
	 * Whether a taxonomy holds place names (villages, malls), which keep
	 * their local spelling on translated pages.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	public static function is_place_taxonomy( string $taxonomy ): bool {
		return in_array( $taxonomy, array( Content_Types::TAX_VILLAGE, Content_Types::TAX_MALL ), true );
	}

	/**
	 * Village and mall names of a restaurant, escaped and kept in their local spelling.
	 *
	 * @param int    $restaurant_id Restaurant.
	 * @param string $first         Taxonomy listed first (village or mall).
	 * @return string HTML, or ''.
	 */
	public static function place_html( int $restaurant_id, string $first = Content_Types::TAX_VILLAGE ): string {
		$second = Content_Types::TAX_VILLAGE === $first ? Content_Types::TAX_MALL : Content_Types::TAX_VILLAGE;
		$names  = implode( ', ', array_filter( array( self::term_names( $restaurant_id, $first ), self::term_names( $restaurant_id, $second ) ) ) );
		return Languages::keep( esc_html( $names ) );
	}

	/**
	 * Price level term (the first, if several), or null.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return \WP_Term|null
	 */
	public static function price( int $restaurant_id ): ?\WP_Term {
		$terms = self::terms( $restaurant_id, Content_Types::TAX_PRICE );
		return $terms ? $terms[0] : null;
	}

	/**
	 * Price level as visible symbols plus an accessible description,
	 * for example "$$" read as "Price level 2 of 4".
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return string HTML, or '' without a price level.
	 */
	public static function price_html( int $restaurant_id ): string {
		$term = self::price( $restaurant_id );
		if ( null === $term ) {
			return '';
		}
		$rank  = (int) get_term_meta( (int) $term->term_id, Term_Meta::RANK, true );
		$label = $rank > 0
			/* translators: 1: price level, 2: highest level. */
			? sprintf( __( 'Price level %1$d of %2$d', 'guam-restaurants-core' ), $rank, 4 )
			: $term->name;
		return sprintf( '<span class="gr-price" aria-hidden="true">%1$s</span><span class="screen-reader-text">%2$s</span>', esc_html( $term->name ), esc_html( $label ) );
	}

	/**
	 * Street address.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return string Plain text.
	 */
	public static function address( int $restaurant_id ): string {
		return (string) get_post_meta( $restaurant_id, Restaurant_Meta::ADDRESS, true );
	}

	/**
	 * Coordinates, or null when not set (0 means unset; Guam is nowhere near 0,0).
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return array{lat: float, lng: float}|null
	 */
	public static function coordinates( int $restaurant_id ): ?array {
		$lat = get_post_meta( $restaurant_id, Restaurant_Meta::LATITUDE, true );
		$lng = get_post_meta( $restaurant_id, Restaurant_Meta::LONGITUDE, true );
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || ( 0.0 === (float) $lat && 0.0 === (float) $lng ) ) {
			return null;
		}
		return array(
			'lat' => (float) $lat,
			'lng' => (float) $lng,
		);
	}

	/**
	 * Phone number for display: "(671) 555-0123" from "+16715550123".
	 *
	 * @param string $e164 E.164 number.
	 * @return string
	 */
	public static function format_phone( string $e164 ): string {
		if ( 1 === preg_match( '/^\+1(\d{3})(\d{3})(\d{4})$/', $e164, $m ) ) {
			return sprintf( '(%1$s) %2$s-%3$s', $m[1], $m[2], $m[3] );
		}
		return $e164;
	}

	/**
	 * Host name of a website for display, without "www.".
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function website_label( string $url ): string {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return '' === $host ? $url : (string) preg_replace( '/^www\./', '', $host );
	}

	/**
	 * Status notice for anything but open or unknown, as a plain fact.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return string Plain text, or ''.
	 */
	public static function status_label( int $restaurant_id ): string {
		switch ( (string) get_post_meta( $restaurant_id, Restaurant_Meta::STATUS, true ) ) {
			case 'temporarily_closed':
				return __( 'Temporarily closed', 'guam-restaurants-core' );
			case 'permanently_closed':
				$closed = self::partial_date( (string) get_post_meta( $restaurant_id, Restaurant_Meta::CLOSED_ON, true ) );
				/* translators: %s: date, for example "March 2024". */
				return '' === $closed ? __( 'Closed', 'guam-restaurants-core' ) : sprintf( __( 'Closed in %s', 'guam-restaurants-core' ), $closed );
			default:
				return '';
		}
	}

	/**
	 * A YYYY, YYYY-MM or YYYY-MM-DD date in words.
	 *
	 * @param string $date Partial date.
	 * @return string
	 */
	public static function partial_date( string $date ): string {
		if ( 1 === preg_match( '/^\d{4}$/', $date ) ) {
			return $date;
		}
		if ( 1 === preg_match( '/^(\d{4})-(\d{2})$/', $date, $m ) ) {
			return wp_date( 'F Y', (int) gmmktime( 12, 0, 0, (int) $m[2], 1, (int) $m[1] ), new \DateTimeZone( 'UTC' ) );
		}
		if ( 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return wp_date( (string) get_option( 'date_format', 'F j, Y' ), (int) gmmktime( 12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] ), new \DateTimeZone( 'UTC' ) );
		}
		return '';
	}

	/**
	 * Opening hours by day, Monday first. Null when no hours are known.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return array{always_open: bool, days: array<string, string[]>, note: string}|null Day key => "11:00–21:00" ranges.
	 */
	public static function hours_by_day( int $restaurant_id ): ?array {
		$hours = get_post_meta( $restaurant_id, Restaurant_Meta::HOURS, true );
		if ( ! is_array( $hours ) || ( empty( $hours['weekly'] ) && empty( $hours['always_open'] ) ) ) {
			return null;
		}
		$days = array_fill_keys( Vocabulary::DAYS, array() );
		foreach ( (array) ( $hours['weekly'] ?? array() ) as $interval ) {
			$day = (string) ( $interval['day'] ?? '' );
			if ( isset( $days[ $day ] ) ) {
				$days[ $day ][] = self::time_label( (string) $interval['open'] ) . '–' . self::time_label( (string) $interval['close'] );
			}
		}
		return array(
			'always_open' => ! empty( $hours['always_open'] ),
			'days'        => $days,
			'note'        => (string) ( $hours['note'] ?? '' ),
		);
	}

	/**
	 * Where a restaurant's hours came from and when someone last checked
	 * them, as one sentence: "Hours confirmed by the owner on October 12,
	 * 2026." Only the owner and our editors date their check; hours from
	 * OpenStreetMap say so, without a date we do not have.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return string '' when no hours are known.
	 */
	public static function hours_checked( int $restaurant_id ): string {
		$hours = get_post_meta( $restaurant_id, Restaurant_Meta::HOURS, true );
		if ( ! is_array( $hours ) || ( empty( $hours['weekly'] ) && empty( $hours['always_open'] ) ) ) {
			return '';
		}
		$date = '';
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $hours['verified_on'] ?? '' ) ) ) {
			$day  = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $hours['verified_on'], Clock::zone() );
			$date = $day ? wp_date( (string) get_option( 'date_format', 'F j, Y' ), $day->getTimestamp(), Clock::zone() ) : '';
		}
		switch ( (string) ( $hours['source'] ?? '' ) ) {
			case 'owner':
				/* translators: %s: date. */
				return '' !== $date ? sprintf( __( 'Hours confirmed by the owner on %s.', 'guam-restaurants-core' ), $date ) : __( 'Hours from the owner.', 'guam-restaurants-core' );
			case 'manual':
				/* translators: %s: date. */
				return '' !== $date ? sprintf( __( 'Hours checked by our editors on %s.', 'guam-restaurants-core' ), $date ) : __( 'Hours added by our editors.', 'guam-restaurants-core' );
			case 'osm':
				return __( 'Hours from OpenStreetMap, not yet confirmed by the owner.', 'guam-restaurants-core' );
			default:
				return __( 'Hours not yet confirmed by the owner.', 'guam-restaurants-core' );
		}
	}

	/**
	 * Day names, Monday first.
	 *
	 * @return array<string, string>
	 */
	public static function day_names(): array {
		return array(
			'mo' => __( 'Monday', 'guam-restaurants-core' ),
			'tu' => __( 'Tuesday', 'guam-restaurants-core' ),
			'we' => __( 'Wednesday', 'guam-restaurants-core' ),
			'th' => __( 'Thursday', 'guam-restaurants-core' ),
			'fr' => __( 'Friday', 'guam-restaurants-core' ),
			'sa' => __( 'Saturday', 'guam-restaurants-core' ),
			'su' => __( 'Sunday', 'guam-restaurants-core' ),
		);
	}

	/**
	 * "13:30" as "1:30 PM" in the site's time format.
	 *
	 * @param string $time HH:MM.
	 * @return string
	 */
	public static function time_label( string $time ): string {
		if ( '24:00' === $time ) {
			$time = '00:00';
		}
		if ( 1 !== preg_match( '/^(\d{2}):(\d{2})$/', $time, $m ) ) {
			return $time;
		}
		return wp_date( (string) get_option( 'time_format', 'g:i a' ), (int) gmmktime( (int) $m[1], (int) $m[2], 0, 1, 1, 2024 ), new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Days a listing counts as new after we first record it.
	 */
	public const NEW_DAYS = 90;

	/**
	 * Cache group for the newest approved upload of each restaurant, kept
	 * for one request (prime() fills it for a whole list).
	 */
	public const UPLOADS_GROUP = 'guam_restaurants_uploads';

	/**
	 * Loads what card() reads for a list of restaurants in a few queries,
	 * instead of several queries per card: posts, post meta, terms, term
	 * meta, featured images, street photos and approved uploads.
	 *
	 * @param int[] $ids Restaurants.
	 * @return void
	 */
	public static function prime( array $ids ): void {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return;
		}
		_prime_post_caches( $ids, false, false );
		update_postmeta_cache( $ids );
		update_object_term_cache( $ids, Content_Types::POST_TYPE );

		$term_ids   = array();
		$taxonomies = get_object_taxonomies( Content_Types::POST_TYPE );
		foreach ( $ids as $id ) {
			foreach ( $taxonomies as $taxonomy ) {
				$terms = get_object_term_cache( $id, $taxonomy );
				if ( is_array( $terms ) ) {
					$term_ids = array_merge( $term_ids, wp_list_pluck( $terms, 'term_id' ) );
				}
			}
		}
		if ( $term_ids ) {
			update_termmeta_cache( array_unique( $term_ids ) );
		}

		$images = array();
		foreach ( $ids as $id ) {
			$images[] = (int) get_post_meta( $id, '_thumbnail_id', true );
			$images[] = (int) get_post_meta( $id, Street_Photos::META, true );
		}
		$images = array_filter( $images );
		if ( $images ) {
			_prime_post_caches( $images, false, true );
		}

		$uploads = Photo_Submissions::newest_approved( $ids );
		foreach ( $ids as $id ) {
			wp_cache_set( self::upload_key( $id ), $uploads[ $id ] ?? 0, self::UPLOADS_GROUP );
		}
	}

	/**
	 * Key of a restaurant's newest approved upload; a new key after any post or post meta change.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return string
	 */
	private static function upload_key( int $restaurant_id ): string {
		wp_cache_add_non_persistent_groups( self::UPLOADS_GROUP );
		return $restaurant_id . ':' . wp_cache_get_last_changed( 'posts' );
	}

	/**
	 * Photo for cards and the page top: the featured image, else the
	 * verified owner's first photo, else the newest approved upload.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return int Attachment ID, 0 for none.
	 */
	public static function photo_id( int $restaurant_id ): int {
		$featured = (int) get_post_thumbnail_id( $restaurant_id );
		if ( $featured > 0 ) {
			return $featured;
		}
		// Owner photos show only while the listing is claimed, as in Owner_Content::render_block().
		if ( (int) get_post_meta( $restaurant_id, Restaurant_Meta::CLAIMED_BY_USER_ID, true ) > 0 ) {
			$owner = Owner_Content::live_photos( Owner_Content::get( $restaurant_id )['photos'] );
			if ( $owner ) {
				return $owner[0];
			}
		}
		$found  = false;
		$upload = wp_cache_get( self::upload_key( $restaurant_id ), self::UPLOADS_GROUP, false, $found );
		if ( $found ) {
			return (int) $upload;
		}
		$uploads = Photo_Submissions::ids( Photo_Submissions::APPROVED, $restaurant_id, 1 );
		return $uploads ? $uploads[0] : 0;
	}

	/**
	 * Latest year the restaurant won an award, 0 for none.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return int
	 */
	public static function award_year( int $restaurant_id ): int {
		$years = (array) Cache::remember( 'award-years', array(), array( Awards::class, 'winner_years' ) );
		return (int) ( $years[ $restaurant_id ] ?? 0 );
	}

	/**
	 * Whether we first recorded the restaurant in the last NEW_DAYS days.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return bool
	 */
	public static function is_new( int $restaurant_id ): bool {
		$ids = (array) Cache::remember(
			'new-ids',
			array( self::NEW_DAYS ),
			static function (): array {
				return array_fill_keys( Queries::recent_opening_ids( self::NEW_DAYS ), true );
			},
			600
		);
		return isset( $ids[ $restaurant_id ] );
	}

	/**
	 * Award and New badges.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return string Empty when there are none.
	 */
	public static function badges( int $restaurant_id ): string {
		$badges = '';
		$year   = self::award_year( $restaurant_id );
		if ( $year > 0 ) {
			/* translators: %d: year. */
			$badges .= '<span class="gr-badge gr-badge--award">' . esc_html( sprintf( __( 'Award winner %d', 'guam-restaurants-core' ), $year ) ) . '</span>';
		}
		if ( '' === self::status_label( $restaurant_id ) && self::is_new( $restaurant_id ) ) {
			$badges .= '<span class="gr-badge gr-badge--new">' . esc_html__( 'New', 'guam-restaurants-core' ) . '</span>';
		}
		return '' === $badges ? '' : '<p class="gr-badges">' . $badges . '</p>';
	}

	/**
	 * The picture of a restaurant: its own photo; else, at the top of its
	 * page, the first Instagram or Facebook post an editor picked; else a
	 * street photo from Mapillary, credited; else a plain panel with an
	 * icon and the cuisine name. List cards never load embeds.
	 *
	 * @param int    $restaurant_id Restaurant.
	 * @param string $size          Image size.
	 * @param string $css_class     Wrapper class.
	 * @param bool   $embed         Whether a picked post may stand in for a photo (the restaurant page top).
	 * @return string
	 */
	public static function media( int $restaurant_id, string $size, string $css_class, bool $embed = false ): string {
		$photo = self::photo_id( $restaurant_id );
		if ( $photo > 0 ) {
			return '<div class="' . esc_attr( $css_class ) . '">' . self::image( $photo, $size ) . '</div>';
		}
		$post = $embed ? Social_Embeds::hero_item( $restaurant_id ) : null;
		if ( null !== $post ) {
			return Social_Embeds::frame( $post, $restaurant_id, $css_class . ' ' . $css_class . '--embed' );
		}
		$street = Street_Photos::get( $restaurant_id );
		if ( null !== $street ) {
			return sprintf(
				'<div class="%1$s %1$s--street">%2$s%3$s</div>',
				esc_attr( $css_class ),
				self::image( $street['id'], $size ),
				Street_Photos::credit_html( $street['credit'] )
			);
		}
		$cuisines = self::terms( $restaurant_id, Content_Types::TAX_CUISINE );
		$label    = $cuisines ? $cuisines[0]->name : __( 'Restaurant', 'guam-restaurants-core' );
		$hue      = $cuisines ? crc32( $cuisines[0]->slug ) % 360 : 190;
		return sprintf(
			'<div class="%1$s %1$s--empty" style="--gr-hue:%2$d" aria-hidden="true"><svg class="gr-media__icon" viewBox="0 0 24 24" width="32" height="32" focusable="false"><path d="M7 2v8a2 2 0 0 1-1.5 1.94V22h-2V11.94A2 2 0 0 1 2 10V2h1.5v6h1V2h1v6h1V2zm9.5 0C18.43 2 20 4.24 20 7c0 2.1-.9 3.9-2.5 4.66V22h-2V2z"/></svg><span>%3$s</span></div>',
			esc_attr( $css_class ),
			(int) $hue,
			esc_html( $label )
		);
	}

	/**
	 * A decorative image tag (the name next to it says what it shows).
	 *
	 * @param int    $attachment_id Attachment.
	 * @param string $size          Image size.
	 * @return string
	 */
	private static function image( int $attachment_id, string $size ): string {
		return wp_get_attachment_image(
			$attachment_id,
			$size,
			false,
			array(
				'loading' => 'lazy',
				'alt'     => '',
			)
		);
	}

	/**
	 * A result card.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @param int $heading_level Heading level of the name.
	 * @return string
	 */
	public static function card( int $restaurant_id, int $heading_level = 3 ): string {
		$heading_level = max( 2, min( 6, $heading_level ) );
		$meta          = array_filter(
			array(
				esc_html( self::term_names( $restaurant_id, Content_Types::TAX_CUISINE ) ),
				self::place_html( $restaurant_id ),
				self::price_html( $restaurant_id ),
			)
		);
		$hours         = Open_Hours::compact( $restaurant_id );
		$status        = self::status_label( $restaurant_id );

		return sprintf(
			'<article class="gr-card">%7$s%9$s<div class="gr-card__body">%8$s<h%1$d class="gr-card__name"><a href="%2$s">%3$s</a></h%1$d>%4$s%5$s%6$s</div></article>',
			$heading_level,
			esc_url( (string) get_permalink( $restaurant_id ) ),
			Languages::keep( esc_html( get_the_title( $restaurant_id ) ) ),
			$meta ? '<p class="gr-card__meta">' . implode( ' <span aria-hidden="true">·</span> ', $meta ) . '</p>' : '',
			'' !== self::address( $restaurant_id ) ? '<p class="gr-card__address">' . Languages::keep( esc_html( self::address( $restaurant_id ) ) ) . '</p>' : '',
			'' !== $status
				? '<p class="gr-card__status">' . esc_html( $status ) . '</p>'
				: ( '' !== $hours ? '<p class="gr-card__open" data-gr-hours="' . esc_attr( $hours ) . '"' . Special_Hours::attribute( $restaurant_id ) . '></p>' : '' ),
			self::media( $restaurant_id, 'medium_large', 'gr-card__media' ),
			self::badges( $restaurant_id ),
			Saved_View::heart( $restaurant_id )
		);
	}
}
