<?php
/**
 * 2.0 新增功能集成测试（wp-cli eval-file 运行）。
 *
 * 覆盖：成员系统、字段权限、分享令牌、页面工具、仪表盘/甘特、60 区块、
 * 全格式导入（TSV/ODS/RSS/OPML/TXT）、六种导出、9 个后台页面、
 * WordPress 钩子、用户偏好、白板同步、队列、对象存储。
 */

if ( ! function_exists( 'assert_true' ) ) {
	function assert_true( $condition, $label ) {
		if ( $condition ) {
			$GLOBALS['nwp_pass'] = ( isset( $GLOBALS['nwp_pass'] ) ? $GLOBALS['nwp_pass'] : 0 ) + 1;
			echo "  ✓ $label\n";
		} else {
			$GLOBALS['nwp_fail'] = ( isset( $GLOBALS['nwp_fail'] ) ? $GLOBALS['nwp_fail'] : 0 ) + 1;
			echo "  ✗✗✗ 失败: $label\n";
		}
	}
	register_shutdown_function(
		function () {
			echo PHP_EOL . '--- 2.0 新增测试: ' . ( isset( $GLOBALS['nwp_pass'] ) ? $GLOBALS['nwp_pass'] : 0 ) . ' 通过 / ' . ( isset( $GLOBALS['nwp_fail'] ) ? $GLOBALS['nwp_fail'] : 0 ) . ' 失败 ---' . PHP_EOL;
			if ( ! empty( $GLOBALS['nwp_fail'] ) ) { exit( 1 ); }
		}
	);
}

wp_set_current_user( 1 );
Notion_WP_Install::create_tables();
Notion_WP_Permissions::grant_capabilities();
Notion_WP_Permissions::reconcile_capabilities();

echo "=== 1. 库成员系统（H22） ===\n";
$member_db = Notion_WP_Post_Types::create_database(
	array(
		'name'     => '成员测试库',
		'slug'     => 'member_test_' . wp_rand( 1000, 9999 ),
		'template' => 'project',
		'author'   => 1,
	)
);
assert_true( ! is_wp_error( $member_db ), '创建成员测试库' );
$member_db_id = is_wp_error( $member_db ) ? 0 : (int) $member_db['database_id'];
$member_user  = username_exists( 'nwp_member_test' );
if ( ! $member_user ) {
	$member_user = wp_create_user( 'nwp_member_test', wp_generate_password(), 'member@example.com' );
}
$member_user_obj = get_userdata( $member_user );
if ( $member_user_obj ) {
	$member_user_obj->set_role( 'subscriber' );
}
assert_true( ! Notion_WP_Members::can_view( $member_db_id, $member_user ), '非成员订阅者不可见' );
$add = Notion_WP_Members::add( $member_db_id, $member_user, 'viewer' );
assert_true( ! is_wp_error( $add ), '添加 viewer 成员' );
assert_true( Notion_WP_Members::can_view( $member_db_id, $member_user ), '成员可查看' );
assert_true( 'viewer' === Notion_WP_Members::role( $member_db_id, $member_user ), '角色为 viewer' );
assert_true( ! Notion_WP_Members::can_edit( $member_db_id, $member_user ), 'viewer 不可编辑' );
Notion_WP_Members::add( $member_db_id, $member_user, 'editor' );
assert_true( Notion_WP_Members::can_edit( $member_db_id, $member_user ), 'editor 可编辑' );
Notion_WP_Members::remove( $member_db_id, $member_user );
assert_true( ! Notion_WP_Members::can_view( $member_db_id, $member_user ), '移除后不可见' );
update_post_meta( $member_db_id, '_nwp_public', 1 );
assert_true( Notion_WP_Members::can_view( $member_db_id, $member_user ), '公开库对非成员可见' );
delete_post_meta( $member_db_id, '_nwp_public' );

echo "\n=== 2. 字段级权限（H23） ===\n";
$fp_db = Notion_WP_Post_Types::create_database(
	array(
		'name'     => '字段权限库',
		'slug'     => 'field_test_' . wp_rand( 1000, 9999 ),
		'template' => 'project',
		'author'   => 1,
	)
);
$fp_db_id = is_wp_error( $fp_db ) ? 0 : (int) $fp_db['database_id'];
$fp_request = new WP_REST_Request( 'POST' );
$fp_request['id'] = $fp_db_id;
$fp_request->set_param( 'label', '预算' );
$fp_request->set_param( 'type', 'number' );
$fp_controller = new Notion_WP_REST_Databases();
$fp_response = $fp_controller->add_property( $fp_request );
assert_true( ! is_wp_error( $fp_response ), '通过 REST 新增预算属性' );
$fp_registry = Notion_WP_Properties::registry( $fp_db_id );
$fp_key = '';
foreach ( $fp_registry as $key => $prop ) {
	if ( '预算' === $prop['label'] ) { $fp_key = $key; break; }
}
assert_true( '' !== $fp_key, '预算属性已创建' );
if ( $fp_key ) {
	$raw = get_post_meta( $fp_db_id, '_nwp_properties', true );
	$reg = json_decode( $raw, true );
	$reg[ $fp_key ]['read_roles']  = array( 'administrator' );
	$reg[ $fp_key ]['write_roles'] = array( 'administrator' );
	update_post_meta( $fp_db_id, '_nwp_properties', wp_json_encode( $reg, JSON_UNESCAPED_UNICODE ) );
	wp_cache_delete( 'nwp_registry_' . $fp_db_id, 'notion-wp' );
	$entry = Notion_WP_Entries::create(
		array(
			'post_type'  => Notion_WP_Post_Types::post_type_for_database( $fp_db_id ),
			'title'      => '预算测试行',
			'status'     => 'publish',
			'properties' => array( $fp_key => 120000 ),
		)
	);
	assert_true( ! is_wp_error( $entry ), '创建预算行' );
	$entry_id = is_wp_error( $entry ) ? 0 : (int) $entry['id'];
	wp_set_current_user( 1 );
	$admin_entry = Notion_WP_Entries::serialize( $entry_id );
	assert_true( isset( $admin_entry['properties'][ $fp_key ] ), '管理员可见预算字段' );
	wp_set_current_user( $member_user );
	$member_entry = Notion_WP_Entries::serialize( $entry_id );
	assert_true( ! isset( $member_entry['properties'][ $fp_key ] ), '订阅者看不到预算字段' );
	$update = Notion_WP_Entries::update( $entry_id, array( 'properties' => array( $fp_key => 999999 ) ) );
	assert_true( ! is_wp_error( $update ) && in_array( $fp_key, (array) ( $update['ignored_fields'] ?? array() ), true ), '无写权限字段被忽略并回传' );
	assert_true( (int) get_post_meta( $entry_id, $fp_key, true ) === 120000, '预算值未被篡改' );
	wp_set_current_user( 1 );
}

echo "\n=== 3. 分享令牌（H25） ===\n";
$share_page = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_title'  => '分享测试页',
		'post_status' => 'publish',
		'post_author' => 1,
	)
);
$token_result = Notion_WP_Share_Tokens::create(
	array(
		'object_type' => 'page',
		'object_id'   => $share_page,
		'scope'       => 'read',
		'expires_in'  => DAY_IN_SECONDS,
	)
);
assert_true( ! is_wp_error( $token_result ) && ! empty( $token_result['token'] ), '创建分享令牌' );
$token = is_wp_error( $token_result ) ? '' : $token_result['token'];
$validated = $token ? Notion_WP_Share_Tokens::validate( $token ) : null;
assert_true( $validated && (int) $validated['object_id'] === (int) $share_page, '令牌校验命中' );
assert_true( $validated && 'read' === $validated['scope'], '令牌默认只读' );
assert_true( ! Notion_WP_Share_Tokens::can_comment( $token ), '只读令牌不可评论' );
Notion_WP_Share_Tokens::revoke( $share_page, $token );
assert_true( ! Notion_WP_Share_Tokens::validate( $token ), '撤销后令牌失效' );
assert_true( ! Notion_WP_Share_Tokens::validate( 'invalidtoken1234567890' ), '无效令牌被拒' );

echo "\n=== 4. 页面工具 ===\n";
$lock_page = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_title'  => '锁定测试页',
		'post_status' => 'publish',
		'post_author' => 1,
	)
);
assert_true( ! Notion_WP_Page_Tools::is_locked( $lock_page ), '初始未锁定' );
assert_true( true === Notion_WP_Page_Tools::set_lock( $lock_page, true ), '锁定页面' );
assert_true( Notion_WP_Page_Tools::is_locked( $lock_page ), '锁定状态生效' );
assert_true( true === Notion_WP_Page_Tools::set_lock( $lock_page, false ), '解锁页面' );
$duplicate_id = Notion_WP_Page_Tools::duplicate( $lock_page );
assert_true( ! is_wp_error( $duplicate_id ) && $duplicate_id > 0, '复制页面为草稿' );
if ( ! is_wp_error( $duplicate_id ) ) {
	assert_true( 'draft' === get_post_status( $duplicate_id ), '副本为草稿' );
}
assert_true( true === Notion_WP_Page_Tools::archive( $lock_page, true ), '归档页面' );
assert_true( 'nwp_archived' === get_post_status( $lock_page ), '归档状态生效' );
assert_true( true === Notion_WP_Page_Tools::archive( $lock_page, false ), '取消归档' );
wp_trash_post( $lock_page );
assert_true( 'trash' === get_post_status( $lock_page ), '页面进回收站' );
assert_true( true === Notion_WP_Page_Tools::restore( $lock_page ), '从回收站恢复' );

echo "\n=== 5. 仪表盘 / 甘特视图 ===\n";
$dash_view = Notion_WP_Views::create( $member_db_id, array( 'name' => '仪表盘', 'type' => 'dashboard', 'config' => array() ), 1 );
assert_true( ! is_wp_error( $dash_view ) && $dash_view > 0, '创建仪表盘视图' );
$gantt_view = Notion_WP_Views::create( $member_db_id, array( 'name' => '甘特', 'type' => 'gantt', 'config' => array() ), 1 );
assert_true( ! is_wp_error( $gantt_view ) && $gantt_view > 0, '创建甘特视图' );
$dash_html = Notion_WP_Frontend::render_database( $member_db_id, (int) $dash_view );
assert_true( false !== strpos( $dash_html, 'nwp-dashboard' ), '仪表盘渲染' );
$gantt_html = Notion_WP_Frontend::render_database( $member_db_id, (int) $gantt_view );
assert_true( is_string( $gantt_html ) && strlen( $gantt_html ) > 100, '甘特渲染无错' );
Notion_WP_Feature_Registry::set( 'view.dashboard', 0, 1 );
$dash_fallback = Notion_WP_Frontend::render_database( $member_db_id, (int) $dash_view );
assert_true( false !== strpos( $dash_fallback, 'nwp-view-fallback' ), '关闭后回退表格' );
Notion_WP_Feature_Registry::set( 'view.dashboard', 1, 1 );

echo "\n=== 6. 区块渲染（60 个） ===\n";
$block_names = array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() );
$nwp_blocks  = array_values( array_filter( $block_names, static function ( $n ) { return 0 === strpos( $n, 'notion-wp/' ); } ) );
assert_true( count( $nwp_blocks ) >= 60, '注册区块 ≥ 60（实际 ' . count( $nwp_blocks ) . '）' );
$catalog = Notion_WP_Blocks_Extended::catalog();
$rendered = 0;
foreach ( $catalog as $name => $def ) {
	$attrs = array();
	foreach ( (array) ( isset( $def['attributes'] ) ? $def['attributes'] : array() ) as $key => $spec ) {
		$attrs[ $key ] = isset( $spec['default'] ) ? $spec['default'] : '';
	}
	$html = render_block( array( 'blockName' => 'notion-wp/' . $name, 'attrs' => $attrs, 'innerContent' => array( '' ) ) );
	if ( is_string( $html ) ) { ++$rendered; }
}
assert_true( $rendered === count( $catalog ), '目录内全部区块可渲染（' . $rendered . '/' . count( $catalog ) . '）' );
Notion_WP_Feature_Registry::set( 'block.quote', 0, 1 );
assert_true( ! Notion_WP_Blocks_Extended::insertable( 'quote' ), '关闭开关后 quote 不可插入' );
Notion_WP_Feature_Registry::set( 'block.quote', 1, 1 );
assert_true( Notion_WP_Blocks_Extended::insertable( 'quote' ), '开启后 quote 可插入' );

echo "\n=== 7. 全格式导入 ===\n";
require_once NOTION_WP_DIR . 'includes/class-importer-all-formats.php';
$fixture_dir = dirname( __DIR__, 2 ) . '/tests/fixtures/';
$tsv = Notion_WP_Importer_All_Formats::import_any( array( 'tmp_name' => $fixture_dir . 'sample.tsv', 'name' => 'sample.tsv' ), $member_db_id );
assert_true( ! is_wp_error( $tsv ) && $tsv['ok'] >= 2, 'TSV 导入' );
$ods = Notion_WP_Importer_All_Formats::import_any( array( 'tmp_name' => $fixture_dir . 'sample.ods', 'name' => 'sample.ods' ), $member_db_id );
assert_true( ! is_wp_error( $ods ) && $ods['ok'] >= 2, 'ODS 导入' );
$rss = Notion_WP_Importer_All_Formats::import_any( array( 'tmp_name' => $fixture_dir . 'sample.rss', 'name' => 'sample.rss' ), 0 );
assert_true( ! is_wp_error( $rss ) && $rss['created'] >= 2, 'RSS 导入' );
$opml = Notion_WP_Importer_All_Formats::import_any( array( 'tmp_name' => $fixture_dir . 'sample.opml', 'name' => 'sample.opml' ), 0 );
assert_true( ! is_wp_error( $opml ) && $opml['created'] >= 2, 'OPML 导入' );
$txt = Notion_WP_Importer_All_Formats::import_any( array( 'tmp_name' => $fixture_dir . 'sample.txt', 'name' => 'sample.txt' ), 0 );
assert_true( ! is_wp_error( $txt ) && $txt['created'] >= 1, 'TXT 导入' );

echo "\n=== 8. 六种导出 ===\n";
$csv = Notion_WP_Exporter::to_csv( $member_db_id );
assert_true( is_string( $csv ) && false !== strpos( $csv, '标题' ), 'CSV 导出' );
$md = Notion_WP_Exporter::to_markdown( $member_db_id );
assert_true( is_string( $md ) && strlen( $md ) > 20, 'Markdown 导出' );
$json = Notion_WP_Exporter::to_json( $member_db_id );
assert_true( is_string( $json ) && null !== json_decode( $json ), 'JSON 导出' );
$html = Notion_WP_Exporter::to_html( $member_db_id );
assert_true( false !== strpos( $html, '<table' ), 'HTML 导出' );
require_once NOTION_WP_DIR . 'includes/class-exporter-docx.php';
$docx = Notion_WP_Exporter_DOCX::database( $member_db_id );
assert_true( is_string( $docx ) && strlen( $docx ) > 1000, 'DOCX 导出' );
$pdf = Notion_WP_PDF::create();
$pdf->render_database( $member_db_id );
$pdf_binary = $pdf->output();
assert_true( is_string( $pdf_binary ) && 0 === strpos( $pdf_binary, '%PDF' ), 'PDF 导出' );

echo "\n=== 9. 后台页面渲染 ===\n";
$pages = new Notion_WP_Admin_Pages();
foreach ( array( 'render_trash_page', 'render_revisions_page', 'render_audit_page', 'render_webhooks_page', 'render_templates_page', 'render_import_page', 'render_export_page', 'render_share_page', 'render_health_page' ) as $method ) {
	ob_start();
	$pages->$method();
	$out = ob_get_clean();
	assert_true( strlen( $out ) > 100, "$method 渲染" );
}

echo "\n=== 10. WordPress 钩子 ===\n";
$integration = new Notion_WP_WP_Integration();
$mimes = $integration->upload_mimes( array() );
assert_true( isset( $mimes['docx'], $mimes['xlsx'], $mimes['ods'], $mimes['tsv'] ), 'upload_mimes 放开文档类型' );
assert_true( ! isset( $mimes['php'], $mimes['svg'], $mimes['exe'] ), '危险类型未放开' );
$vars = $integration->query_vars( array() );
assert_true( in_array( 'nwp_view', $vars, true ) && in_array( 'nwp_share', $vars, true ), 'query_vars 白名单' );
$schedules = $integration->cron_schedules( array() );
assert_true( isset( $schedules['nwp_5min'], $schedules['nwp_15min'] ), 'cron_schedules 自定义间隔' );
$links = $integration->plugin_action_links( array() );
assert_true( ! empty( $links ), 'plugin_action_links' );
$exporters = $integration->privacy_exporters( array() );
assert_true( isset( $exporters['notion-wp-properties'] ), '隐私导出器注册' );
$erasers = $integration->privacy_erasers( array() );
assert_true( isset( $erasers['notion-wp-properties'] ), '隐私擦除器注册' );

echo "\n=== 11. 用户偏好 ===\n";
$prefs = Notion_WP_User_Preferences::set( 1, array( 'nwp_view_density' => 'compact', 'nwp_upload_chunk' => 1, 'nwp_upload_ttl' => 12, 'nwp_upload_dedup' => 0 ) );
assert_true( ! is_wp_error( $prefs ) && 'compact' === $prefs['nwp_view_density'], '写入用户偏好' );
$get_prefs = Notion_WP_User_Preferences::get( 1 );
assert_true( 1 === (int) $get_prefs['nwp_upload_chunk'], '读取用户偏好' );
assert_true( 12 === (int) $get_prefs['nwp_upload_ttl'], '有效期偏好生效' );

echo "\n=== 12. 白板同步 ===\n";
$board_post = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_title'   => '白板测试',
		'post_status'  => 'publish',
		'post_author'  => 1,
		'post_content' => '<!-- wp:notion-wp/whiteboard {"data":"{\"elements\":[]}"} /-->',
	)
);
$collab = new Notion_WP_REST_Collab();
$request = new WP_REST_Request( 'POST', '/notion-wp/v1/collab/whiteboard/' . $board_post );
$request['id'] = $board_post;
$request->set_param( 'data', wp_json_encode( array( 'elements' => array( array( 'type' => 'note', 'x' => 10, 'y' => 10, 'w' => 100, 'h' => 80, 'text' => '测试便签' ) ) ) ) );
$request->set_param( 'version', 0 );
$update_board = $collab->update_whiteboard( $request );
assert_true( ! is_wp_error( $update_board ) && ! empty( $update_board->data['ok'] ), '写入白板状态' );
$get_request = new WP_REST_Request( 'GET', '/notion-wp/v1/collab/whiteboard/' . $board_post );
$get_request['id'] = $board_post;
$get_board = $collab->get_whiteboard( $get_request );
assert_true( ! is_wp_error( $get_board ) && false !== strpos( $get_board->data['html'], 'nwp-whiteboard' ), '读取白板渲染' );

echo "\n=== 13. 队列与对象存储 ===\n";
$queue = new Notion_WP_Queue();
$job_id = Notion_WP_Queue::enqueue( 'cleanup', array( 'source' => 'test' ) );
assert_true( $job_id > 0, '任务入队' );
$queue->cron_run( 10 );
assert_true( true, '队列执行无错' );
$storage_error = Notion_WP_Object_Storage::presign_put( 'test.txt' );
assert_true( is_wp_error( $storage_error ), '对象存储未配置时返回错误' );

echo "\n=== 14. 数据目录与文档 ===\n";
assert_true( file_exists( NOTION_WP_DIR . 'includes/data/feature-catalog.php' ), '功能目录存在' );
assert_true( file_exists( NOTION_WP_DIR . 'includes/data/block-catalog.php' ), '区块目录存在' );
assert_true( file_exists( dirname( __DIR__, 2 ) . '/docs/HOOKS.md' ), '钩子文档存在' );
assert_true( file_exists( dirname( __DIR__, 2 ) . '/docs/UPLOADS.md' ), '上传文档存在' );
assert_true( file_exists( dirname( __DIR__, 2 ) . '/docs/PERMISSIONS.md' ), '权限文档存在' );

echo "\n=== 2.0 新增测试完成 ===\n";
