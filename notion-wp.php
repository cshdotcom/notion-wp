<?php
/**
 * Plugin Name:       Notion WP — 多维表格与内容结构
 * Plugin URI:        https://github.com/cshdotcom/notion-wp
 * Description:       用 WordPress 自己的内容，做 Notion 式的组织：给文章和页面加属性，用多种视图查看，在编辑器里两下完成链接、建库、建文章。
 * Version:           2.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            cshdotcom
 * Author URI:        https://github.com/cshdotcom
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       notion-wp
 * Domain Path:       /languages
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 常量（文档 §2 技术约束 / §3 命名规则）
 * ---------------------------------------------------------------------- */

define( 'NOTION_WP_VERSION', '2.1.0' );
define( 'NOTION_WP_DB_VERSION', '2.0.0' );      // 自定义表结构版本，升级用。
define( 'NOTION_WP_FILE', __FILE__ );
define( 'NOTION_WP_DIR', plugin_dir_path( __FILE__ ) );
define( 'NOTION_WP_URL', plugin_dir_url( __FILE__ ) );
define( 'NOTION_WP_REST_NS', 'notion-wp/v1' );  // REST 统一前缀（F-0861）。
define( 'NOTION_WP_OPTION', 'notion_wp_settings' );        // 所有设置合并为一个 option。
define( 'NOTION_WP_CPT_OPTION', 'notion_wp_post_types' );  // 动态注册的业务 CPT 清单。

/* -------------------------------------------------------------------------
 * PHP / WP 环境守卫（宁可明确报错，不要半套运行）
 * ---------------------------------------------------------------------- */

if ( version_compare( PHP_VERSION, '7.4.0', '<' ) ) {
        add_action( 'admin_notices', function () {
                printf(
                        '<div class="notice notice-error"><p>%s</p></div>',
                        esc_html__( 'Notion WP 需要 PHP 7.4 或更高版本，当前站点无法启用。请联系主机升级 PHP。', 'notion-wp' )
                );
        } );
        return;
}

if ( version_compare( get_bloginfo( 'version' ), '6.4', '<' ) ) {
        add_action( 'admin_notices', function () {
                printf(
                        '<div class="notice notice-error"><p>%s</p></div>',
                        esc_html__( 'Notion WP 需要 WordPress 6.4 或更高版本。请先升级 WordPress。', 'notion-wp' )
                );
        } );
        return;
}

/* -------------------------------------------------------------------------
 * 自动加载（无 Composer 运行时依赖，文档 §16.2）
 * ---------------------------------------------------------------------- */

spl_autoload_register(
        static function ( $class_name ) {
                if ( 0 !== strpos( $class_name, 'Notion_WP_' ) ) {
                        return;
                }
                // Notion_WP_Post_Types → class-post-types.php（文档 §3 命名规则）。
                $suffix = substr( $class_name, strlen( 'Notion_WP_' ) );
                $file   = strtolower( str_replace( '_', '-', $suffix ) );
                $path   = NOTION_WP_DIR . 'includes/class-' . $file . '.php';
                if ( file_exists( $path ) ) {
                        require_once $path;
                }
        }
);

/* -------------------------------------------------------------------------
 * 激活 / 停用 / 升级（文档 §5）
 * ---------------------------------------------------------------------- */

register_activation_hook(
        __FILE__,
        static function ( $network_wide = false ) {
                Notion_WP_Install::activate( $network_wide );
        }
);

register_deactivation_hook(
        __FILE__,
        static function () {
                Notion_WP_Install::deactivate();
        }
);

// 升级例程：版本号比较，按顺序执行（不依赖再次激活）。
add_action(
        'plugins_loaded',
        static function () {
                $installed_db_version = get_option( 'notion_wp_db_version', '' );
                if ( NOTION_WP_DB_VERSION !== $installed_db_version && '' !== $installed_db_version ) {
                        Notion_WP_Install::upgrade( $installed_db_version );
                }
        },
        5
);

// 多站点：新站点初始化时建表（F-0975 / §5）。
add_action( 'wp_initialize_site', static function ( $site ) {
        if ( is_plugin_active_for_network( plugin_basename( NOTION_WP_FILE ) ) ) {
                switch_to_blog( (int) $site->blog_id );
                Notion_WP_Install::create_tables();
                Notion_WP_Install::seed_defaults( false );
                restore_current_blog();
        }
} );

/* -------------------------------------------------------------------------
 * 插件主体（单例服务容器）
 * ---------------------------------------------------------------------- */

/**
 * 返回插件主实例。
 *
 * @return Notion_WP_Plugin
 */
function notion_wp() {
        return Notion_WP_Plugin::instance();
}

// 功能开关注册表（附录 H）：必须最先可用，任何模块都读它。
require_once NOTION_WP_DIR . 'includes/class-feature-registry.php';

// 核心模块在 plugins_loaded 早期挂载，保证所有钩子就位。
add_action(
        'plugins_loaded',
        static function () {
                notion_wp()->boot();
        },
        20
);

// 审计：开关变更落审计表（附录 H16.7）；审计 90 天清理。
add_action( 'nwp_feature_changed', static function ( $key, $old, $new, $user_id ) {
        Notion_WP_Permissions::audit( 'feature_changed', 'feature', 0, compact( 'key', 'old', 'new', 'user_id' ) );
}, 10, 4 );
add_action( 'nwp_features_reset', static function ( $domain, $reset, $user_id ) {
        Notion_WP_Permissions::audit( 'features_reset', 'feature', 0, compact( 'domain', 'reset', 'user_id' ) );
}, 10, 3 );
add_action( 'nwp_audit_gc', static function () {
        global $wpdb;
        $table = Notion_WP_Install::table( 'nwp_audit_log' );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) ); // phpcs:ignore
} );
if ( ! wp_next_scheduled( 'nwp_audit_gc' ) ) {
        wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'nwp_audit_gc' );
}

/* -------------------------------------------------------------------------
 * 模板标签（供主题调用，文档 F-0946）
 * ---------------------------------------------------------------------- */

require_once NOTION_WP_DIR . 'includes/template-tags.php';
