<?php
/**
 * Picks a street-level photo of each restaurant from Mapillary.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Photos;

use GuamRestaurants\Core\Database\Ingestion_Runs;
use GuamRestaurants\Core\Http\Request_Failed;
use GuamRestaurants\Core\Http\Retrying_Client;
use GuamRestaurants\Core\Site\Restaurant_View;

defined( 'ABSPATH' ) || exit;

/**
 * For each restaurant with coordinates, asks Mapillary's image search
 * (graph.mapillary.com, free with a client token) for photos taken within
 * RADIUS metres, keeps the flat (not 360°) photos whose camera points at
 * the restaurant, and downloads the best one: near, facing the place, and
 * recent. A restaurant that already has a street photo is left alone
 * unless refresh is on, so running it again changes nothing.
 *
 * Restaurants with a photo of their own are skipped (they never show the
 * street photo), unless `all` is on. Photos an editor removed are not
 * picked again (Street_Photos::REJECTED).
 */
final class Mapillary_Importer {

	public const SOURCE    = 'mapillary';
	public const API       = 'https://graph.mapillary.com/images';
	public const RADIUS    = 60;
	public const NEAR      = 8;
	public const MAX_ANGLE = 45;
	public const TIMEOUT   = 30;
	public const RETRIES   = 2;
	public const FIELDS    = 'id,computed_geometry,geometry,computed_compass_angle,compass_angle,captured_at,creator,is_pano,camera_type,thumb_2048_url,thumb_1024_url';

	/**
	 * Mapillary client token.
	 *
	 * @var string
	 */
	private string $token;

	/**
	 * HTTP client.
	 *
	 * @var Retrying_Client
	 */
	private Retrying_Client $client;

	/**
	 * Seconds to wait between searches.
	 *
	 * @var int
	 */
	private int $delay;

	/**
	 * Sleep function.
	 *
	 * @var callable
	 */
	private $sleeper;

	/**
	 * Constructor.
	 *
	 * @param string               $token   Mapillary client token (GUAM_RESTAURANTS_MAPILLARY_TOKEN).
	 * @param Retrying_Client|null $client  HTTP client.
	 * @param int                  $delay   Seconds between searches.
	 * @param callable|null        $sleeper Defaults to sleep().
	 */
	public function __construct( string $token, ?Retrying_Client $client = null, int $delay = 1, ?callable $sleeper = null ) {
		$this->token   = $token;
		$this->client  = $client ?? new Retrying_Client( null, null, array( 429 ), 60, self::RETRIES );
		$this->delay   = max( 0, $delay );
		$this->sleeper = $sleeper ?? 'sleep';
	}

	/**
	 * Runs over some restaurants.
	 *
	 * @param int[] $restaurant_ids Restaurants.
	 * @param bool  $refresh        Search again for restaurants that have a street photo.
	 * @param bool  $dry_run        Search, but download and save nothing.
	 * @param bool  $all            Include restaurants that have a photo of their own.
	 * @return array{counts: array<string, int>, none: int, rows: array<int, array<string, string>>, errors: string[], run_id: int}
	 */
	public function run( array $restaurant_ids, bool $refresh = false, bool $dry_run = false, bool $all = false ): array {
		$counts = array(
			'created'   => 0,
			'updated'   => 0,
			'unchanged' => 0,
			'failed'    => 0,
		);
		$none   = 0;
		$rows   = array();
		$errors = array();
		$run_id = $dry_run ? 0 : Ingestion_Runs::start( self::SOURCE );
		$first  = true;

		foreach ( $restaurant_ids as $id ) {
			$id  = (int) $id;
			$row = array(
				'id'   => (string) $id,
				'name' => wp_strip_all_tags( get_the_title( $id ) ),
			);

			$point = Restaurant_View::coordinates( $id );
			if ( null === $point ) {
				++$none;
				$rows[] = $row + array( 'action' => 'no coordinates' );
				continue;
			}
			if ( ! $all && Restaurant_View::photo_id( $id ) > 0 ) {
				++$counts['unchanged'];
				$rows[] = $row + array( 'action' => 'has its own photo' );
				continue;
			}
			$current = Street_Photos::get( $id );
			if ( null !== $current && ! $refresh ) {
				++$counts['unchanged'];
				$rows[] = $row + array( 'action' => 'unchanged' ) + self::columns( $current['credit'] );
				continue;
			}

			if ( ! $first ) {
				call_user_func( $this->sleeper, $this->delay );
			}
			$first = false;

			try {
				$pick = self::choose( $this->search( $point['lat'], $point['lng'] ), $point['lat'], $point['lng'], Street_Photos::rejected( $id ) );
			} catch ( Request_Failed $e ) {
				++$counts['failed'];
				$errors[] = "{$id}: " . $e->getMessage();
				$rows[]   = $row + array( 'action' => 'failed' );
				if ( preg_match( '/^HTTP (401|403)\b/', $e->getMessage() ) ) {
					// A refused token fails for every restaurant; stop instead of asking hundreds of times.
					$errors[] = __( 'Mapillary refused the token. Check GUAM_RESTAURANTS_MAPILLARY_TOKEN.', 'guam-restaurants-core' );
					break;
				}
				continue;
			}
			if ( null === $pick ) {
				++$none;
				$rows[] = $row + array( 'action' => 'none nearby' );
				continue;
			}

			$credit = array(
				'image_id'    => $pick['id'],
				'creator'     => $pick['creator'],
				'captured_at' => $pick['captured_at'],
				'distance'    => (string) $pick['distance'],
			);
			if ( null !== $current && ( $current['credit']['image_id'] ?? '' ) === $pick['id'] ) {
				++$counts['unchanged'];
				$rows[] = $row + array( 'action' => 'unchanged' ) + self::columns( $credit );
				continue;
			}

			$action = null === $current ? 'created' : 'updated';
			if ( ! $dry_run ) {
				$attachment = Photo_Download::fetch( $this->client, $pick['url'], $id, sanitize_title( $row['name'] ) . '-street' );
				if ( is_wp_error( $attachment ) ) {
					++$counts['failed'];
					$errors[] = "{$id}: " . $attachment->get_error_message();
					$rows[]   = $row + array( 'action' => 'failed' );
					continue;
				}
				Street_Photos::set( $id, $attachment, $credit );
			}
			++$counts[ $action ];
			$rows[] = $row + array( 'action' => $action ) + self::columns( $credit );
		}

		if ( $run_id ) {
			Ingestion_Runs::record_retries( $run_id, $this->client->attempt_log() );
			/* translators: %d: number of restaurants. */
			Ingestion_Runs::finish( $run_id, $counts, sprintf( _n( '%d restaurant has no street photo near it.', '%d restaurants have no street photo near them.', $none, 'guam-restaurants-core' ), $none ), $errors );
		}

		return array(
			'counts' => $counts,
			'none'   => $none,
			'rows'   => $rows,
			'errors' => $errors,
			'run_id' => $run_id,
		);
	}

	/**
	 * Photos taken in a box RADIUS metres around a point.
	 *
	 * The token goes in a header, not the address, so it never reaches a log.
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return array<int, mixed>
	 * @throws Request_Failed When Mapillary does not answer or refuses.
	 */
	private function search( float $lat, float $lng ): array {
		$url      = add_query_arg(
			array(
				'fields' => self::FIELDS,
				'bbox'   => self::bbox( $lat, $lng, self::RADIUS ),
				'limit'  => 100,
			),
			self::API
		);
		$response = $this->client->request(
			$url,
			array(
				'method'      => 'GET',
				'httpversion' => '1.1',
				'timeout'     => self::TIMEOUT,
				'user-agent'  => Photo_Download::user_agent(),
				'headers'     => array(
					'Accept'        => 'application/json',
					'Authorization' => 'OAuth ' . $this->token,
				),
			)
		);
		$data     = json_decode( $response['body'], true );
		return is_array( $data ) && is_array( $data['data'] ?? null ) ? $data['data'] : array();
	}

	/**
	 * Box around a point as Mapillary wants it: west,south,east,north.
	 *
	 * @param float $lat    Latitude.
	 * @param float $lng    Longitude.
	 * @param int   $meters Half the box side.
	 * @return string
	 */
	public static function bbox( float $lat, float $lng, int $meters ): string {
		$dlat = $meters / 111320;
		$dlng = $meters / ( 111320 * cos( deg2rad( $lat ) ) );
		return sprintf( '%.6f,%.6f,%.6f,%.6f', $lng - $dlng, $lat - $dlat, $lng + $dlng, $lat + $dlat );
	}

	/**
	 * The best photo of a place, or null when none faces it.
	 *
	 * A photo counts when it is flat (not 360°), within RADIUS metres, and
	 * its camera points within MAX_ANGLE degrees of the place (closer than
	 * NEAR metres, the direction does not matter). The best has the lowest
	 * score: distance, turn away from the place and age each add to it, and
	 * age counts most, since storefronts change.
	 *
	 * @param array<int, mixed> $images   Search results.
	 * @param float             $lat      Place latitude.
	 * @param float             $lng      Place longitude.
	 * @param string[]          $rejected Image ids an editor removed.
	 * @param int|null          $now      Unix time (tests).
	 * @return array{id: string, url: string, creator: string, captured_at: string, distance: int}|null
	 */
	public static function choose( array $images, float $lat, float $lng, array $rejected = array(), ?int $now = null ): ?array {
		$now   = $now ?? time();
		$best  = null;
		$score = INF;
		foreach ( $images as $image ) {
			if ( ! is_array( $image ) || ! empty( $image['is_pano'] ) || in_array( $image['camera_type'] ?? '', array( 'spherical', 'equirectangular' ), true ) ) {
				continue;
			}
			$id  = (string) ( $image['id'] ?? '' );
			$url = (string) ( $image['thumb_2048_url'] ?? $image['thumb_1024_url'] ?? '' );
			$at  = $image['computed_geometry']['coordinates'] ?? $image['geometry']['coordinates'] ?? null;
			if ( '' === $id || '' === $url || in_array( $id, $rejected, true ) || ! is_array( $at ) || ! isset( $at[0], $at[1] ) ) {
				continue;
			}
			$distance = self::distance( (float) $at[1], (float) $at[0], $lat, $lng );
			$angle    = $image['computed_compass_angle'] ?? $image['compass_angle'] ?? null;
			if ( $distance > self::RADIUS || ( $distance >= self::NEAR && ! is_numeric( $angle ) ) ) {
				continue;
			}
			$turn = $distance < self::NEAR ? 0.0 : self::turn( self::bearing( (float) $at[1], (float) $at[0], $lat, $lng ), (float) $angle );
			if ( $turn > self::MAX_ANGLE ) {
				continue;
			}
			$taken = is_numeric( $image['captured_at'] ?? null ) ? (int) floor( (float) $image['captured_at'] / 1000 ) : 0;
			$years = $taken > 0 ? max( 0, $now - $taken ) / YEAR_IN_SECONDS : 10;
			$value = $distance / self::RADIUS + $turn / self::MAX_ANGLE + min( 10, $years ) / 4;
			if ( $value < $score ) {
				$score = $value;
				$best  = array(
					'id'          => $id,
					'url'         => $url,
					'creator'     => (string) ( $image['creator']['username'] ?? '' ),
					'captured_at' => $taken > 0 ? gmdate( 'Y-m-d', $taken ) : '',
					'distance'    => (int) round( $distance ),
				);
			}
		}
		return $best;
	}

	/**
	 * Distance in metres between two points (haversine).
	 *
	 * @param float $lat1 Latitude.
	 * @param float $lng1 Longitude.
	 * @param float $lat2 Latitude.
	 * @param float $lng2 Longitude.
	 * @return float
	 */
	public static function distance( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
		$dlat = deg2rad( $lat2 - $lat1 );
		$dlng = deg2rad( $lng2 - $lng1 );
		$a    = sin( $dlat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $dlng / 2 ) ** 2;
		return 6371000 * 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) );
	}

	/**
	 * Compass bearing in degrees from the first point to the second.
	 *
	 * @param float $lat1 Latitude.
	 * @param float $lng1 Longitude.
	 * @param float $lat2 Latitude.
	 * @param float $lng2 Longitude.
	 * @return float 0 to 360, 0 is north.
	 */
	public static function bearing( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
		$dlng = deg2rad( $lng2 - $lng1 );
		$y    = sin( $dlng ) * cos( deg2rad( $lat2 ) );
		$x    = cos( deg2rad( $lat1 ) ) * sin( deg2rad( $lat2 ) ) - sin( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * cos( $dlng );
		return fmod( rad2deg( atan2( $y, $x ) ) + 360, 360 );
	}

	/**
	 * Smallest angle between two compass directions.
	 *
	 * @param float $a Degrees.
	 * @param float $b Degrees.
	 * @return float 0 to 180.
	 */
	public static function turn( float $a, float $b ): float {
		$diff = fmod( abs( $a - $b ), 360 );
		return $diff > 180 ? 360 - $diff : $diff;
	}

	/**
	 * Credit columns for the command's table.
	 *
	 * @param array<string, string> $credit Credit.
	 * @return array<string, string>
	 */
	private static function columns( array $credit ): array {
		return array(
			'image'    => $credit['image_id'] ?? '',
			'creator'  => $credit['creator'] ?? '',
			'taken'    => $credit['captured_at'] ?? '',
			'distance' => '' !== ( $credit['distance'] ?? '' ) ? $credit['distance'] . ' m' : '',
		);
	}
}
