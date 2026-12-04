# 功能目录（Feature Catalog）

Notion WP 2.0 共 **242 个功能开关**，覆盖 1000+ 功能族。开关集中在 `includes/class-feature-registry.php` 的 `Feature_Registry::defaults()`，读取统一 `nwp_feature_enabled( $key )`。后台“功能开关”页按域分组展示，支持搜索、单域恢复默认、修改人记录。

判定顺序：**L3 权限 → L1 开关 → L2 内容开关**。无权限返回 403；功能关闭返回 404（不暴露存在）；内容级关闭则入口置灰并给出原因。

---

## A 内容与页面（12）

| key | 默认 | cap | 关闭后降级 |
|---|---|---|---|
| `content.customPostTypes` | 1 | manage_options | 类型不注册，已有内容进“孤立内容”列表可导出 |
| `content.pageHierarchy` | 1 | edit_pages | 退化为平铺列表，面包屑隐藏 |
| `content.pageIconCover` | 1 | edit_posts | 不显示图标/封面区，已有值保留 |
| `content.pageWidth` | 1 | edit_posts | 统一默认宽度，设置面板隐藏 |
| `content.pageLock` | 1 | edit_posts | 锁定按钮消失，已锁页面保持只读 |
| `content.pageDuplicate` | 1 | edit_posts | 菜单项消失，REST 404 |
| `content.pageExport` | 1 | nwp_export | 导出入口消失 |
| `content.pageTemplates` | 1 | edit_posts | 模板选择器隐藏，已有页面不受影响 |
| `content.shortId` | 0 | manage_options | 只用自增 ID，分享链接变长 |
| `content.trash` | 1 | delete_posts | 删除即永久，需二次确认 |
| `content.revisions` | 1 | edit_posts | 不写修订，历史面板隐藏 |
| `content.comments` | 1 | moderate_comments | 见 PERMISSIONS.md H1~H11 |

## B 块系统（14）

`blocks.enabled`、`blocks.dragDrop`、`blocks.insertionLine`、`blocks.toolbarMenu`、`blocks.multiSelect`、`blocks.lock`、`blocks.visibility`、`blocks.comments`、`blocks.anchor`、`blocks.variations`、`blocks.transform`、`blocks.copyPaste`、`blocks.search`、`blocks.toc`。

## C 区块（逐块独立，共 51）

原有：database、pageLink、callout、toc、breadcrumb、templateButton、todo、bookmark、whiteboard、math、heading、toggle、quote、code、divider、spacer、table、columns、icon、hero、stats、faq、pricing、testimonial、synced、pageEmbed、progress、badge、timeline、cardGrid、steps。

工作流：meetingNotes、changelog、roadmap、decisionLog、teamRoster、okr、retrospective、swot、persona、userStory、bugReport、releaseChecklist、onboarding、sop、glossary、footnotes、relatedPages、recentPosts、authorCard、readingProgress。

## D 媒体与文件（14）

`media.image`、`media.gallery`、`media.file`、`media.video`、`media.audio`、`media.downloadAuth`、`media.compress`、`media.libraryPicker`、`media.chunkedUpload`、`media.dedup`、`media.uploadQuota`、`media.uploadLogs`、`media.directStorage`、`media.uploadSessions`（会话管理页）。

## E 嵌入与书签（8）

`embed.oembed`、`embed.videoProviders`、`embed.bookmark`、`embed.thumbnail`、`embed.fallback`、`embed.sanitize`（锁定）、`embed.cache`、`embed.blocklist`。

## F 高级结构块（10）

`block.columns`、`block.synced`、`block.breadcrumb`、`block.button`、`block.progress`、`block.badge`、`block.timeline`、`block.cardGrid`、`block.steps`、`block.pageEmbed`。

## G 数据库（12）

`db.create`、`db.rowAsPage`、`db.templates`、`db.subItems`、`db.inlineEdit`、`db.bulkOps`、`db.uniqueId`、`db.lockSchema`、`db.duplicate`、`db.archive`、`db.deleteGuard`、`db.maxRows`（int，默认 5000）。

## H 视图（13）

`view.table`、`view.board`、`view.list`、`view.gallery`、`view.calendar`、`view.timeline`、`view.gantt`、`view.form`、`view.chart`、`view.map`、`view.dashboard`、`view.switcher`、`view.perRole`。

## I 属性类型（16）

`prop.text`、`prop.number`、`prop.select`、`prop.multiSelect`、`prop.status`、`prop.date`、`prop.people`、`prop.files`、`prop.checkbox`、`prop.url`、`prop.email`、`prop.phone`、`prop.location`、`prop.button`、`prop.formula`、`prop.relation`、`prop.rollup`、`prop.system`。

## J 筛选/排序/分组/计算（8）

`data.filter`、`data.sort`、`data.group`、`data.calc`、`data.conditional`、`data.quickFilter`、`data.saveFilterAsView`、`data.searchRows`。

## K 公式（6）

`formula.enabled`、`formula.math`、`formula.text`、`formula.date`、`formula.logic`、`formula.crossDb`。

## L 关联/汇总/层级（6）

`relation.enabled`、`relation.backlinks`、`relation.rollup`、`relation.maxLinks`（50）、`relation.onDelete`、`relation.hierarchy`。

## M 编辑器（12）

`editor.slashCommands`、`editor.pageLinkAutocomplete`、`editor.mentions`、`editor.customShortcuts`、`editor.sidebar`、`editor.documentPanel`、`editor.moreMenu`、`editor.prePublish`、`editor.postPublish`、`editor.autosaveHint`、`editor.leaveGuard`、`editor.classicCompat`。

## N 导航与搜索（8）

`nav.sidebarTree`、`nav.breadcrumb`、`nav.globalSearch`、`nav.pageSearch`、`nav.recent`、`nav.favorites`、`nav.highlight`、`nav.searchPermission`（锁定）、`nav.pinyinSearch`。

## O 协作与权限（10）

`collab.comments`、`collab.blockComments`、`collab.mentionNotify`、`collab.resolve`、`collab.shareLink`、`collab.guestRead`、`collab.guestComment`、`collab.moderation`、`collab.rateLimit`、`collab.inbox`。

## P 模板与复用（6）

`template.pageLibrary`、`template.dbTemplate`、`template.button`、`template.variables`、`template.preview`、`template.portability`。

## Q AI（8）

`ai.enabled`、`ai.continue`、`ai.summarize`、`ai.translate`、`ai.suggestTags`、`ai.dbQuery`、`ai.rewrite`、`ai.rateLimit`（20/小时）。

## R 导入与导出（10）

`io.importMarkdown`、`io.importCsv`、`io.importNotion`、`io.importWxr`、`io.importDocx`、`io.importXlsx`、`io.importHtml`、`io.exportMarkdown`、`io.exportHtml`、`io.exportCsv`、`io.exportJson`、`io.exportPdf`、`io.exportDocx`、`io.backup`、`io.queue`。

## S REST 与集成（8）

`api.enabled`、`api.read`、`api.write`、`api.appPassword`、`api.webhook`、`api.ics`、`api.shortcode`、`api.cli`。

## T 性能与运维（6）

`perf.viewCache`、`perf.lazyLoad`、`perf.commentsOnDemand`、`perf.indexMaintain`、`perf.pageSize`（25）、`perf.healthCheck`。

## U 生态兼容（8）

`compat.classicEditor`、`compat.seo`、`compat.multilingual`、`compat.cache`、`compat.themeMode`、`compat.debug`、`compat.uninstallCleanup`、`compat.migrationGuard`。

---

## 新增功能检查清单

合并请求必须包含以下四项，缺一项打回：

1. 开关 key 与默认值（写进 `Feature_Registry`）。
2. 关闭后的降级行为（入口、数据、已有内容、提示，四项都写）。
3. 所需 capability 与角色矩阵里的一行。
4. 至少一条验收用例（关闭态 + 无权限态各一条）。

代码层断言：`nwp_feature_enabled()` 收到未注册 key 时，在 `WP_DEBUG` 下 `trigger_error`，防止拼错 key 导致“功能永远关着”或“永远开着”。

---

## 后台“功能开关”页

- 按域分组（A~U），每行显示：名称、默认值、当前值、cap、降级说明。
- 搜索框按 key/说明过滤。
- 单域“恢复默认”按钮（二次确认）。
- 修改记录：谁、何时、从什么改成什么。
- 安全项（`embed.sanitize`、`nav.searchPermission`）锁定，后台不显示修改控件。
- 多站点：网络级默认 + 站点级覆盖。
