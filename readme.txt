=== Notion WP — 多维表格与内容结构 ===
Contributors: cshdotcom
Tags: database, notion, table, views, kanban, calendar, custom fields, block editor
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

用 WordPress 自己的内容，做 Notion 式的组织：给文章和页面加属性，用多种视图查看，在编辑器里两下完成链接、建库、建文章。

== Description ==

Notion WP 把「数据库 / 多维表格」带进 WordPress：行即文章，属性即自定义字段，视图即多种查看方式。它不是 Notion 克隆，而是把 Notion 的组织能力长在 WordPress 自己的内容模型上。

**核心能力**

* **数据库**：三步向导建库（项目 / 任务 / 客户 / 内容日历 / 读书清单 / 会议 / 自定义模板），行即 post，支持复用现有文章类型（给「文章」加属性也可以）。
* **属性（20+ 类型）**：标题、文本、数字（千分位/百分比/货币/进度条）、单选、多选、状态（待办/进行中/完成三组）、日期（含区间）、人员、文件、复选框、链接、邮箱、电话、公式、关联（双向）、汇总（Rollup）、创建/编辑时间与人、唯一 ID（原子自增）。
* **11 种视图**：表格、看板（拖拽改状态）、列表、画廊、日历（拖拽改日期、翻月）、时间轴/甘特（依赖箭头 + 今天线）、表单（蜜罐防垃圾）、图表（SVG + Chart.js 增强）、地图（Leaflet 标记聚合）、仪表盘（统计卡 + 状态分布）。
* **筛选与排序**：按类型提供操作符（包含 / 大于 / 早于 / 是我……），AND/OR 条件组，临时筛选不落库，排序走索引表 + ID 兜底分页稳定。
* **60 个编辑器区块**：数据库、页面链接、提示块、目录、面包屑、模板按钮、待办、书签、公式、白板；2.0 新增 Notion 风格内容块（标题/折叠/引用/代码/分栏/按钮/图片/图集/文件/音视频/嵌入/页面嵌入/时间线/卡片网格/分步/进度/徽标/首屏/统计/FAQ/价格/评价/图标/封面/同步块/图表）与工作流模板块（会议记录/更新日志/路线图/决策记录/团队名册/OKR/复盘/SWOT/用户画像/用户故事/缺陷报告/发布清单/入职指引/SOP/术语表/脚注/相关页面/最近文章/作者卡片/阅读进度）。
* **编辑器集成**：`[[` 自动补全插入内链；内容属性侧边栏（内联编辑）；发布前检查（空标题拦截）；命令面板 Cmd+K；快速新建两步成稿。
* **反向链接**：保存时解析页面链接与内链，详情页显示「被以下内容引用」（权限过滤）。
* **REST API**：`/wp-json/notion-wp/v1` 共 30+ 端点，全部带 permission_callback，错误结构统一（附录 F4），批量 207 逐条报告。
* **权限**：15+ 项能力（nwp_*）+ 六角色权限矩阵 + 库成员（owner/editor/commenter/viewer）+ 字段级 read_roles/write_roles 裁剪 + 分享令牌（过期/次数/密码/referer/撤销）。
* **导入导出**：CSV/TSV/JSON/Markdown/HTML/DOCX/XLSX/ODS/WXR/RSS/OPML/Notion ZIP/TXT 导入；CSV/Markdown/JSON/HTML/PDF/DOCX 导出；分片上传（断点续传/秒传/哈希校验）。
* **公式引擎**：prop() / if / ifs / 算术 / 字符串 / 日期 / 列表共 40+ 函数，环检测、步数上限、错误不白屏。
* **集成**：WP-CLI（`wp nwp db list|create|delete`、`wp nwp index rebuild`、`wp nwp cache flush`）、Webhook（HMAC 签名）、ICS 日历订阅、短代码（`[nwp_database]` 等 4 个）、模板标签（`nwp_get_field()` 等）、AI 可选模块（BYOK，未配置时优雅降级）。

**性能与安全**

* 可筛选属性全部写入 `nwp_index` 索引表，避免 meta_query 多条件 JOIN 爆炸；每日低峰一致性校验。
* 全部 SQL 用 `$wpdb->prepare`，全部输出转义，写操作 nonce + capability 双校验，附件代理保护私密文件。
* 移动端 782px 断点表格转卡片、筛选变底部抽屉；暗色模式；`prefers-reduced-motion`；WCAG 2.1 AA 基线。

== Installation ==

1. 上传 `notion-wp` 目录到 `/wp-content/plugins/`。
2. 在「插件」页启用。激活后自动创建示例「项目库」，并引导到建库向导。
3. 「Notion WP → 新建数据库」三步建库；或编辑器输入 `/database` 插入数据库区块。

== Frequently Asked Questions ==

= 数据存在哪里？ =

行即 `wp_posts`，属性存 postmeta，可筛选属性冗余到 `nwp_index` 索引表。停用插件不删数据；卸载默认保留，可在设置里开启「卸载时删除数据」。

= 支持经典编辑器吗？ =

提供属性元框降级（字段与区块面板一致，服务端统一校验），数据库区块提供短代码 `[nwp_database id="123"]`。

= 和 Yoast / RankMath / 缓存插件冲突吗？ =

不抢 SEO 插件的字段；私密内容自动 noindex、筛选 URL 规范化；内容更新时通知常见缓存插件清理（W3TC / WP Rocket / SG）。

== Screenshots ==

1. 数据库表格视图（行内编辑、筛选、排序）
2. 看板拖拽改状态
3. 日历视图拖拽改日期
4. 建库向导三步流程

== Changelog ==

= 2.1.0 =
* 修复：分享令牌旧数据 "uses" 未定义键 PHP 警告；插件 notion-wp-quick-create 编辑器报错（useCommand Hook 调用位置 + wp-commands 依赖 + 命令 context 三处叠加）；全站被误标 noindex 的 SEO 隐患。
* 修复：下载/导出中文文件名乱码（RFC 5987）；删除数据库后视图缓存不失效；视图/数据类功能开关的修改权限收紧到 nwp_manage_views。
* 新增：数据库详情页后台数据表格——搜索/筛选/排序/分页/行内编辑/行内新建/删除，全部无跳转。
* 新增：WebSocket 实时通道（设置里配置地址，断线自动降级 REST 轮询）；后台表格与前台视图共用。
* 新增：多 Webhook 管理（≤10 端点、按端点订阅事件、独立密钥、投递日志）；旧单一地址自动迁移。
* 新增：分享管理升级（改权限/删除/搜索/筛选；作者可分享可读内容；普通用户只看自己的）。
* 新增：数据库回收站（视图快照与完整恢复）；内容回收站指向 WordPress 原生回收站。
* 权限：订阅者/投稿者开放只读查看；作者新增分享与 AI。
* 测试：集成测试 324 项通过；真实 WP 6.7.1 环境安装实测 + 浏览器视觉验证。

= 1.0.0 =
* 首个正式版本：M0~M7 全阶段交付。
* 20+ 属性类型、8 种视图、7 个区块、公式引擎、双向关联与汇总、行级/字段级权限、CSV/Markdown/JSON 导入导出、WP-CLI、Webhook、ICS、通知中心、AI 可选模块。
* 110 项集成测试全部通过（附录 C 验收用例 + REST 端到端）。

== Upgrade Notice ==

= 2.1.0 =
修复编辑器 quick-create 报错与全站 noindex 隐患，请尽快更新；数据库后台新增完整数据表格与行内编辑。

= 1.0.0 =
首个版本。
