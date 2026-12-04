<?php
/**
 * 反向链接：解析正文中的页面链接与内链，建立 target → source 索引（F-0028 / §6.5）。
 *
 * 解析来源：notion-wp/page-link 块（postId）、带 data-nwp-link 的 <a>、
 * 站内普通链接（按 permalink 匹配 post ID）。保存时写库，渲染时只读。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Backlinks {

	/**
	 * 挂载钩子。
	 */
	public function register() {
	}

	/**
	 * 解析并存储一行的反向链接。
	 *
	 * @param int $post_id 来源内容。
	 */
	public static function parse_and_store( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || '' === $post->post_content ) {
			return;
		}

		$target_ids = array();

		// 1) page-link 块：postId="123"。
		if ( preg_match_all( '/"postId"\s*:\s*"?(\d+)"?/', $post->post_content, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$target_ids[] = (int) $id;
			}
		}

		// 2) 内联提及：data-nwp-link="123"。
		if ( preg_match_all( '/data-nwp-link="(\d+)"/', $post->post_content, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$target_ids[] = (int) $id;
			}
		}

		// 3) 站内普通链接（url_to_postid 有成本，限制数量）。
		if ( preg_match_all( '/href="(' . preg_quote( home_url(), '/' ) . '[^"]*)"/', $post->post_content, $matches ) && count( $matches[1] ) <= 30 ) {
			foreach ( $matches[1] as $url ) {
				$id = url_to_postid( html_entity_decode( $url, ENT_QUOTES ) );
				if ( $id ) {
					$target_ids[] = (int) $id;
				}
			}
		}

		$target_ids = array_values( array_unique( array_filter( $target_ids ) ) );

		// 全量替换 backlink 边（保存时全量解析，§6.5）。
		Notion_WP_Relations::set_related( $post_id, 'backlink', $target_ids, false );
	}

	/**
	 * 渲染"被以下内容引用"（权限过滤 + 时间倒序 + 最多 10 条，§6.5）。
	 *
	 * @param int $post_id 目标内容。
	 * @return string HTML（空串表示无）。
	 */
	public static function render_backlinks( $post_id ) {
		$edges = Notion_WP_Relations::get_reverse( $post_id, 'backlink', 10 );
		if ( empty( $edges ) ) {
			return '';
		}

		$user_id = get_current_user_id();
		$items   = array();
		foreach ( $edges as $edge ) {
			$source = get_post( $edge['from_id'] );
			if ( ! $source || ! Notion_WP_Permissions::user_can_read_post( $user_id, $edge['from_id'] ) ) {
				continue; // 反向链接只显示有权访问的来源（§6.5）。
			}
			$items[] = sprintf(
				'<li><a href="%s">%s</a><time>%s</time></li>',
				esc_url( get_permalink( $source ) ),
				esc_html( $source->post_title ),
				esc_html( Notion_WP_Properties::format_date_display( $source->post_modified, false ) )
			);
		}

		if ( empty( $items ) ) {
			return '';
		}

		return sprintf(
			'<section class="nwp-backlinks" aria-label="%s"><h2 class="nwp-backlinks-title">%s</h2><ul>%s</ul></section>',
			esc_attr__( '被引用', 'notion-wp' ),
			esc_html__( '被以下内容引用', 'notion-wp' ),
			implode( '', $items )
		);
	}
}
