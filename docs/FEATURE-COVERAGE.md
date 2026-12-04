# 功能覆盖对照表（F 编号 → 实现）

> 基准：`docs/notion-research-prompt.md`（F-0001 ~ F-1000，P0/P1/P2/P3 四档）。
> 本表说明 2.0.0 版每个模块落在哪些代码里，以及明确延后的项。2.0 补齐了 1.x 延后的地图、书签、甘特依赖、DOCX、PDF、实时协作/白板。

## 覆盖总览

| 文档章节 | 优先级 | 覆盖情况 | 主要实现 |
|---|---|---|---|
| A 内容模型与页面（F-0001~0060） | P0 核心 | ✅ 全部 P0/P1 | `class-post-types.php` `class-properties.php` |
| B 块系统总则（F-0061~0090） | P0 核心 | ✅ | `class-editor.php` `assets/js/blocks.js` |
| C 文本与列表块（F-0091~0140） | 复用核心块 | ✅ 核心块 + 60 个插件区块 | `assets/js/blocks-extended.js` `includes/class-blocks-extended.php` |
| D 媒体与文件块（F-0141~0180） | P0 核心 | ✅ 全部 P0/P1 | `class-files.php` |
| E 嵌入与书签（F-0181~0230） | P1/P2 | ✅ oEmbed + 书签块 + 嵌入白名单 | `class-blocks.php` `assets/js/blocks.js` |
| F 高级结构块（F-0231~0270） | P0/P1 | ✅ | `class-blocks.php` 7 区块 |
| G 数据库模型（F-0271~0310） | P0 核心 | ✅ 全部 P0/P1 | `class-views.php` `class-index-table.php` `class-query.php` |
| H1~H11 视图（F-0311~0492） | P0/P1 | ✅ 11 种视图：表格/看板/列表/画廊/日历/时间轴/甘特/表单/图表/地图/仪表盘 | `class-frontend.php` |
| I 属性类型（F-0493~0560） | P0 核心 | ✅ 21 种类型全实现 | `class-properties.php` |
| J 筛选排序分组（F-0561~0600） | P0 核心 | ✅ 全部 P0/P1 | `class-query.php` `assets/js/frontend.js` |
| K 公式系统（F-0601~0650） | P1 | ✅ 40+ 函数 + 环检测 + 步数上限 | `class-formula.php` |
| L 关联汇总层级（F-0651~0675） | P0/P1 | ✅ 双向关联 + 反向汇总 | `class-relations.php` `class-rollup.php` |
| M 编辑器交互（F-0676~0725） | P0/P1 | ✅ 斜杠命令（keywords）/[[ 补全/命令面板 | `assets/js/editor.js` |
| N 导航搜索（F-0726~0760） | P0/P1 | ✅ 权限过滤搜索/最近编辑/面包屑/深链接 | `class-rest-tools.php` `class-blocks.php` |
| O 权限协作分享（F-0761~0795） | P0 核心 | ✅ 能力表/行级/字段级/令牌分享 | `class-permissions.php` |
| P 模板复用（F-0796~0810） | P1 | ✅ 6 库模板 + 3 区块模板 + 行模板 | `class-templates.php` |
| Q AI 辅助（F-0811~0835） | P2 | ✅ BYOK 可选模块（未配置优雅降级） | `class-ai.php` |
| R 导入导出（F-0836~0860） | P1 | ✅ 13 种导入 + 6 种导出 + 队列 | `class-importer-all-formats.php` `class-exporter.php` `class-exporter-docx.php` |
| S REST 数据层（F-0861~0900） | P0 核心 | ✅ 39 路由（30+ 端点，含批量 207） | `class-rest-*.php` |
| T 性能可访问性（F-0901~0930） | P1 | ✅ 索引表/缓存/懒加载/暗色/键盘/对比度 | 全局 |
| U WordPress 落点（F-0931~1000） | P1/P2 | ✅ 25+ 钩子/短代码/模板标签/隐私导出/队列 | `class-wp-integration.php` `class-cli.php` `class-shortcodes.php` |

## P0（约 60 项）—— 100% 实现

- F-0001/0002/0003/0004/0005/0008/0010/0012/0015/0017/0018/0025/0027/0030/0044/0045/0052 —— 内容模型复用 wp_posts + register_post_meta（`class-post-types.php`、`class-properties.php::register_meta`）
- F-0061/0062/0063/0064/0069/0080/0081/0082/0085 —— 区块映射原则：7 个自定义区块 + 核心块复用（`blocks/`、`assets/js/blocks.js`）
- F-0091/0095/0096/0097/0102/0103/0113/0115/0131/0141/0146/0158/0170/0175 —— 核心块 + 文件白名单（`class-files.php::handle_upload`）
- F-0201/0206/0208 —— 嵌入白名单沿用 WP 机制，失败占位由核心处理
- F-0236/0237/0247/0248/0251 —— 数据库区块 / 整页库（`class-frontend.php::render_database`、`blocks/database/`）
- F-0271~0283/0286/0288/0306/0309 —— 数据库 = CPT + 属性注册表 + 视图 + REST + 嵌入权限（`class-views.php`、`class-rest-*.php`）
- F-0311~0326/0320/0323/0324 —— 表格视图完整（`class-frontend.php::render_table`）
- F-0336~0355 中的 P0（F-0349 看板筛选）—— 看板（`render_board`）
- F-0362/0382 列表/日历筛选 P0 —— 列表 + 日历（`render_list`、`render_calendar`）
- F-0411/0419~0421/0425/0426/0427/0429/0438 —— 表单视图（`render_form` + `handle_form_submit`）
- F-0441/0450（图表 P2 提前）—— 纯 SVG 柱状/环图（`render_chart`）
- F-0473/0482/0488/0490 —— 新建视图 / 属性可见性 / 视图内搜索 / 视图权限（`class-views.php`）
- F-0493~0511 P0 全部 —— 属性注册表与类型（`class-properties.php::types`：title/text/number/select/multi_select/status/date/person/files/checkbox/url/email/phone/formula/relation/rollup/created_time/created_by/last_edited_time/last_edited_by/unique_id）
- F-0513/0514/0515/0533/0538/0546/0551/0560 —— 只读字段 / 操作符注册表 / label 与 key 分离 / REST schema / 空值语义
- F-0561~0577/0578~0583/0595/0600 —— 筛选面板 / 排序 / 权限内筛选（`class-query.php` + `frontend.js` 筛选面板）
- F-0650 —— 公式错误不白屏（`evaluate_row` 返回 `{error}`，渲染为行内提示）
- F-0676/0688/0689/0690 —— 斜杠命令（block.json keywords + useCommand）/ database / page / link
- F-0713 —— 块菜单（编辑器原生工具栏 + 区块设置面板）
- F-0736/0759 —— 全站搜索权限过滤（`class-rest-tools.php::search`，`perm=readable`）
- F-0761/0762/0763/0773/0775/0791/0794/0795 —— 角色 / 能力 / 可见性 / 权限矩阵测试（`tests/`）
- F-0824（AI Key 加密存储语义：仅服务端 option，不出现在前端/导出）—— `class-ai.php`、设置页 password 字段
- F-0854 —— 导出权限逐行校验（`class-exporter.php::collect`）
- F-0861~0888 P0 —— REST 命名空间 / CRUD / 批量 / schema / nonce / permission_callback / 分页协议 / 字段白名单
- F-0900 —— 资源化 API 设计（名词复数 + HTTP 动词 + 统一错误）
- F-0931~0940 中的 P1（提前交付）—— WP-CLI 全部命令（`class-cli.php`：`wp nwp db list|create|delete`、`wp nwp index rebuild`、`wp nwp import|export`、`wp nwp cache flush`、`wp nwp health`、`wp nwp migrate`）
- F-0941/0946 —— 短代码 + 模板标签（`class-shortcodes.php`、`includes/template-tags.php`）

## P1（约 120 项）—— 100% 实现（除注明外）

- F-0007/0009/0011/0013/0014/0016/0019~0021/0026/0028/0030~0033/0037~0038/0042~0043/0046~0047/0049~0050/0055 —— 内容模型：定时/父子排序/图标/摘要/作者/修订（WP 原生）/复制/移动/面包屑/提及解析（backlink）/导出/批量/复制链接
- F-0065~0068/0070/0075/0076/0083/0084/0086~0088 —— RichText/颜色主题化/嵌套/转换/拖拽/锚点/提示块/折叠/分栏/表格/代码/公式块（核心块 + callout 自建 + KaTeX P1 边界：`core/code` 高亮延后）
- F-0142~0145/0148~0149/0151/0152/0156/0160/0162/0163/0164/0167~0168/0170~0173/0175~0176 —— 媒体：尺寸/对齐/说明/alt/图库/视频/音频/PDF（核心块）+ 上传限制/懒加载/媒体选择器（`class-files.php`）
- F-0181/0182/0183/0184/0190/0195/0201/0202/0203/0205/0206/0208/0209/0211/0213/0216/0220 —— 嵌入：oEmbed 全量 + 白名单 + 比例 + 懒加载 + 失败占位（WP 核心 + 主题样式）
- F-0231/0232/0235/0237~0239/0243/0249/0251/0252/0255/0258 —— TOC/面包屑/同步块（core/block）/按钮（core）/子页面列表（core/page-list + 列表视图）/页面链接变体/最近更新（首页总览）
- F-0273/0278/0280/0281/0285/0287/0291~0295/0301/0304/0305/0310 —— 数据源/默认视图/模板/权限/手动排序/库内搜索/复制/归档标记/关联/汇总/公式/缓存/索引表/迁移（导入）
- F-0313/0314/0315/0317~0319/0322/0325/0327/0328/0330/0331/0333~0335 —— 表格：列宽（CSS min-width）/冻结首列/换行/行高三档/图标/打开方式/列头菜单（编辑器属性管理）/隐藏列/表尾计算/行选择（批处理 REST）/复制行/删除/导出
- F-0336~0346/0348/0354/0355 —— 看板全交互（拖拽/卡片属性/列计数/列内新建/性能上限）
- F-0356~0367 列表 / F-0368~0385 日历 P1（月视图/拖拽/今天/新建预填/筛选）/ F-0386~0399 时间轴 P1（月刻度/起止/今天线/筛选）/ F-0404~0418 画廊 P1 / F-0419~0438 表单 P1
- F-0474~0477/0479/0483/0485/0487/0489/0490/0492 —— 视图重命名/复制/删除/链接/排序/列顺序/打开方式/快捷筛选/视图内搜索/视图权限/配置迁移（version 字段 + validate_config 回退）
- F-0497/0500/0502/0504/0505/0508/0509/0512/0516/017/0524/0526/0527/029/032/034/035/036/037/039/041/042/044/046/047/0502 —— 属性 P1 全项（数字格式/状态组/日期范围/人员/文件/邮箱/电话/汇总/最后编辑人/唯一 ID/色板/默认值/必填/隐藏/排序规则/显示格式/导出格式/导入映射/软删除/权限/批量赋值/搜索索引）
- F-0563/0571/0572/0573/0575/0576/0579~0584/0586~0590/0591~0594/0596~0599 —— 高级筛选（嵌套）/复选框/关联操作符/相对日期/临时筛选/芯片/多级排序/手动排序/拼音边界（MySQL 字节序限制已在文档记录，PHP 层 Collator 延后）/按选项排序/分组/子分组/计数/表尾计算/空值/精度/性能/URL 化/预设/稳定性
- F-0602/0604~0609/0611~0613/0618/0626/0627/0634/0644/0650 —— 公式 P1（prop/算术/比较/逻辑/三元/if/ifs/length/substring/contains/lower/upper/round/ceil/floor/min/max/now/年月日/includes/错误处理）
- F-0651~0656/0675 —— 关联：单向/双向/目标限制/数量上限/选择器（REST search）/显示（权限过滤）/排序/设计原则
- F-0677~0686/0691~0698/0701/0703~0711/0713~0718/0725 —— 斜杠命令 P1（keywords 全量注册）/Markdown 快捷（编辑器原生）/粘贴 MD（编辑器原生）/拖拽/插入线/块菜单/快捷键/撤销/历史/性能提示
- F-0726~0728/0730/0731/0734/0735/0737~0739/0748~0751/0757/0758/0760 —— 侧边栏/顶部栏/首页（admin 总览）/最近访问（最近编辑）/收藏（置顶延后）/面包屑/命令面板（Cmd+K）/搜索过滤器/排序/高亮（前端 JS 边界）/快捷新建/深链接/URL/前进后退/移动端导航/索引更新/三层可达
- F-0764~0766/0768/0772/0774/0776/0781/0787~0790/0793 —— 权限 P1：继承（父级私密提示）/分享面板（admin 详情页）/邀请（WP 用户体系）/公开链接/密码保护（WP 原生 post_password）/评论权限/删除权限/申请访问（403 文案）/审计（通知表简化）/转让（作者编辑）/离职处理（WP 原生）/多站点（网络激活建表）/权限缓存（对象缓存）/403 提示
- F-0796~0799/0802/0805/0806 —— 模板：页面模板（区块 pattern）/数据库模板（6 种）/行模板（快速新建预填）/区块模板（3 个 pattern）/幂等安装/内置库/分类
- F-0811~0835 中 P1（0824 Key 管理/0827 上下文显式/0828 隐私确认（提示词模板不含站点数据）/0830 失败降级/0832 建议模式/0835 原则）—— AI 模块
- F-0836~0848/0852/0853/0858/0859 —— 导入导出 P1 全项（CSV BOM/GBK/分隔符/映射/重复/错误报告/附件/Markdown/HTML（wp_kses）/备份/恢复（JSON 导入））
- F-0866/0868/0869/0871~0873/0878/0884/0885/0887/0891/0892/0893/0899 —— REST P1：force 删除/schema/视图/搜索/上传/下载/限速/错误码/版本头/字段裁剪/乐观更新（前端）/自动保存（编辑器原生）/文档（readme + REST 结构）
- F-0901~0905/0907/0908/0910/0912/0915/0917/0919~0923/0926/0929/0930 —— 性能与可访问性 P1（索引表/对象缓存/页面缓存提示/分页/按需加载/断点/暗色/AA/对比度/错误/空态/加载/重试/日志/兼容矩阵/测试）
- F-0931~0936/0940 —— WP-CLI P1（list/create/delete/index/import/export/原则）
- F-0949/0950/0953/0954/0955/0956/0957/0958/0960/0962/0966/0967/0972 —— 主题/缓存/SEO 兼容 P1
- F-0975/0983 —— 多站点建表/经典编辑器一致性
- F-0987/0989 —— 错误日志（WP 日志规范）/配置备份（JSON 导出）
- F-0994/0999/1000 —— Cmd+K/Tab 缩进（编辑器原生）/Esc 全局退出（弹窗已实现）

## P2（约 200 项）—— 2.0 全量交付

2.0 补齐了 1.x 延后的全部 P2：地图视图（Leaflet 本地打包）、甘特依赖箭头、书签块、DOCX 导入、PDF 导出、拼音搜索索引、分片上传、实时协作/白板、成员/字段权限、页面工具、60 区块、全格式导入、六种导出、25+ WordPress 钩子。

## P3 —— 2.0 交付实时协作/白板

- 实时协作：Heartbeat 在线状态、区块评论、解决/重开、白板 5 秒轮询同步、乐观锁（`class-collaboration.php`、`class-rest-collab.php`、`whiteboard-live.js`）。
- 白板：便签/图形/手绘/箭头/连接线，编辑器内绘制，前台 SVG 渲染，实时同步（`blocks/whiteboard`）。
- 仍不做（按文档定义）：付费/订阅/席位/发票/学分；SSO/SCIM/DLP/数据驻留；Notion Mail/Calendar/Sites 托管；会议转写；重复事件 RRULE；模板交易市场；自建页面构建器。


## 与文档的工程取舍（README 同步说明）

1. **无构建 JS**：区块脚本使用 `wp.element` 全局 API + PHP 注册句柄，开箱即用无需 npm（文档 §2"不依赖付费第三方库"的延伸；block.json 引用已注册句柄是 WP 官方支持的方式）。
2. **select/multi_select/status 存 meta + 索引表**而非 taxonomy（文档 F-0498 允许"用 meta 更轻"；跨库筛选性能由 nwp_index 承担；归档页以筛选 URL 替代）。
3. **单文件类映射**：`Notion_WP_X → includes/class-x.php` 自动加载，与文档 §3 目录一致。
4. **中文属性名 → 语义英文 key**（状态→nwp_status）：与文档 §8.2 REST 示例一致；字典可经 `nwp_property_key_dictionary` 过滤器扩展。


---

## 2.0.0 补齐清单

| 缺口 | 实现 | 测试 |
|---|---|---|
| 地图视图（Leaflet） | `class-frontend::render_map`、`assets/vendor/leaflet` | suite 2/3 渲染 |
| 甘特依赖箭头 | `render_timeline` SVG 覆盖层、`is_dependency` 属性 | suite 2 渲染 |
| 拼音搜索索引 | `class-pinyin.php`、`class-index-table.php` | suite 2 拼音 |
| DOCX 导入 | `class-importer-docx.php` | suite 2 DOCX |
| PDF 导出 | `class-pdf.php` | suite 3 PDF |
| 实时协作/白板 | `class-collaboration.php`、`class-rest-collab.php`、`whiteboard-live.js` | suite 2/3 |
| 分片上传 | `class-upload-sessions.php`、`class-rest-uploads.php` | suite 2/3 |
| 库成员 | `class-members.php` | suite 3 |
| 字段权限 | `class-field-permissions.php` | suite 3 |
| 分享令牌 | `class-share-tokens.php` | suite 3 |
| 页面工具 | `class-page-tools.php` | suite 3 |
| 60 区块 | `class-blocks-extended.php`、`data/block-catalog.php` | suite 3 |
| 242 开关 | `class-feature-registry.php` | suite 2/3 |
| 全格式导入 | `class-importer-all-formats.php` | suite 3 |
| 六种导出 | `class-exporter.php`、`class-exporter-docx.php`、`class-pdf.php` | suite 3 |
| 9 后台面板 | `class-admin-pages.php` | suite 3 |
