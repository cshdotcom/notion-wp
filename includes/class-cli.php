<?php
/**
 * WP-CLI 命令（文档 U1 F-0931~F-0940）。
 *
 * 可脚本化：稳定输出、非零退出码、--dry-run、--yes，不用交互提问阻塞 CI。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notion WP 顶层命令：导入 / 导出 / 健康检查 / 迁移。
 *
 * 子命令：wp nwp db (list|create|delete)、wp nwp index rebuild、wp nwp cache flush。
 */
class Notion_WP_CLI {

	

	

	

	

	/**
	 * 导入 CSV / Markdown / JSON / DOCX。
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : 文件路径。
	 *
	 * --database=<id>
	 * : 目标数据库 ID。
	 *
	 * [--offset=<n>]
	 * : 从第 n 行开始（断点续跑）。
	 *
	 * ## EXAMPLES
	 *     wp nwp import data.csv --database=12
	 *
	 * @param array $args       位置参数。
	 * @param array $assoc_args 关联参数。
	 */
	public function import( $args, $assoc_args ) {
		if ( ! nwp_feature_enabled( 'api.cli' ) ) {
			WP_CLI::error( 'Notion WP CLI is disabled (api.cli).' );
		}
		$file = isset( $args[0] ) ? (string) $args[0] : '';
		$database_id = isset( $assoc_args['database'] ) ? (int) $assoc_args['database'] : 0;

		if ( ! $file || ! file_exists( $file ) ) {
			WP_CLI::error( 'File not found.' );
		}
		if ( ! $database_id ) {
			WP_CLI::error( '--database=<id> is required.' );
		}

		// DOCX 走专用导入器（Word → 区块）。
		if ( 'docx' === strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
			require_once NOTION_WP_DIR . 'includes/class-importer-docx.php';
			$importer = new Notion_WP_Importer_DOCX();
			$opened   = $importer->open( $file );
			if ( is_wp_error( $opened ) ) {
				WP_CLI::error( $opened->get_error_message() );
			}
			$result = $importer->import(
				$database_id,
				array(
					'author' => get_current_user_id(),
					'status' => isset( $assoc_args['status'] ) ? $assoc_args['status'] : 'draft',
				)
			);
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
			foreach ( $result['warnings'] as $warning ) {
				WP_CLI::warning( $warning );
			}
			WP_CLI::success( sprintf( 'DOCX imported as post #%d (title: %s, images: %d).', $result['post_id'], $result['title'], $result['images'] ) );
			return;
		}

		$result = Notion_WP_Importer::import_file(
			array(
				'tmp_name' => $file,
				'name'     => basename( $file ),
			),
			$database_id,
			array(
				'offset' => isset( $assoc_args['offset'] ) ? (int) $assoc_args['offset'] : 0,
				'author' => get_current_user_id(),
			)
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::line( sprintf( 'Total: %d | OK: %d | Failed: %d', $result['total'], $result['ok'], $result['failed'] ) );
		if ( ! empty( $result['errors'] ) ) {
			foreach ( array_slice( $result['errors'], 0, 20 ) as $error ) {
				WP_CLI::line( sprintf( '  Row %d (%s): %s', $error['row'], $error['field'] ?: '-', $error['reason'] ) );
			}
		}
		if ( isset( $result['next_offset'] ) && null !== $result['next_offset'] ) {
			WP_CLI::line( sprintf( 'More rows remain. Continue with --offset=%d', $result['next_offset'] ) );
		}
		WP_CLI::success( 'Import finished.' );
	}

	/**
	 * 导出数据库。
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : 数据库 ID。
	 *
	 * [--format=<format>]
	 * : csv|markdown|json|pdf。默认 csv。
	 *
	 * [--output=<file>]
	 * : 输出文件路径（默认 STDOUT）。
	 *
	 * ## EXAMPLES
	 *     wp nwp export 12 --format=csv > entries.csv
	 *
	 * @param array $args       位置参数。
	 * @param array $assoc_args 关联参数。
	 */
	public function export( $args, $assoc_args ) {
		if ( ! nwp_feature_enabled( 'api.cli' ) ) {
			WP_CLI::error( 'Notion WP CLI is disabled (api.cli).' );
		}
		$id     = isset( $args[0] ) ? (int) $args[0] : 0;
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'csv';

		if ( ! $id ) {
			WP_CLI::error( 'Database ID is required.' );
		}

		switch ( $format ) {
			case 'markdown':
				$content = Notion_WP_Exporter::to_markdown( $id );
				break;
			case 'json':
				$content = Notion_WP_Exporter::to_json( $id );
				break;
			case 'pdf':
				$pdf = Notion_WP_PDF::create();
				$pdf->set_footer( sprintf( '%s · {page}', get_bloginfo( 'name' ) ) );
				$pdf->render_database( $id );
				$content = $pdf->output();
				if ( ! $pdf->has_cjk_font() ) {
					WP_CLI::warning( 'CJK font missing — Chinese text will not render in the PDF.' );
				}
				break;
			default:
				$content = Notion_WP_Exporter::to_csv( $id );
		}

		if ( is_wp_error( $content ) ) {
			WP_CLI::error( $content->get_error_message() );
		}

		if ( ! empty( $assoc_args['output'] ) ) {
			file_put_contents( (string) $assoc_args['output'], (string) $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			WP_CLI::success( sprintf( 'Exported to %s', $assoc_args['output'] ) );
			return;
		}
		WP_CLI::line( (string) $content ); // 默认输出到 STDOUT（F-0936）。
	}

	

	/**
	 * 健康检查（人类可读表格）。
	 *
	 * ## EXAMPLES
	 *     wp nwp health
	 */
	public function health() {
		global $wpdb;

		WP_CLI::line( 'Notion WP ' . NOTION_WP_VERSION . ' health check' );
		WP_CLI::line( str_repeat( '-', 48 ) );

		foreach ( Notion_WP_Install::table_keys() as $key ) {
			$table  = $wpdb->prefix . $key;
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
			WP_CLI::line( sprintf( '%-40s %s', $table, $exists ? 'OK' : 'MISSING' ) );
		}

		$indexes = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Notion_WP_Install::table( 'nwp_index' ) );
		WP_CLI::line( sprintf( '%-40s %d', 'index rows', $indexes ) );

		$databases = count( Notion_WP_Post_Types::all_databases() );
		WP_CLI::line( sprintf( '%-40s %d', 'databases', $databases ) );

		$ai = Notion_WP_AI::is_configured() ? 'configured' : 'not configured';
		WP_CLI::line( sprintf( '%-40s %s', 'ai', $ai ) );

		$missing = Notion_WP_Install::missing_tables();
		if ( ! empty( $missing ) ) {
			WP_CLI::error( 'Some tables are missing. Deactivate and reactivate the plugin to rebuild.' );
		}
		WP_CLI::success( 'All checks passed.' );
	}

	/**
	 * 执行版本迁移。
	 *
	 * ## EXAMPLES
	 *     wp nwp migrate
	 */
	public function migrate() {
		$installed = (string) get_option( 'notion_wp_db_version', '' );
		if ( NOTION_WP_DB_VERSION === $installed ) {
			WP_CLI::success( 'Already at latest schema version ' . NOTION_WP_DB_VERSION . '.' );
			return;
		}
		Notion_WP_Install::upgrade( $installed );
		WP_CLI::success( sprintf( 'Migrated from %s to %s.', $installed ?: '(none)', NOTION_WP_DB_VERSION ) );
	}
}

/**
 * `wp nwp db` 子命令：数据库管理（F-0931~F-0933）。
 */
class Notion_WP_DB_Command {
/**
	 * 列出全部数据库配置与行数。
	 *
	 * ## EXAMPLES
	 *     wp nwp db list
	 *
	 * @subcommand list
	 */
	public function list() {
		$databases = Notion_WP_Post_Types::all_databases();
		if ( empty( $databases ) ) {
			WP_CLI::log( 'No databases found.' );
			return;
		}

		WP_CLI::line( sprintf( '%-6s %-24s %-20s %-8s %s', 'ID', 'TITLE', 'POST_TYPE', 'ENTRIES', 'STATUS' ) );
		foreach ( $databases as $database ) {
			WP_CLI::line(
				sprintf(
					'%-6d %-24s %-20s %-8d %s',
					$database['id'],
					mb_substr( $database['title'], 0, 24 ),
					$database['post_type'],
					$database['entries'],
					$database['status']
				)
			);
		}
	}

/**
	 * 创建数据库。
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : 数据库名称。
	 *
	 * [--type=<template>]
	 * : 模板：project|task|crm|content|book|meeting|blank。默认 blank。
	 *
	 * [--slug=<slug>]
	 * : 类型标识（nwp_ 前缀自动添加）。
	 *
	 * [--visibility=<visibility>]
	 * : publish|private。默认 private。
	 *
	 * [--sample]
	 * : 写入示例数据。
	 *
	 * ## EXAMPLES
	 *     wp nwp db create "网站改版" --type=project
	 *
	 * @subcommand create
	 *
	 * @param array $args       位置参数。
	 * @param array $assoc_args 关联参数。
	 */
	public function create( $args, $assoc_args ) {
		$name = isset( $args[0] ) ? (string) $args[0] : '';
		if ( '' === $name ) {
			WP_CLI::error( 'Database name is required.' );
		}

		$result = Notion_WP_Post_Types::create_database(
			array(
				'name'        => $name,
				'slug'        => isset( $assoc_args['slug'] ) ? $assoc_args['slug'] : '',
				'template'    => isset( $assoc_args['type'] ) ? $assoc_args['type'] : 'blank',
				'visibility'  => isset( $assoc_args['visibility'] ) ? $assoc_args['visibility'] : 'private',
				'sample_data' => ! empty( $assoc_args['sample'] ),
				'author'      => get_current_user_id(),
			)
		);

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() ); // 失败返回非零退出码（F-0932）。
		}
		WP_CLI::success( sprintf( 'Database created: ID %d, post type %s', $result['database_id'], $result['post_type'] ) );
	}

/**
	 * 删除数据库（默认 dry-run，--yes 才执行）。
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : 数据库 ID。
	 *
	 * [--mode=<mode>]
	 * : config（只删配置）|trash（行进回收站）|purge（彻底删除）。
	 *
	 * [--yes]
	 * : 确认执行。
	 *
	 * @subcommand delete
	 *
	 * @param array $args       位置参数。
	 * @param array $assoc_args 关联参数。
	 */
	public function delete( $args, $assoc_args ) {
		$id   = isset( $args[0] ) ? (int) $args[0] : 0;
		$mode = isset( $assoc_args['mode'] ) ? $assoc_args['mode'] : 'config';

		if ( ! $id ) {
			WP_CLI::error( 'Database ID is required.' );
		}
		if ( ! in_array( $mode, array( 'config', 'trash', 'purge' ), true ) ) {
			WP_CLI::error( 'Invalid mode. Use config|trash|purge.' );
		}

		WP_CLI::line( sprintf( 'Will delete database #%d with mode "%s".', $id, $mode ) );
		if ( empty( $assoc_args['yes'] ) ) {
			WP_CLI::confirm( 'Proceed? Use --yes to skip this prompt.' );
		}

		$result = Notion_WP_Post_Types::delete_database( $id, $mode );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::success( 'Database deleted.' );
	}
}

/**
 * `wp nwp index` 子命令：索引重建（F-0934）。
 */
class Notion_WP_Index_Command {
/**
	 * 重建索引表。
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : 只统计不写入。
	 *
	 * [--batch=<n>]
	 * : 每批数量。默认 100。
	 *
	 * ## EXAMPLES
	 *     wp nwp index rebuild --dry-run
	 *
	 * @subcommand rebuild
	 *
	 * @param array $args       位置参数。
	 * @param array $assoc_args 关联参数。
	 */
	public function rebuild( $args, $assoc_args ) {
		$batch   = isset( $assoc_args['batch'] ) ? (int) $assoc_args['batch'] : 100;
		$dry_run = ! empty( $assoc_args['dry-run'] );

		$offset = 0;
		$total_rebuilt = 0;
		while ( true ) {
			$report = Notion_WP_Index_Table::rebuild( $dry_run, $batch, $offset );
			$total_rebuilt += $report['rebuilt'];
			WP_CLI::line( sprintf( 'Batch at offset %d: %d entries %s.', $offset, $report['rebuilt'], $dry_run ? 'would be reindexed' : 'reindexed' ) );
			if ( $report['done'] ) {
				break;
			}
			$offset += $batch;
		}
		WP_CLI::success( sprintf( 'Index rebuild finished: %d entries.', $total_rebuilt ) );
	}
}

/**
 * `wp nwp cache` 子命令：缓存清理（F-0937）。
 */
class Notion_WP_Cache_Command {
/**
	 * 清理插件缓存（只清 nwp_* 键）。
	 *
	 * ## EXAMPLES
	 *     wp nwp cache flush
	 */
	public function flush() {
		wp_cache_flush_group( 'notion-wp' );
		global $wpdb;
		$deleted = $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_nwp_%' OR option_name LIKE '_transient_timeout_nwp_%'" );
		WP_CLI::success( sprintf( 'Plugin cache flushed (transients removed: %d).', (int) $deleted ) );
	}
}
