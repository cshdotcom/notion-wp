<?php
/**
 * 实时协作层（P3 的可落地子集，正式实现）。
 *
 * 真正的 OT/CRDT 不在范围（文档 §15），这里交付协作的四个真实能力：
 *
 * 1. 在线状态（Presence）：nwp_presence 表 + WordPress Heartbeat API
 *    （wp.heartbeat，编辑器每 15~60s 打点）。打开同一篇内容的用户互相可见，
 *    编辑器顶部横幅显示头像与名字（"张三 正在编辑"）。
 * 2. 编辑锁（软锁）：他人 60 秒内活跃时提示"由 XX 编辑中"，不硬阻止，
 *    保存前 REST 返回 409 提示（前端弹确认）。
 * 3. 区块评论：WP 评论系统（comment_type = 'nwp_block'）+ 区块锚点 meta，
 *    行内讨论、可解决（resolved）。深度复用 WordPress：通知、审核、反垃圾
 *    全部走原生管线。
 * 4. 视图数据脉搏：数据库级 modified 戳，前端 30s 轮询，数据变更提示刷新。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Collaboration {

	/**
	 * 在线状态有效期（秒）。
	 */
	const PRESENCE_TTL = 90;

	/**
	 * 挂载钩子。
	 */
	public function register() {
		// Heartbeat：编辑器打点（发送）与接收他人状态。
		add_filter( 'heartbeat_received', array( $this, 'heartbeat_received' ), 10, 2 );
		add_filter( 'heartbeat_send', array( $this, 'heartbeat_send' ), 10, 2 );

		// REST 路由在专属控制器（Notion_WP_REST_Collab）。
		// 评论支持：CPT 注册时打开（Notion_WP_Post_Types::supports()）。

		// 定时清理过期在线状态。
		if ( ! wp_next_scheduled( 'nwp_presence_gc' ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', 'nwp_presence_gc' );
		}
		add_action( 'nwp_presence_gc', array( $this, 'gc_presence' ) );

		// 数据库脉搏：行保存时刷新库级时间戳（option，最轻量）。
		add_action( 'save_post', array( $this, 'touch_database_pulse' ), 99, 2 );
		add_action( 'save_post', array( $this, 'sync_whiteboard' ), 20, 2 );

		// 保存冲突拦截：编辑锁活跃且他人持有 → 附加提示（REST entries 用）。
		add_filter( 'nwp_entry_pre_update', array( $this, 'maybe_conflict_warning' ), 10, 2 );
	}

	/* ------------------------------------------------------------------ *
	 * 在线状态
	 * ------------------------------------------------------------------ */

	/**
	 * 打点：当前用户正在看/编辑某内容。
	 *
	 * @param int    $post_id 内容 ID。
	 * @param string $mode    view|edit。
	 * @return bool
	 */
	/**
	 * 保存时同步白板数据到 post meta（供实时协作轮询读取）。
	 *
	 * @param int     $post_id 文章。
	 * @param WP_Post $post    文章。
	 */
	public function sync_whiteboard( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || empty( $post->post_content ) ) {
			return;
		}
		if ( false === strpos( $post->post_content, 'notion-wp/whiteboard' ) ) {
			return;
		}
		$blocks = parse_blocks( $post->post_content );
		foreach ( $blocks as $block ) {
			if ( 'notion-wp/whiteboard' === $block['blockName'] && ! empty( $block['attrs']['data'] ) ) {
				$data = (string) $block['attrs']['data'];
				if ( $data !== (string) get_post_meta( $post_id, '_nwp_whiteboard_data', true ) ) {
					update_post_meta( $post_id, '_nwp_whiteboard_data', wp_slash( $data ) );
					update_post_meta( $post_id, '_nwp_whiteboard_version', (int) get_post_meta( $post_id, '_nwp_whiteboard_version', true ) + 1 );
					update_post_meta( $post_id, '_nwp_whiteboard_updated', time() );
					do_action( 'nwp_whiteboard_updated', (int) $post_id, json_decode( $data, true ), (int) get_post_meta( $post_id, '_nwp_whiteboard_version', true ) );
				}
				return;
			}
		}
	}

	public static function ping( $post_id, $mode = 'edit' ) {
		global $wpdb;
		$user_id = get_current_user_id();
		if ( ! $user_id || $post_id < 1 ) {
			return false;
		}

		$table = Notion_WP_Install::table( 'nwp_presence' );
		$now   = current_time( 'mysql' );

		$exists = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d AND post_id = %d", $user_id, (int) $post_id ) // phpcs:ignore
		);

		if ( $exists ) {
			$wpdb->update(
				$table,
				array( 'last_seen' => $now, 'mode' => 'edit' === $mode ? 'edit' : 'view' ),
				array( 'id' => $exists ),
				array( '%s', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'post_id'   => (int) $post_id,
					'user_id'   => $user_id,
					'mode'      => 'edit' === $mode ? 'edit' : 'view',
					'last_seen' => $now,
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
		return true;
	}

	/**
	 * 谁在同一内容上活跃（不含自己）。
	 *
	 * @param int $post_id 内容 ID。
	 * @return array[] [{user_id, display_name, avatar, mode, seconds}]
	 */
	public static function presence( $post_id ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_presence' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::PRESENCE_TTL + (int) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id, mode, last_seen FROM {$table} WHERE post_id = %d AND user_id != %d AND last_seen >= %s",
				(int) $post_id,
				get_current_user_id(),
				$cutoff
			),
			ARRAY_A
		);

		$users = array();
		foreach ( (array) $rows as $row ) {
			$user = get_userdata( (int) $row['user_id'] );
			if ( ! $user ) {
				continue;
			}
			$users[] = array(
				'user_id'      => (int) $row['user_id'],
				'display_name' => $user->display_name,
				'avatar'       => get_avatar_url( $user->ID, array( 'size' => 32 ) ),
				'mode'         => (string) $row['mode'],
				'seconds'      => max( 0, time() - strtotime( $row['last_seen'] ) ),
			);
		}
		return $users;
	}

	/**
	 * Heartbeat 接收：'nwp_presence' 屏幕打点并带回他人状态。
	 *
	 * @param array $response 响应。
	 * @param array $data     客户端数据。
	 * @return array
	 */
	public function heartbeat_received( $response, $data ) {
		if ( empty( $data['nwp_presence_post'] ) ) {
			return $response;
		}
		$post_id = (int) $data['nwp_presence_post'];
		if ( $post_id < 1 || ! current_user_can( 'read_post', $post_id ) ) {
			return $response;
		}

		self::ping( $post_id, isset( $data['nwp_presence_mode'] ) && 'view' === $data['nwp_presence_mode'] ? 'view' : 'edit' );

		$response['nwp_presence'] = array(
			'post_id' => $post_id,
			'users'   => self::presence( $post_id ),
			'pulse'   => self::database_pulse_for_post( $post_id ),
		);
		return $response;
	}

	/**
	 * Heartbeat 发送兜底（同 data 通道）。
	 */
	public function heartbeat_send( $response, $data ) {
		return $this->heartbeat_received( $response, $data );
	}

	/**
	 * 清理过期在线状态。
	 */
	public function gc_presence() {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_presence' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::PRESENCE_TTL * 4 );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s", $cutoff ) ); // phpcs:ignore
	}

	/* ------------------------------------------------------------------ *
	 * 数据库脉搏（视图自动刷新提示）
	 * ------------------------------------------------------------------ */

	/**
	 * 行保存 → 刷新库级脉搏。
	 *
	 * @param int     $post_id 行。
	 * @param WP_Post $post    对象。
	 */
	public function touch_database_pulse( $post_id, $post ) {
		if ( wp_is_post_revision( $post ) ) {
			return;
		}
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
		if ( $database_id ) {
			update_option( 'nwp_pulse_' . (int) $database_id, time(), false );
		}
	}

	/**
	 * 库脉搏时间戳。
	 *
	 * @param int $database_id 库。
	 * @return int
	 */
	public static function database_pulse( $database_id ) {
		return (int) get_option( 'nwp_pulse_' . (int) $database_id, 0 );
	}

	/**
	 * 行 → 所属库脉搏。
	 *
	 * @param int $post_id 行。
	 * @return int
	 */
	public static function database_pulse_for_post( $post_id ) {
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
		return $database_id ? self::database_pulse( $database_id ) : 0;
	}

	/* ------------------------------------------------------------------ *
	 * 编辑锁（软）
	 * ------------------------------------------------------------------ */

	/**
	 * 更新前的冲突检查。
	 *
	 * 他人 60 秒内活跃 → 附加提示。前端展示确认弹窗（可强制保存）。
	 *
	 * @param array|WP_Error $result 透传。
	 * @param array          $payload {post_id, force}。
	 * @return array|WP_Error
	 */
	public function maybe_conflict_warning( $result, $payload ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$post_id = isset( $payload['post_id'] ) ? (int) $payload['post_id'] : 0;
		$force   = ! empty( $payload['force'] );
		if ( $post_id < 1 || $force ) {
			return $result;
		}

		$others = array_filter(
			self::presence( $post_id ),
			static function ( $user ) {
				return 'edit' === $user['mode'] && $user['seconds'] < 60;
			}
		);

		if ( ! empty( $others ) ) {
			$names = wp_list_pluck( $others, 'display_name' );
			return new WP_Error(
				'nwp_conflict',
				sprintf(
					/* translators: %s: 用户名列表 */ __( '%s 正在编辑此内容。仍要保存吗？（可能覆盖对方的修改）', 'notion-wp' ),
					implode( '、', $names )
				),
				array( 'status' => 409 )
			);
		}

		return $result;
	}

	/* ------------------------------------------------------------------ *
	 * 区块评论（附录 H1~H11：三层开关 + REST 契约 + 限流 + 块归属）
	 * ------------------------------------------------------------------ */

	/**
	 * H1 三层开关判定：区块属性 > 页面 comment_status > 全局默认。
	 *
	 * @param int    $post_id  内容。
	 * @param string $block_id 区块（空 = 只判页面级）。
	 * @return true|WP_Error 关闭时返回对应错误码。
	 */
	public static function comments_gate( $post_id, $block_id = '' ) {
		// L1：全插件开关。
		if ( ! nwp_feature_enabled( 'collab.comments' ) ) {
			return new WP_Error( 'nwp_comments_closed', __( '评论功能已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}

		// 页面级：私密/草稿不给匿名评论（H2 边界）。
		if ( ! is_user_logged_in() && ! in_array( $post->post_status, array( 'publish' ), true ) ) {
			return new WP_Error( 'nwp_comments_closed', __( '此内容不开放评论。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		if ( 'closed' === $post->comment_status ) {
			return new WP_Error( 'nwp_comments_closed', __( '这一页已关闭评论。', 'notion-wp' ), array( 'status' => 403 ) );
		}

		// 区块级（仅 blockComments 开启才判块级，H13 L1 → L2）。
		if ( '' !== $block_id && nwp_feature_enabled( 'collab.blockComments' ) ) {
			$enabled = self::block_comments_enabled( $post, $block_id );
			if ( false === $enabled ) {
				return new WP_Error( 'nwp_block_comments_closed', __( '这个块已关闭评论。', 'notion-wp' ), array( 'status' => 403 ) );
			}
		}

		return true;
	}

	/**
	 * 块级开关读取：nwpCommentsEnabled 属性（null = 继承页面 → true）。
	 *
	 * @param WP_Post $post     内容。
	 * @param string  $block_id 区块 ID。
	 * @return bool|null
	 */
	public static function block_comments_enabled( $post, $block_id ) {
		if ( preg_match_all( '/<!-- wp:(\S+)(?: (\{.*?\}))? -->/s', $post->post_content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$attrs = isset( $match[2] ) ? json_decode( $match[2], true ) : array();
				if ( is_array( $attrs ) && ( ( isset( $attrs['nwpBlockId'] ) && $attrs['nwpBlockId'] === $block_id ) || ( isset( $attrs['anchor'] ) && $attrs['anchor'] === $block_id ) ) ) {
					return array_key_exists( 'nwpCommentsEnabled', $attrs ) ? (bool) $attrs['nwpCommentsEnabled'] : null; // null = 继承页面。
				}
			}
		}
		return null; // 找不到块（动态渲染锚点）：交给 H7 归属校验兜底。
	}

	/**
	 * 块归属校验（H7）：block_id 必须存在于该 post 正文，防跨页灌评论。
	 *
	 * @param int    $post_id  内容。
	 * @param string $block_id 区块。
	 * @return bool
	 */
	public static function block_belongs_to_post( $post_id, $block_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
		$needle = (string) $block_id;
		return false !== strpos( $post->post_content, $needle );
	}

	/**
	 * 频率限制（H7）：同 IP 3 条/分钟；同用户(或 IP)对同 post 10 条/小时。
	 *
	 * @param int $post_id 内容。
	 * @return true|WP_Error
	 */
	public static function comments_rate_limit( $post_id ) {
		if ( ! nwp_feature_enabled( 'collab.rateLimit' ) ) {
			return true;
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$now = time();

		$per_ip = get_transient( 'nwp_rl_ip_' . md5( $ip ) );
		$per_ip = is_array( $per_ip ) ? $per_ip : array();
		$per_ip = array_values( array_filter( $per_ip, static function ( $ts ) use ( $now ) {
			return $ts > $now - MINUTE_IN_SECONDS;
		} ) );
		if ( count( $per_ip ) >= 3 ) {
			return new WP_Error( 'nwp_rate_limited', __( '评论太频繁，请一分钟后再试。', 'notion-wp' ), array( 'status' => 429 ) );
		}
		$per_ip[] = $now;
		set_transient( 'nwp_rl_ip_' . md5( $ip ), $per_ip, MINUTE_IN_SECONDS );

		$bucket_key = 'nwp_rl_post_' . (int) $post_id . '_' . md5( $ip . (string) get_current_user_id() );
		$per_post = get_transient( $bucket_key );
		$per_post = is_array( $per_post ) ? $per_post : array();
		$per_post = array_values( array_filter( $per_post, static function ( $ts ) use ( $now ) {
			return $ts > $now - HOUR_IN_SECONDS;
		} ) );
		if ( count( $per_post ) >= 10 ) {
			return new WP_Error( 'nwp_rate_limited', __( '这个页面你已评论很多了，请稍后再试。', 'notion-wp' ), array( 'status' => 429 ) );
		}
		$per_post[] = $now;
		set_transient( $bucket_key, $per_post, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * 给区块加评论（H5 契约）。
	 *
	 * 校验顺序：登录/权限 → 页面开关 → 块级开关 → 频率 → 内容 → 写入。
	 *
	 * @param int    $post_id   内容。
	 * @param string $block_id  区块锚点（nwpBlockId / anchor / clientId）。
	 * @param string $content   评论内容（纯文本）。
	 * @param int    $parent    父评论（回复）。
	 * @return int|WP_Error 评论 ID。
	 */
	public static function add_comment( $post_id, $block_id, $content, $parent = 0 ) {
		$post_id  = (int) $post_id;
		$block_id = trim( (string) $block_id );

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'read_post', $post_id ) ) {
			return new WP_Error( 'nwp_forbidden', __( '无权评论此内容。', 'notion-wp' ), array( 'status' => 403 ) );
		}

		// 匿名评论三关（H7）：登录 或 collab.guestComment 开。
		if ( ! is_user_logged_in() && ! nwp_feature_enabled( 'collab.guestComment' ) ) {
			return new WP_Error( 'nwp_forbidden', __( '请先登录再评论。', 'notion-wp' ), array( 'status' => 403 ) );
		}

		$gate = self::comments_gate( $post_id, $block_id );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		// 块归属（H7.5）：block_id 必须出现在正文中。
		if ( '' !== $block_id && ! self::block_belongs_to_post( $post_id, $block_id ) ) {
			return new WP_Error( 'nwp_invalid_block', __( '无效的区块。', 'notion-wp' ), array( 'status' => 422 ) );
		}

		$limit = self::comments_rate_limit( $post_id );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}

		$content = trim( wp_strip_all_tags( (string) $content ) );
		if ( '' === $content || mb_strlen( $content ) > 2000 ) {
			return new WP_Error( 'nwp_bad_request', __( '评论内容为空或过长（≤2000 字）。', 'notion-wp' ), array( 'status' => 422 ) );
		}

		$approved = nwp_feature_enabled( 'collab.moderation' ) ? 1 : 0; // 关闭审核 = 直接显示。

		$user = wp_get_current_user();
		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => $post_id,
				'comment_author'       => $user->exists() ? $user->display_name : __( '访客', 'notion-wp' ),
				'comment_author_email' => $user->exists() ? $user->user_email : '',
				'comment_author_IP'    => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'user_id'              => get_current_user_id(),
				'comment_content'      => $content, // 纯文本（H11：不做富文本）。
				'comment_type'         => 'nwp_block',
				'comment_parent'       => (int) $parent,
				'comment_approved'     => $approved,
				'comment_date'         => current_time( 'mysql' ),
			)
		);

		if ( ! $comment_id ) {
			return new WP_Error( 'nwp_server_error', __( '评论写入失败。', 'notion-wp' ), array( 'status' => 500 ) );
		}

		// H4 存储：block_id / block_type / resolved。
		update_comment_meta( $comment_id, '_nwp_block_id', sanitize_text_field( $block_id ) );
		$block_type = self::block_type_for( $post, $block_id );
		update_comment_meta( $comment_id, '_nwp_block_type', $block_type );
		update_comment_meta( $comment_id, '_nwp_resolved', 0 );

		/**
		 * 区块评论创建后（通知/邮件挂点）。
		 *
		 * @param int    $comment_id 评论。
		 * @param int    $post_id    内容。
		 * @param string $block_id   区块锚点。
		 */
		do_action( 'nwp_block_comment_added', (int) $comment_id, $post_id, $block_id );

		return (int) $comment_id;
	}

	/**
	 * 块类型（H4：转换后仍能显示上下文）。
	 */
	protected static function block_type_for( $post, $block_id ) {
		if ( preg_match_all( '/<!-- wp:(\S+)(?: (\{.*?\}))? -->/s', $post->post_content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$attrs = isset( $match[2] ) ? json_decode( $match[2], true ) : array();
				if ( is_array( $attrs ) && ( ( isset( $attrs['nwpBlockId'] ) && $attrs['nwpBlockId'] === $block_id ) || ( isset( $attrs['anchor'] ) && $attrs['anchor'] === $block_id ) ) ) {
					return (string) $match[1];
				}
			}
		}
		return '';
	}

	/**
	 * 某内容（或某区块）的评论树（H5：未审核只给作者本人）。
	 *
	 * @param int    $post_id  内容。
	 * @param string $block_id 可选：只看这个区块。
	 * @return array[]
	 */
	public static function get_comments( $post_id, $block_id = '' ) {
		$args = array(
			'post_id' => (int) $post_id,
			'type'    => 'nwp_block',
			'orderby' => 'comment_date_gmt',
			'order'   => 'ASC',
		);
		$comments = get_comments( $args );

		$flat = array();
		foreach ( (array) $comments as $comment ) {
			// H8.1：块已删除 → 孤儿评论仍返回（标记 orphan）。
			$block = (string) get_comment_meta( $comment->comment_ID, '_nwp_block_id', true );
			if ( '' !== $block_id && $block !== $block_id ) {
				continue;
			}
			// 权限：未审核评论只给作者本人 / 编辑（H5）。
			if ( '1' !== (string) $comment->comment_approved ) {
				$can_see = (int) $comment->user_id === get_current_user_id() || current_user_can( 'moderate_comments' );
				if ( ! $can_see ) {
					continue;
				}
			}

			$orphan = '' !== $block && false === strpos( (string) get_post_field( 'post_content', $comment->comment_post_ID ), $block );

			$flat[] = array(
				'id'       => (int) $comment->comment_ID,
				'block'    => $block,
				'blockType' => (string) get_comment_meta( $comment->comment_ID, '_nwp_block_type', true ),
				'author'   => $comment->comment_author,
				'avatar'   => get_avatar_url( $comment->user_id, array( 'size' => 32 ) ),
				'content'  => $comment->comment_content,
				'date'     => $comment->comment_date,
				'status'   => '1' === (string) $comment->comment_approved ? 'approved' : 'hold',
				'resolved' => (bool) get_comment_meta( $comment->comment_ID, '_nwp_resolved', true ),
				'resolvedBy' => (int) get_comment_meta( $comment->comment_ID, '_nwp_resolved_by', true ),
				'orphan'   => $orphan,
				'parent'   => (int) $comment->comment_parent,
			);
		}
		return $flat;
	}

	/**
	 * 每块评论计数（前台气泡角标，H6：0 不显示）。
	 *
	 * @param int $post_id 内容。
	 * @return array<string, int>
	 */
	public static function block_comment_counts( $post_id ) {
		$cache_key = 'nwp_bcc_' . (int) $post_id;
		$cached = wp_cache_get( $cache_key, 'notion-wp' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$counts = array();
		foreach ( self::get_comments( $post_id ) as $comment ) {
			if ( '' !== $comment['block'] ) {
				$counts[ $comment['block'] ] = ( $counts[ $comment['block'] ] ?? 0 ) + 1;
			}
		}
		wp_cache_set( $cache_key, $counts, 'notion-wp', 60 );
		return $counts;
	}

	/**
	 * 解决/重开评论线程（H5：moderate_comments 或评论作者）。
	 *
	 * @param int  $comment_id 评论。
	 * @param bool $resolved   状态。
	 * @return bool|WP_Error
	 */
	public static function resolve_comment( $comment_id, $resolved ) {
		$comment = get_comment( $comment_id );
		if ( ! $comment || 'nwp_block' !== $comment->comment_type ) {
			return new WP_Error( 'nwp_not_found', __( '评论不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! nwp_feature_enabled( 'collab.resolve' ) ) {
			return new WP_Error( 'nwp_forbidden', __( '解决功能已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		if ( ! current_user_can( 'moderate_comments' ) && (int) $comment->user_id !== get_current_user_id() ) {
			return new WP_Error( 'nwp_forbidden', __( '只有评论者或编辑可以解决此讨论。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		update_comment_meta( (int) $comment_id, '_nwp_resolved', $resolved ? 1 : 0 );
		update_comment_meta( (int) $comment_id, '_nwp_resolved_by', get_current_user_id() );
		update_comment_meta( (int) $comment_id, '_nwp_resolved_at', current_time( 'mysql' ) );
		wp_cache_delete( 'nwp_bcc_' . (int) $comment->comment_post_ID, 'notion-wp' );
		return true;
	}

	/**
	 * 页面评论总览（H6 无 JS 降级 + H8.1 孤儿归组）。
	 *
	 * @param int $post_id 内容。
	 * @return string HTML（空 = 无评论）。
	 */
	public static function render_comments_overview( $post_id ) {
		// 三层开关任一关闭：总览不渲染（已有评论数据保留在库）。
		$gate = self::comments_gate( $post_id );
		if ( is_wp_error( $gate ) ) {
			return '';
		}
		$comments = self::get_comments( $post_id );
		if ( empty( $comments ) ) {
			return '';
		}

		$items = '';
		foreach ( $comments as $comment ) {
			$label = $comment['orphan']
				? __( '已删除块', 'notion-wp' )
				: ( $comment['blockType'] ?: __( '区块', 'notion-wp' ) );
			$items .= sprintf(
				'<li class="nwp-co-item%1$s" id="nwp-comment-%2$d"><span class="nwp-co-target">%3$s</span><strong>%4$s</strong>：%5$s <time>%6$s</time>%7$s</li>',
				$comment['resolved'] ? ' is-resolved' : '',
				(int) $comment['id'],
				esc_html( $label ),
				esc_html( $comment['author'] ),
				esc_html( $comment['content'] ),
				esc_html( $comment['date'] ),
				$comment['resolved'] ? ' <span class="nwp-co-resolved">✓ ' . esc_html__( '已解决', 'notion-wp' ) . '</span>' : ''
			);
		}

		return sprintf(
			'<section class="nwp-comments-overview" aria-label="%1$s"><h2>%1$s</h2><ul class="nwp-co-list">%2$s</ul></section>',
			esc_attr__( '全部讨论', 'notion-wp' ),
			$items
		);
	}
}
