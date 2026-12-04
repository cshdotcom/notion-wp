# 更新日志

本项目遵循 [Keep a Changelog](https://keepachangelog.com/zh-CN/1.1.0/)，版本号遵循语义化版本。

## [2.1.0] - 2026-12-04

2.1 是"真实使用反馈"修复版：修复线上实测发现的三处编辑器/分享缺陷，补齐数据库后台的浏览编辑体验，把 Webhook、分享、回收站升级为完整管理能力，新增 WebSocket 实时通道（自动降级）。

### 修复

**线上实测缺陷（用户报告）**
- 修复 `class-share-tokens.php:217` 的 `Undefined array key "uses"` 警告（1.x 旧令牌数据缺少 uses/max_uses/revoked/created 键时不再报错）。
- 修复「插件 notion-wp-quick-create 遇到了错误，且无法被渲染」：`useCommand` 是 React Hook，旧版在 `useEffect` 回调内调用触发 Invalid hook call（React #321）；现改为组件渲染顶层调用。
- 修复同一命令注册的三个叠加问题：`wp-commands` 依赖缺失（WP<6.4 不加载整个脚本 / WP≥6.4 全局碰巧存在）、命令 `context: 'default'` 导致编辑器命令面板查不到 Notion 命令。现在「新建文章 / 新建数据库」出现在命令面板（Ctrl+K）。
- 修复严重 SEO 隐患：分享令牌模块 `register()` 曾把 `noindex,nofollow` 无条件挂到 `wp_robots` 过滤器——**整个站点**都会被标记 noindex；现在只对带 `?nwp_share=` 的分享页输出。

**其他修复**
- 修复删除数据库后视图对象缓存不失效（缓存 TTL 内恢复/列表读到旧视图）。
- 修复下载/导出文件名乱码：全部 Content-Disposition 改为 RFC 5987（`filename*=UTF-8''` + ASCII 兜底），覆盖受保护附件代理、PDF/DOCX/CSV/MD/HTML/JSON 导出、REST PDF 预览。
- 修复功能开关权限泄漏：19 处视图/数据类站点开关（view.*、data.*）的修改权限从查看级 `nwp_view_database` 收紧为 `nwp_manage_views`，普通用户只受开关影响、不能改开关。
- Webhook 事件名（`entry.create` 等含点号）不再被 `sanitize_key` 吃掉点号。

### 新增

**数据库后台数据表格（数据库详情页顶部「数据」区）**
- 搜索（350ms 防抖、服务端过滤）、视图切换、属性筛选下拉（单选/多选/状态）、点列头排序、分页。
- 行内编辑：点单元格即改（按属性类型渲染输入器），Enter/失焦保存、Esc 取消、失败恢复原值；标题同样可改。全程 REST 通信，不跳转页面。
- 行内新建（输入标题回车）、删除（进 WP 回收站）、直达编辑器/前台。
- 实时提示：他人修改数据时顶部出现「数据刚被他人更新」条，一键刷新。

**WebSocket 实时通道 + 自动降级（live.js）**
- 设置 → 协作 →「WebSocket 实时通道地址」：配置后优先 WS 推送（毫秒级），断线指数退避重连（最多 5 次），仍失败**自动降级**为 REST 轮询（30s），未配置直接 REST 模式；支持 `nwp_live_ws_url` 过滤器。
- 后台数据表格、前台数据库视图、编辑器在线状态共用同一通道；WS 在线时跳过 REST 轮询。

**多 Webhook 管理**
- Webhook 页升级为多端点管理：每端点独立标签 / 地址 / 签名密钥 / 事件订阅（新建/更新/回收站/永久删除）/ 启用开关；上限 10 个、地址去重。
- 旧版单一 `webhook_url` 设置自动迁移为第一个端点；投递日志记录目标与状态，30 天自动清理。

**分享管理升级**
- 分享链接页：按对象标题搜索、按范围筛选；每条令牌显示标签 / 创建者 / 过期 / 次数 / 状态（生效中/已撤销/已过期）。
- 令牌可「改权限」（范围 / 有效期 / 次数上限，行内编辑）、「删除」（区别于撤销）；新建支持对象下拉选择（只列有权查看的内容）。
- 作者角色可分享自己能读的内容（只读令牌）；普通用户只看到自己创建 / 可编辑对象的令牌。

**数据库回收站（重构）**
- 删除数据库前把视图配置快照进 post meta，恢复时完整还原（旧版删库即丢全部视图）。
- 回收站页改为「数据库回收站」：列表、恢复、永久删除（连带行）；内容（文章/页面/行）回收站直接指向 WordPress 原生回收站，不再重复造一份。

**权限矩阵（普通用户开放安全能力）**
- 订阅者 / 投稿者：可查看数据库与行（只读；行级 / 字段级权限仍会裁剪）。
- 作者：新增分享与 AI 能力（AI 只发送用户显式选中的文本）。

### 测试
- 集成测试合计 324 项通过：主套件 82、协作/成员 88、2.0 新增 82、REST 32、2.1 新增 40。
- 真实 WP 6.7.1 + SQLite 环境安装实测 + 浏览器视觉验证（后台数据表格 / 分享 / Webhook / 回收站 / 编辑器无错误横幅 / 前台数据库页 / 命令面板命令注册）。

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
