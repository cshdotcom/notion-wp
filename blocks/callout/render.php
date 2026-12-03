<?php
/**
 * 提示块服务端渲染（F1.3）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

$content = isset( $content ) ? $content : '';
echo Notion_WP_Blocks::render_callout_block( $attributes, $content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内容由编辑器保存的区块 HTML + 渲染器转义。
