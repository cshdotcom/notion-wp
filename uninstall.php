<?php
/**
 * 卸载清理（文档 §5）。
 *
 * 默认保留数据；仅当设置 delete_data_on_uninstall 为真时才删除表、
 * option 与业务内容。多站点逐站处理。
 *
 * @package Notion_WP
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$settings = get_option( 'notion_wp_settings', array() );

/**
 * 单站清理。
 */
function notion_wp_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'notion_wp_settings', array() );
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return; // 用户选择保留数据。
	}

	// 1. 删除业务内容（受管 CPT 的行 + 数据库容器）。
	$option    = (array) get_option( 'notion_wp_post_types', array() );
	$post_ids  = array();
	foreach ( $option as $entry ) {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $entry['post_type'] ) );
		$post_ids = array_merge( $post_ids, array_map( 'intval', (array) $ids ) );
	}
	$databases = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'nwp_database' ) );
	$post_ids  = array_merge( $post_ids, array_map( 'intval', (array) $databases ) );

	foreach ( $post_ids as $post_id ) {
		wp_delete_post( $post_id, true );
	}

	// 2. 删除自定义表。
	$tables = array( 'nwp_views', 'nwp_index', 'nwp_relations', 'nwp_notifications', 'nwp_counters', 'nwp_templates' );
	foreach ( $tables as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- 表名来自白名单。
	}

	// 3. 删除 option。
	delete_option( 'notion_wp_settings' );
	delete_option( 'notion_wp_post_types' );
	delete_option( 'notion_wp_db_version' );
	delete_option( 'notion_wp_activated_at' );
	delete_option( 'notion_wp_activation_redirect' );

	// 4. 删除 transients。
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_nwp_%' OR option_name LIKE '_transient_timeout_nwp_%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

	// 5. 清对象缓存组。
	wp_cache_flush_group( 'notion-wp' );

	// 6. 清理 cron。
	wp_clear_scheduled_hook( 'nwp_daily_index_check' );
}

if ( is_multisite() ) {
	$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		notion_wp_uninstall_site();
		restore_current_blog();
	}
} else {
	notion_wp_uninstall_site();
}
