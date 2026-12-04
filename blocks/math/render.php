<?php
/**
 * 公式区块渲染（F-0088 KaTeX P1 边界的正式交付）。
 *
 * KaTeX 是浏览器端渲染；服务端输出可访问的原始表达式（data-expr）+
 * noscript 回退，前端脚本检测到本区块时加载本地 katex.min.js 排版。
 * 排版失败（语法错误）保留原文与错误提示，不白屏（F-0650 原则）。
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

$expression = isset( $attributes['expression'] ) ? (string) $attributes['expression'] : '';
$display    = ! isset( $attributes['display'] ) || $attributes['display'];
$source     = isset( $attributes['source'] ) ? (string) $attributes['source'] : '';

if ( '' === trim( $expression ) ) {
	printf( '<div class="nwp-block-placeholder">%s</div>', esc_html__( '输入 LaTeX 公式，例如 E = mc^2。', 'notion-wp' ) );
	return;
}

// 通知前端加载 KaTeX 资产（区块在正文里才 enqueue，按需加载 §10.3）。
wp_enqueue_style( 'notion-wp-katex' );
wp_enqueue_script( 'notion-wp-katex' );
wp_enqueue_script( 'notion-wp-frontend' );

printf(
	'<figure class="nwp-math%1$s" data-nwp-math="%2$s" data-display="%3$s"><span class="nwp-math-raw" aria-label="%4$s">%5$s</span><noscript>%5$s</noscript></figure>',
	$display ? ' nwp-math-display' : ' nwp-math-inline',
	esc_attr( $expression ),
	$display ? '1' : '0',
	esc_attr__( '数学公式', 'notion-wp' ),
	esc_html( $expression )
);

if ( '' !== $source ) {
	printf( '<figcaption class="nwp-math-source screen-reader-text">%s</figcaption>', esc_html( $source ) );
}
