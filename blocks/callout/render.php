<?php
/**
 * 提示块服务端渲染（F1.3）。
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

$content = isset( $content ) ? $content : '';
echo Notion_WP_Blocks::render_callout_block( $attributes, $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内容由编辑器保存的区块 HTML + 渲染器转义。
