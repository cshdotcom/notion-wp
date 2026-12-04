<?php
/**
 * 分片上传会话引擎（主文档补充件《钩子全链路与分片上传规格》第二部分）。
 *
 * 职责（对应规格 §7~§27）：
 * - 会话表 nwp_upload_sessions：init/片/合并/查询/取消 五端点的状态机；
 * - 会话令牌（§26）：32 字节随机令牌替代 REST nonce，避免长传中途 403；
 * - 哈希校验（§11）：逐片 SHA-256（X-Chunk-Hash）+ 合并后整文件哈希 + 长度校验；
 * - 流式合并（§12/§24）：fopen('ab') 顺序追加、会话行锁防并发、幂等 complete、
 *   每 64MB 检查一次执行时间，磁盘空间预检；
 * - 断点续传（§13）：received_bitmap 记录已收片，GET status 只补缺失片；
 * - 秒传（§14）：nwp_upload_hash_index 哈希索引（media.dedup 开关，可单独启停）；
 * - 清理（§15）：WP-Cron 每小时清理过期会话与临时分片；
 * - 安全（§16/§25）：逐片令牌 + 能力 + 会话归属三件套，MIME 双校验
 *   （扩展名白名单 + finfo_file），危险扩展黑名单，文件名清洗 + 唯一化；
 * - 配额（§23）：init 阶段即拒收（已用 + 本次总量），按用户维度累加/扣减；
 * - 上传日志（§23）：按会话聚合（不一片一行），关键事件入审计日志。
 *
 * 与 wp_handle_upload 的边界（§25）：分片走 PUT 原始 body，不经过 $_FILES；
 * 合并后直接 wp_insert_attachment，类型校验复用 wp_check_filetype_and_ext。
 *
 * 扩展钩子（本文档 §5，第三方可用）：
 * - filter nwp_upload_chunk_size ( int $bytes )          改分片大小；
 * - filter nwp_upload_validate ( bool|WP_Error $ok, array $file ) 上传校验（外部扫描接入点）；
 * - action nwp_upload_before_merge ( array $session )    合并前；
 * - action nwp_upload_completed ( int $attachment_id, array $session ) 合并完成；
 * - action nwp_upload_failed ( array $session, string $reason ) 失败（保留会话可重试）；
 * - action nwp_upload_aborted ( array $session )         取消清理。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Upload_Sessions {

        /**
         * 会话状态机：pending → uploading → merging → done；
         * 任一步失败 → failed（保留分片可重试）；主动取消 → aborted。
         */
        const STATUS_PENDING   = 'pending';
        const STATUS_UPLOADING = 'uploading';
        const STATUS_MERGING   = 'merging';
        const STATUS_DONE      = 'done';
        const STATUS_FAILED    = 'failed';
        const STATUS_ABORTED   = 'aborted';

        /** 临时目录名（位于 wp_upload_dir()['basedir'] 之下，§15/§25）。 */
        const TMP_DIR_NAME = 'nwp-tmp';

        /** 单用户并行活跃会话上限（§16）。 */
        const MAX_ACTIVE_SESSIONS = 2;

        /** 最小/最大分片（§10）：256KB ~ 8MB。 */
        const MIN_CHUNK_SIZE = 262144;   // 256KB.
        const MAX_CHUNK_SIZE = 8388608;  // 8MB.

        /** 秒传哈希计算上限（§11）：大于此值的文件前端跳过整文件哈希。 */
        const HASH_FILE_LIMIT = 209715200; // 200MB.

        /**
         * 注册（由插件主类调用；钩子位置遵循规格 §1 时序图）。
         *
         * - init 较晚优先级：建表检查（不抢业务）；
         * - cron_schedules / 定时任务：注册在 init 之后由 WP-Cron 调度（§5 规则）；
         * - delete_attachment：清理该附件的临时残留与哈希索引（§15）。
         */
        public function register() {
                // 建表（幂等，dbDelta；独立版本号，已激活站点免重新激活）。
                add_action( 'init', array( $this, 'maybe_upgrade_tables' ), 20 );

                // 每小时清理过期会话（§15）。hourly 是 WP 内置间隔。
                add_action( 'nwp_upload_gc', array( $this, 'cron_cleanup' ) );

                // 附件删除 → 清哈希索引 + 临时残留（§15）。
                add_action( 'delete_attachment', array( $this, 'on_delete_attachment' ) );

                // 用户资料页：上传配额与用量（用户管理对应位置注册，规格第三部分）。
                add_action( 'show_user_profile', array( $this, 'render_profile_fields' ) );
                add_action( 'edit_user_profile', array( $this, 'render_profile_fields' ) );
                add_action( 'personal_options_update', array( $this, 'save_profile_fields' ) );
                add_action( 'edit_user_profile_update', array( $this, 'save_profile_fields' ) );

                // 用户列表：空间用量列。
                add_filter( 'manage_users_columns', array( $this, 'users_column' ) );
                add_filter( 'manage_users_custom_column', array( $this, 'users_column_content' ), 10, 3 );
        }

        /* =====================================================================
         * 表结构（§9 会话表 + §14 哈希索引表）
         * ================================================================== */

        /**
         * 表 key（纳入 Notion_WP_Install::table_keys 与站点健康检查）。
         *
         * @return string[]
         */
        public static function table_keys() {
                return array( 'nwp_upload_sessions', 'nwp_upload_hash_index' );
        }

        /**
         * 表名（与 Notion_WP_Install::table 同一约定：key 含 nwp_ 前缀）。
         *
         * @param string $key nwp_upload_sessions|nwp_upload_hash_index 或简写。
         * @return string
         */
        public static function table( $key ) {
                global $wpdb;
                if ( 0 !== strpos( $key, 'nwp_' ) ) {
                        $key = 'nwp_' . $key;
                }
                return $wpdb->prefix . $key;
        }

        /**
         * 建表 SQL（dbDelta 格式，幂等）。
         *
         * @return string[]
         */
        public static function schema() {
                global $wpdb;
                $charset = $wpdb->get_charset_collate();

                $sql   = array();
                $sql[] = "CREATE TABLE {$wpdb->prefix}nwp_upload_sessions (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        session_key VARCHAR(64) NOT NULL DEFAULT '',
                        user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        ip VARCHAR(45) NOT NULL DEFAULT '',
                        filename VARCHAR(255) NOT NULL DEFAULT '',
                        mime VARCHAR(128) NOT NULL DEFAULT '',
                        ext VARCHAR(16) NOT NULL DEFAULT '',
                        total_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        chunk_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        total_chunks INT UNSIGNED NOT NULL DEFAULT 0,
                        received_bitmap LONGTEXT NULL,
                        received_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        file_hash VARCHAR(64) NOT NULL DEFAULT '',
                        token_hash VARCHAR(64) NOT NULL DEFAULT '',
                        temp_dir VARCHAR(255) NOT NULL DEFAULT '',
                        status VARCHAR(16) NOT NULL DEFAULT 'pending',
                        attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        retries INT UNSIGNED NOT NULL DEFAULT 0,
                        log LONGTEXT NULL,
                        created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
                        updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
                        completed_at DATETIME NULL,
                        PRIMARY KEY  (id),
                        UNIQUE KEY session_key (session_key),
                        KEY user_status (user_id, status),
                        KEY file_hash (file_hash),
                        KEY cleanup (status, updated_at)
                ) {$charset};";

                $sql[] = "CREATE TABLE {$wpdb->prefix}nwp_upload_hash_index (
                        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        file_hash VARCHAR(64) NOT NULL DEFAULT '',
                        file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        owner_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                        created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
                        PRIMARY KEY  (id),
                        UNIQUE KEY file_hash (file_hash),
                        KEY owner (owner_id),
                        KEY attachment (attachment_id)
                ) {$charset};";

                return $sql;
        }

        /**
         * 惰性建表（已激活站点升级到 2.0.1+ 时自动补表）。
         */
        public function maybe_upgrade_tables() {
                $installed = get_option( 'nwp_upload_db_version', '' );
                if ( NOTION_WP_VERSION === $installed ) {
                        return;
                }
                self::create_tables();
        }

        /**
         * 建表（dbDelta）。
         */
        public static function create_tables() {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
                foreach ( self::schema() as $statement ) {
                        dbDelta( $statement );
                }
                update_option( 'nwp_upload_db_version', NOTION_WP_VERSION, false );
        }

        /* =====================================================================
         * 配置（§10 参数表 + §23 配额；全部走设置，可单独开启关闭）
         * ================================================================== */

        /**
         * 分片大小（字节）：min(2MB, post_max_size - 1MB)，夹在 256KB~8MB，
         * 经 nwp_upload_chunk_size 过滤器（U13：过滤器改 1MB 实际按 1MB 切）。
         *
         * @return int
         */
        public static function chunk_size() {
                $post_max = self::parse_ini_size( ini_get( 'post_max_size' ) );
                $size     = 2 * MB_IN_BYTES;
                if ( $post_max > 0 ) {
                        $size = min( $size, max( self::MIN_CHUNK_SIZE, $post_max - MB_IN_BYTES ) );
                }
                $size = max( self::MIN_CHUNK_SIZE, min( self::MAX_CHUNK_SIZE, (int) $size ) );

                // 用户级偏好（个人资料 → Notion WP 偏好）：只能更小，不能超过服务器上限。
                if ( class_exists( 'Notion_WP_User_Preferences' ) ) {
                        $prefs = Notion_WP_User_Preferences::get();
                        if ( ! empty( $prefs['nwp_upload_chunk'] ) ) {
                                $size = min( $size, max( self::MIN_CHUNK_SIZE, (int) $prefs['nwp_upload_chunk'] * MB_IN_BYTES ) );
                        }
                }

                /**
                 * 过滤器：改分片大小（字节）。必须落在 256KB~8MB，越界值被夹回。
                 *
                 * @param int $size 计算出的默认分片大小。
                 */
                $size = (int) apply_filters( 'nwp_upload_chunk_size', $size );
                return max( self::MIN_CHUNK_SIZE, min( self::MAX_CHUNK_SIZE, $size ) );
        }

        /**
         * 单文件上限（字节，默认 2GB，可配；§10"不能承诺无限大"）。
         *
         * @return int
         */
        public static function max_file_size() {
                $mb = (int) Notion_WP_Plugin::get_setting( 'upload_max_filesize', 2048 );
                return max( 1, $mb ) * MB_IN_BYTES;
        }

        /**
         * 会话有效期（小时，默认 24；断点续传的分片有效期，可设置）。
         *
         * @return int
         */
        public static function session_ttl() {
                $hours = (int) Notion_WP_Plugin::get_setting( 'upload_session_ttl', 24 );
                // 用户级偏好：断点续传有效期可单独设置（不超过站点上限）。
                if ( class_exists( 'Notion_WP_User_Preferences' ) && is_user_logged_in() ) {
                        $prefs = Notion_WP_User_Preferences::get();
                        if ( ! empty( $prefs['nwp_upload_ttl'] ) ) {
                                $hours = min( $hours, (int) $prefs['nwp_upload_ttl'] );
                        }
                }
                return max( 1, min( 720, $hours ) ); // 1 小时 ~ 30 天。
        }

        /**
         * 每分钟每 IP 分片数上限（§16：默认 120）。
         *
         * @return int
         */
        public static function chunk_rate_limit() {
                return max( 10, (int) Notion_WP_Plugin::get_setting( 'upload_chunk_rate', 120 ) );
        }

        /**
         * 浏览器并发上传片数（§10：默认 3）。
         *
         * @return int
         */
        public static function concurrency() {
                return max( 1, min( 6, (int) Notion_WP_Plugin::get_setting( 'upload_concurrency', 3 ) ) );
        }

        /**
         * 秒传（哈希索引）是否启用（可单独开启关闭；默认关，省资源）。
         *
         * @return bool
         */
        public static function dedup_enabled() {
                if ( ! nwp_feature_enabled( 'media.dedup' ) ) {
                        return false;
                }
                // 用户可单独关闭秒传（省资源 / 隐私考虑）。
                if ( class_exists( 'Notion_WP_User_Preferences' ) && is_user_logged_in() ) {
                        $prefs = Notion_WP_User_Preferences::get();
                        if ( empty( $prefs['nwp_upload_dedup'] ) ) {
                                return false;
                        }
                }
                return true;
        }

        /**
         * 配额是否启用（media.uploadQuota 开关，默认关）。
         *
         * @return bool
         */
        public static function quota_enabled() {
                return (bool) nwp_feature_enabled( 'media.uploadQuota' );
        }

        /**
         * 解析 ini 的简写容量（"2M" → 2097152）。
         *
         * @param string|int $value ini 值。
         * @return int 字节；0 表示未知。
         */
        public static function parse_ini_size( $value ) {
                if ( is_numeric( $value ) ) {
                        return (int) $value;
                }
                $value = trim( (string) $value );
                if ( '' === $value ) {
                        return 0;
                }
                $unit = strtolower( substr( $value, -1 ) );
                $num  = (int) $value;
                switch ( $unit ) {
                        case 'g':
                                $num *= GB_IN_BYTES;
                                break;
                        case 'm':
                                $num *= MB_IN_BYTES;
                                break;
                        case 'k':
                                $num *= KB_IN_BYTES;
                                break;
                }
                return $num;
        }

        /* =====================================================================
         * 安全（§16/§25）
         * ================================================================== */

        /**
         * 危险扩展黑名单（§16 禁止列表；比白名单更早拒绝，双保险）。
         *
         * @return string[]
         */
        public static function denied_extensions() {
                return array(
                        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phps', 'phar',
                        'svg', 'svgz',              // 可含脚本（XSS）。
                        'exe', 'com', 'bat', 'cmd', 'msi', 'dll', 'so', 'bin',
                        'sh', 'bash', 'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'jsp',
                        'html', 'htm', 'js', 'mjs', 'jar', 'htaccess', 'sql', 'vbs',
                );
        }

        /**
         * 扩展名白名单：wp_get_allowed_mime_types() 逐类型检查 + 功能开关
         * （media.image/video/audio/file 关闭时对应类型拒收，U11：接口 404/400）。
         *
         * @param string $ext 小写扩展名（不含点）。
         * @return bool
         */
        public static function extension_allowed( $ext ) {
                if ( in_array( $ext, self::denied_extensions(), true ) ) {
                        return false;
                }
                $allowed = wp_get_allowed_mime_types();
                $check   = array();
                foreach ( $allowed as $exts => $mime ) {
                        foreach ( explode( '|', $exts ) as $e ) {
                                $check[ strtolower( $e ) ] = $mime;
                        }
                }
                if ( ! isset( $check[ $ext ] ) ) {
                        return false;
                }

                // 功能开关：按 mime 族逐类把关（H13 判定顺序）。
                $mime = $check[ $ext ];
                if ( 0 === strpos( $mime, 'image/' ) && ! nwp_feature_enabled( 'media.image' ) ) {
                        return false;
                }
                if ( 0 === strpos( $mime, 'video/' ) && ! nwp_feature_enabled( 'media.video' ) ) {
                        return false;
                }
                if ( 0 === strpos( $mime, 'audio/' ) && ! nwp_feature_enabled( 'media.audio' ) ) {
                        return false;
                }
                return true;
        }

        /**
         * MIME 双校验（§16/§25）：扩展名映射与 finfo_file 实际类型比对。
         *
         * @param string $file 文件路径。
         * @param string $ext  扩展名。
         * @return true|WP_Error
         */
        public static function verify_real_mime( $file, $ext ) {
                if ( ! function_exists( 'finfo_open' ) ) {
                        return true; // 环境无 finfo：只保留白名单校验（记录日志）。
                }
                $finfo = finfo_open( FILEINFO_MIME_TYPE );
                $real  = finfo_file( $finfo, $file );
                finfo_close( $finfo );

                if ( false === $real ) {
                        return true; // 检测失败不误杀（图片仍走 wp_check_filetype_and_ext 二次验证）。
                }

                $expected = wp_check_filetype( 'x.' . $ext );
                $expected = isset( $expected['type'] ) ? $expected['type'] : '';

                // 文本/容器族放宽（txt/csv/log 等都会识别成 text/plain）。
                $families = array(
                        'text/plain'  => array( 'txt', 'csv', 'md', 'log', 'json', 'tsv' ),
                        'text/x-asm'  => array( 'txt', 'log' ),
                        'application/octet-stream' => array(), // 兜底族：放行，靠白名单。
                );
                $mime_of_ext = self::mime_family( $ext );
                $ok = ( '' === $expected || $real === $expected || $real === $mime_of_ext )
                        || ( isset( $families[ $real ] ) && in_array( $ext, $families[ $real ], true ) );

                /**
                 * 过滤器：外部扫描接入点（病毒扫描、DLP 等；返回 false 或 WP_Error 拒收）。
                 *
                 * @param bool|WP_Error $ok   是否放行。
                 * @param array         $file {path, ext, mime, real_mime, filename}。
                 */
                $ok = apply_filters( 'nwp_upload_validate', $ok, compact( 'real', 'mime_of_ext' ) + array(
                        'path'     => $file,
                        'ext'      => $ext,
                        'expected' => $expected,
                ) );

                if ( true !== $ok ) {
                        return is_wp_error( $ok ) ? $ok : new WP_Error(
                                'nwp_upload_bad_type',
                                __( '文件内容与扩展名不一致，已拒绝。', 'notion-wp' )
                        );
                }
                return true;
        }

        /**
         * 扩展名的常见实际 mime 族（finfo 实测口径）。
         *
         * @param string $ext 扩展名。
         * @return string
         */
        protected static function mime_family( $ext ) {
                $map = array(
                        'jpg'  => 'image/jpeg',
                        'jpeg' => 'image/jpeg',
                        'png'  => 'image/png',
                        'gif'  => 'image/gif',
                        'webp' => 'image/webp',
                        'avif' => 'image/avif',
                        'pdf'  => 'application/pdf',
                        'zip'  => 'application/zip',
                        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                        'doc'  => 'application/msword',
                        'xls'  => 'application/vnd.ms-excel',
                        'ppt'  => 'application/vnd.ms-powerpoint',
                        'mp4'  => 'video/mp4',
                        'mov'  => 'video/quicktime',
                        'mp3'  => 'audio/mpeg',
                        'wav'  => 'audio/x-wav',
                        'csv'  => 'text/plain',
                        'txt'  => 'text/plain',
                        'json' => 'text/plain',
                        'md'   => 'text/plain',
                );
                return isset( $map[ $ext ] ) ? $map[ $ext ] : '';
        }

        /**
         * 清洗文件名（§16）：去路径穿越、空字节、控制字符。
         *
         * @param string $filename 原始文件名。
         * @return string
         */
        public static function sanitize_filename( $filename ) {
                $filename = (string) $filename;
                // 去目录部分与 ../ 穿越、空字节与控制字符。
                $filename = str_replace( "\0", '', $filename );
                $filename = preg_replace( '/[\\x00-\\x1f\\x7f]/u', '', $filename );
                $filename = str_replace( array( '../', '..\\', '/' ), '', $filename );
                return sanitize_file_name( wp_basename( $filename ) );
        }

        /**
         * 分片速率限制（§16：每 IP 每分钟 120 片，超限 429）。
         *
         * @return true|WP_Error
         */
        public static function check_chunk_rate() {
                $ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
                $limit = self::chunk_rate_limit();
                $key   = 'nwp_rl_chunks_' . md5( $ip . '|' . (int) ceil( time() / MINUTE_IN_SECONDS ) );
                $count = (int) get_transient( $key );
                if ( $count >= $limit ) {
                        return new WP_Error(
                                'nwp_rate_limited',
                                __( '上传分片过于频繁，请稍后再试。', 'notion-wp' ),
                                array( 'status' => 429, 'retry_after' => 60 )
                        );
                }
                set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
                return true;
        }

        /* =====================================================================
         * 令牌（§26：会话令牌替代 nonce）
         * ================================================================== */

        /**
         * 签发会话令牌：32 随机字节 hex（64 字符），库中只存 sha256。
         *
         * @param int $session_id 会话 ID。
         * @return array{token:string, hash:string}
         */
        public static function issue_token( $session_id ) {
                $token = wp_generate_password( 64, false, false ); // hex-ish 64 字符随机串。
                $hash  = hash( 'sha256', $token );
                global $wpdb;
                $wpdb->update(
                        self::table( 'upload_sessions' ),
                        array( 'token_hash' => $hash, 'updated_at' => current_time( 'mysql' ) ),
                        array( 'id' => (int) $session_id )
                );
                return array( 'token' => $token, 'hash' => $hash );
        }

        /**
         * 校验会话令牌（逐片鉴权：令牌 + 会话归属 + 状态有效）。
         *
         * @param string $session_key 会话 key。
         * @param string $token       客户端令牌。
         * @return array|WP_Error 会话行或错误（401 令牌无效 / 403 非本会话 / 410 会话过期）。
         */
        public static function verify_token( $session_key, $token ) {
                $session = self::get_session( $session_key );
                if ( ! $session ) {
                        return new WP_Error( 'nwp_not_found', __( '上传会话不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                if ( '' === $session['token_hash'] || ! hash_equals( $session['token_hash'], hash( 'sha256', (string) $token ) ) ) {
                        return new WP_Error( 'nwp_unauthorized', __( '上传令牌无效。', 'notion-wp' ), array( 'status' => 401 ) );
                }
                if ( (int) $session['user_id'] !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
                        return new WP_Error( 'nwp_forbidden', __( '这是别人的上传会话。', 'notion-wp' ), array( 'status' => 403 ) );
                }
                if ( self::STATUS_DONE === $session['status'] || self::STATUS_ABORTED === $session['status'] ) {
                        return new WP_Error( 'nwp_session_expired', __( '会话已结束。', 'notion-wp' ), array( 'status' => 410 ) );
                }
                if ( self::session_expired( $session ) ) {
                        return new WP_Error( 'nwp_session_expired', __( '会话已过期，请重新开始上传。', 'notion-wp' ), array( 'status' => 410 ) );
                }
                return $session;
        }

        /* =====================================================================
         * 会话生命周期（§8 五端点背后的状态机）
         * ================================================================== */

        /**
         * init（§8/§9）：建会话，返回 session_key/token/chunk_size/已收片位图。
         *
         * @param array $args {user_id, filename, size, mime?, file_hash?, post_id?}
         * @return array|WP_Error 会话信息（含 token 与断点恢复位图）。
         */
        public static function init_session( $args ) {
                global $wpdb;

                $defaults = array(
                        'user_id'    => get_current_user_id(),
                        'filename'   => '',
                        'size'       => 0,
                        'mime'       => '',
                        'file_hash'  => '',
                        'post_id'    => 0,
                        'skip_dedup' => 0,
                );
                $args = wp_parse_args( $args, $defaults );
                $user_id = (int) $args['user_id'];
                $size    = (int) $args['size'];

                if ( $user_id < 1 ) {
                        return new WP_Error( 'nwp_unauthorized', __( '请先登录。', 'notion-wp' ), array( 'status' => 401 ) );
                }
                if ( ! current_user_can( 'upload_files' ) && $user_id !== get_current_user_id() ) {
                        return new WP_Error( 'nwp_forbidden', __( '你没有上传权限。', 'notion-wp' ), array( 'status' => 403 ) );
                }

                // ---- 大小检查（§10：init 阶段就拒绝，不等传完）。
                $max = self::max_file_size();
                if ( $size < 1 || $size > $max ) {
                        return new WP_Error(
                                'nwp_upload_too_large',
                                sprintf( __( '文件必须介于 1 字节与 %s 之间。', 'notion-wp' ), size_format( $max ) ),
                                array( 'status' => 413, 'max' => $max )
                        );
                }

                // ---- 文件名与扩展名。
                $filename = self::sanitize_filename( $args['filename'] );
                $ext      = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
                if ( '' === $filename || '' === $ext ) {
                        return new WP_Error( 'nwp_upload_bad_type', __( '文件名必须包含扩展名。', 'notion-wp' ), array( 'status' => 400 ) );
                }
                if ( ! self::extension_allowed( $ext ) ) {
                        return new WP_Error(
                                'nwp_upload_bad_type',
                                __( '不支持的文件类型（可执行文件、网页与 SVG 已禁止）。', 'notion-wp' ),
                                array( 'status' => 415, 'ext' => $ext )
                        );
                }

                $file_hash = strtolower( preg_replace( '/[^a-f0-9]/', '', (string) $args['file_hash'] ) );
                if ( '' !== $file_hash && 64 !== strlen( $file_hash ) ) {
                        return new WP_Error( 'nwp_bad_request', __( '文件哈希格式不正确。', 'notion-wp' ), array( 'status' => 400 ) );
                }

                // ---- 活跃会话数（§16：每用户同时 2 个）。
                $table  = self::table( 'upload_sessions' );
                $active = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND status IN ('pending','uploading','merging') AND updated_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- 表名来自白名单。
                        $user_id,
                        gmdate( 'Y-m-d H:i:s', time() - self::session_ttl() * HOUR_IN_SECONDS )
                ) );
                if ( $active >= self::MAX_ACTIVE_SESSIONS ) {
                        return new WP_Error(
                                'nwp_conflict',
                                sprintf( __( '最多同时进行 %d 个上传会话，请先完成或取消现有会话。', 'notion-wp' ), self::MAX_ACTIVE_SESSIONS ),
                                array( 'status' => 409 )
                        );
                }

                // ---- 配额（§23：init 阶段即拒收，不传完才发现超限）。
                $quota_check = self::check_quota( $user_id, $size );
                if ( is_wp_error( $quota_check ) ) {
                        return $quota_check;
                }

                // ---- 秒传（§14）：同 hash 同尺寸已有附件 → 直接候选，用户确认后复用。
                // skip_dedup：用户拒绝复用秒传候选后重 init 时跳过（前端 confirmDedup(false)）。
                if ( '' !== $file_hash && self::dedup_enabled() && empty( $args['skip_dedup'] ) ) {
                        $candidate = self::find_by_hash( $file_hash, $size, $user_id );
                        if ( $candidate ) {
                                return array(
                                        'dedup'          => true,
                                        'attachment_id'  => (int) $candidate['attachment_id'],
                                        'filename'       => $filename,
                                        'confirm_needed' => true, // 必须让用户确认，不静默复用（§14）。
                                );
                        }
                }

                // ---- 断点续传找回（§13）：同用户 + 同 hash + 同尺寸的活跃会话直接续。
                if ( '' !== $file_hash ) {
                        $resume = $wpdb->get_row( $wpdb->prepare(
                                "SELECT * FROM {$table} WHERE user_id = %d AND file_hash = %s AND total_size = %d AND status IN ('pending','uploading','failed') ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                                $user_id,
                                $file_hash,
                                $size
                        ), ARRAY_A );
                        if ( $resume ) {
                                $issued = self::issue_token( (int) $resume['id'] ); // 换新令牌（旧令牌作废，防泄漏）。
                                return self::session_response( $resume, $issued['token'], true );
                        }
                }

                // ---- 建新会话。
                $chunk_size   = self::chunk_size();
                $total_chunks = (int) ceil( $size / $chunk_size );
                $session_key  = wp_generate_password( 32, false, false );

                $wpdb->insert(
                        $table,
                        array(
                                'session_key'   => $session_key,
                                'user_id'       => $user_id,
                                'ip'            => isset( $_SERVER['REMOTE_ADDR'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), 0, 45 ) : '',
                                'filename'      => $filename,
                                'mime'          => substr( sanitize_mime_type( (string) $args['mime'] ), 0, 128 ),
                                'ext'           => $ext,
                                'total_size'    => $size,
                                'chunk_size'    => $chunk_size,
                                'total_chunks'  => $total_chunks,
                                'received_bitmap' => wp_json_encode( array() ),
                                'received_bytes' => 0,
                                'file_hash'     => $file_hash,
                                'status'        => self::STATUS_PENDING,
                                'post_id'       => (int) $args['post_id'],
                                'log'           => wp_json_encode( array( self::log_entry( 'init', array( 'size' => $size, 'chunks' => $total_chunks ) ) ) ),
                                'created_at'    => current_time( 'mysql' ),
                                'updated_at'    => current_time( 'mysql' ),
                        )
                );
                if ( false === $wpdb->insert_id ) {
                        return new WP_Error( 'nwp_server_error', __( '无法创建上传会话（数据库写入失败）。', 'notion-wp' ), array( 'status' => 500 ) );
                }

                // 临时目录 + 防执行（§15）。
                $session = self::get_session( $session_key );
                self::ensure_session_dir( $session_key );

                $issued = self::issue_token( (int) $wpdb->insert_id );
                self::audit( 'upload.init', (int) $wpdb->insert_id, compact( 'filename', 'size', 'total_chunks' ) );

                return self::session_response( $session, $issued['token'], false );
        }

        /**
         * 收一片（§8 PUT）：校验索引/哈希，写盘，更新位图。
         *
         * @param string $session_key 会话。
         * @param int    $index       片索引（0 起）。
         * @param string $body        原始字节。
         * @param string $chunk_hash  客户端 SHA-256（X-Chunk-Hash）。
         * @return array|WP_Error {received, total_chunks, received_bytes}
         */
        public static function store_chunk( $session_key, $index, $body, $chunk_hash ) {
                global $wpdb;

                $session = self::get_session( $session_key );
                if ( ! $session ) {
                        return new WP_Error( 'nwp_not_found', __( '上传会话不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                $index = (int) $index;
                if ( $index < 0 || $index >= (int) $session['total_chunks'] ) {
                        return new WP_Error( 'nwp_chunk_out_of_order', __( '分片索引越界。', 'notion-wp' ), array( 'status' => 400, 'index' => $index ) );
                }

                // 速率限制（§16：每 IP 每分钟）。
                $rate = self::check_chunk_rate();
                if ( is_wp_error( $rate ) ) {
                        return $rate;
                }

                // 片长校验：非末片必须等于 chunk_size，末片必须等于余量（§11 长度校验）。
                $chunk_size = (int) $session['chunk_size'];
                $expected   = ( $index === (int) $session['total_chunks'] - 1 )
                        ? ( (int) $session['total_size'] - $chunk_size * $index )
                        : $chunk_size;
                $actual = strlen( $body );
                if ( $actual !== $expected ) {
                        return new WP_Error(
                                'nwp_chunk_out_of_order',
                                sprintf( __( '分片长度不符（期望 %d 字节，收到 %d）。', 'notion-wp' ), $expected, $actual ),
                                array( 'status' => 400, 'index' => $index )
                        );
                }

                // 逐片哈希（§11：不一致直接 400，不写入）。
                $chunk_hash = strtolower( preg_replace( '/[^a-f0-9]/', '', (string) $chunk_hash ) );
                if ( '' === $chunk_hash || ! hash_equals( hash( 'sha256', $body ), $chunk_hash ) ) {
                        return new WP_Error(
                                'nwp_chunk_hash_mismatch',
                                __( '分片哈希校验失败，请重传该分片。', 'notion-wp' ),
                                array( 'status' => 400, 'index' => $index )
                        );
                }

                // 幂等：已收过的片直接返回成功（断网重试场景）。
                $received = self::bitmap( $session );
                if ( in_array( $index, $received, true ) ) {
                        return array(
                                'received'       => count( $received ),
                                'total_chunks'   => (int) $session['total_chunks'],
                                'received_bytes' => (int) $session['received_bytes'],
                                'duplicate'      => true,
                        );
                }

                // 写盘（临时目录内 per-session，§15）。
                $dir = self::ensure_session_dir( $session_key );
                if ( is_wp_error( $dir ) ) {
                        return $dir;
                }
                $path = $dir . '/chunk-' . $index . '.bin';
                $written = file_put_contents( $path, $body, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- 分片走原始 body，不经 WP_Filesystem。
                if ( false === $written || $written !== $actual ) {
                        return new WP_Error( 'nwp_server_error', __( '分片写入磁盘失败。', 'notion-wp' ), array( 'status' => 500 ) );
                }
                @chmod( $path, 0640 );

                // 更新位图与计数（原子：以库行为准，不信任客户端）。
                $received[] = $index;
                sort( $received );
                $wpdb->update(
                        self::table( 'upload_sessions' ),
                        array(
                                'received_bitmap' => wp_json_encode( array_values( $received ) ),
                                'received_bytes'  => (int) $session['received_bytes'] + $actual,
                                'status'          => self::STATUS_UPLOADING,
                                'updated_at'      => current_time( 'mysql' ),
                        ),
                        array( 'id' => (int) $session['id'] )
                );

                return array(
                        'received'       => count( $received ),
                        'total_chunks'   => (int) $session['total_chunks'],
                        'received_bytes' => (int) $session['received_bytes'] + $actual,
                        'duplicate'      => false,
                );
        }

        /**
         * complete（§8/§12/§14/§24）：校验齐全 → 流式合并 → 落媒体库。
         *
         * 幂等（§24.3）：重复 complete 返回同一 attachment_id。
         * 并发（§24.1）：会话行级状态 CAS，第二个请求 409。
         * 超时（§24.2）：set_time_limit(0) + 每 64MB 检查剩余时间。
         *
         * @param string $session_key 会话。
         * @return array|WP_Error {attachment_id, url, edit_link}
         */
        public static function complete_session( $session_key ) {
                global $wpdb;
                $table = self::table( 'upload_sessions' );

                $session = self::get_session( $session_key );
                if ( ! $session ) {
                        return new WP_Error( 'nwp_not_found', __( '上传会话不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                // 幂等：已完成直接返回（§24.3）。
                if ( self::STATUS_DONE === $session['status'] && (int) $session['attachment_id'] > 0 ) {
                        return self::completion_response( (int) $session['attachment_id'] );
                }

                // 并发合并锁（§24.1）：CAS 抢占 merging。
                $claimed = $wpdb->query( $wpdb->prepare(
                        "UPDATE {$table} SET status = 'merging', updated_at = %s WHERE id = %d AND status IN ('uploading','failed','pending')", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        current_time( 'mysql' ),
                        (int) $session['id']
                ) );
                if ( 0 === $claimed ) {
                        $fresh = self::get_session( $session_key );
                        if ( $fresh && self::STATUS_DONE === $fresh['status'] && (int) $fresh['attachment_id'] > 0 ) {
                                return self::completion_response( (int) $fresh['attachment_id'] );
                        }
                        return new WP_Error( 'nwp_conflict', __( '会话正在合并中，请稍候查询结果。', 'notion-wp' ), array( 'status' => 409 ) );
                }

                $session = self::get_session( $session_key ); // 重读（拿到 merging 状态）。

                // 片齐全校验。
                $received = self::bitmap( $session );
                if ( count( $received ) !== (int) $session['total_chunks'] ) {
                        $missing = array_values( array_diff( range( 0, (int) $session['total_chunks'] - 1 ), $received ) );
                        self::fail_session( $session, 'missing_chunks', array( 'missing' => array_slice( $missing, 0, 50 ) ) );
                        return new WP_Error(
                                'nwp_bad_request',
                                __( '分片不齐全，缺少 ' . count( $missing ) . ' 片，请补传后再合并。', 'notion-wp' ),
                                array( 'status' => 400, 'missing' => array_slice( $missing, 0, 50 ) )
                        );
                }

                /**
                 * 动作：合并前（第三方可做最后校验/扫描）。
                 *
                 * @param array $session 会话行。
                 */
                do_action( 'nwp_upload_before_merge', $session );

                // 磁盘空间预检（§12 失败路径：不写半截文件）。
                $dir      = self::ensure_session_dir( $session_key );
                if ( is_wp_error( $dir ) ) {
                        self::fail_session( $session, 'tmp_dir' );
                        return $dir;
                }
                $free = function_exists( 'disk_free_space' ) ? (int) @disk_free_space( $dir ) : -1;
                if ( $free > 0 && $free < (int) $session['total_size'] * 2 ) {
                        $error = new WP_Error(
                                'nwp_not_enough_space',
                                __( '服务器磁盘空间不足，无法合并文件。', 'notion-wp' ),
                                array( 'status' => 507 )
                        );
                        self::fail_session( $session, 'disk_full' );
                        return $error;
                }

                // ---- 流式合并（§12.2 / §24.2）。
                if ( function_exists( 'set_time_limit' ) ) {
                        @set_time_limit( 0 );
                }
                if ( function_exists( 'wp_raise_memory_limit' ) ) {
                        wp_raise_memory_limit( 'image' );
                }

                $final_path = $dir . '/final.bin';
                $out        = @fopen( $final_path, 'ab' ); // 追加模式：失败重试不重头来。
                if ( ! $out ) {
                        self::fail_session( $session, 'open_final' );
                        return new WP_Error( 'nwp_merge_failed', __( '无法创建合并文件。', 'notion-wp' ), array( 'status' => 500 ) );
                }

                $hash_ctx  = hash_init( 'sha256' );
                $bytes     = 0;
                $deadline  = (int) ini_get( 'max_execution_time' );
                $started   = microtime( true );

                foreach ( range( 0, (int) $session['total_chunks'] - 1 ) as $i ) {
                        $chunk = $dir . '/chunk-' . $i . '.bin';
                        $in    = @fopen( $chunk, 'rb' );
                        if ( ! $in ) {
                                fclose( $out );
                                self::fail_session( $session, 'chunk_missing', array( 'index' => $i ) );
                                return new WP_Error( 'nwp_merge_failed', __( '分片文件丢失，请重新上传缺失分片。', 'notion-wp' ), array( 'status' => 500, 'index' => $i ) );
                        }
                        while ( ! feof( $in ) ) {
                                $buf = fread( $in, 512 * KB_IN_BYTES );
                                if ( false === $buf || '' === $buf ) {
                                        break;
                                }
                                fwrite( $out, $buf );
                                hash_update( $hash_ctx, $buf );
                                $bytes += strlen( $buf );

                                // 每 64MB 检查一次执行时间（§24.2）。
                                if ( $deadline > 0 && 0 === (int) ( $bytes % ( 64 * MB_IN_BYTES ) ) ) {
                                        if ( ( microtime( true ) - $started ) > $deadline * 0.8 ) {
                                                fclose( $in );
                                                fclose( $out );
                                                self::fail_session( $session, 'merge_timeout', array( 'bytes_done' => $bytes ) );
                                                return new WP_Error(
                                                        'nwp_merge_failed',
                                                        __( '合并超时，会话保留可重试（已合并部分将续接）。', 'notion-wp' ),
                                                        array( 'status' => 504 )
                                                );
                                        }
                                }
                        }
                        fclose( $in );
                }
                fclose( $out );

                // ---- 长度与整文件哈希（§11：以实际写入字节为准）。
                if ( $bytes !== (int) $session['total_size'] ) {
                        self::fail_session( $session, 'size_mismatch', array( 'written' => $bytes ) );
                        return new WP_Error(
                                'nwp_merge_failed',
                                sprintf( __( '合并后大小与预期不符（%1$d / %2$d），已中止。', 'notion-wp' ), $bytes, (int) $session['total_size'] ),
                                array( 'status' => 500 )
                        );
                }
                $final_hash = hash_final( $hash_ctx, false );
                if ( '' !== $session['file_hash'] && ! hash_equals( $session['file_hash'], $final_hash ) ) {
                        self::fail_session( $session, 'hash_mismatch', array( 'final_hash' => $final_hash ) );
                        return new WP_Error(
                                'nwp_merge_failed',
                                __( '整文件哈希校验失败，文件在传输中损坏，请重新上传。', 'notion-wp' ),
                                array( 'status' => 422 )
                        );
                }

                // ---- MIME 双校验（§16：finfo 实测 vs 扩展名）。
                $mime_check = self::verify_real_mime( $final_path, $session['ext'] );
                if ( is_wp_error( $mime_check ) ) {
                        self::fail_session( $session, 'bad_mime', array( 'code' => $mime_check->get_error_code() ) );
                        $mime_check->add_data( array( 'status' => 415 ) );
                        return $mime_check;
                }

                // ---- 落媒体库（§12.3~§12.5 / §25）。
                $attachment_id = self::import_file( $final_path, $session );
                if ( is_wp_error( $attachment_id ) ) {
                        self::fail_session( $session, 'import', array( 'code' => $attachment_id->get_error_code() ) );
                        return $attachment_id;
                }

                // ---- 收尾：状态 done + 秒传索引 + 配额累加 + 事件 + 清理分片。
                $wpdb->update(
                        $table,
                        array(
                                'status'        => self::STATUS_DONE,
                                'attachment_id' => $attachment_id,
                                'completed_at'  => current_time( 'mysql' ),
                                'updated_at'    => current_time( 'mysql' ),
                                'log'           => self::append_log( $session, 'complete', array(
                                        'attachment_id' => $attachment_id,
                                        'bytes'         => $bytes,
                                        'duration_ms'   => (int) ( ( microtime( true ) - $started ) * 1000 ),
                                ) ),
                        ),
                        array( 'id' => (int) $session['id'] )
                );

                if ( self::dedup_enabled() && '' !== $final_hash ) {
                        self::index_hash( $final_hash, (int) $session['total_size'], $attachment_id, (int) $session['user_id'] );
                }
                update_post_meta( $attachment_id, '_nwp_upload_size', $bytes ); // 配额口径（§23）。
                if ( (int) $session['post_id'] > 0 ) {
                        // 上传时绑定的目标文章：直接挂为该文章附件（§9 post_id）。
                        $wpdb->update( $wpdb->posts, array( 'post_parent' => (int) $session['post_id'] ), array( 'ID' => $attachment_id ) );
                        clean_post_cache( $attachment_id );
                }

                self::delete_session_files( $session_key, false ); // 清分片与 final，保留目录由 GC 兜底。
                self::audit( 'upload.complete', $attachment_id, array( 'filename' => $session['filename'], 'bytes' => $bytes ) );

                /**
                 * 动作：上传完成（第三方拿附件 ID 做后续处理，U15）。
                 *
                 * @param int   $attachment_id 附件 ID。
                 * @param array $session       会话行（含 filename/total_size/file_hash）。
                 */
                do_action( 'nwp_upload_completed', $attachment_id, $session );

                return self::completion_response( $attachment_id );
        }

        /**
         * 把合并完成的文件导入媒体库（§25：不经 wp_handle_upload）。
         *
         * @param string $final_path 合并文件。
         * @param array  $session    会话。
         * @return int|WP_Error 附件 ID。
         */
        protected static function import_file( $final_path, $session ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';

                $uploads = wp_upload_dir( current_time( 'mysql' ) );
                if ( ! empty( $uploads['error'] ) ) {
                        return new WP_Error( 'nwp_server_error', $uploads['error'], array( 'status' => 500 ) );
                }

                // 文件名：清洗 + 随机后缀防覆盖 + 唯一化（§12.3 / §25）。
                $filename = pathinfo( $session['filename'], PATHINFO_FILENAME );
                $ext      = $session['ext'];
                $name     = sanitize_file_name( $filename . '-' . wp_generate_password( 8, false, false ) . '.' . $ext );
                $unique   = wp_unique_filename( $uploads['path'], $name );
                $target   = trailingslashit( $uploads['path'] ) . $unique;

                // 移动（跨设备时 rename 失败退回 copy+unlink）。
                if ( ! @rename( $final_path, $target ) ) {
                        if ( ! @copy( $final_path, $target ) ) {
                                return new WP_Error( 'nwp_server_error', __( '无法把文件移入上传目录。', 'notion-wp' ), array( 'status' => 500 ) );
                        }
                        @unlink( $final_path );
                }
                @chmod( $target, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );

                // 类型终审：wp_check_filetype_and_ext（§25 复用 WP 的同一套校验）。
                $check = wp_check_filetype_and_ext( $target, $unique, wp_get_allowed_mime_types() );
                if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
                        wp_delete_file( $target );
                        return new WP_Error( 'nwp_upload_bad_type', __( '文件类型校验失败。', 'notion-wp' ), array( 'status' => 415 ) );
                }

                $attachment_id = wp_insert_attachment(
                        array(
                                'post_mime_type' => $check['type'],
                                'post_title'     => sanitize_text_field( pathinfo( $session['filename'], PATHINFO_FILENAME ) ),
                                'post_content'   => '',
                                'post_status'    => 'inherit',
                                'post_author'    => (int) $session['user_id'],
                        ),
                        $target,
                        (int) $session['post_id']
                );
                if ( is_wp_error( $attachment_id ) || 0 === $attachment_id ) {
                        wp_delete_file( $target );
                        return new WP_Error( 'nwp_server_error', __( '创建附件失败。', 'notion-wp' ), array( 'status' => 500 ) );
                }

                // 图片/视频生成元数据（大图可能耗时；失败不回滚附件，仅记录）。
                $meta = wp_generate_attachment_metadata( $attachment_id, $target );
                if ( ! is_wp_error( $meta ) ) {
                        wp_update_attachment_metadata( $attachment_id, $meta );
                }

                return (int) $attachment_id;
        }

        /**
         * 会话失败（§12.6：保留会话与已收片，允许重试）。
         *
         * @param array  $session 会话。
         * @param string $reason  机器可读原因。
         * @param array  $detail  细节。
         */
        protected static function fail_session( $session, $reason, $detail = array() ) {
                global $wpdb;
                $detail['reason'] = $reason;
                $wpdb->update(
                        self::table( 'upload_sessions' ),
                        array(
                                'status'     => self::STATUS_FAILED,
                                'updated_at' => current_time( 'mysql' ),
                                'log'        => self::append_log( $session, 'fail', $detail ),
                                'retries'    => (int) $session['retries'] + 1,
                        ),
                        array( 'id' => (int) $session['id'] )
                );
                self::audit( 'upload.fail', (int) $session['id'], array( 'reason' => $reason ) );

                /**
                 * 动作：上传失败（会话保留，可重试）。
                 *
                 * @param array  $session 会话。
                 * @param string $reason  原因。
                 */
                do_action( 'nwp_upload_failed', $session, $reason );
        }

        /**
         * 取消会话（§8 DELETE）：立即清临时文件，状态 aborted。
         *
         * @param string $session_key 会话。
         * @return true|WP_Error
         */
        public static function abort_session( $session_key ) {
                global $wpdb;
                $session = self::get_session( $session_key );
                if ( ! $session ) {
                        return new WP_Error( 'nwp_not_found', __( '上传会话不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                if ( self::STATUS_DONE === $session['status'] ) {
                        return new WP_Error( 'nwp_conflict', __( '会话已完成，无法取消（可删除附件）。', 'notion-wp' ), array( 'status' => 409 ) );
                }
                if ( self::STATUS_MERGING === $session['status'] ) {
                        return new WP_Error( 'nwp_conflict', __( '会话正在合并，稍候查询结果。', 'notion-wp' ), array( 'status' => 409 ) );
                }

                $wpdb->update(
                        self::table( 'upload_sessions' ),
                        array(
                                'status'     => self::STATUS_ABORTED,
                                'token_hash' => '', // 令牌随会话撤销（§26：可撤销）。
                                'updated_at' => current_time( 'mysql' ),
                                'log'        => self::append_log( $session, 'abort', array() ),
                        ),
                        array( 'id' => (int) $session['id'] )
                );
                self::delete_session_files( $session_key, true );
                self::audit( 'upload.abort', (int) $session['id'], array() );

                /**
                 * 动作：取消上传（清理完成）。
                 *
                 * @param array $session 会话。
                 */
                do_action( 'nwp_upload_aborted', $session );
                return true;
        }

        /**
         * 状态查询（§8 GET）：断点恢复用（§13）。
         *
         * @param string $session_key 会话。
         * @return array|WP_Error
         */
        public static function session_status( $session_key ) {
                $session = self::get_session( $session_key );
                if ( ! $session ) {
                        return new WP_Error( 'nwp_not_found', __( '上传会话不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                if ( self::session_expired( $session ) && self::STATUS_DONE !== $session['status'] ) {
                        return new WP_Error( 'nwp_session_expired', __( '会话已过期，请重新开始上传。', 'notion-wp' ), array( 'status' => 410 ) );
                }

                $received = self::bitmap( $session );
                $missing  = array_values( array_diff( range( 0, (int) $session['total_chunks'] - 1 ), $received ) );

                return array(
                        'session_key'    => $session['session_key'],
                        'filename'       => $session['filename'],
                        'status'         => $session['status'],
                        'total_size'     => (int) $session['total_size'],
                        'chunk_size'     => (int) $session['chunk_size'],
                        'total_chunks'   => (int) $session['total_chunks'],
                        'received'       => count( $received ),
                        'received_bitmap' => $received,
                        'missing'        => $missing,
                        'received_bytes' => (int) $session['received_bytes'],
                        'attachment_id'  => (int) $session['attachment_id'],
                        'expires_at'     => strtotime( $session['updated_at'] . ' +' . self::session_ttl() . ' hours' ),
                        'updated_at'     => $session['updated_at'],
                );
        }

        /**
         * 当前用户的活跃会话列表（续传面板 / 上传中心用）。
         *
         * @param int $user_id 用户（0 = 当前）。
         * @return array[]
         */
        public static function user_sessions( $user_id = 0 ) {
                global $wpdb;
                $user_id = $user_id ? (int) $user_id : get_current_user_id();
                $table   = self::table( 'upload_sessions' );
                $rows    = $wpdb->get_results( $wpdb->prepare(
                        "SELECT * FROM {$table} WHERE user_id = %d AND status IN ('pending','uploading','failed') ORDER BY updated_at DESC LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        $user_id
                ), ARRAY_A );
                if ( ! $rows ) {
                        return array();
                }
                return array_map( function ( $row ) {
                        $received = self::bitmap( $row );
                        return array(
                                'session_key'  => $row['session_key'],
                                'filename'     => $row['filename'],
                                'total_size'   => (int) $row['total_size'],
                                'received'     => count( $received ),
                                'total_chunks' => (int) $row['total_chunks'],
                                'status'       => $row['status'],
                                'updated_at'   => $row['updated_at'],
                                'progress'     => (int) $row['total_chunks'] ? round( count( $received ) / (int) $row['total_chunks'] * 100, 1 ) : 0,
                        );
                }, $rows );
        }

        /* =====================================================================
         * 秒传索引（§14）
         * ================================================================== */

        /**
         * 按哈希找已有附件（秒传候选）。
         *
         * 复用规则（§14）：必须用户确认；跨用户复用需 manage_options（不静默把
         * 别人的附件挂到自己内容上）。
         *
         * @param string $file_hash 哈希。
         * @param int    $size      字节。
         * @param int    $user_id   请求者。
         * @return array|null {attachment_id, owner_id}
         */
        public static function find_by_hash( $file_hash, $size, $user_id ) {
                global $wpdb;
                $table = self::table( 'upload_hash_index' );
                $row   = $wpdb->get_row( $wpdb->prepare(
                        "SELECT * FROM {$table} WHERE file_hash = %s AND file_size = %d", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        $file_hash,
                        $size
                ), ARRAY_A );
                if ( ! $row ) {
                        return null;
                }
                // 附件还在吗？
                $attachment = get_post( (int) $row['attachment_id'] );
                if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
                        $wpdb->delete( $table, array( 'id' => (int) $row['id'] ) );
                        return null;
                }
                // 跨用户复用：仅管理员（§14 权限判定）。
                if ( (int) $row['owner_id'] !== (int) $user_id && ! current_user_can( 'manage_options' ) ) {
                        return null;
                }
                return array(
                        'attachment_id' => (int) $row['attachment_id'],
                        'owner_id'      => (int) $row['owner_id'],
                );
        }

        /**
         * 记录哈希索引（upsert）。
         *
         * @param string $file_hash     哈希。
         * @param int    $size          字节。
         * @param int    $attachment_id 附件。
         * @param int    $owner_id      归属用户。
         */
        public static function index_hash( $file_hash, $size, $attachment_id, $owner_id ) {
                global $wpdb;
                $table = self::table( 'upload_hash_index' );
                $wpdb->query( $wpdb->prepare(
                        "INSERT INTO {$table} (file_hash, file_size, attachment_id, owner_id, created_at)
                         VALUES (%s, %d, %d, %d, %s)
                         ON DUPLICATE KEY UPDATE attachment_id = VALUES(attachment_id), owner_id = VALUES(owner_id)", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        $file_hash,
                        $size,
                        $attachment_id,
                        $owner_id,
                        current_time( 'mysql' )
                ) );
        }

        /* =====================================================================
         * 配额（§23）
         * ================================================================== */

        /**
         * 用户配额上限（字节；0 = 不限）。
         *
         * 优先级：用户级覆盖（user meta _nwp_upload_quota，-1 = 不限）> 站点默认。
         *
         * @param int $user_id 用户。
         * @return int 0 表示不限。
         */
        public static function user_quota_limit( $user_id ) {
                if ( ! self::quota_enabled() ) {
                        return 0;
                }
                $custom = get_user_meta( (int) $user_id, '_nwp_upload_quota', true );
                if ( '' !== $custom && null !== $custom ) {
                        $custom = (int) $custom;
                        return $custom < 0 ? 0 : $custom * MB_IN_BYTES;
                }
                $mb = (int) Notion_WP_Plugin::get_setting( 'upload_quota_default', 0 );
                return $mb > 0 ? $mb * MB_IN_BYTES : 0;
        }

        /**
         * 已用空间（字节）：已完成附件（_nwp_upload_size 口径）+ 进行中会话。
         *
         * @param int $user_id 用户。
         * @return int
         */
        public static function user_quota_usage( $user_id ) {
                global $wpdb;
                $user_id = (int) $user_id;

                $done = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT COALESCE( SUM( CAST( pm.meta_value AS UNSIGNED ) ), 0 )
                         FROM {$wpdb->postmeta} pm
                         JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                         WHERE pm.meta_key = '_nwp_upload_size' AND p.post_author = %d AND p.post_type = 'attachment'",
                        $user_id
                ) );

                $inflight = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT COALESCE( SUM( received_bytes ), 0 ) FROM " . self::table( 'upload_sessions' ) . " WHERE user_id = %d AND status IN ('pending','uploading','merging','failed')", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        $user_id
                ) );

                return $done + $inflight;
        }

        /**
         * 配额检查（§23：init 阶段拒收；已用 + 本次总量）。
         *
         * @param int $user_id 用户。
         * @param int $incoming 本次上传字节。
         * @return true|WP_Error
         */
        public static function check_quota( $user_id, $incoming ) {
                if ( ! self::quota_enabled() ) {
                        return true;
                }
                $limit = self::user_quota_limit( $user_id );
                if ( $limit < 1 ) {
                        return true; // 不限。
                }
                $used = self::user_quota_usage( $user_id );
                if ( $used + (int) $incoming > $limit ) {
                        return new WP_Error(
                                'nwp_upload_quota_exceeded',
                                sprintf(
                                        /* translators: 1: 已用, 2: 上限, 3: 本次。 */
                                        __( '空间配额不足：已用 %1$s / %2$s，本次还需 %3$s。', 'notion-wp' ),
                                        size_format( $used ),
                                        size_format( $limit ),
                                        size_format( $incoming )
                                ),
                                array( 'status' => 507, 'used' => $used, 'limit' => $limit )
                        );
                }
                return true;
        }

        /* =====================================================================
         * 清理（§15）
         * ================================================================== */

        /**
         * Cron：每小时清理过期会话（status != done 且超过 TTL）。
         */
        public function cron_cleanup() {
                global $wpdb;
                $table  = self::table( 'upload_sessions' );
                $cutoff = gmdate( 'Y-m-d H:i:s', time() - self::session_ttl() * HOUR_IN_SECONDS );

                // 过期未完成：删临时文件 + 行（U4：取消/过期后 24h 内清理）。
                $stale = $wpdb->get_col( $wpdb->prepare(
                        "SELECT session_key FROM {$table} WHERE status != 'done' AND updated_at < %s LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        $cutoff
                ) );
                foreach ( (array) $stale as $key ) {
                        self::delete_session_files( $key, true );
                        $wpdb->delete( $table, array( 'session_key' => $key ) );
                }

                // done 会话留档 30 天后删除行（附件已入媒体库，行只是审计记录）。
                $old = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
                $wpdb->query( $wpdb->prepare(
                        "DELETE FROM {$table} WHERE status = 'done' AND completed_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        $old
                ) );

                // 哈希索引：指向已删除附件的行清掉。
                $hash_table = self::table( 'upload_hash_index' );
                $wpdb->query(
                        "DELETE h FROM {$hash_table} h LEFT JOIN {$wpdb->posts} p ON p.ID = h.attachment_id WHERE p.ID IS NULL" // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                );

                // 临时目录孤儿（目录存在但无会话行）：直接删。
                $base = self::tmp_base();
                if ( is_dir( $base ) ) {
                        $dirs = glob( $base . '/*', GLOB_ONLYDIR );
                        foreach ( (array) $dirs as $dir ) {
                                $key = wp_basename( $dir );
                                if ( ! self::get_session( $key ) ) {
                                        self::rrmdir( $dir );
                                }
                        }
                }
        }

        /**
         * 附件删除 → 清哈希索引与临时残留（§15）。
         *
         * @param int $attachment_id 附件。
         */
        public function on_delete_attachment( $attachment_id ) {
                global $wpdb;
                $wpdb->delete( self::table( 'upload_hash_index' ), array( 'attachment_id' => (int) $attachment_id ) );
                // 该附件的 done 会话不再有用，但也保留审计痕迹（GC 30 天清理）。
        }

        /* =====================================================================
         * 用户管理集成（用户资料页 + 用户列表列；规格第三部分"对应位置注册"）
         * ================================================================== */

        /**
         * 用户资料页：上传配额与用量（管理员可改用户级配额）。
         *
         * @param WP_User $user 用户。
         */
        public function render_profile_fields( $user ) {
                if ( ! current_user_can( 'edit_user', $user->ID ) ) {
                        return;
                }
                $usage = self::user_quota_usage( $user->ID );
                $limit = self::user_quota_limit( $user->ID );
                $custom = get_user_meta( $user->ID, '_nwp_upload_quota', true );
                $sessions = self::user_sessions( $user->ID );
                ?>
                <h2><?php esc_html_e( 'Notion WP 上传空间', 'notion-wp' ); ?></h2>
                <table class="form-table">
                        <tr>
                                <th><label for="nwp-upload-quota"><?php esc_html_e( '上传配额（MB）', 'notion-wp' ); ?></label></th>
                                <td>
                                        <?php if ( current_user_can( 'manage_options' ) ) : ?>
                                                <input type="number" min="-1" step="1" id="nwp-upload-quota" name="nwp_upload_quota" value="<?php echo esc_attr( '' !== $custom ? (string) (int) $custom : '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( '跟随站点默认', 'notion-wp' ); ?>" />
                                                <p class="description"><?php esc_html_e( '用户级覆盖：-1 表示不限，0 表示禁止上传，留空跟随站点默认。配额开关关闭时此值不生效。', 'notion-wp' ); ?></p>
                                        <?php else : ?>
                                                <p><?php echo esc_html( 0 === $limit ? __( '不限', 'notion-wp' ) : size_format( $limit ) ); ?></p>
                                        <?php endif; ?>
                                </td>
                        </tr>
                        <tr>
                                <th><?php esc_html_e( '已用空间', 'notion-wp' ); ?></th>
                                <td>
                                        <?php
                                        echo esc_html( size_format( $usage ) );
                                        if ( $limit > 0 ) {
                                                echo ' / ' . esc_html( size_format( $limit ) ) . '（' . esc_html( min( 100, round( $usage / max( 1, $limit ) * 100 ) ) ) . '%）';
                                        }
                                        ?>
                                </td>
                        </tr>
                        <tr>
                                <th><?php esc_html_e( '进行中的上传', 'notion-wp' ); ?></th>
                                <td>
                                        <?php if ( $sessions ) : ?>
                                                <ul>
                                                        <?php foreach ( $sessions as $s ) : ?>
                                                                <li>
                                                                        <?php
                                                                        echo esc_html( $s['filename'] ) . ' — ' . esc_html( $s['progress'] ) . '%（' . esc_html( $s['status'] ) . '，' . esc_html( size_format( $s['total_size'] ) ) . '）';
                                                                        ?>
                                                                </li>
                                                        <?php endforeach; ?>
                                                </ul>
                                        <?php else : ?>
                                                <span class="description"><?php esc_html_e( '暂无进行中的上传会话。', 'notion-wp' ); ?></span>
                                        <?php endif; ?>
                                </td>
                        </tr>
                </table>
                <?php
        }

        /**
         * 保存用户资料字段（nonce + 权限）。
         *
         * @param int $user_id 用户。
         */
        public function save_profile_fields( $user_id ) {
                if ( ! current_user_can( 'edit_user', $user_id ) || ! current_user_can( 'manage_options' ) ) {
                        return;
                }
                if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-user_' . $user_id ) ) {
                        return;
                }
                if ( ! isset( $_POST['nwp_upload_quota'] ) ) {
                        return;
                }
                $raw = trim( sanitize_text_field( wp_unslash( $_POST['nwp_upload_quota'] ) ) );
                if ( '' === $raw ) {
                        delete_user_meta( $user_id, '_nwp_upload_quota' );
                        return;
                }
                $mb = max( -1, (int) $raw );
                update_user_meta( $user_id, '_nwp_upload_quota', $mb );
        }

        /**
         * 用户列表加"上传空间"列。
         *
         * @param array $columns 列。
         * @return array
         */
        public function users_column( $columns ) {
                if ( ! self::quota_enabled() && ! current_user_can( 'manage_options' ) ) {
                        return $columns;
                }
                $columns['nwp_upload'] = __( '上传空间', 'notion-wp' );
                return $columns;
        }

        /**
         * 用户列表列内容。
         *
         * @param string $output  输出。
         * @param string $column  列名。
         * @param int    $user_id 用户。
         * @return string
         */
        public function users_column_content( $output, $column, $user_id ) {
                if ( 'nwp_upload' !== $column ) {
                        return $output;
                }
                $usage = self::user_quota_usage( $user_id );
                $limit = self::user_quota_limit( $user_id );
                if ( 0 === $limit ) {
                        return esc_html( size_format( $usage ) );
                }
                return esc_html( size_format( $usage ) . ' / ' . size_format( $limit ) );
        }

        /* =====================================================================
         * 内部工具
         * ================================================================== */

        /**
         * 读取会话行。
         *
         * @param string $session_key 会话 key。
         * @return array|null
         */
        public static function get_session( $session_key ) {
                global $wpdb;
                return $wpdb->get_row( $wpdb->prepare(
                        "SELECT * FROM " . self::table( 'upload_sessions' ) . " WHERE session_key = %s", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                        sanitize_text_field( (string) $session_key )
                ), ARRAY_A );
        }

        /**
         * 位图解析（§9 received_bitmap）。
         *
         * @param array $session 会话。
         * @return int[]
         */
        protected static function bitmap( $session ) {
                $decoded = json_decode( (string) $session['received_bitmap'], true );
                return is_array( $decoded ) ? array_map( 'intval', $decoded ) : array();
        }

        /**
         * 会话是否过期（TTL 内无更新）。
         *
         * @param array $session 会话。
         * @return bool
         */
        protected static function session_expired( $session ) {
                $updated = strtotime( $session['updated_at'] );
                return $updated && ( time() - $updated ) > self::session_ttl() * HOUR_IN_SECONDS;
        }

        /**
         * init/续传的对外响应结构。
         *
         * @param array  $session 会话。
         * @param string $token   令牌。
         * @param bool   $resumed 是否续传。
         * @return array
         */
        protected static function session_response( $session, $token, $resumed ) {
                $received = self::bitmap( $session );
                return array(
                        'dedup'          => false,
                        'resumed'        => $resumed,
                        'session_key'    => $session['session_key'],
                        'token'          => $token,
                        'chunk_size'     => (int) $session['chunk_size'],
                        'total_chunks'   => (int) $session['total_chunks'],
                        'total_size'     => (int) $session['total_size'],
                        'received'       => count( $received ),
                        'received_bitmap' => $received,
                        'missing'        => array_values( array_diff( range( 0, (int) $session['total_chunks'] - 1 ), $received ) ),
                        'expires_in'     => self::session_ttl() * HOUR_IN_SECONDS,
                );
        }

        /**
         * complete 的对外响应。
         *
         * @param int $attachment_id 附件。
         * @return array
         */
        protected static function completion_response( $attachment_id ) {
                $attachment = get_post( $attachment_id );
                return array(
                        'attachment_id' => $attachment_id,
                        'url'           => $attachment ? (string) wp_get_attachment_url( $attachment_id ) : '',
                        'edit_link'     => $attachment ? get_edit_post_link( $attachment_id, 'raw' ) : '',
                        'filename'      => $attachment ? wp_basename( get_attached_file( $attachment_id ) ) : '',
                        'mime'          => $attachment ? $attachment->post_mime_type : '',
                );
        }

        /**
         * 临时目录基路径（§15：uploads/nwp-tmp/）。
         *
         * @return string
         */
        public static function tmp_base() {
                $uploads = wp_upload_dir();
                return trailingslashit( $uploads['basedir'] ) . self::TMP_DIR_NAME;
        }

        /**
         * 会话临时目录（懒创建 + 防执行保护，§15/§16）。
         *
         * @param string $session_key 会话。
         * @return string|WP_Error
         */
        protected static function ensure_session_dir( $session_key ) {
                $base = self::tmp_base();
                if ( ! wp_mkdir_p( $base ) && ! is_dir( $base ) ) {
                        return new WP_Error( 'nwp_server_error', __( '无法创建临时上传目录。', 'notion-wp' ), array( 'status' => 500 ) );
                }
                self::protect_tmp_dir( $base );

                $dir = $base . '/' . preg_replace( '/[^a-z0-9]/i', '', (string) $session_key );
                if ( ! wp_mkdir_p( $dir ) && ! is_dir( $dir ) ) {
                        return new WP_Error( 'nwp_server_error', __( '无法创建会话目录。', 'notion-wp' ), array( 'status' => 500 ) );
                }
                return $dir;
        }

        /**
         * 临时目录保护：.htaccess 禁执行禁列目录 + 空 index.php（U14）。
         *
         * Nginx 环境请参照 docs/HOOKS-AND-UPLOADS.md 的配置片段。
         *
         * @param string $base 基目录。
         */
        protected static function protect_tmp_dir( $base ) {
                $htaccess = $base . '/.htaccess';
                if ( ! file_exists( $htaccess ) ) {
                        @file_put_contents( $htaccess, "# Notion WP 分片上传临时目录：禁执行、禁列目录（U14）\nOptions -Indexes\n" .
                                "<IfModule mod_php.c>\nphp_flag engine off\n</IfModule>\n" .
                                "<FilesMatch \"\\.(php|phtml|phar|php[0-9]|pl|py|cgi|sh|bash|exe)$\">\nRequire all denied\n</FilesMatch>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- 服务器端一次性防护文件。
                }
                $index = $base . '/index.php';
                if ( ! file_exists( $index ) ) {
                        @file_put_contents( $index, "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                }
        }

        /**
         * 删除会话的临时文件。
         *
         * @param string $session_key 会话。
         * @param bool   $remove_dir  是否连目录一起删。
         */
        protected static function delete_session_files( $session_key, $remove_dir = true ) {
                $dir = self::tmp_base() . '/' . preg_replace( '/[^a-z0-9]/i', '', (string) $session_key );
                if ( is_dir( $dir ) ) {
                        self::rrmdir( $dir );
                }
        }

        /**
         * 递归删目录。
         *
         * @param string $dir 目录。
         */
        protected static function rrmdir( $dir ) {
                if ( ! is_dir( $dir ) ) {
                        return;
                }
                foreach ( glob( $dir . '/*' ) as $item ) {
                        if ( is_dir( $item ) ) {
                                self::rrmdir( $item );
                        } else {
                                @unlink( $item );
                        }
                }
                @rmdir( $dir );
        }

        /**
         * 会话日志追加（§23：按会话聚合，一片一行会爆库）。
         *
         * @param array  $session 会话。
         * @param string $event   事件名。
         * @param array  $detail  细节。
         * @return string JSON。
         */
        protected static function append_log( $session, $event, $detail = array() ) {
                $log   = json_decode( (string) $session['log'], true );
                $log   = is_array( $log ) ? $log : array();
                $log[] = self::log_entry( $event, $detail );
                $log   = array_slice( $log, -50 ); // 每会话最多保留 50 条事件。
                return wp_json_encode( $log );
        }

        /**
         * 日志条目结构。
         *
         * @param string $event  事件。
         * @param array  $detail 细节。
         * @return array
         */
        protected static function log_entry( $event, $detail = array() ) {
                return array(
                        't'      => microtime( true ),
                        'event'  => $event,
                        'detail' => $detail,
                );
        }

        /**
         * 审计日志（media.uploadLogs 开关控制；聚合粒度：会话级）。
         *
         * @param string $action 动作名。
         * @param int    $object 对对象 ID。
         * @param array  $detail 细节。
         */
        protected static function audit( $action, $object, $detail = array() ) {
                if ( ! nwp_feature_enabled( 'media.uploadLogs' ) ) {
                        return;
                }
                Notion_WP_Permissions::audit( $action, 'upload', $object, $detail );
        }
}
