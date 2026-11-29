<?php
/**
 * Category SQL builders (DC1, DC6). Prefix-aware, prepared, deletable vs report-only.
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * Scan, preview and delete per category.
 */
final class Categories {

	const EXPIRED_TRANSIENTS   = 'expired_transients';
	const ORPHANED_POSTMETA    = 'orphaned_postmeta';
	const ORPHANED_COMMENTMETA = 'orphaned_commentmeta';
	const ORPHANED_TERM_REL    = 'orphaned_term_relationships';
	const ORPHANED_USERMETA    = 'orphaned_usermeta';
	const OLD_REVISIONS        = 'old_revisions';
	const OLD_AUTODRAFTS       = 'old_autodrafts';
	const OLD_TRASH_POSTS      = 'old_trash_posts';
	const SPAM_COMMENTS        = 'spam_comments';
	const OLD_TRASH_COMMENTS   = 'old_trash_comments';
	const EXPIRED_OEMBED       = 'expired_oembed';
	const AUTOLOAD_REPORT      = 'autoload_report';
	const OVERHEAD_REPORT      = 'overhead_report';

	const BATCH = 500;

	/**
	 * @return array<int,string>
	 */
	public static function deletable_ids() {
		return array(
			self::EXPIRED_TRANSIENTS,
			self::ORPHANED_POSTMETA,
			self::ORPHANED_COMMENTMETA,
			self::ORPHANED_TERM_REL,
			self::ORPHANED_USERMETA,
			self::OLD_REVISIONS,
			self::OLD_AUTODRAFTS,
			self::OLD_TRASH_POSTS,
			self::SPAM_COMMENTS,
			self::OLD_TRASH_COMMENTS,
			self::EXPIRED_OEMBED,
		);
	}

	/**
	 * @return array<int,string>
	 */
	public static function report_ids() {
		return array( self::AUTOLOAD_REPORT, self::OVERHEAD_REPORT );
	}

	/**
	 * @param string $id Category.
	 * @return string
	 */
	public static function label( $id ) {
		$labels = array(
			self::EXPIRED_TRANSIENTS   => __( 'Expired transients', 'iworksie-database-cleaner' ),
			self::ORPHANED_POSTMETA    => __( 'Orphaned post meta (post gone)', 'iworksie-database-cleaner' ),
			self::ORPHANED_COMMENTMETA => __( 'Orphaned comment meta', 'iworksie-database-cleaner' ),
			self::ORPHANED_TERM_REL    => __( 'Orphaned term relationships', 'iworksie-database-cleaner' ),
			self::ORPHANED_USERMETA    => __( 'Orphaned user meta (user gone)', 'iworksie-database-cleaner' ),
			self::OLD_REVISIONS        => __( 'Old post revisions (keep the last N per post)', 'iworksie-database-cleaner' ),
			self::OLD_AUTODRAFTS       => __( 'Auto-drafts older than 7 days', 'iworksie-database-cleaner' ),
			self::OLD_TRASH_POSTS      => __( 'Trashed posts older than 30 days', 'iworksie-database-cleaner' ),
			self::SPAM_COMMENTS        => __( 'Spam comments', 'iworksie-database-cleaner' ),
			self::OLD_TRASH_COMMENTS   => __( 'Trashed comments older than 30 days', 'iworksie-database-cleaner' ),
			self::EXPIRED_OEMBED       => __( 'Expired oEmbed cache', 'iworksie-database-cleaner' ),
			self::AUTOLOAD_REPORT      => __( 'Largest autoloaded options (report only)', 'iworksie-database-cleaner' ),
			self::OVERHEAD_REPORT      => __( 'Tables with overhead (report only)', 'iworksie-database-cleaner' ),
		);
		return isset( $labels[ $id ] ) ? $labels[ $id ] : $id;
	}

	/**
	 * Keep the newest $keep IDs; return the rest (DC unit-tested).
	 *
	 * @param array<int,int> $newest_first IDs newest first.
	 * @param int            $keep         Keep count.
	 * @return array<int,int>
	 */
	public static function drop_oldest_after_keep( $newest_first, $keep ) {
		$keep = max( 0, (int) $keep );
		return array_values( array_slice( array_map( 'intval', $newest_first ), $keep ) );
	}

	/**
	 * @param string $id Category.
	 * @return int
	 */
	public static function count( $id ) {
		global $wpdb;
		$keep = (int) Settings::get()['keep_revisions'];
		$now  = time();

		if ( self::EXPIRED_TRANSIENTS === $id ) {
			return self::count_expired_transients( $now );
		}
		if ( self::ORPHANED_POSTMETA === $id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- prefix tables.
		}
		if ( self::ORPHANED_COMMENTMETA === $id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_TERM_REL === $id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id LEFT JOIN {$wpdb->links} l ON l.link_id = tr.object_id WHERE p.ID IS NULL AND l.link_id IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_USERMETA === $id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} um LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id WHERE u.ID IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_REVISIONS === $id ) {
			return count( self::revision_ids_to_delete( $keep, 0 ) );
		}
		if ( self::OLD_AUTODRAFTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = %s AND post_date < %s", 'auto-draft', gmdate( 'Y-m-d H:i:s', $now - ( 7 * DAY_IN_SECONDS ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_POSTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = %s AND post_modified < %s", 'trash', gmdate( 'Y-m-d H:i:s', $now - ( 30 * DAY_IN_SECONDS ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::SPAM_COMMENTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = %s", 'spam' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_COMMENTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = %s AND comment_date < %s", 'trash', gmdate( 'Y-m-d H:i:s', $now - ( 30 * DAY_IN_SECONDS ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::EXPIRED_OEMBED === $id ) {
			$cut = (string) ( $now - DAY_IN_SECONDS );
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value < %s", $wpdb->esc_like( '_oembed_time_' ) . '%', $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return 0;
	}

	/**
	 * @param string $id    Category.
	 * @param int    $limit Rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function preview( $id, $limit = 50 ) {
		$limit = max( 1, min( 50, (int) $limit ) );
		if ( self::AUTOLOAD_REPORT === $id ) {
			return self::autoload_report();
		}
		if ( self::OVERHEAD_REPORT === $id ) {
			return self::overhead_report();
		}
		return self::rows( $id, 0, $limit );
	}

	/**
	 * @param string $id     Category.
	 * @param int    $offset Offset.
	 * @param int    $limit  Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows( $id, $offset, $limit ) {
		global $wpdb;
		$offset = max( 0, (int) $offset );
		$limit  = max( 1, (int) $limit );
		$keep   = (int) Settings::get()['keep_revisions'];
		$now    = time();

		if ( self::EXPIRED_TRANSIENTS === $id ) {
			return self::expired_transient_rows( $now, $offset, $limit );
		}
		if ( self::ORPHANED_POSTMETA === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_id AS id, pm.post_id, pm.meta_key AS k, LENGTH(pm.meta_value) AS bytes FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL ORDER BY pm.meta_id ASC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_COMMENTMETA === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT cm.meta_id AS id, cm.comment_id, cm.meta_key AS k, LENGTH(cm.meta_value) AS bytes FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL ORDER BY cm.meta_id ASC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_TERM_REL === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT tr.object_id AS id, tr.term_taxonomy_id FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id LEFT JOIN {$wpdb->links} l ON l.link_id = tr.object_id WHERE p.ID IS NULL AND l.link_id IS NULL ORDER BY tr.object_id ASC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_USERMETA === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT um.umeta_id AS id, um.user_id, um.meta_key AS k, LENGTH(um.meta_value) AS bytes FROM {$wpdb->usermeta} um LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id WHERE u.ID IS NULL ORDER BY um.umeta_id ASC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_REVISIONS === $id ) {
			$ids = array_slice( self::revision_ids_to_delete( $keep, 0 ), $offset, $limit );
			return self::posts_by_ids( $ids );
		}
		if ( self::OLD_AUTODRAFTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT ID AS id, post_title, post_date FROM {$wpdb->posts} WHERE post_status = %s AND post_date < %s ORDER BY ID ASC LIMIT %d OFFSET %d", 'auto-draft', gmdate( 'Y-m-d H:i:s', $now - ( 7 * DAY_IN_SECONDS ) ), $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_POSTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT ID AS id, post_title, post_modified FROM {$wpdb->posts} WHERE post_status = %s AND post_modified < %s ORDER BY ID ASC LIMIT %d OFFSET %d", 'trash', gmdate( 'Y-m-d H:i:s', $now - ( 30 * DAY_IN_SECONDS ) ), $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::SPAM_COMMENTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID AS id, comment_author, comment_date FROM {$wpdb->comments} WHERE comment_approved = %s ORDER BY comment_ID ASC LIMIT %d OFFSET %d", 'spam', $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_COMMENTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID AS id, comment_author, comment_date FROM {$wpdb->comments} WHERE comment_approved = %s AND comment_date < %s ORDER BY comment_ID ASC LIMIT %d OFFSET %d", 'trash', gmdate( 'Y-m-d H:i:s', $now - ( 30 * DAY_IN_SECONDS ) ), $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::EXPIRED_OEMBED === $id ) {
			$cut = (string) ( $now - DAY_IN_SECONDS );
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS id, post_id, meta_key AS k, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value < %s ORDER BY meta_id ASC LIMIT %d OFFSET %d", $wpdb->esc_like( '_oembed_time_' ) . '%', $cut, $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return array();
	}

	/**
	 * @param mixed $rows Query result.
	 * @return array<int,array<string,mixed>>
	 */
	private static function as_rows( $rows ) {
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete up to BATCH rows. Returns rows removed and approximate bytes.
	 *
	 * @param string $id Category.
	 * @return array{removed:int,bytes:int,done:bool}
	 */
	public static function delete_batch( $id ) {
		if ( ! in_array( $id, self::deletable_ids(), true ) ) {
			return array(
				'removed' => 0,
				'bytes'   => 0,
				'done'    => true,
			);
		}
		$rows = self::rows( $id, 0, self::BATCH );
		if ( ! is_array( $rows ) || ! $rows ) {
			return array(
				'removed' => 0,
				'bytes'   => 0,
				'done'    => true,
			);
		}
		$removed = 0;
		$bytes   = 0;
		foreach ( $rows as $row ) {
			$bytes += isset( $row['bytes'] ) ? (int) $row['bytes'] : 0;
			self::delete_row( $id, $row );
			++$removed;
		}
		return array(
			'removed' => $removed,
			'bytes'   => $bytes,
			'done'    => $removed < self::BATCH,
		);
	}

	/**
	 * @param string              $id  Category.
	 * @param array<string,mixed> $row Row.
	 * @return void
	 */
	private static function delete_row( $id, $row ) {
		global $wpdb;
		$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( self::EXPIRED_TRANSIENTS === $id ) {
			$name = isset( $row['k'] ) ? (string) $row['k'] : '';
			self::delete_transient_by_timeout_name( $name );
			return;
		}
		if ( self::ORPHANED_POSTMETA === $id && $rid ) {
			$wpdb->delete( $wpdb->postmeta, array( 'meta_id' => $rid ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return;
		}
		if ( self::ORPHANED_COMMENTMETA === $id && $rid ) {
			$wpdb->delete( $wpdb->commentmeta, array( 'meta_id' => $rid ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return;
		}
		if ( self::ORPHANED_TERM_REL === $id ) {
			$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->term_relationships,
				array(
					'object_id'        => $rid,
					'term_taxonomy_id' => isset( $row['term_taxonomy_id'] ) ? (int) $row['term_taxonomy_id'] : 0,
				),
				array( '%d', '%d' )
			);
			return;
		}
		if ( self::ORPHANED_USERMETA === $id && $rid ) {
			$wpdb->delete( $wpdb->usermeta, array( 'umeta_id' => $rid ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return;
		}
		if ( self::OLD_REVISIONS === $id && $rid && function_exists( 'wp_delete_post_revision' ) ) {
			wp_delete_post_revision( $rid );
			return;
		}
		if ( ( self::OLD_AUTODRAFTS === $id || self::OLD_TRASH_POSTS === $id ) && $rid ) {
			wp_delete_post( $rid, true );
			return;
		}
		if ( ( self::SPAM_COMMENTS === $id || self::OLD_TRASH_COMMENTS === $id ) && $rid ) {
			wp_delete_comment( $rid, true );
			return;
		}
		if ( self::EXPIRED_OEMBED === $id && $rid ) {
			$key = isset( $row['k'] ) ? (string) $row['k'] : '';
			$wpdb->delete( $wpdb->postmeta, array( 'meta_id' => $rid ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- orphan oembed timeout row.
			if ( 0 === strpos( $key, '_oembed_time_' ) ) {
				$cache_key = '_oembed_' . substr( $key, strlen( '_oembed_time_' ) );
				$post_id   = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
				if ( $post_id ) {
					$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- matching oembed cache key.
						$wpdb->postmeta,
						array(
							'post_id'  => $post_id,
							'meta_key' => $cache_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- delete exact oembed cache row.
						),
						array( '%d', '%s' )
					);
				}
			}
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function autoload_report() {
		global $wpdb;
		$total = $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results( "SELECT option_name AS k, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on') ORDER BY bytes DESC LIMIT 20", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$out   = array(
			array(
				'id'    => 'total',
				'k'     => __( 'Total autoloaded options size (bytes)', 'iworksie-database-cleaner' ),
				'bytes' => (int) $total,
			),
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function overhead_report() {
		global $wpdb;
		$status = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$out    = array();
		if ( ! is_array( $status ) ) {
			return $out;
		}
		foreach ( $status as $table ) {
			$free = isset( $table['Data_free'] ) ? (int) $table['Data_free'] : 0;
			if ( $free < 1 ) {
				continue;
			}
			$out[] = array(
				'k'     => isset( $table['Name'] ) ? (string) $table['Name'] : '',
				'bytes' => $free,
			);
		}
		return $out;
	}

	/**
	 * @param int $now Unix time.
	 * @return int
	 */
	private static function count_expired_transients( $now ) {
		global $wpdb;
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND option_value < %d AND option_value REGEXP '^[0-9]+$'", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( is_multisite() ) {
			$count += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s AND meta_value < %d AND meta_value REGEXP '^[0-9]+$'", $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return $count;
	}

	/**
	 * @param int $now    Unix.
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 * @return array<int,array<string,mixed>>
	 */
	private static function expired_transient_rows( $now, $offset, $limit ) {
		global $wpdb;
		return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT option_id AS id, option_name AS k, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND option_value < %d AND option_value REGEXP '^[0-9]+$' ORDER BY option_id ASC LIMIT %d OFFSET %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now, $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * @param string $timeout_name Timeout option name.
	 * @return void
	 */
	private static function delete_transient_by_timeout_name( $timeout_name ) {
		// Per-row core deletes so we can batch 500. delete_expired_transients() is all-or-nothing.
		if ( 0 === strpos( $timeout_name, '_site_transient_timeout_' ) ) {
			delete_site_transient( substr( $timeout_name, strlen( '_site_transient_timeout_' ) ) );
			return;
		}
		if ( 0 === strpos( $timeout_name, '_transient_timeout_' ) ) {
			delete_transient( substr( $timeout_name, strlen( '_transient_timeout_' ) ) );
		}
	}

	/**
	 * All revision IDs that are older than the keep-N newest per parent.
	 *
	 * @param int $keep  Keep last N.
	 * @param int $limit 0 = all.
	 * @return array<int,int>
	 */
	private static function revision_ids_to_delete( $keep, $limit ) {
		global $wpdb;
		$parents = $wpdb->get_col( $wpdb->prepare( "SELECT post_parent FROM {$wpdb->posts} WHERE post_type = %s GROUP BY post_parent HAVING COUNT(*) > %d", 'revision', $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$out     = array();
		if ( ! is_array( $parents ) ) {
			return $out;
		}
		foreach ( $parents as $parent ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d ORDER BY post_date DESC, ID DESC", 'revision', (int) $parent ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( ! is_array( $ids ) ) {
				continue;
			}
			foreach ( self::drop_oldest_after_keep( $ids, $keep ) as $id ) {
				$out[] = (int) $id;
				if ( $limit > 0 && count( $out ) >= $limit ) {
					return $out;
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<int,int> $ids IDs.
	 * @return array<int,array<string,mixed>>
	 */
	private static function posts_by_ids( $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$ids  = array_map( 'intval', $ids );
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( "SELECT r.ID AS id, r.post_parent, p.post_title FROM {$wpdb->posts} r LEFT JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.ID IN ({$in})", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs are integers.
		return is_array( $rows ) ? $rows : array();
	}
}
