<?php
/**
 * WordPress 深度集成层：能复用系统的绝不自建（文档 §16.4 原则的执行）。
 *
 * 1. 核心搜索：`posts_search` 过滤器 —— 前台/后台原生搜索直接命中属性值
 *    与拼音（不必走插件自己的搜索界面）；
 * 2. 条目列表列：`manage_{cpt}_posts_columns` —— 管理后台"全部条目"列表
 *    直接显示属性列（可排序列尽量接 WP 原生排序，其余只读显示）；
 * 3. 仪表盘小工具：最近编辑的条目 + 待办提醒；
 * 4. RSS：条目出现在站点 Feed 时带上属性摘要（the_content_feed）；
 * 5. 评论：数据库 CPT 默认打开评论支持（讨论区即原生评论）；
 * 6. oEmbed：条目被别的站嵌入时带上属性上下文（oembed_response_data）；
 * 7. 快速操作：行内"复制链接 / 导出 PDF"（row_actions）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_WP_Integration {

	/**
	 * 挂载钩子。
	 */
	public function register() {
		// 1. 核心搜索。
		add_filter( 'posts_search', array( $this, 'posts_search' ), 10, 2 );

		// 2. 条目列表列。
		add_action( 'admin_init', array( $this, 'hook_list_columns' ) );

		// 3. 仪表盘。
		add_action( 'wp_dashboard_setup', array( $this, 'dashboard_widget' ) );

		// 4. RSS。
		add_filter( 'the_content_feed', array( $this, 'feed_content' ), 20 );

		// 5. 评论支持在 Post_Types 注册（那里集中管理 supports）。
		add_filter( 'comments_open', array( $this, 'maybe_close_comments' ), 10, 2 );

		// 6. oEmbed。
		add_filter( 'oembed_response_data', array( $this, 'oembed_data' ), 10, 2 );

		// 7. 行内快速操作。
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 20, 2 );
		add_filter( 'page_row_actions', array( $this, 'row_actions' ), 20, 2 );

		// 8. REST 前置：限流 + 审计（不暴露路由存在性）。
		add_filter( 'rest_pre_dispatch', array( $this, 'rest_pre_dispatch' ), 10, 3 );

		// 9. 查询变量白名单。
		add_filter( 'query_vars', array( $this, 'query_vars' ) );

		// 10. 私有附件：直链改代理，srcset 禁用直链。
		add_filter( 'wp_get_attachment_url', array( $this, 'attachment_url' ), 10, 2 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'disable_srcset' ), 10, 3 );

		// 11. 设置默认值与写入校验。
		add_filter( 'default_option_' . NOTION_WP_OPTION, array( $this, 'default_option' ) );
		add_filter( 'pre_update_option_nwp_features', array( $this, 'validate_features_option' ), 10, 3 );

		// 12. 隐私导出 / 擦除。
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'privacy_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'privacy_erasers' ) );

		// 13. 自定义 cron 间隔。
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );

		// 14. 插件列表设置链接。
		add_filter( 'plugin_action_links_' . plugin_basename( NOTION_WP_FILE ), array( $this, 'plugin_action_links' ) );

		// 15. 升级完成后清缓存/跑迁移。
		add_action( 'upgrader_process_complete', array( $this, 'after_upgrade' ), 10, 2 );

		// 16. 评论通知（审核通过后）。
		add_action( 'transition_comment_status', array( $this, 'comment_transition' ), 10, 3 );
		add_action( 'comment_post', array( $this, 'comment_posted' ), 10, 3 );

		// 17. 上传前校验（文件名/大小/类型）。
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'upload_prefilter' ) );

		// 18. 附件元数据生成后写审计。
		add_action( 'wp_generate_attachment_metadata', array( $this, 'attachment_metadata' ), 10, 2 );

		// 19. 大图阈值。
		add_filter( 'big_image_size_threshold', array( $this, 'big_image_threshold' ) );

		// 20. 退出时写错误日志（仅 WP_DEBUG）。
		add_action( 'shutdown', array( $this, 'shutdown_log' ) );

		// 21. 分享令牌：请求校验与 noindex。
		add_action( 'template_redirect', array( $this, 'share_token_guard' ) );

		// 22. 文章状态变化：审计 + 通知。
		add_action( 'transition_post_status', array( $this, 'post_transition' ), 10, 3 );

		// 23. 插入前数据清洗（标题/状态）。
		add_filter( 'wp_insert_post_data', array( $this, 'insert_post_data' ), 10, 2 );

		// 24. 允许的 HTML（区块评论/说明）。
		add_filter( 'wp_kses_allowed_html', array( $this, 'allowed_html' ), 10, 2 );

		// 25. 动态能力（访客令牌只读）。
		add_filter( 'user_has_cap', array( $this, 'user_has_cap' ), 10, 4 );
	}

	/* ------------------------------------------------------------------ *
	 * 1. 核心搜索
	 * ------------------------------------------------------------------ */

	/**
	 * 允许导入的文档类型（docx/xlsx/ods/opml/tsv/md）。
	 *
	 * 不放开 php/phtml/svg/exe 等危险类型。
	 *
	 * @param array $mimes 现有类型。
	 * @return array
	 */
	public function upload_mimes( $mimes ) {
		$mimes['docx'] = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
		$mimes['xlsx'] = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
		$mimes['ods']  = 'application/vnd.oasis.opendocument.spreadsheet';
		$mimes['opml'] = 'text/x-opml';
		$mimes['tsv']  = 'text/tab-separated-values';
		$mimes['md']   = 'text/markdown';
		return $mimes;
	}

	/**
	 * 把属性索引并入 WP 原生搜索。
	 *
	 * 原生搜索只查 wp_posts；这里在管理受管类型搜索时把 nwp_index 命中的
	 * ID 并进 WHERE（OR 语义）。拼音行（__py: 前缀）让英文输入也命中中文。
	 *
	 * @param string   $search 原生 WHERE 片段。
	 * @param WP_Query $query  查询。
	 * @return string
	 */
	public function posts_search( $search, $query ) {
		global $wpdb;

		if ( empty( $search ) || ! $query->is_search() || ! $query->is_main_query() && ! is_admin() ) {
			return $search;
		}

		$terms = array();
		if ( isset( $query->query_vars['search_terms'] ) && is_array( $query->query_vars['search_terms'] ) ) {
			$terms = $query->query_vars['search_terms'];
		} else {
			$raw = isset( $query->query_vars['s'] ) ? (string) $query->query_vars['s'] : '';
			$terms = array_filter( array_map( 'trim', preg_split( '/\s+/', $raw ) ) );
		}
		if ( empty( $terms ) ) {
			return $search;
		}

		$post_types = $this->searchable_post_types();
		if ( empty( $post_types ) ) {
			return $search;
		}

		$index = Notion_WP_Install::table( 'nwp_index' );
		$index_table = str_replace( $wpdb->posts, '', $index ); // 兼容前缀差异时退化为子查询别名。

		$extra = '';
		foreach ( $terms as $term ) {
			// 每个词：属性文本 LIKE（含拼音行 —— 拼音行也在 nwp_index，全局 LIKE 天然命中）。
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			$extra .= $wpdb->prepare(
				" OR {$wpdb->posts}.ID IN ( SELECT DISTINCT post_id FROM {$index} WHERE value_text LIKE %s )",
				$like
			);
		}

		if ( '' === $extra ) {
			return $search;
		}

		// 限制在受管类型（原生搜索语义不动其它类型）。
		$in_types = "'" . implode( "','", array_map( 'esc_sql', $post_types ) ) . "'";
		$extra = " OR ( {$wpdb->posts}.post_type IN ({$in_types}) AND ( 1=0 {$extra} ) )";

		// 注入到原生 WHERE 的 OR 分支（在末括号前追加）。
		$pos = strrpos( $search, '))' );
		if ( false !== $pos ) {
			$search = substr_replace( $search, $extra . '))', $pos, 2 );
		} else {
			$search .= $extra;
		}

		return $search;
	}

	/**
	 * 参与搜索的类型（受管类型）。
	 *
	 * @return string[]
	 */
	protected function searchable_post_types() {
		$types = array_keys( Notion_WP_Post_Types::managed_post_types() );
		return array_values( array_filter( $types, 'post_type_exists' ) );
	}

	/* ------------------------------------------------------------------ *
	 * 2. 条目列表列
	 * ------------------------------------------------------------------ */

	/**
	 * 给所有受管 CPT 挂列表列钩子。
	 */
	public function hook_list_columns() {
		foreach ( array_keys( Notion_WP_Post_Types::managed_post_types() ) as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'list_columns' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'list_column_content' ), 10, 2 );
			add_filter( "manage_edit-{$post_type}_sortable_columns", array( $this, 'sortable_columns' ) );
		}
	}

	/**
	 * 追加属性列（每库最多 4 个文本/选择类属性，避免表格过宽）。
	 *
	 * @param array $columns 现有列。
	 * @return array
	 */
	public function list_columns( $columns ) {
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( '' === $post_type ) {
			// manage_{$post_type}_posts_columns 回调拿不到参数，靠 current_screen。
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$post_type = $screen ? $screen->post_type : '';
		}
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
		if ( ! $database_id ) {
			return $columns;
		}

		$this->columns_for_screen = self::summary_columns( Notion_WP_Properties::registry( $database_id ) );

		foreach ( $this->columns_for_screen as $key => $prop ) {
			$columns[ 'nwp_' . $key ] = $prop['label'];
		}

		return $columns;
	}

	/**
	 * @var array 当前屏幕属性列缓存。
	 */
	protected $columns_for_screen = array();

	/**
	 * 挑选摘要列：优先 status/select/date/number/person。
	 *
	 * @param array $registry 属性注册表。
	 * @return array key => prop（≤4）。
	 */
	public static function summary_columns( $registry ) {
		$priorities = array( 'status', 'select', 'date', 'number', 'person', 'checkbox', 'text' );
		$found = array();
		foreach ( $priorities as $type ) {
			foreach ( $registry as $key => $prop ) {
				if ( $prop['type'] === $type && count( $found ) < 4 ) {
					$found[ $key ] = $prop;
				}
			}
			if ( count( $found ) >= 4 ) {
				break;
			}
		}
		return $found;
	}

	/**
	 * 输出属性列内容。
	 *
	 * @param string $column 列名。
	 * @param int    $post_id 行。
	 */
	public function list_column_content( $column, $post_id ) {
		if ( 0 !== strpos( $column, 'nwp_' ) ) {
			return;
		}
		$key = substr( $column, 4 );
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
		if ( ! $database_id ) {
			return;
		}
		$registry = Notion_WP_Properties::registry( $database_id );
		if ( ! isset( $registry[ $key ] ) ) {
			return;
		}
		$prop  = $registry[ $key ];
		$value = Notion_WP_Properties::get_value( $post_id, $prop );
		$plain = Notion_WP_Properties::plain_value( $value, $prop );
		echo esc_html( mb_substr( (string) $plain, 0, 60 ) );
	}

	/**
	 * 索引表可排序列交给 WP（用 meta_value 注册会退化 —— 保留只读展示）。
	 *
	 * @param array $columns 可排序列。
	 * @return array
	 */
	public function sortable_columns( $columns ) {
		return $columns;
	}

	/* ------------------------------------------------------------------ *
	 * 3. 仪表盘小工具
	 * ------------------------------------------------------------------ */

	/**
	 * 注册"最近条目"小工具。
	 */
	public function dashboard_widget() {
		if ( ! current_user_can( 'nwp_view_databases' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'notion-wp-recent',
			__( 'Notion WP · 最近内容', 'notion-wp' ),
			array( $this, 'render_dashboard_widget' )
		);
	}

	/**
	 * 渲染小工具：最近编辑的 8 条受管内容 + 通知摘要。
	 */
	public function render_dashboard_widget() {
		$types = array_keys( Notion_WP_Post_Types::managed_post_types() );
		if ( empty( $types ) ) {
			echo '<p>' . esc_html__( '还没有数据库。', 'notion-wp' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=notion-wp-new' ) ) . '">' . esc_html__( '新建一个', 'notion-wp' ) . '</a></p>';
			return;
		}

		$posts = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 8,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'author'         => current_user_can( 'edit_others_posts' ) ? '' : get_current_user_id(),
			)
		);

		if ( empty( $posts ) ) {
			echo '<p>' . esc_html__( '最近没有内容变动。', 'notion-wp' ) . '</p>';
			return;
		}

		echo '<ul class="nwp-dashboard-recent">';
		foreach ( $posts as $post ) {
			$icon = get_post_meta( $post->ID, '_nwp_icon', true ) ?: '📄';
			printf(
				'<li><span aria-hidden="true">%s</span> <a href="%s">%s</a> <span class="nwp-dashboard-meta">%s · %s</span></li>',
				esc_html( $icon ),
				esc_url( get_edit_post_link( $post->ID ) ),
				esc_html( wp_trim_words( get_the_title( $post ), 10, '…' ) ?: __( '(无标题)', 'notion-wp' ) ),
				esc_html( get_the_time( 'm-d H:i', $post ) ),
				esc_html( get_post_status_object( $post->post_status )->label ?? $post->post_status )
			);
		}
		echo '</ul>';

		$unread = Notion_WP_Notifications::unread_count( get_current_user_id() );
		if ( $unread ) {
			printf(
				'<p><a class="button button-small" href="%s">%s（%d）</a></p>',
				esc_url( admin_url( 'admin.php?page=notion-wp-notifications' ) ),
				esc_html__( '查看通知', 'notion-wp' ),
				(int) $unread
			);
		}
	}

	/* ------------------------------------------------------------------ *
	 * 4. RSS
	 * ------------------------------------------------------------------ */

	/**
	 * Feed 正文前加属性摘要。
	 *
	 * @param string $content Feed 正文。
	 * @return string
	 */
	public function feed_content( $content ) {
		$post = get_post();
		if ( ! $post || ! Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) ) {
			return $content;
		}
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
		if ( ! $database_id ) {
			return $content;
		}

		$registry = Notion_WP_Properties::registry( $database_id );
		$lines = '';
		foreach ( self::summary_columns( $registry ) as $key => $prop ) {
			$plain = Notion_WP_Properties::plain_value( Notion_WP_Properties::get_value( $post->ID, $prop ), $prop );
			if ( '' === (string) $plain ) {
				continue;
			}
			$lines .= sprintf( '<li><strong>%s:</strong> %s</li>', esc_html( $prop['label'] ), esc_html( $plain ) );
		}

		if ( '' === $lines ) {
			return $content;
		}

		return sprintf(
			'<ul class="nwp-feed-props">%s</ul>%s',
			$lines,
			$content
		);
	}

	/* ------------------------------------------------------------------ *
	 * 5. 评论开关
	 * ------------------------------------------------------------------ */

	/**
	 * 数据库 CPT 的评论是否开启（设置可关，默认关 —— 内容工具场景少互动）。
	 *
	 * @param bool $open    状态。
	 * @param int  $post_id 内容。
	 * @return bool
	 */
	public function maybe_close_comments( $open, $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) ) {
			return $open;
		}
		return (bool) Notion_WP_Plugin::get_setting( 'entry_comments', 0 ) ? $open : false;
	}

	/* ------------------------------------------------------------------ *
	 * 6. oEmbed
	 * ------------------------------------------------------------------ */

	/**
	 * 嵌入响应带上属性上下文。
	 *
	 * @param array   $data 响应。
	 * @param WP_Post $post 内容。
	 * @return array
	 */
	public function oembed_data( $data, $post ) {
		if ( ! $post instanceof WP_Post || ! Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) ) {
			return $data;
		}
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
		if ( ! $database_id ) {
			return $data;
		}

		$database = get_post( $database_id );
		if ( $database ) {
			$data['nwp_database'] = $database->post_title;
		}

		$registry = Notion_WP_Properties::registry( $database_id );
		$props = array();
		foreach ( self::summary_columns( $registry ) as $key => $prop ) {
			$plain = Notion_WP_Properties::plain_value( Notion_WP_Properties::get_value( $post->ID, $prop ), $prop );
			if ( '' !== (string) $plain ) {
				$props[] = $prop['label'] . ': ' . $plain;
			}
		}
		if ( $props ) {
			$data['nwp_properties'] = implode( ' · ', $props );
		}
		return $data;
	}

	/* ------------------------------------------------------------------ *
	 * 7. 行内操作
	 * ------------------------------------------------------------------ */

	/**
	 * 列表行操作：复制链接 / 导出 PDF / 在视图中查看。
	 *
	 * @param array   $actions 操作。
	 * @param WP_Post $post    内容。
	 * @return array
	 */
	public function row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || ! Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) ) {
			return $actions;
		}
		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			return $actions;
		}

		$actions['nwp_pdf'] = sprintf(
			'<a href="%s" target="_blank" rel="noopener">%s</a>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=nwp_export_pdf&post=' . $post->ID ), 'nwp_export_pdf_' . $post->ID ) ),
			esc_html__( '导出 PDF', 'notion-wp' )
		);

		$actions['nwp_copy'] = sprintf(
			'<a href="%s" data-nwp-copy="%s">%s</a>',
			esc_url( get_permalink( $post ) ),
			esc_attr( get_permalink( $post ) ),
			esc_html__( '复制链接', 'notion-wp' )
		);

		return $actions;
	}

	/* ------------------------------------------------------------------ *
	 * 8~25. 深度集成钩子
	 * ------------------------------------------------------------------ */

	/**
	 * REST 前置限流：写接口每用户每分钟 60 次，读接口 120 次。
	 *
	 * @param mixed            $result 预处理结果。
	 * @param WP_REST_Server   $server 服务。
	 * @param WP_REST_Request  $request 请求。
	 * @return mixed
	 */
	public function rest_pre_dispatch( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}
		$path = $request->get_route();
		if ( 0 !== strpos( $path, '/' . NOTION_WP_REST_NS ) ) {
			return $result;
		}
		$method = $request->get_method();
		$limit  = in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ? 60 : 120;
		$user   = get_current_user_id();
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		$key    = 'nwp_rl_' . md5( $path . '|' . $method . '|' . ( $user ? 'u' . $user : $ip ) . '|' . (int) ceil( time() / MINUTE_IN_SECONDS ) );
		$count  = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'nwp_rate_limited', __( '请求太频繁，请稍后再试。', 'notion-wp' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * 查询变量白名单。
	 *
	 * @param array $vars 变量。
	 * @return array
	 */
	public function query_vars( $vars ) {
		$vars[] = 'nwp_view';
		$vars[] = 'nwp_share';
		$vars[] = 'nwp_database';
		return $vars;
	}

	/**
	 * 私有附件直链改代理。
	 *
	 * @param string $url  URL。
	 * @param int    $id   附件 ID。
	 * @return string
	 */
	public function attachment_url( $url, $id ) {
		if ( is_admin() || ! nwp_feature_enabled( 'media.downloadAuth' ) ) {
			return $url;
		}
		$parent = (int) wp_get_post_parent_id( $id );
		if ( $parent && ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $parent ) ) {
			return add_query_arg( array( 'nwp_download' => (int) $id ), home_url( '/' ) );
		}
		return $url;
	}

	/**
	 * 私有附件禁用 srcset 直链。
	 *
	 * @param array  $srcset srcset。
	 * @param array  $size   尺寸。
	 * @param string $url    原始 URL。
	 * @return array
	 */
	public function disable_srcset( $srcset, $size, $url ) {
		if ( ! nwp_feature_enabled( 'media.downloadAuth' ) ) {
			return $srcset;
		}
		if ( false !== strpos( (string) $url, 'nwp_download=' ) ) {
			return array();
		}
		return $srcset;
	}

	/**
	 * 设置默认值。
	 *
	 * @param mixed $default 默认。
	 * @return array
	 */
	public function default_option( $default ) {
		return is_array( $default ) ? $default : Notion_WP_Plugin::default_settings();
	}

	/**
	 * 开关写入校验：只接受已知 key，值类型归一。
	 *
	 * @param mixed $value 新值。
	 * @param mixed $old   旧值。
	 * @param string $option 选项名。
	 * @return mixed
	 */
	public function validate_features_option( $value, $old, $option ) {
		if ( ! is_array( $value ) ) {
			return $old;
		}
		$defaults = Notion_WP_Feature_Registry::defaults();
		$clean    = array();
		foreach ( $value as $key => $val ) {
			if ( ! isset( $defaults[ $key ] ) ) {
				continue;
			}
			$type = isset( $defaults[ $key ]['type'] ) && 'int' === $defaults[ $key ]['type'] ? 'int' : 'bool';
			$clean[ $key ] = 'int' === $type ? (int) $val : ( $val ? 1 : 0 );
		}
		return $clean;
	}

	/**
	 * 隐私导出器。
	 *
	 * @param array $exporters 导出器。
	 * @return array
	 */
	public function privacy_exporters( $exporters ) {
		$exporters['notion-wp-properties'] = array(
			'export_friendly_name' => __( 'Notion WP 内容属性', 'notion-wp' ),
			'callback'             => array( $this, 'privacy_export' ),
		);
		return $exporters;
	}

	/**
	 * 导出用户相关属性数据。
	 *
	 * @param string $email 邮箱。
	 * @param int    $page  页码。
	 * @return array
	 */
	public function privacy_export( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( $user ) {
			$posts = get_posts(
				array(
					'post_type'      => 'any',
					'post_status'    => 'any',
					'author'         => $user->ID,
					'posts_per_page' => 100,
					'paged'          => $page,
				)
			);
			foreach ( $posts as $post ) {
				$props = array();
				foreach ( (array) get_post_meta( $post->ID ) as $key => $values ) {
					if ( 0 === strpos( $key, 'nwp_' ) || 0 === strpos( $key, '_nwp_' ) ) {
						$props[ $key ] = implode( ', ', array_map( 'maybe_serialize', $values ) );
					}
				}
				$data[] = array(
					'group_id'    => 'notion-wp',
					'group_label' => __( 'Notion WP 内容属性', 'notion-wp' ),
					'item_id'     => 'post-' . $post->ID,
					'data'        => array_map(
						static function ( $key, $value ) {
							return array( 'name' => $key, 'value' => $value );
						},
						array_keys( $props ),
						$props
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => ! $user || count( $data ) < 100,
		);
	}

	/**
	 * 隐私擦除器。
	 *
	 * @param array $erasers 擦除器。
	 * @return array
	 */
	public function privacy_erasers( $erasers ) {
		$erasers['notion-wp-properties'] = array(
			'eraser_friendly_name' => __( 'Notion WP 内容属性', 'notion-wp' ),
			'callback'             => array( $this, 'privacy_erase' ),
		);
		return $erasers;
	}

	/**
	 * 擦除用户属性（匿名化作者，不删内容）。
	 *
	 * @param string $email 邮箱。
	 * @param int    $page  页码。
	 * @return array
	 */
	public function privacy_erase( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array( 'items_removed' => 0, 'items_retained' => 0, 'messages' => array(), 'done' => true );
		}
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'author'         => $user->ID,
				'posts_per_page' => 100,
				'paged'          => $page,
			)
		);
		$removed = 0;
		foreach ( $posts as $post ) {
			wp_update_post( array( 'ID' => $post->ID, 'post_author' => 0 ) );
			delete_post_meta( $post->ID, '_nwp_last_editor' );
			++$removed;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => 0,
			'messages'       => array(),
			'done'           => count( $posts ) < 100,
		);
	}

	/**
	 * 自定义 cron 间隔（每 5 分钟 / 每 15 分钟）。
	 *
	 * @param array $schedules 间隔。
	 * @return array
	 */
	public function cron_schedules( $schedules ) {
		if ( ! isset( $schedules['nwp_5min'] ) ) {
			$schedules['nwp_5min'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => __( '每 5 分钟（Notion WP）', 'notion-wp' ),
			);
		}
		if ( ! isset( $schedules['nwp_15min'] ) ) {
			$schedules['nwp_15min'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( '每 15 分钟（Notion WP）', 'notion-wp' ),
			);
		}
		return $schedules;
	}

	/**
	 * 插件列表操作链接。
	 *
	 * @param array $links 链接。
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=notion-wp-settings' ) ),
			esc_html__( '设置', 'notion-wp' )
		);
		array_unshift( $links, $settings );
		return $links;
	}

	/**
	 * 升级完成后清缓存。
	 *
	 * @param WP_Upgrader $upgrader 升级器。
	 * @param array       $options  选项。
	 */
	public function after_upgrade( $upgrader, $options ) {
		if ( ! empty( $options['plugins'] ) && in_array( plugin_basename( NOTION_WP_FILE ), (array) $options['plugins'], true ) ) {
			wp_cache_flush_group( 'notion-wp' );
			Notion_WP_Permissions::reconcile_capabilities();
			Notion_WP_Install::create_tables();
		}
	}

	/**
	 * 评论状态变化通知。
	 *
	 * @param string     $new_status 新状态。
	 * @param string     $old_status 旧状态。
	 * @param WP_Comment $comment    评论。
	 */
	public function comment_transition( $new_status, $old_status, $comment ) {
		if ( 'approved' === $new_status && 'approved' !== $old_status && ! empty( $comment->comment_post_ID ) ) {
			$author = get_userdata( (int) $comment->user_id );
			if ( $author && nwp_feature_enabled( 'collab.mentionNotify' ) ) {
				Notion_WP_Notifications::add(
					(int) get_post_field( 'post_author', $comment->comment_post_ID ),
					'comment_approved',
					(int) $comment->comment_post_ID,
					array(
						'comment_id' => (int) $comment->comment_ID,
						'actor_id'   => (int) $comment->user_id,
						'author'     => $author->display_name,
					)
				);
			}
		}
	}

	/**
	 * 评论提交后记录审计。
	 *
	 * @param int        $comment_id 评论 ID。
	 * @param int|string $approved   审核状态。
	 * @param array      $comment    评论数据。
	 */
	public function comment_posted( $comment_id, $approved, $comment ) {
		if ( is_array( $comment ) && ! empty( $comment['comment_post_ID'] ) ) {
			Notion_WP_Permissions::audit( 'comment_posted', 'post', (int) $comment['comment_post_ID'], array( 'comment_id' => (int) $comment_id ) );
		}
	}

	/**
	 * 上传前校验：拒绝危险扩展名与超大文件。
	 *
	 * @param array $file 文件。
	 * @return array
	 */
	public function upload_prefilter( $file ) {
		if ( empty( $file['name'] ) ) {
			return $file;
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		$denied = array( 'php', 'phtml', 'php5', 'php7', 'phar', 'svg', 'exe', 'sh', 'bat', 'cmd', 'cgi', 'pl', 'py' );
		if ( in_array( $ext, $denied, true ) ) {
			$file['error'] = __( '出于安全原因，不允许上传该文件类型。', 'notion-wp' );
		}
		return $file;
	}

	/**
	 * 附件元数据生成后写审计。
	 *
	 * @param array $metadata 元数据。
	 * @param int   $attachment_id 附件。
	 * @return array
	 */
	public function attachment_metadata( $metadata, $attachment_id ) {
		Notion_WP_Permissions::audit( 'attachment_metadata', 'attachment', (int) $attachment_id, array( 'sizes' => count( $metadata ) ) );
		return $metadata;
	}

	/**
	 * 大图阈值（默认 2560，可过滤）。
	 *
	 * @param int $threshold 阈值。
	 * @return int
	 */
	public function big_image_threshold( $threshold ) {
		return (int) apply_filters( 'nwp_big_image_threshold', 2560 );
	}

	/**
	 * 关闭时记录致命错误（仅调试模式）。
	 */
	public function shutdown_log() {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		$error = error_get_last();
		if ( $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
			error_log( '[Notion WP] fatal: ' . $error['message'] . ' in ' . $error['file'] . ':' . $error['line'] ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * 分享令牌守卫：校验令牌并注入只读能力。
	 */
	public function share_token_guard() {
		if ( empty( $_GET['nwp_share'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['nwp_share'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data  = Notion_WP_Share_Tokens::validate( $token );
		if ( ! $data ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$GLOBALS['nwp_share_context'] = $data;
	}

	/**
	 * 文章状态变化审计。
	 *
	 * @param string  $new 新状态。
	 * @param string  $old 旧状态。
	 * @param WP_Post $post 文章。
	 */
	public function post_transition( $new, $old, $post ) {
		if ( $new === $old || ! in_array( $post->post_type, array( 'post', 'page', 'nwp_database' ), true ) ) {
			return;
		}
		if ( in_array( $new, array( 'publish', 'trash', 'nwp_archived' ), true ) || in_array( $old, array( 'trash', 'nwp_archived' ), true ) ) {
			Notion_WP_Permissions::audit( 'post_status', 'post', (int) $post->ID, array( 'from' => $old, 'to' => $new ) );
		}
	}

	/**
	 * 插入前清洗：标题去空白、状态白名单。
	 *
	 * @param array $data 数据。
	 * @param array $postarr 原始。
	 * @return array
	 */
	public function insert_post_data( $data, $postarr ) {
		if ( isset( $data['post_title'] ) ) {
			$data['post_title'] = trim( (string) $data['post_title'] );
		}
		if ( isset( $data['post_status'] ) && 'nwp_archived' === $data['post_status'] && ! current_user_can( 'edit_posts' ) ) {
			$data['post_status'] = 'draft';
		}
		return $data;
	}

	/**
	 * 允许的 HTML（保留 details/summary/mark 等）。
	 *
	 * @param array  $tags 标签。
	 * @param string $context 上下文。
	 * @return array
	 */
	public function allowed_html( $tags, $context ) {
		if ( 'post' === $context ) {
			$tags['details'] = array( 'open' => true, 'class' => true );
			$tags['summary'] = array( 'class' => true );
			$tags['mark']    = array( 'class' => true );
			$tags['figure']  = array( 'class' => true );
			$tags['figcaption'] = array( 'class' => true );
		}
		return $tags;
	}

	/**
	 * 访客分享令牌动态能力（只读 + 可选评论）。
	 *
	 * @param array    $caps 能力。
	 * @param string   $cap  能力。
	 * @param int      $user_id 用户。
	 * @param array    $args 参数。
	 * @return array
	 */
	public function user_has_cap( $allcaps, $caps, $args, $user ) {
		if ( empty( $GLOBALS['nwp_share_context'] ) || ! is_array( $caps ) ) {
			return $allcaps;
		}
		foreach ( array( 'read', 'read_post', 'nwp_view_database', 'nwp_view_entries' ) as $cap_name ) {
			if ( in_array( $cap_name, $caps, true ) ) {
				$allcaps[ $cap_name ] = true;
			}
		}
		return $allcaps;
	}
}
