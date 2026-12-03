<?php
/**
 * Street-level photos of a restaurant from Mapillary.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Photos;

use GuamRestaurants\Core\Translation\Languages;

defined( 'ABSPATH' ) || exit;

/**
 * A restaurant with no photo of its own and no picked Instagram or
 * Facebook post can show a street-level photo taken near it, from
 * Mapillary (Mapillary_Importer). The photo is a copy in our media
 * library, so it loads as fast as our own photos.
 *
 * Mapillary photos are CC BY-SA 4.0. Mapillary's terms ask sites that
 * serve copies to show the Mapillary logo and link to the photo's page,
 * so the credit has the logo, the photographer's user name and the
 * licence. The copy is resized and cropped, which the licence allows.
 */
final class Street_Photos {

	public const META     = '_gr_street_photo';
	public const CREDIT   = '_gr_street_credit';
	public const REJECTED = '_gr_street_rejected';

	public const LICENSE_URL = 'https://creativecommons.org/licenses/by-sa/4.0/';

	/**
	 * The restaurant's street photo, if it has one that still exists.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return array{id: int, credit: array<string, string>}|null credit: image_id, creator, captured_at, distance.
	 */
	public static function get( int $restaurant_id ): ?array {
		$id = (int) get_post_meta( $restaurant_id, self::META, true );
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return null;
		}
		$credit = get_post_meta( $id, self::CREDIT, true );
		return array(
			'id'     => $id,
			'credit' => array_map( 'strval', is_array( $credit ) ? $credit : array() ),
		);
	}

	/**
	 * Sets the restaurant's street photo. A photo it had before is deleted,
	 * since it is only our copy.
	 *
	 * @param int                   $restaurant_id Restaurant.
	 * @param int                   $attachment_id Attachment.
	 * @param array<string, string> $credit        Credit, see get().
	 * @return void
	 */
	public static function set( int $restaurant_id, int $attachment_id, array $credit ): void {
		$old = (int) get_post_meta( $restaurant_id, self::META, true );
		update_post_meta( $attachment_id, self::CREDIT, array_map( 'sanitize_text_field', $credit ) );
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', '' );
		update_post_meta( $restaurant_id, self::META, $attachment_id );
		if ( $old > 0 && $old !== $attachment_id ) {
			wp_delete_attachment( $old, true );
		}
	}

	/**
	 * Removes the restaurant's street photo and deletes our copy.
	 *
	 * @param int  $restaurant_id Restaurant.
	 * @param bool $reject        Remember the photo, so Mapillary_Importer does not pick it again.
	 * @return bool Whether it had one.
	 */
	public static function remove( int $restaurant_id, bool $reject = false ): bool {
		$current = self::get( $restaurant_id );
		if ( $reject && '' !== ( $current['credit']['image_id'] ?? '' ) ) {
			$rejected = array_unique( array_merge( self::rejected( $restaurant_id ), array( $current['credit']['image_id'] ) ) );
			update_post_meta( $restaurant_id, self::REJECTED, array_values( $rejected ) );
		}
		$old = (int) get_post_meta( $restaurant_id, self::META, true );
		delete_post_meta( $restaurant_id, self::META );
		if ( $old > 0 ) {
			wp_delete_attachment( $old, true );
		}
		return $old > 0;
	}

	/**
	 * Mapillary image ids an editor removed from this restaurant.
	 *
	 * @param int $restaurant_id Restaurant.
	 * @return string[]
	 */
	public static function rejected( int $restaurant_id ): array {
		$list = get_post_meta( $restaurant_id, self::REJECTED, true );
		return is_array( $list ) ? array_map( 'strval', $list ) : array();
	}

	/**
	 * Page of a photo on mapillary.com.
	 *
	 * @param string $image_id Mapillary image id.
	 * @return string
	 */
	public static function image_url( string $image_id ): string {
		return 'https://www.mapillary.com/app/?pKey=' . rawurlencode( $image_id );
	}

	/**
	 * The credit shown on the photo: Mapillary logo (linked to the photo's
	 * page), photographer and licence.
	 *
	 * @param array<string, string> $credit Credit.
	 * @return string HTML.
	 */
	public static function credit_html( array $credit ): string {
		$logo    = sprintf(
			'<img class="gr-media__logo" src="%1$s" alt="Mapillary" width="44" height="10" loading="lazy" decoding="async" />',
			esc_url( plugins_url( 'assets/site/mapillary-logo.svg', GUAM_RESTAURANTS_CORE_FILE ) )
		);
		$parts   = array( esc_html__( 'Street photo', 'guam-restaurants-core' ) );
		$parts[] = '' !== ( $credit['image_id'] ?? '' )
			? sprintf( '<a href="%1$s" rel="nofollow noopener">%2$s</a>', esc_url( self::image_url( $credit['image_id'] ) ), $logo )
			: $logo;
		// The photographer and licence stay as written on translated pages (licence attribution).
		if ( '' !== ( $credit['creator'] ?? '' ) ) {
			$parts[] = Languages::keep( esc_html( $credit['creator'] ) );
		}
		$parts[] = sprintf( '<a href="%1$s" rel="license nofollow noopener">%2$s</a>', esc_url( self::LICENSE_URL ), Languages::keep( 'CC BY-SA 4.0' ) );
		return '<span class="gr-media__credit">' . implode( ' <span aria-hidden="true">·</span> ', $parts ) . '</span>';
	}
}
