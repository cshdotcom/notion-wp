<?php
/**
 * 模板标签：供主题调用的公开函数（文档 F-0946）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'nwp_get_field' ) ) {
	/**
	 * 读取当前（或指定）内容的一个属性值（格式化 + 转义后的 HTML）。
	 *
	 * @param string   $key     属性 key。
	 * @param int|null $post_id 内容 ID（默认当前）。
	 * @return string 转义后的 HTML；属性不存在返回空串。
	 */
	function nwp_get_field( $key, $post_id = null ) {
		$post_id = $post_id ? (int) $post_id : get_the_ID();
		if ( ! $post_id ) {
			return '';
		}
		$post_type   = get_post_type( $post_id );
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
		if ( ! $database_id ) {
			return '';
		}
		$registry = Notion_WP_Properties::registry( $database_id );
		$key      = sanitize_key( (string) $key );
		if ( ! isset( $registry[ $key ] ) ) {
			return '';
		}
		$prop  = $registry[ $key ];
		$value = Notion_WP_Properties::get_value( $post_id, $prop );
		return Notion_WP_Properties::render_value( $value, $prop );
	}
}

if ( ! function_exists( 'nwp_the_field' ) ) {
	/**
	 * 输出一个属性值。
	 *
	 * @param string   $key     属性 key。
	 * @param int|null $post_id 内容 ID。
	 */
	function nwp_the_field( $key, $post_id = null ) {
		echo nwp_get_field( $key, $post_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_value 已转义。
	}
}

if ( ! function_exists( 'nwp_get_database' ) ) {
	/**
	 * 读取数据库配置（含视图）。
	 *
	 * @param int $database_id 库 ID。
	 * @return array|WP_Error {id,title,icon,post_type,properties,views,permalink}。
	 */
	function nwp_get_database( $database_id ) {
		$database = get_post( (int) $database_id );
		if ( ! $database || 'nwp_database' !== $database->post_type ) {
			return new WP_Error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ) );
		}
		return array(
			'id'         => (int) $database_id,
			'title'      => $database->post_title,
			'icon'       => get_post_meta( $database_id, '_nwp_icon', true ) ?: '📊',
			'post_type'  => Notion_WP_Post_Types::database_post_type( $database_id ),
			'properties' => Notion_WP_Properties::registry( $database_id ),
			'views'      => Notion_WP_Views::for_database( $database_id ),
			'permalink'  => get_permalink( $database ),
		);
	}
}

if ( ! function_exists( 'nwp_render_database' ) ) {
	/**
	 * 渲染一个数据库视图（主题模板用）。
	 *
	 * @param int $database_id 库 ID。
	 * @param int $view_id     视图 ID（0 = 默认）。
	 * @return string
	 */
	function nwp_render_database( $database_id, $view_id = 0 ) {
		return Notion_WP_Frontend::render_database( (int) $database_id, (int) $view_id );
	}
}

if ( ! function_exists( 'nwp_get_backlinks' ) ) {
	/**
	 * 读取反向链接（当前用户可见的来源）。
	 *
	 * @param int $post_id 内容 ID。
	 * @return array<int, array{id:int,title:string,url:string}>。
	 */
	function nwp_get_backlinks( $post_id ) {
		$edges = Notion_WP_Relations::get_reverse( (int) $post_id, 'backlink', 10 );
		$out   = array();
		foreach ( $edges as $edge ) {
			$source = get_post( $edge['from_id'] );
			if ( ! $source || ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $edge['from_id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'    => (int) $source->ID,
				'title' => $source->post_title,
				'url'   => get_permalink( $source ),
			);
		}
		return $out;
	}
}
