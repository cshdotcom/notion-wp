<?php
/**
 * 后台完整面板：回收站、修订、审计、Webhook、模板、导入/导出中心、分享、健康检查。
 *
 * 所有写操作统一走 admin_post_nwp_admin_action + nonce + capability 三件套。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Admin_Pages {

        /**
         * 挂载。
         */
        public function register() {
                add_action( 'admin_menu', array( $this, 'menus' ), 20 );
                add_action( 'admin_post_nwp_admin_action', array( $this, 'handle_action' ) );
                add_action( 'admin_post_nwp_export_file', array( $this, 'handle_export_file' ) );
                add_action( 'admin_post_nwp_import_file', array( $this, 'handle_import_file' ) );
                add_action( 'admin_post_nwp_audit_export', array( $this, 'handle_audit_export' ) );
                add_action( 'admin_post_nwp_webhook_test', array( $this, 'handle_webhook_test' ) );
                add_action( 'admin_post_nwp_webhook_settings', array( $this, 'handle_webhook_settings' ) );
                add_action( 'admin_post_nwp_template_action', array( $this, 'handle_template_action' ) );
                add_action( 'admin_enqueue_scripts', array( $this, 'admin_assets' ) );
        }

        /**
         * 导入中心预览脚本（仅在导入中心页加载，省资源）。
         *
         * @param string $hook 当前页面。
         */
        public function admin_assets( $hook ) {
                if ( false !== strpos( (string) $hook, 'notion-wp-import' ) ) {
                        wp_register_script( 'notion-wp-mammoth', NOTION_WP_URL . 'assets/vendor/mammoth/mammoth.browser.min.js', array(), '1.8.0', true );
                        wp_register_script( 'notion-wp-xlsx', NOTION_WP_URL . 'assets/vendor/xlsx/xlsx.full.min.js', array(), '0.18.5', true );
                        wp_register_script( 'notion-wp-import-preview', NOTION_WP_URL . 'assets/js/import-preview.js', array( 'notion-wp-mammoth', 'notion-wp-xlsx' ), NOTION_WP_VERSION, true );
                        wp_enqueue_script( 'notion-wp-import-preview' );
                }
                if ( false !== strpos( (string) $hook, 'notion-wp-export' ) && function_exists( 'wp_enqueue_script_module' ) ) {
                        wp_register_script( 'notion-wp-pdf-preview-config', false, array(), NOTION_WP_VERSION );
                        wp_localize_script(
                                'notion-wp-pdf-preview-config',
                                'NWP_PDF_PREVIEW',
                                array(
                                        'restUrl'   => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                        'workerUrl' => esc_url_raw( NOTION_WP_URL . 'assets/vendor/pdfjs/pdf.worker.min.mjs' ),
                                )
                        );
                        wp_enqueue_script( 'notion-wp-pdf-preview-config' );
                        wp_enqueue_script_module( 'notion-wp-pdf-preview', NOTION_WP_URL . 'assets/js/pdf-preview.js', array(), NOTION_WP_VERSION );
                }
        }

        /**
         * 注册菜单。
         */
        public function menus() {
                if ( ! current_user_can( 'nwp_view_databases' ) ) {
                        return;
                }
                add_submenu_page( 'notion-wp', __( '回收站', 'notion-wp' ), __( '回收站', 'notion-wp' ), 'delete_posts', 'notion-wp-trash', array( $this, 'render_trash_page' ) );
                add_submenu_page( 'notion-wp', __( '修订历史', 'notion-wp' ), __( '修订历史', 'notion-wp' ), 'edit_posts', 'notion-wp-revisions', array( $this, 'render_revisions_page' ) );
                add_submenu_page( 'notion-wp', __( '审计日志', 'notion-wp' ), __( '审计日志', 'notion-wp' ), 'manage_options', 'notion-wp-audit', array( $this, 'render_audit_page' ) );
                add_submenu_page( 'notion-wp', __( 'Webhook', 'notion-wp' ), __( 'Webhook', 'notion-wp' ), 'manage_options', 'notion-wp-webhooks', array( $this, 'render_webhooks_page' ) );
                add_submenu_page( 'notion-wp', __( '模板库', 'notion-wp' ), __( '模板库', 'notion-wp' ), 'nwp_manage_templates', 'notion-wp-templates', array( $this, 'render_templates_page' ) );
                add_submenu_page( 'notion-wp', __( '导入中心', 'notion-wp' ), __( '导入中心', 'notion-wp' ), 'nwp_import', 'notion-wp-import', array( $this, 'render_import_page' ) );
                add_submenu_page( 'notion-wp', __( '导出中心', 'notion-wp' ), __( '导出中心', 'notion-wp' ), 'nwp_export', 'notion-wp-export', array( $this, 'render_export_page' ) );
                add_submenu_page( 'notion-wp', __( '分享链接', 'notion-wp' ), __( '分享链接', 'notion-wp' ), 'nwp_share', 'notion-wp-share', array( $this, 'render_share_page' ) );
                add_submenu_page( 'notion-wp', __( '健康检查', 'notion-wp' ), __( '健康检查', 'notion-wp' ), 'manage_options', 'notion-wp-health', array( $this, 'render_health_page' ) );
        }

        /* ---------------------------------------------------------------------
         * 通用助手
         * ------------------------------------------------------------------- */

        /**
         * 输出提示。
         *
         * @param string $message 消息。
         * @param string $type    类型。
         */
        protected function notice( $message, $type = 'success' ) {
                printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), wp_kses_post( $message ) );
        }

        /**
         * 分页 HTML。
         *
         * @param int $total       总数。
         * @param int $per_page    每页。
         * @param int $current     当前页。
         * @param string $base_url 基础 URL。
         * @return string
         */
        protected function pagination( $total, $per_page, $current, $base_url ) {
                $pages = (int) ceil( max( 1, $total ) / max( 1, $per_page ) );
                if ( $pages <= 1 ) {
                        return '';
                }
                $out = '<div class="tablenav"><div class="tablenav-pages">';
                $out .= sprintf( '<span class="displaying-num">%s</span> ', esc_html( sprintf( _n( '%s 项', '%s 项', $total, 'notion-wp' ), number_format_i18n( $total ) ) ) );
                for ( $i = 1; $i <= $pages; ++$i ) {
                        if ( $i === $current ) {
                                $out .= '<span class="page-numbers current">' . (int) $i . '</span> ';
                        } else {
                                $out .= sprintf( '<a class="page-numbers" href="%s">%d</a> ', esc_url( add_query_arg( 'paged', $i, $base_url ) ), $i );
                        }
                        if ( $i >= 10 ) {
                                break;
                        }
                }
                $out .= '</div></div>';
                return $out;
        }

        /**
         * 当前页码。
         *
         * @return int
         */
        protected function paged() {
                return isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        /* ---------------------------------------------------------------------
         * 回收站（2.1 重构：数据库回收站为主，内容回收站指向 WP 原生）
         * ------------------------------------------------------------------- */

        /**
         * 回收站页面。
         *
         * 被删除的数据库（含视图快照）在这里恢复；文章/页面/行的删除
         * 直接使用 WordPress 自带的回收站（文章列表 → 回收站），不再重复造一份。
         */
        public function render_trash_page() {
                $per_page = 20;
                $databases = get_posts(
                        array(
                                'post_type'      => 'nwp_database',
                                'post_status'    => 'trash',
                                'posts_per_page' => $per_page,
                                'paged'          => $this->paged(),
                                'orderby'        => 'modified',
                                'order'          => 'DESC',
                        )
                );
                $total = (int) wp_count_posts( 'nwp_database' )->trash;
                $base  = admin_url( 'admin.php?page=notion-wp-trash' );
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '回收站', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( '被删除的数据库会保存在这里（视图与配置随快照一起保存），可随时恢复；永久删除不可撤销。', 'notion-wp' ); ?></p>
                        <table class="wp-list-table widefat fixed striped">
                                <thead><tr><th><?php esc_html_e( '数据库', 'notion-wp' ); ?></th><th><?php esc_html_e( '内容类型', 'notion-wp' ); ?></th><th><?php esc_html_e( '删除时间', 'notion-wp' ); ?></th><th><?php esc_html_e( '视图快照', 'notion-wp' ); ?></th><th><?php esc_html_e( '操作', 'notion-wp' ); ?></th></tr></thead>
                                <tbody>
                                <?php if ( empty( $databases ) ) : ?>
                                        <tr><td colspan="5"><?php esc_html_e( '回收站是空的。', 'notion-wp' ); ?></td></tr>
                                <?php else : foreach ( $databases as $database ) : ?>
                                        <?php
                                        $snapshot = get_post_meta( $database->ID, '_nwp_trash_snapshot', true );
                                        $views    = $snapshot ? json_decode( (string) $snapshot, true ) : array();
                                        $view_cnt = is_array( $views ) && ! empty( $views['views'] ) ? count( $views['views'] ) : 0;
                                        $post_type = get_post_meta( $database->ID, '_nwp_post_type', true );
                                        ?>
                                        <tr>
                                                <td><strong><?php echo esc_html( $database->post_title ?: __( '（无标题）', 'notion-wp' ) ); ?></strong></td>
                                                <td><code><?php echo esc_html( (string) $post_type ); ?></code></td>
                                                <td><?php echo esc_html( $database->post_modified ); ?></td>
                                                <td><?php echo esc_html( sprintf( /* translators: %d: 视图数 */ __( '%d 个视图', 'notion-wp' ), $view_cnt ) ); ?></td>
                                                <td>
                                                        <?php if ( current_user_can( 'nwp_manage_databases' ) ) : ?>
                                                                <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_admin_action&nwp_do=database_restore&post_id=' . $database->ID ), 'nwp_admin_action' ) ); ?>"><?php esc_html_e( '恢复数据库', 'notion-wp' ); ?></a>
                                                                <a class="button button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_admin_action&nwp_do=database_purge&post_id=' . $database->ID ), 'nwp_admin_action' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( '永久删除会连同库里的所有行一起删除，确定吗？', 'notion-wp' ) ); ?>');"><?php esc_html_e( '永久删除', 'notion-wp' ); ?></a>
                                                        <?php endif; ?>
                                                </td>
                                        </tr>
                                <?php endforeach; endif; ?>
                                </tbody>
                        </table>
                        <?php echo wp_kses_post( $this->pagination( $total, $per_page, $this->paged(), $base ) ); ?>

                        <h2><?php esc_html_e( '内容回收站（文章 / 页面 / 行）', 'notion-wp' ); ?></h2>
                        <p class="description"><?php esc_html_e( '内容删除直接使用 WordPress 自带的回收站（30 天自动清理），点击下面的类型前往：', 'notion-wp' ); ?></p>
                        <p>
                                <a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_status=trash&post_type=post' ) ); ?>"><?php esc_html_e( '文章回收站', 'notion-wp' ); ?></a>
                                <a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_status=trash&post_type=page' ) ); ?>"><?php esc_html_e( '页面回收站', 'notion-wp' ); ?></a>
                                <?php foreach ( Notion_WP_Post_Types::all_databases() as $db ) : ?>
                                        <?php $type_obj = get_post_type_object( $db['post_type'] ); ?>
                                        <?php if ( $type_obj && 'nwp_database' !== $db['post_type'] ) : ?>
                                                <a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_status=trash&post_type=' . rawurlencode( $db['post_type'] ) ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: 数据库名 */ __( '%s 的回收站', 'notion-wp' ), $db['title'] ) ); ?></a>
                                        <?php endif; ?>
                                <?php endforeach; ?>
                        </p>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 修订
         * ------------------------------------------------------------------- */

        /**
         * 修订页面。
         */
        public function render_revisions_page() {
                $post_id = isset( $_GET['post_id'] ) ? (int) $_GET['post_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $from    = isset( $_GET['from'] ) ? (int) $_GET['from'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $to      = isset( $_GET['to'] ) ? (int) $_GET['to'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $revisions = $post_id ? Notion_WP_Page_Tools::revisions( $post_id ) : array();
                $diff      = $from ? Notion_WP_Page_Tools::compare_revisions( $from, $to ) : '';
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '修订历史', 'notion-wp' ); ?></h1>
                        <form method="get" class="nwp-filter-bar">
                                <input type="hidden" name="page" value="notion-wp-revisions" />
                                <label><?php esc_html_e( '内容 ID', 'notion-wp' ); ?> <input type="number" name="post_id" value="<?php echo esc_attr( $post_id ); ?>" min="1" /></label>
                                <?php submit_button( __( '查看', 'notion-wp' ), 'secondary', '', false ); ?>
                        </form>
                        <?php if ( $post_id ) : ?>
                                <h2><?php echo esc_html( get_the_title( $post_id ) ); ?></h2>
                                <?php if ( empty( $revisions ) ) : ?>
                                        <p><?php esc_html_e( '暂无修订。', 'notion-wp' ); ?></p>
                                <?php else : ?>
                                        <table class="wp-list-table widefat fixed striped">
                                                <thead><tr><th><?php esc_html_e( '时间', 'notion-wp' ); ?></th><th><?php esc_html_e( '作者', 'notion-wp' ); ?></th><th><?php esc_html_e( '摘要', 'notion-wp' ); ?></th><th><?php esc_html_e( '操作', 'notion-wp' ); ?></th></tr></thead>
                                                <tbody>
                                                <?php foreach ( $revisions as $revision ) : ?>
                                                        <tr>
                                                                <td><?php echo esc_html( $revision['date'] ); ?></td>
                                                                <td><?php echo esc_html( $revision['author'] ); ?></td>
                                                                <td><?php echo esc_html( $revision['excerpt'] ); ?></td>
                                                                <td>
                                                                        <a class="button" href="<?php echo esc_url( add_query_arg( array( 'post_id' => $post_id, 'from' => $revision['id'], 'to' => 0 ), admin_url( 'admin.php?page=notion-wp-revisions' ) ) ); ?>"><?php esc_html_e( '与当前比较', 'notion-wp' ); ?></a>
                                                                        <a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_admin_action&nwp_do=revision_restore&post_id=' . $post_id . '&revision_id=' . $revision['id'] ), 'nwp_admin_action' ) ); ?>"><?php esc_html_e( '恢复此版本', 'notion-wp' ); ?></a>
                                                                </td>
                                                        </tr>
                                                <?php endforeach; ?>
                                                </tbody>
                                        </table>
                                <?php endif; ?>
                                <?php if ( $diff ) : ?>
                                        <h2><?php esc_html_e( '差异', 'notion-wp' ); ?></h2>
                                        <?php echo wp_kses_post( $diff ); ?>
                                <?php endif; ?>
                        <?php endif; ?>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 审计日志
         * ------------------------------------------------------------------- */

        /**
         * 审计页面。
         */
        public function render_audit_page() {
                global $wpdb;
                $table   = Notion_WP_Install::table( 'nwp_audit_log' );
                $per_page = 30;
                $paged   = $this->paged();
                $offset  = ( $paged - 1 ) * $per_page;
                $action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $where   = '1=1';
                $args    = array();
                if ( '' !== $action ) {
                        $where .= ' AND action = %s';
                        $args[] = $action;
                }
                $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $actions = $wpdb->get_col( "SELECT DISTINCT action FROM {$table} ORDER BY action" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '审计日志', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( '记录开关变更、库结构变更、批量删除、成员与分享操作；保留 90 天。', 'notion-wp' ); ?></p>
                        <form method="get" class="nwp-filter-bar">
                                <input type="hidden" name="page" value="notion-wp-audit" />
                                <label><?php esc_html_e( '动作', 'notion-wp' ); ?>
                                        <select name="action">
                                                <option value=""><?php esc_html_e( '全部', 'notion-wp' ); ?></option>
                                                <?php foreach ( $actions as $a ) : ?>
                                                        <option value="<?php echo esc_attr( $a ); ?>" <?php selected( $a, $action ); ?>><?php echo esc_html( $a ); ?></option>
                                                <?php endforeach; ?>
                                        </select>
                                </label>
                                <?php submit_button( __( '筛选', 'notion-wp' ), 'secondary', '', false ); ?>
                                <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_audit_export' ), 'nwp_audit_export' ) ); ?>"><?php esc_html_e( '导出 CSV', 'notion-wp' ); ?></a>
                        </form>
                        <table class="wp-list-table widefat fixed striped">
                                <thead><tr><th>ID</th><th><?php esc_html_e( '时间', 'notion-wp' ); ?></th><th><?php esc_html_e( '用户', 'notion-wp' ); ?></th><th><?php esc_html_e( '动作', 'notion-wp' ); ?></th><th><?php esc_html_e( '对象', 'notion-wp' ); ?></th><th><?php esc_html_e( '详情', 'notion-wp' ); ?></th></tr></thead>
                                <tbody>
                                <?php if ( empty( $rows ) ) : ?>
                                        <tr><td colspan="6"><?php esc_html_e( '暂无记录。', 'notion-wp' ); ?></td></tr>
                                <?php else : foreach ( $rows as $row ) : ?>
                                        <tr>
                                                <td><?php echo (int) $row['id']; ?></td>
                                                <td><?php echo esc_html( $row['created_at'] ); ?></td>
                                                <td><?php echo esc_html( get_userdata( (int) $row['user_id'] ) ? get_userdata( (int) $row['user_id'] )->display_name : __( '系统', 'notion-wp' ) ); ?></td>
                                                <td><code><?php echo esc_html( $row['action'] ); ?></code></td>
                                                <td><?php echo esc_html( $row['object_type'] . '#' . $row['object_id'] ); ?></td>
                                                <td><code><?php echo esc_html( mb_substr( (string) $row['detail'], 0, 120 ) ); ?></code></td>
                                        </tr>
                                <?php endforeach; endif; ?>
                                </tbody>
                        </table>
                        <?php echo wp_kses_post( $this->pagination( $total, $per_page, $paged, admin_url( 'admin.php?page=notion-wp-audit&action=' . rawurlencode( $action ) ) ) ); ?>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * Webhook
         * ------------------------------------------------------------------- */

        /**
         * Webhook 页面（2.1：多端点管理）。
         */
        public function render_webhooks_page() {
                global $wpdb;
                $endpoints = Notion_WP_Webhooks::endpoints();
                $events    = Notion_WP_Webhooks::events();
                $log_on    = (bool) Notion_WP_Plugin::get_setting( 'webhook_log', 1 );
                $table     = Notion_WP_Install::table( 'nwp_webhook_events' );
                $log_filter = isset( $_GET['nwp_target'] ) ? esc_url_raw( wp_unslash( $_GET['nwp_target'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                if ( $log_filter ) {
                        $events_log = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE target_url = %s ORDER BY id DESC LIMIT 30", $log_filter ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                } else {
                        $events_log = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 30", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                }
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( 'Webhook', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( "支持配置多个端点；行写入/删除时向各端点推送带 HMAC 签名的 JSON 事件，可按端点订阅事件。", 'notion-wp' ); ?></p>
                        <?php if ( isset( $_GET['nwp_webhook'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Webhook 设置已保存。', 'notion-wp' ); ?></p></div>
                        <?php endif; ?>

                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="nwp-webhooks-form">
                                <input type="hidden" name="action" value="nwp_webhook_settings" />
                                <?php wp_nonce_field( 'nwp_webhook_settings' ); ?>
                                <table class="wp-list-table widefat fixed striped nwp-webhook-table">
                                        <thead><tr>
                                                <th style="width:16%"><?php esc_html_e( '标签', 'notion-wp' ); ?></th>
                                                <th style="width:28%"><?php esc_html_e( 'Webhook 地址', 'notion-wp' ); ?></th>
                                                <th style="width:20%"><?php esc_html_e( '签名密钥', 'notion-wp' ); ?></th>
                                                <th style="width:26%"><?php esc_html_e( '订阅事件', 'notion-wp' ); ?></th>
                                                <th style="width:10%"><?php esc_html_e( '启用', 'notion-wp' ); ?></th>
                                        </tr></thead>
                                        <tbody id="nwp-webhook-rows">
                                        <?php $i = 0; foreach ( $endpoints as $endpoint ) : ?>
                                                <?php $this->render_webhook_row( $i++, $endpoint, $events ); ?>
                                        <?php endforeach; ?>
                                        </tbody>
                                </table>
                                <p>
                                        <button type="button" class="button" id="nwp-webhook-add"><?php esc_html_e( '+ 添加端点', 'notion-wp' ); ?></button>
                                        <label style="margin-left:12px;"><input type="checkbox" name="webhook_log" value="1" <?php checked( $log_on ); ?> /> <?php esc_html_e( '记录常规投递日志（保留 30 天）', 'notion-wp' ); ?></label>
                                </p>
                                <p class="description"><?php esc_html_e( '签名请求头：X-NWP-Signature = sha256=HMAC_SHA256(body, secret)。订阅事件留空 = 接收全部事件。最多 10 个端点。', 'notion-wp' ); ?></p>
                                <?php submit_button( __( '保存全部端点', 'notion-wp' ) ); ?>
                        </form>

                        <h2><?php esc_html_e( '最近投递', 'notion-wp' ); ?></h2>
                        <table class="wp-list-table widefat fixed striped">
                                <thead><tr><th>ID</th><th><?php esc_html_e( '事件', 'notion-wp' ); ?></th><th><?php esc_html_e( '目标', 'notion-wp' ); ?></th><th><?php esc_html_e( '状态', 'notion-wp' ); ?></th><th><?php esc_html_e( '状态码', 'notion-wp' ); ?></th><th><?php esc_html_e( '时间', 'notion-wp' ); ?></th></tr></thead>
                                <tbody>
                                <?php if ( empty( $events_log ) ) : ?>
                                        <tr><td colspan="6"><?php esc_html_e( '暂无投递记录。', 'notion-wp' ); ?></td></tr>
                                <?php else : foreach ( $events_log as $event ) : ?>
                                        <tr><td><?php echo (int) $event['id']; ?></td><td><code><?php echo esc_html( $event['event'] ); ?></code></td><td><?php echo esc_html( mb_substr( (string) $event['target_url'], 0, 60 ) ); ?></td><td><?php echo esc_html( (string) $event['status'] ); ?></td><td><?php echo esc_html( (string) $event['response_code'] ); ?></td><td><?php echo esc_html( $event['created_at'] ); ?></td></tr>
                                <?php endforeach; endif; ?>
                                </tbody>
                        </table>
                        <?php if ( $log_filter ) : ?>
                                <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-webhooks' ) ); ?>"><?php esc_html_e( '← 查看全部目标的投递', 'notion-wp' ); ?></a></p>
                        <?php endif; ?>
                </div>
                <script>
                ( function () {
                        'use strict';
                        var addBtn = document.getElementById( 'nwp-webhook-add' );
                        if ( ! addBtn ) { return; }
                        addBtn.addEventListener( 'click', function () {
                                var rows = document.getElementById( 'nwp-webhook-rows' );
                                if ( rows.children.length >= 10 ) {
                                        window.alert( '<?php echo esc_js( __( '最多 10 个端点。', 'notion-wp' ) ); ?>' );
                                        return;
                                }
                                var tr = document.createElement( 'tr' );
                                tr.innerHTML = <?php echo wp_json_encode( $this->webhook_row_html( '__i__', array(), $events ) ); ?>;
                                tr.innerHTML = tr.innerHTML.split( '__i__' ).join( String( rows.children.length ) );
                                rows.appendChild( tr );
                        } );
                } )();
                </script>
                <?php
        }

        /**
         * 输出单行端点表单（已有端点）。
         *
         * @param int   $i        行号。
         * @param array $endpoint 端点。
         * @param array $events   事件表。
         */
        protected function render_webhook_row( $i, $endpoint, $events ) {
                echo '<tr>' . $this->webhook_row_html( $i, $endpoint, $events ) . '</tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内部已转义。
        }

        /**
         * 单行端点表单 HTML（内部已转义；__i__ 占位供前端复制新行）。
         *
         * @param int|string $i        行号或占位符。
         * @param array      $endpoint 端点。
         * @param array      $events   事件表。
         * @return string
         */
        protected function webhook_row_html( $i, $endpoint, $events ) {
                $url    = isset( $endpoint['url'] ) ? (string) $endpoint['url'] : '';
                $label  = isset( $endpoint['label'] ) ? (string) $endpoint['label'] : '';
                $secret = isset( $endpoint['secret'] ) ? (string) $endpoint['secret'] : '';
                $subs   = isset( $endpoint['events'] ) ? (array) $endpoint['events'] : array();
                $on     = ! isset( $endpoint['enabled'] ) || $endpoint['enabled'];

                $html  = '<td><input type="text" class="regular-text" name="webhooks[' . esc_attr( $i ) . '][label]" value="' . esc_attr( $label ) . '" placeholder="' . esc_attr__( '如：Zapier', 'notion-wp' ) . '" /></td>';
                $html .= '<td><input type="url" class="regular-text" name="webhooks[' . esc_attr( $i ) . '][url]" value="' . esc_attr( $url ) . '" placeholder="https://example.com/hook" required /><br />';  // phpcs:ignore WordPress.WP.EnqueuedResourceParameters
                if ( '' !== $url ) {
                        $html .= '<a class="button button-small" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_webhook_test&index=' . $i ), 'nwp_webhook_test' ) ) . '">' . esc_html__( '发送测试事件', 'notion-wp' ) . '</a>';
                }
                $html .= '</td>';
                $html .= '<td><input type="text" class="regular-text" name="webhooks[' . esc_attr( $i ) . '][secret]" value="' . esc_attr( $secret ) . '" autocomplete="off" /></td>';
                $html .= '<td><fieldset>';
                foreach ( $events as $key => $event_label ) {
                        $html .= '<label style="display:inline-block;margin-right:10px;"><input type="checkbox" name="webhooks[' . esc_attr( $i ) . '][events][]" value="' . esc_attr( $key ) . '" ' . checked( in_array( $key, $subs, true ), true, false ) . ' /> ' . esc_html( $event_label ) . '</label>';
                }
                $html .= '</fieldset></td>';
                $html .= '<td><input type="checkbox" name="webhooks[' . esc_attr( $i ) . '][enabled]" value="1" ' . checked( $on, true, false ) . ' /></td>';
                return $html;
        }

        /* ---------------------------------------------------------------------
         * 模板库
         * ------------------------------------------------------------------- */

        /**
         * 模板页面。
         */
        public function render_templates_page() {
                $library = Notion_WP_Templates::library();
                $editing = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $template = $editing && isset( $library[ $editing ] ) ? $library[ $editing ] : null;
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '模板库', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( '模板可插入编辑器，也可作为新建页面的起点。', 'notion-wp' ); ?></p>
                        <div class="nwp-template-grid">
                                <?php foreach ( $library as $slug => $item ) : ?>
                                        <div class="nwp-template-card">
                                                <h3><?php echo esc_html( $item['name'] ); ?></h3>
                                                <p><?php echo esc_html( $item['description'] ); ?></p>
                                                <span class="nwp-template-type"><?php echo esc_html( isset( $item['type'] ) ? $item['type'] : 'page' ); ?></span>
                                                <p>
                                                        <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-templates&edit=' . rawurlencode( $slug ) ) ); ?>"><?php esc_html_e( '查看', 'notion-wp' ); ?></a>
                                                        <?php if ( current_user_can( 'nwp_manage_templates' ) ) : ?>
                                                                <a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_template_action&nwp_do=export&slug=' . rawurlencode( $slug ) ), 'nwp_template_action' ) ); ?>"><?php esc_html_e( '导出', 'notion-wp' ); ?></a>
                                                        <?php endif; ?>
                                                </p>
                                        </div>
                                <?php endforeach; ?>
                        </div>
                        <?php if ( $template ) : ?>
                                <h2><?php echo esc_html( $template['name'] ); ?></h2>
                                <pre class="nwp-template-preview"><?php echo esc_html( $template['content'] ); ?></pre>
                        <?php endif; ?>
                        <?php if ( current_user_can( 'nwp_manage_templates' ) ) : ?>
                                <h2><?php esc_html_e( '导入模板', 'notion-wp' ); ?></h2>
                                <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                        <input type="hidden" name="action" value="nwp_template_action" />
                                        <input type="hidden" name="nwp_do" value="import" />
                                        <?php wp_nonce_field( 'nwp_template_action' ); ?>
                                        <input type="file" name="template_file" accept=".json" required />
                                        <?php submit_button( __( '导入', 'notion-wp' ), 'secondary', 'submit', false ); ?>
                                </form>
                        <?php endif; ?>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 导入中心
         * ------------------------------------------------------------------- */

        /**
         * 导入中心页面。
         */
        public function render_import_page() {
                $databases = Notion_WP_Post_Types::all_databases();
                $report    = get_transient( 'nwp_import_report_' . get_current_user_id() );
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '导入中心', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( '支持 CSV / TSV / JSON / Markdown / HTML / DOCX / XLSX / ODS / WXR / RSS / OPML / Notion ZIP。', 'notion-wp' ); ?></p>
                        <?php if ( isset( $_GET['nwp_import'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                                <?php $this->notice( isset( $_GET['nwp_summary'] ) ? sanitize_text_field( wp_unslash( $_GET['nwp_summary'] ) ) : __( '导入完成。', 'notion-wp' ), 'ok' === $_GET['nwp_import'] ? 'success' : 'warning' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                        <?php endif; ?>
                        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-import-form">
                                <input type="hidden" name="action" value="nwp_import_file" />
                                <?php wp_nonce_field( 'nwp_import_file' ); ?>
                                <table class="form-table">
                                        <tr><th><label for="nwp-import-db"><?php esc_html_e( '目标数据库', 'notion-wp' ); ?></label></th><td>
                                                <select name="database_id" id="nwp-import-db">
                                                        <option value="0"><?php esc_html_e( '不导入数据库（导入为文章/页面）', 'notion-wp' ); ?></option>
                                                        <?php foreach ( $databases as $id => $db ) : ?>
                                                                <option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $db['title'] ); ?></option>
                                                        <?php endforeach; ?>
                                                </select></td></tr>
                                        <tr><th><label for="nwp-import-file"><?php esc_html_e( '文件', 'notion-wp' ); ?></label></th><td>
                                                <input type="file" name="import_file" id="nwp-import-file" accept=".csv,.tsv,.md,.json,.html,.docx,.xlsx,.ods,.xml,.opml,.txt" required />
                                                <div id="nwp-import-preview" class="nwp-import-preview"></div></td></tr>
                                        <tr><th><?php esc_html_e( '选项', 'notion-wp' ); ?></th><td>
                                                <label><input type="checkbox" name="dry_run" value="1" /> <?php esc_html_e( '仅预览，不写入', 'notion-wp' ); ?></label><br />
                                                <label><input type="checkbox" name="chunked" value="1" checked /> <?php esc_html_e( '大文件使用分片上传', 'notion-wp' ); ?></label></td></tr>
                                </table>
                                <?php submit_button( __( '开始导入', 'notion-wp' ) ); ?>
                        </form>
                        <?php if ( $report ) : ?>
                                <h2><?php esc_html_e( '最近一次结果', 'notion-wp' ); ?></h2>
                                <pre><?php echo esc_html( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
                        <?php endif; ?>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 导出中心
         * ------------------------------------------------------------------- */

        /**
         * 导出中心页面。
         */
        public function render_export_page() {
                $databases = Notion_WP_Post_Types::all_databases();
                $formats   = array(
                        'csv'      => __( 'CSV（带 BOM，Excel 可直接打开）', 'notion-wp' ),
                        'markdown' => __( 'Markdown', 'notion-wp' ),
                        'json'     => __( 'JSON（含结构与属性）', 'notion-wp' ),
                        'html'     => __( 'HTML（完整网页）', 'notion-wp' ),
                        'pdf'      => __( 'PDF（中文字体）', 'notion-wp' ),
                        'docx'     => __( 'DOCX（Word 文档）', 'notion-wp' ),
                );
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '导出中心', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( '导出会按当前用户权限裁剪字段；无权字段不会出现在文件中。', 'notion-wp' ); ?></p>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <input type="hidden" name="action" value="nwp_export_file" />
                                <?php wp_nonce_field( 'nwp_export_file' ); ?>
                                <table class="form-table">
                                        <tr><th><label for="nwp-export-db"><?php esc_html_e( '数据库', 'notion-wp' ); ?></label></th><td>
                                                <select name="database_id" id="nwp-export-db" required>
                                                        <?php foreach ( $databases as $id => $db ) : ?>
                                                                <option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $db['title'] ); ?></option>
                                                        <?php endforeach; ?>
                                                </select></td></tr>
                                        <tr><th><label for="nwp-export-format"><?php esc_html_e( '格式', 'notion-wp' ); ?></label></th><td>
                                                <select name="format" id="nwp-export-format">
                                                        <?php foreach ( $formats as $format => $label ) : ?>
                                                                <option value="<?php echo esc_attr( $format ); ?>"><?php echo esc_html( $label ); ?></option>
                                                        <?php endforeach; ?>
                                                </select></td></tr>
                                        <tr><th><?php esc_html_e( '视图', 'notion-wp' ); ?></th><td>
                                                <select name="view_id">
                                                        <option value="0"><?php esc_html_e( '默认视图', 'notion-wp' ); ?></option>
                                                        <?php
                                                        foreach ( $databases as $id => $db ) :
                                                                foreach ( Notion_WP_Views::for_database( (int) $id ) as $view ) :
                                                                        printf( '<option value="%1$d">%2$s · %3$s</option>', (int) $view['id'], esc_html( $db['title'] ), esc_html( $view['name'] ) );
                                                                endforeach;
                                                        endforeach;
                                                        ?>
                                                </select></td></tr>
                                </table>
                                <?php submit_button( __( '导出', 'notion-wp' ) ); ?>
                                <p>
                                        <button type="button" id="nwp-pdf-preview" class="button"><?php esc_html_e( '预览 PDF', 'notion-wp' ); ?></button>
                                        <span class="description"><?php esc_html_e( '只渲染第一页，完整导出请用上面的“导出”。', 'notion-wp' ); ?></span>
                                </p>
                                <div id="nwp-pdf-canvas" class="nwp-pdf-canvas"></div>
                        </form>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 分享链接
         * ------------------------------------------------------------------- */

        /**
         * 分享页面（2.1 增强：完整管理——改权限 / 改有效期 / 删除 / 筛选；普通用户只看自己的）。
         */
        public function render_share_page() {
                $is_manager = current_user_can( 'manage_options' ) || current_user_can( 'edit_others_posts' );
                $filter_scope  = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $filter_search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $editing  = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $edit_idx = isset( $_GET['index'] ) ? absint( $_GET['index'] ) : -1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $created_url = get_transient( 'nwp_share_link_' . get_current_user_id() );

                $posts = get_posts(
                        array(
                                'post_type'      => array( 'post', 'page', 'nwp_database' ),
                                'post_status'    => 'any',
                                'posts_per_page' => 200,
                                'meta_key'       => '_nwp_share_tokens',
                                's'              => $filter_search,
                        )
                );
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '分享链接', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( '令牌只读、可撤销、可过期；明文只在生成时显示一次。', 'notion-wp' ); ?></p>

                        <?php if ( $created_url ) : ?>
                                <div class="notice notice-success is-dismissible"><p>
                                        <?php esc_html_e( '新链接（只显示这一次，请复制保存）：', 'notion-wp' ); ?>
                                        <input type="text" readonly class="regular-text" value="<?php echo esc_url( $created_url ); ?>" onclick="this.select();" />
                                </p></div>
                                <?php delete_transient( 'nwp_share_link_' . get_current_user_id() ); ?>
                        <?php endif; ?>

                        <form method="get" class="nwp-filter-bar">
                                <input type="hidden" name="page" value="notion-wp-share" />
                                <input type="search" name="s" placeholder="<?php esc_attr_e( '按对象标题搜索…', 'notion-wp' ); ?>" value="<?php echo esc_attr( $filter_search ); ?>" />
                                <select name="scope">
                                        <option value=""><?php esc_html_e( '全部范围', 'notion-wp' ); ?></option>
                                        <?php foreach ( Notion_WP_Share_Tokens::scopes() as $key => $label ) : ?>
                                                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $filter_scope ); ?>><?php echo esc_html( $label ); ?></option>
                                        <?php endforeach; ?>
                                </select>
                                <?php submit_button( __( '筛选', 'notion-wp' ), 'secondary', '', false ); ?>
                        </form>

                        <table class="wp-list-table widefat fixed striped">
                                <thead><tr><th><?php esc_html_e( '对象', 'notion-wp' ); ?></th><th><?php esc_html_e( '类型', 'notion-wp' ); ?></th><th><?php esc_html_e( '范围', 'notion-wp' ); ?></th><th><?php esc_html_e( '标签', 'notion-wp' ); ?></th><th><?php esc_html_e( '创建者', 'notion-wp' ); ?></th><th><?php esc_html_e( '过期', 'notion-wp' ); ?></th><th><?php esc_html_e( '使用', 'notion-wp' ); ?></th><th><?php esc_html_e( '状态', 'notion-wp' ); ?></th><th><?php esc_html_e( '操作', 'notion-wp' ); ?></th></tr></thead>
                                <tbody>
                                <?php if ( empty( $posts ) ) : ?>
                                        <tr><td colspan="9"><?php esc_html_e( '暂无分享链接。', 'notion-wp' ); ?></td></tr>
                                <?php
                                else :
                                        foreach ( $posts as $post ) :
                                                foreach ( Notion_WP_Share_Tokens::all( $post->ID ) as $index => $token ) :
                                                        $is_mine = empty( $token['created_by'] ) || (int) $token['created_by'] === get_current_user_id();
                                                        if ( ! $is_manager && ! $is_mine && ! current_user_can( 'edit_post', $post->ID ) ) {
                                                                continue; // 普通用户只看自己创建 / 自己可编辑对象的令牌。
                                                        }
                                                        if ( $filter_scope && ( isset( $token['scope'] ) ? $token['scope'] : 'read' ) !== $filter_scope ) {
                                                                continue;
                                                        }
                                                        $expired = ! empty( $token['expires'] ) && time() > (int) $token['expires'];
                                                        $revoked = ! empty( $token['revoked'] );
                                                        $scope   = isset( $token['scope'] ) ? $token['scope'] : 'read';
                                                        $is_editing = $editing === (int) $post->ID && $edit_idx === $index;
                                                        ?>
                                                        <tr<?php echo $revoked ? ' style="opacity:.55;"' : ''; ?>>
                                                                <td><strong><?php echo esc_html( $post->post_title ); ?></strong></td>
                                                                <td><code><?php echo esc_html( isset( $token['type'] ) ? $token['type'] : 'page' ); ?></code></td>
                                                                <td><?php echo esc_html( Notion_WP_Share_Tokens::scopes()[ $scope ] ?? $scope ); ?></td>
                                                                <td><?php echo esc_html( isset( $token['label'] ) ? $token['label'] : '—' ); ?></td>
                                                                <td><?php echo esc_html( get_the_author_meta( 'display_name', isset( $token['created_by'] ) ? (int) $token['created_by'] : 0 ) ?: '—' ); ?></td>
                                                                <td><?php echo ! empty( $token['expires'] ) ? esc_html( date_i18n( 'Y-m-d H:i', (int) $token['expires'] ) ) : esc_html__( '永不过期', 'notion-wp' ); ?></td>
                                                                <td><?php echo (int) ( isset( $token['uses'] ) ? $token['uses'] : 0 ); ?><?php echo ! empty( $token['max_uses'] ) ? ' / ' . (int) $token['max_uses'] : ''; ?></td>
                                                                <td>
                                                                        <?php if ( $revoked ) : ?>
                                                                                <span class="nwp-status-fail"><?php esc_html_e( '已撤销', 'notion-wp' ); ?></span>
                                                                        <?php elseif ( $expired ) : ?>
                                                                                <span class="nwp-status-fail"><?php esc_html_e( '已过期', 'notion-wp' ); ?></span>
                                                                        <?php else : ?>
                                                                                <span class="nwp-status-ok"><?php esc_html_e( '生效中', 'notion-wp' ); ?></span>
                                                                        <?php endif; ?>
                                                                </td>
                                                                <td class="nwp-row-actions">
                                                                        <?php if ( $is_editing ) : ?>
                                                                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nwp-inline-form">
                                                                                        <input type="hidden" name="action" value="nwp_admin_action" />
                                                                                        <input type="hidden" name="nwp_do" value="share_update" />
                                                                                        <input type="hidden" name="post_id" value="<?php echo (int) $post->ID; ?>" />
                                                                                        <input type="hidden" name="index" value="<?php echo (int) $index; ?>" />
                                                                                        <?php wp_nonce_field( 'nwp_admin_action' ); ?>
                                                                                        <select name="scope">
                                                                                                <?php foreach ( Notion_WP_Share_Tokens::scopes() as $key => $label ) : ?>
                                                                                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $scope ); ?>><?php echo esc_html( $label ); ?></option>
                                                                                                <?php endforeach; ?>
                                                                                        </select>
                                                                                        <input type="number" name="expires_days" min="0" value="<?php echo ! empty( $token['expires'] ) ? max( 0, (int) ceil( ( (int) $token['expires'] - time() ) / DAY_IN_SECONDS ) ) : 0; ?>" title="<?php esc_attr_e( '剩余天数（0 = 永不过期）', 'notion-wp' ); ?>" style="width:80px;" />
                                                                                        <input type="number" name="max_uses" min="0" value="<?php echo (int) ( isset( $token['max_uses'] ) ? $token['max_uses'] : 0 ); ?>" title="<?php esc_attr_e( '次数上限（0 = 不限）', 'notion-wp' ); ?>" style="width:80px;" />
                                                                                        <button type="submit" class="button button-primary button-small"><?php esc_html_e( '保存', 'notion-wp' ); ?></button>
                                                                                        <a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-share' ) ); ?>"><?php esc_html_e( '取消', 'notion-wp' ); ?></a>
                                                                                </form>
                                                                        <?php else : ?>
                                                                                <a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-share&edit=' . $post->ID . '&index=' . $index ) ); ?>"><?php esc_html_e( '改权限', 'notion-wp' ); ?></a>
                                                                                <?php if ( ! $revoked ) : ?>
                                                                                        <a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_admin_action&nwp_do=share_revoke&post_id=' . $post->ID . '&index=' . $index ), 'nwp_admin_action' ) ); ?>"><?php esc_html_e( '撤销', 'notion-wp' ); ?></a>
                                                                                <?php endif; ?>
                                                                                <a class="button button-small button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_admin_action&nwp_do=share_delete&post_id=' . $post->ID . '&index=' . $index ), 'nwp_admin_action' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( '从列表删除这条分享记录？', 'notion-wp' ) ); ?>');"><?php esc_html_e( '删除', 'notion-wp' ); ?></a>
                                                                        <?php endif; ?>
                                                                </td>
                                                        </tr>
                                                        <?php
                                                endforeach;
                                        endforeach;
                                endif;
                                ?>
                                </tbody>
                        </table>

                        <h2><?php esc_html_e( '新建分享链接', 'notion-wp' ); ?></h2>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <input type="hidden" name="action" value="nwp_admin_action" />
                                <input type="hidden" name="nwp_do" value="share_create" />
                                <?php wp_nonce_field( 'nwp_admin_action' ); ?>
                                <table class="form-table">
                                        <tr><th><label for="nwp-share-post"><?php esc_html_e( '分享对象', 'notion-wp' ); ?></label></th><td>
                                                <select name="post_id" id="nwp-share-post" required>
                                                        <option value=""><?php esc_html_e( '选择内容…', 'notion-wp' ); ?></option>
                                                        <?php
                                                        $candidates = get_posts(
                                                                array(
                                                                        'post_type'      => array( 'post', 'page', 'nwp_database' ),
                                                                        'post_status'    => 'any',
                                                                        'posts_per_page' => 100,
                                                                        'orderby'        => 'modified',
                                                                        'order'          => 'DESC',
                                                                )
                                                        );
                                                        foreach ( $candidates as $candidate ) :
                                                                if ( ! current_user_can( 'read_post', $candidate->ID ) ) {
                                                                        continue;
                                                                }
                                                                ?>
                                                                <option value="<?php echo (int) $candidate->ID; ?>"><?php echo esc_html( get_the_title( $candidate ) . '（' . $candidate->post_type . ' #' . $candidate->ID . '）' ); ?></option>
                                                        <?php endforeach; ?>
                                                </select>
                                                <p class="description"><?php esc_html_e( '只列出你有权查看的内容；也可以直接在编辑器发布面板或前台生成分享。', 'notion-wp' ); ?></p>
                                        </td></tr>
                                        <tr><th><label for="nwp-share-label"><?php esc_html_e( '标签（可选）', 'notion-wp' ); ?></label></th><td><input type="text" name="label" id="nwp-share-label" class="regular-text" placeholder="<?php esc_attr_e( '如：发给客户的预览链接', 'notion-wp' ); ?>" /></td></tr>
                                        <tr><th><label for="nwp-share-scope"><?php esc_html_e( '范围', 'notion-wp' ); ?></label></th><td>
                                                <select name="scope" id="nwp-share-scope">
                                                        <?php foreach ( Notion_WP_Share_Tokens::scopes() as $key => $label ) : ?>
                                                                <option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
                                                        <?php endforeach; ?>
                                                </select></td></tr>
                                        <tr><th><label for="nwp-share-exp"><?php esc_html_e( '有效期（天，0 = 永久）', 'notion-wp' ); ?></label></th><td><input type="number" name="expires_in" id="nwp-share-exp" value="7" min="0" /></td></tr>
                                </table>
                                <?php submit_button( __( '生成链接', 'notion-wp' ) ); ?>
                        </form>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 健康检查
         * ------------------------------------------------------------------- */

        /**
         * 健康检查页面。
         */
        public function render_health_page() {
                $checks = array(
                        array( __( 'PHP 版本', 'notion-wp' ), PHP_VERSION, version_compare( PHP_VERSION, '7.4', '>=' ) ),
                        array( __( 'WordPress 版本', 'notion-wp' ), get_bloginfo( 'version' ), version_compare( get_bloginfo( 'version' ), '6.4', '>=' ) ),
                        array( __( 'ZipArchive（DOCX/XLSX/ODS）', 'notion-wp' ), class_exists( 'ZipArchive' ) ? __( '可用', 'notion-wp' ) : __( '缺失', 'notion-wp' ), class_exists( 'ZipArchive' ) ),
                        array( __( 'DOMDocument（导入/导出）', 'notion-wp' ), class_exists( 'DOMDocument' ) ? __( '可用', 'notion-wp' ) : __( '缺失', 'notion-wp' ), class_exists( 'DOMDocument' ) ),
                        array( __( 'mbstring（中文处理）', 'notion-wp' ), extension_loaded( 'mbstring' ) ? __( '可用', 'notion-wp' ) : __( '缺失', 'notion-wp' ), extension_loaded( 'mbstring' ) ),
                        array( __( 'GD/Imagick（图片处理）', 'notion-wp' ), ( extension_loaded( 'gd' ) || extension_loaded( 'imagick' ) ) ? __( '可用', 'notion-wp' ) : __( '缺失', 'notion-wp' ), ( extension_loaded( 'gd' ) || extension_loaded( 'imagick' ) ) ),
                        array( __( '数据表完整', 'notion-wp' ), empty( Notion_WP_Install::missing_tables() ) ? __( '完整', 'notion-wp' ) : implode( ', ', Notion_WP_Install::missing_tables() ), empty( Notion_WP_Install::missing_tables() ) ),
                        array( __( '上传目录可写', 'notion-wp' ), wp_upload_dir()['error'] ? (string) wp_upload_dir()['error'] : __( '可写', 'notion-wp' ), ! wp_upload_dir()['error'] ),
                        array( __( '功能开关数量', 'notion-wp' ), (string) count( Notion_WP_Feature_Registry::defaults() ), true ),
                        array( __( '已注册区块', 'notion-wp' ), (string) count( WP_Block_Type_Registry::get_instance()->get_all_registered() ), true ),
                        array( __( '审计日志保留', 'notion-wp' ), __( '90 天', 'notion-wp' ), true ),
                );
                ?>
                <div class="wrap nwp-admin-wrap">
                        <h1><?php esc_html_e( '健康检查', 'notion-wp' ); ?></h1>
                        <p class="description"><?php esc_html_e( '只读诊断，不自动修复。', 'notion-wp' ); ?></p>
                        <table class="wp-list-table widefat fixed striped">
                                <thead><tr><th><?php esc_html_e( '检查项', 'notion-wp' ); ?></th><th><?php esc_html_e( '结果', 'notion-wp' ); ?></th><th><?php esc_html_e( '状态', 'notion-wp' ); ?></th></tr></thead>
                                <tbody>
                                <?php foreach ( $checks as $check ) : ?>
                                        <tr><td><?php echo esc_html( $check[0] ); ?></td><td><?php echo esc_html( (string) $check[1] ); ?></td><td><?php echo $check[2] ? '<span class="nwp-status-ok">' . esc_html__( '通过', 'notion-wp' ) . '</span>' : '<span class="nwp-status-fail">' . esc_html__( '需处理', 'notion-wp' ) . '</span>'; ?></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                        </table>
                        <h2><?php esc_html_e( '服务器上传限制', 'notion-wp' ); ?></h2>
                        <ul>
                                <li><?php printf( esc_html__( 'upload_max_filesize：%s', 'notion-wp' ), esc_html( (string) ini_get( 'upload_max_filesize' ) ) ); ?></li>
                                <li><?php printf( esc_html__( 'post_max_size：%s', 'notion-wp' ), esc_html( (string) ini_get( 'post_max_size' ) ) ); ?></li>
                                <li><?php printf( esc_html__( 'max_execution_time：%s 秒', 'notion-wp' ), esc_html( (string) ini_get( 'max_execution_time' ) ) ); ?></li>
                                <li><?php printf( esc_html__( '分片大小：%s', 'notion-wp' ), esc_html( size_format( Notion_WP_Upload_Sessions::chunk_size() ) ) ); ?></li>
                        </ul>
                </div>
                <?php
        }

        /* ---------------------------------------------------------------------
         * 处理器
         * ------------------------------------------------------------------- */

        /**
         * 统一动作处理。
         */
        public function handle_action() {
                check_admin_referer( 'nwp_admin_action' );
                $do      = isset( $_GET['nwp_do'] ) ? sanitize_key( wp_unslash( $_GET['nwp_do'] ) ) : ( isset( $_POST['nwp_do'] ) ? sanitize_key( wp_unslash( $_POST['nwp_do'] ) ) : '' );
                $post_id = isset( $_REQUEST['post_id'] ) ? (int) $_REQUEST['post_id'] : 0;
                $back    = wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=notion-wp' );

                switch ( $do ) {
                        case 'database_restore':
                                if ( ! current_user_can( 'nwp_manage_databases' ) ) {
                                        wp_die( esc_html__( '你没有权限恢复数据库。', 'notion-wp' ) );
                                }
                                $result = Notion_WP_Post_Types::restore_database( $post_id );
                                if ( ! is_wp_error( $result ) ) {
                                        Notion_WP_Permissions::audit( 'database_restored', 'database', $post_id );
                                }
                                break;
                        case 'database_purge':
                                if ( ! current_user_can( 'nwp_manage_databases' ) ) {
                                        wp_die( esc_html__( '你没有权限永久删除数据库。', 'notion-wp' ) );
                                }
                                $result = Notion_WP_Post_Types::delete_database( $post_id, 'purge' );
                                if ( ! is_wp_error( $result ) ) {
                                        Notion_WP_Permissions::audit( 'database_purged', 'database', $post_id );
                                }
                                $back = admin_url( 'admin.php?page=notion-wp-trash' );
                                break;
                        case 'trash_restore':
                                if ( ! current_user_can( 'delete_post', $post_id ) ) {
                                        wp_die( esc_html__( '你没有权限恢复这个内容。', 'notion-wp' ) );
                                }
                                $result = Notion_WP_Page_Tools::restore( $post_id );
                                break;
                        case 'trash_purge':
                                if ( ! current_user_can( 'delete_post', $post_id ) ) {
                                        wp_die( esc_html__( '你没有权限永久删除这个内容。', 'notion-wp' ) );
                                }
                                $result = Notion_WP_Page_Tools::purge( $post_id );
                                break;
                        case 'revision_restore':
                                $revision = isset( $_GET['revision_id'] ) ? (int) $_GET['revision_id'] : 0;
                                if ( ! current_user_can( 'edit_post', $post_id ) ) {
                                        wp_die( esc_html__( '你没有权限恢复修订。', 'notion-wp' ) );
                                }
                                $result = Notion_WP_Page_Tools::restore_revision( $post_id, $revision );
                                break;
                        case 'share_create':
                                if ( ! current_user_can( 'nwp_share' ) && ! current_user_can( 'edit_post', $post_id ) ) {
                                        wp_die( esc_html__( '你没有权限分享。', 'notion-wp' ) );
                                }
                                $result = Notion_WP_Share_Tokens::create(
                                        array(
                                                'object_type' => 'page',
                                                'object_id'   => $post_id,
                                                'scope'       => isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'read',
                                                'expires_in'  => isset( $_POST['expires_in'] ) ? DAY_IN_SECONDS * max( 0, (int) $_POST['expires_in'] ) : WEEK_IN_SECONDS,
                                                'label'       => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
                                        )
                                );
                                if ( ! is_wp_error( $result ) && ! empty( $result['url'] ) ) {
                                        set_transient( 'nwp_share_link_' . get_current_user_id(), $result['url'], HOUR_IN_SECONDS );
                                }
                                $back = admin_url( 'admin.php?page=notion-wp-share' );
                                break;
                        case 'share_update':
                                $index = isset( $_POST['index'] ) ? (int) wp_unslash( $_POST['index'] ) : -1;
                                $result = Notion_WP_Share_Tokens::update(
                                        $post_id,
                                        $index,
                                        array(
                                                'scope'     => isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : null,
                                                'expires'   => isset( $_POST['expires_days'] ) ? ( (int) $_POST['expires_days'] > 0 ? time() + DAY_IN_SECONDS * (int) $_POST['expires_days'] : 0 ) : null,
                                                'max_uses'  => isset( $_POST['max_uses'] ) ? max( 0, (int) $_POST['max_uses'] ) : null,
                                        )
                                );
                                $back = admin_url( 'admin.php?page=notion-wp-share' );
                                break;
                        case 'share_delete':
                                $index = isset( $_GET['index'] ) ? (int) $_GET['index'] : -1;
                                $result = Notion_WP_Share_Tokens::remove( $post_id, $index );
                                $back = admin_url( 'admin.php?page=notion-wp-share' );
                                break;
                        case 'share_revoke':
                                $index = isset( $_GET['index'] ) ? (int) $_GET['index'] : -1;
                                if ( ! current_user_can( 'nwp_share' ) && ! current_user_can( 'edit_post', $post_id ) ) {
                                        wp_die( esc_html__( '你没有权限撤销分享。', 'notion-wp' ) );
                                }
                                $tokens = Notion_WP_Share_Tokens::all( $post_id );
                                if ( isset( $tokens[ $index ] ) ) {
                                        $tokens[ $index ]['revoked'] = 1;
                                        update_post_meta( $post_id, Notion_WP_Share_Tokens::META_KEY, wp_json_encode( $tokens, JSON_UNESCAPED_UNICODE ) );
                                }
                                $result = true;
                                break;
                        default:
                                $result = new WP_Error( 'nwp_bad_request', __( '未知操作。', 'notion-wp' ), array( 'status' => 400 ) );
                }

                if ( is_wp_error( $result ) ) {
                        wp_die( esc_html( $result->get_error_message() ) );
                }
                wp_safe_redirect( $back );
                exit;
        }

        /**
         * 导出文件。
         */
        public function handle_export_file() {
                check_admin_referer( 'nwp_export_file' );
                if ( ! current_user_can( 'nwp_export' ) ) {
                        wp_die( esc_html__( '你没有权限导出。', 'notion-wp' ) );
                }
                $database_id = isset( $_POST['database_id'] ) ? (int) $_POST['database_id'] : 0;
                $format      = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'csv';
                $view_id     = isset( $_POST['view_id'] ) ? (int) $_POST['view_id'] : 0;

                require_once NOTION_WP_DIR . 'includes/class-exporter.php';
                switch ( $format ) {
                        case 'pdf':
                                $pdf = Notion_WP_PDF::create();
                                $pdf->render_database( $database_id, array( 'view_id' => $view_id ) );
                                $binary = $pdf->output();
                                header( 'Content-Type: application/pdf' );
                                header( 'Content-Disposition: attachment; filename="database-' . $database_id . '.pdf"' );
                                header( 'Content-Length: ' . strlen( $binary ) );
                                echo $binary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                exit;
                        case 'docx':
                                require_once NOTION_WP_DIR . 'includes/class-exporter-docx.php';
                                $docx = Notion_WP_Exporter_DOCX::database( $database_id, array( 'view_id' => $view_id ) );
                                if ( is_wp_error( $docx ) ) {
                                        wp_die( esc_html( $docx->get_error_message() ) );
                                }
                                header( 'Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
                                header( 'Content-Disposition: attachment; filename="database-' . $database_id . '.docx"' );
                                header( 'Content-Length: ' . strlen( $docx ) );
                                echo $docx; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                exit;
                        case 'html':
                                $html = Notion_WP_Exporter::to_html( $database_id, $view_id );
                                header( 'Content-Type: text/html; charset=utf-8' );
                                header( 'Content-Disposition: attachment; filename="database-' . $database_id . '.html"' );
                                echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                exit;
                        case 'json':
                                $json = Notion_WP_Exporter::to_json( $database_id );
                                header( 'Content-Type: application/json; charset=utf-8' );
                                header( 'Content-Disposition: attachment; filename="database-' . $database_id . '.json"' );
                                echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                exit;
                        case 'markdown':
                                $md = Notion_WP_Exporter::to_markdown( $database_id, $view_id );
                                header( 'Content-Type: text/markdown; charset=utf-8' );
                                header( 'Content-Disposition: attachment; filename="database-' . $database_id . '.md"' );
                                echo $md; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                exit;
                        case 'csv':
                        default:
                                header( 'Content-Type: text/csv; charset=utf-8' );
                                header( 'Content-Disposition: attachment; filename="database-' . $database_id . '.csv"' );
                                echo Notion_WP_Exporter::to_csv( $database_id, $view_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                                exit;
                }
        }

        /**
         * 导入文件。
         */
        public function handle_import_file() {
                check_admin_referer( 'nwp_import_file' );
                if ( ! current_user_can( 'nwp_import' ) ) {
                        wp_die( esc_html__( '你没有权限导入。', 'notion-wp' ) );
                }
                $database_id = isset( $_POST['database_id'] ) ? (int) $_POST['database_id'] : 0;
                $dry_run     = ! empty( $_POST['dry_run'] );
                require_once NOTION_WP_DIR . 'includes/class-importer-all-formats.php';
                $result = Notion_WP_Importer_All_Formats::import_any(
                        isset( $_FILES['import_file'] ) ? wp_unslash( $_FILES['import_file'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                        $database_id,
                        array(
                                'dry_run' => $dry_run,
                                'author'  => get_current_user_id(),
                        )
                );
                if ( is_wp_error( $result ) ) {
                        wp_die( esc_html( $result->get_error_message() ), '', array( 'back_link' => true ) );
                }
                set_transient( 'nwp_import_report_' . get_current_user_id(), $result, HOUR_IN_SECONDS );
                wp_safe_redirect( add_query_arg( 'nwp_import', 'ok', admin_url( 'admin.php?page=notion-wp-import' ) ) );
                exit;
        }

        /**
         * 导出审计 CSV。
         */
        public function handle_audit_export() {
                check_admin_referer( 'nwp_audit_export' );
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( esc_html__( '你没有权限导出审计日志。', 'notion-wp' ) );
                }
                global $wpdb;
                $table = Notion_WP_Install::table( 'nwp_audit_log' );
                $rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 5000", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                header( 'Content-Type: text/csv; charset=utf-8' );
                header( 'Content-Disposition: attachment; filename="notion-wp-audit.csv"' );
                $out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
                fputcsv( $out, array( 'id', 'user_id', 'action', 'object_type', 'object_id', 'detail', 'ip', 'created_at' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
                foreach ( $rows as $row ) {
                        fputcsv( $out, $row ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
                }
                fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
                exit;
        }

        /**
         * 保存多端点 Webhook 设置（2.1）。
         */
        public function handle_webhook_settings() {
                check_admin_referer( 'nwp_webhook_settings' );
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( esc_html__( '你没有权限修改设置。', 'notion-wp' ) );
                }

                $submitted = isset( $_POST['webhooks'] ) && is_array( $_POST['webhooks'] ) ? wp_unslash( $_POST['webhooks'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
                // 未勾选的 enabled 不会出现在 $_POST，这里补齐语义（去掉 = 停用）。
                foreach ( $submitted as $i => $endpoint ) {
                        if ( ! isset( $endpoint['enabled'] ) ) {
                                $submitted[ $i ]['enabled'] = false;
                        }
                }
                Notion_WP_Webhooks::set_endpoints( $submitted );
                Notion_WP_Plugin::update_setting( 'webhook_log', empty( $_POST['webhook_log'] ) ? 0 : 1 );
                // 旧字段清空，避免 endpoints() 双重迁移。
                Notion_WP_Plugin::update_setting( 'webhook_url', '' );
                Notion_WP_Plugin::update_setting( 'webhook_secret', '' );
                wp_safe_redirect( add_query_arg( 'nwp_webhook', 'saved', admin_url( 'admin.php?page=notion-wp-webhooks' ) ) );
                exit;
        }

        /**
         * 发送测试 Webhook（按端点序号，2.1）。
         */
        public function handle_webhook_test() {
                check_admin_referer( 'nwp_webhook_test' );
                if ( ! current_user_can( 'manage_options' ) ) {
                        wp_die( esc_html__( '你没有权限执行此操作。', 'notion-wp' ) );
                }
                $index     = isset( $_GET['index'] ) ? (int) $_GET['index'] : 0;
                $endpoints = Notion_WP_Webhooks::endpoints();
                if ( ! isset( $endpoints[ $index ] ) ) {
                        wp_die( esc_html__( '端点不存在，请先保存。', 'notion-wp' ) );
                }
                $endpoint = $endpoints[ $index ];

                $webhooks = new Notion_WP_Webhooks();
                $code     = $webhooks->send(
                        $endpoint,
                        array( 'event' => 'test', 'target' => $endpoint['url'], 'timestamp' => time(), 'site' => home_url( '/' ) ),
                        true
                );
                wp_safe_redirect( add_query_arg( 'nwp_webhook', $code, wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=notion-wp-webhooks' ) ) );
                exit;
        }

        /**
         * 模板导入/导出。
         */
        public function handle_template_action() {
                check_admin_referer( 'nwp_template_action' );
                if ( ! current_user_can( 'nwp_manage_templates' ) ) {
                        wp_die( esc_html__( '你没有权限管理模板。', 'notion-wp' ) );
                }
                $do = isset( $_REQUEST['nwp_do'] ) ? sanitize_key( wp_unslash( $_REQUEST['nwp_do'] ) ) : '';
                if ( 'export' === $do ) {
                        $slug = isset( $_GET['slug'] ) ? sanitize_key( wp_unslash( $_GET['slug'] ) ) : '';
                        $library = Notion_WP_Templates::library();
                        if ( ! isset( $library[ $slug ] ) ) {
                                wp_die( esc_html__( '模板不存在。', 'notion-wp' ) );
                        }
                        header( 'Content-Type: application/json; charset=utf-8' );
                        header( 'Content-Disposition: attachment; filename="template-' . $slug . '.json"' );
                        echo wp_json_encode( $library[ $slug ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                        exit;
                }
                if ( 'import' === $do ) {
                        $file = isset( $_FILES['template_file'] ) ? $_FILES['template_file'] : array();
                        if ( empty( $file['tmp_name'] ) ) {
                                wp_die( esc_html__( '请选择 JSON 文件。', 'notion-wp' ) );
                        }
                        $data = json_decode( (string) file_get_contents( $file['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
                        if ( ! is_array( $data ) || empty( $data['name'] ) || empty( $data['content'] ) ) {
                                wp_die( esc_html__( '模板 JSON 格式不正确。', 'notion-wp' ) );
                        }
                        $custom = get_option( 'nwp_custom_templates', array() );
                        $custom = is_array( $custom ) ? $custom : array();
                        $slug   = sanitize_title( $data['name'] );
                        $custom[ $slug ] = array(
                                'name'        => sanitize_text_field( $data['name'] ),
                                'description' => isset( $data['description'] ) ? sanitize_text_field( $data['description'] ) : '',
                                'type'        => isset( $data['type'] ) ? sanitize_key( $data['type'] ) : 'page',
                                'content'     => wp_kses_post( $data['content'] ),
                        );
                        update_option( 'nwp_custom_templates', $custom, false );
                        wp_safe_redirect( add_query_arg( 'nwp_template', 'imported', admin_url( 'admin.php?page=notion-wp-templates' ) ) );
                        exit;
                }
                wp_die( esc_html__( '未知模板操作。', 'notion-wp' ) );
        }
}
