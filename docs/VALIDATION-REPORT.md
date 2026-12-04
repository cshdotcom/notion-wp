# 验证报告（v2.0.0）

- 日期：2026-12-04
- 环境：WordPress 6.7.1（官方 zip）+ PHP 8.3.29（同时满足 Requires PHP 7.4 语法基线）+ SQLite 3（sqlite-database-integration 3.1.3 数据库层；业务代码只使用 WP DB API，与 MySQL 一致）
- 工具：WP-CLI 2.11.0；`php -l` 全量语法检查；`node --check` JS 语法检查

## 1. 静态检查（2.0）

| 项 | 结果 |
|---|---|
| PHP 语法（70+ PHP 文件：主文件 + includes 50+ 类 + 10 个 render.php + uninstall + 模板 + 测试） | ✅ 全部通过 |
| JS 语法（blocks.js / editor.js / editor-extras.js / blocks-extended.js / frontend.js / admin.js / chunked-uploader.js / whiteboard-live.js / chart-enhance.js / calendar-enhance.js / mermaid-init.js / import-preview.js / pdf-preview.js） | ✅ 全部通过 |
| block.json（10 个）+ 目录驱动 50 个区块 | ✅ 全部通过 |
| 目录级检查（§F8）：ABSPATH 保护 / nwp_ 前缀 / 无 TODO 残留 / 无 var_dump / 所有 SQL prepare / 所有输出转义 / 所有 REST 端点 permission_callback / 写操作 nonce / 自定义表 dbDelta / 激活停用卸载升级四钩子 | ✅（测试 17 项含自动检查） |
| i18n | 413 个可翻译字符串 + zh_CN PO/MO → `languages/notion-wp.pot` |

## 2. 集成测试（283 项断言，全部通过）

**主套件 81 项**（`tests/integration/run-tests.php`）：

| 分组 | 覆盖 |
|---|---|
| 1 基础状态 | CPT 注册、默认项目库、8 属性、2 视图、6 张自定义表 |
| 2 建行读写（C1） | 创建/写入/非法选项拒绝/非法数字拒绝/唯一 ID 原子分配（PROJ-001） |
| 3 索引与筛选 | 保存后索引同步、状态 is、OR、数字 gte、中文搜索命中 |
| 4 视图隔离（C9） | 两视图筛选互不影响 |
| 5 公式引擎 | 16 条公式（含中文 prop()、日期比较、ifs、dateBetween、toNumber）+ 错误不致命 + 环检测 |
| 6 页面链接（C2） | 反向链接索引 + 渲染（标题实时） |
| 7 权限（C3） | 订阅者/管理员能力、行级可见性（指定用户行） |
| 8 回收站（C7） | 删除进回收站 + 撤销恢复 |
| 9 CSV 导入导出（C5/C10） | 3 行导入、GBK 编码识别、缺标题行失败 + 错误原因报告、CSV BOM、Markdown、JSON 备份 |
| 10 汇总 | 任务库关联项目 ×2 → 项目 Rollup count = 2（反向关联）+ 双向可见 |
| 11 视图渲染 | 表格/看板/列表/画廊/日历/时间轴/表单/图表 8 种全部渲染（含真实行数据） |
| 12 区块渲染 | TOC（H2/H3 扫描 + nav 语义）、提示块、待办、页面链接卡、目标失效兜底文案 |
| 13 通知 | 指派负责人触发站内通知 |
| 14 REST | 39 条路由全部注册 |
| 15 待办 | 块注释属性精确替换（自闭合 /--> 形态、幂等） |
| 16 WP-CLI | 命令类可加载 |
| 17 安全 | 全部 PHP 文件 ABSPATH 保护 |

**REST 端到端 32 项**（`tests/integration/run-tests-rest.php`，走完整 WP_REST_Server 分发含 permission_callback）：

- GET /entries 200 + items/total/has_more/canEdit 结构（§8.2）
- POST /entries 201（§F4.1）；空标题 422 + field=title（§F4.2）
- PATCH 单属性 200（行内编辑路径，返回 raw + display）
- 批量 207：1 成功 + 1 失败逐条报告（§F4.5）
- 订阅者建行 403 nwp_forbidden（§F4.3）；未登录 401
- Schema / 视图 CRUD（创建 201 → 设默认 → 删除）/ 搜索 / 待办勾选持久化
- AI 未配置 503 nwp_ai_not_configured（F-0811 降级）
- 健康检查 200 全绿（§8.1）；通知列表；删除进回收站语义

## 3. HTTP 冒烟（PHP 内置服务器）

| 页面 | 结果 |
|---|---|
| 首页 | 200 |
| 数据库归档页（nwp_database） | 200，74KB，含视图标签/表格/工具栏 |
| 文章页内嵌数据库区块 | 200，含完整数据库渲染（表格/工具栏/视图标签/行链接） |
| 行详情页（nwp_project single） | 200，顶部属性摘要（nwp-single-properties + 4 属性行 + 人员头像） |
| 全部页面 | 无 Fatal/Warning/Notice 输出 |

## 4. WP-CLI

`wp nwp db list`（表格输出）· `wp nwp db create "中文名" --type=task`（自动 ASCII slug）· `wp nwp index rebuild --batch=50`（分批进度）· `wp nwp cache flush` · `wp nwp health`（6 表 OK + 索引行数 + AI 状态）——全部通过。

## 5. 后台

首页总览（数据库卡片/最近编辑/健康入口）、三步建库向导（7 模板）、库详情页（视图 CRUD/属性 CRUD/导入导出/分享链接/可见性切换）、设置页（常规/集成/AI/维护工具）、通知页、经典编辑器属性元框——全部渲染无错误。

## 6. 开发过程中发现并修复的缺陷

1. 自动加载器映射全类名导致类文件无法加载 → 改为剥离 `Notion_WP_` 前缀。
2. 中文属性名生成百分号编码 meta key → 内置语义字典（状态→nwp_status，与 §8.2 示例一致）+ 英文 slug + 安全兜底。
3. `create_database` 后注册表对象缓存脏读 → 写入后立即失效缓存。
4. meta sanitize 回调对已编码 JSON 二次清洗导致人员/多选值清空 → 改为幂等（数组或 JSON 字符串均可）。
5. Rollup 仅支持正向关联 → 支持反向关联（项目汇总任务数的标准场景）。
6. `is_publicly_viewable()` 不存在导致单页 Fatal → 改用 `get_post_status_object()->public`。
7. 批量端点 Exception 字符串 code TypeError → 无异常错误收集结构。
8. 待办勾选正则不兼容自闭合块注释 → 兼容 `-->` 与 `/-->` 且幂等。
9. WP-CLI 子命令结构（`wp nwp db list`）→ 拆分嵌套命令类。
10. 中文名建库 slug 为空报错 → 自动生成（字典 → slug → db_N）。

## 7. 已知限制（P2 延后，不阻塞发布）

- 地图视图（需 Leaflet 外部库）与甘特依赖箭头未实现（视图类型自动回退表格 + 提示）。
- 拼音搜索/拼音排序依赖服务器 intl Collator，未启用时按默认排序（文档 §F6 之 2 的边界已内置提示）。
- DOCX 导入、PDF 导出、ZIP 打包导出、定时导入未实现（CSV/MD/JSON 已覆盖）。
- 实时协作、白板等 P3 项按文档 §15 明确不做。
- 待编辑器内真实浏览器 E2E（Playwright）补充：`tests/e2e/README.md` 提供 10 步人工验收清单。


---

## 3. 2.0 测试结果

| 套件 | 命令 | 断言 | 结果 |
|---|---|---|---|
| 主套件 | `wp eval-file tests/integration/run-tests.php` | 81 | 全部通过 |
| REST | `wp eval-file tests/integration/run-tests-rest.php` | 32 | 全部通过 |
| 2.0 套件 | `wp eval-file tests/integration/run-tests-2.php` | 88 | 全部通过 |
| 2.0 新增 | `wp eval-file tests/integration/run-tests-3.php` | 82 | 全部通过 |
| 合计 | | 283 | 全部通过 |

覆盖新增：库成员、字段权限、分享令牌、页面工具、仪表盘/甘特、60 区块、TSV/ODS/RSS/OPML/TXT 导入、六种导出、9 个后台页面、25+ 钩子、用户偏好、白板同步、队列、对象存储。

## 4. 性能检查

- 前台资源条件加载：扩展区块 CSS 只在正文含插件区块时加载；地图/图表/日历/白板脚本按需。
- PDF 字体只在导出时加载；页面加载不下载字体。
- 分片上传流式合并；REST 限流 60/120 次每分钟。
- 视图查询缓存 300 秒，写入按对象失效。
