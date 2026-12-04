# 开发指南

## 1. 目录结构

```text
notion-wp/
├── notion-wp.php                 # 主文件：常量、自动加载、激活/升级、服务容器
├── uninstall.php                 # 卸载（默认保留数据）
├── includes/
│   ├── class-plugin.php          # 单例服务容器
│   ├── class-install.php         # 建表、默认数据、升级
│   ├── class-post-types.php      # CPT、状态、分类法
│   ├── class-properties.php      # 属性类型、校验、格式化
│   ├── class-entries.php         # 行 CRUD、序列化、写入后处理
│   ├── class-query.php           # 筛选/排序/搜索/索引查询
│   ├── class-views.php           # 视图 CRUD、配置校验
│   ├── class-formula.php         # 公式引擎
│   ├── class-rollup.php          # 汇总
│   ├── class-relations.php       # 关联/反向链接
│   ├── class-backlinks.php       # 反向链接解析
│   ├── class-index-table.php     # nwp_index 索引
│   ├── class-pinyin.php          # 拼音搜索
│   ├── class-members.php         # 库成员（记录级权限）
│   ├── class-field-permissions.php # 字段级权限
│   ├── class-share-tokens.php    # 分享令牌
│   ├── class-page-tools.php      # 锁定/复制/归档/回收站/修订
│   ├── class-permissions.php     # 能力、角色、审计
│   ├── class-collaboration.php   # 在线状态、评论、白板同步
│   ├── class-upload-sessions.php # 分片上传
│   ├── class-object-storage.php  # 对象存储直传
│   ├── class-queue.php           # 后台队列
│   ├── class-user-preferences.php# 用户偏好
│   ├── class-importer.php        # CSV/MD/JSON 导入
│   ├── class-importer-docx.php   # DOCX 导入
│   ├── class-importer-all-formats.php # 全格式导入
│   ├── class-exporter.php        # CSV/MD/JSON/HTML 导出
│   ├── class-exporter-docx.php   # DOCX 导出
│   ├── class-pdf.php             # PDF 生成（TTF 子集）
│   ├── class-blocks.php          # 原有区块渲染
│   ├── class-blocks-extended.php # 60 区块注册/渲染
│   ├── class-editor.php          # 编辑器资产
│   ├── class-frontend.php        # 前台视图/区块渲染
│   ├── class-admin.php           # 后台数据库/设置/上传/导入导出
│   ├── class-admin-pages.php     # 后台 9 个面板
│   ├── class-rest-*.php          # REST 控制器（10 个）
│   ├── class-wp-integration.php  # WordPress 深度钩子
│   ├── class-webhooks.php        # Webhook/ICS/SEO
│   ├── class-templates.php       # 模板库/模式
│   ├── class-feature-registry.php# 242 开关
│   ├── class-ai.php              # AI
│   ├── class-cli.php             # WP-CLI
│   ├── class-notifications.php   # 通知
│   ├── class-shortcodes.php      # 短代码
│   ├── class-files.php           # 附件代理
│   ├── class-taxonomies.php      # 分类法
│   └── data/                     # 数据目录（拼音表、区块目录）
├── blocks/                       # 原有 10 个区块（block.json + render.php）
├── assets/
│   ├── js/                       # blocks.js / editor.js / editor-extras.js / blocks-extended.js / frontend.js / admin.js / chunked-uploader.js / whiteboard-live.js
│   ├── css/                      # frontend.css / editor.css / admin.css / blocks-extended.css
│   ├── fonts/                    # Noto Sans/Serif SC、Sarasa Mono（PDF）
│   └── vendor/                   # Leaflet、KaTeX（本地打包）
├── templates/database.php        # 数据库单页模板
├── languages/                    # pot/po/mo
├── docs/                         # 文档（本目录）
└── tests/                        # PHPUnit / 集成 / REST / e2e
```

## 2. 启动顺序

1. `notion-wp.php` 定义常量、注册自动加载、加载 `Feature_Registry`。
2. `plugins_loaded`（优先级 5）跑升级例程；（优先级 20）`Plugin::boot()`。
3. `boot()` 构造服务并调用 `register()`。
4. `do_action('nwp_loaded')`。
5. REST 控制器在 `rest_api_init` 注册。
6. WP-CLI 存在时注册命令。
7. 站点健康、激活引导。

## 3. 命名约定

- 类：`Notion_WP_Sub_Class` → `includes/class-sub-class.php`。
- 钩子：`nwp_` 前缀。
- 选项：`nwp_*`；设置合并为 `notion_wp_settings`。
- 表：`{$wpdb->prefix}nwp_*`，通过 `Notion_WP_Install::table()` 取名。
- REST：`/notion-wp/v1/*`。
- 区块：`notion-wp/*`。
- 功能开关：`domain.key`。

## 4. 数据流

### 保存一行

```text
REST /entries POST
  → permission_callback（登录 + cap + api.write）
  → Entries::create()
      → wp_insert_post()
      → Properties::update_value()（逐属性校验）
      → Entries::after_write()
          → 版本号 +1
          → 唯一 ID 分配
          → 公式/汇总计算
          → Index_Table::sync_post()
          → Backlinks::parse_and_store()
          → 缓存失效
          → Notifications::maybe_notify_on_save()
          → do_action('nwp_entry_updated')
  → serialize()（字段级裁剪）
```

### 渲染视图

```text
render_database($db_id, $view_id)
  → Members::can_view()（无权 → 占位）
  → Views::get() / default_view()
  → 类型开关检查（关闭 → 表格回退 + 提示）
  → 对应 render_*()
  → Query::query()（成员 + 字段筛选守卫 + 索引）
```

## 5. 新增 REST 端点

1. 在对应控制器 `register_routes()` 加 `register_rest_route()`。
2. `permission_callback` 使用基类 `require_cap()` / `require_read()` 或自定义（必须登录 + cap + 归属）。
3. 参数用 `args` 声明 `type`/`sanitize_callback`/`required`。
4. 返回用 `$this->respond()`；错误用 `$this->error()`。
5. 在 `docs/REST-API.md` 加一行。
6. 在 `tests/integration/run-tests-rest.php` 或 `run-tests-3.php` 加测试。

## 6. 新增功能开关

1. `Feature_Registry::defaults()` 加 key、default、cap、note。
2. 读取处 `nwp_feature_enabled( $key )`。
3. 关闭时降级：入口消失 / REST 404 / 数据保留。
4. 在 `docs/FEATURES.md` 加一行。
5. 在 `run-tests-2.php` 加开关往返 + 无权限测试。

## 7. 编码规范

- WordPress Coding Standards（`composer lint`）。
- 所有输出转义：`esc_html` / `esc_attr` / `esc_url` / `wp_kses_post`。
- 所有输入转义/校验：`sanitize_key` / `absint` / `wp_unslash` / `wp_verify_nonce`。
- 所有数据库查询 `$wpdb->prepare`。
- 所有 PHP 文件顶部 `defined( 'ABSPATH' ) || exit;`。
- 所有 JS 用 IIFE + `'use strict'`，不依赖构建。
- 所有区块动态渲染，不在前端暴露敏感数据。

## 8. 调试

- `WP_DEBUG` + `WP_DEBUG_LOG`。
- `nwp_feature_enabled()` 未注册 key 在 debug 下 `trigger_error`。
- 健康检查页：`wp-admin → Notion WP → 健康检查`。
- REST：`/notion-wp/v1/health`。
- 队列：`nwp_job_queue` 表。
- 审计：`wp-admin → Notion WP → 审计日志`。

## 9. 发布流程

1. 更新版本号（主文件、常量、readme.txt、package.json、CHANGELOG.md）。
2. 跑全部测试。
3. `git add -A && git commit -m "feat: ..."`.
4. `git tag -a vX.Y.Z -m "..."`.
5. `git push origin main && git push origin vX.Y.Z`.
6. GitHub Release 说明引用 CHANGELOG。

## 10. 兼容性

- WordPress 6.4+，PHP 7.4+。
- 区块编辑器（Gutenberg）、经典编辑器（元框降级）。
- 多站点：网络激活按站点建表；能力按站点授予。
- 缓存插件：监听 `nwp_entry_updated` / `nwp_entry_deleted`。
- 主题：`templates/database.php` 可被子主题覆盖（`template_include` 过滤器）。
- 多语言：`languages/notion-wp.pot`，加载 `notion-wp` 文本域。
