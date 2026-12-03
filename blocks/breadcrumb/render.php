<?php
/**
 * 面包屑区块服务端渲染（F1.5）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

echo Notion_WP_Blocks::render_breadcrumb_block( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 渲染器内部已转义。
