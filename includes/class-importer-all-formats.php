<?php
/**
 * 全格式导入器（2.0：XLSX / WXR / Notion ZIP / HTML，附录 R "所有格式"）。
 *
 * - XLSX：纯 OOXML 解析（ZipArchive + SimpleXML），读共享字符串与首个工作表，
 *   复用 CSV 的行导入管线（表头 → 属性映射 → 逐行校验）。
 * - WXR（WordPress eXtended RSS）：解析 <item>，文章进 post/受管 CPT，
 *   标签/分类挂 taxonomy，正文里的区块标记原样保留。
 * - Notion 导出 ZIP：Markdown + CSV 混合包。*.md → 行（front matter → 属性），
 *   数据库 CSV（同名目录里的 *.csv）→ 批量行；uuid 去重。
 * - HTML：正文区块化（h2/h3 → heading，p → paragraph，ul → list，table → table）。
 *
 * 全部无第三方依赖；每种格式受 io.importXxx 开关门控（H14 R 域）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Importer_All_Formats {

	/* ------------------------------------------------------------------ *
	 * XLSX
	 * ------------------------------------------------------------------ */

	/**
	 * 解析 XLSX → 二维数组（首个工作表）。
	 *
	 * @param string $path 文件。
	 * @return array|WP_Error 行数组（首行表头）。
	 */
	public static function parse_xlsx( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'nwp_server_error', __( '服务器缺少 ZipArchive 扩展。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'nwp_bad_request', __( '无法打开 XLSX 文件。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		try {
			// 共享字符串。
			$shared = array();
			$ss_xml = (string) $zip->getFromName( 'xl/sharedStrings.xml' );
			if ( '' !== $ss_xml ) {
				$ss = simplexml_load_string( $ss_xml );
				if ( false !== $ss ) {
					foreach ( $ss->si as $si ) {
						// 兼容 <t>text</t> 与 <r><t>a</t></r><r><t>b</t></r> 两种形态。
						$text = '';
						if ( isset( $si->t ) ) {
							$text = (string) $si->t;
						} else {
							foreach ( $si->r as $run ) {
								$text .= (string) $run->t;
							}
						}
						$shared[] = $text;
					}
				}
			}

			// 工作簿关系：第一个 sheet 的路径。
			$sheet_path = 'xl/worksheets/sheet1.xml';
			$wb_xml = (string) $zip->getFromName( 'xl/workbook.xml' );
			$rels_xml = (string) $zip->getFromName( 'xl/_rels/workbook.xml.rels' );
			if ( '' !== $wb_xml && '' !== $rels_xml ) {
				$wb = simplexml_load_string( $wb_xml );
				$rels = simplexml_load_string( $rels_xml );
				if ( false !== $wb && false !== $rels ) {
					$rels->registerXPathNamespace( 'r', 'http://schemas.openxmlformats.org/package/2006/relationships' );
					foreach ( $wb->sheets->sheet as $index => $sheet ) {
						$rid = (string) $sheet->attributes( 'r', true )->id;
						foreach ( $rels->Relationship as $rel ) {
							if ( (string) $rel['Id'] === $rid ) {
								$target = (string) $rel['Target'];
								$sheet_path = 'xl/' . ltrim( $target, '/' );
								break 2;
							}
						}
					}
				}
			}

			$sheet_xml = (string) $zip->getFromName( $sheet_path );
			if ( '' === $sheet_xml ) {
				return new WP_Error( 'nwp_bad_request', __( 'XLSX 里没有工作表。', 'notion-wp' ), array( 'status' => 400 ) );
			}

			$sheet = simplexml_load_string( $sheet_xml );
			if ( false === $sheet ) {
				return new WP_Error( 'nwp_bad_request', __( '工作表解析失败。', 'notion-wp' ), array( 'status' => 400 ) );
			}

			$rows = array();
			foreach ( $sheet->sheetData->row as $row ) {
				$cells = array();
				$col_max = 0;
				foreach ( $row->c as $cell ) {
					$ref = (string) $cell['r']; // 如 "B3"。
					$col_letters = preg_replace( '/[^A-Z]/', '', $ref );
					$col = 0;
					for ( $i = 0; $i < strlen( $col_letters ); $i++ ) {
						$col = $col * 26 + ( ord( $col_letters[ $i ] ) - 64 );
					}
					--$col;
					$col = max( 0, $col );
					$col_max = max( $col_max, $col );

					$type = (string) $cell['t'];
					$value = '';
					if ( 's' === $type ) { // 共享字符串。
						$idx = (int) $cell->v;
						$value = isset( $shared[ $idx ] ) ? $shared[ $idx ] : '';
					} elseif ( 'inlineStr' === $type ) {
						$value = isset( $cell->is->t ) ? (string) $cell->is->t : '';
					} elseif ( 'b' === $type ) { // 布尔。
						$value = '1' === (string) $cell->v ? '是' : '否';
					} else {
						$value = (string) $cell->v;
					}
					$cells[ $col ] = $value;
				}
				// 稀疏补齐。
				$full = array();
				for ( $i = 0; $i <= $col_max; $i++ ) {
					$full[] = isset( $cells[ $i ] ) ? $cells[ $i ] : '';
				}
				$rows[] = $full;
			}
		} finally {
			$zip->close();
		}

		return $rows;
	}

	/**
	 * XLSX 导入（复用 CSV 行管线：首行表头 → 属性映射）。
	 *
	 * @param string $path        文件。
	 * @param int    $database_id 目标库。
	 * @param array  $options     {author, dry_run, offset}。
	 * @return array|WP_Error 统一结果结构。
	 */
	public static function import_xlsx( $path, $database_id, $options = array() ) {
		if ( ! nwp_feature_enabled( 'io.importXlsx' ) ) {
			return new WP_Error( 'nwp_forbidden', __( 'XLSX 导入已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		$rows = self::parse_xlsx( $path );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( count( $rows ) < 2 ) {
			return new WP_Error( 'nwp_bad_request', __( '表格没有数据行。', 'notion-wp' ), array( 'status' => 422 ) );
		}

		// 写临时 CSV 交给现有管线（编码/BOM/映射/逐行报告全复用）。
		$tmp = wp_tempnam( 'nwp-xlsx-' );
		$handle = fopen( $tmp, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		foreach ( $rows as $row ) {
			fputcsv( $handle, array_map( static function ( $cell ) {
				return (string) $cell;
			}, $row ), ',', '"', '\\' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$result = Notion_WP_Importer::import_csv( $tmp, $database_id, $options );
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $result;
	}

	/* ------------------------------------------------------------------ *
	 * WXR（WordPress eXtended RSS）
	 * ------------------------------------------------------------------ */

	/**
	 * 解析并导入 WXR。
	 *
	 * @param string $path        文件。
	 * @param int    $database_id 可选目标库（0 = 原类型导入）。
	 * @param array  $options     {author, status, dry_run, limit}。
	 * @return array|WP_Error {total, ok, failed, errors[]}
	 */
	public static function import_wxr( $path, $database_id = 0, $options = array() ) {
		if ( ! nwp_feature_enabled( 'io.importWxr' ) ) {
			return new WP_Error( 'nwp_forbidden', __( 'WXR 导入已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
		}

		$xml = @simplexml_load_file( $path );
		if ( false === $xml || ! isset( $xml->channel ) ) {
			return new WP_Error( 'nwp_bad_request', __( '不是有效的 WordPress 导出文件（WXR）。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		$namespaces = $xml->getNamespaces( true );
		$wp_ns = isset( $namespaces['wp'] ) ? $namespaces['wp'] : 'http://wordpress.org/export/1.2/';
		$content_ns = isset( $namespaces['content'] ) ? $namespaces['content'] : 'http://purl.org/rss/1.0/modules/content/';
		$dc_ns = isset( $namespaces['dc'] ) ? $namespaces['dc'] : 'http://purl.org/dc/elements/1.1/';

		$dry_run = ! empty( $options['dry_run'] );
		$author  = isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id();
		$status  = isset( $options['status'] ) && in_array( $options['status'], array( 'publish', 'draft', 'pending', 'private' ), true ) ? $options['status'] : 'draft';
		$limit   = isset( $options['limit'] ) ? (int) $options['limit'] : 500;
		$target_post_type = $database_id ? Notion_WP_Post_Types::post_type_for_database( $database_id ) : '';

		$result = array( 'total' => 0, 'ok' => 0, 'failed' => 0, 'errors' => array() );

		foreach ( $xml->channel->item as $item ) {
			if ( $result['total'] >= $limit ) {
				break;
			}
			$wp = $item->children( $wp_ns );
			if ( ! isset( $wp->post_type ) ) {
				continue; // 附件/自定义节点跳过。
			}
			$post_type = (string) $wp->post_type;
			if ( 'attachment' === $post_type || 'nav_menu_item' === $post_type ) {
				continue;
			}
			if ( '' === $target_post_type && ! post_type_exists( $post_type ) ) {
				continue;
			}
			++$result['total'];

			$title = (string) $item->title;
			$slug = (string) $wp->post_name;
			$excerpt = (string) $item->children( $content_ns )->encoded ? '' : ''; // encoded 是正文。
			$content_node = $item->children( $content_ns )->encoded;
			$content = (string) $content_node;
			$date = (string) $wp->post_date;
			$src_status = (string) $wp->status;
			$creator = (string) $item->children( $dc_ns )->creator;

			if ( $dry_run ) {
				++$result['ok'];
				continue;
			}

			$postarr = array(
				'post_title'   => '' !== $title ? $title : __( '导入的内容', 'notion-wp' ),
				'post_name'    => $slug,
				'post_content' => $content,
				'post_status'  => 'publish' === $src_status ? $status : $src_status,
				'post_author'  => $author,
				'post_type'    => '' !== $target_post_type ? $target_post_type : $post_type,
				'post_date'    => $date ? $date : current_time( 'mysql' ),
			);

			$post_id = wp_insert_post( $postarr, true );
			if ( is_wp_error( $post_id ) ) {
				++$result['failed'];
				$result['errors'][] = array(
					'row'    => $result['total'],
					'field'  => '',
					'reason' => $post_id->get_error_message(),
				);
				continue;
			}

			// 分类/标签。
			foreach ( (array) $item->category as $category ) {
				$domain = (string) $category['domain'];
				$term = (string) $category;
				if ( '' === $term ) {
					continue;
				}
				$taxonomy = 'category' === $domain ? 'category' : ( 'post_tag' === $domain ? 'post_tag' : '' );
				if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}
				$term_id = term_exists( $term, $taxonomy );
				if ( ! $term_id ) {
					$created = wp_insert_term( $term, $taxonomy );
					$term_id = is_wp_error( $created ) ? 0 : $created['term_id'];
				}
				if ( $term_id ) {
					wp_set_object_terms( (int) $post_id, array( (int) ( is_array( $term_id ) ? $term_id['term_id'] : $term_id ) ), $taxonomy, true );
				}
			}

			++$result['ok'];
		}

		return $result;
	}

	/* ------------------------------------------------------------------ *
	 * Notion 导出 ZIP
	 * ------------------------------------------------------------------ */

	/**
	 * 导入 Notion 导出包（Markdown + CSV）。
	 *
	 * 目录约定：{Database Name} {uuid}.md = 行；{Database Name}.csv = 批量数据。
	 * 每个顶层目录（数据库）导入为一个目标库，行按文件名去重。
	 *
	 * @param string $path        ZIP 文件。
	 * @param int    $database_id 目标库（全部导入到同一个库）。
	 * @param array  $options     {author, status, dry_run}。
	 * @return array|WP_Error {databases, total, ok, failed, errors[]}
	 */
	public static function import_notion_zip( $path, $database_id, $options = array() ) {
		if ( ! nwp_feature_enabled( 'io.importNotion' ) ) {
			return new WP_Error( 'nwp_forbidden', __( 'Notion 导入已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'nwp_server_error', __( '服务器缺少 ZipArchive 扩展。', 'notion-wp' ), array( 'status' => 500 ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'nwp_bad_request', __( '无法打开 ZIP 文件。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		$dry_run = ! empty( $options['dry_run'] );
		$author  = isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id();
		$result  = array( 'databases' => 0, 'total' => 0, 'ok' => 0, 'failed' => 0, 'errors' => array() );
		$seen_titles = array();

		// 第一遍：盘点文件。
		$files = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$files[] = $zip->getNameIndex( $i );
		}

		// CSV 优先（结构化），Markdown 其次。
		$csv_files = array_values( array_filter( $files, static function ( $name ) {
			return preg_match( '/\.csv$/i', (string) $name ) && false === strpos( (string) $name, '__MACOSX' );
		} ) );
		$md_files = array_values( array_filter( $files, static function ( $name ) {
			return preg_match( '/\.md$/i', (string) $name ) && false === strpos( (string) $name, '__MACOSX' );
		} ) );

		$extract_dir = get_temp_dir() . 'nwp-notion-' . wp_generate_password( 12, false );
		wp_mkdir_p( $extract_dir );
		$zip->extractTo( $extract_dir );
		$zip->close();

		try {
			// CSV 批量。
			foreach ( $csv_files as $csv_name ) {
				$local = $extract_dir . '/' . $csv_name;
				if ( ! is_readable( $local ) ) {
					continue;
				}
				++$result['databases'];
				if ( $dry_run ) {
					$rows = file( $local, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
					$result['total'] += max( 0, count( (array) $rows ) - 1 );
					$result['ok'] += max( 0, count( (array) $rows ) - 1 );
					continue;
				}
				$imported = Notion_WP_Importer::import_csv(
					$local,
					$database_id,
					array(
						'author'  => $author,
						'dry_run' => false,
					)
				);
				if ( is_wp_error( $imported ) ) {
					$result['errors'][] = array(
						'row'    => 0,
						'field'  => basename( (string) $csv_name ),
						'reason' => $imported->get_error_message(),
					);
					continue;
				}
				$result['total'] += $imported['total'];
				$result['ok'] += $imported['ok'];
				$result['failed'] += $imported['failed'];
				$result['errors'] = array_merge( $result['errors'], (array) $imported['errors'] );
			}

			// Markdown 行（文件名 = 标题；同一标题跳过 CSV 已导入）。
			foreach ( $md_files as $md_name ) {
				$local = $extract_dir . '/' . $md_name;
				if ( ! is_readable( $local ) ) {
					continue;
				}
				$title = pathinfo( (string) $md_name, PATHINFO_FILENAME );
				// Notion 的行 md 形如 "Page Title abc123.md"：尾部 uuid 截掉。
				$title = preg_replace( '/\s+[0-9a-f]{32}$/i', '', $title );
				if ( isset( $seen_titles[ $title ] ) ) {
					continue;
				}
				$seen_titles[ $title ] = true;
				++$result['total'];

				if ( $dry_run ) {
					++$result['ok'];
					continue;
				}

				$imported = Notion_WP_Importer::import_markdown(
					$local,
					$database_id,
					array( 'author' => $author )
				);
				if ( is_wp_error( $imported ) ) {
					++$result['failed'];
					$result['errors'][] = array(
						'row'    => $result['total'],
						'field'  => $title,
						'reason' => $imported->get_error_message(),
					);
				} else {
					++$result['ok'];
				}
			}
		} finally {
			// 清理临时目录（浅层即可）。
			foreach ( $files as $name ) {
				@unlink( $extract_dir . '/' . $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			@rmdir( $extract_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		return $result;
	}

	/* ------------------------------------------------------------------ *
	 * HTML
	 * ------------------------------------------------------------------ */

	/**
	 * HTML → Gutenberg 区块（白名单标签，wp_kses 防注入）。
	 *
	 * @param string $html 原始 HTML。
	 * @return string 区块标记。
	 */
	public static function html_to_blocks( $html ) {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();

		$out = '';
		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return '';
		}

		foreach ( $body->childNodes as $node ) {
			if ( ! $node instanceof DOMElement ) {
				continue;
			}
			$tag = strtolower( $node->nodeName );
			$inner = trim( $node->textContent );

			switch ( $tag ) {
				case 'h1':
				case 'h2':
				case 'h3':
				case 'h4':
					$level = min( 6, max( 2, (int) $tag[1] ) );
					$out .= sprintf( "<!-- wp:heading {\"level\":%d} --><h%d>%s</h%d><!-- /wp:heading -->\n", $level, $level, esc_html( $inner ), $level );
					break;
				case 'p':
					if ( '' !== $inner ) {
						$out .= sprintf( "<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->\n", esc_html( $inner ) );
					}
					break;
				case 'ul':
				case 'ol':
					$items = '';
					foreach ( $node->getElementsByTagName( 'li' ) as $li ) {
						$items .= '<li>' . esc_html( trim( $li->textContent ) ) . '</li>';
					}
					if ( '' !== $items ) {
						$ordered = 'ol' === $tag;
						$out .= sprintf(
							"<!-- wp:list%s --><%s class=\"wp-block-list\">%s</%s><!-- /wp:list -->\n",
							$ordered ? ' {"ordered":true}' : '',
							$tag,
							$items,
							$tag
						);
					}
					break;
				case 'table':
					$head = '';
					$rows = '';
					foreach ( $node->getElementsByTagName( 'tr' ) as $tr ) {
						$cells = '';
						$is_head = null !== $tr->getElementsByTagName( 'th' )->item( 0 );
						foreach ( $tr->childNodes as $cell ) {
							if ( ! $cell instanceof DOMElement ) {
								continue;
							}
							$tag2 = 'th' === strtolower( $cell->nodeName ) ? 'th' : 'td';
							$cells .= sprintf( '<%1$s>%2$s</%1$s>', $tag2, esc_html( trim( $cell->textContent ) ) );
						}
						if ( $is_head ) {
							$head = '<thead><tr>' . $cells . '</tr></thead>';
						} else {
							$rows .= '<tr>' . $cells . '</tr>';
						}
					}
					$out .= sprintf(
						"<!-- wp:table --><figure class=\"wp-block-table\"><table>%s<tbody>%s</tbody></table></figure><!-- /wp:table -->\n",
						$head,
						$rows
					);
					break;
				case 'blockquote':
					$out .= sprintf( "<!-- wp:quote --><blockquote class=\"wp-block-quote\"><p>%s</p></blockquote><!-- /wp:quote -->\n", esc_html( $inner ) );
					break;
				case 'img':
					$src = (string) $node->getAttribute( 'src' );
					if ( '' !== $src ) {
						$out .= sprintf( "<!-- wp:image --><figure class=\"wp-block-image\"><img src=\"%s\" alt=\"\"/></figure><!-- /wp:image -->\n", esc_url( $src ) );
					}
					break;
				default:
					if ( '' !== $inner ) {
						$out .= sprintf( "<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->\n", esc_html( $inner ) );
					}
			}
		}

		return $out;
	}

	/**
	 * HTML 文件导入。
	 *
	 * @param string $path        文件。
	 * @param int    $database_id 目标库（0 = post）。
	 * @param array  $options     {author, status, dry_run}。
	 * @return array|WP_Error {post_id, title, blocks}
	 */
	public static function import_html( $path, $database_id = 0, $options = array() ) {
		if ( ! nwp_feature_enabled( 'io.importHtml' ) ) {
			return new WP_Error( 'nwp_forbidden', __( 'HTML 导入已关闭。', 'notion-wp' ), array( 'status' => 403 ) );
		}
		$html = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$html = mb_substr( $html, 0, 2000000 );

		// 抓 <title>。
		$title = '';
		if ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
			$title = trim( wp_strip_all_tags( $m[1] ) );
		}
		// 抓 <body>。
		if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $html, $m ) ) {
			$html = $m[1];
		}

		$blocks = self::html_to_blocks( $html );
		if ( '' === trim( $blocks ) ) {
			return new WP_Error( 'nwp_bad_request', __( 'HTML 里没有可导入的内容。', 'notion-wp' ), array( 'status' => 422 ) );
		}
		if ( ! empty( $options['dry_run'] ) ) {
			return array( 'post_id' => 0, 'title' => $title, 'blocks' => $blocks );
		}

		$author = isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id();
		$status = isset( $options['status'] ) ? $options['status'] : 'draft';
		$postarr = array(
			'post_title'   => '' !== $title ? $title : __( '导入的页面', 'notion-wp' ),
			'post_content' => $blocks,
			'post_status'  => $status,
			'post_author'  => $author,
		);
		if ( $database_id ) {
			$post_type = Notion_WP_Post_Types::post_type_for_database( $database_id );
			if ( ! $post_type ) {
				return new WP_Error( 'nwp_not_found', __( '目标数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
			}
			$postarr['post_type'] = $post_type;
		} else {
			$postarr['post_type'] = 'post';
		}

		$post_id = wp_insert_post( $postarr, true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		return array( 'post_id' => (int) $post_id, 'title' => $postarr['post_title'], 'blocks' => $blocks );
	}

	/**
	 * 按扩展名识别格式。
	 *
	 * @param string $filename 文件名。
	 * @return string
	 */
	public static function detect_format( $filename ) {
		$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		$map  = array(
			'csv'   => 'csv',
			'tsv'   => 'tsv',
			'txt'   => 'text',
			'md'    => 'markdown',
			'markdown'=> 'markdown',
			'json'  => 'json',
			'html'  => 'html',
			'htm'   => 'html',
			'docx'  => 'docx',
			'xlsx'  => 'xlsx',
			'ods'   => 'ods',
			'xml'   => 'wxr',
			'rss'   => 'rss',
			'atom'  => 'rss',
			'opml'  => 'opml',
			'zip'   => 'zip',
		);
		return isset( $map[ $ext ] ) ? $map[ $ext ] : '';
	}

	/**
	 * TSV 解析（制表符分隔，兼容 BOM）。
	 *
	 * @param string $path 路径。
	 * @return array{headers: array, rows: array}|WP_Error
	 */
	public static function parse_tsv( $path ) {
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw ) {
			return new WP_Error( 'nwp_bad_request', __( '无法读取文件。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$raw = str_replace( array( "\xEF\xBB\xBF", "\r\n", "\r" ), array( '', "\n", "\n" ), $raw );
		$lines = array_filter( array_map( 'trim', explode( "\n", $raw ) ), 'strlen' );
		if ( count( $lines ) < 1 ) {
			return new WP_Error( 'nwp_bad_request', __( 'TSV 为空。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$headers = array_map( 'trim', explode( "\t", $lines[0] ) );
		$rows    = array();
		foreach ( array_slice( $lines, 1 ) as $line ) {
			$cells = array_map( 'trim', explode( "\t", $line ) );
			$row   = array();
			foreach ( $headers as $i => $header ) {
				$row[ $header ] = isset( $cells[ $i ] ) ? $cells[ $i ] : '';
			}
			$rows[] = $row;
		}
		return array( 'headers' => $headers, 'rows' => $rows );
	}

	/**
	 * ODS 解析（OpenDocument Spreadsheet：content.xml）。
	 *
	 * @param string $path 路径。
	 * @return array{headers: array, rows: array}|WP_Error
	 */
	public static function parse_ods( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'nwp_server_error', __( '服务器缺少 ZipArchive 扩展，无法读取 ODS。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'nwp_bad_request', __( '无法打开 ODS 文件。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$xml = (string) $zip->getFromName( 'content.xml' );
		$zip->close();
		if ( '' === $xml ) {
			return new WP_Error( 'nwp_bad_request', __( 'ODS 文件缺少 content.xml。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		if ( ! @$dom->loadXML( $xml ) ) {
			libxml_clear_errors();
			return new WP_Error( 'nwp_bad_request', __( 'ODS 解析失败。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		libxml_clear_errors();
		$xp = new DOMXPath( $dom );
		$xp->registerNamespace( 'table', 'urn:oasis:names:tc:opendocument:xmlns:table:1.0' );
		$xp->registerNamespace( 'text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0' );
		$xp->registerNamespace( 'office', 'urn:oasis:names:tc:opendocument:xmlns:office:1.0' );

		$rows = array();
		foreach ( $xp->query( '//table:table-row' ) as $row ) {
			$cells = array();
			foreach ( $xp->query( './table:table-cell', $row ) as $cell ) {
				$value = '';
				foreach ( $xp->query( './text:p', $cell ) as $p ) {
					$value .= $p->textContent . "\n";
				}
				$cells[] = trim( $value );
			}
			if ( ! empty( $cells ) ) {
				$rows[] = $cells;
			}
		}
		if ( empty( $rows ) ) {
			return new WP_Error( 'nwp_bad_request', __( 'ODS 里没有数据行。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$headers = array_shift( $rows );
		$out     = array();
		foreach ( $rows as $row ) {
			$out[] = array_combine( $headers, array_pad( $row, count( $headers ), '' ) );
		}
		return array( 'headers' => $headers, 'rows' => $out );
	}

	/**
	 * RSS / Atom 导入。
	 *
	 * @param string $path_or_url 本地路径或 URL。
	 * @param int    $database_id 目标库（0 = 普通文章）。
	 * @param array  $options     {author, status, dry_run, limit}。
	 * @return array|WP_Error
	 */
	public static function import_rss( $path_or_url, $database_id = 0, $options = array() ) {
		if ( ! class_exists( 'SimplePie' ) ) {
			$simplepie = ABSPATH . WPINC . '/class-simplepie.php';
			if ( file_exists( $simplepie ) ) {
				require_once $simplepie;
			}
		}
		if ( ! class_exists( 'SimplePie' ) ) {
			return new WP_Error( 'nwp_server_error', __( '服务器缺少 SimplePie，无法解析 RSS。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		$raw = '';
		if ( 0 === strpos( $path_or_url, 'http' ) ) {
			$response = wp_safe_remote_get( $path_or_url, array( 'timeout' => 15 ) );
			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				return new WP_Error( 'nwp_bad_request', __( '无法获取 RSS 地址。', 'notion-wp' ), array( 'status' => 400 ) );
			}
			$raw = wp_remote_retrieve_body( $response );
		} elseif ( is_readable( $path_or_url ) ) {
			$raw = file_get_contents( $path_or_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		if ( '' === $raw ) {
			return new WP_Error( 'nwp_bad_request', __( 'RSS 内容为空。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$feed = new SimplePie();
		$feed->set_raw_data( $raw );
		$feed->init();
		if ( $feed->error() ) {
			return new WP_Error( 'nwp_bad_request', __( 'RSS 解析失败。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$limit  = isset( $options['limit'] ) ? max( 1, (int) $options['limit'] ) : 100;
		$items  = $feed->get_items( 0, $limit );
		$author = isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id();
		$status = isset( $options['status'] ) ? $options['status'] : 'draft';
		$created = 0;
		$failed  = 0;
		foreach ( $items as $item ) {
			$postarr = array(
				'post_title'   => wp_strip_all_tags( $item->get_title() ),
				'post_content' => wp_kses_post( $item->get_content() ),
				'post_status'  => $status,
				'post_author'  => $author,
				'post_date'    => $item->get_date( 'Y-m-d H:i:s' ) ?: current_time( 'mysql' ),
			);
			if ( $database_id ) {
				$post_type = Notion_WP_Post_Types::post_type_for_database( $database_id );
				if ( ! $post_type ) {
					return new WP_Error( 'nwp_not_found', __( '目标数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
				}
				$postarr['post_type'] = $post_type;
			} else {
				$postarr['post_type'] = 'post';
			}
			$post_id = wp_insert_post( $postarr, true );
			if ( is_wp_error( $post_id ) ) {
				++$failed;
			} else {
				++$created;
			}
		}
		return array( 'created' => $created, 'failed' => $failed, 'total' => count( $items ) );
	}

	/**
	 * OPML 导入（大纲 → 页面）。
	 *
	 * @param string $path 路径。
	 * @param array  $options {author, status, dry_run}。
	 * @return array|WP_Error
	 */
	public static function import_opml( $path, $options = array() ) {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		if ( ! @$dom->load( $path ) ) {
			libxml_clear_errors();
			return new WP_Error( 'nwp_bad_request', __( 'OPML 解析失败。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		libxml_clear_errors();
		$xp = new DOMXPath( $dom );
		$outlines = $xp->query( '//outline' );
		if ( ! $outlines || 0 === $outlines->length ) {
			return new WP_Error( 'nwp_bad_request', __( 'OPML 里没有 outline。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$author = isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id();
		$status = isset( $options['status'] ) ? $options['status'] : 'draft';
		$created = 0;
		$parent_stack = array();
		foreach ( $outlines as $outline ) {
			$title = trim( $outline->getAttribute( 'title' ) ?: $outline->getAttribute( 'text' ) );
			if ( '' === $title ) {
				continue;
			}
			if ( ! empty( $options['dry_run'] ) ) {
				++$created;
				continue;
			}
			$parent = ! empty( $parent_stack ) ? end( $parent_stack ) : 0;
			$post_id = wp_insert_post(
				array(
					'post_type'   => 'page',
					'post_title'  => $title,
					'post_status' => $status,
					'post_author' => $author,
					'post_parent' => (int) $parent,
				),
				true
			);
			if ( ! is_wp_error( $post_id ) ) {
				++$created;
			}
		}
		return array( 'created' => $created, 'total' => $outlines->length );
	}

	/**
	 * 纯文本导入（每行一段）。
	 *
	 * @param string $path 路径。
	 * @param array  $options {author, status, database_id}。
	 * @return array|WP_Error
	 */
	public static function import_text( $path, $options = array() ) {
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $raw ) {
			return new WP_Error( 'nwp_bad_request', __( '无法读取文件。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ), 'strlen' );
		if ( empty( $lines ) ) {
			return new WP_Error( 'nwp_bad_request', __( '文本为空。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$title = $lines[0];
		$body  = implode( "\n\n", array_map( static function ( $line ) {
			return '<!-- wp:paragraph --><p>' . esc_html( $line ) . '</p><!-- /wp:paragraph -->';
		}, array_slice( $lines, 1 ) ) );
		$postarr = array(
			'post_title'   => $title,
			'post_content' => $body,
			'post_status'  => isset( $options['status'] ) ? $options['status'] : 'draft',
			'post_author'  => isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id(),
		);
		if ( ! empty( $options['database_id'] ) ) {
			$post_type = Notion_WP_Post_Types::post_type_for_database( (int) $options['database_id'] );
			if ( ! $post_type ) {
				return new WP_Error( 'nwp_not_found', __( '目标数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
			}
			$postarr['post_type'] = $post_type;
		} else {
			$postarr['post_type'] = 'post';
		}
		$post_id = wp_insert_post( $postarr, true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		return array( 'created' => 1, 'post_id' => (int) $post_id );
	}

	/**
	 * 统一入口：按扩展名分派到对应解析器。
	 *
	 * @param array $file        $_FILES 项。
	 * @param int   $database_id 目标库。
	 * @param array $options     选项。
	 * @return array|WP_Error
	 */
	public static function import_any( $file, $database_id = 0, $options = array() ) {
		$path = isset( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$name = isset( $file['name'] ) ? $file['name'] : '';
		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'nwp_bad_request', __( '上传文件不可读。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$format = self::detect_format( $name );
		switch ( $format ) {
			case 'tsv':
				$parsed = self::parse_tsv( $path );
				if ( is_wp_error( $parsed ) ) {
					return $parsed;
				}
				return self::import_parsed_rows( $parsed, $database_id, $options );
			case 'ods':
				$parsed = self::parse_ods( $path );
				if ( is_wp_error( $parsed ) ) {
					return $parsed;
				}
				return self::import_parsed_rows( $parsed, $database_id, $options );
			case 'rss':
				return self::import_rss( $path, $database_id, $options );
			case 'opml':
				return self::import_opml( $path, $options );
			case 'text':
				return self::import_text( $path, $options );
			case 'xlsx':
				return self::import_xlsx( $path, $database_id, $options );
			case 'docx':
				$docx = new Notion_WP_Importer_DOCX();
				$open = $docx->open( $path );
				if ( is_wp_error( $open ) ) {
					return $open;
				}
				return $docx->import( $database_id, $options );
			case 'wxr':
				return self::import_wxr( $path, $database_id, $options );
			case 'zip':
				return self::import_notion_zip( $path, $database_id, $options );
			case 'html':
				return self::import_html( $path, $database_id, $options );
			default:
				return new WP_Error( 'nwp_bad_request', __( '暂不支持该格式。支持：CSV/TSV/JSON/Markdown/HTML/DOCX/XLSX/ODS/WXR/RSS/OPML/Notion ZIP。', 'notion-wp' ), array( 'status' => 400 ) );
		}
	}

	/**
	 * 导入已解析的二维数组。
	 *
	 * @param array $parsed      {headers, rows}。
	 * @param int   $database_id 目标库。
	 * @param array $options     选项。
	 * @return array|WP_Error
	 */
	protected static function import_parsed_rows( $parsed, $database_id, $options = array() ) {
		if ( ! $database_id ) {
			return new WP_Error( 'nwp_bad_request', __( '请选择目标数据库。', 'notion-wp' ), array( 'status' => 400 ) );
		}
		$registry = Notion_WP_Properties::registry( $database_id );
		$mapping  = isset( $options['mapping'] ) ? $options['mapping'] : array();
		$author   = isset( $options['author'] ) ? (int) $options['author'] : get_current_user_id();
		$ok       = 0;
		$failed   = 0;
		foreach ( $parsed['rows'] as $row ) {
			$properties = array();
			foreach ( $row as $header => $value ) {
				$key = isset( $mapping[ $header ] ) ? $mapping[ $header ] : sanitize_key( $header );
				if ( isset( $registry[ $key ] ) ) {
					$properties[ $key ] = $value;
				}
			}
			$title = '';
			foreach ( array( 'title', '标题', 'name', '名称' ) as $candidate ) {
				if ( isset( $row[ $candidate ] ) && '' !== trim( (string) $row[ $candidate ] ) ) {
					$title = trim( (string) $row[ $candidate ] );
					break;
				}
			}
			if ( '' === $title ) {
				$title = __( '导入的行', 'notion-wp' );
			}
			$result = Notion_WP_Entries::create(
				array(
					'post_type'  => Notion_WP_Post_Types::post_type_for_database( $database_id ),
					'title'      => $title,
					'status'     => isset( $options['status'] ) ? $options['status'] : 'publish',
					'author'     => $author,
					'properties' => $properties,
				)
			);
			if ( is_wp_error( $result ) ) {
				++$failed;
			} else {
				++$ok;
			}
		}
		return array( 'total' => count( $parsed['rows'] ), 'ok' => $ok, 'failed' => $failed );
	}
}
