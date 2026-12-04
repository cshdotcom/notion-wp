<?php
/**
 * 视图配置 CRUD（文档 §4.5 / §H11 通用视图设置）。
 *
 * 视图是数据库的一等对象：type/filters/sorts/groups/properties/layout 全部
 * 存 JSON，读写必须过 validate_config()；带 version 便于迁移（F-0492）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Views {

        /**
         * 支持的视图类型。
         *
         * @return array<string, string>
         */
        public static function types() {
                $types = array(
                        'table'    => __( '表格', 'notion-wp' ),
                        'board'    => __( '看板', 'notion-wp' ),
                        'list'     => __( '列表', 'notion-wp' ),
                        'gallery'  => __( '画廊', 'notion-wp' ),
                        'calendar' => __( '日历', 'notion-wp' ),
                        'timeline' => __( '时间轴', 'notion-wp' ),
                        'form'     => __( '表单', 'notion-wp' ),
                        'chart'    => __( '图表', 'notion-wp' ),
                        'map'      => __( '地图', 'notion-wp' ),
                        'dashboard'=> __( '仪表盘', 'notion-wp' ),
                        'gantt'    => __( '甘特', 'notion-wp' ),
                );
                // H15：视图开关关闭 → 不再提供该类型（已有视图数据保留，渲染回退表格）。
                foreach ( array_keys( $types ) as $type ) {
                        if ( ! nwp_feature_enabled( 'view.' . $type ) ) {
                                unset( $types[ $type ] );
                        }
                }
                return $types;
        }

        /**
         * 挂载钩子。
         */
        public function register() {
        }

        /**
         * 校验视图配置：白名单字段、类型归一、未知字段忽略（文档 §4.5 要求）。
         *
         * @param array $config 原始配置。
         * @return array 净化后的配置。
         */
        public static function validate_config( $config ) {
                $types = self::types();
                $clean = array();

                $clean['version'] = 1;
                $clean['type']    = isset( $config['type'] ) && isset( $types[ $config['type'] ] ) ? $config['type'] : 'table';

                // 属性可见性与顺序（视图级，F-0324 / F-0482 / F-0483）。
                $clean['properties']    = self::clean_key_list( isset( $config['properties'] ) ? $config['properties'] : array( 'title' ) );
                $clean['propertyOrder'] = self::clean_key_list( isset( $config['propertyOrder'] ) ? $config['propertyOrder'] : $clean['properties'] );

                // 筛选：支持 AND/OR 一层 + 条件组嵌套 ≤ 3 层（F-0561~F-0565）。
                $clean['filters'] = self::validate_filters( isset( $config['filters'] ) ? $config['filters'] : null );

                // 排序：多级，每项 key+direction（F-0578~F-0580）。
                $clean['sorts'] = array();
                if ( ! empty( $config['sorts'] ) && is_array( $config['sorts'] ) ) {
                        foreach ( $config['sorts'] as $sort ) {
                                if ( ! is_array( $sort ) || empty( $sort['key'] ) ) {
                                        continue;
                                }
                                $clean['sorts'][] = array(
                                        'key'       => sanitize_key( (string) $sort['key'] ),
                                        'direction' => ( isset( $sort['direction'] ) && 'desc' === strtolower( (string) $sort['direction'] ) ) ? 'desc' : 'asc',
                                );
                                if ( count( $clean['sorts'] ) >= 3 ) {
                                        break; // 最多三级排序。
                                }
                        }
                }

                // 分组（F-0585）。
                $clean['groups'] = array();
                if ( ! empty( $config['groups'] ) && is_array( $config['groups'] ) ) {
                        $group = $config['groups'][0];
                        if ( is_array( $group ) && ! empty( $group['key'] ) ) {
                                $clean['groups'] = array(
                                        array(
                                                'key'      => sanitize_key( (string) $group['key'] ),
                                                'collapse' => ! empty( $group['collapse'] ),
                                                'showEmpty' => ! empty( $group['showEmpty'] ),
                                        ),
                                );
                        }
                }

                // 布局（表格/看板/日历等通用）。
                $clean['layout'] = wp_parse_args(
                        isset( $config['layout'] ) && is_array( $config['layout'] ) ? $config['layout'] : array(),
                        array(
                                'rowHeight'   => 'default', // compact|default|relaxed。
                                'wrapCells'   => false,
                                'freezeFirst' => true,
                                'openMode'    => Notion_WP_Plugin::get_setting( 'default_open_mode', 'full' ), // peek|full（F-0319）。
                                'showIcon'    => true,
                                'groupBy'     => '',   // 看板分组属性。
                                'cardSize'    => 'medium',
                                'coverSource' => 'page_cover', // page_cover|first_image|none。
                                'showProperties' => 2,
                                'dateProperty' => '',  // 日历主日期属性。
                                'quickFilters' => array(), // 快捷筛选芯片（F-0487）。
                        )
                );
                $clean['layout']['openMode']       = in_array( $clean['layout']['openMode'], array( 'peek', 'full' ), true ) ? $clean['layout']['openMode'] : 'full';
                $clean['layout']['rowHeight']      = in_array( $clean['layout']['rowHeight'], array( 'compact', 'default', 'relaxed' ), true ) ? $clean['layout']['rowHeight'] : 'default';
                $clean['layout']['cardSize']       = in_array( $clean['layout']['cardSize'], array( 'small', 'medium', 'large' ), true ) ? $clean['layout']['cardSize'] : 'medium';
                $clean['layout']['showProperties'] = max( 0, min( 5, (int) $clean['layout']['showProperties'] ) );

                // 表尾计算（F-0327 / F-0591）。
                $clean['calculations'] = array();
                if ( ! empty( $config['calculations'] ) && is_array( $config['calculations'] ) ) {
                        foreach ( $config['calculations'] as $key => $calc ) {
                                if ( in_array( $calc, array( 'count', 'sum', 'average', 'min', 'max', 'checked', 'empty', 'not_empty', 'unique', 'earliest', 'latest' ), true ) ) {
                                        $clean['calculations'][ sanitize_key( (string) $key ) ] = $calc;
                                }
                        }
                }

                // 表单视图字段（F-0419~F-0438）。
                $clean['form'] = wp_parse_args(
                        isset( $config['form'] ) && is_array( $config['form'] ) ? $config['form'] : array(),
                        array(
                                'fields'        => array(),
                                'submitLabel'   => __( '提交', 'notion-wp' ),
                                'successMode'   => 'message', // message|redirect。
                                'successText'   => __( '已提交，感谢你的填写。', 'notion-wp' ),
                                'successUrl'    => '',
                                'entryStatus'   => 'draft',   // 默认创建草稿，避免垃圾内容直接公开（F-0426）。
                                'requireLogin'  => false,
                                'closed'        => false,
                                'closedText'    => __( '表单已关闭，不再接收提交。', 'notion-wp' ),
                        )
                );

                // 图表视图（F-0439~F-0452）。
                $clean['chart'] = wp_parse_args(
                        isset( $config['chart'] ) && is_array( $config['chart'] ) ? $config['chart'] : array(),
                        array(
                                'kind'       => 'bar',  // bar|donut|line。
                                'dimension'  => '',    // X 轴属性。
                                'metric'     => '',    // Y 轴数字属性（空 = 计数）。
                                'aggregate'  => 'count', // count|sum|average。
                                'showValues' => true,
                        )
                );
                $clean['chart']['kind'] = in_array( $clean['chart']['kind'], array( 'bar', 'donut', 'line' ), true ) ? $clean['chart']['kind'] : 'bar';

                return $clean;
        }

        /**
         * 清洗属性 key 列表。
         */
        protected static function clean_key_list( $list ) {
                $out = array();
                foreach ( (array) $list as $key ) {
                        $key = sanitize_key( (string) $key );
                        if ( '' !== $key && ! in_array( $key, $out, true ) ) {
                                $out[] = $key;
                        }
                }
                if ( ! in_array( 'title', $out, true ) ) {
                        array_unshift( $out, 'title' ); // 首列始终是标题（F-0311）。
                }
                return $out;
        }

        /**
         * 校验筛选树（AND/OR，嵌套 ≤ 3 层）。
         */
        protected static function validate_filters( $filters, $depth = 0 ) {
                if ( ! is_array( $filters ) || empty( $filters ) ) {
                        return null;
                }
                if ( $depth > 3 ) {
                        return null; // 嵌套过深拒绝（F-0563）。
                }

                $clean = array(
                        'relation'   => ( isset( $filters['relation'] ) && 'or' === strtolower( (string) $filters['relation'] ) ) ? 'or' : 'and',
                        'conditions' => array(),
                );

                if ( ! empty( $filters['conditions'] ) && is_array( $filters['conditions'] ) ) {
                        foreach ( $filters['conditions'] as $condition ) {
                                if ( ! is_array( $condition ) ) {
                                        continue;
                                }
                                if ( isset( $condition['conditions'] ) ) {
                                        // 子条件组。
                                        $nested = self::validate_filters( $condition, $depth + 1 );
                                        if ( null !== $nested ) {
                                                $clean['conditions'][] = $nested;
                                        }
                                        continue;
                                }
                                if ( empty( $condition['key'] ) || ! isset( $condition['operator'] ) ) {
                                        continue;
                                }
                                $clean['conditions'][] = array(
                                        'key'      => sanitize_key( (string) $condition['key'] ),
                                        'operator' => sanitize_key( (string) $condition['operator'] ),
                                        'value'    => isset( $condition['value'] ) ? $condition['value'] : '',
                                );
                        }
                }

                return empty( $clean['conditions'] ) ? null : $clean;
        }

        /* ---------------------------------------------------------------------
         * CRUD
         * ------------------------------------------------------------------ */

        /**
         * 新建视图。
         *
         * @param int    $database_id 库 ID。
         * @param array  $args        {name, type, config?, is_default?}。
         * @param int    $author      创建者。
         * @param bool   $is_default  是否默认视图。
         * @return int|WP_Error 视图 ID。
         */
        public static function create( $database_id, $args, $author = 0, $is_default = false ) {
                global $wpdb;

                $database_id = (int) $database_id;
                $author      = $author ? (int) $author : get_current_user_id();
                $name        = isset( $args['name'] ) && '' !== trim( (string) $args['name'] ) ? trim( (string) $args['name'] ) : self::types()[ isset( $args['type'] ) ? $args['type'] : 'table' ];
                $type        = isset( $args['type'] ) ? (string) $args['type'] : 'table';
                if ( ! isset( self::types()[ $type ] ) ) {
                        return new WP_Error( 'nwp_bad_request', __( '不支持的视图类型。', 'notion-wp' ), array( 'status' => 400 ) );
                }

                $config = self::validate_config( array_merge( isset( $args['config'] ) && is_array( $args['config'] ) ? $args['config'] : array(), array( 'type' => $type ) ) );

                $order = (int) $wpdb->get_var(
                        $wpdb->prepare(
                                'SELECT COALESCE(MAX(sort_order), -1) + 1 FROM ' . Notion_WP_Install::table( 'nwp_views' ) . ' WHERE database_id = %d',
                                $database_id
                        )
                );

                $inserted = $wpdb->insert(
                        Notion_WP_Install::table( 'nwp_views' ),
                        array(
                                'database_id' => $database_id,
                                'name'        => wp_strip_all_tags( $name ),
                                'type'        => $type,
                                'config'      => wp_json_encode( $config, JSON_UNESCAPED_UNICODE ),
                                'is_default'  => $is_default ? 1 : 0,
                                'sort_order'  => $order,
                                'created_by'  => $author,
                                'created_at'  => current_time( 'mysql' ),
                                'updated_at'  => current_time( 'mysql' ),
                        ),
                        array( '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s' )
                );

                if ( false === $inserted ) {
                        return new WP_Error( 'nwp_server_error', __( '无法保存视图。', 'notion-wp' ), array( 'status' => 500 ) );
                }

                $view_id = (int) $wpdb->insert_id;

                // 至少保留一个默认视图（F-0476）。
                self::ensure_default( $database_id );

                wp_cache_delete( 'nwp_views_' . $database_id, 'notion-wp' );

                return $view_id;
        }

        /**
         * 更新视图（PATCH：只改传入字段）。
         *
         * @param int   $view_id 视图 ID。
         * @param array $args    name/config/is_default/sort_order。
         * @return true|WP_Error
         */
        public static function update( $view_id, $args ) {
                global $wpdb;
                $view = self::get( $view_id );
                if ( ! $view ) {
                        return new WP_Error( 'nwp_not_found', __( '视图不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                $data   = array();
                $format = array();
                if ( isset( $args['name'] ) ) {
                        $name   = trim( (string) $args['name'] );
                        if ( '' === $name ) {
                                return new WP_Error( 'nwp_bad_request', __( '视图名称不能为空。', 'notion-wp' ), array( 'status' => 422 ) );
                        }
                        $data['name'] = wp_strip_all_tags( $name );
                        $format[]     = '%s';
                }
                if ( isset( $args['config'] ) && is_array( $args['config'] ) ) {
                        $merged        = array_merge( $view['config'], $args['config'] );
                        $merged['type'] = $view['type']; // 类型不可通过 config 改。
                        $data['config'] = wp_json_encode( self::validate_config( $merged ), JSON_UNESCAPED_UNICODE );
                        $format[]       = '%s';
                }
                if ( isset( $args['sort_order'] ) ) {
                        $data['sort_order'] = (int) $args['sort_order'];
                        $format[]           = '%d';
                }
                if ( isset( $args['is_default'] ) ) {
                        $data['is_default'] = $args['is_default'] ? 1 : 0;
                        $format[]           = '%d';
                }

                if ( empty( $data ) ) {
                        return true;
                }

                $data['updated_at'] = current_time( 'mysql' );
                $format[]           = '%s';

                $updated = $wpdb->update(
                        Notion_WP_Install::table( 'nwp_views' ),
                        $data,
                        array( 'id' => (int) $view_id ),
                        $format,
                        array( '%d' )
                );

                if ( false === $updated ) {
                        return new WP_Error( 'nwp_server_error', __( '无法保存视图。', 'notion-wp' ), array( 'status' => 500 ) );
                }

                // 设为默认：取消同库其他默认（F-0478）。
                if ( ! empty( $args['is_default'] ) ) {
                        $wpdb->query(
                                $wpdb->prepare(
                                        'UPDATE ' . Notion_WP_Install::table( 'nwp_views' ) . ' SET is_default = 0 WHERE database_id = %d AND id != %d',
                                        $view['database_id'],
                                        (int) $view_id
                                )
                        );
                }

                wp_cache_delete( 'nwp_views_' . $view['database_id'], 'notion-wp' );
                return true;
        }

        /**
         * 复制视图（深拷贝配置，F-0475）。
         */
        public static function duplicate( $view_id ) {
                $view = self::get( $view_id );
                if ( ! $view ) {
                        return new WP_Error( 'nwp_not_found', __( '视图不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                return self::create(
                        $view['database_id'],
                        array(
                                'name'   => sprintf( /* translators: %s: 视图名 */ __( '%s 副本', 'notion-wp' ), $view['name'] ),
                                'type'   => $view['type'],
                                'config' => $view['config'],
                        )
                );
        }

        /**
         * 删除视图（至少保留一个，F-0476）。
         */
        public static function delete( $view_id ) {
                global $wpdb;
                $view = self::get( $view_id );
                if ( ! $view ) {
                        return new WP_Error( 'nwp_not_found', __( '视图不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                $siblings = self::for_database( $view['database_id'] );
                if ( count( $siblings ) <= 1 ) {
                        return new WP_Error( 'nwp_bad_request', __( '至少保留一个视图。', 'notion-wp' ), array( 'status' => 422 ) );
                }

                $wpdb->delete( Notion_WP_Install::table( 'nwp_views' ), array( 'id' => (int) $view_id ), array( '%d' ) );

                // 删除默认视图时自动指定新默认。
                if ( $view['is_default'] ) {
                        $next = self::for_database( $view['database_id'] );
                        if ( $next ) {
                                self::update( $next[0]['id'], array( 'is_default' => true ) );
                        }
                }

                wp_cache_delete( 'nwp_views_' . $view['database_id'], 'notion-wp' );
                return true;
        }

        /**
         * 读取单个视图（配置已解码）。
         *
         * @param int $view_id 视图 ID。
         * @return array|null
         */
        public static function get( $view_id ) {
                global $wpdb;
                $row = $wpdb->get_row(
                        $wpdb->prepare( 'SELECT * FROM ' . Notion_WP_Install::table( 'nwp_views' ) . ' WHERE id = %d', (int) $view_id ),
                        ARRAY_A
                );
                if ( ! $row ) {
                        return null;
                }
                $config = json_decode( $row['config'], true );
                return array(
                        'id'          => (int) $row['id'],
                        'database_id' => (int) $row['database_id'],
                        'name'        => (string) $row['name'],
                        'type'        => (string) $row['type'],
                        'config'      => is_array( $config ) ? self::validate_config( $config ) : self::validate_config( array( 'type' => $row['type'] ) ),
                        'is_default'  => (bool) $row['is_default'],
                        'sort_order'  => (int) $row['sort_order'],
                );
        }

        /**
         * 某库的全部视图（按 sort_order）。
         *
         * @param int $database_id 库 ID。
         * @return array[]
         */
        public static function for_database( $database_id ) {
                $database_id = (int) $database_id;
                $cache_key   = 'nwp_views_' . $database_id;
                $cached      = wp_cache_get( $cache_key, 'notion-wp' );
                if ( is_array( $cached ) ) {
                        return $cached;
                }

                global $wpdb;
                $rows = $wpdb->get_results(
                        $wpdb->prepare(
                                'SELECT * FROM ' . Notion_WP_Install::table( 'nwp_views' ) . ' WHERE database_id = %d ORDER BY sort_order ASC, id ASC',
                                $database_id
                        ),
                        ARRAY_A
                );

                $views = array();
                foreach ( (array) $rows as $row ) {
                        $config = json_decode( $row['config'], true );
                        $views[] = array(
                                'id'          => (int) $row['id'],
                                'database_id' => $database_id,
                                'name'        => (string) $row['name'],
                                'type'        => (string) $row['type'],
                                'config'      => is_array( $config ) ? self::validate_config( $config ) : self::validate_config( array( 'type' => $row['type'] ) ),
                                'is_default'  => (bool) $row['is_default'],
                                'sort_order'  => (int) $row['sort_order'],
                        );
                }

                wp_cache_set( $cache_key, $views, 'notion-wp', Notion_WP_Plugin::get_setting( 'cache_ttl', 300 ) );
                return $views;
        }

        /**
         * 默认视图（无默认则第一个，F-0278 边界）。
         */
        public static function default_view( $database_id ) {
                $views = self::for_database( $database_id );
                if ( empty( $views ) ) {
                        return null;
                }
                foreach ( $views as $view ) {
                        if ( $view['is_default'] ) {
                                return $view;
                        }
                }
                return $views[0];
        }

        /**
         * 确保库至少有一个默认视图。
         */
        public static function ensure_default( $database_id ) {
                $views = self::for_database( $database_id );
                foreach ( $views as $view ) {
                        if ( $view['is_default'] ) {
                                return;
                        }
                }
                if ( $views ) {
                        self::update( $views[0]['id'], array( 'is_default' => true ) );
                }
        }
}
