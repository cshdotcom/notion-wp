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
                add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
                add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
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
                add_submenu_page( 'notion-wp', __( '设置', 'notion-wp' ), __( '设置', 'notion-wp' ), 'manage_options', 'notion-wp-settings', array( $this, 'render_settings_page' ) );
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
                wp_localize_script(
                        'notion-wp-admin',
                        'NWP_ADMIN',
                        array(
                                'restUrl' => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                'nonce'   => wp_create_nonce( 'wp_rest' ),
                        )
                );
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
                                                        <p><input type="file" name="import_file" accept=".csv,.md,.json" required /></p>
                                                        <p><label><input type="checkbox" name="dry_run" value="1" checked /> <?php esc_html_e( '先预览（不写入）', 'notion-wp' ); ?></label></p>
                                                        <button type="submit" class="button"><?php esc_html_e( '导入 CSV / Markdown / JSON', 'notion-wp' ); ?></button>
                                                </form>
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
                                </div>
                        </div>
                </div>
                <?php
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
                                if ( empty( $_FILES['import_file']['tmp_name'] ) ) {
                                        wp_safe_redirect( add_query_arg( 'nwp_import', 'nofile', $back ) );
                                        exit;
                                }
                                $result = Notion_WP_Importer::import_file(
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
                                        default:
                                                $content = Notion_WP_Exporter::to_csv( $database_id );
                                                $mime    = 'text/csv';
                                                $ext     = 'csv';
                                }
                                if ( is_wp_error( $content ) ) {
                                        wp_die( esc_html( $content->get_error_message() ), '', array( 'response' => 404 ) );
                                }
                                nocache_headers();
                                header( 'Content-Type: ' . $mime . '; charset=utf-8' );
                                header( 'Content-Disposition: attachment; filename="nwp-' . sanitize_title( get_the_title( $database_id ) ) . '.' . $ext . '"' );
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
                                </table>

                                <h2><?php esc_html_e( '集成', 'notion-wp' ); ?></h2>
                                <table class="form-table">
                                        <tr>
                                                <th><label for="nwp-webhook-url"><?php esc_html_e( 'Webhook 地址', 'notion-wp' ); ?></label></th>
                                                <td>
                                                        <input type="url" id="nwp-webhook-url" name="settings[webhook_url]" value="<?php echo esc_attr( $settings['webhook_url'] ); ?>" class="regular-text" />
                                                        <p class="description"><?php esc_html_e( '内容创建/更新/删除时推送 JSON（带 HMAC 签名头 X-NWP-Signature）。', 'notion-wp' ); ?></p>
                                                </td>
                                        </tr>
                                        <tr>
                                                <th><label for="nwp-webhook-secret"><?php esc_html_e( 'Webhook 密钥', 'notion-wp' ); ?></label></th>
                                                <td><input type="text" id="nwp-webhook-secret" name="settings[webhook_secret]" value="<?php echo esc_attr( $settings['webhook_secret'] ); ?>" class="regular-text" autocomplete="off" /></td>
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
                Notion_WP_Plugin::update_setting( 'webhook_url', isset( $incoming['webhook_url'] ) ? esc_url_raw( $incoming['webhook_url'] ) : '' );
                Notion_WP_Plugin::update_setting( 'webhook_secret', isset( $incoming['webhook_secret'] ) ? sanitize_text_field( $incoming['webhook_secret'] ) : '' );
                Notion_WP_Plugin::update_setting( 'ai_endpoint', isset( $incoming['ai_endpoint'] ) ? esc_url_raw( $incoming['ai_endpoint'] ) : '' );
                Notion_WP_Plugin::update_setting( 'ai_model', isset( $incoming['ai_model'] ) ? sanitize_text_field( $incoming['ai_model'] ) : '' );
                if ( ! empty( $incoming['ai_api_key'] ) ) {
                        Notion_WP_Plugin::update_setting( 'ai_api_key', sanitize_text_field( $incoming['ai_api_key'] ) );
                }

                wp_safe_redirect( admin_url( 'admin.php?page=notion-wp-settings&updated=1' ) );
                exit;
        }

        /* ---------------------------------------------------------------------
         * 经典编辑器属性元框（U6 F-0981）+ 列表自定义列
         * ------------------------------------------------------------------ */

        /**
         * 注册属性元框。
         */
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
