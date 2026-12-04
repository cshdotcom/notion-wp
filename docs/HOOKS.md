# WordPress 全栈钩子地图与 Notion WP 实现对照

> 本文是主文档的补充件，不重复 F-0167、F-0849、F-0850、F-0872 的条目定义，只写两件事：WordPress 全栈钩子怎么用，以及 Notion WP 在每个钩子上做了什么。最后附第三方可用的 `nwp_` 自定义钩子清单。

---

## 1. 先看时序，再看单个钩子

一次请求的钩子顺序（后台与前台都从这里分叉）：

```text
muplugins_loaded
  → plugins_loaded
    → setup_theme
      → after_setup_theme
        → init
          ├─ admin_init（后台）
          ├─ rest_api_init（REST）
          ├─ wp_loaded
          │   → parse_request → pre_get_posts → template_redirect → wp → template_include → 渲染
          └─ shutdown
```

插件最容易犯的错，是把该在 `init` 做的事放到 `plugins_loaded`，或者把该在 `rest_api_init` 注册的路由放到 `init`。位置错了，功能时灵时不灵，还不报错。

Notion WP 的做法：

- 常量、自动加载、插件主体在 `plugins_loaded`（优先级 20）之前就位；
- CPT、分类法、区块、短代码、rewrite 在 `init`；
- REST 路由在 `rest_api_init`；
- 后台菜单在 `admin_menu`，脚本在 `admin_enqueue_scripts` / `enqueue_block_editor_assets`；
- 前台资源在 `wp_enqueue_scripts`，且只在正文含插件区块时加载（省服务器资源）。

---

## 2. 全栈钩子表与实现对照

| 钩子 | 时机 | 该做什么 | 不该做什么 | Notion WP 的实现 |
|---|---|---|---|---|
| `muplugins_loaded` | 所有普通插件之前 | 定义常量、注册自动加载 | 注册文章类型 | 不使用（普通插件不能依赖 mu 加载顺序） |
| `plugins_loaded` | 所有插件加载完 | 加载文本域、初始化单例、检查依赖版本 | 注册 CPT、注册路由 | `notion_wp()->boot()`（优先级 20），加载 `Feature_Registry` |
| `setup_theme` | 主题加载前 | 需要早于主题的过滤器 | 输出内容 | 不使用 |
| `after_setup_theme` | 主题 functions 之后 | 移除主题钩子、加主题支持 | 注册 CPT | 不使用 |
| `init` | 每次请求 | `register_post_type`、`register_taxonomy`、`register_block_type`、`add_rewrite_rule`、短代码 | 输出 HTML、做重查询 | `Post_Types::register`（优先级 9 注册状态、10 注册类型）、`Editor::register_blocks`（25）、`Blocks_Extended::register_blocks`（26）、`Share_Tokens`/`Queue` cron |
| `admin_init` | 后台请求 | 注册设置、`add_cap`、处理表单提交 | 渲染 | `WP_Integration::hook_list_columns`、`Plugin::maybe_redirect_wizard` |
| `admin_menu` | 后台菜单构建 | 加菜单页 | 放业务逻辑 | `Admin::register` + `Admin_Pages::menus` |
| `admin_enqueue_scripts` | 后台资源 | 按页面条件加载脚本 | 全局加载大包 | 仅在 `notion-wp` 相关页面加载 admin.js/css |
| `enqueue_block_editor_assets` | 区块编辑器 | 注册编辑器插件脚本 | 输出前台样式 | `Editor::enqueue_editor_assets`、`Blocks_Extended::enqueue_assets` |
| `wp_enqueue_scripts` | 前台资源 | 前台 CSS/JS | 依赖 jQuery 全局 | `Frontend::register_assets_for_editor` / `Blocks_Extended` 条件加载 |
| `rest_api_init` | REST 请求 | `register_rest_route` | 直接查库输出 | `Plugin::boot` 内统一注册 10 个控制器 |
| `pre_get_posts` | 主查询构建前 | 改主查询（归档、搜索） | 改后台列表、改非主查询 | `Page_Tools::exclude_archived`（排除归档） |
| `posts_clauses` / `posts_where` / `posts_join` / `posts_orderby` | SQL 拼装 | 自定义查询条件 | 拼未转义字符串 | `Query` 使用 `$wpdb->prepare`，不拼未转义字符串 |
| `template_redirect` | 模板选择前 | 重定向、权限拦截、设置 404 | 输出大量内容 | `WP_Integration::share_token_guard`（无效令牌跳首页） |
| `template_include` | 模板路径确定 | 换成插件模板 | 直接 include | `Frontend` 提供 `templates/database.php` |
| `wp` | 查询完成 | 基于查询结果做逻辑 | 再发起主查询 | 不使用 |
| `the_content` | 内容输出 | 追加区块渲染、注入短代码结果 | 在 `is_admin` 或 feed 里也跑 | `Page_Tools::readonly_banner`（优先级 5，判断 `in_the_loop && is_main_query`） |
| `wp_head` / `wp_footer` | 头尾输出 | 加 meta、预加载 | 输出大段内联脚本 | `Webhooks::maybe_noindex`、`maybe_canonical` |
| `save_post` / `save_post_{type}` | 保存后 | 写 meta、同步关联、清缓存 | 直接 `wp_update_post`（会递归） | `Admin::save_meta_box`（nonce + cap）、`Collaboration::sync_whiteboard`、`Entries::after_write` |
| `transition_post_status` | 状态变化 | 发布通知、状态同步 | 假设旧状态存在 | `WP_Integration::post_transition`（审计） |
| `wp_insert_post_data` | 写入前 | 改标题/内容/slug | 做重查询 | `WP_Integration::insert_post_data`（标题 trim、归档状态权限） |
| `comment_post` / `wp_insert_comment` | 新评论 | 通知、审核标记 | 假设已审核 | `WP_Integration::comment_posted`（审计） |
| `transition_comment_status` | 评论状态变化 | 审核通过后发通知 | 在未审核时发 | `WP_Integration::comment_transition` |
| `wp_handle_upload_prefilter` | 上传前 | 校验 MIME、大小、文件名 | 直接删文件 | `WP_Integration::upload_prefilter`（拒绝 php/svg/exe 等） |
| `wp_handle_upload` | 上传落盘 | 移动文件、改目录 | 假设目录可写 | 分片上传不走此路；普通上传走核心 |
| `wp_generate_attachment_metadata` | 生成缩略 | 加水印、记尺寸 | 递归生成 | `WP_Integration::attachment_metadata`（审计） |
| `delete_attachment` | 删除附件 | 清临时分片、清缓存 | 假设文件已删 | `Upload_Sessions::on_delete_attachment` |
| `upgrader_process_complete` | 插件升级完成 | 跑迁移、清缓存 | 做长任务 | `WP_Integration::after_upgrade`（重建表、同步能力） |
| `plugin_action_links_{plugin}` | 插件列表 | 加"设置"链接 | 加重型操作 | `WP_Integration::plugin_action_links` |
| `cron_schedules` | 定时计划 | 加自定义间隔 | 在每次请求里注册 | `WP_Integration::cron_schedules`（5 分钟 / 15 分钟） |
| `wp_privacy_personal_data_exporters` | 隐私导出 | 注册导出器 | 导出未脱敏数据 | `WP_Integration::privacy_exporters` |
| `wp_privacy_personal_data_erasers` | 隐私擦除 | 注册擦除器 | 真删不该删的 | `WP_Integration::privacy_erasers`（匿名化作者，不删内容） |
| `shutdown` | 请求结束 | 写日志、关连接 | 做重查询 | `WP_Integration::shutdown_log`（仅 WP_DEBUG） |
| `map_meta_cap` | 能力映射 | 记录级权限 | 在前端判 | `Permissions::map_meta_cap`、`Page_Tools::map_meta_cap`（锁定） |
| `user_has_cap` | 动态能力 | 多站点按站点判 | 提升权限 | `WP_Integration::user_has_cap`（分享令牌只读） |
| `rest_pre_dispatch` | 请求前置 | 限流、审计 | 直接查库输出 | `WP_Integration::rest_pre_dispatch`（60/120 次每分钟） |
| `rest_prepare_{post_type}` | REST 响应裁剪 | 字段级权限 `unset` | 泄露敏感字段 | `Entries::serialize` 内 `filter_registry_for_user` |
| `query_vars` | 允许的查询参数 | 自定义参数白名单 | 接受任意参数 | `WP_Integration::query_vars`（`nwp_view`、`nwp_share`、`nwp_database`） |
| `block_type_metadata` | 区块元数据 | 改 `supports`、`attributes` | 破坏编辑器 | `Blocks_Extended::block_metadata` |
| `render_block` / `render_block_{name}` | 区块渲染 | 动态块输出、权限过滤 | 输出未转义内容 | 各 `render.php` + `Blocks_Extended::render` |
| `wp_get_attachment_url` | 附件 URL | 私有附件换成代理地址 | 泄露真实路径 | `WP_Integration::attachment_url` |
| `wp_calculate_image_srcset` | 响应式图 | 私有附件禁用 srcset 直链 | 泄露路径 | `WP_Integration::disable_srcset` |
| `default_option_{option}` | 默认值 | 与 `Feature_Registry` 默认值配合 | 覆盖用户设置 | `WP_Integration::default_option` |
| `pre_update_option_{option}` | 写入前 | 校验开关值合法性 | 写入未知 key | `WP_Integration::validate_features_option` |
| `big_image_size_threshold` | 大图缩放阈值 | 设为 0 关闭缩放，慎用 | 影响所有图片 | `WP_Integration::big_image_threshold`（2560，可过滤） |
| `wp_kses_allowed_html` | 允许的 HTML | 按上下文给 | 全局放开 | `WP_Integration::allowed_html`（details/summary/mark） |
| `posts_search` | 原生搜索 | 属性与拼音并入 | 只查标题 | `WP_Integration::posts_search` |
| `comments_open` | 评论开关 | 页面级评论 | 全局强制开 | `WP_Integration::maybe_close_comments` |
| `oembed_response_data` | oEmbed | 带属性上下文 | 泄露私密数据 | `WP_Integration::oembed_data` |
| `the_content_feed` | RSS | 带属性摘要 | 输出大段 HTML | `WP_Integration::feed_content` |
| `post_row_actions` / `page_row_actions` | 列表行操作 | 复制/锁定/归档/导出 | 加重型操作 | `Page_Tools::row_actions`、`WP_Integration::row_actions` |

---

## 3. 关键过滤器与使用方式

| 过滤器 | 用途 | 注意 | 实现位置 |
|---|---|---|---|
| `upload_mimes` | 允许的文件类型 | 别放开 `php`/`svg`/`exe` | `WP_Integration::upload_mimes`（docx/xlsx/ods/opml/tsv/md） |
| `wp_check_filetype_and_ext` | 真实类型校验 | 与 `finfo` 双校验，防改名绕过 | `Upload_Sessions::verify_real_mime` + 合并前 `wp_check_filetype_and_ext` |
| `map_meta_cap` | 能力映射 | 在这里做记录级权限，别在前端 | `Permissions::map_meta_cap` |
| `user_has_cap` | 动态能力 | 多站点按站点判 | `WP_Integration::user_has_cap`（分享令牌） |
| `rest_prepare_{post_type}` | REST 响应裁剪 | 字段级权限在这里 `unset` | `Entries::serialize` |
| `rest_pre_dispatch` | 请求前置 | 限流、审计 | `WP_Integration::rest_pre_dispatch` |
| `query_vars` | 允许的查询参数 | 自定义参数必须白名单 | `WP_Integration::query_vars` |
| `block_type_metadata` | 区块元数据 | 改 `supports`、`attributes` | `Blocks_Extended::block_metadata` |
| `render_block` / `render_block_{name}` | 区块渲染 | 动态块输出、权限过滤 | 各渲染器 |
| `wp_get_attachment_url` | 附件 URL | 私有附件换代理 | `WP_Integration::attachment_url` |
| `wp_calculate_image_srcset` | 响应式图 | 私有附件禁用 srcset | `WP_Integration::disable_srcset` |
| `default_option_{option}` | 默认值 | 与 `Feature_Registry` 默认值配合 | `WP_Integration::default_option` |
| `pre_update_option_{option}` | 写入前 | 校验开关值合法性 | `WP_Integration::validate_features_option` |
| `wp_privacy_personal_data_exporters` | 隐私导出 | 注册导出器 | `WP_Integration::privacy_exporters` |
| `wp_privacy_personal_data_erasers` | 隐私擦除 | 注册擦除器 | `WP_Integration::privacy_erasers` |
| `cron_schedules` | 定时计划 | 加自定义间隔 | `WP_Integration::cron_schedules` |
| `plugin_action_links_{plugin}` | 插件列表 | 加"设置"链接 | `WP_Integration::plugin_action_links` |
| `upgrader_process_complete` | 升级完成 | 迁移、清缓存 | `WP_Integration::after_upgrade` |
| `shutdown` | 请求结束 | 写日志 | `WP_Integration::shutdown_log` |

---

## 4. 优先级与执行规则

- 默认优先级 10，数字越小越早；同一钩子同一优先级按注册顺序。
- `accepted_args` 必须显式写，默认只传 1 个参数，这是"回调收不到第二个参数"的最常见原因。Notion WP 所有多参数钩子都显式声明了 `accepted_args`。
- 想覆盖别人的钩子，用更大优先级（如 20）；想抢在前面，用 5 或 1。
- `remove_action` 必须在原钩子注册之后执行，通常放 `after_setup_theme` 或 `init` 的较晚优先级。
- 嵌套保存要防重入：进入回调先 `remove_action( 'save_post', ... )`，结束再 `add_action`，或用静态标志位。
- 多站点：`switch_to_blog()` 后钩子仍在，别忘了 `restore_current_blog()`。

---

## 5. Notion WP 自定义钩子

命名统一 `nwp_`，参数、时机、返回契约如下。第三方扩展应只依赖这些钩子，不要直接改插件文件。

| 钩子 | 类型 | 参数 | 用途 | 实现位置 |
|---|---|---|---|---|
| `nwp_loaded` | action | `$plugin` | 插件初始化完成 | `Plugin::boot` |
| `nwp_before_render_database` | action | `$db_id, $view` | 渲染前注入 | `Frontend::render_database` |
| `nwp_after_render_database` | action | `$db_id, $view` | 渲染后追加 | `Frontend::render_database` |
| `nwp_query_args` | filter | `$args, $db_id` | 改查询参数 | `Query::query` |
| `nwp_query_results` | filter | `$rows, $db_id` | 改结果集 | `Query::query` |
| `nwp_view_config` | filter | `$config, $view_id` | 改视图配置 | `Views::validate_config` |
| `nwp_block_attributes` | filter | `$attrs, $block` | 改块属性 | `Blocks_Extended::render` |
| `nwp_page_link_resolve` | filter | `$target_id, $context` | 改页面链接解析 | `Blocks::render_page_link_block` |
| `nwp_feature_enabled` | filter | `$enabled, $key` | 覆盖开关（不能提权） | `Feature_Registry::enabled` |
| `nwp_capability_map` | filter | `$map, $role` | 改能力映射 | `Permissions::capabilities` |
| `nwp_comment_validate` | filter | `$ok, $data` | 评论前置校验 | `Collaboration::add_comment` |
| `nwp_upload_chunk_size` | filter | `$bytes` | 改分片大小 | `Upload_Sessions::chunk_size` |
| `nwp_upload_validate` | filter | `$ok, $file` | 上传校验扩展 | `Upload_Sessions::complete_session` |
| `nwp_upload_before_merge` | action | `$session` | 合并前 | `Upload_Sessions::complete_session` |
| `nwp_upload_completed` | action | `$attachment_id, $session` | 上传完成 | `Upload_Sessions::complete_session` |
| `nwp_import_row` | filter | `$row, $map` | 导入行转换 | `Importer_All_Formats::import_parsed_rows` |
| `nwp_export_row` | filter | `$row, $db_id` | 导出行裁剪 | `Exporter::collect` |
| `nwp_settings_fields` | filter | `$fields` | 加设置项 | `Admin::render_settings_page` |
| `nwp_admin_notices` | action | 无 | 后台提示 | `Admin` |
| `nwp_uninstall_cleanup` | filter | `$cleanup` | 卸载是否清数据 | `uninstall.php` |
| `nwp_feature_changed` | action | `$key, $old, $new, $user_id` | 开关变更审计 | `Feature_Registry::set` |
| `nwp_features_reset` | action | `$domain, $reset, $user_id` | 域重置审计 | `Feature_Registry::reset_domain` |
| `nwp_db_member_added` | action | `$db_id, $user_id, $role` | 成员添加 | `Members::add` |
| `nwp_db_member_removed` | action | `$db_id, $user_id, $role` | 成员移除 | `Members::remove` |
| `nwp_db_member_updated` | action | `$db_id, $user_id, $role, $old_role` | 成员角色变更 | `Members::add` |
| `nwp_page_duplicated` | action | `$old_id, $new_id` | 页面复制后 | `Page_Tools::duplicate` |
| `nwp_whiteboard_updated` | action | `$post_id, $data, $version` | 白板更新 | `Collaboration` / `REST_Collab` |
| `nwp_queue_job` | filter | `$result, $payload, $job` | 自定义队列任务 | `Queue::run_job` |
| `nwp_role_capabilities` | filter | `$capabilities` | 改角色能力矩阵 | `Permissions::capabilities` |
| `nwp_big_image_threshold` | filter | `$threshold` | 大图阈值 | `WP_Integration::big_image_threshold` |
| `nwp_share_token_accessed` | action | `$object_id, $entry, $token` | 令牌访问审计 | `Share_Tokens` |

---

## 6. 钩子安全清单

- 每个写操作钩子里都要 nonce + cap + 归属三件套，不能只靠"这个钩子只有后台触发"。
- `save_post` 里读 `$_POST` 前先判 `DOING_AUTOSAVE`、`wp_is_post_revision`。
- REST 钩子里不要假设 `is_user_logged_in()`，Cookie 与 Application Password 都可能有。
- 过滤器返回类型必须与输入一致，返回 `null` 会让调用方崩。
- 钩子里不要做 `sleep`、远程请求、全表扫描；这些放 cron 或队列。
- 每个自定义钩子都要在文档里写"参数、时机、返回契约"，否则第三方不敢用。

Notion WP 的实现检查点：

- `Admin::save_meta_box` / `save_page_tools_meta_box`：nonce + `current_user_can('edit_post')` + revision/autosave 判断。
- `Admin_Pages::handle_action`：`check_admin_referer('nwp_admin_action')` + 逐操作 cap。
- `Upload_Sessions`：逐片 nonce/令牌 + `upload_files` + 会话归属。
- `REST_Controller::require_cap`：登录 + cap + `api.enabled`/`api.write` 门控；失败统一 404/403，不暴露路由存在性。
- `Query::query`：库成员校验（H22）先于业务筛选；字段级筛选守卫（H23）。
- `Field_Permissions::filter_write`：无写权限字段被忽略并回传 `ignored_fields`，不整单失败。
