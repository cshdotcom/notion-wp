<?php
/**
 * 短代码（文档 U2 F-0941~F-0944）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Shortcodes {

	/**
	 * 挂载钩子。
	 */
	public function register() {
		// H15：api.shortcode 关闭 → 短代码不再渲染（显示原文）。
		if ( ! nwp_feature_enabled( 'api.shortcode' ) ) {
			return;
		}
		add_shortcode( 'nwp_database', array( $this, 'database' ) );
		add_shortcode( 'nwp_page_link', array( $this, 'page_link' ) );
		add_shortcode( 'nwp_field', array( $this, 'field' ) );
		add_shortcode( 'nwp_toc', array( $this, 'toc' ) );
	}

	/**
	 * [nwp_database id="123" view="45"]
	 */
	public function database( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'view'  => 0,
				'compact' => 'no',
			),
			$atts,
			'nwp_database'
		);

		$id = (int) $atts['id'];
		if ( $id < 1 ) {
			return '';
		}

		return Notion_WP_Frontend::render_database(
			$id,
			(int) $atts['view'],
			array( 'compact' => 'yes' === $atts['compact'] )
		);
	}

	/**
	 * [nwp_page_link id="45"]（无权限时显示占位，F-0942）。
	 */
	public function page_link( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'      => 0,
				'variant' => 'card',
			),
			$atts,
			'nwp_page_link'
		);

		$post = get_post( (int) $atts['id'] );
		if ( ! $post ) {
			return '<span class="nwp-link-missing">' . esc_html__( '内容不可用', 'notion-wp' ) . '</span>';
		}
		if ( ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $post->ID ) ) {
			return '<span class="nwp-link-private">' . esc_html__( '私密内容', 'notion-wp' ) . '</span>';
		}

		if ( 'inline' === $atts['variant'] ) {
			return sprintf( '<a class="nwp-page-link" href="%s">%s</a>', esc_url( get_permalink( $post ) ), esc_html( $post->post_title ) );
		}

		return sprintf(
			'<a class="nwp-page-link nwp-page-link-card" href="%s"><span class="nwp-page-link-title">%s</span><span class="nwp-page-link-type">%s</span></a>',
			esc_url( get_permalink( $post ) ),
			esc_html( $post->post_title ),
			esc_html( get_post_type_object( $post->post_type ) ? get_post_type_object( $post->post_type )->labels->singular_name : $post->post_type )
		);
	}

	/**
	 * [nwp_field key="nwp_status"]（当前文章，只读，F-0943）。
	 */
	public function field( $atts ) {
		$atts = shortcode_atts(
			array(
				'key'    => '',
				'post_id' => 0,
			),
			$atts,
			'nwp_field'
		);

		$post_id = (int) $atts['post_id'] ?: get_the_ID();
		if ( ! $post_id || '' === $atts['key'] ) {
			return '';
		}

		$post_type   = get_post_type( $post_id );
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
		if ( ! $database_id ) {
			return '';
		}

		$registry = Notion_WP_Properties::registry( $database_id );
		$key      = sanitize_key( $atts['key'] );
		if ( ! isset( $registry[ $key ] ) ) {
			return '';
		}

		$prop  = $registry[ $key ];
		$value = Notion_WP_Properties::get_value( $post_id, $prop );
		return Notion_WP_Properties::render_value( $value, $prop );
	}

	/**
	 * [nwp_toc]（无标题返回空，F-0944）。
	 */
	public function toc( $atts ) {
		$atts = shortcode_atts(
			array(
				'max_level' => 3,
				'title'     => __( '目录', 'notion-wp' ),
			),
			$atts,
			'nwp_toc'
		);

		$html = Notion_WP_Blocks::render_toc( get_the_ID(), (int) $atts['max_level'], (string) $atts['title'] );
		return $html;
	}
}
