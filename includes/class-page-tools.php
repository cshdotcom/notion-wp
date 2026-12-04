<?php
/**
 * 页面工具：锁定、复制、归档、回收站、修订（附录 A / 内容域）。
 *
 * 全部受功能开关控制：
 * - content.pageLock / content.pageDuplicate / db.archive / content.trash / content.revisions
 *
 * 锁定语义：锁定后只有管理员（或锁定人）能编辑；其他人只读但可评论。
 * 复制语义：新页面为草稿，复制正文、摘要、属性 meta、分类、特色图片，不复制评论。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Page_Tools {

	/**
	 * 挂载。
	 */
	public function register() {
		add_filter( 'map_meta_cap', array( $this, 'map_meta_cap' ), 10, 4 );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 30, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 30, 2 );
		add_filter( 'the_content', array( $this, 'readonly_banner' ), 5 );
		add_action( 'pre_get_posts', array( $this, 'exclude_archived' ) );
		add_action( 'admin_post_nwp_page_action', array( $this, 'handle_action' ) );
		add_action( 'wp_trash_post', array( $this, 'audit_trash' ) );
		add_action( 'untrash_post', array( $this, 'audit_untrash' ) );
	}

	/**
	 * 页面是否锁定。
	 *
	 * @param int $post_id 页面。
	 * @return bool
	 */
	public static function is_locked( $post_id ) {
		return (int) get_post_meta( (int) $post_id, '_nwp_locked', true ) === 1;
	}

	/**
	 * 锁定人。
	 *
	 * @param int $post_id 页面。
	 * @return int
	 */
	public static function locked_by( $post_id ) {
		return (int) get_post_meta( (int) $post_id, '_nwp_locked_by', true );
	}

	/**
	 * 设置锁定。
	 *
	 * @param int  $post_id 页面。
	 * @param bool $locked  是否锁定。
	 * @param int  $user_id 操作者。
	 * @return true|WP_Error
	 */
	public static function set_lock( $post_id, $locked = true, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! nwp_feature_enabled( 'content.pageLock' ) ) {
			return new WP_Error( 'nwp_not_found', __( '页面锁定功能已关闭。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '页面不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'nwp_forbidden', __( '你没有权限锁定这个页面。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		if ( $locked ) {
			update_post_meta( $post_id, '_nwp_locked', 1 );
			update_post_meta( $post_id, '_nwp_locked_by', $user_id );
			update_post_meta( $post_id, '_nwp_locked_at', time() );
		} else {
			delete_post_meta( $post_id, '_nwp_locked' );
			delete_post_meta( $post_id, '_nwp_locked_by' );
			delete_post_meta( $post_id, '_nwp_locked_at' );
		}
		Notion_WP_Permissions::audit( $locked ? 'page_locked' : 'page_unlocked', 'post', $post_id );
		return true;
	}

	/**
	 * 锁定后禁止非管理员编辑（map_meta_cap）。
	 *
	 * @param array  $caps    能力。
	 * @param string $cap     请求能力。
	 * @param int    $user_id 用户。
	 * @param array  $args    参数。
	 * @return array
	 */
	public function map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_post', 'edit_page' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}
		$post_id = (int) $args[0];
		if ( ! self::is_locked( $post_id ) ) {
			return $caps;
		}
		if ( user_can( $user_id, 'manage_options' ) || (int) get_post_meta( $post_id, '_nwp_locked_by', true ) === (int) $user_id ) {
			return $caps;
		}
		return array( 'do_not_allow' );
	}

	/**
	 * 复制页面。
	 *
	 * @param int    $post_id 源。
	 * @param string $status  新页面状态（默认 draft）。
	 * @param int    $user_id 操作者。
	 * @return int|WP_Error 新页面 ID。
	 */
	public static function duplicate( $post_id, $status = 'draft', $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! nwp_feature_enabled( 'content.pageDuplicate' ) ) {
			return new WP_Error( 'nwp_not_found', __( '页面复制功能已关闭。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$source = get_post( $post_id );
		if ( ! $source ) {
			return new WP_Error( 'nwp_not_found', __( '源页面不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'nwp_forbidden', __( '你没有权限复制这个页面。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		$new_id = wp_insert_post(
			array(
				'post_type'    => $source->post_type,
				'post_status'  => in_array( $status, array( 'draft', 'pending', 'publish', 'private' ), true ) ? $status : 'draft',
				'post_title'   => $source->post_title . ' ' . __( '（副本）', 'notion-wp' ),
				'post_content' => $source->post_content,
				'post_excerpt' => $source->post_excerpt,
				'post_author'  => $user_id,
				'post_parent'  => (int) $source->post_parent,
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		// 复制属性与设置（排除锁定、分享令牌、可见性等不应继承的内部键）。
		$skip = array( '_nwp_locked', '_nwp_locked_by', '_nwp_locked_at', '_nwp_share_tokens', '_nwp_visible_users', '_nwp_visible_roles', '_nwp_version' );
		foreach ( (array) get_post_meta( $post_id ) as $key => $values ) {
			if ( in_array( $key, $skip, true ) || 0 === strpos( $key, '_edit_' ) ) {
				continue;
			}
			foreach ( $values as $value ) {
				add_post_meta( $new_id, $key, maybe_unserialize( $value ) );
			}
		}

		// 分类/标签。
		foreach ( get_object_taxonomies( $source->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				wp_set_object_terms( $new_id, $terms, $taxonomy );
			}
		}

		// 特色图片。
		$thumbnail = get_post_thumbnail_id( $post_id );
		if ( $thumbnail ) {
			set_post_thumbnail( $new_id, $thumbnail );
		}

		Notion_WP_Permissions::audit( 'page_duplicated', 'post', $post_id, array( 'new_id' => $new_id ) );
		do_action( 'nwp_page_duplicated', (int) $post_id, (int) $new_id );
		return (int) $new_id;
	}

	/**
	 * 归档 / 取消归档。
	 *
	 * @param int  $post_id  页面/行。
	 * @param bool $archive  true=归档，false=恢复。
	 * @return true|WP_Error
	 */
	public static function archive( $post_id, $archive = true ) {
		if ( $archive && ! nwp_feature_enabled( 'db.archive' ) ) {
			return new WP_Error( 'nwp_not_found', __( '归档功能已关闭。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'nwp_forbidden', __( '你没有权限归档这个内容。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		$previous = $post->post_status;
		$new_status = $archive ? 'nwp_archived' : 'publish';
		if ( ! $archive && 'nwp_archived' !== $previous ) {
			return new WP_Error( 'nwp_bad_request', __( '该内容不在归档状态。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		if ( $archive ) {
			update_post_meta( $post_id, '_nwp_pre_archive_status', $previous );
		}
		$updated = wp_update_post( array( 'ID' => $post_id, 'post_status' => $new_status ), true );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		Notion_WP_Permissions::audit( $archive ? 'page_archived' : 'page_unarchived', 'post', $post_id, array( 'from' => $previous, 'to' => $new_status ) );
		return true;
	}

	/**
	 * 回收站列表。
	 *
	 * @param string $post_type 类型。
	 * @param int    $per_page  每页。
	 * @param int    $page      页码。
	 * @return array {items, total}
	 */
	public static function trash_list( $post_type = 'any', $per_page = 20, $page = 1 ) {
		$query = new WP_Query(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'trash',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		return array(
			'items'  => $query->posts,
			'total'  => (int) $query->found_posts,
			'page'   => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * 从回收站恢复。
	 *
	 * @param int $post_id 内容。
	 * @return true|WP_Error
	 */
	public static function restore( $post_id ) {
		if ( ! nwp_feature_enabled( 'content.trash' ) ) {
			return new WP_Error( 'nwp_not_found', __( '回收站功能已关闭。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$post = get_post( $post_id );
		if ( ! $post || 'trash' !== $post->post_status ) {
			return new WP_Error( 'nwp_not_found', __( '该内容不在回收站。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'delete_post', $post_id ) ) {
			return new WP_Error( 'nwp_forbidden', __( '你没有权限恢复这个内容。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		wp_untrash_post( $post_id );
		return true;
	}

	/**
	 * 永久删除。
	 *
	 * @param int $post_id 内容。
	 * @return true|WP_Error
	 */
	public static function purge( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'delete_post', $post_id ) ) {
			return new WP_Error( 'nwp_forbidden', __( '你没有权限永久删除这个内容。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		wp_delete_post( $post_id, true );
		Notion_WP_Permissions::audit( 'page_purged', 'post', $post_id );
		return true;
	}

	/**
	 * 修订列表。
	 *
	 * @param int $post_id 页面。
	 * @return array
	 */
	public static function revisions( $post_id ) {
		if ( ! nwp_feature_enabled( 'content.revisions' ) ) {
			return array();
		}
		$revisions = wp_get_post_revisions(
			$post_id,
			array(
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$out = array();
		foreach ( $revisions as $revision ) {
			$author = get_userdata( (int) $revision->post_author );
			$out[]  = array(
				'id'        => (int) $revision->ID,
				'date'      => $revision->post_date,
				'author'    => $author ? $author->display_name : __( '未知', 'notion-wp' ),
				'author_id' => (int) $revision->post_author,
				'excerpt'   => wp_trim_words( wp_strip_all_tags( $revision->post_content ), 24, '…' ),
			);
		}
		return $out;
	}

	/**
	 * 恢复修订。
	 *
	 * @param int $post_id     页面。
	 * @param int $revision_id 修订。
	 * @return true|WP_Error
	 */
	public static function restore_revision( $post_id, $revision_id ) {
		if ( ! nwp_feature_enabled( 'content.revisions' ) ) {
			return new WP_Error( 'nwp_not_found', __( '修订功能已关闭。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$revision = wp_get_post_revision( $revision_id );
		if ( ! $revision || (int) $revision->post_parent !== (int) $post_id ) {
			return new WP_Error( 'nwp_not_found', __( '修订不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'nwp_forbidden', __( '你没有权限恢复修订。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		wp_restore_post_revision( $revision_id );
		Notion_WP_Permissions::audit( 'revision_restored', 'post', $post_id, array( 'revision_id' => $revision_id ) );
		return true;
	}

	/**
	 * 比较两个修订。
	 *
	 * @param int $from 旧修订。
	 * @param int $to   新修订（0 = 当前）。
	 * @return string HTML diff。
	 */
	public static function compare_revisions( $from, $to = 0 ) {
		$from_post = wp_get_post_revision( $from );
		if ( ! $from_post ) {
			return '';
		}
		$to_post = $to ? wp_get_post_revision( $to ) : get_post( (int) $from_post->post_parent );
		if ( ! $to_post ) {
			return '';
		}
		return wp_text_diff( $from_post->post_content, $to_post->post_content, array( 'title' => __( '内容差异', 'notion-wp' ), 'show_split_view' => true ) );
	}

	/**
	 * 行操作：复制 / 锁定 / 归档。
	 *
	 * @param array   $actions 操作。
	 * @param WP_Post $post    文章。
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		$base = wp_nonce_url( admin_url( 'admin-post.php' ), 'nwp_page_action' );
		if ( nwp_feature_enabled( 'content.pageDuplicate' ) && ! in_array( $post->post_status, array( 'trash' ), true ) ) {
			$actions['nwp_duplicate'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( add_query_arg( array( 'action' => 'nwp_page_action', 'nwp_do' => 'duplicate', 'post_id' => $post->ID ), $base ) ),
				esc_html__( '复制', 'notion-wp' )
			);
		}
		if ( nwp_feature_enabled( 'content.pageLock' ) && ! in_array( $post->post_status, array( 'trash', 'nwp_archived' ), true ) ) {
			$locked  = self::is_locked( $post->ID );
			$allowed = ! $locked || current_user_can( 'manage_options' ) || (int) get_post_meta( $post->ID, '_nwp_locked_by', true ) === get_current_user_id();
			if ( $allowed ) {
				$actions['nwp_lock'] = sprintf(
					'<a href="%s">%s</a>',
					esc_url( add_query_arg( array( 'action' => 'nwp_page_action', 'nwp_do' => $locked ? 'unlock' : 'lock', 'post_id' => $post->ID ), $base ) ),
					esc_html( $locked ? __( '解锁', 'notion-wp' ) : __( '锁定', 'notion-wp' ) )
				);
			}
		}
		if ( nwp_feature_enabled( 'db.archive' ) && ! in_array( $post->post_status, array( 'trash', 'nwp_archived' ), true ) ) {
			$actions['nwp_archive'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( add_query_arg( array( 'action' => 'nwp_page_action', 'nwp_do' => 'archive', 'post_id' => $post->ID ), $base ) ),
				esc_html__( '归档', 'notion-wp' )
			);
		}
		return $actions;
	}

	/**
	 * 处理行操作。
	 */
	public function handle_action() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( '你没有权限执行这个操作。', 'notion-wp' ) );
		}
		check_admin_referer( 'nwp_page_action' );
		$post_id = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0;
		$do      = isset( $_GET['nwp_do'] ) ? sanitize_key( $_GET['nwp_do'] ) : '';
		$send_back = ! empty( $_GET['send_back'] ) ? esc_url_raw( wp_unslash( $_GET['send_back'] ) ) : admin_url( 'edit.php?post_type=' . get_post_type( $post_id ) );

		switch ( $do ) {
			case 'duplicate':
				$new = self::duplicate( $post_id );
				if ( is_wp_error( $new ) ) {
					wp_die( esc_html( $new->get_error_message() ) );
				}
				wp_safe_redirect( get_edit_post_link( $new, 'raw' ) );
				exit;
			case 'lock':
			case 'unlock':
				$result = self::set_lock( $post_id, 'lock' === $do );
				if ( is_wp_error( $result ) ) {
					wp_die( esc_html( $result->get_error_message() ) );
				}
				break;
			case 'archive':
			case 'unarchive':
				$result = self::archive( $post_id, 'archive' === $do );
				if ( is_wp_error( $result ) ) {
					wp_die( esc_html( $result->get_error_message() ) );
				}
				break;
			default:
				wp_die( esc_html__( '未知操作。', 'notion-wp' ) );
		}
		wp_safe_redirect( $send_back );
		exit;
	}

	/**
	 * 只读横幅。
	 *
	 * @param string $content 内容。
	 * @return string
	 */
	public function readonly_banner( $content ) {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post_id = get_the_ID();
		if ( ! self::is_locked( $post_id ) || current_user_can( 'manage_options' ) ) {
			return $content;
		}
		$banner = sprintf(
			'<div class="nwp-readonly-banner" role="status"><span class="nwp-readonly-icon" aria-hidden="true">🔒</span><span>%s</span></div>',
			esc_html__( '只读模式 · 这个页面已被锁定，你可以评论但不能编辑。', 'notion-wp' )
		);
		return $banner . $content;
	}

	/**
	 * 前台主查询排除归档内容。
	 *
	 * @param WP_Query $query 查询。
	 */
	public function exclude_archived( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( is_array( $post_type ) ) {
			return;
		}
		if ( $post_type && 0 === strpos( (string) $post_type, 'nwp_' ) ) {
			$query->set( 'post_status', array_diff( (array) $query->get( 'post_status' ), array( 'nwp_archived' ) ) );
		}
	}

	/**
	 * 审计：进回收站。
	 *
	 * @param int $post_id 内容.
	 */
	public function audit_trash( $post_id ) {
		Notion_WP_Permissions::audit( 'page_trashed', 'post', $post_id );
	}

	/**
	 * 审计：恢复。
	 *
	 * @param int $post_id 内容.
	 */
	public function audit_untrash( $post_id ) {
		Notion_WP_Permissions::audit( 'page_restored', 'post', $post_id );
	}
}
