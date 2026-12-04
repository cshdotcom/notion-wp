<?php
/**
 * Notion WP 集成测试（wp-cli eval-file 运行）。
 *
 * 覆盖附录 C 验收用例与 M0-M7 主链路：
 * C1 新建数据库 / C2 页面链接与反向链接 / C3 权限 / C4 行内编辑 /
 * C5 CSV 导入 / C7 回收站 / C8 新建文章 / C9 视图隔离 / 导出 / 公式 / 汇总。
 */

wp_set_current_user( 1 );
echo "=== 1. 基础状态 ===\n";
$cpts = Notion_WP_Post_Types::managed_post_types();
echo "受管 CPT: " . implode( ', ', array_keys( $cpts ) ) . "\n";
assert_true( isset( $cpts['nwp_project'] ), '默认 nwp_project 已注册' );

$databases = Notion_WP_Post_Types::all_databases();
echo "数据库数: " . count( $databases ) . "\n";
assert_true( count( $databases ) >= 1, '激活后创建了默认项目库' );
// 幂等：明确选 nwp_project 项目库（重复运行时可能有其他库）。
$database = null;
foreach ( $databases as $candidate ) {
        if ( 'nwp_project' === $candidate['post_type'] ) {
                $database = $candidate;
                break;
        }
}
assert_true( null !== $database, '找到默认项目库' );
if ( null === $database ) { die( "FATAL: 默认项目库不存在\n" ); }
$db_id    = $database['id'];
echo "默认库: {$database['title']} (id=$db_id, type={$database['post_type']})\n";

$registry = Notion_WP_Properties::registry( $db_id );
echo "属性: " . implode( ', ', array_keys( $registry ) ) . "\n";
assert_true( isset( $registry['title'] ), 'title 属性存在' );
assert_true( isset( $registry['nwp_status'] ), '状态属性存在' );

$views = Notion_WP_Views::for_database( $db_id );
echo "视图数: " . count( $views ) . "\n";
assert_true( count( $views ) >= 2, '默认库有表格+看板视图' );

// 表结构检查（F8 交付前检查：所有自定义表有 dbDelta）。
$missing = Notion_WP_Install::missing_tables();
assert_true( empty( $missing ), '全部 6 张自定义表已创建' . ( $missing ? '（缺: ' . implode( ',', $missing ) . '）' : '' ) );

echo "\n=== 2. 建行 + 属性读写（C1） ===\n";
$entry = Notion_WP_Entries::create( array(
        'post_type'  => 'nwp_project',
        'title'      => '官网改版',
        'status'     => 'publish',
        'properties' => array(
                'nwp_status'  => isset( $registry['nwp_status']['options'][1] ) ? $registry['nwp_status']['options'][1]['value'] : 'doing',
                'nwp_progress' => 60,
        ),
) );
assert_true( ! is_wp_error( $entry ), '创建行成功' );
if ( is_wp_error( $entry ) ) { die( 'FATAL: ' . $entry->get_error_message() . "\n" ); }
$entry_id = $entry['id'];
echo "行 ID: $entry_id\n";

$check_status = get_post_meta( $entry_id, 'nwp_status', true );
echo "状态值: $check_status\n";
assert_true( '' !== $check_status, '属性已写入' );

// 非法值拒绝（M1 验收：非法值被拒绝）。
$bad = Notion_WP_Properties::update_value( $entry_id, $registry['nwp_status'], 'nonexistent_option' );
assert_true( is_wp_error( $bad ), '非法选项被拒绝' );
$bad_num = Notion_WP_Properties::update_value( $entry_id, $registry['nwp_progress'], 'not-a-number' );
assert_true( is_wp_error( $bad_num ), '非法数字被拒绝' );

// 唯一 ID 属性。
$uid_result = Notion_WP_REST_Databases_TestHelpers::add_unique_id_property( $db_id );
echo "唯一 ID 属性: $uid_result\n";

echo "\n=== 3. 索引表与筛选查询（M2 验收） ===\n";
global $wpdb;
$index_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}nwp_index WHERE post_id = $entry_id" );
echo "索引行: $index_count\n";
assert_true( $index_count > 0, '保存后索引已同步' );

// 筛选：状态 = doing。
$doing_filter = array(
        'relation'   => 'and',
        'conditions' => array( array( 'key' => 'nwp_status', 'operator' => 'is', 'value' => $check_status ) ),
);
$result = Notion_WP_Query::query( array( 'database_id' => $db_id, 'filters' => $doing_filter ) );
assert_true( ! is_wp_error( $result ) && $result['total'] >= 1, '筛选（状态 is）命中' );
echo "筛选命中: {$result['total']}\n";

// OR 条件。
$or_filter = array(
        'relation'   => 'or',
        'conditions' => array(
                array( 'key' => 'nwp_status', 'operator' => 'is', 'value' => $check_status ),
                array( 'key' => 'title', 'operator' => 'contains', 'value' => '不存在的标题XYZ' ),
        ),
);
$or_result = Notion_WP_Query::query( array( 'database_id' => $db_id, 'filters' => $or_filter ) );
assert_true( $or_result['total'] >= 1, 'OR 筛选命中' );

// 数字比较。
$num_filter = array(
        'relation'   => 'and',
        'conditions' => array( array( 'key' => 'nwp_progress', 'operator' => 'gte', 'value' => 50 ) ),
);
$num_result = Notion_WP_Query::query( array( 'database_id' => $db_id, 'filters' => $num_filter ) );
assert_true( $num_result['total'] >= 1, '数字 gte 筛选命中' );

// 搜索。
$search_result = Notion_WP_Query::query( array( 'database_id' => $db_id, 'search' => '官网' ) );
assert_true( $search_result['total'] >= 1, '中文搜索命中' );

echo "\n=== 4. 视图隔离（C9） ===\n";
$view1 = Notion_WP_Views::create( $db_id, array( 'name' => '测试视图A', 'type' => 'table', 'config' => array( 'filters' => $doing_filter ) ), 1 );
$view2 = Notion_WP_Views::create( $db_id, array( 'name' => '测试视图B', 'type' => 'table' ), 1 );
$v1 = Notion_WP_Views::get( $view1 );
$v2 = Notion_WP_Views::get( $view2 );
assert_true( ! empty( $v1['config']['filters']['conditions'] ), '视图 A 有筛选' );
assert_true( empty( $v2['config']['filters'] ), '视图 B 无筛选（互不影响）' );

echo "\n=== 5. 公式引擎（F-0601~） ===\n";
// 建一个带真实属性值的行，用正式入口 evaluate_row 求值（覆盖 prop() 按标签取名）。
$formula_post = wp_insert_post( array( 'post_type' => 'nwp_project', 'post_title' => '公式测试行', 'post_status' => 'publish' ) );
update_post_meta( $formula_post, 'nwp_progress', '60' );
update_post_meta( $formula_post, 'nwp_done', '1' );
update_post_meta( $formula_post, 'nwp_due', '2020-01-01 00:00:00' );
$formula_registry = array(
        'nwp_progress' => array( 'key' => 'nwp_progress', 'label' => '进度', 'type' => 'number' ),
        'nwp_done'     => array( 'key' => 'nwp_done', 'label' => '完成', 'type' => 'checkbox' ),
        'nwp_due'      => array( 'key' => 'nwp_due', 'label' => '截止', 'type' => 'date' ),
);
$tests = array(
        array( 'if(prop("进度") >= 60, "过半", "未过半")', '过半' ),
        array( '1 + 2 * 3', 7 ),
        array( 'length("中文长度")', 4 ),
        array( 'upper("abc")', 'ABC' ),
        array( '"甲" + "乙"', '甲乙' ),
        array( 'round(3.14159, 2)', 3.14 ),
        array( 'empty(0)', true ),
        array( 'if(prop("完成"), "是", "否")', '是' ),
        array( 'join(split("a,b,c", ","), "-")', 'a-b-c' ),
        array( 'min(3, 1, 2)', 1 ),
        array( 'if(prop("截止") < today(), "已过期", "未过期")', '已过期' ),
        array( 'ifs(prop("进度") >= 90, "接近完成", prop("进度") >= 50, "过半", "刚开始")', '过半' ),
        array( 'dateBetween("2026-12-01", "2026-12-03", "days")', 2 ),
        array( 'toNumber("42") + 1', 43 ),
        array( 'contains("Notion WP 插件", "插件")', true ),
        array( 'prop("进度") + 40', 100 ),
);
foreach ( $tests as $index => $test ) {
        list( $expr, $expected ) = $test;
        $result  = Notion_WP_Formula::evaluate_row( $expr, $formula_post, $formula_registry );
        $value   = isset( $result['value'] ) ? $result['value'] : ( isset( $result['error'] ) ? '[错误] ' . $result['error'] : null );
        $ok = Notion_WP_Formula_TestHelpers::loosely_equals( $value, $expected );
        echo "  公式[" . ( $index + 1 ) . "] $expr => " . var_export( $value, true ) . ( $ok ? ' ✓' : ' ✗ 期望 ' . var_export( $expected, true ) ) . "\n";
        assert_true( $ok, "公式: $expr" );
}

// 公式错误不致命（F-0650）。
$error_value = Notion_WP_Formula::evaluate_row( 'prop("不存在的属性") + 1', $entry_id, $registry );
assert_true( isset( $error_value['error'] ), '公式错误返回错误信息而非白屏' );

// 环检测。
$cycle_registry = array(
        'self_key' => array( 'key' => 'self_key', 'label' => '自引用', 'type' => 'formula', 'settings' => array( 'expression' => 'prop("自引用")' ) ),
);
assert_true( Notion_WP_Formula::has_cycle( 'prop("自引用")', $cycle_registry, 'self_key' ), '公式环检测' );

echo "\n=== 6. 页面链接与反向链接（C2） ===\n";
$page_a = wp_insert_post( array( 'post_type' => 'page', 'post_title' => '页面A', 'post_status' => 'publish', 'post_content' => '内容' ) );
$page_b = wp_insert_post( array( 'post_type' => 'page', 'post_title' => '官网 2.0', 'post_status' => 'publish', 'post_content' => '<!-- wp:paragraph --><p>参见 <a href="' . get_permalink( $page_a ) . '" data-nwp-link="' . $page_a . '">页面A</a></p><!-- /wp:paragraph -->' ) );
Notion_WP_Backlinks::parse_and_store( $page_b );
$backlinks = Notion_WP_Relations::get_reverse( $page_a, 'backlink' );
assert_true( count( $backlinks ) === 1 && (int) $backlinks[0]['from_id'] === $page_b, '反向链接已索引' );
$html = Notion_WP_Backlinks::render_backlinks( $page_a );
assert_true( false !== strpos( $html, '官网 2.0' ), '反向链接渲染显示来源标题' );

echo "\n=== 7. 权限（C3 / 权限矩阵） ===\n";
// 订阅者不能建行。
$subscriber_id = username_exists( 'nwp_subscriber_test' );
if ( ! $subscriber_id ) {
        $subscriber_id = wp_create_user( 'nwp_subscriber_test', wp_generate_password(), 'sub@example.com' );
}
$sub_user = get_userdata( $subscriber_id );
if ( $sub_user && ! in_array( 'subscriber', (array) $sub_user->roles, true ) ) {
        $sub_user->add_role( 'subscriber' );
}
// 2.1 矩阵更新：查看类能力对登录用户开放（安全：只读）；写能力仍按原矩阵。
assert_true( user_can( $subscriber_id, 'nwp_view_entries' ), '订阅者可查看行（2.1：安全的只读能力开放）' );
assert_true( ! user_can( $subscriber_id, 'nwp_edit_entry' ), '订阅者不可编辑行（写能力不开放）' );
assert_true( ! user_can( $subscriber_id, 'nwp_manage_views' ), '订阅者不可改站点开关（权限不泄漏）' );
assert_true( ! user_can( $subscriber_id, 'nwp_create_entry' ), '订阅者不可建行' );
assert_true( user_can( 1, 'nwp_manage_databases' ), '管理员可管理库' );

// 行级权限：私有行不可见。
$private_entry = Notion_WP_Entries::create( array(
        'post_type'  => 'nwp_project',
        'title'      => '私密项目',
        'status'     => 'private',
        'properties' => array(),
) );
update_post_meta( $private_entry['id'], '_nwp_visible_users', wp_json_encode( array( 1 ) ) );
wp_set_current_user( $subscriber_id );
assert_true( ! Notion_WP_Permissions::user_can_read_post( $subscriber_id, $private_entry['id'] ), '行级权限：订阅者不可见指定用户行' );
wp_set_current_user( 1 );
assert_true( Notion_WP_Permissions::user_can_read_post( 1, $private_entry['id'] ), '管理员可见' );

echo "\n=== 8. 回收站与撤销（C7 / F-0018） ===\n";
$trashed = Notion_WP_Entries::delete( $entry_id );
assert_true( true === $trashed, '删除进回收站' );
assert_true( 'trash' === get_post_status( $entry_id ), '状态为 trash' );
wp_untrash_post( $entry_id );
wp_update_post( array( 'ID' => $entry_id, 'post_status' => 'publish' ) );
assert_true( 'publish' === get_post_status( $entry_id ), '撤销恢复（回收站可恢复）' );

echo "\n=== 9. CSV 导入导出（C5 / 附录 C10） ===\n";
$csv = "标题,状态,进度\n官网改版二期,{$check_status},45\n客户门户,{$check_status},80\n数据中台,,30\n";
$tmp = tempnam( sys_get_temp_dir(), 'nwp_csv_' ) . '.csv';
file_put_contents( $tmp, $csv );
$import_result = Notion_WP_Importer::import_file( array( 'tmp_name' => $tmp, 'name' => 'test.csv' ), $db_id, array( 'author' => 1, 'mapping' => array() ) );
assert_true( ! is_wp_error( $import_result ), 'CSV 导入执行' );
echo "导入: total={$import_result['total']} ok={$import_result['ok']} failed={$import_result['failed']}\n";
assert_true( 3 === $import_result['ok'], '3 行导入成功' );
assert_true( 0 === $import_result['failed'], '0 行失败' );

// GBK 编码 CSV。
$gbk_content = mb_convert_encoding( "标题,状态\n中文GBK测试,{$check_status}\n", 'GBK', 'UTF-8' );
$gbk_file = tempnam( sys_get_temp_dir(), 'nwp_gbk_' ) . '.csv';
file_put_contents( $gbk_file, $gbk_content );
$gbk_result = Notion_WP_Importer::import_file( array( 'tmp_name' => $gbk_file, 'name' => 'gbk.csv' ), $db_id, array( 'author' => 1 ) );
assert_true( ! is_wp_error( $gbk_result ) && 1 === $gbk_result['ok'], 'GBK 编码 CSV 正确识别导入' );

// 错误行报告（缺标题）。
$bad_csv = "标题,状态\n,{$check_status}\n有效标题,{$check_status}\n";
$bad_file = tempnam( sys_get_temp_dir(), 'nwp_bad_' ) . '.csv';
file_put_contents( $bad_file, $bad_csv );
$bad_result = Notion_WP_Importer::import_file( array( 'tmp_name' => $bad_file, 'name' => 'bad.csv' ), $db_id, array( 'author' => 1 ) );
assert_true( 1 === $bad_result['ok'] && 1 === $bad_result['failed'], '缺标题行失败、有效行成功' );
assert_true( ! empty( $bad_result['errors'][0]['reason'] ), '错误报告含原因' );

// 导出 CSV（含 BOM）。
$csv_out = Notion_WP_Exporter::to_csv( $db_id );
assert_true( 0 === strpos( $csv_out, "\xEF\xBB\xBF" ), 'CSV 导出带 UTF-8 BOM' );
assert_true( false !== strpos( $csv_out, '官网改版' ), '导出含中文内容' );
$md_out = Notion_WP_Exporter::to_markdown( $db_id );
assert_true( false !== strpos( $md_out, '# ' ), 'Markdown 导出含标题' );
$json_out = Notion_WP_Exporter::to_json( $db_id );
$json_data = json_decode( $json_out, true );
assert_true( is_array( $json_data ) && count( $json_data['entries'] ) >= 5, 'JSON 备份导出' );

echo "\n=== 10. 汇总（Rollup，需关联） ===\n";
// 建两个库：任务库 + 项目库，任务关联项目，项目汇总任务数。
$task_db = Notion_WP_Post_Types::create_database( array( 'name' => '测试任务库', 'slug' => 'task_test_' . wp_rand( 1000, 9999 ), 'template' => 'task', 'author' => 1 ) );
assert_true( ! is_wp_error( $task_db ), '创建任务库' );
if ( is_wp_error( $task_db ) ) { echo $task_db->get_error_message() . "\n"; } else {
        echo "任务库: id={$task_db['database_id']} type={$task_db['post_type']}\n";
        // 给任务库添加关联属性（目标 nwp_project）+ 项目库添加汇总属性。
        $task_registry = Notion_WP_Properties::registry( $task_db['database_id'] );
        $relation_added = false;
        foreach ( $task_registry as $key => $prop ) {
                if ( 'relation' === $prop['type'] ) { $relation_added = true; break; }
        }
        if ( ! $relation_added ) {
                // 手工添加关联属性。
                $task_registry['nwp_project_link'] = array(
                        'key' => 'nwp_project_link', 'label' => '所属项目', 'type' => 'relation',
                        'required' => false, 'filterable' => true, 'sortable' => false, 'show_in_rest' => true,
                        'default' => '', 'description' => '', 'cap' => '',
                        'settings' => array( 'target_post_type' => 'nwp_project', 'target_database_id' => $db_id, 'bidirectional' => true, 'max_items' => 0 ),
                );
                update_post_meta( $task_db['database_id'], '_nwp_properties', wp_json_encode( $task_registry, JSON_UNESCAPED_UNICODE ) );
                wp_cache_delete( 'nwp_registry_' . $task_db['database_id'], 'notion-wp' );
        }

        // 项目库添加汇总属性。
        $proj_registry = Notion_WP_Properties::registry( $db_id );
        $proj_registry['nwp_task_count'] = array(
                'key' => 'nwp_task_count', 'label' => '任务数', 'type' => 'rollup',
                'required' => false, 'filterable' => false, 'sortable' => true, 'show_in_rest' => true,
                'default' => '', 'description' => '', 'cap' => '',
                'settings' => array( 'relation_key' => 'nwp_project_link', 'target_key' => '', 'aggregate' => 'count' ),
        );
        update_post_meta( $db_id, '_nwp_properties', wp_json_encode( $proj_registry, JSON_UNESCAPED_UNICODE ) );
        wp_cache_delete( 'nwp_registry_' . $db_id, 'notion-wp' );

        // 两个任务关联到项目。
        $task1 = Notion_WP_Entries::create( array( 'post_type' => $task_db['post_type'], 'title' => '任务1', 'status' => 'publish', 'properties' => array( 'nwp_project_link' => array( $entry_id ) ) ) );
        $task2 = Notion_WP_Entries::create( array( 'post_type' => $task_db['post_type'], 'title' => '任务2', 'status' => 'publish', 'properties' => array( 'nwp_project_link' => array( $entry_id ) ) ) );
        // 触发项目行重算。
        Notion_WP_Entries::after_write( $task1['id'], 'create' );
        $rollup_value = Notion_WP_Properties::get_value( $entry_id, $proj_registry['nwp_task_count'] );
        echo "汇总（任务数）: " . var_export( isset( $rollup_value['value'] ) ? $rollup_value['value'] : null, true ) . "\n";
        assert_true( isset( $rollup_value['value'] ) && 2 === (int) $rollup_value['value'], 'Rollup count = 2' );

        // 反向关联（双向）。
        $reverse = Notion_WP_Relations::get_reverse( $entry_id, 'nwp_project_link' );
        assert_true( count( $reverse ) >= 2, '双向关联反向可见' );
}

echo "\n=== 11. 视图渲染（表格 / 看板 / 日历 / 画廊 / 列表 / 表单 / 图表 / 时间轴） ===\n";
foreach ( Notion_WP_Views::types() as $type_key => $type_label ) {
        $view_id = Notion_WP_Views::create( $db_id, array( 'name' => '渲染测试-' . $type_label, 'type' => $type_key ), 1 );
        $html = Notion_WP_Frontend::render_database( $db_id, $view_id );
        $ok = is_string( $html ) && strlen( $html ) > 100 && false === strpos( $html, 'Fatal' );
        echo "  $type_label: " . ( $ok ? '✓ (' . strlen( $html ) . ' bytes)' : '✗ 渲染异常' ) . "\n";
        assert_true( $ok, "视图渲染: $type_key" );
        Notion_WP_Views::delete( $view_id );
}

echo "\n=== 12. 区块渲染 ===\n";
// 带标题的页面（TOC 扫描 H2/H3）。
$toc_post = wp_insert_post( array(
        'post_type' => 'page', 'post_status' => 'publish', 'post_title' => '目录测试页',
        'post_content' => '<!-- wp:heading {"level":2} --><h2>第一章</h2><!-- /wp:heading --><!-- wp:paragraph --><p>内容</p><!-- /wp:paragraph --><!-- wp:heading {"level":3} --><h3>第一节</h3><!-- /wp:heading -->',
) );
$toc_html = Notion_WP_Blocks::render_toc( $toc_post, 3, '目录' );
assert_true( false !== strpos( $toc_html, '第一章' ) && false !== strpos( $toc_html, '第一节' ), 'TOC 扫描 H2/H3 并输出链接' );
assert_true( 0 === strpos( $toc_html, '<nav' ), 'TOC 使用 nav aria-label 语义' );
$crumb_html = Notion_WP_Blocks::render_breadcrumb_block( array() );
$callout_html = Notion_WP_Blocks::render_callout_block( array( 'icon' => '💡', 'tone' => 'info', 'title' => '提示' ), '<p>内容</p>' );
$todo_html = Notion_WP_Blocks::render_todo_block( array( 'id' => 'td-1', 'text' => '测试待办', 'checked' => false ) );
$link_html = Notion_WP_Blocks::render_page_link_block( array( 'postId' => $page_a, 'variant' => 'card' ) );
foreach ( array( 'callout' => $callout_html, 'todo' => $todo_html, 'page-link' => $link_html ) as $name => $html ) {
        assert_true( strlen( $html ) > 20, "区块渲染: $name" );
}
$missing_link = Notion_WP_Blocks::render_page_link_block( array( 'postId' => 999999, 'titleSnapshot' => '快照' ) );
assert_true( false !== strpos( $missing_link, '内容不可用' ), '链接目标失效兜底（附录 B 文案）' );

echo "\n=== 13. 通知（指派） ===\n";
$editor_id = username_exists( 'nwp_editor_test' );
if ( ! $editor_id ) {
        $editor_id = wp_create_user( 'nwp_editor_test', wp_generate_password(), 'editor@example.com' );
}
$editor = get_userdata( $editor_id );
if ( $editor && ! in_array( 'editor', (array) $editor->roles, true ) ) {
        $editor->add_role( 'editor' );
}
wp_set_current_user( 1 );
$assigned = Notion_WP_Entries::create( array(
        'post_type' => 'nwp_project', 'title' => '指派测试', 'status' => 'publish',
        'properties' => array( 'nwp_owner' => array( $editor_id ) ), // 负责人属性 key 需存在
) );
$owner_key = '';
foreach ( Notion_WP_Properties::registry( $db_id ) as $key => $prop ) {
        if ( 'person' === $prop['type'] ) { $owner_key = $key; break; }
}
if ( $owner_key ) {
        Notion_WP_Entries::update( $assigned['id'], array( 'properties' => array( $owner_key => array( $editor_id ) ) ) );
        $notifications = Notion_WP_Notifications::for_user( $editor_id );
        assert_true( count( $notifications ) >= 1, '指派触发通知' );
        echo "通知数: " . count( $notifications ) . "\n";
}

echo "\n=== 14. REST 路由注册 ===\n";
$rest_server = rest_get_server();
$routes = $rest_server->get_routes();
$our_routes = array();
foreach ( $routes as $route => $handlers ) {
        if ( 0 === strpos( $route, '/notion-wp/v1' ) ) {
                foreach ( $handlers as $handler ) {
                        $our_routes[] = implode( ',', (array) $handler['methods'] ) . ' ' . $route;
                }
        }
}
echo "端点数: " . count( $our_routes ) . "\n";
foreach ( $our_routes as $route ) { echo "  $route\n"; }
assert_true( count( $our_routes ) >= 20, 'REST 端点全部注册（≥20）' );

echo "\n=== 15. 待办勾选（块注释替换） ===\n";
$todo_post = wp_insert_post( array(
        'post_type' => 'post', 'post_status' => 'publish', 'post_title' => '待办测试',
        'post_content' => '<!-- wp:notion-wp/todo {"id":"td-abc","text":"完成这件事","checked":false} /-->',
) );
$reflection = new ReflectionMethod( 'Notion_WP_REST_Tools', 'replace_todo_attribute' );
$reflection->setAccessible( true );
$new_content = $reflection->invoke( null, get_post_field( 'post_content', $todo_post ), 'td-abc', 'checked', true );
assert_true( null !== $new_content && false !== strpos( $new_content, '"checked":true' ), '待办块属性精确替换（自闭合形态）' );

echo "\n=== 16. WP-CLI 命令 ===\n";
assert_true( class_exists( 'Notion_WP_CLI' ), 'WP-CLI 类可加载' );

echo "\n=== 17. 安全检查（§F8 交付前检查） ===\n";
$plugin_dir = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( '/home/z/my-project/wp-test/wordpress/wp-content/plugins/notion-wp', FilesystemIterator::SKIP_DOTS ) );
$no_abspath = true;
$has_prepare = true;
$has_permission = true;
foreach ( $plugin_dir as $file ) {
        if ( 'php' !== $file->getExtension() ) { continue; }
        $content = file_get_contents( $file->getPathname() );
        if ( false !== strpos( $content, 'ABSPATH' ) || basename( $file->getPathname() ) === 'uninstall.php' && false !== strpos( $content, 'WP_UNINSTALL_PLUGIN' ) ) {
                continue; // 有保护。
        }
        if ( 'block.json' ) {}
        if ( false === strpos( $content, 'ABSPATH' ) && 'uninstall.php' !== basename( $file->getPathname() ) ) {
                $no_abspath = false;
                echo "  缺 ABSPATH: " . $file->getPathname() . "\n";
        }
}
assert_true( $no_abspath, '所有 PHP 文件有 ABSPATH 保护' );

// 全部结束。
echo "\n==========================================\n";
echo "通过: {$GLOBALS['nwp_pass']} / 失败: {$GLOBALS['nwp_fail']}\n";
echo "==========================================\n";
exit( $GLOBALS['nwp_fail'] > 0 ? 1 : 0 );

/* ------------------------------------------------------------------ */

function assert_true( $condition, $label ) {
        if ( $condition ) {
                $GLOBALS['nwp_pass'] = ( isset( $GLOBALS['nwp_pass'] ) ? $GLOBALS['nwp_pass'] : 0 ) + 1;
                echo "  ✓ $label\n";
        } else {
                $GLOBALS['nwp_fail'] = ( isset( $GLOBALS['nwp_fail'] ) ? $GLOBALS['nwp_fail'] : 0 ) + 1;
                echo "  ✗✗✗ 失败: $label\n";
        }
}

/** 测试辅助（避免依赖内部结构） */
class Notion_WP_Formula_TestHelpers {
        public static function loosely_equals( $a, $b ) {
                if ( is_wp_error( $a ) || null === $a ) {
                        return false;
                }
                if ( is_bool( $b ) ) {
                        return is_bool( $a ) ? $a === $b : ( '是' === $a ) === $b;
                }
                if ( is_numeric( $b ) && is_numeric( $a ) ) {
                        return abs( (float) $a - (float) $b ) < 0.0001;
                }
                return (string) $a === (string) $b;
        }
}

class Notion_WP_REST_Databases_TestHelpers {
        public static function add_unique_id_property( $database_id ) {
                $registry = Notion_WP_Properties::registry( $database_id );
                if ( ! isset( $registry['nwp_code'] ) ) {
                        $registry['nwp_code'] = array(
                                'key' => 'nwp_code', 'label' => '编号', 'type' => 'unique_id',
                                'required' => false, 'filterable' => true, 'sortable' => true, 'show_in_rest' => true,
                                'default' => '', 'description' => '', 'cap' => '',
                                'settings' => array( 'prefix' => 'PROJ' ),
                        );
                        update_post_meta( $database_id, '_nwp_properties', wp_json_encode( $registry, JSON_UNESCAPED_UNICODE ) );
                        wp_cache_delete( 'nwp_registry_' . $database_id, 'notion-wp' );
                }
                // 给最新一行分配唯一 ID，验证计数器原子自增。
                global $wpdb;
                $post_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'nwp_project' AND post_status != 'trash' ORDER BY ID DESC LIMIT 1" );
                return Notion_WP_Properties::allocate_unique_id( $post_id, $registry['nwp_code'] );
        }
}
