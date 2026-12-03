<?php
/**
 * Street photo, Instagram and Facebook embed, and website photo tests.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Tests;

use GuamRestaurants\Core\Content_Types;
use GuamRestaurants\Core\Database\Migrations;
use GuamRestaurants\Core\Http\Retrying_Client;
use GuamRestaurants\Core\Photos\Mapillary_Importer;
use GuamRestaurants\Core\Photos\Photo_Gallery;
use GuamRestaurants\Core\Photos\Social_Embeds;
use GuamRestaurants\Core\Photos\Street_Photos;
use GuamRestaurants\Core\Photos\Website_Photo_Box;
use GuamRestaurants\Core\Restaurant_Meta;
use GuamRestaurants\Core\Site\Restaurant_View;

/**
 * Picking, storing and showing photos.
 *
 * @covers \GuamRestaurants\Core\Photos\Mapillary_Importer
 * @covers \GuamRestaurants\Core\Photos\Social_Embeds
 * @covers \GuamRestaurants\Core\Photos\Street_Photos
 * @covers \GuamRestaurants\Core\Photos\Photo_Download
 * @covers \GuamRestaurants\Core\Photos\Website_Photo_Box
 */
class Photos_Test extends Guam_Test_Case {

	/**
	 * Requests the fake transport received.
	 *
	 * @var string[]
	 */
	private array $urls = array();

	/**
	 * Arguments the fake transport received, in the same order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $args = array();

	/**
	 * A small JPEG.
	 *
	 * @return string
	 */
	private static function jpeg(): string {
		$image = imagecreatetruecolor( 40, 25 );
		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, 200, 120, 40 ) );
		ob_start();
		imagejpeg( $image );
		return (string) ob_get_clean();
	}

	/**
	 * Mapillary search result.
	 *
	 * @param string               $id    Image id.
	 * @param float                $lat   Latitude.
	 * @param float                $lng   Longitude.
	 * @param float                $angle Compass angle.
	 * @param array<string, mixed> $extra Fields to change.
	 * @return array<string, mixed>
	 */
	private static function image( string $id, float $lat, float $lng, float $angle, array $extra = array() ): array {
		return $extra + array(
			'id'                     => $id,
			'computed_geometry'      => array(
				'type'        => 'Point',
				'coordinates' => array( $lng, $lat ),
			),
			'computed_compass_angle' => $angle,
			'captured_at'            => ( time() - 200 * DAY_IN_SECONDS ) * 1000,
			'creator'                => array(
				'username' => 'guam_mapper',
				'id'       => '42',
			),
			'is_pano'                => false,
			'camera_type'            => 'perspective',
			'thumb_2048_url'         => "https://scontent.example/{$id}.jpg",
		);
	}

	/**
	 * Client answering Mapillary searches with the given images and downloads with a JPEG.
	 *
	 * @param array<int, array<string, mixed>> $images Search results.
	 * @param int                              $code   Status of the search answer.
	 * @return Retrying_Client
	 */
	private function client( array $images, int $code = 200 ): Retrying_Client {
		$bytes = self::jpeg();
		return new Retrying_Client(
			function ( string $url, array $args ) use ( $images, $bytes, $code ): array {
				$this->urls[] = $url;
				$this->args[] = $args;
				$search       = 0 === strpos( $url, Mapillary_Importer::API );
				return array(
					'response' => array( 'code' => $search ? $code : 200 ),
					'headers'  => array(),
					'body'     => $search ? (string) wp_json_encode( array( 'data' => $images ) ) : $bytes,
				);
			},
			static function () {},
			array( 429 ),
			0,
			0
		);
	}

	/**
	 * A restaurant at a known spot in Tumon.
	 *
	 * @param string               $title Name.
	 * @param array<string, mixed> $meta  More meta.
	 * @return int
	 */
	private function placed( string $title, array $meta = array() ): int {
		return $this->restaurant(
			$title,
			$meta + array(
				Restaurant_Meta::LATITUDE  => 13.5100,
				Restaurant_Meta::LONGITUDE => 144.8050,
			)
		);
	}

	/**
	 * Instagram and Facebook post links are kept in one standard form; profiles and other sites are not posts.
	 */
	public function test_parse_post_links() {
		$cases = array(
			'https://www.instagram.com/p/C9xYz_Ab-12/?igsh=abc' => 'https://www.instagram.com/p/C9xYz_Ab-12/',
			'instagram.com/p/C9xYz_Ab-12'                 => 'https://www.instagram.com/p/C9xYz_Ab-12/',
			'https://www.instagram.com/proagrill/p/C9xYz_Ab-12/' => 'https://www.instagram.com/p/C9xYz_Ab-12/',
			'https://www.instagram.com/reel/DAbCdEfGhIj/' => 'https://www.instagram.com/reel/DAbCdEfGhIj/',
			'https://www.facebook.com/proagrill/posts/pfbid0abc123?__cft__=x&mibextid=y' => 'https://www.facebook.com/proagrill/posts/pfbid0abc123/',
			'https://m.facebook.com/photo/?fbid=1234567890&set=a.1' => 'https://www.facebook.com/photo/?fbid=1234567890&set=a.1',
			'https://www.facebook.com/permalink.php?story_fbid=55&id=66&rdid=zz' => 'https://www.facebook.com/permalink.php?story_fbid=55&id=66',
			'https://www.facebook.com/share/p/1AbCdEf/'   => 'https://www.facebook.com/share/p/1AbCdEf/',
		);
		foreach ( $cases as $in => $out ) {
			$post = Social_Embeds::parse_post( $in );
			$this->assertNotNull( $post, $in );
			$this->assertSame( $out, $post['url'], $in );
		}
		$this->assertSame( 'video', Social_Embeds::parse_post( 'https://www.facebook.com/proagrill/videos/987654/' )['kind'] );
		$this->assertSame( 'video', Social_Embeds::parse_post( 'https://www.instagram.com/reel/DAbCdEfGhIj/' )['kind'] );
		foreach ( array( 'https://www.instagram.com/proagrill/', 'https://www.facebook.com/proagrill', 'https://example.com/p/C9xYz_Ab-12/', 'https://www.facebook.com/watch/', 'javascript:alert(1)' ) as $not_post ) {
			$this->assertNull( Social_Embeds::parse_post( $not_post ), $not_post );
		}

		$this->assertSame(
			"https://www.instagram.com/p/AAAAA1/\nhttps://www.instagram.com/p/BBBBB2/\nhttps://www.instagram.com/p/CCCCC3/",
			Social_Embeds::sanitize_posts( "https://www.instagram.com/p/AAAAA1/\nnot a link\nhttps://instagram.com/p/AAAAA1\nhttps://www.instagram.com/p/BBBBB2/\r\nhttps://www.instagram.com/p/CCCCC3/\nhttps://www.instagram.com/p/DDDDD4/" ),
			'Repeats and other lines are dropped, at most three are kept.'
		);
	}

	/**
	 * Picked posts come first, then the Facebook page feed; the first post stands in for a missing photo at the page top only.
	 */
	public function test_embeds_order_and_page_top() {
		$id    = $this->placed(
			'Proa',
			array(
				Social_Embeds::POSTS       => "https://www.instagram.com/p/AAAAA1/\nhttps://www.facebook.com/proa/posts/123/",
				Restaurant_Meta::FACEBOOK  => 'https://www.facebook.com/proa',
				Restaurant_Meta::INSTAGRAM => 'https://www.instagram.com/proa/',
			)
		);
		$items = Social_Embeds::items( $id );
		$this->assertSame( array( 'post', 'post', 'page' ), array_column( $items, 'kind' ) );
		$this->assertSame( 'https://www.instagram.com/p/AAAAA1/embed/', $items[0]['src'] );
		$this->assertStringStartsWith( 'https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2Fproa%2Fposts%2F123%2F', $items[1]['src'] );
		$this->assertStringStartsWith( 'https://www.facebook.com/plugins/page.php?href=https%3A%2F%2Fwww.facebook.com%2Fproa&tabs=timeline', $items[2]['src'] );

		$hero = Restaurant_View::media( $id, 'large', 'gr-hero__media', true );
		$this->assertStringContainsString( 'data-gr-embed="https://www.instagram.com/p/AAAAA1/embed/"', $hero );
		$this->assertStringContainsString( 'gr-hero__media--embed', $hero );
		$this->assertStringContainsString( 'href="https://www.instagram.com/p/AAAAA1/"', $hero, 'Without scripts the box links to the post.' );
		$this->assertStringNotContainsString( '<iframe', $hero, 'The frame is added after the page loads.' );
		$this->assertTrue( wp_script_is( 'guam-restaurants-social', 'enqueued' ) );
		$this->assertCount( 2, Social_Embeds::more_items( $id ), 'The Photos section shows the rest.' );
		$this->assertStringNotContainsString( 'data-gr-embed', Restaurant_View::card( $id ), 'Cards never load embeds.' );

		update_post_meta( $id, Social_Embeds::NO_FEED, true );
		$this->assertCount( 2, Social_Embeds::items( $id ), 'An editor can hide the page feed.' );

		$feed_only = $this->placed( 'Feed only', array( Restaurant_Meta::FACEBOOK => 'https://www.facebook.com/feedonly' ) );
		$this->assertNull( Social_Embeds::hero_item( $feed_only ), 'An unchecked page feed never takes the page top.' );
		$this->assertStringContainsString( 'gr-hero__media--empty', Restaurant_View::media( $feed_only, 'large', 'gr-hero__media', true ) );
		$this->assertStringContainsString( 'gr-embed--page', Photo_Gallery::render( $feed_only, false ) );

		$own = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $id );
		set_post_thumbnail( $id, $own );
		$this->assertNull( Social_Embeds::hero_item( $id ), 'The restaurant\'s own photo wins.' );
		$this->assertCount( 2, Social_Embeds::more_items( $id ) );
		$this->assertStringNotContainsString( 'data-gr-embed', Restaurant_View::media( $id, 'large', 'gr-hero__media', true ) );
	}

	/**
	 * The edit screen box saves profiles and posts, reports links it dropped, and removes a street photo for good.
	 */
	public function test_box_saves_links() {
		$this->login_admin();
		$id    = $this->placed( 'Box Grill' );
		$_POST = array(
			'gr_social_embeds_nonce'   => wp_create_nonce( 'gr_social_embeds' ),
			Restaurant_Meta::INSTAGRAM => 'https://www.instagram.com/boxgrill/',
			Restaurant_Meta::FACEBOOK  => 'https://example.com/not-facebook',
			Social_Embeds::POSTS       => "https://www.instagram.com/p/AAAAA1/\nhttps://www.instagram.com/boxgrill/",
		);
		Social_Embeds::save_box( $id );
		$this->assertSame( 'https://www.instagram.com/boxgrill/', get_post_meta( $id, Restaurant_Meta::INSTAGRAM, true ) );
		$this->assertSame( 'https://www.instagram.com/p/AAAAA1/', get_post_meta( $id, Social_Embeds::POSTS, true ) );
		$notice = (string) get_transient( 'gr_social_embeds_notice_' . get_current_user_id() );
		$this->assertStringContainsString( 'https://example.com/not-facebook', $notice );
		$this->assertStringContainsString( 'https://www.instagram.com/boxgrill/', $notice, 'A profile is not a post.' );

		$attachment = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $id );
		Street_Photos::set( $id, $attachment, array( 'image_id' => '777' ) );
		$_POST['gr_remove_street_photo'] = '1';
		Social_Embeds::save_box( $id );
		$_POST = array();
		$this->assertNull( Street_Photos::get( $id ) );
		$this->assertNull( get_post( $attachment ), 'Our copy is deleted.' );
		$this->assertSame( array( '777' ), Street_Photos::rejected( $id ) );
	}

	/**
	 * Only flat photos facing the place count; the nearest, most recent one wins.
	 */
	public function test_choose_street_photo() {
		$lat = 13.5100;
		$lng = 144.8050;
		// 30 m south of the place, camera pointing north (at it).
		$south  = $lat - 30 / 111320;
		$facing = self::image( 'facing', $south, $lng, 0 );
		$away   = self::image( 'away', $south, $lng, 180 );
		$side   = self::image( 'side', $south, $lng, 90 );
		$pano   = self::image( 'pano', $south, $lng, 0, array( 'is_pano' => true ) );
		$far    = self::image( 'far', $lat - 200 / 111320, $lng, 0 );
		$old    = self::image( 'old', $lat - 10 / 111320, $lng, 0, array( 'captured_at' => strtotime( '2014-01-01' ) * 1000 ) );

		$this->assertNull( Mapillary_Importer::choose( array( $away, $side, $pano, $far ), $lat, $lng ) );
		$pick = Mapillary_Importer::choose( array( $away, $old, $facing, $pano ), $lat, $lng );
		$this->assertSame( 'facing', $pick['id'], 'A recent photo beats a closer one from 2014.' );
		$this->assertSame( 30, $pick['distance'] );
		$this->assertSame( 'guam_mapper', $pick['creator'] );
		$this->assertSame( 'old', Mapillary_Importer::choose( array( $old, $facing ), $lat, $lng, array( 'facing' ) )['id'], 'Removed photos are not picked again.' );

		$this->assertEqualsWithDelta( 0.0, Mapillary_Importer::bearing( $south, $lng, $lat, $lng ), 0.01 );
		$this->assertSame( 20.0, Mapillary_Importer::turn( 350, 10 ) );
		$box = array_map( 'floatval', explode( ',', Mapillary_Importer::bbox( $lat, $lng, 60 ) ) );
		$this->assertLessThan( 0.01, ( $box[2] - $box[0] ) * ( $box[3] - $box[1] ), 'Mapillary refuses boxes of 0.01 square degrees or more.' );
	}

	/**
	 * The importer downloads the picked photo with its credit; a second run changes nothing; the token never goes in an address.
	 */
	public function test_street_photo_import() {
		$id     = $this->placed( 'Tumon Plate' );
		$images = array( self::image( 'mly1', 13.5100 - 30 / 111320, 144.8050, 0 ) );

		$result = ( new Mapillary_Importer( 'MLY|secret', $this->client( $images ), 0 ) )->run( array( $id ) );
		$this->assertSame( 1, $result['counts']['created'] );
		$this->assertStringContainsString( 'bbox=', $this->urls[0] );
		$this->assertStringNotContainsString( 'secret', implode( ' ', $this->urls ) );
		$this->assertSame( 'OAuth MLY|secret', $this->args[0]['headers']['Authorization'] );
		$this->assertSame( 'https://scontent.example/mly1.jpg', $this->urls[1] );

		$photo = Street_Photos::get( $id );
		$this->assertSame( 'mly1', $photo['credit']['image_id'] );
		$this->assertSame( 'guam_mapper', $photo['credit']['creator'] );

		$this->urls = array();
		$again      = ( new Mapillary_Importer( 'MLY|secret', $this->client( $images ), 0 ) )->run( array( $id ) );
		$this->assertSame( 1, $again['counts']['unchanged'] );
		$this->assertSame( array(), $this->urls, 'Nothing is requested for a restaurant that has a street photo.' );

		$same = ( new Mapillary_Importer( 'MLY|secret', $this->client( $images ), 0 ) )->run( array( $id ), true );
		$this->assertSame( 1, $same['counts']['unchanged'], 'Refresh keeps the same photo without downloading it again.' );

		$card = Restaurant_View::card( $id );
		$this->assertStringContainsString( 'gr-card__media--street', $card );
		$this->assertStringContainsString( 'href="https://www.mapillary.com/app/?pKey=mly1"', $card );
		$this->assertStringContainsString( 'alt="Mapillary"', $card );
		$this->assertStringContainsString( 'guam_mapper', $card );
		$this->assertStringContainsString( 'href="https://creativecommons.org/licenses/by-sa/4.0/" rel="license nofollow noopener"', $card );

		$own = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $id );
		set_post_thumbnail( $id, $own );
		$this->assertStringNotContainsString( 'Mapillary', Restaurant_View::card( $id ), 'The restaurant\'s own photo wins.' );
		$skip = ( new Mapillary_Importer( 'MLY|secret', $this->client( $images ), 0 ) )->run( array( $id ), true );
		$this->assertSame( 'has its own photo', $skip['rows'][0]['action'] );
	}

	/**
	 * Places with nothing nearby, dry runs and refused tokens.
	 */
	public function test_street_photo_import_failures() {
		$nowhere = $this->restaurant( 'No Coordinates' );
		$lonely  = $this->placed( 'Lonely Diner' );
		$result  = ( new Mapillary_Importer( 'MLY|x', $this->client( array() ), 0 ) )->run( array( $nowhere, $lonely ) );
		$this->assertSame( 2, $result['none'] );
		$this->assertSame( 0, $result['counts']['failed'] );
		$this->assertStringContainsString( 'gr-card__media--empty', Restaurant_View::card( $lonely ) );
		$this->assertStringContainsString( 'gr-media__icon', Restaurant_View::card( $lonely ) );

		$dry = ( new Mapillary_Importer( 'MLY|x', $this->client( array( self::image( 'mly2', 13.5100 - 30 / 111320, 144.8050, 0 ) ) ), 0 ) )->run( array( $lonely ), false, true );
		$this->assertSame( 1, $dry['counts']['created'] );
		$this->assertNull( Street_Photos::get( $lonely ), 'A dry run saves nothing.' );

		$this->urls = array();
		$refused    = ( new Mapillary_Importer( 'MLY|bad', $this->client( array(), 401 ), 0 ) )->run( array( $lonely, $this->placed( 'Second' ) ) );
		$this->assertSame( 1, $refused['counts']['failed'] );
		$this->assertCount( 1, $this->urls, 'A refused token stops the run.' );
	}

	/**
	 * The migration deletes the stock cuisine photos, except one someone set as a featured image.
	 */
	public function test_remove_stock_photos() {
		$cuisine = get_term( wp_insert_term( 'Stock Cuisine', Content_Types::TAX_CUISINE )['term_id'] );
		$stock   = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$kept    = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$file    = (string) get_attached_file( $stock );
		foreach ( array( $stock, $kept ) as $attachment ) {
			update_post_meta( $attachment, '_gr_photo_credit', array( 'openverse_id' => 'x' ) );
		}
		update_term_meta( $cuisine->term_id, 'gr_photo_id', $stock );
		update_term_meta( $cuisine->term_id, 'gr_photo_query', 'stock food' );
		set_post_thumbnail( $this->restaurant( 'Uses It' ), $kept );

		$this->assertSame( 1, Migrations::remove_stock_photos() );
		$this->assertNull( get_post( $stock ) );
		$this->assertFileDoesNotExist( $file );
		$this->assertInstanceOf( \WP_Post::class, get_post( $kept ) );
		$this->assertSame( '', get_post_meta( $kept, '_gr_photo_credit', true ) );
		$this->assertSame( '', get_term_meta( $cuisine->term_id, 'gr_photo_id', true ) );
		$this->assertSame( '', get_term_meta( $cuisine->term_id, 'gr_photo_query', true ) );
		$this->assertArrayHasKey( '2026-12-03-remove-stock-photos', Migrations::definitions() );
	}

	/**
	 * A website photo needs a permission note; with one it becomes the featured image and the note is kept.
	 */
	public function test_website_photo_needs_permission() {
		$this->login_admin();
		$id = $this->restaurant( 'Sumai Grill' );

		$missing = Website_Photo_Box::attach( $id, 'https://sumai.example/hero.jpg', ' ', $this->client( array() ) );
		$this->assertWPError( $missing );
		$this->assertSame( array(), $this->urls, 'Nothing is downloaded without permission.' );

		$attachment = Website_Photo_Box::attach( $id, 'https://sumai.example/hero.jpg', 'Owner Lisa by email, 2026-10-20', $this->client( array() ) );
		$this->assertIsInt( $attachment );
		$this->assertSame( $attachment, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( 'Owner Lisa by email, 2026-10-20', get_post_meta( $attachment, Website_Photo_Box::PERMISSION, true )['note'] );
		$this->assertWPError( Website_Photo_Box::attach( $id, 'ftp://sumai.example/x.jpg', 'Owner said yes', $this->client( array() ) ) );
	}

	/**
	 * Saving the box without the permission box ticked downloads nothing.
	 */
	public function test_save_without_tick_downloads_nothing() {
		$this->login_admin();
		$id    = $this->restaurant( 'Pika\'s' );
		$_POST = array(
			'guam_restaurants_website_photo_nonce' => wp_create_nonce( 'guam_restaurants_website_photo' ),
			'guam_restaurants_website_photo_url'   => 'https://pikas.example/a.jpg',
			'guam_restaurants_website_photo_note'  => 'Owner said yes',
		);
		Website_Photo_Box::save( $id );
		$_POST = array();
		$this->assertSame( 0, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( 'error', get_transient( 'gr_website_photo_notice_' . get_current_user_id() )[0] );
	}
}
