<?php
/**
 * 后台界面：菜单、首页总览、建库向导、库详情（视图/属性管理）、设置、
 * 经典编辑器属性元框、列表自定义列（文档 §6.3 / §6.6 / §6.7 / 附录 B）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Admin {

        /**
         * 挂载钩子。
         */
        public function register() {
                add_action( 'admin_menu', array( $this, 'admin_menu' ) );
                add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
                add_action( 'admin_post_nwp_create_database', array( $this, 'handle_create_database' ) );
                add_action( 'admin_post_nwp_update_settings', array( $this, 'handle_update_settings' ) );
                add_action( 'admin_post_nwp_view_action', array( $this, 'handle_view_action' ) );
                add_action( 'admin_post_nwp_property_action', array( $this, 'handle_property_action' ) );
                add_action( 'admin_post_nwp_database_action', array( $this, 'handle_database_action' ) );
                add_action( 'admin_post_nwp_export_pdf', array( $this, 'handle_export_pdf' ) );
                add_action( 'admin_post_nwp_update_features', array( $this, 'handle_update_features' ) );
                add_action( 'admin_post_nwp_import_docx', array( $this, 'handle_import_docx' ) );
                add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
                add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
                add_action( 'save_post', array( $this, 'save_page_tools_meta_box' ), 10, 2 );
                add_filter( 'manage_nwp_database_posts_columns', array( $this, 'database_columns' ) );
                add_action( 'manage_nwp_database_posts_custom_column', array( $this, 'database_column_content' ), 10, 2 );
                add_action( 'admin_bar_menu', array( $this, 'admin_bar_quick_create' ), 80 );
        }

        /**
         * 后台菜单。
         */
        public function admin_menu() {
                add_menu_page(
                        __( 'Notion WP', 'notion-wp' ),
                        __( 'Notion WP', 'notion-wp' ),
                        'nwp_view_databases',
                        'notion-wp',
                        array( $this, 'render_home_page' ),
                        'dashicons-database',
                        30
                );
                add_submenu_page( 'notion-wp', __( '首页', 'notion-wp' ), __( '首页', 'notion-wp' ), 'nwp_view_databases', 'notion-wp', array( $this, 'render_home_page' ) );
                add_submenu_page( 'notion-wp', __( '新建数据库', 'notion-wp' ), __( '新建数据库', 'notion-wp' ), 'nwp_manage_databases', 'notion-wp-new', array( $this, 'render_wizard_page' ) );
                add_submenu_page( 'notion-wp', __( '数据库详情', 'notion-wp' ), __( '数据库详情', 'notion-wp' ), 'nwp_view_database', 'notion-wp-database', array( $this, 'render_database_page' ) );
                add_submenu_page( 'notion-wp', __( '通知', 'notion-wp' ), __( '通知', 'notion-wp' ), 'read', 'notion-wp-notifications', array( $this, 'render_notifications_page' ) );
                add_submenu_page( 'notion-wp', __( '上传中心', 'notion-wp' ), __( '上传中心', 'notion-wp' ), 'upload_files', 'notion-wp-uploads', array( $this, 'render_upload_page' ) );
                add_submenu_page( 'notion-wp', __( '设置', 'notion-wp' ), __( '设置', 'notion-wp' ), 'manage_options', 'notion-wp-settings', array( $this, 'render_settings_page' ) );
                add_submenu_page( 'notion-wp', __( '功能开关', 'notion-wp' ), __( '功能开关', 'notion-wp' ), 'nwp_manage_features', 'notion-wp-features', array( $this, 'render_features_page' ) );
        }

        /**
         * 后台资产（仅本插件页面）。
         */
        public function admin_assets( $hook ) {
                if ( false === strpos( (string) $hook, 'notion-wp' ) ) {
                        return;
                }
                wp_enqueue_style( 'notion-wp-admin', NOTION_WP_URL . 'assets/css/admin.css', array(), NOTION_WP_VERSION );
                wp_enqueue_script( 'notion-wp-admin', NOTION_WP_URL . 'assets/js/admin.js', array(), NOTION_WP_VERSION, true );
                // 分片上传器（上传中心 + 有上传入口的页面；规格 §17 前端）。
                wp_enqueue_script( 'notion-wp-uploader', NOTION_WP_URL . 'assets/js/chunked-uploader.js', array(), NOTION_WP_VERSION, true );
                wp_localize_script(
                        'notion-wp-admin',
                        'NWP_ADMIN',
                        array(
                                'restUrl' => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                'nonce'   => wp_create_nonce( 'wp_rest' ),
                                'upload'  => array(
                                        'enabled'     => (bool) nwp_feature_enabled( 'media.chunkedUpload' ),
                                        'dedup'       => (bool) nwp_feature_enabled( 'media.dedup' ),
                                        'chunkSize'   => (int) Notion_WP_Upload_Sessions::chunk_size(),
                                        'concurrency' => (int) Notion_WP_Upload_Sessions::concurrency(),
                                        'maxSize'     => (int) Notion_WP_Upload_Sessions::max_file_size(),
                                        'quota'       => array(
                                                'enabled' => (bool) Notion_WP_Upload_Sessions::quota_enabled(),
                                                'used'    => (int) Notion_WP_Upload_Sessions::user_quota_usage( get_current_user_id() ),
                                                'limit'   => (int) Notion_WP_Upload_Sessions::user_quota_limit( get_current_user_id() ),
                                        ),
                                ),
                        )
                );

                // 2.1：实时通道（WebSocket 优先，REST 自动降级）——有配置才连接，否则纯轮询。
                wp_register_script( 'notion-wp-live', NOTION_WP_URL . 'assets/js/live.js', array(), NOTION_WP_VERSION, true );
                wp_localize_script(
                        'notion-wp-live',
                        'NWP_LIVE_CFG',
                        array(
                                'wsUrl'        => (string) apply_filters( 'nwp_live_ws_url', Notion_WP_Plugin::get_setting( 'live_ws_url' ) ),
                                'restUrl'      => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                'nonce'        => wp_create_nonce( 'wp_rest' ),
                                'pollInterval' => 30,
                        )
                );
                wp_enqueue_script( 'notion-wp-live' );
        }

        /* ---------------------------------------------------------------------
         * 首页总览
         * ------------------------------------------------------------------ */

        /**
         * 首页：快捷新建、最近访问（最近编辑）、健康摘要（§F7 发布二十问 1、2）。
         */
        public function render_home_page() {
                $databases = Notion_WP_Post_Types::all_databases();
                $unread    = Notion_WP_Notifications::unread_count( get_current_user_id() );
                ?>
                <div class="wrap nwp-admin">
                        <h1><?php esc_html_e( 'Notion WP', 'notion-wp' ); ?></h1>
                        <p class="nwp-admin-lead"><?php esc_html_e( '给文章和页面加属性，用多种视图查看，在编辑器里两下完成链接、建库、建文章。', 'notion-wp' ); ?></p>

                        <p class="nwp-admin-actions">
                                <?php if ( current_user_can( 'nwp_manage_databases' ) ) : ?>
                                        <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-new' ) ); ?>"><?php esc_html_e( '创建数据库', 'notion-wp' ); ?></a>
                                <?php endif; ?>
                                <button type="button" class="button" data-nwp-quick-create><?php esc_html_e( '快速新建', 'notion-wp' ); ?></button>
                                <?php if ( $unread > 0 ) : ?>
                                        <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-notifications' ) ); ?>"><?php esc_html_e( '通知', 'notion-wp' ); ?> <span class="nwp-badge"><?php echo (int) $unread; ?></span></a>
                                <?php endif; ?>
                        </p>

                        <h2><?php esc_html_e( '数据库', 'notion-wp' ); ?></h2>
                        <?php if ( empty( $databases ) ) : ?>
                                <div class="nwp-empty-card">
                                        <p><?php esc_html_e( '还没有数据库。创建一个，用来管理项目、任务或客户。', 'notion-wp' ); ?></p>
                                        <?php if ( current_user_can( 'nwp_manage_databases' ) ) : ?>
                                                <a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-new' ) ); ?>"><?php esc_html_e( '创建第一个数据库', 'notion-wp' ); ?></a>
                                        <?php endif; ?>
                                </div>
                        <?php else : ?>
                                <div class="nwp-db-grid">
                                        <?php foreach ( $databases as $database ) : ?>
                                                <a class="nwp-db-card" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-database&id=' . $database['id'] ) ); ?>">
                                                        <span class="nwp-db-card-icon" aria-hidden="true"><?php echo esc_html( $database['icon'] ); ?></span>
                                                        <span class="nwp-db-card-title"><?php echo esc_html( $database['title'] ); ?></span>
                                                        <span class="nwp-db-card-meta">
                                                                <?php
                                                                /* translators: %s: 行数 */
                                                                echo esc_html( sprintf( _n( '%s 条内容', '%s 条内容', $database['entries'], 'notion-wp' ), number_format_i18n( $database['entries'] ) ) );
                                                                ?>
                                                                · <?php echo esc_html( $database['type_label'] ); ?>
                                                                <?php if ( 'private' === $database['status'] ) : ?>
                                                                        · 🔒<?php endif; ?>
                                                        </span>
                                                        <?php if ( current_user_can( 'nwp_view_entries' ) ) : ?>
                                                                <span class="nwp-db-card-open" href="#"><?php esc_html_e( '打开', 'notion-wp' ); ?></span>
                                                        <?php endif; ?>
                                                </a>
                                        <?php endforeach; ?>
                                </div>
                        <?php endif; ?>

                        <h2><?php esc_html_e( '最近编辑', 'notion-wp' ); ?></h2>
                        <?php
                        $recent = get_posts(
                                array(
                                        'post_type'      => array_merge( array( 'post', 'page' ), array_keys( Notion_WP_Post_Types::managed_post_types() ) ),
                                        'post_status'    => 'any',
                                        'posts_per_page' => 8,
                                        'orderby'        => 'modified',
                                        'order'          => 'DESC',
                                )
                        );
                        ?>
                        <?php if ( $recent ) : ?>
                                <table class="widefat striped">
                                        <thead><tr><th><?php esc_html_e( '标题', 'notion-wp' ); ?></th><th><?php esc_html_e( '类型', 'notion-wp' ); ?></th><th><?php esc_html_e( '最后编辑', 'notion-wp' ); ?></th></tr></thead>
                                        <tbody>
                                                <?php foreach ( $recent as $post ) : ?>
                                                        <tr>
                                                                <td><a href="<?php echo esc_url( get_edit_post_link( $post->ID ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a></td>
                                                                <td><?php echo esc_html( get_post_type_object( $post->post_type )->labels->singular_name ); ?></td>
                                                                <td><?php echo esc_html( Notion_WP_Properties::format_date_display( $post->post_modified, true ) ); ?></td>
                                                        </tr>
                                                <?php endforeach; ?>
                                        </tbody>
                                </table>
                        <?php else : ?>
                                <p><?php esc_html_e( '还没有内容。', 'notion-wp' ); ?></p>
                        <?php endif; ?>

                        <?php if ( current_user_can( 'manage_options' ) ) : ?>
                                <p class="nwp-admin-health">
                                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-settings' ) ); ?>"><?php esc_html_e( '设置', 'notion-wp' ); ?></a> ·
                                        <a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( '站点健康', 'notion-wp' ); ?></a>
                                </p>
                        <?php endif; ?>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 建库向导（三步可跳过，§6.7）
         * ------------------------------------------------------------------ */

        /**
         * 向导页。
         */
        public function render_wizard_page() {
                $library = Notion_WP_Templates::library();
                $existing_types = array();
                foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
                        if ( in_array( $type->name, array( 'attachment', 'nwp_database' ), true ) ) {
                                continue;
                        }
                        $existing_types[ $type->name ] = $type->labels->singular_name;
                }
                ?>
                <div class="wrap nwp-admin">
                        <h1><?php esc_html_e( '新建数据库', 'notion-wp' ); ?></h1>
                        <p class="nwp-admin-lead"><?php esc_html_e( '三步完成：选用途 → 命名 → 属性与视图。任何一步都可以直接点"创建"用默认值。', 'notion-wp' ); ?></p>

                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-wizard">
                                <input type="hidden" name="action" value="nwp_create_database" />
                                <?php wp_nonce_field( 'nwp_create_database' ); ?>

                                <section class="nwp-wizard-step">
                                        <h2><?php esc_html_e( '第一步：选择用途', 'notion-wp' ); ?></h2>
                                        <div class="nwp-template-grid">
                                                <?php foreach ( $library as $template ) : ?>
                                                        <label class="nwp-template-card">
                                                                <input type="radio" name="template" value="<?php echo esc_attr( $template['slug'] ); ?>" <?php checked( 'blank', $template['slug'] ); ?> />
                                                                <span class="nwp-template-icon" aria-hidden="true"><?php echo esc_html( $template['icon'] ); ?></span>
                                                                <strong><?php echo esc_html( $template['name'] ); ?></strong>
                                                                <span class="nwp-template-desc"><?php echo esc_html( $template['description'] ); ?></span>
                                                        </label>
                                                <?php endforeach; ?>
                                        </div>
                                </section>

                                <section class="nwp-wizard-step">
                                        <h2><?php esc_html_e( '第二步：命名与位置', 'notion-wp' ); ?></h2>
                                        <table class="form-table">
                                                <tr>
                                                        <th><label for="nwp-db-name"><?php esc_html_e( '数据库名称', 'notion-wp' ); ?> <span aria-hidden="true">*</span></label></th>
                                                        <td><input type="text" id="nwp-db-name" name="name" required maxlength="100" /></td>
                                                </tr>
                                                <tr>
                                                        <th><label for="nwp-db-slug"><?php esc_html_e( '类型标识', 'notion-wp' ); ?></label></th>
                                                        <td>
                                                                <code>nwp_</code><input type="text" id="nwp-db-slug" name="slug" pattern="[a-z0-9_]+" maxlength="15" />
                                                                <p class="description"><?php esc_html_e( '仅小写字母、数字、下划线；留空则由名称生成。', 'notion-wp' ); ?></p>
                                                        </td>
                                                </tr>
                                                <tr>
                                                        <th><label for="nwp-db-icon"><?php esc_html_e( '图标', 'notion-wp' ); ?></label></th>
                                                        <td><input type="text" id="nwp-db-icon" name="icon" value="📊" maxlength="8" class="nwp-small-input" /></td>
                                                </tr>
                                                <tr>
                                                        <th><?php esc_html_e( '复用现有类型', 'notion-wp' ); ?></th>
                                                        <td>
                                                                <select name="reuse_post_type" id="nwp-db-reuse">
                                                                        <option value=""><?php esc_html_e( '不复用（新建内容类型）', 'notion-wp' ); ?></option>
                                                                        <?php foreach ( $existing_types as $type_name => $type_label ) : ?>
                                                                                <option value="<?php echo esc_attr( $type_name ); ?>"><?php echo esc_html( $type_label ); ?></option>
                                                                        <?php endforeach; ?>
                                                                </select>
                                                                <p class="description"><?php esc_html_e( '例如复用"文章"，给现有文章加属性与视图。', 'notion-wp' ); ?></p>
                                                        </td>
                                                </tr>
                                                <tr>
                                                        <th><?php esc_html_e( '可见性', 'notion-wp' ); ?></th>
                                                        <td>
                                                                <label><input type="radio" name="visibility" value="private" checked /> <?php esc_html_e( '私密（仅登录成员可见）', 'notion-wp' ); ?></label><br />
                                                                <label><input type="radio" name="visibility" value="publish" /> <?php esc_html_e( '公开（任何人可访问数据库页面）', 'notion-wp' ); ?></label>
                                                        </td>
                                                </tr>
                                                <tr>
                                                        <th><?php esc_html_e( '示例数据', 'notion-wp' ); ?></th>
                                                        <td><label><input type="checkbox" name="sample_data" value="1" /> <?php esc_html_e( '创建几条示例内容（之后可删除）', 'notion-wp' ); ?></label></td>
                                                </tr>
                                        </table>
                                </section>

                                <section class="nwp-wizard-step">
                                        <h2><?php esc_html_e( '第三步：属性与视图', 'notion-wp' ); ?></h2>
                                        <p class="description"><?php esc_html_e( '按所选模板自动创建属性与推荐视图；创建后可在数据库详情页随时调整。', 'notion-wp' ); ?></p>
                                </section>

                                <p class="nwp-wizard-submit">
                                        <button type="submit" class="button button-primary button-hero"><?php esc_html_e( '创建数据库', 'notion-wp' ); ?></button>
                                        <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp' ) ); ?>"><?php esc_html_e( '取消', 'notion-wp' ); ?></a>
                                </p>
                        </form>
                </div>
                <?php
        }

        /**
         * 处理建库表单（失败回滚干净，不留半套）。
         */
        public function handle_create_database() {
                if ( ! current_user_can( 'nwp_manage_databases' ) ) {
                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }
                check_admin_referer( 'nwp_create_database' );

                $reuse = isset( $_POST['reuse_post_type'] ) ? sanitize_key( wp_unslash( $_POST['reuse_post_type'] ) ) : '';

                $result = Notion_WP_Post_Types::create_database(
                        array(
                                'name'        => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
                                'slug'        => isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '',
                                'post_type'   => $reuse ?: null,
                                'template'    => isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : 'blank',
                                'icon'        => isset( $_POST['icon'] ) ? sanitize_text_field( wp_unslash( $_POST['icon'] ) ) : '📊',
                                'visibility'  => isset( $_POST['visibility'] ) ? sanitize_key( wp_unslash( $_POST['visibility'] ) ) : 'private',
                                'sample_data' => ! empty( $_POST['sample_data'] ),
                                'author'      => get_current_user_id(),
                        )
                );

                if ( is_wp_error( $result ) ) {
                        wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 422, 'back_link' => true ) );
                }

                wp_safe_redirect( $result['admin_url'] . '&nwp_created=1' );
                exit;
        }

        /* ---------------------------------------------------------------------
         * 数据库详情页：视图管理 + 属性管理 + 导入导出 + 分享
         * ------------------------------------------------------------------ */

        /**
         * 库详情页。
         */
        public function render_database_page() {
                $database_id = isset( $_GET['id'] ) ? (int) wp_unslash( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $database    = get_post( $database_id );

                if ( ! $database || 'nwp_database' !== $database->post_type ) {
                        wp_die( __( '数据库不存在。', 'notion-wp' ), '', array( 'response' => 404 ) );
                }

                $post_type = Notion_WP_Post_Types::database_post_type( $database_id );
                $registry  = Notion_WP_Properties::registry( $database_id );
                $views     = Notion_WP_Views::for_database( $database_id );
                $type_obj  = get_post_type_object( $post_type );
                $can_schema = current_user_can( 'nwp_manage_schema' );
                $can_views = current_user_can( 'nwp_manage_views' );
                $created   = isset( $_GET['nwp_created'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                ?>
                <div class="wrap nwp-admin">
                        <?php if ( $created ) : ?>
                                <div class="notice notice-success"><p><?php esc_html_e( '数据库创建成功。', 'notion-wp' ); ?></p></div>
                        <?php endif; ?>

                        <h1>
                                <span aria-hidden="true"><?php echo esc_html( get_post_meta( $database_id, '_nwp_icon', true ) ?: '📊' ); ?></span>
                                <?php echo esc_html( $database->post_title ); ?>
                                <a class="page-title-action" href="<?php echo esc_url( get_permalink( $database_id ) ); ?>" target="_blank"><?php esc_html_e( '查看', 'notion-wp' ); ?></a>
                                <?php if ( $type_obj ) : ?>
                                        <a class="page-title-action" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $post_type ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: 类型名 */ __( '管理全部%s', 'notion-wp' ), $type_obj->labels->singular_name ) ); ?></a>
                                <?php endif; ?>
                        </h1>

                        <div class="nwp-db-meta">
                                <?php esc_html_e( '内容类型：', 'notion-wp' ); ?><code><?php echo esc_html( $post_type ); ?></code>
                                · <?php echo 'publish' === $database->post_status ? esc_html__( '公开', 'notion-wp' ) : esc_html__( '私密', 'notion-wp' ); ?>
                                <?php if ( $can_schema ) : ?>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-inline-form">
                                                <input type="hidden" name="action" value="nwp_database_action" />
                                                <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                <input type="hidden" name="do" value="toggle_visibility" />
                                                <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                <button type="submit" class="button button-small"><?php echo 'publish' === $database->post_status ? esc_html__( '转为私密', 'notion-wp' ) : esc_html__( '转为公开', 'notion-wp' ); ?></button>
                                        </form>
                                <?php endif; ?>
                        </div>

                        <div class="nwp-columns">
                                <div class="nwp-column-main">
                                        <h2><?php esc_html_e( '数据', 'notion-wp' ); ?></h2>
                                        <p class="description"><?php esc_html_e( '直接在这里搜索、筛选、排序与行内编辑，不需要跳转页面；修改即时保存。', 'notion-wp' ); ?></p>
                                        <div id="nwp-db-table-root" class="nwp-db-table-root" data-nwp-database="<?php echo (int) $database_id; ?>"></div>

                                        <h2><?php esc_html_e( '视图', 'notion-wp' ); ?></h2>
                                        <table class="widefat striped">
                                                <thead><tr><th><?php esc_html_e( '名称', 'notion-wp' ); ?></th><th><?php esc_html_e( '类型', 'notion-wp' ); ?></th><th><?php esc_html_e( '默认', 'notion-wp' ); ?></th><th><?php esc_html_e( '操作', 'notion-wp' ); ?></th></tr></thead>
                                                <tbody>
                                                        <?php foreach ( $views as $view ) : ?>
                                                                <tr>
                                                                        <td><strong><?php echo esc_html( $view['name'] ); ?></strong></td>
                                                                        <td><?php echo esc_html( Notion_WP_Views::types()[ $view['type'] ] ); ?></td>
                                                                        <td><?php echo $view['is_default'] ? '⭐' : ''; ?></td>
                                                                        <td class="nwp-row-actions">
                                                                                <?php if ( $can_views ) : ?>
                                                                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-inline-form">
                                                                                                <input type="hidden" name="action" value="nwp_view_action" />
                                                                                                <input type="hidden" name="view_id" value="<?php echo (int) $view['id']; ?>" />
                                                                                                <?php wp_nonce_field( 'nwp_view_action_' . $view['id'] ); ?>
                                                                                                <?php if ( ! $view['is_default'] ) : ?>
                                                                                                        <button type="submit" name="do" value="set_default" class="button button-small"><?php esc_html_e( '设为默认', 'notion-wp' ); ?></button>
                                                                                                        <button type="submit" name="do" value="duplicate" class="button button-small"><?php esc_html_e( '复制', 'notion-wp' ); ?></button>
                                                                                                <?php endif; ?>
                                                                                                <?php if ( count( $views ) > 1 ) : ?>
                                                                                                        <button type="submit" name="do" value="delete" class="button button-small nwp-danger" onclick="return confirm('<?php echo esc_js( __( '确定删除这个视图？', 'notion-wp' ) ); ?>');"><?php esc_html_e( '删除', 'notion-wp' ); ?></button>
                                                                                                <?php endif; ?>
                                                                                        </form>
                                                                                <?php endif; ?>
                                                                        </td>
                                                                </tr>
                                                        <?php endforeach; ?>
                                                </tbody>
                                        </table>

                                        <?php if ( $can_views ) : ?>
                                                <h3><?php esc_html_e( '新建视图', 'notion-wp' ); ?></h3>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-inline-form">
                                                        <input type="hidden" name="action" value="nwp_view_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <?php wp_nonce_field( 'nwp_view_action_new_' . $database_id ); ?>
                                                        <input type="text" name="name" placeholder="<?php esc_attr_e( '视图名称', 'notion-wp' ); ?>" required />
                                                        <select name="type">
                                                                <?php foreach ( Notion_WP_Views::types() as $type_key => $type_label ) : ?>
                                                                        <option value="<?php echo esc_attr( $type_key ); ?>"><?php echo esc_html( $type_label ); ?></option>
                                                                <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" name="do" value="create" class="button button-primary"><?php esc_html_e( '创建视图', 'notion-wp' ); ?></button>
                                                </form>
                                        <?php endif; ?>
                                </div>

                                <div class="nwp-column-side">
                                        <h2><?php esc_html_e( '属性', 'notion-wp' ); ?></h2>
                                        <table class="widefat striped">
                                                <thead><tr><th><?php esc_html_e( '名称', 'notion-wp' ); ?></th><th><?php esc_html_e( '类型', 'notion-wp' ); ?></th><th><?php esc_html_e( '操作', 'notion-wp' ); ?></th></tr></thead>
                                                <tbody>
                                                        <?php foreach ( $registry as $key => $prop ) : ?>
                                                                <tr>
                                                                        <td><strong><?php echo esc_html( $prop['label'] ); ?></strong><br /><code class="nwp-small-code"><?php echo esc_html( $key ); ?></code></td>
                                                                        <td><?php echo esc_html( Notion_WP_Properties::types()[ $prop['type'] ]['label'] ); ?></td>
                                                                        <td>
                                                                                <?php if ( $can_schema && 'title' !== $key ) : ?>
                                                                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-inline-form" onsubmit="return confirm('<?php echo esc_js( sprintf( /* translators: %s: 属性名 */ __( '将删除“%s”属性及所有行的值。建议先导出备份。', 'notion-wp' ), $prop['label'] ) ); ?>');">
                                                                                                <input type="hidden" name="action" value="nwp_property_action" />
                                                                                                <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                                                                <input type="hidden" name="property_key" value="<?php echo esc_attr( $key ); ?>" />
                                                                                                <?php wp_nonce_field( 'nwp_property_action_' . $database_id ); ?>
                                                                                                <button type="submit" name="do" value="delete" class="button button-small nwp-danger"><?php esc_html_e( '删除', 'notion-wp' ); ?></button>
                                                                                        </form>
                                                                                <?php endif; ?>
                                                                        </td>
                                                                </tr>
                                                        <?php endforeach; ?>
                                                </tbody>
                                        </table>

                                        <?php if ( $can_schema ) : ?>
                                                <h3><?php esc_html_e( '添加属性', 'notion-wp' ); ?></h3>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                                        <input type="hidden" name="action" value="nwp_property_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <?php wp_nonce_field( 'nwp_property_action_' . $database_id ); ?>
                                                        <p>
                                                                <input type="text" name="label" placeholder="<?php esc_attr_e( '属性名称，如"状态"', 'notion-wp' ); ?>" required />
                                                                <select name="type">
                                                                        <?php foreach ( Notion_WP_Properties::types() as $type_key => $type_spec ) : ?>
                                                                                <?php if ( in_array( $type_key, array( 'title', 'created_time', 'created_by', 'last_edited_time', 'last_edited_by' ), true ) ) { continue; } ?>
                                                                                <option value="<?php echo esc_attr( $type_key ); ?>"><?php echo esc_html( $type_spec['label'] ); ?></option>
                                                                        <?php endforeach; ?>
                                                                </select>
                                                        </p>
                                                        <p><input type="text" name="options" placeholder="<?php esc_attr_e( '选项（仅单选/多选/状态，用逗号分隔）', 'notion-wp' ); ?>" /></p>
                                                        <p><input type="text" name="expression" placeholder="<?php esc_attr_e( '公式（仅公式类型，如 if(prop("进度") >= 100, "完成", "进行中")）', 'notion-wp' ); ?>" /></p>
                                                        <button type="submit" name="do" value="create" class="button button-primary"><?php esc_html_e( '添加属性', 'notion-wp' ); ?></button>
                                                </form>
                                        <?php endif; ?>

                                        <h2><?php esc_html_e( '导入与导出', 'notion-wp' ); ?></h2>
                                        <?php if ( current_user_can( 'nwp_import' ) ) : ?>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
                                                        <input type="hidden" name="action" value="nwp_database_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <input type="hidden" name="do" value="import" />
                                                        <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                        <p><input type="file" name="import_file" accept=".csv,.tsv,.md,.json,.html,.docx,.xlsx,.ods,.xml,.opml,.txt" required /></p>
                                                        <p><label><input type="checkbox" name="dry_run" value="1" checked /> <?php esc_html_e( '先预览（不写入）', 'notion-wp' ); ?></label></p>
                                                        <button type="submit" class="button"><?php esc_html_e( '导入 CSV / Markdown / JSON', 'notion-wp' ); ?></button>
                                                </form>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin-top:8px;">
                                                        <input type="hidden" name="action" value="nwp_import_docx" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <?php wp_nonce_field( 'nwp_import_docx' ); ?>
                                                        <p><input type="file" name="docx" accept=".docx" required /></p>
                                                        <p class="description"><?php esc_html_e( 'Word / WPS 导出的 .docx：标题、列表、表格、图片会转成区块，保存为草稿。', 'notion-wp' ); ?></p>
                                                        <button type="submit" class="button"><?php esc_html_e( '导入 Word 文档', 'notion-wp' ); ?></button>
                                                </form>
                                        <?php endif; ?>
                                        <?php if ( isset( $_GET['nwp_docx'] ) ) : ?>
                                                <div class="notice notice-success inline"><p><?php esc_html_e( 'DOCX 已导入为草稿（图片在媒体库）。', 'notion-wp' ); ?></p></div>
                                        <?php endif; ?>
                                        <?php if ( current_user_can( 'nwp_export' ) ) : ?>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                                        <input type="hidden" name="action" value="nwp_database_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <input type="hidden" name="do" value="export" />
                                                        <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                        <select name="format">
                                                                <option value="csv">CSV</option>
                                                                <option value="markdown">Markdown</option>
                                                                <option value="json">JSON（备份）</option>
                                                                <option value="pdf">PDF（含中文字体）</option>
                                                        </select>
                                                        <button type="submit" class="button"><?php esc_html_e( '导出', 'notion-wp' ); ?></button>
                                                </form>
                                        <?php endif; ?>

                                        <?php if ( current_user_can( 'nwp_share' ) ) : ?>
                                                <h2><?php esc_html_e( '分享', 'notion-wp' ); ?></h2>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                                        <input type="hidden" name="action" value="nwp_database_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                        <select name="expires_days">
                                                                <option value="7"><?php esc_html_e( '7 天有效', 'notion-wp' ); ?></option>
                                                                <option value="30"><?php esc_html_e( '30 天有效', 'notion-wp' ); ?></option>
                                                                <option value="0"><?php esc_html_e( '长期有效', 'notion-wp' ); ?></option>
                                                        </select>
                                                        <button type="submit" name="do" value="share" class="button"><?php esc_html_e( '生成只读分享链接', 'notion-wp' ); ?></button>
                                                        <button type="submit" name="do" value="revoke_share" class="button nwp-danger" onclick="return confirm('<?php echo esc_js( __( '撤销全部分享链接？', 'notion-wp' ) ); ?>');"><?php esc_html_e( '撤销全部', 'notion-wp' ); ?></button>
                                                </form>
                                                <?php $share_notice = get_post_meta( $database_id, '_nwp_last_share_url', true ); ?>
                                                <?php if ( $share_notice ) : ?>
                                                        <p><input type="text" readonly class="large-text" value="<?php echo esc_attr( $share_notice ); ?>" onclick="this.select();" /></p>
                                                <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ( current_user_can( 'nwp_manage_database' ) || Notion_WP_Members::can_manage( $database_id ) ) : ?>
                                                <h2><?php esc_html_e( '成员与权限', 'notion-wp' ); ?></h2>
                                                <p class="description"><?php esc_html_e( '所有者可改结构；编辑者可写行；评论者只读 + 评论；查看者只读。', 'notion-wp' ); ?></p>
                                                <table class="widefat striped">
                                                        <thead><tr><th><?php esc_html_e( '用户', 'notion-wp' ); ?></th><th><?php esc_html_e( '角色', 'notion-wp' ); ?></th><th><?php esc_html_e( '加入时间', 'notion-wp' ); ?></th><th><?php esc_html_e( '操作', 'notion-wp' ); ?></th></tr></thead>
                                                        <tbody>
                                                        <?php foreach ( Notion_WP_Members::all( $database_id ) as $member ) : $member_user = get_userdata( (int) $member['user_id'] ); if ( ! $member_user ) { continue; } ?>
                                                                <tr>
                                                                        <td><?php echo esc_html( $member_user->display_name ); ?> <code><?php echo esc_html( $member_user->user_login ); ?></code></td>
                                                                        <td><?php echo esc_html( Notion_WP_Members::roles()[ $member['role'] ] ?? $member['role'] ); ?></td>
                                                                        <td><?php echo esc_html( $member['created_at'] ); ?></td>
                                                                        <td>
                                                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
                                                                                        <input type="hidden" name="action" value="nwp_database_action" />
                                                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                                                        <input type="hidden" name="do" value="member_remove" />
                                                                                        <input type="hidden" name="user_id" value="<?php echo (int) $member['user_id']; ?>" />
                                                                                        <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                                                        <button class="button-link-delete" type="submit"><?php esc_html_e( '移除', 'notion-wp' ); ?></button>
                                                                                </form>
                                                                        </td>
                                                                </tr>
                                                        <?php endforeach; ?>
                                                        </tbody>
                                                </table>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-member-add">
                                                        <input type="hidden" name="action" value="nwp_database_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <input type="hidden" name="do" value="member_add" />
                                                        <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                        <select name="user_id">
                                                                <?php foreach ( get_users( array( 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) : ?>
                                                                        <option value="<?php echo (int) $u->ID; ?>"><?php echo esc_html( $u->display_name ); ?></option>
                                                                <?php endforeach; ?>
                                                        </select>
                                                        <select name="role">
                                                                <?php foreach ( Notion_WP_Members::roles() as $role_key => $role_label ) : ?>
                                                                        <option value="<?php echo esc_attr( $role_key ); ?>"><?php echo esc_html( $role_label ); ?></option>
                                                                <?php endforeach; ?>
                                                        </select>
                                                        <button class="button" type="submit"><?php esc_html_e( '添加成员', 'notion-wp' ); ?></button>
                                                </form>

                                                <h3><?php esc_html_e( '字段级权限', 'notion-wp' ); ?></h3>
                                                <p class="description"><?php esc_html_e( '不选 = 所有人可读/写；选择角色后，无权字段在 REST、列表、导出中直接消失。', 'notion-wp' ); ?></p>
                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                                        <input type="hidden" name="action" value="nwp_database_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <input type="hidden" name="do" value="field_permissions" />
                                                        <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                        <table class="widefat striped">
                                                                <thead><tr><th><?php esc_html_e( '属性', 'notion-wp' ); ?></th><th><?php esc_html_e( '可读角色', 'notion-wp' ); ?></th><th><?php esc_html_e( '可写角色', 'notion-wp' ); ?></th></tr></thead>
                                                                <tbody>
                                                                <?php
                                                                $all_roles = wp_roles()->roles;
                                                                foreach ( Notion_WP_Properties::registry( $database_id ) as $key => $prop ) :
                                                                        $read_roles  = Notion_WP_Field_Permissions::roles( $prop, 'read' );
                                                                        $write_roles = Notion_WP_Field_Permissions::roles( $prop, 'write' );
                                                                        ?>
                                                                        <tr>
                                                                                <td><code><?php echo esc_html( $key ); ?></code><br /><small><?php echo esc_html( $prop['label'] ); ?></small></td>
                                                                                <td>
                                                                                        <?php foreach ( $all_roles as $role_name => $role_data ) : ?>
                                                                                                <label style="display:block;"><input type="checkbox" name="rules[<?php echo esc_attr( $key ); ?>][read_roles][]" value="<?php echo esc_attr( $role_name ); ?>" <?php checked( in_array( $role_name, $read_roles, true ) ); ?> /> <?php echo esc_html( $role_data['name'] ); ?></label>
                                                                                        <?php endforeach; ?>
                                                                                </td>
                                                                                <td>
                                                                                        <?php foreach ( $all_roles as $role_name => $role_data ) : ?>
                                                                                                <label style="display:block;"><input type="checkbox" name="rules[<?php echo esc_attr( $key ); ?>][write_roles][]" value="<?php echo esc_attr( $role_name ); ?>" <?php checked( in_array( $role_name, $write_roles, true ) ); ?> /> <?php echo esc_html( $role_data['name'] ); ?></label>
                                                                                        <?php endforeach; ?>
                                                                                </td>
                                                                        </tr>
                                                                <?php endforeach; ?>
                                                                </tbody>
                                                        </table>
                                                        <p><button class="button button-primary" type="submit"><?php esc_html_e( '保存字段权限', 'notion-wp' ); ?></button></p>
                                                </form>

                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                                        <input type="hidden" name="action" value="nwp_database_action" />
                                                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                                                        <input type="hidden" name="do" value="set_public" />
                                                        <?php wp_nonce_field( 'nwp_database_action_' . $database_id ); ?>
                                                        <label><input type="checkbox" name="is_public" value="1" <?php checked( (int) get_post_meta( $database_id, '_nwp_public', true ), 1 ); ?> /> <?php esc_html_e( '公开只读（非成员也可查看）', 'notion-wp' ); ?></label>
                                                        <button class="button" type="submit"><?php esc_html_e( '保存可见性', 'notion-wp' ); ?></button>
                                                </form>
                                        <?php endif; ?>
                                </div>
                        </div>
                </div>
                <?php
                self::enqueue_db_table( $database_id, $registry, $views );
        }

        /**
         * 数据表格脚本与配置（2.1：后台直接浏览 / 行内编辑）。
         *
         * @param int   $database_id 数据库。
         * @param array $registry    属性注册表（将按当前用户字段权限裁剪）。
         * @param array $views       视图列表。
         */
        public static function enqueue_db_table( $database_id, $registry = null, $views = null ) {
                $database_id = (int) $database_id;
                if ( ! $database_id ) {
                        return;
                }
                $registry = null !== $registry ? $registry : Notion_WP_Properties::registry( $database_id );
                $registry = Notion_WP_Permissions::filter_registry_for_user( $registry ); // 字段级权限裁剪（§9.4）。
                $views    = null !== $views ? $views : Notion_WP_Views::for_database( $database_id );

                $default_view_id = 0;
                foreach ( $views as $view ) {
                        if ( ! empty( $view['is_default'] ) ) {
                                $default_view_id = (int) $view['id'];
                                break;
                        }
                }
                if ( ! $default_view_id && ! empty( $views ) ) {
                        $default_view_id = (int) $views[0]['id'];
                }

                $js_views = array();
                foreach ( $views as $view ) {
                        $js_views[] = array(
                                'id'   => (int) $view['id'],
                                'name' => (string) $view['name'],
                                'type' => (string) $view['type'],
                        );
                }

                $js_registry = array();
                foreach ( $registry as $key => $prop ) {
                        if ( 'title' === $key ) {
                                continue;
                        }
                        $js_registry[ $key ] = array(
                                'key'     => $key,
                                'label'   => isset( $prop['label'] ) ? $prop['label'] : $key,
                                'type'    => isset( $prop['type'] ) ? $prop['type'] : 'text',
                                'options' => isset( $prop['options'] ) ? $prop['options'] : array(),
                        );
                }

                wp_enqueue_script(
                        'notion-wp-db-table',
                        NOTION_WP_URL . 'assets/js/db-table.js',
                        array( 'wp-api-fetch', 'notion-wp-live' ),
                        NOTION_WP_VERSION,
                        true
                );
                wp_localize_script(
                        'notion-wp-db-table',
                        'NWP_DB_TABLE',
                        array(
                                'databaseId'   => $database_id,
                                'restUrl'      => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                'nonce'        => wp_create_nonce( 'wp_rest' ),
                                'views'        => $js_views,
                                'registry'     => $js_registry,
                                'defaultViewId' => $default_view_id,
                                'defaultStatus' => 'publish',
                                'perPage'      => 20,
                                'maxColumns'   => 6,
                                'canCreate'    => current_user_can( 'nwp_create_entry' ),
                                'canDelete'    => current_user_can( 'nwp_delete_entry' ),
                                'i18n'         => array(
                                        'search'        => __( '搜索…', 'notion-wp' ),
                                        'title'         => __( '标题', 'notion-wp' ),
                                        'status'        => __( '状态', 'notion-wp' ),
                                        'actions'       => __( '操作', 'notion-wp' ),
                                        'newEntry'      => __( '新建', 'notion-wp' ),
                                        'create'        => __( '创建', 'notion-wp' ),
                                        'cancel'        => __( '取消', 'notion-wp' ),
                                        'save'          => __( '保存', 'notion-wp' ),
                                        'all'           => __( '全部', 'notion-wp' ),
                                        'unset'         => __( '未设置', 'notion-wp' ),
                                        'clearFilters'  => __( '清除筛选', 'notion-wp' ),
                                        'loading'       => __( '加载中…', 'notion-wp' ),
                                        'saved'         => __( '已保存', 'notion-wp' ),
                                        'created'       => __( '已创建', 'notion-wp' ),
                                        'deleted'       => __( '已移入回收站', 'notion-wp' ),
                                        'dataChanged'   => __( '数据刚被他人更新', 'notion-wp' ),
                                        'refreshNow'    => __( '刷新', 'notion-wp' ),
                                        'liveHint'      => __( '实时通道：⚡ WebSocket 在线 / ⟳ REST 轮询（自动降级）', 'notion-wp' ),
                                        'items'         => __( '项', 'notion-wp' ),
                                        'noResults'     => __( '没有符合条件的内容。清除筛选看看全部。', 'notion-wp' ),
                                        'empty'         => __( '还没有内容，点右上角「新建」创建第一条。', 'notion-wp' ),
                                        'titlePlaceholder' => __( '输入标题，回车创建', 'notion-wp' ),
                                        'clickToEdit'   => __( '点击编辑', 'notion-wp' ),
                                        'openEditor'    => __( '编辑器', 'notion-wp' ),
                                        'view'          => __( '查看', 'notion-wp' ),
                                        'trash'         => __( '回收站', 'notion-wp' ),
                                        'noPermission'  => __( '无编辑权限', 'notion-wp' ),
                                        'userIds'       => __( '用户 ID，逗号分隔', 'notion-wp' ),
                                        'loadFailed'    => __( '加载失败，请重试。', 'notion-wp' ),
                                        'saveFailed'    => __( '保存失败，已恢复原值。', 'notion-wp' ),
                                        'createFailed'  => __( '创建失败，请重试。', 'notion-wp' ),
                                        'deleteFailed'  => __( '删除失败，请重试。', 'notion-wp' ),
                                        'confirmDelete' => __( '将删除这条内容，可在回收站恢复。', 'notion-wp' ),
                                        'published'     => __( '已发布', 'notion-wp' ),
                                        'draft'         => __( '草稿', 'notion-wp' ),
                                        'pending'       => __( '待审', 'notion-wp' ),
                                        'private'       => __( '私密', 'notion-wp' ),
                                        'scheduled'     => __( '定时', 'notion-wp' ),
                                        'trashed'       => __( '回收站', 'notion-wp' ),
                                ),
                        )
                );
        }

        /**
         * 视图操作。
         */
        public function handle_view_action() {
                $do      = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
                $view_id = isset( $_POST['view_id'] ) ? (int) wp_unslash( $_POST['view_id'] ) : 0;
                $db_id   = isset( $_POST['database_id'] ) ? (int) wp_unslash( $_POST['database_id'] ) : 0;

                if ( ! current_user_can( 'nwp_manage_views' ) ) {
                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }

                if ( $view_id ) {
                        check_admin_referer( 'nwp_view_action_' . $view_id );
                        $view = Notion_WP_Views::get( $view_id );
                        if ( ! $view ) {
                                wp_die( __( '视图不存在。', 'notion-wp' ), '', array( 'response' => 404 ) );
                        }
                        $back = admin_url( 'admin.php?page=notion-wp-database&id=' . $view['database_id'] );
                } else {
                        check_admin_referer( 'nwp_view_action_new_' . $db_id );
                        $back = admin_url( 'admin.php?page=notion-wp-database&id=' . $db_id );
                }

                switch ( $do ) {
                        case 'create':
                                Notion_WP_Views::create(
                                        $db_id,
                                        array(
                                                'name' => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
                                                'type' => isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'table',
                                        ),
                                        get_current_user_id()
                                );
                                break;
                        case 'set_default':
                                Notion_WP_Views::update( $view_id, array( 'is_default' => true ) );
                                break;
                        case 'duplicate':
                                Notion_WP_Views::duplicate( $view_id );
                                break;
                        case 'delete':
                                Notion_WP_Views::delete( $view_id );
                                break;
                }

                wp_safe_redirect( $back );
                exit;
        }

        /**
         * 属性操作。
         */
        public function handle_property_action() {
                $database_id = isset( $_POST['database_id'] ) ? (int) wp_unslash( $_POST['database_id'] ) : 0;
                $do          = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

                if ( ! current_user_can( 'nwp_manage_schema' ) ) {
                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }
                check_admin_referer( 'nwp_property_action_' . $database_id );
                $back = admin_url( 'admin.php?page=notion-wp-database&id=' . $database_id );

                if ( 'create' === $do ) {
                        $label     = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
                        $type      = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'text';
                        $options   = isset( $_POST['options'] ) ? sanitize_text_field( wp_unslash( $_POST['options'] ) ) : '';
                        $expression = isset( $_POST['expression'] ) ? trim( wp_unslash( $_POST['expression'] ) ) : ''; // 公式保留原文（回调里清洗）。

                        if ( '' !== $label ) {
                                $property = array(
                                        'label' => $label,
                                        'type'  => $type,
                                );
                                if ( '' !== $options && in_array( $type, array( 'select', 'multi_select', 'status' ), true ) ) {
                                        $property['options'] = array_filter( array_map( 'trim', explode( ',', $options ) ) );
                                }
                                if ( 'formula' === $type && '' !== $expression ) {
                                        $property['settings'] = array( 'expression' => $expression );
                                }

                                $request = new WP_REST_Request( 'POST' );
                                $request->set_param( 'label', $property['label'] );
                                $request->set_param( 'type', $property['type'] );
                                if ( isset( $property['options'] ) ) {
                                        $request->set_param( 'options', $property['options'] );
                                }
                                if ( isset( $property['settings'] ) ) {
                                        $request->set_param( 'settings', $property['settings'] );
                                }

                                $controller = new Notion_WP_REST_Databases();
                                $response   = $controller->add_property( $request );
                                if ( is_wp_error( $response ) ) {
                                        wp_die( esc_html( $response->get_error_message() ), '', array( 'response' => 422, 'back_link' => true ) );
                                }
                        }
                } elseif ( 'delete' === $do ) {
                        $key = isset( $_POST['property_key'] ) ? sanitize_key( wp_unslash( $_POST['property_key'] ) ) : '';
                        if ( $key ) {
                                $request = new WP_REST_Request( 'DELETE' );
                                $request['id']  = $database_id;
                                $request['key'] = $key;

                                $controller = new Notion_WP_REST_Databases();
                                $response   = $controller->delete_property( $request );
                                if ( is_wp_error( $response ) ) {
                                        wp_die( esc_html( $response->get_error_message() ), '', array( 'response' => 422, 'back_link' => true ) );
                                }
                        }
                }

                wp_safe_redirect( $back );
                exit;
        }

        /**
         * 库操作：导入 / 导出 / 分享 / 可见性 / 删除。
         */
        public function handle_database_action() {
                $database_id = isset( $_POST['database_id'] ) ? (int) wp_unslash( $_POST['database_id'] ) : 0;
                $do          = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

                check_admin_referer( 'nwp_database_action_' . $database_id );
                $back = admin_url( 'admin.php?page=notion-wp-database&id=' . $database_id );

                switch ( $do ) {
                        case 'import':
                                if ( ! current_user_can( 'nwp_import' ) ) {
                                        wp_die( __( '你没有权限导入。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                require_once NOTION_WP_DIR . 'includes/class-importer-all-formats.php';
                                if ( empty( $_FILES['import_file']['tmp_name'] ) ) {
                                        wp_safe_redirect( add_query_arg( 'nwp_import', 'nofile', $back ) );
                                        exit;
                                }
                                $result = Notion_WP_Importer_All_Formats::import_any(
                                        wp_unslash( $_FILES['import_file'] ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 文件路径交给导入器处理。
                                        $database_id,
                                        array(
                                                'dry_run' => ! empty( $_POST['dry_run'] ),
                                                'author'  => get_current_user_id(),
                                        )
                                );
                                if ( is_wp_error( $result ) ) {
                                        wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 422, 'back_link' => true ) );
                                }
                                /* translators: 1: 成功数 2: 失败数 */
                                $summary = sprintf( __( '导入完成：成功 %1$d 条，失败 %2$d 条。', 'notion-wp' ), $result['ok'], $result['failed'] );
                                if ( ! empty( $result['dry_run'] ) ) {
                                        $summary = sprintf( __( '预览完成：可导入 %1$d 条，有问题 %2$d 条（未写入）。', 'notion-wp' ), $result['ok'], $result['failed'] );
                                }
                                set_transient( 'nwp_import_report_' . get_current_user_id(), $result, HOUR_IN_SECONDS );
                                wp_safe_redirect( add_query_arg( 'nwp_import', $result['failed'] > 0 ? 'partial' : 'ok', $back ) . '&nwp_summary=' . rawurlencode( $summary ) );
                                exit;

                        case 'export':
                                if ( ! current_user_can( 'nwp_export' ) ) {
                                        wp_die( __( '你没有权限导出。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                $format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'csv';
                                switch ( $format ) {
                                        case 'markdown':
                                                $content = Notion_WP_Exporter::to_markdown( $database_id );
                                                $mime    = 'text/markdown';
                                                $ext     = 'md';
                                                break;
                                        case 'json':
                                                $content = Notion_WP_Exporter::to_json( $database_id );
                                                $mime    = 'application/json';
                                                $ext     = 'json';
                                                break;
                                        case 'pdf':
                                                $content = self::export_database_pdf( $database_id );
                                                $mime    = 'application/pdf';
                                                $ext     = 'pdf';
                                                break;
                                        default:
                                                $content = Notion_WP_Exporter::to_csv( $database_id );
                                                $mime    = 'text/csv';
                                                $ext     = 'csv';
                                }
                                if ( is_wp_error( $content ) ) {
                                        wp_die( esc_html( $content->get_error_message() ), '', array( 'response' => 404 ) );
                                }
                                if ( 'pdf' === $format ) {
                                        nocache_headers();
                                        header( 'Content-Type: application/pdf' );
                                        header( 'Content-Disposition: ' . Notion_WP_Files::content_disposition( get_the_title( $database_id ) . '-' . $database_id . '.pdf' ) ); // 2.1：RFC 5987 中文名。
                                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 二进制。
                                        echo $content;
                                        exit;
                                }
                                nocache_headers();
                                header( 'Content-Type: ' . $mime . '; charset=utf-8' );
                                header( 'Content-Disposition: ' . Notion_WP_Files::content_disposition( get_the_title( $database_id ) . '-' . $database_id . '.' . $ext ) );
                                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 导出内容。
                                echo $content;
                                exit;

                        case 'share':
                                if ( ! current_user_can( 'nwp_share' ) ) {
                                        wp_die( __( '你没有权限分享。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                $days     = isset( $_POST['expires_days'] ) ? (int) wp_unslash( $_POST['expires_days'] ) : 7;
                                $token    = wp_generate_password( 32, false, false );
                                $tokens   = get_post_meta( $database_id, '_nwp_share_tokens', true );
                                $tokens   = $tokens ? (array) json_decode( $tokens, true ) : array();
                                $tokens[] = array(
                                        'hash'    => wp_hash_password( $token ),
                                        'expires' => $days ? time() + $days * DAY_IN_SECONDS : 0,
                                        'scope'   => 'read',
                                        'created' => time(),
                                );
                                update_post_meta( $database_id, '_nwp_share_tokens', wp_json_encode( $tokens ) );
                                $url = add_query_arg( array( 'nwp_share' => $token ), get_permalink( $database_id ) );
                                update_post_meta( $database_id, '_nwp_last_share_url', $url );
                                wp_safe_redirect( $back . '&nwp_shared=1' );
                                exit;

                        case 'revoke_share':
                                if ( ! current_user_can( 'nwp_share' ) ) {
                                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                update_post_meta( $database_id, '_nwp_share_tokens', wp_json_encode( array() ) );
                                delete_post_meta( $database_id, '_nwp_last_share_url' );
                                wp_safe_redirect( $back . '&nwp_share_revoked=1' );
                                exit;

                        case 'toggle_visibility':
                                if ( ! current_user_can( 'nwp_manage_database' ) ) {
                                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                $database = get_post( $database_id );
                                wp_update_post(
                                        array(
                                                'ID'          => $database_id,
                                                'post_status' => 'publish' === $database->post_status ? 'private' : 'publish',
                                        )
                                );
                                wp_safe_redirect( $back );
                                exit;

                        case 'member_add':
                                if ( ! current_user_can( 'nwp_manage_database' ) && ! Notion_WP_Members::can_manage( $database_id ) ) {
                                        wp_die( __( '只有库所有者或管理员能管理成员。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                $result = Notion_WP_Members::add( $database_id, isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0, isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : 'viewer' );
                                if ( is_wp_error( $result ) ) {
                                        wp_die( esc_html( $result->get_error_message() ) );
                                }
                                wp_safe_redirect( $back . '&nwp_members=added' );
                                exit;

                        case 'member_remove':
                                if ( ! current_user_can( 'nwp_manage_database' ) && ! Notion_WP_Members::can_manage( $database_id ) ) {
                                        wp_die( __( '只有库所有者或管理员能管理成员。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                $result = Notion_WP_Members::remove( $database_id, isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0 );
                                if ( is_wp_error( $result ) ) {
                                        wp_die( esc_html( $result->get_error_message() ) );
                                }
                                wp_safe_redirect( $back . '&nwp_members=removed' );
                                exit;

                        case 'field_permissions':
                                if ( ! current_user_can( 'nwp_manage_database' ) && ! Notion_WP_Members::can_manage( $database_id ) ) {
                                        wp_die( __( '只有库所有者或管理员能改字段权限。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                $rules = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                                $raw    = get_post_meta( $database_id, '_nwp_properties', true );
                                $registry = $raw ? json_decode( $raw, true ) : array();
                                if ( is_array( $registry ) ) {
                                        foreach ( $rules as $key => $rule ) {
                                                if ( ! isset( $registry[ $key ] ) ) {
                                                        continue;
                                                }
                                                $registry[ $key ]['read_roles']  = isset( $rule['read_roles'] ) ? array_map( 'sanitize_key', (array) $rule['read_roles'] ) : array();
                                                $registry[ $key ]['write_roles'] = isset( $rule['write_roles'] ) ? array_map( 'sanitize_key', (array) $rule['write_roles'] ) : array();
                                                $registry[ $key ]['cap']         = isset( $rule['cap'] ) ? sanitize_key( (string) $rule['cap'] ) : '';
                                        }
                                        update_post_meta( $database_id, '_nwp_properties', wp_json_encode( $registry, JSON_UNESCAPED_UNICODE ) );
                                        wp_cache_delete( 'nwp_registry_' . $database_id, 'notion-wp' );
                                        Notion_WP_Permissions::audit( 'field_permissions_changed', 'database', $database_id );
                                }
                                wp_safe_redirect( $back . '&nwp_fields=saved' );
                                exit;

                        case 'set_public':
                                if ( ! current_user_can( 'nwp_manage_database' ) && ! Notion_WP_Members::can_manage( $database_id ) ) {
                                        wp_die( __( '你没有权限修改库可见性。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                update_post_meta( $database_id, '_nwp_public', ! empty( $_POST['is_public'] ) ? 1 : 0 );
                                wp_safe_redirect( $back );
                                exit;

                        case 'rebuild_index':
                                if ( ! current_user_can( 'manage_options' ) ) {
                                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                                }
                                $report = Notion_WP_Index_Table::rebuild( false, 200, 0 );
                                /* translators: %d: 重建数量 */
                                wp_die( esc_html( sprintf( __( '索引重建完成：共处理 %d 条内容。', 'notion-wp' ), $report['rebuilt'] ) ), '', array( 'response' => 200, 'back_link' => true ) );
                                exit;
                }

                wp_safe_redirect( $back );
                exit;
        }

        /* ---------------------------------------------------------------------
         * 通知页
         * ------------------------------------------------------------------ */

        public function render_notifications_page() {
                if ( ! empty( $_GET['mark_all'] ) && check_admin_referer( 'nwp_mark_all_read' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                        Notion_WP_Notifications::mark_read( get_current_user_id() );
                }
                $items = Notion_WP_Notifications::for_user( get_current_user_id(), false, 50 );
                ?>
                <div class="wrap nwp-admin">
                        <h1><?php esc_html_e( '通知', 'notion-wp' ); ?></h1>
                        <p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=notion-wp-notifications&mark_all=1' ), 'nwp_mark_all_read' ) ); ?>"><?php esc_html_e( '全部标为已读', 'notion-wp' ); ?></a></p>
                        <?php if ( empty( $items ) ) : ?>
                                <p><?php esc_html_e( '还没有通知。', 'notion-wp' ); ?></p>
                        <?php else : ?>
                                <ul class="nwp-notification-list">
                                        <?php foreach ( $items as $item ) : ?>
                                                <li class="<?php echo $item['is_read'] ? 'is-read' : 'is-unread'; ?>">
                                                        <a href="<?php echo esc_url( $item['url'] ?: '#' ); ?>">
                                                                <strong><?php echo esc_html( $item['message'] ); ?></strong>
                                                                <?php if ( $item['title'] ) : ?><span><?php echo esc_html( $item['title'] ); ?></span><?php endif; ?>
                                                                <time><?php echo esc_html( Notion_WP_Properties::format_date_display( $item['created_at'], true ) ); ?></time>
                                                        </a>
                                                </li>
                                        <?php endforeach; ?>
                                </ul>
                        <?php endif; ?>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 设置页
         * ------------------------------------------------------------------ */

        /**
         * 功能开关管理页（附录 H14/H15：分组呈现、修改人、恢复默认、锁定项）。
         */
        public function render_features_page() {
                if ( ! current_user_can( 'nwp_manage_features' ) ) {
                        wp_die( __( '你没有权限管理功能开关。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }

                $all = Notion_WP_Feature_Registry::export();
                $domains = Notion_WP_Feature_Registry::domains();
                $domain_labels = array(
                        'content'  => __( 'A · 内容与页面', 'notion-wp' ),
                        'blocks'   => __( 'B · 块系统', 'notion-wp' ),
                        'block'    => __( 'C/F · 具体区块', 'notion-wp' ),
                        'media'    => __( 'D · 媒体与文件', 'notion-wp' ),
                        'embed'    => __( 'E · 嵌入与书签', 'notion-wp' ),
                        'db'       => __( 'G · 数据库', 'notion-wp' ),
                        'view'     => __( 'H · 视图', 'notion-wp' ),
                        'prop'     => __( 'I · 属性类型', 'notion-wp' ),
                        'data'     => __( 'J · 筛选排序分组', 'notion-wp' ),
                        'formula'  => __( 'K · 公式', 'notion-wp' ),
                        'relation' => __( 'L · 关联汇总', 'notion-wp' ),
                        'editor'   => __( 'M · 编辑器', 'notion-wp' ),
                        'nav'      => __( 'N · 导航与搜索', 'notion-wp' ),
                        'collab'   => __( 'O · 协作与权限', 'notion-wp' ),
                        'template' => __( 'P · 模板', 'notion-wp' ),
                        'ai'       => __( 'Q · AI（默认关闭）', 'notion-wp' ),
                        'io'       => __( 'R · 导入导出', 'notion-wp' ),
                        'api'      => __( 'S · REST 与集成', 'notion-wp' ),
                        'perf'     => __( 'T · 性能与运维', 'notion-wp' ),
                        'compat'   => __( 'U · 生态兼容', 'notion-wp' ),
                );
                ?>
                <div class="wrap nwp-features-page">
                        <h1><?php esc_html_e( '功能开关', 'notion-wp' ); ?> <span class="nwp-features-count"><?php echo esc_html( count( $all ) ); ?></span></h1>
                        <p class="description"><?php esc_html_e( '没有任何功能是「默认开着、人人可用、关不掉」：每个开关可独立关闭，数据始终保留（关闭只关入口与写入）。安全项不可关闭。', 'notion-wp' ); ?></p>

                        <?php if ( isset( $_GET['updated'] ) ) : ?>
                                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( '开关已更新。', 'notion-wp' ); ?></p></div>
                        <?php endif; ?>

                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <input type="hidden" name="action" value="nwp_update_features" />
                                <?php wp_nonce_field( 'nwp_update_features' ); ?>
                                <?php submit_button( __( '保存全部开关', 'notion-wp' ), 'primary', 'submit', false ); ?>
                                <button type="submit" name="reset_domain" value="" class="button" id="nwp-reset-domain" onclick="return confirm('<?php echo esc_js( __( '把全部开关恢复为默认值？用户已修改的值将丢失。', 'notion-wp' ) ); ?>');"><?php esc_html_e( '恢复全部默认', 'notion-wp' ); ?></button>

                                <?php foreach ( $domains as $domain => $keys ) : ?>
                                        <div class="nwp-feature-domain card">
                                                <h2><?php echo esc_html( $domain_labels[ $domain ] ?? $domain ); ?></h2>
                                                <table class="widefat striped">
                                                        <thead><tr>
                                                                <th style="width:26%;"><?php esc_html_e( '开关', 'notion-wp' ); ?></th>
                                                                <th style="width:12%;"><?php esc_html_e( '状态', 'notion-wp' ); ?></th>
                                                                <th><?php esc_html_e( '关闭后的降级行为', 'notion-wp' ); ?></th>
                                                                <th style="width:20%;"><?php esc_html_e( '最后修改', 'notion-wp' ); ?></th>
                                                        </tr></thead>
                                                        <tbody>
                                                        <?php foreach ( $keys as $key ) : $meta = $all[ $key ]; ?>
                                                                <tr>
                                                                        <td><code><?php echo esc_html( $key ); ?></code></td>
                                                                        <td>
                                                                                <?php if ( ! empty( $meta['locked'] ) ) : ?>
                                                                                        <span class="nwp-locked">🔒 <?php esc_html_e( '强制开启', 'notion-wp' ); ?></span>
                                                                                        <input type="hidden" name="features[<?php echo esc_attr( $key ); ?>]" value="1" />
                                                                                <?php elseif ( 'int' === $meta['type'] ) : ?>
                                                                                        <input type="number" class="small-text" name="features[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $meta['value'] ); ?>" />
                                                                                        <span class="description"><?php esc_html_e( '默认', 'notion-wp' ); ?>：<?php echo (int) $meta['default']; ?></span>
                                                                                <?php else : ?>
                                                                                        <label>
                                                                                                <input type="checkbox" name="features[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( (bool) $meta['value'] ); ?> />
                                                                                                <?php echo $meta['value'] ? esc_html__( '开启', 'notion-wp' ) : '<span class="nwp-off">' . esc_html__( '已关闭', 'notion-wp' ) . '</span>'; ?>
                                                                                        </label>
                                                                                <?php endif; ?>
                                                                        </td>
                                                                        <td class="description"><?php echo esc_html( $meta['note'] ); ?></td>
                                                                        <td class="description">
                                                                                <?php
                                                                                if ( is_array( $meta['changed'] ) ) {
                                                                                        $who = get_userdata( (int) $meta['changed']['by'] );
                                                                                        printf(
                                                                                                /* translators: 1: 用户 2: 时间 3: 旧→新 */ esc_html__( '%1$s · %2$s（%3$s）', 'notion-wp' ),
                                                                                                esc_html( $who ? $who->user_login : '-' ),
                                                                                                esc_html( wp_date( 'm-d H:i', (int) $meta['changed']['at'] ) ),
                                                                                                esc_html( (string) $meta['changed']['from'] . ' → ' . (string) $meta['changed']['to'] )
                                                                                        );
                                                                                } else {
                                                                                        echo '<span class="description">—</span>';
                                                                                }
                                                                                ?>
                                                                        </td>
                                                                </tr>
                                                        <?php endforeach; ?>
                                                        </tbody>
                                                </table>
                                                <p>
                                                        <button type="submit" name="reset_domain" value="<?php echo esc_attr( $domain ); ?>" class="button button-small" onclick="return confirm('<?php echo esc_js( sprintf( /* translators: %s: 域 */ __( '把「%s」域的全部开关恢复默认？', 'notion-wp' ), $domain_labels[ $domain ] ?? $domain ) ); ?>');">
                                                                <?php esc_html_e( '恢复此域默认', 'notion-wp' ); ?>
                                                        </button>
                                                </p>
                                        </div>
                                <?php endforeach; ?>
                                <?php submit_button( __( '保存全部开关', 'notion-wp' ) ); ?>
                        </form>
                </div>
                <?php
        }

        /**
         * 保存功能开关。
         */
        public function handle_update_features() {
                if ( ! current_user_can( 'nwp_manage_features' ) ) {
                        wp_die( __( '你没有权限管理功能开关。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }
                check_admin_referer( 'nwp_update_features' );

                // 恢复默认（单域或全部）。
                if ( isset( $_POST['reset_domain'] ) && '' !== $_POST['reset_domain'] ) {
                        $domain = sanitize_key( (string) wp_unslash( $_POST['reset_domain'] ) );
                        Notion_WP_Feature_Registry::reset_domain( $domain );
                        wp_safe_redirect( admin_url( 'admin.php?page=notion-wp-features&updated=1' ) );
                        exit;
                }

                $incoming = isset( $_POST['features'] ) ? (array) wp_unslash( $_POST['features'] ) : array();
                foreach ( Notion_WP_Feature_Registry::defaults() as $key => $meta ) {
                        if ( ! empty( $meta['locked'] ) ) {
                                continue; // 锁定项不可改。
                        }
                        if ( 'int' === ( isset( $meta['type'] ) ? $meta['type'] : '' ) ) {
                                if ( isset( $incoming[ $key ] ) ) {
                                        Notion_WP_Feature_Registry::set( $key, (int) $incoming[ $key ] );
                                }
                                continue;
                        }
                        Notion_WP_Feature_Registry::set( $key, empty( $incoming[ $key ] ) ? 0 : 1 );
                }

                wp_safe_redirect( admin_url( 'admin.php?page=notion-wp-features&updated=1' ) );
                exit;
        }

        public function render_settings_page() {
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }
                $settings = Notion_WP_Plugin::get_setting();
                ?>
                <div class="wrap nwp-admin">
                        <h1><?php esc_html_e( 'Notion WP 设置', 'notion-wp' ); ?></h1>

                        <?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                                <div class="notice notice-success"><p><?php esc_html_e( '已保存', 'notion-wp' ); ?></p></div>
                        <?php endif; ?>

                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <input type="hidden" name="action" value="nwp_update_settings" />
                                <?php wp_nonce_field( 'nwp_update_settings' ); ?>

                                <h2><?php esc_html_e( '常规', 'notion-wp' ); ?></h2>
                                <table class="form-table">
                                        <tr>
                                                <th><?php esc_html_e( '详情页显示属性', 'notion-wp' ); ?></th>
                                                <td><label><input type="checkbox" name="settings[show_properties_on_single]" value="1" <?php checked( ! empty( $settings['show_properties_on_single'] ) ); ?> /> <?php esc_html_e( '在内容详情页顶部显示属性摘要', 'notion-wp' ); ?></label></td>
                                        </tr>
                                        <tr>
                                                <th><?php esc_html_e( '详情页显示反向链接', 'notion-wp' ); ?></th>
                                                <td><label><input type="checkbox" name="settings[show_backlinks_on_single]" value="1" <?php checked( ! empty( $settings['show_backlinks_on_single'] ) ); ?> /> <?php esc_html_e( '在内容详情页底部显示"被以下内容引用"', 'notion-wp' ); ?></label></td>
                                        </tr>
                                        <tr>
                                                <th><?php esc_html_e( '行打开方式', 'notion-wp' ); ?></th>
                                                <td>
                                                        <label><input type="radio" name="settings[default_open_mode]" value="full" <?php checked( 'full', $settings['default_open_mode'] ); ?> /> <?php esc_html_e( '整页打开', 'notion-wp' ); ?></label>
                                                        <label><input type="radio" name="settings[default_open_mode]" value="peek" <?php checked( 'peek', $settings['default_open_mode'] ); ?> /> <?php esc_html_e( '侧滑预览（表格行点击）', 'notion-wp' ); ?></label>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th><?php esc_html_e( '通知邮件', 'notion-wp' ); ?></th>
                                                <td><label><input type="checkbox" name="settings[notifications_email]" value="1" <?php checked( ! empty( $settings['notifications_email'] ) ); ?> /> <?php esc_html_e( '有人被指派任务时同时发送邮件（默认关闭，避免邮件轰炸）', 'notion-wp' ); ?></label></td>
                                        </tr>
                                        <tr>
                                                <th><?php esc_html_e( '卸载时删除数据', 'notion-wp' ); ?></th>
                                                <td><label><input type="checkbox" name="settings[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> /> <?php esc_html_e( '卸载插件时删除全部数据表与配置（不可恢复，请谨慎）', 'notion-wp' ); ?></label></td>
                                        </tr>
                                        <tr>
                                                <th scope="row"><?php esc_html_e( '条目讨论', 'notion-wp' ); ?></th>
                                                <td><label><input type="checkbox" name="settings[entry_comments]" value="1" <?php checked( ! empty( $settings['entry_comments'] ) ); ?> /> <?php esc_html_e( '使用 WordPress 原生评论作为条目讨论区（复用审核与反垃圾）', 'notion-wp' ); ?></label></td>
                                        </tr>
                                        <tr>
                                                <th scope="row"><?php esc_html_e( '协作', 'notion-wp' ); ?></th>
                                                <td>
                                                        <label><input type="checkbox" name="settings[presence_enabled]" value="1" <?php checked( ! empty( $settings['presence_enabled'] ) ); ?> /> <?php esc_html_e( '显示"谁正在编辑"（Heartbeat 在线状态）', 'notion-wp' ); ?></label><br />
                                                        <label><input type="checkbox" name="settings[live_refresh]" value="1" <?php checked( ! empty( $settings['live_refresh'] ) ); ?> /> <?php esc_html_e( '数据被他人更新时提示刷新视图', 'notion-wp' ); ?></label><br />
                                                        <label for="nwp-live-ws"><?php esc_html_e( 'WebSocket 实时通道地址', 'notion-wp' ); ?></label>
                                                        <input type="url" id="nwp-live-ws" name="settings[live_ws_url]" value="<?php echo esc_attr( $settings['live_ws_url'] ); ?>" class="regular-text" placeholder="wss://example.com/nwp-live" />
                                                        <p class="description"><?php esc_html_e( '可选。配置后实时通道优先走 WebSocket（毫秒级推送）；连接失败会自动降级为 REST 轮询，不影响使用。留空 = 直接使用 REST 轮询。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                </table>

                                <h2><?php esc_html_e( '集成', 'notion-wp' ); ?></h2>
                                <table class="form-table">
                                        <tr>
                                                <th><?php esc_html_e( 'Webhook', 'notion-wp' ); ?></th>
                                                <td>
                                                        <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-webhooks' ) ); ?>"><?php esc_html_e( '管理多个 Webhook 端点', 'notion-wp' ); ?></a>
                                                        <p class="description"><?php esc_html_e( '支持配置多个端点，按端点订阅事件（新建/更新/删除），带 HMAC 签名。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                </table>

                                <h2><?php esc_html_e( 'AI（可选）', 'notion-wp' ); ?></h2>
                                <table class="form-table">
                                        <tr>
                                                <th><label for="nwp-ai-endpoint"><?php esc_html_e( '接口地址', 'notion-wp' ); ?></label></th>
                                                <td><input type="url" id="nwp-ai-endpoint" name="settings[ai_endpoint]" value="<?php echo esc_attr( $settings['ai_endpoint'] ); ?>" class="regular-text" placeholder="https://api.example.com/v1/chat/completions" /></td>
                                        </tr>
                                        <tr>
                                                <th><label for="nwp-ai-key"><?php esc_html_e( 'API Key', 'notion-wp' ); ?></label></th>
                                                <td>
                                                        <input type="password" id="nwp-ai-key" name="settings[ai_api_key]" value="" class="regular-text" autocomplete="new-password" />
                                                        <?php if ( ! empty( $settings['ai_api_key'] ) ) : ?>
                                                                <p class="description"><?php esc_html_e( '已保存（输入新值可替换）。密钥仅保存在服务器，不会出现在前端与导出文件。', 'notion-wp' ); ?></p>
                                                        <?php endif; ?>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th><label for="nwp-ai-model"><?php esc_html_e( '模型', 'notion-wp' ); ?></label></th>
                                                <td><input type="text" id="nwp-ai-model" name="settings[ai_model]" value="<?php echo esc_attr( $settings['ai_model'] ); ?>" class="regular-text" placeholder="gpt-4o-mini" /></td>
                                        </tr>
                                </table>

                                <h2><?php esc_html_e( '媒体与分片上传', 'notion-wp' ); ?></h2>
                                <table class="form-table">
                                        <tr>
                                                <th><label for="nwp-upload-max"><?php esc_html_e( '单文件上限（MB）', 'notion-wp' ); ?></label></th>
                                                <td>
                                                        <input type="number" min="1" max="1048576" step="1" id="nwp-upload-max" name="settings[upload_max_filesize]" value="<?php echo esc_attr( (int) $settings['upload_max_filesize'] ); ?>" class="regular-text" />
                                                        <p class="description"><?php esc_html_e( '分片上传的单文件上限（默认 2048MB）。分片能绕开单请求限制，但不能承诺“无限大”；更大文件请走对象存储直传。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th><label for="nwp-upload-ttl"><?php esc_html_e( '断点续传有效期（小时）', 'notion-wp' ); ?></label></th>
                                                <td>
                                                        <input type="number" min="1" max="720" step="1" id="nwp-upload-ttl" name="settings[upload_session_ttl]" value="<?php echo esc_attr( (int) $settings['upload_session_ttl'] ); ?>" class="regular-text" />
                                                        <p class="description"><?php esc_html_e( '会话与已收分片的保留时长（1~720 小时）；超时后由每小时清理任务删除。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th><label for="nwp-upload-rate"><?php esc_html_e( '每分钟分片数上限', 'notion-wp' ); ?></label></th>
                                                <td>
                                                        <input type="number" min="10" max="10000" step="1" id="nwp-upload-rate" name="settings[upload_chunk_rate]" value="<?php echo esc_attr( (int) $settings['upload_chunk_rate'] ); ?>" class="regular-text" />
                                                        <p class="description"><?php esc_html_e( '按 IP 限流，超限返回 429；配合浏览器并发片数（默认 3）使用。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th><label for="nwp-upload-concurrency"><?php esc_html_e( '浏览器并发片数', 'notion-wp' ); ?></label></th>
                                                <td><input type="number" min="1" max="6" step="1" id="nwp-upload-concurrency" name="settings[upload_concurrency]" value="<?php echo esc_attr( (int) $settings['upload_concurrency'] ); ?>" class="regular-text" /></td>
                                        </tr>
                                        <tr>
                                                <th><label for="nwp-upload-quota"><?php esc_html_e( '站点默认配额（MB）', 'notion-wp' ); ?></label></th>
                                                <td>
                                                        <input type="number" min="0" max="1048576" step="1" id="nwp-upload-quota" name="settings[upload_quota_default]" value="<?php echo esc_attr( (int) $settings['upload_quota_default'] ); ?>" class="regular-text" />
                                                </tr>
                                                <tr>
                                                        <th><label for="nwp-pdf-font-regular"><?php esc_html_e( 'PDF 正文（简体）', 'notion-wp' ); ?></label></th>
                                                        <td><input type="text" id="nwp-pdf-font-regular" name="settings[pdf_font_regular]" value="<?php echo esc_attr( $settings['pdf_font_regular'] ); ?>" class="large-text" /></td>
                                                </tr>
                                                <tr>
                                                        <th><label for="nwp-pdf-font-bold"><?php esc_html_e( 'PDF 粗体（简体）', 'notion-wp' ); ?></label></th>
                                                        <td><input type="text" id="nwp-pdf-font-bold" name="settings[pdf_font_bold]" value="<?php echo esc_attr( $settings['pdf_font_bold'] ); ?>" class="large-text" /></td>
                                                </tr>
                                                <tr>
                                                        <th><label for="nwp-pdf-font-serif"><?php esc_html_e( 'PDF 衬线（长文）', 'notion-wp' ); ?></label></th>
                                                        <td><input type="text" id="nwp-pdf-font-serif" name="settings[pdf_font_serif_regular]" value="<?php echo esc_attr( $settings['pdf_font_serif_regular'] ); ?>" class="large-text" /></td>
                                                </tr>
                                                <tr>
                                                        <th><label for="nwp-pdf-font-tc"><?php esc_html_e( 'PDF 繁体字体（可选）', 'notion-wp' ); ?></label></th>
                                                        <td><input type="text" id="nwp-pdf-font-tc" name="settings[pdf_font_tc]" value="<?php echo esc_attr( $settings['pdf_font_tc'] ); ?>" class="large-text" /></td>
                                                </tr>
                                                <tr>
                                                        <th><label for="nwp-pdf-font-jp"><?php esc_html_e( 'PDF 日文字体（可选）', 'notion-wp' ); ?></label></th>
                                                        <td><input type="text" id="nwp-pdf-font-jp" name="settings[pdf_font_jp]" value="<?php echo esc_attr( $settings['pdf_font_jp'] ); ?>" class="large-text" /></td>
                                                </tr>
                                                        <p class="description"><?php esc_html_e( '0 表示不限。需同时开启功能开关 media.uploadQuota 才生效；用户级覆盖在用户资料页设置。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th scope="row"><?php esc_html_e( '分片大小', 'notion-wp' ); ?></th>
                                                <td>
                                                        <?php
                                                        printf(
                                                                /* translators: %s: 分片大小。 */
                                                                esc_html__( '当前 %s（按服务器 post_max_size 自动计算，范围 256KB~8MB）。', 'notion-wp' ),
                                                                esc_html( size_format( Notion_WP_Upload_Sessions::chunk_size() ) )
                                                        );
                                                        ?>
                                                        <p class="description"><?php esc_html_e( '开发者可用 nwp_upload_chunk_size 过滤器调整。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th scope="row"><?php esc_html_e( '开关联动', 'notion-wp' ); ?></th>
                                                <td>
                                                        <p class="description">
                                                                <?php
                                                                printf(
                                                                        /* translators: 1: 分片上传开关, 2: 秒传开关, 3: 配额开关, 4: 日志开关。 */
                                                                        esc_html__( '分片上传 %1$s；秒传（哈希索引）%2$s；配额 %3$s；上传日志 %4$s。逐项开关在「功能开关」页（可单独开启关闭）。', 'notion-wp' ),
                                                                        nwp_feature_enabled( 'media.chunkedUpload' ) ? '<strong style="color:#00a32a">' . esc_html__( '开', 'notion-wp' ) . '</strong>' : '<strong style="color:#d63638">' . esc_html__( '关', 'notion-wp' ) . '</strong>',
                                                                        nwp_feature_enabled( 'media.dedup' ) ? '<strong style="color:#00a32a">' . esc_html__( '开', 'notion-wp' ) . '</strong>' : '<strong style="color:#d63638">' . esc_html__( '关', 'notion-wp' ) . '</strong>',
                                                                        nwp_feature_enabled( 'media.uploadQuota' ) ? '<strong style="color:#00a32a">' . esc_html__( '开', 'notion-wp' ) . '</strong>' : '<strong style="color:#d63638">' . esc_html__( '关', 'notion-wp' ) . '</strong>',
                                                                        nwp_feature_enabled( 'media.uploadLogs' ) ? '<strong style="color:#00a32a">' . esc_html__( '开', 'notion-wp' ) . '</strong>' : '<strong style="color:#d63638">' . esc_html__( '关', 'notion-wp' ) . '</strong>'
                                                                );
                                                                ?>
                                                        </p>
                                                </td>
                                        </tr>
                                </table>

                                <?php submit_button( __( '保存更改', 'notion-wp' ) ); ?>
                        </form>

                        <h2><?php esc_html_e( '维护工具', 'notion-wp' ); ?></h2>
                        <p>
                                <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_database_action&database_id=0&do=rebuild_index' ), 'nwp_database_action_0' ) ); ?>"><?php esc_html_e( '重建索引表', 'notion-wp' ); ?></a>
                                <span class="description"><?php esc_html_e( '批量修复筛选索引（分批处理）。', 'notion-wp' ); ?></span>
                        </p>
                </div>
                <?php
        }

        /**
         * 保存设置。
         */
        public function handle_update_settings() {
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }
                check_admin_referer( 'nwp_update_settings' );

                $incoming = isset( $_POST['settings'] ) ? (array) wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 逐项清洗。

                $checkboxes = array( 'show_properties_on_single', 'show_backlinks_on_single', 'notifications_email', 'delete_data_on_uninstall' );
                foreach ( $checkboxes as $key ) {
                        Notion_WP_Plugin::update_setting( $key, empty( $incoming[ $key ] ) ? 0 : 1 );
                }
                Notion_WP_Plugin::update_setting( 'default_open_mode', isset( $incoming['default_open_mode'] ) && 'peek' === $incoming['default_open_mode'] ? 'peek' : 'full' );
                // 2.1：Webhook 迁移到多端点管理页（admin.php?page=notion-wp-webhooks），设置页不再写旧字段。
                Notion_WP_Plugin::update_setting( 'live_ws_url', isset( $incoming['live_ws_url'] ) ? esc_url_raw( $incoming['live_ws_url'] ) : '' );
                Notion_WP_Plugin::update_setting( 'ai_endpoint', isset( $incoming['ai_endpoint'] ) ? esc_url_raw( $incoming['ai_endpoint'] ) : '' );
                Notion_WP_Plugin::update_setting( 'ai_model', isset( $incoming['ai_model'] ) ? sanitize_text_field( $incoming['ai_model'] ) : '' );
                if ( ! empty( $incoming['ai_api_key'] ) ) {
                        Notion_WP_Plugin::update_setting( 'ai_api_key', sanitize_text_field( $incoming['ai_api_key'] ) );
                }
                Notion_WP_Plugin::update_setting( 'entry_comments', empty( $incoming['entry_comments'] ) ? 0 : 1 );
                Notion_WP_Plugin::update_setting( 'presence_enabled', empty( $incoming['presence_enabled'] ) ? 0 : 1 );
                Notion_WP_Plugin::update_setting( 'live_refresh', empty( $incoming['live_refresh'] ) ? 0 : 1 );

                /* ---- 分片上传设置（全部逐项清洗） ---- */
                Notion_WP_Plugin::update_setting( 'upload_max_filesize', max( 1, min( 1048576, (int) ( $incoming['upload_max_filesize'] ?? 2048 ) ) ) );
                Notion_WP_Plugin::update_setting( 'upload_session_ttl', max( 1, min( 720, (int) ( $incoming['upload_session_ttl'] ?? 24 ) ) ) );
                Notion_WP_Plugin::update_setting( 'upload_chunk_rate', max( 10, min( 10000, (int) ( $incoming['upload_chunk_rate'] ?? 120 ) ) ) );
                Notion_WP_Plugin::update_setting( 'upload_concurrency', max( 1, min( 6, (int) ( $incoming['upload_concurrency'] ?? 3 ) ) ) );
                Notion_WP_Plugin::update_setting( 'upload_quota_default', max( 0, min( 1048576, (int) ( $incoming['upload_quota_default'] ?? 0 ) ) ) );

                /* ---- PDF 字体（路径逐项清洗） ---- */
                foreach ( array( 'pdf_font_regular', 'pdf_font_bold', 'pdf_font_serif_regular', 'pdf_font_serif_bold', 'pdf_font_tc', 'pdf_font_jp' ) as $font_key ) {
                        if ( isset( $incoming[ $font_key ] ) ) {
                                Notion_WP_Plugin::update_setting( $font_key, sanitize_text_field( $incoming[ $font_key ] ) );
                        }
                }

                wp_safe_redirect( admin_url( 'admin.php?page=notion-wp-settings&updated=1' ) );
                exit;
        }

        /* ---------------------------------------------------------------------
         * 上传中心（分片上传；规格第二部分 §17 前端落地）
         * ------------------------------------------------------------------ */

        /**
         * 上传中心页面：拖拽上传、断点续传、秒传确认、配额展示。
         */
        public function render_upload_page() {
                if ( ! current_user_can( 'upload_files' ) ) {
                        wp_die( __( '你没有权限执行这个操作。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }

                $enabled = nwp_feature_enabled( 'media.chunkedUpload' );
                $quota_on = Notion_WP_Upload_Sessions::quota_enabled();
                $used     = Notion_WP_Upload_Sessions::user_quota_usage( get_current_user_id() );
                $limit    = Notion_WP_Upload_Sessions::user_quota_limit( get_current_user_id() );
                $sessions = Notion_WP_Upload_Sessions::user_sessions();
                $max      = Notion_WP_Upload_Sessions::max_file_size();
                $chunk    = Notion_WP_Upload_Sessions::chunk_size();
                $ttl      = Notion_WP_Upload_Sessions::session_ttl();
                ?>
                <div class="wrap nwp-admin nwp-upload-center">
                        <h1><?php esc_html_e( '上传中心', 'notion-wp' ); ?></h1>

                        <?php if ( ! $enabled ) : ?>
                                <div class="notice notice-warning"><p>
                                        <?php esc_html_e( '分片上传已被关闭（功能开关 media.chunkedUpload）。可到「功能开关」页开启，大文件上传依赖它绕开服务器单请求上限。', 'notion-wp' ); ?>
                                </p></div>
                        <?php endif; ?>

                        <div id="nwp-upload-dropzone" class="nwp-upload-dropzone" tabindex="0" role="button" aria-label="<?php esc_attr_e( '选择或拖入文件上传', 'notion-wp' ); ?>">
                                <p class="nwp-upload-dropzone-title"><?php esc_html_e( '把文件拖到这里，或点击选择', 'notion-wp' ); ?></p>
                                <p class="description">
                                        <?php
                                        printf(
                                                /* translators: 1: 单文件上限, 2: 分片大小, 3: 会话有效期（小时）。 */
                                                esc_html__( '单个文件最大 %1$s；超过 %2$s 自动分片（分片大小 %2$s）；断点续传保留 %3$d 小时。', 'notion-wp' ),
                                                esc_html( size_format( $max ) ),
                                                esc_html( size_format( $chunk ) ),
                                                (int) $ttl
                                        );
                                        ?>
                                </p>
                                <p class="description"><?php esc_html_e( '支持暂停/继续/取消；上传中断后可从断点继续（同一文件自动找回会话）。', 'notion-wp' ); ?></p>
                        </div>

                        <div id="nwp-upload-queue" class="nwp-upload-queue" aria-live="polite"></div>

                        <?php if ( $sessions ) : ?>
                                <h2><?php esc_html_e( '进行中的上传（可续传）', 'notion-wp' ); ?></h2>
                                <table class="widefat striped" id="nwp-upload-sessions">
                                        <thead>
                                                <tr>
                                                        <th><?php esc_html_e( '文件', 'notion-wp' ); ?></th>
                                                        <th><?php esc_html_e( '大小', 'notion-wp' ); ?></th>
                                                        <th><?php esc_html_e( '进度', 'notion-wp' ); ?></th>
                                                        <th><?php esc_html_e( '状态', 'notion-wp' ); ?></th>
                                                        <th><?php esc_html_e( '最后活动', 'notion-wp' ); ?></th>
                                                        <th><?php esc_html_e( '操作', 'notion-wp' ); ?></th>
                                                </tr>
                                        </thead>
                                        <tbody>
                                                <?php foreach ( $sessions as $s ) : ?>
                                                        <tr data-session="<?php echo esc_attr( $s['session_key'] ); ?>">
                                                                <td><?php echo esc_html( $s['filename'] ); ?></td>
                                                                <td><?php echo esc_html( size_format( $s['total_size'] ) ); ?></td>
                                                                <td><?php echo esc_html( $s['progress'] ); ?>%</td>
                                                                <td><?php echo esc_html( $s['status'] ); ?></td>
                                                                <td><?php echo esc_html( $s['updated_at'] ); ?></td>
                                                                <td>
                                                                        <button type="button" class="button button-small nwp-upload-resume" data-session="<?php echo esc_attr( $s['session_key'] ); ?>"><?php esc_html_e( '继续', 'notion-wp' ); ?></button>
                                                                        <button type="button" class="button button-small nwp-upload-abort" data-session="<?php echo esc_attr( $s['session_key'] ); ?>"><?php esc_html_e( '取消', 'notion-wp' ); ?></button>
                                                                </td>
                                                        </tr>
                                                <?php endforeach; ?>
                                        </tbody>
                                </table>
                        <?php endif; ?>

                        <?php if ( $quota_on ) : ?>
                                <h2><?php esc_html_e( '空间用量', 'notion-wp' ); ?></h2>
                                <p>
                                        <?php
                                        echo esc_html( size_format( $used ) );
                                        if ( $limit > 0 ) {
                                                echo ' / ' . esc_html( size_format( $limit ) ) . '（' . esc_html( min( 100, round( $used / max( 1, $limit ) * 100 ) ) ) . '%）';
                                        } else {
                                                echo '（' . esc_html__( '不限', 'notion-wp' ) . '）';
                                        }
                                        ?>
                                </p>
                        <?php endif; ?>

                        <p class="description">
                                <?php esc_html_e( '安全说明：分片逐片校验 SHA-256，合并后整文件校验；可执行文件、网页与 SVG 已禁止；临时分片目录禁执行。', 'notion-wp' ); ?>
                        </p>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 经典编辑器属性元框（U6 F-0981）+ 列表自定义列
         * ------------------------------------------------------------------ */

        /**
         * 数据库导出 PDF（表格视图快照）。
         *
         * @param int $database_id 库。
         * @return string|WP_Error
         */
        protected static function export_database_pdf( $database_id ) {
                $pdf = Notion_WP_PDF::create();
                $pdf->set_footer( sprintf( '%s · {page}', get_bloginfo( 'name' ) ) );
                $pdf->render_database( $database_id );
                return $pdf->output();
        }

        /**
         * 单条内容导出 PDF（行内操作 / 编辑器更多菜单）。
         */
        public function handle_export_pdf() {
                $post_id = isset( $_GET['post'] ) ? (int) wp_unslash( $_GET['post'] ) : 0;
                if ( ! $post_id || ! current_user_can( 'read_post', $post_id ) ) {
                        wp_die( __( '你没有权限导出。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }
                check_admin_referer( 'nwp_export_pdf_' . $post_id );

                $post = get_post( $post_id );
                if ( ! $post ) {
                        wp_die( __( '内容不存在。', 'notion-wp' ), '', array( 'response' => 404 ) );
                }

                $database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
                $registry    = $database_id ? Notion_WP_Properties::registry( $database_id ) : array();

                $pdf = Notion_WP_PDF::create();
                $pdf->set_footer( sprintf( '%s · {page}', get_bloginfo( 'name' ) ) );
                $pdf->render_entry( $post, $registry );

                $bytes = $pdf->output();
                nocache_headers();
                header( 'Content-Type: application/pdf' );
                header( 'Content-Disposition: ' . Notion_WP_Files::content_disposition( get_the_title( $post ) . '.pdf' ) ); // 2.1：RFC 5987 中文名。
                header( 'Content-Length: ' . strlen( $bytes ) );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 二进制。
                echo $bytes;
                exit;
        }

        /**
         * DOCX 导入（上传 → 转区块 → 建行）。
         */
        public function handle_import_docx() {
                if ( ! current_user_can( 'nwp_import' ) ) {
                        wp_die( __( '你没有权限导入。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }
                check_admin_referer( 'nwp_import_docx' );

                $database_id = isset( $_POST['database_id'] ) ? (int) wp_unslash( $_POST['database_id'] ) : 0;
                $file = isset( $_FILES['docx'] ) ? $_FILES['docx'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- 下方逐项校验。

                if ( ! $file || ! isset( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
                        wp_die( __( '请选择一个 .docx 文件。', 'notion-wp' ), '', array( 'response' => 400 ) );
                }
                if ( $file['error'] || $file['size'] > 20 * MB_IN_BYTES ) {
                        wp_die( __( '上传失败或文件超过 20MB 上限。', 'notion-wp' ), '', array( 'response' => 400 ) );
                }
                if ( 'docx' !== strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ) ) {
                        wp_die( __( '只支持 .docx（Word 2007+ / WPS）格式。', 'notion-wp' ), '', array( 'response' => 400 ) );
                }

                require_once NOTION_WP_DIR . 'includes/class-importer-docx.php';
                $importer = new Notion_WP_Importer_DOCX();
                $opened = $importer->open( $file['tmp_name'] );
                if ( is_wp_error( $opened ) ) {
                        wp_die( esc_html( $opened->get_error_message() ), '', array( 'response' => 400 ) );
                }

                $result = $importer->import(
                        $database_id,
                        array(
                                'author' => get_current_user_id(),
                                'status' => 'draft',
                        )
                );
                if ( is_wp_error( $result ) ) {
                        wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 422 ) );
                }

                $redirect = add_query_arg(
                        array(
                                'page'    => 'notion-wp-database',
                                'id'      => $database_id,
                                'nwp_docx' => 1,
                                'nwp_docx_images' => (int) $result['images'],
                        ),
                        admin_url( 'admin.php' )
                );
                wp_safe_redirect( $redirect );
                exit;
        }

        public function add_meta_boxes() {
                $post_types = array_merge( array_keys( Notion_WP_Post_Types::managed_post_types() ), array( 'post', 'page' ) );
                foreach ( array_unique( $post_types ) as $post_type ) {
                        $database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
                        if ( ! $database_id ) {
                                continue;
                        }
                        add_meta_box(
                                'nwp-properties',
                                __( '内容属性', 'notion-wp' ),
                                array( $this, 'render_meta_box' ),
                                $post_type,
                                'normal',
                                'default',
                                array( 'database_id' => $database_id )
                        );
                }

                // 页面工具元框（经典编辑器 / 快速编辑）：锁定、图标、评论、宽度。
                if ( nwp_feature_enabled( 'content.pageLock' ) || nwp_feature_enabled( 'content.comments' ) || nwp_feature_enabled( 'content.pageWidth' ) ) {
                        add_meta_box(
                                'nwp-page-tools',
                                __( '页面工具', 'notion-wp' ),
                                array( $this, 'render_page_tools_meta_box' ),
                                array( 'post', 'page', 'nwp_database' ),
                                'side',
                                'high'
                        );
                }
        }

        /**
         * 页面工具元框（经典编辑器）。
         *
         * @param WP_Post $post 文章。
         */
        public function render_page_tools_meta_box( $post ) {
                wp_nonce_field( 'nwp_page_tools_' . $post->ID, 'nwp_page_tools_nonce' );
                $locked   = (int) get_post_meta( $post->ID, '_nwp_locked', true ) === 1;
                $icon     = (string) get_post_meta( $post->ID, '_nwp_icon', true );
                $width    = (string) get_post_meta( $post->ID, '_nwp_page_width', true );
                $comments = 'open' === $post->comment_status;
                ?>
                <p><label><input type="checkbox" name="nwp_page_locked" value="1" <?php checked( $locked ); ?> /> <?php esc_html_e( '锁定页面（只读）', 'notion-wp' ); ?></label></p>
                <p><label for="nwp_page_icon"><?php esc_html_e( '页面图标（emoji）', 'notion-wp' ); ?></label><br />
                        <input type="text" class="widefat" id="nwp_page_icon" name="nwp_page_icon" value="<?php echo esc_attr( $icon ); ?>" /></p>
                <p><label for="nwp_page_width"><?php esc_html_e( '页面宽度', 'notion-wp' ); ?></label><br />
                        <select id="nwp_page_width" name="nwp_page_width" class="widefat">
                                <option value="" <?php selected( '', $width ); ?>><?php esc_html_e( '默认', 'notion-wp' ); ?></option>
                                <option value="narrow" <?php selected( 'narrow', $width ); ?>><?php esc_html_e( '窄', 'notion-wp' ); ?></option>
                                <option value="medium" <?php selected( 'medium', $width ); ?>><?php esc_html_e( '中', 'notion-wp' ); ?></option>
                                <option value="wide" <?php selected( 'wide', $width ); ?>><?php esc_html_e( '宽', 'notion-wp' ); ?></option>
                                <option value="full" <?php selected( 'full', $width ); ?>><?php esc_html_e( '全宽', 'notion-wp' ); ?></option>
                        </select></p>
                <p><label><input type="checkbox" name="nwp_page_comments" value="1" <?php checked( $comments ); ?> /> <?php esc_html_e( '允许评论', 'notion-wp' ); ?></label></p>
                <?php
        }

        /**
         * 保存页面工具元框。
         *
         * @param int     $post_id 文章 ID。
         * @param WP_Post $post    文章。
         */
        public function save_page_tools_meta_box( $post_id, $post ) {
                if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
                        return;
                }
                if ( ! isset( $_POST['nwp_page_tools_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nwp_page_tools_nonce'] ) ), 'nwp_page_tools_' . $post_id ) ) {
                        return;
                }
                if ( ! current_user_can( 'edit_post', $post_id ) ) {
                        return;
                }
                update_post_meta( $post_id, '_nwp_locked', ! empty( $_POST['nwp_page_locked'] ) ? 1 : 0 );
                update_post_meta( $post_id, '_nwp_icon', sanitize_text_field( wp_unslash( $_POST['nwp_page_icon'] ?? '' ) ) );
                update_post_meta( $post_id, '_nwp_page_width', sanitize_key( wp_unslash( $_POST['nwp_page_width'] ?? '' ) ) );

                // 评论状态：直接改字段，避免 wp_update_post 重入。
                $open = ! empty( $_POST['nwp_page_comments'] );
                if ( $open !== ( 'open' === $post->comment_status ) ) {
                        global $wpdb;
                        $wpdb->update( $wpdb->posts, array( 'comment_status' => $open ? 'open' : 'closed' ), array( 'ID' => (int) $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                        clean_post_cache( $post_id );
                }
        }

        /**
         * 渲染属性元框。
         */
        public function render_meta_box( $post, $box ) {
                $database_id = isset( $box['args']['database_id'] ) ? (int) $box['args']['database_id'] : 0;
                $registry    = Notion_WP_Properties::registry( $database_id );
                $registry    = Notion_WP_Permissions::filter_registry_for_user( $registry );

                wp_nonce_field( 'nwp_meta_box_' . $post->ID, 'nwp_meta_box_nonce' );
                echo '<table class="form-table nwp-meta-box">';
                foreach ( $registry as $key => $prop ) {
                        if ( 'title' === $key || in_array( $prop['type'], array( 'created_time', 'created_by', 'last_edited_time', 'last_edited_by', 'formula', 'rollup', 'unique_id' ), true ) ) {
                                continue;
                        }
                        $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                        $field_name = 'nwp_prop_' . $key;
                        ?>
                        <tr>
                                <th><label for="<?php echo esc_attr( $field_name ); ?>"><?php echo esc_html( $prop['label'] ); ?></label></th>
                                <td>
                                        <?php
                                        switch ( $prop['type'] ) {
                                                case 'select':
                                                case 'status':
                                                        echo '<select id="' . esc_attr( $field_name ) . '" name="' . esc_attr( $field_name ) . '"><option value="">' . esc_html__( '未设置', 'notion-wp' ) . '</option>';
                                                        foreach ( (array) $prop['options'] as $option ) {
                                                                printf( '<option value="%s" %s>%s</option>', esc_attr( $option['value'] ), selected( (string) $value, $option['value'], false ), esc_html( $option['label'] ) );
                                                        }
                                                        echo '</select>';
                                                        break;
                                                case 'multi_select':
                                                        foreach ( (array) $prop['options'] as $option ) {
                                                                printf(
                                                                        '<label class="nwp-meta-checkbox"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s /> %4$s</label> ',
                                                                        esc_attr( $field_name ),
                                                                        esc_attr( $option['value'] ),
                                                                        checked( in_array( $option['value'], (array) $value, true ), true, false ),
                                                                        esc_html( $option['label'] )
                                                                );
                                                        }
                                                        break;
                                                case 'checkbox':
                                                        printf( '<input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s />', esc_attr( $field_name ), checked( (bool) $value, true, false ) );
                                                        break;
                                                case 'number':
                                                        printf( '<input type="number" step="any" id="%1$s" name="%1$s" value="%2$s" />', esc_attr( $field_name ), esc_attr( is_null( $value ) ? '' : (string) $value ) );
                                                        break;
                                                case 'date':
                                                        printf( '<input type="date" id="%1$s" name="%1$s" value="%2$s" />', esc_attr( $field_name ), esc_attr( is_array( $value ) ? substr( $value['start'], 0, 10 ) : '' ) );
                                                        break;
                                                case 'person':
                                                        $users = get_users( array( 'number' => 100 ) );
                                                        echo '<select id="' . esc_attr( $field_name ) . '" name="' . esc_attr( $field_name ) . '[] multiple size="4">';
                                                        foreach ( $users as $user ) {
                                                                printf( '<option value="%d" %s>%s</option>', (int) $user->ID, selected( in_array( (int) $user->ID, (array) $value, true ), true, false ), esc_html( $user->display_name ) );
                                                        }
                                                        echo '</select>';
                                                        break;
                                                case 'url':
                                                        printf( '<input type="url" class="regular-text" id="%1$s" name="%1$s" value="%2$s" />', esc_attr( $field_name ), esc_attr( (string) $value ) );
                                                        break;
                                                case 'email':
                                                        printf( '<input type="email" class="regular-text" id="%1$s" name="%1$s" value="%2$s" />', esc_attr( $field_name ), esc_attr( (string) $value ) );
                                                        break;
                                                case 'phone':
                                                        printf( '<input type="tel" class="regular-text" id="%1$s" name="%1$s" value="%2$s" />', esc_attr( $field_name ), esc_attr( (string) $value ) );
                                                        break;
                                                case 'location':
                                                        $loc = is_array( $value ) ? $value : array( 'address' => '', 'lat' => '', 'lng' => '' );
                                                        printf(
                                                                '<input type="text" class="regular-text" id="%1$s" name="%1$s" placeholder="%2$s" value="%3$s" />
                                                                <div class="nwp-location-pair"><input type="number" step="any" min="-90" max="90" name="%4$s" placeholder="%5$s" value="%6$s" />
                                                                <input type="number" step="any" min="-180" max="180" name="%7$s" placeholder="%8$s" value="%9$s" /></div>',
                                                                esc_attr( $field_name ),
                                                                esc_attr__( '地址，如 北京市朝阳区', 'notion-wp' ),
                                                                esc_attr( (string) $loc['address'] ),
                                                                esc_attr( $field_name . '_lat' ),
                                                                esc_attr__( '纬度（地图用）', 'notion-wp' ),
                                                                esc_attr( null === $loc['lat'] ? '' : (string) $loc['lat'] ),
                                                                esc_attr( $field_name . '_lng' ),
                                                                esc_attr__( '经度（地图用）', 'notion-wp' ),
                                                                esc_attr( null === $loc['lng'] ? '' : (string) $loc['lng'] )
                                                        );
                                                        break;
                                                default:
                                                        printf( '<input type="text" class="regular-text" id="%1$s" name="%1$s" value="%2$s" />', esc_attr( $field_name ), esc_attr( is_scalar( $value ) ? (string) $value : '' ) );
                                        }
                                        if ( '' !== $prop['description'] ) {
                                                echo '<p class="description">' . esc_html( $prop['description'] ) . '</p>';
                                        }
                                        ?>
                                </td>
                        </tr>
                        <?php
                }
                echo '</table>';
        }

        /**
         * 保存属性元框（经典编辑器提交需要额外 nonce，F-0983）。
         */
        public function save_meta_box( $post_id, $post ) {
                if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
                        return;
                }
                if ( ! isset( $_POST['nwp_meta_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nwp_meta_box_nonce'] ) ), 'nwp_meta_box_' . $post_id ) ) {
                        return;
                }
                if ( ! current_user_can( 'edit_post', $post_id ) ) {
                        return;
                }

                $database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
                if ( ! $database_id ) {
                        return;
                }
                $registry = Notion_WP_Properties::registry( $database_id );

                foreach ( $registry as $key => $prop ) {
                        $field = 'nwp_prop_' . $key;
                        if ( 'checkbox' === $prop['type'] ) {
                                // 复选框未勾选时不提交——仍要写 0。
                                Notion_WP_Properties::update_value( $post_id, $prop, ! empty( $_POST[ $field ] ) );
                                continue;
                        }
                        if ( 'location' === $prop['type'] ) {
                                $lat = isset( $_POST[ $field . '_lat' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field . '_lat' ] ) ) : '';
                                $lng = isset( $_POST[ $field . '_lng' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field . '_lng' ] ) ) : '';
                                $address = isset( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
                                Notion_WP_Properties::update_value(
                                        $post_id,
                                        $prop,
                                        array(
                                                'address' => $address,
                                                'lat'     => $lat,
                                                'lng'     => $lng,
                                        )
                                );
                                continue;
                        }
                        if ( ! isset( $_POST[ $field ] ) ) {
                                continue;
                        }
                        $raw = wp_unslash( $_POST[ $field ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- update_value 内逐类型校验。
                        Notion_WP_Properties::update_value( $post_id, $prop, $raw );
                }

                update_post_meta( $post_id, '_nwp_last_editor', get_current_user_id() );
                Notion_WP_Entries::after_write( $post_id, 'update' );
        }

        /**
         * 数据库列表自定义列。
         */
        public function database_columns( $columns ) {
                $columns['nwp_post_type'] = __( '内容类型', 'notion-wp' );
                $columns['nwp_entries']   = __( '内容数', 'notion-wp' );
                $columns['nwp_visibility'] = __( '可见性', 'notion-wp' );
                return $columns;
        }

        /**
         * 数据库列表列内容。
         */
        public function database_column_content( $column, $post_id ) {
                switch ( $column ) {
                        case 'nwp_post_type':
                                echo '<code>' . esc_html( Notion_WP_Post_Types::database_post_type( $post_id ) ) . '</code>';
                                break;
                        case 'nwp_entries':
                                $post_type = Notion_WP_Post_Types::database_post_type( $post_id );
                                $count     = (int) wp_count_posts( $post_type )->publish;
                                echo esc_html( number_format_i18n( $count ) );
                                break;
                        case 'nwp_visibility':
                                echo 'publish' === get_post_status( $post_id ) ? esc_html__( '公开', 'notion-wp' ) : '🔒 ' . esc_html__( '私密', 'notion-wp' ); // 锁图标配文字（F-0792）。
                                break;
                }
        }

        /**
         * 管理栏快捷新建（§6.6 入口 2）。
         */
        public function admin_bar_quick_create( $admin_bar ) {
                if ( ! current_user_can( 'edit_posts' ) ) {
                        return;
                }
                $admin_bar->add_node(
                        array(
                                'id'    => 'nwp-quick-create',
                                'title' => __( '快速新建', 'notion-wp' ),
                                'href'  => '#',
                                'meta'  => array( 'class' => 'nwp-quick-create-item' ),
                        )
                );
        }
}
