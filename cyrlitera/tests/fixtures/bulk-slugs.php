<?php
/** Test doubles for the bulk converter's WordPress boundaries. */

function is_post_type_hierarchical( $type ) {
	return 'page' === $type;
}

function get_post( $id ) {
	return $GLOBALS['wpdb']->rows['wp_posts'][ $id ] ?? null;
}

function wp_unique_post_slug( $slug, $id, $status, $type, $parent ) {
	$GLOBALS['wctr_unique_post_calls'][] = [ $id, $status, $type, $parent ];
	foreach ( $GLOBALS['wpdb']->rows['wp_posts'] as $post ) {
		if ( $post->ID != $id && $post->post_name === $slug && $post->post_type === $type
			&& ( 'page' !== $type || $post->post_parent == $parent ) ) {
			return $slug . '-2';
		}
	}
	return $slug;
}

function is_wp_error( $value ) {
	return false;
}

function get_term( $id ) {
	return $GLOBALS['wpdb']->rows['wp_terms'][ $id ] ?? null;
}

function wp_unique_term_slug( $slug, $term ) {
	foreach ( $GLOBALS['wpdb']->rows['wp_terms'] as $other ) {
		if ( $other->term_id != $term->term_id && $other->slug === $slug && $other->taxonomy === $term->taxonomy ) {
			return $slug . '-2';
		}
	}
	return $slug;
}

function add_post_meta( $id, $key, $value ) {
	$mid = ++$GLOBALS['wctr_bulk_meta_seq'];
	$GLOBALS['wctr_bulk_meta_rows'][ $mid ] = [ 'id' => $id, 'key' => $key, 'value' => $value ];
	wctr_sync_bulk_meta( $id, $key );
	return $mid;
}

function delete_metadata_by_mid( $type, $mid ) {
	if ( 'post' !== $type || ! isset( $GLOBALS['wctr_bulk_meta_rows'][ $mid ] ) ) {
		return false;
	}
	$row = $GLOBALS['wctr_bulk_meta_rows'][ $mid ];
	unset( $GLOBALS['wctr_bulk_meta_rows'][ $mid ] );
	wctr_sync_bulk_meta( $row['id'], $row['key'] );
	return true;
}

function wctr_sync_bulk_meta( $id, $key ) {
	$values = [];
	foreach ( $GLOBALS['wctr_bulk_meta_rows'] as $row ) {
		if ( $row['id'] == $id && $row['key'] === $key ) {
			$values[] = $row['value'];
		}
	}
	if ( empty( $values ) ) {
		unset( $GLOBALS['wctr_bulk_meta'][ $id ][ $key ] );
		if ( empty( $GLOBALS['wctr_bulk_meta'][ $id ] ) ) {
			unset( $GLOBALS['wctr_bulk_meta'][ $id ] );
		}
	} else {
		$GLOBALS['wctr_bulk_meta'][ $id ][ $key ] = 1 === count( $values ) ? $values[0] : $values;
	}
}

function delete_post_meta( $id, $key, $value = '' ) {
	$stored = $GLOBALS['wctr_bulk_meta'][ $id ][ $key ] ?? null;
	if ( is_array( $stored ) && '' !== $value ) {
		$GLOBALS['wctr_bulk_meta'][ $id ][ $key ] = array_values( array_diff( $stored, [ $value ] ) );
	} elseif ( '' === $value || $stored === $value ) {
		unset( $GLOBALS['wctr_bulk_meta'][ $id ][ $key ] );
	}
}

function get_option( $key, $default = false ) {
	return $GLOBALS['wctr_bulk_options'][ $key ] ?? $default;
}

function add_option( $key, $value = '', $deprecated = '', $autoload = 'yes' ) {
	if ( array_key_exists( $key, $GLOBALS['wctr_bulk_options'] ) ) {
		return false;
	}
	$GLOBALS['wctr_bulk_options'][ $key ] = $value;
	return true;
}

function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['wctr_bulk_options'][ $key ] = $value;
}

function delete_option( $key ) {
	unset( $GLOBALS['wctr_bulk_options'][ $key ] );
}

function wp_cache_delete( $key, $group = '' ) {
	return true;
}

function clean_post_cache( $id ) {
	$GLOBALS['wctr_bulk_clean_posts'][] = $id;
}

function clean_term_cache( $id, $taxonomy = '' ) {
	$GLOBALS['wctr_bulk_clean_terms'][] = [ $id, $taxonomy ];
}

function WPF() {
	return $GLOBALS['wctr_bulk_wpforo'];
}

function wpforo_clean_cache() {}

class WCTR_Bulk_Test_DB {
	public $posts = 'wp_posts';
	public $terms = 'wp_terms';
	public $postmeta = 'wp_postmeta';
	public $term_taxonomy = 'wp_term_taxonomy';
	public $options = 'wp_options';
	public $prefix = 'wp_';
	public $rows = [];
	public $failed_id = null;
	public $before_write = null;
	public $after_write = null;
	public $before_option_write = null;

	public function get_results( $sql ) {
		preg_match( '/FROM (\w+)/', $sql, $match );
		$table = $match[1];
		if ( false !== strpos( $sql, 'old_post_name' ) || false !== strpos( $sql, 'old_term_slug' ) ) {
			$result = [];
			preg_match( "/concat\('([^']+)'/", $sql, $prefix );
			foreach ( $this->rows[ $table ] ?? [] as $id => $row ) {
				$is_post = 'wp_posts' === $table;
				$backup = $is_post ? ( $GLOBALS['wctr_bulk_meta'][ $id ]['wbcr_wp_old_slug'] ?? null )
					: ( $GLOBALS['wctr_bulk_options'][ $prefix[1] . $id . '_old_slug' ] ?? null );
				if ( null === $backup || ( $is_post && ! in_array( $row->post_status, [ 'publish', 'future', 'private' ], true ) ) ) {
					continue;
				}
				foreach ( (array) $backup as $value ) {
					$result[] = (object) array_merge( (array) $row, [ $is_post ? 'old_post_name' : 'old_term_slug' => $value ] );
				}
			}
			return $result;
		}
		return array_values( array_filter( $this->rows[ $table ] ?? [], static function ( $row ) use ( $table ) {
			$slug = 'wp_posts' === $table ? $row->post_name : $row->slug;
			return preg_match( '/[^_A-Za-z0-9\-]/', $slug )
				&& ( 'wp_posts' !== $table || in_array( $row->post_status, [ 'publish', 'future', 'private' ], true ) );
		} ) );
	}

	public function prepare( $sql, ...$args ) {
		foreach ( $args as $arg ) {
			$sql = preg_replace( '/%[sd]/', "'" . $arg . "'", $sql, 1 );
		}
		return $sql;
	}

	public function get_var( $sql ) {
		// Named locks fail, as on MariaDB Galera clusters.
		if ( 0 === strpos( $sql, 'SELECT GET_LOCK(' ) || 0 === strpos( $sql, 'SELECT RELEASE_LOCK(' ) ) {
			return null;
		}
		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'$/", $sql, $match ) ) {
			return $GLOBALS['wctr_bulk_options'][ $match[1] ] ?? null;
		}
		if ( preg_match( "/^SELECT (\w+) FROM (\w+) WHERE (\w+) = '(\d+)'$/", $sql, $match ) ) {
			$row = $this->rows[ $match[2] ][ $match[4] ] ?? null;
			return $row ? $row->{$match[1]} : null;
		}
		preg_match( '/FROM (\w+)/', $sql, $table );
		preg_match( "/slug = '([^']*)'/", $sql, $slug );
		preg_match( "/(\w+) != '(\d+)'/", $sql, $id );
		preg_match( "/taxonomy = '([^']*)'/", $sql, $taxonomy );
		foreach ( $this->rows[ $table[1] ] ?? [] as $row ) {
			if ( $taxonomy && $row->taxonomy !== $taxonomy[1] ) {
				continue;
			}
			if ( $row->slug === $slug[1] && $row->{$id[1]} != $id[2] ) {
				return $row->{$id[1]};
			}
		}
		return null;
	}

	public function update( $table, $data, $where, $formats, $where_formats ) {
		$this->beforeWrite();
		$id = reset( $where );
		if ( $id == $this->failed_id ) {
			return false;
		}
		// Query results are snapshots, rather than references to stored rows.
		$this->rows[ $table ][ $id ] = (object) array_merge( (array) $this->rows[ $table ][ $id ], $data );
		return 1;
	}

	private function beforeWrite() {
		$callback = $this->before_write;
		$this->before_write = null;
		if ( $callback ) {
			$callback();
		}
	}

	private function afterWrite() {
		$callback = $this->after_write;
		$this->after_write = null;
		if ( $callback ) {
			$callback();
		}
	}

	public function query( $sql ) {
		if ( preg_match( '/^(?:INSERT IGNORE INTO|DELETE (?:\w+ )?FROM|UPDATE) wp_options\b/', $sql ) ) {
			return $this->queryOptions( $sql );
		}
		$this->beforeWrite();
		if ( ! $this->claimHeld( $sql ) ) {
			return 0;
		}
		preg_match( '/UPDATE (\w+) AS target/', $sql, $table );
		preg_match( "/SET target\.(\w+) = '([^']*)'/", $sql, $set );
		preg_match( "/WHERE target\.(\w+) = '(\d+)'/", $sql, $where );
		preg_match( "/AND target\." . $set[1] . " = '([^']*)'/", $sql, $from );
		$target = $this->rows[ $table[1] ][ $where[2] ];
		if ( $target->{$set[1]} !== $from[1] ) {
			return 0;
		}
		foreach ( $this->rows[ $table[1] ] as $id => $other ) {
			if ( $id == $where[2] || $other->{$set[1]} !== $set[2] ) {
				continue;
			}
			if ( 'wp_posts' === $table[1] ) {
				if ( ( 'attachment' !== $target->post_type && $other->post_type !== $target->post_type && ! ( 'page' === $target->post_type && 'attachment' === $other->post_type ) )
					|| ( 'page' === $target->post_type && $other->post_parent != $target->post_parent ) ) {
					continue;
				}
			} elseif ( 'wp_terms' === $table[1] && $other->taxonomy !== $target->taxonomy ) {
				continue;
			}
			return 0;
		}
		$result = $this->update( $table[1], [ $set[1] => $set[2] ], [ $where[1] => $where[2] ], [ '%s' ], [ '%d' ] );
		if ( 1 === $result ) {
			$this->afterWrite();
		}
		return $result;
	}

	private function claimHeld( $sql ) {
		if ( ! preg_match( "/claim\\.option_name = '([^']*)' AND claim\\.option_value = '([^']*)'/", $sql, $match ) ) {
			return true;
		}
		return ( $GLOBALS['wctr_bulk_options'][ $match[1] ] ?? null ) === $match[2];
	}

	private function queryOptions( $sql ) {
		$callback = $this->before_option_write;
		// Claim rows are written without the claim join; backup rows only with it.
		if ( $callback && ( false !== strpos( $sql, 'claim.' ) || false === strpos( $sql, "_lock'" ) ) ) {
			$this->before_option_write = null;
			$callback();
		}
		if ( ! $this->claimHeld( $sql ) ) {
			return 0;
		}
		$options = &$GLOBALS['wctr_bulk_options'];
		if ( preg_match( "/^INSERT IGNORE INTO wp_options .*?(?:VALUES \\(|SELECT )'([^']*)', '([^']*)'/s", $sql, $match ) ) {
			if ( array_key_exists( $match[1], $options ) ) {
				return 0;
			}
			$options[ $match[1] ] = $match[2];
			return 1;
		}
		if ( preg_match( "/^DELETE .*WHERE (?:backup\\.)?option_name = '([^']*)' AND (?:backup\\.)?option_value = BINARY '([^']*)'$/s", $sql, $match ) ) {
			if ( ( $options[ $match[1] ] ?? null ) !== $match[2] ) {
				return 0;
			}
			unset( $options[ $match[1] ] );
			return 1;
		}
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value < '(-?\\d+)'$/", $sql, $match ) ) {
			if ( ! isset( $options[ $match[2] ] ) || (float) $options[ $match[2] ] >= (float) $match[3] ) {
				return 0;
			}
			$options[ $match[2] ] = $match[1];
			return 1;
		}
		preg_match( "/SET (?:backup\\.)?option_value = '([^']*)' WHERE (?:backup\\.)?option_name = '([^']*)' AND (?:backup\\.)?option_value = BINARY '([^']*)'$/s", $sql, $match );
		if ( ( $options[ $match[2] ] ?? null ) !== $match[3] ) {
			return 0;
		}
		$options[ $match[2] ] = $match[1];
		return 1;
	}
}
