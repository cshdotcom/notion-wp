<?php
/**
 * 库成员系统（附录 H22 记录级权限）。
 *
 * 规则：
 * - owner：改结构、删库、管成员。
 * - editor：写行、改视图、不看结构。
 * - commenter：只读 + 评论。
 * - viewer：只读。
 * - 非成员：看不到库，除非库设为公开只读（_nwp_public = 1）。
 *
 * 所有列表查询在 Query 层统一加 scope 条件，禁止控制器手写 post__in。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Members {

	/**
	 * 角色标签。
	 *
	 * @return array<string, string>
	 */
	public static function roles() {
		return array(
			'owner'     => __( '所有者', 'notion-wp' ),
			'editor'    => __( '编辑者', 'notion-wp' ),
			'commenter' => __( '评论者', 'notion-wp' ),
			'viewer'    => __( '查看者', 'notion-wp' ),
		);
	}

	/**
	 * 角色权重（用于比较与判定）。
	 *
	 * @return array<string, int>
	 */
	public static function role_weights() {
		return array( 'viewer' => 10, 'commenter' => 20, 'editor' => 30, 'owner' => 40 );
	}

	/**
	 * 挂载。
	 */
	public function register() {
		add_action( 'nwp_db_member_added', array( $this, 'audit_add' ), 10, 3 );
		add_action( 'nwp_db_member_removed', array( $this, 'audit_remove' ), 10, 3 );
		add_action( 'nwp_db_member_updated', array( $this, 'audit_update' ), 10, 4 );
	}

	/**
	 * 取某库的全部成员。
	 *
	 * @param int $database_id 库。
	 * @return array<int, array{user_id:int, role:string, created_at:string}>
	 */
	public static function all( $database_id ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_db_members' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id, role, created_at FROM {$table} WHERE database_id = %d ORDER BY FIELD(role,'owner','editor','commenter','viewer'), user_id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(int) $database_id
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * 用户在某库的角色（空字符串 = 非成员）。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户，0 = 当前。
	 * @return string
	 */
	public static function role( $database_id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return '';
		}
		$cache_key = 'nwp_member_' . (int) $database_id . '_' . $user_id;
		$cached    = wp_cache_get( $cache_key, 'notion-wp' );
		if ( false !== $cached ) {
			return (string) $cached;
		}
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_db_members' );
		$role  = (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT role FROM {$table} WHERE database_id = %d AND user_id = %d LIMIT 1", (int) $database_id, (int) $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		wp_cache_set( $cache_key, $role, 'notion-wp', HOUR_IN_SECONDS );
		return $role;
	}

	/**
	 * 是否成员。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户。
	 * @return bool
	 */
	public static function is_member( $database_id, $user_id = 0 ) {
		return '' !== self::role( $database_id, $user_id );
	}

	/**
	 * 添加成员（已存在则更新角色）。
	 *
	 * @param int    $database_id 库。
	 * @param int    $user_id     用户。
	 * @param string $role        角色。
	 * @return true|WP_Error
	 */
	public static function add( $database_id, $user_id, $role = 'viewer' ) {
		$roles = self::roles();
		if ( ! isset( $roles[ $role ] ) ) {
			return new WP_Error( 'nwp_bad_request', __( '未知的成员角色。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		if ( ! get_userdata( $user_id ) ) {
			return new WP_Error( 'nwp_not_found', __( '用户不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_db_members' );
		$existing = self::role( $database_id, $user_id );
		$data = array(
			'database_id' => (int) $database_id,
			'user_id'     => (int) $user_id,
			'role'        => $role,
			'created_at'  => current_time( 'mysql' ),
		);
		$format = array( '%d', '%d', '%s', '%s' );
		if ( $existing ) {
			$ok = (bool) $wpdb->update( $table, array( 'role' => $role ), array( 'database_id' => (int) $database_id, 'user_id' => (int) $user_id ), array( '%s' ), array( '%d', '%d' ) );
			if ( $ok ) {
				self::clear_cache( $database_id, $user_id );
				do_action( 'nwp_db_member_updated', (int) $database_id, (int) $user_id, $role, $existing );
			}
			return $ok ? true : new WP_Error( 'nwp_server_error', __( '成员角色未变更或写入失败。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		$ok = (bool) $wpdb->insert( $table, $data, $format );
		if ( ! $ok ) {
			return new WP_Error( 'nwp_server_error', __( '添加成员失败。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		self::clear_cache( $database_id, $user_id );
		do_action( 'nwp_db_member_added', (int) $database_id, (int) $user_id, $role );
		return true;
	}

	/**
	 * 移除成员。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户。
	 * @return true|WP_Error
	 */
	public static function remove( $database_id, $user_id ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_db_members' );
		$role  = self::role( $database_id, $user_id );
		if ( ! $role ) {
			return new WP_Error( 'nwp_not_found', __( '该用户不是此库成员。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( 'owner' === $role && self::count_role( $database_id, 'owner' ) <= 1 ) {
			return new WP_Error( 'nwp_conflict', __( '不能移除最后一个所有者。', 'notion-wp' ), array( 'status' => 409 ) );
		}
		$ok = (bool) $wpdb->delete( $table, array( 'database_id' => (int) $database_id, 'user_id' => (int) $user_id ), array( '%d', '%d' ) );
		if ( ! $ok ) {
			return new WP_Error( 'nwp_server_error', __( '移除成员失败。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		self::clear_cache( $database_id, $user_id );
		do_action( 'nwp_db_member_removed', (int) $database_id, (int) $user_id, $role );
		return true;
	}

	/**
	 * 统计某角色数量。
	 *
	 * @param int    $database_id 库。
	 * @param string $role        角色。
	 * @return int
	 */
	public static function count_role( $database_id, $role ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_db_members' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE database_id = %d AND role = %s", (int) $database_id, $role ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * 用户可否查看库。
	 *
	 * 管理员始终可看；公开库所有人可看；成员按角色可看。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户。
	 * @return bool
	 */
	public static function can_view( $database_id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $database_id ) {
			return false;
		}
		if ( $user_id && user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		if ( (int) get_post_meta( $database_id, '_nwp_public', true ) === 1 ) {
			return true;
		}
		if ( ! $user_id ) {
			return false;
		}
		return self::is_member( $database_id, $user_id );
	}

	/**
	 * 用户可否编辑行（editor/owner，或管理员，或库作者）。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户。
	 * @return bool
	 */
	public static function can_edit( $database_id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id || ! $database_id ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		$post = get_post( $database_id );
		if ( $post && (int) $post->post_author === $user_id ) {
			return true;
		}
		$role = self::role( $database_id, $user_id );
		return in_array( $role, array( 'owner', 'editor' ), true );
	}

	/**
	 * 用户可否管理库结构（owner 或管理员）。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户。
	 * @return bool
	 */
	public static function can_manage( $database_id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id || ! $database_id ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		return 'owner' === self::role( $database_id, $user_id );
	}

	/**
	 * 用户可否评论（commenter 以上）。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户。
	 * @return bool
	 */
	public static function can_comment( $database_id, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id || ! $database_id ) {
			return false;
		}
		if ( user_can( $user_id, 'moderate_comments' ) ) {
			return true;
		}
		$weights = self::role_weights();
		$role    = self::role( $database_id, $user_id );
		return $role && $weights[ $role ] >= $weights['commenter'];
	}

	/**
	 * 某用户可见的库 ID 列表。
	 *
	 * @param int $user_id 用户。
	 * @return int[]
	 */
	public static function visible_database_ids( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id && user_can( $user_id, 'manage_options' ) ) {
			return array_map( 'intval', get_posts(
				array(
					'post_type'      => 'nwp_database',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			) );
		}
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_db_members' );
		$ids   = array();
		if ( $user_id ) {
			$member_ids = $wpdb->get_col( $wpdb->prepare( "SELECT database_id FROM {$table} WHERE user_id = %d", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $member_ids ) ) {
				$ids = array_map( 'intval', $member_ids );
			}
			// 自己创建的库。
			$own = get_posts(
				array(
					'post_type'      => 'nwp_database',
					'post_status'    => 'any',
					'author'         => $user_id,
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			$ids = array_merge( $ids, array_map( 'intval', $own ) );
		}
		// 公开库。
		$public = get_posts(
			array(
				'post_type'      => 'nwp_database',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_nwp_public',
				'meta_value'     => '1',
			)
		);
		$ids = array_merge( $ids, array_map( 'intval', $public ) );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * 审计：添加成员。
	 *
	 * @param int    $database_id 库。
	 * @param int    $user_id     用户。
	 * @param string $role        角色。
	 */
	public function audit_add( $database_id, $user_id, $role ) {
		Notion_WP_Permissions::audit( 'member_added', 'database', $database_id, compact( 'user_id', 'role' ) );
	}

	/**
	 * 审计：移除成员。
	 *
	 * @param int    $database_id 库。
	 * @param int    $user_id     用户。
	 * @param string $role        角色。
	 */
	public function audit_remove( $database_id, $user_id, $role ) {
		Notion_WP_Permissions::audit( 'member_removed', 'database', $database_id, compact( 'user_id', 'role' ) );
	}

	/**
	 * 审计：角色变更。
	 *
	 * @param int    $database_id 库。
	 * @param int    $user_id     用户。
	 * @param string $role        新角色。
	 * @param string $old_role    旧角色。
	 */
	public function audit_update( $database_id, $user_id, $role, $old_role ) {
		Notion_WP_Permissions::audit( 'member_updated', 'database', $database_id, compact( 'user_id', 'role', 'old_role' ) );
	}

	/**
	 * 清缓存。
	 *
	 * @param int $database_id 库。
	 * @param int $user_id     用户。
	 */
	protected static function clear_cache( $database_id, $user_id ) {
		wp_cache_delete( 'nwp_member_' . (int) $database_id . '_' . (int) $user_id, 'notion-wp' );
	}
}
