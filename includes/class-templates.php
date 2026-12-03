<?php
/**
 * 模板系统：数据库模板、属性预设、视图预设、示例数据、区块模板（文档 §P / 附录 G）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Templates {

        /**
         * 挂载钩子。
         */
        public function register() {
                add_action( 'init', array( $this, 'register_patterns' ), 20 );
        }

        /**
         * 内置数据库模板清单（向导第一步，§6.7）。
         *
         * @return array<array{slug, name, description, icon, recommended_view}>
         */
        public static function library() {
                return array(
                        array(
                                'slug'             => 'project',
                                'name'             => __( '项目管理', 'notion-wp' ),
                                'description'      => __( '项目库：状态、负责人、起止日期、优先级、进度。适合跟踪项目推进。', 'notion-wp' ),
                                'icon'             => '🚀',
                                'recommended_view' => 'board',
                        ),
                        array(
                                'slug'             => 'task',
                                'name'             => __( '任务清单', 'notion-wp' ),
                                'description'      => __( '任务库：待办、指派、截止日期。适合个人与团队待办。', 'notion-wp' ),
                                'icon'             => '✅',
                                'recommended_view' => 'board',
                        ),
                        array(
                                'slug'             => 'content',
                                'name'             => __( '内容日历', 'notion-wp' ),
                                'description'      => __( '内容排期：平台、状态、作者、发布日期。适合编辑团队（附录 G2）。', 'notion-wp' ),
                                'icon'             => '📅',
                                'recommended_view' => 'calendar',
                        ),
                        array(
                                'slug'             => 'crm',
                                'name'             => __( '客户 CRM', 'notion-wp' ),
                                'description'      => __( '客户库：阶段、负责人、最近跟进、联系方式。适合小团队销售管理（附录 G3）。', 'notion-wp' ),
                                'icon'             => '🤝',
                                'recommended_view' => 'board',
                        ),
                        array(
                                'slug'             => 'book',
                                'name'             => __( '读书清单', 'notion-wp' ),
                                'description'      => __( '读书库：状态、评分、标签、读完日期。配合画廊视图做封面墙（附录 G4）。', 'notion-wp' ),
                                'icon'             => '📚',
                                'recommended_view' => 'gallery',
                        ),
                        array(
                                'slug'             => 'meeting',
                                'name'             => __( '会议记录', 'notion-wp' ),
                                'description'      => __( '会议库：日期、参会人、决议。行内可用会议模板预填议程（附录 G7）。', 'notion-wp' ),
                                'icon'             => '📝',
                                'recommended_view' => 'list',
                        ),
                        array(
                                'slug'             => 'blank',
                                'name'             => __( '自定义（空白）', 'notion-wp' ),
                                'description'      => __( '从空白开始，自己添加属性与视图。', 'notion-wp' ),
                                'icon'             => '📄',
                                'recommended_view' => 'table',
                        ),
                );
        }

        /**
         * 属性预设（附录 G 各场景的库结构）。
         *
         * @param string $template 模板 slug。
         * @return array[] 属性定义列表（无 key，normalize_registry 会分配）。
         */
        public static function property_presets( $template ) {
                $status_basic = array(
                        'type' => 'status',
                        'options' => array(
                                array( 'label' => __( '待办', 'notion-wp' ), 'color' => 'gray', 'group' => 'todo' ),
                                array( 'label' => __( '进行中', 'notion-wp' ), 'color' => 'blue', 'group' => 'doing' ),
                                array( 'label' => __( '已完成', 'notion-wp' ), 'color' => 'green', 'group' => 'done' ),
                        ),
                );

                switch ( $template ) {
                        case 'project':
                                return array(
                                        array_merge( $status_basic, array( 'label' => __( '状态', 'notion-wp' ), 'default' => 'dai-ban' ) ),
                                        array( 'type' => 'person', 'label' => __( '负责人', 'notion-wp' ) ),
                                        array( 'type' => 'date', 'label' => __( '开始日期', 'notion-wp' ) ),
                                        array( 'type' => 'date', 'label' => __( '截止日期', 'notion-wp' ) ),
                                        array(
                                                'type' => 'select',
                                                'label' => __( '优先级', 'notion-wp' ),
                                                'options' => array(
                                                        array( 'label' => __( '高', 'notion-wp' ), 'color' => 'red' ),
                                                        array( 'label' => __( '中', 'notion-wp' ), 'color' => 'yellow' ),
                                                        array( 'label' => __( '低', 'notion-wp' ), 'color' => 'gray' ),
                                                ),
                                        ),
                                        array( 'type' => 'number', 'label' => __( '进度', 'notion-wp' ), 'settings' => array( 'format' => 'progress', 'min' => 0, 'max' => 100 ) ),
                                        array(
                                                'type' => 'multi_select',
                                                'label' => __( '标签', 'notion-wp' ),
                                                'options' => array(
                                                        array( 'label' => __( '设计', 'notion-wp' ), 'color' => 'purple' ),
                                                        array( 'label' => __( '开发', 'notion-wp' ), 'color' => 'blue' ),
                                                        array( 'label' => __( '运营', 'notion-wp' ), 'color' => 'orange' ),
                                                ),
                                        ),
                                );

                        case 'task':
                                return array(
                                        array_merge( $status_basic, array( 'label' => __( '状态', 'notion-wp' ) ) ),
                                        array( 'type' => 'person', 'label' => __( '指派给', 'notion-wp' ) ),
                                        array( 'type' => 'date', 'label' => __( '截止日期', 'notion-wp' ) ),
                                        array( 'type' => 'checkbox', 'label' => __( '阻塞', 'notion-wp' ) ),
                                );

                        case 'content':
                                return array(
                                        array(
                                                'type' => 'select',
                                                'label' => __( '平台', 'notion-wp' ),
                                                'options' => array(
                                                        array( 'label' => __( '博客', 'notion-wp' ), 'color' => 'blue' ),
                                                        array( 'label' => __( '公众号', 'notion-wp' ), 'color' => 'green' ),
                                                        array( 'label' => __( '视频', 'notion-wp' ), 'color' => 'red' ),
                                                ),
                                        ),
                                        array(
                                                'type' => 'status',
                                                'label' => __( '状态', 'notion-wp' ),
                                                'options' => array(
                                                        array( 'label' => __( '选题', 'notion-wp' ), 'color' => 'gray', 'group' => 'todo' ),
                                                        array( 'label' => __( '撰写', 'notion-wp' ), 'color' => 'blue', 'group' => 'todo' ),
                                                        array( 'label' => __( '审核', 'notion-wp' ), 'color' => 'yellow', 'group' => 'doing' ),
                                                        array( 'label' => __( '排期', 'notion-wp' ), 'color' => 'orange', 'group' => 'doing' ),
                                                        array( 'label' => __( '已发布', 'notion-wp' ), 'color' => 'green', 'group' => 'done' ),
                                                ),
                                        ),
                                        array( 'type' => 'person', 'label' => __( '作者', 'notion-wp' ) ),
                                        array( 'type' => 'date', 'label' => __( '发布日期', 'notion-wp' ) ),
                                        array( 'type' => 'person', 'label' => __( '审核人', 'notion-wp' ) ),
                                );

                        case 'crm':
                                return array(
                                        array(
                                                'type' => 'status',
                                                'label' => __( '阶段', 'notion-wp' ),
                                                'options' => array(
                                                        array( 'label' => __( '潜在', 'notion-wp' ), 'color' => 'gray', 'group' => 'todo' ),
                                                        array( 'label' => __( '跟进', 'notion-wp' ), 'color' => 'blue', 'group' => 'doing' ),
                                                        array( 'label' => __( '成交', 'notion-wp' ), 'color' => 'green', 'group' => 'done' ),
                                                        array( 'label' => __( '流失', 'notion-wp' ), 'color' => 'red', 'group' => 'done' ),
                                                ),
                                        ),
                                        array( 'type' => 'person', 'label' => __( '负责人', 'notion-wp' ) ),
                                        array( 'type' => 'date', 'label' => __( '最近跟进', 'notion-wp' ) ),
                                        array( 'type' => 'phone', 'label' => __( '电话', 'notion-wp' ) ),
                                        array( 'type' => 'email', 'label' => __( '邮箱', 'notion-wp' ) ),
                                        array( 'type' => 'text', 'label' => __( '备注', 'notion-wp' ) ),
                                );

                        case 'book':
                                return array(
                                        array(
                                                'type' => 'status',
                                                'label' => __( '状态', 'notion-wp' ),
                                                'options' => array(
                                                        array( 'label' => __( '想读', 'notion-wp' ), 'color' => 'gray', 'group' => 'todo' ),
                                                        array( 'label' => __( '在读', 'notion-wp' ), 'color' => 'blue', 'group' => 'doing' ),
                                                        array( 'label' => __( '已读', 'notion-wp' ), 'color' => 'green', 'group' => 'done' ),
                                                ),
                                        ),
                                        array( 'type' => 'text', 'label' => __( '作者', 'notion-wp' ) ),
                                        array( 'type' => 'number', 'label' => __( '评分', 'notion-wp' ), 'settings' => array( 'min' => 0, 'max' => 5 ) ),
                                        array( 'type' => 'multi_select', 'label' => __( '标签', 'notion-wp' ), 'options' => array(
                                                array( 'label' => __( '技术', 'notion-wp' ), 'color' => 'blue' ),
                                                array( 'label' => __( '小说', 'notion-wp' ), 'color' => 'purple' ),
                                                array( 'label' => __( '历史', 'notion-wp' ), 'color' => 'orange' ),
                                        ) ),
                                        array( 'type' => 'date', 'label' => __( '读完日期', 'notion-wp' ) ),
                                );

                        case 'meeting':
                                return array(
                                        array( 'type' => 'date', 'label' => __( '日期', 'notion-wp' ), 'settings' => array() ),
                                        array( 'type' => 'person', 'label' => __( '参会人', 'notion-wp' ) ),
                                        array( 'type' => 'checkbox', 'label' => __( '已发纪要', 'notion-wp' ) ),
                                );

                        case 'blank':
                        default:
                                return array(
                                        array_merge( $status_basic, array( 'label' => __( '状态', 'notion-wp' ) ) ),
                                        array( 'type' => 'person', 'label' => __( '负责人', 'notion-wp' ) ),
                                        array( 'type' => 'date', 'label' => __( '日期', 'notion-wp' ) ),
                                );
                }
        }

        /**
         * 视图预设（按模板推荐，文档 §6.7 第三步）。
         *
         * @param string $template  模板。
         * @param array  $registry  已规范化的属性注册表。
         * @return array[] 视图定义。
         */
        public static function view_presets( $template, $registry = array() ) {
                $status_key = self::first_key_of_type( $registry, 'status' );
                $date_key   = self::first_key_of_type( $registry, 'date' );
                $person_key = self::first_key_of_type( $registry, 'person' );

                $keys = array( 'title' );
                foreach ( array( $status_key, $person_key, $date_key ) as $key ) {
                        if ( $key ) {
                                $keys[] = $key;
                        }
                }

                switch ( $template ) {
                        case 'project':
                                $views = array(
                                        array( 'name' => __( '全部项目', 'notion-wp' ), 'type' => 'table', 'config' => array( 'sorts' => $date_key ? array( array( 'key' => $date_key, 'direction' => 'asc' ) ) : array() ) ),
                                        array( 'name' => __( '按状态', 'notion-wp' ), 'type' => 'board', 'config' => array( 'layout' => array( 'groupBy' => $status_key ) ) ),
                                );
                                break;
                        case 'task':
                                $views = array(
                                        array( 'name' => __( '看板', 'notion-wp' ), 'type' => 'board', 'config' => array( 'layout' => array( 'groupBy' => $status_key ) ) ),
                                        array( 'name' => __( '全部', 'notion-wp' ), 'type' => 'table', 'config' => array() ),
                                );
                                break;
                        case 'content':
                                $views = array(
                                        array( 'name' => __( '日历', 'notion-wp' ), 'type' => 'calendar', 'config' => array( 'layout' => array( 'dateProperty' => $date_key ) ) ),
                                        array( 'name' => __( '按状态', 'notion-wp' ), 'type' => 'board', 'config' => array( 'layout' => array( 'groupBy' => $status_key ) ) ),
                                        array( 'name' => __( '全部', 'notion-wp' ), 'type' => 'table', 'config' => array() ),
                                );
                                break;
                        case 'crm':
                                $views = array(
                                        array( 'name' => __( '按阶段', 'notion-wp' ), 'type' => 'board', 'config' => array( 'layout' => array( 'groupBy' => $status_key ) ) ),
                                        array( 'name' => __( '全部客户', 'notion-wp' ), 'type' => 'table', 'config' => array() ),
                                );
                                break;
                        case 'book':
                                $views = array(
                                        array( 'name' => __( '封面墙', 'notion-wp' ), 'type' => 'gallery', 'config' => array() ),
                                        array( 'name' => __( '全部', 'notion-wp' ), 'type' => 'table', 'config' => array() ),
                                );
                                break;
                        case 'meeting':
                                $views = array(
                                        array( 'name' => __( '列表', 'notion-wp' ), 'type' => 'list', 'config' => array() ),
                                        array( 'name' => __( '日历', 'notion-wp' ), 'type' => 'calendar', 'config' => array( 'layout' => array( 'dateProperty' => $date_key ) ) ),
                                );
                                break;
                        default:
                                $views = array(
                                        array( 'name' => __( '表格', 'notion-wp' ), 'type' => 'table', 'config' => array() ),
                                );
                }

                // 统一注入可见属性。
                foreach ( $views as $index => $view ) {
                        $config = isset( $view['config'] ) ? $view['config'] : array();
                        $config['properties'] = $keys;
                        if ( 'board' === $view['type'] ) {
                                $config['layout'] = wp_parse_args( isset( $config['layout'] ) ? $config['layout'] : array(), array( 'groupBy' => $status_key ) );
                        }
                        if ( 'calendar' === $view['type'] ) {
                                $config['layout'] = wp_parse_args( isset( $config['layout'] ) ? $config['layout'] : array(), array( 'dateProperty' => $date_key ) );
                        }
                        $views[ $index ]['config'] = $config;
                }

                return $views;
        }

        /**
         * 示例行（演示用，可删）。
         *
         * @param string $template    模板。
         * @param int    $database_id 库 ID（用于解析属性 key）。
         * @return array[]
         */
        public static function sample_rows( $template, $database_id ) {
                $registry = Notion_WP_Properties::registry( $database_id );
                $status_key = self::first_key_of_type( $registry, 'status' );
                $date_key   = self::first_key_of_type( $registry, 'date' );
                $person_key = self::first_key_of_type( $registry, 'person' );
                $options    = array();
                if ( $status_key && isset( $registry[ $status_key ]['options'][1] ) ) {
                        $options = wp_list_pluck( $registry[ $status_key ]['options'], 'value' );
                }

                $base = array(
                        'status'     => 'publish',
                        'properties' => array(),
                );
                if ( $status_key && isset( $options[0] ) ) {
                        $base['properties'][ $status_key ] = $options[0];
                }
                if ( $date_key ) {
                        $base['properties'][ $date_key ] = date( 'Y-m-d', strtotime( '+7 days' ) );
                }

                switch ( $template ) {
                        case 'project':
                                $rows = array(
                                        array( 'title' => __( '官网改版', 'notion-wp' ) ),
                                        array( 'title' => __( '会员体系设计', 'notion-wp' ) ),
                                        array( 'title' => __( '年度复盘', 'notion-wp' ) ),
                                );
                                break;
                        default:
                                $rows = array(
                                        array( 'title' => __( '第一条示例内容', 'notion-wp' ) ),
                                        array( 'title' => __( '第二条示例内容', 'notion-wp' ) ),
                                );
                }

                foreach ( $rows as $index => $row ) {
                        $row                    = array_merge( $base, $row );
                        $row['properties']      = $base['properties'];
                        if ( $status_key && isset( $options[ $index % max( 1, count( $options ) ) ] ) ) {
                                $row['properties'][ $status_key ] = $options[ $index % count( $options ) ];
                        }
                        $rows[ $index ] = $row;
                }

                return $rows;
        }

        /**
         * 注册区块模板（Pattern，F-0799：插入器里出现"模板"分类）。
         */
        public function register_patterns() {
                if ( ! function_exists( 'register_block_pattern' ) ) {
                        return;
                }

                register_block_pattern_category(
                        'notion-wp',
                        array( 'label' => __( '内容结构', 'notion-wp' ) )
                );

                register_block_pattern(
                        'notion-wp/meeting-notes',
                        array(
                                'title'      => __( '会议记录', 'notion-wp' ),
                                'categories' => array( 'notion-wp' ),
                                'content'    => "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '会议信息', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:list --><ul><li>" . esc_html__( '日期：', 'notion-wp' ) . "</li><li>" . esc_html__( '参会人：', 'notion-wp' ) . "</li><li>" . esc_html__( '主持人：', 'notion-wp' ) . "</li></ul><!-- /wp:list -->\n"
                                        . "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '议程', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:list --><ul><li></li></ul><!-- /wp:list -->\n"
                                        . "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '决议', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->\n"
                                        . "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '行动项', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:notion-wp/todo --><!-- /wp:notion-wp/todo -->\n",
                        )
                );

                register_block_pattern(
                        'notion-wp/weekly-report',
                        array(
                                'title'      => __( '周报', 'notion-wp' ),
                                'categories' => array( 'notion-wp' ),
                                'content'    => "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '本周进展', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:notion-wp/todo --><!-- /wp:notion-wp/todo -->\n"
                                        . "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '数据与亮点', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->\n"
                                        . "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '下周计划', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:list --><ul><li></li></ul><!-- /wp:list -->\n"
                                        . "<!-- wp:notion-wp/callout {\"icon\":\"💡\",\"tone\":\"info\",\"title\":\"" . esc_html__( '风险与求助', 'notion-wp' ) . "\"} --><div class=\"wp-block-notion-wp-callout\"><div class=\"nwp-callout-body\"><!-- wp:paragraph --><p></p><!-- /wp:paragraph --></div></div><!-- /wp:notion-wp/callout -->\n",
                        )
                );

                register_block_pattern(
                        'notion-wp/project-brief',
                        array(
                                'title'      => __( '项目简报', 'notion-wp' ),
                                'categories' => array( 'notion-wp' ),
                                'content'    => "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '背景与目标', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->\n"
                                        . "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '范围', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:list --><ul><li>" . esc_html__( '做什么：', 'notion-wp' ) . "</li><li>" . esc_html__( '不做什么：', 'notion-wp' ) . "</li></ul><!-- /wp:list -->\n"
                                        . "<!-- wp:heading {\"level\":2} --><h2>" . esc_html__( '里程碑', 'notion-wp' ) . "</h2><!-- /wp:heading -->\n"
                                        . "<!-- wp:notion-wp/todo --><!-- /wp:notion-wp/todo -->\n",
                        )
                );
        }

        /**
         * 工具：注册表里第一个某类型的属性 key。
         *
         * @param array  $registry 注册表。
         * @param string $type     类型。
         * @return string
         */
        public static function first_key_of_type( $registry, $type ) {
                foreach ( (array) $registry as $key => $prop ) {
                        if ( isset( $prop['type'] ) && $type === $prop['type'] ) {
                                return (string) $key;
                        }
                }
                return '';
        }

        /* ---------------------------------------------------------------------
         * 行模板内容（快速新建预填，F-0798）
         * ------------------------------------------------------------------ */

        /**
         * 会议记录模板内容。
         */
        public static function meeting_notes_content() {
                $h  = '<!-- wp:heading {"level":2} --><h2>%s</h2><!-- /wp:heading -->';
                $ul = '<!-- wp:list --><ul>%s</ul><!-- /wp:list -->';
                return sprintf( $h, esc_html__( '会议信息', 'notion-wp' ) ) . "\n"
                        . sprintf( $ul, '<li>' . esc_html__( '日期：', 'notion-wp' ) . '</li><li>' . esc_html__( '参会人：', 'notion-wp' ) . '</li><li>' . esc_html__( '主持人：', 'notion-wp' ) . '</li>' ) . "\n"
                        . sprintf( $h, esc_html__( '议程', 'notion-wp' ) ) . "\n"
                        . sprintf( $ul, '<li></li>' ) . "\n"
                        . sprintf( $h, esc_html__( '决议', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' . "\n"
                        . sprintf( $h, esc_html__( '行动项', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:notion-wp/todo --><!-- /wp:notion-wp/todo -->';
        }

        /**
         * 周报模板内容。
         */
        public static function weekly_report_content() {
                $h = '<!-- wp:heading {"level":2} --><h2>%s</h2><!-- /wp:heading -->';
                return sprintf( $h, esc_html__( '本周进展', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:notion-wp/todo --><!-- /wp:notion-wp/todo -->' . "\n"
                        . sprintf( $h, esc_html__( '数据与亮点', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' . "\n"
                        . sprintf( $h, esc_html__( '下周计划', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:list --><ul><li></li></ul><!-- /wp:list -->' . "\n"
                        . '<!-- wp:notion-wp/callout {"icon":"💡","tone":"info","title":"' . esc_html__( '风险与求助', 'notion-wp' ) . '"} --><div class="wp-block-notion-wp-callout"><div class="nwp-callout-body"><!-- wp:paragraph --><p></p><!-- /wp:paragraph --></div></div><!-- /wp:notion-wp/callout -->';
        }

        /**
         * 项目简报模板内容。
         */
        public static function project_brief_content() {
                $h = '<!-- wp:heading {"level":2} --><h2>%s</h2><!-- /wp:heading -->';
                return sprintf( $h, esc_html__( '背景与目标', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:paragraph --><p></p><!-- /wp:paragraph -->' . "\n"
                        . sprintf( $h, esc_html__( '范围', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:list --><ul><li>' . esc_html__( '做什么：', 'notion-wp' ) . '</li><li>' . esc_html__( '不做什么：', 'notion-wp' ) . '</li></ul><!-- /wp:list -->' . "\n"
                        . sprintf( $h, esc_html__( '里程碑', 'notion-wp' ) ) . "\n"
                        . '<!-- wp:notion-wp/todo --><!-- /wp:notion-wp/todo -->';
        }
}
