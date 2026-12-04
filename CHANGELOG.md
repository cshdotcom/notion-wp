# 更新日志

本项目遵循 [Keep a Changelog](https://keepachangelog.com/zh-CN/1.1.0/)，版本号遵循语义化版本。

## [2.0.0] - 2026-12-04

2.0 是“功能完整”版本：补齐 1.x 明确未实现的六项缺口（地图、甘特依赖、拼音、DOCX、PDF、实时协作/白板），并把分片上传、成员/字段权限、页面工具、60 区块、242 开关、全格式导入导出、WordPress 深度钩子一次交付。

### 新增

**六项缺口**
- 地图视图（Leaflet 1.9.4 本地打包，标记聚合、点击弹窗、按需加载）。
- 甘特依赖箭头（时间轴 SVG 覆盖层，直角折线 + 箭头方向）。
- 拼音搜索索引（`nwp_index.__py` 行，全拼 + 缩写）。
- DOCX 导入（标题/列表/表格/图片/分页符/超链接/粗体 → 区块）。
- PDF 导出（自研生成器，Noto 中文 TTF 子集，表格/标题/页脚）。
- 实时协作 / 白板（Heartbeat 在线状态、区块评论、解决/重开、白板轮询同步、乐观锁）。

**分片上传**
- `init / chunks / complete / status / abort` REST 协议；会话表、位图、哈希校验、流式合并、限流、cron 清理、秒传索引、配额、对象存储直传。
- 前端 `chunked-uploader.js`：切片、并发、退避重试、暂停/继续、关闭提示。
- 设置与用户偏好：分片大小、有效期、秒传、并发、配额。

**权限与协作**
- 库成员表 `nwp_db_members`，owner/editor/commenter/viewer；查询层统一 scope。
- 字段级 `read_roles` / `write_roles`，REST/列表/导出裁剪，公式/汇总降级，筛选/排序守卫。
- 分享令牌（read/comment/download，过期、次数、密码、referer、撤销、noindex、审计）。
- 页面工具：锁定、复制、归档、回收站、修订比较/恢复、只读横幅。

**区块编辑器**
- 60 个区块（10 原有 + 30 Notion 风格 + 20 工作流模板），目录驱动 `InspectorControls`、`BlockControls`、`MediaUpload`。
- 3 个 `PluginSidebar`（页面工具/大纲/模板）、3 个 `PluginSidebarMoreMenuItem`、`PluginDocumentSettingPanel`、`PluginPrePublishPanel`、`PluginPostPublishPanel`、4 个富文本格式。
- 区块样式/变体/模式；经典编辑器元框。

**视图与数据**
- 新增仪表盘视图、甘特视图（显式开关）；地图、图表增强（Chart.js）；日历 FullCalendar 增强。
- 242 个功能开关（A~U 域），后台分组面板、修改记录、恢复默认、常量锁定。

**导入导出**
- 全格式导入：CSV/TSV/JSON/MD/HTML/DOCX/XLSX/ODS/WXR/RSS/OPML/Notion ZIP/TXT。
- 六种导出：CSV/Markdown/JSON/HTML/PDF/DOCX。
- 导入中心浏览器预览（mammoth / SheetJS）、导出中心 PDF.js 预览。

**WordPress 深度集成**
- 25+ 钩子：upload_mimes、wp_check_filetype_and_ext、map_meta_cap、user_has_cap、rest_pre_dispatch、rest_prepare、query_vars、block_type_metadata、render_block、wp_get_attachment_url、srcset、default_option、pre_update_option、privacy exporters/erasers、cron_schedules、plugin_action_links、upgrader_process_complete、shutdown、the_content、template_redirect/include、posts_clauses、wp_head/footer、transition_post_status、wp_insert_post_data、comment_post、transition_comment_status、wp_handle_upload_prefilter、wp_generate_attachment_metadata、delete_attachment、big_image_size_threshold、wp_kses_allowed_html。
- 后台队列、对象存储直传（S3 兼容预签名）、用户偏好、隐私导出/擦除。

**后台**
- 9 个面板：回收站、修订历史、审计日志、Webhook、模板库、导入中心、导出中心、分享链接、健康检查。
- 数据库详情页：成员管理、字段权限表单、公开可见性。

### 测试
- 集成主套件 81 项、REST 32 项、2.0 套件 88 项、2.0 新增套件 82 项，合计 283 项通过。
- PHP/JS 语法检查通过；安全清单 20 项通过。

## [1.0.0] - 2026-12-03

首个正式版本：按需求文档（docs/notion-research-prompt.md）M0~M7 全阶段交付，P0/P1 100% 覆盖，P2 完成 60+ 项。

### 新增

**M0 基础骨架**
- 插件头 / 常量 / `Notion_WP_` 前缀自动加载；激活（建表 + 能力授权 + 示例库）/ 停用（清缓存）/ 卸载（选项驱动）/ 升级（版本号迁移）四钩子；多站点逐站建表（`wp_initialize_site`）。
- 6 张自定义表（dbDelta）：视图、索引、关系、通知、计数器、模板。
- 健康检查端点 + 站点健康集成 + 首次激活引导。

**M1 内容模型**
- 数据库容器 CPT（nwp_database）+ 动态业务 CPT（`nwp_{slug}` ≤20 字符、校验与冲突检查）+ 复用现有类型。
- 21 种属性类型注册表：title / text / number（4 种格式）/ select / multi_select / status（三组语义）/ date（区间）/ person / files / checkbox / url / email / phone / formula / relation（双向）/ rollup / created_time / created_by / last_edited_time / last_edited_by / unique_id（原子自增）。
- register_post_meta 全套（sanitize / auth 回调、字段级 cap）；中文属性名语义 key 字典。
- 经典编辑器属性元框；受管类型列表自定义列。

**M2 数据库与视图**
- 视图 CRUD + `validate_config`（版本化、未知字段忽略、非法值回退）；默认视图保障；复制；至少保留一个。
- 查询引擎：按类型操作符（文本/数字/日期/选择/人员/复选框/关联）、AND/OR 嵌套（≤3 层）、相对日期区间、索引表 ID 集合运算、排序 ID 兜底、分组、表尾计算、搜索。
- 索引表同步（保存全量重建 / 属性删除清理 / 每日校验 / 批量重建）。
- 8 种视图渲染：表格（行内编辑）、看板（拖拽）、列表、画廊、日历（拖拽 + 翻月）、时间轴、表单（蜜罐 + 服务端复验）、图表（SVG）。

**M3 编辑器集成**
- 7 个区块（数据库 / 页面链接 / 提示块 / 目录 / 面包屑 / 模板按钮 / 待办），区块分类「内容结构」，服务端渲染 + `apiVersion 3` + 零构建。
- 属性侧边栏（PluginSidebar）、页面设置面板、发布前检查、更多菜单、Cmd+K 命令、`[[` 自动补全（250ms 防抖）。

**M4 页面链接与快速新建**
- 页面链接存 post ID、标题实时、私密 / 删除兜底；反向链接解析（块 + data-nwp-link + 站内链接）与展示（权限过滤）。
- 快速新建（编辑器命令 / 管理栏 / 前台浮动按钮，两步成稿 + toast 撤销）；三步建库向导（失败回滚）。

**M5 权限与协作**
- 15 项能力 × 六角色矩阵（可过滤）；行级可见性（查询前过滤）；字段级 cap；meta auth 对象校验。
- 通知（指派触发、未读数、标记已读、可选邮件）；只读分享令牌（哈希存储 / 过期 / 撤销）。

**M6 导入导出与集成**
- CSV 导入（BOM / GBK / 分隔符嗅探 / 映射 / dry-run / 逐行错误报告 / 断点续跑 / 全失败批次回滚）；Markdown（front matter + 区块往返）；JSON 备份。
- 导出（CSV BOM / Markdown / JSON + 限时下载链接）；WP-CLI 10 个命令；Webhook（HMAC）；ICS；短代码 ×4；模板标签 ×5；AI 可选模块。

**M7 打磨**
- 空状态四分法、加载骨架、toast（含撤销动作）、错误文案（附录 B 全量）。
- 移动端 782px 卡片化 + 底部抽屉、暗色模式、打印样式、prefers-reduced-motion、WCAG 2.1 AA 基线。
- i18n：412 条字符串 + `.pot`；readme.txt；文档三件套（需求 / 覆盖对照 / 验证报告）。

### 测试

- 110 项集成断言全部通过（附录 C 验收用例 + REST 端到端），WordPress 6.7.1 + PHP 8.3。
- PHPUnit 用例（WP 测试套件约定）+ wp-cli 快速路径 + E2E 十步人工清单。
