<?php
/**
 * 扩展区块目录（2.0 新增 30 个 Notion 风格区块）。
 *
 * 目录同时驱动：
 * - PHP register_block_type（属性、supports、render_callback）
 * - 编辑器 JS 的 InspectorControls（fields 元数据）
 * - 功能开关（feature key）与降级行为
 *
 * 字段类型：text / textarea / number / toggle / select / color / url / image / rich。
 * inner = true 的区块用 InnerBlocks；其余用 ServerSideRender 预览。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

/**
 * 返回扩展区块目录。
 *
 * @return array<string, array>
 */
function nwp_block_catalog() {
	$catalog = array(

		'heading'              => array(
			'title'       => __( 'Notion 标题', 'notion-wp' ),
			'description' => __( '带图标与锚点的标题，自动进入目录。', 'notion-wp' ),
			'icon'        => 'heading',
			'keywords'    => array( '标题', 'heading', 'h2' ),
			'feature'     => 'block.heading',
			'render'      => 'heading',
			'rich'        => 'text',
			'attributes'  => array(
				'text'   => array( 'type' => 'string', 'default' => '' ),
				'level'  => array( 'type' => 'number', 'default' => 2 ),
				'icon'   => array( 'type' => 'string', 'default' => '' ),
				'anchor' => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'level', 'label' => __( '层级', 'notion-wp' ), 'type' => 'select', 'options' => array( 2, 3, 4, 5, 6 ) ),
				array( 'key' => 'icon', 'label' => __( '图标（emoji）', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'anchor', 'label' => __( '锚点 ID（可选）', 'notion-wp' ), 'type' => 'text' ),
			),
		),

		'toggle'              => array(
			'title'       => __( '折叠块', 'notion-wp' ),
			'description' => __( '可展开/收起的内容块。', 'notion-wp' ),
			'icon'        => 'arrow-down-alt2',
			'keywords'    => array( '折叠', 'toggle', 'details' ),
			'feature'     => 'block.toggle',
			'render'      => 'toggle',
			'inner'       => true,
			'attributes'  => array(
				'summary'    => array( 'type' => 'string', 'default' => '' ),
				'open'       => array( 'type' => 'boolean', 'default' => false ),
				'tone'       => array( 'type' => 'string', 'default' => 'neutral' ),
			),
			'fields'      => array(
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'neutral', 'blue', 'green', 'yellow', 'red', 'purple' ) ),
				array( 'key' => 'open', 'label' => __( '默认展开', 'notion-wp' ), 'type' => 'toggle' ),
			),
			'template'    => array( array( 'core/paragraph', array( 'placeholder' => __( '折叠内容…', 'notion-wp' ) ) ) ),
		),

		'quote'                => array(
			'title'       => __( '引用块', 'notion-wp' ),
			'description' => __( '带出处与色调的引用。', 'notion-wp' ),
			'icon'        => 'format-quote',
			'keywords'    => array( '引用', 'quote', '名言' ),
			'feature'     => 'block.quote',
			'render'      => 'quote',
			'rich'        => 'text',
			'attributes'  => array(
				'text' => array( 'type' => 'string', 'default' => '' ),
				'cite' => array( 'type' => 'string', 'default' => '' ),
				'tone' => array( 'type' => 'string', 'default' => 'gray' ),
			),
			'fields'      => array(
				array( 'key' => 'cite', 'label' => __( '出处', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'gray', 'blue', 'green', 'yellow', 'red', 'purple' ) ),
			),
		),

		'code'                 => array(
			'title'       => __( '代码块', 'notion-wp' ),
			'description' => __( '带语言标识与行号的代码。', 'notion-wp' ),
			'icon'        => 'media-code',
			'keywords'    => array( '代码', 'code', 'pre' ),
			'feature'     => 'block.code',
			'render'      => 'code',
			'attributes'  => array(
				'code'       => array( 'type' => 'string', 'default' => '' ),
				'language'   => array( 'type' => 'string', 'default' => 'text' ),
				'showLines'  => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array(
				array( 'key' => 'language', 'label' => __( '语言', 'notion-wp' ), 'type' => 'select', 'options' => array( 'text', 'javascript', 'php', 'python', 'html', 'css', 'sql', 'bash', 'json', 'markdown' ) ),
				array( 'key' => 'showLines', 'label' => __( '显示行号', 'notion-wp' ), 'type' => 'toggle' ),
			),
		),

		'divider'              => array(
			'title'       => __( '分割线', 'notion-wp' ),
			'description' => __( '多种样式的分割线。', 'notion-wp' ),
			'icon'        => 'minus',
			'keywords'    => array( '分割', 'divider', 'hr' ),
			'feature'     => 'block.divider',
			'render'      => 'divider',
			'attributes'  => array(
				'style' => array( 'type' => 'string', 'default' => 'solid' ),
				'width' => array( 'type' => 'number', 'default' => 100 ),
				'tone'  => array( 'type' => 'string', 'default' => 'gray' ),
			),
			'fields'      => array(
				array( 'key' => 'style', 'label' => __( '样式', 'notion-wp' ), 'type' => 'select', 'options' => array( 'solid', 'dashed', 'dotted', 'double' ) ),
				array( 'key' => 'width', 'label' => __( '宽度（%）', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'gray', 'blue', 'green', 'yellow', 'red', 'purple' ) ),
			),
		),

		'spacer'               => array(
			'title'       => __( '留白', 'notion-wp' ),
			'description' => __( '可调高度的垂直留白。', 'notion-wp' ),
			'icon'        => 'image-flip-vertical',
			'keywords'    => array( '留白', 'spacer', '间距' ),
			'feature'     => 'block.spacer',
			'render'      => 'spacer',
			'attributes'  => array( 'height' => array( 'type' => 'number', 'default' => 40 ) ),
			'fields'      => array( array( 'key' => 'height', 'label' => __( '高度（px）', 'notion-wp' ), 'type' => 'number' ) ),
		),

		'table'                => array(
			'title'       => __( '静态表格', 'notion-wp' ),
			'description' => __( '简单表格（每行用换行分隔，单元格用竖线）。', 'notion-wp' ),
			'icon'        => 'table',
			'keywords'    => array( '表格', 'table' ),
			'feature'     => 'block.table',
			'render'      => 'table',
			'attributes'  => array(
				'head'       => array( 'type' => 'string', 'default' => '' ),
				'body'       => array( 'type' => 'string', 'default' => '' ),
				'hasHeader'  => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array(
				array( 'key' => 'head', 'label' => __( '表头（每行用竖线分隔）', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'body', 'label' => __( '内容（每行一条，单元格用竖线）', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'hasHeader', 'label' => __( '首行为表头', 'notion-wp' ), 'type' => 'toggle' ),
			),
		),

		'columns'              => array(
			'title'       => __( '分栏', 'notion-wp' ),
			'description' => __( '2~3 栏布局，移动端自动堆叠。', 'notion-wp' ),
			'icon'        => 'columns',
			'keywords'    => array( '分栏', 'columns', '布局' ),
			'feature'     => 'block.columns',
			'render'      => 'columns',
			'inner'       => true,
			'attributes'  => array(
				'count'        => array( 'type' => 'number', 'default' => 2 ),
				'gap'          => array( 'type' => 'number', 'default' => 24 ),
				'stackOnMobile'=> array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array(
				array( 'key' => 'count', 'label' => __( '栏数', 'notion-wp' ), 'type' => 'select', 'options' => array( 2, 3 ) ),
				array( 'key' => 'gap', 'label' => __( '间距（px）', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'stackOnMobile', 'label' => __( '移动端堆叠', 'notion-wp' ), 'type' => 'toggle' ),
			),
			'template'    => array( array( 'core/paragraph' ), array( 'core/paragraph' ) ),
		),

		'button'               => array(
			'title'       => __( '按钮', 'notion-wp' ),
			'description' => __( '带色调、尺寸与圆角的按钮。', 'notion-wp' ),
			'icon'        => 'button',
			'keywords'    => array( '按钮', 'button', 'cta' ),
			'feature'     => 'block.button',
			'render'      => 'button',
			'attributes'  => array(
				'label'        => array( 'type' => 'string', 'default' => __( '点击这里', 'notion-wp' ) ),
				'url'          => array( 'type' => 'string', 'default' => '' ),
				'target'       => array( 'type' => 'string', 'default' => '_self' ),
				'tone'         => array( 'type' => 'string', 'default' => 'blue' ),
				'size'         => array( 'type' => 'string', 'default' => 'medium' ),
				'borderRadius' => array( 'type' => 'number', 'default' => 8 ),
			),
			'fields'      => array(
				array( 'key' => 'url', 'label' => __( '链接', 'notion-wp' ), 'type' => 'url' ),
				array( 'key' => 'target', 'label' => __( '打开方式', 'notion-wp' ), 'type' => 'select', 'options' => array( '_self', '_blank' ) ),
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'blue', 'green', 'red', 'purple', 'gray', 'black' ) ),
				array( 'key' => 'size', 'label' => __( '尺寸', 'notion-wp' ), 'type' => 'select', 'options' => array( 'small', 'medium', 'large' ) ),
				array( 'key' => 'borderRadius', 'label' => __( '圆角（px）', 'notion-wp' ), 'type' => 'number' ),
			),
		),

		'image'                => array(
			'title'       => __( '图片（Notion）', 'notion-wp' ),
			'description' => __( '带说明、链接与宽度控制的图片。', 'notion-wp' ),
			'icon'        => 'format-image',
			'keywords'    => array( '图片', 'image' ),
			'feature'     => 'media.image',
			'render'      => 'image',
			'attributes'  => array(
				'url'     => array( 'type' => 'string', 'default' => '' ),
				'alt'     => array( 'type' => 'string', 'default' => '' ),
				'caption' => array( 'type' => 'string', 'default' => '' ),
				'link'    => array( 'type' => 'string', 'default' => '' ),
				'width'   => array( 'type' => 'number', 'default' => 0 ),
			),
			'fields'      => array(
				array( 'key' => 'url', 'label' => __( '图片地址', 'notion-wp' ), 'type' => 'image' ),
				array( 'key' => 'alt', 'label' => __( '替代文本', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'caption', 'label' => __( '说明', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'link', 'label' => __( '点击链接', 'notion-wp' ), 'type' => 'url' ),
				array( 'key' => 'width', 'label' => __( '宽度（px，0 = 自适应）', 'notion-wp' ), 'type' => 'number' ),
			),
		),

		'gallery'              => array(
			'title'       => __( '图集', 'notion-wp' ),
			'description' => __( '多图网格，支持说明与列数。', 'notion-wp' ),
			'icon'        => 'format-gallery',
			'keywords'    => array( '图集', 'gallery', '相册' ),
			'feature'     => 'media.gallery',
			'render'      => 'gallery',
			'attributes'  => array(
				'images'  => array( 'type' => 'string', 'default' => '[]' ),
				'columns' => array( 'type' => 'number', 'default' => 3 ),
			),
			'fields'      => array(
				array( 'key' => 'images', 'label' => __( '图片列表（每行：地址 | 说明）', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'columns', 'label' => __( '列数', 'notion-wp' ), 'type' => 'select', 'options' => array( 2, 3, 4 ) ),
			),
		),

		'file'                 => array(
			'title'       => __( '文件卡片', 'notion-wp' ),
			'description' => __( '带类型、大小与下载按钮的文件卡片。', 'notion-wp' ),
			'icon'        => 'media-document',
			'keywords'    => array( '文件', 'file', '下载' ),
			'feature'     => 'media.file',
			'render'      => 'file',
			'attributes'  => array(
				'url'      => array( 'type' => 'string', 'default' => '' ),
				'title'    => array( 'type' => 'string', 'default' => '' ),
				'fileSize' => array( 'type' => 'string', 'default' => '' ),
				'mimeType' => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'url', 'label' => __( '文件地址', 'notion-wp' ), 'type' => 'url' ),
				array( 'key' => 'title', 'label' => __( '显示名称', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'fileSize', 'label' => __( '大小（可选）', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'mimeType', 'label' => __( '类型（可选）', 'notion-wp' ), 'type' => 'text' ),
			),
		),

		'video'                => array(
			'title'       => __( '视频', 'notion-wp' ),
			'description' => __( '本地视频或嵌入地址。', 'notion-wp' ),
			'icon'        => 'format-video',
			'keywords'    => array( '视频', 'video' ),
			'feature'     => 'media.video',
			'render'      => 'video',
			'attributes'  => array(
				'url'       => array( 'type' => 'string', 'default' => '' ),
				'poster'    => array( 'type' => 'string', 'default' => '' ),
				'autoplay'  => array( 'type' => 'boolean', 'default' => false ),
				'loop'      => array( 'type' => 'boolean', 'default' => false ),
				'caption'   => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'url', 'label' => __( '视频地址', 'notion-wp' ), 'type' => 'url' ),
				array( 'key' => 'poster', 'label' => __( '封面图', 'notion-wp' ), 'type' => 'image' ),
				array( 'key' => 'caption', 'label' => __( '说明', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'autoplay', 'label' => __( '自动播放', 'notion-wp' ), 'type' => 'toggle' ),
				array( 'key' => 'loop', 'label' => __( '循环', 'notion-wp' ), 'type' => 'toggle' ),
			),
		),

		'audio'                => array(
			'title'       => __( '音频', 'notion-wp' ),
			'description' => __( '音频播放器。', 'notion-wp' ),
			'icon'        => 'format-audio',
			'keywords'    => array( '音频', 'audio', '音乐' ),
			'feature'     => 'media.audio',
			'render'      => 'audio',
			'attributes'  => array(
				'url'   => array( 'type' => 'string', 'default' => '' ),
				'title' => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'url', 'label' => __( '音频地址', 'notion-wp' ), 'type' => 'url' ),
				array( 'key' => 'title', 'label' => __( '标题', 'notion-wp' ), 'type' => 'text' ),
			),
		),

		'embed'                => array(
			'title'       => __( '嵌入网页', 'notion-wp' ),
			'description' => __( 'iframe 嵌入，支持比例与说明。', 'notion-wp' ),
			'icon'        => 'embed-photo',
			'keywords'    => array( '嵌入', 'embed', 'iframe' ),
			'feature'     => 'embed.oembed',
			'render'      => 'embed',
			'attributes'  => array(
				'url'     => array( 'type' => 'string', 'default' => '' ),
				'aspect'  => array( 'type' => 'string', 'default' => '16:9' ),
				'caption' => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'url', 'label' => __( '嵌入地址', 'notion-wp' ), 'type' => 'url' ),
				array( 'key' => 'aspect', 'label' => __( '宽高比', 'notion-wp' ), 'type' => 'select', 'options' => array( '16:9', '4:3', '1:1', '21:9' ) ),
				array( 'key' => 'caption', 'label' => __( '说明', 'notion-wp' ), 'type' => 'text' ),
			),
		),

		'page-embed'           => array(
			'title'       => __( '页面嵌入', 'notion-wp' ),
			'description' => __( '把另一个页面的标题、摘要与封面嵌入当前页。', 'notion-wp' ),
			'icon'        => 'admin-page',
			'keywords'    => array( '页面', 'page', 'embed' ),
			'feature'     => 'block.pageEmbed',
			'render'      => 'page-embed',
			'attributes'  => array(
				'pageId'      => array( 'type' => 'number', 'default' => 0 ),
				'showExcerpt' => array( 'type' => 'boolean', 'default' => true ),
				'showCover'   => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array(
				array( 'key' => 'pageId', 'label' => __( '页面 ID', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'showExcerpt', 'label' => __( '显示摘要', 'notion-wp' ), 'type' => 'toggle' ),
				array( 'key' => 'showCover', 'label' => __( '显示封面', 'notion-wp' ), 'type' => 'toggle' ),
			),
		),

		'timeline'             => array(
			'title'       => __( '时间线', 'notion-wp' ),
			'description' => __( '垂直时间线，适合历程与更新记录。', 'notion-wp' ),
			'icon'        => 'schedule',
			'keywords'    => array( '时间线', 'timeline', '历程' ),
			'feature'     => 'block.timeline',
			'render'      => 'timeline',
			'attributes'  => array(
				'items' => array( 'type' => 'string', 'default' => '[]' ),
				'tone'  => array( 'type' => 'string', 'default' => 'blue' ),
			),
			'fields'      => array(
				array( 'key' => 'items', 'label' => __( '条目（每行：日期 | 标题 | 描述）', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'blue', 'green', 'purple', 'gray' ) ),
			),
		),

		'card-grid'            => array(
			'title'       => __( '卡片网格', 'notion-wp' ),
			'description' => __( '多卡片网格，可配图片、链接与列数。', 'notion-wp' ),
			'icon'        => 'grid-view',
			'keywords'    => array( '卡片', 'card', 'grid' ),
			'feature'     => 'block.cardGrid',
			'render'      => 'card-grid',
			'attributes'  => array(
				'cards'  => array( 'type' => 'string', 'default' => '[]' ),
				'columns'=> array( 'type' => 'number', 'default' => 3 ),
			),
			'fields'      => array(
				array( 'key' => 'cards', 'label' => __( '卡片（每行：标题 | 描述 | 链接 | 图片）', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'columns', 'label' => __( '列数', 'notion-wp' ), 'type' => 'select', 'options' => array( 2, 3, 4 ) ),
			),
		),

		'steps'                => array(
			'title'       => __( '分步引导', 'notion-wp' ),
			'description' => __( '有序步骤列表，自动编号。', 'notion-wp' ),
			'icon'        => 'editor-ol',
			'keywords'    => array( '步骤', 'steps', '教程' ),
			'feature'     => 'block.steps',
			'render'      => 'steps',
			'attributes'  => array(
				'items'     => array( 'type' => 'string', 'default' => '[]' ),
				'numbered'  => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array(
				array( 'key' => 'items', 'label' => __( '步骤（每行：标题 | 描述）', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'numbered', 'label' => __( '显示编号', 'notion-wp' ), 'type' => 'toggle' ),
			),
		),

		'progress'             => array(
			'title'       => __( '进度条', 'notion-wp' ),
			'description' => __( '带标签与色调的进度条。', 'notion-wp' ),
			'icon'        => 'chart-bar',
			'keywords'    => array( '进度', 'progress', '百分比' ),
			'feature'     => 'block.progress',
			'render'      => 'progress',
			'attributes'  => array(
				'value' => array( 'type' => 'number', 'default' => 50 ),
				'max'   => array( 'type' => 'number', 'default' => 100 ),
				'label' => array( 'type' => 'string', 'default' => '' ),
				'tone'  => array( 'type' => 'string', 'default' => 'blue' ),
			),
			'fields'      => array(
				array( 'key' => 'value', 'label' => __( '当前值', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'max', 'label' => __( '最大值', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'label', 'label' => __( '标签', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'blue', 'green', 'yellow', 'red', 'purple' ) ),
			),
		),

		'badge'                => array(
			'title'       => __( '徽标', 'notion-wp' ),
			'description' => __( '状态徽标/标签。', 'notion-wp' ),
			'icon'        => 'awards',
			'keywords'    => array( '徽标', 'badge', '标签' ),
			'feature'     => 'block.badge',
			'render'      => 'badge',
			'attributes'  => array(
				'text' => array( 'type' => 'string', 'default' => '新' ),
				'tone' => array( 'type' => 'string', 'default' => 'blue' ),
				'icon' => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'gray', 'blue', 'green', 'yellow', 'red', 'purple', 'orange' ) ),
				array( 'key' => 'icon', 'label' => __( '图标', 'notion-wp' ), 'type' => 'text' ),
			),
		),

		'hero'                 => array(
			'title'       => __( '首屏横幅', 'notion-wp' ),
			'description' => __( '标题、副标题与行动按钮的组合。', 'notion-wp' ),
			'icon'        => 'cover-image',
			'keywords'    => array( '首屏', 'hero', '横幅' ),
			'feature'     => 'block.hero',
			'render'      => 'hero',
			'attributes'  => array(
				'title'      => array( 'type' => 'string', 'default' => '' ),
				'subtitle'   => array( 'type' => 'string', 'default' => '' ),
				'buttonText' => array( 'type' => 'string', 'default' => '' ),
				'buttonUrl'  => array( 'type' => 'string', 'default' => '' ),
				'imageUrl'   => array( 'type' => 'string', 'default' => '' ),
				'align'      => array( 'type' => 'string', 'default' => 'center' ),
			),
			'fields'      => array(
				array( 'key' => 'subtitle', 'label' => __( '副标题', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'buttonText', 'label' => __( '按钮文字', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'buttonUrl', 'label' => __( '按钮链接', 'notion-wp' ), 'type' => 'url' ),
				array( 'key' => 'imageUrl', 'label' => __( '背景图', 'notion-wp' ), 'type' => 'image' ),
				array( 'key' => 'align', 'label' => __( '对齐', 'notion-wp' ), 'type' => 'select', 'options' => array( 'left', 'center', 'right' ) ),
			),
		),

		'stats'                => array(
			'title'       => __( '统计数字', 'notion-wp' ),
			'description' => __( '一排统计数字（如用户数、项目数）。', 'notion-wp' ),
			'icon'        => 'chart-line',
			'keywords'    => array( '统计', 'stats', '数字' ),
			'feature'     => 'block.stats',
			'render'      => 'stats',
			'attributes'  => array(
				'items' => array( 'type' => 'string', 'default' => '[]' ),
			),
			'fields'      => array(
				array( 'key' => 'items', 'label' => __( '条目（每行：数值 | 标签）', 'notion-wp' ), 'type' => 'textarea' ),
			),
		),

		'faq'                  => array(
			'title'       => __( '常见问题', 'notion-wp' ),
			'description' => __( '可折叠的问答列表。', 'notion-wp' ),
			'icon'        => 'editor-help',
			'keywords'    => array( 'FAQ', '问答', '帮助' ),
			'feature'     => 'block.faq',
			'render'      => 'faq',
			'attributes'  => array(
				'items' => array( 'type' => 'string', 'default' => '[]' ),
			),
			'fields'      => array(
				array( 'key' => 'items', 'label' => __( '问答（每行：问题 | 答案）', 'notion-wp' ), 'type' => 'textarea' ),
			),
		),

		'pricing'              => array(
			'title'       => __( '价格方案', 'notion-wp' ),
			'description' => __( '多列价格卡，可标记推荐方案。', 'notion-wp' ),
			'icon'        => 'money-alt',
			'keywords'    => array( '价格', 'pricing', '套餐' ),
			'feature'     => 'block.pricing',
			'render'      => 'pricing',
			'attributes'  => array(
				'plans' => array( 'type' => 'string', 'default' => '[]' ),
			),
			'fields'      => array(
				array( 'key' => 'plans', 'label' => __( '方案（每行：名称 | 价格 | 周期 | 特性(逗号分隔) | 链接）', 'notion-wp' ), 'type' => 'textarea' ),
			),
		),

		'testimonial'          => array(
			'title'       => __( '用户评价', 'notion-wp' ),
			'description' => __( '引述、作者与头像。', 'notion-wp' ),
			'icon'        => 'testimonial',
			'keywords'    => array( '评价', 'testimonial', '引述' ),
			'feature'     => 'block.testimonial',
			'render'      => 'testimonial',
			'attributes'  => array(
				'quote'  => array( 'type' => 'string', 'default' => '' ),
				'author' => array( 'type' => 'string', 'default' => '' ),
				'role'   => array( 'type' => 'string', 'default' => '' ),
				'avatar' => array( 'type' => 'string', 'default' => '' ),
				'tone'   => array( 'type' => 'string', 'default' => 'gray' ),
			),
			'fields'      => array(
				array( 'key' => 'author', 'label' => __( '作者', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'role', 'label' => __( '职位', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'avatar', 'label' => __( '头像', 'notion-wp' ), 'type' => 'image' ),
				array( 'key' => 'tone', 'label' => __( '色调', 'notion-wp' ), 'type' => 'select', 'options' => array( 'gray', 'blue', 'green', 'purple' ) ),
			),
		),

		'icon'                 => array(
			'title'       => __( '图标', 'notion-wp' ),
			'description' => __( '单个 emoji 图标，可设链接与尺寸。', 'notion-wp' ),
			'icon'        => 'star-filled',
			'keywords'    => array( '图标', 'icon', 'emoji' ),
			'feature'     => 'block.icon',
			'render'      => 'icon',
			'attributes'  => array(
				'emoji' => array( 'type' => 'string', 'default' => '✨' ),
				'size'  => array( 'type' => 'number', 'default' => 32 ),
				'link'  => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'emoji', 'label' => __( 'Emoji', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'size', 'label' => __( '尺寸（px）', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'link', 'label' => __( '链接', 'notion-wp' ), 'type' => 'url' ),
			),
		),

		'cover'                => array(
			'title'       => __( '封面', 'notion-wp' ),
			'description' => __( '页面顶部封面图，可带标题与遮罩。', 'notion-wp' ),
			'icon'        => 'format-image',
			'keywords'    => array( '封面', 'cover', 'banner' ),
			'feature'     => 'content.pageIconCover',
			'render'      => 'cover',
			'attributes'  => array(
				'imageUrl' => array( 'type' => 'string', 'default' => '' ),
				'title'    => array( 'type' => 'string', 'default' => '' ),
				'subtitle' => array( 'type' => 'string', 'default' => '' ),
				'overlay'  => array( 'type' => 'number', 'default' => 30 ),
				'height'   => array( 'type' => 'number', 'default' => 240 ),
			),
			'fields'      => array(
				array( 'key' => 'imageUrl', 'label' => __( '封面图', 'notion-wp' ), 'type' => 'image' ),
				array( 'key' => 'title', 'label' => __( '标题', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'subtitle', 'label' => __( '副标题', 'notion-wp' ), 'type' => 'text' ),
				array( 'key' => 'overlay', 'label' => __( '遮罩（%）', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'height', 'label' => __( '高度（px）', 'notion-wp' ), 'type' => 'number' ),
			),
		),

		'synced'               => array(
			'title'       => __( '同步块', 'notion-wp' ),
			'description' => __( '引用另一个页面的正文，源更新时同步。', 'notion-wp' ),
			'icon'        => 'controls-repeat',
			'keywords'    => array( '同步', 'synced', '引用' ),
			'feature'     => 'block.synced',
			'render'      => 'synced',
			'attributes'  => array(
				'refId' => array( 'type' => 'number', 'default' => 0 ),
			),
			'fields'      => array( array( 'key' => 'refId', 'label' => __( '源页面 ID', 'notion-wp' ), 'type' => 'number' ) ),
		),

		'diagram'              => array(
			'title'       => __( '图表 / 流程图', 'notion-wp' ),
			'description' => __( '用 Mermaid 语法画流程图、时序图、甘特图、饼图。', 'notion-wp' ),
			'icon'        => 'networking',
			'keywords'    => array( '图表', '流程图', 'mermaid', 'diagram' ),
			'feature'     => 'block.diagram',
			'render'      => 'diagram',
			'attributes'  => array(
				'code' => array( 'type' => 'string', 'default' => "graph TD;\n  A[开始] --> B{判断};\n  B -->|是| C[执行];\n  B -->|否| D[结束];" ),
			),
			'fields'      => array( array( 'key' => 'code', 'label' => __( 'Mermaid 代码', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'page-icon'            => array(
			'title'       => __( '页面图标', 'notion-wp' ),
			'description' => __( '显示当前页面的图标。', 'notion-wp' ),
			'icon'        => 'format-image',
			'keywords'    => array( '图标', 'icon', '页面' ),
			'feature'     => 'content.pageIconCover',
			'render'      => 'page-icon',
			'attributes'  => array( 'size' => array( 'type' => 'number', 'default' => 64 ) ),
			'fields'      => array( array( 'key' => 'size', 'label' => __( '尺寸（px）', 'notion-wp' ), 'type' => 'number' ) ),
		),

		/* ---------------- 2.0 工作流模板区块 ---------------- */

		'meeting-notes'        => array(
			'title'       => __( '会议记录', 'notion-wp' ),
			'description' => __( '议程、结论、待办三段式会议记录。', 'notion-wp' ),
			'icon'        => 'admin-comments',
			'keywords'    => array( '会议', '纪要', 'meeting' ),
			'feature'     => 'block.meetingNotes',
			'render'      => 'steps',
			'attributes'  => array(
				'items'    => array( 'type' => 'string', 'default' => "议程 | 逐项列出议题\n结论 | 记录达成的共识\n待办 | 明确负责人与截止时间" ),
				'numbered' => array( 'type' => 'boolean', 'default' => false ),
			),
			'fields'      => array( array( 'key' => 'items', 'label' => __( '条目（每行：标题 | 描述）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'changelog'            => array(
			'title'       => __( '更新日志', 'notion-wp' ),
			'description' => __( '版本、日期与变更点。', 'notion-wp' ),
			'icon'        => 'backup',
			'keywords'    => array( '更新', '日志', 'changelog' ),
			'feature'     => 'block.changelog',
			'render'      => 'timeline',
			'attributes'  => array(
				'items' => array( 'type' => 'string', 'default' => "v2.0.0 | 新版本 | 地图视图、分片上传、实时协作\nv1.0.0 | 首个版本 | 多维表格与视图" ),
				'tone'  => array( 'type' => 'string', 'default' => 'blue' ),
			),
			'fields'      => array( array( 'key' => 'items', 'label' => __( '版本（每行：版本 | 标题 | 变更）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'roadmap'              => array(
			'title'       => __( '路线图', 'notion-wp' ),
			'description' => __( '按季度/月份展示的产品路线图。', 'notion-wp' ),
			'icon'        => 'chart-line',
			'keywords'    => array( '路线图', 'roadmap', '规划' ),
			'feature'     => 'block.roadmap',
			'render'      => 'timeline',
			'attributes'  => array(
				'items' => array( 'type' => 'string', 'default' => "Q1 | 基础能力 | 属性与视图\nQ2 | 协作 | 评论与分享\nQ3 | 自动化 | Webhook 与 AI" ),
				'tone'  => array( 'type' => 'string', 'default' => 'green' ),
			),
			'fields'      => array( array( 'key' => 'items', 'label' => __( '里程碑（每行：时间 | 目标 | 说明）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'decision-log'         => array(
			'title'       => __( '决策记录', 'notion-wp' ),
			'description' => __( '记录背景、选项与最终决策。', 'notion-wp' ),
			'icon'        => 'yes-alt',
			'keywords'    => array( '决策', 'decision', 'ADR' ),
			'feature'     => 'block.decisionLog',
			'render'      => 'table',
			'attributes'  => array(
				'head'      => array( 'type' => 'string', 'default' => '日期|决策|背景|负责人' ),
				'body'      => array( 'type' => 'string', 'default' => "2026-01|采用分片上传|大文件需求|张三" ),
				'hasHeader' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array(
				array( 'key' => 'head', 'label' => __( '表头', 'notion-wp' ), 'type' => 'textarea' ),
				array( 'key' => 'body', 'label' => __( '内容', 'notion-wp' ), 'type' => 'textarea' ),
			),
		),

		'team-roster'          => array(
			'title'       => __( '团队名册', 'notion-wp' ),
			'description' => __( '成员、角色与联系方式。', 'notion-wp' ),
			'icon'        => 'groups',
			'keywords'    => array( '团队', '成员', 'team' ),
			'feature'     => 'block.teamRoster',
			'render'      => 'card-grid',
			'attributes'  => array(
				'cards'   => array( 'type' => 'string', 'default' => "张三 | 产品负责人 | zhang@example.com | \n李四 | 技术负责人 | li@example.com | " ),
				'columns' => array( 'type' => 'number', 'default' => 3 ),
			),
			'fields'      => array( array( 'key' => 'cards', 'label' => __( '成员（每行：姓名 | 角色 | 链接 | 头像）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'okr'                  => array(
			'title'       => __( 'OKR', 'notion-wp' ),
			'description' => __( '目标与关键结果表。', 'notion-wp' ),
			'icon'        => 'grid-view',
			'keywords'    => array( 'OKR', '目标', '考核' ),
			'feature'     => 'block.okr',
			'render'      => 'table',
			'attributes'  => array(
				'head'      => array( 'type' => 'string', 'default' => '目标|关键结果|进度|负责人' ),
				'body'      => array( 'type' => 'string', 'default' => "提升留存|次周留存提升 10%|60%|张三\n提升效率|平均处理时间下降 20%|30%|李四" ),
				'hasHeader' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'body', 'label' => __( '行（每行用竖线分隔）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'retrospective'        => array(
			'title'       => __( '复盘', 'notion-wp' ),
			'description' => __( '做得好的、待改进的、行动项。', 'notion-wp' ),
			'icon'        => 'update',
			'keywords'    => array( '复盘', '回顾', 'retro' ),
			'feature'     => 'block.retrospective',
			'render'      => 'steps',
			'attributes'  => array(
				'items'    => array( 'type' => 'string', 'default' => "做得好的 | 具体事例\n待改进的 | 具体事例\n行动项 | 负责人 + 截止时间" ),
				'numbered' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'items', 'label' => __( '条目', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'swot'                 => array(
			'title'       => __( 'SWOT 分析', 'notion-wp' ),
			'description' => __( '优势、劣势、机会、威胁四象限。', 'notion-wp' ),
			'icon'        => 'dashboard',
			'keywords'    => array( 'SWOT', '分析', '战略' ),
			'feature'     => 'block.swot',
			'render'      => 'card-grid',
			'attributes'  => array(
				'cards'   => array( 'type' => 'string', 'default' => "优势 | 团队执行力强 | | \n劣势 | 品牌知名度低 | | \n机会 | 市场增长 | | \n威胁 | 竞争加剧 | | " ),
				'columns' => array( 'type' => 'number', 'default' => 2 ),
			),
			'fields'      => array( array( 'key' => 'cards', 'label' => __( '象限（每行：标题 | 描述）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'persona'              => array(
			'title'       => __( '用户画像', 'notion-wp' ),
			'description' => __( '目标用户、痛点与场景。', 'notion-wp' ),
			'icon'        => 'admin-users',
			'keywords'    => array( '画像', 'persona', '用户' ),
			'feature'     => 'block.persona',
			'render'      => 'card-grid',
			'attributes'  => array(
				'cards'   => array( 'type' => 'string', 'default' => "新手用户 | 需要引导与模板 | | \n专业用户 | 需要批量与自动化 | | " ),
				'columns' => array( 'type' => 'number', 'default' => 2 ),
			),
			'fields'      => array( array( 'key' => 'cards', 'label' => __( '画像（每行：名称 | 痛点 | 链接 | 头像）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'user-story'           => array(
			'title'       => __( '用户故事', 'notion-wp' ),
			'description' => __( '作为…我希望…以便…', 'notion-wp' ),
			'icon'        => 'editor-ul',
			'keywords'    => array( '故事', 'story', '需求' ),
			'feature'     => 'block.userStory',
			'render'      => 'card-grid',
			'attributes'  => array(
				'cards'   => array( 'type' => 'string', 'default' => "登录 | 作为访客，我希望用邮箱登录，以便同步数据 | | \n导出 | 作为作者，我希望一键导出 PDF，以便分享 | | " ),
				'columns' => array( 'type' => 'number', 'default' => 2 ),
			),
			'fields'      => array( array( 'key' => 'cards', 'label' => __( '故事（每行：标题 | 描述）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'bug-report'           => array(
			'title'       => __( '缺陷报告', 'notion-wp' ),
			'description' => __( '复现步骤、期望与实际结果。', 'notion-wp' ),
			'icon'        => 'bug',
			'keywords'    => array( '缺陷', 'bug', '测试' ),
			'feature'     => 'block.bugReport',
			'render'      => 'table',
			'attributes'  => array(
				'head'      => array( 'type' => 'string', 'default' => '编号|标题|严重度|状态' ),
				'body'      => array( 'type' => 'string', 'default' => "BUG-001|导出乱码|高|待修复" ),
				'hasHeader' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'body', 'label' => __( '缺陷行', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'release-checklist'    => array(
			'title'       => __( '发布检查清单', 'notion-wp' ),
			'description' => __( '上线前逐项核对。', 'notion-wp' ),
			'icon'        => 'yes',
			'keywords'    => array( '发布', '检查', 'checklist' ),
			'feature'     => 'block.releaseChecklist',
			'render'      => 'steps',
			'attributes'  => array(
				'items'    => array( 'type' => 'string', 'default' => "代码冻结 | 合并到 release 分支\n回归测试 | 跑完整 QA\n备份 | 数据库与上传目录" ),
				'numbered' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'items', 'label' => __( '检查项', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'onboarding'           => array(
			'title'       => __( '入职指引', 'notion-wp' ),
			'description' => __( '新成员第一天到第一周。', 'notion-wp' ),
			'icon'        => 'migrate',
			'keywords'    => array( '入职', '指引', 'onboarding' ),
			'feature'     => 'block.onboarding',
			'render'      => 'steps',
			'attributes'  => array(
				'items'    => array( 'type' => 'string', 'default' => "第一天 | 账号、环境、导师\n第一周 | 熟悉产品与流程" ),
				'numbered' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'items', 'label' => __( '阶段', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'sop'                  => array(
			'title'       => __( '标准作业流程', 'notion-wp' ),
			'description' => __( '可重复执行的 SOP。', 'notion-wp' ),
			'icon'        => 'list-view',
			'keywords'    => array( 'SOP', '流程', '规范' ),
			'feature'     => 'block.sop',
			'render'      => 'steps',
			'attributes'  => array(
				'items'    => array( 'type' => 'string', 'default' => "准备 | 确认权限与素材\n执行 | 按步骤操作\n验收 | 对照清单" ),
				'numbered' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'items', 'label' => __( '步骤', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'glossary'             => array(
			'title'       => __( '术语表', 'notion-wp' ),
			'description' => __( '术语与定义。', 'notion-wp' ),
			'icon'        => 'book',
			'keywords'    => array( '术语', '词典', 'glossary' ),
			'feature'     => 'block.glossary',
			'render'      => 'table',
			'attributes'  => array(
				'head'      => array( 'type' => 'string', 'default' => '术语|定义|示例' ),
				'body'      => array( 'type' => 'string', 'default' => "属性|数据库中的一列数据|状态、日期" ),
				'hasHeader' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'body', 'label' => __( '术语行', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'footnotes'            => array(
			'title'       => __( '脚注', 'notion-wp' ),
			'description' => __( '文末注释与引用。', 'notion-wp' ),
			'icon'        => 'editor-quote',
			'keywords'    => array( '脚注', '注释', 'footnote' ),
			'feature'     => 'block.footnotes',
			'render'      => 'table',
			'attributes'  => array(
				'head'      => array( 'type' => 'string', 'default' => '编号|说明' ),
				'body'      => array( 'type' => 'string', 'default' => "1|数据来源：2025 年度报告" ),
				'hasHeader' => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array( array( 'key' => 'body', 'label' => __( '脚注行', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'related-pages'        => array(
			'title'       => __( '相关页面', 'notion-wp' ),
			'description' => __( '手动维护的相关链接卡片。', 'notion-wp' ),
			'icon'        => 'admin-page',
			'keywords'    => array( '相关', '链接', 'related' ),
			'feature'     => 'block.relatedPages',
			'render'      => 'card-grid',
			'attributes'  => array(
				'cards'   => array( 'type' => 'string', 'default' => "项目简报 | 目标与范围 | /project-brief/ | \n会议记录 | 最近讨论 | /meeting-notes/ | " ),
				'columns' => array( 'type' => 'number', 'default' => 3 ),
			),
			'fields'      => array( array( 'key' => 'cards', 'label' => __( '页面（每行：标题 | 描述 | 链接）', 'notion-wp' ), 'type' => 'textarea' ) ),
		),

		'recent-posts'         => array(
			'title'       => __( '最近文章', 'notion-wp' ),
			'description' => __( '显示最近更新的文章卡片。', 'notion-wp' ),
			'icon'        => 'schedule',
			'keywords'    => array( '最近', '文章', 'recent' ),
			'feature'     => 'block.recentPosts',
			'render'      => 'recent-posts',
			'attributes'  => array(
				'count' => array( 'type' => 'number', 'default' => 6 ),
				'columns' => array( 'type' => 'number', 'default' => 3 ),
			),
			'fields'      => array(
				array( 'key' => 'count', 'label' => __( '数量', 'notion-wp' ), 'type' => 'number' ),
				array( 'key' => 'columns', 'label' => __( '列数', 'notion-wp' ), 'type' => 'select', 'options' => array( 2, 3, 4 ) ),
			),
		),

		'author-card'          => array(
			'title'       => __( '作者卡片', 'notion-wp' ),
			'description' => __( '当前文章作者的头像、简介与文章数。', 'notion-wp' ),
			'icon'        => 'admin-users',
			'keywords'    => array( '作者', 'author', '头像' ),
			'feature'     => 'block.authorCard',
			'render'      => 'author-card',
			'attributes'  => array(
				'showBio'    => array( 'type' => 'boolean', 'default' => true ),
				'showCount'  => array( 'type' => 'boolean', 'default' => true ),
			),
			'fields'      => array(
				array( 'key' => 'showBio', 'label' => __( '显示简介', 'notion-wp' ), 'type' => 'toggle' ),
				array( 'key' => 'showCount', 'label' => __( '显示文章数', 'notion-wp' ), 'type' => 'toggle' ),
			),
		),

		'reading-progress'     => array(
			'title'       => __( '阅读进度', 'notion-wp' ),
			'description' => __( '根据阅读时间显示预计进度。', 'notion-wp' ),
			'icon'        => 'dashboard',
			'keywords'    => array( '阅读', '进度', 'reading' ),
			'feature'     => 'block.readingProgress',
			'render'      => 'reading-progress',
			'attributes'  => array(
				'value' => array( 'type' => 'number', 'default' => 0 ),
				'label' => array( 'type' => 'string', 'default' => '' ),
			),
			'fields'      => array(
				array( 'key' => 'label', 'label' => __( '标签', 'notion-wp' ), 'type' => 'text' ),
			),
		),

	);

	/**
	 * 过滤扩展区块目录（第三方可增删区块）。
	 *
	 * @param array $catalog 目录。
	 */
	return apply_filters( 'nwp_block_catalog', $catalog );
}
