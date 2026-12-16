<?php
/**
 * Knowledge-base repository: records, overrides, chunks, statistics, queries.
 *
 * Data model (one record per source post):
 * - Scanner data: title, extracted_content, structured_data, content_hash, …
 *   Written only by the indexer.
 * - Administrator overrides: manual_title, manual_content, manual_data
 *   (product field overrides and excluded variations). Written only by
 *   save_override()/restore_override(); reindexing never touches them.
 * - Effective content = overrides applied on top of scanner data. Chunks are
 *   always generated from the effective content (chunk_source = manual when
 *   an override affects the text).
 * - is_excluded: administrator exclusion. Keeps all data; the record is not
 *   retrievable and is skipped by scans.
 * - source_status: 'publish' when the source is public. Records whose source
 *   became non-public are deleted, unless they carry overrides or an
 *   exclusion; those are kept as indexing_status 'unavailable' without chunks.
 *
 * Retrieval contract for Phase 2: only records matching retrievable_where()
 * (included, published source, indexed content) and their chunks may be used.
 *
 * All SQL uses $wpdb->prepare() for values; identifiers come from constants.
 *
 * @package AI_Customer_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Knowledge-base data access.
 */
final class AICXA_Knowledge_Base {

	const STATUSES = array( 'pending', 'processing', 'indexed', 'stale', 'failed', 'unavailable' );

	/* ====================================================================
	 * Basics.
	 * ================================================================== */

	/**
	 * Current UTC time in MySQL format.
	 *
	 * @return string
	 */
	public static function now() {
		return current_time( 'mysql', true );
	}

	/**
	 * Knowledge table name.
	 *
	 * @return string
	 */
	private static function t() {
		return AICXA_Database::table( 'knowledge' );
	}

	/**
	 * Record by ID.
	 *
	 * @param int $id Record ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Record for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return object|null
	 */
	public static function find_by_post( $post_id ) {
		global $wpdb;
		$t = self::t();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE source_type = 'post' AND post_id = %d ORDER BY id ASC LIMIT 1", $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Decoded, plain post title.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function post_title( WP_Post $post ) {
		$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
		return '' === $title ? sprintf( '#%d', $post->ID ) : $title;
	}

	/* ====================================================================
	 * Queue (used by the scanner).
	 * ================================================================== */

	/**
	 * Adds or re-queues a post.
	 *
	 * - New post: inserted as "pending".
	 * - Excluded record: untouched (exclusions survive scans and reindexing).
	 * - $force: queued again even if unchanged (Reindex).
	 * - Otherwise: queued only if the post changed since it was last indexed,
	 *   or the record was unavailable.
	 *
	 * @param WP_Post $post   Post.
	 * @param bool    $force  Re-queue even when unchanged.
	 * @param string  $source Queue source: scan, auto, manual, or '' (mark only).
	 * @return array{id:int,action:string} action: inserted|queued|unchanged|excluded.
	 */
	public static function upsert( WP_Post $post, $force, $source ) {
		global $wpdb;
		$t   = self::t();
		$row = self::find_by_post( $post->ID );
		$now = self::now();
		$url = get_permalink( $post );

		if ( ! $row ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'post_id'         => $post->ID,
					'source_type'     => 'post',
					'post_type'       => $post->post_type,
					'title'           => self::post_title( $post ),
					'source_url'      => $url ? $url : '',
					'url_hash'        => $url ? md5( $url ) : '',
					'indexing_status' => 'pending',
					'queue_source'    => $source,
					'source_status'   => 'publish',
					'source_modified' => $post->post_modified_gmt,
					'created_at'      => $now,
					'updated_at'      => $now,
				)
			);
			return array(
				'id'     => (int) $wpdb->insert_id,
				'action' => 'inserted',
			);
		}

		if ( (int) $row->is_excluded ) {
			return array(
				'id'     => (int) $row->id,
				'action' => 'excluded',
			);
		}

		$changed = empty( $row->last_indexed ) || ( $post->post_modified_gmt > $row->last_indexed ) || in_array( $row->indexing_status, array( 'pending', 'stale', 'unavailable' ), true );

		if ( ! $force && ! $changed ) {
			return array(
				'id'     => (int) $row->id,
				'action' => 'unchanged',
			);
		}

		$status = $force || empty( $row->last_indexed ) || 'unavailable' === $row->indexing_status ? 'pending' : 'stale';
		if ( 'processing' === $row->indexing_status ) {
			$status = 'processing'; // Do not disturb an item currently being indexed.
		}
		// A scan does not take over an admin's manual request or an automatic update.
		$keep_source = in_array( $row->queue_source, array( 'manual', 'auto' ), true ) && in_array( $row->indexing_status, array( 'pending', 'stale' ), true ) && 'scan' === $source;

		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$t,
			array(
				'indexing_status' => $status,
				'queue_source'    => $keep_source ? $row->queue_source : $source,
				'post_type'       => $post->post_type,
				'source_modified' => $post->post_modified_gmt,
				'updated_at'      => $now,
			),
			array( 'id' => $row->id )
		);
		return array(
			'id'     => (int) $row->id,
			'action' => 'queued',
		);
	}

	/**
	 * Marks an existing record as changed without queueing it (automatic reindexing off).
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function mark_stale( WP_Post $post ) {
		global $wpdb;
		$row = self::find_by_post( $post->ID );
		if ( ! $row || (int) $row->is_excluded || 'processing' === $row->indexing_status ) {
			return;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t(),
			array(
				'indexing_status' => empty( $row->last_indexed ) || 'unavailable' === $row->indexing_status ? 'pending' : 'stale',
				'source_modified' => $post->post_modified_gmt,
				'updated_at'      => self::now(),
			),
			array( 'id' => $row->id )
		);
	}

	/**
	 * Claims up to $limit queued, included records for processing.
	 *
	 * @param int      $limit   Maximum records.
	 * @param string[] $sources Queue sources allowed.
	 * @return int[] Claimed IDs.
	 */
	public static function claim( $limit, array $sources ) {
		global $wpdb;
		if ( ! $sources ) {
			return array();
		}
		$t      = self::t();
		$in     = implode( ',', array_fill( 0, count( $sources ), '%s' ) );
		$params = array_merge( $sources, array( (int) $limit ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE indexing_status IN ('pending','stale') AND is_excluded = 0 AND queue_source IN ({$in}) ORDER BY FIELD(queue_source,'manual','auto','scan'), id ASC LIMIT %d", $params ) );
		if ( ! $ids ) {
			return array();
		}
		$ids_in = implode( ',', array_map( 'absint', $ids ) );
		$until  = gmdate( 'Y-m-d H:i:s', time() + 5 * MINUTE_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET indexing_status = 'processing', locked_until = %s WHERE id IN ({$ids_in}) AND indexing_status IN ('pending','stale')", $until ) );
		// phpcs:enable
		return array_map( 'intval', $ids );
	}

	/**
	 * Returns items stuck in "processing" (e.g. after a PHP timeout) to the queue.
	 *
	 * @return int Rows reset.
	 */
	public static function release_stuck() {
		global $wpdb;
		$t = self::t();
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET indexing_status = IF(last_indexed IS NULL, 'pending', 'stale') WHERE indexing_status = 'processing' AND (locked_until IS NULL OR locked_until < %s)", self::now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Releases specific claimed records that were not processed (scan stopped).
	 * Scan-queued records return to the status they had before the scan.
	 *
	 * @param int[] $ids Record IDs.
	 * @return void
	 */
	public static function release_stuck_ids( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$t  = self::t();
		$in = implode( ',', $ids );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "UPDATE {$t} SET indexing_status = CASE WHEN queue_source = 'scan' THEN (CASE WHEN attempts > 0 THEN 'failed' WHEN last_indexed IS NULL THEN 'pending' WHEN source_modified > last_indexed THEN 'stale' ELSE 'indexed' END) ELSE IF(last_indexed IS NULL, 'pending', 'stale') END, queue_source = IF(queue_source = 'scan', '', queue_source), locked_until = NULL WHERE id IN ({$in}) AND indexing_status = 'processing'" );
	}

	/**
	 * Stores a successful extraction. Overrides are never touched.
	 *
	 * @param int        $id        Record ID.
	 * @param array      $data      Scanner fields.
	 * @param array|null $nodes     Extracted document nodes, or null when the content is unchanged.
	 * @return void
	 */
	public static function save_indexed( $id, array $data, $nodes ) {
		global $wpdb;
		$now = self::now();

		$fields = array(
			'title'           => $data['title'],
			'source_url'      => $data['source_url'],
			'url_hash'        => '' !== $data['source_url'] ? md5( $data['source_url'] ) : '',
			'post_type'       => $data['post_type'],
			'content_role'    => $data['content_role'],
			'extractor'       => $data['extractor'],
			'source_modified' => $data['source_modified'],
			'source_status'   => 'publish',
			'indexing_status' => 'indexed',
			'queue_source'    => '',
			'error_message'   => '' !== $data['warning'] ? $data['warning'] : null,
			'attempts'        => 0,
			'locked_until'    => null,
			'last_indexed'    => $now,
			'updated_at'      => $now,
		);
		if ( null !== $nodes ) {
			$fields['extracted_content'] = $data['extracted_content'];
			$fields['structured_data']   = $data['structured_data'];
			$fields['content_hash']      = $data['content_hash'];
			$fields['word_count']        = $data['word_count'];
		}
		$wpdb->update( self::t(), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		self::sync_sku( $id );
		if ( null !== $nodes ) {
			self::rebuild_chunks( $id, $nodes );
		} elseif ( 0 === count( self::chunks( $id ) ) ) {
			self::rebuild_chunks( $id ); // e.g. record was unavailable or excluded before.
		}
	}

	/**
	 * Records a failure.
	 *
	 * @param int    $id      Record ID.
	 * @param string $message Error message.
	 * @return void
	 */
	public static function mark_failed( $id, $message ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET indexing_status = 'failed', queue_source = '', error_message = %s, attempts = attempts + 1, locked_until = NULL, updated_at = %s WHERE id = %d", mb_substr( (string) $message, 0, 1000 ), self::now(), $id ) );
	}

	/**
	 * Queues records for reindexing (admin request). Excluded records are skipped.
	 *
	 * @param int[] $ids Record IDs.
	 * @return int Records queued.
	 */
	public static function queue_manual( array $ids ) {
		global $wpdb;
		$t = self::t();
		$n = 0;
		foreach ( array_chunk( array_filter( array_map( 'absint', $ids ) ), 500 ) as $chunk ) {
			$in    = implode( ',', $chunk );
			$where = "id IN ({$in}) AND is_excluded = 0 AND indexing_status <> 'processing'";
			// Count eligible rows first: MySQL reports 0 affected rows for a record that is already queued
			// with identical values, which would make the admin notice under-report.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$n += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE {$where}" );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET indexing_status = IF(last_indexed IS NULL OR indexing_status = 'unavailable', 'pending', 'stale'), queue_source = 'manual', updated_at = %s WHERE {$where}", self::now() ) );
		}
		return $n;
	}

	/* ====================================================================
	 * Inclusion, availability, deletion.
	 * ================================================================== */

	/**
	 * Excludes or includes records.
	 *
	 * Excluding keeps all scanner data and overrides: the record is only
	 * flagged, stops being retrievable and is skipped by scans. Including it
	 * again makes it available; it is queued for reindexing if its source
	 * changed meanwhile or it has never been indexed.
	 *
	 * @param int[] $ids     Record IDs.
	 * @param bool  $exclude Exclude (true) or include (false).
	 * @return int Records changed.
	 */
	public static function set_excluded( array $ids, $exclude ) {
		global $wpdb;
		$t       = self::t();
		$changed = 0;
		$now     = self::now();
		foreach ( array_chunk( array_filter( array_map( 'absint', $ids ) ), 500 ) as $chunk ) {
			$in = implode( ',', $chunk );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( $exclude ) {
				$changed += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET is_excluded = 1, queue_source = '', indexing_status = IF(indexing_status = 'processing', IF(last_indexed IS NULL, 'pending', 'stale'), indexing_status), updated_at = %s WHERE id IN ({$in}) AND is_excluded = 0", $now ) );
			} else {
				$changed += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET is_excluded = 0, updated_at = %s WHERE id IN ({$in}) AND is_excluded = 1", $now ) );
				$wpdb->query( "UPDATE {$t} SET indexing_status = IF(last_indexed IS NULL OR indexing_status = 'unavailable', 'pending', 'stale'), queue_source = 'manual' WHERE id IN ({$in}) AND (last_indexed IS NULL OR extracted_content IS NULL OR source_modified > last_indexed OR indexing_status IN ('pending','stale','unavailable'))" ); // Integer list only (absint); no placeholders, so not prepared (1.3.0 passed it to prepare() and caused a notice).
			}
			// phpcs:enable
			// Search index (1.4.0): excluded content leaves the index at once.
			if ( class_exists( 'AICXA_Search_Index' ) ) {
				AICXA_Search_Index::on_excluded( $chunk, (bool) $exclude );
			}
		}
		return $changed;
	}

	/**
	 * Handles a record whose source is no longer indexable.
	 *
	 * Records with administrator overrides or an exclusion are kept (status
	 * "unavailable", no chunks, not retrievable) so the administrator's work is
	 * not lost if the content is published again. Other records are deleted.
	 * A permanently deleted source always deletes the record.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $reason  Reason code from AICXA_Eligibility::check().
	 * @return string deleted|kept|none
	 */
	public static function source_unavailable( $post_id, $reason ) {
		global $wpdb;
		$row = self::find_by_post( $post_id );
		if ( ! $row ) {
			return 'none';
		}
		if ( 'not_found' === $reason || ( ! (int) $row->has_override && ! (int) $row->is_excluded ) ) {
			self::delete( (int) $row->id );
			return 'deleted';
		}
		$post   = get_post( $post_id );
		$status = $post ? $post->post_status : 'missing';
		if ( $post && 'publish' === $status ) {
			$map    = array(
				'password_protected'     => 'password',
				'hidden_product'         => 'hidden',
				'noindex'                => 'noindex',
				'excluded_in_settings'   => 'excluded',
				'post_type_not_selected' => 'type_off',
				'store_system_page'      => 'system',
			);
			$status = isset( $map[ $reason ] ) ? $map[ $reason ] : 'blocked';
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t(),
			array(
				'indexing_status' => 'unavailable',
				'source_status'   => $status,
				'queue_source'    => '',
				'locked_until'    => null,
				'error_message'   => AICXA_Eligibility::reason_label( $reason ),
				'updated_at'      => self::now(),
			),
			array( 'id' => $row->id )
		);
		$wpdb->delete( AICXA_Database::table( 'knowledge_chunks' ), array( 'knowledge_id' => $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( class_exists( 'AICXA_Search_Index' ) && AICXA_Search_Index::tables_installed() ) {
			AICXA_Search_Index::remove_knowledge( (int) $row->id ); // Unpublished, private, excluded…: out of the index at once.
		}
		return 'kept';
	}

	/**
	 * Deletes a record and its chunks. The source post is never touched.
	 *
	 * @param int $id Record ID.
	 * @return void
	 */
	public static function delete( $id ) {
		global $wpdb;
		$row = self::get( $id );
		$wpdb->delete( AICXA_Database::table( 'knowledge_chunks' ), array( 'knowledge_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::t(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		/**
		 * Fires after a knowledge record is deleted.
		 *
		 * @param int $knowledge_id Record ID.
		 * @param int $post_id      Source post ID (0 if unknown).
		 */
		do_action( 'aicxa_knowledge_record_deleted', (int) $id, $row ? (int) $row->post_id : 0 );
	}

	/**
	 * Deletes the record for a post, if any.
	 *
	 * @param int $post_id Post ID.
	 * @return bool Whether a record was deleted.
	 */
	public static function delete_for_post( $post_id ) {
		$row = self::find_by_post( $post_id );
		if ( ! $row ) {
			return false;
		}
		self::delete( (int) $row->id );
		return true;
	}

	/* ====================================================================
	 * Overrides and effective content.
	 * ================================================================== */

	/**
	 * Decoded structured data.
	 *
	 * @param object $row Record.
	 * @return array
	 */
	public static function structured( $row ) {
		$data = json_decode( (string) $row->structured_data, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Decoded manual data (product overrides, excluded variations).
	 *
	 * @param object $row Record.
	 * @return array
	 */
	public static function manual_data( $row ) {
		$data = json_decode( (string) $row->manual_data, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Whether the record's product data supports field overrides (Milestone 3 structure).
	 *
	 * @param array $structured Structured data.
	 * @return bool
	 */
	public static function product_supports_overrides( array $structured ) {
		return isset( $structured['product']['data_version'] ) && (int) $structured['product']['data_version'] >= 2 && array_key_exists( 'body_text', $structured );
	}

	/**
	 * The record as visitors-facing retrieval would see it: overrides applied.
	 *
	 * @param object $row Record.
	 * @return array title, content, product (merged) or null, overrides (list), needs_review, has_override.
	 */
	public static function effective( $row ) {
		$structured = self::structured( $row );
		$manual     = self::manual_data( $row );
		$overrides  = array();

		$title = $row->title;
		if ( null !== $row->manual_title && '' !== $row->manual_title ) {
			$title       = $row->manual_title;
			$overrides[] = 'title';
		}

		$has_manual_content = null !== $row->manual_content && '' !== $row->manual_content;
		if ( $has_manual_content ) {
			$overrides[] = 'content';
		}

		$product = null;
		if ( isset( $structured['product'] ) && is_array( $structured['product'] ) ) {
			$product = $structured['product'];
			foreach ( (array) ( isset( $manual['product'] ) ? $manual['product'] : array() ) as $key => $value ) {
				$product[ $key ] = $value;
				$overrides[]     = 'product:' . $key;
			}
			if ( ! empty( $manual['excluded_variations'] ) ) {
				$product['excluded_variations'] = array_map( 'intval', (array) $manual['excluded_variations'] );
				$overrides[]                    = 'variations';
			}
		}

		if ( $product && self::product_supports_overrides( $structured ) ) {
			$body = $has_manual_content ? (string) $row->manual_content : (string) $structured['body_text'];
			if ( ! empty( $manual['product']['short_description'] ) && ! $has_manual_content ) {
				$body = self::replace_summary( $body, (string) $manual['product']['short_description'] );
			}
			$facts   = AICXA_Html_Normalizer::to_text( AICXA_Product_Facts::nodes( $product ) );
			$content = trim( $facts . "\n\n" . $body );
		} else {
			$content = $has_manual_content ? (string) $row->manual_content : (string) $row->extracted_content;
		}

		$has_override = ! empty( $overrides );

		return array(
			'title'        => $title,
			'content'      => $content,
			'product'      => $product,
			'overrides'    => $overrides,
			'has_override' => $has_override,
			'needs_review' => $has_override && '' !== (string) $row->manual_base_hash && $row->manual_base_hash !== $row->content_hash,
		);
	}

	/**
	 * Replaces the "## Summary" section of a product body with an overridden short description.
	 *
	 * @param string $body    Body text.
	 * @param string $summary New short description.
	 * @return string
	 */
	private static function replace_summary( $body, $summary ) {
		$heading = '## ' . __( 'Summary', 'ai-customer-experience' );
		$section = $heading . "\n\n" . trim( $summary );
		if ( false === strpos( $body, $heading ) ) {
			return trim( $section . "\n\n" . $body );
		}
		return (string) preg_replace( '/' . preg_quote( $heading, '/' ) . '\R\R.*?(?=\R\R## |\z)/s', str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $section ), $body, 1 );
	}

	/**
	 * Saves administrator overrides. A field equal to the scanner value, or
	 * empty, is treated as "no override".
	 *
	 * @param int   $id      Record ID.
	 * @param array $input   title (string), content (string), product (array), excluded_variations (int[]).
	 * @param int   $user_id Editing user.
	 * @return array|WP_Error List of overridden fields.
	 */
	public static function save_override( $id, array $input, $user_id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'aicxa_not_found', __( 'Record not found.', 'ai-customer-experience' ) );
		}
		$structured = self::structured( $row );
		$is_product = isset( $structured['product'] ) && self::product_supports_overrides( $structured );

		$title = array_key_exists( 'title', $input ) ? sanitize_text_field( (string) $input['title'] ) : (string) $row->manual_title;
		$title = ( '' === trim( $title ) || sanitize_text_field( (string) $row->title ) === $title ) ? null : $title;

		$base_text = $is_product ? (string) $structured['body_text'] : (string) $row->extracted_content;
		$content   = array_key_exists( 'content', $input ) ? self::clean_text( $input['content'] ) : (string) $row->manual_content;
		$content   = ( '' === trim( $content ) || self::clean_text( $base_text ) === $content ) ? null : $content;

		$manual = self::manual_data( $row );
		if ( $is_product && array_key_exists( 'product', $input ) ) {
			// Merge: fields sent are set (or cleared when empty / equal to the scanner value);
			// fields not sent keep their current override.
			$fields  = AICXA_Product_Facts::overridable_fields();
			$product = isset( $manual['product'] ) ? (array) $manual['product'] : array();
			foreach ( (array) $input['product'] as $key => $value ) {
				if ( ! isset( $fields[ $key ] ) ) {
					continue;
				}
				$value = 'short_description' === $key ? self::clean_text( $value ) : sanitize_text_field( (string) $value );
				if ( 'stock_status' === $key && '' !== $value && ! isset( AICXA_Product_Facts::stock_labels()[ $value ] ) ) {
					continue;
				}
				$original = isset( $structured['product'][ $key ] ) ? (string) $structured['product'][ $key ] : '';
				$original = 'short_description' === $key ? self::clean_text( $original ) : sanitize_text_field( $original );
				if ( '' !== trim( $value ) && $value !== $original ) {
					$product[ $key ] = $value;
				} else {
					unset( $product[ $key ] );
				}
			}
			$manual['product'] = $product;
		}
		if ( $is_product && array_key_exists( 'excluded_variations', $input ) ) {
			$known                         = array_map( 'intval', wp_list_pluck( (array) $structured['product']['variations'], 'id' ) );
			$manual['excluded_variations'] = array_values( array_intersect( array_map( 'intval', (array) $input['excluded_variations'] ), $known ) );
		}
		$manual = array_filter( $manual );

		$has = null !== $title || null !== $content || ! empty( $manual );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t(),
			array(
				'manual_title'      => $title,
				'manual_content'    => $content,
				'manual_data'       => $manual ? wp_json_encode( $manual ) : null,
				'has_override'      => $has ? 1 : 0,
				'manual_base_hash'  => $has ? (string) $row->content_hash : '',
				'manual_updated_at' => $has ? self::now() : null,
				'manual_user_id'    => $has ? (int) $user_id : 0,
				'updated_at'        => self::now(),
			),
			array( 'id' => $id )
		);

		self::sync_sku( $id );
		self::rebuild_chunks( $id );
		$effective = self::effective( self::get( $id ) );

		/**
		 * Fires after an administrator saved or cleared overrides.
		 *
		 * @param int   $knowledge_id Record ID.
		 * @param array $overrides    Overridden fields.
		 */
		do_action( 'aicxa_knowledge_override_saved', (int) $id, $effective['overrides'] );

		return $effective['overrides'];
	}

	/**
	 * Restores scanner values for one override or all of them.
	 *
	 * @param int    $id    Record ID.
	 * @param string $field title|content|variations|product:<key>|all.
	 * @return array|WP_Error Remaining overrides.
	 */
	public static function restore_override( $id, $field ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'aicxa_not_found', __( 'Record not found.', 'ai-customer-experience' ) );
		}
		$manual = self::manual_data( $row );
		$input  = array(
			'title'   => (string) $row->manual_title,
			'content' => (string) $row->manual_content,
		);
		if ( 'all' === $field ) {
			$input = array(
				'title'               => '',
				'content'             => '',
				'product'             => array_fill_keys( array_keys( isset( $manual['product'] ) ? (array) $manual['product'] : array() ), '' ),
				'excluded_variations' => array(),
			);
		} elseif ( 'title' === $field || 'content' === $field ) {
			$input[ $field ] = '';
		} elseif ( 'variations' === $field ) {
			$input['excluded_variations'] = array();
		} elseif ( 0 === strpos( $field, 'product:' ) ) {
			$input['product'] = array( substr( $field, 8 ) => '' );
		} else {
			return new WP_Error( 'aicxa_bad_field', __( 'Unknown field.', 'ai-customer-experience' ) );
		}
		return self::save_override( $id, $input, (int) $row->manual_user_id );
	}

	/**
	 * Marks an override as reviewed after the source changed.
	 *
	 * @param int $id Record ID.
	 * @return void
	 */
	public static function acknowledge_review( $id ) {
		global $wpdb;
		$t = self::t();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET manual_base_hash = content_hash WHERE id = %d AND has_override = 1", $id ) );
	}

	/**
	 * Normalizes edited text: strips tags, keeps line breaks, unifies newlines.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	private static function clean_text( $text ) {
		$text = sanitize_textarea_field( (string) $text );
		$text = preg_replace( "/\r\n?/", "\n", $text );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	/**
	 * Keeps the searchable SKU column in sync with the effective SKU.
	 *
	 * @param int $id Record ID.
	 * @return void
	 */
	private static function sync_sku( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return;
		}
		$eff = self::effective( $row );
		$sku = $eff['product'] && isset( $eff['product']['sku'] ) ? mb_substr( (string) $eff['product']['sku'], 0, 100 ) : '';
		if ( $sku !== $row->sku ) {
			$wpdb->update( self::t(), array( 'sku' => $sku ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/* ====================================================================
	 * Chunks.
	 * ================================================================== */

	/**
	 * Regenerates chunks from the effective content.
	 *
	 * @param int        $id    Record ID.
	 * @param array|null $nodes Extracted nodes to use when there are no overrides.
	 * @return void
	 */
	public static function rebuild_chunks( $id, $nodes = null ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return;
		}
		if ( 'unavailable' === $row->indexing_status ) {
			self::replace_chunks( $id, array() );
			return;
		}
		$eff = self::effective( $row );
		if ( $eff['has_override'] ) {
			self::replace_chunks( $id, AICXA_Chunker::chunk( AICXA_Html_Normalizer::from_text( $eff['content'] ) ), 'manual' );
			return;
		}
		if ( null === $nodes ) {
			$nodes = AICXA_Html_Normalizer::from_text( (string) $row->extracted_content );
		}
		self::replace_chunks( $id, AICXA_Chunker::chunk( $nodes ), 'extracted' );
	}

	/**
	 * Replaces all chunks of a record.
	 *
	 * @param int    $id     Record ID.
	 * @param array  $chunks Chunks.
	 * @param string $source extracted|manual.
	 * @return int[] New chunk IDs.
	 */
	public static function replace_chunks( $id, array $chunks, $source = 'extracted' ) {
		global $wpdb;
		$t   = AICXA_Database::table( 'knowledge_chunks' );
		$now = self::now();
		$wpdb->delete( $t, array( 'knowledge_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = array();
		foreach ( $chunks as $chunk ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$t,
				array(
					'knowledge_id' => $id,
					'chunk_index'  => $chunk['chunk_index'],
					'heading_path' => $chunk['heading_path'],
					'content'      => $chunk['content'],
					'char_count'   => $chunk['char_count'],
					'chunk_hash'   => $chunk['chunk_hash'],
					'chunk_source' => $source,
					'created_at'   => $now,
				)
			);
			$ids[] = (int) $wpdb->insert_id;
		}

		/**
		 * Fires after a record's chunks are replaced. Phase 2 embedding
		 * generation can attach here.
		 *
		 * @param int   $knowledge_id Record ID.
		 * @param int[] $chunk_ids    New chunk IDs.
		 */
		do_action( 'aicxa_knowledge_chunks_saved', $id, $ids );

		return $ids;
	}

	/**
	 * Chunks of a record.
	 *
	 * @param int $id Record ID.
	 * @return object[]
	 */
	public static function chunks( $id ) {
		global $wpdb;
		$t = AICXA_Database::table( 'knowledge_chunks' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, chunk_index, heading_path, content, char_count, chunk_source FROM {$t} WHERE knowledge_id = %d ORDER BY chunk_index ASC", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/* ====================================================================
	 * Retrieval contract: used by the local chat search (AICXA_Retriever) and by Phase 2.
	 * ================================================================== */

	/**
	 * SQL condition (alias k) for records that may be used for visitor-facing
	 * retrieval: included, source published, content indexed.
	 *
	 * @return string
	 */
	public static function retrievable_where() {
		// 'pending' with last_indexed set: a published page was edited and waits to be
		// re-indexed; its previous chunks stay searchable until then (as for 'stale').
		// Pages that become private, draft or excluded lose their chunks at once.
		return "k.is_excluded = 0 AND k.source_status = 'publish' AND k.last_indexed IS NOT NULL AND k.indexing_status IN ('indexed','stale','processing','pending')";
	}

	/**
	 * SQL condition (alias k) for records that may be quoted in chat answers:
	 * retrievable, and of a content type selected under "Content types used in
	 * chat answers". Other sources (not posts) are not affected.
	 *
	 * @return string
	 */
	public static function answer_where() {
		$types = array_filter( array_map( 'sanitize_key', (array) AICXA_Settings::get( 'answer_post_types', array() ) ) );
		$in    = $types ? "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'" : "''";
		return self::retrievable_where() . " AND ( k.source_type <> 'post' OR k.post_type IN ({$in}) )";
	}

	/**
	 * Whether a record is used in chat answers, and why not.
	 *
	 * @param object $row Knowledge record.
	 * @return array{0:bool,1:string} Used, explanation.
	 */
	public static function answer_status( $row ) {
		$row         = (object) array_merge(
			array(
				'is_excluded'     => 0,
				'source_status'   => '',
				'last_indexed'    => null,
				'indexing_status' => '',
				'source_type'     => 'post',
				'post_type'       => '',
			),
			(array) $row
		);
		$retrievable = ! (int) $row->is_excluded && 'publish' === $row->source_status && ! empty( $row->last_indexed ) && in_array( $row->indexing_status, array( 'indexed', 'stale', 'processing', 'pending' ), true );
		if ( (int) $row->is_excluded ) {
			return array( false, __( 'Not used in chat answers: excluded by an administrator.', 'ai-customer-experience' ) );
		}
		if ( 'publish' !== $row->source_status ) {
			return array( false, __( 'Not used in chat answers: the source content is not public.', 'ai-customer-experience' ) );
		}
		if ( ! $retrievable ) {
			return array( false, __( 'Not used in chat answers: not indexed yet.', 'ai-customer-experience' ) );
		}
		if ( 'post' === $row->source_type && ! in_array( $row->post_type, (array) AICXA_Settings::get( 'answer_post_types', array() ), true ) ) {
			return array( false, __( 'Not used in chat answers: this content type is turned off under Settings → Content Scanner → Content types used in chat answers.', 'ai-customer-experience' ) );
		}
		return array( true, __( 'Used in chat answers.', 'ai-customer-experience' ) );
	}

	/**
	 * Number of records used in chat answers.
	 *
	 * @return int
	 */
	public static function answer_count() {
		global $wpdb;
		$t = self::t();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} k WHERE " . self::answer_where() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- constant conditions; type names are sanitized keys.
	}

	/**
	 * Retrievable chunks, paged. Phase 2 can build embeddings from these.
	 *
	 * @param int $limit  Page size.
	 * @param int $offset Offset.
	 * @return object[] chunk id, knowledge_id, post_id, title (effective), source_url, heading_path, content.
	 */
	public static function retrievable_chunks( $limit = 100, $offset = 0 ) {
		global $wpdb;
		$t     = self::t();
		$c     = AICXA_Database::table( 'knowledge_chunks' );
		$where = self::retrievable_where();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.knowledge_id, k.post_id, COALESCE(NULLIF(k.manual_title,''), k.title) AS title, k.source_url, c.heading_path, c.content FROM {$c} c INNER JOIN {$t} k ON k.id = c.knowledge_id WHERE {$where} ORDER BY c.id ASC LIMIT %d OFFSET %d", $limit, $offset ) );
	}

	/* ====================================================================
	 * Statistics and listings.
	 * ================================================================== */

	/**
	 * Counts by status plus queue information (scanner screen).
	 *
	 * Status counts cover included records; "excluded" counts excluded records.
	 *
	 * @return array
	 */
	public static function counts() {
		global $wpdb;
		$t    = self::t();
		$rows = $wpdb->get_results( "SELECT indexing_status, queue_source, is_excluded, COUNT(*) AS c FROM {$t} GROUP BY indexing_status, queue_source, is_excluded", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		$out                 = array_fill_keys( self::STATUSES, 0 );
		$out['excluded']     = 0;
		$out['total']        = 0;
		$out['queued_scan']  = 0;
		$out['queued_other'] = 0;
		foreach ( (array) $rows as $row ) {
			$c             = (int) $row['c'];
			$out['total'] += $c;
			if ( (int) $row['is_excluded'] ) {
				$out['excluded'] += $c;
				continue;
			}
			if ( isset( $out[ $row['indexing_status'] ] ) ) {
				$out[ $row['indexing_status'] ] += $c;
			}
			if ( in_array( $row['indexing_status'], array( 'pending', 'stale', 'processing' ), true ) ) {
				if ( 'scan' === $row['queue_source'] ) {
					$out['queued_scan'] += $c;
				} elseif ( in_array( $row['queue_source'], array( 'auto', 'manual' ), true ) ) {
					$out['queued_other'] += $c;
				}
			}
		}
		$out['done'] = $out['indexed'] + $out['failed'] + $out['unavailable'] + $out['excluded'];
		return $out;
	}

	/**
	 * Knowledge Base dashboard statistics, from one aggregate query.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;
		$t = self::t();
		// Constant query on the plugin's own table; no input.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			"SELECT COUNT(*) AS total,
				SUM(post_type = 'page' AND source_status = 'publish') AS pages,
				SUM(post_type = 'post' AND source_status = 'publish') AS posts,
				SUM(post_type = 'product' AND source_status = 'publish') AS products,
				SUM(post_type NOT IN ('page','post','product') AND source_status = 'publish') AS custom,
				SUM(extractor = 'elementor') AS elementor,
				SUM(content_role = 'faq') AS faq,
				SUM(is_excluded = 1) AS excluded,
				SUM(has_override = 1) AS overridden,
				SUM(is_excluded = 0 AND (indexing_status IN ('pending','stale','failed','unavailable') OR (has_override = 1 AND manual_base_hash <> '' AND manual_base_hash <> content_hash))) AS attention,
				SUM(is_excluded = 0 AND indexing_status IN ('pending','stale')) AS reindex,
				SUM(is_excluded = 0 AND indexing_status = 'failed') AS failed,
				SUM(indexing_status = 'unavailable') AS unavailable,
				SUM(has_override = 1 AND manual_base_hash <> '' AND manual_base_hash <> content_hash) AS review,
				MAX(last_indexed) AS last_indexed
			FROM {$t}",
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $row as $key => $value ) {
			$out[ $key ] = 'last_indexed' === $key ? (string) $value : (int) $value;
		}
		$retrievable        = self::retrievable_where();
		$out['retrievable'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} k WHERE {$retrievable}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		return $out;
	}

	/**
	 * Paged list for the scanner screen.
	 *
	 * @param array $args search, status, post_type, page, per_page.
	 * @return array{items:object[],total:int}
	 */
	public static function query( array $args ) {
		$status = isset( $args['status'] ) ? $args['status'] : '';
		return self::kb_query(
			array(
				'search'       => isset( $args['search'] ) ? $args['search'] : '',
				'search_in'    => 'title_url',
				'status'       => 'excluded' === $status ? '' : $status,
				'inclusion'    => 'excluded' === $status ? 'excluded' : '',
				'content_type' => isset( $args['post_type'] ) ? $args['post_type'] : '',
				'orderby'      => 'status',
				'page'         => isset( $args['page'] ) ? $args['page'] : 1,
				'per_page'     => isset( $args['per_page'] ) ? $args['per_page'] : 20,
			)
		);
	}

	/**
	 * Searchable, filterable, sortable, paged knowledge-base listing.
	 * Large text columns are never selected; only one page is loaded.
	 *
	 * @param array $args {
	 *     @type string $search       Search term.
	 *     @type string $search_in    all|title|content|sku|title_url.
	 *     @type string $content_type Post type, or "custom" for custom post types.
	 *     @type string $source_status publish|draft|private|…|unavailable.
	 *     @type string $inclusion    included|excluded.
	 *     @type string $status       Indexing status, "queued", "attention", "review" or "overridden".
	 *     @type string $extractor    blocks|elementor|woocommerce.
	 *     @type string $role         faq|product|service|page|post|other.
	 *     @type string $date_field   last_indexed|source_modified.
	 *     @type string $date_from    Y-m-d.
	 *     @type string $date_to      Y-m-d.
	 *     @type string $orderby      title|source_modified|last_indexed|status.
	 *     @type string $order        asc|desc.
	 *     @type int    $page         Page.
	 *     @type int    $per_page     Per page (max 100).
	 * }
	 * @return array{items:object[],total:int}
	 */
	public static function kb_query( array $args ) {
		global $wpdb;
		$t  = self::t();
		$ct = AICXA_Database::table( 'knowledge_chunks' );
		$a  = wp_parse_args(
			$args,
			array(
				'search'        => '',
				'search_in'     => 'all',
				'content_type'  => '',
				'source_status' => '',
				'inclusion'     => '',
				'status'        => '',
				'extractor'     => '',
				'role'          => '',
				'date_field'    => 'last_indexed',
				'date_from'     => '',
				'date_to'       => '',
				'orderby'       => 'last_indexed',
				'order'         => 'desc',
				'page'          => 1,
				'per_page'      => 20,
			)
		);

		$where  = array( '1=1' );
		$params = array();

		$term = trim( (string) $a['search'] );
		if ( '' !== $term ) {
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			switch ( $a['search_in'] ) {
				case 'title':
					$where[] = '(k.title LIKE %s OR k.manual_title LIKE %s)';
					array_push( $params, $like, $like );
					break;
				case 'content':
					$where[] = '(k.extracted_content LIKE %s OR k.manual_content LIKE %s)';
					array_push( $params, $like, $like );
					break;
				case 'sku':
					// Product SKU column, plus variation SKUs inside the product data.
					$where[] = "(k.sku LIKE %s OR (k.post_type = 'product' AND k.structured_data LIKE %s))";
					array_push( $params, $like, '%"sku":"' . $wpdb->esc_like( str_replace( '/', '\\/', $term ) ) . '%' );
					break;
				case 'title_url':
					$where[] = '(k.title LIKE %s OR k.manual_title LIKE %s OR k.source_url LIKE %s)';
					array_push( $params, $like, $like, $like );
					break;
				default:
					$where[] = '(k.title LIKE %s OR k.manual_title LIKE %s OR k.sku LIKE %s OR k.extracted_content LIKE %s OR k.manual_content LIKE %s)';
					array_push( $params, $like, $like, $like, $like, $like );
			}
		}

		if ( 'custom' === $a['content_type'] ) {
			$where[] = "k.post_type NOT IN ('page','post','product')";
		} elseif ( '' !== $a['content_type'] ) {
			$where[]  = 'k.post_type = %s';
			$params[] = sanitize_key( $a['content_type'] );
		}
		if ( '' !== $a['source_status'] ) {
			$where[]  = 'k.source_status = %s';
			$params[] = sanitize_key( $a['source_status'] );
		}
		if ( 'excluded' === $a['inclusion'] ) {
			$where[] = 'k.is_excluded = 1';
		} elseif ( 'included' === $a['inclusion'] ) {
			$where[] = 'k.is_excluded = 0';
		}
		switch ( $a['status'] ) {
			case '':
				break;
			case 'queued':
				$where[] = "k.indexing_status IN ('pending','stale','processing')";
				break;
			case 'attention':
				$where[] = "k.is_excluded = 0 AND (k.indexing_status IN ('pending','stale','failed','unavailable') OR (k.has_override = 1 AND k.manual_base_hash <> '' AND k.manual_base_hash <> k.content_hash))";
				break;
			case 'review':
				$where[] = "k.has_override = 1 AND k.manual_base_hash <> '' AND k.manual_base_hash <> k.content_hash";
				break;
			case 'overridden':
				$where[] = 'k.has_override = 1';
				break;
			default:
				$where[]  = 'k.indexing_status = %s';
				$params[] = sanitize_key( $a['status'] );
		}
		if ( '' !== $a['extractor'] ) {
			$where[]  = 'k.extractor = %s';
			$params[] = sanitize_key( $a['extractor'] );
		}
		if ( '' !== $a['role'] ) {
			$where[]  = 'k.content_role = %s';
			$params[] = sanitize_key( $a['role'] );
		}
		$date_col = 'source_modified' === $a['date_field'] ? 'k.source_modified' : 'k.last_indexed';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $a['date_from'] ) ) {
			$where[]  = "{$date_col} >= %s";
			$params[] = $a['date_from'] . ' 00:00:00';
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $a['date_to'] ) ) {
			$where[]  = "{$date_col} <= %s";
			$params[] = $a['date_to'] . ' 23:59:59';
		}

		$dir       = 'asc' === strtolower( (string) $a['order'] ) ? 'ASC' : 'DESC';
		$order     = array(
			'title'           => "COALESCE(NULLIF(k.manual_title,''), k.title) {$dir}, k.id {$dir}",
			'source_modified' => "k.source_modified {$dir}, k.id {$dir}",
			'last_indexed'    => "k.last_indexed {$dir}, k.id {$dir}",
			'status'          => "k.is_excluded ASC, FIELD(k.indexing_status,'failed','processing','pending','stale','unavailable','indexed'), k.updated_at DESC, k.id DESC",
		);
		$order_sql = isset( $order[ $a['orderby'] ] ) ? $order[ $a['orderby'] ] : $order['last_indexed'];

		$per_page = max( 1, min( 100, (int) $a['per_page'] ) );
		$page     = max( 1, (int) $a['page'] );
		$offset   = ( $page - 1 ) * $per_page;
		$sql_w    = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$count_sql = "SELECT COUNT(*) FROM {$t} k WHERE {$sql_w}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$list_sql = "SELECT k.id, k.post_id, k.post_type, k.content_role, k.title, k.manual_title, k.source_url, k.indexing_status, k.queue_source,
			k.is_excluded, k.has_override, (k.has_override = 1 AND k.manual_base_hash <> '' AND k.manual_base_hash <> k.content_hash) AS needs_review,
			k.extractor, k.source_status, k.source_type, k.sku, k.error_message, k.word_count, k.attempts, k.last_indexed, k.source_modified,
			(SELECT COUNT(*) FROM {$ct} c WHERE c.knowledge_id = k.id) AS chunk_count
			FROM {$t} k WHERE {$sql_w} ORDER BY {$order_sql} LIMIT %d OFFSET %d";
		$items    = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per_page, $offset ) ) ) );
		// phpcs:enable

		return array(
			'items' => (array) $items,
			'total' => $total,
		);
	}
}
