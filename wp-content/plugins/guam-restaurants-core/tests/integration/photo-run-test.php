<?php
/**
 * Photo run tests.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Tests;

use GuamRestaurants\Core\Content_Types;
use GuamRestaurants\Core\Photos\Photo_Run;
use GuamRestaurants\Core\Restaurant_Meta;
use GuamRestaurants\Core\Site\Restaurant_View;

/**
 * Listing places without a photo and adding our own photo to one.
 *
 * @covers \GuamRestaurants\Core\Photos\Photo_Run
 */
class Photo_Run_Test extends Guam_Test_Case {

	/**
	 * Only published, open restaurants with no photo of their own are listed, with their location.
	 */
	public function test_places_without_a_photo() {
		$needs   = $this->restaurant(
			'Tumon Plate',
			array(
				Restaurant_Meta::LATITUDE  => 13.51,
				Restaurant_Meta::LONGITUDE => 144.805,
				Restaurant_Meta::ADDRESS   => '1 Pale San Vitores Rd',
			)
		);
		$village = self::factory()->term->create(
			array(
				'taxonomy' => Content_Types::TAX_VILLAGE,
				'name'     => 'Tumon',
			)
		);
		wp_set_object_terms( $needs, array( $village ), Content_Types::TAX_VILLAGE );
		$no_coords = $this->restaurant( 'Somewhere Grill' );
		$has_photo = $this->restaurant( 'Photo Diner' );
		set_post_thumbnail( $has_photo, self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $has_photo ) );
		$this->restaurant( 'Closed Cafe', array( Restaurant_Meta::STATUS => 'permanently_closed' ) );
		$this->restaurant( 'Draft Deli', array(), 'draft' );

		$places = array_column( Photo_Run::places(), null, 'id' );
		$this->assertSame( array( $no_coords, $needs ), array_keys( $places ), 'By name; the photo, closed and draft places are left out.' );
		$this->assertSame( 'Tumon · 1 Pale San Vitores Rd', $places[ $needs ]['place'] );
		$this->assertSame( 13.51, $places[ $needs ]['lat'] );
		$this->assertNull( $places[ $no_coords ]['lat'] );
	}

	/**
	 * A photo becomes the featured image as a reduced JPEG, and the place leaves the list.
	 */
	public function test_add_photo() {
		$id   = $this->restaurant( 'Tumon Plate' );
		$path = get_temp_dir() . 'gr-photo-run.png';
		$big  = imagecreatetruecolor( 3000, 1500 );
		imagefill( $big, 0, 0, (int) imagecolorallocate( $big, 30, 120, 200 ) );
		imagepng( $big, $path );

		$photo = Photo_Run::add_photo( $id, $path );
		$this->assertIsInt( $photo );
		$this->assertSame( $photo, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( $photo, Restaurant_View::photo_id( $id ) );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $photo ) );
		$this->assertSame( 'Tumon Plate', get_post_meta( $photo, '_wp_attachment_image_alt', true ) );
		$size = wp_getimagesize( (string) get_attached_file( $photo ) );
		$this->assertSame( 2048, $size[0] );
		$this->assertNotContains( $id, array_column( Photo_Run::places(), 'id' ) );
		wp_delete_file( $path );
	}

	/**
	 * A file that is not an image is refused and changes nothing.
	 */
	public function test_add_photo_refuses_a_bad_file() {
		$id   = $this->restaurant( 'Tumon Plate' );
		$path = get_temp_dir() . 'gr-photo-run.txt';
		file_put_contents( $path, 'not an image' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.

		$this->assertWPError( Photo_Run::add_photo( $id, $path ) );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $id ) );
		wp_delete_file( $path );
	}
}
