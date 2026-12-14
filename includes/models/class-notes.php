<?php
/**
 * Internal notes on visitors and conversations. Never shown to visitors.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notes repository.
 */
final class AICXA_Notes {

	const TYPES = array( 'visitor', 'conversation' );

	/**
	 * Adds a note.
	 *
	 * @param string $type      visitor|conversation.
	 * @param int    $object_id Object ID.
	 * @param string $text      Note text (plain text, max 5000 chars).
	 * @param int    $user_id   Author.
	 * @return int Note ID, 0 on failure.
	 */
	public static function add( $type, $object_id, $text, $user_id ) {
		global $wpdb;
		$text = mb_substr( trim( sanitize_textarea_field( (string) $text ) ), 0, 5000 );
		if ( '' === $text || ! in_array( $type, self::TYPES, true ) || ! $object_id ) {
			return 0;
		}
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			AICXA_Database::table( 'notes' ),
			array(
				'object_type' => $type,
				'object_id'   => (int) $object_id,
				'user_id'     => (int) $user_id,
				'note'        => $text,
				'created_at'  => current_time( 'mysql', true ),
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Notes for an object, newest first.
	 *
	 * @param string $type      Type.
	 * @param int    $object_id Object ID.
	 * @return object[]
	 */
	public static function for_object( $type, $object_id ) {
		global $wpdb;
		$t = AICXA_Database::table( 'notes' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE object_type = %s AND object_id = %d ORDER BY id DESC", $type, $object_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Deletes a note that belongs to the given object.
	 *
	 * @param int    $note_id   Note ID.
	 * @param string $type      Object type the note must belong to.
	 * @param int    $object_id Object ID the note must belong to.
	 * @return bool
	 */
	public static function delete( $note_id, $type, $object_id ) {
		global $wpdb;
		return (bool) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			AICXA_Database::table( 'notes' ),
			array(
				'id'          => (int) $note_id,
				'object_type' => $type,
				'object_id'   => (int) $object_id,
			)
		);
	}
}
