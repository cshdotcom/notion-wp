# 分片上传完整规格与实现对照

> 本文是《Notion 功能研究与 WordPress 插件开发提示词》补充件的独立版本，覆盖 Notion WP 2.0 分片上传的目标、协议、会话表、参数、哈希、合并、断点恢复、秒传、清理、安全、前端实现、PHP 限制、对象存储、错误码与验收用例。

---

## 1. 目标与非目标

**目标**：让用户能传超过 PHP 限制的大文件，可断点、可续传、可取消，最终落到媒体库成为正常附件。

**非目标**：不替代 WordPress 媒体库、不绕过服务器安全策略、不支持可执行文件、不做视频转码、不做 P2P。

---

## 2. 协议三段式，加一个状态查询

```text
POST /notion-wp/v1/uploads/init        → 建会话，返回 session_id、chunk_size、已收片
PUT  /notion-wp/v1/uploads/{id}/chunks/{index} → 传单片
POST /notion-wp/v1/uploads/{id}/complete → 校验并合并，建附件
GET  /notion-wp/v1/uploads/{id}        → 查进度（断点恢复用）
DELETE /notion-wp/v1/uploads/{id}       → 取消，清临时文件
```

小于阈值的文件（默认 4MB）走单请求直传，不建会话，减少开销。

Notion WP 的实现：`includes/class-rest-uploads.php` + `includes/class-upload-sessions.php`。

---

## 3. 会话表

```sql
nwp_upload_sessions(
  id, user_id, filename, mime, total_size, chunk_size, total_chunks,
  received_bitmap, file_hash, temp_path, status, created_at, updated_at, post_id
)
```

- `received_bitmap`：字符串位图，断点恢复直接读。
- `status`：`pending` / `uploading` / `merging` / `done` / `failed` / `aborted`。
- `post_id`：上传时可先绑定目标文章，完成后直接挂附件。

另有 `nwp_upload_hash_index`：文件哈希 → 附件 ID 的秒传索引（`media.dedup` 开关控制）。

---

## 4. 分片参数

| 参数 | 默认 | 说明 |
|---|---|---|
| 分片大小 | 2MB | 必须小于 `post_max_size` 与 `upload_max_filesize` |
| 最小分片 | 256KB | 小文件不值得分片 |
| 最大分片 | 8MB | 太大容易单片超时 |
| 并发数 | 3 | 浏览器侧同时传 3 片，服务端限流 |
| 单文件上限 | 2GB | 可配，超限在 init 阶段就拒绝 |
| 会话有效期 | 24h | 超时清理，可在设置与用户偏好中调整 |

分片大小不写死：`init` 时读服务器限制，取 `min(2MB, post_max_size - 1MB)`，再经 `nwp_upload_chunk_size` 过滤器。用户可在“个人资料 → Notion WP 偏好”把分片调小（不能超过服务器上限）。

---

## 5. 哈希与校验

- 每片计算 SHA-256，随请求头 `X-Chunk-Hash` 传；服务端比对，不一致直接 400，不写入。
- `complete` 时按片顺序流式拼出整文件哈希，与 `init` 时前端算的 `file_hash` 比对；不一致拒绝合并。
- 前端算大文件哈希会卡 UI，用 `requestIdleCallback` 分片计算，或只对小于 200MB 的文件算整文件哈希。
- 校验长度：合并后 `filesize` 必须等于 `total_size`，否则视为损坏。

---

## 6. 合并与落盘

1. 校验会话状态、片齐全、哈希一致。
2. 在临时目录按 `index` 顺序流式追加到 `temp_path.final`，用 `fopen('ab')`，不整文件读入内存。
3. `rename()` 到 `wp_upload_dir()` 的目标路径，文件名用 `sanitize_file_name()` 并加随机后缀防覆盖。
4. `wp_insert_attachment()` + `wp_generate_attachment_metadata()` + `wp_update_attachment_metadata()`。
5. 触发 `nwp_upload_completed`，清会话与临时片。
6. 失败任一步：保留会话为 `failed`，允许重试，不删已收片。

---

## 7. 断点恢复

- 前端 `GET status` 拿 `received_bitmap`，只补缺失片。
- 浏览器刷新或断网后，用 `file_hash + size` 找回会话；找不到就新建，已收片作废。
- 同一用户同一文件只允许一个活跃会话，避免重复占空间。

---

## 8. 秒传（可选）

`init` 带 `file_hash` 与 `size`，若媒体库里已有同 hash 附件，直接返回该 `attachment_id`，前端提示“秒传完成”。必须让用户确认复用，不能静默把别人的附件挂到自己文章上；跨用户复用要判权限。

开关：`media.dedup`（默认关，省资源）。用户可在个人资料单独关闭。索引表 `nwp_upload_hash_index` 保留，关闭后不再命中。

---

## 9. 清理

- WP-Cron 每小时扫一次，`status != done` 且 `updated_at` 超过 24h 的会话，删临时文件与会话行。
- `delete_attachment` 时顺带删该附件的临时残留。
- 临时目录放在 `wp_uploads/nwp-tmp/`，加 `.htaccess` 禁执行、禁列目录；Nginx 环境另给配置说明。

---

## 10. 安全

- 逐片校验：nonce、`upload_files` 能力、会话归属（`user_id` 必须匹配）。
- MIME 双校验：扩展名白名单 + `finfo_file()` 实际类型；两者不一致拒绝。
- 禁止：`php`、`phtml`、`svg`（可含脚本）、`exe`、`sh`、`html`。
- 文件名清洗，去掉 `../`、空字节、控制字符。
- 不信任 `Content-Length`，以实际写入字节为准。
- 图片走 `wp_handle_upload` 的同一套校验，不因为分片就跳过。
- 每用户同时 2 个会话，每 IP 每分钟 120 片，超限 429。

---

## 11. 前端实现

`assets/js/chunked-uploader.js`：

- `File.slice()` 切片，`fetch` 逐片 PUT，`AbortController` 支持取消。
- 进度 = 已传字节 / 总字节；单片失败指数退避重试 3 次（1s、2s、4s）。
- 暂停 = 停止发片，保留会话；继续 = 重新 `GET status`。
- 关闭页面前提示“上传未完成，是否保留以便下次继续”。
- 移动端切后台可能中断，恢复时重新查状态。

---

## 12. 与 PHP 限制的关系

- 分片能绕开 `post_max_size`，因为每次请求只带一片。
- 但**合并仍受磁盘与内存限制**：必须流式写，不能 `file_get_contents` 整个文件。
- `upload_max_filesize` 限制的是单次上传，分片后每片都小于它，所以有效。
- 服务器用了 `mod_security` 或 WAF 时，大 `PUT` 可能被拦，要在文档里提示。
- 不能承诺“无限大”：2GB 是默认上限，超过就该走对象存储直传。

---

## 13. 对象存储直传（可选）

`includes/class-object-storage.php`：

- 服务端签发预签名 URL（AWS Signature V4 查询参数版），前端直接 PUT 到 S3/OSS/COS/R2/MinIO。
- 密钥只在服务端，不下发浏览器。
- 完成后由前端回调登记附件；删除时同步删远端。
- 开关：`media.directStorage`（默认关）。配置在设置页：Endpoint、Access Key、Secret Key、Bucket、Region、路径前缀。
- 多机部署：临时文件必须落共享存储（NFS、对象存储），或用粘性会话固定到一台机器。

---

## 14. 错误码

| 码 | 含义 | 前端处理 |
|---|---|---|
| `nwp_upload_too_large` | 超单文件上限 | 提示上限，不重试 |
| `nwp_upload_bad_type` | MIME 不允许 | 提示支持的格式 |
| `nwp_chunk_hash_mismatch` | 片哈希不符 | 重传该片 |
| `nwp_chunk_out_of_order` | 片索引越界 | 校正后重传 |
| `nwp_session_expired` | 会话过期 | 重新 init |
| `nwp_not_enough_space` | 磁盘不足 | 提示联系管理员 |
| `nwp_rate_limited` | 限流 | 退避重试 |
| `nwp_merge_failed` | 合并失败 | 保留会话，允许重试 |

---

## 15. 设置与用户偏好

站点设置（`wp-admin → Notion WP → 设置`）：

- 单文件上限（MB，默认 2048）
- 断点续传有效期（小时，默认 24）
- 每 IP 每分钟分片数（默认 120）
- 浏览器并发片数（默认 3）
- 站点默认配额（MB，0 = 不限）
- 对象存储直传配置

用户偏好（`wp-admin → 用户 → 个人资料 → Notion WP 偏好`）：

- 默认视图密度
- 分片大小（MB，0 = 使用站点默认）
- 断点续传有效期（小时）
- 同文件秒传（去重索引）
- 打开编辑器时显示内容属性侧栏
- 日历订阅包含提醒

---

## 16. 验收用例

- U1 传 500MB 文件，分片完成，附件可预览、可插入文章。
- U2 传到 60% 断网，刷新后从 60% 继续。
- U3 某片哈希错误，该片重传后成功。
- U4 取消上传，临时文件在 24h 内被清理。
- U5 传 `.php` 改名 `.jpg`，被 MIME 校验拒绝。
- U6 未登录调用 init，返回 401。
- U7 用他人 session_id 传片，返回 403。
- U8 并发 3 片正常，超过限制返回 429。
- U9 合并后文件大小与哈希一致。
- U10 秒传命中已有附件，返回同一 ID 且需确认。
- U11 关闭 `media.video` 后，视频上传入口消失，接口 404。
- U12 磁盘不足时返回明确错误，不写半截文件。
- U13 分片大小经过滤器改为 1MB，实际按 1MB 切。
- U14 临时目录无法执行 PHP。
- U15 上传完成后触发 `nwp_upload_completed`，第三方能拿到附件 ID。

---

## 17. 实现位置

| 能力 | 文件 |
|---|---|
| 会话、分片、合并、清理 | `includes/class-upload-sessions.php` |
| REST 端点 | `includes/class-rest-uploads.php` |
| 前端分片上传器 | `assets/js/chunked-uploader.js` |
| 上传中心页面 | `includes/class-admin.php::render_upload_page` |
| 用户偏好 | `includes/class-user-preferences.php` |
| 对象存储 | `includes/class-object-storage.php` |
| 测试 | `tests/integration/run-tests-2.php`（分片/安全） |
