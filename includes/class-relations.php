<?php
/**
 * 关系表操作：关联属性（双向）与反向链接共用（文档 §4.4 nwp_relations）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Relations {

	/**
	 * 建立关联（幂等：重复添加同一条边自动忽略）。
	 *
	 * @param int    $from_id  来源行。
	 * @param int    $to_id    目标行。
	 * @param string $key      关系键（属性 key 或 backlink）。
	 * @param int    $order    排序。
	 * @return bool
	 */
	public static function add( $from_id, $to_id, $key, $order = 0 ) {
		global $wpdb;
		$from_id = (int) $from_id;
		$to_id   = (int) $to_id;
		$key     = sanitize_key( (string) $key );
		if ( $from_id < 1 || $to_id < 1 || '' === $key || $from_id === $to_id ) {
			return false;
		}
		$table = Notion_WP_Install::table( 'nwp_relations' );
		return false !== $wpdb->insert(
			$table,
			array(
				'from_id'      => $from_id,
				'to_id'        => $to_id,
				'relation_key' => $key,
				'sort_order'   => (int) $order,
			),
			array( '%d', '%d', '%s', '%d' )
		);
	}

	/**
	 * 移除一条边。
	 */
	public static function remove( $from_id, $to_id, $key ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_relations' );
		return false !== $wpdb->delete(
			$table,
			array(
				'from_id'      => (int) $from_id,
				'to_id'        => (int) $to_id,
				'relation_key' => sanitize_key( (string) $key ),
			),
			array( '%d', '%d', '%s' )
		);
	}

	/**
	 * 读取一行的某关联属性（按 sort_order 保持顺序，F-0657）。
	 *
	 * @param int    $post_id 行。
	 * @param string $key     属性 key。
	 * @return int[]
	 */
	public static function get_related( $post_id, $key ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_relations' );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT to_id FROM {$table} WHERE from_id = %d AND relation_key = %s ORDER BY sort_order ASC, id ASC",
				(int) $post_id,
				sanitize_key( (string) $key )
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * 整体写入关联（先删后插，双向同步，F-0652）。
	 *
	 * @param int    $post_id       行。
	 * @param string $key           属性 key。
	 * @param int[]  $to_ids        目标 ID 列表（顺序即展示顺序）。
	 * @param bool   $bidirectional 是否维护反向边。
	 */
	public static function set_related( $post_id, $key, $to_ids, $bidirectional = true ) {
		global $wpdb;
		$post_id = (int) $post_id;
		$key     = sanitize_key( (string) $key );
		$table   = Notion_WP_Install::table( 'nwp_relations' );

		$old = self::get_related( $post_id, $key );

		$wpdb->delete( $table, array( 'from_id' => $post_id, 'relation_key' => $key ), array( '%d', '%s' ) );

		$to_ids = array_values( array_unique( array_map( 'intval', (array) $to_ids ) ) );
		foreach ( $to_ids as $index => $to_id ) {
			if ( $to_id > 0 && $to_id !== $post_id ) {
				self::add( $post_id, $to_id, $key, $index );
			}
		}

		if ( $bidirectional ) {
			// 删除不再关联的反向边，补上新增的反向边。
			foreach ( array_diff( $old, $to_ids ) as $removed_id ) {
				self::remove( $removed_id, $post_id, $key );
			}
			foreach ( array_diff( $to_ids, $old ) as $added_id ) {
				self::add( $added_id, $post_id, $key );
			}
		}
	}

	/**
	 * 反向查询：谁关联到了我（双向关联的反面 / 反向链接）。
	 *
	 * @param int    $post_id 行。
	 * @param string $key     关系键（空 = 全部键）。
	 * @param int    $limit   数量上限。
	 * @return array<int, array{id:int, from_id:int, relation_key:string}>
	 */
	public static function get_reverse( $post_id, $key = '', $limit = 20 ) {
		global $wpdb;
		$table  = Notion_WP_Install::table( 'nwp_relations' );
		$post_id = (int) $post_id;

		if ( '' !== $key ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, from_id, relation_key FROM {$table} WHERE to_id = %d AND relation_key = %s ORDER BY id DESC LIMIT %d",
					$post_id,
					sanitize_key( (string) $key ),
					(int) $limit
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, from_id, relation_key FROM {$table} WHERE to_id = %d ORDER BY id DESC LIMIT %d",
					$post_id,
					(int) $limit
				),
				ARRAY_A
			);
		}

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'id'           => (int) $row['id'],
				'from_id'      => (int) $row['from_id'],
				'relation_key' => (string) $row['relation_key'],
			);
		}
		return $out;
	}

	/**
	 * 行删除后清理全部边。
	 */
	public static function delete_all_for( $post_id ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_relations' );
		$wpdb->delete( $table, array( 'from_id' => (int) $post_id ), array( '%d' ) );
		$wpdb->delete( $table, array( 'to_id' => (int) $post_id ), array( '%d' ) );
	}
}
