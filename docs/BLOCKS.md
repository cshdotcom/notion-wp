# 区块编辑器完整集成指南

Notion WP 2.0 在区块编辑器里注册了 **60 个区块**、3 个 `PluginSidebar`、3 个 `PluginSidebarMoreMenuItem`、2 个 `PluginDocumentSettingPanel`、1 个 `PluginPrePublishPanel`、1 个 `PluginPostPublishPanel`、2 个 `PluginMoreMenuItem`、4 个富文本格式类型，以及经典编辑器元框。全部无构建，直接使用 `wp.*` 全局 API。

---

## 1. 编辑器组件清单

| 组件 | 名称 | 作用 | 代码位置 |
|---|---|---|---|
| `PluginSidebar` | `nwp-page-tools` | 锁定/解锁、复制、归档、修订历史、分享链接 | `assets/js/editor-extras.js` |
| `PluginSidebar` | `nwp-outline` | 页面大纲，点击标题跳转到对应块 | `assets/js/editor-extras.js` |
| `PluginSidebar` | `nwp-templates` | 模板库，一键插入 | `assets/js/editor-extras.js` |
| `PluginSidebar` | `notion-wp-properties` | 当前内容的属性内联编辑 | `assets/js/editor.js` |
| `PluginSidebar` | `notion-wp-block-comments` | 块级评论抽屉 | `assets/js/editor.js` |
| `PluginSidebarMoreMenuItem` | 三个 | 侧栏入口 | `assets/js/editor-extras.js` |
| `PluginDocumentSettingPanel` | `nwp-page-tools-panel` | 锁定、页面图标 | `assets/js/editor-extras.js` |
| `PluginDocumentSettingPanel` | `notion-wp-page-settings` | 页面图标/封面/宽度 | `assets/js/editor.js` |
| `PluginDocumentSettingPanel` | `notion-wp-page-comments` | 页面评论开关 | `assets/js/editor.js` |
| `PluginPrePublishPanel` | `nwp-prepublish-lock` | 锁定页面发布提示 | `assets/js/editor-extras.js` |
| `PluginPrePublishPanel` | `notion-wp-prepublish` | 空标题/属性检查 | `assets/js/editor.js` |
| `PluginPostPublishPanel` | `notion-wp-post-publish` | 发布后“查看/分享” | `assets/js/editor.js` |
| `PluginMoreMenuItem` | 两个 | 导出 Markdown / 查看反向链接 | `assets/js/editor.js` |
| `RichTextToolbarButton` | 4 个 | 行内代码、高亮、下标、上标 | `assets/js/editor-extras.js` |
| `RichTextToolbarButton` | 2 个 | 文字颜色、背景色 | `assets/js/editor.js` |
| `InspectorControls` | 每个 extended 区块 | 按目录 `fields` 自动生成 | `assets/js/blocks-extended.js` |
| `BlockControls` | 每个 extended 区块 | 对齐工具栏 | `assets/js/blocks-extended.js` |
| `MediaUpload` | 图片字段 | 媒体库选择 | `assets/js/blocks-extended.js` |
| `add_meta_box` | `nwp-properties` | 经典编辑器属性 | `includes/class-admin.php` |
| `add_meta_box` | `nwp-page-tools` | 经典编辑器锁定/图标/评论/宽度 | `includes/class-admin.php` |

---

## 2. 区块总表

### 2.1 内容结构（原有 10 个）

| 区块 | 说明 | 关键属性 | 开关 |
|---|---|---|---|
| `notion-wp/database` | 嵌入数据库视图 | `databaseId`、`viewId`、`compact`、`showToolbar` | `block.database` |
| `notion-wp/page-link` | 页面链接（行内/卡片） | `postId`、`variant`、`titleSnapshot` | `block.pageLink` |
| `notion-wp/callout` | 提示块 | `icon`、`tone`、`title`、`collapsible` | `block.callout` |
| `notion-wp/toc` | 目录（服务端扫描标题） | `maxLevel`、`title` | `block.toc` |
| `notion-wp/breadcrumb` | 面包屑 | `showHome`、`homeLabel`、`separator` | `block.breadcrumb` |
| `notion-wp/template-button` | 模板按钮 | `label`、`templateSlug`、`tone` | `block.templateButton` |
| `notion-wp/todo` | 待办（登录用户写服务器） | `text`、`checked`、`dueDate` | `block.todo` |
| `notion-wp/bookmark` | 书签卡（oEmbed/og） | `url`、`showDescription` | `embed.bookmark` |
| `notion-wp/math` | 公式（KaTeX 本地） | `expression`、`displayMode` | `block.math` |
| `notion-wp/whiteboard` | 白板（便签/图形/手绘/箭头） | `data`、`width`、`height`、`background` | `block.whiteboard` |

### 2.2 Notion 风格内容块（2.0 新增 30 个）

| 区块 | 说明 | 关键属性 | 开关 |
|---|---|---|---|
| `notion-wp/heading` | 带图标/锚点标题 | `text`、`level`、`icon`、`anchor` | `block.heading` |
| `notion-wp/toggle` | 折叠块（InnerBlocks） | `summary`、`open`、`tone` | `block.toggle` |
| `notion-wp/quote` | 引用 | `text`、`cite`、`tone` | `block.quote` |
| `notion-wp/code` | 代码块 | `code`、`language`、`showLines` | `block.code` |
| `notion-wp/divider` | 分割线 | `style`、`width`、`tone` | `block.divider` |
| `notion-wp/spacer` | 留白 | `height` | `block.spacer` |
| `notion-wp/table` | 静态表格 | `head`、`body`、`hasHeader` | `block.table` |
| `notion-wp/columns` | 分栏（InnerBlocks） | `count`、`gap`、`stackOnMobile` | `block.columns` |
| `notion-wp/button` | 按钮 | `label`、`url`、`target`、`tone`、`size`、`borderRadius` | `block.button` |
| `notion-wp/image` | 图片 | `url`、`alt`、`caption`、`link`、`width` | `media.image` |
| `notion-wp/gallery` | 图集 | `images`、`columns` | `media.gallery` |
| `notion-wp/file` | 文件卡片 | `url`、`title`、`fileSize`、`mimeType` | `media.file` |
| `notion-wp/video` | 视频 | `url`、`poster`、`autoplay`、`loop`、`caption` | `media.video` |
| `notion-wp/audio` | 音频 | `url`、`title` | `media.audio` |
| `notion-wp/embed` | 嵌入网页 | `url`、`aspect`、`caption` | `embed.oembed` |
| `notion-wp/page-embed` | 页面嵌入 | `pageId`、`showExcerpt`、`showCover` | `block.pageEmbed` |
| `notion-wp/timeline` | 时间线 | `items`、`tone` | `block.timeline` |
| `notion-wp/card-grid` | 卡片网格 | `cards`、`columns` | `block.cardGrid` |
| `notion-wp/steps` | 分步引导 | `items`、`numbered` | `block.steps` |
| `notion-wp/progress` | 进度条 | `value`、`max`、`label`、`tone` | `block.progress` |
| `notion-wp/badge` | 徽标 | `text`、`tone`、`icon` | `block.badge` |
| `notion-wp/hero` | 首屏横幅 | `title`、`subtitle`、`buttonText`、`buttonUrl`、`imageUrl`、`align` | `block.hero` |
| `notion-wp/stats` | 统计数字 | `items` | `block.stats` |
| `notion-wp/faq` | 常见问题 | `items` | `block.faq` |
| `notion-wp/pricing` | 价格方案 | `plans` | `block.pricing` |
| `notion-wp/testimonial` | 用户评价 | `quote`、`author`、`role`、`avatar`、`tone` | `block.testimonial` |
| `notion-wp/icon` | 图标 | `emoji`、`size`、`link` | `block.icon` |
| `notion-wp/cover` | 封面 | `imageUrl`、`title`、`subtitle`、`overlay`、`height` | `content.pageIconCover` |
| `notion-wp/synced` | 同步块 | `refId` | `block.synced` |
| `notion-wp/page-icon` | 页面图标 | `size` | `content.pageIconCover` |

### 2.3 工作流模板块（2.0 新增 20 个）

| 区块 | 说明 | 复用渲染器 | 开关 |
|---|---|---|---|
| `notion-wp/meeting-notes` | 会议记录 | steps | `block.meetingNotes` |
| `notion-wp/changelog` | 更新日志 | timeline | `block.changelog` |
| `notion-wp/roadmap` | 路线图 | timeline | `block.roadmap` |
| `notion-wp/decision-log` | 决策记录 | table | `block.decisionLog` |
| `notion-wp/team-roster` | 团队名册 | card-grid | `block.teamRoster` |
| `notion-wp/okr` | OKR | table | `block.okr` |
| `notion-wp/retrospective` | 复盘 | steps | `block.retrospective` |
| `notion-wp/swot` | SWOT | card-grid | `block.swot` |
| `notion-wp/persona` | 用户画像 | card-grid | `block.persona` |
| `notion-wp/user-story` | 用户故事 | card-grid | `block.userStory` |
| `notion-wp/bug-report` | 缺陷报告 | table | `block.bugReport` |
| `notion-wp/release-checklist` | 发布检查清单 | steps | `block.releaseChecklist` |
| `notion-wp/onboarding` | 入职指引 | steps | `block.onboarding` |
| `notion-wp/sop` | 标准作业流程 | steps | `block.sop` |
| `notion-wp/glossary` | 术语表 | table | `block.glossary` |
| `notion-wp/footnotes` | 脚注 | table | `block.footnotes` |
| `notion-wp/related-pages` | 相关页面 | card-grid | `block.relatedPages` |
| `notion-wp/recent-posts` | 最近文章 | recent-posts | `block.recentPosts` |
| `notion-wp/author-card` | 作者卡片 | author-card | `block.authorCard` |
| `notion-wp/reading-progress` | 阅读进度 | reading-progress | `block.readingProgress` |

---

## 3. 目录驱动：一份定义，两端使用

`includes/data/block-catalog.php` 同时驱动：

- PHP `register_block_type()`：属性、supports、render_callback、开关。
- 编辑器 JS `InspectorControls`：按 `fields` 自动生成 Text/Textarea/Toggle/Select/Range/URL/Image 控件。
- 功能开关：`feature` 字段对应 `Feature_Registry` 的 key。

新增区块只需在目录里加一项，并在 `Notion_WP_Blocks_Extended` 里实现 `render_{key}`（或复用已有渲染器）。不要在 JS 与 PHP 各写一份属性定义。

---

## 4. 区块样式、变体、模式

- `register_block_style`：为扩展区块注册样式（目录 `styles` 字段）。
- `register_block_variation`：`notion-wp/database` 的看板/日历变体；`notion-wp/callout` 的注意/成功变体。
- `register_block_pattern`：项目简报、会议记录、周报、更新日志、FAQ 五个模式，分类 `notion-wp`。
- `block_type_metadata`：给所有 `notion-wp/*` 区块补 `supports.anchor`。

---

## 5. 前台资源条件加载

- 扩展区块 CSS 只在正文含 `<!-- wp:notion-wp/` 时加载。
- 白板实时同步脚本只在含白板块时加载。
- 编辑器脚本只在 `enqueue_block_editor_assets` 加载。
- KaTeX / Leaflet 按需加载，不全局压入。

---

## 6. 开发新区块的步骤

1. 在 `includes/data/block-catalog.php` 加定义（name、title、attributes、fields、feature、render）。
2. 在 `includes/class-feature-registry.php` 加开关（默认值、cap、降级说明）。
3. 在 `includes/class-blocks-extended.php` 实现 `render_{key}`，所有输出 `esc_html`/`esc_url`/`wp_kses_post`。
4. 如需编辑器特殊交互，在 `assets/js/blocks-extended.js` 里加专用 edit；否则通用编辑器自动生成侧栏。
5. 在 `docs/BLOCKS.md` 的表里加一行。
6. 在 `tests/integration/run-tests-3.php` 加渲染与开关测试。

---

## 7. 无障碍与文案

- 所有图标按钮有 `aria-label`。
- `details/summary` 用于折叠，键盘可操作。
- 颜色不是唯一语义：徽标/提示块同时输出文字标签。
- 图片字段要求替代文本。
- 表格使用 `th`/`td`，不适用布局表格。
- 前台占位符有 `role="status"`。
