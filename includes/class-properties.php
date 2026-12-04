<?php
/**
 * 属性注册表：类型系统、校验、格式化、REST 暴露（文档 §4.2 / §I）。
 *
 * 每个属性声明 key/label/type/options/default/required/filterable/sortable/
 * show_in_rest，label 与 key 分离（F-0538：只改 label 不动历史数据）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Properties {

        /**
         * 受支持的属性类型（文档 §4.2 注释清单）。
         *
         * @return array<string, array> 类型 => 元信息（icon/label/存储位置）。
         */
        public static function types() {
                return array(
                        'title'            => array( 'label' => __( '标题', 'notion-wp' ), 'storage' => 'post_title', 'virtual' => true ),
                        'text'             => array( 'label' => __( '文本', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'number'           => array( 'label' => __( '数字', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'select'           => array( 'label' => __( '单选', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'multi_select'     => array( 'label' => __( '多选', 'notion-wp' ), 'storage' => 'meta', 'sortable' => false, 'filterable' => true ),
                        'status'           => array( 'label' => __( '状态', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'date'             => array( 'label' => __( '日期', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'person'           => array( 'label' => __( '人员', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'files'            => array( 'label' => __( '文件', 'notion-wp' ), 'storage' => 'meta', 'sortable' => false, 'filterable' => false ),
                        'checkbox'         => array( 'label' => __( '复选框', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'url'              => array( 'label' => __( '链接', 'notion-wp' ), 'storage' => 'meta', 'sortable' => false, 'filterable' => true ),
                        'email'            => array( 'label' => __( '邮箱', 'notion-wp' ), 'storage' => 'meta', 'sortable' => false, 'filterable' => true ),
                        'phone'            => array( 'label' => __( '电话', 'notion-wp' ), 'storage' => 'meta', 'sortable' => false, 'filterable' => true ),
                        'formula'          => array( 'label' => __( '公式', 'notion-wp' ), 'storage' => 'computed', 'sortable' => true, 'filterable' => false ),
                        'relation'         => array( 'label' => __( '关联', 'notion-wp' ), 'storage' => 'relation_table', 'sortable' => false, 'filterable' => true ),
                        'rollup'           => array( 'label' => __( '汇总', 'notion-wp' ), 'storage' => 'computed', 'sortable' => true, 'filterable' => false ),
                        'created_time'     => array( 'label' => __( '创建时间', 'notion-wp' ), 'storage' => 'post_date', 'virtual' => true ),
                        'created_by'       => array( 'label' => __( '创建人', 'notion-wp' ), 'storage' => 'post_author', 'virtual' => true ),
                        'last_edited_time' => array( 'label' => __( '最后编辑时间', 'notion-wp' ), 'storage' => 'post_modified', 'virtual' => true ),
                        'last_edited_by'   => array( 'label' => __( '最后编辑人', 'notion-wp' ), 'storage' => 'meta', 'virtual' => true ),
                        'unique_id'        => array( 'label' => __( '唯一 ID', 'notion-wp' ), 'storage' => 'meta', 'sortable' => true, 'filterable' => true ),
                        'location'         => array( 'label' => __( '地点', 'notion-wp' ), 'storage' => 'meta', 'sortable' => false, 'filterable' => true ),
                        'button'           => array( 'label' => __( '按钮', 'notion-wp' ), 'storage' => 'virtual', 'virtual' => true ),
                );
        }

        /**
         * 受控色板（F-0066 / F-0524：颜色不能是唯一语义）。
         */
        const COLORS = array( 'gray', 'blue', 'green', 'yellow', 'red', 'purple', 'pink', 'orange', 'teal', 'brown' );

        /**
         * 挂载钩子。
         */
        public function register() {
                add_action( 'init', array( $this, 'register_meta' ), 20 );
        }

        /**
         * 读取数据库的属性注册表（键为属性 key）。
         *
         * @param int $database_id 容器页 ID。
         * @return array<string, array>
         */
        public static function registry( $database_id ) {
                $database_id = (int) $database_id;
                $cache_key   = 'nwp_registry_' . $database_id;
                $cached      = wp_cache_get( $cache_key, 'notion-wp' );
                if ( is_array( $cached ) ) {
                        return $cached;
                }

                $raw      = get_post_meta( $database_id, '_nwp_properties', true );
                $registry = $raw ? json_decode( $raw, true ) : array();
                if ( ! is_array( $registry ) ) {
                        $registry = array();
                }

                // 始终有 title 属性（F-0494：标题映射核心字段，不存 meta）。
                if ( ! isset( $registry['title'] ) ) {
                        $title = array(
                                'key'      => 'title',
                                'label'    => __( '标题', 'notion-wp' ),
                                'type'     => 'title',
                                'required' => true,
                                'sortable' => true,
                        );
                        $registry = array( 'title' => $title ) + $registry;
                }

                wp_cache_set( $cache_key, $registry, 'notion-wp', Notion_WP_Plugin::get_setting( 'cache_ttl', 300 ) );
                return $registry;
        }

        /**
         * 全站所有属性 key（用于全局唯一约束，文档 §6.7）。
         *
         * @return array<string, int> key => database_id。
         */
        public static function global_key_map() {
                $map    = array();
                $posts  = get_posts(
                        array(
                                'post_type'      => 'nwp_database',
                                'post_status'    => 'any',
                                'posts_per_page' => -1,
                                'fields'         => 'ids',
                        )
                );
                foreach ( $posts as $id ) {
                        foreach ( self::registry( $id ) as $key => $prop ) {
                                if ( 'title' !== $key ) {
                                        $map[ $key ] = (int) $id;
                                }
                        }
                }
                return $map;
        }

        /**
         * 中文属性名 → 语义英文 key 字典（与文档 §8.2 示例一致：
         * 状态→nwp_status、负责人→nwp_owner、截止日期→nwp_due）。
         *
         * @return array<string, string>
         */
        public static function key_dictionary() {
                $dict = array(
                        // 人员 / 组织。
                        '负责人'   => 'owner',
                        '指派给'   => 'assignee',
                        '审核人'   => 'reviewer',
                        '参会人'   => 'attendees',
                        '创建人'   => 'author',
                        '作者'     => 'author',
                        '联系人'   => 'contact',
                        '成员'     => 'member',
                        '客户'     => 'client',
                        '公司'     => 'company',
                        '部门'     => 'department',
                        '使用人'   => 'holder',
                        // 日期。
                        '截止日期' => 'due',
                        '开始日期' => 'start',
                        '结束日期' => 'end',
                        '发布日期' => 'publish_date',
                        '发布时间' => 'publish_date',
                        '最近跟进' => 'last_touch',
                        '读完日期' => 'finished_date',
                        '购买日期' => 'purchased_date',
                        '合同到期' => 'expires',
                        '保修到期' => 'warranty_until',
                        '下次面试时间' => 'next_interview',
                        '日期'     => 'date',
                        '开始'     => 'start',
                        '结束'     => 'end',
                        '截止'     => 'due',
                        // 状态 / 分类。
                        '状态'     => 'status',
                        '阶段'     => 'stage',
                        '优先级'   => 'priority',
                        '平台'     => 'platform',
                        '类型'     => 'type',
                        '分类'     => 'category',
                        '来源'     => 'source',
                        '目标版本' => 'target_version',
                        '严重级别' => 'severity',
                        '行业'     => 'industry',
                        '票种'     => 'ticket_type',
                        '语言'     => 'language',
                        '季度'     => 'quarter',
                        // 数字。
                        '进度'     => 'progress',
                        '评分'     => 'rating',
                        '价格'     => 'price',
                        '金额'     => 'amount',
                        '数量'     => 'quantity',
                        '时长'     => 'duration',
                        '投票数'   => 'votes',
                        '工时'     => 'hours',
                        '信心指数' => 'confidence',
                        '规模'     => 'scale',
                        // 文本 / 其他。
                        '备注'     => 'note',
                        '描述'     => 'description',
                        '摘要'     => 'summary',
                        '地址'     => 'address',
                        '位置'     => 'place',
                        '标签'     => 'tags',
                        '作者名'   => 'book_author',
                        '书名'     => 'book_title',
                        '编号'     => 'code',
                        '名称'     => 'name',
                        '标题'     => 'name',
                        '里程碑'   => 'milestone',
                        '议程'     => 'agenda',
                        '决议'     => 'decision',
                        '行动项'   => 'action_items',
                        '目标'     => 'goal',
                        '关联任务' => 'linked_tasks',
                        '关联素材' => 'linked_assets',
                        '关联笔记' => 'linked_notes',
                        '相关页面' => 'related_pages',
                        '合同附件' => 'contract_files',
                        '简历附件' => 'resume_files',
                        '附件'     => 'files',
                        '文件'     => 'files',
                        '封面'     => 'cover',
                        '图集'     => 'gallery',
                        '链接'     => 'url',
                        '网址'     => 'url',
                        '邮箱'     => 'email',
                        '邮件'     => 'email',
                        '电话'     => 'phone',
                        '手机'     => 'phone',
                        '外链'     => 'external_url',
                        '环境'     => 'environment',
                        '复现步骤' => 'steps',
                );
                return apply_filters( 'nwp_property_key_dictionary', $dict );
        }

        /**
         * 由属性显示名生成英文 key：先查字典，再 sanitize_title，最后 nwp_prop_N。
         *
         * @param string $label 属性名。
         * @return string 不带 nwp_ 前缀的短 key。
         */
        public static function key_from_label( $label ) {
                $label = trim( (string) $label );

                // 1) 字典全词匹配。
                $dict = self::key_dictionary();
                if ( isset( $dict[ $label ] ) ) {
                        return $dict[ $label ];
                }

                // 2) 字典子串匹配（长词优先：截止日期 → due 而不是 date）。
                $keys = array_keys( $dict );
                usort( $keys, static function ( $a, $b ) {
                        return mb_strlen( $b ) - mb_strlen( $a );
                } );
                foreach ( $keys as $word ) {
                        if ( '' !== $word && false !== mb_strpos( $label, $word ) ) {
                                return $dict[ $word ];
                        }
                }

                // 3) 英文名直接转 slug（sanitize_title 对中文返回百分号编码，需排除）。
                $slug = sanitize_title( $label );
                if ( '' !== $slug && false === strpos( $slug, '%' ) ) {
                        return $slug;
                }

                // 4) 兜底：语义安全的递增编号。
                static $counter = 0;
                ++$counter;
                return 'prop_' . $counter;
        }

        /**
         * 规范化属性定义数组（向导 / REST 新建库用）。
         *
         * @param array  $properties 原始定义（可能是 keyless 列表或带 key 映射）。
         * @param string $post_type  绑定的内容类型（生成默认 key 时避免与 CPT 保留冲突）。
         * @return array<string, array>
         */
        public static function normalize_registry( $properties, $post_type = '' ) {
                $types   = self::types();
                $clean   = array();
                $used    = array();

                // 允许列表或映射两种输入。
                if ( isset( $properties['key'] ) ) {
                        $properties = array( $properties );
                }
                $is_list = isset( $properties[0] );
                $items   = array();
                if ( $is_list ) {
                        $items = array_values( $properties );
                } else {
                        foreach ( $properties as $key => $item ) {
                                if ( is_array( $item ) ) {
                                        $item['key'] = $key;
                                        $items[]     = $item;
                                }
                        }
                }

                // title 永远第一位。
                $clean['title'] = array(
                        'key'      => 'title',
                        'label'    => __( '标题', 'notion-wp' ),
                        'type'     => 'title',
                        'required' => true,
                        'sortable' => true,
                );
                $used[] = 'title';

                $global_map = self::global_key_map();

                foreach ( $items as $item ) {
                        if ( ! is_array( $item ) || empty( $item['type'] ) ) {
                                continue;
                        }
                        $type = (string) $item['type'];
                        if ( 'title' === $type || ! isset( $types[ $type ] ) ) {
                                continue; // 未知类型忽略。
                        }

                        $label = isset( $item['label'] ) && '' !== trim( (string) $item['label'] )
                                ? trim( (string) $item['label'] )
                                : $types[ $type ]['label'];

                        // key 规则：nwp_{slug}；缺失则由 label 生成（F-0538；中文经语义字典转英文）。
                        $key = isset( $item['key'] ) && '' !== trim( (string) $item['key'] )
                                ? sanitize_key( trim( (string) $item['key'] ) )
                                : self::key_from_label( $label );
                        if ( '' === $key ) {
                                $key = 'nwp_prop';
                        }
                        if ( 0 !== strpos( $key, 'nwp_' ) ) {
                                $key = 'nwp_' . $key;
                        }

                        // 全局唯一：冲突加 _2、_3（文档 §6.7）。
                        $base = $key;
                        $i    = 2;
                        while ( in_array( $key, $used, true ) || isset( $global_map[ $key ] ) ) {
                                $key = $base . '_' . $i;
                                ++$i;
                        }
                        $used[] = $key;

                        $prop = array(
                                'key'           => $key,
                                'label'         => $label,
                                'type'          => $type,
                                'required'      => ! empty( $item['required'] ),
                                'filterable'    => isset( $item['filterable'] ) ? (bool) $item['filterable'] : (bool) $types[ $type ]['filterable'],
                                'sortable'      => isset( $item['sortable'] ) ? (bool) $item['sortable'] : (bool) $types[ $type ]['sortable'],
                                'show_in_rest'  => isset( $item['show_in_rest'] ) ? (bool) $item['show_in_rest'] : true,
                                'default'       => isset( $item['default'] ) ? $item['default'] : '',
                                'description'   => isset( $item['description'] ) ? sanitize_text_field( (string) $item['description'] ) : '',
                                'cap'           => isset( $item['cap'] ) ? sanitize_key( (string) $item['cap'] ) : '', // 字段级权限（F-0541）。
                        );

                        // 类型专属设置。
                        switch ( $type ) {
                                case 'select':
                                case 'multi_select':
                                case 'status':
                                        $prop['options'] = self::normalize_options( isset( $item['options'] ) ? $item['options'] : array(), $type );
                                        break;
                                case 'number':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array(
                                                        'format'   => 'plain',   // plain|comma|percent|currency|progress。
                                                        'currency' => 'CNY',
                                                        'unit'     => '',
                                                        'min'      => '',
                                                        'max'      => '',
                                                        'precision' => 2,
                                                )
                                        );
                                        break;
                                case 'formula':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array( 'expression' => '', 'result_type' => 'text' ) // text|number|date|checkbox。
                                        );
                                        break;
                                case 'relation':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array(
                                                        'target_post_type'   => '',
                                                        'target_database_id' => 0,
                                                        'bidirectional'      => true, // F-0652 双向。
                                                        'max_items'          => 0,    // 0 = 不限（F-0654）。
                                                        'is_dependency'      => false, // 时间轴：标记为"前置任务"（甘特箭头）。
                                                )
                                        );
                                        break;
                                case 'date':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array(
                                                        'repeat' => '',   // ''|daily|weekly|monthly|yearly（F-0381 简化 RRULE）。
                                                        'until' => '',    // 结束日期 Y-m-d（空 = 无限）。
                                                )
                                        );
                                        break;
                                case 'rollup':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array(
                                                        'relation_key' => '',   // 依赖的关联属性 key。
                                                        'target_key'   => '',   // 目标属性 key。
                                                        'aggregate'    => 'count', // count|sum|average|min|max|unique|show_original|percent_checked|date_range|earliest|latest。
                                                )
                                        );
                                        break;
                                case 'unique_id':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array( 'prefix' => '' )
                                        );
                                        break;
                                case 'location':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array( 'defaultZoom' => 13 )
                                        );
                                        break;
                                case 'button':
                                        $prop['settings'] = wp_parse_args(
                                                isset( $item['settings'] ) ? $item['settings'] : array(),
                                                array(
                                                        'buttonLabel' => '',            // 按钮文字（空 = 属性名）。
                                                        'buttonIcon'  => '⚡',
                                                        'action'      => 'set_property', // set_property|open_url。
                                                        'targetKey'   => '',            // set_property：目标属性。
                                                        'targetValue' => '',            // set_property：目标值。
                                                        'url'         => '',            // open_url：地址。
                                                        'confirm'     => true,          // 点击前确认。
                                                )
                                        );
                                        break;
                        }

                        $clean[ $key ] = $prop;
                }

                return $clean;
        }

        /**
         * 规范化选项列表（select/multi_select/status）。
         *
         * @param array  $options 原始选项。
         * @param string $type    属性类型。
         * @return array[]
         */
        public static function normalize_options( $options, $type = 'select' ) {
                $clean     = array();
                $used_vals = array();
                $default_groups = array(
                        'status' => array(
                                __( '待办', 'notion-wp' )    => 'todo',
                                __( '进行中', 'notion-wp' )  => 'doing',
                                __( '已完成', 'notion-wp' )  => 'done',
                        ),
                );

                foreach ( (array) $options as $index => $option ) {
                        if ( is_string( $option ) ) {
                                $option = array( 'label' => $option );
                        }
                        if ( ! is_array( $option ) ) {
                                continue;
                        }
                        $label = isset( $option['label'] ) ? trim( (string) $option['label'] ) : '';
                        if ( '' === $label ) {
                                continue;
                        }
                        $value = isset( $option['value'] ) && '' !== (string) $option['value'] ? sanitize_key( (string) $option['value'] ) : sanitize_key( $label );
                        if ( '' === $value ) {
                                $value = 'opt' . $index;
                        }
                        $base = $value;
                        $i    = 2;
                        while ( in_array( $value, $used_vals, true ) ) {
                                $value = $base . '_' . $i;
                                ++$i;
                        }
                        $used_vals[] = $value;

                        $color = isset( $option['color'] ) ? sanitize_key( (string) $option['color'] ) : '';
                        if ( ! in_array( $color, self::COLORS, true ) ) {
                                $color = self::COLORS[ array_search( $value, $used_vals, true ) % count( self::COLORS ) ];
                        }

                        $clean_option = array(
                                'value' => $value,
                                'label' => $label,
                                'color' => $color,
                        );

                        if ( 'status' === $type ) {
                                $group = isset( $option['group'] ) ? sanitize_key( (string) $option['group'] ) : '';
                                if ( ! in_array( $group, array( 'todo', 'doing', 'done' ), true ) ) {
                                        // 按语义映射到三组（F-0500）。
                                        $group = 'todo';
                                        if ( isset( $default_groups['status'][ $label ] ) ) {
                                                $group = $default_groups['status'][ $label ];
                                        }
                                }
                                $clean_option['group'] = $group;
                        }

                        $clean[] = $clean_option;
                }

                return $clean;
        }

        /**
         * 为全部受管类型注册 post meta（文档 §4.2 示例）。
         */
        public function register_meta() {
                $post_types = array_keys( Notion_WP_Post_Types::managed_post_types() );

                // 绑定到 post/page 的数据库也要注册。
                $bound = get_posts(
                        array(
                                'post_type'      => 'nwp_database',
                                'post_status'    => 'any',
                                'posts_per_page' => -1,
                                'fields'         => 'ids',
                        )
                );
                foreach ( $bound as $database_id ) {
                        $post_type = Notion_WP_Post_Types::database_post_type( $database_id );
                        if ( $post_type && ! in_array( $post_type, $post_types, true ) && post_type_exists( $post_type ) ) {
                                $post_types[] = $post_type;
                        }
                }

                foreach ( array_unique( $post_types ) as $post_type ) {
                        // 通用元数据。
                        register_post_meta(
                                $post_type,
                                '_nwp_visible_users',
                                array(
                                        'type'         => 'string',
                                        'single'       => true,
                                        'show_in_rest' => false,
                                        'auth_callback' => array( 'Notion_WP_Permissions', 'meta_auth_can_edit' ),
                                )
                        );
                        register_post_meta(
                                $post_type,
                                '_nwp_visible_roles',
                                array(
                                        'type'          => 'string',
                                        'single'        => true,
                                        'show_in_rest'  => false,
                                        'auth_callback' => array( 'Notion_WP_Permissions', 'meta_auth_can_edit' ),
                                )
                        );
                        register_post_meta(
                                $post_type,
                                '_nwp_icon',
                                array(
                                        'type'          => 'string',
                                        'single'        => true,
                                        'show_in_rest'  => true,
                                        'auth_callback' => array( 'Notion_WP_Permissions', 'meta_auth_can_edit' ),
                                        'sanitize_callback' => 'sanitize_text_field',
                                )
                        );

                        foreach ( $this->meta_properties_for( $post_type ) as $prop ) {
                                register_post_meta(
                                        $post_type,
                                        $prop['key'],
                                        array(
                                                'type'              => self::meta_type( $prop['type'] ),
                                                'single'            => true,
                                                'default'           => self::meta_default( $prop ),
                                                'show_in_rest'      => ! empty( $prop['show_in_rest'] ),
                                                'sanitize_callback' => static function ( $value ) use ( $prop ) {
                                                        return Notion_WP_Properties::sanitize( $prop, $value );
                                                },
                                                'auth_callback'     => array( 'Notion_WP_Permissions', 'meta_auth_property' ),
                                        )
                                );
                        }
                }
        }

        /**
         * 某内容类型的全部 meta 型属性。
         *
         * @param string $post_type 类型。
         * @return array[]
         */
        protected function meta_properties_for( $post_type ) {
                $props      = array();
                $seen_db    = array();
                $databases  = get_posts(
                        array(
                                'post_type'      => 'nwp_database',
                                'post_status'    => 'any',
                                'posts_per_page' => -1,
                                'fields'         => 'ids',
                                'meta_key'       => '_nwp_post_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                                'meta_value'     => $post_type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                        )
                );

                foreach ( $databases as $database_id ) {
                        if ( isset( $seen_db[ $database_id ] ) ) {
                                continue;
                        }
                        $seen_db[ $database_id ] = true;
                        foreach ( self::registry( $database_id ) as $key => $prop ) {
                                $meta_types = array( 'text', 'number', 'select', 'multi_select', 'status', 'date', 'person', 'files', 'checkbox', 'url', 'email', 'phone', 'unique_id', 'last_edited_by' );
                                if ( in_array( $prop['type'], $meta_types, true ) ) {
                                        $props[ $key ] = $prop;
                                }
                        }
                }
                return $props;
        }

        /**
         * 属性类型 → register_post_meta 类型。
         */
        protected static function meta_type( $type ) {
                switch ( $type ) {
                        case 'number':
                        case 'checkbox':
                                return 'number' === $type ? 'string' : 'string';
                        default:
                                return 'string';
                }
        }

        /**
         * meta 默认值。
         */
        protected static function meta_default( $prop ) {
                switch ( $prop['type'] ) {
                        case 'checkbox':
                                return '0';
                        default:
                                return is_string( $prop['default'] ) ? $prop['default'] : '';
                }
        }

        /* ---------------------------------------------------------------------
         * 读写值
         * ------------------------------------------------------------------ */

        /**
         * 读取一行某属性的原始值（服务端视角，含虚拟字段）。
         *
         * @param int   $post_id 行 ID。
         * @param array $prop    属性定义。
         * @return mixed
         */
        public static function get_value( $post_id, $prop ) {
                $post = get_post( $post_id );
                if ( ! $post ) {
                        return null;
                }

                switch ( $prop['type'] ) {
                        case 'title':
                                return $post->post_title;
                        case 'created_time':
                                return $post->post_date;
                        case 'created_by':
                                return (int) $post->post_author;
                        case 'last_edited_time':
                                return $post->post_modified;
                        case 'last_edited_by':
                                $uid = (int) get_post_meta( $post_id, '_nwp_last_editor', true );
                                return $uid ?: (int) $post->post_author;
                        case 'person':
                                $raw = get_post_meta( $post_id, $prop['key'], true );
                                $ids = $raw ? json_decode( $raw, true ) : array();
                                return is_array( $ids ) ? array_map( 'intval', array_filter( $ids, 'is_numeric' ) ) : array();
                        case 'files':
                                $raw = get_post_meta( $post_id, $prop['key'], true );
                                $ids = $raw ? json_decode( $raw, true ) : array();
                                return is_array( $ids ) ? array_map( 'intval', array_filter( $ids, 'is_numeric' ) ) : array();
                        case 'multi_select':
                                $raw = get_post_meta( $post_id, $prop['key'], true );
                                $val = $raw ? json_decode( $raw, true ) : array();
                                return is_array( $val ) ? $val : array();
                        case 'checkbox':
                                return '1' === get_post_meta( $post_id, $prop['key'], true ) ? true : false;
                        case 'number':
                                $raw = get_post_meta( $post_id, $prop['key'], true );
                                return ( '' === $raw || null === $raw ) ? null : (float) $raw;
                        case 'date':
                                $start = get_post_meta( $post_id, $prop['key'], true );
                                if ( ! $start ) {
                                        return null;
                                }
                                return array(
                                        'start'    => $start,
                                        'end'      => get_post_meta( $post_id, $prop['key'] . '_end', true ) ?: null,
                                        'has_time' => (bool) get_post_meta( $post_id, $prop['key'] . '_has_time', true ),
                                        'repeat'   => get_post_meta( $post_id, $prop['key'] . '_repeat', true ) ?: '',
                                        'until'    => get_post_meta( $post_id, $prop['key'] . '_until', true ) ?: '',
                                );
                        case 'relation':
                                return Notion_WP_Relations::get_related( $post_id, $prop['key'] );
                        case 'formula':
                        case 'rollup':
                                $cached = get_post_meta( $post_id, '_nwp_computed_' . $prop['key'], true );
                                return '' !== $cached ? json_decode( $cached, true ) : null;
                        case 'unique_id':
                                return get_post_meta( $post_id, $prop['key'], true );
                        case 'location':
                                $raw = get_post_meta( $post_id, $prop['key'], true );
                                $data = $raw ? json_decode( $raw, true ) : null;
                                if ( ! is_array( $data ) ) {
                                        return null;
                                }
                                return array(
                                        'address' => isset( $data['address'] ) ? (string) $data['address'] : '',
                                        'lat'     => isset( $data['lat'] ) && is_numeric( $data['lat'] ) ? (float) $data['lat'] : null,
                                        'lng'     => isset( $data['lng'] ) && is_numeric( $data['lng'] ) ? (float) $data['lng'] : null,
                                );
                        case 'button':
                                return null; // 虚拟属性：按钮不存值，点击动作走 REST。
                        default:
                                return get_post_meta( $post_id, $prop['key'], true );
                }
        }

        /**
         * 写入一行某属性（含类型副作用：关联表、索引、计数器）。
         *
         * @param int   $post_id 行 ID。
         * @param array $prop    属性定义。
         * @param mixed $value   新值（null 表示清空，F-0865）。
         * @return true|WP_Error
         */
        public static function update_value( $post_id, $prop, $value ) {
                switch ( $prop['type'] ) {
                        case 'title':
                        case 'created_time':
                        case 'created_by':
                        case 'last_edited_time':
                        case 'last_edited_by':
                                return new WP_Error(
                                        'nwp_readonly',
                                        sprintf( /* translators: %s: 属性名 */ __( '“%s”是只读属性，不能修改。', 'notion-wp' ), $prop['label'] ),
                                        array( 'status' => 422 )
                                );
                        case 'relation':
                                $ids = array();
                                foreach ( (array) $value as $id ) {
                                        $id = (int) $id;
                                        if ( $id > 0 ) {
                                                $ids[] = $id;
                                        }
                                }
                                if ( ! empty( $prop['settings']['max_items'] ) && count( $ids ) > (int) $prop['settings']['max_items'] ) {
                                        return new WP_Error(
                                                'nwp_invalid_type',
                                                sprintf( /* translators: 1: 属性名 2: 最大数量 */ __( '“%1$s”最多关联 %2$d 条内容。', 'notion-wp' ), $prop['label'], (int) $prop['settings']['max_items'] ),
                                                array( 'status' => 422 )
                                        );
                                }
                                Notion_WP_Relations::set_related( $post_id, $prop['key'], $ids, ! empty( $prop['settings']['bidirectional'] ) );
                                return true;
                        case 'formula':
                        case 'rollup':
                                return new WP_Error( 'nwp_readonly', __( '公式与汇总由系统计算，不能直接修改。', 'notion-wp' ), array( 'status' => 422 ) );
                        case 'unique_id':
                                return new WP_Error( 'nwp_readonly', __( '唯一 ID 创建后不可修改。', 'notion-wp' ), array( 'status' => 422 ) );
                        case 'date':
                                if ( null === $value || '' === $value ) {
                                        delete_post_meta( $post_id, $prop['key'] );
                                        delete_post_meta( $post_id, $prop['key'] . '_end' );
                                        delete_post_meta( $post_id, $prop['key'] . '_has_time' );
                                        delete_post_meta( $post_id, $prop['key'] . '_repeat' );
                                        delete_post_meta( $post_id, $prop['key'] . '_until' );
                                        return true;
                                }
                                if ( is_string( $value ) ) {
                                        $value = array( 'start' => $value );
                                }
                                if ( ! is_array( $value ) || empty( $value['start'] ) ) {
                                        return new WP_Error( 'nwp_invalid_type', __( '日期格式不正确，应为 Y-m-d 或 Y-m-d H:i:s。', 'notion-wp' ), array( 'status' => 422, 'field' => $prop['key'] ) );
                                }
                                $start = self::normalize_datetime( (string) $value['start'] );
                                if ( is_wp_error( $start ) ) {
                                        return $start;
                                }
                                update_post_meta( $post_id, $prop['key'], $start );
                                if ( ! empty( $value['end'] ) ) {
                                        $end = self::normalize_datetime( (string) $value['end'] );
                                        if ( is_wp_error( $end ) ) {
                                                return $end;
                                        }
                                        if ( $end < $start ) {
                                                return new WP_Error( 'nwp_invalid_type', __( '结束时间不能早于开始时间。', 'notion-wp' ), array( 'status' => 422, 'field' => $prop['key'] ) );
                                        }
                                        update_post_meta( $post_id, $prop['key'] . '_end', $end );
                                } else {
                                        delete_post_meta( $post_id, $prop['key'] . '_end' );
                                }
                                update_post_meta( $post_id, $prop['key'] . '_has_time', ! empty( $value['has_time'] ) ? '1' : '0' );

                                // 重复规则（行级，F-0381）：daily|weekly|monthly|yearly + until。
                                $repeat = '';
                                if ( is_array( $value ) && isset( $value['repeat'] ) ) {
                                        $repeat = strtolower( sanitize_key( (string) $value['repeat'] ) );
                                        $repeat = in_array( $repeat, array( 'daily', 'weekly', 'monthly', 'yearly' ), true ) ? $repeat : '';
                                }
                                if ( '' !== $repeat ) {
                                        update_post_meta( $post_id, $prop['key'] . '_repeat', $repeat );
                                        $until = '';
                                        if ( is_array( $value ) && ! empty( $value['until'] ) ) {
                                                $until = self::normalize_datetime( (string) $value['until'] );
                                                $until = is_wp_error( $until ) ? '' : substr( $until, 0, 10 );
                                        }
                                        if ( '' !== $until ) {
                                                update_post_meta( $post_id, $prop['key'] . '_until', $until );
                                        } else {
                                                delete_post_meta( $post_id, $prop['key'] . '_until' );
                                        }
                                } else {
                                        delete_post_meta( $post_id, $prop['key'] . '_repeat' );
                                        delete_post_meta( $post_id, $prop['key'] . '_until' );
                                }
                                return true;
                        case 'checkbox':
                                update_post_meta( $post_id, $prop['key'], $value ? '1' : '0' );
                                return true;
                        case 'number':
                                if ( null === $value || '' === $value ) {
                                        delete_post_meta( $post_id, $prop['key'] );
                                        return true;
                                }
                                if ( ! is_numeric( $value ) ) {
                                        return new WP_Error(
                                                'nwp_invalid_type',
                                                sprintf( /* translators: %s: 属性名 */ __( '“%s”需要数字类型的值。', 'notion-wp' ), $prop['label'] ),
                                                array( 'status' => 422, 'field' => $prop['key'] )
                                        );
                                }
                                update_post_meta( $post_id, $prop['key'], (string) (float) $value );
                                return true;
                        case 'select':
                        case 'status':
                                if ( null === $value || '' === $value ) {
                                        delete_post_meta( $post_id, $prop['key'] );
                                        return true;
                                }
                                $valid = self::option_exists( $prop, (string) $value );
                                if ( is_wp_error( $valid ) ) {
                                        return $valid;
                                }
                                update_post_meta( $post_id, $prop['key'], (string) $value );
                                return true;
                        case 'location':
                                if ( null === $value || '' === $value || array() === $value ) {
                                        delete_post_meta( $post_id, $prop['key'] );
                                        return true;
                                }
                                if ( is_string( $value ) ) {
                                        $value = array( 'address' => $value );
                                }
                                if ( ! is_array( $value ) ) {
                                        return new WP_Error( 'nwp_invalid_type', __( '地点属性的值应为 {address, lat, lng}。', 'notion-wp' ), array( 'status' => 422, 'field' => $prop['key'] ) );
                                }
                                $address = isset( $value['address'] ) ? sanitize_text_field( (string) $value['address'] ) : '';
                                $lat = null;
                                $lng = null;
                                if ( isset( $value['lat'] ) && '' !== $value['lat'] ) {
                                        $lat = filter_var( $value['lat'], FILTER_VALIDATE_FLOAT );
                                        if ( false === $lat || $lat < -90 || $lat > 90 ) {
                                                return new WP_Error( 'nwp_invalid_type', __( '纬度应在 -90 ~ 90 之间。', 'notion-wp' ), array( 'status' => 422, 'field' => $prop['key'] ) );
                                        }
                                }
                                if ( isset( $value['lng'] ) && '' !== $value['lng'] ) {
                                        $lng = filter_var( $value['lng'], FILTER_VALIDATE_FLOAT );
                                        if ( false === $lng || $lng < -180 || $lng > 180 ) {
                                                return new WP_Error( 'nwp_invalid_type', __( '经度应在 -180 ~ 180 之间。', 'notion-wp' ), array( 'status' => 422, 'field' => $prop['key'] ) );
                                        }
                                }
                                if ( '' === $address && null === $lat ) {
                                        delete_post_meta( $post_id, $prop['key'] );
                                        return true;
                                }
                                update_post_meta(
                                        $post_id,
                                        $prop['key'],
                                        wp_json_encode(
                                                array(
                                                        'address' => $address,
                                                        'lat'     => $lat,
                                                        'lng'     => $lng,
                                                ),
                                                JSON_UNESCAPED_UNICODE
                                        )
                                );
                                return true;
                        case 'button':
                                return new WP_Error( 'nwp_readonly', __( '按钮属性由点击动作触发，不能直接赋值。', 'notion-wp' ), array( 'status' => 422 ) );
                        case 'multi_select':
                                if ( null === $value ) {
                                        $value = array();
                                }
                                if ( is_string( $value ) ) {
                                        $value = array_filter( array_map( 'trim', explode( ',', $value ) ) );
                                }
                                if ( ! is_array( $value ) ) {
                                        return new WP_Error( 'nwp_invalid_type', __( '多选属性的值必须是列表。', 'notion-wp' ), array( 'status' => 422 ) );
                                }
                                $clean = array();
                                foreach ( $value as $item ) {
                                        $valid = self::option_exists( $prop, (string) $item );
                                        if ( is_wp_error( $valid ) ) {
                                                return $valid;
                                        }
                                        $clean[] = (string) $item;
                                }
                                update_post_meta( $post_id, $prop['key'], wp_json_encode( array_values( array_unique( $clean ) ) ) );
                                return true;
                        case 'person':
                                if ( null === $value ) {
                                        $value = array();
                                }
                                if ( is_numeric( $value ) ) {
                                        $value = array( (int) $value );
                                }
                                $ids = array();
                                foreach ( (array) $value as $uid ) {
                                        $uid = (int) $uid;
                                        if ( $uid > 0 && get_userdata( $uid ) ) {
                                                $ids[] = $uid; // 只能分配存在的站点成员（F-0111）。
                                        }
                                }
                                update_post_meta( $post_id, $prop['key'], wp_json_encode( $ids ) );
                                return true;
                        case 'files':
                                if ( null === $value ) {
                                        $value = array();
                                }
                                $ids = array();
                                foreach ( (array) $value as $aid ) {
                                        $aid = (int) $aid;
                                        if ( $aid > 0 && 'attachment' === get_post_type( $aid ) ) {
                                                $ids[] = $aid;
                                        }
                                }
                                update_post_meta( $post_id, $prop['key'], wp_json_encode( $ids ) );
                                return true;
                        default:
                                update_post_meta( $post_id, $prop['key'], null === $value ? '' : (string) $value );
                                return true;
                }
        }

        /**
         * sanitize：入 REST / meta 写入前的清洗（不抛错，尽力转成合法值）。
         *
         * @param array $prop   属性定义。
         * @param mixed $value  原始值。
         * @return mixed
         */
        public static function sanitize( $prop, $value ) {
                switch ( $prop['type'] ) {
                        case 'url':
                                return esc_url_raw( (string) $value, array( 'http', 'https', 'mailto', 'tel' ) ); // F-0507：只允许安全协议。
                        case 'email':
                                return sanitize_email( (string) $value );
                        case 'phone':
                                return preg_replace( '/[^0-9+\-\s()]/', '', (string) $value );
                        case 'text':
                                return mb_substr( sanitize_textarea_field( (string) $value ), 0, 5000 ); // 5000 字上限（文档 §4.3）。
                        case 'number':
                                return is_numeric( $value ) ? (string) (float) $value : '';
                        case 'checkbox':
                                return $value ? '1' : '0';
                        case 'select':
                        case 'status':
                                return sanitize_key( (string) $value );
                        case 'multi_select':
                                if ( is_array( $value ) ) {
                                        return wp_json_encode( array_map( 'sanitize_key', $value ) );
                                }
                                // 已编码 JSON（内部写入）：解码后净化再存，保持幂等。
                                $decoded = json_decode( (string) $value, true );
                                return is_array( $decoded ) ? wp_json_encode( array_map( 'sanitize_key', $decoded ) ) : '';
                        case 'person':
                        case 'files':
                                if ( is_array( $value ) ) {
                                        return wp_json_encode( array_map( 'intval', $value ) );
                                }
                                $decoded = json_decode( (string) $value, true );
                                return is_array( $decoded ) ? wp_json_encode( array_map( 'intval', $decoded ) ) : '';
                        case 'date':
                                return sanitize_text_field( is_array( $value ) ? ( isset( $value['start'] ) ? $value['start'] : '' ) : (string) $value );
                        default:
                                return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
                }
        }

        /**
         * 选项存在性校验。
         *
         * @param array  $prop  属性定义。
         * @param string $value 选项值。
         * @return true|WP_Error
         */
        protected static function option_exists( $prop, $value ) {
                foreach ( (array) $prop['options'] as $option ) {
                        if ( $option['value'] === $value ) {
                                return true;
                        }
                }
                return new WP_Error(
                        'nwp_invalid_option',
                        sprintf( /* translators: 1: 属性名 2: 选项值 */ __( '“%1$s”不存在选项“%2$s”。', 'notion-wp' ), $prop['label'], $value ),
                        array( 'status' => 422, 'field' => $prop['key'] )
                );
        }

        /**
         * 日期时间规范化：接受 Y-m-d [H:i[:s]]，输出 Y-m-d H:i:s（站点时区语义，文档 §4.3）。
         *
         * @param string $input 输入。
         * @return string|WP_Error
         */
        public static function normalize_datetime( $input ) {
                $input = trim( (string) $input );
                if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $input ) ) {
                        return $input . ' 00:00:00';
                }
                if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $input ) ) {
                        return strlen( $input ) === 16 ? $input . ':00' : $input;
                }
                return new WP_Error( 'nwp_invalid_type', sprintf( /* translators: %s: 输入值 */ __( '“%s”不是有效的日期。请使用 2026-12-31 或 2026-12-31 18:00 格式。', 'notion-wp' ), $input ), array( 'status' => 422 ) );
        }

        /**
         * 新行分配唯一 ID（原子自增，F-0517 / 附录 A）。
         *
         * @param int   $post_id 行 ID。
         * @param array $prop    属性定义。
         * @return string 如 PROJ-001。
         */
        public static function allocate_unique_id( $post_id, $prop ) {
                global $wpdb;
                $table = Notion_WP_Install::table( 'nwp_counters' );
                $name  = 'prop_' . $prop['key'];
                $now   = current_time( 'mysql' );

                // 原子 upsert + 自增：并发安全（文档 F-0517 边界）。
                $wpdb->query(
                        $wpdb->prepare(
                                "INSERT INTO {$table} (name, value, updated_at) VALUES (%s, 1, %s)
                                 ON DUPLICATE KEY UPDATE value = value + 1, updated_at = VALUES(updated_at)",
                                $name,
                                $now
                        )
                );
                $value = (int) $wpdb->get_var( $wpdb->prepare( "SELECT value FROM {$table} WHERE name = %s", $name ) );

                $prefix = ! empty( $prop['settings']['prefix'] ) ? strtoupper( sanitize_key( $prop['settings']['prefix'] ) ) . '-' : '';
                $uid    = $prefix . zeroise( $value, 3 );
                update_post_meta( $post_id, $prop['key'], $uid );
                return $uid;
        }

        /* ---------------------------------------------------------------------
         * 展示格式化
         * ------------------------------------------------------------------ */

        /**
         * 渲染单元格 / 详情页的属性值（已转义，F-0534：格式化只在前台）。
         *
         * @param mixed $value 原始值。
         * @param array $prop  属性定义。
         * @return string HTML。
         */
        public static function render_value( $value, $prop ) {
                if ( null === $value || '' === $value || array() === $value ) {
                        return '<span class="nwp-empty-cell">—</span>';
                }

                switch ( $prop['type'] ) {
                        case 'title':
                                return esc_html( $value );
                        case 'url':
                                return sprintf( '<a href="%s" rel="noopener" target="_blank">%s</a>', esc_url( (string) $value ), esc_html( wp_html_excerpt( (string) $value, 60, '…' ) ) );
                        case 'email':
                                return sprintf( '<a href="mailto:%s">%s</a>', esc_attr( $value ), esc_html( $value ) );
                        case 'phone':
                                return sprintf( '<a href="tel:%s">%s</a>', esc_attr( preg_replace( '/\s/', '', (string) $value ) ), esc_html( $value ) );
                        case 'checkbox':
                                return $value
                                        ? '<span class="nwp-check nwp-is-checked" role="img" aria-label="' . esc_attr__( '已勾选', 'notion-wp' ) . '">✓</span>'
                                        : '<span class="nwp-check" role="img" aria-label="' . esc_attr__( '未勾选', 'notion-wp' ) . '"></span>';
                        case 'number':
                                return esc_html( self::format_number( (float) $value, isset( $prop['settings'] ) ? $prop['settings'] : array() ) );
                        case 'select':
                        case 'status':
                                $option = self::find_option( $prop, (string) $value );
                                if ( $option ) {
                                        return sprintf(
                                                '<span class="nwp-tag nwp-tag-%1$s">%2$s</span>',
                                                esc_attr( $option['color'] ),
                                                esc_html( $option['label'] )
                                        );
                                }
                                return esc_html( (string) $value );
                        case 'multi_select':
                                $out = array();
                                foreach ( (array) $value as $item ) {
                                        $option = self::find_option( $prop, (string) $item );
                                        $out[]  = sprintf(
                                                '<span class="nwp-tag nwp-tag-%1$s">%2$s</span>',
                                                esc_attr( $option ? $option['color'] : 'gray' ),
                                                esc_html( $option ? $option['label'] : (string) $item )
                                        );
                                }
                                return implode( ' ', $out );
                        case 'person':
                                $out = array();
                                foreach ( (array) $value as $uid ) {
                                        $user = get_userdata( (int) $uid );
                                        if ( $user ) {
                                                $out[] = sprintf(
                                                        '<span class="nwp-person">%s<span class="nwp-person-name">%s</span></span>',
                                                        get_avatar( $uid, 20, '', '', array( 'force_display' => false ) ),
                                                        esc_html( $user->display_name )
                                                );
                                        } else {
                                                $out[] = '<span class="nwp-person nwp-person-deleted">' . esc_html__( '已删除用户', 'notion-wp' ) . '</span>'; // F-0504。
                                        }
                                }
                                return implode( ' ', $out );
                        case 'files':
                                $out = array();
                                foreach ( (array) $value as $attachment_id ) {
                                        $attachment = get_post( (int) $attachment_id );
                                        if ( ! $attachment ) {
                                                continue;
                                        }
                                        $url = Notion_WP_Files::attachment_url( (int) $attachment_id );
                                        $out[] = sprintf(
                                                '<a class="nwp-file" href="%s"%s>%s</a>',
                                                esc_url( $url ),
                                                Notion_WP_Files::is_protected( (int) $attachment_id ) ? ' download' : '',
                                                esc_html( $attachment->post_title ?: basename( get_attached_file( (int) $attachment_id ) ?: '' ) )
                                        );
                                }
                                return implode( ' ', $out );
                        case 'date':
                                if ( ! is_array( $value ) ) {
                                        return esc_html( (string) $value );
                                }
                                $out = esc_html( self::format_date_display( $value['start'], ! empty( $value['has_time'] ) ) );
                                if ( ! empty( $value['end'] ) ) {
                                        $out .= ' → ' . esc_html( self::format_date_display( $value['end'], ! empty( $value['has_time'] ) ) );
                                }
                                return $out;
                        case 'created_time':
                        case 'last_edited_time':
                                return esc_html( self::format_date_display( $value, true ) );
                        case 'created_by':
                        case 'last_edited_by':
                                $user = get_userdata( (int) $value );
                                return $user ? esc_html( $user->display_name ) : esc_html__( '已删除用户', 'notion-wp' );
                        case 'relation':
                                $out = array();
                                foreach ( (array) $value as $related_id ) {
                                        $related = get_post( (int) $related_id );
                                        if ( ! $related ) {
                                                continue;
                                        }
                                        if ( Notion_WP_Permissions::user_can_read_post( get_current_user_id(), (int) $related_id ) ) {
                                                $out[] = sprintf( '<a class="nwp-relation" href="%s">%s</a>', esc_url( get_permalink( $related ) ), esc_html( $related->post_title ) );
                                        } else {
                                                $out[] = '<span class="nwp-relation nwp-relation-private">' . esc_html__( '无访问权限', 'notion-wp' ) . '</span>'; // F-0656。
                                        }
                                }
                                return $out ? implode( ' ', $out ) : '<span class="nwp-empty-cell">—</span>';
                        case 'rollup':
                                return esc_html( self::format_rollup( $value, isset( $prop['settings'] ) ? $prop['settings'] : array() ) );
                        case 'formula':
                                if ( is_array( $value ) && isset( $value['error'] ) ) {
                                        return '<span class="nwp-formula-error" title="' . esc_attr( $value['error'] ) . '">' . esc_html__( '公式错误', 'notion-wp' ) . '</span>'; // F-0650：单个错误不白屏。
                                }
                                $display = is_array( $value ) ? ( isset( $value['value'] ) ? $value['value'] : '' ) : $value;
                                return esc_html( is_bool( $display ) ? ( $display ? __( '是', 'notion-wp' ) : __( '否', 'notion-wp' ) ) : (string) $display );
                        case 'unique_id':
                                return '<code class="nwp-uid">' . esc_html( (string) $value ) . '</code>';
                        case 'location':
                                if ( ! is_array( $value ) || ( '' === $value['address'] && null === $value['lat'] ) ) {
                                        return '';
                                }
                                $text = $value['address'];
                                if ( null !== $value['lat'] ) {
                                        $osm = sprintf(
                                                'https://www.openstreetmap.org/?mlat=%.5f&mlon=%.5f#map=13/%.5f/%.5f',
                                                $value['lat'], $value['lng'], $value['lat'], $value['lng']
                                        );
                                        return sprintf(
                                                '<span class="nwp-location">📍 <a href="%s" target="_blank" rel="noopener">%s</a></span>',
                                                esc_url( $osm ),
                                                esc_html( $text )
                                        );
                                }
                                return '<span class="nwp-location">📍 ' . esc_html( $text ) . '</span>';
                        case 'button':
                                $settings = isset( $prop['settings'] ) ? $prop['settings'] : array();
                                $label    = ! empty( $settings['buttonLabel'] ) ? $settings['buttonLabel'] : $prop['label'];
                                $icon     = ! empty( $settings['buttonIcon'] ) ? $settings['buttonIcon'] : '⚡';
                                return sprintf(
                                        '<button type="button" class="nwp-btn nwp-btn-ghost nwp-btn-xs nwp-property-button" data-nwp-button="%1$s">%2$s %3$s</button>',
                                        esc_attr( $prop['key'] ),
                                        esc_html( $icon ),
                                        esc_html( $label )
                                );
                        default:
                                return esc_html( is_scalar( $value ) ? (string) $value : wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) );
                }
        }

        /**
         * 数字格式化（F-0497：千分位 / 百分比 / 货币 / 进度条）。
         *
         * @param float $value    数值。
         * @param array $settings 设置。
         * @return string
         */
        /**
         * 任意属性值 → 纯文本（PDF 导出 / 管理列 / RSS / oEmbed 用）。
         *
         * @param mixed $value 原值。
         * @param array $prop  属性定义。
         * @return string
         */
        public static function plain_value( $value, $prop ) {
                if ( null === $value || false === $value || '' === $value || array() === $value ) {
                        return '';
                }
                switch ( $prop['type'] ) {
                        case 'title':
                                return (string) $value;
                        case 'number':
                        case 'formula':
                        case 'rollup':
                                if ( is_array( $value ) && isset( $value['value'] ) ) {
                                        $value = $value['value'];
                                }
                                return is_numeric( $value ) ? (string) self::format_number( (float) $value, array( 'format' => 'plain' ) ) : (string) $value;
                        case 'date':
                                if ( ! is_array( $value ) || empty( $value['start'] ) ) {
                                        return '';
                                }
                                $text = $value['start'];
                                if ( ! empty( $value['end'] ) ) {
                                        $text .= ' ~ ' . $value['end'];
                                }
                                return $text;
                        case 'person':
                                $names = array();
                                foreach ( (array) $value as $uid ) {
                                        $user = get_userdata( (int) $uid );
                                        if ( $user ) {
                                                $names[] = $user->display_name;
                                        }
                                }
                                return implode( ', ', $names );
                        case 'files':
                                $names = array();
                                foreach ( (array) $value as $attachment_id ) {
                                        $name = get_the_title( (int) $attachment_id );
                                        if ( $name ) {
                                                $names[] = $name;
                                        }
                                }
                                return implode( ', ', $names );
                        case 'multi_select':
                                return implode( ', ', (array) $value );
                        case 'checkbox':
                                return $value ? __( '是', 'notion-wp' ) : __( '否', 'notion-wp' );
                        case 'location':
                                if ( ! is_array( $value ) ) {
                                        return '';
                                }
                                $text = isset( $value['address'] ) ? $value['address'] : '';
                                if ( isset( $value['lat'] ) && null !== $value['lat'] ) {
                                        $text .= sprintf( ' (%.5f, %.5f)', (float) $value['lat'], (float) $value['lng'] );
                                }
                                return $text;
                        case 'select':
                        case 'status':
                                $option = self::find_option( $prop, (string) $value );
                                return $option ? $option['label'] : (string) $value;
                        case 'created_by':
                        case 'last_edited_by':
                                $user = get_userdata( (int) $value );
                                return $user ? $user->display_name : '';
                        default:
                                if ( is_array( $value ) ) {
                                        return isset( $value['value'] ) ? (string) $value['value'] : '';
                                }
                                return (string) $value;
                }
        }

        public static function format_number( $value, $settings = array() ) {
                $format    = isset( $settings['format'] ) ? $settings['format'] : 'plain';
                $precision = isset( $settings['precision'] ) ? (int) $settings['precision'] : 2;

                switch ( $format ) {
                        case 'percent':
                                return number_format_i18n( $value, $precision ) . '%';
                        case 'currency':
                                $symbols = array( 'CNY' => '¥', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥' );
                                $symbol  = isset( $symbols[ $settings['currency'] ] ) ? $symbols[ $settings['currency'] ] : '¥';
                                return $symbol . number_format_i18n( $value, 2 ); // ¥1,234.00（文档 §11.9）。
                        case 'progress':
                                return number_format_i18n( $value, $precision ) . '%';
                        case 'comma':
                                return number_format_i18n( $value, $precision );
                        default:
                                $unit = ! empty( $settings['unit'] ) ? ' ' . $settings['unit'] : '';
                                $dec  = floor( $value ) == $value ? 0 : $precision; // 存储不截断，显示才四舍五入（F-0554）。
                                return number_format_i18n( $value, $dec ) . $unit;
                }
        }

        /**
         * 日期显示：中文习惯 + 相对时间（文档 §11.9）。
         *
         * @param string $datetime Y-m-d H:i:s。
         * @param bool   $with_time 是否显示时间。
         * @return string
         */
        public static function format_date_display( $datetime, $with_time = false ) {
                if ( ! $datetime ) {
                        return '';
                }
                $timestamp = strtotime( $datetime );
                if ( ! $timestamp ) {
                        return (string) $datetime;
                }
                $diff = time() - $timestamp;

                // 相对时间：7 天内用"3 天前"（文档 §11.9）。
                if ( abs( $diff ) < 7 * DAY_IN_SECONDS && $diff > 0 ) {
                        if ( $diff < MINUTE_IN_SECONDS ) {
                                return __( '刚刚', 'notion-wp' );
                        }
                        if ( $diff < HOUR_IN_SECONDS ) {
                                /* translators: %d: 分钟数 */
                                return sprintf( _n( '%d 分钟前', '%d 分钟前', (int) ( $diff / MINUTE_IN_SECONDS ), 'notion-wp' ), (int) ( $diff / MINUTE_IN_SECONDS ) );
                        }
                        if ( $diff < DAY_IN_SECONDS ) {
                                /* translators: %d: 小时数 */
                                return sprintf( _n( '%d 小时前', '%d 小时前', (int) ( $diff / HOUR_IN_SECONDS ), 'notion-wp' ), (int) ( $diff / HOUR_IN_SECONDS ) );
                        }
                        /* translators: %d: 天数 */
                        return sprintf( _n( '%d 天前', '%d 天前', (int) ( $diff / DAY_IN_SECONDS ), 'notion-wp' ), (int) ( $diff / DAY_IN_SECONDS ) );
                }

                $date_part = date_i18n( __( 'Y年n月j日', 'notion-wp' ), $timestamp );
                return $with_time ? $date_part . ' ' . date_i18n( 'H:i', $timestamp ) : $date_part;
        }

        /**
         * 查找选项定义。
         *
         * @param array  $prop  属性。
         * @param string $value 选项值。
         * @return array|null
         */
        public static function find_option( $prop, $value ) {
                foreach ( (array) $prop['options'] as $option ) {
                        if ( $option['value'] === $value ) {
                                return $option;
                        }
                }
                return null;
        }

        /**
         * 汇总值展示格式化。
         *
         * @param mixed $value    汇总值。
         * @param array $settings rollup 设置。
         * @return string
         */
        public static function format_rollup( $value, $settings ) {
                if ( ! is_array( $value ) ) {
                        return (string) $value;
                }
                if ( isset( $value['error'] ) ) {
                        return __( '计算错误', 'notion-wp' );
                }
                $agg = isset( $settings['aggregate'] ) ? $settings['aggregate'] : 'count';
                if ( in_array( $agg, array( 'show_original', 'unique' ), true ) && isset( $value['items'] ) ) {
                        return implode( '、', array_map( 'strval', (array) $value['items'] ) );
                }
                return isset( $value['value'] ) ? (string) $value['value'] : '';
        }
}
