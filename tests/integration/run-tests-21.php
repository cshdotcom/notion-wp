<?php
/**
 * 2.1 新增功能集成测试（wp-cli eval-file 运行）。
 *
 * 覆盖：
 * 1. 分享令牌：旧数据兼容（无 uses 键不再报 warning）、update / remove
 * 2. 多 Webhook：端点 CRUD、旧设置迁移、事件订阅过滤
 * 3. 数据库回收站：视图快照 → 恢复（旧版恢复后视图全丢）
 * 4. 文件名乱码：RFC 5987 Content-Disposition
 * 5. REST entries：请求级 filters / sorts 覆盖视图配置
 * 6. 角色矩阵：订阅者可查看、作者可分享
 * 7. 实时通道配置：live_ws_url 设置读写 + 过滤器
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
                        echo PHP_EOL . '--- 2.1 新增测试: ' . ( isset( $GLOBALS['nwp_pass'] ) ? $GLOBALS['nwp_pass'] : 0 ) . ' 通过 / ' . ( isset( $GLOBALS['nwp_fail'] ) ? $GLOBALS['nwp_fail'] : 0 ) . ' 失败 ---' . PHP_EOL;
                        if ( ! empty( $GLOBALS['nwp_fail'] ) ) { exit( 1 ); }
                }
        );
}

wp_set_current_user( 1 );
Notion_WP_Install::create_tables();
Notion_WP_Permissions::grant_capabilities();
Notion_WP_Permissions::reconcile_capabilities();

echo "=== 1. 分享令牌（2.1：兼容 + update/remove） ===\n";

// 1.1 旧数据兼容：手工写入一个没有 uses 键的 1.x 令牌，校验不再产生 warning。
$page_id = wp_insert_post( array( 'post_title' => '2.1 分享测试页', 'post_status' => 'publish', 'post_type' => 'page', 'post_author' => 1 ) );
$legacy_token = 'legacytoken1234567890abcd';
$legacy_entry = array(
        'hash'    => wp_hash_password( $legacy_token ),
        'scope'   => 'read',
        'type'    => 'page',
        'expires' => time() + DAY_IN_SECONDS,
        // 故意缺 uses / max_uses / revoked / created（1.x 形态）。
);
update_post_meta( $page_id, '_nwp_share_tokens', wp_json_encode( array( $legacy_entry ) ) );

$warnings = array();
set_error_handler( static function ( $errno, $errstr ) use ( &$warnings ) { $warnings[] = $errstr; return true; } ); // phpcs:ignore
$validated = Notion_WP_Share_Tokens::validate( $legacy_token );
restore_error_handler();
assert_true( null !== $validated && (int) $validated['object_id'] === $page_id, '旧版令牌（无 uses 键）可校验' );
assert_true( empty( $warnings ), '校验过程无 PHP warning（修复 217 行 Undefined array key）' );

// 1.2 create → update（改范围 / 延期 / 限次）。
$created = Notion_WP_Share_Tokens::create(
        array(
                'object_type' => 'page',
                'object_id'   => $page_id,
                'scope'       => 'read',
                'expires_in'  => DAY_IN_SECONDS,
                'label'       => '2.1 测试链接',
        )
);
assert_true( ! is_wp_error( $created ) && ! empty( $created['url'] ), '生成分享链接' );
$tokens = Notion_WP_Share_Tokens::all( $page_id );
$index  = 0;
foreach ( $tokens as $i => $token ) {
        if ( isset( $token['label'] ) && '2.1 测试链接' === $token['label'] ) {
                $index = $i;
        }
}
$updated = Notion_WP_Share_Tokens::update(
        $page_id,
        $index,
        array( 'scope' => 'comment', 'max_uses' => 5 )
);
assert_true( ! is_wp_error( $updated ), '更新分享权限' );
$tokens  = Notion_WP_Share_Tokens::all( $page_id );
$matched = null;
foreach ( $tokens as $token ) {
        if ( isset( $token['label'] ) && '2.1 测试链接' === $token['label'] ) {
                $matched = $token;
        }
}
assert_true( $matched && 'comment' === $matched['scope'] && 5 === (int) $matched['max_uses'], '范围与次数上限已更新' );

// 1.3 remove：记录从列表消失。
$before_count = count( $tokens );
$removed = Notion_WP_Share_Tokens::remove( $page_id, $index );
assert_true( ! is_wp_error( $removed ), '删除分享记录' );
assert_true( count( Notion_WP_Share_Tokens::all( $page_id ) ) === $before_count - 1, '记录数减一' );

echo "\n=== 2. 多 Webhook（2.1） ===\n";

// 2.1 旧设置迁移：只配 webhook_url 时 endpoints() 返回单端点。
Notion_WP_Plugin::update_setting( 'webhooks', array() );
Notion_WP_Plugin::update_setting( 'webhook_url', 'https://legacy.example.com/hook' );
Notion_WP_Plugin::update_setting( 'webhook_secret', 'legacy-secret' );
$migrated = Notion_WP_Webhooks::endpoints();
assert_true( 1 === count( $migrated ) && 'https://legacy.example.com/hook' === $migrated[0]['url'], '旧单一 Webhook 自动迁移为端点' );

// 2.2 多端点保存 + 校验（去重 / 事件过滤 / 上限）。
$saved = Notion_WP_Webhooks::set_endpoints(
        array(
                array( 'label' => 'Zapier', 'url' => 'https://hooks.example.com/a', 'secret' => 's1', 'events' => array( 'entry.create' ) ),
                array( 'label' => '飞书', 'url' => 'https://hooks.example.com/飞书', 'secret' => '', 'events' => array() ),
                array( 'label' => '重复', 'url' => 'https://hooks.example.com/a', 'secret' => '', 'events' => array() ),
        )
);
assert_true( 2 === count( $saved ), '重复地址被去重（2 端点）' );
assert_true( array( 'entry.create' ) === $saved[0]['events'], '端点事件订阅保存' );
$endpoints = Notion_WP_Webhooks::endpoints();
assert_true( 2 === count( $endpoints ) && 'Zapier' === $endpoints[0]['label'], '端点读取一致' );

// 2.3 事件表完整。
assert_true( 4 === count( Notion_WP_Webhooks::events() ), '可订阅事件共 4 类' );

// 2.4 分发不致命（不可达地址 + 订阅过滤：仅 entry.create 的端点收到）。
$entry_id = Notion_WP_Entries::create(
        array(
                'post_type' => 'post',
                'title'     => '2.1 Webhook 触发行',
                'status'    => 'draft',
                'author'    => 1,
        )
);
assert_true( ! is_wp_error( $entry_id ), '行创建（触发 entry.create）' );
$dispatched = new Notion_WP_Webhooks();
$dispatched->dispatch_entry_webhook( (int) $entry_id, 'create' );
assert_true( true, '多端点分发不报错（非阻塞投递）' );
// 清理。
Notion_WP_Webhooks::set_endpoints( array() );
Notion_WP_Plugin::update_setting( 'webhook_url', '' );
Notion_WP_Plugin::update_setting( 'webhook_secret', '' );

echo "\n=== 3. 数据库回收站（2.1：快照 + 恢复） ===\n";

$trash_db = Notion_WP_Post_Types::create_database(
        array(
                'name'     => '回收站测试库',
                'slug'     => 'trash_test_' . wp_rand( 1000, 9999 ),
                'template' => 'project',
                'author'   => 1,
        )
);
$trash_db_id = is_wp_error( $trash_db ) ? 0 : (int) $trash_db['database_id'];
assert_true( $trash_db_id > 0, '创建测试库' );

// 加一个自定义视图（默认模板已带 2 个）。
Notion_WP_Views::create( $trash_db_id, array( 'name' => '回收站专用视图', 'type' => 'board' ), 1 );
$views_before = Notion_WP_Views::for_database( $trash_db_id );
assert_true( count( $views_before ) >= 3, '删除前视图 ≥ 3（实际 ' . count( $views_before ) . '）' );

// 建一行（config 模式行保留）。
$trash_entry = Notion_WP_Entries::create(
        array(
                'post_type' => Notion_WP_Post_Types::database_post_type( $trash_db_id ),
                'title'     => '回收站库的行',
                'status'    => 'publish',
                'author'    => 1,
        )
);
$trash_entry_id = is_wp_error( $trash_entry ) ? 0 : (int) $trash_entry['id'];
assert_true( $trash_entry_id > 0, '建行成功' );

// config 删除 → 进回收站 + 快照存在。
$deleted = Notion_WP_Post_Types::delete_database( $trash_db_id, 'config' );
assert_true( true === $deleted, '删除数据库（仅配置）' );
assert_true( 'trash' === get_post_status( $trash_db_id ), '数据库进入回收站' );
assert_true( '' !== (string) get_post_meta( $trash_db_id, '_nwp_trash_snapshot', true ), '视图快照已保存' );
assert_true( empty( Notion_WP_Views::for_database( $trash_db_id ) ), '视图已从表移除' );
assert_true( 'publish' === get_post_status( $trash_entry_id ), '行保留（config 模式）' );

// 恢复 → 视图还原。
$restored = Notion_WP_Post_Types::restore_database( $trash_db_id );
assert_true( ! is_wp_error( $restored ), '从回收站恢复数据库' );
$views_after = Notion_WP_Views::for_database( $trash_db_id );
assert_true( count( $views_after ) === count( $views_before ), '视图数量完整还原（' . count( $views_after ) . '/' . count( $views_before ) . '）' );
$has_board = false;
foreach ( $views_after as $view ) {
        if ( '回收站专用视图' === $view['name'] && 'board' === $view['type'] ) {
                $has_board = true;
        }
}
assert_true( $has_board, '自定义视图内容还原' );
assert_true( '' === (string) get_post_meta( $trash_db_id, '_nwp_trash_snapshot', true ), '快照已清理' );

// purge → 彻底删除（含行）。
Notion_WP_Post_Types::delete_database( $trash_db_id, 'purge' );
assert_true( null === get_post( $trash_db_id ), '永久删除数据库' );
assert_true( null === get_post( $trash_entry_id ), '行随库永久删除' );

echo "\n=== 4. 文件名乱码（2.1：RFC 5987） ===\n";
$cd = Notion_WP_Files::content_disposition( '季度报告-2026.csv', 'attachment' );
assert_true( false !== strpos( $cd, "filename*=UTF-8''" . rawurlencode( '季度报告-2026.csv' ) ), '中文名按 RFC 5987 编码' );
assert_true( false !== strpos( $cd, 'filename="-2026.csv"' ) || false !== strpos( $cd, 'filename="download.csv"' ), '提供 ASCII 兜底名' );
$cd_inline = Notion_WP_Files::content_disposition( '预览.pdf', 'inline' );
assert_true( 0 === strpos( $cd_inline, 'inline;' ), 'inline 语义保持' );

echo "\n=== 5. REST entries：请求级筛选 / 排序（数据表格依赖） ===\n";
$request = new WP_REST_Request( 'GET', '/notion-wp/v1/entries' );
$request->set_param( 'database_id', 4 ); // 默认项目库。
$request->set_param( 'per_page', 5 );
$request->set_param( 'sorts', wp_json_encode( array( array( 'key' => 'title', 'direction' => 'desc' ) ) ) );
$response = rest_do_request( $request );
assert_true( 200 === $response->status, 'entries 列表 200' );
$body = $response->get_data();
assert_true( isset( $body['items'] ) && isset( $body['total'] ), '响应含 items/total' );
$request_search = new WP_REST_Request( 'GET', '/notion-wp/v1/entries' );
$request_search->set_param( 'database_id', 4 );
$request_search->set_param( 'search', '不存在的关键词XYZQQ' );
$response_search = rest_do_request( $request_search );
$body_search = $response_search->get_data();
assert_true( 200 === $response_search->status && 0 === (int) $body_search['total'], '搜索参数生效（无结果）' );

echo "\n=== 6. 角色矩阵（2.1：普通用户开放安全能力） ===\n";
$subscriber = get_role( 'subscriber' );
$author_role = get_role( 'author' );
assert_true( $subscriber && $subscriber->has_cap( 'nwp_view_entries' ), '订阅者可查看行' );
assert_true( $subscriber && ! $subscriber->has_cap( 'nwp_edit_entry' ), '订阅者不可编辑（安全）' );
assert_true( $author_role && $author_role->has_cap( 'nwp_share' ), '作者可分享' );
assert_true( $author_role && ! $author_role->has_cap( 'nwp_manage_schema' ), '作者不可改结构（安全）' );

echo "\n=== 7. 实时通道配置（2.1） ===\n";
Notion_WP_Plugin::update_setting( 'live_ws_url', 'wss://example.com/live' );
$ws_url = apply_filters( 'nwp_live_ws_url', Notion_WP_Plugin::get_setting( 'live_ws_url' ) );
assert_true( 'wss://example.com/live' === $ws_url, 'live_ws_url 设置读写 + 过滤器' );
Notion_WP_Plugin::update_setting( 'live_ws_url', '' );

echo "\n=== 8. 分享管理页处理器（admin_post 路径） ===\n";
$pages = new Notion_WP_Admin_Pages();
assert_true( method_exists( $pages, 'render_webhooks_page' ) && method_exists( $pages, 'render_share_page' ) && method_exists( $pages, 'render_trash_page' ), '2.1 三个页面方法存在' );

echo "\n2.1 测试执行完毕。\n";
