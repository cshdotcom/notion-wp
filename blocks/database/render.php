<?php
/**
 * 数据库区块服务端渲染（F1.1：校验权限 → 读视图 → 首屏注入 → 全部转义）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

echo Notion_WP_Blocks::render_database_block( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 渲染器内部已转义。
