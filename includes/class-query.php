<?php
/**
 * 查询引擎：筛选、排序、分组、搜索、分页（文档 §J / 附录 F3）。
 *
 * 核心策略（F3.2）：高频筛选先查索引表拿 post ID 集合，PHP 层做交/并集，
 * 再用 post__in 查询；不让 MySQL 做多表 JOIN；排序加 ID 兜底保证分页稳定。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Query {

        /**
         * 挂载钩子。
         */
        public function register() {
        }

        /**
         * 执行数据库查询。
         *
         * @param array $args {
         *     @type int    $database_id 库 ID。
         *     @type array  $filters     筛选树（null 表示无）。
         *     @type array  $sorts       排序。
         *     @type string $search      搜索词。
         *     @type int    $page        页码。
         *     @type int    $per_page    每页（≤100）。
         *     @type array  $statuses    可见状态（默认按权限推导）。
         *     @type bool   $calc_total  是否计算总数。
         * }
         * @return array|WP_Error {items, total, page, per_page, has_more}
         */
        public static function query( $args ) {
                global $wpdb;

                $database_id = isset( $args['database_id'] ) ? (int) $args['database_id'] : 0;
                $post_type   = Notion_WP_Post_Types::database_post_type( $database_id );
                if ( ! $post_type ) {
                        return new WP_Error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                // H22 记录级：无库访问权直接 404（不暴露库是否存在）。
                if ( ! Notion_WP_Members::can_view( $database_id ) ) {
                        return new WP_Error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                $registry = Notion_WP_Properties::registry( $database_id );
                // H23 字段级：无权字段不可筛选/排序（防二分法猜值）。
                if ( ! empty( $args['filters'] ) && is_array( $args['filters'] ) ) {
                        $args['filters'] = Notion_WP_Field_Permissions::guard_filter_tree( $args['filters'], $registry, get_current_user_id() );
                }
                if ( ! empty( $args['sorts'] ) && is_array( $args['sorts'] ) ) {
                        $args['sorts'] = array_values( array_filter(
                                $args['sorts'],
                                static function ( $sort ) use ( $registry ) {
                                        $key = isset( $sort['key'] ) ? $sort['key'] : '';
                                        return '' === $key || ! isset( $registry[ $key ] ) || Notion_WP_Field_Permissions::can_filter( $registry[ $key ], get_current_user_id() );
                                }
                        ) );
                }
                $per_page = max( 1, min( 100, isset( $args['per_page'] ) ? (int) $args['per_page'] : 20 ) );
                $page     = max( 1, isset( $args['page'] ) ? (int) $args['page'] : 1 );
                $search   = isset( $args['search'] ) ? trim( (string) $args['search'] ) : '';

                // ---- 第一步：权限先于业务筛选（F-0595 / F3.3）----
                $statuses = isset( $args['statuses'] ) && is_array( $args['statuses'] )
                        ? $args['statuses']
                        : Notion_WP_Permissions::visible_statuses( $post_type );

                // ---- 第二步：筛选 → post ID 集合 ----
                $filters  = isset( $args['filters'] ) ? $args['filters'] : null;
                $id_set   = null; // null = 未约束。
                if ( is_array( $filters ) && ! empty( $filters['conditions'] ) ) {
                        $id_set = self::evaluate_filter_tree( $filters, $post_type, $registry );
                        if ( is_wp_error( $id_set ) ) {
                                return $id_set;
                        }
                        if ( empty( $id_set ) ) {
                                return array( 'items' => array(), 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'has_more' => false );
                        }
                }

                // ---- 第三步：搜索 ----
                if ( '' !== $search ) {
                        $search_ids = self::search_ids( $search, $post_type, $registry );
                        $id_set     = null === $id_set ? $search_ids : array_intersect( $id_set, $search_ids );
                        if ( empty( $id_set ) ) {
                                return array( 'items' => array(), 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'has_more' => false );
                        }
                }

                // ---- 第四步：行级可见性 ----
                $restriction = Notion_WP_Permissions::row_restriction( get_current_user_id(), $post_type );
                if ( 'exclude' === $restriction['mode'] && ! empty( $restriction['ids'] ) ) {
                        if ( null === $id_set ) {
                                $id_set = self::all_post_ids( $post_type, $statuses );
                        }
                        $id_set = array_values( array_diff( $id_set, $restriction['ids'] ) );
                } elseif ( 'include' === $restriction['mode'] ) {
                        $id_set = null === $id_set ? $restriction['ids'] : array_values( array_intersect( $id_set, $restriction['ids'] ) );
                }

                if ( null !== $id_set && empty( $id_set ) ) {
                        return array( 'items' => array(), 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'has_more' => false );
                }

                // ---- 第五步：排序 ----
                $sorts   = isset( $args['sorts'] ) && is_array( $args['sorts'] ) ? $args['sorts'] : array();
                $orderby = array();
                $order   = 'DESC';

                if ( ! empty( $sorts ) ) {
                        $first = $sorts[0];
                        $key   = isset( $first['key'] ) ? $first['key'] : 'title';
                        $dir   = ( isset( $first['direction'] ) && 'desc' === strtolower( $first['direction'] ) ) ? 'DESC' : 'ASC';

                        if ( 'title' === $key ) {
                                $orderby['title'] = $dir;
                        } elseif ( 'created_time' === $key || 'date' === $key ) {
                                $orderby['date'] = $dir;
                        } elseif ( 'last_edited_time' === $key || 'modified' === $key ) {
                                $orderby['modified'] = $dir;
                        } elseif ( 'menu_order' === $key ) {
                                $orderby['menu_order'] = $dir;
                        } elseif ( 'created_by' === $key ) {
                                $orderby['author'] = $dir;
                        } elseif ( isset( $registry[ $key ] ) && in_array( $registry[ $key ]['type'], array( 'number', 'date', 'select', 'status', 'checkbox', 'formula', 'rollup', 'unique_id', 'text' ), true ) ) {
                                // 走索引表排序：先取有序 ID，再 post__in 保序（分页稳定加 ID 兜底）。
                                $sorted_ids = self::sorted_ids_by_property( $id_set, $post_type, $key, $registry[ $key ], $dir, $statuses );
                                $offset     = ( $page - 1 ) * $per_page;
                                $total      = count( $sorted_ids );
                                $page_ids   = array_slice( $sorted_ids, $offset, $per_page );

                                if ( empty( $page_ids ) && 0 === $total ) {
                                        return array( 'items' => array(), 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'has_more' => false );
                                }

                                $posts = get_posts(
                                        array(
                                                'post_type'        => $post_type,
                                                'post_status'      => $statuses,
                                                'post__in'         => $page_ids,
                                                'orderby'          => 'post__in',
                                                'posts_per_page'   => $per_page,
                                                'suppress_filters' => true,
                                        )
                                );
                                return array(
                                        'items'    => $posts,
                                        'total'    => $total,
                                        'page'     => $page,
                                        'per_page' => $per_page,
                                        'has_more' => $offset + $per_page < $total,
                                );
                        } else {
                                $orderby['date'] = $dir;
                        }
                } else {
                        $orderby['menu_order'] = 'ASC';
                        $orderby['date']       = 'DESC';
                }

                // ---- 第六步：常规 WP_Query 分页 ----
                $query_args = array(
                        'post_type'        => $post_type,
                        'post_status'      => $statuses,
                        'posts_per_page'   => $per_page,
                        'paged'            => $page,
                        'orderby'          => $orderby,
                        'suppress_filters' => true,
                );
                if ( null !== $id_set ) {
                        $query_args['post__in'] = $id_set;
                        $query_args['orderby']  = empty( $sorts ) ? array( 'post__in' => 'ASC' ) : $orderby;
                        if ( empty( $id_set ) ) {
                                return array( 'items' => array(), 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'has_more' => false );
                        }
                }

                $query = new WP_Query( $query_args );

                return array(
                        'items'    => $query->posts,
                        'total'    => (int) $query->found_posts,
                        'page'     => $page,
                        'per_page' => $per_page,
                        'has_more' => (int) $query->found_posts > $page * $per_page,
                );
        }

        /**
         * 评估筛选树，返回 post ID 集合（AND=交集 / OR=并集）。
         *
         * @param array  $tree      筛选树。
         * @param string $post_type 类型。
         * @param array  $registry  属性注册表。
         * @return int[]|WP_Error
         */
        protected static function evaluate_filter_tree( $tree, $post_type, $registry ) {
                $relation = ( isset( $tree['relation'] ) && 'or' === strtolower( (string) $tree['relation'] ) ) ? 'or' : 'and';
                $result   = null;

                foreach ( (array) $tree['conditions'] as $condition ) {
                        if ( isset( $condition['conditions'] ) ) {
                                // 嵌套组。
                                $nested = self::evaluate_filter_tree( $condition, $post_type, $registry );
                                if ( is_wp_error( $nested ) ) {
                                        return $nested;
                                }
                                $ids = $nested;
                        } else {
                                $ids = self::evaluate_condition( $condition, $post_type, $registry );
                                if ( is_wp_error( $ids ) ) {
                                        return $ids;
                                }
                        }

                        if ( null === $result ) {
                                $result = $ids;
                        } elseif ( 'and' === $relation ) {
                                $result = array_values( array_intersect( $result, $ids ) );
                        } else {
                                $result = array_values( array_unique( array_merge( $result, $ids ) ) );
                        }

                        // AND 提前退出：已为空。
                        if ( 'and' === $relation && empty( $result ) ) {
                                return array();
                        }
                }

                return null === $result ? array() : array_map( 'intval', $result );
        }

        /**
         * 评估单个条件（属性 + 操作符 + 值）。
         *
         * @param array  $condition {key, operator, value}。
         * @param string $post_type 类型。
         * @param array  $registry  属性注册表。
         * @return int[]|WP_Error
         */
        protected static function evaluate_condition( $condition, $post_type, $registry ) {
                global $wpdb;

                $key      = isset( $condition['key'] ) ? sanitize_key( (string) $condition['key'] ) : '';
                $operator = isset( $condition['operator'] ) ? sanitize_key( (string) $condition['operator'] ) : '';
                $value    = isset( $condition['value'] ) ? $condition['value'] : '';

                if ( '' === $key || '' === $operator ) {
                        return array();
                }

                // 标题条件直接查 posts 表。
                if ( 'title' === $key ) {
                        return self::title_condition( $operator, (string) $value, $post_type );
                }

                if ( ! isset( $registry[ $key ] ) ) {
                        return new WP_Error(
                                'nwp_bad_request',
                                sprintf( /* translators: %s: 属性 key */ __( '筛选引用了不存在的属性“%s”。', 'notion-wp' ), $key ),
                                array( 'status' => 400 )
                        );
                }

                $prop = $registry[ $key ];

                // "is me" 由服务端注入当前用户（F-0570）。
                if ( 'person' === $prop['type'] && 'is_me' === $operator ) {
                        $operator = 'is';
                        $value    = get_current_user_id();
                }
                if ( 'person' === $prop['type'] && 'is_not_me' === $operator ) {
                        $operator = 'is_not';
                        $value    = get_current_user_id();
                }

                $index = Notion_WP_Install::table( 'nwp_index' );

                switch ( $prop['type'] ) {
                        case 'text':
                        case 'url':
                        case 'email':
                        case 'phone':
                        case 'unique_id':
                        case 'select':
                        case 'status':
                                return self::text_condition( $operator, $value, $key, $post_type );

                        case 'multi_select':
                        case 'person':
                                return self::multi_condition( $operator, $value, $key, $post_type );

                        case 'number':
                        case 'formula':
                        case 'rollup':
                                return self::number_condition( $operator, $value, $key, $post_type );

                        case 'date':
                        case 'created_time':
                        case 'last_edited_time':
                                return self::date_condition( $operator, $value, $key, $post_type, $prop );

                        case 'checkbox':
                                $target = ( 'is_checked' === $operator ) ? 1 : 0;
                                return array_map(
                                        'intval',
                                        $wpdb->get_col(
                                                $wpdb->prepare(
                                                        "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_bool = %d",
                                                        $key,
                                                        $target
                                                )
                                        )
                                );

                        case 'relation':
                                return self::relation_condition( $operator, $value, $key );
                }

                return array();
        }

        /**
         * 标题条件。
         */
        protected static function title_condition( $operator, $value, $post_type ) {
                global $wpdb;
                $like = '%' . $wpdb->esc_like( (string) $value ) . '%';

                switch ( $operator ) {
                        case 'contains':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s", $post_type, $like ) ) );
                        case 'not_contains':
                                $has = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s", $post_type, $like ) );
                                return array_values( array_diff( self::all_post_ids( $post_type ), array_map( 'intval', $has ) ) );
                        case 'is':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title = %s", $post_type, (string) $value ) ) );
                        case 'starts_with':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s", $post_type, $wpdb->esc_like( (string) $value ) . '%' ) ) );
                        case 'ends_with':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s", $post_type, '%' . $wpdb->esc_like( (string) $value ) ) ) );
                        case 'is_empty':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND (post_title = '' OR post_title IS NULL)", $post_type ) ) );
                        case 'is_not_empty':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title != ''", $post_type ) ) );
                }
                return array();
        }

        /**
         * 文本 / 单选条件（大小写不敏感，F-0566）。
         */
        protected static function text_condition( $operator, $value, $key, $post_type ) {
                global $wpdb;
                $index = Notion_WP_Install::table( 'nwp_index' );
                $like  = '%' . $wpdb->esc_like( (string) $value ) . '%';

                switch ( $operator ) {
                        case 'contains':
                        case 'has_any':
                                $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text LIKE %s", $key, $like ) );
                                break;
                        case 'not_contains':
                                $has = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text LIKE %s", $key, $like ) );
                                $ids = array_diff( self::all_with_key( $post_type, $key ), array_map( 'intval', $has ) );
                                break;
                        case 'is':
                                $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text = %s", $key, (string) $value ) );
                                break;
                        case 'is_not':
                                $has = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text = %s", $key, (string) $value ) );
                                $ids = array_diff( self::all_with_key( $post_type, $key ), array_map( 'intval', $has ) );
                                break;
                        case 'starts_with':
                                $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text LIKE %s", $key, $wpdb->esc_like( (string) $value ) . '%' ) );
                                break;
                        case 'ends_with':
                                $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text LIKE %s", $key, '%' . $wpdb->esc_like( (string) $value ) ) );
                                break;
                        case 'is_empty':
                                // 空值 = 无索引行或空值（F-0551 双语义）。
                                $non_empty = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text IS NOT NULL AND value_text != ''", $key ) );
                                $ids       = array_diff( self::all_post_ids( $post_type ), array_map( 'intval', $non_empty ) );
                                break;
                        case 'is_not_empty':
                                $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text IS NOT NULL AND value_text != ''", $key ) );
                                break;
                        default:
                                $ids = array();
                }

                return array_map( 'intval', (array) $ids );
        }

        /**
         * 多选 / 人员条件。
         */
        protected static function multi_condition( $operator, $value, $key, $post_type ) {
                global $wpdb;
                $index = Notion_WP_Install::table( 'nwp_index' );

                $values = is_array( $value ) ? array_map( 'strval', $value ) : array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );

                switch ( $operator ) {
                        case 'is':
                        case 'has_any':
                                if ( empty( $values ) ) {
                                        return array();
                                }
                                $placeholders = implode( ',', array_fill( 0, count( $values ), '%s' ) );
                                $sql          = "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text IN ($placeholders)";
                                $params       = array_merge( array( $key ), $values );
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, $params ) ) );

                        case 'has_all':
                                // 多选"全部包含"：逐值交集（F-0569）。
                                $result = null;
                                foreach ( $values as $item ) {
                                        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text = %s", $key, $item ) );
                                        $ids = array_map( 'intval', $ids );
                                        $result = null === $result ? $ids : array_intersect( $result, $ids );
                                }
                                return null === $result ? array() : array_values( $result );

                        case 'is_not':
                                $has = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_text = %s", $key, (string) ( is_array( $value ) ? reset( $value ) : $value ) ) );
                                return array_values( array_diff( self::all_with_key( $post_type, $key ), array_map( 'intval', $has ) ) );

                        case 'is_empty':
                                $non_empty = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s", $key ) );
                                return array_values( array_diff( self::all_post_ids( $post_type ), array_map( 'intval', $non_empty ) ) );

                        case 'is_not_empty':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s", $key ) ) );
                }
                return array();
        }

        /**
         * 数字条件（CAST 数值比较，F-0567）。
         */
        protected static function number_condition( $operator, $value, $key, $post_type ) {
                global $wpdb;
                $index = Notion_WP_Install::table( 'nwp_index' );

                $sql_map = array(
                        'eq'   => '=',
                        'neq'  => '!=',
                        'gt'   => '>',
                        'lt'   => '<',
                        'gte'  => '>=',
                        'lte'  => '<=',
                );

                if ( 'is_empty' === $operator ) {
                        $non_empty = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_num IS NOT NULL", $key ) );
                        return array_values( array_diff( self::all_post_ids( $post_type ), array_map( 'intval', $non_empty ) ) );
                }
                if ( 'is_not_empty' === $operator ) {
                        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_num IS NOT NULL", $key ) ) );
                }

                if ( ! isset( $sql_map[ $operator ] ) || ! is_numeric( $value ) ) {
                        return array();
                }

                return array_map(
                        'intval',
                        $wpdb->get_col(
                                $wpdb->prepare(
                                        "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_num {$sql_map[ $operator ]} %f",
                                        $key,
                                        (float) $value
                                )
                        )
                );
        }

        /**
         * 日期条件：绝对 + 相对区间（F-0568 / F-0573）。
         */
        protected static function date_condition( $operator, $value, $key, $post_type, $prop ) {
                global $wpdb;
                $index = Notion_WP_Install::table( 'nwp_index' );

                if ( 'is_empty' === $operator ) {
                        $non_empty = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date IS NOT NULL", $key ) );
                        return array_values( array_diff( self::all_post_ids( $post_type ), array_map( 'intval', $non_empty ) ) );
                }
                if ( 'is_not_empty' === $operator ) {
                        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date IS NOT NULL", $key ) ) );
                }

                // 相对区间 → [start, end]。
                $range = self::relative_range( (string) $value );
                if ( null !== $range ) {
                        // today/this_week 等：is = 区间内。
                        return array_map(
                                'intval',
                                $wpdb->get_col(
                                        $wpdb->prepare(
                                                "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date >= %s AND value_date <= %s",
                                                $key,
                                                $range[0],
                                                $range[1]
                                        )
                                )
                        );
                }

                $date = Notion_WP_Properties::normalize_datetime( (string) $value );
                if ( is_wp_error( $date ) ) {
                        return array();
                }

                switch ( $operator ) {
                        case 'is':
                        case 'on':
                                $end = date( 'Y-m-d H:i:s', strtotime( $date ) + DAY_IN_SECONDS - 1 );
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date >= %s AND value_date <= %s", $key, $date, $end ) ) );
                        case 'before':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date < %s", $key, $date ) ) );
                        case 'after':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date > %s", $key, $date ) ) );
                        case 'on_or_before':
                                $end = date( 'Y-m-d H:i:s', strtotime( $date ) + DAY_IN_SECONDS - 1 );
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date <= %s", $key, $end ) ) );
                        case 'on_or_after':
                                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$index} WHERE property_key = %s AND value_date >= %s", $key, $date ) ) );
                }
                return array();
        }

        /**
         * 关联条件（F-0572：ID 边界匹配，防 LIKE 误伤）。
         */
        protected static function relation_condition( $operator, $value, $key ) {
                $relations = Notion_WP_Install::table( 'nwp_relations' );

                switch ( $operator ) {
                        case 'is_related_to':
                        case 'contains':
                                $rows = Notion_WP_Relations::get_reverse( (int) $value, $key, 5000 );
                                $ids  = array();
                                foreach ( $rows as $row ) {
                                        if ( $row['relation_key'] === $key ) {
                                                $ids[] = (int) $row['from_id'];
                                        }
                                }
                                return $ids;
                        case 'is_empty':
                                global $wpdb;
                                $relations = Notion_WP_Install::table( 'nwp_relations' );
                                $with      = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT from_id FROM {$relations} WHERE relation_key = %s", $key ) ) );
                                return array_values( array_diff( self::all_post_ids( $post_type ), $with ) );
                        case 'is_not_empty':
                                global $wpdb;
                                $relations = Notion_WP_Install::table( 'nwp_relations' );
                                return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT from_id FROM {$relations} WHERE relation_key = %s", $key ) ) );
                }
                return array();
        }

        /**
         * 相对日期区间（站点时区）。
         *
         * @param string $value 相对值（today/this_week/...）。
         * @return array|null [start, end]。
         */
        public static function relative_range( $value ) {
                $today = current_time( 'Y-m-d' );
                $map   = array(
                        'today'        => array( $today . ' 00:00:00', $today . ' 23:59:59' ),
                        'tomorrow'     => array( date( 'Y-m-d 00:00:00', strtotime( $today . ' +1 day' ) ), date( 'Y-m-d 23:59:59', strtotime( $today . ' +1 day' ) ) ),
                        'yesterday'    => array( date( 'Y-m-d 00:00:00', strtotime( $today . ' -1 day' ) ), date( 'Y-m-d 23:59:59', strtotime( $today . ' -1 day' ) ) ),
                        'this_week'    => array( date( 'Y-m-d 00:00:00', strtotime( $today . ' this week' ) ), date( 'Y-m-d 23:59:59', strtotime( $today . ' this week +6 days' ) ) ),
                        'next_week'    => array( date( 'Y-m-d 00:00:00', strtotime( $today . ' next week' ) ), date( 'Y-m-d 23:59:59', strtotime( $today . ' next week +6 days' ) ) ),
                        'this_month'   => array( date( 'Y-m-01 00:00:00', strtotime( $today ) ), date( 'Y-m-t 23:59:59', strtotime( $today ) ) ),
                        'next_month'   => array( date( 'Y-m-01 00:00:00', strtotime( $today . ' first day of next month' ) ), date( 'Y-m-t 23:59:59', strtotime( $today . ' first day of next month' ) ) ),
                        'past_7_days'  => array( date( 'Y-m-d 00:00:00', strtotime( $today . ' -6 days' ) ), $today . ' 23:59:59' ),
                        'past_30_days' => array( date( 'Y-m-d 00:00:00', strtotime( $today . ' -29 days' ) ), $today . ' 23:59:59' ),
                        'next_7_days'  => array( $today . ' 00:00:00', date( 'Y-m-d 23:59:59', strtotime( $today . ' +6 days' ) ) ),
                        'next_30_days' => array( $today . ' 00:00:00', date( 'Y-m-d 23:59:59', strtotime( $today . ' +29 days' ) ) ),
                );
                return isset( $map[ $value ] ) ? $map[ $value ] : null;
        }

        /**
         * 搜索：标题 + 内容 + 可搜属性（F-0287 / F-0544）。
         */
        protected static function search_ids( $search, $post_type, $registry ) {
                global $wpdb;

                // 拼音展开：'xm' / 'xiangmu' 命中 '项目'（__py: 索引行，F-0600）。
                $terms = Notion_WP_Pinyin::search_terms( $search );
                $likes = array();
                foreach ( $terms as $term ) {
                        $likes[] = '%' . $wpdb->esc_like( $term ) . '%';
                }
                if ( empty( $likes ) ) {
                        $likes[] = '%' . $wpdb->esc_like( (string) $search ) . '%';
                }

                $ids = array();

                // 标题 + 正文（首个词即可；多词在调用方以 AND 组合过滤）。
                $title_ids = $wpdb->get_col(
                        $wpdb->prepare(
                                "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND (post_title LIKE %s OR post_content LIKE %s)",
                                $post_type,
                                $likes[0],
                                $likes[0]
                        )
                );
                $ids = array_map( 'intval', (array) $title_ids );

                // 可搜属性（文本类 + 拼音行都在索引里，全局 LIKE 一次命中）。
                $index = Notion_WP_Install::table( 'nwp_index' );
                $sql = "SELECT DISTINCT post_id FROM {$index} WHERE value_text LIKE " . implode( ' OR value_text LIKE ', array_fill( 0, count( $likes ), '%s' ) );
                $meta_ids = $wpdb->get_col( $wpdb->prepare( $sql, $likes ) );
                $ids      = array_unique( array_merge( $ids, array_map( 'intval', (array) $meta_ids ) ) );

                return array_values( array_filter( $ids ) );
        }

        /**
         * 索引表属性排序（ID 兜底保证稳定，F-0599）。
         *
         * @param int[]|null $id_set    已筛集合。
         * @param string     $post_type 类型。
         * @param string     $key       属性 key。
         * @param array      $prop      属性定义。
         * @param string     $dir       ASC|DESC。
         * @param array      $statuses  状态。
         * @return int[] 有序 ID（含无值行，排在末尾）。
         */
        protected static function sorted_ids_by_property( $id_set, $post_type, $key, $prop, $dir, $statuses ) {
                global $wpdb;
                $index = Notion_WP_Install::table( 'nwp_index' );

                $column = 'value_text';
                switch ( $prop['type'] ) {
                        case 'number':
                        case 'formula':
                        case 'rollup':
                                $column = 'value_num';
                                break;
                        case 'date':
                        case 'created_time':
                        case 'last_edited_time':
                                $column = 'value_date';
                                break;
                        case 'checkbox':
                                $column = 'value_bool';
                                break;
                }

                // select/status 按选项顺序（F-0584）。
                $option_rank = array();
                if ( in_array( $prop['type'], array( 'select', 'status' ), true ) ) {
                        foreach ( (array) $prop['options'] as $rank => $option ) {
                                $option_rank[ $option['value'] ] = $rank;
                        }
                }

                $rows = $wpdb->get_results(
                        $wpdb->prepare(
                                "SELECT post_id, value_text, value_num, value_date, value_bool FROM {$index} WHERE property_key = %s",
                                $key
                        ),
                        ARRAY_A
                );

                $by_post = array();
                foreach ( (array) $rows as $row ) {
                        $post_id = (int) $row['post_id'];
                        if ( 'value_text' === $column && isset( $option_rank[ $row['value_text'] ] ) ) {
                                $by_post[ $post_id ] = $option_rank[ $row['value_text'] ];
                        } else {
                                $by_post[ $post_id ] = $row[ $column ];
                        }
                }

                $all = null === $id_set ? self::all_post_ids( $post_type, $statuses ) : $id_set;

                $with_value    = array();
                $without_value = array();
                foreach ( $all as $post_id ) {
                        if ( array_key_exists( $post_id, $by_post ) ) {
                                $with_value[ $post_id ] = $by_post[ $post_id ];
                        } else {
                                $without_value[] = $post_id; // 空值统一排末尾（F-0580 边界统一）。
                        }
                }

                uasort(
                        $with_value,
                        static function ( $a, $b ) {
                                if ( is_numeric( $a ) && is_numeric( $b ) ) {
                                        return $a <=> $b;
                                }
                                return strcmp( (string) $a, (string) $b );
                        }
                );
                if ( 'DESC' === $dir ) {
                        $with_value = array_reverse( $with_value, true );
                }

                $sorted = array_keys( $with_value );
                foreach ( $without_value as $post_id ) {
                        $sorted[] = $post_id;
                }
                return array_map( 'intval', $sorted );
        }

        /**
         * 全部行 ID（限定状态）。
         */
        public static function all_post_ids( $post_type, $statuses = array( 'publish' ) ) {
                $cache_key = 'nwp_ids_' . md5( $post_type . '|' . implode( ',', (array) $statuses ) );
                $cached    = wp_cache_get( $cache_key, 'notion-wp' );
                if ( is_array( $cached ) ) {
                        return $cached;
                }
                $ids = get_posts(
                        array(
                                'post_type'      => $post_type,
                                'post_status'    => $statuses,
                                'posts_per_page' => -1,
                                'fields'         => 'ids',
                                'no_found_rows'  => true,
                        )
                );
                $ids = array_map( 'intval', (array) $ids );
                wp_cache_set( $cache_key, $ids, 'notion-wp', 60 );
                return $ids;
        }

        /**
         * 拥有某属性索引行的 ID。
         */
        protected static function all_with_key( $post_type, $key ) {
                return self::all_post_ids( $post_type, array( 'publish', 'private', 'draft', 'pending', 'future', 'nwp_archived' ) );
        }

        /**
         * 表尾计算（F-0327 / F-0591：基于筛选后结果）。
         *
         * @param array  $ids        行 ID 集合。
         * @param string $key        属性 key。
         * @param array  $prop       属性。
         * @param string $aggregate 聚合方式。
         * @return string
         */
        public static function calculate( $ids, $key, $prop, $aggregate ) {
                global $wpdb;
                $index = Notion_WP_Install::table( 'nwp_index' );

                if ( empty( $ids ) ) {
                        return '—';
                }

                if ( 'count' === $aggregate ) {
                        return (string) count( $ids );
                }

                if ( 'empty' === $aggregate || 'not_empty' === $aggregate ) {
                        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
                        $sql          = "SELECT COUNT(DISTINCT post_id) FROM {$index} WHERE property_key = %s AND post_id IN ($placeholders)";
                        $with_value   = (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( $key ), $ids ) ) );
                        return 'empty' === $aggregate ? (string) ( count( $ids ) - $with_value ) : (string) $with_value;
                }

                if ( 'checked' === $aggregate && 'checkbox' === $prop['type'] ) {
                        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
                        $sql          = "SELECT COUNT(DISTINCT post_id) FROM {$index} WHERE property_key = %s AND value_bool = 1 AND post_id IN ($placeholders)";
                        return (string) (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( array( $key ), $ids ) ) );
                }

                $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
                $sql          = "SELECT value_num FROM {$index} WHERE property_key = %s AND value_num IS NOT NULL AND post_id IN ($placeholders)";
                $nums         = array_map( 'floatval', (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $key ), $ids ) ) ) );

                if ( empty( $nums ) ) {
                        return '—';
                }
                switch ( $aggregate ) {
                        case 'sum':
                                return number_format_i18n( array_sum( $nums ), 2 );
                        case 'average':
                                return number_format_i18n( array_sum( $nums ) / count( $nums ), 2 );
                        case 'min':
                                return number_format_i18n( min( $nums ), 2 );
                        case 'max':
                                return number_format_i18n( max( $nums ), 2 );
                        case 'unique':
                                return (string) count( array_unique( $nums ) );
                }
                return '—';
        }

        /**
         * 分组：把行按属性分组（看板/分组表格用，F-0585）。
         *
         * @param array  $posts    行对象列表。
         * @param array  $prop     分组属性。
         * @param string $fallback_key 无值组 key。
         * @return array<string, array> 组 key => {label, color, posts[]}。
         */
        public static function group_posts( $posts, $prop, $fallback_key = '__empty' ) {
                $groups = array();

                // 预置全部选项组（含空组，F-0346）。
                if ( in_array( $prop['type'], array( 'select', 'status' ), true ) ) {
                        foreach ( (array) $prop['options'] as $option ) {
                                $groups[ $option['value'] ] = array(
                                        'label' => $option['label'],
                                        'color' => $option['color'],
                                        'posts' => array(),
                                );
                        }
                } elseif ( 'person' === $prop['type'] ) {
                        $groups[ $fallback_key ] = array( 'label' => __( '未分配', 'notion-wp' ), 'color' => 'gray', 'posts' => array() );
                } elseif ( 'checkbox' === $prop['type'] ) {
                        $groups['checked']   = array( 'label' => __( '已勾选', 'notion-wp' ), 'color' => 'green', 'posts' => array() );
                        $groups['unchecked'] = array( 'label' => __( '未勾选', 'notion-wp' ), 'color' => 'gray', 'posts' => array() );
                } else {
                        $groups[ $fallback_key ] = array( 'label' => __( '其他', 'notion-wp' ), 'color' => 'gray', 'posts' => array() );
                }

                if ( ! isset( $groups[ $fallback_key ] ) ) {
                        $groups[ $fallback_key ] = array( 'label' => __( '未设置', 'notion-wp' ), 'color' => 'gray', 'posts' => array() );
                }

                foreach ( $posts as $post ) {
                        $value = Notion_WP_Properties::get_value( $post->ID, $prop );

                        switch ( $prop['type'] ) {
                                case 'select':
                                case 'status':
                                        $bucket = ( is_string( $value ) && '' !== $value ) ? $value : $fallback_key;
                                        break;
                                case 'person':
                                        $bucket = ( is_array( $value ) && ! empty( $value ) ) ? 'user_' . (int) $value[0] : $fallback_key;
                                        if ( 0 === strpos( $bucket, 'user_' ) && ! isset( $groups[ $bucket ] ) ) {
                                                $user = get_userdata( (int) $value[0] );
                                                $groups[ $bucket ] = array(
                                                        'label' => $user ? $user->display_name : __( '已删除用户', 'notion-wp' ),
                                                        'color' => 'blue',
                                                        'posts' => array(),
                                                );
                                        }
                                        break;
                                case 'checkbox':
                                        $bucket = $value ? 'checked' : 'unchecked';
                                        break;
                                case 'date':
                                        $bucket = ( is_array( $value ) && ! empty( $value['start'] ) ) ? substr( $value['start'], 0, 7 ) : $fallback_key;
                                        if ( 1 === preg_match( '/^\d{4}-\d{2}$/', $bucket ) && ! isset( $groups[ $bucket ] ) ) {
                                                $groups[ $bucket ] = array( 'label' => $bucket, 'color' => 'teal', 'posts' => array() );
                                        }
                                        break;
                                default:
                                        $bucket = $fallback_key;
                        }

                        if ( ! isset( $groups[ $bucket ] ) ) {
                                $bucket = $fallback_key;
                        }
                        $groups[ $bucket ]['posts'][] = $post;
                }

                return $groups;
        }
}
