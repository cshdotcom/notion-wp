# 视图系统：11 种视图与 Notion 式交互

Notion WP 2.0 支持 11 种视图：表格、看板、列表、画廊、日历、时间轴（甘特）、表单、图表、地图、仪表盘、甘特。视图是数据库的一等对象，配置（筛选、排序、分组、属性、布局）以 JSON 存储，读写必须过 `Views::validate_config()`。

---

## 1. 视图类型总表

| 视图 | 说明 | 关键配置 | 开关 | 渲染位置 |
|---|---|---|---|---|
| `table` | 表格（默认） | 属性顺序、列宽、分组、计算行、条件格式 | `view.table` | `Frontend::render_table` |
| `board` | 看板（按状态分组拖拽） | 分组属性、列顺序、折叠 | `view.board` | `Frontend::render_board` |
| `list` | 列表（紧凑行） | 属性、分组、摘要 | `view.list` | `Frontend::render_list` |
| `gallery` | 画廊（封面卡） | 封面属性、列数、属性 | `view.gallery` | `Frontend::render_gallery` |
| `calendar` | 日历（月/周） | 日期属性、显示属性 | `view.calendar` | `Frontend::render_calendar` |
| `timeline` | 时间轴/甘特条 | 开始/结束属性、依赖属性、刻度 | `view.timeline` | `Frontend::render_timeline` |
| `gantt` | 甘特（时间轴别名，显式开关） | 同上 | `view.gantt` | `Frontend::render_timeline` |
| `form` | 表单视图（公开提交） | 表单字段、提交后动作 | `view.form` | `Frontend::render_form` |
| `chart` | 图表（柱/环/折线） | 维度、指标、聚合、图表类型 | `view.chart` | `Frontend::render_chart` |
| `map` | 地图（Leaflet） | 位置属性、聚合、缩放 | `view.map` | `Frontend::render_map` |
| `dashboard` | 仪表盘（统计卡+分布+最近） | 筛选、指标 | `view.dashboard` | `Frontend::render_dashboard` |

---

## 2. 视图配置结构

```json
{
  "version": 1,
  "type": "table",
  "properties": ["title", "nwp_status", "nwp_progress"],
  "propertyOrder": ["title", "nwp_status", "nwp_progress"],
  "filters": {
    "relation": "and",
    "conditions": [
      { "key": "nwp_status", "operator": "is", "value": "doing" },
      { "relation": "or", "conditions": [] }
    ]
  },
  "sorts": [
    { "key": "nwp_progress", "direction": "desc" }
  ],
  "groups": [{ "key": "nwp_status" }],
  "layout": { "columnWidths": {}, "density": "comfortable" }
}
```

- 筛选支持 AND/OR 一层 + 条件组嵌套 ≤ 3 层。
- 排序最多三级，每级 `key + direction`。
- 属性可见性与顺序分离：`properties` 控制显示，`propertyOrder` 控制顺序。
- 未知字段忽略；`type` 归一到受支持类型。
- 视图关闭时 `types()` 不返回该类型；渲染回退表格 + 轻提示。

---

## 3. 表格视图

- 列头显示属性 label；可排序属性点击排序。
- 行内编辑：双击单元格，按属性类型渲染输入控件（文本/数字/日期/选择/人员/复选/链接等）。
- 分组：按选择/状态分组，组可折叠，组头显示计数。
- 计算行：底部显示求和/均值/计数（`data.calc`）。
- 条件格式：按值变色（`data.conditional`），颜色不作为唯一语义。
- 分页：默认 20 行，`perf.pageSize` 可配。
- 移动端：横向滚动 + 固定首列。

---

## 4. 看板视图

- 按状态/单选属性分列，列顺序与选项顺序一致。
- 卡片显示标题 + 最多 2 个属性 + 封面。
- 拖拽改状态：前端 `dragstart/drop`，PATCH 行属性；无权限时只读。
- 列折叠、新增行、按列筛选。
- 空列显示“拖拽到这里”。

---

## 5. 列表视图

- 紧凑行：图标 + 标题 + 1~2 个属性 + 日期。
- 支持分组与折叠。
- 点击进入详情页；有权限时显示编辑入口。
- 适合移动端与大量数据。

---

## 6. 画廊视图

- 卡片网格，封面优先；无封面显示图标占位。
- 列数可配（2/3/4）。
- 显示标题 + 可选属性。
- 懒加载图片（`perf.lazyLoad`）。

---

## 7. 日历视图

- 按日期属性（开始/截止）分布到月视图。
- 月/周切换，今天高亮。
- 事件显示标题，点击进入详情。
- 同一天多条折叠为“+N”。
- ICS 订阅：`?nwp_ics={database_id}&token={share_token}`（`api.ics`）。

---

## 8. 时间轴 / 甘特视图

- 月刻度，行条按开始/结束属性绘制。
- 依赖箭头：优先视图配置 `dependencyKey`；否则找 `is_dependency` 标记的关联属性（F-0398）。
- SVG 覆盖层按行条位置计算箭头，支持直角折线与箭头方向。
- 今日线、缩放（月/季）、行折叠。
- 无结束日期的行显示为菱形里程碑。
- 甘特开关 `view.gantt` 与时间轴 `view.timeline` 独立；关闭甘特只隐藏甘特入口，时间轴仍可用。

---

## 9. 表单视图

- 公开表单：未登录用户可提交（`collab.guestComment` 无关，表单提交单独开关）。
- 字段按属性类型生成：文本、数字、邮箱、电话、URL、日期、复选、单选/多选、人员（仅登录）。
- 提交后动作：创建行 + 可选跳转/提示。
- 频率限制 + nonce + honeypot；关闭审核时直接发布。
- 表单链接失效时提交返回 404。

---

## 10. 图表视图

- 维度：单选/状态属性。
- 指标：数字属性（可选）。
- 聚合：count / sum / average。
- 图表类型：bar / donut / line（配置 `chart.kind`）。
- 无数据时显示“当前筛选没有数据”。
- 颜色使用受控色板，图例同时输出文字标签。

---

## 11. 地图视图

- 位置属性 `location`（address/lat/lng）。
- Leaflet 1.9.4 本地打包（`assets/vendor/leaflet`），无 CDN 依赖，离线可用。
- 底图 OpenStreetMap；标记聚合（网格合并，不引入额外插件）。
- 点击标记弹出标题 + 属性摘要 + 详情链接。
- 地图脚本只在地图视图存在时加载（`wp_enqueue_scripts` 条件）。
- 关闭 `view.map` 时回退表格，位置字段仍保留。

---

## 12. 仪表盘视图（2.0 新增）

- 统计卡：总行数、已逾期、数值合计、状态数。
- 状态分布：条形比例 + 计数。
- 最近更新：最近 8 条，含日期与链接。
- 支持视图筛选；无数据时显示 0。
- 关闭 `view.dashboard` 时回退表格。

---

## 13. 视图权限

- 视图继承数据库成员权限：非成员不可见（除非库公开只读）。
- `view.perRole` 开启后，可按角色限制视图可见性（管理员配置）。
- 分享令牌只读：可看视图，不可改配置。
- 视图配置保存需 `nwp_manage_views`；非创建者需编辑权限。
- 导出按当前用户权限裁剪字段，视图列不包含无权字段。

---

## 14. 视图 API

| 方法 | 端点 | 权限 |
|---|---|---|
| 列表 | `GET /notion-wp/v1/views?database_id=` | 库成员 |
| 创建 | `POST /notion-wp/v1/views` | `nwp_manage_views` |
| 读取 | `GET /notion-wp/v1/views/{id}` | 库成员 |
| 更新 | `PATCH /notion-wp/v1/views/{id}` | `nwp_manage_views` |
| 删除 | `DELETE /notion-wp/v1/views/{id}` | `nwp_manage_views` |
| 设默认 | `PATCH /notion-wp/v1/views/{id}` `{is_default:true}` | `nwp_manage_views` |
| 复制 | `POST /notion-wp/v1/views/{id}/duplicate` | `nwp_manage_views` |

---

## 15. 视图开发检查清单

- 新视图类型：`Views::types()` 加类型、`Feature_Registry` 加开关、`Frontend` 加渲染器、`per_page_for` 加分页策略、`docs/VIEWS.md` 加说明、测试加渲染断言。
- 所有配置读写过 `validate_config()`。
- 关闭开关时渲染回退表格，数据保留。
- 移动端有降级布局。
- 图表/地图颜色不作为唯一语义。
