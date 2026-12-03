<?php
/**
 * 模板按钮服务端渲染（F1.6：编辑器内插入；前台仅展示）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

echo Notion_WP_Blocks::render_template_button_block( $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 渲染器内部已转义。
