<?php
/**
 * 集成层：多 Webhook、ICS 日历订阅、缓存/SEO 兼容（文档 F-0889 / F-0897 / §U4）。
 *
 * 2.1 起支持多个 Webhook 端点：每个端点可单独配置标签、地址、签名密钥、
 * 订阅事件与启用状态；旧版单一 webhook_url 设置自动迁移为第一个端点。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Webhooks {

        /**
         * 可订阅的事件类型。
         *
         * @return array<string, string>
         */
        public static function events() {
                return array(
                        'entry.create'            => __( '新建行', 'notion-wp' ),
                        'entry.update'            => __( '更新行', 'notion-wp' ),
                        'entry.trashed'           => __( '行进入回收站', 'notion-wp' ),
                        'entry.deleted_permanently' => __( '行被永久删除', 'notion-wp' ),
                );
        }

        /**
         * 全部端点（多 Webhook，2.1）。
         *
         * 结构：[{label, url, secret, events[], enabled}]；events 为空 = 订阅全部。
         * 旧版 webhook_url 自动迁移为第一个端点（读取时迁移，不写库）。
         *
         * @return array[]
         */
        public static function endpoints() {
                $endpoints = Notion_WP_Plugin::get_setting( 'webhooks', array() );
                if ( is_array( $endpoints ) && ! empty( $endpoints ) ) {
                        return array_values( array_filter( $endpoints, static function ( $e ) {
                                return is_array( $e ) && ! empty( $e['url'] ) && preg_match( '#^https?://#i', (string) $e['url'] );
                        } ) );
                }

                // 旧版单一 Webhook → 迁移为第一个端点。
                $legacy_url    = (string) Notion_WP_Plugin::get_setting( 'webhook_url' );
                $legacy_secret = (string) Notion_WP_Plugin::get_setting( 'webhook_secret' );
                if ( '' === $legacy_url || ! preg_match( '#^https?://#i', $legacy_url ) ) {
                        return array();
                }
                return array(
                        array(
                                'label'   => '',
                                'url'     => $legacy_url,
                                'secret'  => $legacy_secret,
                                'events'  => array(),
                                'enabled' => true,
                        ),
                );
        }

        /**
         * 保存端点列表（后台处理器调用）。
         *
         * @param array[] $endpoints 结构同 endpoints()。
         */
        public static function set_endpoints( $endpoints ) {
                $clean = array();
                $seen  = array();
                foreach ( (array) $endpoints as $endpoint ) {
                        if ( ! is_array( $endpoint ) ) {
                                continue;
                        }
                        $url = esc_url_raw( (string) ( isset( $endpoint['url'] ) ? $endpoint['url'] : '' ) );
                        if ( '' === $url || ! preg_match( '#^https?://#i', $url ) || isset( $seen[ $url ] ) ) {
                                continue; // 防重复地址（防 SSRF 重复轰炸）。
                        }
                        $seen[ $url ]     = true;
                        $valid_events     = array_keys( self::events() );
                        // 事件名含点号（entry.create），不能过 sanitize_key；白名单交集本身即清洗。
                        $subscribed       = array_values( array_filter( array_map( 'strval', (array) ( isset( $endpoint['events'] ) ? $endpoint['events'] : array() ) ) ) );
                        $clean[] = array(
                                'label'   => isset( $endpoint['label'] ) ? sanitize_text_field( (string) $endpoint['label'] ) : '',
                                'url'     => $url,
                                'secret'  => isset( $endpoint['secret'] ) ? sanitize_text_field( (string) $endpoint['secret'] ) : '',
                                'events'  => array_values( array_intersect( $valid_events, $subscribed ) ),
                                'enabled' => ! isset( $endpoint['enabled'] ) || $endpoint['enabled'],
                        );
                        if ( count( $clean ) >= 10 ) {
                                break; // 上限 10 个（防滥用）。
                        }
                }
                Notion_WP_Plugin::update_setting( 'webhooks', $clean );
                return $clean;
        }

        /**
         * 挂载钩子。
         */
        public function register() {
                // Webhook：行写入/删除时推送（带 HMAC 签名，F-0889）。
                add_action( 'nwp_entry_updated', array( $this, 'dispatch_entry_webhook' ), 10, 2 );
                add_action( 'nwp_entry_deleted', array( $this, 'dispatch_delete_webhook' ), 10, 2 );

                // ICS 订阅（F-0897）：?nwp_ics=<database_id>&token=<share_token>。
                add_action( 'init', array( $this, 'maybe_serve_ics' ) );

                // noindex：私密与筛选结果（F-0967）。
                add_action( 'wp_head', array( $this, 'maybe_noindex' ) );

                // 规范化链接：带筛选参数的数据库页指向主视图（F-0966）。
                add_action( 'wp_head', array( $this, 'maybe_canonical' ) );

                // 通知缓存插件：行更新时清页面缓存（F-0957 精神，主流缓存插件监听该钩子）。
                add_action( 'nwp_entry_updated', array( $this, 'notify_cache_plugins' ), 5, 1 );

                // 投递日志清理（保留 30 天，2.1）。
                if ( ! wp_next_scheduled( 'nwp_webhook_gc' ) ) {
                        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nwp_webhook_gc' );
                }
                add_action( 'nwp_webhook_gc', array( $this, 'gc_events' ) );
        }

        /**
         * 行 Webhook 推送（多端点循环，防 SSRF：仅 http/https，超时 5s）。
         *
         * @param int    $post_id 行。
         * @param string $action  动作。
         */
        public function dispatch_entry_webhook( $post_id, $action = 'update' ) {
                $event_key = 'entry.' . $action;
                $endpoints = self::endpoints();
                if ( empty( $endpoints ) ) {
                        return;
                }

                $payload = array(
                        'event'     => $event_key,
                        'post_id'   => (int) $post_id,
                        'title'     => get_the_title( $post_id ),
                        'url'       => get_permalink( $post_id ),
                        'status'    => get_post_status( $post_id ),
                        'timestamp' => time(),
                        'site'      => home_url( '/' ),
                );

                foreach ( $endpoints as $endpoint ) {
                        if ( empty( $endpoint['enabled'] ) ) {
                                continue;
                        }
                        // 事件订阅过滤（空 = 全部）。
                        if ( ! empty( $endpoint['events'] ) && ! in_array( $event_key, (array) $endpoint['events'], true ) ) {
                                continue;
                        }
                        $this->send( $endpoint, $payload );
                }
        }

        /**
         * 向单个端点投递（签名 + 日志）。
         *
         * @param array $endpoint {url, secret, label}。
         * @param array $payload  事件体。
         * @param bool  $blocking 是否等待响应（测试事件用 true 以拿到状态码）。
         * @return int HTTP 状态码（非阻塞时 0）。
         */
        public function send( $endpoint, $payload, $blocking = false ) {
                $body    = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE );
                $headers = array( 'Content-Type' => 'application/json' );
                if ( ! empty( $endpoint['secret'] ) ) {
                        $headers['X-NWP-Signature'] = 'sha256=' . hash_hmac( 'sha256', (string) $body, (string) $endpoint['secret'] );
                }

                $response = wp_remote_post(
                        (string) $endpoint['url'],
                        array(
                                'timeout'  => $blocking ? 8 : 5,
                                'headers'  => $headers,
                                'body'     => $body,
                                'blocking' => $blocking, // 常规投递不阻塞（F-0889 重试交给接收方）。
                        )
                );
                $code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

                // 投递日志：测试事件始终记；常规投递受全局开关控制（2.1）。
                if ( $blocking || (bool) Notion_WP_Plugin::get_setting( 'webhook_log', 1 ) ) {
                        self::log_delivery(
                                isset( $payload['event'] ) ? (string) $payload['event'] : 'custom',
                                (string) $endpoint['url'],
                                (string) $body,
                                $code,
                                $blocking ? ( $code >= 200 && $code < 300 ? 'done' : 'failed' ) : 'dispatched'
                        );
                }
                return $code;
        }

        /**
         * 写投递日志。
         */
        public static function log_delivery( $event, $url, $body, $code, $status ) {
                global $wpdb;
                $wpdb->insert(
                        Notion_WP_Install::table( 'nwp_webhook_events' ),
                        array(
                                'event'         => sanitize_key( (string) $event ),
                                'target_url'    => esc_url_raw( (string) $url ),
                                'payload'       => (string) $body,
                                'response_code' => (int) $code,
                                'attempts'      => 1,
                                'status'        => sanitize_key( (string) $status ),
                                'created_at'    => current_time( 'mysql' ),
                        ),
                        array( '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
                );
        }

        /**
         * 投递日志保留 30 天（防表膨胀）。
         */
        public function gc_events() {
                global $wpdb;
                $table = Notion_WP_Install::table( 'nwp_webhook_events' );
                $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < DATE_SUB( %s, INTERVAL 30 DAY )", current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        /**
         * 删除事件。
         */
        public function dispatch_delete_webhook( $post_id, $force = false ) {
                $this->dispatch_entry_webhook( $post_id, $force ? 'deleted_permanently' : 'trashed' );
        }

        /**
         * 输出 ICS（仅公开行，或有效分享令牌，F-0897 边界）。
         */
        public function maybe_serve_ics() {
                if ( empty( $_GET['nwp_ics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 只读订阅。
                        return;
                }
                $database_id = (int) wp_unslash( $_GET['nwp_ics'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $token       = isset( $_GET['token'] ) ? preg_replace( '/[^a-z0-9]/i', '', (string) wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                $database = get_post( $database_id );
                if ( ! $database || 'nwp_database' !== $database->post_type ) {
                        status_header( 404 );
                        exit;
                }

                // 私密库需要令牌（私密事件不进公开 ICS）。
                $authorized = 'publish' === $database->post_status || ( $token && Notion_WP_Permissions::validate_share_token( $token ) );
                if ( ! $authorized ) {
                        status_header( 403 );
                        exit;
                }

                $post_type = Notion_WP_Post_Types::database_post_type( $database_id );
                $registry  = Notion_WP_Properties::registry( $database_id );
                $date_key  = Notion_WP_Templates::first_key_of_type( $registry, 'date' );
                if ( ! $date_key ) {
                        status_header( 404, 'No date property' );
                        exit;
                }

                $entries = get_posts(
                        array(
                                'post_type'      => $post_type,
                                'post_status'    => 'publish',
                                'posts_per_page' => 500,
                                'meta_key'       => $date_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                                'meta_compare'   => 'EXISTS', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_compare
                        )
                );

                $lines   = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Notion WP//CN', 'CALSCALE:GREGORIAN' );
                foreach ( $entries as $entry ) {
                        $value = Notion_WP_Properties::get_value( $entry->ID, $registry[ $date_key ] );
                        if ( ! is_array( $value ) || empty( $value['start'] ) ) {
                                continue;
                        }
                        $start = strtotime( $value['start'] );
                        $end   = ! empty( $value['end'] ) ? strtotime( $value['end'] ) + DAY_IN_SECONDS : $start + DAY_IN_SECONDS; // 全天事件。

                        $lines[] = 'BEGIN:VEVENT';
                        $lines[] = 'UID:nwp-' . $entry->ID . '@' . parse_url( home_url(), PHP_URL_HOST );
                        $lines[] = 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' );
                        $lines[] = 'DTSTART;VALUE=DATE:' . gmdate( 'Ymd', $start );
                        $lines[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', $end );
                        $lines[] = 'SUMMARY:' . $this->ics_escape( $entry->post_title );
                        $lines[] = 'URL:' . get_permalink( $entry );
                        $lines[] = 'END:VEVENT';
                }
                $lines[] = 'END:VCALENDAR';

                header( 'Content-Type: text/calendar; charset=utf-8' );
                header( 'Content-Disposition: inline; filename="nwp-' . $database_id . '.ics"' );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ICS 已转义。
                echo implode( "\r\n", $lines );
                exit;
        }

        /**
         * ICS 文本转义。
         */
        protected function ics_escape( $text ) {
                $text = str_replace( array( '\\', ',', ';' ), array( '\\\\', '\,', '\;' ), (string) $text );
                return mb_substr( $text, 0, 200 );
        }

        /**
         * 私密/草稿/筛选结果 noindex（F-0967）。
         */
        public function maybe_noindex() {
                if ( ! is_singular() ) {
                        return;
                }
                $post = get_post();
                if ( ! $post ) {
                        return;
                }

                $managed = Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) || 'nwp_database' === $post->post_type;
                $filtered = isset( $_GET['nwp_view'] ) || isset( $_GET['nwp_filter'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                $status_obj = get_post_status_object( get_post_status( $post ) );
                $is_public  = $status_obj && ! empty( $status_obj->public );

                if ( $managed && ( ! $is_public || $filtered ) ) {
                        echo '<meta name="robots" content="noindex,nofollow" />' . "\n";
                }
        }

        /**
         * 规范化链接（F-0966）。
         */
        public function maybe_canonical() {
                $filtered = isset( $_GET['nwp_view'] ) || isset( $_GET['nwp_filter'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                if ( $filtered && is_singular( 'nwp_database' ) ) {
                        echo '<link rel="canonical" href="' . esc_url( get_permalink() ) . '" />' . "\n";
                }
        }

        /**
         * 通知缓存插件（常见插件的清理函数）。
         */
        public function notify_cache_plugins( $post_id ) {
                if ( function_exists( 'w3tc_flush_post' ) ) {
                        w3tc_flush_post( $post_id );
                }
                if ( function_exists( 'wp_cache_post_change' ) ) {
                        wp_cache_post_change( $post_id );
                }
                if ( function_exists( 'rocket_clean_post' ) ) {
                        rocket_clean_post( $post_id );
                }
                if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
                        sg_cachepress_purge_cache();
                }
        }
}
