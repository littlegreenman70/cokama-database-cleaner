<?php
/**
 * Scan, preview and delete helpers for each clean category.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Support;

/**
 * Prefix-aware SQL builders for deletable clutter and report-only views.
 */
final class Categories {

	const EXPIRED_TRANSIENTS      = 'expired_transients';
	const EXPIRED_SITE_TRANSIENTS = 'expired_site_transients';
	const ORPHANED_POSTMETA       = 'orphaned_postmeta';
	const ORPHANED_COMMENTMETA    = 'orphaned_commentmeta';
	const ORPHANED_TERM_REL       = 'orphaned_term_relationships';
	const ORPHANED_USERMETA       = 'orphaned_usermeta';
	const OLD_REVISIONS           = 'old_revisions';
	const OLD_AUTODRAFTS          = 'old_autodrafts';
	const OLD_TRASH_POSTS         = 'old_trash_posts';
	const SPAM_COMMENTS           = 'spam_comments';
	const OLD_TRASH_COMMENTS      = 'old_trash_comments';
	const EXPIRED_OEMBED          = 'expired_oembed';
	const AUTOLOAD_REPORT         = 'autoload_report';
	const OVERHEAD_REPORT         = 'overhead_report';

	const BATCH     = 500;
	const SPAM_DAYS = 15;

	/**
	 * Return every deletable category id, including network-only ones.
	 *
	 * @return array<int,string>
	 */
	public static function deletable_ids() {
		return array(
			self::EXPIRED_TRANSIENTS,
			self::EXPIRED_SITE_TRANSIENTS,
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
	 * Return category ids that share users, usermeta or sitemeta on multisite.
	 *
	 * @return array<int,string>
	 */
	public static function network_ids() {
		return array(
			self::ORPHANED_USERMETA,
			self::EXPIRED_SITE_TRANSIENTS,
		);
	}

	/**
	 * Return the low-risk categories allowed on the weekly schedule.
	 *
	 * @return array<int,string>
	 */
	public static function schedule_ids() {
		return array(
			self::EXPIRED_TRANSIENTS,
			self::EXPIRED_OEMBED,
			self::SPAM_COMMENTS,
		);
	}

	/**
	 * Return report-only category ids.
	 *
	 * @return array<int,string>
	 */
	public static function report_ids() {
		return array( self::AUTOLOAD_REPORT, self::OVERHEAD_REPORT );
	}

	/**
	 * Whether the current user may run network-level categories.
	 *
	 * @return bool
	 */
	public static function can_run_network_categories() {
		if ( ! is_multisite() ) {
			return false;
		}
		if ( ! is_main_site() ) {
			return false;
		}
		return current_user_can( 'manage_network_options' );
	}

	/**
	 * Whether a category is network-level on the current site.
	 *
	 * @param string $id Category.
	 * @return bool
	 */
	public static function is_network_category( $id ) {
		if ( ! is_multisite() ) {
			return false;
		}
		return in_array( $id, self::network_ids(), true );
	}

	/**
	 * Return category ids the current user may see and run.
	 *
	 * @return array<int,string>
	 */
	public static function allowed_ids() {
		$ids = self::deletable_ids();
		if ( ! is_multisite() ) {
			return array_values( array_diff( $ids, array( self::EXPIRED_SITE_TRANSIENTS ) ) );
		}
		if ( ! self::can_run_network_categories() ) {
			return array_values( array_diff( $ids, self::network_ids() ) );
		}
		return $ids;
	}

	/**
	 * Whether the current user may run a category (including reports).
	 *
	 * @param string $id Category.
	 * @return bool
	 */
	public static function user_can_run( $id ) {
		if ( in_array( $id, self::report_ids(), true ) ) {
			return current_user_can( 'manage_options' ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() );
		}
		if ( ! in_array( $id, self::deletable_ids(), true ) ) {
			return false;
		}
		if ( self::is_network_category( $id ) ) {
			return self::can_run_network_categories();
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}
		return current_user_can( 'manage_options' );
	}

	/**
	 * Return the trash age in days, honouring EMPTY_TRASH_DAYS when set.
	 *
	 * @return int
	 */
	public static function trash_days() {
		if ( defined( 'EMPTY_TRASH_DAYS' ) && EMPTY_TRASH_DAYS ) {
			return max( 1, (int) EMPTY_TRASH_DAYS );
		}
		return 30;
	}

	/**
	 * Return the maximum rows a confirmed count may grow to.
	 *
	 * @param int $confirmed Count the user saw.
	 * @return int
	 */
	public static function confirmed_cap( $confirmed ) {
		$confirmed = max( 0, (int) $confirmed );
		$slack     = (int) ceil( $confirmed * 0.1 );
		if ( $slack < 10 ) {
			$slack = 10;
		}
		return $confirmed + $slack;
	}

	/**
	 * Return a translatable label for a category.
	 *
	 * @param string $id Category.
	 * @return string
	 */
	public static function label( $id ) {
		$days   = self::trash_days();
		$labels = array(
			self::EXPIRED_TRANSIENTS      => __( 'Expired transients', 'cokama-database-cleaner' ),
			self::EXPIRED_SITE_TRANSIENTS => __( 'Expired site transients (network)', 'cokama-database-cleaner' ),
			self::ORPHANED_POSTMETA       => __( 'Orphaned post meta (post gone)', 'cokama-database-cleaner' ),
			self::ORPHANED_COMMENTMETA    => __( 'Orphaned comment meta', 'cokama-database-cleaner' ),
			self::ORPHANED_TERM_REL       => __( 'Orphaned term relationships', 'cokama-database-cleaner' ),
			self::ORPHANED_USERMETA       => __( 'Orphaned user meta (user gone)', 'cokama-database-cleaner' ),
			self::OLD_REVISIONS           => __( 'Old post revisions (keep the last N per post)', 'cokama-database-cleaner' ),
			self::OLD_AUTODRAFTS          => __( 'Auto-drafts older than 7 days', 'cokama-database-cleaner' ),
			self::OLD_TRASH_POSTS         => sprintf(
				/* translators: %d: number of days */
				__( 'Trashed posts older than %d days', 'cokama-database-cleaner' ),
				$days
			),
			self::SPAM_COMMENTS           => __( 'Spam comments older than 15 days', 'cokama-database-cleaner' ),
			self::OLD_TRASH_COMMENTS      => sprintf(
				/* translators: %d: number of days */
				__( 'Trashed comments older than %d days', 'cokama-database-cleaner' ),
				$days
			),
			self::EXPIRED_OEMBED          => __( 'Expired oEmbed cache', 'cokama-database-cleaner' ),
			self::AUTOLOAD_REPORT         => __( 'Largest autoloaded options (report only)', 'cokama-database-cleaner' ),
			self::OVERHEAD_REPORT         => __( 'Tables with overhead (report only)', 'cokama-database-cleaner' ),
		);
		return isset( $labels[ $id ] ) ? $labels[ $id ] : $id;
	}

	/**
	 * Return help text describing what is eligible and what else is removed.
	 *
	 * @param string $id Category.
	 * @return string
	 */
	public static function help( $id ) {
		$help = array(
			self::EXPIRED_TRANSIENTS      => __( 'Timeout rows whose timestamp is in the past, plus their matching value rows. Direct deletes so this still finishes when an object cache is in use. Orphaned timeout rows (value already gone) are included.', 'cokama-database-cleaner' ),
			self::EXPIRED_SITE_TRANSIENTS => __( 'Network site transients in sitemeta. Shown only to network admins on the main site.', 'cokama-database-cleaner' ),
			self::ORPHANED_POSTMETA       => __( 'Post meta whose post_id is not a row in posts. Meta on drafts and private posts is left alone.', 'cokama-database-cleaner' ),
			self::ORPHANED_COMMENTMETA    => __( 'Comment meta whose comment_id is not a row in comments.', 'cokama-database-cleaner' ),
			self::ORPHANED_TERM_REL       => __( 'Term relationships whose taxonomy is registered and attached only to post types (plus link_category for links), and whose object no longer exists. Taxonomies that are not registered right now, including those attached to users, are left alone.', 'cokama-database-cleaner' ),
			self::ORPHANED_USERMETA       => __( 'User meta whose user_id is not a row in users. On multisite this is network-level and only the network admin on the main site can run it.', 'cokama-database-cleaner' ),
			self::OLD_REVISIONS           => __( 'Revisions beyond the last N per post (N is the Keep revisions setting). The newest N are kept.', 'cokama-database-cleaner' ),
			self::OLD_AUTODRAFTS          => __( 'Auto-draft posts whose local post_date is older than 7 days. Newer auto-drafts are left alone.', 'cokama-database-cleaner' ),
			self::OLD_TRASH_POSTS         => __( 'Trashed posts whose trash date (_wp_trash_meta_time) is older than the trash window. Deleting a trashed post also removes its comments, meta, revisions and attachment files.', 'cokama-database-cleaner' ),
			self::SPAM_COMMENTS           => __( 'Comments marked spam whose GMT date is older than 15 days (Akismet\'s window). Newer spam is left alone.', 'cokama-database-cleaner' ),
			self::OLD_TRASH_COMMENTS      => __( 'Trashed comments whose GMT date is older than the trash window.', 'cokama-database-cleaner' ),
			self::EXPIRED_OEMBED          => __( 'oEmbed timeout rows older than one day, plus the matching _oembed_* cache row.', 'cokama-database-cleaner' ),
			self::AUTOLOAD_REPORT         => __( 'Largest autoloaded options. Report only; nothing is deleted.', 'cokama-database-cleaner' ),
			self::OVERHEAD_REPORT         => __( 'Table Data_free of 1 MB or more. On InnoDB this free space is often a shared tablespace, not reclaimable per table. Report only.', 'cokama-database-cleaner' ),
		);
		return isset( $help[ $id ] ) ? $help[ $id ] : '';
	}

	/**
	 * Keep the newest $keep IDs and return the rest.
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
	 * Count eligible rows for a category.
	 *
	 * @param string $id Category.
	 * @return int
	 */
	public static function count( $id ) {
		global $wpdb;
		$keep = (int) Settings::get()['keep_revisions'];
		$now  = time();

		if ( self::EXPIRED_TRANSIENTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND option_value < %d AND option_value REGEXP '^[0-9]+$'", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::EXPIRED_SITE_TRANSIENTS === $id ) {
			return self::count_expired_site_transients( $now );
		}
		if ( self::ORPHANED_POSTMETA === $id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_COMMENTMETA === $id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_TERM_REL === $id ) {
			return self::count_orphaned_term_rels();
		}
		if ( self::ORPHANED_USERMETA === $id ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} um LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id WHERE u.ID IS NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_REVISIONS === $id ) {
			return count( self::revision_ids_to_delete( $keep ) );
		}
		if ( self::OLD_AUTODRAFTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = %s AND post_date < %s", 'auto-draft', self::autodraft_cutoff() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_POSTS === $id ) {
			return self::count_old_trash_posts();
		}
		if ( self::SPAM_COMMENTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = %s AND comment_date_gmt < %s", 'spam', self::gmt_cutoff_days( self::SPAM_DAYS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_COMMENTS === $id ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = %s AND comment_date_gmt < %s", 'trash', self::gmt_cutoff_days( self::trash_days() ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::EXPIRED_OEMBED === $id ) {
			$cut = (string) ( $now - DAY_IN_SECONDS );
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value < %s", $wpdb->esc_like( '_oembed_time_' ) . '%', $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return 0;
	}

	/**
	 * Return a preview of up to 50 rows.
	 *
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
		return self::rows( $id, 0, $limit, 0, 0 );
	}

	/**
	 * Return eligible rows after a primary-key cursor.
	 *
	 * @param string $id         Category.
	 * @param int    $offset     Offset (used only when $after is 0).
	 * @param int    $limit      Limit.
	 * @param int    $after      Last processed primary key (exclusive).
	 * @param int    $after_ttid Last term_taxonomy_id for composite keys.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows( $id, $offset, $limit, $after = 0, $after_ttid = 0 ) {
		global $wpdb;
		$offset     = max( 0, (int) $offset );
		$limit      = max( 1, (int) $limit );
		$after      = max( 0, (int) $after );
		$after_ttid = max( 0, (int) $after_ttid );
		$keep       = (int) Settings::get()['keep_revisions'];
		$now        = time();

		if ( self::EXPIRED_TRANSIENTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT option_id AS id, option_name AS k, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND option_value < %d AND option_value REGEXP '^[0-9]+$' AND option_id > %d ORDER BY option_id ASC LIMIT %d OFFSET %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now, $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::EXPIRED_SITE_TRANSIENTS === $id ) {
			return self::expired_site_transient_rows( $now, $after, $limit, $after ? 0 : $offset );
		}
		if ( self::ORPHANED_POSTMETA === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_id AS id, pm.post_id, pm.meta_key AS k, LENGTH(pm.meta_value) AS bytes FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL AND pm.meta_id > %d ORDER BY pm.meta_id ASC LIMIT %d OFFSET %d", $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_COMMENTMETA === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT cm.meta_id AS id, cm.comment_id, cm.meta_key AS k, LENGTH(cm.meta_value) AS bytes FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL AND cm.meta_id > %d ORDER BY cm.meta_id ASC LIMIT %d OFFSET %d", $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::ORPHANED_TERM_REL === $id ) {
			return self::orphaned_term_rel_rows( $after, $after_ttid, $limit, $after ? 0 : $offset );
		}
		if ( self::ORPHANED_USERMETA === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT um.umeta_id AS id, um.user_id, um.meta_key AS k, LENGTH(um.meta_value) AS bytes FROM {$wpdb->usermeta} um LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id WHERE u.ID IS NULL AND um.umeta_id > %d ORDER BY um.umeta_id ASC LIMIT %d OFFSET %d", $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_REVISIONS === $id ) {
			$ids = self::revision_ids_after( $keep, $after, $limit, $after ? 0 : $offset );
			return self::posts_by_ids( $ids );
		}
		if ( self::OLD_AUTODRAFTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT ID AS id, post_title, post_date FROM {$wpdb->posts} WHERE post_status = %s AND post_date < %s AND ID > %d ORDER BY ID ASC LIMIT %d OFFSET %d", 'auto-draft', self::autodraft_cutoff(), $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_POSTS === $id ) {
			return self::old_trash_post_rows( $after, $limit, $after ? 0 : $offset );
		}
		if ( self::SPAM_COMMENTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID AS id, comment_author, comment_date_gmt FROM {$wpdb->comments} WHERE comment_approved = %s AND comment_date_gmt < %s AND comment_ID > %d ORDER BY comment_ID ASC LIMIT %d OFFSET %d", 'spam', self::gmt_cutoff_days( self::SPAM_DAYS ), $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::OLD_TRASH_COMMENTS === $id ) {
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT comment_ID AS id, comment_author, comment_date_gmt FROM {$wpdb->comments} WHERE comment_approved = %s AND comment_date_gmt < %s AND comment_ID > %d ORDER BY comment_ID ASC LIMIT %d OFFSET %d", 'trash', self::gmt_cutoff_days( self::trash_days() ), $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		if ( self::EXPIRED_OEMBED === $id ) {
			$cut = (string) ( $now - DAY_IN_SECONDS );
			return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS id, post_id, meta_key AS k, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value < %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d OFFSET %d", $wpdb->esc_like( '_oembed_time_' ) . '%', $cut, $after, $limit, $after ? 0 : $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return array();
	}

	/**
	 * Normalise a database result to a list of rows.
	 *
	 * @param mixed $rows Query result.
	 * @return array<int,array<string,mixed>>
	 */
	private static function as_rows( $rows ) {
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete up to BATCH rows after a primary-key cursor.
	 *
	 * Counts only rows that were actually removed. Stops the category if a
	 * non-empty batch removes 0 rows, so object-cache misses cannot spin.
	 *
	 * @param string $id         Category.
	 * @param int    $after      Last processed primary key (exclusive).
	 * @param int    $after_ttid Last term_taxonomy_id for composite keys.
	 * @param int    $budget     Maximum rows to remove this call.
	 * @return array{removed:int,bytes:int,done:bool,after:int,after_ttid:int,warning:string}
	 */
	public static function delete_batch( $id, $after = 0, $after_ttid = 0, $budget = 0 ) {
		$empty = array(
			'removed'    => 0,
			'bytes'      => 0,
			'done'       => true,
			'after'      => max( 0, (int) $after ),
			'after_ttid' => max( 0, (int) $after_ttid ),
			'warning'    => '',
		);
		if ( ! in_array( $id, self::deletable_ids(), true ) ) {
			return $empty;
		}
		$budget = (int) $budget;
		if ( $budget < 1 ) {
			$budget = self::BATCH;
		}
		$limit = min( self::BATCH, $budget );
		$rows  = self::rows( $id, 0, $limit, $after, $after_ttid );
		if ( ! is_array( $rows ) || ! $rows ) {
			return $empty;
		}
		$removed      = 0;
		$bytes        = 0;
		$last_id      = (int) $after;
		$last_ttid    = (int) $after_ttid;
		$ttids_by_tax = array();
		foreach ( $rows as $row ) {
			$last_id   = isset( $row['id'] ) ? (int) $row['id'] : $last_id;
			$last_ttid = isset( $row['term_taxonomy_id'] ) ? (int) $row['term_taxonomy_id'] : $last_ttid;
			$forced    = apply_filters( 'cokama_dc_row_deleted', null, $id, $row );
			if ( null !== $forced ) {
				$ok = (bool) $forced;
			} else {
				$ok = self::delete_row( $id, $row );
			}
			if ( ! $ok ) {
				continue;
			}
			$bytes += isset( $row['bytes'] ) ? (int) $row['bytes'] : 0;
			++$removed;
			if ( self::ORPHANED_TERM_REL === $id ) {
				$tax = isset( $row['taxonomy'] ) ? (string) $row['taxonomy'] : '';
				$tt  = isset( $row['term_taxonomy_id'] ) ? (int) $row['term_taxonomy_id'] : 0;
				if ( $tax && $tt ) {
					if ( ! isset( $ttids_by_tax[ $tax ] ) ) {
						$ttids_by_tax[ $tax ] = array();
					}
					$ttids_by_tax[ $tax ][] = $tt;
				}
			}
		}
		foreach ( $ttids_by_tax as $taxonomy => $ttids ) {
			if ( function_exists( 'wp_update_term_count_now' ) ) {
				wp_update_term_count_now( array_values( array_unique( $ttids ) ), $taxonomy );
			}
		}
		$warning = '';
		$done    = false;
		if ( 0 === $removed ) {
			$done    = true;
			$warning = __( 'Stopped this category because a batch removed 0 rows. Remaining rows were left in place.', 'cokama-database-cleaner' );
		} elseif ( count( $rows ) < $limit ) {
			$done = true;
		}
		return array(
			'removed'    => $removed,
			'bytes'      => $bytes,
			'done'       => $done,
			'after'      => $last_id,
			'after_ttid' => $last_ttid,
			'warning'    => $warning,
		);
	}

	/**
	 * Delete one eligible row. Returns true only when a row was actually removed.
	 *
	 * @param string              $id  Category.
	 * @param array<string,mixed> $row Row.
	 * @return bool
	 */
	private static function delete_row( $id, $row ) {
		global $wpdb;
		$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( self::EXPIRED_TRANSIENTS === $id ) {
			$name = isset( $row['k'] ) ? (string) $row['k'] : '';
			return self::delete_option_transient_pair( $name );
		}
		if ( self::EXPIRED_SITE_TRANSIENTS === $id ) {
			$name = isset( $row['k'] ) ? (string) $row['k'] : '';
			return self::delete_sitemeta_transient_pair( $name );
		}
		if ( self::ORPHANED_POSTMETA === $id && $rid ) {
			return (bool) delete_metadata_by_mid( 'post', $rid );
		}
		if ( self::ORPHANED_COMMENTMETA === $id && $rid ) {
			return (bool) delete_metadata_by_mid( 'comment', $rid );
		}
		if ( self::ORPHANED_TERM_REL === $id ) {
			$deleted = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->term_relationships,
				array(
					'object_id'        => $rid,
					'term_taxonomy_id' => isset( $row['term_taxonomy_id'] ) ? (int) $row['term_taxonomy_id'] : 0,
				),
				array( '%d', '%d' )
			);
			return false !== $deleted && (int) $deleted > 0;
		}
		if ( self::ORPHANED_USERMETA === $id && $rid ) {
			return (bool) delete_metadata_by_mid( 'user', $rid );
		}
		if ( self::OLD_REVISIONS === $id && $rid && function_exists( 'wp_delete_post_revision' ) ) {
			$result = wp_delete_post_revision( $rid );
			return (bool) $result;
		}
		if ( ( self::OLD_AUTODRAFTS === $id || self::OLD_TRASH_POSTS === $id ) && $rid ) {
			$result = wp_delete_post( $rid, true );
			return (bool) $result && ! get_post( $rid );
		}
		if ( ( self::SPAM_COMMENTS === $id || self::OLD_TRASH_COMMENTS === $id ) && $rid ) {
			$result = wp_delete_comment( $rid, true );
			return (bool) $result && ! get_comment( $rid );
		}
		if ( self::EXPIRED_OEMBED === $id && $rid ) {
			return self::delete_oembed_pair( $row );
		}
		return false;
	}

	/**
	 * Return the largest autoloaded options (report only).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function autoload_report() {
		global $wpdb;
		$total = $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results( "SELECT option_name AS k, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto','auto-on') ORDER BY bytes DESC LIMIT 20", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$out   = array(
			array(
				'id'    => 'total',
				'k'     => __( 'Total autoloaded options size (bytes)', 'cokama-database-cleaner' ),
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
	 * Return tables with at least 1 MB of Data_free, limited to this site's prefix.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function overhead_report() {
		global $wpdb;
		$like   = $wpdb->esc_like( $wpdb->prefix ) . '%';
		$status = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $like ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$out    = array();
		if ( ! is_array( $status ) ) {
			return $out;
		}
		$min_bytes = 1024 * 1024;
		$base      = isset( $wpdb->base_prefix ) ? (string) $wpdb->base_prefix : (string) $wpdb->prefix;
		$other     = '/^' . preg_quote( $base, '/' ) . '[0-9]+_/';
		$exclude   = is_multisite() && is_main_site();
		foreach ( $status as $table ) {
			$free = isset( $table['Data_free'] ) ? (int) $table['Data_free'] : 0;
			if ( $free < $min_bytes ) {
				continue;
			}
			$name = isset( $table['Name'] ) ? (string) $table['Name'] : '';
			if ( $exclude && preg_match( $other, $name ) ) {
				continue;
			}
			$out[] = array(
				'k'     => $name,
				'bytes' => $free,
			);
		}
		return $out;
	}

	/**
	 * Count expired site transients in sitemeta.
	 *
	 * @param int $now Unix time.
	 * @return int
	 */
	private static function count_expired_site_transients( $now ) {
		global $wpdb;
		if ( ! is_multisite() ) {
			return 0;
		}
		$site_id = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 1;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s AND meta_value < %d AND meta_value REGEXP '^[0-9]+$'", $site_id, $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Return expired site-transient timeout rows from sitemeta.
	 *
	 * @param int $now    Unix time.
	 * @param int $after  Last meta_id.
	 * @param int $limit  Limit.
	 * @param int $offset Offset.
	 * @return array<int,array<string,mixed>>
	 */
	private static function expired_site_transient_rows( $now, $after, $limit, $offset ) {
		global $wpdb;
		if ( ! is_multisite() ) {
			return array();
		}
		$site_id = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 1;
		return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS id, meta_key AS k, LENGTH(meta_value) AS bytes FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key LIKE %s AND meta_value < %d AND meta_value REGEXP '^[0-9]+$' AND meta_id > %d ORDER BY meta_id ASC LIMIT %d OFFSET %d", $site_id, $wpdb->esc_like( '_site_transient_timeout_' ) . '%', $now, $after, $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Delete timeout and value option rows, then drop the options cache keys.
	 *
	 * @param string $timeout_name Timeout option name.
	 * @return bool
	 */
	private static function delete_option_transient_pair( $timeout_name ) {
		global $wpdb;
		if ( '' === $timeout_name ) {
			return false;
		}
		$value_name = '';
		if ( 0 === strpos( $timeout_name, '_site_transient_timeout_' ) ) {
			$value_name = '_site_transient_' . substr( $timeout_name, strlen( '_site_transient_timeout_' ) );
		} elseif ( 0 === strpos( $timeout_name, '_transient_timeout_' ) ) {
			$value_name = '_transient_' . substr( $timeout_name, strlen( '_transient_timeout_' ) );
		} else {
			return false;
		}
		$n1 = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $timeout_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$n2 = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $value_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		wp_cache_delete( $timeout_name, 'options' );
		wp_cache_delete( $value_name, 'options' );
		$gone = ( false !== $n1 && (int) $n1 > 0 ) || ( false !== $n2 && (int) $n2 > 0 );
		return $gone;
	}

	/**
	 * Delete timeout and value sitemeta rows, then drop the site-options cache keys.
	 *
	 * @param string $timeout_name Timeout meta key.
	 * @return bool
	 */
	private static function delete_sitemeta_transient_pair( $timeout_name ) {
		global $wpdb;
		if ( '' === $timeout_name || 0 !== strpos( $timeout_name, '_site_transient_timeout_' ) ) {
			return false;
		}
		$value_name = '_site_transient_' . substr( $timeout_name, strlen( '_site_transient_timeout_' ) );
		$site_id    = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 1;
		$n1         = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key = %s", $site_id, $timeout_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$n2         = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key = %s", $site_id, $value_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		wp_cache_delete( $timeout_name, 'site-options' );
		wp_cache_delete( $value_name, 'site-options' );
		return ( false !== $n1 && (int) $n1 > 0 ) || ( false !== $n2 && (int) $n2 > 0 );
	}

	/**
	 * Delete an expired oEmbed timeout row and its matching cache row.
	 *
	 * @param array<string,mixed> $row Timeout row.
	 * @return bool
	 */
	private static function delete_oembed_pair( $row ) {
		global $wpdb;
		$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $rid < 1 ) {
			return false;
		}
		$ok  = (bool) delete_metadata_by_mid( 'post', $rid );
		$key = isset( $row['k'] ) ? (string) $row['k'] : '';
		if ( 0 !== strpos( $key, '_oembed_time_' ) ) {
			return $ok;
		}
		$cache_key = '_oembed_' . substr( $key, strlen( '_oembed_time_' ) );
		$post_id   = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
		if ( $post_id < 1 ) {
			return $ok;
		}
		$cache_id = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1", $post_id, $cache_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		if ( $cache_id ) {
			delete_metadata_by_mid( 'post', (int) $cache_id );
		}
		return $ok;
	}

	/**
	 * Return registered taxonomies attached only to post types, plus link_category.
	 *
	 * Unregistered taxonomies (plugin inactive) are omitted on purpose.
	 *
	 * @return array<int,string>
	 */
	public static function post_attached_taxonomy_names() {
		$taxonomies = get_taxonomies( array(), 'objects' );
		$post_types = get_post_types( array(), 'names' );
		$names      = array();
		if ( ! is_array( $taxonomies ) ) {
			return $names;
		}
		foreach ( $taxonomies as $tax ) {
			if ( ! is_object( $tax ) || empty( $tax->name ) ) {
				continue;
			}
			if ( 'link_category' === $tax->name ) {
				$names[] = 'link_category';
				continue;
			}
			$object_types = (array) $tax->object_type;
			if ( ! $object_types ) {
				continue;
			}
			$only_posts = true;
			foreach ( $object_types as $type ) {
				$type = (string) $type;
				if ( ! isset( $post_types[ $type ] ) ) {
					$only_posts = false;
					break;
				}
			}
			if ( $only_posts ) {
				$names[] = (string) $tax->name;
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Count orphaned term relationships for post-attached taxonomies only.
	 *
	 * @return int
	 */
	private static function count_orphaned_term_rels() {
		global $wpdb;
		$names = self::post_attached_taxonomy_names();
		if ( ! $names ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- orphan count for cleaner categories.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i tr INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN %i p ON p.ID = tr.object_id LEFT JOIN %i l ON l.link_id = tr.object_id WHERE tt.taxonomy IN (' . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ') AND ( ( tt.taxonomy = \'link_category\' AND l.link_id IS NULL ) OR ( tt.taxonomy <> \'link_category\' AND p.ID IS NULL ) )',
				array_merge(
					array( $wpdb->term_relationships, $wpdb->term_taxonomy, $wpdb->posts, $wpdb->links ),
					$names
				)
			)
		);
	}

	/**
	 * Return orphaned term-relationship rows for post-attached taxonomies.
	 *
	 * @param int $after      Last object_id.
	 * @param int $after_ttid Last term_taxonomy_id.
	 * @param int $limit      Limit.
	 * @param int $offset     Offset.
	 * @return array<int,array<string,mixed>>
	 */
	private static function orphaned_term_rel_rows( $after, $after_ttid, $limit, $offset ) {
		global $wpdb;
		$names = self::post_attached_taxonomy_names();
		if ( ! $names ) {
			return array();
		}
		$args = array_merge(
			array( $wpdb->term_relationships, $wpdb->term_taxonomy, $wpdb->posts, $wpdb->links ),
			$names,
			array( $after, $after, $after_ttid, $limit, $offset )
		);
		return self::as_rows(
			$wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- orphan rows for cleaner categories.
				$wpdb->prepare(
					'SELECT tr.object_id AS id, tr.term_taxonomy_id, tr.term_order, tt.taxonomy FROM %i tr INNER JOIN %i tt ON tt.term_taxonomy_id = tr.term_taxonomy_id LEFT JOIN %i p ON p.ID = tr.object_id LEFT JOIN %i l ON l.link_id = tr.object_id WHERE tt.taxonomy IN (' . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ') AND ( ( tt.taxonomy = \'link_category\' AND l.link_id IS NULL ) OR ( tt.taxonomy <> \'link_category\' AND p.ID IS NULL ) ) AND ( tr.object_id > %d OR ( tr.object_id = %d AND tr.term_taxonomy_id > %d ) ) ORDER BY tr.object_id ASC, tr.term_taxonomy_id ASC LIMIT %d OFFSET %d',
					$args
				),
				ARRAY_A
			)
		);
	}

	/**
	 * Build the FROM/WHERE fragment for orphaned term relationships.
	 *
	 * @return array{from_where:string,args:array<int,string>}|null
	 */
	private static function term_rel_sql() {
		// Kept for callers that only need to know whether any post-attached taxonomies exist.
		$names = self::post_attached_taxonomy_names();
		if ( ! $names ) {
			return null;
		}
		return array(
			'from_where' => '',
			'args'       => $names,
		);
	}

	/**
	 * Count trashed posts whose _wp_trash_meta_time is older than the trash window.
	 *
	 * @return int
	 */
	private static function count_old_trash_posts() {
		global $wpdb;
		$cut = time() - ( self::trash_days() * DAY_IN_SECONDS );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s WHERE p.post_status = %s AND pm.meta_value REGEXP '^[0-9]+$' AND CAST(pm.meta_value AS UNSIGNED) < %d", '_wp_trash_meta_time', 'trash', $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/**
	 * Return trashed posts older than the trash window.
	 *
	 * @param int $after  Last post ID.
	 * @param int $limit  Limit.
	 * @param int $offset Offset.
	 * @return array<int,array<string,mixed>>
	 */
	private static function old_trash_post_rows( $after, $limit, $offset ) {
		global $wpdb;
		$cut = time() - ( self::trash_days() * DAY_IN_SECONDS );
		return self::as_rows( $wpdb->get_results( $wpdb->prepare( "SELECT p.ID AS id, p.post_title, pm.meta_value AS trash_time FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s WHERE p.post_status = %s AND pm.meta_value REGEXP '^[0-9]+$' AND CAST(pm.meta_value AS UNSIGNED) < %d AND p.ID > %d ORDER BY p.ID ASC LIMIT %d OFFSET %d", '_wp_trash_meta_time', 'trash', $cut, $after, $limit, $offset ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	}

	/**
	 * Return a local-time cutoff for auto-drafts.
	 *
	 * @return string
	 */
	private static function autodraft_cutoff() {
		$local = current_time( 'mysql' );
		return gmdate( 'Y-m-d H:i:s', strtotime( $local . ' UTC' ) - ( 7 * DAY_IN_SECONDS ) );
	}

	/**
	 * Return a GMT datetime cutoff for comment dates.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function gmt_cutoff_days( $days ) {
		return gmdate( 'Y-m-d H:i:s', time() - ( (int) $days * DAY_IN_SECONDS ) );
	}

	/**
	 * Return revision IDs older than the keep-N newest per parent, cached per job.
	 *
	 * @param int $keep Keep last N.
	 * @return array<int,int>
	 */
	private static function revision_ids_to_delete( $keep ) {
		$keep = max( 0, (int) $keep );
		$key  = self::revision_cache_key( $keep );
		$ids  = get_transient( $key );
		if ( is_array( $ids ) ) {
			return array_map( 'intval', $ids );
		}
		$ids = self::compute_revision_ids( $keep );
		set_transient( $key, $ids, 10 * MINUTE_IN_SECONDS );
		return $ids;
	}

	/**
	 * Return a slice of cached revision IDs after a cursor.
	 *
	 * @param int $keep   Keep last N.
	 * @param int $after  Last ID.
	 * @param int $limit  Limit.
	 * @param int $offset Offset when $after is 0.
	 * @return array<int,int>
	 */
	private static function revision_ids_after( $keep, $after, $limit, $offset ) {
		$ids     = self::revision_ids_to_delete( $keep );
		$out     = array();
		$skipped = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id <= $after ) {
				continue;
			}
			if ( $after < 1 && $skipped < $offset ) {
				++$skipped;
				continue;
			}
			$out[] = $id;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Build the list of revision IDs to delete.
	 *
	 * @param int $keep Keep last N.
	 * @return array<int,int>
	 */
	private static function compute_revision_ids( $keep ) {
		global $wpdb;
		if ( self::supports_window_functions() ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM ( SELECT ID, ROW_NUMBER() OVER (PARTITION BY post_parent ORDER BY post_date DESC, ID DESC) AS cokama_dc_rn FROM {$wpdb->posts} WHERE post_type = %s ) cokama_dc_rev WHERE cokama_dc_rn > %d ORDER BY ID ASC", 'revision', $keep ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();
			return $ids;
		}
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
			}
		}
		sort( $out, SORT_NUMERIC );
		return $out;
	}

	/**
	 * Transient key for the cached revision-id list.
	 *
	 * @param int $keep Keep last N.
	 * @return string
	 */
	private static function revision_cache_key( $keep ) {
		$blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
		return 'cokama_dc_rev_' . $blog . '_' . (int) $keep;
	}

	/**
	 * Drop the cached revision-id list after a settings change.
	 *
	 * @param int $keep Keep last N.
	 * @return void
	 */
	public static function forget_revision_cache( $keep ) {
		delete_transient( self::revision_cache_key( $keep ) );
	}

	/**
	 * Whether the database supports window functions (MySQL 8+ / MariaDB 10.2+).
	 *
	 * @return bool
	 */
	public static function supports_window_functions() {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'db_server_info' ) ) {
			return false;
		}
		$info = (string) $wpdb->db_server_info();
		$info = preg_replace( '/^5\.5\.5-/', '', $info );
		if ( preg_match( '/mariadb/i', $info ) ) {
			$ver = preg_replace( '/[^0-9.].*/', '', $info );
			return version_compare( (string) $ver, '10.2.0', '>=' );
		}
		$ver = preg_replace( '/[^0-9.].*/', '', $info );
		return version_compare( (string) $ver, '8.0.0', '>=' );
	}

	/**
	 * Load posts by ID for preview rows.
	 *
	 * @param array<int,int> $ids IDs.
	 * @return array<int,array<string,mixed>>
	 */
	private static function posts_by_ids( $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$ids = array_map( 'intval', $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- IDs are integers from the cleaner.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT r.ID AS id, r.post_parent, p.post_title FROM %i r LEFT JOIN %i p ON p.ID = r.post_parent WHERE r.ID IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				array_merge( array( $wpdb->posts, $wpdb->posts ), $ids )
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}
}
