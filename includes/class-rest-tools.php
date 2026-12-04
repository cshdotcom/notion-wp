<?php
/**
 * 工具 REST 控制器：搜索、快速新建、待办、通知、分享、导入导出、统计、AI、健康检查。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_REST_Tools extends Notion_WP_REST_Controller {

        /**
         * 注册路由。
         */
        public function register_routes() {
                // 书签元数据（bookmark 区块编辑器抓取，F-0230）。
                register_rest_route(
                        $this->namespace,
                        '/bookmark-meta',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'bookmark_meta' ),
                                        'permission_callback' => $this->require_read(),
                                        'args'                => array(
                                                'url' => array( 'required' => true, 'type' => 'string' ),
                                        ),
                                ),
                        )
                );

                // 全站搜索（权限过滤，F-0736 / F-0759）。
                register_rest_route(
                        $this->namespace,
                        '/search',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'search' ),
                                        'permission_callback' => $this->require_read(),
                                        'args'                => array(
                                                'q'        => array( 'required' => true, 'type' => 'string' ),
                                                'type'     => array( 'type' => 'string', 'default' => 'any' ),
                                                'per_page' => array( 'type' => 'integer', 'default' => 8, 'sanitize_callback' => 'absint' ),
                                        ),
                                ),
                        )
                );

                // 快速新建（编辑器 /post 命令，§6.6）。
                register_rest_route(
                        $this->namespace,
                        '/quick-create',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'quick_create' ),
                                        'permission_callback' => $this->require_cap( 'edit_posts' ),
                                        'args'                => array(
                                                'title'     => array( 'required' => true, 'type' => 'string' ),
                                                'post_type' => array( 'type' => 'string', 'default' => 'post' ),
                                                'status'    => array( 'type' => 'string', 'default' => 'draft' ),
                                                'template'  => array( 'type' => 'string', 'default' => '' ),
                                        ),
                                ),
                        )
                );

                // 待办勾选（F-0109：登录用户写服务器，游客 localStorage）。
                register_rest_route(
                        $this->namespace,
                        '/todos/(?P<post_id>\d+)',
                        array(
                                array(
                                        'methods'             => 'PATCH',
                                        'callback'            => array( $this, 'toggle_todo' ),
                                        'permission_callback' => array( $this, 'edit_permissions' ),
                                        'args'                => array(
                                                'block_id' => array( 'required' => true, 'type' => 'string' ),
                                                'checked'  => array( 'required' => true, 'type' => 'boolean' ),
                                        ),
                                ),
                        )
                );

                // 通知。
                register_rest_route(
                        $this->namespace,
                        '/notifications',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'list_notifications' ),
                                        'permission_callback' => $this->require_cap( 'read' ),
                                ),
                                array(
                                        'methods'             => 'PATCH',
                                        'callback'            => array( $this, 'read_notifications' ),
                                        'permission_callback' => $this->require_cap( 'read' ),
                                        'args'                => array(
                                                'id' => array( 'type' => 'integer', 'default' => 0 ),
                                        ),
                                ),
                        )
                );

                // 分享链接（§8.1）。
                register_rest_route(
                        $this->namespace,
                        '/share',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'create_share' ),
                                        'permission_callback' => $this->require_cap( 'nwp_share' ),
                                        'args'                => array(
                                                'database_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
                                                'expires'     => array( 'type' => 'integer', 'default' => 0 ),
                                                'revoke'      => array( 'type' => 'boolean', 'default' => false ),
                                        ),
                                ),
                        )
                );

                // 导入（CSV/Markdown/JSON）。
                register_rest_route(
                        $this->namespace,
                        '/import',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'run_import' ),
                                        'permission_callback' => $this->require_cap( 'nwp_import' ),
                                ),
                        )
                );

                // 导出。
                register_rest_route(
                        $this->namespace,
                        '/export',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'run_export' ),
                                        'permission_callback' => $this->require_cap( 'nwp_export' ),
                                        'args'                => array(
                                                'database_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
                                                'format'      => array( 'type' => 'string', 'default' => 'csv', 'enum' => array( 'csv', 'markdown', 'json' ) ),
                                        ),
                                ),
                        )
                );

                // 数据库 PDF 预览（导出中心前端用 PDF.js 渲染）。
                register_rest_route(
                        $this->namespace,
                        '/pdf/(?P<id>\d+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'preview_pdf' ),
                                        'permission_callback' => $this->require_cap( 'nwp_export' ),
                                ),
                        )
                );

                // 统计（F-0879）。
                register_rest_route(
                        $this->namespace,
                        '/stats',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'stats' ),
                                        'permission_callback' => $this->require_cap( 'nwp_view_database' ),
                                        'args'                => array(
                                                'database_id' => array( 'required' => true, 'type' => 'integer', 'sanitize_callback' => 'absint' ),
                                        ),
                                ),
                        )
                );

                // AI（可选模块，未配置时返回 nwp_ai_not_configured，F-0811 边界）。
                register_rest_route(
                        $this->namespace,
                        '/ai/(?P<action>[a-z_\-]+)',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::CREATABLE,
                                        'callback'            => array( $this, 'ai_action' ),
                                        'permission_callback' => $this->require_cap( 'nwp_use_ai' ),
                                ),
                        )
                );

                // 健康检查（§8.1）。
                register_rest_route(
                        $this->namespace,
                        '/health',
                        array(
                                array(
                                        'methods'             => WP_REST_Server::READABLE,
                                        'callback'            => array( $this, 'health' ),
                                        'permission_callback' => $this->require_cap( 'manage_options' ),
                                ),
                        )
                );
        }

        public function edit_permissions( $request ) {
                $post_id = (int) $request['post_id'];
                if ( ! current_user_can( 'edit_post', $post_id ) ) {
                        return $this->error( 'nwp_forbidden', __( '你没有权限编辑这篇内容。', 'notion-wp' ), 403 );
                }
                return true;
        }

        /**
         * 书签元数据（og 抓取 + 7 天缓存）。
         */
        public function bookmark_meta( WP_REST_Request $request ) {
                $url = esc_url_raw( (string) $request->get_param( 'url' ) );
                if ( '' === $url || ! wp_http_validate_url( $url ) ) {
                        return $this->error( 'nwp_bad_request', __( '无效的链接。', 'notion-wp' ), 400 );
                }
                $meta = Notion_WP_Blocks::fetch_bookmark_meta( $url );
                return $this->respond( $meta );
        }

        /**
         * 搜索：标题 + 正文，按权限过滤（不返回私密标题给无权用户）。
         */
        public function search( WP_REST_Request $request ) {
                $q        = sanitize_text_field( (string) $request->get_param( 'q' ) );
                $type     = sanitize_key( (string) $request->get_param( 'type' ) );
                $per_page = min( 20, max( 1, (int) $request->get_param( 'per_page' ) ) );

                if ( '' === $q ) {
                        return $this->respond( array() );
                }

                $post_types = array( 'post', 'page' );
                if ( 'any' !== $type ) {
                        $post_types = post_type_exists( $type ) ? array( $type ) : $post_types;
                } else {
                        $post_types = array_merge( $post_types, array_keys( Notion_WP_Post_Types::managed_post_types() ), array( 'nwp_database' ) );
                }

                $query = new WP_Query(
                        array(
                                'post_type'      => array_values( array_unique( array_filter( $post_types, 'post_type_exists' ) ) ),
                                'post_status'    => is_user_logged_in() ? array( 'publish', 'private', 'draft' ) : array( 'publish' ),
                                's'              => $q,
                                'posts_per_page' => $per_page,
                                'perm'           => 'readable', // 查询前过滤（F-0759）。
                        )
                );

                $results = array();
                $user_id = get_current_user_id();
                foreach ( $query->posts as $post ) {
                        if ( ! Notion_WP_Permissions::user_can_read_post( $user_id, $post->ID ) ) {
                                continue;
                        }
                        $results[] = array(
                                'id'     => (int) $post->ID,
                                'title'  => $post->post_title,
                                'type'   => $post->post_type,
                                'typeLabel' => get_post_type_object( $post->post_type ) ? get_post_type_object( $post->post_type )->labels->singular_name : $post->post_type,
                                'url'    => get_permalink( $post ),
                                'icon'   => 'nwp_database' === $post->post_type ? ( get_post_meta( $post->ID, '_nwp_icon', true ) ?: '📊' ) : '',
                                'modified' => mysql2date( 'c', $post->post_modified ),
                        );
                }

                return $this->respond( $results );
        }

        /**
         * 快速新建（两步完成：输入标题 → 回车）。
         */
        public function quick_create( WP_REST_Request $request ) {
                $limited = $this->check_rate_limit( 'quick_create' );
                if ( is_wp_error( $limited ) ) {
                        return $limited;
                }

                $post_type = sanitize_key( (string) $request->get_param( 'post_type' ) );
                $type_obj  = get_post_type_object( $post_type );
                if ( ! $type_obj || ! current_user_can( $type_obj->cap->edit_posts ) ) {
                        return $this->error( 'nwp_forbidden', __( '你没有权限创建这种内容。', 'notion-wp' ), 403 );
                }

                $content = '';
                $template = sanitize_key( (string) $request->get_param( 'template' ) );
                if ( $template ) {
                        $content = Notion_WP_Exporter::template_content( $template );
                }

                $postarr = array(
                        'post_type'   => $post_type,
                        'post_title'  => sanitize_text_field( (string) $request->get_param( 'title' ) ),
                        'post_status' => in_array( $request->get_param( 'status' ), array( 'draft', 'pending', 'publish' ), true ) ? (string) $request->get_param( 'status' ) : 'draft',
                        'post_author' => get_current_user_id(),
                );
                if ( '' !== $content ) {
                        $postarr['post_content'] = $content;
                }

                $post_id = wp_insert_post( $postarr, true );
                if ( is_wp_error( $post_id ) ) {
                        return $this->error( 'nwp_server_error', $post_id->get_error_message(), 500 );
                }

                /* translators: %s: 标题 */
                return $this->respond(
                        array(
                                'id'        => (int) $post_id,
                                'title'     => $postarr['post_title'],
                                'status'    => $postarr['post_status'],
                                'edit_link' => get_edit_post_link( $post_id, 'raw' ),
                                'url'       => get_permalink( $post_id ),
                                'message'   => sprintf( __( '已创建草稿“%s”。', 'notion-wp' ), $postarr['post_title'] ),
                        ),
                        201
                );
        }

        /**
         * 待办勾选：只改对应块的 checked 属性（不整篇重写，防并发覆盖；幂等）。
         */
        public function toggle_todo( WP_REST_Request $request ) {
                $post_id  = (int) $request['post_id'];
                $block_id = sanitize_text_field( (string) $request->get_param( 'block_id' ) );
                $checked  = ! empty( $request->get_param( 'checked' ) );

                $post = get_post( $post_id );
                if ( ! $post ) {
                        return $this->error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), 404 );
                }

                $new_content = self::replace_todo_attribute( $post->post_content, $block_id, 'checked', $checked );
                if ( null === $new_content ) {
                        return $this->error( 'nwp_not_found', __( '待办不存在或已被删除。', 'notion-wp' ), 404 );
                }
                if ( $new_content === $post->post_content ) {
                        return $this->respond( array( 'block_id' => $block_id, 'checked' => $checked ) ); // 已是目标状态，幂等。
                }

                wp_update_post(
                        array(
                                'ID'           => $post_id,
                                'post_content' => $new_content,
                        )
                );

                return $this->respond( array( 'block_id' => $block_id, 'checked' => $checked ) );
        }

        /**
         * 在待办块注释里精确替换一个布尔属性。
         *
         * 兼容 `<!-- wp:notion-wp/todo {...} -->` 与自闭合 `... /-->` 两种形态。
         *
         * @param string $content     正文。
         * @param string $block_id    待办 ID。
         * @param string $attribute   属性名（checked）。
         * @param bool   $value       新值。
         * @return string|null 未找到返回 null。
         */
        protected static function replace_todo_attribute( $content, $block_id, $attribute, $value ) {
                if ( ! is_string( $content ) || '' === $content ) {
                        return null;
                }
                // 捕获整段注释 + JSON 属性 + 可选自闭合斜杠。
                if ( ! preg_match_all( '/<!-- wp:notion-wp\/todo (\{[^\n]*?\})( \/?)-->/', $content, $matches, PREG_OFFSET_CAPTURE ) ) {
                        return null;
                }

                foreach ( $matches[1] as $index => $match ) {
                        $raw   = $match[0];
                        $attrs = json_decode( $raw, true );
                        if ( ! is_array( $attrs ) || ( isset( $attrs['id'] ) ? (string) $attrs['id'] : '' ) !== $block_id ) {
                                continue;
                        }
                        $attrs[ $attribute ] = (bool) $value;
                        $slash               = $matches[2][ $index ][0];
                        $replacement         = '<!-- wp:notion-wp/todo ' . wp_json_encode( $attrs, JSON_UNESCAPED_UNICODE ) . $slash . '-->';
                        return substr_replace( $content, $replacement, $match[1], strlen( $raw ) );
                }
                return null;
        }

        /**
         * 通知列表。
         */
        public function list_notifications( WP_REST_Request $request ) {
                return $this->respond(
                        array(
                                'items' => Notion_WP_Notifications::for_user( get_current_user_id(), false, 30 ),
                                'unread' => Notion_WP_Notifications::unread_count( get_current_user_id() ),
                        )
                );
        }

        /**
         * 标记已读（单条或全部）。
         */
        public function read_notifications( WP_REST_Request $request ) {
                Notion_WP_Notifications::mark_read( get_current_user_id(), (int) $request->get_param( 'id' ) );
                return $this->respond( array( 'read' => true ) );
        }

        /**
         * 生成/撤销分享令牌（只读，不可提升权限，F6 之 26）。
         */
        public function create_share( WP_REST_Request $request ) {
                $database_id = (int) $request->get_param( 'database_id' );
                $database    = get_post( $database_id );
                if ( ! $database || 'nwp_database' !== $database->post_type ) {
                        return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
                }

                $tokens = get_post_meta( $database_id, '_nwp_share_tokens', true );
                $tokens = $tokens ? (array) json_decode( $tokens, true ) : array();

                if ( ! empty( $request->get_param( 'revoke' ) ) ) {
                        update_post_meta( $database_id, '_nwp_share_tokens', wp_json_encode( array() ) );
                        return $this->respond( array( 'revoked' => true ) );
                }

                if ( count( $tokens ) >= 10 ) {
                        return $this->error( 'nwp_bad_request', __( '分享链接数量已达上限，请先撤销旧的链接。', 'notion-wp' ), 422 );
                }

                $token   = wp_generate_password( 32, false, false ); // §9.6。
                $expires = (int) $request->get_param( 'expires' );
                $tokens[] = array(
                        'hash'    => wp_hash_password( $token ),
                        'expires' => $expires ? time() + $expires : 0,
                        'scope'   => 'read', // 令牌只读（§F5）。
                        'created' => time(),
                );
                update_post_meta( $database_id, '_nwp_share_tokens', wp_json_encode( $tokens ) );

                $url = add_query_arg(
                        array( 'nwp_share' => $token ),
                        get_permalink( $database_id )
                );

                return $this->respond(
                        array(
                                'url'     => $url,
                                'expires' => $expires,
                                'scope'   => 'read',
                        ),
                        201
                );
        }

        /**
         * 导入（同步分批，返回逐行报告）。
         */
        public function run_import( WP_REST_Request $request ) {
                $limited = $this->check_rate_limit( 'import' );
                if ( is_wp_error( $limited ) ) {
                        return $limited;
                }

                $files = $request->get_file_params();
                if ( empty( $files['file'] ) ) {
                        return $this->error( 'nwp_bad_request', __( '请选择要导入的文件。', 'notion-wp' ), 400 );
                }

                $database_id = (int) $request->get_param( 'database_id' );
                if ( ! $database_id ) {
                        return $this->error( 'nwp_bad_request', __( '请选择目标数据库。', 'notion-wp' ), 400 );
                }

                $mapping = $request->get_param( 'mapping' );
                $mapping = is_string( $mapping ) && '' !== $mapping ? json_decode( wp_unslash( $mapping ), true ) : (array) $mapping;
                $dry_run = ! empty( $request->get_param( 'dry_run' ) );

                $result = Notion_WP_Importer::import_file(
                        $files['file'],
                        $database_id,
                        array(
                                'mapping' => is_array( $mapping ) ? $mapping : array(),
                                'dry_run' => $dry_run,
                                'author'  => get_current_user_id(),
                        )
                );

                if ( is_wp_error( $result ) ) {
                        $status = $result->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
                        return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
                }

                return $this->respond( $result );
        }

        /**
         * 导出：返回限时下载 URL（admin-post 流式输出）。
         */
        public function run_export( WP_REST_Request $request ) {
                $database_id = (int) $request->get_param( 'database_id' );
                $format      = (string) $request->get_param( 'format' );
                $view_id     = (int) $request->get_param( 'view_id' );

                $database = get_post( $database_id );
                if ( ! $database || 'nwp_database' !== $database->post_type ) {
                        return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
                }

                // 导出按权限过滤（F-0854）：无权读的行不导出。
                $token = wp_generate_password( 24, false, false );
                set_transient(
                        'nwp_export_' . $token,
                        array(
                                'database_id' => $database_id,
                                'format'      => $format,
                                'view_id'     => $view_id,
                                'user_id'     => get_current_user_id(),
                        ),
                        10 * MINUTE_IN_SECONDS // 限时链接（F-0856）。
                );

                $url = add_query_arg(
                        array(
                                'action'    => 'nwp_export',
                                'token'     => $token,
                                '_wpnonce'  => wp_create_nonce( 'nwp_export_' . $token ),
                        ),
                        admin_url( 'admin-post.php' )
                );

                return $this->respond( array( 'url' => $url, 'expires_in' => 600 ) );
        }

        /**
         * 统计。
         */
        public function stats( WP_REST_Request $request ) {
                $database_id = (int) $request->get_param( 'database_id' );
                $post_type   = Notion_WP_Post_Types::database_post_type( $database_id );
                if ( ! $post_type ) {
                        return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), 404 );
                }

                $registry = Notion_WP_Properties::registry( $database_id );
                $stats    = array(
                        'total'    => 0,
                        'by_status' => array(),
                        'completion' => null,
                );

                $posts = get_posts(
                        array(
                                'post_type'      => $post_type,
                                'post_status'    => Notion_WP_Permissions::visible_statuses( $post_type ),
                                'posts_per_page' => -1,
                                'no_found_rows'  => true,
                        )
                );
                $stats['total'] = count( $posts );

                // 找 status 属性做分布与完成度。
                $status_key = Notion_WP_Templates::first_key_of_type( $registry, 'status' );
                if ( $status_key ) {
                        $distribution = array();
                        $done         = 0;
                        foreach ( $posts as $post ) {
                                $value = get_post_meta( $post->ID, $status_key, true );
                                if ( '' === $value ) {
                                        continue;
                                }
                                $option = Notion_WP_Properties::find_option( $registry[ $status_key ], $value );
                                $label  = $option ? $option['label'] : $value;
                                if ( ! isset( $distribution[ $label ] ) ) {
                                        $distribution[ $label ] = 0;
                                }
                                ++$distribution[ $label ];
                                if ( $option && 'done' === $option['group'] ) {
                                        ++$done;
                                }
                        }
                        $stats['by_status'] = $distribution;
                        $stats['completion'] = $stats['total'] > 0 ? round( $done / $stats['total'] * 100, 1 ) : null; // 空库为 null 而非 0（F-0665 精神）。
                }

                return $this->respond( $stats );
        }

        /**
         * AI 动作（可选，未配置返回引导）。
         */
        public function ai_action( WP_REST_Request $request ) {
                $action = sanitize_key( (string) $request['action'] );
                $result = Notion_WP_AI::run( $action, (array) $request->get_params() );
                if ( is_wp_error( $result ) ) {
                        $status = $result->get_error_data();
                        $status = is_array( $status ) && isset( $status['status'] ) ? $status['status'] : 500;
                        return $this->error( $result->get_error_code(), $result->get_error_message(), $status );
                }
                return $this->respond( $result );
        }

        /**
         * 健康检查（表、索引、通知积压、AI 配置；不暴露敏感值）。
         */
        public function health( WP_REST_Request $request ) {
                global $wpdb;
                $report = array(
                        'ok'         => true,
                        'version'    => NOTION_WP_VERSION,
                        'tables'     => array(),
                        'indexes'    => 0,
                        'notifications_backlog' => 0,
                        'ai_configured' => (bool) Notion_WP_Plugin::get_setting( 'ai_endpoint' ),
                        'databases'  => count( Notion_WP_Post_Types::all_databases() ),
                );

                foreach ( Notion_WP_Install::table_keys() as $key ) {
                        $table  = $wpdb->prefix . $key;
                        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
                        $report['tables'][ $table ] = $exists;
                        if ( ! $exists ) {
                                $report['ok'] = false;
                        }
                }

                $report['indexes'] = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Notion_WP_Install::table( 'nwp_index' ) );
                $report['notifications_backlog'] = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Notion_WP_Install::table( 'nwp_notifications' ) . ' WHERE is_read = 0' );

                return $this->respond( $report );
        }

	/**
	 * 数据库 PDF 预览（二进制响应）。
	 *
	 * @param WP_REST_Request $request 请求.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview_pdf( $request ) {
		$database_id = (int) $request['id'];
		if ( ! get_post( $database_id ) ) {
			return $this->error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$pdf = Notion_WP_PDF::create();
		$pdf->render_database( $database_id );
		$binary = $pdf->output();
		$response = new WP_REST_Response( $binary );
		$response->header( 'Content-Type', 'application/pdf' );
		$response->header( 'Content-Disposition', 'inline; filename="database-' . $database_id . '.pdf"' );
		return $response;
	}
}
