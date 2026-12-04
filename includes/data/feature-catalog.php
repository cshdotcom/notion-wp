<?php
/**
 * 功能目录（自动生成，勿手改）。
 *
 * 由 scripts/gen-feature-catalog.php 从 Feature_Registry::defaults() 导出。
 * 用途：文档、后台分组展示、测试断言。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

return array (
  'content' => 
  array (
    0 => 
    array (
      'key' => 'content.customPostTypes',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '类型不注册，已有内容进"孤立内容"列表可导出',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'content.pageHierarchy',
      'default' => 1,
      'cap' => 'edit_pages',
      'note' => '退化为平铺列表，面包屑隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'content.pageIconCover',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不显示图标/封面区，已有值保留',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'content.pageWidth',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '统一默认宽度，设置面板隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'content.pageLock',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '锁定按钮消失，已锁页面保持只读',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'content.pageDuplicate',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '菜单项消失，REST 404',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'content.pageExport',
      'default' => 1,
      'cap' => 'nwp_export',
      'note' => '导出入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'content.pageTemplates',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '模板选择器隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'content.shortId',
      'default' => 0,
      'cap' => 'manage_options',
      'note' => '只用自增 ID',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'content.trash',
      'default' => 1,
      'cap' => 'delete_posts',
      'note' => '删除即永久',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'content.revisions',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不写修订，历史面板隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'content.comments',
      'default' => 1,
      'cap' => 'moderate_comments',
      'note' => '页面评论整体关闭',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'blocks' => 
  array (
    0 => 
    array (
      'key' => 'blocks.enabled',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '区块仍注册但不可插入，老内容正常渲染',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'blocks.dragDrop',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '只能用上下移动按钮',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'blocks.insertionLine',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '落点提示简化为高亮',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'blocks.toolbarMenu',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '只保留删除与复制',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'blocks.multiSelect',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '单块操作',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'blocks.lock',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无锁定选项',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'blocks.visibility',
      'default' => 0,
      'cap' => 'edit_posts',
      'note' => '属性面板隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'blocks.comments',
      'default' => 1,
      'cap' => 'moderate_comments',
      'note' => '只有页面级评论',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'blocks.anchor',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无锚点输入框',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'blocks.variations',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '插入面板只显示基础样式',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'blocks.transform',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '转换菜单消失',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'blocks.copyPaste',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '仅支持文本粘贴',
      'type' => 'bool',
      'locked' => false,
    ),
    12 => 
    array (
      'key' => 'blocks.search',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '用浏览器原生查找',
      'type' => 'bool',
      'locked' => false,
    ),
    13 => 
    array (
      'key' => 'blocks.toc',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '目录块不可插入，已有目录静态化',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'block' => 
  array (
    0 => 
    array (
      'key' => 'block.database',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不可新插入，已有正常渲染',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'block.pageLink',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'block.callout',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'block.toc',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'block.breadcrumb',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不渲染',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'block.templateButton',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'block.todo',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '已有待办变只读文本',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'block.bookmark',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '已有书签变纯链接',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'block.whiteboard',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '已有白板渲染为静态 SVG',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'block.math',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '已有公式按源码显示',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'block.heading',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不可新插入，已有正常渲染',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'block.quote',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    12 => 
    array (
      'key' => 'block.code',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    13 => 
    array (
      'key' => 'block.divider',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    14 => 
    array (
      'key' => 'block.spacer',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    15 => 
    array (
      'key' => 'block.table',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    16 => 
    array (
      'key' => 'block.icon',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    17 => 
    array (
      'key' => 'block.hero',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    18 => 
    array (
      'key' => 'block.stats',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    19 => 
    array (
      'key' => 'block.faq',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    20 => 
    array (
      'key' => 'block.pricing',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    21 => 
    array (
      'key' => 'block.testimonial',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    22 => 
    array (
      'key' => 'block.steps',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    23 => 
    array (
      'key' => 'block.toggle',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '已有折叠展开为普通段落',
      'type' => 'bool',
      'locked' => false,
    ),
    24 => 
    array (
      'key' => 'block.meetingNotes',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '会议记录块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    25 => 
    array (
      'key' => 'block.changelog',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '更新日志块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    26 => 
    array (
      'key' => 'block.roadmap',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '路线图块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    27 => 
    array (
      'key' => 'block.decisionLog',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '决策记录块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    28 => 
    array (
      'key' => 'block.teamRoster',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '团队名册块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    29 => 
    array (
      'key' => 'block.okr',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => 'OKR 块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    30 => 
    array (
      'key' => 'block.retrospective',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '复盘块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    31 => 
    array (
      'key' => 'block.swot',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => 'SWOT 块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    32 => 
    array (
      'key' => 'block.persona',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '用户画像块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    33 => 
    array (
      'key' => 'block.userStory',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '用户故事块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    34 => 
    array (
      'key' => 'block.bugReport',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '缺陷报告块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    35 => 
    array (
      'key' => 'block.releaseChecklist',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '发布检查块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    36 => 
    array (
      'key' => 'block.onboarding',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '入职指引块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    37 => 
    array (
      'key' => 'block.sop',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => 'SOP 块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    38 => 
    array (
      'key' => 'block.glossary',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '术语表块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    39 => 
    array (
      'key' => 'block.footnotes',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '脚注块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    40 => 
    array (
      'key' => 'block.relatedPages',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '相关页面块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    41 => 
    array (
      'key' => 'block.recentPosts',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '最近文章块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    42 => 
    array (
      'key' => 'block.authorCard',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '作者卡片块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    43 => 
    array (
      'key' => 'block.readingProgress',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '阅读进度块不可插入',
      'type' => 'bool',
      'locked' => false,
    ),
    44 => 
    array (
      'key' => 'block.columns',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '分栏按上下堆叠',
      'type' => 'bool',
      'locked' => false,
    ),
    45 => 
    array (
      'key' => 'block.synced',
      'default' => 0,
      'cap' => 'edit_posts',
      'note' => '同步块转为普通副本',
      'type' => 'bool',
      'locked' => false,
    ),
    46 => 
    array (
      'key' => 'block.progress',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '数字属性进度条样式隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    47 => 
    array (
      'key' => 'block.badge',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '选项变纯文本',
      'type' => 'bool',
      'locked' => false,
    ),
    48 => 
    array (
      'key' => 'block.timeline',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '时间轴视图受 view.timeline 控制',
      'type' => 'bool',
      'locked' => false,
    ),
    49 => 
    array (
      'key' => 'block.cardGrid',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '画廊视图受 view.gallery 控制',
      'type' => 'bool',
      'locked' => false,
    ),
    50 => 
    array (
      'key' => 'block.pageEmbed',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '数据库块显示链接文本',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'media' => 
  array (
    0 => 
    array (
      'key' => 'media.image',
      'default' => 1,
      'cap' => 'upload_files',
      'note' => '老图仍渲染',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'media.gallery',
      'default' => 1,
      'cap' => 'upload_files',
      'note' => '图集退化为单图列表',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'media.file',
      'default' => 1,
      'cap' => 'upload_files',
      'note' => '附件变下载链接',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'media.video',
      'default' => 1,
      'cap' => 'upload_files',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'media.audio',
      'default' => 1,
      'cap' => 'upload_files',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'media.downloadAuth',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '公开直链，任何人可下（有风险提示）',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'media.compress',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '原图直传',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'media.libraryPicker',
      'default' => 1,
      'cap' => 'upload_files',
      'note' => '只能用 URL 输入',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'media.chunkedUpload',
      'default' => 1,
      'cap' => 'upload_files',
      'note' => '大文件退回普通上传（受 php 上限限制）',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'media.dedup',
      'default' => 0,
      'cap' => 'manage_options',
      'note' => '秒传索引停写；已有索引保留但不再命中',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'media.uploadQuota',
      'default' => 0,
      'cap' => 'manage_options',
      'note' => '不限制空间用量，配额面板隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'media.uploadLogs',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '上传事件不再写入审计日志',
      'type' => 'bool',
      'locked' => false,
    ),
    12 => 
    array (
      'key' => 'media.directStorage',
      'default' => 0,
      'cap' => 'manage_options',
      'note' => '对象存储直传需密钥下发，默认关闭（规格第三部分）',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'embed' => 
  array (
    0 => 
    array (
      'key' => 'embed.oembed',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '只显示链接文本',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'embed.videoProviders',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '仅保留 YouTube/Vimeo',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'embed.bookmark',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '已有书签变纯链接',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'embed.thumbnail',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '用占位图',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'embed.fallback',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '失败显示空白',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'embed.sanitize',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '安全项：不可关闭',
      'type' => 'bool',
      'locked' => true,
    ),
    6 => 
    array (
      'key' => 'embed.cache',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '每次实时抓取',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'embed.blocklist',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '黑名单不生效',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'db' => 
  array (
    0 => 
    array (
      'key' => 'db.create',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '新建入口消失，已有库只读',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'db.rowAsPage',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '行无正文，只有属性',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'db.templates',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '新建行不带预填',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'db.subItems',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '扁平化，父子字段隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'db.inlineEdit',
      'default' => 1,
      'cap' => 'nwp_edit_entry',
      'note' => '只能进详情页改',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'db.bulkOps',
      'default' => 1,
      'cap' => 'nwp_edit_entry',
      'note' => '无多选批量改',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'db.uniqueId',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '无自增编号',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'db.lockSchema',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '任何人可改结构',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'db.duplicate',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '无复制入口',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'db.archive',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '只能删除',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'db.deleteGuard',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '删除不确认',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'db.maxRows',
      'default' => 5000,
      'cap' => 'manage_options',
      'note' => '超限提示，不写入',
      'type' => 'int',
      'locked' => false,
    ),
  ),
  'view' => 
  array (
    0 => 
    array (
      'key' => 'view.table',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '基础视图不建议关',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'view.board',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '已有看板回退表格',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'view.list',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '回退表格',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'view.calendar',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '回退表格，日期字段仍在',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'view.timeline',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '回退表格',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'view.gallery',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '回退表格',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'view.form',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '表单链接失效，提交 404',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'view.chart',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '回退表格',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'view.map',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '回退表格，位置字段仍在',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'view.switcher',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '固定单一视图',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'view.perRole',
      'default' => 0,
      'cap' => 'nwp_manage_databases',
      'note' => '所有视图对有权者可见',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'view.dashboard',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '仪表盘视图回退表格',
      'type' => 'bool',
      'locked' => false,
    ),
    12 => 
    array (
      'key' => 'view.gantt',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '甘特图回退表格',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'prop' => 
  array (
    0 => 
    array (
      'key' => 'prop.text',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '已有值只读',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'prop.number',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'prop.select',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'prop.multiSelect',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'prop.status',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '退化为单选',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'prop.date',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '已有值只读',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'prop.people',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'prop.files',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'prop.checkbox',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'prop.url',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'prop.email',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'prop.phone',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '同上',
      'type' => 'bool',
      'locked' => false,
    ),
    12 => 
    array (
      'key' => 'prop.location',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '地点字段只读',
      'type' => 'bool',
      'locked' => false,
    ),
    13 => 
    array (
      'key' => 'prop.button',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '按钮不渲染',
      'type' => 'bool',
      'locked' => false,
    ),
    14 => 
    array (
      'key' => 'prop.formula',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '计算列变只读文本',
      'type' => 'bool',
      'locked' => false,
    ),
    15 => 
    array (
      'key' => 'prop.relation',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '关联列只读',
      'type' => 'bool',
      'locked' => false,
    ),
    16 => 
    array (
      'key' => 'prop.rollup',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '汇总列只读',
      'type' => 'bool',
      'locked' => false,
    ),
    17 => 
    array (
      'key' => 'prop.system',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '系统列隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'data' => 
  array (
    0 => 
    array (
      'key' => 'data.filter',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '显示全量数据',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'data.sort',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '按创建时间固定排序',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'data.group',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '平铺',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'data.calc',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '不显示底部统计',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'data.conditional',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '统一配色',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'data.quickFilter',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '只能进筛选面板',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'data.saveFilterAsView',
      'default' => 1,
      'cap' => 'nwp_manage_views',
      'note' => '刷新即丢失筛选',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'data.searchRows',
      'default' => 1,
      'cap' => 'nwp_manage_views', // 2.1：站点级开关需管理视图权限（普通用户只受影响、不能改）
      'note' => '无行搜索',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'formula' => 
  array (
    0 => 
    array (
      'key' => 'formula.enabled',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '公式列只读',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'formula.math',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '仅四则运算',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'formula.text',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '仅拼接',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'formula.date',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '仅日期差',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'formula.logic',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '无 if/and/or',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'formula.crossDb',
      'default' => 0,
      'cap' => 'nwp_edit_database',
      'note' => '只能引用本行属性',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'relation' => 
  array (
    0 => 
    array (
      'key' => 'relation.enabled',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '单向引用，无反向',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'relation.backlinks',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '页面底部不显示"被提及"',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'relation.rollup',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '汇总列只读',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'relation.maxLinks',
      'default' => 50,
      'cap' => 'nwp_edit_database',
      'note' => '超限提示',
      'type' => 'int',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'relation.hierarchy',
      'default' => 1,
      'cap' => 'nwp_edit_database',
      'note' => '只显示一层',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'editor' => 
  array (
    0 => 
    array (
      'key' => 'editor.slashCommands',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '只能用插入器按钮',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'editor.pageLinkAutocomplete',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '手输完整 URL',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'editor.mentions',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无提及芯片',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'editor.customShortcuts',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '仅默认快捷键',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'editor.sidebar',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '面板隐藏，设置仍在',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'editor.documentPanel',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '设置移到侧边栏',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'editor.moreMenu',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '菜单项消失',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'editor.prePublish',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '直接发布，无检查清单',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'editor.postPublish',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无"查看/分享"快捷',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'editor.autosaveHint',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无"已保存"状态',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'editor.leaveGuard',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '直接离开，可能丢改动',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'editor.classicCompat',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '经典编辑器下不显示插件面板',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'nav' => 
  array (
    0 => 
    array (
      'key' => 'nav.sidebarTree',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '用默认后台菜单',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'nav.breadcrumb',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不显示',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'nav.globalSearch',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '仅搜文章标题',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'nav.pageSearch',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '用浏览器查找',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'nav.recent',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不记录',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'nav.favorites',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无收藏入口',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'nav.highlight',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '纯文本结果',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'nav.searchPermission',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '安全项：不可关闭',
      'type' => 'bool',
      'locked' => true,
    ),
    8 => 
    array (
      'key' => 'nav.pinyinSearch',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '拼音行停用（索引保留）',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'collab' => 
  array (
    0 => 
    array (
      'key' => 'collab.comments',
      'default' => 1,
      'cap' => 'moderate_comments',
      'note' => '页面评论关闭（H1）',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'collab.blockComments',
      'default' => 1,
      'cap' => 'moderate_comments',
      'note' => '只有页面级评论（H3）',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'collab.mentionNotify',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无邮件/站内通知',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'collab.resolve',
      'default' => 1,
      'cap' => 'moderate_comments',
      'note' => '只有平铺评论',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'collab.shareLink',
      'default' => 1,
      'cap' => 'nwp_share',
      'note' => '只能靠登录访问',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'collab.guestRead',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '访客无法访问',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'collab.guestComment',
      'default' => 0,
      'cap' => 'edit_posts',
      'note' => '访客只能读',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'collab.moderation',
      'default' => 1,
      'cap' => 'moderate_comments',
      'note' => '评论直接显示（不推荐）',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'collab.rateLimit',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '不限制（不推荐）',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'collab.inbox',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '无收件箱',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'collab.presence',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '不显示"谁正在编辑"',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'collab.liveRefresh',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '数据变更不提示刷新',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'template' => 
  array (
    0 => 
    array (
      'key' => 'template.pageLibrary',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '新建页面无模板可选',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'template.dbTemplate',
      'default' => 1,
      'cap' => 'nwp_manage_databases',
      'note' => '新建库从空白开始',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'template.button',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '只能手动复制',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'template.variables',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '模板原样插入',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'template.preview',
      'default' => 1,
      'cap' => 'edit_posts',
      'note' => '直接插入',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'template.portability',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '模板不能跨站迁移',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'ai' => 
  array (
    0 => 
    array (
      'key' => 'ai.enabled',
      'default' => 0,
      'cap' => 'nwp_use_ai',
      'note' => '所有 AI 入口消失，REST 404',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'ai.continue',
      'default' => 0,
      'cap' => 'nwp_use_ai',
      'note' => '入口隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'ai.summarize',
      'default' => 0,
      'cap' => 'nwp_use_ai',
      'note' => '入口隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'ai.translate',
      'default' => 0,
      'cap' => 'nwp_use_ai',
      'note' => '入口隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'ai.suggestTags',
      'default' => 0,
      'cap' => 'nwp_use_ai',
      'note' => '入口隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'ai.dbQuery',
      'default' => 0,
      'cap' => 'nwp_use_ai',
      'note' => '入口隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'ai.rewrite',
      'default' => 0,
      'cap' => 'nwp_use_ai',
      'note' => '入口隐藏',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'ai.rateLimit',
      'default' => 20,
      'cap' => 'manage_options',
      'note' => '次/小时，超限提示',
      'type' => 'int',
      'locked' => false,
    ),
  ),
  'io' => 
  array (
    0 => 
    array (
      'key' => 'io.importMarkdown',
      'default' => 1,
      'cap' => 'nwp_import',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'io.importCsv',
      'default' => 1,
      'cap' => 'nwp_import',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'io.importDocx',
      'default' => 1,
      'cap' => 'nwp_import',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'io.importXlsx',
      'default' => 1,
      'cap' => 'nwp_import',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'io.importHtml',
      'default' => 1,
      'cap' => 'nwp_import',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'io.importWxr',
      'default' => 1,
      'cap' => 'nwp_import',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'io.importNotion',
      'default' => 1,
      'cap' => 'nwp_import',
      'note' => 'Notion 导出 ZIP 入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'io.exportMarkdown',
      'default' => 1,
      'cap' => 'nwp_export',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    8 => 
    array (
      'key' => 'io.exportHtml',
      'default' => 1,
      'cap' => 'nwp_export',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    9 => 
    array (
      'key' => 'io.exportCsv',
      'default' => 1,
      'cap' => 'nwp_export',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    10 => 
    array (
      'key' => 'io.exportJson',
      'default' => 1,
      'cap' => 'nwp_export',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    11 => 
    array (
      'key' => 'io.exportPdf',
      'default' => 1,
      'cap' => 'nwp_export',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
    12 => 
    array (
      'key' => 'io.backup',
      'default' => 1,
      'cap' => 'nwp_export',
      'note' => '入口消失',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'api' => 
  array (
    0 => 
    array (
      'key' => 'api.enabled',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '所有 /notion-wp/v1 返回 404',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'api.read',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '只剩编辑器内部调用',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'api.write',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '只读',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'api.appPassword',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '只能用 Cookie 会话',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'api.webhook',
      'default' => 0,
      'cap' => 'manage_options',
      'note' => '不发送事件',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'api.ics',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '无订阅链接',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'api.shortcode',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '已有短代码显示原文',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'api.cli',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '命令不可用',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'perf' => 
  array (
    0 => 
    array (
      'key' => 'perf.viewCache',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '每次实时查询',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'perf.lazyLoad',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '全量加载',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'perf.commentsOnDemand',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '首屏全量拉取评论',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'perf.indexMaintain',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '查询变慢，不自动优化',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'perf.pageSize',
      'default' => 25,
      'cap' => 'manage_options',
      'note' => '列表分页大小',
      'type' => 'int',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'perf.healthCheck',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '无诊断入口',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
  'compat' => 
  array (
    0 => 
    array (
      'key' => 'compat.classicEditor',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '经典编辑器下区块显示为短代码',
      'type' => 'bool',
      'locked' => false,
    ),
    1 => 
    array (
      'key' => 'compat.seo',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '不输出插件自己的 meta',
      'type' => 'bool',
      'locked' => false,
    ),
    2 => 
    array (
      'key' => 'compat.multilingual',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '只按当前语言显示',
      'type' => 'bool',
      'locked' => false,
    ),
    3 => 
    array (
      'key' => 'compat.cache',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '需手动清缓存',
      'type' => 'bool',
      'locked' => false,
    ),
    4 => 
    array (
      'key' => 'compat.themeMode',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '用默认模板渲染',
      'type' => 'bool',
      'locked' => false,
    ),
    5 => 
    array (
      'key' => 'compat.debug',
      'default' => 0,
      'cap' => 'manage_options',
      'note' => '无详细日志',
      'type' => 'bool',
      'locked' => false,
    ),
    6 => 
    array (
      'key' => 'compat.uninstallCleanup',
      'default' => 0,
      'cap' => 'manage_options',
      'note' => '卸载保留全部数据',
      'type' => 'bool',
      'locked' => false,
    ),
    7 => 
    array (
      'key' => 'compat.migrationGuard',
      'default' => 1,
      'cap' => 'manage_options',
      'note' => '升级不备份，风险自负',
      'type' => 'bool',
      'locked' => false,
    ),
  ),
);
