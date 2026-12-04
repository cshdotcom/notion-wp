<?php
/**
 * 功能开关注册表（附录 H12~H19：全插件 200+ 功能开关）。
 *
 * 硬规则（H12）：没有任何功能是"默认开着、人人可用、关不掉"。
 * 每个功能必须登记四件事：开关 key、默认值、关闭后的降级行为、所需权限。
 *
 * 判定顺序（H13）：L3 权限 → L1 站点开关 → L2 内容开关。
 * 优先级：常量锁定 > 站点 option > 网络默认 > 注册表默认。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Feature_Registry {

        /**
         * 已解析开关值缓存（请求级）。
         *
         * @var array<string, bool|int>|null
         */
        protected static $cache = null;

        /**
         * 开关元数据缓存。
         *
         * @var array|null
         */
        protected static $meta_cache = null;

        /**
         * 全部开关定义（附录 H14 总表）。
         *
         * 结构：domain.key => { default, cap, note（关闭后降级） }。
         * 修改开关的行为只发生在 nwp_feature_enabled() 的调用方。
         *
         * @return array<string, array>
         */
        public static function defaults() {
                static $registry = null;
                if ( null !== $registry ) {
                        return $registry;
                }

                $registry = array(

                        /* ---- A 内容与页面 ---- */
                        'content.customPostTypes' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '类型不注册，已有内容进"孤立内容"列表可导出', 'notion-wp' ) ),
                        'content.pageHierarchy'   => array( 'default' => 1, 'cap' => 'edit_pages', 'note' => __( '退化为平铺列表，面包屑隐藏', 'notion-wp' ) ),
                        'content.pageIconCover'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不显示图标/封面区，已有值保留', 'notion-wp' ) ),
                        'content.pageWidth'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '统一默认宽度，设置面板隐藏', 'notion-wp' ) ),
                        'content.pageLock'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '锁定按钮消失，已锁页面保持只读', 'notion-wp' ) ),
                        'content.pageDuplicate'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '菜单项消失，REST 404', 'notion-wp' ) ),
                        'content.pageExport'      => array( 'default' => 1, 'cap' => 'nwp_export', 'note' => __( '导出入口消失', 'notion-wp' ) ),
                        'content.pageTemplates'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '模板选择器隐藏', 'notion-wp' ) ),
                        'content.shortId'         => array( 'default' => 0, 'cap' => 'manage_options', 'note' => __( '只用自增 ID', 'notion-wp' ) ),
                        'content.trash'           => array( 'default' => 1, 'cap' => 'delete_posts', 'note' => __( '删除即永久', 'notion-wp' ) ),
                        'content.revisions'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不写修订，历史面板隐藏', 'notion-wp' ) ),
                        'content.comments'        => array( 'default' => 1, 'cap' => 'moderate_comments', 'note' => __( '页面评论整体关闭', 'notion-wp' ) ),

                        /* ---- B 块系统 ---- */
                        'blocks.enabled'      => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '区块仍注册但不可插入，老内容正常渲染', 'notion-wp' ) ),
                        'blocks.dragDrop'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '只能用上下移动按钮', 'notion-wp' ) ),
                        'blocks.insertionLine' => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '落点提示简化为高亮', 'notion-wp' ) ),
                        'blocks.toolbarMenu'  => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '只保留删除与复制', 'notion-wp' ) ),
                        'blocks.multiSelect'  => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '单块操作', 'notion-wp' ) ),
                        'blocks.lock'         => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无锁定选项', 'notion-wp' ) ),
                        'blocks.visibility'   => array( 'default' => 0, 'cap' => 'edit_posts', 'note' => __( '属性面板隐藏', 'notion-wp' ) ),
                        'blocks.comments'     => array( 'default' => 1, 'cap' => 'moderate_comments', 'note' => __( '只有页面级评论', 'notion-wp' ) ),
                        'blocks.anchor'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无锚点输入框', 'notion-wp' ) ),
                        'blocks.variations'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '插入面板只显示基础样式', 'notion-wp' ) ),
                        'blocks.transform'    => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '转换菜单消失', 'notion-wp' ) ),
                        'blocks.copyPaste'    => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '仅支持文本粘贴', 'notion-wp' ) ),
                        'blocks.search'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '用浏览器原生查找', 'notion-wp' ) ),
                        'blocks.toc'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '目录块不可插入，已有目录静态化', 'notion-wp' ) ),

                        /* ---- C 插件区块（逐块独立） ---- */
                        'block.database'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不可新插入，已有正常渲染', 'notion-wp' ) ),
                        'block.pageLink'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.callout'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.toc'            => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.breadcrumb'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不渲染', 'notion-wp' ) ),
                        'block.templateButton' => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.todo'           => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '已有待办变只读文本', 'notion-wp' ) ),
                        'block.bookmark'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '已有书签变纯链接', 'notion-wp' ) ),
                        'block.whiteboard'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '已有白板渲染为静态 SVG', 'notion-wp' ) ),
                        'block.math'           => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '已有公式按源码显示', 'notion-wp' ) ),
                        'block.heading'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不可新插入，已有正常渲染', 'notion-wp' ) ),
                        'block.quote'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.code'           => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.divider'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.spacer'         => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.table'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.icon'           => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.hero'           => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.stats'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.faq'            => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.pricing'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.testimonial'    => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.steps'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '同上', 'notion-wp' ) ),
                        'block.toggle'         => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '已有折叠展开为普通段落', 'notion-wp' ) ),
                        'block.meetingNotes'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '会议记录块不可插入', 'notion-wp' ) ),
                        'block.changelog'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '更新日志块不可插入', 'notion-wp' ) ),
                        'block.roadmap'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '路线图块不可插入', 'notion-wp' ) ),
                        'block.decisionLog'    => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '决策记录块不可插入', 'notion-wp' ) ),
                        'block.teamRoster'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '团队名册块不可插入', 'notion-wp' ) ),
                        'block.okr'            => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( 'OKR 块不可插入', 'notion-wp' ) ),
                        'block.retrospective'  => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '复盘块不可插入', 'notion-wp' ) ),
                        'block.swot'           => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( 'SWOT 块不可插入', 'notion-wp' ) ),
                        'block.persona'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '用户画像块不可插入', 'notion-wp' ) ),
                        'block.userStory'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '用户故事块不可插入', 'notion-wp' ) ),
                        'block.bugReport'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '缺陷报告块不可插入', 'notion-wp' ) ),
                        'block.releaseChecklist'=> array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '发布检查块不可插入', 'notion-wp' ) ),
                        'block.onboarding'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '入职指引块不可插入', 'notion-wp' ) ),
                        'block.sop'            => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( 'SOP 块不可插入', 'notion-wp' ) ),
                        'block.glossary'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '术语表块不可插入', 'notion-wp' ) ),
                        'block.footnotes'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '脚注块不可插入', 'notion-wp' ) ),
                        'block.relatedPages'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '相关页面块不可插入', 'notion-wp' ) ),
                        'block.recentPosts'    => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '最近文章块不可插入', 'notion-wp' ) ),
                        'block.authorCard'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '作者卡片块不可插入', 'notion-wp' ) ),
                        'block.readingProgress'=> array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '阅读进度块不可插入', 'notion-wp' ) ),
                        'block.diagram'         => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '图表块不可插入', 'notion-wp' ) ),

                        /* ---- D 媒体与文件 ---- */
                        'media.image'          => array( 'default' => 1, 'cap' => 'upload_files', 'note' => __( '老图仍渲染', 'notion-wp' ) ),
                        'media.gallery'        => array( 'default' => 1, 'cap' => 'upload_files', 'note' => __( '图集退化为单图列表', 'notion-wp' ) ),
                        'media.file'           => array( 'default' => 1, 'cap' => 'upload_files', 'note' => __( '附件变下载链接', 'notion-wp' ) ),
                        'media.video'          => array( 'default' => 1, 'cap' => 'upload_files', 'note' => __( '同上', 'notion-wp' ) ),
                        'media.audio'          => array( 'default' => 1, 'cap' => 'upload_files', 'note' => __( '同上', 'notion-wp' ) ),
                        'media.downloadAuth'   => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '公开直链，任何人可下（有风险提示）', 'notion-wp' ) ),
                        'media.compress'       => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '原图直传', 'notion-wp' ) ),
                        'media.libraryPicker'  => array( 'default' => 1, 'cap' => 'upload_files', 'note' => __( '只能用 URL 输入', 'notion-wp' ) ),
                        /* D 域补齐：分片上传协议（规格第二部分，可单独开启关闭） */
                        'media.chunkedUpload'  => array( 'default' => 1, 'cap' => 'upload_files', 'note' => __( '大文件退回普通上传（受 php 上限限制）', 'notion-wp' ) ),
                        'media.dedup'          => array( 'default' => 0, 'cap' => 'manage_options', 'note' => __( '秒传索引停写；已有索引保留但不再命中', 'notion-wp' ) ),
                        'media.uploadQuota'    => array( 'default' => 0, 'cap' => 'manage_options', 'note' => __( '不限制空间用量，配额面板隐藏', 'notion-wp' ) ),
                        'media.uploadLogs'     => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '上传事件不再写入审计日志', 'notion-wp' ) ),
                        'media.directStorage'  => array( 'default' => 0, 'cap' => 'manage_options', 'note' => __( '对象存储直传需密钥下发，默认关闭（规格第三部分）', 'notion-wp' ) ),

                        /* ---- E 嵌入与书签 ---- */
                        'embed.oembed'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '只显示链接文本', 'notion-wp' ) ),
                        'embed.videoProviders' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '仅保留 YouTube/Vimeo', 'notion-wp' ) ),
                        'embed.bookmark'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '已有书签变纯链接', 'notion-wp' ) ),
                        'embed.thumbnail'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '用占位图', 'notion-wp' ) ),
                        'embed.fallback'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '失败显示空白', 'notion-wp' ) ),
                        'embed.sanitize'      => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '安全项：不可关闭', 'notion-wp' ), 'locked' => true ),
                        'embed.cache'         => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '每次实时抓取', 'notion-wp' ) ),
                        'embed.blocklist'     => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '黑名单不生效', 'notion-wp' ) ),

                        /* ---- F 高级结构块（核心块域） ---- */
                        'block.columns'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '分栏按上下堆叠', 'notion-wp' ) ),
                        'block.synced'    => array( 'default' => 0, 'cap' => 'edit_posts', 'note' => __( '同步块转为普通副本', 'notion-wp' ) ),
                        'block.progress'  => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '数字属性进度条样式隐藏', 'notion-wp' ) ),
                        'block.badge'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '选项变纯文本', 'notion-wp' ) ),
                        'block.timeline'  => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '时间轴视图受 view.timeline 控制', 'notion-wp' ) ),
                        'block.cardGrid'  => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '画廊视图受 view.gallery 控制', 'notion-wp' ) ),
                        'block.pageEmbed' => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '数据库块显示链接文本', 'notion-wp' ) ),

                        /* ---- G 数据库 ---- */
                        'db.create'      => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '新建入口消失，已有库只读', 'notion-wp' ) ),
                        'db.rowAsPage'   => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '行无正文，只有属性', 'notion-wp' ) ),
                        'db.templates'   => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '新建行不带预填', 'notion-wp' ) ),
                        'db.subItems'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '扁平化，父子字段隐藏', 'notion-wp' ) ),
                        'db.inlineEdit'  => array( 'default' => 1, 'cap' => 'nwp_edit_entry', 'note' => __( '只能进详情页改', 'notion-wp' ) ),
                        'db.bulkOps'     => array( 'default' => 1, 'cap' => 'nwp_edit_entry', 'note' => __( '无多选批量改', 'notion-wp' ) ),
                        'db.uniqueId'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '无自增编号', 'notion-wp' ) ),
                        'db.lockSchema'  => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '任何人可改结构', 'notion-wp' ) ),
                        'db.duplicate'   => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '无复制入口', 'notion-wp' ) ),
                        'db.archive'     => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '只能删除', 'notion-wp' ) ),
                        'db.deleteGuard' => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '删除不确认', 'notion-wp' ) ),
                        'db.maxRows'     => array( 'default' => 5000, 'cap' => 'manage_options', 'note' => __( '超限提示，不写入', 'notion-wp' ), 'type' => 'int' ),

                        /* ---- H 视图（逐视图独立） ---- */
                        'view.table'     => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '基础视图不建议关', 'notion-wp' ) ),
                        'view.board'     => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '已有看板回退表格', 'notion-wp' ) ),
                        'view.list'      => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '回退表格', 'notion-wp' ) ),
                        'view.calendar'  => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '回退表格，日期字段仍在', 'notion-wp' ) ),
                        'view.timeline'  => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '回退表格', 'notion-wp' ) ),
                        'view.gallery'   => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '回退表格', 'notion-wp' ) ),
                        'view.form'      => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '表单链接失效，提交 404', 'notion-wp' ) ),
                        'view.chart'     => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '回退表格', 'notion-wp' ) ),
                        'view.map'       => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '回退表格，位置字段仍在', 'notion-wp' ) ),
                        'view.switcher'  => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '固定单一视图', 'notion-wp' ) ),
                        'view.perRole'   => array( 'default' => 0, 'cap' => 'nwp_manage_databases', 'note' => __( '所有视图对有权者可见', 'notion-wp' ) ),
                        'view.dashboard' => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '仪表盘视图回退表格', 'notion-wp' ) ),
                        'view.gantt'    => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '甘特图回退表格', 'notion-wp' ) ),

                        /* ---- I 属性类型（逐类型独立） ---- */
                        'prop.text'      => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '已有值只读', 'notion-wp' ) ),
                        'prop.number'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.select'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.multiSelect' => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.status'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '退化为单选', 'notion-wp' ) ),
                        'prop.date'      => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '已有值只读', 'notion-wp' ) ),
                        'prop.people'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.files'     => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.checkbox'  => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.url'       => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.email'     => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.phone'     => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '同上', 'notion-wp' ) ),
                        'prop.location'  => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '地点字段只读', 'notion-wp' ) ),
                        'prop.button'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '按钮不渲染', 'notion-wp' ) ),
                        'prop.formula'   => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '计算列变只读文本', 'notion-wp' ) ),
                        'prop.relation'  => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '关联列只读', 'notion-wp' ) ),
                        'prop.rollup'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '汇总列只读', 'notion-wp' ) ),
                        'prop.system'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '系统列隐藏', 'notion-wp' ) ),

                        /* ---- J 筛选排序分组计算 ---- */
                        'data.filter'          => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '显示全量数据', 'notion-wp' ) ),
                        'data.sort'            => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '按创建时间固定排序', 'notion-wp' ) ),
                        'data.group'           => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '平铺', 'notion-wp' ) ),
                        'data.calc'            => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '不显示底部统计', 'notion-wp' ) ),
                        'data.conditional'     => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '统一配色', 'notion-wp' ) ),
                        'data.quickFilter'     => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '只能进筛选面板', 'notion-wp' ) ),
                        'data.saveFilterAsView' => array( 'default' => 1, 'cap' => 'nwp_manage_views', 'note' => __( '刷新即丢失筛选', 'notion-wp' ) ),
                        'data.searchRows'      => array( 'default' => 1, 'cap' => 'nwp_view_database', 'note' => __( '无行搜索', 'notion-wp' ) ),

                        /* ---- K 公式系统 ---- */
                        'formula.enabled' => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '公式列只读', 'notion-wp' ) ),
                        'formula.math'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '仅四则运算', 'notion-wp' ) ),
                        'formula.text'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '仅拼接', 'notion-wp' ) ),
                        'formula.date'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '仅日期差', 'notion-wp' ) ),
                        'formula.logic'   => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '无 if/and/or', 'notion-wp' ) ),
                        'formula.crossDb' => array( 'default' => 0, 'cap' => 'nwp_edit_database', 'note' => __( '只能引用本行属性', 'notion-wp' ) ),

                        /* ---- L 关联汇总层级 ---- */
                        'relation.enabled'   => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '单向引用，无反向', 'notion-wp' ) ),
                        'relation.backlinks' => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '页面底部不显示"被提及"', 'notion-wp' ) ),
                        'relation.rollup'    => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '汇总列只读', 'notion-wp' ) ),
                        'relation.maxLinks'  => array( 'default' => 50, 'cap' => 'nwp_edit_database', 'note' => __( '超限提示', 'notion-wp' ), 'type' => 'int' ),
                        'relation.hierarchy' => array( 'default' => 1, 'cap' => 'nwp_edit_database', 'note' => __( '只显示一层', 'notion-wp' ) ),

                        /* ---- M 编辑器 ---- */
                        'editor.slashCommands'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '只能用插入器按钮', 'notion-wp' ) ),
                        'editor.pageLinkAutocomplete' => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '手输完整 URL', 'notion-wp' ) ),
                        'editor.mentions'            => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无提及芯片', 'notion-wp' ) ),
                        'editor.customShortcuts'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '仅默认快捷键', 'notion-wp' ) ),
                        'editor.sidebar'             => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '面板隐藏，设置仍在', 'notion-wp' ) ),
                        'editor.documentPanel'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '设置移到侧边栏', 'notion-wp' ) ),
                        'editor.moreMenu'            => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '菜单项消失', 'notion-wp' ) ),
                        'editor.prePublish'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '直接发布，无检查清单', 'notion-wp' ) ),
                        'editor.postPublish'         => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无"查看/分享"快捷', 'notion-wp' ) ),
                        'editor.autosaveHint'        => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无"已保存"状态', 'notion-wp' ) ),
                        'editor.leaveGuard'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '直接离开，可能丢改动', 'notion-wp' ) ),
                        'editor.classicCompat'       => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '经典编辑器下不显示插件面板', 'notion-wp' ) ),

                        /* ---- N 导航与搜索 ---- */
                        'nav.sidebarTree'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '用默认后台菜单', 'notion-wp' ) ),
                        'nav.breadcrumb'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不显示', 'notion-wp' ) ),
                        'nav.globalSearch'    => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '仅搜文章标题', 'notion-wp' ) ),
                        'nav.pageSearch'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '用浏览器查找', 'notion-wp' ) ),
                        'nav.recent'          => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不记录', 'notion-wp' ) ),
                        'nav.favorites'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无收藏入口', 'notion-wp' ) ),
                        'nav.highlight'       => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '纯文本结果', 'notion-wp' ) ),
                        'nav.searchPermission' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '安全项：不可关闭', 'notion-wp' ), 'locked' => true ),
                        'nav.pinyinSearch'    => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '拼音行停用（索引保留）', 'notion-wp' ) ),

                        /* ---- O 协作与权限 ---- */
                        'collab.comments'      => array( 'default' => 1, 'cap' => 'moderate_comments', 'note' => __( '页面评论关闭（H1）', 'notion-wp' ) ),
                        'collab.blockComments' => array( 'default' => 1, 'cap' => 'moderate_comments', 'note' => __( '只有页面级评论（H3）', 'notion-wp' ) ),
                        'collab.mentionNotify' => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无邮件/站内通知', 'notion-wp' ) ),
                        'collab.resolve'       => array( 'default' => 1, 'cap' => 'moderate_comments', 'note' => __( '只有平铺评论', 'notion-wp' ) ),
                        'collab.shareLink'     => array( 'default' => 1, 'cap' => 'nwp_share', 'note' => __( '只能靠登录访问', 'notion-wp' ) ),
                        'collab.guestRead'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '访客无法访问', 'notion-wp' ) ),
                        'collab.guestComment'  => array( 'default' => 0, 'cap' => 'edit_posts', 'note' => __( '访客只能读', 'notion-wp' ) ),
                        'collab.moderation'    => array( 'default' => 1, 'cap' => 'moderate_comments', 'note' => __( '评论直接显示（不推荐）', 'notion-wp' ) ),
                        'collab.rateLimit'     => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '不限制（不推荐）', 'notion-wp' ) ),
                        'collab.inbox'         => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '无收件箱', 'notion-wp' ) ),
                        'collab.presence'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '不显示"谁正在编辑"', 'notion-wp' ) ),
                        'collab.liveRefresh'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '数据变更不提示刷新', 'notion-wp' ) ),

                        /* ---- P 模板与复用 ---- */
                        'template.pageLibrary' => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '新建页面无模板可选', 'notion-wp' ) ),
                        'template.dbTemplate'  => array( 'default' => 1, 'cap' => 'nwp_manage_databases', 'note' => __( '新建库从空白开始', 'notion-wp' ) ),
                        'template.button'      => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '只能手动复制', 'notion-wp' ) ),
                        'template.variables'   => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '模板原样插入', 'notion-wp' ) ),
                        'template.preview'     => array( 'default' => 1, 'cap' => 'edit_posts', 'note' => __( '直接插入', 'notion-wp' ) ),
                        'template.portability' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '模板不能跨站迁移', 'notion-wp' ) ),

                        /* ---- Q AI ---- */
                        'ai.enabled'     => array( 'default' => 0, 'cap' => 'nwp_use_ai', 'note' => __( '所有 AI 入口消失，REST 404', 'notion-wp' ) ),
                        'ai.continue'    => array( 'default' => 0, 'cap' => 'nwp_use_ai', 'note' => __( '入口隐藏', 'notion-wp' ) ),
                        'ai.summarize'   => array( 'default' => 0, 'cap' => 'nwp_use_ai', 'note' => __( '入口隐藏', 'notion-wp' ) ),
                        'ai.translate'   => array( 'default' => 0, 'cap' => 'nwp_use_ai', 'note' => __( '入口隐藏', 'notion-wp' ) ),
                        'ai.suggestTags' => array( 'default' => 0, 'cap' => 'nwp_use_ai', 'note' => __( '入口隐藏', 'notion-wp' ) ),
                        'ai.dbQuery'     => array( 'default' => 0, 'cap' => 'nwp_use_ai', 'note' => __( '入口隐藏', 'notion-wp' ) ),
                        'ai.rewrite'     => array( 'default' => 0, 'cap' => 'nwp_use_ai', 'note' => __( '入口隐藏', 'notion-wp' ) ),
                        'ai.rateLimit'   => array( 'default' => 20, 'cap' => 'manage_options', 'note' => __( '次/小时，超限提示', 'notion-wp' ), 'type' => 'int' ),

                        /* ---- R 导入与导出（"所有格式"路由） ---- */
                        'io.importMarkdown' => array( 'default' => 1, 'cap' => 'nwp_import', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.importCsv'      => array( 'default' => 1, 'cap' => 'nwp_import', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.importDocx'     => array( 'default' => 1, 'cap' => 'nwp_import', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.importXlsx'     => array( 'default' => 1, 'cap' => 'nwp_import', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.importHtml'     => array( 'default' => 1, 'cap' => 'nwp_import', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.importWxr'      => array( 'default' => 1, 'cap' => 'nwp_import', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.importNotion'   => array( 'default' => 1, 'cap' => 'nwp_import', 'note' => __( 'Notion 导出 ZIP 入口消失', 'notion-wp' ) ),
                        'io.exportMarkdown' => array( 'default' => 1, 'cap' => 'nwp_export', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.exportHtml'     => array( 'default' => 1, 'cap' => 'nwp_export', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.exportCsv'      => array( 'default' => 1, 'cap' => 'nwp_export', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.exportJson'     => array( 'default' => 1, 'cap' => 'nwp_export', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.exportPdf'      => array( 'default' => 1, 'cap' => 'nwp_export', 'note' => __( '入口消失', 'notion-wp' ) ),
                        'io.backup'         => array( 'default' => 1, 'cap' => 'nwp_export', 'note' => __( '入口消失', 'notion-wp' ) ),

                        /* ---- S REST 与集成 ---- */
                        'api.enabled'     => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '所有 /notion-wp/v1 返回 404', 'notion-wp' ) ),
                        'api.read'        => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '只剩编辑器内部调用', 'notion-wp' ) ),
                        'api.write'       => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '只读', 'notion-wp' ) ),
                        'api.appPassword' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '只能用 Cookie 会话', 'notion-wp' ) ),
                        'api.webhook'     => array( 'default' => 0, 'cap' => 'manage_options', 'note' => __( '不发送事件', 'notion-wp' ) ),
                        'api.ics'         => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '无订阅链接', 'notion-wp' ) ),
                        'api.shortcode'   => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '已有短代码显示原文', 'notion-wp' ) ),
                        'api.cli'         => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '命令不可用', 'notion-wp' ) ),

                        /* ---- T 性能与运维 ---- */
                        'perf.viewCache'        => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '每次实时查询', 'notion-wp' ) ),
                        'perf.lazyLoad'         => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '全量加载', 'notion-wp' ) ),
                        'perf.commentsOnDemand' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '首屏全量拉取评论', 'notion-wp' ) ),
                        'perf.indexMaintain'    => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '查询变慢，不自动优化', 'notion-wp' ) ),
                        'perf.pageSize'         => array( 'default' => 25, 'cap' => 'manage_options', 'note' => __( '列表分页大小', 'notion-wp' ), 'type' => 'int' ),
                        'perf.healthCheck'      => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '无诊断入口', 'notion-wp' ) ),

                        /* ---- U 生态兼容 ---- */
                        'compat.classicEditor' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '经典编辑器下区块显示为短代码', 'notion-wp' ) ),
                        'compat.seo'           => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '不输出插件自己的 meta', 'notion-wp' ) ),
                        'compat.multilingual'  => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '只按当前语言显示', 'notion-wp' ) ),
                        'compat.cache'         => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '需手动清缓存', 'notion-wp' ) ),
                        'compat.themeMode'     => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '用默认模板渲染', 'notion-wp' ) ),
                        'compat.debug'         => array( 'default' => 0, 'cap' => 'manage_options', 'note' => __( '无详细日志', 'notion-wp' ) ),
                        'compat.uninstallCleanup' => array( 'default' => 0, 'cap' => 'manage_options', 'note' => __( '卸载保留全部数据', 'notion-wp' ) ),
                        'compat.migrationGuard' => array( 'default' => 1, 'cap' => 'manage_options', 'note' => __( '升级不备份，风险自负', 'notion-wp' ) ),
                );

                /**
                 * 追加/覆盖开关定义（H15：注册表唯一来源，扩展仍走这里）。
                 *
                 * @param array $registry 开关定义表。
                 */
                $registry = apply_filters( 'nwp_feature_registry', $registry );

                return $registry;
        }

        /**
         * 域分组（管理页展示用）。
         *
         * @return array<string, string[]>
         */
        public static function domains() {
                $map = array();
                foreach ( array_keys( self::defaults() ) as $key ) {
                        $domain = substr( $key, 0, strpos( $key, '.' ) );
                        if ( ! isset( $map[ $domain ] ) ) {
                                $map[ $domain ] = array();
                        }
                        $map[ $domain ][] = $key;
                }
                return $map;
        }

        /**
         * 读取某开关的当前值（含缓存与优先级链）。
         *
         * 优先级：常量锁定（NWP_DISABLE_* / NWP_FEATURE_OVERRIDE）> 站点 option
         * > 网络默认（多站点）> 注册表默认。
         *
         * @param string $key 开关 key。
         * @return bool|int
         */
        public static function get( $key ) {
                $defaults = self::defaults();

                if ( ! isset( $defaults[ $key ] ) ) {
                        // H19：未注册 key 在 WP_DEBUG 下告警，防拼错导致"永远开/永远关"。
                        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                                trigger_error( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_trigger_error
                                        esc_html( sprintf( 'Notion WP: unknown feature key "%s".', $key ) ),
                                        E_USER_WARNING
                                );
                        }
                        return false;
                }

                if ( null === self::$cache ) {
                        self::$cache = self::load_overrides();
                }

                $meta = $defaults[ $key ];
                $type = isset( $meta['type'] ) && 'int' === $meta['type'] ? 'int' : 'bool';

                // 常量锁定优先级最高（托管环境强制关闭）。
                $const_key = 'NWP_FEATURE_' . strtoupper( preg_replace( '/[^A-Za-z0-9]+/', '_', $key ) );
                if ( defined( $const_key ) ) {
                        $value = constant( $const_key );
                        return 'int' === $type ? (int) $value : (bool) $value;
                }

                if ( array_key_exists( $key, self::$cache ) ) {
                        $value = self::$cache[ $key ];
                        return 'int' === $type ? (int) $value : (bool) $value;
                }

                return $meta['default'];
        }

        /**
         * 布尔开关便捷判断（最常用入口，nwp_feature_enabled() 的实现）。
         *
         * @param string $key 开关 key。
         * @return bool
         */
        public static function enabled( $key ) {
                return (bool) self::get( $key );
        }

        /**
         * 带权限判断的组合入口（H13：L3 权限 → L1 开关）。
         *
         * @param string $key 开关 key。
         * @param int    $user_id 可选用户（0 = 当前）。
         * @return bool 有权限且开关开启。
         */
        public static function can_use( $key, $user_id = 0 ) {
                $defaults = self::defaults();
                if ( ! isset( $defaults[ $key ] ) ) {
                        return false;
                }
                $user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
                $cap = $defaults[ $key ]['cap'];
                if ( $user && ! $user->has_cap( $cap ) ) {
                        return false;
                }
                return self::enabled( $key );
        }

        /**
         * 站点 + 网络覆盖（H15 两级存储）。
         *
         * @return array
         */
        protected static function load_overrides() {
                $defaults = self::defaults();
                $values   = array();

                // 网络默认（多站点）。
                if ( is_multisite() ) {
                        $network = get_site_option( 'nwp_features_network' );
                        if ( is_array( $network ) ) {
                                foreach ( $network as $key => $value ) {
                                        if ( isset( $defaults[ $key ] ) ) {
                                                $values[ $key ] = $value;
                                        }
                                }
                        }
                }

                // 站点覆盖（用户已改的值不被默认覆盖，H20 C-F9）。
                $site = get_option( 'nwp_features', array() );
                if ( is_array( $site ) ) {
                        foreach ( $site as $key => $value ) {
                                if ( isset( $defaults[ $key ] ) ) {
                                        $values[ $key ] = $value;
                                }
                        }
                }

                return $values;
        }

        /**
         * 写入开关（站点级）。同时清缓存 + 审计（H16.7 / H18）。
         *
         * @param string $key     开关。
         * @param mixed  $value   值。
         * @param int    $user_id 操作者。
         * @return bool|WP_Error
         */
        public static function set( $key, $value, $user_id = 0 ) {
                $defaults = self::defaults();
                if ( ! isset( $defaults[ $key ] ) ) {
                        return new WP_Error( 'nwp_unknown_feature', __( '未知的功能开关。', 'notion-wp' ), array( 'status' => 400 ) );
                }
                $meta = $defaults[ $key ];
                if ( ! empty( $meta['locked'] ) ) {
                        return new WP_Error( 'nwp_feature_locked', __( '安全项开关不可修改。', 'notion-wp' ), array( 'status' => 403 ) );
                }
                $user_id = $user_id ? (int) $user_id : get_current_user_id();
                if ( ! user_can( $user_id, $meta['cap'] ) ) {
                        return new WP_Error( 'nwp_forbidden', __( '你没有权限修改这个开关。', 'notion-wp' ), array( 'status' => 403 ) );
                }

                $type = isset( $meta['type'] ) && 'int' === $meta['type'] ? 'int' : 'bool';
                $value = 'int' === $type ? (int) $value : ( $value ? 1 : 0 );

                $site = get_option( 'nwp_features', array() );
                $old  = self::get( $key );
                $site[ $key ] = $value;
                $updated = update_option( 'nwp_features', $site, false );

                // 修改记录（H18：最后修改人/时间可回溯）。
                $log = get_option( 'nwp_features_log', array() );
                $log[ $key ] = array(
                        'by'   => $user_id,
                        'at'   => time(),
                        'from' => $old,
                        'to'   => $value,
                );
                update_option( 'nwp_features_log', $log, false );

                self::$cache = null; // 立即生效。

                /**
                 * 开关变更后（审计挂点）。
                 *
                 * @param string $key 开关。
                 * @param mixed  $old 旧值。
                 * @param mixed  $new 新值。
                 * @param int    $user_id 操作者。
                 */
                do_action( 'nwp_feature_changed', $key, $old, $value, $user_id );

                return $updated ? true : true; // 值相同时 update_option 返回 false，不算错误。
        }

        /**
         * 恢复某域默认（H18："恢复默认"需二次确认在 UI 层做）。
         *
         * @param string $domain 域（如 "view"、"ai"）。
         * @param int    $user_id 操作者。
         * @return int 恢复数量。
         */
        public static function reset_domain( $domain, $user_id = 0 ) {
                $domain = sanitize_key( $domain );
                $site = get_option( 'nwp_features', array() );
                $reset = 0;
                foreach ( array_keys( self::defaults() ) as $key ) {
                        if ( 0 === strpos( $key, $domain . '.' ) && array_key_exists( $key, $site ) ) {
                                unset( $site[ $key ] );
                                ++$reset;
                        }
                }
                update_option( 'nwp_features', $site, false );
                self::$cache = null;
                if ( $reset ) {
                        /**
                         * 域重置后。
                         *
                         * @param string $domain 域。
                         * @param int    $reset 数量。
                         * @param int    $user_id 操作者。
                         */
                        do_action( 'nwp_features_reset', $domain, $reset, $user_id ? (int) $user_id : get_current_user_id() );
                }
                return $reset;
        }

        /**
         * 给前端（编辑器/设置页）的完整状态。
         *
         * @return array
         */
        public static function export() {
                $out = array();
                $log = get_option( 'nwp_features_log', array() );
                foreach ( self::defaults() as $key => $meta ) {
                        $out[ $key ] = array(
                                'value'   => self::get( $key ),
                                'default' => $meta['default'],
                                'cap'     => $meta['cap'],
                                'note'    => $meta['note'],
                                'locked'  => ! empty( $meta['locked'] ),
                                'type'    => isset( $meta['type'] ) ? $meta['type'] : 'bool',
                                'changed' => isset( $log[ $key ] ) ? $log[ $key ] : null,
                        );
                }
                return $out;
        }
}

/**
 * 全局便捷函数（H15：读取统一入口）。
 *
 * @param string $key 开关 key。
 * @return bool
 */
function nwp_feature_enabled( $key ) {
        return Notion_WP_Feature_Registry::enabled( $key );
}
