<?php
/**
 * 前端渲染：数据库视图（表格/看板/列表/画廊/日历/时间轴/表单/图表）+ 资产加载。
 *
 * 首屏服务端渲染 + 数据属性注水，交互（筛选/分页/行内编辑/拖拽）由
 * frontend.js 通过 REST 完成（文档 §7）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Frontend {

        /**
         * 挂载钩子。
         */
        public function register() {
                add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
                add_filter( 'single_template', array( $this, 'database_template' ) );
                add_filter( 'archive_template', array( $this, 'database_template' ) );
                add_filter( 'the_content', array( 'Notion_WP_Blocks', 'inject_heading_anchors' ), 15 );
                add_filter( 'the_content', array( $this, 'prepend_properties' ), 20 );
                add_filter( 'the_content', array( $this, 'append_backlinks' ), 90 );
                add_action( 'admin_post_nwp_form_submit', array( $this, 'handle_form_submit' ) );
                add_action( 'admin_post_nopriv_nwp_form_submit', array( $this, 'handle_form_submit' ) );
                add_action( 'wp_footer', array( $this, 'floating_create_button' ) );
        }

        /**
         * 前台浮动新建按钮（§6.6 入口 3：有权限用户右下角，可关闭）。
         */
        public function floating_create_button() {
                if ( ! current_user_can( 'nwp_create_entry' ) ) {
                        return;
                }
                $database_id = 0;
                foreach ( Notion_WP_Post_Types::all_databases() as $database ) {
                        $database_id = (int) $database['id'];
                        break;
                }
                if ( ! $database_id ) {
                        return;
                }
                printf(
                        '<button type="button" class="nwp-float-create" data-nwp-float-create data-nwp-db="%d" aria-label="%s"><span aria-hidden="true">＋</span><span class="screen-reader-text">%s</span><span class="nwp-float-dismiss" data-nwp-float-dismiss role="button" aria-label="%s">×</span></button>',
                        (int) $database_id,
                        esc_attr__( '快速新建内容', 'notion-wp' ),
                        esc_html__( '快速新建', 'notion-wp' ),
                        esc_attr__( '关闭浮动按钮', 'notion-wp' )
                );
        }

        /**
         * 注册资产（按需加载：只在包含数据库内容的页面 enqueue，§10.3）。
         */
        public function register_assets() {
                wp_register_style(
                        'notion-wp-frontend',
                        NOTION_WP_URL . 'assets/css/frontend.css',
                        array(),
                        NOTION_WP_VERSION
                );
                wp_register_script(
                        'notion-wp-frontend',
                        NOTION_WP_URL . 'assets/js/frontend.js',
                        array(),
                        NOTION_WP_VERSION,
                        true
                );
                wp_localize_script(
                        'notion-wp-frontend',
                        'NWP_FRONTEND',
                        array(
                                'restUrl'   => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                'nonce'     => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
                                'loggedIn'  => is_user_logged_in(),
                                'canCreate' => current_user_can( 'nwp_create_entry' ),
                                'canEdit'   => current_user_can( 'nwp_edit_entry' ),
                                'i18n'      => array(
                                        'loadMore'      => __( '加载更多', 'notion-wp' ),
                                        'loading'       => __( '加载中…', 'notion-wp' ),
                                        'saveFailed'    => __( '保存失败，已恢复原值。', 'notion-wp' ),
                                        'noResults'     => __( '没有符合条件的内容。清除筛选看看全部。', 'notion-wp' ),
                                        'empty'         => __( '还没有内容。创建第一条，或从 CSV 导入。', 'notion-wp' ),
                                        'networkError'  => __( '网络连接失败。检查网络后重试。', 'notion-wp' ),
                                        'deleted'       => __( '已移入回收站', 'notion-wp' ),
                                        'undo'          => __( '撤销', 'notion-wp' ),
                                        'newEntry'      => __( '新建', 'notion-wp' ),
                                        'titlePlaceholder' => __( '无标题', 'notion-wp' ),
                                        'clearFilters'  => __( '清除筛选', 'notion-wp' ),
                                        'filter'        => __( '筛选', 'notion-wp' ),
                                        'sort'          => __( '排序', 'notion-wp' ),
                                        'search'        => __( '搜索…', 'notion-wp' ),
                                        'localOnly'     => __( '勾选仅在本机生效', 'notion-wp' ),
                                        'confirmDelete' => __( '将删除这条内容，可在回收站恢复。', 'notion-wp' ),
                                        'dragHere'      => __( '拖到这里', 'notion-wp' ),
                                ),
                        )
                );
        }

        /**
         * 数据库整页模板（F-0248）。
         */
        public function database_template( $template ) {
                if ( is_singular( 'nwp_database' ) || is_post_type_archive( 'nwp_database' ) ) {
                        $theme_override = locate_template( 'notion-wp/database.php' ); // 主题可覆盖（F-0947）。
                        if ( $theme_override ) {
                                return $theme_override;
                        }
                        return NOTION_WP_DIR . 'templates/database.php';
                }
                return $template;
        }

        /**
         * 行详情页：顶部属性摘要（设置可关）。
         */
        public function prepend_properties( $content ) {
                if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
                        return $content;
                }
                if ( ! Notion_WP_Plugin::get_setting( 'show_properties_on_single', 1 ) ) {
                        return $content;
                }
                $post = get_post();
                if ( ! $post || ! Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) ) {
                        return $content;
                }
                $database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
                if ( ! $database_id ) {
                        return $content;
                }

                $registry = Notion_WP_Permissions::filter_registry_for_user( Notion_WP_Properties::registry( $database_id ) );
                $rows     = '';
                foreach ( $registry as $key => $prop ) {
                        if ( 'title' === $key ) {
                                continue;
                        }
                        $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                        if ( null === $value || '' === $value || array() === $value || false === $value ) {
                                continue;
                        }
                        $rows .= sprintf(
                                '<div class="nwp-prop-row"><dt>%s</dt><dd>%s</dd></div>',
                                esc_html( $prop['label'] ),
                                Notion_WP_Properties::render_value( $value, $prop )
                        );
                }

                if ( '' === $rows ) {
                        return $content;
                }

                $panel = sprintf(
                        '<section class="nwp-single-properties" aria-label="%s"><dl>%s</dl></section>',
                        esc_attr__( '内容属性', 'notion-wp' ),
                        $rows
                );

                return $panel . $content;
        }

        /**
         * 行详情页：底部反向链接（设置可关）。
         */
        public function append_backlinks( $content ) {
                if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
                        return $content;
                }
                if ( ! Notion_WP_Plugin::get_setting( 'show_backlinks_on_single', 1 ) ) {
                        return $content;
                }
                $post = get_post();
                if ( ! $post || ! Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) ) {
                        return $content;
                }
                $backlinks = Notion_WP_Backlinks::render_backlinks( $post->ID );
                if ( '' === $backlinks ) {
                        return $content;
                }
                return $content . $backlinks;
        }

        /* ---------------------------------------------------------------------
         * 数据库渲染入口（区块 / 短代码 / 整页共用）
         * ------------------------------------------------------------------ */

        /**
         * 渲染一个数据库视图。
         *
         * @param int   $database_id 库 ID。
         * @param int   $view_id     视图 ID（0 = 默认）。
         * @param array $args        {compact, show_toolbar, height}。
         * @return string HTML。
         */
        public static function render_database( $database_id, $view_id = 0, $args = array() ) {
                $database_id = (int) $database_id;
                $database    = get_post( $database_id );

                if ( ! $database || 'nwp_database' !== $database->post_type ) {
                        return self::placeholder_card( __( '数据库不存在', 'notion-wp' ), __( '链接的数据库已被删除或归档。', 'notion-wp' ) );
                }

                // 权限：未登录只看公开库（F-0309 嵌入继承源库权限）。
                $public = 'publish' === $database->post_status;
                if ( ! $public && ! is_user_logged_in() ) {
                        return self::placeholder_card( __( '私密内容', 'notion-wp' ), __( '私密内容，无权查看。', 'notion-wp' ) );
                }
                if ( ! $public && ! current_user_can( 'read_post', $database->ID ) && (int) $database->post_author !== get_current_user_id() ) {
                        return self::placeholder_card( __( '无访问权限', 'notion-wp' ), __( '你没有访问权限。可以申请访问，或返回上一页。', 'notion-wp' ) );
                }

                $views = Notion_WP_Views::for_database( $database_id );
                if ( empty( $views ) ) {
                        return self::placeholder_card( __( '还没有视图', 'notion-wp' ), __( '这个数据库还没有配置视图。', 'notion-wp' ) );
                }

                $view = $view_id ? Notion_WP_Views::get( $view_id ) : null;
                if ( ! $view || (int) $view['database_id'] !== $database_id ) {
                        $view = Notion_WP_Views::default_view( $database_id );
                }

                $config   = $view['config'];
                $registry = Notion_WP_Properties::registry( $database_id );
                $registry = Notion_WP_Permissions::filter_registry_for_user( $registry );
                $icon     = get_post_meta( $database_id, '_nwp_icon', true ) ?: '📊';

                wp_enqueue_style( 'notion-wp-frontend' );
                wp_enqueue_script( 'notion-wp-frontend' );

                $compact     = ! empty( $args['compact'] );
                $show_toolbar = isset( $args['show_toolbar'] ) ? (bool) $args['show_toolbar'] : true;

                ob_start();
                ?>
                <div
                        class="nwp-database <?php echo $compact ? 'nwp-compact' : ''; ?>"
                        data-nwp-database="<?php echo (int) $database_id; ?>"
                        data-nwp-view="<?php echo (int) $view['id']; ?>"
                        data-nwp-perpage="<?php echo esc_attr( self::per_page_for( $view['type'] ) ); ?>"
                >
                        <header class="nwp-db-header">
                                <h2 class="nwp-db-title">
                                        <span class="nwp-db-icon" aria-hidden="true"><?php echo esc_html( $icon ); ?></span>
                                        <?php echo esc_html( $database->post_title ); ?>
                                </h2>
                                <?php if ( '' !== trim( (string) $database->post_content ) ) : ?>
                                        <p class="nwp-db-description"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $database->post_content ), 40 ) ); ?></p>
                                <?php endif; ?>
                        </header>

                        <?php if ( $show_toolbar ) : ?>
                                <?php self::render_toolbar( $database_id, $views, $view, $registry ); ?>
                        <?php endif; ?>

                        <div class="nwp-view-body nwp-view-<?php echo esc_attr( $view['type'] ); ?>" data-nwp-view-body>
                                <?php
                                switch ( $view['type'] ) {
                                        case 'board':
                                                self::render_board( $database_id, $view, $registry );
                                                break;
                                        case 'list':
                                                self::render_list( $database_id, $view, $registry );
                                                break;
                                        case 'gallery':
                                                self::render_gallery( $database_id, $view, $registry );
                                                break;
                                        case 'calendar':
                                                self::render_calendar( $database_id, $view, $registry );
                                                break;
                                        case 'timeline':
                                                self::render_timeline( $database_id, $view, $registry );
                                                break;
                                        case 'form':
                                                self::render_form( $database_id, $view, $registry );
                                                break;
                                        case 'chart':
                                                self::render_chart( $database_id, $view, $registry );
                                                break;
                                        default:
                                                self::render_table( $database_id, $view, $registry );
                                }
                                ?>
                        </div>
                </div>
                <?php
                return (string) ob_get_clean();
        }

        /**
         * 占位卡片（无权限/无数据）。
         */
        protected static function placeholder_card( $title, $message ) {
                return sprintf(
                        '<div class="nwp-placeholder" role="status"><p class="nwp-placeholder-title">%s</p><p class="nwp-placeholder-message">%s</p></div>',
                        esc_html( $title ),
                        esc_html( $message )
                );
        }

        /**
         * 每视图类型的每页数量。
         */
        protected static function per_page_for( $view_type ) {
                switch ( $view_type ) {
                        case 'gallery':
                                return 12;
                        case 'board':
                        case 'timeline':
                        case 'chart':
                        case 'form':
                                return 0; // 不分页（上限拉取）。
                        default:
                                return 20;
                }
        }

        /**
         * 工具栏：视图标签 + 筛选 + 排序 + 搜索 + 新建（§7.4）。
         */
        protected static function render_toolbar( $database_id, $views, $current_view, $registry ) {
                $permalink = get_permalink( $database_id );
                $can_edit_views = current_user_can( 'nwp_manage_views' );
                ?>
                <div class="nwp-toolbar" role="toolbar" aria-label="<?php esc_attr_e( '数据库工具栏', 'notion-wp' ); ?>">
                        <div class="nwp-view-tabs" role="tablist" aria-label="<?php esc_attr_e( '视图', 'notion-wp' ); ?>">
                                <?php foreach ( $views as $view ) : ?>
                                        <a
                                                href="<?php echo esc_url( add_query_arg( 'nwp_view', $view['id'], $permalink ) ); ?>"
                                                class="nwp-view-tab <?php echo (int) $view['id'] === (int) $current_view['id'] ? 'is-active' : ''; ?>"
                                                role="tab"
                                                aria-selected="<?php echo (int) $view['id'] === (int) $current_view['id'] ? 'true' : 'false'; ?>"
                                                data-nwp-switch-view="<?php echo (int) $view['id']; ?>"
                                        >
                                                <?php
                                                $type_label = isset( Notion_WP_Views::types()[ $view['type'] ] ) ? Notion_WP_Views::types()[ $view['type'] ] : $view['type'];
                                                echo esc_html( $view['name'] );
                                                // 视图数据范围提示（§7.5）。
                                                if ( ! empty( $view['config']['filters']['conditions'] ) ) {
                                                        echo ' <span class="nwp-view-filtered" title="' . esc_attr__( '此视图带有筛选条件', 'notion-wp' ) . '">●</span>';
                                                }
                                                ?>
                                        </a>
                                <?php endforeach; ?>
                                <?php if ( $can_edit_views ) : ?>
                                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=notion-wp-database&id=' . $database_id ) ); ?>" class="nwp-view-tab nwp-view-tab-manage" title="<?php esc_attr_e( '管理视图', 'notion-wp' ); ?>">+</a>
                                <?php endif; ?>
                        </div>

                        <div class="nwp-toolbar-actions">
                                <?php if ( ! in_array( $current_view['type'], array( 'form', 'chart' ), true ) ) : ?>
                                        <input
                                                type="search"
                                                class="nwp-search"
                                                placeholder="<?php esc_attr_e( '搜索…', 'notion-wp' ); ?>"
                                                aria-label="<?php esc_attr_e( '搜索此数据库', 'notion-wp' ); ?>"
                                                data-nwp-search
                                        />
                                        <button type="button" class="nwp-btn nwp-btn-ghost" data-nwp-filter-toggle aria-expanded="false">
                                                <?php esc_html_e( '筛选', 'notion-wp' ); ?>
                                                <?php if ( ! empty( $current_view['config']['filters']['conditions'] ) ) : ?>
                                                        <span class="nwp-filter-count"><?php echo count( $current_view['config']['filters']['conditions'] ); ?></span>
                                                <?php endif; ?>
                                        </button>
                                <?php endif; ?>

                                <?php if ( current_user_can( 'nwp_create_entry' ) ) : ?>
                                        <button type="button" class="nwp-btn nwp-btn-primary" data-nwp-new>
                                                <?php esc_html_e( '新建', 'notion-wp' ); ?>
                                        </button>
                                <?php endif; ?>
                        </div>
                </div>

                <?php if ( ! in_array( $current_view['type'], array( 'form', 'chart' ), true ) ) : ?>
                        <div class="nwp-filter-panel" hidden data-nwp-filter-panel aria-label="<?php esc_attr_e( '筛选条件', 'notion-wp' ); ?>">
                                <div class="nwp-filter-conditions" data-nwp-filter-conditions></div>
                                <div class="nwp-filter-actions">
                                        <button type="button" class="nwp-btn nwp-btn-ghost" data-nwp-filter-add><?php esc_html_e( '添加条件', 'notion-wp' ); ?></button>
                                        <button type="button" class="nwp-btn nwp-btn-primary" data-nwp-filter-apply><?php esc_html_e( '应用筛选', 'notion-wp' ); ?></button>
                                        <button type="button" class="nwp-btn nwp-btn-ghost" data-nwp-filter-clear><?php esc_html_e( '清除筛选', 'notion-wp' ); ?></button>
                                </div>
                        </div>
                        <div class="nwp-filter-chips" data-nwp-filter-chips aria-live="polite"></div>
                <?php endif;
        }

        /* ---------------- 表格视图 ---------------- */

        /**
         * 表格视图（真实 table 语义，§7.2；首列 sticky，F-0314）。
         */
        protected static function render_table( $database_id, $view, $registry ) {
                $config  = $view['config'];
                $columns = self::visible_columns( $config, $registry );

                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $config['filters'],
                                'sorts'       => $config['sorts'],
                                'per_page'    => 20,
                                'page'        => 1,
                        )
                );

                if ( is_wp_error( $result ) ) {
                        return; // 由外层提示。
                }

                $posts = $result['items'];
                $total = $result['total'];
                $row_height_class = 'nwp-row-' . ( isset( $config['layout']['rowHeight'] ) ? $config['layout']['rowHeight'] : 'default' );
                ?>
                <div class="nwp-table-wrap <?php echo esc_attr( $row_height_class ); ?>" role="region" aria-label="<?php esc_attr_e( '数据表，可横向滚动', 'notion-wp' ); ?>">
                        <table class="nwp-table">
                                <thead>
                                        <tr>
                                                <?php
                                                $active_sort = ! empty( $config['sorts'] ) ? $config['sorts'][0] : null;
                                                foreach ( $columns as $key ) :
                                                        $prop      = $registry[ $key ];
                                                        $is_sorted = $active_sort && $active_sort['key'] === $key;
                                                        ?>
                                                        <th scope="col"
                                                                class="nwp-th <?php echo 'title' === $key ? 'nwp-col-title' : ''; ?>"
                                                                <?php if ( $is_sorted ) : ?>
                                                                        aria-sort="<?php echo 'asc' === $active_sort['direction'] ? 'ascending' : 'descending'; ?>"
                                                                <?php endif; ?>
                                                                data-nwp-sort="<?php echo esc_attr( $key ); ?>"
                                                                <?php echo $prop['sortable'] ? 'tabindex="0" role="button"' : ''; ?>
                                                        >
                                                                <?php if ( $is_sorted ) : ?>
                                                                        <span class="nwp-sort-arrow" aria-hidden="true"><?php echo 'asc' === $active_sort['direction'] ? '↑' : '↓'; ?></span>
                                                                <?php endif; ?>
                                                                <?php echo esc_html( $prop['label'] ); ?>
                                                        </th>
                                                <?php endforeach; ?>
                                        </tr>
                                </thead>
                                <tbody data-nwp-rows>
                                        <?php
                                        if ( empty( $posts ) ) :
                                                self::render_empty_state( $database_id, $total );
                                        else :
                                                foreach ( $posts as $post ) {
                                                        self::render_table_row( $post, $columns, $registry, $view );
                                                }
                                        endif;
                                        ?>
                                </tbody>
                                <?php if ( ! empty( $config['calculations'] ) && ! empty( $posts ) ) : ?>
                                        <tfoot>
                                                <tr>
                                                        <?php
                                                        $ids = wp_list_pluck( $posts, 'ID' );
                                                        foreach ( $columns as $key ) :
                                                                $calc = isset( $config['calculations'][ $key ] ) ? $config['calculations'][ $key ] : '';
                                                                ?>
                                                                <th scope="col" class="nwp-calc">
                                                                        <?php
                                                                        if ( $calc && isset( $registry[ $key ] ) ) {
                                                                                echo esc_html( Notion_WP_Query::calculate( $ids, $key, $registry[ $key ], $calc ) );
                                                                        }
                                                                        ?>
                                                                </th>
                                                        <?php endforeach; ?>
                                                </tr>
                                        </tfoot>
                                <?php endif; ?>
                        </table>
                </div>
                <?php
                self::render_pagination( $total, 20 );
        }

        /**
         * 表格行。
         */
        protected static function render_table_row( $post, $columns, $registry, $view ) {
                $open_mode = isset( $view['config']['layout']['openMode'] ) ? $view['config']['layout']['openMode'] : 'full';
                $can_edit  = current_user_can( 'edit_post', $post->ID );
                ?>
                <tr data-nwp-row="<?php echo (int) $post->ID; ?>" data-nwp-open="<?php echo 'peek' === $open_mode ? 'peek' : 'full'; ?>">
                        <?php
                        foreach ( $columns as $key ) :
                                $prop  = $registry[ $key ];
                                $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                                ?>
                                <td
                                        class="nwp-td <?php echo 'title' === $key ? 'nwp-col-title' : ''; ?> <?php echo $can_edit && ! in_array( $prop['type'], array( 'title', 'created_time', 'created_by', 'last_edited_time', 'last_edited_by', 'formula', 'rollup', 'unique_id' ), true ) ? 'nwp-cell-editable' : ''; ?>"
                                        data-nwp-cell="<?php echo esc_attr( $key ); ?>"
                                        data-nwp-type="<?php echo esc_attr( $prop['type'] ); ?>"
                                >
                                        <?php
                                        if ( 'title' === $key ) {
                                                $icon = get_post_meta( $post->ID, '_nwp_icon', true ) ?: '';
                                                printf(
                                                        '<a class="nwp-title-link" href="%s">%s<span class="nwp-title-text">%s</span></a>',
                                                        esc_url( get_permalink( $post ) ),
                                                        $icon ? '<span class="nwp-row-icon" aria-hidden="true">' . esc_html( $icon ) . '</span>' : '',
                                                        esc_html( $post->post_title )
                                                );
                                        } else {
                                                echo Notion_WP_Properties::render_value( $value, $prop );
                                        }
                                        ?>
                                </td>
                        <?php endforeach; ?>
                </tr>
                <?php
        }

        /**
         * 空状态四分法（§11.4）：无数据 / 无结果。
         */
        protected static function render_empty_state( $database_id, $total ) {
                $has_filters = false; // 首屏按视图配置：有筛选条件且无结果 → "无结果"。
                ?>
                <tr class="nwp-empty-state" data-nwp-empty>
                        <td colspan="100%">
                                <div class="nwp-empty-inner">
                                        <p class="nwp-empty-title"><?php esc_html_e( '还没有内容', 'notion-wp' ); ?></p>
                                        <p class="nwp-empty-message"><?php esc_html_e( '创建第一条，或从 CSV 导入。', 'notion-wp' ); ?></p>
                                        <?php if ( current_user_can( 'nwp_create_entry' ) ) : ?>
                                                <button type="button" class="nwp-btn nwp-btn-primary" data-nwp-new><?php esc_html_e( '新建第一条', 'notion-wp' ); ?></button>
                                        <?php endif; ?>
                                </div>
                        </td>
                </tr>
                <?php
        }

        /**
         * 分页（加载更多，显示"已显示 x / 共 y"，F2.1）。
         */
        protected static function render_pagination( $total, $per_page ) {
                if ( $total <= $per_page ) {
                        return;
                }
                printf(
                        '<div class="nwp-pagination"><span class="nwp-pagination-info">%s</span> <button type="button" class="nwp-btn nwp-btn-ghost" data-nwp-load-more>%s</button></div>',
                        esc_html( sprintf( /* translators: 1: 已显示 2: 总数 */ __( '已显示 %1$d / 共 %2$d', 'notion-wp' ), min( $per_page, $total ), $total ) ),
                        esc_html__( '加载更多', 'notion-wp' )
                );
        }

        /**
         * 视图可见列（F-0482 属性可见性）。
         */
        protected static function visible_columns( $config, $registry ) {
                $order   = ! empty( $config['propertyOrder'] ) ? $config['propertyOrder'] : ( ! empty( $config['properties'] ) ? $config['properties'] : array( 'title' ) );
                $visible = array();
                foreach ( (array) $order as $key ) {
                        if ( isset( $registry[ $key ] ) ) {
                                $visible[] = $key;
                        }
                }
                if ( ! in_array( 'title', $visible, true ) ) {
                        array_unshift( $visible, 'title' );
                }
                return $visible;
        }

        /* ---------------- 看板视图 ---------------- */

        /**
         * 看板（列 = 分组属性值；拖拽改值 F-0339；上限拉取防超时 F-0355）。
         */
        protected static function render_board( $database_id, $view, $registry ) {
                $config    = $view['config'];
                $group_key = isset( $config['layout']['groupBy'] ) ? (string) $config['layout']['groupBy'] : '';
                $group_key = $group_key ?: Notion_WP_Templates::first_key_of_type( $registry, 'status' ) ?: Notion_WP_Templates::first_key_of_type( $registry, 'select' );

                if ( ! $group_key || ! isset( $registry[ $group_key ] ) ) {
                        echo '<div class="nwp-notice">' . esc_html__( '看板需要一个单选或状态属性来分组。请在视图设置里选择分组属性。', 'notion-wp' ) . '</div>';
                        return;
                }

                $prop   = $registry[ $group_key ];
                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $config['filters'],
                                'sorts'       => $config['sorts'],
                                'per_page'    => 100, // 上限 3 批。
                                'page'        => 1,
                        )
                );
                $posts = is_wp_error( $result ) ? array() : $result['items'];
                $groups = Notion_WP_Query::group_posts( $posts, $prop );
                $show_properties = max( 0, (int) ( isset( $config['layout']['showProperties'] ) ? $config['layout']['showProperties'] : 2 ) );

                echo '<div class="nwp-board" data-nwp-group-key="' . esc_attr( $group_key ) . '">';
                foreach ( $groups as $group_value => $group ) {
                        printf(
                                '<div class="nwp-board-column" data-nwp-group="%1$s" data-nwp-droppable="1"><div class="nwp-board-column-head"><span class="nwp-tag nwp-tag-%2$s">%3$s</span><span class="nwp-board-count">%4$d</span></div><div class="nwp-board-cards" data-nwp-cards>',
                                esc_attr( $group_value ),
                                esc_attr( $group['color'] ),
                                esc_html( $group['label'] ),
                                count( $group['posts'] )
                        );

                        foreach ( $group['posts'] as $post ) {
                                self::render_card( $post, $registry, $config, $show_properties );
                        }

                        if ( current_user_can( 'nwp_create_entry' ) ) {
                                printf(
                                        '<button type="button" class="nwp-board-add" data-nwp-new-in="%s">+</button>',
                                        esc_attr( $group_value )
                                );
                        }
                        echo '</div></div>';
                }
                echo '</div>';
        }

        /**
         * 卡片（看板/画廊共用，F-0341 / F2.5）。
         */
        protected static function render_card( $post, $registry, $config, $show_properties = 2 ) {
                $cover = '';
                if ( isset( $config['layout']['coverSource'] ) && 'none' !== $config['layout']['coverSource'] ) {
                        $cover = get_the_post_thumbnail_url( $post->ID, 'medium' );
                        if ( ! $cover && 'first_image' === $config['layout']['coverSource'] ) {
                                // 首图缓存由索引同步保证；此处轻量回退：正文第一张图。
                                if ( preg_match( '/<img[^>]+src="([^"]+)"/', (string) $post->post_content, $match ) ) {
                                        $cover = $match[1];
                                }
                        }
                }

                $props_shown = 0;
                $prop_html   = '';
                foreach ( $registry as $key => $prop ) {
                        if ( 'title' === $key || $props_shown >= $show_properties ) {
                                continue;
                        }
                        $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                        if ( null === $value || '' === $value || array() === $value || false === $value ) {
                                continue;
                        }
                        $prop_html .= sprintf(
                                '<div class="nwp-card-prop"><span class="nwp-card-prop-label">%s</span> %s</div>',
                                esc_html( $prop['label'] ),
                                Notion_WP_Properties::render_value( $value, $prop )
                        );
                        ++$props_shown;
                }
                ?>
                <article class="nwp-card" data-nwp-row="<?php echo (int) $post->ID; ?>" draggable="true">
                        <?php if ( $cover ) : ?>
                                <div class="nwp-card-cover"><img src="<?php echo esc_url( $cover ); ?>" alt="" loading="lazy" width="320" height="180" /></div>
                        <?php endif; ?>
                        <h3 class="nwp-card-title"><a href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a></h3>
                        <?php if ( $prop_html ) : ?>
                                <div class="nwp-card-props"><?php echo $prop_html; // 已在 render_value 内转义。 ?></div>
                        <?php endif; ?>
                </article>
                <?php
        }

        /* ---------------- 列表视图 ---------------- */

        /**
         * 列表（行高 56px、左图标、中标题、右属性 ≤3，F2.3）。
         */
        protected static function render_list( $database_id, $view, $registry ) {
                $config = $view['config'];
                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $config['filters'],
                                'sorts'       => $config['sorts'],
                                'per_page'    => 20,
                                'page'        => 1,
                        )
                );
                $posts = is_wp_error( $result ) ? array() : $result['items'];
                $total = is_wp_error( $result ) ? 0 : $result['total'];

                // 右侧属性最多 3 个（F-0358）。
                $side_columns = array_slice( array_values( array_diff( self::visible_columns( $config, $registry ), array( 'title' ) ) ), 0, 3 );

                echo '<ul class="nwp-list" data-nwp-rows>';
                if ( empty( $posts ) ) {
                        echo '<li class="nwp-list-empty">' . esc_html__( '还没有内容。创建第一条，或从 CSV 导入。', 'notion-wp' ) . '</li>';
                }
                foreach ( $posts as $post ) {
                        $icon = get_post_meta( $post->ID, '_nwp_icon', true ) ?: '';
                        ?>
                        <li class="nwp-list-row" data-nwp-row="<?php echo (int) $post->ID; ?>">
                                <a class="nwp-list-link" href="<?php echo esc_url( get_permalink( $post ) ); ?>">
                                        <?php if ( $icon ) : ?><span class="nwp-row-icon" aria-hidden="true"><?php echo esc_html( $icon ); ?></span><?php endif; ?>
                                        <span class="nwp-list-title"><?php echo esc_html( $post->post_title ); ?></span>
                                        <span class="nwp-list-props">
                                                <?php
                                                foreach ( $side_columns as $key ) {
                                                        $prop  = $registry[ $key ];
                                                        $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                                                        if ( null === $value || '' === $value || array() === $value || false === $value ) {
                                                                continue;
                                                        }
                                                        echo Notion_WP_Properties::render_value( $value, $prop );
                                                }
                                                ?>
                                        </span>
                                </a>
                        </li>
                        <?php
                }
                echo '</ul>';
                self::render_pagination( $total, 20 );
        }

        /* ---------------- 画廊视图 ---------------- */

        /**
         * 画廊（最小 220px 网格、16:9 封面、首屏 12 张，F2.5）。
         */
        protected static function render_gallery( $database_id, $view, $registry ) {
                $config = $view['config'];
                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $config['filters'],
                                'sorts'       => $config['sorts'],
                                'per_page'    => 12,
                                'page'        => 1,
                        )
                );
                $posts = is_wp_error( $result ) ? array() : $result['items'];
                $total = is_wp_error( $result ) ? 0 : $result['total'];

                echo '<div class="nwp-gallery" data-nwp-rows>';
                if ( empty( $posts ) ) {
                        echo '<p class="nwp-gallery-empty">' . esc_html__( '还没有内容。创建第一条，或从 CSV 导入。', 'notion-wp' ) . '</p>';
                }
                foreach ( $posts as $post ) {
                        self::render_card( $post, $registry, $config, 2 );
                }
                echo '</div>';
                self::render_pagination( $total, 12 );
        }

        /* ---------------- 日历视图 ---------------- */

        /**
         * 日历月视图（6×7 网格，F2.4；本月服务端渲染，翻月由 JS 拉取）。
         */
        protected static function render_calendar( $database_id, $view, $registry ) {
                $config    = $view['config'];
                $date_key  = isset( $config['layout']['dateProperty'] ) ? (string) $config['layout']['dateProperty'] : '';
                $date_key  = $date_key ?: Notion_WP_Templates::first_key_of_type( $registry, 'date' );

                if ( ! $date_key || ! isset( $registry[ $date_key ] ) ) {
                        echo '<div class="nwp-notice">' . esc_html__( '日历视图需要一个日期属性。请先在数据库里添加日期属性。', 'notion-wp' ) . '</div>';
                        return;
                }

                $prop = $registry[ $date_key ];

                // 本月范围。
                $today  = current_time( 'Y-m-d' );
                $month_start = date( 'Y-m-01', strtotime( $today ) );
                $month_end   = date( 'Y-m-t 23:59:59', strtotime( $today ) );

                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => array(
                                        'relation'   => 'and',
                                        'conditions' => array(
                                                array(
                                                        'key'      => $date_key,
                                                        'operator' => 'on_or_after',
                                                        'value'    => $month_start,
                                                ),
                                                array(
                                                        'key'      => $date_key,
                                                        'operator' => 'on_or_before',
                                                        'value'    => $month_end,
                                                ),
                                        ),
                                ),
                                'per_page'    => 100,
                        )
                );
                $posts = is_wp_error( $result ) ? array() : $result['items'];

                // 事件按日分桶。
                $by_day = array();
                foreach ( $posts as $post ) {
                        $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                        if ( is_array( $value ) && ! empty( $value['start'] ) ) {
                                $day = substr( $value['start'], 0, 10 );
                                if ( ! isset( $by_day[ $day ] ) ) {
                                        $by_day[ $day ] = array();
                                }
                                $by_day[ $day ][] = $post;
                        }
                }

                // 周起始：周一（站点语言中文的常见习惯；可过滤器调整）。
                $week_start = (int) apply_filters( 'nwp_week_start', 1 );
                $weekdays   = array( __( '一', 'notion-wp' ), __( '二', 'notion-wp' ), __( '三', 'notion-wp' ), __( '四', 'notion-wp' ), __( '五', 'notion-wp' ), __( '六', 'notion-wp' ), __( '日', 'notion-wp' ) );
                if ( 0 === $week_start ) {
                        $weekdays = array( __( '日', 'notion-wp' ), __( '一', 'notion-wp' ), __( '二', 'notion-wp' ), __( '三', 'notion-wp' ), __( '四', 'notion-wp' ), __( '五', 'notion-wp' ), __( '六', 'notion-wp' ) );
                }

                // 网格：本月 1 号所在周的起始日 → 6 周 42 格。
                $first_of_month = strtotime( $month_start );
                $offset_days    = ( (int) date( 'N', $first_of_month ) - $week_start + 7 ) % 7;
                if ( 0 === $week_start ) {
                        $offset_days = (int) date( 'w', $first_of_month );
                }
                $grid_start = strtotime( '-' . $offset_days . ' days', $first_of_month );
                ?>
                <div class="nwp-calendar" data-nwp-date-key="<?php echo esc_attr( $date_key ); ?>" data-nwp-month="<?php echo esc_attr( $month_start ); ?>">
                        <div class="nwp-calendar-head">
                                <button type="button" class="nwp-btn nwp-btn-ghost" data-nwp-cal-prev aria-label="<?php esc_attr_e( '上个月', 'notion-wp' ); ?>">←</button>
                                <span class="nwp-calendar-title"><?php echo esc_html( date_i18n( __( 'Y年n月', 'notion-wp' ), $first_of_month ) ); ?></span>
                                <button type="button" class="nwp-btn nwp-btn-ghost" data-nwp-cal-today"><?php esc_html_e( '今天', 'notion-wp' ); ?></button>
                                <button type="button" class="nwp-btn nwp-btn-ghost" data-nwp-cal-next aria-label="<?php esc_attr_e( '下个月', 'notion-wp' ); ?>">→</button>
                        </div>
                        <div class="nwp-calendar-grid" role="grid">
                                <?php foreach ( $weekdays as $weekday ) : ?>
                                        <div class="nwp-calendar-weekday" role="columnheader"><?php echo esc_html( $weekday ); ?></div>
                                <?php endforeach; ?>
                                <?php for ( $i = 0; $i < 42; ++$i ) :
                                        $day        = date( 'Y-m-d', strtotime( '+' . $i . ' days', $grid_start ) );
                                        $is_today   = $day === $today;
                                        $is_current = substr( $day, 0, 7 ) === substr( $month_start, 0, 7 );
                                        $events     = isset( $by_day[ $day ] ) ? $by_day[ $day ] : array();
                                        ?>
                                        <div
                                                class="nwp-calendar-day <?php echo $is_current ? '' : 'nwp-out-month'; ?> <?php echo $is_today ? 'nwp-today' : ''; ?>"
                                                data-nwp-day="<?php echo esc_attr( $day ); ?>"
                                                data-nwp-droppable="1"
                                        >
                                                <span class="nwp-calendar-date <?php echo $is_today ? 'nwp-today-dot' : ''; ?>"><?php echo (int) substr( $day, 8, 2 ); ?></span>
                                                <?php
                                                $shown = 0;
                                                foreach ( $events as $post ) {
                                                        if ( $shown >= 3 ) {
                                                                /* translators: %d: 数量 */
                                                                printf( '<span class="nwp-calendar-more">+%d</span>', count( $events ) - 3 );
                                                                break;
                                                        }
                                                        printf(
                                                                '<a class="nwp-calendar-event" href="%s" draggable="true" data-nwp-row="%d">%s</a>',
                                                                esc_url( get_permalink( $post ) ),
                                                                (int) $post->ID,
                                                                esc_html( wp_trim_words( $post->post_title, 6, '…' ) )
                                                        );
                                                        ++$shown;
                                                }
                                                ?>
                                        </div>
                                <?php endfor; ?>
                        </div>
                </div>
                <?php
        }

        /* ---------------- 时间轴视图 ---------------- */

        /**
         * 时间轴（月刻度甘特条，F-0386~F-0403 的 P1 核心）。
         */
        protected static function render_timeline( $database_id, $view, $registry ) {
                $config = $view['config'];
                $start_key = Notion_WP_Templates::first_key_of_type( $registry, 'date' );
                $end_key   = '';
                foreach ( $registry as $key => $prop ) {
                        if ( 'date' === $prop['type'] && $key !== $start_key ) {
                                $end_key = $key;
                                break;
                        }
                }

                if ( ! $start_key ) {
                        echo '<div class="nwp-notice">' . esc_html__( '时间轴视图需要开始与结束日期属性。请先在数据库里添加日期属性。', 'notion-wp' ) . '</div>';
                        return;
                }

                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $config['filters'],
                                'sorts'       => array( array( 'key' => $start_key, 'direction' => 'asc' ) ),
                                'per_page'    => 100,
                        )
                );
                $posts = is_wp_error( $result ) ? array() : $result['items'];

                // 计算时间范围：所有事件的 min/max，至少 1 个月跨度。
                $min = null;
                $max = null;
                foreach ( $posts as $post ) {
                        $start_value = Notion_WP_Properties::get_value( $post->ID, $registry[ $start_key ] );
                        if ( ! is_array( $start_value ) || empty( $start_value['start'] ) ) {
                                continue;
                        }
                        $min = null === $min ? $start_value['start'] : min( $min, $start_value['start'] );
                        $end = ! empty( $start_value['end'] ) ? $start_value['end'] : $start_value['start'];
                        $max = null === $max ? $end : max( $max, $end );
                }
                if ( null === $min ) {
                        echo '<div class="nwp-notice">' . esc_html_e( '请先添加日期属性', 'notion-wp' ) . '</div>';
                        return;
                }

                $min_ts = strtotime( date( 'Y-m-01', strtotime( $min ) ) );
                $max_ts = strtotime( date( 'Y-m-t', strtotime( $max ) ) );
                if ( $max_ts <= $min_ts ) {
                        $max_ts = strtotime( '+1 month', $min_ts );
                }
                $months = array();
                $cursor = $min_ts;
                while ( $cursor <= $max_ts && count( $months ) < 36 ) {
                        $months[] = array(
                                'label' => date_i18n( __( 'Y年n月', 'notion-wp' ), $cursor ),
                                'start' => $cursor,
                                'end'   => strtotime( date( 'Y-m-t 23:59:59', $cursor ) ),
                        );
                        $cursor = strtotime( 'first day of next month', $cursor );
                }
                $total_days = max( 1, ( $max_ts - $min_ts ) / DAY_IN_SECONDS );
                $today_left = ( time() - $min_ts ) / DAY_IN_SECONDS / $total_days * 100;
                $today_left = max( 0, min( 100, $today_left ) );
                ?>
                <div class="nwp-timeline-wrap" role="region" aria-label="<?php esc_attr_e( '时间轴，可横向滚动', 'notion-wp' ); ?>">
                        <div class="nwp-timeline" style="--nwp-months:<?php echo count( $months ); ?>;">
                                <div class="nwp-timeline-scale">
                                        <div class="nwp-timeline-labels"><span class="nwp-timeline-label-head"></span></div>
                                        <div class="nwp-timeline-months">
                                                <?php foreach ( $months as $month ) : ?>
                                                        <span class="nwp-timeline-month"><?php echo esc_html( $month['label'] ); ?></span>
                                                <?php endforeach; ?>
                                        </div>
                                </div>
                                <div class="nwp-timeline-rows">
                                        <?php
                                        foreach ( $posts as $post ) :
                                                $start_value = Notion_WP_Properties::get_value( $post->ID, $registry[ $start_key ] );
                                                if ( ! is_array( $start_value ) || empty( $start_value['start'] ) ) {
                                                        continue;
                                                }
                                                $bar_start = strtotime( $start_value['start'] );
                                                $bar_end   = ! empty( $start_value['end'] ) ? strtotime( $start_value['end'] ) : $bar_start;

                                                $left  = ( $bar_start - $min_ts ) / DAY_IN_SECONDS / $total_days * 100;
                                                $width = max( 0.5, ( $bar_end - $bar_start ) / DAY_IN_SECONDS / $total_days * 100 );
                                                $left  = max( 0, min( 100, $left ) );
                                                $width = min( 100 - $left, $width );
                                                ?>
                                                <div class="nwp-timeline-row">
                                                        <span class="nwp-timeline-label"><a href="<?php echo esc_url( get_permalink( $post ) ); ?>"><?php echo esc_html( wp_trim_words( $post->post_title, 8, '…' ) ); ?></a></span>
                                                        <div class="nwp-timeline-track">
                                                                <span class="nwp-timeline-bar" style="left:<?php echo esc_attr( $left ); ?>%;width:<?php echo esc_attr( $width ); ?>%;" title="<?php echo esc_attr( $post->post_title ); ?>"></span>
                                                        </div>
                                                </div>
                                        <?php endforeach; ?>
                                        <div class="nwp-timeline-today" style="left:<?php echo esc_attr( $today_left ); ?>%;" aria-hidden="true"></div>
                                </div>
                        </div>
                </div>
                <?php
        }

        /* ---------------- 图表视图 ---------------- */

        /**
         * 图表（纯 SVG，无外部库；柱状/环图，F-0439~F-0452 的核心）。
         */
        protected static function render_chart( $database_id, $view, $registry ) {
                $config = $view['config'];
                $chart  = $config['chart'];

                $dimension = $chart['dimension'] ?: Notion_WP_Templates::first_key_of_type( $registry, 'status' ) ?: Notion_WP_Templates::first_key_of_type( $registry, 'select' );
                if ( ! $dimension || ! isset( $registry[ $dimension ] ) ) {
                        echo '<div class="nwp-notice">' . esc_html__( '图表需要一个分类属性（单选/状态）作为维度。', 'notion-wp' ) . '</div>';
                        return;
                }

                $metric    = $chart['metric'];
                $aggregate = $chart['aggregate'];

                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $config['filters'],
                                'per_page'    => 100,
                        )
                );
                $posts = is_wp_error( $result ) ? array() : $result['items'];

                if ( empty( $posts ) ) {
                        echo '<div class="nwp-notice">' . esc_html__( '当前筛选没有数据。', 'notion-wp' ) . '</div>'; // F-0448。
                        return;
                }

                // 聚合。
                $buckets = array();
                foreach ( $posts as $post ) {
                        $option_value = Notion_WP_Properties::get_value( $post->ID, $registry[ $dimension ] );
                        $label        = (string) $option_value;
                        if ( '' === $label ) {
                                $label = __( '未设置', 'notion-wp' );
                        } elseif ( ( $option = Notion_WP_Properties::find_option( $registry[ $dimension ], $option_value ) ) ) {
                                $label = $option['label'];
                        }
                        if ( ! isset( $buckets[ $label ] ) ) {
                                $buckets[ $label ] = array( 'count' => 0, 'sum' => 0.0, 'color' => $option ? $option['color'] : 'gray' );
                        }
                        ++$buckets[ $label ]['count'];
                        if ( '' !== $metric && isset( $registry[ $metric ] ) ) {
                                $numeric = Notion_WP_Properties::get_value( $post->ID, $registry[ $metric ] );
                                if ( is_numeric( $numeric ) ) {
                                        $buckets[ $label ]['sum'] += (float) $numeric;
                                }
                        }
                }

                foreach ( $buckets as $label => &$bucket ) {
                        if ( 'sum' === $aggregate ) {
                                $bucket['value'] = $bucket['sum'];
                        } elseif ( 'average' === $aggregate ) {
                                $bucket['value'] = $bucket['count'] ? $bucket['sum'] / $bucket['count'] : 0;
                        } else {
                                $bucket['value'] = $bucket['count'];
                        }
                }
                unset( $bucket );

                $colors = array(
                        'gray'   => '#9ca3af',
                        'blue'   => '#3b82f6',
                        'green'  => '#22c55e',
                        'yellow' => '#eab308',
                        'red'    => '#ef4444',
                        'purple' => '#a855f7',
                        'pink'   => '#ec4899',
                        'orange' => '#f97316',
                        'teal'   => '#14b8a6',
                        'brown'  => '#a16207',
                );

                if ( 'donut' === $chart['kind'] ) {
                        $total_value = array_sum( wp_list_pluck( $buckets, 'value' ) ) ?: 1;
                        $offset      = 0;
                        ?>
                        <div class="nwp-chart nwp-chart-donut">
                                <svg viewBox="0 0 42 42" role="img" aria-label="<?php echo esc_attr( $view['name'] ); ?>">
                                        <circle cx="21" cy="21" r="15.9" fill="none" stroke="#e5e7eb" stroke-width="6"></circle>
                                        <?php
                                        foreach ( $buckets as $label => $bucket ) :
                                                $percent = $bucket['value'] / $total_value * 100;
                                                printf(
                                                        '<circle cx="21" cy="21" r="15.9" fill="none" stroke="%1$s" stroke-width="6" stroke-dasharray="%2$s %3$s" stroke-dashoffset="%4$s"></circle>',
                                                        esc_attr( $colors[ $bucket['color'] ] ?? '#3b82f6' ),
                                                        esc_attr( $percent ),
                                                        esc_attr( 100 - $percent ),
                                                        esc_attr( 25 - $offset )
                                                );
                                                $offset += $percent;
                                        endforeach;
                                        ?>
                                </svg>
                                <ul class="nwp-chart-legend">
                                        <?php
                                        foreach ( $buckets as $label => $bucket ) :
                                                printf(
                                                        '<li><span class="nwp-legend-dot" style="background:%1$s"></span>%2$s <strong>%3$s</strong></li>',
                                                        esc_attr( $colors[ $bucket['color'] ] ?? '#3b82f6' ),
                                                        esc_html( $label ),
                                                        esc_html( Notion_WP_Properties::format_number( $bucket['value'], array( 'format' => 'plain' ) ) )
                                                );
                                        endforeach;
                                        ?>
                                </ul>
                        </div>
                        <?php
                } else {
                        $max_value = max( wp_list_pluck( $buckets, 'value' ) ) ?: 1;
                        ?>
                        <div class="nwp-chart nwp-chart-bar">
                                <div class="nwp-chart-bars">
                                        <?php
                                        foreach ( $buckets as $label => $bucket ) :
                                                $height = $bucket['value'] / $max_value * 100;
                                                printf(
                                                        '<div class="nwp-chart-bar-item"><span class="nwp-chart-bar-value">%1$s</span><div class="nwp-chart-bar-fill" style="height:%2$s%%;background:%3$s"></div><span class="nwp-chart-bar-label">%4$s</span></div>',
                                                        $chart['showValues'] ? esc_html( Notion_WP_Properties::format_number( $bucket['value'], array( 'format' => 'plain' ) ) ) : '',
                                                        esc_attr( $height ),
                                                        esc_attr( $colors[ $bucket['color'] ] ?? '#3b82f6' ),
                                                        esc_html( $label )
                                                );
                                        endforeach;
                                        ?>
                                </div>
                        </div>
                        <?php
                }
        }

        /* ---------------- 表单视图 ---------------- */

        /**
         * 表单（F-0419~F-0438：蜜罐 + 时间戳 + 必填 + 提交创建草稿）。
         */
        protected static function render_form( $database_id, $view, $registry ) {
                $config = $view['config'];
                $form   = $config['form'];

                if ( ! empty( $form['closed'] ) ) {
                        echo '<div class="nwp-notice">' . esc_html( $form['closedText'] ) . '</div>';
                        return;
                }

                if ( ! empty( $form['requireLogin'] ) && ! is_user_logged_in() ) {
                        echo '<div class="nwp-notice">' . esc_html__( '请先登录后再填写。', 'notion-wp' ) . '</div>';
                        return;
                }

                $fields = ! empty( $form['fields'] ) ? $form['fields'] : array( 'title' );
                $action = admin_url( 'admin-post.php' );
                ?>
                <form class="nwp-form" method="post" action="<?php echo esc_url( $action ); ?>" novalidate>
                        <input type="hidden" name="action" value="nwp_form_submit" />
                        <input type="hidden" name="database_id" value="<?php echo (int) $database_id; ?>" />
                        <input type="hidden" name="view_id" value="<?php echo (int) $view['id']; ?>" />
                        <?php wp_nonce_field( 'nwp_form_' . $database_id ); ?>
                        <input type="hidden" name="nwp_form_time" value="<?php echo (int) time(); ?>" />
                        <p class="nwp-honeypot" aria-hidden="true"><label>Website<input type="text" name="nwp_hp_website" tabindex="-1" autocomplete="off" /></label></p>

                        <p class="nwp-form-hint"><?php esc_html_e( '带 * 为必填', 'notion-wp' ); ?></p>

                        <?php
                        foreach ( $fields as $key ) :
                                if ( 'title' === $key ) :
                                        ?>
                                        <div class="nwp-form-field nwp-form-required">
                                                <label for="nwp-form-title"><?php esc_html_e( '标题', 'notion-wp' ); ?> <span aria-hidden="true">*</span></label>
                                                <input type="text" id="nwp-form-title" name="nwp_title" required maxlength="200" />
                                        </div>
                                        <?php
                                elseif ( isset( $registry[ $key ] ) ) :
                                        $prop     = $registry[ $key ];
                                        $required = ! empty( $prop['required'] );
                                        $field_id = 'nwp-form-' . esc_attr( $key );
                                        ?>
                                        <div class="nwp-form-field <?php echo $required ? 'nwp-form-required' : ''; ?>">
                                                <label for="<?php echo esc_attr( $field_id ); ?>">
                                                        <?php echo esc_html( $prop['label'] ); ?><?php if ( $required ) : ?> <span aria-hidden="true">*</span><?php endif; ?>
                                                </label>
                                                <?php if ( '' !== $prop['description'] ) : ?>
                                                        <p class="nwp-form-help"><?php echo esc_html( $prop['description'] ); ?></p>
                                                <?php endif; ?>
                                                <?php
                                                switch ( $prop['type'] ) {
                                                        case 'text':
                                                                echo '<input type="text" id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '" maxlength="5000" />';
                                                                break;
                                                        case 'number':
                                                                echo '<input type="number" step="any" id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '" />';
                                                                break;
                                                        case 'email':
                                                                echo '<input type="email" id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '" />';
                                                                break;
                                                        case 'phone':
                                                                echo '<input type="tel" id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '" />';
                                                                break;
                                                        case 'url':
                                                                echo '<input type="url" id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '" />';
                                                                break;
                                                        case 'date':
                                                                echo '<input type="date" id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '" />';
                                                                break;
                                                        case 'checkbox':
                                                                echo '<input type="checkbox" id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '" value="1" />';
                                                                break;
                                                        case 'select':
                                                        case 'status':
                                                                echo '<select id="' . esc_attr( $field_id ) . '" name="nwp_prop_' . esc_attr( $key ) . '">';
                                                                echo '<option value="">' . esc_html__( '请选择', 'notion-wp' ) . '</option>';
                                                                foreach ( (array) $prop['options'] as $option ) {
                                                                        echo '<option value="' . esc_attr( $option['value'] ) . '">' . esc_html( $option['label'] ) . '</option>';
                                                                }
                                                                echo '</select>';
                                                                break;
                                                        case 'multi_select':
                                                                foreach ( (array) $prop['options'] as $option ) {
                                                                        printf(
                                                                                '<label class="nwp-form-checkbox"><input type="checkbox" name="nwp_prop_%1$s[]" value="%2$s" /> %3$s</label>',
                                                                                esc_attr( $key ),
                                                                                esc_attr( $option['value'] ),
                                                                                esc_html( $option['label'] )
                                                                        );
                                                                }
                                                                break;
                                                        default:
                                                                // 公式/汇总/关联等只读字段不进表单（F-0420）。
                                                }
                                                ?>
                                        </div>
                                        <?php
                                endif;
                        endforeach;
                        ?>

                        <?php if ( isset( $_GET['nwp_form'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                                <?php if ( 'ok' === $_GET['nwp_form'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                                        <div class="nwp-form-success" role="status"><?php esc_html_e( '已提交，感谢你的填写。', 'notion-wp' ); ?></div>
                                <?php elseif ( 'error' === $_GET['nwp_form'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                                        <div class="nwp-form-error" role="alert"><?php esc_html_e( '提交失败：请检查必填项后重试。', 'notion-wp' ); ?></div>
                                <?php endif; ?>
                        <?php endif; ?>

                        <button type="submit" class="nwp-btn nwp-btn-primary nwp-form-submit"><?php echo esc_html( $form['submitLabel'] ); ?></button>
                </form>
                <?php
        }

        /**
         * 表单提交处理（蜜罐 + <3s 机器人判定 + 限流 + 服务端复验，F-0429）。
         */
        public function handle_form_submit() {
                $database_id = isset( $_POST['database_id'] ) ? (int) wp_unslash( $_POST['database_id'] ) : 0;
                $view_id     = isset( $_POST['view_id'] ) ? (int) wp_unslash( $_POST['view_id'] ) : 0;
                $back        = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : home_url( '/' );

                $fail = static function ( $reason ) use ( $back ) {
                        wp_safe_redirect( add_query_arg( 'nwp_form', 'error', $back ) . '#nwp-form-' . rawurlencode( (string) $reason ) );
                        exit;
                };

                if ( ! $database_id || ! wp_verify_nonce( isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', 'nwp_form_' . $database_id ) ) {
                        $fail( 'nonce' );
                }

                $view = $view_id ? Notion_WP_Views::get( $view_id ) : Notion_WP_Views::default_view( $database_id );
                if ( ! $view || 'form' !== $view['type'] || ! empty( $view['config']['form']['closed'] ) ) {
                        $fail( 'closed' );
                }
                if ( ! empty( $view['config']['form']['requireLogin'] ) && ! is_user_logged_in() ) {
                        $fail( 'login' );
                }

                // 蜜罐。
                if ( ! empty( $_POST['nwp_hp_website'] ) ) {
                        $fail( 'spam' );
                }
                // 时间戳：< 3 秒提交判为机器人（F2.6）。
                $form_time = isset( $_POST['nwp_form_time'] ) ? (int) $_POST['nwp_form_time'] : 0;
                if ( $form_time && ( time() - $form_time ) < 3 ) {
                        $fail( 'spam' );
                }
                // 限流：每 IP 每分钟 5 次。
                $ip_hash = md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' ); // 不存明文 IP（F-0428）。
                $rate_key = 'nwp_form_rl_' . $ip_hash;
                if ( (int) get_transient( $rate_key ) >= 5 ) {
                        $fail( 'rate' );
                }
                set_transient( $rate_key, (int) get_transient( $rate_key ) + 1, MINUTE_IN_SECONDS );

                $post_type = Notion_WP_Post_Types::database_post_type( $database_id );
                $registry  = Notion_WP_Properties::registry( $database_id );
                $title     = isset( $_POST['nwp_title'] ) ? sanitize_text_field( wp_unslash( $_POST['nwp_title'] ) ) : '';

                // 服务端必填复验（F-0421：不能只靠前端）。
                if ( '' === $title ) {
                        $fail( 'title' );
                }

                $properties = array();
                foreach ( (array) $_POST as $raw_key => $raw_value ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- 已验证。
                        if ( 0 !== strpos( (string) $raw_key, 'nwp_prop_' ) ) {
                                continue;
                        }
                        $key = sanitize_key( substr( (string) $raw_key, strlen( 'nwp_prop_' ) ) );
                        if ( ! isset( $registry[ $key ] ) ) {
                                continue;
                        }
                        if ( is_array( $raw_value ) ) {
                                $properties[ $key ] = array_map( 'sanitize_text_field', array_map( 'wp_unslash', $raw_value ) );
                        } else {
                                $properties[ $key ] = sanitize_text_field( wp_unslash( $raw_value ) );
                        }
                }

                $result = Notion_WP_Entries::create(
                        array(
                                'post_type'  => $post_type,
                                'title'      => $title,
                                'status'     => ! empty( $view['config']['form']['entryStatus'] ) ? $view['config']['form']['entryStatus'] : 'draft', // 默认草稿（F-0426）。
                                'properties' => $properties,
                                'author'     => get_current_user_id(),
                        )
                );

                if ( is_wp_error( $result ) ) {
                        $fail( 'save' );
                }

                // 成功：提示页或跳转（F-0426）。
                $success_mode = isset( $view['config']['form']['successMode'] ) ? $view['config']['form']['successMode'] : 'message';
                $redirect     = 'redirect' === $success_mode && ! empty( $view['config']['form']['successUrl'] )
                        ? $view['config']['form']['successUrl']
                        : add_query_arg( 'nwp_form', 'ok', $back );

                wp_safe_redirect( $redirect );
                exit;
        }
}
