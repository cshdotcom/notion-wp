# Notion WP — 多维表格与内容结构（WordPress 插件）

> 用 WordPress 自己的内容，做 Notion 式的组织：给文章和页面加属性，用多种视图查看，在编辑器里两下完成链接、建库、建文章。

[![Version](https://img.shields.io/badge/version-2.0.0-blue)]() [![WP](https://img.shields.io/badge/WordPress-6.4%2B-blue)]() [![PHP](https://img.shields.io/badge/PHP-7.4%2B-blue)]() [![License](https://img.shields.io/badge/license-GPL--2.0--or--later-green)]() [![Tests](https://img.shields.io/badge/tests-283%20passing-brightgreen)]()

基于 1000 项功能研究（`docs/notion-research-prompt.md`，F-0001~F-1000）与完整施工规格开发：**全部 P0、全部 P1、全部 P2，以及实时协作/白板等 P3 已实现**（2.0 新增地图、甘特依赖、拼音、DOCX、PDF、分片上传、成员/字段权限、60 区块）。覆盖明细见 `docs/FEATURE-COVERAGE.md`，测试结果见 `docs/VALIDATION-REPORT.md`。

## 它是什么

- **内容结构化层**：数据库 = 文章类型 + 属性 + 视图；行即 `wp_posts`，属性存 postmeta + 索引表，不自建平行内容体系。
- **编辑器增强层**：斜杠命令、`[[` 页面链接、数据库区块、快速新建、属性侧边栏。
- **轻量协作层**：指派通知、行级/字段级权限、修订、回收站、分享令牌。

## 快速开始

```bash
# 1. 放入插件目录
cd wp-content/plugins && git clone https://github.com/cshdotcom/notion-wp.git
# 2. 后台启用（激活自动创建示例「项目库」并引导到向导）
# 3. 开始使用
#    - Notion WP → 新建数据库（三步向导，可跳过）
#    - 编辑器输入 /database 插入数据库区块，输入 [[ 搜索并链接站内页面
```

## 2.0 新增（v2.0.0）

- **地图视图**：Leaflet 1.9.4 本地打包，标记聚合、点击弹窗、按需加载。
- **甘特依赖箭头**：时间轴 SVG 覆盖层，按行条几何计算直角折线与箭头。
- **拼音搜索索引**：`项目 → xiangmu`、`项目计划 → xmjh`，索引载荷 = 全拼 + 缩写。
- **DOCX 导入**：标题/列表/表格/图片/分页符/超链接/粗体，转 Gutenberg 区块。
- **PDF 导出**：自研 PDF 生成器，Noto 中文 TTF 子集，表格/标题/页脚。
- **实时协作 / 白板**：Heartbeat 在线状态、区块评论、解决/重开、白板 5 秒轮询同步、乐观锁。
- **分片上传**：init/分片/complete/status/abort，断点续传、秒传、哈希校验、限流、清理。
- **库成员与字段权限**：owner/editor/commenter/viewer；字段 read_roles/write_roles，REST/列表/导出裁剪。
- **分享令牌**：read/comment/download，过期、次数、密码、referer、撤销、noindex、审计。
- **页面工具**：锁定、复制、归档、回收站、修订比较与恢复。
- **60 个区块**：Notion 风格内容块 + 工作流模板块，目录驱动 InspectorControls。
- **242 个功能开关**：A~U 域全覆盖，后台分组面板、修改记录、恢复默认。
- **全格式导入**：CSV/TSV/JSON/MD/HTML/DOCX/XLSX/ODS/WXR/RSS/OPML/Notion ZIP/TXT。
- **六种导出**：CSV/Markdown/JSON/HTML/PDF/DOCX。
- **WordPress 深度集成**：25+ 钩子、隐私导出/擦除、cron、对象存储、后台队列、用户偏好。
- **后台 9 个面板**：回收站、修订、审计、Webhook、模板、导入中心、导出中心、分享、健康检查。

## 功能总览

### 数据库与属性

- **三步建库向导**：项目 / 任务 / 客户 CRM / 内容日历 / 读书清单 / 会议记录 / 自定义；可复用现有类型（比如直接给「文章」加属性）；失败自动回滚。
- **21 种属性类型**：标题、文本、数字（千分位 / 百分比 / 货币 / 进度条）、单选、多选、状态（待办/进行中/完成分组）、日期（含区间）、人员、文件、复选框、URL、邮箱、电话、公式、关联（双向 + 反向索引）、汇总 Rollup、创建时间/人、最后编辑时间/人、唯一 ID（数据库原子自增，如 `PROJ-001`）。
- **中文属性名自动转语义 key**：状态 → `nwp_status`、负责人 → `nwp_owner`（字典可扩展），避免乱码 meta key。

### 11 种视图

| 视图 | 关键交互 |
|---|---|
| 表格 | 行内编辑（失焦保存 / ESC 取消 / 失败回滚）、表头排序（aria-sort）、冻结首列、行高三档、表尾计算（计数/求和/平均）、加载更多 |
| 看板 | 按状态/单选拖拽分组，放下才写库，失败回弹，列内快速新建 |
| 列表 | 56px 行高、图标 + 标题 + 右侧属性 ≤3 |
| 画廊 | 220px 自适应网格、16:9 封面、滚动加载 |
| 日历 | 月网格 6×7、事件拖拽改日期、翻月、今天高亮、+N 折叠 |
| 时间轴 | 月刻度甘特条、今天线、起止日期区间 |
| 表单 | 蜜罐 + 时间戳防垃圾、必填服务端复验、提交默认建草稿、成功页/跳转可配 |
| 图表 | 纯 SVG 柱状 / 环图（无外部库），按属性聚合 |

### 筛选与查询

- 按属性类型提供操作符（文本包含/开头、数字比较、日期早于/晚于/相对区间「本周/未来 30 天」、人员「是我」、复选框已勾选、关联到某行……）。
- AND/OR 条件组（嵌套 ≤3 层），临时筛选不落库；全部筛选先查 `nwp_index` 索引表再 `post__in`，多条件不做 meta JOIN 爆炸。
- 排序加 ID 兜底保证分页稳定；中文搜索标题/正文/属性。

### 编辑器（Gutenberg，零构建）

- **7 个区块**：数据库（选择/新建、实时预览）、页面链接（存 post ID，标题实时更新，私密显示「私密内容」、删除显示「内容不可用」）、提示块（5 色调 + emoji + 可折叠）、目录（服务端扫 H2~H4、复用已有锚点）、面包屑、模板按钮、待办（登录用户勾选写服务器、游客仅本机）。
- **`[[` 自动补全**：250ms 防抖搜索站内内容，插入存 ID 的内链。
- **属性侧边栏**：21 种属性类型的内联编辑（含加载/无权限/无属性三态）。
- **发布前检查**：空标题拦截。
- **Cmd+K 命令**：快速新建（标题 → 回车成草稿，提供「继续编辑/新标签」）、新建数据库。
- **区块模板**：会议记录 / 周报 / 项目简报。

### REST API（`/wp-json/notion-wp/v1`）

30+ 端点、39 条路由：entries CRUD + 批量（207 逐条报告）+ 单属性 PATCH、databases + schema/properties CRUD、views CRUD、search（权限过滤）、files 上传/代理、import/export、notifications、share、ai、health……全部带 `permission_callback`、统一错误结构（`nwp_forbidden` 403 等 8 个错误码）、批量限速 60 次/分钟。

### 权限（附录 F5 矩阵）

- 15 项 `nwp_*` 能力映射六角色（管理员/编辑/作者/投稿者/订阅者/游客）。
- 行级可见性（`_nwp_visible_users` / `_nwp_visible_roles`，查询前过滤）。
- 字段级 cap（REST schema 按用户裁剪）。
- 只读分享令牌（存哈希、可过期、可撤销、不可提升权限）。

### 导入导出与集成

- CSV 导入（UTF-8 BOM 剥离、GBK/GB18030 自动识别、分隔符嗅探、字段映射、dry-run、逐行错误报告、2000 行上限、`--offset` 断点续跑）；Markdown（front matter → 属性、区块往返）；JSON 备份（含库配置与视图）。
- WP-CLI：`wp nwp db list|create|delete`、`wp nwp index rebuild [--dry-run]`、`wp nwp import/export`、`wp nwp cache flush`、`wp nwp health`、`wp nwp migrate`。
- Webhook（HMAC 签名、非阻塞）、ICS 日历订阅（私密库需令牌）、短代码（`[nwp_database]` `[nwp_page_link]` `[nwp_field]` `[nwp_toc]`）、模板标签（`nwp_get_field()` `nwp_the_field()` `nwp_get_database()` `nwp_render_database()`）、AI 可选模块（OpenAI 兼容 BYOK，未配置返回 503 引导）。

### 性能 / 安全 / 无障碍

- 可筛选属性全量写入 `nwp_index`（复合索引），保存时同步、每日一致性校验、`wp nwp index rebuild` 重建。
- `$wpdb->prepare` 全覆盖、输出全转义、写操作 nonce + cap 双校验、附件代理保护私密文件、上传 MIME 双白名单。
- 782px 移动端表格转卡片 / 筛选底部抽屉 / 44px 触控、暗色模式（prefers-color-scheme）、`prefers-reduced-motion`、WCAG 2.1 AA（对比度、aria-sort、role=dialog、aria-live）、打印样式、表格真实 `<table>` 语义。

## 目录结构

```
notion-wp/
├── notion-wp.php                  # 插件头、常量、自动加载、激活/停用/升级
├── uninstall.php                  # 卸载清理（默认保留数据）
├── readme.txt                     # WordPress.org readme
├── includes/                      # 34 个类：安装/CPT/属性/视图/查询/索引/公式/
│                                  # 关联/汇总/权限/REST×6/导入/导出/模板/通知/
│                                  # Webhook/编辑器/前端/短代码/后台/AI/CLI
├── blocks/                        # 7 个区块（block.json + render.php）
├── assets/
│   ├── js/                        # blocks.js / editor.js / frontend.js / admin.js（无构建）
│   └── css/                       # frontend.css / admin.css / editor.css
├── templates/                     # database.php（整页库，主题可覆盖）
├── languages/                     # notion-wp.pot（412 条）
├── tests/
│   ├── phpunit/                   # WP 测试套件用例 + 引导
│   ├── integration/               # wp-cli 集成套件（110 项断言）
│   └── e2e/                       # 附录 C 十步人工验收清单
└── docs/
    ├── notion-research-prompt.md  # 1000 项功能研究与施工规格（源文档）
    ├── FEATURE-COVERAGE.md        # F 编号 → 实现对照
    └── VALIDATION-REPORT.md       # 验证报告（110/110 通过）
```

## 测试

```bash
# 快速路径（wp-cli，无需 MySQL 测试库）：
wp eval-file tests/integration/run-tests.php        # 78 项
wp eval-file tests/integration/run-tests-rest.php   # 32 项 REST 端到端

# PHPUnit（需 wordpress-develop 测试库）：
bash bin/install-wp-tests.sh wordpress_test root '' localhost latest
composer install && vendor/bin/phpunit -c tests/phpunit/phpunit.xml.dist
```

最新结果：**110/110 通过**（WordPress 6.7.1 + PHP 8.3），详见 `docs/VALIDATION-REPORT.md`。

## 技术取舍

1. **零构建前端**：JS 使用 `wp.element` 全局 API，block.json 引用 PHP 注册的脚本句柄 —— 克隆即用，无需 npm install。
2. **select/status 存 meta + 索引表**（而非 taxonomy）：需求文档 F-0498 允许「用 meta 更轻」；筛选性能由索引表承担。
3. **中文优先**：属性名语义字典、CSV BOM/GBK、中文搜索与文案（全部可翻译，`.pot` 已生成）。

## 许可证

GPL-2.0-or-later（与 WordPress 一致）。
