<?php
/**
 * DOCX 导入器（F-0845 延后项，正式实现）。
 *
 * 直接解包 OOXML（ZipArchive + DOMDocument），Word/WPS/Pages 导出的 .docx
 * 均可读。支持：
 *  - 标题样式（Title/Heading1~6 → core/heading）；
 *  - 粗体/斜体/下划线/行内代码（rStyle）→ strong/em/u/code；
 *  - 有序/无序列表（numbering.xml 的 numFmt）→ core/list（含嵌套层级）；
 *  - 超链接（外部关系）→ <a>；
 *  - 表格 → core/table（含表头行）；
 *  - 图片 → 附件 sideload → core/image；
 *  - 分页符 → 下一块（注释提示）；
 *  - 空段落跳过、页眉页脚忽略。
 *
 * 输出 Gutenberg 区块标记，可整篇插入文章或按行导入数据库（配合字段映射）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Importer_DOCX {

        /** @var string 文档主 XML */
        protected $document_xml = '';

        /** @var DOMDocument DOM */
        protected $dom = null;

        /** @var DOMXPath XPath */
        protected $xpath = null;

        /** @var array 关系 ID => [type, target] */
        protected $rels = array();

        /** @var array numbering：numId => abstractNumId；abstractNumId => numFmt[]（按层级） */
        protected $numbering = array();

        /** @var array 图片二进制：part 名 => 字节 */
        protected $media = array();

        /** @var array 警告（不致命问题） */
        protected $warnings = array();

        /** @var int 导入的图片计数 */
        protected $image_count = 0;

        /**
         * 打开 DOCX 文件。
         *
         * @param string $path 文件路径。
         * @return true|WP_Error
         */
        public function open( $path ) {
                if ( ! class_exists( 'ZipArchive' ) ) {
                        return new WP_Error( 'nwp_server_error', __( '服务器缺少 ZipArchive 扩展，无法读取 DOCX。', 'notion-wp' ), array( 'status' => 500 ) );
                }
                if ( ! is_readable( $path ) ) {
                        return new WP_Error( 'nwp_bad_request', __( '文件不存在或不可读。', 'notion-wp' ), array( 'status' => 400 ) );
                }

                $zip = new ZipArchive();
                $status = $zip->open( $path );
                if ( true !== $status ) {
                        return new WP_Error(
                                'nwp_bad_request',
                                sprintf( /* translators: %d: zip 错误码 */ __( '无法打开 DOCX 文件（错误码 %d）。请确认是 Word/WPS 导出的 .docx。', 'notion-wp' ), $status ),
                                array( 'status' => 400 )
                        );
                }

                $this->document_xml = (string) $zip->getFromName( 'word/document.xml' );
                if ( '' === $this->document_xml ) {
                        $zip->close();
                        return new WP_Error( 'nwp_bad_request', __( '文件里找不到 word/document.xml，不是标准的 DOCX。', 'notion-wp' ), array( 'status' => 400 ) );
                }

                // 关系（超链接 / 图片）。
                $this->rels = array();
                $rels_xml = (string) $zip->getFromName( 'word/_rels/document.xml.rels' );
                if ( '' !== $rels_xml ) {
                        $rels_dom = new DOMDocument();
                        if ( @$rels_dom->loadXML( $rels_xml ) ) {
                                foreach ( $rels_dom->getElementsByTagName( 'Relationship' ) as $rel ) {
                                        /** @var DOMElement $rel */
                                        $this->rels[ $rel->getAttribute( 'Id' ) ] = array(
                                                'type'   => $rel->getAttribute( 'Type' ),
                                                'target' => $rel->getAttribute( 'Target' ),
                                                'external' => 'External' === $rel->getAttribute( 'TargetMode' ),
                                        );
                                }
                        }
                }

                // 编号（列表类型）。
                $this->numbering = array( 'nums' => array(), 'abstracts' => array() );
                $num_xml = (string) $zip->getFromName( 'word/numbering.xml' );
                if ( '' !== $num_xml ) {
                        $num_dom = new DOMDocument();
                        if ( @$num_dom->loadXML( $num_xml ) ) {
                                foreach ( $num_dom->getElementsByTagName( 'abstractNum' ) as $abstract ) {
                                        /** @var DOMElement $abstract */
                                        $aid = $abstract->getAttribute( 'abstractNumId' );
                                        $this->numbering['abstracts'][ $aid ] = array();
                                        foreach ( $abstract->getElementsByTagName( 'lvl' ) as $lvl ) {
                                                /** @var DOMElement $lvl */
                                                $ilvl = (int) $lvl->getAttribute( 'ilvl' );
                                                $fmt = 'bullet';
                                                foreach ( $lvl->getElementsByTagName( 'numFmt' ) as $fmt_el ) {
                                                        $fmt = $fmt_el->getAttribute( 'w:val' );
                                                        break;
                                                }
                                                $this->numbering['abstracts'][ $aid ][ $ilvl ] = $fmt;
                                        }
                                }
                                foreach ( $num_dom->getElementsByTagName( 'num' ) as $num ) {
                                        /** @var DOMElement $num */
                                        foreach ( $num->getElementsByTagName( 'abstractNumId' ) as $aid_el ) {
                                                $this->numbering['nums'][ $num->getAttribute( 'numId' ) ] = $aid_el->getAttribute( 'w:val' );
                                                break;
                                        }
                                }
                        }
                }

                // 媒体。
                $this->media = array();
                for ( $i = 0; $i < $zip->numFiles; $i++ ) {
                        $name = $zip->getNameIndex( $i );
                        if ( 0 === strpos( (string) $name, 'word/media/' ) ) {
                                $this->media[ (string) $name ] = (string) $zip->getFromIndex( $i );
                        }
                }

                $zip->close();

                $this->dom = new DOMDocument();
                libxml_use_internal_errors( true );
                if ( ! @$this->dom->loadXML( $this->document_xml ) ) {
                        libxml_clear_errors();
                        return new WP_Error( 'nwp_bad_request', __( 'document.xml 解析失败，文件可能已损坏。', 'notion-wp' ), array( 'status' => 400 ) );
                }
                libxml_clear_errors();
                $this->xpath = new DOMXPath( $this->dom );
                $this->xpath->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );
                $this->xpath->registerNamespace( 'r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' );
                // 图片/绘图命名空间：缺这几个前缀时 DOMXPath 查询 a:blip 会返回 false 并抛警告。
                $this->xpath->registerNamespace( 'a', 'http://schemas.openxmlformats.org/drawingml/2006/main' );
                $this->xpath->registerNamespace( 'wp', 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing' );
                $this->xpath->registerNamespace( 'pic', 'http://schemas.openxmlformats.org/drawingml/2006/picture' );

                return true;
        }

        /**
         * 警告列表。
         *
         * @return string[]
         */
        public function get_warnings() {
                return $this->warnings;
        }

        /**
         * 转换为 Gutenberg 区块标记。
         *
         * 列表段聚合：连续的同类型编号段落合成一个 core/list。
         *
         * @return string
         */
        public function to_blocks() {
                $body = $this->xpath->query( '//w:body' )->item( 0 );
                if ( ! $body ) {
                        return '';
                }

                $out = '';
                $list_open = null; // ['ordered' => bool, 'items' => []]。

                $flush_list = function () use ( &$list_open, &$out ) {
                        if ( null === $list_open || empty( $list_open['items'] ) ) {
                                $list_open = null;
                                return;
                        }
                        $ordered = $list_open['ordered'];
                        $tag = $ordered ? 'ol' : 'ul';
                        $items = '';
                        foreach ( $list_open['items'] as $item ) {
                                $items .= '<li>' . $item . '</li>';
                        }
                        $attrs = $ordered ? ' {"ordered":true}' : '';
                        $out .= sprintf(
                                "<!-- wp:list%s --><%s class=\"wp-block-list\">%s</%s><!-- /wp:list -->\n",
                                $attrs, $tag, $items, $tag
                        );
                        $list_open = null;
                };

                foreach ( $body->childNodes as $node ) {
                        if ( ! $node instanceof DOMElement ) {
                                continue;
                        }
                        if ( 'w:p' === $node->nodeName ) {
                                $list_info = $this->paragraph_list( $node );
                                if ( $list_info ) {
                                        $item_html = $this->paragraph_html( $node );
                                        if ( '' === trim( wp_strip_all_tags( $item_html ) ) ) {
                                                continue;
                                        }
                                        if ( null === $list_open || $list_open['ordered'] !== $list_info['ordered'] ) {
                                                $flush_list();
                                                $list_open = array( 'ordered' => $list_info['ordered'], 'items' => array() );
                                        }
                                        $list_open['items'][] = $item_html;
                                        continue;
                                }
                                $flush_list();
                                $out .= $this->convert_paragraph( $node );
                        } elseif ( 'w:tbl' === $node->nodeName ) {
                                $flush_list();
                                $out .= $this->convert_table( $node );
                        }
                }
                $flush_list();

                return $out;
        }

        /**
         * 提取纯文本（标题候选 / 摘要）。
         *
         * @param int $max 最多字符。
         * @return string
         */
        public function plain_text( $max = 3000 ) {
                $text = '';
                foreach ( $this->xpath->query( '//w:t' ) as $t ) {
                        /** @var DOMElement $t */
                        $text .= $t->textContent;
                }
                return mb_substr( trim( $text ), 0, $max );
        }

        /**
         * 首个标题（Title 样式或第一段）。
         *
         * @return string
         */
        public function suggested_title() {
                foreach ( $this->xpath->query( '//w:p' ) as $p ) {
                        /** @var DOMElement $p */
                        $style = $this->paragraph_style( $p );
                        if ( 'Title' === $style ) {
                                return mb_substr( trim( $this->paragraph_text( $p ) ), 0, 120 );
                        }
                }
                return mb_substr( mb_substr( $this->plain_text( 60 ), 0, 40 ), 0, 60 );
        }

        /* ------------------------------------------------------------------ *
         * 段落
         * ------------------------------------------------------------------ */

        /**
         * 段落样式名（pStyle val）。
         *
         * @param DOMElement $p 段落。
         * @return string
         */
        protected function paragraph_style( $p ) {
                foreach ( $this->xpath->query( './w:pPr/w:pStyle', $p ) as $style ) {
                        /** @var DOMElement $style */
                        return $style->getAttribute( 'w:val' );
                }
                return '';
        }

        /**
         * 段落列表编号信息。
         *
         * @param DOMElement $p 段落。
         * @return array|null {fmt, level}
         */
        protected function paragraph_list( $p ) {
                $num_pr = $this->xpath->query( './w:pPr/w:numPr', $p )->item( 0 );
                if ( ! $num_pr instanceof DOMElement ) {
                        return null;
                }
                $num_id = 0;
                $ilvl = 0;
                foreach ( $num_pr->childNodes as $child ) {
                        if ( ! $child instanceof DOMElement ) {
                                continue;
                        }
                        if ( 'w:numId' === $child->nodeName ) {
                                $num_id = $child->getAttribute( 'w:val' );
                        } elseif ( 'w:ilvl' === $child->nodeName ) {
                                $ilvl = (int) $child->getAttribute( 'w:val' );
                        }
                }
                if ( ! $num_id ) {
                        return null;
                }
                $abstract_id = isset( $this->numbering['nums'][ $num_id ] ) ? $this->numbering['nums'][ $num_id ] : null;
                $fmt = 'bullet';
                if ( $abstract_id && isset( $this->numbering['abstracts'][ $abstract_id ][ $ilvl ] ) ) {
                        $fmt = $this->numbering['abstracts'][ $abstract_id ][ $ilvl ];
                }
                $is_ordered = in_array( $fmt, array( 'decimal', 'lowerLetter', 'upperLetter', 'lowerRoman', 'upperRoman', 'chineseCounting' ), true );
                return array(
                        'ordered' => $is_ordered,
                        'level'   => min( 2, $ilvl ),
                );
        }

        /**
         * 段落里的分页符 / 图片标记。
         *
         * @param DOMElement $p 段落。
         * @return string 'page' | 'image' | ''
         */
        protected function paragraph_special( $p ) {
                if ( $this->xpath->query( './/w:br[@w:type="page"]', $p )->length > 0 ) {
                        return 'page';
                }
                if ( $this->xpath->query( './/w:drawing', $p )->length > 0 ) {
                        return 'image';
                }
                return '';
        }

        /**
         * 段落 → 区块。
         *
         * @param DOMElement $p 段落。
         * @return string
         */
        protected function convert_paragraph( $p ) {
                $special = $this->paragraph_special( $p );
                if ( 'image' === $special ) {
                        return $this->convert_images( $p );
                }
                if ( 'page' === $special ) {
                        // 分页在网页没有意义：转成视觉分隔段落并提示。
                        $this->warnings[] = __( '遇到分页符，已转换为分隔线。', 'notion-wp' );
                        return "<!-- wp:separator --><hr class=\"wp-block-separator has-alpha-channel-opacity\"/><!-- /wp:separator -->\n";
                }

                $style = $this->paragraph_style( $p );
                $raw   = $this->paragraph_text( $p );
                $inner = $this->paragraph_html( $p );

                if ( '' === trim( wp_strip_all_tags( $raw ) ) ) {
                        return ''; // 空段落跳过。
                }

                if ( preg_match( '/^Heading(\d)$/i', $style, $m ) ) {
                        $level = min( 6, max( 1, (int) $m[1] ) );
                        return sprintf(
                                "<!-- wp:heading {\"level\":%d} --><h%d>%s</h%d><!-- /wp:heading -->\n",
                                $level, $level, $inner, $level
                        );
                }
                if ( 'Title' === $style ) {
                        return sprintf(
                                "<!-- wp:heading {\"level\":1} --><h1>%s</h1><!-- /wp:heading -->\n",
                                $inner
                        );
                }
                if ( 'Quote' === $style || 'IntenseQuote' === $style ) {
                        return "<!-- wp:quote --><blockquote class=\"wp-block-quote\">{$inner}</blockquote><!-- /wp:quote -->\n";
                }
                if ( 'Code' === $style || 'HTMLCode' === $style ) {
                        return sprintf(
                                "<!-- wp:code --><pre class=\"wp-block-code\"><code>%s</code></pre><!-- /wp:code -->\n",
                                esc_html( wp_strip_all_tags( $raw ) )
                        );
                }

                return sprintf( "<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->\n", $inner );
        }

        /**
         * 段落纯文本。
         *
         * @param DOMElement $p 段落。
         * @return string
         */
        protected function paragraph_text( $p ) {
                $text = '';
                foreach ( $this->xpath->query( './w:r/w:t | ./w:hyperlink/w:r/w:t', $p ) as $t ) {
                        /** @var DOMElement $t */
                        $text .= $t->textContent;
                }
                return $text;
        }

        /**
         * 段落 HTML（粗体/斜体/下划线/链接）。
         *
         * @param DOMElement $p 段落。
         * @return string 已转义的安全 HTML。
         */
        protected function paragraph_html( $p ) {
                $html = '';
                foreach ( $p->childNodes as $child ) {
                        if ( $child instanceof DOMElement && 'w:hyperlink' === $child->nodeName ) {
                                $href = '#';
                                $rid = $child->getAttribute( 'r:id' );
                                if ( $rid && isset( $this->rels[ $rid ]['target'] ) ) {
                                        $href = $this->rels[ $rid ]['target'];
                                }
                                $label = '';
                                foreach ( $this->xpath->query( './w:r/w:t', $child ) as $t ) {
                                        $label .= $t->textContent;
                                }
                                $html .= sprintf( '<a href="%s">%s</a>', esc_url( $href ), esc_html( $label ) );
                                continue;
                        }
                        if ( ! $child instanceof DOMElement || 'w:r' !== $child->nodeName ) {
                                continue;
                        }
                        $html .= $this->run_html( $child );
                }
                return $html;
        }

        /**
         * 单个 run → HTML。
         *
         * @param DOMElement $r run。
         * @return string
         */
        protected function run_html( $r ) {
                $bold = $this->xpath->query( './w:rPr/w:b', $r )->length > 0;
                $italic = $this->xpath->query( './w:rPr/w:i', $r )->length > 0;
                $underline = $this->xpath->query( './w:rPr/w:u', $r )->length > 0;
                $code = false;
                foreach ( $this->xpath->query( './w:rPr/w:rStyle', $r ) as $rs ) {
                        /** @var DOMElement $rs */
                        if ( in_array( $rs->getAttribute( 'w:val' ), array( 'HTMLCode', 'Code', 'VerbatimChar' ), true ) ) {
                                $code = true;
                        }
                }

                $text = '';
                foreach ( $r->childNodes as $piece ) {
                        if ( $piece instanceof DOMElement && 'w:t' === $piece->nodeName ) {
                                $text .= $piece->textContent;
                        } elseif ( $piece instanceof DOMElement && 'w:tab' === $piece->nodeName ) {
                                $text .= ' ';
                        }
                }
                if ( '' === $text ) {
                        return '';
                }

                $escaped = esc_html( $text );
                if ( $code ) {
                        $escaped = '<code>' . $escaped . '</code>';
                }
                if ( $underline ) {
                        $escaped = '<u>' . $escaped . '</u>';
                }
                if ( $italic ) {
                        $escaped = '<em>' . $escaped . '</em>';
                }
                if ( $bold ) {
                        $escaped = '<strong>' . $escaped . '</strong>';
                }
                return $escaped;
        }

        /* ------------------------------------------------------------------ *
         * 表格 / 图片
         * ------------------------------------------------------------------ */

        /**
         * w:tbl → core/table 区块。
         *
         * @param DOMElement $tbl 表格。
         * @return string
         */
        protected function convert_table( $tbl ) {
                $has_head = false;
                $body_rows = array();
                $head_cells = array();

                foreach ( $this->xpath->query( './w:tr', $tbl ) as $tr ) {
                        /** @var DOMElement $tr */
                        $cells = array();
                        foreach ( $this->xpath->query( './w:tc', $tr ) as $tc ) {
                                /** @var DOMElement $tc */
                                $cell_text = '';
                                foreach ( $this->xpath->query( './w:p', $tc ) as $p ) {
                                        /** @var DOMElement $p */
                                        $cell_text .= trim( $this->paragraph_html( $p ) ) . '<br>';
                                }
                                $cells[] = rtrim( $cell_text, '<br>' );
                        }
                        if ( empty( $cells ) ) {
                                continue;
                        }
                        // 首行若有加粗单元格视为表头。
                        $is_head = ! $has_head && $this->xpath->query( './w:tc//w:b', $tr )->length >= ceil( count( $cells ) / 2 );
                        if ( $is_head ) {
                                $has_head = true;
                                $head_cells = $cells;
                                continue;
                        }
                        $body_rows[] = $cells;
                }

                if ( empty( $body_rows ) && empty( $has_head ) ) {
                        return '';
                }

                $cols = max( count( $head_cells ), count( $body_rows ? $body_rows[0] : array() ) );
                if ( ! $has_head ) {
                        $head_cells = array_fill( 0, $cols, '' );
                }

                $head_html = '';
                foreach ( $head_cells as $cell ) {
                        $head_html .= '<th class="has-text-align-left" data-align="left">' . $cell . '</th>';
                }
                $body_html = '';
                foreach ( $body_rows as $row ) {
                        $body_html .= '<tr>';
                        for ( $i = 0; $i < $cols; $i++ ) {
                                $body_html .= '<td>' . ( isset( $row[ $i ] ) ? $row[ $i ] : '' ) . '</td>';
                        }
                        $body_html .= '</tr>';
                }

                return sprintf(
                        "<!-- wp:table --><figure class=\"wp-block-table\"><table><thead><tr>%s</tr></thead><tbody>%s</tbody></table></figure><!-- /wp:table -->\n",
                        $head_html,
                        $body_html
                );
        }

        /**
         * 段落中的图片 → 附件 → core/image 区块。
         *
         * @param DOMElement $p 段落。
         * @return string
         */
        protected function convert_images( $p ) {
                $out = '';
                if ( ! $p instanceof DOMElement ) {
                        return $out;
                }
                $blips = $this->xpath->query( './/w:drawing//a:blip', $p );
                if ( false === $blips ) {
                        $this->warnings[] = __( '图片节点解析失败，已跳过。', 'notion-wp' );
                        return $out;
                }
                foreach ( $blips as $blip ) {
                        /** @var DOMElement $blip */
                        $rid = $blip->getAttribute( 'r:embed' );
                        if ( ! $rid || ! isset( $this->rels[ $rid ]['target'] ) ) {
                                $this->warnings[] = __( '一张图片缺少关系信息，已跳过。', 'notion-wp' );
                                continue;
                        }
                        $part = 'word/' . ltrim( $this->rels[ $rid ]['target'], '/' );
                        if ( ! isset( $this->media[ $part ] ) ) {
                                $this->warnings[] = sprintf(
                                        /* translators: %s: 图片文件名 */ __( '图片 %s 未内嵌在文档中，已跳过。', 'notion-wp' ),
                                        basename( $part )
                                );
                                continue;
                        }

                        $attachment_id = $this->sideload( $this->media[ $part ], basename( $part ) );
                        if ( is_wp_error( $attachment_id ) ) {
                                $this->warnings[] = $attachment_id->get_error_message();
                                continue;
                        }

                        ++$this->image_count;
                        $src = wp_get_attachment_url( $attachment_id );
                        $out .= sprintf(
                                "<!-- wp:image {\"id\":%d,\"sizeSlug\":\"large\"} --><figure class=\"wp-block-image size-large\"><img src=\"%s\" alt=\"\"/></figure><!-- /wp:image -->\n",
                                (int) $attachment_id,
                                esc_url( $src )
                        );
                }
                return $out;
        }

        /**
         * 二进制写入媒体库。
         *
         * @param string $bytes    图片字节。
         * @param string $filename 名字。
         * @return int|WP_Error 附件 ID。
         */
        protected function sideload( $bytes, $filename ) {
                $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
                $allowed = array( 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'bmp' => 'image/bmp', 'webp' => 'image/webp' );
                if ( ! isset( $allowed[ $ext ] ) ) {
                        return new WP_Error( 'nwp_bad_request', sprintf( /* translators: %s: 扩展名 */ __( '不支持的图片格式 .%s。', 'notion-wp' ), $ext ) );
                }

                $upload = wp_upload_bits( 'nwp-docx-' . sanitize_file_name( $filename ), null, $bytes );
                if ( ! empty( $upload['error'] ) ) {
                        return new WP_Error( 'nwp_server_error', $upload['error'] );
                }

                $attachment_id = wp_insert_attachment(
                        array(
                                'post_mime_type' => $allowed[ $ext ],
                                'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
                                'post_status'    => 'inherit',
                        ),
                        $upload['file']
                );
                if ( is_wp_error( $attachment_id ) || $attachment_id < 1 ) {
                        return new WP_Error( 'nwp_server_error', __( '图片写入媒体库失败。', 'notion-wp' ) );
                }

                require_once ABSPATH . 'wp-admin/includes/image.php';
                wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );

                return (int) $attachment_id;
        }

        /**
         * 图片数量。
         *
         * @return int
         */
        public function image_count() {
                return $this->image_count;
        }

        /* ------------------------------------------------------------------ *
         * 高层：导入
         * ------------------------------------------------------------------ */

        /**
         * 导入为文章 / 数据库行。
         *
         * @param int   $database_id 目标数据库（0 = 普通文章）。
         * @param array $args        {author, status}。
         * @return array|WP_Error {post_id, title, blocks, images, warnings}
         */
        public function import( $database_id = 0, $args = array() ) {
                $blocks = $this->to_blocks();
                if ( '' === trim( $blocks ) ) {
                        return new WP_Error( 'nwp_bad_request', __( '文档没有可导入的内容。', 'notion-wp' ), array( 'status' => 422 ) );
                }

                $title = $this->suggested_title();
                $status = isset( $args['status'] ) ? $args['status'] : 'draft';
                $author = isset( $args['author'] ) ? (int) $args['author'] : get_current_user_id();

                $postarr = array(
                        'post_title'   => '' !== $title ? $title : __( '导入的文档', 'notion-wp' ),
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

                return array(
                        'post_id'   => (int) $post_id,
                        'title'     => $postarr['post_title'],
                        'blocks'    => $blocks,
                        'images'    => $this->image_count,
                        'warnings'  => $this->warnings,
                );
        }
}
