<?php
/**
 * Stream INSERT statements for rows this clean would remove, plus related rows.
 *
 * @package Cokama\DatabaseCleaner
 */

namespace Cokama\DatabaseCleaner\Support;

/**
 * SQL undo-file download.
 */
final class SqlExport {

	/**
	 * Escape a value for a single-quoted SQL string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function quote( $value ) {
		if ( null === $value ) {
			return 'NULL';
		}
		return "'" . str_replace( array( '\\', "\0", "\n", "\r", "'", '"', "\x1a" ), array( '\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z' ), (string) $value ) . "'";
	}

	/**
	 * Build one INSERT for a row.
	 *
	 * @param string              $table Table name already prefixed.
	 * @param array<string,mixed> $row   Assoc row.
	 * @return string
	 */
	public static function insert_row( $table, $row ) {
		$cols = array();
		$vals = array();
		foreach ( $row as $col => $val ) {
			$cols[] = '`' . str_replace( '`', '', (string) $col ) . '`';
			$vals[] = self::quote( $val );
		}
		return 'INSERT INTO `' . str_replace( '`', '', (string) $table ) . '` (' . implode( ', ', $cols ) . ') VALUES (' . implode( ', ', $vals ) . ');';
	}

	/**
	 * Stream an undo file to the browser and exit.
	 *
	 * @param array<int,string> $categories Categories.
	 * @return void
	 */
	public static function stream( $categories ) {
		// Long exports rely on the END OF EXPORT marker if PHP cuts the stream short.
		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cokama-database-cleaner-' . gmdate( 'Ymd-His' ) . '.sql"' );
		self::write( $categories );
		exit;
	}

	/**
	 * Return the undo file as a string (for tests).
	 *
	 * @param array<int,string> $categories Categories.
	 * @return string
	 */
	public static function dump( $categories ) {
		ob_start();
		self::write( $categories );
		return (string) ob_get_clean();
	}

	/**
	 * Write the undo file to the current output buffer.
	 *
	 * @param array<int,string> $categories Categories.
	 * @return void
	 */
	public static function write( $categories ) {
		echo '-- ' . esc_html__( 'Cokama Database Cleaner undo file', 'cokama-database-cleaner' ) . "\n";
		echo '-- ' . esc_html__( 'This is an undo file for the rows this clean removes, not a full backup.', 'cokama-database-cleaner' ) . "\n";
		echo '-- ' . esc_html__( 'Take a full database backup through your host or a backup plugin first.', 'cokama-database-cleaner' ) . "\n";
		echo '-- ' . esc_html__( 'Attachment files on disk are not included.', 'cokama-database-cleaner' ) . "\n\n";

		$count = 0;
		try {
			foreach ( $categories as $id ) {
				$id = sanitize_key( (string) $id );
				if ( ! in_array( $id, Categories::deletable_ids(), true ) ) {
					continue;
				}
				if ( ! Categories::user_can_run( $id ) ) {
					continue;
				}
				echo '-- ' . esc_html( Categories::label( $id ) ) . "\n";
				$after      = 0;
				$after_ttid = 0;
				while ( true ) {
					$rows = Categories::rows( $id, 0, Categories::BATCH, $after, $after_ttid );
					if ( ! is_array( $rows ) || ! $rows ) {
						break;
					}
					foreach ( $rows as $row ) {
						$count     += self::write_row_tree( $id, $row );
						$after      = isset( $row['id'] ) ? (int) $row['id'] : $after;
						$after_ttid = isset( $row['term_taxonomy_id'] ) ? (int) $row['term_taxonomy_id'] : $after_ttid;
					}
					if ( count( $rows ) < Categories::BATCH ) {
						break;
					}
				}
				echo "\n";
			}
			echo sprintf(
				/* translators: %d: number of exported rows */
				esc_html__( '-- END OF EXPORT, %d rows', 'cokama-database-cleaner' ),
				(int) $count
			) . "\n";
		} catch ( \Throwable $e ) {
			echo '-- ' . sprintf(
				/* translators: %s: error message */
				esc_html__( 'EXPORT FAILED: %s', 'cokama-database-cleaner' ),
				esc_html( $e->getMessage() )
			) . "\n";
		}
	}

	/**
	 * Write the eligible row plus related rows. Returns how many INSERTs were written.
	 *
	 * @param string              $id  Category.
	 * @param array<string,mixed> $row Preview row.
	 * @return int
	 */
	private static function write_row_tree( $id, $row ) {
		global $wpdb;
		$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$n   = 0;

		if ( Categories::EXPIRED_TRANSIENTS === $id && isset( $row['k'] ) ) {
			$n += self::write_option_pair( (string) $row['k'] );
			return $n;
		}
		if ( Categories::EXPIRED_SITE_TRANSIENTS === $id && isset( $row['k'] ) ) {
			$n += self::write_sitemeta_pair( (string) $row['k'] );
			return $n;
		}
		if ( Categories::ORPHANED_POSTMETA === $id && $rid ) {
			return self::write_one(
				$wpdb->postmeta,
				static function () use ( $wpdb, $rid ) {
					return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
						$wpdb->prepare( 'SELECT meta_id, post_id, meta_key, meta_value FROM %i WHERE meta_id = %d', $wpdb->postmeta, $rid ),
						ARRAY_A
					);
				}
			);
		}
		if ( Categories::ORPHANED_COMMENTMETA === $id && $rid ) {
			return self::write_one(
				$wpdb->commentmeta,
				static function () use ( $wpdb, $rid ) {
					return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
						$wpdb->prepare( 'SELECT meta_id, comment_id, meta_key, meta_value FROM %i WHERE meta_id = %d', $wpdb->commentmeta, $rid ),
						ARRAY_A
					);
				}
			);
		}
		if ( Categories::ORPHANED_TERM_REL === $id ) {
			$rel = array(
				'object_id'        => $rid,
				'term_taxonomy_id' => isset( $row['term_taxonomy_id'] ) ? (int) $row['term_taxonomy_id'] : 0,
				'term_order'       => isset( $row['term_order'] ) ? (int) $row['term_order'] : 0,
			);
			self::emit_insert( $wpdb->term_relationships, $rel );
			return 1;
		}
		if ( Categories::ORPHANED_USERMETA === $id && $rid ) {
			return self::write_one(
				$wpdb->usermeta,
				static function () use ( $wpdb, $rid ) {
					return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
						$wpdb->prepare( 'SELECT umeta_id, user_id, meta_key, meta_value FROM %i WHERE umeta_id = %d', $wpdb->usermeta, $rid ),
						ARRAY_A
					);
				}
			);
		}
		if ( in_array( $id, array( Categories::OLD_REVISIONS, Categories::OLD_AUTODRAFTS, Categories::OLD_TRASH_POSTS ), true ) && $rid ) {
			return self::write_post_tree( $rid );
		}
		if ( in_array( $id, array( Categories::SPAM_COMMENTS, Categories::OLD_TRASH_COMMENTS ), true ) && $rid ) {
			return self::write_comment_tree( $rid );
		}
		if ( Categories::EXPIRED_OEMBED === $id && $rid ) {
			return self::write_oembed_pair( $row );
		}
		return 0;
	}

	/**
	 * Write a post and its meta, term relationships, comments and comment meta.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	private static function write_post_tree( $post_id ) {
		global $wpdb;
		$n    = 0;
		$post = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ID = %d', $wpdb->posts, $post_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		self::assert_db();
		if ( ! is_array( $post ) ) {
			return 0;
		}
		self::emit_insert( $wpdb->posts, $post );
		++$n;
		$n       += self::write_all(
			$wpdb->postmeta,
			static function () use ( $wpdb, $post_id ) {
				return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
					$wpdb->prepare( 'SELECT meta_id, post_id, meta_key, meta_value FROM %i WHERE post_id = %d ORDER BY meta_id ASC', $wpdb->postmeta, $post_id ),
					ARRAY_A
				);
			}
		);
		$n       += self::write_all(
			$wpdb->term_relationships,
			static function () use ( $wpdb, $post_id ) {
				return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
					$wpdb->prepare( 'SELECT object_id, term_taxonomy_id, term_order FROM %i WHERE object_id = %d ORDER BY term_taxonomy_id ASC', $wpdb->term_relationships, $post_id ),
					ARRAY_A
				);
			}
		);
		$comments = $wpdb->get_col( $wpdb->prepare( 'SELECT comment_ID FROM %i WHERE comment_post_ID = %d ORDER BY comment_ID ASC', $wpdb->comments, $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		self::assert_db();
		if ( is_array( $comments ) ) {
			foreach ( $comments as $comment_id ) {
				$n += self::write_comment_tree( (int) $comment_id );
			}
		}
		return $n;
	}

	/**
	 * Write a comment and its meta.
	 *
	 * @param int $comment_id Comment ID.
	 * @return int
	 */
	private static function write_comment_tree( $comment_id ) {
		global $wpdb;
		$n       = 0;
		$comment = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE comment_ID = %d', $wpdb->comments, $comment_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		self::assert_db();
		if ( ! is_array( $comment ) ) {
			return 0;
		}
		self::emit_insert( $wpdb->comments, $comment );
		++$n;
		$n += self::write_all(
			$wpdb->commentmeta,
			static function () use ( $wpdb, $comment_id ) {
				return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
					$wpdb->prepare( 'SELECT meta_id, comment_id, meta_key, meta_value FROM %i WHERE comment_id = %d ORDER BY meta_id ASC', $wpdb->commentmeta, $comment_id ),
					ARRAY_A
				);
			}
		);
		return $n;
	}

	/**
	 * Write a timeout option and its matching value option.
	 *
	 * @param string $timeout_name Timeout option name.
	 * @return int
	 */
	private static function write_option_pair( $timeout_name ) {
		global $wpdb;
		$n          = 0;
		$value_name = '';
		if ( 0 === strpos( $timeout_name, '_site_transient_timeout_' ) ) {
			$value_name = '_site_transient_' . substr( $timeout_name, strlen( '_site_transient_timeout_' ) );
		} elseif ( 0 === strpos( $timeout_name, '_transient_timeout_' ) ) {
			$value_name = '_transient_' . substr( $timeout_name, strlen( '_transient_timeout_' ) );
		}
		$n += self::write_one(
			$wpdb->options,
			static function () use ( $wpdb, $timeout_name ) {
				return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
					$wpdb->prepare( 'SELECT option_name, option_value, autoload FROM %i WHERE option_name = %s', $wpdb->options, $timeout_name ),
					ARRAY_A
				);
			}
		);
		if ( $value_name ) {
			$n += self::write_one(
				$wpdb->options,
				static function () use ( $wpdb, $value_name ) {
					return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
						$wpdb->prepare( 'SELECT option_name, option_value, autoload FROM %i WHERE option_name = %s', $wpdb->options, $value_name ),
						ARRAY_A
					);
				}
			);
		}
		return $n;
	}

	/**
	 * Write a timeout sitemeta row and its matching value row.
	 *
	 * @param string $timeout_name Timeout meta key.
	 * @return int
	 */
	private static function write_sitemeta_pair( $timeout_name ) {
		global $wpdb;
		$n          = 0;
		$value_name = '';
		if ( 0 === strpos( $timeout_name, '_site_transient_timeout_' ) ) {
			$value_name = '_site_transient_' . substr( $timeout_name, strlen( '_site_transient_timeout_' ) );
		}
		$site_id = function_exists( 'get_current_network_id' ) ? (int) get_current_network_id() : 1;
		$n      += self::write_one(
			$wpdb->sitemeta,
			static function () use ( $wpdb, $site_id, $timeout_name ) {
				return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
					$wpdb->prepare( 'SELECT meta_id, site_id, meta_key, meta_value FROM %i WHERE site_id = %d AND meta_key = %s', $wpdb->sitemeta, $site_id, $timeout_name ),
					ARRAY_A
				);
			}
		);
		if ( $value_name ) {
			$n += self::write_one(
				$wpdb->sitemeta,
				static function () use ( $wpdb, $site_id, $value_name ) {
					return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
						$wpdb->prepare( 'SELECT meta_id, site_id, meta_key, meta_value FROM %i WHERE site_id = %d AND meta_key = %s', $wpdb->sitemeta, $site_id, $value_name ),
						ARRAY_A
					);
				}
			);
		}
		return $n;
	}

	/**
	 * Write an oEmbed timeout row and its matching cache row.
	 *
	 * @param array<string,mixed> $row Timeout row.
	 * @return int
	 */
	private static function write_oembed_pair( $row ) {
		global $wpdb;
		$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$n   = self::write_one(
			$wpdb->postmeta,
			static function () use ( $wpdb, $rid ) {
				return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
					$wpdb->prepare( 'SELECT meta_id, post_id, meta_key, meta_value FROM %i WHERE meta_id = %d', $wpdb->postmeta, $rid ),
					ARRAY_A
				);
			}
		);
		$key = isset( $row['k'] ) ? (string) $row['k'] : '';
		if ( 0 !== strpos( $key, '_oembed_time_' ) ) {
			return $n;
		}
		$cache_key = '_oembed_' . substr( $key, strlen( '_oembed_time_' ) );
		$post_id   = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
		if ( $post_id < 1 ) {
			return $n;
		}
		$n += self::write_one(
			$wpdb->postmeta,
			static function () use ( $wpdb, $post_id, $cache_key ) {
				return $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL export of selected cleaner rows.
					$wpdb->prepare( 'SELECT meta_id, post_id, meta_key, meta_value FROM %i WHERE post_id = %d AND meta_key = %s LIMIT 1', $wpdb->postmeta, $post_id, $cache_key ),
					ARRAY_A
				);
			}
		);
		return $n;
	}

	/**
	 * Write every row from a prepared SELECT.
	 *
	 * @param string   $table   Prefixed table.
	 * @param callable $fetcher Query that returns rows.
	 * @return int
	 */
	private static function write_all( $table, $fetcher ) {
		$rows = $fetcher();
		self::assert_db();
		$n = 0;
		if ( ! is_array( $rows ) ) {
			return 0;
		}
		foreach ( $rows as $row ) {
			self::emit_insert( $table, $row );
			++$n;
		}
		return $n;
	}

	/**
	 * Write one row from a prepared SELECT.
	 *
	 * @param string   $table   Prefixed table.
	 * @param callable $fetcher Query that returns one row.
	 * @return int
	 */
	private static function write_one( $table, $fetcher ) {
		$row = $fetcher();
		self::assert_db();
		if ( ! is_array( $row ) ) {
			return 0;
		}
		self::emit_insert( $table, $row );
		return 1;
	}

	/**
	 * Write one INSERT line to the download stream.
	 *
	 * @param string              $table Prefixed table.
	 * @param array<string,mixed> $row   Row.
	 * @return void
	 */
	private static function emit_insert( $table, $row ) {
		$out = fopen( 'php://output', 'w' );
		if ( false !== $out ) {
			fwrite( $out, self::insert_row( $table, $row ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- SQL download to php://output.
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- SQL download to php://output.
		}
	}

	/**
	 * Stop the export if the last query failed.
	 *
	 * @return void
	 * @throws \RuntimeException When $wpdb reports an error.
	 */
	private static function assert_db() {
		global $wpdb;
		$error = (string) $wpdb->last_error;
		if ( '' !== $error ) {
			throw new \RuntimeException( esc_html( $error ) );
		}
	}
}
