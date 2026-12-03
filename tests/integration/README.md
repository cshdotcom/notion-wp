# 集成测试（wp-cli）

无需 MySQL 测试库的快速路径（可配合 sqlite-database-integration）：

```bash
# 安装一个干净 WP + 启用插件后：
wp eval-file tests/integration/run-tests.php       # 主套件（78 项）
wp eval-file tests/integration/run-tests-rest.php  # REST 端到端（32 项）
```

覆盖附录 C 验收用例：C1 建库、C2 页面链接与反向链接、C3 权限、C4 行内编辑回滚（属性 PATCH 失败回滚由前端配合）、C5 CSV 导入、C7 回收站撤销、C8 快速新建、C9 视图隔离、C10 导入回滚（全失败批次回滚），以及公式、汇总、视图渲染、区块渲染、通知、WP-CLI、安全检查。
