<?php
/**
 * 目录区块服务端渲染（F1.4：扫描 heading，复用已有锚点）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

$max_level = isset( $attributes['maxLevel'] ) ? (int) $attributes['maxLevel'] : 3;
$title     = isset( $attributes['title'] ) ? (string) $attributes['title'] : '';

echo Notion_WP_Blocks::render_toc( get_the_ID(), $max_level, $title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 渲染器内部已转义。
