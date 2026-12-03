<?php
/**
 * 分类法注册（文档 §3 class-taxonomies.php）。
 *
 * 说明：select/multi_select/status 属性值存 postmeta + 索引表（轻量、可筛选，
 * 文档 F-0498 边界"用 meta 更轻"）；分类法层提供跨数据库通用的"标签"，
 * 用于原生归档页与 WP 标签生态（F-0548）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Taxonomies {

	const TAG_TAXONOMY = 'nwp_tag';

	/**
	 * 挂载钩子。
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_taxonomies' ), 6 );
	}

	/**
	 * 注册通用标签分类法（挂在全部受管 CPT 上）。
	 */
	public function register_taxonomies() {
		$object_types = array_keys( Notion_WP_Post_Types::managed_post_types() );

		// 绑定 post/page 的数据库同样可用。
		$databases = get_posts(
			array(
				'post_type'      => 'nwp_database',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $databases as $database_id ) {
			$post_type = Notion_WP_Post_Types::database_post_type( $database_id );
			if ( $post_type && post_type_exists( $post_type ) && ! in_array( $post_type, $object_types, true ) ) {
				$object_types[] = $post_type;
			}
		}

		if ( empty( $object_types ) ) {
			return;
		}

		register_taxonomy(
			self::TAG_TAXONOMY,
			$object_types,
			array(
				'labels'            => array(
					'name'          => __( '标签', 'notion-wp' ),
					'singular_name' => __( '标签', 'notion-wp' ),
					'search_items'  => __( '搜索标签', 'notion-wp' ),
					'all_items'     => __( '全部标签', 'notion-wp' ),
					'edit_item'     => __( '编辑标签', 'notion-wp' ),
					'update_item'   => __( '更新标签', 'notion-wp' ),
					'add_new_item'  => __( '添加标签', 'notion-wp' ),
					'not_found'     => __( '还没有标签。', 'notion-wp' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_admin_column' => true,
				'show_in_rest'      => true, // 分类法要注册 REST 支持（F-0222 边界）。
				'rewrite'           => array( 'slug' => 'nwp-tag' ),
			)
		);

		// 保证 object_type 关联（新建库后立即生效）。
		foreach ( $object_types as $post_type ) {
			register_taxonomy_for_object_type( self::TAG_TAXONOMY, $post_type );
		}
	}
}
