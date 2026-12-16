<?php

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/fixtures/bulk-slugs.php';

final class BulkSlugCollisionTest extends TestCase {
	private $previous_db;

	protected function setUp(): void {
		$this->previous_db = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new WCTR_Bulk_Test_DB();
		$GLOBALS['wctr_bulk_meta'] = [];
		$GLOBALS['wctr_bulk_meta_rows'] = [];
		$GLOBALS['wctr_bulk_meta_seq'] = 0;
		$GLOBALS['wctr_bulk_options'] = [];
		$GLOBALS['wctr_bulk_clean_posts'] = [];
		$GLOBALS['wctr_bulk_clean_terms'] = [];
		$GLOBALS['wctr_unique_post_calls'] = [];
		$GLOBALS['wctr_bulk_plugins'] = [];
		$GLOBALS['wctr_test_is_admin'] = true;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->previous_db;
		$GLOBALS['wctr_test_is_admin'] = false;
		$GLOBALS['wctr_bulk_plugins'] = [];
	}

	/** @dataProvider postStatuses */
	public function test_post_collision_is_skipped_without_backup( $status ): void {
		$db = $GLOBALS['wpdb'];
		$db->rows['wp_posts'] = [
			1 => $this->post( 1, 'последние-новости', $status ),
			2 => $this->post( 2, 'poslednie-novosti' ),
			3 => $this->post( 3, 'новая-запись', $status ),
		];
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'последние-новости', $db->rows['wp_posts'][1]->post_name );
		$this->assertArrayNotHasKey( 1, $GLOBALS['wctr_bulk_meta'] );
		$this->assertSame( 'novaja-zapis', $db->rows['wp_posts'][3]->post_name );
		$this->assertSame( 'новая-запись', $GLOBALS['wctr_bulk_meta'][3]['wbcr_wp_old_slug'] );
		$this->assertContains( [ 1, $status, 'post', 0 ], $GLOBALS['wctr_unique_post_calls'] );
		$this->assertSame( [ 3 ], $GLOBALS['wctr_bulk_clean_posts'] );
	}

	public function postStatuses(): array {
		return [ 'published' => [ 'publish' ], 'scheduled' => [ 'future' ], 'private' => [ 'private' ] ];
	}

	public function test_later_post_in_batch_cannot_claim_converted_slug(): void {
		$db = $GLOBALS['wpdb'];
		$db->rows['wp_posts'] = [
			1 => $this->post( 1, 'новости' ),
			2 => $this->post( 2, 'новостi' ),
		];
		WCTR_Helper::convertExistingSlugs();
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'novosti', $db->rows['wp_posts'][1]->post_name );
		$this->assertSame( 'новостi', $db->rows['wp_posts'][2]->post_name );
		$this->assertArrayNotHasKey( 2, $GLOBALS['wctr_bulk_meta'] );
	}

	public function test_page_collision_respects_parent_and_post_type(): void {
		$db = $GLOBALS['wpdb'];
		$db->rows['wp_posts'] = [
			1 => $this->post( 1, 'новости', 'publish', 'page', 10 ),
			2 => $this->post( 2, 'novosti', 'publish', 'page', 10 ),
			3 => $this->post( 3, 'новости', 'publish', 'page', 20 ),
			4 => $this->post( 4, 'новости' ),
		];
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'новости', $db->rows['wp_posts'][1]->post_name );
		$this->assertSame( 'novosti', $db->rows['wp_posts'][3]->post_name );
		$this->assertSame( 'novosti', $db->rows['wp_posts'][4]->post_name );
	}

	public function test_term_collision_is_scoped_to_taxonomy(): void {
		$db = $GLOBALS['wpdb'];
		$db->rows['wp_terms'] = [
			1 => $this->term( 1, 'новости', 'category' ),
			2 => $this->term( 2, 'novosti', 'category' ),
			3 => $this->term( 3, 'новости', 'post_tag' ),
		];
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'новости', $db->rows['wp_terms'][1]->slug );
		$this->assertArrayNotHasKey( 'wbcr_wp_term_1_old_slug', $GLOBALS['wctr_bulk_options'] );
		$this->assertSame( 'novosti', $db->rows['wp_terms'][3]->slug );
		$this->assertSame( 'новости', $GLOBALS['wctr_bulk_options']['wbcr_wp_term_3_old_slug'] );
		$this->assertSame( [ [ 3, 'post_tag' ] ], $GLOBALS['wctr_bulk_clean_terms'] );
	}

	public function test_later_term_in_batch_cannot_claim_converted_slug(): void {
		$db = $GLOBALS['wpdb'];
		$db->rows['wp_terms'] = [
			1 => $this->term( 1, 'новости', 'category' ),
			2 => $this->term( 2, 'новостi', 'category' ),
		];
		WCTR_Helper::convertExistingSlugs();
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'novosti', $db->rows['wp_terms'][1]->slug );
		$this->assertSame( 'новостi', $db->rows['wp_terms'][2]->slug );
		$this->assertArrayNotHasKey( 'wbcr_wp_term_2_old_slug', $GLOBALS['wctr_bulk_options'] );
	}

	/** @dataProvider integrationTables */
	public function test_integration_collision_keeps_original_slug_and_backup( $plugin, $table, $key, $backup ): void {
		$db = $GLOBALS['wpdb'];
		$GLOBALS['wctr_bulk_plugins'] = [ $plugin ];
		$cache = new class {
			public function clear_cache() {}
			public function clear_db_cache() {}
		};
		$GLOBALS['wctr_bulk_wpforo'] = (object) [ 'phrase' => $cache, 'member' => $cache ];
		$db->rows[ $table ] = [
			1 => (object) [ $key => '1', 'slug' => 'новости' ],
			2 => (object) [ $key => '2', 'slug' => 'novosti' ],
			3 => (object) [ $key => '3', 'slug' => 'новая-запись' ],
			4 => (object) [ $key => '4', 'slug' => rawurlencode( 'новая-запись' ) ],
		];
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'новости', $db->rows[ $table ][1]->slug );
		$this->assertArrayNotHasKey( $backup . '1_old_slug', $GLOBALS['wctr_bulk_options'] );
		$this->assertSame( 'novaja-zapis', $db->rows[ $table ][3]->slug );
		$this->assertSame( 'новая-запись', $GLOBALS['wctr_bulk_options'][ $backup . '3_old_slug' ] );
		$this->assertSame( rawurlencode( 'новая-запись' ), $db->rows[ $table ][4]->slug );
	}

	public function integrationTables(): array {
		return [
			'BuddyPress groups' => [ 'buddypress/bp-loader.php', 'wp_bp_groups', 'id', 'wbcr_bp_groups_' ],
			'Asgaros forums' => [ 'asgaros-forum/asgaros-forum.php', 'wp_forum_forums', 'id', 'wbcr_asgaros_forums_' ],
			'Asgaros topics' => [ 'asgaros-forum/asgaros-forum.php', 'wp_forum_topics', 'id', 'wbcr_asgaros_topics_' ],
			'wpForo forums' => [ 'wpforo/wpforo.php', 'wp_wpforo_forums', 'forumid', 'wbcr_wpforo_forums_' ],
			'wpForo topics' => [ 'wpforo/wpforo.php', 'wp_wpforo_topics', 'topicid', 'wbcr_wpforo_topics_' ],
		];
	}

	public function test_failed_post_and_term_updates_preserve_backup_state(): void {
		$db = $GLOBALS['wpdb'];
		$db->failed_id = 1;
		$db->rows['wp_posts'] = [ 1 => $this->post( 1, 'новости' ) ];
		$db->rows['wp_terms'] = [ 1 => $this->term( 1, 'новости', 'category' ) ];
		WCTR_Helper::convertExistingSlugs();
		$this->assertEmpty( $GLOBALS['wctr_bulk_meta'][1] ?? [] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_options'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_posts'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_terms'] );
		$GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] = 'original-term';
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'original-term', $GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] );
	}

	/** @dataProvider postStatuses */
	public function test_post_rollback_skips_occupied_original_and_retries( $status ): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_posts'] = [
			1 => $this->post( 1, 'novosti', $status ),
			2 => $this->post( 2, $original ),
			3 => $this->post( 3, 'drugaja-zapis', $status ),
		];
		$GLOBALS['wctr_bulk_meta'] = [
			1 => [ 'wbcr_wp_old_slug' => $original ],
			3 => [ 'wbcr_wp_old_slug' => rawurlencode( 'другая-запись' ) ],
		];
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows['wp_posts'][1]->post_name );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_meta'][1]['wbcr_wp_old_slug'] );
		$this->assertSame( rawurlencode( 'другая-запись' ), $db->rows['wp_posts'][3]->post_name );
		$this->assertEmpty( $GLOBALS['wctr_bulk_meta'][3] );
		$this->assertSame( [ 3 ], $GLOBALS['wctr_bulk_clean_posts'] );
		unset( $db->rows['wp_posts'][2] );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $original, $db->rows['wp_posts'][1]->post_name );
		$this->assertEmpty( $GLOBALS['wctr_bulk_meta'][1] );
	}

	public function test_post_rollback_retains_other_backup_when_one_restore_succeeds(): void {
		$db = $GLOBALS['wpdb'];
		$free = rawurlencode( 'новости' );
		$occupied = rawurlencode( 'новое-имя' );
		$db->rows['wp_posts'] = [ 1 => $this->post( 1, 'novosti' ), 2 => $this->post( 2, $occupied ) ];
		$GLOBALS['wctr_bulk_meta'] = [ 1 => [ 'wbcr_wp_old_slug' => [ rawurlencode( 'раннее-имя' ), $free, $occupied ] ] ];
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $free, $db->rows['wp_posts'][1]->post_name );
		$this->assertSame( [ $occupied ], $GLOBALS['wctr_bulk_meta'][1]['wbcr_wp_old_slug'] );
		$this->assertSame( [ 1, 1 ], $GLOBALS['wctr_bulk_clean_posts'] );
	}

	public function test_page_rollback_checks_the_original_parent_namespace(): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_posts'] = [
			1 => $this->post( 1, 'novosti', 'publish', 'page', 10 ),
			2 => $this->post( 2, $original, 'publish', 'page', 10 ),
			3 => $this->post( 3, 'novosti', 'publish', 'page', 20 ),
		];
		$GLOBALS['wctr_bulk_meta'] = [ 1 => [ 'wbcr_wp_old_slug' => $original ], 3 => [ 'wbcr_wp_old_slug' => $original ] ];
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows['wp_posts'][1]->post_name );
		$this->assertSame( $original, $db->rows['wp_posts'][3]->post_name );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_meta'][1]['wbcr_wp_old_slug'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_meta'][3] );
	}

	public function test_term_rollback_skips_occupied_original_in_same_taxonomy(): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_terms'] = [
			1 => $this->term( 1, 'novosti', 'category' ),
			2 => $this->term( 2, $original, 'category' ),
			3 => $this->term( 3, 'drugaja-zapis', 'category' ),
			4 => $this->term( 4, $original, 'post_tag' ),
		];
		$GLOBALS['wctr_bulk_options'] = [ 'wbcr_wp_term_1_old_slug' => $original, 'wbcr_wp_term_3_old_slug' => rawurlencode( 'другая-запись' ) ];
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows['wp_terms'][1]->slug );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] );
		$this->assertSame( rawurlencode( 'другая-запись' ), $db->rows['wp_terms'][3]->slug );
		$this->assertArrayNotHasKey( 'wbcr_wp_term_3_old_slug', $GLOBALS['wctr_bulk_options'] );
		$this->assertSame( [ [ 3, 'category' ] ], $GLOBALS['wctr_bulk_clean_terms'] );
		unset( $db->rows['wp_terms'][2] );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $original, $db->rows['wp_terms'][1]->slug );
		$this->assertArrayNotHasKey( 'wbcr_wp_term_1_old_slug', $GLOBALS['wctr_bulk_options'] );
	}

	/** @dataProvider integrationTables */
	public function test_integration_rollback_skips_occupied_original_and_retries( $plugin, $table, $key, $backup ): void {
		$db = $GLOBALS['wpdb'];
		$GLOBALS['wctr_bulk_plugins'] = [ $plugin ];
		$cache = new class {
			public function clear_cache() {}
			public function clear_db_cache() {}
		};
		$GLOBALS['wctr_bulk_wpforo'] = (object) [ 'phrase' => $cache, 'member' => $cache ];
		$original = rawurlencode( 'новости' );
		$db->rows[ $table ] = [
			1 => (object) [ $key => '1', 'slug' => 'novosti' ],
			2 => (object) [ $key => '2', 'slug' => $original ],
			3 => (object) [ $key => '3', 'slug' => 'drugaja-zapis' ],
		];
		$GLOBALS['wctr_bulk_options'] = [ $backup . '1_old_slug' => $original, $backup . '3_old_slug' => rawurlencode( 'другая-запись' ) ];
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows[ $table ][1]->slug );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_options'][ $backup . '1_old_slug' ] );
		$this->assertSame( rawurlencode( 'другая-запись' ), $db->rows[ $table ][3]->slug );
		$this->assertArrayNotHasKey( $backup . '3_old_slug', $GLOBALS['wctr_bulk_options'] );
		unset( $db->rows[ $table ][2] );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $original, $db->rows[ $table ][1]->slug );
		$this->assertArrayNotHasKey( $backup . '1_old_slug', $GLOBALS['wctr_bulk_options'] );
		$db->rows[ $table ][4] = (object) [ $key => '4', 'slug' => 'novaja-zapis' ];
		$GLOBALS['wctr_bulk_options'][ $backup . '4_old_slug' ] = rawurlencode( 'новая-запись' );
		$db->failed_id = 4;
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novaja-zapis', $db->rows[ $table ][4]->slug );
		$this->assertSame( rawurlencode( 'новая-запись' ), $GLOBALS['wctr_bulk_options'][ $backup . '4_old_slug' ] );
	}

	public function test_failed_post_and_term_restores_keep_backups(): void {
		$db = $GLOBALS['wpdb'];
		$db->failed_id = 1;
		$original = rawurlencode( 'новости' );
		$db->rows['wp_posts'] = [ 1 => $this->post( 1, 'novosti' ) ];
		$db->rows['wp_terms'] = [ 1 => $this->term( 1, 'novosti', 'category' ) ];
		$GLOBALS['wctr_bulk_meta'] = [ 1 => [ 'wbcr_wp_old_slug' => $original ] ];
		$GLOBALS['wctr_bulk_options'] = [ 'wbcr_wp_term_1_old_slug' => $original ];
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $original, $GLOBALS['wctr_bulk_meta'][1]['wbcr_wp_old_slug'] ?? null );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] ?? null );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_posts'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_terms'] );
	}

	/** @dataProvider emptySlugResources */
	public function test_empty_transliteration_keeps_slug_without_backup_or_cache_clear( $resource ): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'ъ' );
		$GLOBALS['wctr_bulk_plugins'] = [ 'buddypress/bp-loader.php' ];
		if ( 'post' === $resource ) {
			$db->rows['wp_posts'] = [ 1 => $this->post( 1, $original ) ];
		} elseif ( 'term' === $resource ) {
			$db->rows['wp_terms'] = [ 1 => $this->term( 1, $original, 'category' ) ];
		} else {
			$db->rows['wp_bp_groups'] = [ 1 => (object) [ 'id' => '1', 'slug' => $original ] ];
		}
		WCTR_Helper::convertExistingSlugs();
		$row = reset( $db->rows )[1];
		$this->assertSame( $original, $row->post_name ?? $row->slug );
		$this->assertEmpty( $GLOBALS['wctr_bulk_meta'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_options'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_posts'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_terms'] );
	}

	public function emptySlugResources(): array {
		return [ 'post' => [ 'post' ], 'term' => [ 'term' ], 'BuddyPress' => [ 'BuddyPress' ] ];
	}

	/** @dataProvider postClaimScopes */
	public function test_conversion_skips_post_claimed_between_check_and_write( $status, $type, $parent, $other_type, $other_parent ): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_posts'] = [ 1 => $this->post( 1, $original, $status, $type, $parent ) ];
		$db->before_write = function () use ( $db, $other_type, $other_parent ) {
			$db->rows['wp_posts'][2] = $this->post( 2, 'novosti', 'publish', $other_type, $other_parent );
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( $original, $db->rows['wp_posts'][1]->post_name );
		$this->assertEmpty( $GLOBALS['wctr_bulk_meta'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_posts'] );
		unset( $db->rows['wp_posts'][2] );
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'novosti', $db->rows['wp_posts'][1]->post_name );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_meta'][1]['wbcr_wp_old_slug'] );
	}

	public function test_conversion_skips_term_claimed_between_check_and_write(): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_terms'] = [ 1 => $this->term( 1, $original, 'category' ) ];
		$db->before_write = function () use ( $db ) {
			$db->rows['wp_terms'][2] = $this->term( 2, 'novosti', 'category' );
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( $original, $db->rows['wp_terms'][1]->slug );
		$this->assertEmpty( $GLOBALS['wctr_bulk_options'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_terms'] );
	}

	/** @dataProvider integrationTables */
	public function test_conversion_skips_integration_slug_claimed_between_check_and_write( $plugin, $table, $key, $backup ): void {
		$db = $GLOBALS['wpdb'];
		$GLOBALS['wctr_bulk_plugins'] = [ $plugin ];
		$cache = new class {
			public function clear_cache() {}
			public function clear_db_cache() {}
		};
		$GLOBALS['wctr_bulk_wpforo'] = (object) [ 'phrase' => $cache, 'member' => $cache ];
		$original = rawurlencode( 'новости' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => $original ] ];
		$db->before_write = static function () use ( $db, $table, $key ) {
			$db->rows[ $table ][2] = (object) [ $key => '2', 'slug' => 'novosti' ];
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( $original, $db->rows[ $table ][1]->slug );
		$this->assertArrayNotHasKey( $backup . '1_old_slug', $GLOBALS['wctr_bulk_options'] );
	}

	public function test_conversion_does_not_overwrite_an_edited_source_slug(): void {
		$db = $GLOBALS['wpdb'];
		$db->rows['wp_posts'] = [ 1 => $this->post( 1, rawurlencode( 'новости' ) ) ];
		$db->before_write = function () use ( $db ) {
			$db->rows['wp_posts'][1] = $this->post( 1, 'editor-slug' );
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'editor-slug', $db->rows['wp_posts'][1]->post_name );
		$this->assertEmpty( $GLOBALS['wctr_bulk_meta'] );
	}

	public function postClaimScopes(): array {
		return [
			'published post' => [ 'publish', 'post', 0, 'post', 0 ],
			'scheduled post' => [ 'future', 'post', 0, 'post', 0 ],
			'private post' => [ 'private', 'post', 0, 'post', 0 ],
			'page and sibling attachment' => [ 'publish', 'page', 10, 'attachment', 10 ],
			'attachment and post' => [ 'publish', 'attachment', 0, 'post', 0 ],
		];
	}

	public function test_rollback_skips_post_claimed_between_check_and_write(): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_posts'] = [ 1 => $this->post( 1, 'novosti' ) ];
		$GLOBALS['wctr_bulk_meta'] = [ 1 => [ 'wbcr_wp_old_slug' => $original ] ];
		$db->before_write = function () use ( $db, $original ) {
			$db->rows['wp_posts'][2] = $this->post( 2, $original );
		};
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows['wp_posts'][1]->post_name );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_meta'][1]['wbcr_wp_old_slug'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_posts'] );
	}

	public function test_rollback_skips_term_claimed_between_check_and_write(): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_terms'] = [ 1 => $this->term( 1, 'novosti', 'category' ) ];
		$GLOBALS['wctr_bulk_options'] = [ 'wbcr_wp_term_1_old_slug' => $original ];
		$db->before_write = function () use ( $db, $original ) {
			$db->rows['wp_terms'][2] = $this->term( 2, $original, 'category' );
		};
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows['wp_terms'][1]->slug );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] );
		$this->assertEmpty( $GLOBALS['wctr_bulk_clean_terms'] );
	}

	/** @dataProvider integrationTables */
	public function test_rollback_skips_integration_slug_claimed_between_check_and_write( $plugin, $table, $key, $backup ): void {
		$db = $GLOBALS['wpdb'];
		$GLOBALS['wctr_bulk_plugins'] = [ $plugin ];
		$cache = new class {
			public function clear_cache() {}
			public function clear_db_cache() {}
		};
		$GLOBALS['wctr_bulk_wpforo'] = (object) [ 'phrase' => $cache, 'member' => $cache ];
		$original = rawurlencode( 'новости' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => 'novosti' ] ];
		$GLOBALS['wctr_bulk_options'] = [ $backup . '1_old_slug' => $original ];
		$db->before_write = static function () use ( $db, $table, $key, $original ) {
			$db->rows[ $table ][2] = (object) [ $key => '2', 'slug' => $original ];
		};
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows[ $table ][1]->slug );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_options'][ $backup . '1_old_slug' ] );
	}

	/** @dataProvider emptySlugResources */
	public function test_interrupted_conversion_after_slug_write_keeps_backup( $resource ): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$GLOBALS['wctr_bulk_plugins'] = [ 'buddypress/bp-loader.php' ];
		if ( 'post' === $resource ) {
			$db->rows['wp_posts'] = [ 1 => $this->post( 1, $original ) ];
		} elseif ( 'term' === $resource ) {
			$db->rows['wp_terms'] = [ 1 => $this->term( 1, $original, 'category' ) ];
		} else {
			$db->rows['wp_bp_groups'] = [ 1 => (object) [ 'id' => '1', 'slug' => $original ] ];
		}
		$db->after_write = static function () {
			throw new RuntimeException( 'Interrupted after slug write' );
		};
		try {
			WCTR_Helper::convertExistingSlugs();
			$this->fail( 'Expected conversion to stop after the slug write.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Interrupted after slug write', $e->getMessage() );
		}
		if ( 'post' === $resource ) {
			$this->assertSame( 'novosti', $db->rows['wp_posts'][1]->post_name );
			$this->assertSame( $original, $GLOBALS['wctr_bulk_meta'][1]['wbcr_wp_old_slug'] ?? null );
		} elseif ( 'term' === $resource ) {
			$this->assertSame( 'novosti', $db->rows['wp_terms'][1]->slug );
			$this->assertSame( $original, $GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] ?? null );
		} else {
			$this->assertSame( 'novosti', $db->rows['wp_bp_groups'][1]->slug );
			$this->assertSame( $original, $GLOBALS['wctr_bulk_options']['wbcr_bp_groups_1_old_slug'] ?? null );
		}
		WCTR_Helper::rollbackUrlChanges();
		$row = reset( $db->rows )[1];
		$this->assertSame( $original, $row->post_name ?? $row->slug );
	}

	/** @dataProvider optionBackupResources */
	public function test_reconversion_backs_up_the_slug_it_replaces( string $table, string $key, string $backup ): void {
		$db = $GLOBALS['wpdb'];
		$GLOBALS['wctr_bulk_plugins'] = [ 'buddypress/bp-loader.php' ];
		$replaced = rawurlencode( 'новости' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => $replaced, 'taxonomy' => 'category', 'parent' => 0 ] ];
		$GLOBALS['wctr_bulk_options'][ $backup ] = rawurlencode( 'старое-имя' );
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'novosti', $db->rows[ $table ][1]->slug );
		$this->assertSame( $replaced, $GLOBALS['wctr_bulk_options'][ $backup ] ?? null );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $replaced, $db->rows[ $table ][1]->slug );
	}

	/** @return array<string, array{string, string, string}> */
	public function optionBackupResources(): array {
		return [
			'term' => [ 'wp_terms', 'term_id', 'wbcr_wp_term_1_old_slug' ],
			'BuddyPress group' => [ 'wp_bp_groups', 'id', 'wbcr_bp_groups_1_old_slug' ],
		];
	}

	/** @dataProvider overlappingRunCases */
	public function test_overlapping_run_keeps_the_backup_the_other_run_stored( string $hook, string $table, string $key, string $backup, ?string $older_backup ): void {
		$db = $GLOBALS['wpdb'];
		$GLOBALS['wctr_bulk_plugins'] = [ 'buddypress/bp-loader.php' ];
		$edited = rawurlencode( 'другое' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => rawurlencode( 'новости' ), 'taxonomy' => 'category', 'parent' => 0 ] ];
		if ( null !== $older_backup ) {
			$GLOBALS['wctr_bulk_options'][ $backup ] = $older_backup;
		}
		$db->{$hook} = static function () use ( $db, $table, $edited ) {
			$db->rows[ $table ][1] = (object) array_merge( (array) $db->rows[ $table ][1], [ 'slug' => $edited ] );
			WCTR_Helper::convertExistingSlugs();
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( $edited, $db->rows[ $table ][1]->slug );
		$this->assertSame( $older_backup, $GLOBALS['wctr_bulk_options'][ $backup ] ?? null );
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'drugoe', $db->rows[ $table ][1]->slug );
		$this->assertSame( $edited, $GLOBALS['wctr_bulk_options'][ $backup ] ?? null );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $edited, $db->rows[ $table ][1]->slug );
	}

	/** @return array<string, array{string, string, string, string, string|null}> */
	public function overlappingRunCases(): array {
		$cases = [];
		foreach ( [ 'before backup' => 'before_option_write', 'before slug write' => 'before_write' ] as $when => $hook ) {
			foreach ( $this->optionBackupResources() as $resource => $args ) {
				foreach ( [ 'no older backup' => null, 'older backup' => rawurlencode( 'старое-имя' ) ] as $state => $older_backup ) {
					$cases[ "$resource, other run $when, $state" ] = array_merge( [ $hook ], $args, [ $older_backup ] );
				}
			}
		}
		return $cases;
	}

	/** @dataProvider failedOverlappingCases */
	public function test_failed_overlapping_runs_restore_the_previous_backup( string $table, string $key, string $backup, ?string $older_backup ): void {
		$db = $GLOBALS['wpdb'];
		$this->enableIntegrations();
		$original = rawurlencode( 'новости' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => $original, 'taxonomy' => 'category', 'parent' => 0 ] ];
		if ( null !== $older_backup ) {
			$GLOBALS['wctr_bulk_options'][ $backup ] = $older_backup;
		}
		$contender_wrote = false;
		$db->before_write = static function () use ( $db, $table, &$contender_wrote ) {
			$db->rows[ $table ][1] = (object) array_merge( (array) $db->rows[ $table ][1], [ 'slug' => rawurlencode( 'другое' ) ] );
			$db->before_write = static function () use ( &$contender_wrote ) {
				$contender_wrote = true;
			};
			WCTR_Helper::convertExistingSlugs();
			$db->before_write = null;
			$db->rows[ $table ][1] = (object) array_merge( (array) $db->rows[ $table ][1], [ 'slug' => 'editor-saved' ] );
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertFalse( $contender_wrote, 'A contender must not replace an in-flight backup.' );
		$this->assertSame( 'editor-saved', $db->rows[ $table ][1]->slug );
		$this->assertSame( $older_backup, $GLOBALS['wctr_bulk_options'][ $backup ] ?? null );
		$this->assertArrayNotHasKey( $backup . '_lock', $GLOBALS['wctr_bulk_options'] );
		if ( null === $older_backup ) {
			WCTR_Helper::rollbackUrlChanges();
			$this->assertSame( 'editor-saved', $db->rows[ $table ][1]->slug );
		}
	}

	/** @return list<array{string, string, string, string|null}> */
	public function failedOverlappingCases(): array {
		$resources = [ [ 'wp_terms', 'term_id', 'wbcr_wp_term_1_old_slug' ] ];
		foreach ( $this->integrationTables() as $args ) {
			$resources[] = [ $args[1], $args[2], $args[3] . '1_old_slug' ];
		}
		$cases = [];
		foreach ( $resources as $args ) {
			foreach ( [ null, rawurlencode( 'старое-имя' ) ] as $previous ) {
				$cases[] = array_merge( $args, [ $previous ] );
			}
		}
		return $cases;
	}

	public function test_claimed_item_is_skipped_until_the_claim_is_released(): void {
		$db = $GLOBALS['wpdb'];
		$claim = 'wbcr_wp_term_1_old_slug_lock';
		$original = rawurlencode( 'новости' );
		$db->rows['wp_terms'] = [ 1 => $this->term( 1, $original, 'category' ) ];
		$GLOBALS['wctr_bulk_options'][ $claim ] = (string) time();
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( $original, $db->rows['wp_terms'][1]->slug );
		$this->assertSame( [ $claim ], array_keys( $GLOBALS['wctr_bulk_options'] ) );
		unset( $GLOBALS['wctr_bulk_options'][ $claim ] );
		WCTR_Helper::convertExistingSlugs();
		$GLOBALS['wctr_bulk_options'][ $claim ] = (string) time();
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows['wp_terms'][1]->slug );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] );
		unset( $GLOBALS['wctr_bulk_options'][ $claim ] );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $original, $db->rows['wp_terms'][1]->slug );
		$this->assertEmpty( $GLOBALS['wctr_bulk_options'] );
	}

	/** @dataProvider optionBackupResources */
	public function test_conversion_and_rollback_work_when_named_locks_fail( string $table, string $key, string $backup ): void {
		$db = $GLOBALS['wpdb'];
		$this->enableIntegrations();
		$original = rawurlencode( 'новости' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => $original, 'taxonomy' => 'category', 'parent' => 0 ] ];
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'novosti', $db->rows[ $table ][1]->slug );
		$this->assertSame( [ $backup => $original ], $GLOBALS['wctr_bulk_options'] );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $original, $db->rows[ $table ][1]->slug );
		$this->assertEmpty( $GLOBALS['wctr_bulk_options'] );
	}

	public function test_abandoned_claim_is_taken_over(): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_terms'] = [ 1 => $this->term( 1, $original, 'category' ) ];
		$GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug_lock'] = (string) ( time() - 3600 );
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'novosti', $db->rows['wp_terms'][1]->slug );
		$this->assertSame( [ 'wbcr_wp_term_1_old_slug' => $original ], $GLOBALS['wctr_bulk_options'] );
	}

	/** @dataProvider optionBackupResources */
	public function test_run_whose_claim_was_taken_over_writes_nothing( string $table, string $key, string $backup ): void {
		$db = $GLOBALS['wpdb'];
		$this->enableIntegrations();
		$original = rawurlencode( 'новости' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => 'novosti', 'taxonomy' => 'category', 'parent' => 0 ] ];
		$GLOBALS['wctr_bulk_options'][ $backup ] = $original;
		// Restore stalls past the claim TTL after writing the old slug, and a conversion takes the claim over.
		$db->after_write = static function () use ( $backup ) {
			$GLOBALS['wctr_bulk_options'][ $backup . '_lock' ] = (string) ( time() - 3600 );
			WCTR_Helper::convertExistingSlugs();
		};
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( 'novosti', $db->rows[ $table ][1]->slug );
		$this->assertSame( [ $backup => $original ], $GLOBALS['wctr_bulk_options'] );
		WCTR_Helper::rollbackUrlChanges();
		$this->assertSame( $original, $db->rows[ $table ][1]->slug );
		$this->assertEmpty( $GLOBALS['wctr_bulk_options'] );
	}

	/** @dataProvider optionBackupResources */
	public function test_rollback_does_not_consume_an_inflight_conversion_backup( string $table, string $key, string $backup ): void {
		$db = $GLOBALS['wpdb'];
		$this->enableIntegrations();
		$original = rawurlencode( 'новости' );
		$db->rows[ $table ] = [ 1 => (object) [ $key => '1', 'slug' => $original, 'taxonomy' => 'category', 'parent' => 0 ] ];
		$db->before_write = static function () use ( $db, $table ) {
			$db->rows[ $table ][1] = (object) array_merge( (array) $db->rows[ $table ][1], [ 'slug' => 'editor-saved' ] );
			WCTR_Helper::rollbackUrlChanges();
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'editor-saved', $db->rows[ $table ][1]->slug );
		$this->assertArrayNotHasKey( $backup, $GLOBALS['wctr_bulk_options'] );
	}

	private function enableIntegrations(): void {
		$GLOBALS['wctr_bulk_plugins'] = array_column( $this->integrationTables(), 0 );
		$cache = new class {
			public function clear_cache() {}
			public function clear_db_cache() {}
		};
		$GLOBALS['wctr_bulk_wpforo'] = (object) [ 'phrase' => $cache, 'member' => $cache ];
	}

	public function test_concurrent_conversion_does_not_erase_backup_on_no_row_write(): void {
		$db = $GLOBALS['wpdb'];
		$original = rawurlencode( 'новости' );
		$db->rows['wp_terms'] = [ 1 => $this->term( 1, $original, 'category' ) ];
		$db->before_write = function () use ( $db ) {
			$db->rows['wp_terms'][1] = $this->term( 1, 'novosti', 'category' );
		};
		WCTR_Helper::convertExistingSlugs();
		$this->assertSame( 'novosti', $db->rows['wp_terms'][1]->slug );
		$this->assertSame( $original, $GLOBALS['wctr_bulk_options']['wbcr_wp_term_1_old_slug'] ?? null );
	}

	private function post( $id, $slug, $status = 'publish', $type = 'post', $parent = 0 ): stdClass {
		return (object) [ 'ID' => $id, 'post_name' => $slug, 'post_status' => $status, 'post_type' => $type, 'post_parent' => $parent ];
	}

	private function term( $id, $slug, $taxonomy ): stdClass {
		return (object) [ 'term_id' => $id, 'slug' => $slug, 'taxonomy' => $taxonomy, 'parent' => 0 ];
	}
}
