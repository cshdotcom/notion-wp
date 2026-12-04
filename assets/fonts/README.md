# 字体说明（PDF 导出专用，全部服务端使用）

这些 TrueType 字体**只在服务端 PDF 导出时嵌入**（`Notion_WP_PDF`），浏览器
前端从不加载它们 —— 页面加载速度与服务器流量不受影响（按需加载原则）。

| 文件 | 用途 | 许可 |
|---|---|---|
| `NotoSansSC-Regular.ttf` / `-Bold.ttf` | PDF 正文 / 标题（默认） | SIL OFL 1.1 |
| `NotoSerifSC-Regular.ttf` / `-Bold.ttf` | PDF 衬线风格（长文阅读） | SIL OFL 1.1 |
| `SarasaMonoSC-Regular.ttf` / `-Bold.ttf` | PDF 代码块 / 等宽对齐 | SIL OFL 1.1 |

来源：
- Noto Sans SC / Noto Serif SC — https://fonts.google.com/noto
- Sarasa Mono SC — https://github.com/be5invis/Sarasa-Gothic

SIL Open Font License 1.1：可自由使用、嵌入、再分发。
https://openfontlicense.org/

要减小插件体积可删除不用的字重；PDF 引擎会在字体缺失时优雅回退（中文
将退化或不可见，会给出提示）。设置里可覆盖字体路径（例如指向主题字体）。
