<?php
/**
 * WP-CLI command: `wp guam-restaurants street-photos`.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Cli;

use GuamRestaurants\Core\Config;
use GuamRestaurants\Core\Content_Types;
use GuamRestaurants\Core\Photos\Mapillary_Importer;
use GuamRestaurants\Core\Photos\Street_Photos;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Street-level photos from Mapillary.
 */
final class Photo_Commands {

	/**
	 * Registers the command.
	 *
	 * @return void
	 */
	public static function register(): void {
		WP_CLI::add_command( 'guam-restaurants street-photos', array( self::class, 'street_photos' ) );
	}

	/**
	 * Gives each restaurant that has no photo of its own a street-level
	 * photo taken near it, from Mapillary (CC BY-SA 4.0, shown with the
	 * Mapillary logo and the photographer's name). Only flat photos whose
	 * camera points at the restaurant count; the nearest, most recent one is
	 * kept. Restaurants that already have one are left alone, so running it
	 * again changes nothing.
	 *
	 * Needs a free Mapillary client token in GUAM_RESTAURANTS_MAPILLARY_TOKEN
	 * (.env.example).
	 *
	 * ## OPTIONS
	 *
	 * [--restaurant=<id>]
	 * : Only this restaurant (post ID). Default: every published restaurant.
	 *
	 * [--refresh]
	 * : Search again for restaurants that already have a street photo, and replace it when a better one exists.
	 *
	 * [--all]
	 * : Include restaurants that have a photo of their own (they do not show the street photo).
	 *
	 * [--remove]
	 * : Take the street photo off this restaurant, delete our copy and never pick that photo again. Needs --restaurant.
	 *
	 * [--limit=<number>]
	 * : Stop after this many restaurants.
	 *
	 * [--dry-run]
	 * : Search and show what would be picked, but download and save nothing.
	 *
	 * [--delay=<seconds>]
	 * : Wait between searches.
	 * ---
	 * default: 1
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp guam-restaurants street-photos --dry-run --limit=20
	 *     wp guam-restaurants street-photos
	 *     wp guam-restaurants street-photos --restaurant=123 --refresh
	 *     wp guam-restaurants street-photos --restaurant=123 --remove
	 *
	 * @param string[]             $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Flags.
	 * @return void
	 */
	public static function street_photos( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.
		$one = (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'restaurant', 0 );
		if ( $one > 0 && Content_Types::POST_TYPE !== get_post_type( $one ) ) {
			WP_CLI::error( "No restaurant with the ID {$one}." );
			return;
		}
		if ( isset( $assoc_args['remove'] ) ) {
			if ( $one <= 0 ) {
				WP_CLI::error( '--remove needs --restaurant.' );
				return;
			}
			WP_CLI::success( Street_Photos::remove( $one, true ) ? 'Removed the street photo. It will not be picked again.' : 'That restaurant had no street photo.' );
			return;
		}

		$token = Config::get( Config::MAPILLARY_TOKEN );
		if ( '' === $token ) {
			WP_CLI::error( 'Set GUAM_RESTAURANTS_MAPILLARY_TOKEN first: create a free client token at https://www.mapillary.com/dashboard/developers (.env.example).' );
			return;
		}

		$ids   = $one > 0 ? array( $one ) : get_posts(
			array(
				'post_type'      => Content_Types::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		$limit = (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'limit', 0 );
		if ( $limit > 0 ) {
			$ids = array_slice( $ids, 0, $limit );
		}

		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$result  = ( new Mapillary_Importer( $token, null, (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'delay', 1 ) ) )->run(
			array_map( 'intval', $ids ),
			(bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'refresh', false ),
			$dry_run,
			(bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false )
		);

		foreach ( $result['errors'] as $error ) {
			WP_CLI::warning( $error );
		}
		$fields = array( 'id', 'name', 'action', 'image', 'creator', 'taken', 'distance' );
		$rows   = array_filter(
			$result['rows'],
			static function ( array $row ): bool {
				return 'has its own photo' !== $row['action'];
			}
		);
		if ( $rows ) {
			$blank = array_fill_keys( $fields, '' );
			WP_CLI\Utils\format_items(
				'table',
				array_map(
					static function ( array $row ) use ( $blank ): array {
						return $row + $blank;
					},
					array_values( $rows )
				),
				$fields
			);
		}
		WP_CLI::log(
			sprintf(
				'%s: created %d, updated %d, unchanged %d, failed %d; no street photo nearby for %d.%s',
				$dry_run ? 'Dry run' : 'Done',
				$result['counts']['created'],
				$result['counts']['updated'],
				$result['counts']['unchanged'],
				$result['counts']['failed'],
				$result['none'],
				$result['run_id'] ? " Ingestion run #{$result['run_id']}." : ''
			)
		);
		if ( ! $dry_run && ( $result['counts']['created'] || $result['counts']['updated'] ) ) {
			WP_CLI::log( 'Look at a few restaurant pages. To drop a photo that does not show the place, tick "Remove this street photo" on the restaurant edit screen, or run again with --restaurant and --remove.' );
		}
	}
}
