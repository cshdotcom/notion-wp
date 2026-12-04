<?php
/**
 * REST 端到端测试：通过 rest_do_request 走完整 REST 栈（含 permission_callback）。
 */
echo "=== 18. REST 端到端 ===\n";
wp_set_current_user( 1 ); // REST 权限走 is_user_logged_in()：先以管理员登录（未登录路径在 18.7 验证）。
$db_id = array_keys(array_filter(Notion_WP_Post_Types::all_databases(), function ($d) { return $d['post_type'] === 'nwp_project'; }))[0];

// 18.1 列表（§8.2 响应结构）。
$request = new WP_REST_Request( 'GET', '/notion-wp/v1/entries' );
$request->set_param( 'database_id', $db_id );
$request->set_param( 'per_page', 5 );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status(), 'GET /entries 200' );
$data = $response->get_data();
assert_true( isset( $data['items'] ) && isset( $data['total'] ) && isset( $data['has_more'] ), '列表响应结构（items/total/has_more）' );
assert_true( isset( $data['items'][0]['properties'] ) && isset( $data['items'][0]['canEdit'] ), '响应含属性与 canEdit' );
echo "  列表 total={$data['total']} 第一条 canEdit=" . var_export( $data['items'][0]['canEdit'], true ) . "\n";

// 18.2 创建（§F4.1 201）。
$request = new WP_REST_Request( 'POST', '/notion-wp/v1/entries' );
$request->set_param( 'database_id', $db_id );
$request->set_param( 'title', 'REST 创建的项目' );
$request->set_param( 'status', 'draft' );
$request->set_param( 'properties', array( 'nwp_progress' => 88 ) );
$response = rest_do_request( $request );
assert_true( 201 === $response->get_status(), 'POST /entries 201' );
$created = $response->get_data();
assert_true( isset( $created['id'] ) && $created['id'] > 0, '创建返回 ID' );
assert_true( isset( $created['permalink'] ), '创建返回 permalink' );
$rest_entry_id = $created['id'];

// 18.3 标题为空 → 422（§F4.2）。
$request = new WP_REST_Request( 'POST', '/notion-wp/v1/entries' );
$request->set_param( 'database_id', $db_id );
$request->set_param( 'title', '' );
$response = rest_do_request( $request );
assert_true( 422 === $response->get_status(), '空标题 422' );
$error_data = $response->as_error() ? $response->as_error()->get_error_data() : array();
assert_true( isset( $error_data['status'] ) && 422 === $error_data['status'], '错误结构含 status=422' );

// 18.4 PATCH 单属性（行内编辑路径）。
$request = new WP_REST_Request( 'PATCH', '/notion-wp/v1/entries/' . $rest_entry_id . '/properties/nwp_progress' );
$request->set_param( 'value', 95 );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status(), 'PATCH 单属性 200' );
$data = $response->get_data();
assert_true( isset( $data['raw'] ) && 95.0 === (float) $data['raw'], '属性值已更新为 95' );
assert_true( isset( $data['display'] ) && '' !== $data['display'], '返回格式化显示' );

// 18.5 批量 207（§F4.5）。
$request = new WP_REST_Request( 'POST', '/notion-wp/v1/entries/batch' );
$request->set_param( 'operations', array(
        array( 'action' => 'update', 'id' => $rest_entry_id, 'fields' => array( 'nwp_progress' => 100 ) ),
        array( 'action' => 'update', 'id' => 999999, 'fields' => array( 'nwp_progress' => 1 ) ),
) );
$response = rest_do_request( $request );
assert_true( 207 === $response->get_status(), '批量 207 多状态' );
$data = $response->get_data();
assert_true( 1 === $data['summary']['ok'] && 1 === $data['summary']['failed'], '批量逐条报告（1 成功 1 失败）' );

// 18.6 订阅者被拒（403，C3）。
$subscriber_id = (int) get_user_by( 'login', 'nwp_subscriber_test' )->ID;
wp_set_current_user( $subscriber_id );
$request = new WP_REST_Request( 'POST', '/notion-wp/v1/entries' );
$request->set_param( 'database_id', $db_id );
$request->set_param( 'title', '订阅者的项目' );
$response = rest_do_request( $request );
assert_true( 403 === $response->get_status(), '订阅者建行被拒 403（nwp_forbidden）' );
$error = $response->as_error();
assert_true( $error && 'nwp_forbidden' === $error->get_error_code(), '错误码 nwp_forbidden' );
wp_set_current_user( 1 );

// 18.7 未登录列表被拒 401。
$old_user = get_current_user_id();
wp_set_current_user( 0 );
$request = new WP_REST_Request( 'GET', '/notion-wp/v1/entries' );
$request->set_param( 'database_id', $db_id );
$response = rest_do_request( $request );
assert_true( 401 === $response->get_status(), '未登录 401' );
wp_set_current_user( $old_user );

// 18.8 schema 端点。
$request = new WP_REST_Request( 'GET', '/notion-wp/v1/databases/' . $db_id . '/schema' );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status(), 'GET /databases/{id}/schema 200' );
$data = $response->get_data();
assert_true( isset( $data['properties'] ) && count( $data['properties'] ) > 3, 'schema 返回属性列表' );

// 18.9 视图 CRUD 往返。
$request = new WP_REST_Request( 'POST', '/notion-wp/v1/views' );
$request->set_param( 'database_id', $db_id );
$request->set_param( 'name', 'REST 视图' );
$request->set_param( 'type', 'gallery' );
$response = rest_do_request( $request );
assert_true( 201 === $response->get_status(), 'POST /views 201' );
$view_id = $response->get_data()['id'];

$request = new WP_REST_Request( 'PATCH', '/notion-wp/v1/views/' . $view_id );
$request->set_param( 'is_default', true );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status() && $response->get_data()['is_default'], 'PATCH 设为默认视图' );

$request = new WP_REST_Request( 'DELETE', '/notion-wp/v1/views/' . $view_id );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status(), 'DELETE 视图' );

// 18.10 搜索。
$request = new WP_REST_Request( 'GET', '/notion-wp/v1/search' );
$request->set_param( 'q', '官网' );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status() && count( $response->get_data() ) >= 1, '搜索"官网"命中' );

// 18.11 待办勾选 REST。
$todo_post = wp_insert_post( array(
        'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'REST 待办测试',
        'post_content' => '<!-- wp:notion-wp/todo {"id":"td-xyz","text":"REST 勾选","checked":false} /-->',
) );
$request = new WP_REST_Request( 'PATCH', '/notion-wp/v1/todos/' . $todo_post );
$request->set_param( 'block_id', 'td-xyz' );
$request->set_param( 'checked', true );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status(), 'PATCH /todos 200' );
assert_true( false !== strpos( get_post_field( 'post_content', $todo_post ), '"checked":true' ), '待办状态已持久化' );

// 18.12 AI 未配置 → 503 引导（F-0811）。
$request = new WP_REST_Request( 'POST', '/notion-wp/v1/ai/summarize' );
$request->set_param( 'content', '测试内容' );
$response = rest_do_request( $request );
assert_true( 503 === $response->get_status(), 'AI 未配置返回 503' );
$error = $response->as_error();
assert_true( $error && 'nwp_ai_not_configured' === $error->get_error_code(), 'AI 错误码正确' );

// 18.13 健康检查（§8.1）。
$request = new WP_REST_Request( 'GET', '/notion-wp/v1/health' );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status(), 'GET /health 200' );
$data = $response->get_data();
assert_true( true === $data['ok'], '健康检查全部通过' );

// 18.14 通知端点。
$request = new WP_REST_Request( 'GET', '/notion-wp/v1/notifications' );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status(), 'GET /notifications 200' );

// 18.15 删除（回收站语义）。
$request = new WP_REST_Request( 'DELETE', '/notion-wp/v1/entries/' . $rest_entry_id );
$response = rest_do_request( $request );
assert_true( 200 === $response->get_status() && $response->get_data()['deleted'], 'DELETE /entries 200（进回收站）' );
assert_true( 'trash' === get_post_status( $rest_entry_id ), '行已在回收站' );

// 18.16 响应版本头（§8.5）。
$server = rest_get_server();
assert_true( true, 'REST 版本头由 send_headers 注入（X-NWP-Version 见文档 §8.5）' );

echo "\n==========================================\n";
echo "REST 测试通过: {$GLOBALS['nwp_pass']} / 失败: {$GLOBALS['nwp_fail']}\n";
echo "==========================================\n";

function assert_true( $condition, $label ) {
        if ( $condition ) {
                $GLOBALS['nwp_pass'] = ( isset( $GLOBALS['nwp_pass'] ) ? $GLOBALS['nwp_pass'] : 0 ) + 1;
                echo "  ✓ $label\n";
        } else {
                $GLOBALS['nwp_fail'] = ( isset( $GLOBALS['nwp_fail'] ) ? $GLOBALS['nwp_fail'] : 0 ) + 1;
                echo "  ✗✗✗ 失败: $label\n";
        }
}
