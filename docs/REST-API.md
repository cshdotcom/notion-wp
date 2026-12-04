# REST API 参考

命名空间：`/wp-json/notion-wp/v1`。所有响应带 `X-NWP-Version` 头。错误结构统一：

```json
{ "code": "nwp_forbidden", "message": "你没有权限执行这个操作。", "data": { "status": 403 } }
```

错误码：`nwp_bad_request` 400 / `nwp_unauthorized` 401 / `nwp_forbidden` 403 / `nwp_not_found` 404 / `nwp_conflict` 409 / `nwp_unprocessable` 422 / `nwp_rate_limited` 429 / `nwp_server_error` 500。

---

## 1. 鉴权

- Cookie + WordPress nonce（`X-WP-Nonce`）或 Application Password。
- 写接口 `permission_callback` 统一 `require_cap()`：登录 + cap + `api.enabled`/`api.write` 门控。
- 读接口 `require_read()`：登录用户或有效 `nwp_share` 令牌（只读）。
- 功能关闭时返回 404，不暴露“功能存在但被关”。
- 每分钟写 60 次 / 读 120 次限流（`rest_pre_dispatch`）。

---

## 2. 数据库

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| GET | `/databases` | 列出可见数据库（成员/公开） | `nwp_view_databases` |
| POST | `/databases` | 新建数据库 | `nwp_edit_database` |
| GET | `/databases/{id}` | 数据库详情 | 库成员 |
| PATCH | `/databases/{id}` | 更新标题/图标/描述/状态 | `nwp_edit_database` |
| DELETE | `/databases/{id}` | 删除（进回收站） | `nwp_manage_databases` |
| GET | `/databases/{id}/schema` | 属性注册表 | 库成员 |
| POST | `/databases/{id}/properties` | 新增属性 | `nwp_edit_database` |
| PATCH | `/databases/{id}/properties/{key}` | 更新属性 | `nwp_edit_database` |
| DELETE | `/databases/{id}/properties/{key}` | 删除属性 | `nwp_edit_database` |
| GET | `/databases/{id}/members` | 成员列表 | 库成员 |
| POST | `/databases/{id}/members` | 添加成员 | `nwp_manage_database` / owner |
| DELETE | `/databases/{id}/members/{user_id}` | 移除成员 | 同上 |
| GET | `/databases/{id}/field-permissions` | 字段权限 | 库成员 |
| POST | `/databases/{id}/field-permissions` | 更新字段权限 | 同上 |

---

## 3. 行

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| GET | `/entries?database_id=&view_id=&page=&per_page=&search=&filters=&sorts=` | 查询行 | 库成员 |
| POST | `/entries` | 创建行 | `nwp_create_entry` |
| GET | `/entries/{id}` | 读取行（含属性） | 行可见 |
| PATCH | `/entries/{id}` | 更新行（部分更新） | 行可编辑 |
| DELETE | `/entries/{id}` | 删除（回收站） | 行可删除 |
| PATCH | `/entries/{id}/properties/{key}` | 更新单属性 | 行可编辑 |
| POST | `/entries/batch` | 批量操作（逐条权限） | 逐条 |
| GET | `/entries/{id}/revisions` | 修订列表 | 行可编辑 |
| POST | `/entries/{id}/revisions/{rev}/restore` | 恢复修订 | 行可编辑 |

字段级权限：无读权限的属性在响应中消失；无写权限的更新被忽略并返回 `ignored_fields`。

---

## 4. 视图

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| GET | `/views?database_id=` | 视图列表 | 库成员 |
| POST | `/views` | 创建视图 | `nwp_manage_views` |
| GET | `/views/{id}` | 视图详情 | 库成员 |
| PATCH | `/views/{id}` | 更新视图 | `nwp_manage_views` |
| DELETE | `/views/{id}` | 删除视图 | `nwp_manage_views` |
| POST | `/views/{id}/duplicate` | 复制视图 | `nwp_manage_views` |

---

## 5. 页面工具

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| GET | `/pages/{id}` | 页面状态（锁定/归档/修订数/权限） | 可读 |
| POST | `/pages/{id}/lock` | 锁定 | `content.pageLock` + edit |
| POST | `/pages/{id}/unlock` | 解锁 | 同上 |
| POST | `/pages/{id}/duplicate` | 复制为草稿 | `content.pageDuplicate` + edit |
| POST | `/pages/{id}/archive` | 归档 | `db.archive` + edit |
| POST | `/pages/{id}/unarchive` | 取消归档 | 同上 |
| GET | `/pages/{id}/revisions` | 修订列表 | 可编辑 |
| POST | `/pages/{id}/revisions/{rev}/restore` | 恢复修订 | 可编辑 |
| GET | `/pages/{id}/revisions/compare?from=&to=` | 比较修订 | 可编辑 |
| GET | `/trash?post_type=&page=` | 回收站列表 | `delete_posts` |
| POST | `/trash/{id}/restore` | 从回收站恢复 | `delete_post` |
| DELETE | `/trash/{id}` | 永久删除 | `delete_post` |

---

## 6. 分享令牌

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| GET | `/share-tokens?object_id=` | 令牌列表（无明文） | edit_post / `nwp_share` |
| POST | `/share-tokens` | 创建令牌 | 同上 |
| DELETE | `/share-tokens` | 撤销（可指定 token） | 同上 |

创建参数：`object_id`、`object_type`（page/database/entry/attachment）、`scope`（read/comment/download）、`expires_in`、`max_uses`、`password`、`referer`、`label`。明文只返回一次。

---

## 7. 评论与协作

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| GET | `/collab/comments/{post_id}?block=&resolved=` | 评论列表 | 可读 |
| POST | `/collab/comments` | 新增评论 | 可评论 |
| PATCH | `/collab/comments/{id}/resolve` | 解决/重开 | 作者/审核 |
| GET | `/collab/presence/{post_id}` | 在线状态 | 可读 |
| POST | `/collab/presence/{post_id}` | 心跳 | 可读 |
| GET | `/collab/pulse/{database_id}` | 数据脉搏 | 库成员 |
| GET | `/collab/pdf/{post_id}` | 导出 PDF | 可读 |
| POST | `/collab/button/{post_id}/{key}` | 按钮属性动作 | 可编辑 |
| GET | `/collab/whiteboard/{post_id}` | 白板最新状态 | 可读 |
| POST | `/collab/whiteboard/{post_id}` | 写入白板（乐观锁） | 可编辑 |

---

## 8. 上传（分片）

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| POST | `/uploads` | 初始化会话 | `upload_files` + `media.chunkedUpload` |
| PUT | `/uploads/{key}/chunks/{index}` | 传单片 | 会话令牌 + 归属 |
| POST | `/uploads/{key}/complete` | 校验合并建附件 | 同上 |
| GET | `/uploads/{key}` | 查询进度 | 同上 |
| DELETE | `/uploads/{key}` | 取消清临时文件 | 同上 |

详见 `docs/UPLOADS.md`。

---

## 9. 工具

| 方法 | 端点 | 说明 | 权限 |
|---|---|---|---|
| GET | `/search?q=&type=` | 全站搜索（权限过滤 + 拼音） | 可读 |
| POST | `/quick-create` | 快速新建 | `edit_posts` |
| PATCH | `/todos/{post_id}` | 待办勾选 | 可编辑 |
| GET | `/notifications` | 通知列表 | 登录 |
| POST | `/notifications` | 标记已读 | 登录 |
| POST | `/import` | 导入（CSV/MD/JSON） | `nwp_import` |
| POST | `/export` | 导出（CSV/MD/JSON） | `nwp_export` |
| GET | `/stats?database_id=` | 统计 | 库成员 |
| POST | `/ai/{action}` | AI 动作 | `nwp_use_ai` + `ai.enabled` |
| GET | `/health` | 健康检查 | 管理员 |
| GET | `/bookmark-meta?url=` | 书签元数据 | 可读 |
| GET | `/users/me/preferences` | 用户偏好 | 登录 |
| POST | `/users/me/preferences` | 更新偏好 | 登录 |

---

## 10. 字段级权限示例

请求：

```http
GET /wp-json/notion-wp/v1/entries/123
```

编辑角色响应（金额字段被裁剪）：

```json
{
  "id": 123,
  "title": "官网改版",
  "properties": {
    "nwp_status": { "raw": "doing", "display": "进行中", "type": "status", "label": "状态" },
    "nwp_progress": { "raw": 60, "display": "60", "type": "number", "label": "进度" }
  }
}
```

管理员响应多出：

```json
"nwp_budget": { "raw": "120000", "display": "¥120,000", "type": "number", "label": "预算" }
```

更新时无写权限字段被忽略：

```json
{ "id": 123, "ignored_fields": ["nwp_budget"] }
```

---

## 11. 幂等与并发

- 创建行：客户端可带 `Idempotency-Key`（可选），服务端短期去重。
- 更新行：带 `_nwp_version`；版本不一致返回 409。
- 分片上传：重复 `complete` 返回同一 `attachment_id`，不建两个附件。
- 白板：`version` 乐观锁，旧版本返回 409。

---

## 12. 缓存

- 视图查询缓存 `perf.viewCache`（默认开，TTL 300 秒）。
- 写入后按对象失效，不清整站。
- `X-NWP-Version` 头便于客户端判断插件升级。
- 页面缓存插件监听 `nwp_entry_updated` / `nwp_entry_deleted` 清页面缓存。

---

## 13. 错误排查

| 现象 | 排查 |
|---|---|
| 401 | 未登录 / Application Password 错误 / nonce 过期 |
| 403 | 能力不足 / 资源归属不符 / 功能开关关闭但接口仍存在（应 404） |
| 404 | 资源不存在 / 无库成员权限 / 功能关闭 |
| 409 | 版本冲突 / 分片合并进行中 / 白板被更新 |
| 422 | 字段校验失败 / 公式错误 / 属性类型不匹配 |
| 429 | 写 60/分钟、读 120/分钟、上传 120 片/分钟 |
| 500 | 服务器扩展缺失（ZipArchive/DOMDocument）或磁盘不足 |
