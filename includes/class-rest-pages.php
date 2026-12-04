<?php
/**
 * 页面工具 REST 控制器：锁定/复制/归档/回收站/修订。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Pages extends Notion_WP_REST_Controller {

	/**
	 * 注册路由。
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/pages/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_page' ),
					'permission_callback' => array( $this, 'can_read' ),
				),
			)
		);

		$actions = array( 'lock', 'unlock', 'duplicate', 'archive', 'unarchive' );
		foreach ( $actions as $action ) {
			register_rest_route(
				$this->namespace,
				'/pages/(?P<id>\d+)/' . $action,
				array(
					array(
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => array( $this, 'do_' . $action ),
						'permission_callback' => array( $this, 'can_edit' ),
					),
				)
			);
		}

		register_rest_route(
			$this->namespace,
			'/pages/(?P<id>\d+)/revisions',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_revisions' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/pages/(?P<id>\d+)/revisions/(?P<revision>\d+)/restore',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'restore_revision' ),
					'permission_callback' => array( $this, 'can_edit' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/pages/(?P<id>\d+)/revisions/compare',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'compare_revisions' ),
					'permission_callback' => array( $this, 'can_edit' ),
					'args'                => array(
						'from' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
						'to'   => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/trash',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_trash' ),
					'permission_callback' => array( $this, 'can_delete' ),
					'args'                => array(
						'post_type' => array( 'type' => 'string', 'default' => 'any', 'sanitize_callback' => 'sanitize_key' ),
						'page'      => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/trash/(?P<id>\d+)/restore',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'restore_trash' ),
					'permission_callback' => array( $this, 'can_delete' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/trash/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'purge_trash' ),
					'permission_callback' => array( $this, 'can_delete' ),
				),
			)
		);
	}

	/**
	 * 可读。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return true|WP_Error
	 */
	public function can_read( $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return $this->error( 'nwp_not_found', __( '页面不存在。', 'notion-wp' ), 404 );
		}
		if ( ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $post->ID ) ) {
			return $this->error( 'nwp_not_found', __( '页面不存在。', 'notion-wp' ), 404 );
		}
		return true;
	}

	/**
	 * 可编辑。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return true|WP_Error
	 */
	public function can_edit( $request ) {
		$post = get_post( (int) $request['id'] );
		if ( ! $post ) {
			return $this->error( 'nwp_not_found', __( '页面不存在。', 'notion-wp' ), 404 );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $this->error( 'nwp_forbidden', __( '你没有权限编辑这个页面。', 'notion-wp' ), 403 );
		}
		return true;
	}

	/**
	 * 可删除（回收站）。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return true|WP_Error
	 */
	public function can_delete( $request ) {
		if ( ! is_user_logged_in() ) {
			return $this->error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), 401 );
		}
		if ( ! current_user_can( 'delete_posts' ) && ! current_user_can( 'delete_others_posts' ) ) {
			return $this->error( 'nwp_forbidden', __( '你没有权限访问回收站。', 'notion-wp' ), 403 );
		}
		return true;
	}

	/**
	 * 页面元信息。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response
	 */
	public function get_page( $request ) {
		$post = get_post( (int) $request['id'] );
		$data = array(
			'id'          => (int) $post->ID,
			'title'       => $post->post_title,
			'status'      => $post->post_status,
			'locked'      => Notion_WP_Page_Tools::is_locked( $post->ID ),
			'locked_by'   => Notion_WP_Page_Tools::locked_by( $post->ID ),
			'archived'    => 'nwp_archived' === $post->post_status,
			'can_lock'    => current_user_can( 'edit_post', $post->ID ) && nwp_feature_enabled( 'content.pageLock' ),
			'can_duplicate' => current_user_can( 'edit_post', $post->ID ) && nwp_feature_enabled( 'content.pageDuplicate' ),
			'can_archive' => current_user_can( 'edit_post', $post->ID ) && nwp_feature_enabled( 'db.archive' ),
			'revision_count' => count( Notion_WP_Page_Tools::revisions( $post->ID ) ),
		);
		return $this->respond( $data );
	}

	/**
	 * 锁定。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function do_lock( $request ) {
		$result = Notion_WP_Page_Tools::set_lock( (int) $request['id'], true );
		return is_wp_error( $result ) ? $result : $this->respond( array( 'ok' => true, 'locked' => true ) );
	}

	/**
	 * 解锁。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function do_unlock( $request ) {
		$result = Notion_WP_Page_Tools::set_lock( (int) $request['id'], false );
		return is_wp_error( $result ) ? $result : $this->respond( array( 'ok' => true, 'locked' => false ) );
	}

	/**
	 * 复制。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function do_duplicate( $request ) {
		$new_id = Notion_WP_Page_Tools::duplicate( (int) $request['id'], 'draft' );
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}
		return $this->respond(
			array(
				'ok'      => true,
				'new_id'  => (int) $new_id,
				'edit_url'=> get_edit_post_link( $new_id, 'raw' ),
			),
			201
		);
	}

	/**
	 * 归档。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function do_archive( $request ) {
		$result = Notion_WP_Page_Tools::archive( (int) $request['id'], true );
		return is_wp_error( $result ) ? $result : $this->respond( array( 'ok' => true, 'archived' => true ) );
	}

	/**
	 * 取消归档。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function do_unarchive( $request ) {
		$result = Notion_WP_Page_Tools::archive( (int) $request['id'], false );
		return is_wp_error( $result ) ? $result : $this->respond( array( 'ok' => true, 'archived' => false ) );
	}

	/**
	 * 修订列表。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response
	 */
	public function get_revisions( $request ) {
		return $this->respond( array( 'revisions' => Notion_WP_Page_Tools::revisions( (int) $request['id'] ) ) );
	}

	/**
	 * 恢复修订。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restore_revision( $request ) {
		$result = Notion_WP_Page_Tools::restore_revision( (int) $request['id'], (int) $request['revision'] );
		return is_wp_error( $result ) ? $result : $this->respond( array( 'ok' => true ) );
	}

	/**
	 * 比较修订。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response
	 */
	public function compare_revisions( $request ) {
		$html = Notion_WP_Page_Tools::compare_revisions( (int) $request['from'], (int) $request['to'] );
		return $this->respond( array( 'html' => $html ) );
	}

	/**
	 * 回收站列表。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response
	 */
	public function get_trash( $request ) {
		$result = Notion_WP_Page_Tools::trash_list( (string) $request['post_type'], 20, (int) $request['page'] );
		$items = array();
		foreach ( $result['items'] as $post ) {
			$items[] = array(
				'id'        => (int) $post->ID,
				'title'     => $post->post_title,
				'type'      => $post->post_type,
				'status'    => $post->post_status,
				'modified'  => $post->post_modified,
				'can_delete'=> current_user_can( 'delete_post', $post->ID ),
			);
		}
		return $this->respond( array( 'items' => $items, 'total' => $result['total'] ) );
	}

	/**
	 * 恢复。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function restore_trash( $request ) {
		$result = Notion_WP_Page_Tools::restore( (int) $request['id'] );
		return is_wp_error( $result ) ? $result : $this->respond( array( 'ok' => true ) );
	}

	/**
	 * 永久删除。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function purge_trash( $request ) {
		$result = Notion_WP_Page_Tools::purge( (int) $request['id'] );
		return is_wp_error( $result ) ? $result : $this->respond( array( 'ok' => true ) );
	}
}
