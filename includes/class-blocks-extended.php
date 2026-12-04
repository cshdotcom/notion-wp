<?php
/**
 * 扩展区块注册与渲染（2.0 新增 30 个 Notion 风格区块）。
 *
 * 目录见 includes/data/block-catalog.php；PHP 与编辑器共享同一份属性定义，
 * 避免两端字段漂移。所有区块均为动态区块（render_callback），无需构建。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Blocks_Extended {

	/**
	 * 挂载。
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_blocks' ), 26 );
		add_filter( 'block_type_metadata', array( $this, 'block_metadata' ), 10, 1 );
		add_action( 'init', array( $this, 'register_variations' ), 27 );
		add_action( 'init', array( $this, 'register_patterns' ), 28 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * 加载目录。
	 *
	 * @return array
	 */
	public static function catalog() {
		require_once NOTION_WP_DIR . 'includes/data/block-catalog.php';
		return nwp_block_catalog();
	}

	/**
	 * 注册区块。
	 */
	public function register_blocks() {
		foreach ( self::catalog() as $name => $def ) {
			$args = array(
				'api_version'     => 2,
				'attributes'      => isset( $def['attributes'] ) ? $def['attributes'] : array(),
				'render_callback' => array( __CLASS__, 'render' ),
				'category'        => 'notion-wp',
				'icon'            => isset( $def['icon'] ) ? $def['icon'] : 'block-default',
				'description'     => isset( $def['description'] ) ? $def['description'] : '',
				'keywords'        => isset( $def['keywords'] ) ? $def['keywords'] : array(),
				'supports'        => array(
					'html'      => false,
					'anchor'    => true,
					'align'     => in_array( $name, array( 'hero', 'cover', 'image', 'button', 'stats', 'card-grid' ), true ) ? array( 'wide', 'full' ) : false,
					'spacing'   => true,
					'typography'=> array( 'fontSize' => true ),
				),
			);

			$type = register_block_type( 'notion-wp/' . $name, $args );

			// H15：开关关闭 → 不可插入，不注销（老内容正常渲染）。
			if ( $type && ! self::insertable( $name ) ) {
				$type->supports['inserter'] = false;
			}

			// 区块样式。
			if ( ! empty( $def['styles'] ) && class_exists( 'WP_Block_Styles_Registry' ) ) {
				foreach ( $def['styles'] as $style ) {
					register_block_style( 'notion-wp/' . $name, $style );
				}
			}
		}
	}

	/**
	 * 区块可否插入。
	 *
	 * @param string $name 区块名。
	 * @return bool
	 */
	public static function insertable( $name ) {
		if ( ! nwp_feature_enabled( 'blocks.enabled' ) ) {
			return false;
		}
		$catalog = self::catalog();
		$feature = isset( $catalog[ $name ]['feature'] ) ? $catalog[ $name ]['feature'] : '';
		return '' === $feature || nwp_feature_enabled( $feature );
	}

	/**
	 * 区块元数据补丁：给扩展区块加 supports。
	 *
	 * @param array $metadata 元数据。
	 * @return array
	 */
	public function block_metadata( $metadata ) {
		if ( isset( $metadata['name'] ) && 0 === strpos( (string) $metadata['name'], 'notion-wp/' ) ) {
			$metadata['supports'] = isset( $metadata['supports'] ) ? $metadata['supports'] : array();
			$metadata['supports']['anchor'] = true;
		}
		return $metadata;
	}

	/**
	 * 注册变体。
	 */
	public function register_variations() {
		if ( ! function_exists( 'register_block_variation' ) ) {
			return;
		}
		if ( nwp_feature_enabled( 'blocks.variations' ) ) {
			register_block_variation(
				'notion-wp/database',
				array(
					'name'       => 'nwp-kanban',
					'title'      => __( '看板视图', 'notion-wp' ),
					'description' => __( '插入数据库并默认显示看板。', 'notion-wp' ),
					'attributes'  => array( 'defaultView' => 'board' ),
					'scope'       => array( 'inserter' ),
					'icon'       => 'schedule',
				)
			);
			register_block_variation(
				'notion-wp/database',
				array(
					'name'       => 'nwp-calendar',
					'title'      => __( '日历视图', 'notion-wp' ),
					'description' => __( '插入数据库并默认显示日历。', 'notion-wp' ),
					'attributes'  => array( 'defaultView' => 'calendar' ),
					'scope'       => array( 'inserter' ),
					'icon'       => 'calendar',
				)
			);
			register_block_variation(
				'notion-wp/callout',
				array(
					'name'       => 'nwp-callout-warning',
					'title'      => __( '注意提示', 'notion-wp' ),
					'attributes'  => array( 'tone' => 'warning', 'icon' => '⚠️' ),
					'scope'       => array( 'inserter', 'transform' ),
					'icon'       => 'warning',
				)
			);
			register_block_variation(
				'notion-wp/callout',
				array(
					'name'       => 'nwp-callout-success',
					'title'      => __( '成功提示', 'notion-wp' ),
					'attributes'  => array( 'tone' => 'success', 'icon' => '✅' ),
					'scope'       => array( 'inserter', 'transform' ),
					'icon'       => 'yes-alt',
				)
			);
		}
	}

	/**
	 * 注册区块模式（模板）。
	 */
	public function register_patterns() {
		if ( ! function_exists( 'register_block_pattern' ) || ! nwp_feature_enabled( 'blocks.enabled' ) ) {
			return;
		}
		register_block_pattern_category( 'notion-wp', array( 'label' => __( 'Notion WP', 'notion-wp' ) ) );

		$patterns = array(
			'nwp-project-brief' => array(
				'title'       => __( '项目简报', 'notion-wp' ),
				'description' => __( '目标、范围、里程碑与风险的项目简报。', 'notion-wp' ),
				'content'     => "<!-- wp:notion-wp/heading {\"text\":\"项目目标\",\"level\":2,\"icon\":\"🎯\"} /-->\n<!-- wp:paragraph --><p>用一句话说明这个项目要解决什么问题。</p><!-- /wp:paragraph -->\n<!-- wp:notion-wp/heading {\"text\":\"范围\",\"level\":2,\"icon\":\"📦\"} /-->\n<!-- wp:list --><ul><li>包含什么</li><li>不包含什么</li></ul><!-- /wp:list -->\n<!-- wp:notion-wp/heading {\"text\":\"里程碑\",\"level\":2,\"icon\":\"🚩\"} /-->\n<!-- wp:notion-wp/timeline {\"items\":\"2026-01 | 启动 | 需求确认\\n2026-02 | 开发 | 核心功能完成\\n2026-03 | 上线 | 验收与发布\"} /-->",
			),
			'nwp-meeting-notes' => array(
				'title'       => __( '会议记录', 'notion-wp' ),
				'description' => __( '议程、结论、待办三段式会议记录。', 'notion-wp' ),
				'content'     => "<!-- wp:notion-wp/heading {\"text\":\"议程\",\"level\":2,\"icon\":\"📅\"} /-->\n<!-- wp:list --><ul><li>议题一</li><li>议题二</li></ul><!-- /wp:list -->\n<!-- wp:notion-wp/heading {\"text\":\"结论\",\"level\":2,\"icon\":\"✅\"} /-->\n<!-- wp:paragraph --><p>记录达成的共识。</p><!-- /wp:paragraph -->\n<!-- wp:notion-wp/heading {\"text\":\"待办\",\"level\":2,\"icon\":\"☑️\"} /-->\n<!-- wp:notion-wp/todo {\"text\":\"跟进事项\"} /-->",
			),
			'nwp-weekly-report' => array(
				'title'       => __( '周报', 'notion-wp' ),
				'description' => __( '本周进展、数据、下周计划。', 'notion-wp' ),
				'content'     => "<!-- wp:notion-wp/heading {\"text\":\"本周进展\",\"level\":2,\"icon\":\"📈\"} /-->\n<!-- wp:paragraph --><p>本周完成的关键事项。</p><!-- /wp:paragraph -->\n<!-- wp:notion-wp/stats {\"items\":\"12 | 已完成任务\\n3 | 进行中\\n1 | 风险\"} /-->\n<!-- wp:notion-wp/heading {\"text\":\"下周计划\",\"level\":2,\"icon\":\"🗓️\"} /-->\n<!-- wp:list --><ul><li>计划事项</li></ul><!-- /wp:list -->",
			),
			'nwp-changelog'      => array(
				'title'       => __( '更新日志', 'notion-wp' ),
				'description' => __( '版本、日期与变更点。', 'notion-wp' ),
				'content'     => "<!-- wp:notion-wp/heading {\"text\":\"v2.0.0\",\"level\":2,\"icon\":\"🚀\"} /-->\n<!-- wp:paragraph --><p>发布日期：2026-12-04</p><!-- /wp:paragraph -->\n<!-- wp:list --><ul><li>新增地图视图</li><li>新增分片上传</li></ul><!-- /wp:list -->",
			),
			'nwp-faq'            => array(
				'title'       => __( '常见问题', 'notion-wp' ),
				'description' => __( 'FAQ 折叠列表。', 'notion-wp' ),
				'content'     => "<!-- wp:notion-wp/faq {\"items\":\"如何新建数据库？ | 在后台选择“新建数据库”，填写名称与属性即可。\\n支持哪些视图？ | 表格、看板、日历、时间轴、画廊、表单、图表、地图。\"} /-->",
			),
		);
		foreach ( $patterns as $key => $pattern ) {
			register_block_pattern( $key, $pattern );
		}
	}

	/**
	 * 编辑器资产（条件加载：仅在编辑器屏）。
	 */
	public function enqueue_assets() {
		wp_enqueue_script(
			'notion-wp-blocks-extended',
			NOTION_WP_URL . 'assets/js/blocks-extended.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render', 'wp-data', 'wp-api-fetch' ),
			NOTION_WP_VERSION,
			true
		);
		wp_enqueue_style( 'notion-wp-blocks-extended', NOTION_WP_URL . 'assets/css/blocks-extended.css', array(), NOTION_WP_VERSION );
		wp_localize_script(
			'notion-wp-blocks-extended',
			'NWP_EXTENDED_BLOCKS',
			array(
				'catalog' => self::catalog(),
				'i18n'    => array(
					'selectImage' => __( '选择图片', 'notion-wp' ),
					'removeImage' => __( '移除图片', 'notion-wp' ),
					'content'     => __( '内容', 'notion-wp' ),
					'placeholder' => __( '输入内容…', 'notion-wp' ),
					'preview'     => __( '预览', 'notion-wp' ),
					'settings'    => __( '区块设置', 'notion-wp' ),
				),
			)
		);
	}

	/**
	 * 统一渲染入口。
	 *
	 * @param array  $attributes 属性。
	 * @param string $content    InnerBlocks 内容。
	 * @param object $block      区块实例。
	 * @return string
	 */
	public static function render( $attributes, $content = '', $block = null ) {
		$name = isset( $block->name ) ? str_replace( 'notion-wp/', '', $block->name ) : '';
		$catalog = self::catalog();
		$key = isset( $catalog[ $name ]['render'] ) ? $catalog[ $name ]['render'] : $name;
		$method = array( __CLASS__, 'render_' . str_replace( '-', '_', $key ) );
		if ( ! is_callable( $method ) ) {
			return $content;
		}
		$attributes = is_array( $attributes ) ? $attributes : array();
		return call_user_func( $method, $attributes, $content );
	}

	/* ---------------------------------------------------------------------
	 * 渲染器
	 * ------------------------------------------------------------------- */

	/**
	 * 标题。
	 *
	 * @param array  $attrs 属性。
	 * @param string $content 内容。
	 * @return string
	 */
	public static function render_heading( $attrs, $content = '' ) {
		$level  = isset( $attrs['level'] ) ? max( 2, min( 6, (int) $attrs['level'] ) ) : 2;
		$text   = isset( $attrs['text'] ) ? (string) $attrs['text'] : '';
		$icon   = isset( $attrs['icon'] ) ? (string) $attrs['icon'] : '';
		$anchor = isset( $attrs['anchor'] ) ? sanitize_html_class( (string) $attrs['anchor'] ) : '';
		if ( '' === trim( wp_strip_all_tags( $text ) ) ) {
			return '';
		}
		$id = '' !== $anchor ? ' id="' . esc_attr( $anchor ) . '"' : '';
		return sprintf(
			'<h%1$d%2$s class="nwp-heading">%3$s%4$s</h%1$d>',
			$level,
			$id,
			$icon ? '<span class="nwp-heading-icon" aria-hidden="true">' . esc_html( $icon ) . '</span>' : '',
			wp_kses_post( $text )
		);
	}

	/**
	 * 折叠块。
	 *
	 * @param array  $attrs 属性。
	 * @param string $content 内容。
	 * @return string
	 */
	public static function render_toggle( $attrs, $content = '' ) {
		$summary = isset( $attrs['summary'] ) ? (string) $attrs['summary'] : '';
		$open    = ! empty( $attrs['open'] );
		$tone    = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'neutral';
		if ( '' === trim( $summary ) ) {
			$summary = __( '点击展开', 'notion-wp' );
		}
		return sprintf(
			'<details class="nwp-toggle nwp-toggle-%1$s"%2$s><summary class="nwp-toggle-summary">%3$s</summary><div class="nwp-toggle-content">%4$s</div></details>',
			esc_attr( $tone ),
			$open ? ' open' : '',
			esc_html( $summary ),
			$content
		);
	}

	/**
	 * 引用。
	 *
	 * @param array $attrs 属性。
	 * @return string
	 */
	public static function render_quote( $attrs ) {
		$text = isset( $attrs['text'] ) ? (string) $attrs['text'] : '';
		$cite = isset( $attrs['cite'] ) ? (string) $attrs['cite'] : '';
		$tone = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'gray';
		return sprintf(
			'<blockquote class="nwp-quote nwp-quote-%1$s"><p class="nwp-quote-text">%2$s</p>%3$s</blockquote>',
			esc_attr( $tone ),
			wp_kses_post( $text ),
			$cite ? '<cite class="nwp-quote-cite">' . esc_html( $cite ) . '</cite>' : ''
		);
	}

	/**
	 * 代码块。
	 *
	 * @param array $attrs 属性。
	 * @return string
	 */
	public static function render_code( $attrs ) {
		$code     = isset( $attrs['code'] ) ? (string) $attrs['code'] : '';
		$language = isset( $attrs['language'] ) ? sanitize_html_class( (string) $attrs['language'] ) : 'text';
		$lines    = ! empty( $attrs['showLines'] ) ? ' nwp-code-lined' : '';
		return sprintf(
			'<pre class="nwp-code%1$s"><code class="language-%2$s">%3$s</code></pre>',
			esc_attr( $lines ),
			esc_attr( $language ),
			esc_html( $code )
		);
	}

	/**
	 * 分割线。
	 *
	 * @param array $attrs 属性。
	 * @return string
	 */
	public static function render_divider( $attrs ) {
		$style = isset( $attrs['style'] ) ? sanitize_html_class( (string) $attrs['style'] ) : 'solid';
		$width = isset( $attrs['width'] ) ? max( 10, min( 100, (int) $attrs['width'] ) ) : 100;
		$tone  = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'gray';
		return sprintf(
			'<hr class="nwp-divider nwp-divider-%1$s nwp-divider-%2$s" style="width:%3$d%%;margin-left:0;margin-right:auto;" />',
			esc_attr( $style ),
			esc_attr( $tone ),
			$width
		);
	}

	/**
	 * 留白。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_spacer( $attrs ) {
		$height = isset( $attrs['height'] ) ? max( 0, min( 600, (int) $attrs['height'] ) ) : 40;
		return '<div class="nwp-spacer" style="height:' . (int) $height . 'px" aria-hidden="true"></div>';
	}

	/**
	 * 静态表格。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_table( $attrs ) {
		$head = self::parse_lines( isset( $attrs['head'] ) ? $attrs['head'] : '' );
		$body = self::parse_lines( isset( $attrs['body'] ) ? $attrs['body'] : '' );
		$has_header = ! empty( $attrs['hasHeader'] ) && ! empty( $head );
		if ( empty( $body ) && empty( $head ) ) {
			return '';
		}
		$head_html = '';
		if ( $has_header ) {
			$head_html .= '<thead><tr>';
			foreach ( $head[0] as $cell ) {
				$head_html .= '<th>' . esc_html( $cell ) . '</th>';
			}
			$head_html .= '</tr></thead>';
		} elseif ( ! empty( $head ) && empty( $body ) ) {
			$body = $head;
		}
		$body_html = '';
		foreach ( $body as $row ) {
			$body_html .= '<tr>';
			foreach ( $row as $cell ) {
				$body_html .= '<td>' . esc_html( $cell ) . '</td>';
			}
			$body_html .= '</tr>';
		}
		return '<div class="nwp-table-wrap"><table class="nwp-table">' . $head_html . '<tbody>' . $body_html . '</tbody></table></div>';
	}

	/**
	 * 分栏。
	 *
	 * @param array  $attrs 属性.
	 * @param string $content 内容.
	 * @return string
	 */
	public static function render_columns( $attrs, $content = '' ) {
		$count = isset( $attrs['count'] ) ? max( 2, min( 3, (int) $attrs['count'] ) ) : 2;
		$gap   = isset( $attrs['gap'] ) ? max( 0, min( 80, (int) $attrs['gap'] ) ) : 24;
		$stack = ! isset( $attrs['stackOnMobile'] ) || $attrs['stackOnMobile'];
		return sprintf(
			'<div class="nwp-columns%1$s" style="--nwp-columns:%2$d;--nwp-gap:%3$dpx">%4$s</div>',
			$stack ? ' nwp-columns-stack' : '',
			$count,
			$gap,
			$content
		);
	}

	/**
	 * 按钮。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_button( $attrs ) {
		$label = isset( $attrs['label'] ) ? (string) $attrs['label'] : __( '点击这里', 'notion-wp' );
		$url   = isset( $attrs['url'] ) ? esc_url( (string) $attrs['url'] ) : '';
		$tone  = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'blue';
		$size  = isset( $attrs['size'] ) ? sanitize_html_class( (string) $attrs['size'] ) : 'medium';
		$radius= isset( $attrs['borderRadius'] ) ? max( 0, min( 48, (int) $attrs['borderRadius'] ) ) : 8;
		$target = ! empty( $attrs['target'] ) && '_blank' === $attrs['target'] ? ' target="_blank" rel="noopener"' : '';
		if ( '' === $url ) {
			return '<span class="nwp-btn nwp-btn-' . esc_attr( $tone ) . ' nwp-btn-' . esc_attr( $size ) . '" style="border-radius:' . $radius . 'px">' . esc_html( $label ) . '</span>';
		}
		return sprintf(
			'<a class="nwp-btn nwp-btn-%1$s nwp-btn-%2$s" href="%3$s"%4$s style="border-radius:%5$dpx">%6$s</a>',
			esc_attr( $tone ),
			esc_attr( $size ),
			$url,
			$target,
			$radius,
			esc_html( $label )
		);
	}

	/**
	 * 图片。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_image( $attrs ) {
		$url = isset( $attrs['url'] ) ? esc_url( (string) $attrs['url'] ) : '';
		if ( '' === $url ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '选择一张图片。', 'notion-wp' ) . '</div>';
		}
		$alt     = isset( $attrs['alt'] ) ? (string) $attrs['alt'] : '';
		$caption = isset( $attrs['caption'] ) ? (string) $attrs['caption'] : '';
		$link    = isset( $attrs['link'] ) ? esc_url( (string) $attrs['link'] ) : '';
		$width   = isset( $attrs['width'] ) ? max( 0, (int) $attrs['width'] ) : 0;
		$img = sprintf(
			'<img src="%1$s" alt="%2$s" loading="lazy"%3$s />',
			$url,
			esc_attr( $alt ),
			$width ? ' style="width:' . (int) $width . 'px;max-width:100%;"' : ''
		);
		if ( '' !== $link ) {
			$img = '<a href="' . $link . '" rel="noopener">' . $img . '</a>';
		}
		return sprintf(
			'<figure class="nwp-image">%1$s%2$s</figure>',
			$img,
			$caption ? '<figcaption class="nwp-image-caption">' . esc_html( $caption ) . '</figcaption>' : ''
		);
	}

	/**
	 * 图集。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_gallery( $attrs ) {
		$images = self::parse_items( isset( $attrs['images'] ) ? $attrs['images'] : '[]' );
		if ( empty( $images ) ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '还没有图片。', 'notion-wp' ) . '</div>';
		}
		$columns = isset( $attrs['columns'] ) ? max( 2, min( 4, (int) $attrs['columns'] ) ) : 3;
		$out = '';
		foreach ( $images as $item ) {
			$url = isset( $item[0] ) ? esc_url( (string) $item[0] ) : '';
			$cap = isset( $item[1] ) ? (string) $item[1] : '';
			if ( '' === $url ) {
				continue;
			}
			$out .= sprintf(
				'<figure class="nwp-gallery-item"><img src="%1$s" alt="%2$s" loading="lazy" />%3$s</figure>',
				$url,
				esc_attr( $cap ),
				$cap ? '<figcaption>' . esc_html( $cap ) . '</figcaption>' : ''
			);
		}
		return sprintf( '<div class="nwp-gallery" style="--nwp-gallery-columns:%1$d">%2$s</div>', $columns, $out );
	}

	/**
	 * 文件卡片。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_file( $attrs ) {
		$url = isset( $attrs['url'] ) ? esc_url( (string) $attrs['url'] ) : '';
		if ( '' === $url ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '选择一个文件。', 'notion-wp' ) . '</div>';
		}
		$title = isset( $attrs['title'] ) && '' !== $attrs['title'] ? (string) $attrs['title'] : basename( (string) $attrs['url'] );
		$size  = isset( $attrs['fileSize'] ) ? (string) $attrs['fileSize'] : '';
		$mime  = isset( $attrs['mimeType'] ) ? (string) $attrs['mimeType'] : '';
		return sprintf(
			'<a class="nwp-file-card" href="%1$s" download><span class="nwp-file-icon" aria-hidden="true">📎</span><span class="nwp-file-meta"><strong>%2$s</strong><small>%3$s%4$s</small></span><span class="nwp-file-download">%5$s</span></a>',
			$url,
			esc_html( $title ),
			esc_html( $size ),
			$mime ? ' · ' . esc_html( $mime ) : '',
			esc_html__( '下载', 'notion-wp' )
		);
	}

	/**
	 * 视频。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_video( $attrs ) {
		$url = isset( $attrs['url'] ) ? esc_url( (string) $attrs['url'] ) : '';
		if ( '' === $url ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '输入视频地址。', 'notion-wp' ) . '</div>';
		}
		$caption = isset( $attrs['caption'] ) ? (string) $attrs['caption'] : '';
		if ( false !== strpos( $url, 'youtube.com' ) || false !== strpos( $url, 'youtu.be' ) ) {
			$embed = '<iframe src="' . $url . '" loading="lazy" allowfullscreen></iframe>';
		} elseif ( false !== strpos( $url, 'vimeo.com' ) ) {
			$embed = '<iframe src="' . $url . '" loading="lazy" allowfullscreen></iframe>';
		} else {
			$embed = sprintf(
				'<video src="%1$s" controls%2$s%3$s%4$s preload="metadata"></video>',
				$url,
				! empty( $attrs['poster'] ) ? ' poster="' . esc_url( (string) $attrs['poster'] ) . '"' : '',
				! empty( $attrs['autoplay'] ) ? ' autoplay' : '',
				! empty( $attrs['loop'] ) ? ' loop' : ''
			);
		}
		return '<figure class="nwp-video">' . $embed . ( $caption ? '<figcaption>' . esc_html( $caption ) . '</figcaption>' : '' ) . '</figure>';
	}

	/**
	 * 音频。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_audio( $attrs ) {
		$url = isset( $attrs['url'] ) ? esc_url( (string) $attrs['url'] ) : '';
		if ( '' === $url ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '输入音频地址。', 'notion-wp' ) . '</div>';
		}
		$title = isset( $attrs['title'] ) ? (string) $attrs['title'] : '';
		return sprintf(
			'<figure class="nwp-audio">%1$s<audio src="%2$s" controls preload="metadata"></audio>%3$s</figure>',
			$title ? '<figcaption>' . esc_html( $title ) . '</figcaption>' : '',
			$url,
			''
		);
	}

	/**
	 * 嵌入。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_embed( $attrs ) {
		$url = isset( $attrs['url'] ) ? esc_url( (string) $attrs['url'] ) : '';
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '输入可嵌入的网页地址。', 'notion-wp' ) . '</div>';
		}
		$aspect  = isset( $attrs['aspect'] ) ? str_replace( ':', '-', sanitize_html_class( (string) $attrs['aspect'] ) ) : '16-9';
		$caption = isset( $attrs['caption'] ) ? (string) $attrs['caption'] : '';
		return sprintf(
			'<figure class="nwp-embed nwp-embed-%1$s"><iframe src="%2$s" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>%3$s</figure>',
			esc_attr( $aspect ),
			$url,
			$caption ? '<figcaption>' . esc_html( $caption ) . '</figcaption>' : ''
		);
	}

	/**
	 * 页面嵌入。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_page_embed( $attrs ) {
		$page_id = isset( $attrs['pageId'] ) ? (int) $attrs['pageId'] : 0;
		$post    = $page_id ? get_post( $page_id ) : null;
		if ( ! $post || ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $post->ID ) ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '页面不存在或无权查看。', 'notion-wp' ) . '</div>';
		}
		$show_excerpt = ! isset( $attrs['showExcerpt'] ) || $attrs['showExcerpt'];
		$show_cover   = ! isset( $attrs['showCover'] ) || $attrs['showCover'];
		$cover        = $show_cover ? get_the_post_thumbnail_url( $post, 'medium' ) : '';
		$type         = get_post_type_object( $post->post_type );
		return sprintf(
			'<a class="nwp-page-embed" href="%1$s">%2$s<div class="nwp-page-embed-body"><span class="nwp-page-embed-type">%3$s</span><strong class="nwp-page-embed-title">%4$s</strong>%5$s</div></a>',
			esc_url( get_permalink( $post ) ),
			$cover ? '<span class="nwp-page-embed-cover" style="background-image:url(' . esc_url( $cover ) . ')"></span>' : '',
			esc_html( $type ? $type->labels->singular_name : '' ),
			esc_html( $post->post_title ),
			$show_excerpt ? '<span class="nwp-page-embed-excerpt">' . esc_html( wp_trim_words( get_the_excerpt( $post ), 28, '…' ) ) . '</span>' : ''
		);
	}

	/**
	 * 时间线。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_timeline( $attrs ) {
		$items = self::parse_items( isset( $attrs['items'] ) ? $attrs['items'] : '[]' );
		if ( empty( $items ) ) {
			return '';
		}
		$tone = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'blue';
		$out  = '';
		foreach ( $items as $item ) {
			$date  = isset( $item[0] ) ? (string) $item[0] : '';
			$title = isset( $item[1] ) ? (string) $item[1] : '';
			$desc  = isset( $item[2] ) ? (string) $item[2] : '';
			$out  .= sprintf(
				'<li class="nwp-timeline-item"><span class="nwp-timeline-dot" aria-hidden="true"></span><div class="nwp-timeline-body"><time class="nwp-timeline-date">%1$s</time><strong class="nwp-timeline-title">%2$s</strong><p class="nwp-timeline-desc">%3$s</p></div></li>',
				esc_html( $date ),
				esc_html( $title ),
				esc_html( $desc )
			);
		}
		return sprintf( '<ol class="nwp-timeline nwp-timeline-%1$s">%2$s</ol>', esc_attr( $tone ), $out );
	}

	/**
	 * 卡片网格。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_card_grid( $attrs ) {
		$cards = self::parse_items( isset( $attrs['cards'] ) ? $attrs['cards'] : '[]' );
		if ( empty( $cards ) ) {
			return '';
		}
		$columns = isset( $attrs['columns'] ) ? max( 2, min( 4, (int) $attrs['columns'] ) ) : 3;
		$out = '';
		foreach ( $cards as $card ) {
			$title = isset( $card[0] ) ? (string) $card[0] : '';
			$text  = isset( $card[1] ) ? (string) $card[1] : '';
			$url   = isset( $card[2] ) && '' !== $card[2] ? esc_url( (string) $card[2] ) : '';
			$image = isset( $card[3] ) && '' !== $card[3] ? esc_url( (string) $card[3] ) : '';
			$inner = ( $image ? '<span class="nwp-card-image" style="background-image:url(' . $image . ')"></span>' : '' ) .
				'<span class="nwp-card-title">' . esc_html( $title ) . '</span><span class="nwp-card-text">' . esc_html( $text ) . '</span>';
			$out  .= $url ? '<a class="nwp-card" href="' . $url . '">' . $inner . '</a>' : '<div class="nwp-card">' . $inner . '</div>';
		}
		return sprintf( '<div class="nwp-card-grid" style="--nwp-card-columns:%1$d">%2$s</div>', $columns, $out );
	}

	/**
	 * 分步引导。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_steps( $attrs ) {
		$items = self::parse_items( isset( $attrs['items'] ) ? $attrs['items'] : '[]' );
		if ( empty( $items ) ) {
			return '';
		}
		$numbered = ! isset( $attrs['numbered'] ) || $attrs['numbered'];
		$tag = $numbered ? 'ol' : 'ul';
		$out = '';
		foreach ( $items as $item ) {
			$out .= sprintf(
				'<li class="nwp-step"><strong class="nwp-step-title">%1$s</strong><span class="nwp-step-text">%2$s</span></li>',
				esc_html( isset( $item[0] ) ? (string) $item[0] : '' ),
				esc_html( isset( $item[1] ) ? (string) $item[1] : '' )
			);
		}
		return sprintf( '<%1$s class="nwp-steps">%2$s</%1$s>', $tag, $out );
	}

	/**
	 * 进度条。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_progress( $attrs ) {
		$value = isset( $attrs['value'] ) ? (int) $attrs['value'] : 0;
		$max   = max( 1, isset( $attrs['max'] ) ? (int) $attrs['max'] : 100 );
		$label = isset( $attrs['label'] ) ? (string) $attrs['label'] : '';
		$tone  = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'blue';
		$pct   = max( 0, min( 100, (int) round( $value / $max * 100 ) ) );
		return sprintf(
			'<div class="nwp-progress nwp-progress-%1$s"><div class="nwp-progress-label">%2$s<span class="nwp-progress-value">%3$d%%</span></div><div class="nwp-progress-track" role="progressbar" aria-valuenow="%3$d" aria-valuemin="0" aria-valuemax="100"><span class="nwp-progress-bar" style="width:%3$d%%"></span></div></div>',
			esc_attr( $tone ),
			$label ? esc_html( $label ) : '',
			$pct
		);
	}

	/**
	 * 徽标。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_badge( $attrs ) {
		$text = isset( $attrs['text'] ) ? (string) $attrs['text'] : '';
		$tone = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'blue';
		$icon = isset( $attrs['icon'] ) ? (string) $attrs['icon'] : '';
		return sprintf(
			'<span class="nwp-badge nwp-badge-%1$s">%2$s%3$s</span>',
			esc_attr( $tone ),
			$icon ? '<span aria-hidden="true">' . esc_html( $icon ) . '</span>' : '',
			esc_html( $text )
		);
	}

	/**
	 * 首屏横幅。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_hero( $attrs ) {
		$title      = isset( $attrs['title'] ) ? (string) $attrs['title'] : '';
		$subtitle   = isset( $attrs['subtitle'] ) ? (string) $attrs['subtitle'] : '';
		$button     = isset( $attrs['buttonText'] ) ? (string) $attrs['buttonText'] : '';
		$url        = isset( $attrs['buttonUrl'] ) ? esc_url( (string) $attrs['buttonUrl'] ) : '';
		$image      = isset( $attrs['imageUrl'] ) ? esc_url( (string) $attrs['imageUrl'] ) : '';
		$align      = isset( $attrs['align'] ) ? sanitize_html_class( (string) $attrs['align'] ) : 'center';
		$style      = $image ? ' style="background-image:linear-gradient(rgba(0,0,0,.35),rgba(0,0,0,.35)),url(' . $image . ')"' : '';
		$button_html = ( $button && $url ) ? '<a class="nwp-btn nwp-btn-white nwp-btn-large" href="' . $url . '">' . esc_html( $button ) . '</a>' : '';
		return sprintf(
			'<section class="nwp-hero nwp-hero-%1$s"%2$s><div class="nwp-hero-inner"><h1 class="nwp-hero-title">%3$s</h1>%4$s%5$s</div></section>',
			esc_attr( $align ),
			$style,
			esc_html( $title ),
			$subtitle ? '<p class="nwp-hero-subtitle">' . esc_html( $subtitle ) . '</p>' : '',
			$button_html
		);
	}

	/**
	 * 统计数字。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_stats( $attrs ) {
		$items = self::parse_items( isset( $attrs['items'] ) ? $attrs['items'] : '[]' );
		if ( empty( $items ) ) {
			return '';
		}
		$out = '';
		foreach ( $items as $item ) {
			$out .= sprintf(
				'<div class="nwp-stat"><strong class="nwp-stat-value">%1$s</strong><span class="nwp-stat-label">%2$s</span></div>',
				esc_html( isset( $item[0] ) ? (string) $item[0] : '' ),
				esc_html( isset( $item[1] ) ? (string) $item[1] : '' )
			);
		}
		return '<div class="nwp-stats">' . $out . '</div>';
	}

	/**
	 * 常见问题。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_faq( $attrs ) {
		$items = self::parse_items( isset( $attrs['items'] ) ? $attrs['items'] : '[]' );
		if ( empty( $items ) ) {
			return '';
		}
		$out = '';
		foreach ( $items as $item ) {
			$out .= sprintf(
				'<details class="nwp-faq-item"><summary class="nwp-faq-q">%1$s</summary><div class="nwp-faq-a">%2$s</div></details>',
				esc_html( isset( $item[0] ) ? (string) $item[0] : '' ),
				esc_html( isset( $item[1] ) ? (string) $item[1] : '' )
			);
		}
		return '<div class="nwp-faq">' . $out . '</div>';
	}

	/**
	 * 价格方案。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_pricing( $attrs ) {
		$plans = self::parse_items( isset( $attrs['plans'] ) ? $attrs['plans'] : '[]' );
		if ( empty( $plans ) ) {
			return '';
		}
		$out = '';
		foreach ( $plans as $plan ) {
			$name     = isset( $plan[0] ) ? (string) $plan[0] : '';
			$price    = isset( $plan[1] ) ? (string) $plan[1] : '';
			$period   = isset( $plan[2] ) ? (string) $plan[2] : '';
			$features = isset( $plan[3] ) ? array_filter( array_map( 'trim', explode( ',', (string) $plan[3] ) ) ) : array();
			$url      = isset( $plan[4] ) && '' !== $plan[4] ? esc_url( (string) $plan[4] ) : '';
			$feat_html = '';
			foreach ( $features as $feature ) {
				$feat_html .= '<li>' . esc_html( $feature ) . '</li>';
			}
			$out .= sprintf(
				'<div class="nwp-pricing-plan"><h3 class="nwp-pricing-name">%1$s</h3><p class="nwp-pricing-price">%2$s<small>%3$s</small></p><ul class="nwp-pricing-features">%4$s</ul>%5$s</div>',
				esc_html( $name ),
				esc_html( $price ),
				esc_html( $period ),
				$feat_html,
				$url ? '<a class="nwp-btn nwp-btn-blue" href="' . $url . '">' . esc_html__( '选择', 'notion-wp' ) . '</a>' : ''
			);
		}
		return '<div class="nwp-pricing">' . $out . '</div>';
	}

	/**
	 * 用户评价。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_testimonial( $attrs ) {
		$quote  = isset( $attrs['quote'] ) ? (string) $attrs['quote'] : '';
		$author = isset( $attrs['author'] ) ? (string) $attrs['author'] : '';
		$role   = isset( $attrs['role'] ) ? (string) $attrs['role'] : '';
		$avatar = isset( $attrs['avatar'] ) ? esc_url( (string) $attrs['avatar'] ) : '';
		$tone   = isset( $attrs['tone'] ) ? sanitize_html_class( (string) $attrs['tone'] ) : 'gray';
		return sprintf(
			'<figure class="nwp-testimonial nwp-testimonial-%1$s"><blockquote class="nwp-testimonial-quote">%2$s</blockquote><figcaption class="nwp-testimonial-author">%3$s<span class="nwp-testimonial-meta"><strong>%4$s</strong>%5$s</span></figcaption></figure>',
			esc_attr( $tone ),
			esc_html( $quote ),
			$avatar ? '<img src="' . $avatar . '" alt="" loading="lazy" />' : '',
			esc_html( $author ),
			$role ? '<small>' . esc_html( $role ) . '</small>' : ''
		);
	}

	/**
	 * 图标。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_icon( $attrs ) {
		$emoji = isset( $attrs['emoji'] ) ? (string) $attrs['emoji'] : '✨';
		$size  = isset( $attrs['size'] ) ? max( 12, min( 160, (int) $attrs['size'] ) ) : 32;
		$link  = isset( $attrs['link'] ) ? esc_url( (string) $attrs['link'] ) : '';
		$icon  = '<span class="nwp-icon" style="font-size:' . $size . 'px;line-height:1;" aria-hidden="true">' . esc_html( $emoji ) . '</span>';
		return $link ? '<a class="nwp-icon-link" href="' . $link . '">' . $icon . '</a>' : $icon;
	}

	/**
	 * 封面。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_cover( $attrs ) {
		$image    = isset( $attrs['imageUrl'] ) ? esc_url( (string) $attrs['imageUrl'] ) : '';
		$title    = isset( $attrs['title'] ) ? (string) $attrs['title'] : '';
		$subtitle = isset( $attrs['subtitle'] ) ? (string) $attrs['subtitle'] : '';
		$overlay  = isset( $attrs['overlay'] ) ? max( 0, min( 90, (int) $attrs['overlay'] ) ) : 30;
		$height   = isset( $attrs['height'] ) ? max( 80, min( 600, (int) $attrs['height'] ) ) : 240;
		if ( '' === $image && '' === trim( $title ) ) {
			return '';
		}
		return sprintf(
			'<section class="nwp-cover" style="min-height:%1$dpx;%2$s"><div class="nwp-cover-overlay" style="background:rgba(0,0,0,.%3$d)"></div><div class="nwp-cover-content"><h1 class="nwp-cover-title">%4$s</h1>%5$s</div></section>',
			$height,
			$image ? 'background-image:url(' . $image . ')' : '',
			(int) round( $overlay / 10 ),
			esc_html( $title ),
			$subtitle ? '<p class="nwp-cover-subtitle">' . esc_html( $subtitle ) . '</p>' : ''
		);
	}

	/**
	 * 同步块：渲染源页面正文。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_synced( $attrs ) {
		$ref_id = isset( $attrs['refId'] ) ? (int) $attrs['refId'] : 0;
		$post   = $ref_id ? get_post( $ref_id ) : null;
		if ( ! $post || ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $post->ID ) ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '同步源不存在或无权查看。', 'notion-wp' ) . '</div>';
		}
		return '<div class="nwp-synced" data-nwp-synced="' . (int) $post->ID . '">' . do_blocks( $post->post_content ) . '</div>';
	}

	/**
	 * 页面图标。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_page_icon( $attrs ) {
		$icon = get_post_meta( get_the_ID(), '_nwp_icon', true );
		if ( ! $icon ) {
			return '';
		}
		$size = isset( $attrs['size'] ) ? max( 12, min( 160, (int) $attrs['size'] ) ) : 64;
		return '<span class="nwp-page-icon" style="font-size:' . (int) $size . 'px;line-height:1;" aria-hidden="true">' . esc_html( $icon ) . '</span>';
	}

	/**
	 * Mermaid 图表。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_diagram( $attrs ) {
		$code = isset( $attrs['code'] ) ? (string) $attrs['code'] : '';
		if ( '' === trim( $code ) ) {
			return '<div class="nwp-block-placeholder">' . esc_html__( '输入 Mermaid 代码。', 'notion-wp' ) . '</div>';
		}
		return '<div class="nwp-mermaid" data-nwp-mermaid><pre class="mermaid">' . esc_html( $code ) . '</pre></div>';
	}

	/**
	 * 最近文章。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_recent_posts( $attrs ) {
		$count = isset( $attrs['count'] ) ? max( 1, min( 20, (int) $attrs['count'] ) ) : 6;
		$columns = isset( $attrs['columns'] ) ? max( 2, min( 4, (int) $attrs['columns'] ) ) : 3;
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $count,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		if ( empty( $posts ) ) {
			return '';
		}
		$out = '';
		foreach ( $posts as $post ) {
			$out .= sprintf(
				'<a class="nwp-card nwp-recent-post" href="%1$s"><span class="nwp-card-title">%2$s</span><time class="nwp-card-text" datetime="%3$s">%4$s</time></a>',
				esc_url( get_permalink( $post ) ),
				esc_html( $post->post_title ),
				esc_attr( $post->post_date ),
				esc_html( mysql2date( get_option( 'date_format' ), $post->post_date ) )
			);
		}
		return sprintf( '<div class="nwp-card-grid" style="--nwp-card-columns:%1$d">%2$s</div>', $columns, $out );
	}

	/**
	 * 作者卡片。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_author_card( $attrs ) {
		$post = get_post();
		if ( ! $post ) {
			return '';
		}
		$author = get_userdata( (int) $post->post_author );
		if ( ! $author ) {
			return '';
		}
		$count = count_user_posts( (int) $author->ID, 'post', true );
		$bio   = get_the_author_meta( 'description', (int) $author->ID );
		return sprintf(
			'<div class="nwp-author-card"><img src="%1$s" alt="%2$s" loading="lazy" /><div><strong class="nwp-author-name">%2$s</strong>%3$s%4$s</div></div>',
			esc_url( get_avatar_url( (int) $author->ID, array( 'size' => 96 ) ) ),
			esc_html( $author->display_name ),
			( ! isset( $attrs['showBio'] ) || $attrs['showBio'] ) && $bio ? '<p class="nwp-author-bio">' . esc_html( $bio ) . '</p>' : '',
			( ! isset( $attrs['showCount'] ) || $attrs['showCount'] ) ? '<p class="nwp-author-count">' . esc_html( sprintf( _n( '%s 篇文章', '%s 篇文章', $count, 'notion-wp' ), number_format_i18n( $count ) ) ) . '</p>' : ''
		);
	}

	/**
	 * 阅读进度（按字数估算）。
	 *
	 * @param array $attrs 属性.
	 * @return string
	 */
	public static function render_reading_progress( $attrs ) {
		$post = get_post();
		$words = $post ? ( str_word_count( wp_strip_all_tags( $post->post_content ) ) + ( mb_strlen( wp_strip_all_tags( $post->post_content ) ) / 2 ) ) : 0;
		$words = (int) $words;
		$minutes = max( 1, (int) ceil( $words / 400 ) );
		$label = isset( $attrs['label'] ) && '' !== $attrs['label'] ? (string) $attrs['label'] : sprintf( __( '预计阅读 %d 分钟', 'notion-wp' ), $minutes );
		return sprintf(
			'<div class="nwp-reading-progress" data-nwp-reading-progress><span class="nwp-reading-label">%1$s</span><span class="nwp-reading-bar"><span></span></span></div>',
			esc_html( $label )
		);
	}

	/* ---------------------------------------------------------------------
	 * 解析助手
	 * ------------------------------------------------------------------- */

	/**
	 * 解析多行文本为二维数组。
	 *
	 * @param string $text 文本。
	 * @param int    $min  最少列数。
	 * @return array<int, string[]>
	 */
	protected static function parse_lines( $text, $min = 1 ) {
		$text = (string) $text;
		if ( '' === trim( $text ) ) {
			return array();
		}
		$rows = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$cells = array_map( 'trim', explode( '|', $line ) );
			while ( count( $cells ) < $min ) {
				$cells[] = '';
			}
			$rows[] = $cells;
		}
		return $rows;
	}

	/**
	 * 解析列表项：优先 JSON，否则按行解析。
	 *
	 * @param string $raw 原始值。
	 * @param int    $min  最少列数。
	 * @return array<int, array>
	 */
	protected static function parse_items( $raw, $min = 2 ) {
		$raw = (string) $raw;
		if ( '' === trim( $raw ) ) {
			return array();
		}
		if ( '[' === substr( ltrim( $raw ), 0, 1 ) ) {
			$decoded = json_decode( $raw, true );
			if ( is_array( $decoded ) ) {
				$out = array();
				foreach ( $decoded as $item ) {
					if ( is_array( $item ) ) {
						$out[] = array_values( $item );
					} else {
						$out[] = array( (string) $item );
					}
				}
				return $out;
			}
		}
		return self::parse_lines( $raw, $min );
	}
}

/**
 * 前台条件加载扩展区块样式：只在正文含扩展区块时加载（省服务器资源）。
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || empty( $post->post_content ) ) {
			return;
		}
		if ( preg_match( '/<!--\s*wp:notion-wp\//', $post->post_content ) ) {
			wp_enqueue_style( 'notion-wp-blocks-extended', NOTION_WP_URL . 'assets/css/blocks-extended.css', array(), NOTION_WP_VERSION );
		}
		if ( is_singular( 'nwp_database' ) || has_block( 'notion-wp/database', $post ) ) {
			wp_register_style( 'notion-wp-fullcalendar', NOTION_WP_URL . 'assets/vendor/fullcalendar/index.global.min.css', array(), '6.1.15' );
			wp_register_script( 'notion-wp-fullcalendar', NOTION_WP_URL . 'assets/vendor/fullcalendar/index.global.min.js', array(), '6.1.15', true );
			wp_register_script( 'notion-wp-calendar-enhance', NOTION_WP_URL . 'assets/js/calendar-enhance.js', array( 'notion-wp-fullcalendar' ), NOTION_WP_VERSION, true );
			wp_enqueue_style( 'notion-wp-fullcalendar' );
			wp_enqueue_script( 'notion-wp-calendar-enhance' );
			wp_register_script( 'notion-wp-chartjs', NOTION_WP_URL . 'assets/vendor/chartjs/chart.umd.min.js', array(), '4.4.1', true );
			wp_register_script( 'notion-wp-chart-enhance', NOTION_WP_URL . 'assets/js/chart-enhance.js', array( 'notion-wp-chartjs' ), NOTION_WP_VERSION, true );
			wp_enqueue_script( 'notion-wp-chart-enhance' );
		}
		if ( has_block( 'notion-wp/diagram', $post ) ) {
			wp_register_script( 'notion-wp-mermaid', NOTION_WP_URL . 'assets/vendor/mermaid/mermaid.min.js', array(), '10.9.1', true );
			wp_register_script( 'notion-wp-mermaid-init', NOTION_WP_URL . 'assets/js/mermaid-init.js', array( 'notion-wp-mermaid' ), NOTION_WP_VERSION, true );
			wp_enqueue_script( 'notion-wp-mermaid-init' );
		}
		if ( has_block( 'notion-wp/whiteboard', $post ) ) {
			wp_register_script( 'notion-wp-whiteboard-live', NOTION_WP_URL . 'assets/js/whiteboard-live.js', array(), NOTION_WP_VERSION, true );
			wp_localize_script(
				'notion-wp-whiteboard-live',
				'NWP_WHITEBOARD',
				array( 'restUrl' => esc_url_raw( rest_url( NOTION_WP_REST_NS . '/' ) ) )
			);
			wp_enqueue_script( 'notion-wp-whiteboard-live' );
		}
	}
);
