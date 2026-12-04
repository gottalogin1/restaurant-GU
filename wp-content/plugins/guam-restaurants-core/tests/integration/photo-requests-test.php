<?php
/**
 * Photo request tests.
 *
 * @package GuamRestaurants\Core
 */

namespace GuamRestaurants\Core\Tests;

use GuamRestaurants\Core\Photos\Photo_Requests;
use GuamRestaurants\Core\Photos\Website_Photo_Box;

/**
 * Asking owners for photos and adding what they send.
 *
 * @covers \GuamRestaurants\Core\Photos\Photo_Requests
 */
class Photo_Requests_Test extends Guam_Test_Case {

	/**
	 * Editor who sends the requests.
	 *
	 * @var int
	 */
	private int $editor;

	/**
	 * Signs in an editor.
	 */
	public function set_up() {
		parent::set_up();
		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $this->editor );
	}

	/**
	 * The message names the restaurant and links its page.
	 */
	public function test_message() {
		$id      = $this->restaurant( 'Tumon Plate' );
		$message = Photo_Requests::message( $id );
		$this->assertStringContainsString( 'We list Tumon Plate on ' . get_bloginfo( 'name' ), $message );
		$this->assertStringContainsString( (string) get_permalink( $id ), $message );
	}

	/**
	 * Statuses are saved and filter the list; unknown statuses and other post types are refused.
	 */
	public function test_save_and_filter() {
		$asked = $this->restaurant( 'Asked Cafe' );
		$new   = $this->restaurant( 'New Grill' );

		$this->assertTrue( Photo_Requests::save( $asked, 'asked', 'Messaged on Facebook', $this->editor ) );
		$this->assertSame( array( $asked ), Photo_Requests::restaurants( 'asked' ) );
		$this->assertSame( array( $new ), Photo_Requests::restaurants( '' ) );
		$this->assertSame( 'Messaged on Facebook', get_post_meta( $asked, Photo_Requests::NOTE_META, true ) );
		$this->assertFalse( Photo_Requests::save( $asked, 'maybe', '', $this->editor ) );
		$this->assertFalse( Photo_Requests::save( self::factory()->post->create(), 'asked', '', $this->editor ) );
		$this->assertFalse( Photo_Requests::save( $asked, 'no', '', self::factory()->user->create( array( 'role' => 'subscriber' ) ) ) );
	}

	/**
	 * A sent photo needs a permission note; with one it becomes the featured image, keeps the note and marks the request yes.
	 */
	public function test_add_sent_photo() {
		$id   = $this->restaurant( 'Tumon Plate' );
		$path = get_temp_dir() . 'gr-photo-request.png';
		$img  = imagecreatetruecolor( 400, 300 );
		imagefill( $img, 0, 0, (int) imagecolorallocate( $img, 200, 80, 40 ) );
		imagepng( $img, $path );

		$this->assertWPError( Photo_Requests::add_sent_photo( $id, $path, ' ', $this->editor ) );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $id ) );

		$photo = Photo_Requests::add_sent_photo( $id, $path, 'Owner Maria, Facebook message, 5 Dec', $this->editor );
		$this->assertIsInt( $photo );
		$this->assertSame( $photo, (int) get_post_thumbnail_id( $id ) );
		$this->assertSame( 'Owner Maria, Facebook message, 5 Dec', get_post_meta( $photo, Website_Photo_Box::PERMISSION, true )['note'] );
		$this->assertSame( 'yes', get_post_meta( $id, Photo_Requests::STATUS_META, true ) );
		$this->assertNotContains( $id, Photo_Requests::restaurants(), 'A restaurant with a photo leaves the list.' );
		wp_delete_file( $path );
	}
}
