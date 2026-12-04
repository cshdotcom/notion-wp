<?php
/**
 * Schema / 用户选择器 REST：编辑器侧边栏按 post_type 取属性（文档 §6.3）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Schema extends Notion_WP_REST_Controller {

	/**
	 * 注册路由。
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/schema',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_schema_for_post_type' ),
					'permission_callback' => array( $this, 'edit_context_permissions' ),
					'args'                => array(
						'post_type' => array( 'required' => true, 'type' => 'string' ),
					),
				),
			)
		);

		// 人员选择器：站点成员搜索（F-0111：只有登录用户可被分配）。
		register_rest_route(
			$this->namespace,
			'/users',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_users' ),
					'permission_callback' => $this->require_read(),
					'args'                => array(
						'search'   => array( 'type' => 'string', 'default' => '' ),
						'per_page' => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
					),
				),
			)
		);
	}

	/**
	 * 编辑上下文权限：能编辑当前类型的内容即可看 schema。
	 */
	public function edit_context_permissions( $request ) {
		if ( ! is_user_logged_in() ) {
			return $this->error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), 401 );
		}
		$post_type = sanitize_key( (string) $request->get_param( 'post_type' ) );
		$post_type_obj = get_post_type_object( $post_type );
		if ( ! $post_type_obj ) {
			return $this->error( 'nwp_not_found', __( '内容类型不存在。', 'notion-wp' ), 404 );
		}
		if ( ! current_user_can( $post_type_obj->cap->edit_posts ) ) {
			return $this->error( 'nwp_forbidden', __( '你没有权限编辑这种内容。', 'notion-wp' ), 403 );
		}
		return true;
	}

	/**
	 * 按类型取属性注册表（编辑器侧边栏用）。
	 */
	public function get_schema_for_post_type( WP_REST_Request $request ) {
		$post_type   = sanitize_key( (string) $request->get_param( 'post_type' ) );
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
		if ( ! $database_id ) {
			return $this->respond( array( 'database_id' => 0, 'properties' => array(), 'views' => array() ) );
		}

		$registry = Notion_WP_Properties::registry( $database_id );
		$registry = Notion_WP_Permissions::filter_registry_for_user( $registry );

		return $this->respond(
			array(
				'database_id' => $database_id,
				'properties'  => array_values( $registry ),
				'views'       => Notion_WP_Views::for_database( $database_id ),
			)
		);
	}

	/**
	 * 成员列表（仅返回基本字段，不泄露邮箱）。
	 */
	public function list_users( WP_REST_Request $request ) {
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );

		$query_args = array(
			'number'  => min( 50, (int) $request->get_param( 'per_page' ) ),
			'orderby' => 'display_name',
			'order'   => 'ASC',
		);
		if ( '' !== $search ) {
			$query_args['search'] = '*' . $search . '*';
			$query_args['search_columns'] = array( 'display_name', 'user_login' );
		}
		$query = new WP_User_Query( $query_args );

		$users = array();
		foreach ( $query->get_results() as $user ) {
			$users[] = array(
				'id'     => (int) $user->ID,
				'name'   => $user->display_name,
				'avatar' => get_avatar_url( $user->ID, array( 'size' => 32 ) ),
			);
		}
		return $this->respond( $users );
	}
}
