<?php
/**
 * 分片上传 REST 控制器（规格 §8 三段式 + 状态查询 + 取消）。
 *
 * 路由（namespace：notion-wp/v1）：
 *   POST   /uploads/init                     建会话（REST nonce）→ 会话令牌
 *   PUT    /uploads/{key}/chunks/{index}     传单片（会话令牌 + X-Chunk-Hash）
 *   POST   /uploads/{key}/complete           校验并合并，建附件
 *   GET    /uploads/{key}                    查进度（断点恢复）
 *   DELETE /uploads/{key}                    取消，清临时文件
 *   GET    /uploads                          我的活跃会话（续传面板）
 *
 * 鉴权（规格 §16/§26）：
 * - init：REST nonce + upload_files 能力（常规 REST 鉴权）；
 * - 其余端点：会话令牌（X-NWP-Upload-Token 头）替代 nonce，
 *   避免长传中途 nonce 过期 403；令牌只作用于该会话、可撤销。
 *
 * 错误码（§20）：nwp_upload_too_large / nwp_upload_bad_type /
 * nwp_chunk_hash_mismatch / nwp_chunk_out_of_order / nwp_session_expired /
 * nwp_not_enough_space / nwp_rate_limited / nwp_merge_failed /
 * nwp_upload_quota_exceeded / nwp_conflict。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Uploads extends Notion_WP_REST_Controller {

        /**
         * 注册路由（rest_api_init，位置遵循规格 §1：路由必须等 init 之后）。
         */
        public function register_routes() {
                // 会话集合：init + 我的活跃会话列表。
                register_rest_route(
                        $this->namespace,
                        '/uploads',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'handle_init' ),
                                        'permission_callback' => array( $this, 'init_permissions' ),
                                        'args'                => $this->init_args(),
                                ),
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'list_sessions' ),
                                        'permission_callback' => array( $this, 'init_permissions' ),
                                ),
                        )
                );

                // 单会话：状态查询 / 取消。
                register_rest_route(
                        $this->namespace,
                        '/uploads/(?P<key>[A-Za-z0-9]+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'handle_status' ),
                                        'permission_callback' => array( $this, 'session_permissions' ),
                                ),
                                array(
                                        'methods'             => WP_REST_Server::DELETABLE,
                                        'callback'            => array( $this, 'handle_abort' ),
                                        'permission_callback' => array( $this, 'session_permissions' ),
                                ),
                        )
                );

                // 传单片（PUT 原始 body，§25：不走 $_FILES）。
                register_rest_route(
                        $this->namespace,
                        '/uploads/(?P<key>[A-Za-z0-9]+)/chunks/(?P<index>\\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::EDITABLE,
                                        'callback'            => array( $this, 'handle_chunk' ),
                                        'permission_callback' => array( $this, 'session_permissions' ),
                                ),
                        )
                );

                // 合并完成。
                register_rest_route(
                        $this->namespace,
                        '/uploads/(?P<key>[A-Za-z0-9]+)/complete',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'handle_complete' ),
                                        'permission_callback' => array( $this, 'session_permissions' ),
                                ),
                        )
                );
        }

        /**
         * init 入参校验（WP REST schema 校验，不手搓）。
         *
         * @return array
         */
        protected function init_args() {
                return array(
                        'filename'  => array(
                                'required'          => true,
                                'type'              => 'string',
                                'sanitize_callback' => 'sanitize_text_field',
                        ),
                        'size'      => array(
                                'required'          => true,
                                'type'              => 'integer',
                                'minimum'           => 1,
                        ),
                        'mime'      => array(
                                'required'          => false,
                                'type'              => 'string',
                                'sanitize_callback' => 'sanitize_text_field',
                        ),
                        'file_hash' => array(
                                'required'          => false,
                                'type'              => 'string',
                                'pattern'           => '^[a-fA-F0-9]{64}$',
                        ),
                        'skip_dedup' => array(
                                'required'          => false,
                                'type'              => 'integer',
                                'enum'              => array( 0, 1 ),
                                'default'           => 0,
                                'sanitize_callback' => 'absint',
                        ),
                        'post_id'   => array(
                                'required'          => false,
                                'type'              => 'integer',
                                'minimum'           => 0,
                                'sanitize_callback' => 'absint',
                        ),
                );
        }

        /**
         * init 权限：登录 + upload_files + 功能开关（media.chunkedUpload 关 → 404）。
         *
         * @param WP_REST_Request $request 请求。
         * @return true|WP_Error
         */
        public function init_permissions( $request = null ) {
                // H15 门控：api.enabled / api.write 关 → 统一 404（require_cap 内部处理）。
                $gate = $this->require_cap( 'upload_files' );
                $ok   = $request ? call_user_func( $gate, $request ) : call_user_func( $gate );
                if ( is_wp_error( $ok ) ) {
                        return $ok;
                }
                // U11 同型：分片上传开关关闭 → 接口整体 404（不暴露存在）。
                if ( ! nwp_feature_enabled( 'media.chunkedUpload' ) ) {
                        return $this->error( 'nwp_not_found', __( '接口不存在。', 'notion-wp' ), 404 );
                }
                return true;
        }

        /**
         * 会话端点权限：会话令牌（§26）或本人登录态。
         *
         * @param WP_REST_Request $request 请求。
         * @return true|WP_Error
         */
        public function session_permissions( $request ) {
                if ( ! nwp_feature_enabled( 'media.chunkedUpload' ) ) {
                        return $this->error( 'nwp_not_found', __( '接口不存在。', 'notion-wp' ), 404 );
                }
                $token = $this->token_from_request( $request );
                if ( '' === $token ) {
                        // 无令牌：回退常规鉴权（状态查询可由本人 cookie 会话发起）。
                        return call_user_func( $this->require_cap( 'upload_files' ), $request );
                }
                return true; // 令牌在回调里逐会话校验（含归属）。
        }

        /**
         * 从头或参数提取会话令牌。
         *
         * @param WP_REST_Request $request 请求。
         * @return string
         */
        protected function token_from_request( $request ) {
                $headers = $request->get_headers();
                if ( isset( $headers['x_nwp_upload_token'] ) ) {
                        return (string) $headers['x_nwp_upload_token'];
                }
                if ( isset( $headers['x-nwp-upload-token'] ) ) {
                        return (string) $headers['x-nwp-upload-token'];
                }
                return (string) $request->get_param( 'token' );
        }

        /**
         * 校验令牌并返回会话（所有会话端点回调的入口三行）。
         *
         * @param WP_REST_Request $request 请求。
         * @return array|WP_Error
         */
        protected function authorize_session( $request ) {
                $key   = isset( $request['key'] ) ? (string) $request['key'] : '';
                $token = $this->token_from_request( $request );
                if ( '' === $token ) {
                        return $this->error( 'nwp_unauthorized', __( '缺少上传令牌（X-NWP-Upload-Token）。', 'notion-wp' ), 401 );
                }
                $session = Notion_WP_Upload_Sessions::verify_token( $key, $token );
                if ( is_wp_error( $session ) ) {
                        $status = $session->get_error_data();
                        $code   = $session->get_error_code();
                        if ( in_array( $code, array( 'nwp_not_found' ), true ) ) {
                                return $this->error( $code, $session->get_error_message(), 404 );
                        }
                        if ( 'nwp_session_expired' === $code ) {
                                return $this->error( $code, $session->get_error_message(), 410 );
                        }
                        return $this->error( $code, $session->get_error_message(), is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 401 );
                }
                return $session;
        }

        /* ------------------------------------------------------------------ */
        /* 回调 */
        /* ------------------------------------------------------------------ */

        /**
         * POST /uploads/init。
         *
         * @param WP_REST_Request $request 请求。
         * @return WP_REST_Response|WP_Error
         */
        public function handle_init( $request ) {
                $result = Notion_WP_Upload_Sessions::init_session( array(
                        'filename'  => (string) $request->get_param( 'filename' ),
                        'size'      => (int) $request->get_param( 'size' ),
                        'mime'      => (string) $request->get_param( 'mime' ),
                        'file_hash' => (string) $request->get_param( 'file_hash' ),
                        'post_id'   => (int) $request->get_param( 'post_id' ),
                        'skip_dedup' => (int) $request->get_param( 'skip_dedup' ),
                ) );
                if ( is_wp_error( $result ) ) {
                        return $result;
                }
                return rest_ensure_response( $result );
        }

        /**
         * PUT /uploads/{key}/chunks/{index}。
         *
         * @param WP_REST_Request $request 请求。
         * @return WP_REST_Response|WP_Error
         */
        public function handle_chunk( $request ) {
                $session = $this->authorize_session( $request );
                if ( is_wp_error( $session ) ) {
                        return $session;
                }
                $headers = $request->get_headers();
                $hash    = '';
                if ( isset( $headers['x_chunk_hash'] ) ) {
                        $hash = (string) $headers['x_chunk_hash'];
                } elseif ( isset( $headers['x-chunk-hash'] ) ) {
                        $hash = (string) $headers['x-chunk-hash'];
                }
                if ( '' === $hash ) {
                        return $this->error( 'nwp_bad_request', __( '缺少分片哈希头（X-Chunk-Hash）。', 'notion-wp' ), 400 );
                }

                $result = Notion_WP_Upload_Sessions::store_chunk(
                        (string) $request['key'],
                        (int) $request['index'],
                        $request->get_body(),
                        $hash
                );
                if ( is_wp_error( $result ) ) {
                        $data = $result->get_error_data();
                        return $this->error(
                                $result->get_error_code(),
                                $result->get_error_message(),
                                is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 400,
                                is_array( $data ) ? $data : array()
                        );
                }
                return rest_ensure_response( $result );
        }

        /**
         * POST /uploads/{key}/complete。
         *
         * @param WP_REST_Request $request 请求。
         * @return WP_REST_Response|WP_Error
         */
        public function handle_complete( $request ) {
                $session = $this->authorize_session( $request );
                if ( is_wp_error( $session ) ) {
                        return $session;
                }
                $result = Notion_WP_Upload_Sessions::complete_session( (string) $request['key'] );
                if ( is_wp_error( $result ) ) {
                        $data = $result->get_error_data();
                        return $this->error(
                                $result->get_error_code(),
                                $result->get_error_message(),
                                is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 400,
                                is_array( $data ) ? $data : array()
                        );
                }
                return rest_ensure_response( $result );
        }

        /**
         * GET /uploads/{key}：断点恢复（§13：只补缺失片）。
         *
         * @param WP_REST_Request $request 请求。
         * @return WP_REST_Response|WP_Error
         */
        public function handle_status( $request ) {
                $key = (string) $request['key'];

                // 令牌或本人 cookie 均可查。
                $token = $this->token_from_request( $request );
                if ( '' !== $token ) {
                        $session = Notion_WP_Upload_Sessions::verify_token( $key, $token );
                        if ( is_wp_error( $session ) ) {
                                $data = $session->get_error_data();
                                $map  = array(
                                        'nwp_not_found'       => 404,
                                        'nwp_session_expired' => 410,
                                        'nwp_unauthorized'    => 401,
                                        'nwp_forbidden'       => 403,
                                );
                                $code = $session->get_error_code();
                                return $this->error( $code, $session->get_error_message(), isset( $map[ $code ] ) ? $map[ $code ] : 401 );
                        }
                } else {
                        $session = Notion_WP_Upload_Sessions::get_session( $key );
                        if ( ! $session ) {
                                return $this->error( 'nwp_not_found', __( '上传会话不存在。', 'notion-wp' ), 404 );
                        }
                        if ( (int) $session['user_id'] !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
                                return $this->error( 'nwp_forbidden', __( '这是别人的上传会话。', 'notion-wp' ), 403 );
                        }
                }

                $result = Notion_WP_Upload_Sessions::session_status( $key );
                if ( is_wp_error( $result ) ) {
                        $data = $result->get_error_data();
                        return $this->error( $result->get_error_code(), $result->get_error_message(), is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 400 );
                }
                return rest_ensure_response( $result );
        }

        /**
         * DELETE /uploads/{key}：取消并清理（U4）。
         *
         * @param WP_REST_Request $request 请求。
         * @return WP_REST_Response|WP_Error
         */
        public function handle_abort( $request ) {
                $session = $this->authorize_session( $request );
                if ( is_wp_error( $session ) ) {
                        return $session;
                }
                $result = Notion_WP_Upload_Sessions::abort_session( (string) $request['key'] );
                if ( is_wp_error( $result ) ) {
                        $data = $result->get_error_data();
                        return $this->error( $result->get_error_code(), $result->get_error_message(), is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 400 );
                }
                return rest_ensure_response( array( 'aborted' => true ) );
        }

        /**
         * GET /uploads：我的活跃会话（上传中心续传面板）。
         *
         * @return WP_REST_Response
         */
        public function list_sessions() {
                return rest_ensure_response( array(
                        'sessions' => Notion_WP_Upload_Sessions::user_sessions(),
                        'quota'    => array(
                                'enabled' => Notion_WP_Upload_Sessions::quota_enabled(),
                                'used'    => Notion_WP_Upload_Sessions::user_quota_usage( get_current_user_id() ),
                                'limit'   => Notion_WP_Upload_Sessions::user_quota_limit( get_current_user_id() ),
                        ),
                ) );
        }
}
