<?php
/**
 * 数据库 REST 控制器：库 CRUD + schema（属性）管理（文档 §8.1）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Databases extends Notion_WP_REST_Controller {

	/**
	 * 注册路由。
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/databases',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => $this->require_cap( 'nwp_view_databases' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_databases' ),
					'args'                => array(
						'name'     => array( 'required' => true, 'type' => 'string' ),
						'slug'     => array( 'type' => 'string' ),
						'template' => array( 'type' => 'string', 'default' => 'blank' ),
						'icon'     => array( 'type' => 'string' ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'read_permissions' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_database' ),
					'args'                => array(
						'name'        => array( 'type' => 'string' ),
						'icon'        => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'visibility'  => array( 'type' => 'string', 'enum' => array( 'publish', 'private' ) ),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_database' ),
					'args'                => array(
						'mode' => array( 'type' => 'string', 'default' => 'config', 'enum' => array( 'config', 'trash', 'purge' ) ),
					),
				),
			)
		);

		// Schema：属性 CRUD（改 schema 是破坏性操作，nwp_manage_schema）。
		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)/schema',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_schema' ),
					'permission_callback' => array( $this, 'read_permissions' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)/properties',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_property' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_schema' ),
					'args'                => array(
						'label'   => array( 'required' => true, 'type' => 'string' ),
						'type'    => array( 'required' => true, 'type' => 'string' ),
						'options' => array( 'type' => 'array' ),
						'settings' => array( 'type' => 'object' ),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)/properties/(?P<key>[a-z0-9_\-]+)',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_property' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_schema' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_property' ),
					'permission_callback' => $this->require_cap( 'nwp_manage_schema' ),
				),
			)
		);
	}

	public function read_permissions( $request ) {
		$base = $this->require_cap( 'nwp_view_database' )( $request );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$database = get_post( (int) $request['id'] );
		if ( ! $database || 'nwp_database' !== $database->post_type ) {
			return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
		}
		if ( 'private' === $database->post_status && ! current_user_can( 'read_post', $database->ID ) && (int) $database->post_author !== get_current_user_id() ) {
			return $this->error( 'nwp_forbidden', __( '你没有访问权限。', 'notion-wp' ), 403 );
		}
		return true;
	}

	/**
	 * 库列表。
	 */
	public function list_items( WP_REST_Request $request ) {
		return $this->respond( array_values( Notion_WP_Post_Types::all_databases() ) );
	}

	/**
	 * 新建（向导同款服务层）。
	 */
	public function create_item( WP_REST_Request $request ) {
		$result = Notion_WP_Post_Types::create_database(
			array(
				'name'     => (string) $request->get_param( 'name' ),
				'slug'     => (string) $request->get_param( 'slug' ),
				'template' => (string) $request->get_param( 'template' ),
				'icon'     => (string) $request->get_param( 'icon' ),
				'author'   => get_current_user_id(),
			)
		);
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_data();
			$status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
			return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
		}
		return $this->respond( $result, 201 );
	}

	/**
	 * 单库详情。
	 */
	public function get_item( WP_REST_Request $request ) {
		$database_id = (int) $request['id'];
		$database    = get_post( $database_id );
		$views       = Notion_WP_Views::for_database( $database_id );

		return $this->respond(
			array(
				'id'          => $database_id,
				'title'       => $database->post_title,
				'description' => $database->post_content,
				'icon'        => get_post_meta( $database_id, '_nwp_icon', true ) ?: '📊',
				'status'      => $database->post_status,
				'post_type'   => Notion_WP_Post_Types::database_post_type( $database_id ),
				'views'       => $views,
				'permalink'   => get_permalink( $database ),
			)
		);
	}

	/**
	 * 更新库设置。
	 */
	public function update_item( WP_REST_Request $request ) {
		$database_id = (int) $request['id'];
		$database    = get_post( $database_id );
		if ( ! $database || 'nwp_database' !== $database->post_type ) {
			return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
		}

		$postarr = array( 'ID' => $database_id );
		if ( null !== $request->get_param( 'name' ) ) {
			$postarr['post_title'] = sanitize_text_field( (string) $request->get_param( 'name' ) );
		}
		if ( null !== $request->get_param( 'description' ) ) {
			$postarr['post_content'] = wp_kses_post( (string) $request->get_param( 'description' ) );
		}
		if ( null !== $request->get_param( 'visibility' ) ) {
			$postarr['post_status'] = 'publish' === $request->get_param( 'visibility' ) ? 'publish' : 'private';
		}
		$updated = wp_update_post( $postarr, true );
		if ( is_wp_error( $updated ) ) {
			return $this->error( 'nwp_server_error', __( '无法保存数据库设置。', 'notion-wp' ), 500 );
		}
		if ( null !== $request->get_param( 'icon' ) ) {
			update_post_meta( $database_id, '_nwp_icon', sanitize_text_field( (string) $request->get_param( 'icon' ) ) );
		}

		wp_cache_delete( 'nwp_registry_' . $database_id, 'notion-wp' );
		return $this->respond( array( 'updated' => true ) );
	}

	/**
	 * 删除库（二次确认语义由 mode 表达）。
	 */
	public function delete_item( WP_REST_Request $request ) {
		$mode = (string) $request->get_param( 'mode' );
		if ( 'purge' === $mode ) {
			// 彻底删除：要求请求体确认（F-0293）。
			$confirm = $request->get_param( 'confirm' );
			if ( 'purge' !== $confirm ) {
				return $this->error( 'nwp_bad_request', __( '彻底删除需要确认：请传入 confirm=purge，并建议先导出备份。', 'notion-wp' ), 400 );
			}
		}
		$result = Notion_WP_Post_Types::delete_database( (int) $request['id'], $mode );
		if ( is_wp_error( $result ) ) {
			$status = $result->get_error_data();
			$status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
			return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
		}
		return $this->respond( array( 'deleted' => true, 'mode' => $mode ) );
	}

	/**
	 * Schema（属性注册表 + 视图，按角色裁剪，§9.4）。
	 */
	public function get_schema( WP_REST_Request $request ) {
		$database_id = (int) $request['id'];
		$registry    = Notion_WP_Properties::registry( $database_id );
		$registry    = Notion_WP_Permissions::filter_registry_for_user( $registry );

		// 公式环检测在保存时做；读取时附上依赖信息。
		return $this->respond(
			array(
				'database_id' => $database_id,
				'properties'  => array_values( $registry ),
				'views'       => Notion_WP_Views::for_database( $database_id ),
				'types'       => array_keys( Notion_WP_Properties::types() ),
			)
		);
	}

	/**
	 * 新增属性（F-0323）。
	 */
	public function add_property( WP_REST_Request $request ) {
		$database_id = (int) $request['id'];
		$registry    = Notion_WP_Properties::registry( $database_id );

		$new_props = Notion_WP_Properties::normalize_registry(
			array(
				array(
					'label'    => (string) $request->get_param( 'label' ),
					'type'     => (string) $request->get_param( 'type' ),
					'options'  => (array) $request->get_param( 'options' ),
					'settings' => (array) $request->get_param( 'settings' ),
				),
			),
			Notion_WP_Post_Types::database_post_type( $database_id )
		);

		// 去掉 title（normalize 自动补）。
		unset( $new_props['title'] );

		// 公式环检测（F-0540）。
		foreach ( $new_props as $prop ) {
			if ( 'formula' === $prop['type'] && ! empty( $prop['settings']['expression'] ) ) {
				$merged = $registry + array( $prop['key'] => $prop );
				if ( Notion_WP_Formula::has_cycle( $prop['settings']['expression'], $merged, $prop['key'] ) ) {
					return $this->error( 'nwp_invalid_type', __( '公式存在循环引用，请修改后再保存。', 'notion-wp' ), 422 );
				}
			}
		}

		$registry = array_merge( $registry, $new_props );
		update_post_meta( $database_id, '_nwp_properties', wp_json_encode( $registry, JSON_UNESCAPED_UNICODE ) );
		wp_cache_delete( 'nwp_registry_' . $database_id, 'notion-wp' );

		// 触发 meta 注册（本请求内立即生效）。
		notion_wp()->service( 'properties' )->register_meta();

		return $this->respond( array( 'created' => array_keys( $new_props ), 'properties' => array_values( $registry ) ), 201 );
	}

	/**
	 * 更新属性（label 与 key 分离：只改 label 不动数据，F-0538）。
	 */
	public function update_property( WP_REST_Request $request ) {
		$database_id = (int) $request['id'];
		$key         = sanitize_key( (string) $request['key'] );
		$registry    = Notion_WP_Properties::registry( $database_id );

		if ( ! isset( $registry[ $key ] ) ) {
			return $this->error( 'nwp_not_found', __( '属性不存在。', 'notion-wp' ), 404 );
		}

		$prop = $registry[ $key ];

		if ( null !== $request->get_param( 'label' ) ) {
			$label = sanitize_text_field( (string) $request->get_param( 'label' ) );
			if ( '' === $label ) {
				return $this->error( 'nwp_bad_request', __( '属性名称不能为空。', 'notion-wp' ), 422 );
			}
			$prop['label'] = $label;
		}
		if ( null !== $request->get_param( 'description' ) ) {
			$prop['description'] = sanitize_text_field( (string) $request->get_param( 'description' ) );
		}
		if ( null !== $request->get_param( 'options' ) ) {
			// 选项变更：保留既有 value 的数据，新增选项即可用（F-0537 软删语义）。
			$prop['options'] = Notion_WP_Properties::normalize_options( (array) $request->get_param( 'options' ), $prop['type'] );
		}
		if ( null !== $request->get_param( 'settings' ) ) {
			$prop['settings'] = wp_parse_args( (array) $request->get_param( 'settings' ), isset( $prop['settings'] ) ? $prop['settings'] : array() );
		}
		if ( null !== $request->get_param( 'required' ) ) {
			$prop['required'] = (bool) $request->get_param( 'required' );
		}
		if ( null !== $request->get_param( 'cap' ) ) {
			$prop['cap'] = sanitize_key( (string) $request->get_param( 'cap' ) );
		}

		// 公式修改要重新做环检测。
		if ( 'formula' === $prop['type'] && ! empty( $prop['settings']['expression'] ) ) {
			$merged = $registry;
			$merged[ $key ] = $prop;
			if ( Notion_WP_Formula::has_cycle( $prop['settings']['expression'], $merged, $key ) ) {
				return $this->error( 'nwp_invalid_type', __( '公式存在循环引用，请修改后再保存。', 'notion-wp' ), 422 );
			}
		}

		$registry[ $key ] = $prop;
		update_post_meta( $database_id, '_nwp_properties', wp_json_encode( $registry, JSON_UNESCAPED_UNICODE ) );
		wp_cache_delete( 'nwp_registry_' . $database_id, 'notion-wp' );

		return $this->respond( array( 'updated' => $key ) );
	}

	/**
	 * 删除属性（二次确认 + 保留备份提示由前端文案承担，F-0325）。
	 */
	public function delete_property( WP_REST_Request $request ) {
		$database_id = (int) $request['id'];
		$key         = sanitize_key( (string) $request['key'] );
		$registry    = Notion_WP_Properties::registry( $database_id );

		if ( ! isset( $registry[ $key ] ) || 'title' === $key ) {
			return $this->error( 'nwp_not_found', __( '属性不存在或不可删除。', 'notion-wp' ), 404 );
		}

		$label = $registry[ $key ]['label'];
		unset( $registry[ $key ] );
		update_post_meta( $database_id, '_nwp_properties', wp_json_encode( $registry, JSON_UNESCAPED_UNICODE ) );
		wp_cache_delete( 'nwp_registry_' . $database_id, 'notion-wp' );

		// 清理索引行（附录 A）。
		do_action( 'nwp_property_deleted', $key, $database_id );

		/* translators: %s: 属性名 */
		return $this->respond( array( 'deleted' => $key, 'message' => sprintf( __( '已删除属性“%s”及所有行的值。', 'notion-wp' ), $label ) ) );
	}
}
