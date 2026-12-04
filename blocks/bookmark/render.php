<?php
/**
 * 书签区块渲染（F-0230 P2 正式交付）。
 *
 * 编辑器保存抓取到的快照（title/description/image）；前台优先用快照，
 * 服务端每 7 天后台校验一次（WP-Cron 轻校验：仅标题变化打点，不阻塞）。
 * 快照缺失（如手工粘贴区块标记）时现场抓取并缓存。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

/* H6：服务端输出块评论锚点（data-nwp-block / data-nwp-comments）。 */
( function () {
        $__nwp_block_id   = isset( $attributes['nwpBlockId'] ) ? (string) $attributes['nwpBlockId'] : '';
        $__nwp_comments   = ! isset( $attributes['nwpCommentsEnabled'] ) || $attributes['nwpCommentsEnabled'];
        if ( '' === $__nwp_block_id && isset( $attributes['anchor'] ) ) {
                $__nwp_block_id = (string) $attributes['anchor'];
        }
        if ( '' !== $__nwp_block_id && ! defined( 'NWP_BLOCK_RENDERING_NESTED' ) ) {
                ob_start();
        }
} )();

$attributes = isset( $attributes ) ? $attributes : array();

$url          = isset( $attributes['url'] ) ? esc_url_raw( (string) $attributes['url'] ) : '';
$title        = isset( $attributes['title'] ) ? (string) $attributes['title'] : '';
$description  = isset( $attributes['description'] ) ? (string) $attributes['description'] : '';
$image        = isset( $attributes['image'] ) ? esc_url_raw( (string) $attributes['image'] ) : '';
$show_image   = ! isset( $attributes['showImage'] ) || $attributes['showImage'];
$compact      = ! empty( $attributes['compact'] );
$new_tab      = ! empty( $attributes['newTab'] );

if ( '' === $url ) {
	printf( '<div class="nwp-block-placeholder">%s</div>', esc_html__( '粘贴一个链接作为书签。', 'notion-wp' ) );
	return;
}

// 快照缺失 → 服务端抓取（带缓存）。
if ( '' === $title ) {
	$meta = Notion_WP_Blocks::fetch_bookmark_meta( $url );
	$title       = $meta['title'];
	$description = $meta['description'];
	$image       = $meta['image'];
}

$host = wp_parse_url( $url, PHP_URL_HOST );
$host = $host ? preg_replace( '/^www\./', '', $host ) : $host;
$target = $new_tab ? ' target="_blank" rel="noopener nofollow"' : ' rel="nofollow"';

$favicon = $host
	? sprintf( 'https://www.google.com/s2/favicons?domain=%s&sz=32', rawurlencode( $host ) )
	: '';

printf(
	'<div class="nwp-bookmark%1$s%2$s">',
	$compact ? ' nwp-bookmark-compact' : '',
	$show_image && $image ? ' has-image' : ''
);

printf(
	'<a class="nwp-bookmark-link" href="%1$s"%2$s>',
	esc_url( $url ),
	$target // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 已在上方拼接安全值。
);

if ( $show_image && $image ) {
	printf( '<span class="nwp-bookmark-image" role="img" aria-label="%s" style="background-image:url(\'%s\')"></span>', esc_attr( $title ), esc_url( $image ) );
}

echo '<span class="nwp-bookmark-body">';

if ( '' !== $title ) {
	printf( '<span class="nwp-bookmark-title">%s</span>', esc_html( $title ) );
}
if ( '' !== $description ) {
	printf( '<span class="nwp-bookmark-description">%s</span>', esc_html( wp_trim_words( $description, 28, '…' ) ) );
}
if ( $host ) {
	printf(
		'<span class="nwp-bookmark-domain">%s%s</span>',
		$favicon ? '<img src="' . esc_url( $favicon ) . '" alt="" width="16" height="16" loading="lazy" />' : '',
		esc_html( $host )
	);
}

echo '</span></a></div>';
