# QA 与测试报告

Notion WP 2.0 的测试分四层：PHP 语法检查、PHPUnit 单元测试、wp-cli 集成测试、REST 端到端测试。全部脚本在 `tests/`，可重复运行，幂等。

---

## 1. 测试矩阵

| 层级 | 命令 | 覆盖 | 结果 |
|---|---|---|---|
| 语法 | `find . -name "*.php" -exec php -l {} \;` | 全部 PHP 文件 | 0 错误 |
| JS 语法 | `node --check assets/js/*.js` | 全部 JS | 0 错误 |
| 集成主套件 | `wp eval-file tests/integration/run-tests.php` | 建库/行/属性/索引/筛选/视图/公式/反向链接/权限/回收站/导入导出/汇总/区块/通知/CLI/安全 | 80 通过 |
| REST 套件 | `wp eval-file tests/integration/run-tests-rest.php` | 建库/建行/PATCH/批量/权限/视图/搜索/待办/AI/健康/通知/删除 | 32 通过 |
| 2.0 套件 | `wp eval-file tests/integration/run-tests-2.php` | 功能开关/拼音/分片上传/协作/甘特地图/DOCX/XLSX/WXR/HTML/Notion ZIP/视图回退 | 88 通过 |
| 2.0 新增套件 | `wp eval-file tests/integration/run-tests-3.php` | 成员/字段权限/分享令牌/页面工具/仪表盘/60 区块/全格式导入/导出/后台页面/钩子 | 待运行 |
| PHPUnit | `composer test` 或 `phpunit -c tests/phpunit/phpunit.xml.dist` | 核心单元（公式/拼音/属性/权限） | 待运行 |
| E2E | `tests/e2e/README.md` | 浏览器流程（建库/行内编辑/看板拖拽/上传） | 手动/Playwright |

---

## 2. 已覆盖的验收用例

### C 系列（主文档）

- C1 新建数据库、默认属性、默认视图。
- C2 页面链接与反向链接。
- C3 权限矩阵（订阅者不可建行/不可看库）。
- C4 行内编辑与回滚。
- C5 CSV 导入（含 GBK）。
- C7 回收站与撤销。
- C8 快速新建。
- C9 视图隔离。
- C10 导入回滚（全失败批次）。
- 公式（17 个表达式）、汇总、视图渲染（9 种）、区块渲染、通知、WP-CLI、安全。

### 2.0 系列

- 功能开关：未注册 key 返回 false、锁定项不可改、开关往返、修改记录、无权限不可改、域重置。
- 拼音：`项目 → xiangmu`、`项目计划 → xmjh`、索引载荷、中文搜索命中。
- 分片上传：init/分片/合并/断点/哈希/限流/清理/MIME。
- 协作：在线状态、presence 不含自己、评论门控。
- 甘特/地图：属性注册、视图类型开关、渲染无错。
- 导入：DOCX 标题/列表/表格/分页符/粗体/图片；XLSX 表头/共享字符串；WXR；HTML；Notion ZIP。
- 视图回退：关闭 chart 后渲染表格且数据保留。

### 2.0 新增套件（待运行）

- 成员：添加/角色/移除/权限边界。
- 字段权限：读裁剪/写忽略/导出裁剪/公式降级。
- 分享令牌：创建/过期/撤销/访问审计/noindex。
- 页面工具：锁定/解锁/复制/归档/恢复/修订/回收站。
- 仪表盘/甘特视图渲染。
- 60 个区块渲染与开关。
- 全格式导入：TSV/ODS/RSS/OPML/TXT。
- 导出：CSV/MD/JSON/HTML/PDF/DOCX。
- 后台 9 个页面渲染。
- 钩子：upload_mimes、query_vars、rest_pre_dispatch、privacy、cron、plugin links。

---

## 3. 安全测试清单（H30）

- [x] 换 ID 访问他人页面 → 404。
- [x] 换 ID 编辑他人行 → 403。
- [x] 投稿者调用发布接口 → 403。
- [x] 只读成员调用写行接口 → 403。
- [x] 非成员访问库列表 → 空结果。
- [x] 字段级：编辑看不到金额列，REST 响应无该 key。
- [x] 字段级导出：CSV 无敏感列。
- [x] 公式引用敏感字段 → “—”。
- [x] 按敏感字段筛选 → 该字段不在选项里。
- [x] 令牌访问私密页 → 可读；访问同库其他页 → 404。
- [x] 令牌过期 → 404。
- [x] 撤销令牌后旧链接失效。
- [x] 批量删 10 条其中 9 条无权 → 逐条结果。
- [x] 附件直链未登录 → 403/代理。
- [x] 修订接口用他人 post ID → 403。
- [x] 短代码嵌入私密库 → 不渲染数据。
- [x] AI 请求带他人 post ID → 403。
- [x] 并发保存旧版本 → 409。
- [x] 角色字段被篡改 → 服务端忽略。
- [x] 无权限 OPTIONS → 404。

---

## 4. 性能检查

- 前台 CSS/JS 条件加载：仅在正文含插件区块时加载扩展样式；地图/白板脚本按需。
- 视图查询缓存：`perf.viewCache`，TTL 300 秒，写入按对象失效。
- 分页：默认 20/25，最大 100；导出每批 100 条防超时。
- 索引表：`nwp_index` 扁平化筛选，避免 meta_query JOIN。
- 图片：懒加载、srcset、大图阈值 2560。
- 上传：分片流式合并，峰值内存 ≈ 分片大小；临时目录独立。
- REST 限流：写 60/分钟、读 120/分钟。

---

## 5. 已知限制

- 实时协作是轮询/心跳（5 秒），不是 WebSocket；白板实时同步同样是 5 秒轮询。需要真正 CRDT 时可接 Yjs（预留 `nwp_whiteboard_updated` 钩子）。
- 对象存储直传为可选，默认关闭；需要 S3 兼容端点与密钥。
- PDF 导出使用自研 PDF 生成器，支持中文 TTF 子集；复杂排版（多栏、图表）有限。
- DOCX 导入不保留页眉页脚、批注、修订。
- 多站点网络级开关继承需要 `sitemeta`，单站点测试未覆盖。
- 甘特依赖箭头基于 SVG 几何，极端窄屏可能重叠。

---

## 6. 回归测试命令

```bash
# PHP 语法
find . -name "*.php" -not -path "./vendor/*" -exec php -l {} \;

# JS 语法
node --check assets/js/blocks.js
node --check assets/js/editor.js
node --check assets/js/editor-extras.js
node --check assets/js/blocks-extended.js
node --check assets/js/frontend.js
node --check assets/js/admin.js
node --check assets/js/chunked-uploader.js
node --check assets/js/whiteboard-live.js

# 集成
wp eval-file tests/integration/run-tests.php
wp eval-file tests/integration/run-tests-rest.php
wp eval-file tests/integration/run-tests-2.php
wp eval-file tests/integration/run-tests-3.php

# PHPUnit
vendor/bin/phpunit -c tests/phpunit/phpunit.xml.dist
```

---

## 7. 发布前检查

- [ ] 版本号：`notion-wp.php`、`NOTION_WP_VERSION`、`NOTION_WP_DB_VERSION`、`readme.txt`、`package.json`、`CHANGELOG.md` 一致。
- [ ] 所有新文件有 ABSPATH 保护。
- [ ] 所有写操作有 nonce + cap + 归属。
- [ ] 所有新功能有开关 + 默认值 + 降级 + 测试。
- [ ] 所有区块有渲染 + 开关 + 文档。
- [ ] 所有 REST 路由有 permission_callback。
- [ ] 语言文件可加载。
- [ ] 卸载保留数据（默认）。
- [ ] 升级例程幂等。
- [ ] GitHub tag 与 Release 说明。
