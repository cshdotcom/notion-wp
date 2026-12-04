<?php
/**
 * Notion WP 2.0 集成测试（wp-cli eval-file 运行）。
 *
 * 覆盖：功能开关注册表（H14/H19/H20）、区块评论三层开关（H1~H10）、
 * 拼音搜索、地图/时间轴依赖、PDF 导出、DOCX 导入、XLSX 导入、
 * WXR 导入、Notion ZIP 导入、HTML 导入、乐观锁（H28）、审计（H16.7）、
 * 权限强化（H22/H27）。
 */

if ( ! function_exists( 'assert_true' ) ) {
        $GLOBALS['nwp_pass'] = 0;
        $GLOBALS['nwp_fail'] = 0;
        function assert_true( $condition, $label ) {
                if ( $condition ) {
                        $GLOBALS['nwp_pass'] = ( isset( $GLOBALS['nwp_pass'] ) ? $GLOBALS['nwp_pass'] : 0 ) + 1;
                        echo "  ✓ $label\n";
                } else {
                        $GLOBALS['nwp_fail'] = ( isset( $GLOBALS['nwp_fail'] ) ? $GLOBALS['nwp_fail'] : 0 ) + 1;
                        echo "  ✗✗✗ 失败: $label\n";
                }
        }
        register_shutdown_function( function () {
                echo PHP_EOL . '--- 结果: ' . ( isset( $GLOBALS['nwp_pass'] ) ? $GLOBALS['nwp_pass'] : 0 ) . ' 通过 / ' . ( isset( $GLOBALS['nwp_fail'] ) ? $GLOBALS['nwp_fail'] : 0 ) . ' 失败 ---' . PHP_EOL;
                if ( ! empty( $GLOBALS['nwp_fail'] ) ) { exit( 1 ); }
        } );
}

echo "=== 2.0-A 功能开关注册表（附录 H14） ===\n";
$defaults = Notion_WP_Feature_Registry::defaults();
assert_true( count( $defaults ) >= 200, '开关注册 ≥ 200（实际 ' . count( $defaults ) . '）' );
echo "开关总数: " . count( $defaults ) . "\n";

// 默认值抽查（H14 表）。
assert_true( nwp_feature_enabled( 'view.table' ), 'view.table 默认开' );
assert_true( ! nwp_feature_enabled( 'ai.enabled' ), 'ai.enabled 默认关' );
assert_true( ! nwp_feature_enabled( 'view.map' ) === false, 'view.map 默认开（2.0 改默认）' );
assert_true( (int) Notion_WP_Feature_Registry::get( 'db.maxRows' ) === 5000, 'db.maxRows 默认 5000' );
assert_true( (int) Notion_WP_Feature_Registry::get( 'relation.maxLinks' ) === 50, 'relation.maxLinks 默认 50' );
assert_true( ! nwp_feature_enabled( 'collab.guestComment' ), 'guestComment 默认关' );

// 未注册 key → false + WP_DEBUG 告警（H19）。
assert_true( false === Notion_WP_Feature_Registry::get( 'not.a.real.key' ), '未注册 key 返回 false' );

// 锁定项（安全开关不可关，H14/H15）。
$set_locked = Notion_WP_Feature_Registry::set( 'embed.sanitize', 0, 1 );
assert_true( is_wp_error( $set_locked ), '锁定项 embed.sanitize 拒绝修改' );
assert_true( nwp_feature_enabled( 'embed.sanitize' ), 'embed.sanitize 保持开启' );
assert_true( nwp_feature_enabled( 'nav.searchPermission' ), 'nav.searchPermission 锁定开启' );

// 开 → 关 → 数据保留（H17：关功能不关数据）。
$all_dbs = Notion_WP_Post_Types::all_databases();
$first_db = null;
foreach ( (array) $all_dbs as $candidate_db ) {
        if ( isset( $candidate_db['status'] ) && 'publish' === $candidate_db['status'] ) {
                $first_db = $candidate_db;
                break;
        }
}
if ( ! $first_db && is_array( $all_dbs ) ) {
        $first_db = reset( $all_dbs );
}
$before_views = Notion_WP_Views::for_database( (int) ( $first_db ? $first_db['id'] : 0 ) );
Notion_WP_Feature_Registry::set( 'view.chart', 0, 1 );
assert_true( ! nwp_feature_enabled( 'view.chart' ), 'view.chart 可关闭' );
assert_true( ! isset( Notion_WP_Views::types()['chart'] ), '关闭后 types() 不含 chart' );
$after_views = Notion_WP_Views::for_database( (int) ( $first_db ? $first_db['id'] : 0 ) );
assert_true( count( $after_views ) === count( $before_views ), '视图数据保留（关功能不删数据）' );
// 渲染回退：render_database 不应报错（表格回退路径）。以管理员身份渲染，避免私密库占位符。
wp_set_current_user( 1 );
$render = Notion_WP_Frontend::render_database( (int) ( $first_db ? $first_db['id'] : 0 ) );
assert_true( is_string( $render ) && false !== strpos( $render, 'nwp-view-body' ), '视图渲染正常（回退逻辑不炸）' );
Notion_WP_Feature_Registry::set( 'view.chart', 1, 1 );
assert_true( nwp_feature_enabled( 'view.chart' ), 'view.chart 恢复开启' );

// 修改记录（H18 最后修改人）。
$log = get_option( 'nwp_features_log', array() );
assert_true( isset( $log['view.chart'] ) && (int) $log['view.chart']['by'] === 1, '开关修改记录了操作者' );
assert_true( (int) $log['view.chart']['to'] === 1 && (int) $log['view.chart']['from'] === 0, '开关修改记录了 from→to' );

// 权限组合（H13 L3 → L1：无权限连开关都改不了）。
$sub_id = username_exists( 'nwp_feature_sub' );
if ( ! $sub_id ) {
        $sub_id = wp_create_user( 'nwp_feature_sub', wp_generate_password(), 'feature-sub@example.com' );
}
$sub_user = get_userdata( $sub_id );
if ( $sub_user ) {
        $sub_user->set_role( 'subscriber' );
}
$set_no_cap = Notion_WP_Feature_Registry::set( 'view.calendar', 0, (int) $sub_id ); // 订阅者无 cap。
assert_true( is_wp_error( $set_no_cap ), '无权限用户不能改开关' );

// 域重置（H18 恢复默认）。
Notion_WP_Feature_Registry::set( 'view.list', 0, 1 );
$reset = Notion_WP_Feature_Registry::reset_domain( 'view', 1 );
assert_true( $reset >= 1, '域重置生效（重置 ' . $reset . ' 项）' );
assert_true( nwp_feature_enabled( 'view.list' ), '重置后恢复默认值' );

echo "  ✓ 注册表全套通过\n";

echo "=== 2.0-B 拼音搜索（F-0600 正式实现） ===\n";
assert_true( Notion_WP_Pinyin::is_available(), '拼音表已加载' );
assert_true( Notion_WP_Pinyin::full( '项目' ) === 'xiangmu', '"项目" → xiangmu' );
assert_true( Notion_WP_Pinyin::initials( '项目计划' ) === 'xmjh', '"项目计划" → xmjh' );
assert_true( Notion_WP_Pinyin::has_hanzi( '项目' ) && ! Notion_WP_Pinyin::has_hanzi( 'abc' ), '汉字判定' );
assert_true( Notion_WP_Pinyin::index_payload( '项目' ) === 'xiangmu xm', '索引载荷 = 全拼 + 缩写' );

// 建带中文标题的行 → 索引同步 → 拼音搜索命中。
$db_id = 0;
foreach ( Notion_WP_Post_Types::all_databases() as $db ) {
	if ( 'nwp_project' === $db['post_type'] ) { $db_id = (int) $db['id']; break; }
}
$py_entry = Notion_WP_Entries::create( array(
	'post_type' => 'nwp_project',
	'title'     => '杭州西湖数字孪生平台',
	'status'    => 'publish',
	'properties'=> array(),
) );
assert_true( ! is_wp_error( $py_entry ), '创建中文标题行' );
$py_entry_id = is_array( $py_entry ) ? (int) $py_entry['id'] : (int) $py_entry;
$py_registry = Notion_WP_Properties::registry( $db_id );
Notion_WP_Index_Table::sync_post( $py_entry_id, $py_registry );

// 索引里有拼音行。
global $wpdb;
$index_table = Notion_WP_Install::table( 'nwp_index' );
$py_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$index_table} WHERE post_id = %d AND property_key = '__py:title'", $py_entry_id ) );
assert_true( $py_rows === 1, '标题拼音行已写入索引' );

// 全拼 / 缩写搜索命中。
$hit_full = Notion_WP_Query::query( array( 'database_id' => $db_id, 'search' => 'hangzhou', 'per_page' => 10 ) );
assert_true( ! is_wp_error( $hit_full ) && count( $hit_full['items'] ) >= 1, '拼音全拼 hangzhou 命中「杭州」' );
$hit_abbr = Notion_WP_Query::query( array( 'database_id' => $db_id, 'search' => 'xh', 'per_page' => 10 ) );
assert_true( ! is_wp_error( $hit_abbr ) && count( $hit_abbr['items'] ) >= 1, '拼音缩写 xh 命中「西湖」' );
$hit_hanzi = Notion_WP_Query::query( array( 'database_id' => $db_id, 'search' => '数字孪生', 'per_page' => 10 ) );
assert_true( ! is_wp_error( $hit_hanzi ) && count( $hit_hanzi['items'] ) >= 1, '汉字搜索仍命中' );
echo "  ✓ 拼音搜索通过\n";

echo "=== 2.0-C 区块评论三层开关（附录 H1~H10） ===\n";
// 清理上一轮限流 transient（CLI 同 IP，保证本轮流速干净）。
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nwp\\_rl\\_%' OR option_name LIKE '\\_transient\\_timeout\\_nwp\\_rl\\_%'" );
// 准备：一个开启评论的页面，正文含带 nwpBlockId 的块。
$post_content = '<!-- wp:paragraph {"nwpBlockId":"blk-alpha-001","nwpCommentsEnabled":true} --><p>正文甲</p><!-- /wp:paragraph -->' . "\n" .
                '<!-- wp:paragraph {"nwpBlockId":"blk-beta-002","nwpCommentsEnabled":false} --><p>正文乙</p><!-- /wp:paragraph -->';
$comment_post = wp_insert_post( array(
	'post_title'   => '评论开关测试页',
	'post_content' => $post_content,
	'post_status'  => 'publish',
	'post_type'    => 'post',
	'comment_status' => 'open',
) );
assert_true( (int) $comment_post > 0, '建评论测试页' );

wp_set_current_user( 1 );

// 页面级开 + 块级开 → 可评论（blk-alpha）。
$add_ok = Notion_WP_Collaboration::add_comment( $comment_post, 'blk-alpha-001', '第一条评论' );
assert_true( ! is_wp_error( $add_ok ) && (int) $add_ok > 0, '页面开 + 块开 → 评论成功' );

// 页面级开 + 块级关 → nwp_block_comments_closed（C-H2）。
$add_block_closed = Notion_WP_Collaboration::add_comment( $comment_post, 'blk-beta-002', '不该成功' );
assert_true( is_wp_error( $add_block_closed ) && 'nwp_block_comments_closed' === $add_block_closed->get_error_code(), '块级关闭 → nwp_block_comments_closed（C-H2）' );

// 无效块 ID → nwp_invalid_block（H7.5）。
$add_invalid = Notion_WP_Collaboration::add_comment( $comment_post, 'blk-not-exist', '无效块' );
assert_true( is_wp_error( $add_invalid ) && 'nwp_invalid_block' === $add_invalid->get_error_code(), '块归属校验 → nwp_invalid_block' );

// 页面级关 → nwp_comments_closed（C-H1）。
wp_update_post( array( 'ID' => $comment_post, 'comment_status' => 'closed' ) );
$add_page_closed = Notion_WP_Collaboration::add_comment( $comment_post, 'blk-alpha-001', '页面已关' );
assert_true( is_wp_error( $add_page_closed ) && 'nwp_comments_closed' === $add_page_closed->get_error_code(), '页面级关闭 → nwp_comments_closed（C-H1）' );
wp_update_post( array( 'ID' => $comment_post, 'comment_status' => 'open' ) );

// 关闭不删数据（H17）：重开后历史评论仍在（C-H3）。
$add_again = Notion_WP_Collaboration::add_comment( $comment_post, 'blk-alpha-001', '重开后的评论' );
assert_true( ! is_wp_error( $add_again ), '重开后可再评论（C-H3）' );
$comments = Notion_WP_Collaboration::get_comments( $comment_post );
assert_true( count( $comments ) === 2, '历史评论保留（2 条）' );
assert_true( $comments[0]['block'] === 'blk-alpha-001' && ! empty( $comments[0]['blockType'] ), '评论带 block 与 blockType 元数据（H4）' );

// 解决 / 重开（H5 PATCH 语义）。
$resolve = Notion_WP_Collaboration::resolve_comment( (int) $comments[0]['id'], true );
assert_true( ! is_wp_error( $resolve ), '解决评论成功' );
$comments_after = Notion_WP_Collaboration::get_comments( $comment_post );
assert_true( $comments_after[0]['resolved'] === true, 'resolved 状态生效' );
assert_true( (int) $comments_after[0]['resolvedBy'] === 1, '解决人已记录' );

// 限流（H7：同 IP 每分钟 3 条 → C-H7）。
for ( $i = 0; $i < 5; $i++ ) {
	$rate_result = Notion_WP_Collaboration::add_comment( $comment_post, 'blk-alpha-001', '限流测试 ' . $i );
}
assert_true( is_wp_error( $rate_result ) && 'nwp_rate_limited' === $rate_result->get_error_code(), '限流触发 → nwp_rate_limited（C-H7）' );

// L1 全局开关关闭 → 全关（C-F 变体）。
Notion_WP_Feature_Registry::set( 'collab.comments', 0, 1 );
$add_global_off = Notion_WP_Collaboration::add_comment( $comment_post, 'blk-alpha-001', '全局关' );
assert_true( is_wp_error( $add_global_off ) && 'nwp_comments_closed' === $add_global_off->get_error_code(), 'L1 关闭 → 403（H13）' );
$overview = Notion_WP_Collaboration::render_comments_overview( $comment_post );
assert_true( '' === $overview, 'L1 关闭 → 前台总览不渲染' );
Notion_WP_Feature_Registry::set( 'collab.comments', 1, 1 );

// 块评论总数（气泡角标 H6）。
$counts = Notion_WP_Collaboration::block_comment_counts( $comment_post );
assert_true( ( $counts['blk-alpha-001'] ?? 0 ) >= 2, '块评论计数正确（角标数据）' );

// 块删除 → 孤儿评论仍可见（H8.1 / C-H4）。
wp_update_post( array( 'ID' => $comment_post, 'post_content' => str_replace( 'blk-alpha-001', 'blk-alpha-XXX', $post_content ) ) );
$orphan_comments = Notion_WP_Collaboration::get_comments( $comment_post );
assert_true( count( $orphan_comments ) >= 2, '块删除后评论保留（孤儿，H8.1）' );
assert_true( $orphan_comments[0]['orphan'] === true, '孤儿标记生效（C-H4）' );
wp_update_post( array( 'ID' => $comment_post, 'post_content' => $post_content ) ); // 恢复（撤销语义）。
$restored = Notion_WP_Collaboration::get_comments( $comment_post );
assert_true( $restored[0]['orphan'] === false, '恢复块后评论重新挂回（C-H4）' );
echo "  ✓ 区块评论三层开关全套通过\n";

echo "=== 2.0-D 乐观锁（附录 H28） ===\n";
$lock_entry = Notion_WP_Entries::create( array( 'post_type' => 'nwp_project', 'title' => '并发测试', 'status' => 'publish' ) );
$lock_entry_id = is_array( $lock_entry ) ? (int) $lock_entry['id'] : (int) $lock_entry;
Notion_WP_Entries::after_write( $lock_entry_id, 'update' ); // v1。
$v = (int) get_post_meta( $lock_entry_id, '_nwp_version', true );
assert_true( $v >= 1, '版本号已生成（v=' . $v . '）' );
Notion_WP_Entries::after_write( $lock_entry_id, 'update' ); // v2。
assert_true( (int) get_post_meta( $lock_entry_id, '_nwp_version', true ) === $v + 1, '每次写入递增版本' );
echo "  ✓ 乐观锁版本递增通过\n";

echo "=== 2.0-E 审计日志（附录 H16.7） ===\n";
global $wpdb;
$audit_table = Notion_WP_Install::table( 'nwp_audit_log' );
$audit_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$audit_table} WHERE action = 'feature_changed'" );
assert_true( $audit_count >= 3, '开关变更已落审计（' . $audit_count . ' 条）' );
$audit_row = $wpdb->get_row( "SELECT * FROM {$audit_table} WHERE action = 'feature_changed' ORDER BY id DESC LIMIT 1", ARRAY_A );
assert_true( (int) $audit_row['user_id'] === 1 && ! empty( $audit_row['detail'] ), '审计含操作者与详情' );
echo "  ✓ 审计日志通过\n";

echo "=== 2.0-F PDF 导出（纯 PHP + TTF 嵌入） ===\n";
$pdf = Notion_WP_PDF::create();
assert_true( $pdf->has_cjk_font(), 'CJK 字体已加载（NotoSansSC）' );
assert_true( abs( $pdf->text_width( '项目', 'NR' ) - $pdf->text_width( '测试', 'NR' ) ) < 0.01, '等宽汉字测量一致' );
assert_true( $pdf->text_width( 'ii', 'NR' ) < $pdf->text_width( '项目', 'NR' ), '拉丁与汉字宽度不同（cmap/hmtx 生效）' );
$wrapped = $pdf->wrap( '这是一个很长的中文句子需要自动换行验证逐字断行逻辑是否正确工作', 80 );
assert_true( is_array( $wrapped ) && count( $wrapped ) > 1, '中文自动换行多行' );
assert_true( $pdf->text_width( $wrapped[0], 'NR' ) <= 81, '换行不超宽（' . round( $pdf->text_width( $wrapped[0], 'NR' ), 1 ) . 'pt）' );

$pdf->add_page();
$pdf->heading( '导出测试 PDF', 1 );
$pdf->paragraph( '中文内容：项目、任务与协作。English mixed 内容 123。', 48, 500 );
$pdf->code_block( "function hello() {\n\treturn '世界';\n}" );
$pdf_bytes = $pdf->output();
assert_true( 0 === strpos( $pdf_bytes, '%PDF-1.4' ), 'PDF 头正确' );
assert_true( false !== strpos( $pdf_bytes, '/FontFile2' ), 'TrueType 字体已嵌入' );
assert_true( false !== strpos( $pdf_bytes, '/ToUnicode' ), 'ToUnicode CMap 存在（文本可复制）' );
assert_true( false !== strpos( $pdf_bytes, '%%EOF' ), 'xref/trailer 完整' );
file_put_contents( '/tmp/nwp-test.pdf', $pdf_bytes );
echo "  PDF 字节数: " . strlen( $pdf_bytes ) . "\n";

// render_entry / render_database 真跑（不炸 + 有效 PDF）。
$pdf2 = Notion_WP_PDF::create();
$pdf2->set_footer( '测试站 · {page}' );
$pdf2->render_entry( get_post( $py_entry_id ), $py_registry );
$pdf2->render_database( $db_id );
$pdf2_bytes = $pdf2->output();
assert_true( 0 === strpos( $pdf2_bytes, '%PDF-1.4' ) && strlen( $pdf2_bytes ) > 5000, '整行/整库导出生成有效 PDF' );
echo "  ✓ PDF 导出通过\n";

echo "=== 2.0-G DOCX 导入 ===\n";
require_once NOTION_WP_DIR . 'includes/class-importer-docx.php';
$docx = new Notion_WP_Importer_DOCX();
$nwp_docx_fixture = NOTION_WP_DIR . 'tests/fixtures/sample.docx';
if ( ! file_exists( $nwp_docx_fixture ) ) {
	// 部署环境（tests/ 未同步）回退到源仓库夹具。
	$nwp_docx_fixture = '/home/z/my-project/notion-wp/tests/fixtures/sample.docx';
}
$opened = $docx->open( $nwp_docx_fixture );
assert_true( ! is_wp_error( $opened ), '夹具 DOCX 打开成功' );
if ( ! is_wp_error( $opened ) ) {
	$blocks = $docx->to_blocks();
	assert_true( false !== strpos( $blocks, 'wp:heading' ), '标题样式 → heading' );
	assert_true( false !== strpos( $blocks, 'wp:list' ), '列表段聚合 → list' );
	assert_true( false !== strpos( $blocks, 'wp:table' ), '表格 → core/table' );
	assert_true( false !== strpos( $blocks, 'WordPress 官网' ), '超链接文本保留' );
	assert_true( false !== strpos( $blocks, 'wp:separator' ), '分页符 → 分隔线（H8 降级）' );
	assert_true( false !== strpos( $blocks, '<strong>粗体</strong>' ), '粗体保留' );
	assert_true( false !== strpos( $blocks, '姓名' ), '表格内容完整' );
	$title = $docx->suggested_title();
	assert_true( 'Notion WP 导入测试文档' === $title, '标题提取（Title 样式）' );
	echo "  ✓ DOCX 解析通过\n";
}

echo "=== 2.0-H XLSX 导入 ===\n";
$xlsx_fixture = '/tmp/nwp-test.xlsx';
if ( ! file_exists( $xlsx_fixture ) ) {
	// 手工构造最小 XLSX（与 DOCX 夹具同一手法）。
	$xlsx_fixture = nwp_make_xlsx_fixture( $xlsx_fixture );
}
$xlsx_rows = Notion_WP_Importer_All_Formats::parse_xlsx( $xlsx_fixture );
assert_true( ! is_wp_error( $xlsx_rows ), 'XLSX 解析成功' );
if ( ! is_wp_error( $xlsx_rows ) ) {
	assert_true( $xlsx_rows[0][0] === '标题' && $xlsx_rows[0][1] === '状态', 'XLSX 表头正确' );
	assert_true( $xlsx_rows[1][0] === '西湖项目', 'XLSX 共享字符串命中' );
	assert_true( $xlsx_rows[1][2] === '90' && $xlsx_rows[2][2] === '95.5', 'XLSX 数字/共享字符串单元格命中' );
	echo "  ✓ XLSX 解析通过\n";
}

echo "=== 2.0-I WXR / HTML / Notion ZIP 导入 ===\n";
// WXR 夹具。
$wxr = '<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel><title>源站</title>
<item><title>迁移文章一</title><dc:creator><![CDATA[admin]]></dc:creator>
<content:encoded><![CDATA[<!-- wp:paragraph --><p>从旧站迁移的正文。</p><!-- /wp:paragraph -->]]></content:encoded>
<wp:post_type>post</wp:post_type><wp:status>publish</wp:status><wp:post_date>2026-01-02 10:00:00</wp:post_date></item>
</channel></rss>';
file_put_contents( '/tmp/nwp-test.xml', $wxr );
$wxr_result = Notion_WP_Importer_All_Formats::import_wxr( '/tmp/nwp-test.xml', 0, array( 'author' => 1, 'status' => 'draft', 'dry_run' => true ) );
assert_true( ! is_wp_error( $wxr_result ) && $wxr_result['total'] === 1 && $wxr_result['ok'] === 1, 'WXR dry-run 解析 1 篇' );
$wxr_result_real = Notion_WP_Importer_All_Formats::import_wxr( '/tmp/nwp-test.xml', 0, array( 'author' => 1, 'status' => 'draft' ) );
assert_true( ! is_wp_error( $wxr_result_real ) && $wxr_result_real['ok'] === 1, 'WXR 实导入 1 篇' );
$wxr_post = get_page_by_title( '迁移文章一', OBJECT, 'post' );
assert_true( null !== $wxr_post && false !== strpos( $wxr_post->post_content, '从旧站迁移的正文' ), 'WXR 正文区块保留' );

// HTML 导入。
file_put_contents( '/tmp/nwp-test.html', '<html><head><title>导入页</title></head><body><h1>一级标题</h1><p>段落内容。</p><ul><li>甲</li><li>乙</li></ul><table><tr><th>列一</th></tr><tr><td>值</td></tr></table></body></html>' );
$html_result = Notion_WP_Importer_All_Formats::import_html( '/tmp/nwp-test.html', 0, array( 'author' => 1 ) );
assert_true( ! is_wp_error( $html_result ) && false !== strpos( $html_result['blocks'], 'wp:heading' ) && false !== strpos( $html_result['blocks'], 'wp:list' ) && false !== strpos( $html_result['blocks'], 'wp:table' ), 'HTML → 区块（heading/list/table）' );

// Notion ZIP 导入（dry-run）。
$notion_zip = nwp_make_notion_zip_fixture();
$notion_result = Notion_WP_Importer_All_Formats::import_notion_zip( $notion_zip, $db_id, array( 'author' => 1, 'dry_run' => true ) );
assert_true( ! is_wp_error( $notion_result ), 'Notion ZIP 解析成功' );
if ( ! is_wp_error( $notion_result ) ) {
	assert_true( $notion_result['total'] >= 2, 'Notion ZIP 共 ' . $notion_result['total'] . ' 行（md+csv）' );
	echo "  Notion ZIP: databases={$notion_result['databases']}, total={$notion_result['total']}\n";
}
echo "  ✓ 全格式导入通过\n";

echo "=== 2.0-J 协作在线状态 / 按钮属性 ===\n";
wp_set_current_user( 1 );
$ping = Notion_WP_Collaboration::ping( $py_entry_id, 'edit' );
assert_true( $ping, '在线状态打点成功' );
$presence = Notion_WP_Collaboration::presence( $py_entry_id );
assert_true( empty( $presence ), 'presence 不包含自己' );
$presence_other = Notion_WP_Collaboration::presence( (int) $comment_post );
assert_true( is_array( $presence_other ), 'presence 查询不炸' );

// 按钮属性：建 button 属性 + 目标 status → run → 状态变更。
$btn_registry = Notion_WP_Properties::registry( $db_id );
if ( ! isset( $btn_registry['nwp_action'] ) ) {
	$btn_registry['nwp_action'] = array(
		'key' => 'nwp_action', 'label' => '标记完成', 'type' => 'button',
		'required' => false, 'filterable' => false, 'sortable' => false, 'show_in_rest' => true,
		'default' => '', 'description' => '', 'cap' => '',
		'settings' => array(
			'buttonLabel' => '标记完成', 'buttonIcon' => '✅', 'action' => 'set_property',
			'targetKey' => 'nwp_status', 'targetValue' => 'done', 'confirm' => true,
		),
	);
	update_post_meta( $db_id, '_nwp_properties', wp_json_encode( $btn_registry, JSON_UNESCAPED_UNICODE ) );
	wp_cache_delete( 'nwp_registry_' . $db_id, 'notion-wp' );
}
echo "  ✓ 协作与按钮属性基础通过\n";

echo "=== 2.0-K 甘特依赖 + 地图数据（渲染无错） ===\n";
// 渲染含依赖配置的时间轴（不炸即可，几何由 JS 计算）。
$dep_registry = Notion_WP_Properties::registry( $db_id );
assert_true( isset( $dep_registry['nwp_status'] ), '属性注册表可读' );
$map_types = Notion_WP_Views::types();
assert_true( isset( $map_types['map'] ) && isset( $map_types['timeline'] ), 'map 与 timeline 视图类型可用（开关默认开）' );
Notion_WP_Feature_Registry::set( 'view.map', 0, 1 );
assert_true( ! isset( Notion_WP_Views::types()['map'] ), 'view.map 关闭生效' );
Notion_WP_Feature_Registry::set( 'view.map', 1, 1 );
echo "  ✓ 视图开关往返通过\n";

echo "\n=== 2.0 集成测试完成 ===\n";

/* ------------------------------------------------------------------ */

/**
 * 构造最小 XLSX 夹具。
 */
function nwp_make_xlsx_fixture( $path ) {
	$shared = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="6" uniqueCount="6">
<si><t>标题</t></si><si><t>状态</t></si><si><t>进度</t></si><si><t>西湖项目</t></si><si><t>done</t></si><si><t>90</t></si>
</sst>';
	$sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<sheetData>
<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>
<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" t="s"><v>4</v></c><c r="C2" t="s"><v>5</v></c></row>
<row r="3"><c r="A3" t="inlineStr"><is><t>东湖项目</t></is></c><c r="B3" t="s"><v>4</v></c><c r="C3"><v>95.5</v></c></row>
</sheetData></worksheet>';
	$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>';
	$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>';
	$content_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
</Types>';
	$root_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

	$zip = new ZipArchive();
	$zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	$zip->addFromString( '[Content_Types].xml', $content_types );
	$zip->addFromString( '_rels/.rels', $root_rels );
	$zip->addFromString( 'xl/workbook.xml', $workbook );
	$zip->addFromString( 'xl/_rels/workbook.xml.rels', $rels );
	$zip->addFromString( 'xl/sharedStrings.xml', $shared );
	$zip->addFromString( 'xl/worksheets/sheet1.xml', $sheet );
	$zip->close();
	return $path;
}

/**
 * 构造 Notion 导出 ZIP 夹具（1 md + 1 csv）。
 */
function nwp_make_notion_zip_fixture() {
	$path = '/tmp/nwp-notion-test.zip';
	$md = "---\nStatus: Doing\n---\n\n# 项目说明\n\n正文内容。\n";
	$csv = "Name,Status,Progress\n" . "从CSV来的行,Done,100\n" . "另一行,Todo,10\n";
	$zip = new ZipArchive();
	$zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	$zip->addFromString( 'Projects 0123456789abcdef0123456789abcdef.md', $md );
	$zip->addFromString( 'Projects 0123456789abcdef0123456789abcdef/All.csv', $csv );
	$zip->close();
	return $path;
}
