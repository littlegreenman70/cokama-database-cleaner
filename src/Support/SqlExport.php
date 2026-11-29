<?php
/**
 * Stream INSERT statements for rows that would be removed (DC4).
 *
 * @package IWorksIE\DatabaseCleaner
 */

namespace IWorksIE\DatabaseCleaner\Support;

/**
 * SQL download.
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
	 * One INSERT for a row.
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
	 * @param array<int,string> $categories Categories.
	 * @return void
	 */
	public static function stream( $categories ) {
		nocache_headers();
		header( 'Content-Type: application/sql; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="iworksie-database-cleaner-' . gmdate( 'Ymd-His' ) . '.sql"' );

		echo "-- iWorks.ie Database Cleaner export\n";
		echo "-- Restore with care. These INSERTs put back rows that were about to be removed.\n\n";

		foreach ( $categories as $id ) {
			$id = sanitize_key( (string) $id );
			if ( ! in_array( $id, Categories::deletable_ids(), true ) ) {
				continue;
			}
			echo '-- ' . esc_html( Categories::label( $id ) ) . "\n";
			$offset = 0;
			while ( true ) {
				$rows = Categories::rows( $id, $offset, Categories::BATCH );
				if ( ! is_array( $rows ) || ! $rows ) {
					break;
				}
				foreach ( $rows as $row ) {
					$full = self::full_row( $id, $row );
					if ( $full ) {
						echo self::insert_row( $full['table'], $full['row'] ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SQL download, values quoted.
					}
				}
				$offset += Categories::BATCH;
				if ( count( $rows ) < Categories::BATCH ) {
					break;
				}
			}
			echo "\n";
		}
		exit;
	}

	/**
	 * @param string              $id  Category.
	 * @param array<string,mixed> $row Preview row.
	 * @return array{table:string,row:array<string,mixed>}|null
	 */
	private static function full_row( $id, $row ) {
		global $wpdb;
		$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( Categories::EXPIRED_TRANSIENTS === $id && isset( $row['k'] ) ) {
			$opt = $wpdb->get_row( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", (string) $row['k'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $opt ? array(
				'table' => $wpdb->options,
				'row'   => $opt,
			) : null;
		}
		if ( Categories::ORPHANED_POSTMETA === $id && $rid ) {
			$meta = $wpdb->get_row( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $meta ? array(
				'table' => $wpdb->postmeta,
				'row'   => $meta,
			) : null;
		}
		if ( Categories::ORPHANED_COMMENTMETA === $id && $rid ) {
			$meta = $wpdb->get_row( $wpdb->prepare( "SELECT meta_id, comment_id, meta_key, meta_value FROM {$wpdb->commentmeta} WHERE meta_id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $meta ? array(
				'table' => $wpdb->commentmeta,
				'row'   => $meta,
			) : null;
		}
		if ( Categories::ORPHANED_TERM_REL === $id ) {
			return array(
				'table' => $wpdb->term_relationships,
				'row'   => array(
					'object_id'        => $rid,
					'term_taxonomy_id' => isset( $row['term_taxonomy_id'] ) ? (int) $row['term_taxonomy_id'] : 0,
					'term_order'       => 0,
				),
			);
		}
		if ( Categories::ORPHANED_USERMETA === $id && $rid ) {
			$meta = $wpdb->get_row( $wpdb->prepare( "SELECT umeta_id, user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE umeta_id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $meta ? array(
				'table' => $wpdb->usermeta,
				'row'   => $meta,
			) : null;
		}
		if ( in_array( $id, array( Categories::OLD_REVISIONS, Categories::OLD_AUTODRAFTS, Categories::OLD_TRASH_POSTS ), true ) && $rid ) {
			$post = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $post ? array(
				'table' => $wpdb->posts,
				'row'   => $post,
			) : null;
		}
		if ( in_array( $id, array( Categories::SPAM_COMMENTS, Categories::OLD_TRASH_COMMENTS ), true ) && $rid ) {
			$comment = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->comments} WHERE comment_ID = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $comment ? array(
				'table' => $wpdb->comments,
				'row'   => $comment,
			) : null;
		}
		if ( Categories::EXPIRED_OEMBED === $id && $rid ) {
			$meta = $wpdb->get_row( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", $rid ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $meta ? array(
				'table' => $wpdb->postmeta,
				'row'   => $meta,
			) : null;
		}
		return null;
	}
}
