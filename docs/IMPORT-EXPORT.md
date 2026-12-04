# 导入与导出：全格式支持

Notion WP 2.0 的目标是“能进来的都能进来，能出去的都能出去”。导入支持 12 种格式，导出支持 6 种格式，全部按当前用户权限裁剪字段。

---

## 1. 导入格式

| 格式 | 扩展名 | 解析方式 | 目标 | 实现位置 |
|---|---|---|---|---|
| CSV | `.csv` | `fgetcsv` + BOM/GBK 检测 | 数据库行 / 文章 | `Importer::import_file` |
| TSV | `.tsv` | 制表符分割 + BOM | 数据库行 | `Importer_All_Formats::parse_tsv` |
| JSON | `.json` | `json_decode`，支持行数组与完整备份 | 数据库行 / 文章 | `Importer::import_file` |
| Markdown | `.md` | 标题/段落/列表/表格/代码 | 文章 / 页面 | `Importer::import_file` |
| HTML | `.html/.htm` | DOM → 区块（h1-h4/p/ul/ol/table/blockquote/img） | 文章 / 页面 | `Importer_All_Formats::import_html` |
| DOCX | `.docx` | ZipArchive + DOMDocument（word/document.xml） | 文章（区块） | `Importer_DOCX` |
| XLSX | `.xlsx` | ZipArchive + sharedStrings | 数据库行 | `Importer_All_Formats::parse_xlsx` |
| ODS | `.ods` | ZipArchive + content.xml | 数据库行 | `Importer_All_Formats::parse_ods` |
| WXR | `.xml` | WordPress 扩展 RSS | 文章 / 页面 | `Importer_All_Formats::import_wxr` |
| RSS / Atom | `.rss/.xml/.atom` | SimplePie | 文章 | `Importer_All_Formats::import_rss` |
| OPML | `.opml` | DOMDocument outline | 页面层级 | `Importer_All_Formats::import_opml` |
| Notion ZIP | `.zip` | ZIP 内 Markdown + CSV | 数据库行 / 文章 | `Importer_All_Formats::import_notion_zip` |
| TXT | `.txt` | 每行一段 | 文章 / 行 | `Importer_All_Formats::import_text` |

### 统一入口

`Notion_WP_Importer_All_Formats::import_any( $file, $database_id, $options )`：

1. 按扩展名 `detect_format()`。
2. 分派到对应解析器。
3. 数据库行统一走 `import_parsed_rows()`，逐行 `Entries::create()`，失败计数。
4. 文章/页面走 `wp_insert_post()`。
5. 返回 `{total, ok, failed}` 或 `{created, post_id}`。

后台入口：`wp-admin → Notion WP → 导入中心`；数据库详情页也有导入表单。

### DOCX 细节

- 标题样式 → `core/heading`（Title 视为 H1，Heading1~6 映射层级）。
- 列表段落（numPr）→ `core/list`（有序/无序聚合）。
- 表格 → `core/table`（首行加粗视为表头）。
- 超链接保留 `href` 与文本。
- 图片（`w:drawing`）→ 媒体库 + `core/image`。
- 分页符 → `core/separator`（网页无分页语义，降级）。
- 警告不致命：图片缺关系、缺媒体会记录 warning，导入继续。

### XLSX/ODS 细节

- XLSX 读取 sharedStrings + sheet1，数字与共享字符串都支持。
- ODS 读取 `table:table-row/table:table-cell/text:p`，多段落合并。
- 首行作为表头，按表头映射属性（支持中文表头）。
- 空行跳过，失败行计数。

---

## 2. 导出格式

| 格式 | 说明 | 实现位置 |
|---|---|---|
| CSV | UTF-8 BOM，Excel 直接打开；按视图列与筛选 | `Exporter::to_csv` |
| Markdown | 标题 + 表格 + 区块内容 | `Exporter::to_markdown` |
| JSON | 完整结构与属性（可备份） | `Exporter::to_json` |
| HTML | 完整网页 + 内联 CSS，可打印/存档 | `Exporter::to_html` |
| PDF | 自研 PDF 生成器，Noto 中文 TTF 子集 | `PDF::render_database` |
| DOCX | 纯 PHP OOXML 包，标题/段落/表格 | `Exporter_DOCX::database` |

后台入口：`wp-admin → Notion WP → 导出中心`；数据库详情页也有导出。

### 权限裁剪

- `Exporter::collect()` 先 `filter_registry_for_user()`，无读权限字段不进入列。
- 导出前再次裁剪，不复用前端已加载数据。
- 字段级权限关闭的列不会出现在 CSV/JSON/HTML/PDF/DOCX。
- 公式/汇总引用敏感字段时，导出值降级为“—”。

---

## 3. 整站备份

- `io.backup` 开关。
- JSON 导出包含数据库定义、属性、视图、行、关联。
- 导入 JSON 备份时按 key 匹配，避免重复创建。
- 建议配合 UpdraftPlus 等插件做文件与数据库备份。

---

## 4. 导入任务队列

- `io.queue` 开关。
- 大文件可走 `nwp_job_queue` 后台处理，避免请求超时。
- 队列每 5 分钟跑一批（10 个），失败重试 3 次。
- 任务类型：`import` / `export` / `index_rebuild` / `webhook_retry` / `cleanup`。
- 第三方可通过 `nwp_queue_job` 过滤器扩展任务类型。

---

## 5. 错误与回滚

- CSV/TSV/XLSX/ODS：逐行校验，失败行计数；全失败批次回滚（`Importer::import_file` 事务语义）。
- DOCX/HTML：解析失败返回 `WP_Error`，不写入半截内容。
- WXR：dry-run 先解析，确认后实导入。
- 导入报告保存在 transient，后台“导入中心”显示最近结果。

---

## 6. 安全

- 上传前 `wp_handle_upload_prefilter` 拒绝危险扩展名。
- `upload_mimes` 只放开 docx/xlsx/ods/opml/tsv/md，不放开 php/svg/exe。
- 导入文件只在临时目录处理，不执行、不包含。
- XML 解析关闭外部实体（`libxml_use_internal_errors` + 不加载外部 DTD）。
- 所有导入入口要求 `nwp_import` 能力 + nonce。

---

## 7. 测试

- `tests/fixtures/sample.docx`：标题、列表、表格、分页符、粗体、链接。
- `tests/integration/run-tests-2.php`：DOCX/XLSX/WXR/HTML/Notion ZIP。
- `tests/integration/run-tests-3.php`：TSV/ODS/RSS/OPML/TXT、导出 CSV/MD/JSON/HTML/PDF/DOCX。
- 验收：导入 3 行成功 0 失败；导出文件非空、含中文、字段裁剪生效。
