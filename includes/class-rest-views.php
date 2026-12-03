<?php
/**
 * 视图 REST 控制器（文档 §8.1 / F-0869）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Views extends Notion_WP_REST_Controller {

	/**
	 * 注册路由。
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/views',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => array( $this, 'read_permissions' ),
					'args'                => array(
						'database_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_views' ),
					'args'                => array(
						'database_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
						'name'        => array( 'required' => true, 'type' => 'string' ),
						'type'        => array( 'required' => true, 'type' => 'string' ),
						'config'      => array( 'type' => 'object' ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/views/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'read_permissions' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_views' ),
					'args'                => array(
						'name'       => array( 'type' => 'string' ),
						'config'     => array( 'type' => 'object' ),
						'is_default' => array( 'type' => 'boolean' ),
						'sort_order' => array( 'type' => 'integer' ),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_views' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/views/(?P<id>\d+)/duplicate',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'duplicate_item' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_views' ),
				),
			)
		);
	}

	/**
	 * 视图读权限：登录 + 库可读。
	 */
	public function read_permissions( $request ) {
		$base = $this->require_cap( 'nwp_view_database' )( $request );
		if ( is_wp_error( $base ) ) {
			return $base;
		}

		if ( isset( $request['id'] ) ) {
			$view = Notion_WP_Views::get( (int) $request['id'] );
			if ( ! $view ) {
				return $this->error( 'nwp_not_found', __( '视图不存在。', 'notion-wp' ), 404 );
			}
			$database_id = $view['database_id'];
		} else {
			$database_id = (int) $request->get_param( 'database_id' );
		}

		$database = get_post( $database_id );
		if ( ! $database || 'nwp_database' !== $database->post_type ) {
			return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
		}
		if ( 'private' === $database->post_status && ! current_user_can( 'read_post', $database->ID ) && (int) $database->post_author !== get_current_user_id() ) {
			return $this->error( 'nwp_forbidden', __( '你没有访问权限。', 'notion-wp' ), 403 );
		}
		return true;
	}

	public function list_items( WP_REST_Request $request ) {
		$database_id = (int) $request->get_param( 'database_id' );
		return $this->respond( Notion_WP_Views::for_database( $database_id ) );
	}

	public function get_item( WP_REST_Request $request ) {
		$view = Notion_WP_Views::get( (int) $request['id'] );
		return $this->respond( $view );
	}

	public function create_item( WP_REST_Request $request ) {
		$view_id = Notion_WP_Views::create(
			(int) $request->get_param( 'database_id' ),
			array(
				'name'   => (string) $request->get_param( 'name' ),
				'type'   => (string) $request->get_param( 'type' ),
				'config' => (array) $request->get_param( 'config' ),
			),
			get_current_user_id()
		);
		if ( is_wp_error( $view_id ) ) {
			$status = $view_id->get_error_data();
			$status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
			return $this->error( $view_id->get_error_code(), $view_id->get_error_message(), $status );
		}
		return $this->respond( Notion_WP_Views::get( $view_id ), 201 );
	}

	public function update_item( WP_REST_Request $request ) {
		$args = array();
		foreach ( array( 'name', 'config', 'is_default', 'sort_order' ) as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$args[ $field ] = $request->get_param( $field );
			}
		}
		$result = Notion_WP_Views::update( (int) $request['id'], $args );
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_data();
			$status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
			return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
		}
		return $this->respond( Notion_WP_Views::get( (int) $request['id'] ) );
	}

	public function delete_item( WP_REST_Request $request ) {
		$result = Notion_WP_Views::delete( (int) $request['id'] );
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_data();
			$status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
			return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
		}
		return $this->respond( array( 'deleted' => true ) );
	}

	public function duplicate_item( WP_REST_Request $request ) {
		$view_id = Notion_WP_Views::duplicate( (int) $request['id'] );
		if ( is_wp_error( $view_id ) ) {
			$status = $view_id->get_error_data();
			$status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
			return $this->error( $view_id->get_error_code(), $view_id->get_error_message(), $status );
		}
		return $this->respond( Notion_WP_Views::get( $view_id ), 201 );
	}
}
