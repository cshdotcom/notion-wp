<?php
/**
 * 安装器：建表、默认配置、示例数据、升级例程（文档 §4.4 / §5）。
 *
 * 所有建表使用 dbDelta，表名带 $wpdb->prefix；多站点网络激活时按站点建表。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Install {

        /**
         * 需要创建的表名清单（不含前缀后缀）。
         *
         * @return string[]
         */
        public static function table_keys() {
                return array( 'nwp_views', 'nwp_index', 'nwp_relations', 'nwp_notifications', 'nwp_counters', 'nwp_templates', 'nwp_presence', 'nwp_audit_log', 'nwp_upload_sessions', 'nwp_upload_hash_index', 'nwp_db_members', 'nwp_rate_limits', 'nwp_job_queue', 'nwp_webhook_events' );
        }

        /**
         * 完整表名。
         *
         * @param string $key 表键名。
         * @return string
         */
        public static function table( $key ) {
                global $wpdb;
                return $wpdb->prefix . $key;
        }

        /**
         * 激活流程。
         *
         * @param bool $network_wide 是否网络激活。
         */
        public static function activate( $network_wide = false ) {
                if ( is_multisite() && $network_wide ) {
                        $site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
                        foreach ( $site_ids as $site_id ) {
                                switch_to_blog( (int) $site_id );
                                self::create_tables();
                                Notion_WP_Permissions::grant_capabilities();
                                Notion_WP_Permissions::reconcile_capabilities();
                                self::seed_defaults( false );
                                restore_current_blog();
                        }
                } else {
                        self::create_tables();
                        Notion_WP_Permissions::grant_capabilities();
                        Notion_WP_Permissions::reconcile_capabilities();
                        self::seed_defaults( true );
                }

                // 首次激活标记 + 引导跳转。
                if ( ! get_option( 'notion_wp_activated_at', 0 ) ) {
                        update_option( 'notion_wp_activated_at', time(), false );
                        update_option( 'notion_wp_activation_redirect', 1, false );
                }
        }

        /**
         * 停用：不删数据，只清理临时缓存与临时目录（文档 §5）。
         */
        public static function deactivate() {
                wp_cache_flush_group( 'notion-wp' );
                $upload = wp_upload_dir();
                $tmp    = trailingslashit( $upload['basedir'] ) . 'nwp-tmp';
                if ( is_dir( $tmp ) ) {
                        foreach ( (array) glob( $tmp . '/*' ) as $file ) {
                                if ( is_file( $file ) ) {
                                        @unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 清理临时文件可安全忽略。
                                }
                        }
                        @rmdir( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                }
        }

        /**
         * 建表（dbDelta）。
         */
        public static function create_tables() {
                global $wpdb;
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';

                $charset_collate = $wpdb->get_charset_collate();
                $prefix          = $wpdb->prefix;

                $sql = array();

                // 视图配置表（文档 §4.4）。
                $sql[] = "CREATE TABLE {$prefix}nwp_views (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        database_id BIGINT UNSIGNED NOT NULL,
                        name VARCHAR(191) NOT NULL,
                        type VARCHAR(32) NOT NULL,
                        config LONGTEXT NOT NULL,
                        is_default TINYINT(1) NOT NULL DEFAULT 0,
                        sort_order INT NOT NULL DEFAULT 0,
                        created_by BIGINT UNSIGNED NOT NULL,
                        created_at DATETIME NOT NULL,
                        updated_at DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        KEY database_id (database_id),
                        KEY type (type)
                ) {$charset_collate};";

                // 属性索引表：把可筛选属性扁平化，避免 meta_query 多条件 JOIN 爆炸（F-0305 / F6 三十个坑之 1）。
                $sql[] = "CREATE TABLE {$prefix}nwp_index (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        post_id BIGINT UNSIGNED NOT NULL,
                        property_key VARCHAR(191) NOT NULL,
                        value_text TEXT NULL,
                        value_num DECIMAL(20,6) NULL,
                        value_date DATETIME NULL,
                        value_bool TINYINT(1) NULL,
                        PRIMARY KEY  (id),
                        KEY post_prop (post_id, property_key),
                        KEY prop_text (property_key, value_text(64)),
                        KEY prop_num (property_key, value_num),
                        KEY prop_date (property_key, value_date)
                ) {$charset_collate};";

                // 关系表：关联属性（双向）+ 反向链接共用（文档 §4.4）。
                $sql[] = "CREATE TABLE {$prefix}nwp_relations (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        from_id BIGINT UNSIGNED NOT NULL,
                        to_id BIGINT UNSIGNED NOT NULL,
                        relation_key VARCHAR(191) NOT NULL,
                        sort_order INT NOT NULL DEFAULT 0,
                        PRIMARY KEY  (id),
                        UNIQUE KEY edge (from_id, to_id, relation_key),
                        KEY to_id (to_id),
                        KEY relation_key (relation_key)
                ) {$charset_collate};";

                // 通知表（文档 §4.4）。
                $sql[] = "CREATE TABLE {$prefix}nwp_notifications (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        user_id BIGINT UNSIGNED NOT NULL,
                        type VARCHAR(64) NOT NULL,
                        object_id BIGINT UNSIGNED NOT NULL,
                        actor_id BIGINT UNSIGNED NOT NULL,
                        payload LONGTEXT NULL,
                        is_read TINYINT(1) NOT NULL DEFAULT 0,
                        created_at DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        KEY user_read (user_id, is_read),
                        KEY created_at (created_at)
                ) {$charset_collate};";

                // 计数器表：唯一 ID 属性的原子自增（附录 A）。
                $sql[] = "CREATE TABLE {$prefix}nwp_counters (
                        name VARCHAR(191) NOT NULL,
                        value BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        updated_at DATETIME NOT NULL,
                        PRIMARY KEY  (name)
                ) {$charset_collate};";

                // 在线状态表（协作层，2.0.0 新增）。
                $sql[] = "CREATE TABLE {$prefix}nwp_presence (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        post_id BIGINT UNSIGNED NOT NULL,
                        user_id BIGINT UNSIGNED NOT NULL,
                        mode VARCHAR(16) NOT NULL DEFAULT 'view',
                        last_seen DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        UNIQUE KEY user_post (user_id, post_id),
                        KEY post_id (post_id),
                        KEY last_seen (last_seen)
                ) {$charset_collate};";

                // 审计日志表（附录 H16.7：开关/结构/批量删除，保留 90 天）。
                $sql[] = "CREATE TABLE {$prefix}nwp_audit_log (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        user_id BIGINT UNSIGNED NOT NULL,
                        action VARCHAR(64) NOT NULL,
                        object_type VARCHAR(32) NOT NULL,
                        object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        detail LONGTEXT NULL,
                        ip VARCHAR(45) NULL,
                        created_at DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        KEY user_action (user_id, action),
                        KEY object (object_type, object_id),
                        KEY created_at (created_at)
                ) {$charset_collate};";

                // 库成员表（附录 H22 记录级权限）。
                $sql[] = "CREATE TABLE {$prefix}nwp_db_members (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        database_id BIGINT UNSIGNED NOT NULL,
                        user_id BIGINT UNSIGNED NOT NULL,
                        role VARCHAR(32) NOT NULL DEFAULT 'viewer',
                        created_at DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        UNIQUE KEY db_user (database_id, user_id),
                        KEY user_id (user_id),
                        KEY role (role)
                ) {$charset_collate};";

                // 限流表（REST / 上传 / 评论；按桶聚合，按小时清理）。
                $sql[] = "CREATE TABLE {$prefix}nwp_rate_limits (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        bucket VARCHAR(191) NOT NULL,
                        identifier VARCHAR(191) NOT NULL,
                        hits INT UNSIGNED NOT NULL DEFAULT 0,
                        window_start DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        UNIQUE KEY bucket_id (bucket, identifier),
                        KEY window_start (window_start)
                ) {$charset_collate};";

                // 后台任务队列（导入/导出/合并/清理；长任务不阻塞请求）。
                $sql[] = "CREATE TABLE {$prefix}nwp_job_queue (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        type VARCHAR(64) NOT NULL,
                        payload LONGTEXT NULL,
                        status VARCHAR(16) NOT NULL DEFAULT 'pending',
                        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                        max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
                        scheduled_at DATETIME NOT NULL,
                        started_at DATETIME NULL,
                        finished_at DATETIME NULL,
                        result LONGTEXT NULL,
                        PRIMARY KEY  (id),
                        KEY status_sched (status, scheduled_at),
                        KEY type (type)
                ) {$charset_collate};";

                // Webhook 事件表（出站重试与审计）。
                $sql[] = "CREATE TABLE {$prefix}nwp_webhook_events (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        event VARCHAR(64) NOT NULL,
                        target_url TEXT NOT NULL,
                        payload LONGTEXT NULL,
                        response_code INT NULL,
                        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                        status VARCHAR(16) NOT NULL DEFAULT 'pending',
                        created_at DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        KEY status (status),
                        KEY event (event)
                ) {$charset_collate};";

                // 模板表（附录 A）。
                $sql[] = "CREATE TABLE {$prefix}nwp_templates (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        slug VARCHAR(191) NOT NULL,
                        name VARCHAR(191) NOT NULL,
                        type VARCHAR(32) NOT NULL,
                        config LONGTEXT NOT NULL,
                        version VARCHAR(32) NOT NULL,
                        created_by BIGINT UNSIGNED NOT NULL,
                        created_at DATETIME NOT NULL,
                        updated_at DATETIME NOT NULL,
                        PRIMARY KEY  (id),
                        UNIQUE KEY slug (slug)
                ) {$charset_collate};";

                foreach ( $sql as $statement ) {
                        dbDelta( $statement );
                }

                // 分片上传两表（规格第二部分 §9/§14；独立类维护 schema）。
                foreach ( Notion_WP_Upload_Sessions::schema() as $statement ) {
                        dbDelta( $statement );
                }

                // 分片上传清理任务（§15：每小时；幂等）。
                if ( ! wp_next_scheduled( 'nwp_upload_gc' ) ) {
                        wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'nwp_upload_gc' );
                }

                update_option( 'notion_wp_db_version', NOTION_WP_DB_VERSION, false );
        }

        /**
         * 缺失的表（站点健康用）。
         *
         * @return string[]
         */
        public static function missing_tables() {
                global $wpdb;
                $missing = array();
                foreach ( self::table_keys() as $key ) {
                        $table   = $wpdb->prefix . $key;
                        $exists  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
                        if ( $exists !== $table ) {
                                $missing[] = $table;
                        }
                }
                return $missing;
        }

        /**
         * 写入默认设置与默认示例数据库（M1：至少一个 nwp_project）。
         *
         * @param bool $with_sample_rows 是否写入示例行。
         */
        public static function seed_defaults( $with_sample_rows = true ) {
                // 默认设置（只在不存在时写入，不覆盖用户改动）。
                add_option( NOTION_WP_OPTION, Notion_WP_Plugin::default_settings(), '', false );

                // 已有数据库则不重复建（幂等，F-0280 模板安装幂等）。
                $existing = get_posts(
                        array(
                                'post_type'      => 'nwp_database',
                                'post_status'    => 'any',
                                'posts_per_page' => 1,
                                'fields'         => 'ids',
                        )
                );
                if ( ! empty( $existing ) ) {
                        return;
                }

                $result = Notion_WP_Post_Types::create_database(
                        array(
                                'name'         => __( '项目库', 'notion-wp' ),
                                'slug'         => 'project',
                                'icon'         => '🚀',
                                'template'     => 'project',
                                'create_page'  => true,
                                'sample_data'  => $with_sample_rows && ! Notion_WP_Plugin::get_setting( 'sample_data_seeded' ),
                        )
                );

                if ( ! is_wp_error( $result ) && $with_sample_rows ) {
                        Notion_WP_Plugin::update_setting( 'sample_data_seeded', 1 );
                }
        }

        /**
         * 升级例程：版本号比较，按顺序迁移；失败保留旧版本号（文档 §5）。
         *
         * @param string $from 旧版本号。
         */
        public static function upgrade( $from ) {
                // 重建表结构（dbDelta 幂等，可安全重复执行）。
                self::create_tables();
                Notion_WP_Permissions::grant_capabilities();
                Notion_WP_Permissions::reconcile_capabilities();

                // 1.x → 2.0.0：拼音索引行是新搜索形态，需要重建索引；
                // nwp_presence 由 create_tables 幂等创建。
                if ( version_compare( $from, '2.0.0', '<' ) ) {
                    Notion_WP_Index_Table::rebuild( false, 100, 0 );
                    wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'nwp_audit_gc' );
                }

                update_option( 'notion_wp_db_version', NOTION_WP_DB_VERSION, false );

                /**
                 * 升级完成后触发。
                 *
                 * @param string $from 旧版本。
                 * @param string $to   新版本。
                 */
                do_action( 'nwp_upgraded', $from, NOTION_WP_DB_VERSION );
        }
}
