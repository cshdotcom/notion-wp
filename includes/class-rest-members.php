<?php
/**
 * 成员与分享 REST 控制器（附录 H22 / H25）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Members extends Notion_WP_REST_Controller {

	/**
	 * 注册路由。
	 */
	public function register_routes() {
		// 成员列表。
		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)/members',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_members' ),
					'permission_callback' => array( $this, 'can_view_database' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_member' ),
					'permission_callback' => array( $this, 'can_manage_database' ),
					'args'                => array(
						'user_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
						'role'    => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_key' ),
					),
				),
			)
		);

		// 删除成员。
		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)/members/(?P<user_id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_member' ),
					'permission_callback' => array( $this, 'can_manage_database' ),
				),
			)
		);

		// 字段权限读取。
		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)/field-permissions',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_field_permissions' ),
					'permission_callback' => array( $this, 'can_view_database' ),
				),
			)
		);

		// 字段权限更新（整表覆盖）。
		register_rest_route(
			$this->namespace,
			'/databases/(?P<id>\d+)/field-permissions',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_field_permissions' ),
					'permission_callback' => array( $this, 'can_manage_database' ),
					'args'                => array(
						'rules' => array( 'required' => true, 'type' => 'object' ),
					),
				),
			)
		);

		// 分享令牌（创建/列表/撤销）。
		register_rest_route(
			$this->namespace,
			'/share-tokens',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_tokens' ),
					'permission_callback' => array( $this, 'can_share_current' ),
					'args'                => array(
						'object_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_token' ),
					'permission_callback' => array( $this, 'can_share_current' ),
					'args'                => array(
						'object_id'   => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
						'object_type' => array( 'type' => 'string', 'default' => 'page', 'sanitize_callback' => 'sanitize_key' ),
						'scope'       => array( 'type' => 'string', 'default' => 'read', 'sanitize_callback' => 'sanitize_key' ),
						'expires_in'  => array( 'type' => 'integer', 'default' => 604800, 'sanitize_callback' => 'absint' ),
						'max_uses'    => array( 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ),
						'password'    => array( 'type' => 'string', 'default' => '' ),
						'referer'     => array( 'type' => 'string', 'default' => '' ),
						'label'       => array( 'type' => 'string', 'default' => '' ),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'revoke_tokens' ),
					'permission_callback' => array( $this, 'can_share_current' ),
					'args'                => array(
						'object_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
						'token'     => array( 'type' => 'string', 'default' => '' ),
					),
				),
			)
		);
	}

	/**
	 * 当前用户能否查看库。
	 *
	 * @param WP_REST_Request $request 请求。
	 * @return true|WP_Error
	 */
	public function can_view_database( $request ) {
		$id = (int) $request['id'];
		if ( ! is_user_logged_in() ) {
			return $this->error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), 401 );
		}
		if ( ! Notion_WP_Members::can_view( $id ) ) {
			return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
		}
		return true;
	}

	/**
	 * 当前用户能否管理库。
	 *
	 * @param WP_REST_Request $request 请求。
	 * @return true|WP_Error
	 */
	public function can_manage_database( $request ) {
		$id = (int) $request['id'];
		if ( ! is_user_logged_in() ) {
			return $this->error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), 401 );
		}
		if ( ! Notion_WP_Members::can_manage( $id ) ) {
			return $this->error( 'nwp_forbidden', __( '只有库所有者或管理员能管理成员。', 'notion-wp' ), 403 );
		}
		return true;
	}

	/**
	 * 当前用户能否分享对象。
	 *
	 * @param WP_REST_Request $request 请求。
	 * @return true|WP_Error
	 */
	public function can_share_current( $request ) {
		$object_id = (int) $request['object_id'];
		if ( ! is_user_logged_in() ) {
			return $this->error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), 401 );
		}
		if ( ! current_user_can( 'edit_post', $object_id ) && ! current_user_can( 'nwp_share' ) ) {
			return $this->error( 'nwp_forbidden', __( '你没有权限分享这个对象。', 'notion-wp' ), 403 );
		}
		return true;
	}

	/**
	 * 成员列表（附用户展示信息）。
	 *
	 * @param WP_REST_Request $request 请求。
	 * @return WP_REST_Response
	 */
	public function get_members( $request ) {
		$id = (int) $request['id'];
		$out = array();
		foreach ( Notion_WP_Members::all( $id ) as $row ) {
			$user = get_userdata( (int) $row['user_id'] );
			if ( ! $user ) {
				continue;
			}
			$out[] = array(
				'user_id'    => (int) $row['user_id'],
				'name'       => $user->display_name,
				'email'      => $user->user_email,
				'avatar'     => get_avatar_url( (int) $row['user_id'], array( 'size' => 64 ) ),
				'role'       => $row['role'],
				'role_label' => isset( Notion_WP_Members::roles()[ $row['role'] ] ) ? Notion_WP_Members::roles()[ $row['role'] ] : $row['role'],
				'created_at' => $row['created_at'],
			);
		}
		return $this->respond( array( 'members' => $out, 'roles' => Notion_WP_Members::roles() ) );
	}

	/**
	 * 添加成员。
	 *
	 * @param WP_REST_Request $request 请求。
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_member( $request ) {
		$result = Notion_WP_Members::add( (int) $request['id'], (int) $request['user_id'], (string) $request['role'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->respond( array( 'ok' => true ), 201 );
	}

	/**
	 * 移除成员。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove_member( $request ) {
		$result = Notion_WP_Members::remove( (int) $request['id'], (int) $request['user_id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->respond( array( 'ok' => true ) );
	}

	/**
	 * 字段权限列表。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response
	 */
	public function get_field_permissions( $request ) {
		$id       = (int) $request['id'];
		$registry = Notion_WP_Properties::registry( $id );
		$out     = array();
		foreach ( $registry as $key => $prop ) {
			$out[ $key ] = array(
				'label'       => $prop['label'],
				'type'        => $prop['type'],
				'read_roles'  => Notion_WP_Field_Permissions::roles( $prop, 'read' ),
				'write_roles' => Notion_WP_Field_Permissions::roles( $prop, 'write' ),
				'cap'         => isset( $prop['cap'] ) ? $prop['cap'] : '',
				'sensitive'   => Notion_WP_Field_Permissions::is_restricted( $prop, 'read' ),
			);
		}
		return $this->respond( array( 'rules' => $out, 'roles' => $this->editable_roles() ) );
	}

	/**
	 * 更新字段权限。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_field_permissions( $request ) {
		$id     = (int) $request['id'];
		$rules  = (array) $request['rules'];
		$raw    = get_post_meta( $id, '_nwp_properties', true );
		$registry = $raw ? json_decode( $raw, true ) : array();
		if ( ! is_array( $registry ) ) {
			return $this->error( 'nwp_server_error', __( '属性注册表损坏。', 'notion-wp' ), 500 );
		}
		$changed = 0;
		foreach ( $rules as $key => $rule ) {
			if ( ! isset( $registry[ $key ] ) || ! is_array( $rule ) ) {
				continue;
			}
			$registry[ $key ]['read_roles']  = isset( $rule['read_roles'] ) ? array_map( 'sanitize_key', (array) $rule['read_roles'] ) : array();
			$registry[ $key ]['write_roles'] = isset( $rule['write_roles'] ) ? array_map( 'sanitize_key', (array) $rule['write_roles'] ) : array();
			$registry[ $key ]['cap']         = isset( $rule['cap'] ) ? sanitize_key( (string) $rule['cap'] ) : '';
			++$changed;
		}
		update_post_meta( $id, '_nwp_properties', wp_json_encode( $registry, JSON_UNESCAPED_UNICODE ) );
		wp_cache_delete( 'nwp_registry_' . $id, 'notion-wp' );
		Notion_WP_Permissions::audit( 'field_permissions_changed', 'database', $id, compact( 'changed' ) );
		return $this->respond( array( 'ok' => true, 'changed' => $changed ) );
	}

	/**
	 * 可分配角色（排除管理员/订阅者按需）。
	 *
	 * @return array
	 */
	protected function editable_roles() {
		$out = array();
		foreach ( wp_roles()->roles as $name => $data ) {
			$out[ $name ] = $data['name'];
		}
		return $out;
	}

	/**
	 * 列出令牌（不含明文）。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response
	 */
	public function list_tokens( $request ) {
		$object_id = (int) $request['object_id'];
		$out       = array();
		foreach ( Notion_WP_Share_Tokens::all( $object_id ) as $entry ) {
			if ( ! empty( $entry['revoked'] ) ) {
				continue;
			}
			$out[] = array(
				'label'      => isset( $entry['label'] ) ? $entry['label'] : '',
				'scope'      => isset( $entry['scope'] ) ? $entry['scope'] : 'read',
				'type'       => isset( $entry['type'] ) ? $entry['type'] : 'page',
				'expires'    => isset( $entry['expires'] ) ? (int) $entry['expires'] : 0,
				'max_uses'   => isset( $entry['max_uses'] ) ? (int) $entry['max_uses'] : 0,
				'uses'       => isset( $entry['uses'] ) ? (int) $entry['uses'] : 0,
				'created'    => isset( $entry['created'] ) ? (int) $entry['created'] : 0,
				'has_password' => ! empty( $entry['password'] ),
			);
		}
		return $this->respond( array( 'tokens' => $out, 'scopes' => Notion_WP_Share_Tokens::scopes() ) );
	}

	/**
	 * 创建令牌。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_token( $request ) {
		$args = array(
			'object_type' => (string) $request['object_type'],
			'object_id'   => (int) $request['object_id'],
			'scope'       => (string) $request['scope'],
			'expires_in'  => (int) $request['expires_in'],
			'max_uses'    => (int) $request['max_uses'],
			'password'    => (string) $request['password'],
			'referer'     => (string) $request['referer'],
			'label'       => (string) $request['label'],
		);
		$result = Notion_WP_Share_Tokens::create( $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->respond( $result, 201 );
	}

	/**
	 * 撤销令牌。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function revoke_tokens( $request ) {
		$result = Notion_WP_Share_Tokens::revoke( (int) $request['object_id'], (string) $request['token'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->respond( array( 'ok' => true ) );
	}
}
