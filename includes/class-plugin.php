<?php
/**
 * 插件主类：单例 + 服务容器（文档 §3 目录结构 class-plugin.php）。
 *
 * 职责：按固定顺序初始化各模块，持有共享服务实例，不做业务逻辑。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

final class Notion_WP_Plugin {

        /**
         * 单例实例。
         *
         * @var Notion_WP_Plugin|null
         */
        private static $instance = null;

        /**
         * 服务容器。
         *
         * @var array<string, object>
         */
        private $services = array();

        /**
         * 是否已启动。
         *
         * @var bool
         */
        private $booted = false;

        /**
         * 取单例。
         *
         * @return Notion_WP_Plugin
         */
        public static function instance() {
                if ( null === self::$instance ) {
                        self::$instance = new self();
                }
                return self::$instance;
        }

        /**
         * 私有构造。
         */
        private function __construct() {
        }

        /**
         * 禁止克隆。
         */
        private function __clone() {
        }

        /**
         * 禁止反序列化。
         *
         * @throws Exception 总是抛出。
         */
        public function __wakeup() {
                throw new Exception( 'Cannot unserialize a singleton.' );
        }

        /**
         * 启动插件：注册全部模块。
         *
         * 顺序说明：
         * 1. 安装器（升级钩子依赖版本号，最先就位）
         * 2. 文章类型 / 分类法（init 之前构造好配置）
         * 3. 属性 / 视图 / 查询 / 权限（数据层）
         * 4. REST（rest_api_init 挂载）
         * 5. 编辑器与区块 / 前端渲染 / 后台界面（表现层）
         * 6. 导入导出、模板、通知、AI、Webhook（能力层）
         * 7. WP-CLI（命令行存在时）
         */
        public function boot() {
                if ( $this->booted ) {
                        return;
                }
                $this->booted = true;

                $this->services = array(
                        'install'       => new Notion_WP_Install(),
                        'post_types'    => new Notion_WP_Post_Types(),
                        'taxonomies'    => new Notion_WP_Taxonomies(),
                        'properties'    => new Notion_WP_Properties(),
                        'views'         => new Notion_WP_Views(),
                        'formula'       => new Notion_WP_Formula(),
                        'index'         => new Notion_WP_Index_Table(),
                        'query'         => new Notion_WP_Query(),
                        'permissions'   => new Notion_WP_Permissions(),
                        'templates'     => new Notion_WP_Templates(),
                        'notifications' => new Notion_WP_Notifications(),
                        'webhooks'      => new Notion_WP_Webhooks(),
                        'editor'        => new Notion_WP_Editor(),
                        'frontend'      => new Notion_WP_Frontend(),
                        'shortcodes'    => new Notion_WP_Shortcodes(),
                        'admin'         => new Notion_WP_Admin(),
                        'importer'      => new Notion_WP_Importer(),
                        'exporter'      => new Notion_WP_Exporter(),
                        'ai'            => new Notion_WP_AI(),
                        'collaboration' => new Notion_WP_Collaboration(),
                        'integration'   => new Notion_WP_WP_Integration(),
                        'uploads'       => new Notion_WP_Upload_Sessions(),
                        'members'       => new Notion_WP_Members(),
                        'share_tokens'  => new Notion_WP_Share_Tokens(),
                        'page_tools'    => new Notion_WP_Page_Tools(),
                        'blocks_ext'    => new Notion_WP_Blocks_Extended(),
                        'admin_pages'   => new Notion_WP_Admin_Pages(),
                        'queue'         => new Notion_WP_Queue(),
                        'object_storage'=> new Notion_WP_Object_Storage(),
                        'user_prefs'   => new Notion_WP_User_Preferences(),
                );

                foreach ( $this->services as $service ) {
                        if ( method_exists( $service, 'register' ) ) {
                                $service->register();
                        }
                }

                /**
                 * 动作：插件初始化完成（所有模块已注册；第三方扩展入口，规格 §5）。
                 *
                 * 此时所有服务可用，但尚未进入请求分派（wp_loaded 之前）。
                 */
                do_action( 'nwp_loaded', $this );

                // REST 控制器统一在 rest_api_init 挂载。
                $rest_controllers = array(
                        'entries'   => new Notion_WP_REST_Entries(),
                        'databases' => new Notion_WP_REST_Databases(),
                        'views'     => new Notion_WP_REST_Views(),
                        'schema'    => new Notion_WP_REST_Schema(),
                        'files'     => new Notion_WP_REST_Files(),
                        'uploads'   => new Notion_WP_REST_Uploads(),
                        'tools'     => new Notion_WP_REST_Tools(),
                        'collab'    => new Notion_WP_REST_Collab(),
                        'members'   => new Notion_WP_REST_Members(),
                        'pages'     => new Notion_WP_REST_Pages(),
                );
                add_action( 'rest_api_init', static function () use ( $rest_controllers ) {
                        foreach ( $rest_controllers as $controller ) {
                                $controller->register_routes();
                        }
                } );

                // WP-CLI 命令（文档 U1：wp nwp db list / wp nwp index rebuild / wp nwp cache flush）。
                if ( defined( 'WP_CLI' ) && WP_CLI ) {
                        WP_CLI::add_command( 'nwp', 'Notion_WP_CLI' );
                        WP_CLI::add_command( 'nwp db', 'Notion_WP_DB_Command' );
                        WP_CLI::add_command( 'nwp index', 'Notion_WP_Index_Command' );
                        WP_CLI::add_command( 'nwp cache', 'Notion_WP_Cache_Command' );
                }

                // 站点健康集成（F-0984）。
                add_filter( 'site_status_tests', array( $this, 'site_status_tests' ) );

                // 激活后的引导跳转（首次使用体验）。
                add_action( 'admin_init', array( $this, 'maybe_redirect_wizard' ) );
        }

        /**
         * 取服务实例。
         *
         * @param string $name 服务名。
         * @return object|null
         */
        public function service( $name ) {
                return isset( $this->services[ $name ] ) ? $this->services[ $name ] : null;
        }

        /**
         * 读取合并后的设置（单一 option，文档 §3 命名规则）。
         *
         * @param string|null $key 设置键，null 返回全部。
         * @param mixed       $default 默认值。
         * @return mixed
         */
        public static function get_setting( $key = null, $default = null ) {
                $settings = wp_parse_args(
                        (array) get_option( NOTION_WP_OPTION, array() ),
                        self::default_settings()
                );
                if ( null === $key ) {
                        return $settings;
                }
                return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
        }

        /**
         * 写入设置（合并保存）。
         *
         * @param string $key 键。
         * @param mixed  $value 值。
         * @return bool
         */
        public static function update_setting( $key, $value ) {
                $settings         = (array) get_option( NOTION_WP_OPTION, array() );
                $settings[ $key ] = $value;
                return update_option( NOTION_WP_OPTION, $settings, false );
        }

        /**
         * 默认设置。
         *
         * @return array<string, mixed>
         */
        public static function default_settings() {
                return array(
                        'delete_data_on_uninstall' => 0,      // 卸载是否删数据（默认保留）。
                        'show_properties_on_single' => 1,     // 行详情页顶部显示属性摘要。
                        'show_backlinks_on_single' => 1,      // 行详情页底部显示"被引用"。
                        'default_open_mode'        => 'full', // peek | full。
                        'cache_ttl'                => 300,    // 对象缓存秒数。
                        'notifications_email'      => 0,      // 通知是否同时发邮件。
                        'webhook_url'              => '',     // 旧版单一 Webhook（2.1 自动迁移到 webhooks[0]）。
                        'webhook_secret'           => '',     // 旧版签名密钥。
                        'webhooks'                 => array(),// 2.1：多 Webhook 端点 [{label,url,secret,events[],enabled}]。
                        'webhook_log'              => 1,      // 2.1：常规投递是否记日志（测试投递始终记）。
                        'live_ws_url'              => '',     // 2.1：WebSocket 实时通道地址（空 = REST 轮询）。
                        'ai_endpoint'              => '',     // OpenAI 兼容端点。
                        'ai_api_key'               => '',     // API Key（仅服务端使用）。
                        'ai_model'                 => '',     // 模型名。
                        'safe_mode_css'            => 0,      // 安全模式：禁用插件前端样式。
                        'sample_data_seeded'       => 0,      // 是否已写入示例数据。
                        'entry_comments'           => 0,      // 条目讨论：使用 WP 原生评论（默认关）。
                        'presence_enabled'         => 1,      // 在线状态（协作可见性）。
                        'live_refresh'             => 1,      // 视图数据脉搏提示刷新。
                        'pdf_font_regular'         => NOTION_WP_DIR . 'assets/fonts/NotoSansSC-Regular.ttf',
                        'pdf_font_bold'            => NOTION_WP_DIR . 'assets/fonts/NotoSansSC-Bold.ttf',
                        'pdf_font_serif_regular'  => NOTION_WP_DIR . 'assets/fonts/NotoSerifSC-Regular.ttf',
                        'pdf_font_serif_bold'     => NOTION_WP_DIR . 'assets/fonts/NotoSerifSC-Bold.ttf',
                        'pdf_font_tc'             => '',
                        'pdf_font_jp'             => '',
                        /* ---- 分片上传（规格第二部分；全部可单独配置/关闭） ---- */
                        'upload_max_filesize'      => 2048,   // 单文件上限（MB），不能承诺无限大（§10）。
                        'upload_session_ttl'       => 24,     // 断点续传的分片有效期（小时，§10/§15）。
                        'upload_chunk_rate'        => 120,    // 每 IP 每分钟分片数（§16）。
                        'upload_concurrency'       => 3,      // 浏览器并发片数（§10）。
                        'upload_quota_default'     => 0,      // 站点默认配额（MB，0 = 不限；media.uploadQuota 开启后生效）。
                        /* ---- 对象存储直传（默认关闭，密钥仅服务端） ---- */
                        'object_storage_enabled'  => 0,
                        'object_storage_endpoint' => '',
                        'object_storage_key'      => '',
                        'object_storage_secret'   => '',
                        'object_storage_bucket'   => '',
                        'object_storage_region'   => 'us-east-1',
                        'object_storage_prefix'   => 'notion-wp',
                );
        }

        /**
         * 站点健康测试（只读诊断，不自动修复）。
         *
         * @param array $tests 现有测试。
         * @return array
         */
        public function site_status_tests( $tests ) {
                $tests['direct']['notion_wp_tables'] = array(
                        'label' => __( 'Notion WP 数据表完整', 'notion-wp' ),
                        'test'  => array( $this, 'site_status_tables_test' ),
                );
                return $tests;
        }

        /**
         * 数据表健康检查回调。
         *
         * @return array
         */
        public function site_status_tables_test() {
                $result = array(
                        'label'       => __( 'Notion WP 数据表完整', 'notion-wp' ),
                        'status'      => 'good',
                        'badge'       => array(
                                'label' => __( 'Notion WP', 'notion-wp' ),
                                'color' => 'blue',
                        ),
                        'description' => sprintf(
                                '<p>%s</p>',
                                esc_html__( '全部自定义表（视图、索引、关系、通知、计数器、模板）都已创建。', 'notion-wp' )
                        ),
                        'test'        => 'notion_wp_tables',
                );

                $missing = Notion_WP_Install::missing_tables();
                if ( ! empty( $missing ) ) {
                        $result['status']      = 'critical';
                        $result['label']       = __( 'Notion WP 缺少数据表', 'notion-wp' );
                        $result['description'] = sprintf(
                                '<p>%s： %s</p>',
                                esc_html__( '以下数据表缺失，请停用后再启用插件以重建', 'notion-wp' ),
                                esc_html( implode( ', ', $missing ) )
                        );
                }

                return $result;
        }

        /**
         * 激活后首次进入后台引导到"新建数据库"页（成功标准 1：30 秒建库）。
         */
        public function maybe_redirect_wizard() {
                if ( ! current_user_can( 'manage_options' ) ) {
                        return;
                }
                if ( get_option( 'notion_wp_activation_redirect', 0 ) && ! isset( $_GET['nwp_skip_redirect'] ) ) {
                        update_option( 'notion_wp_activation_redirect', 0 );
                        wp_safe_redirect( admin_url( 'admin.php?page=notion-wp&nwp_new=1' ) );
                        exit;
                }
        }
}
