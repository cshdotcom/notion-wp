<?php
/**
 * 页面链接区块服务端渲染（F1.2）。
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

echo Notion_WP_Blocks::render_page_link_block( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 渲染器内部已转义。
