<?php
/**
 * DOCX 导出器（纯 PHP，无第三方依赖）。
 *
 * 生成符合 Office Open XML 规范的最小 .docx 包：
 * [Content_Types].xml / _rels/.rels / word/document.xml / word/styles.xml。
 * 支持标题、段落、表格、分页。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Exporter_DOCX {

	/**
	 * 导出数据库为 DOCX 二进制。
	 *
	 * @param int   $database_id 库。
	 * @param array $args        {view_id, limit}。
	 * @return string|WP_Error
	 */
	public static function database( $database_id, $args = array() ) {
		$database = get_post( $database_id );
		if ( ! $database ) {
			return new WP_Error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$registry = Notion_WP_Properties::registry( $database_id );
		$registry = Notion_WP_Properties::registry( $database_id );
		$registry = Notion_WP_Permissions::filter_registry_for_user( $registry );
		$view_id  = isset( $args['view_id'] ) ? (int) $args['view_id'] : 0;
		$view     = $view_id ? Notion_WP_Views::get( $view_id ) : Notion_WP_Views::default_view( $database_id );
		$result   = Notion_WP_Query::query(
			array(
				'database_id' => $database_id,
				'filters'     => $view ? $view['config']['filters'] : null,
				'sorts'       => $view ? $view['config']['sorts'] : array(),
				'per_page'    => isset( $args['limit'] ) ? (int) $args['limit'] : 300,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$columns = Notion_WP_Frontend::visible_columns( $view ? $view['config'] : array( 'properties' => array( 'title' ) ), $registry );

		$body = '';
		$body .= self::heading( $database->post_title, 1 );
		if ( $view ) {
			$body .= self::paragraph( sprintf( '%s：%s', __( '视图', 'notion-wp' ), $view['name'] ) );
		}
		$body .= self::paragraph( sprintf( __( '导出于 %1$s · 共 %2$d 行', 'notion-wp' ), current_time( 'Y-m-d H:i' ), count( $result['items'] ) ) );
		$body .= '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';

		$rows = array();
		$headers = array( __( '标题', 'notion-wp' ) );
		foreach ( $columns as $key ) {
			if ( 'title' === $key || ! isset( $registry[ $key ] ) ) {
				continue;
			}
			$headers[] = $registry[ $key ]['label'];
		}
		$rows[] = $headers;
		foreach ( $result['items'] as $post ) {
			$row = array( get_the_title( $post ) );
			foreach ( $columns as $key ) {
				if ( 'title' === $key || ! isset( $registry[ $key ] ) ) {
					continue;
				}
				$row[] = Notion_WP_Properties::plain_value( Notion_WP_Properties::get_value( $post->ID, $registry[ $key ] ), $registry[ $key ] );
			}
			$rows[] = $row;
		}
		$body .= self::table( $rows );

		$document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
			. $body
			. '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr>'
			. '</w:body></w:document>';

		return self::package( $document );
	}

	/**
	 * 导出单篇文章为 DOCX。
	 *
	 * @param int $post_id 文章。
	 * @return string|WP_Error
	 */
	public static function post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$body  = self::heading( $post->post_title, 1 );
		$blocks = parse_blocks( $post->post_content );
		foreach ( $blocks as $block ) {
			if ( 'core/heading' === $block['blockName'] ) {
				$level = isset( $block['attrs']['level'] ) ? (int) $block['attrs']['level'] : 2;
				$body .= self::heading( wp_strip_all_tags( $block['innerHTML'] ), min( 6, max( 1, $level ) ) );
			} elseif ( 'core/list' === $block['blockName'] ) {
				$body .= self::paragraph( wp_strip_all_tags( $block['innerHTML'] ) );
			} elseif ( 'core/table' === $block['blockName'] ) {
				$body .= self::paragraph( wp_strip_all_tags( $block['innerHTML'] ) );
			} elseif ( '' !== trim( wp_strip_all_tags( $block['innerHTML'] ) ) ) {
				$body .= self::paragraph( wp_strip_all_tags( $block['innerHTML'] ) );
			}
		}
		$document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
			. $body
			. '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1440" w:right="1440" w:bottom="1440" w:left="1440"/></w:sectPr>'
			. '</w:body></w:document>';
		return self::package( $document );
	}

	/**
	 * 标题段落。
	 *
	 * @param string $text  文本。
	 * @param int    $level 层级。
	 * @return string
	 */
	protected static function heading( $text, $level = 1 ) {
		$sizes = array( 1 => 36, 2 => 30, 3 => 26, 4 => 22, 5 => 20, 6 => 18 );
		$size  = isset( $sizes[ $level ] ) ? $sizes[ $level ] : 24;
		return sprintf(
			'<w:p><w:pPr><w:spacing w:before="240" w:after="120"/><w:outlineLvl w:val="%1$d"/></w:pPr><w:r><w:rPr><w:b/><w:sz w:val="%2$d"/><w:szCs w:val="%2$d"/></w:rPr><w:t xml:space="preserve">%3$s</w:t></w:r></w:p>',
			max( 0, $level - 1 ),
			$size,
			self::escape( $text )
		);
	}

	/**
	 * 普通段落。
	 *
	 * @param string $text 文本。
	 * @return string
	 */
	protected static function paragraph( $text ) {
		return sprintf(
			'<w:p><w:r><w:rPr><w:sz w:val="21"/><w:szCs w:val="21"/></w:rPr><w:t xml:space="preserve">%s</w:t></w:r></w:p>',
			self::escape( $text )
		);
	}

	/**
	 * 表格。
	 *
	 * @param array $rows 行（第一行为表头）。
	 * @return string
	 */
	protected static function table( $rows ) {
		if ( empty( $rows ) ) {
			return '';
		}
		$cols = max( array_map( 'count', $rows ) );
		$out  = '<w:tbl><w:tblPr><w:tblStyle w:val="TableGrid"/><w:tblW w:w="0" w:type="auto"/><w:tblBorders><w:top w:val="single" w:sz="4" w:color="BFBFBF"/><w:left w:val="single" w:sz="4" w:color="BFBFBF"/><w:bottom w:val="single" w:sz="4" w:color="BFBFBF"/><w:right w:val="single" w:sz="4" w:color="BFBFBF"/><w:insideH w:val="single" w:sz="4" w:color="BFBFBF"/><w:insideV w:val="single" w:sz="4" w:color="BFBFBF"/></w:tblBorders></w:tblPr>';
		$out .= '<w:tblGrid>';
		for ( $i = 0; $i < $cols; ++$i ) {
			$out .= '<w:gridCol w:w="' . (int) floor( 9000 / max( 1, $cols ) ) . '"/>';
		}
		$out .= '</w:tblGrid>';
		foreach ( $rows as $index => $row ) {
			$out .= '<w:tr>';
			for ( $i = 0; $i < $cols; ++$i ) {
				$cell = isset( $row[ $i ] ) ? (string) $row[ $i ] : '';
				$bold = 0 === $index ? '<w:b/>' : '';
				$out .= '<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/></w:tcPr><w:p><w:r><w:rPr>' . $bold . '<w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">' . self::escape( $cell ) . '</w:t></w:r></w:p></w:tc>';
			}
			$out .= '</w:tr>';
		}
		$out .= '</w:tbl>';
		return $out;
	}

	/**
	 * XML 转义。
	 *
	 * @param string $text 文本。
	 * @return string
	 */
	protected static function escape( $text ) {
		return htmlspecialchars( (string) $text, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * 打包为 DOCX。
	 *
	 * @param string $document document.xml 内容。
	 * @return string|WP_Error
	 */
	protected static function package( $document ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'nwp_server_error', __( '服务器缺少 ZipArchive 扩展，无法生成 DOCX。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		$content_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
			. '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
			. '</Types>';
		$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
			. '</Relationships>';
		$styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
			. '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:eastAsia="Microsoft YaHei" w:hAnsi="Calibri"/><w:sz w:val="21"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120"/></w:pPr></w:pPrDefault></w:docDefaults>'
			. '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
			. '<w:style w:type="table" w:styleId="TableGrid"><w:name w:val="Table Grid"/><w:tblPr><w:tblBorders><w:top w:val="single" w:sz="4"/><w:left w:val="single" w:sz="4"/><w:bottom w:val="single" w:sz="4"/><w:right w:val="single" w:sz="4"/><w:insideH w:val="single" w:sz="4"/><w:insideV w:val="single" w:sz="4"/></w:tblBorders></w:tblPr></w:style>'
			. '</w:styles>';

		$file = wp_tempnam( 'nwp-docx-' . time() . '.zip' );
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $file, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'nwp_server_error', __( '无法创建 DOCX 包。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		$zip->addFromString( '[Content_Types].xml', $content_types );
		$zip->addFromString( '_rels/.rels', $rels );
		$zip->addFromString( 'word/document.xml', $document );
		$zip->addFromString( 'word/styles.xml', $styles );
		$zip->close();
		$binary = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		@unlink( $file );
		return $binary;
	}
}
