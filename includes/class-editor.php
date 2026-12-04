<?php
/**
 * 编辑器集成：区块注册（7 个）、区块分类、编辑器脚本（文档 §6）。
 *
 * 无构建方案：block.json 引用已注册的脚本句柄（assets/js/blocks.js、
 * assets/js/editor.js 由 PHP 注册并声明 wp-* 依赖），插件开箱即用，
 * 不需要 npm install / wp-scripts（§2：不引入付费第三方库）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Editor {

        /**
         * 挂载钩子。
         */
        public function register() {
                add_action( 'init', array( $this, 'register_blocks' ), 25 );
                add_filter( 'block_categories_all', array( $this, 'block_category' ) );
                add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
        }

        /**
         * 注册脚本句柄（无构建；依赖全部来自 WP 自带包，§2）。
         */
        public static function register_scripts() {
                if ( wp_script_is( 'notion-wp-blocks', 'registered' ) ) {
                        return;
                }

                wp_register_script(
                        'notion-wp-blocks',
                        NOTION_WP_URL . 'assets/js/blocks.js',
                        array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-data', 'wp-api-fetch', 'wp-server-side-render', 'notion-wp-katex' ),
                        NOTION_WP_VERSION,
                        true
                );

                // 2.1：命令面板依赖（WP 6.4+ 才有 wp-commands 句柄；缺失时不声明，脚本内部自行降级）。
                $editor_deps = array(
                        'wp-element',
                        'wp-plugins',
                        'wp-editor',
                        'wp-edit-post',
                        'wp-components',
                        'wp-data',
                        'wp-i18n',
                        'wp-api-fetch',
                        'wp-blocks',
                        'wp-block-editor',
                        'wp-url',
                        'wp-hooks',
                );
                if ( function_exists( 'wp_script_is' ) && wp_script_is( 'wp-commands', 'registered' ) ) {
                        $editor_deps[] = 'wp-commands';
                }

                wp_register_script(
                        'notion-wp-editor',
                        NOTION_WP_URL . 'assets/js/editor.js',
                        $editor_deps,
                        NOTION_WP_VERSION,
                        true
                );

                wp_register_script(
                        'notion-wp-editor-extras',
                        NOTION_WP_URL . 'assets/js/editor-extras.js',
                        array(
                                'wp-element',
                                'wp-plugins',
                                'wp-editor',
                                'wp-edit-post',
                                'wp-components',
                                'wp-data',
                                'wp-i18n',
                                'wp-api-fetch',
                                'wp-blocks',
                                'wp-block-editor',
                                'wp-rich-text',
                                'wp-compose',
                        ),
                        NOTION_WP_VERSION,
                        true
                );

                wp_set_script_translations( 'notion-wp-blocks', 'notion-wp', NOTION_WP_DIR . 'languages' );
                wp_set_script_translations( 'notion-wp-editor', 'notion-wp', NOTION_WP_DIR . 'languages' );

                wp_localize_script(
                        'notion-wp-blocks',
                        'NWP_BLOCKS',
                        array(
                                'restUrl'     => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                'wizardUrl'   => admin_url( 'admin.php?page=notion-wp-new' ),
                                'manageUrl'   => admin_url( 'admin.php?page=notion-wp' ),
                                'canManageDb' => current_user_can( 'nwp_manage_databases' ),
                                'i18n'        => array(
                                        'chooseDatabase'  => __( '选择数据库', 'notion-wp' ),
                                        'newDatabase'     => __( '新建数据库', 'notion-wp' ),
                                        'editDatabase'    => __( '编辑此数据库', 'notion-wp' ),
                                        'view'            => __( '视图', 'notion-wp' ),
                                        'height'          => __( '高度', 'notion-wp' ),
                                        'showToolbar'     => __( '显示工具栏（筛选/搜索/新建）', 'notion-wp' ),
                                        'compact'         => __( '紧凑模式', 'notion-wp' ),
                                        'searchPages'     => __( '搜索页面或文章…', 'notion-wp' ),
                                        'noResults'       => __( '没有找到内容', 'notion-wp' ),
                                        'loading'         => __( '加载中…', 'notion-wp' ),
                                        'change'          => __( '更换', 'notion-wp' ),
                                        'remove'          => __( '移除', 'notion-wp' ),
                                        'variant'         => __( '展示方式', 'notion-wp' ),
                                        'inline'          => __( '行内链接', 'notion-wp' ),
                                        'card'            => __( '卡片', 'notion-wp' ),
                                        'showIcon'        => __( '显示图标', 'notion-wp' ),
                                        'showDescription' => __( '显示摘要', 'notion-wp' ),
                                        'openInNewTab'    => __( '在新窗口打开', 'notion-wp' ),
                                        'icon'            => __( '图标（emoji）', 'notion-wp' ),
                                        'tone'            => __( '色调', 'notion-wp' ),
                                        'calloutTitle'    => __( '标题', 'notion-wp' ),
                                        'collapsible'     => __( '可折叠', 'notion-wp' ),
                                        'defaultOpen'     => __( '默认展开', 'notion-wp' ),
                                        'maxLevel'        => __( '显示到层级', 'notion-wp' ),
                                        'tocTitle'        => __( '标题', 'notion-wp' ),
                                        'tocPlaceholder'  => __( '添加标题后自动生成目录。', 'notion-wp' ),
                                        'todoText'        => __( '待办内容…', 'notion-wp' ),
                                        'dueDate'         => __( '截止日期（可选）', 'notion-wp' ),
                                        'checked'         => __( '已完成', 'notion-wp' ),
                                        'template'        => __( '模板', 'notion-wp' ),
                                        'templateLabel'   => __( '按钮文字', 'notion-wp' ),
                                        'meetingNotes'    => __( '会议记录', 'notion-wp' ),
                                        'weeklyReport'    => __( '周报', 'notion-wp' ),
                                        'projectBrief'    => __( '项目简报', 'notion-wp' ),
                                        'auto'            => __( '自适应', 'notion-wp' ),
                                        'databaseMissing' => __( '数据库不存在，请重新选择。', 'notion-wp' ),
                                ),
                        )
                );
        }

        /**
         * 注册 7 个区块（文档 §6.1 注册代码）。
         */
        public function register_blocks() {
                self::register_scripts();

                $blocks = array( 'database', 'page-link', 'callout', 'toc', 'breadcrumb', 'template-button', 'todo', 'bookmark', 'whiteboard', 'math' );
                foreach ( $blocks as $block ) {
                        $type = register_block_type( NOTION_WP_DIR . 'blocks/' . $block );

                        // H15：开关关闭 → 不可插入（supports.inserter=false），不注销区块。
                        if ( $type && ! self::block_insertable( $block ) ) {
                                $type->supports['inserter'] = false;
                        }
                }
        }

        /**
         * 区块可否插入（block.X 开关 + blocks.enabled 总开关）。
         *
         * @param string $block 区块目录名。
         * @return bool
         */
        public static function block_insertable( $block ) {
                if ( ! nwp_feature_enabled( 'blocks.enabled' ) ) {
                        return false;
                }
                $map = array(
                        'database'       => 'block.database',
                        'page-link'      => 'block.pageLink',
                        'callout'        => 'block.callout',
                        'toc'            => 'blocks.toc',
                        'breadcrumb'     => 'block.breadcrumb',
                        'template-button' => 'block.templateButton',
                        'todo'           => 'block.todo',
                        'bookmark'       => 'embed.bookmark',
                        'whiteboard'     => 'block.whiteboard',
                        'math'           => 'block.math',
                );
                $key = isset( $map[ $block ] ) ? $map[ $block ] : '';
                return '' === $key ? true : nwp_feature_enabled( $key );
        }

        /**
         * 区块分类："内容结构"（唯一分类，文档 §6.1）。
         */
        public function block_category( $categories ) {
                return array_merge(
                        array(
                                array(
                                        'slug'  => 'notion-wp',
                                        'title' => __( '内容结构', 'notion-wp' ),
                                        'icon'  => 'layout',
                                ),
                        ),
                        $categories
                );
        }

        /**
         * 编辑器资产：编辑器插件（侧边栏 / 命令 / [[ 补全 / 快速新建）。
         */
        public function enqueue_editor_assets() {
                Notion_WP_Frontend::register_assets_for_editor();
                wp_enqueue_script( 'notion-wp-editor' );
                wp_enqueue_script( 'notion-wp-editor-extras' );
                wp_enqueue_style( 'notion-wp-katex' );
                wp_enqueue_style( 'notion-wp-editor', NOTION_WP_URL . 'assets/css/editor.css', array(), NOTION_WP_VERSION );

                wp_localize_script(
                        'notion-wp-editor',
                        'NWP_EDITOR',
                        array(
                                'restUrl'      => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ),
                                'adminUrl'     => admin_url( 'admin.php?page=notion-wp' ),
                                'wizardUrl'    => admin_url( 'admin.php?page=notion-wp-new' ),
                                'canManageDb'  => current_user_can( 'nwp_manage_databases' ),
                                'canManageView' => current_user_can( 'nwp_manage_views' ),
                                'canUseAI'     => current_user_can( 'nwp_use_ai' ),
                                'aiConfigured' => (bool) Notion_WP_AI::is_configured(),
                                'postType'     => get_post_type(),
                                'templates'    => array_values( array_map( static function ( $template, $slug ) {
                                        return array(
                                                'id'          => $slug,
                                                'name'        => isset( $template['name'] ) ? $template['name'] : $slug,
                                                'description' => isset( $template['description'] ) ? $template['description'] : '',
                                                'content'     => isset( $template['content'] ) ? $template['content'] : '',
                                        );
                                }, Notion_WP_Templates::library(), array_keys( Notion_WP_Templates::library() ) ) ),
                                'i18n'         => array(
                                        'properties'     => __( '内容属性', 'notion-wp' ),
                                        'pageSettings'   => __( '页面设置', 'notion-wp' ),
                                        'searchPages'    => __( '搜索页面…', 'notion-wp' ),
                                        'noResults'      => __( '没有找到内容', 'notion-wp' ),
                                        'loading'        => __( '加载中…', 'notion-wp' ),
                                        'noPermission'   => __( '无权限', 'notion-wp' ),
                                        'newPost'        => __( '新建文章', 'notion-wp' ),
                                        'quickCreate'    => __( '快速新建', 'notion-wp' ),
                                        'titlePlaceholder' => __( '输入标题，回车创建草稿', 'notion-wp' ),
                                        'created'        => __( '已创建草稿', 'notion-wp' ),
                                        'continueEdit'   => __( '继续编辑', 'notion-wp' ),
                                        'newTab'         => __( '打开新标签', 'notion-wp' ),
                                        'insertLink'     => __( '插入链接', 'notion-wp' ),
                                        'chooseDatabase' => __( '选择数据库', 'notion-wp' ),
                                        'newDatabase'    => __( '新建数据库', 'notion-wp' ),
                                        'editDatabase'   => __( '编辑此数据库', 'notion-wp' ),
                                        'insertTemplate' => __( '插入模板', 'notion-wp' ),
                                        'viewBacklinks'  => __( '查看反向链接', 'notion-wp' ),
                                        'exportMarkdown' => __( '导出 Markdown', 'notion-wp' ),
                                        'saveFailed'     => __( '保存失败，请重试', 'notion-wp' ),
                                        'private'        => __( '私密内容', 'notion-wp' ),
                                        'empty'          => __( '还没有属性', 'notion-wp' ),
                                ),
                        )
                );
        }
}
