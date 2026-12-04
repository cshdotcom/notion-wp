<?php
/**
 * 协作 REST：在线状态 / 数据脉搏 / 区块评论 / 按钮属性动作（文档 S 章）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Collab extends Notion_WP_REST_Controller {

        /**
         * 注册路由。
         */
        public function register_routes() {
                // 在线状态：谁在这篇内容上活跃。
                register_rest_route(
                        $this->namespace,
                        '/collab/presence/(?P<id>\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'get_presence' ),
                                        'permission_callback' => array( $this, 'read_post_permissions' ),
                                ),
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'ping_presence' ),
                                        'permission_callback' => array( $this, 'read_post_permissions' ),
                                        'args'                => array(
                                                'mode' => array( 'type' => 'string', 'default' => 'edit', 'enum' => array( 'edit', 'view' ) ),
                                        ),
                                ),
                        )
                );

                // 数据库脉搏：数据有没有被别人改（视图自动刷新提示）。
                register_rest_route(
                        $this->namespace,
                        '/collab/pulse/(?P<id>\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'get_pulse' ),
                                        'permission_callback' => array( $this, 'read_database_permissions' ),
                                ),
                        )
                );

                // 区块评论。
                register_rest_route(
                        $this->namespace,
                        '/collab/comments/(?P<id>\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'list_comments' ),
                                        'permission_callback' => array( $this, 'read_post_permissions' ),
                                        'args'                => array(
                                                'block'  => array( 'type' => 'string', 'default' => '' ),
                                                'resolved' => array( 'type' => 'boolean', 'default' => null ),
                                        ),
                                ),
                        )
                );
                register_rest_route(
                        $this->namespace,
                        '/collab/comments',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'add_comment' ),
                                        'permission_callback' => array( $this, 'read_post_permissions' ),
                                        'args'                => array(
                                                'post_id' => array( 'required' => true, 'type' => 'integer' ),
                                                'block'   => array( 'required' => true, 'type' => 'string' ),
                                                'content' => array( 'required' => true, 'type' => 'string' ),
                                                'parent'  => array( 'type' => 'integer', 'default' => 0 ),
                                        ),
                                ),
                        )
                );
                register_rest_route(
                        $this->namespace,
                        '/collab/comments/(?P<id>\d+)/resolve',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'resolve_comment' ),
                                        'permission_callback' => '__return_true', // 内部再校验（评论者或编辑）。
                                        'args'                => array(
                                                'resolved' => array( 'type' => 'boolean', 'default' => true ),
                                        ),
                                ),
                        )
                );

                // 单条导出 PDF（编辑器更多菜单 / 行内操作）。
                register_rest_route(
                        $this->namespace,
                        '/collab/pdf/(?P<id>\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'export_pdf' ),
                                        'permission_callback' => array( $this, 'read_post_permissions' ),
                                ),
                        )
                );

                // 按钮属性动作（Notion 按钮属性的落地版：设置属性 / 打开链接）。
                register_rest_route(
                        $this->namespace,
                        '/collab/button/(?P<id>\d+)/(?P<key>[a-z0-9_\-]+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'run_button' ),
                                        'permission_callback' => array( $this, 'edit_post_permissions' ),
                                ),
                        )
                );

                // 白板实时同步：GET 最新版本（前端轮询），POST 写入（乐观锁）。
                register_rest_route(
                        $this->namespace,
                        '/collab/whiteboard/(?P<id>\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'get_whiteboard' ),
                                        'permission_callback' => array( $this, 'read_post_permissions' ),
                                ),
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'update_whiteboard' ),
                                        'permission_callback' => array( $this, 'edit_post_permissions' ),
                                        'args'                => array(
                                                'data'    => array( 'required' => true, 'type' => 'string' ),
                                                'version' => array( 'type' => 'integer', 'default' => 0 ),
                                        ),
                                ),
                        )
                );
        }

        /**
         * 读取白板最新状态（渲染后的 SVG）。
         *
         * @param WP_REST_Request $request 请求.
         * @return WP_REST_Response
         */
        public function get_whiteboard( $request ) {
                $post_id = (int) $request['id'];
                $version = (int) get_post_meta( $post_id, '_nwp_whiteboard_version', true );
                $data    = (string) get_post_meta( $post_id, '_nwp_whiteboard_data', true );
                $html    = '';
                if ( '' !== $data ) {
                        $html = render_block(
                                array(
                                        'blockName'   => 'notion-wp/whiteboard',
                                        'attrs'       => array( 'data' => $data ),
                                        'innerContent'=> array( '' ),
                                )
                        );
                }
                return new WP_REST_Response(
                        array(
                                'version' => $version,
                                'updated' => (int) get_post_meta( $post_id, '_nwp_whiteboard_updated', true ),
                                'html'    => $html,
                        )
                );
        }

        /**
         * 写入白板状态（乐观锁：版本不一致返回 409）。
         *
         * @param WP_REST_Request $request 请求.
         * @return WP_REST_Response|WP_Error
         */
        public function update_whiteboard( $request ) {
                $post_id = (int) $request['id'];
                $current = (int) get_post_meta( $post_id, '_nwp_whiteboard_version', true );
                $client  = (int) $request['version'];
                if ( $client && $client < $current ) {
                        return new WP_Error( 'nwp_conflict', __( '白板已被别人更新，请刷新后重试。', 'notion-wp' ), array( 'status' => 409, 'current_version' => $current ) );
                }
                $data = (string) $request['data'];
                $decoded = json_decode( $data, true );
                if ( ! is_array( $decoded ) || ! isset( $decoded['elements'] ) ) {
                        return new WP_Error( 'nwp_bad_request', __( '白板数据格式不正确。', 'notion-wp' ), array( 'status' => 400 ) );
                }
                update_post_meta( $post_id, '_nwp_whiteboard_data', wp_slash( $data ) );
                update_post_meta( $post_id, '_nwp_whiteboard_version', $current + 1 );
                update_post_meta( $post_id, '_nwp_whiteboard_updated', time() );
                do_action( 'nwp_whiteboard_updated', $post_id, $decoded, $current + 1 );
                return new WP_REST_Response( array( 'ok' => true, 'version' => $current + 1 ) );
        }

        /* ---------------- 权限 ---------------- */

        /**
         * 读内容权限。
         */
        public function read_post_permissions( $request ) {
                $post_id = (int) $request['id'];
                if ( ! get_post( $post_id ) ) {
                        return $this->error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), 404 );
                }
                if ( ! current_user_can( 'read_post', $post_id ) ) {
                        return $this->error( 'nwp_forbidden', __( '无权访问此内容。', 'notion-wp' ), 403 );
                }
                return true;
        }

        /**
         * 读库权限。
         */
        public function read_database_permissions( $request ) {
                $database_id = (int) $request['id'];
                $database = get_post( $database_id );
                if ( ! $database || 'nwp_database' !== $database->post_type ) {
                        return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
                }
                if ( 'publish' !== $database->post_status && ! is_user_logged_in() ) {
                        return $this->error( 'nwp_forbidden', __( '无权访问此数据库。', 'notion-wp' ), 403 );
                }
                return true;
        }

        /**
         * 编辑内容权限。
         */
        public function edit_post_permissions( $request ) {
                $post_id = (int) $request['id'];
                if ( ! get_post( $post_id ) ) {
                        return $this->error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), 404 );
                }
                if ( ! current_user_can( 'edit_post', $post_id ) ) {
                        return $this->error( 'nwp_forbidden', __( '无权编辑此内容。', 'notion-wp' ), 403 );
                }
                return true;
        }

        /* ---------------- 在线状态 ---------------- */

        /**
         * 谁在活跃。
         */
        public function get_presence( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                return $this->respond(
                        array(
                                'post_id' => $post_id,
                                'users'   => Notion_WP_Collaboration::presence( $post_id ),
                        )
                );
        }

        /**
         * 打点。
         */
        public function ping_presence( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                Notion_WP_Collaboration::ping( $post_id, (string) $request->get_param( 'mode' ) );
                return $this->respond(
                        array(
                                'post_id' => $post_id,
                                'users'   => Notion_WP_Collaboration::presence( $post_id ),
                                'pulse'   => Notion_WP_Collaboration::database_pulse_for_post( $post_id ),
                        )
                );
        }

        /* ---------------- 脉搏 ---------------- */

        /**
         * 库数据脉搏。
         */
        public function get_pulse( WP_REST_Request $request ) {
                $database_id = (int) $request['id'];
                return $this->respond(
                        array(
                                'database_id' => $database_id,
                                'pulse'       => Notion_WP_Collaboration::database_pulse( $database_id ),
                                'now'         => time(),
                        )
                );
        }

        /* ---------------- 区块评论 ---------------- */

        /**
         * 评论列表（可只看某区块；H8.8 大量评论分页）。
         */
        public function list_comments( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                $block   = sanitize_text_field( (string) $request->get_param( 'block' ) );
                $comments = Notion_WP_Collaboration::get_comments( $post_id, $block );

                if ( null !== $request->get_param( 'resolved' ) ) {
                        $resolved = (bool) $request->get_param( 'resolved' );
                        $comments = array_values(
                                array_filter(
                                        $comments,
                                        static function ( $comment ) use ( $resolved ) {
                                                return $comment['resolved'] === $resolved;
                                        }
                                )
                        );
                }

                return $this->respond( $comments );
        }

        /**
         * 添加评论。
         */
        public function add_comment( WP_REST_Request $request ) {
                $result = Notion_WP_Collaboration::add_comment(
                        (int) $request->get_param( 'post_id' ),
                        sanitize_text_field( (string) $request->get_param( 'block' ) ),
                        (string) $request->get_param( 'content' ),
                        (int) $request->get_param( 'parent' )
                );
                if ( is_wp_error( $result ) ) {
                        $status = $result->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 400;
                        return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
                }

                $comments = Notion_WP_Collaboration::get_comments( (int) $request->get_param( 'post_id' ), sanitize_text_field( (string) $request->get_param( 'block' ) ) );
                return $this->respond( $comments );
        }

        /**
         * 解决 / 重开。
         */
        public function resolve_comment( WP_REST_Request $request ) {
                $result = Notion_WP_Collaboration::resolve_comment(
                        (int) $request['id'],
                        (bool) $request->get_param( 'resolved' )
                );
                if ( is_wp_error( $result ) ) {
                        $status = $result->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 400;
                        return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
                }
                return $this->respond( array( 'resolved' => (bool) $request->get_param( 'resolved' ) ) );
        }

        /* ---------------- PDF ---------------- */

        /**
         * 单条 PDF。
         */
        public function export_pdf( WP_REST_Request $request ) {
                $post = get_post( (int) $request['id'] );
                if ( ! $post ) {
                        return $this->error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), 404 );
                }

                $database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
                $registry    = $database_id ? Notion_WP_Properties::registry( $database_id ) : array();

                $pdf = Notion_WP_PDF::create();
                $pdf->set_footer( sprintf( '%s · {page}', get_bloginfo( 'name' ) ) );
                $pdf->render_entry( $post, $registry );
                $bytes = $pdf->output();

                header( 'Content-Type: application/pdf' );
                header( 'Content-Disposition: ' . Notion_WP_Files::content_disposition( get_the_title( $post ) . '.pdf', 'inline' ) ); // 2.1：RFC 5987 中文名。
                header( 'Content-Length: ' . strlen( $bytes ) );
                echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 二进制 PDF。
                exit;
        }

        /* ---------------- 按钮属性 ---------------- */

        /**
         * 执行按钮动作。
         */
        public function run_button( WP_REST_Request $request ) {
                $post_id = (int) $request['id'];
                $key     = sanitize_key( (string) $request['key'] );

                $database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
                if ( ! $database_id ) {
                        return $this->error( 'nwp_not_found', __( '此内容不属于任何数据库。', 'notion-wp' ), 404 );
                }

                $registry = Notion_WP_Properties::registry( $database_id );
                if ( ! isset( $registry[ $key ] ) || 'button' !== $registry[ $key ]['type'] ) {
                        return $this->error( 'nwp_not_found', __( '按钮属性不存在。', 'notion-wp' ), 404 );
                }

                $prop = $registry[ $key ];
                $settings = isset( $prop['settings'] ) ? $prop['settings'] : array();
                $action = isset( $settings['action'] ) ? $settings['action'] : 'set_property';

                if ( 'open_url' === $action ) {
                        $url = isset( $settings['url'] ) ? esc_url_raw( $settings['url'] ) : '';
                        if ( '' === $url ) {
                                return $this->error( 'nwp_bad_request', __( '按钮未配置链接。', 'notion-wp' ), 422 );
                        }
                        return $this->respond(
                                array(
                                        'action' => 'open_url',
                                        'url'    => $url,
                                )
                        );
                }

                // set_property：写入目标属性值。
                $target_key = isset( $settings['targetKey'] ) ? sanitize_key( $settings['targetKey'] ) : '';
                $target_value = isset( $settings['targetValue'] ) ? $settings['targetValue'] : null;
                if ( '' === $target_key || ! isset( $registry[ $target_key ] ) ) {
                        return $this->error( 'nwp_bad_request', __( '按钮的目标属性无效。', 'notion-wp' ), 422 );
                }

                $target_prop = $registry[ $target_key ];
                $update = Notion_WP_Properties::update_value( $post_id, $target_prop, $target_value );
                if ( is_wp_error( $update ) ) {
                        $status = $update->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 422;
                        return $this->error( $update->get_error_code(), $update->get_error_message(), $status );
                }

                // 同步索引与修订。
                $post = get_post( $post_id );
                Notion_WP_Index_Table::sync_post( $post_id, $registry );

                /**
                 * 按钮动作执行后。
                 *
                 * @param int    $post_id 行。
                 * @param string $key     按钮属性 key。
                 * @param string $target  目标属性 key。
                 */
                do_action( 'nwp_button_run', $post_id, $key, $target_key );

                return $this->respond(
                        array(
                                'action' => 'set_property',
                                'key'    => $target_key,
                                'value'  => $target_value,
                        )
                );
        }
}
