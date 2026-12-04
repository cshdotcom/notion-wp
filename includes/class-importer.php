<?php
/**
 * 导入器：CSV / Markdown / JSON（文档 §R F-0836~F-0850）。
 *
 * CSV：BOM 处理、GBK/GB18030 自动识别（可覆盖）、分隔符自动猜、
 * 字段映射、必填校验、逐行错误报告、dry-run 预览。
 * Markdown：front matter → 属性，正文 → 内容。
 * JSON：备份恢复。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Importer {

	const MAX_ROWS = 2000; // 单次导入上限（§10.4）。

	/**
	 * 挂载钩子。
	 */
	public function register() {
	}

	/**
	 * 导入文件（按扩展名分发）。
	 *
	 * @param array  $file        $_FILES 单项（tmp_name/name）。
	 * @param int    $database_id 目标库。
	 * @param array  $options     {mapping, dry_run, author, offset}。
	 * @return array|WP_Error 报告。
	 */
	public static function import_file( $file, $database_id, $options = array() ) {
		$path = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$name = isset( $file['name'] ) ? $file['name'] : '';
		if ( ! $path || ! file_exists( $path ) ) {
			return new WP_Error( 'nwp_bad_request', __( '上传的文件不可读。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		switch ( $ext ) {
			case 'csv':
			case 'tsv':
				if ( ! nwp_feature_enabled( 'io.importCsv' ) ) {
					return new WP_Error( 'nwp_forbidden', __( 'CSV 导入已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
				}
				return self::import_csv( $path, $database_id, $options );
			case 'md':
			case 'markdown':
				if ( ! nwp_feature_enabled( 'io.importMarkdown' ) ) {
					return new WP_Error( 'nwp_forbidden', __( 'Markdown 导入已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
				}
				return self::import_markdown( $path, $database_id, $options );
			case 'json':
				if ( ! nwp_feature_enabled( 'io.backup' ) ) {
					return new WP_Error( 'nwp_forbidden', __( 'JSON 备份导入已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
				}
				return self::import_json( $path, $database_id, $options );
			case 'xlsx':
				return Notion_WP_Importer_All_Formats::import_xlsx( $path, $database_id, $options );
			case 'xml':
				return Notion_WP_Importer_All_Formats::import_wxr( $path, $database_id, $options );
			case 'zip':
				return Notion_WP_Importer_All_Formats::import_notion_zip( $path, $database_id, $options );
			case 'html':
			case 'htm':
				return Notion_WP_Importer_All_Formats::import_html( $path, $database_id, $options );
			case 'docx':
				// DOCX → 行导入（区块转换见 Notion_WP_Importer_DOCX）。
				require_once NOTION_WP_DIR . 'includes/class-importer-docx.php';
				$importer = new Notion_WP_Importer_DOCX();
				$opened = $importer->open( $path );
				if ( is_wp_error( $opened ) ) {
					return $opened;
				}
				return $importer->import( $database_id, array(
					'author' => isset( $options['author'] ) ? $options['author'] : get_current_user_id(),
					'status' => 'draft',
				) );
			default:
				return new WP_Error(
					'nwp_bad_request',
					__( '支持的格式：CSV / TSV / Markdown / JSON / XLSX / DOCX / HTML / WXR(XML) / Notion ZIP。', 'notion-wp' ),
					array( 'status' => 400 )
				);
		}
	}

	/**
	 * 读取文件内容（BOM 剥离 + 编码识别，F-0844）。
	 *
	 * @param string $path 文件路径。
	 * @return string UTF-8 内容。
	 */
	protected static function read_contents( $path ) {
		$contents = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		// UTF-8 BOM。
		if ( 0 === strpos( $contents, "\xEF\xBB\xBF" ) ) {
			$contents = substr( $contents, 3 );
			return $contents;
		}
		// 编码识别：GBK/GB18030 → UTF-8。
		$encoding = mb_detect_encoding( $contents, array( 'UTF-8', 'GB18030', 'GBK', 'ASCII' ), true );
		if ( false === $encoding || 'UTF-8' !== $encoding ) {
			$converted = mb_convert_encoding( $contents, 'UTF-8', 'GB18030' );
			if ( false !== $converted && false !== mb_detect_encoding( $converted, 'UTF-8', true ) ) {
				return $converted;
			}
		}
		return $contents;
	}

	/**
	 * 猜 CSV 分隔符（F-0845）。
	 */
	protected static function sniff_delimiter( $first_line ) {
		$candidates = array( ',', ';', "\t", '|' );
		$best       = ',';
		$best_count = -1;
		foreach ( $candidates as $delimiter ) {
			$count = substr_count( $first_line, $delimiter );
			if ( $count > $best_count ) {
				$best       = $delimiter;
				$best_count = $count;
			}
		}
		return $best;
	}

	/**
	 * CSV 解析为行数组（fgetcsv，不用 explode，F6 之 4）。
	 *
	 * @param string $path 文件。
	 * @return array {headers: string[], rows: array[]} | WP_Error
	 */
	public static function parse_csv( $path ) {
		$contents = self::read_contents( $path );
		$lines    = preg_split( '/\r\n|\r|\n/', trim( $contents ) );
		if ( empty( $lines ) ) {
			return new WP_Error( 'nwp_bad_request', __( 'CSV 文件是空的。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		$delimiter = self::sniff_delimiter( $lines[0] );

		// 逐行 fputcsv 语义解析（借 tmp stream 保证引号内分隔符不误切）。
		$rows = array();
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		foreach ( $lines as $line ) {
			fwrite( $handle, $line . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		}
		rewind( $handle );
		while ( ( $row = fgetcsv( $handle, 0, $delimiter ) ) !== false ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			$rows[] = $row;
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( empty( $rows ) ) {
			return new WP_Error( 'nwp_bad_request', __( 'CSV 里没有可导入的数据。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		$headers = array_map( 'trim', (array) array_shift( $rows ) );
		return array(
			'headers' => $headers,
			'rows'    => $rows,
		);
	}

	/**
	 * CSV 导入。
	 *
	 * @param string $path        文件。
	 * @param int    $database_id 库。
	 * @param array  $options     选项。
	 * @return array|WP_Error
	 */
	public static function import_csv( $path, $database_id, $options = array() ) {
		$parsed = self::parse_csv( $path );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$post_type   = Notion_WP_Post_Types::database_post_type( $database_id );
		$registry    = Notion_WP_Properties::registry( $database_id );
		$mapping     = isset( $options['mapping'] ) && is_array( $options['mapping'] ) ? $options['mapping'] : array();
		$dry_run     = ! empty( $options['dry_run'] );
		$offset      = isset( $options['offset'] ) ? (int) $options['offset'] : 0;
		$author      = isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id();

		if ( ! $post_type ) {
			return new WP_Error( 'nwp_not_found', __( '目标数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}

		// 自动映射：按表头名匹配 label（可人工覆盖，F-0536）。
		if ( empty( $mapping ) ) {
			$mapping = array();
			foreach ( $parsed['headers'] as $index => $header ) {
				$target = '';
				foreach ( $registry as $key => $prop ) {
					if ( 'title' === $key ) {
						if ( in_array( $header, array( '标题', 'title', 'Title', '名称', 'name' ), true ) ) {
							$target = 'title';
						}
						continue;
					}
					if ( $prop['label'] === $header ) {
						$target = $key;
						break;
					}
				}
				$mapping[ $index ] = $target; // 空 = 忽略列。
			}
		}

		// 必填映射校验：标题列必须映射（F-0846）。
		if ( ! in_array( 'title', array_map( 'strval', $mapping ), true ) ) {
			return new WP_Error(
				'nwp_bad_request',
				__( '字段映射缺少标题列，无法导入。请在映射里把某一列指向"标题"。', 'notion-wp' ),
				array( 'status' => 422, 'headers' => $parsed['headers'] )
			);
		}

		$report = array(
			'total'    => 0,
			'ok'       => 0,
			'failed'   => 0,
			'dry_run'  => $dry_run,
			'errors'   => array(), // 行号、字段、原因（F-0848）。
			'mapping'  => $mapping,
			'next_offset' => null,
		);

		$created_ids = array();
		$index       = 0;
		foreach ( $parsed['rows'] as $row_number => $row ) {
			++$index;
			if ( $index <= $offset ) {
				continue; // 断点续跑（F-0935）。
			}
			if ( $report['total'] >= self::MAX_ROWS ) {
				$report['next_offset'] = $index - 1; // 剩余行下次导入。
				break;
			}
			++$report['total'];

			$args = array(
				'post_type'  => $post_type,
				'status'     => 'draft', // 导入为草稿（F-0043）。
				'author'     => $author,
				'properties' => array(),
			);

			foreach ( $mapping as $column_index => $target_key ) {
				if ( '' === $target_key || ! isset( $row[ $column_index ] ) ) {
					continue;
				}
				$cell = trim( (string) $row[ $column_index ] );
				if ( 'title' === $target_key ) {
					$args['title'] = $cell;
				} elseif ( isset( $registry[ $target_key ] ) ) {
					$prop  = $registry[ $target_key ];
					$value = $cell;
					// 多值属性：逗号分隔 → 数组。
					if ( in_array( $prop['type'], array( 'multi_select', 'person', 'files', 'relation' ), true ) ) {
						$value = array_filter( array_map( 'trim', explode( ',', $cell ) ) );
					}
					$args['properties'][ $target_key ] = $value;
				}
			}

			if ( empty( $args['title'] ) ) {
				++$report['failed'];
				$report['errors'][] = array(
					'row'   => $row_number + 2, // +2 = 表头 + 1 基。
					'field' => 'title',
					'reason' => __( '标题为空。', 'notion-wp' ),
				);
				continue;
			}

			if ( $dry_run ) {
				++$report['ok'];
				continue;
			}

			$result = Notion_WP_Entries::create( $args );
			if ( is_wp_error( $result ) ) {
				++$report['failed'];
				$report['errors'][] = array(
					'row'   => $row_number + 2,
					'field' => $result->get_error_data() && isset( $result->get_error_data()['field'] ) ? $result->get_error_data()['field'] : '',
					'reason' => $result->get_error_message(),
				);
				continue;
			}
			$created_ids[] = (int) $result['id'];
			++$report['ok'];
		}

		// 失败回滚选项：本批全失败时删除已建行（F-0857 语义由调用方决定）。
		if ( ! $dry_run && $report['failed'] > 0 && $report['ok'] === 0 && ! empty( $created_ids ) ) {
			foreach ( $created_ids as $created_id ) {
				wp_delete_post( $created_id, true );
			}
			$report['ok'] = 0;
			$report['rolled_back'] = true;
		}

		return $report;
	}

	/**
	 * Markdown 导入：一行一篇（front matter 属性，F-0838）。
	 */
	public static function import_markdown( $path, $database_id, $options = array() ) {
		$contents = self::read_contents( $path );
		$post_type = Notion_WP_Post_Types::database_post_type( $database_id );
		$registry  = Notion_WP_Properties::registry( $database_id );
		if ( ! $post_type ) {
			return new WP_Error( 'nwp_not_found', __( '目标数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}

		$dry_run = ! empty( $options['dry_run'] );
		$report  = array( 'total' => 0, 'ok' => 0, 'failed' => 0, 'errors' => array(), 'dry_run' => $dry_run );

		// 按一级标题切分文档。
		$documents = preg_split( '/\n(?=# )/', trim( $contents ) );
		foreach ( (array) $documents as $document ) {
			if ( '' === trim( $document ) ) {
				continue;
			}
			++$report['total'];

			$lines  = explode( "\n", $document );
			$title  = trim( str_replace( '#', '', array_shift( $lines ) ) );
			$body   = array();
			$props  = array();

			// front matter（--- key: value）。
			$in_front = true;
			foreach ( $lines as $line ) {
				if ( $in_front && 0 === strpos( $line, '---' ) ) {
					continue;
				}
				if ( $in_front && preg_match( '/^([A-Za-z0-9_\x{4e00}-\x{9fa5}]+)\s*:\s*(.+)$/u', $line, $matches ) ) {
					$props[ $matches[1] ] = trim( $matches[2] );
					continue;
				}
				$in_front = false;
				$body[]   = $line;
			}

			if ( '' === $title ) {
				++$report['failed'];
				$report['errors'][] = array( 'row' => $report['total'], 'field' => 'title', 'reason' => __( '缺少一级标题。', 'notion-wp' ) );
				continue;
			}

			// front matter 映射到属性。
			$properties = array();
			foreach ( $props as $label => $value ) {
				foreach ( $registry as $key => $prop ) {
					if ( $prop['label'] === $label || $key === $label ) {
						$properties[ $key ] = $value;
						break;
					}
				}
			}

			if ( $dry_run ) {
				++$report['ok'];
				continue;
			}

			$result = Notion_WP_Entries::create(
				array(
					'post_type'  => $post_type,
					'title'      => $title,
					'content'    => Notion_WP_Exporter::markdown_to_blocks( implode( "\n", $body ) ),
					'status'     => 'draft',
					'author'     => isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id(),
					'properties' => $properties,
				)
			);
			if ( is_wp_error( $result ) ) {
				++$report['failed'];
				$report['errors'][] = array( 'row' => $report['total'], 'field' => '', 'reason' => $result->get_error_message() );
				continue;
			}
			++$report['ok'];
		}

		return $report;
	}

	/**
	 * JSON 导入：备份恢复（F-0859）。
	 */
	public static function import_json( $path, $database_id, $options = array() ) {
		$contents = self::read_contents( $path );
		$data     = json_decode( $contents, true );
		if ( ! is_array( $data ) || empty( $data['entries'] ) ) {
			return new WP_Error( 'nwp_bad_request', __( 'JSON 文件格式不正确，缺少 entries。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		$post_type = Notion_WP_Post_Types::database_post_type( $database_id );
		if ( ! $post_type ) {
			return new WP_Error( 'nwp_not_found', __( '目标数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}

		$dry_run = ! empty( $options['dry_run'] );
		$report  = array( 'total' => count( $data['entries'] ), 'ok' => 0, 'failed' => 0, 'errors' => array(), 'dry_run' => $dry_run );

		foreach ( $data['entries'] as $index => $entry ) {
			if ( $dry_run ) {
				++$report['ok'];
				continue;
			}
			$result = Notion_WP_Entries::create(
				array(
					'post_type'  => $post_type,
					'title'      => isset( $entry['title'] ) ? (string) $entry['title'] : '',
					'content'    => isset( $entry['content'] ) ? (string) $entry['content'] : '',
					'status'     => 'draft',
					'date'       => isset( $entry['created_at'] ) ? $entry['created_at'] : null, // 保留原始时间（F-0513）。
					'author'     => isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id(),
					'properties' => isset( $entry['properties'] ) ? (array) $entry['properties'] : array(),
				)
			);
			if ( is_wp_error( $result ) ) {
				++$report['failed'];
				$report['errors'][] = array( 'row' => $index + 1, 'field' => '', 'reason' => $result->get_error_message() );
				continue;
			}
			++$report['ok'];
		}

		return $report;
	}
}
