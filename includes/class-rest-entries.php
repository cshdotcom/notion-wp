<?php
/**
 * 行（Entries）REST 控制器（文档 §8.1 / F-0862~F-0867）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Entries extends Notion_WP_REST_Controller {

        /**
         * 注册路由。
         */
        public function register_routes() {
                register_rest_route(
                        $this->namespace,
                        '/entries',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'list_items' ),
                                        'permission_callback' => array( $this, 'list_permissions' ),
                                        'args'                => array(
                                                'database_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
                                                'view_id'     => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
                                                'page'        => array( 'type' => 'integer', 'default' => 1, 'sanitize_callback' => 'absint' ),
                                                'per_page'    => array( 'type' => 'integer', 'default' => 20, 'sanitize_callback' => 'absint' ),
                                                'search'      => array( 'type' => 'string', 'default' => '' ),
                                                'filters'     => array( 'type' => 'string', 'default' => '' ),
                                                'sorts'       => array( 'type' => 'string', 'default' => '' ),
                                        ),
                                ),
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'create_item' ),
                                        'permission_callback' => array( $this, 'create_permissions' ),
                                        'args'                => array(
                                                'database_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
                                                'title'       => array( 'required' => true, 'type' => 'string' ),
                                                'status'      => array( 'type' => 'string', 'default' => 'draft' ),
                                                'content'     => array( 'type' => 'string' ),
                                                'properties'  => array( 'type' => 'object' ),
                                        ),
                                ),
                        )
                );

                register_rest_route(
                        $this->namespace,
                        '/entries/(?P<id>\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'get_item' ),
                                        'permission_callback' => array( $this, 'read_permissions' ),
                                        'args'                => array( 'id' => array( 'type' => 'integer' ) ),
                                ),
                                array(
                                        'methods'             => 'PATCH',
                                        'callback'            => array( $this, 'update_item' ),
                                        'permission_callback' => array( $this, 'edit_permissions' ),
                                        'args'                => array(
                                                'id'         => array( 'type' => 'integer' ),
                                                'title'      => array( 'type' => 'string' ),
                                                'content'    => array( 'type' => 'string' ),
                                                'status'     => array( 'type' => 'string' ),
                                                'properties' => array( 'type' => 'object' ),
                                        ),
                                ),
                                array(
                                        'methods'             => WP_REST_Server::DELETABLE,
                                        'callback'            => array( $this, 'delete_item' ),
                                        'permission_callback' => array( $this, 'delete_permissions' ),
                                        'args'                => array(
                                                'id'    => array( 'type' => 'integer' ),
                                                'force' => array( 'type' => 'boolean', 'default' => false ),
                                        ),
                                ),
                        )
                );

                register_rest_route(
                        $this->namespace,
                        '/entries/batch',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'batch' ),
                                        'permission_callback' => $this->require_cap( 'nwp_view_entries' ),
                                        'args'                => array(
                                                'operations' => array( 'required' => true, 'type' => 'array' ),
                                        ),
                                ),
                        )
                );

                // 单属性读写（F-0870）。
                register_rest_route(
                        $this->namespace,
                        '/entries/(?P<id>\d+)/properties/(?P<key>[a-z0-9_\-]+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'get_property' ),
                                        'permission_callback' => array( $this, 'read_permissions' ),
                                ),
                                array(
                                        'methods'             => 'PATCH',
                                        'callback'            => array( $this, 'update_property' ),
                                        'permission_callback' => array( $this, 'edit_permissions' ),
                                ),
                        )
                );
        }

        /* ---------------- 权限 ---------------- */

        public function list_permissions( $request ) {
                if ( ! is_user_logged_in() ) {
                        // 公开数据库 + 分享令牌也可读。
                        $token = $request->get_param( 'nwp_share' );
                        if ( $token && Notion_WP_Permissions::validate_share_token( (string) $token ) ) {
                                return true;
                        }
                }
                return $this->require_cap( 'nwp_view_entries' )( $request );
        }

        public function create_permissions( $request ) {
                $limited = $this->require_cap( 'nwp_create_entry' )( $request );
                if ( is_wp_error( $limited ) ) {
                        return $limited;
                }
                $database_id = (int) $request->get_param( 'database_id' );
                return $this->check_database( $database_id, 'read' );
        }

        public function read_permissions( $request ) {
                $base = $this->require_cap( 'nwp_view_entry' )( $request );
                if ( is_wp_error( $base ) ) {
                        return $base;
                }
                $post = get_post( (int) $request['id'] );
                if ( ! $post ) {
                        return $this->error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), 404 );
                }
                if ( ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $post->ID ) ) {
                        return $this->error( 'nwp_forbidden', __( '你没有权限查看这条内容。', 'notion-wp' ), 403 );
                }
                return true;
        }

        public function edit_permissions( $request ) {
                $base = $this->require_cap( 'nwp_edit_entry' )( $request );
                if ( is_wp_error( $base ) ) {
                        return $base;
                }
                $post = get_post( (int) $request['id'] );
                if ( ! $post ) {
                        return $this->error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), 404 );
                }
                if ( ! current_user_can( 'edit_post', $post->ID ) ) {
                        return $this->error( 'nwp_forbidden', __( '你没有权限编辑这条内容。', 'notion-wp' ), 403, array( 'required_cap' => 'nwp_edit_entry' ) );
                }
                $limited = $this->check_rate_limit( 'entries_write' );
                if ( is_wp_error( $limited ) ) {
                        return $limited;
                }
                return true;
        }

        public function delete_permissions( $request ) {
                $base = $this->require_cap( 'nwp_delete_entry' )( $request );
                if ( is_wp_error( $base ) ) {
                        return $base;
                }
                $post = get_post( (int) $request['id'] );
                if ( ! $post ) {
                        return $this->error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), 404 );
                }
                if ( ! current_user_can( 'delete_post', $post->ID ) ) {
                        return $this->error( 'nwp_forbidden', __( '你没有权限删除这条内容。', 'notion-wp' ), 403 );
                }
                return true;
        }

        /**
         * 校验数据库存在且当前用户可读。
         */
        protected function check_database( $database_id, $mode = 'read' ) {
                $database = get_post( $database_id );
                if ( ! $database || 'nwp_database' !== $database->post_type ) {
                        return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
                }
                if ( 'private' === $database->post_status && ! current_user_can( 'read_post', $database->ID ) && (int) $database->post_author !== get_current_user_id() ) {
                        return $this->error( 'nwp_forbidden', __( '你没有访问权限。', 'notion-wp' ), 403 );
                }
                return true;
        }

        /* ---------------- 处理器 ---------------- */

        /**
         * 列表（§8.2 响应结构）。
         */
        public function list_items( WP_REST_Request $request ) {
                $database_id = (int) $request->get_param( 'database_id' );
                $check       = $this->check_database( $database_id, 'read' );
                if ( is_wp_error( $check ) ) {
                        return $check;
                }

                $view_data = $this->resolve_view( $request, $database_id );
                if ( is_wp_error( $view_data ) ) {
                        return $view_data;
                }
                $config = $view_data['config'];

                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $config['filters'],
                                'sorts'       => $config['sorts'],
                                'search'      => (string) $request->get_param( 'search' ),
                                'page'        => (int) $request->get_param( 'page' ),
                                'per_page'    => (int) $request->get_param( 'per_page' ),
                        )
                );
                if ( is_wp_error( $result ) ) {
                        return $result;
                }

                $registry = Notion_WP_Properties::registry( $database_id );
                $items    = array();
                foreach ( $result['items'] as $post ) {
                        $items[] = Notion_WP_Entries::serialize( $post->ID );
                }

                $response = array(
                        'items'    => $items,
                        'total'    => $result['total'],
                        'page'     => $result['page'],
                        'per_page' => $result['per_page'],
                        'has_more' => $result['has_more'],
                        'view'     => array(
                                'id'   => $view_data['view']['id'],
                                'type' => $view_data['view']['type'],
                        ),
                );

                // 表尾计算（基于筛选结果，F-0327）。
                if ( ! empty( $config['calculations'] ) ) {
                        $ids             = wp_list_pluck( $result['items'], 'ID' );
                        $response['calculations'] = array();
                        foreach ( $config['calculations'] as $key => $aggregate ) {
                                if ( isset( $registry[ $key ] ) ) {
                                        $response['calculations'][ $key ] = Notion_WP_Query::calculate( $ids, $key, $registry[ $key ], $aggregate );
                                }
                        }
                }

                return $this->respond( $response );
        }

        /**
         * 创建（§F4.1 201 响应）。
         */
        public function create_item( WP_REST_Request $request ) {
                $database_id = (int) $request->get_param( 'database_id' );
                $post_type   = Notion_WP_Post_Types::database_post_type( $database_id );
                if ( ! $post_type ) {
                        return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
                }

                $limited = $this->check_rate_limit( 'entries_write' );
                if ( is_wp_error( $limited ) ) {
                        return $limited;
                }

                $result = Notion_WP_Entries::create(
                        array(
                                'post_type'  => $post_type,
                                'title'      => (string) $request->get_param( 'title' ),
                                'status'     => (string) $request->get_param( 'status' ),
                                'content'    => $request->get_param( 'content' ),
                                'properties' => (array) $request->get_param( 'properties' ),
                                'author'     => get_current_user_id(),
                        )
                );
                if ( is_wp_error( $result ) ) {
                        $status = $result->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
                        return $this->error( $result->get_error_code(), $result->get_error_message(), $status, is_array( $result->get_error_data() ) ? $result->get_error_data() : array() );
                }

                return $this->respond( $result, 201 );
        }

        /**
         * 单条读取。
         */
        public function get_item( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                return $this->respond( Notion_WP_Entries::serialize( $post_id, true ) );
        }

        /**
         * 更新（部分更新，null 清空，F-0865）。
         */
        public function update_item( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                $args    = array();

                foreach ( array( 'title', 'content', 'status' ) as $field ) {
                        if ( null !== $request->get_param( $field ) ) {
                                $args[ $field ] = $request->get_param( $field );
                        }
                }
                if ( null !== $request->get_param( 'properties' ) ) {
                        $args['properties'] = (array) $request->get_param( 'properties' );
                }

                // H28 乐观锁：请求携带 version 时与服务端比对，不一致 409（禁止静默覆盖）。
                $client_version = $request->get_param( 'version' );
                if ( null !== $client_version && '' !== $client_version ) {
                        $server_version = (int) get_post_meta( $post_id, '_nwp_version', true );
                        if ( $server_version && (int) $client_version !== $server_version ) {
                                return $this->error(
                                        'nwp_conflict',
                                        __( '内容已被他人更新（版本不一致）。请刷新后重试，或携带 force 强制覆盖。', 'notion-wp' ),
                                        409,
                                        array( 'server_version' => $server_version, 'client_version' => (int) $client_version )
                                );
                        }
                }

                // 编辑锁（协作层）：他人 60 秒内活跃且未携带 force → 409 提示。
                $gate = apply_filters(
                        'nwp_entry_pre_update',
                        array( 'post_id' => $post_id ),
                        array(
                                'post_id' => $post_id,
                                'force'   => ! empty( $request->get_param( 'force' ) ),
                        )
                );
                if ( is_wp_error( $gate ) ) {
                        $status = $gate->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 409;
                        return $this->error( $gate->get_error_code(), $gate->get_error_message(), $status );
                }

                $result = Notion_WP_Entries::update( $post_id, $args );
                if ( is_wp_error( $result ) ) {
                        $status = $result->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
                        return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
                }
                return $this->respond( $result );
        }

        /**
         * 删除（默认回收站）。
         */
        public function delete_item( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                $force   = ! empty( $request->get_param( 'force' ) );
                if ( $force && ! current_user_can( 'manage_options' ) ) {
                        return $this->error( 'nwp_forbidden', __( '永久删除需要管理员权限。', 'notion-wp' ), 403 ); // force 需要更高权限（F-0866）。
                }
                $result = Notion_WP_Entries::delete( $post_id, $force );
                if ( is_wp_error( $result ) ) {
                        return $this->error( $result->get_error_code(), $result->get_error_message(), 500 );
                }
                return $this->respond( array( 'deleted' => true, 'force' => $force ) );
        }

        /**
         * 批量（逐条校验，207 多状态，§F4.5；单批上限 50）。
         */
        public function batch( WP_REST_Request $request ) {
                $operations = (array) $request->get_param( 'operations' );
                if ( count( $operations ) > 50 ) {
                        return $this->error( 'nwp_bad_request', __( '单批最多 50 条操作。', 'notion-wp' ), 400 );
                }

                $results = array();
                $ok      = 0;
                $failed  = 0;

                foreach ( $operations as $operation ) {
                        $action = isset( $operation['action'] ) ? (string) $operation['action'] : '';
                        $id     = isset( $operation['id'] ) ? (int) $operation['id'] : 0;
                        $item   = array( 'id' => $id );
                        $failure = null;

                        switch ( $action ) {
                                case 'update':
                                        if ( ! current_user_can( 'edit_post', $id ) ) {
                                                $failure = array( 'code' => 'nwp_forbidden', 'message' => __( '你没有权限编辑这条内容。', 'notion-wp' ) );
                                                break;
                                        }
                                        $fields = isset( $operation['fields'] ) ? (array) $operation['fields'] : array();
                                        $args   = array();
                                        if ( isset( $fields['title'] ) ) {
                                                $args['title'] = $fields['title'];
                                        }
                                        if ( isset( $fields['status'] ) ) {
                                                $args['status'] = $fields['status'];
                                        }
                                        unset( $fields['title'], $fields['status'], $fields['content'] );
                                        if ( $fields ) {
                                                $args['properties'] = $fields;
                                        }
                                        $result = Notion_WP_Entries::update( $id, $args );
                                        if ( is_wp_error( $result ) ) {
                                                $failure = array( 'code' => $result->get_error_code(), 'message' => $result->get_error_message() );
                                        }
                                        break;
                                case 'delete':
                                        if ( ! current_user_can( 'delete_post', $id ) ) {
                                                $failure = array( 'code' => 'nwp_forbidden', 'message' => __( '你没有权限删除这条内容。', 'notion-wp' ) );
                                                break;
                                        }
                                        $result = Notion_WP_Entries::delete( $id );
                                        if ( is_wp_error( $result ) ) {
                                                $failure = array( 'code' => $result->get_error_code(), 'message' => $result->get_error_message() );
                                        }
                                        break;
                                default:
                                        $failure = array( 'code' => 'nwp_bad_request', 'message' => __( '未知的批量操作。', 'notion-wp' ) );
                        }

                        if ( null !== $failure ) {
                                $item['ok']      = false;
                                $item['code']    = $failure['code'];
                                $item['message'] = $failure['message'];
                                ++$failed;
                        } else {
                                $item['ok'] = true;
                                ++$ok;
                        }

                        $results[] = $item;
                }

                // H16.7/H27.2：批量写操作逐条校验后落审计。
                Notion_WP_Permissions::audit( 'bulk_update', 'entries', 0, array( 'ok' => $ok, 'failed' => $failed ) );

                return $this->respond(
                        array(
                                'results' => $results,
                                'summary' => array( 'ok' => $ok, 'failed' => $failed ),
                        ),
                        207
                );
        }

        /**
         * 单属性读取。
         */
        public function get_property( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                $key     = sanitize_key( (string) $request['key'] );

                $database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
                $registry    = $database_id ? Notion_WP_Properties::registry( $database_id ) : array();
                if ( ! isset( $registry[ $key ] ) ) {
                        return $this->error( 'nwp_not_found', __( '属性不存在。', 'notion-wp' ), 404 );
                }
                $prop  = $registry[ $key ];
                $value = Notion_WP_Properties::get_value( $post_id, $prop );
                return $this->respond(
                        array(
                                'key'     => $key,
                                'type'    => $prop['type'],
                                'raw'     => $value,
                                'display' => Notion_WP_Properties::render_value( $value, $prop ),
                        )
                );
        }

        /**
         * 单属性更新（行内编辑走这里，减少整行写入）。
         */
        public function update_property( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                $key     = sanitize_key( (string) $request['key'] );
                $value   = $request->get_param( 'value' );

                $database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
                $registry    = $database_id ? Notion_WP_Properties::registry( $database_id ) : array();
                if ( ! isset( $registry[ $key ] ) ) {
                        return $this->error( 'nwp_not_found', __( '属性不存在。', 'notion-wp' ), 404 );
                }

                $result = Notion_WP_Entries::update( $post_id, array( 'properties' => array( $key => $value ) ) );
                if ( is_wp_error( $result ) ) {
                        $status = $result->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
                        return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
                }

                $prop  = $registry[ $key ];
                $value = Notion_WP_Properties::get_value( $post_id, $prop );
                return $this->respond(
                        array(
                                'key'     => $key,
                                'raw'     => $value,
                                'display' => Notion_WP_Properties::render_value( $value, $prop ),
                        )
                );
        }
}
