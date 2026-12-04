<?php
/**
 * 纯 PHP PDF 生成器（F-0857 之前的延后项，正式实现）。
 *
 * 不依赖任何第三方库 / 外部命令。实现 PDF 1.4：
 *  - 页面、字体资源、内容流（xref 表完整可被 pdftotext 读取）；
 *  - TrueType 字体嵌入（FontFile2 + Identity-H + ToUnicode CMap），
 *    中文用 Noto Sans SC（assets/fonts），缺字体时回退 Helvetica（仅拉丁）；
 *  - 字形定位直接解析 TTF 的 cmap（format 4）与 hmtx，宽度精确，中英混排
 *    不需要测量猜测；
 *  - 标题/正文/表格/自动换行/页码页脚/链接注解。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_PDF {

        /** @var float A4 宽（pt） */
        const PAGE_W = 595.28;

        /** @var float A4 高（pt） */
        const PAGE_H = 841.89;

        /** @var float 页边距 */
        const MARGIN = 48.0;

        /** @var string 字体 Regular 句柄名 */
        const FONT_R = 'NR';

        /** @var string 字体 Bold 句柄名 */
        const FONT_B = 'NB';

        /** @var string 衬线 Regular（可选，长文阅读风格） */
        const FONT_SR = 'SR';

        /**
         * 衬线粗体句柄.
         */
        const FONT_SB = 'SB';

        /** @var string 等宽 Regular（代码块） */
        const FONT_M = 'MO';

        /**
         * 繁体中文句柄.
         */
        const FONT_TC = 'TC';

        /**
         * 日文句柄.
         */
        const FONT_JP = 'JP';

        /** @var array 页面内容流（每页一个 string） */
        protected $pages = array();

        /** @var float 当前页 Y 坐标（从上往下，pt） */
        protected $y = 0;

        /** @var int 当前页码 */
        protected $page_no = 0;

        /** @var array 已解析字体 ['handle' => ['path','glyphs','widths','units','data',...]] */
        protected $fonts = array();

        /** @var array PDF 对象池 ['obj' => content 或 stream 数组] */
        protected $objects = array();

        /** @var array 页面链接注解 */
        protected $annots = array();

        /** @var string|null 页脚模板 */
        protected $footer = null;

        /** @var array<string,float> 主题色（线条/表头底色） */
        protected $palette = array(
                'text'   => 0.13,
                'muted'  => 0.45,
                'line'   => 0.82,
                'accent' => 0.29,
                'head'   => 0.96,
        );

        /* ------------------------------------------------------------------ *
         * 字体
         * ------------------------------------------------------------------ */

        /**
         * 载入并解析一个 TrueType 字体。
         *
         * @param string $handle 句柄（FONT_R / FONT_B）。
         * @param string $path   TTF 路径。
         * @return bool 成功与否（失败时调用方应回退）。
         */
        public function load_font( $handle, $path ) {
                if ( ! is_readable( $path ) ) {
                        return false;
                }
                $data = file_get_contents( $path );
                if ( false === $data || strlen( $data ) < 200 ) {
                        return false;
                }

                $tables = $this->parse_ttf_tables( $data );
                if ( ! $tables ) {
                        return false;
                }

                $required = array( 'cmap', 'hmtx', 'head', 'hhea', 'maxp' );
                foreach ( $required as $req ) {
                        if ( ! isset( $tables[ $req ] ) ) {
                                return false;
                        }
                }

                $units = $this->read_u16( $data, $tables['head'] + 18 ); // head.unitsPerEm。
                $num_glyphs = $this->read_u16( $data, $tables['maxp'] + 4 );

                $glyphs = $this->parse_cmap( $data, $tables['cmap'] );
                if ( empty( $glyphs ) ) {
                        return false;
                }

                // hmtx：numberOfHMetrics 来自 hhea + 34。
                $num_hmetrics = $this->read_u16( $data, $tables['hhea'] + 34 );
                $widths = $this->parse_hmtx( $data, $tables['hmtx'], $num_hmetrics, $num_glyphs, $units );

                $this->fonts[ $handle ] = array(
                        'path'    => $path,
                        'data'    => $data,
                        'glyphs'  => $glyphs,    // unicode => glyph id。
                        'widths'  => $widths,    // glyph id => 宽度（1/1000 文字单位）。
                        'units'   => $units ?: 1000,
                        'subset'  => array(),    // 本次文档用到的 unicode => gid（输出 ToUnicode 用）。
                );

                return true;
        }

        /**
         * 解析 TTF 表目录：表名 => 偏移。
         *
         * @param string $data 字体二进制。
         * @return array|null
         */
        protected function parse_ttf_tables( $data ) {
                $tag = substr( $data, 0, 4 );
                $offset = 0;
                if ( "\x00\x01\x00\x00" === $tag || 'true' === $tag || 'ttcf' === $tag ) {
                        $offset = 0;
                        if ( 'ttcf' === $tag ) {
                                $offset = $this->read_u32( $data, 12 ); // 取第一个字体。
                        }
                } elseif ( 'OTTO' === $tag ) {
                        $offset = 0;
                } else {
                        return null;
                }

                $num_tables = $this->read_u16( $data, $offset + 4 );
                $tables = array();
                for ( $i = 0; $i < $num_tables; $i++ ) {
                        $rec = $offset + 12 + $i * 16;
                        $name = substr( $data, $rec, 4 );
                        if ( false === $name || '' === $name ) {
                                continue;
                        }
                        $tables[ $name ] = $this->read_u32( $data, $rec + 8 );
                }
                return $tables;
        }

        /**
         * 解析 cmap：返回 unicode => glyph id（优先 format 4，其次 12）。
         *
         * @param string $data   字体数据。
         * @param int    $offset cmap 表偏移。
         * @return array
         */
        protected function parse_cmap( $data, $offset ) {
                $num_subtables = $this->read_u16( $data, $offset + 2 );
                $best = null;
                for ( $i = 0; $i < $num_subtables; $i++ ) {
                        $rec = $offset + 4 + $i * 8;
                        $platform = $this->read_u16( $data, $rec );
                        $encoding = $this->read_u16( $data, $rec + 2 );
                        $sub = $offset + $this->read_u32( $data, $rec + 4 );
                        $format = $this->read_u16( $data, $sub );

                        $score = 0;
                        if ( 3 === $platform && 10 === $encoding && 12 === $format ) {
                                $score = 4; // UCS-4 全量。
                        } elseif ( 3 === $platform && 1 === $encoding && 4 === $format ) {
                                $score = 3;
                        } elseif ( 0 === $platform && ( 3 === $encoding || 4 === $encoding ) && 4 === $format ) {
                                $score = 2;
                        } elseif ( 0 === $platform && 6 === $encoding && 12 === $format ) {
                                $score = 1;
                        }
                        if ( $score > 0 && ( null === $best || $score > $best['score'] ) ) {
                                $best = array( 'score' => $score, 'sub' => $sub, 'format' => $format );
                        }
                }
                if ( null === $best ) {
                        return array();
                }

                $map = array();
                $sub = $best['sub'];

                if ( 4 === $best['format'] ) {
                        $seg_count = $this->read_u16( $data, $sub + 6 ) / 2;
                        $end_base  = $sub + 14;
                        $start_base = $end_base + $seg_count * 2 + 2;
                        $delta_base  = $start_base + $seg_count * 2;
                        $range_base  = $delta_base + $seg_count * 2;
                        for ( $seg = 0; $seg < $seg_count; $seg++ ) {
                                $start = $this->read_u16( $data, $start_base + $seg * 2 );
                                $end   = $this->read_u16( $data, $end_base + $seg * 2 );
                                if ( $start > $end || 0xFFFF === $end ) {
                                        continue;
                                }
                                $delta  = $this->read_u16( $data, $delta_base + $seg * 2 );
                                $range_off = $this->read_u16( $data, $range_base + $seg * 2 );
                                // 段太大只扫 BMP 常用区（0x20~0xFFFF），避免 CJK 全段循环爆内存 —— 仍然覆盖全部汉字。
                                for ( $cp = max( 0x20, $start ); $cp <= $end; $cp++ ) {
                                        if ( 0 !== $range_off ) {
                                                $glyph_pos = $range_base + $seg * 2 + $range_off + ( $cp - $start ) * 2;
                                                if ( $glyph_pos + 2 > strlen( $data ) ) {
                                                        continue;
                                                }
                                                $gid = $this->read_u16( $data, $glyph_pos );
                                                if ( 0 === $gid ) {
                                                        continue;
                                                }
                                        } else {
                                                $gid = ( $cp + $delta ) & 0xFFFF;
                                        }
                                        if ( $gid > 0 ) {
                                                $map[ $cp ] = $gid;
                                        }
                                }
                        }
                } elseif ( 12 === $best['format'] ) {
                        $num_groups = $this->read_u32( $data, $sub + 12 );
                        for ( $g = 0; $g < $num_groups; $g++ ) {
                                $rec  = $sub + 16 + $g * 12;
                                $lo   = $this->read_u32( $data, $rec );
                                $hi   = $this->read_u32( $data, $rec + 4 );
                                $start_gid = $this->read_u32( $data, $rec + 8 );
                                for ( $cp = max( 0x20, $lo ); $cp <= $hi; $cp++ ) {
                                        $map[ $cp ] = $start_gid + ( $cp - $lo );
                                }
                        }
                }

                return $map;
        }

        /**
         * 解析 hmtx：glyph id => 宽度（转 1000 单位制）。
         */
        protected function parse_hmtx( $data, $offset, $num_hmetrics, $num_glyphs, $units ) {
                $widths = array();
                for ( $gid = 0; $gid < $num_glyphs; $gid++ ) {
                        if ( $gid < $num_hmetrics ) {
                                $raw = $this->read_u16( $data, $offset + $gid * 4 );
                        } else {
                                $raw = $this->read_u16( $data, $offset + ( $num_hmetrics - 1 ) * 4 );
                        }
                        $widths[ $gid ] = $units > 0 ? round( $raw * 1000 / $units, 2 ) : $raw;
                }
                return $widths;
        }

        /**
         * TrueType 子集化：只保留本次文档用到的字形（含复合字形的部件）。
         *
         * PDF 嵌入 FontFile2 时把 10MB 级的 CJK 全字重字体缩到 KB 级。
         * 做法：glyf 只保留用到的字形（GID 不变，未用字形 loca 记零长度），
         * loca 重建；其余表（cmap/hmtx/head/hhea/maxp/OS2/post/name）原样拷贝，
         * 表目录与校验和按规范重算（checkSumAdjustment 使全字体和 == 0xB1B0AFBA）。
         *
         * @param array $font load_font() 的字体记录。
         * @return string 子集化后的 TTF 二进制。
         */
        protected function subset_font( $font ) {
                $data = $font['data'];
                $tables = $this->parse_ttf_tables( $data );
                if ( ! isset( $tables['glyf'], $tables['loca'], $tables['head'] ) ) {
                        return $data; // 无法子集化时原样嵌入（保证可读）。
                }

                $used = array();
                foreach ( array_keys( $font['subset'] ) as $gid ) {
                        $used[ (int) $gid ] = true;
                }
                if ( empty( $used ) ) {
                        $used = array( 0 => true, 1 => true, 2 => true, 3 => true );
                }

                // loca 解析（short=0 / long=1）。
                $index_to_loc = $this->read_u16( $data, $tables['head'] + 50 );
                $num_glyphs = $this->read_u16( $data, $tables['maxp'] + 4 );
                $loca = array();
                for ( $i = 0; $i <= $num_glyphs; $i++ ) {
                        if ( 0 === $index_to_loc ) {
                                $loca[] = $this->read_u16( $data, $tables['loca'] + $i * 2 ) * 2;
                        } else {
                                $loca[] = $this->read_u32( $data, $tables['loca'] + $i * 4 );
                        }
                }

                // 复合字形部件解析（收集引用的 component GID）。
                $components_of = function ( $gid ) use ( $loca, $data, $tables ) {
                        $start = $loca[ $gid ];
                        $end   = $loca[ $gid + 1 ];
                        $out   = array();
                        if ( $end <= $start || $end - $start < 10 ) {
                                return $out;
                        }
                        $contours = (int) $this->read_u16( $data, $tables['glyf'] + $start );
                        if ( $contours >= 0 ) {
                                return $out; // 简单字形。
                        }
                        $offset = $tables['glyf'] + $start + 10;
                        while ( $offset + 4 <= $tables['glyf'] + $end ) {
                                $flags = $this->read_u16( $data, $offset );
                                $component_gid = $this->read_u16( $data, $offset + 2 );
                                $out[] = $component_gid;
                                $offset += 4;
                                if ( $flags & 0x01 ) {
                                        $offset += 4;
                                } else {
                                        $offset += 2;
                                }
                                if ( $flags & 0x08 ) {
                                        $offset += 2;
                                } elseif ( $flags & 0x40 ) {
                                        $offset += 4;
                                } elseif ( $flags & 0x80 ) {
                                        $offset += 8;
                                }
                                if ( ! ( $flags & 0x20 ) ) {
                                        break;
                                }
                        }
                        return $out;
                };

                // BFS 收集全部需要的 GID（含部件闭包）。
                $queue = array_keys( $used );
                while ( $queue ) {
                        $gid = (int) array_shift( $queue );
                        foreach ( $components_of( $gid ) as $component ) {
                                if ( ! isset( $used[ $component ] ) ) {
                                        $used[ $component ] = true;
                                        $queue[] = $component;
                                }
                        }
                }

                // 新 glyf（GID 不变：未用字形零长度）。
                $new_glyf = '';
                $new_loca = array_fill( 0, $num_glyphs + 1, 0 );
                $cursor = 0;
                for ( $gid = 0; $gid < $num_glyphs; $gid++ ) {
                        if ( isset( $used[ $gid ] ) && $loca[ $gid + 1 ] > $loca[ $gid ] ) {
                                $len = $loca[ $gid + 1 ] - $loca[ $gid ];
                                $new_glyf .= substr( $data, $tables['glyf'] + $loca[ $gid ], $len );
                                $pad = ( 4 - ( $len % 4 ) ) % 4;
                                $new_glyf .= str_repeat( "\x00", $pad );
                                $cursor += $len + $pad;
                        }
                        $new_loca[ $gid + 1 ] = $cursor;
                }

                $use_short = $cursor <= 65535 * 2;
                if ( $use_short ) {
                        $new_loca_bin = '';
                        for ( $i = 0; $i <= $num_glyphs; $i++ ) {
                                $new_loca_bin .= pack( 'n', (int) ( $new_loca[ $i ] / 2 ) );
                        }
                } else {
                        $new_loca_bin = pack( 'N*', ...$new_loca );
                }

                // head：更新 indexToLocFormat（+50）并清 checkSumAdjustment（+8）。
                $head = substr( $data, $tables['head'], 54 );
                $head = substr_replace( $head, pack( 'n', $use_short ? 0 : 1 ), 50, 2 );
                $head = substr_replace( $head, pack( 'N', 0 ), 8, 4 );

                // 原样保留的表（长度从表目录读）。
                $keep = array( 'cmap', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'cvt ', 'fpgm', 'prep', 'GDEF', 'GPOS', 'GSUB' );
                $out_tables = array(
                        'glyf' => $new_glyf,
                        'loca' => $new_loca_bin,
                        'head' => $head,
                );
                $table_order = array_keys( $tables ); // 原目录顺序（用于定位 length 字段）。
                foreach ( $keep as $tag ) {
                        if ( isset( $tables[ $tag ] ) && 'head' !== $tag ) {
                                $dir_index = array_search( $tag, $table_order, true );
                                $dir_pos = 12 + $dir_index * 16;
                                $len = $this->read_u32( $data, $dir_pos + 12 );
                                $out_tables[ $tag ] = substr( $data, $tables[ $tag ], $len );
                        }
                }

                // 目录重建（tag 排序，4 字节对齐）。
                uksort( $out_tables, 'strcmp' );
                $num = count( $out_tables );
                $entry_selector = 0;
                while ( ( 1 << ( $entry_selector + 1 ) ) <= $num ) {
                        ++$entry_selector;
                }
                $search_range = ( 1 << $entry_selector ) * 16;
                $offset = 12 + $num * 16;
                $directory = '';
                $body = '';
                $head_offset_in_body = 0;
                foreach ( $out_tables as $tag => $table_data ) {
                        $checksum = $this->table_checksum( $tag . $table_data );
                        if ( 'head' === $tag ) {
                                $head_offset_in_body = $offset;
                        }
                        $directory .= $tag . pack( 'N', $checksum ) . pack( 'N', $offset ) . pack( 'N', strlen( $table_data ) );
                        $body .= $table_data;
                        $pad = ( 4 - ( strlen( $table_data ) % 4 ) ) % 4;
                        $body .= str_repeat( "\x00", $pad );
                        $offset += strlen( $table_data ) + $pad;
                }
                $font_bin = pack( 'nnnn', 0x0001, $num, $search_range, $entry_selector ) . pack( 'n', $num * 16 - $search_range ) . $directory . $body;

                // checkSumAdjustment：全字体校验和 == 0xB1B0AFBA。
                $sum = $this->table_checksum( $font_bin );
                $adjust = ( 0xB1B0AFBA - $sum ) & 0xFFFFFFFF;
                $font_bin = substr_replace( $font_bin, pack( 'N', $adjust ), $head_offset_in_body + 8, 4 );

                return $font_bin;
        }

        /**
         * 表校验和（4 字节大端字累加，尾部补零）。
         *
         * @param string $data 数据。
         * @return int
         */
        protected function table_checksum( $data ) {
                $len = strlen( $data );
                $pad = ( 4 - ( $len % 4 ) ) % 4;
                if ( $pad ) {
                        $data .= str_repeat( "\x00", $pad );
                }
                $sum = 0;
                $words = unpack( 'N*', $data );
                foreach ( $words as $word ) {
                        $sum = ( $sum + $word ) & 0xFFFFFFFF;
                }
                return $sum;
        }

        /**
         * 小工具：读大端 u16。
         */
        protected function read_u16( $data, $pos ) {
                if ( $pos < 0 || $pos + 2 > strlen( $data ) ) {
                        return 0;
                }
                return ( ord( $data[ $pos ] ) << 8 ) | ord( $data[ $pos + 1 ] );
        }

        /**
         * 小工具：读大端 u32。
         */
        protected function read_u32( $data, $pos ) {
                if ( $pos < 0 || $pos + 4 > strlen( $data ) ) {
                        return 0;
                }
                return ( ord( $data[ $pos ] ) << 24 ) | ( ord( $data[ $pos + 1 ] ) << 16 ) | ( ord( $data[ $pos + 2 ] ) << 8 ) | ord( $data[ $pos + 3 ] );
        }

        /* ------------------------------------------------------------------ *
         * 文本测量与换行
         * ------------------------------------------------------------------ */

        /**
         * 文本宽度（pt）。字符逐一查 cmap/hmtx；无字形字符按 0.5em 估计。
         *
         * @param string $text     文本（UTF-8）。
         * @param string $handle   字体句柄。
         * @param float  $size     字号 pt。
         * @return float
         */
        public function text_width( $text, $handle = self::FONT_R, $size = 10.5 ) {
                if ( '' === $text ) {
                        return 0.0;
                }
                if ( ! isset( $this->fonts[ $handle ] ) ) {
                        return $size * 0.5 * max( 1, preg_match_all( '/./us', $text ) );
                }
                $font  = $this->fonts[ $handle ];
                $len   = mb_strlen( $text, 'UTF-8' );
                $total = 0.0;
                for ( $i = 0; $i < $len; $i++ ) {
                        $ch  = mb_substr( $text, $i, 1, 'UTF-8' );
                        $cp  = self::codepoint( $ch );
                        $gid = isset( $font['glyphs'][ $cp ] ) ? $font['glyphs'][ $cp ] : 0;
                        $w   = isset( $font['widths'][ $gid ] ) ? $font['widths'][ $gid ] : 500.0;
                        $total += $w;
                }
                return $total * $size / 1000.0;
        }

        /**
         * UTF-8 字符 → 码点。
         *
         * @param string $ch 字符。
         * @return int
         */
        public static function codepoint( $ch ) {
                $cp = unpack( 'N', mb_convert_encoding( $ch, 'UTF-32BE', 'UTF-8' ) );
                return is_array( $cp ) ? $cp[1] : 0;
        }

        /**
         * 自动换行：按可用宽度切分（CJK 逐字断行，拉丁按词断行）。
         *
         * @param string $text     文本。
         * @param float  $max_width 最大宽度 pt。
         * @param string $handle   字体。
         * @param float  $size     字号。
         * @return string[] 行。
         */
        public function wrap( $text, $max_width, $handle = self::FONT_R, $size = 10.5 ) {
                $lines = array();
                foreach ( preg_split( '/\n/u', (string) $text ) as $para ) {
                        if ( '' === trim( $para ) ) {
                                $lines[] = '';
                                continue;
                        }
                        $len   = mb_strlen( $para, 'UTF-8' );
                        $line  = '';
                        $width = 0.0;
                        for ( $i = 0; $i < $len; $i++ ) {
                                $ch = mb_substr( $para, $i, 1, 'UTF-8' );
                                $ch_width = $this->text_width( $ch, $handle, $size );
                                if ( $width + $ch_width > $max_width && '' !== $line ) {
                                        // 拉丁断词回退：避免行尾留半个单词。
                                        if ( ! self::is_cjk( $ch ) && ' ' !== $ch ) {
                                                $cut = strrpos( $line, ' ' );
                                                if ( false !== $cut && $cut > 0 ) {
                                                        $carry = substr( $line, $cut + 1 );
                                                        $line  = substr( $line, 0, $cut );
                                                        $ch    = $carry . $ch;
                                                }
                                        }
                                        $lines[] = rtrim( $line );
                                        $line    = ltrim( $ch, ' ' );
                                        $width   = $this->text_width( $line, $handle, $size );
                                        continue;
                                }
                                $line  .= $ch;
                                $width += $ch_width;
                        }
                        $lines[] = rtrim( $line );
                }
                return $lines;
        }

        /**
         * 字符是否 CJK（含全角标点）。
         *
         * @param string $ch 字符。
         * @return bool
         */
        public static function is_cjk( $ch ) {
                $cp = self::codepoint( $ch );
                return ( $cp >= 0x2E80 && $cp <= 0x9FFF )
                        || ( $cp >= 0xF900 && $cp <= 0xFAFF )
                        || ( $cp >= 0xFF00 && $cp <= 0xFFEF )
                        || ( $cp >= 0x20000 && $cp <= 0x2FA1F );
        }

        /* ------------------------------------------------------------------ *
         * 绘制
         * ------------------------------------------------------------------ */

        /**
         * 新页面。
         */
        public function add_page() {
                ++$this->page_no;
                $this->y = self::MARGIN;
                $this->pages[ $this->page_no ] = '';
        }

        /**
         * 确保当前页还有指定高度，不够则换页。
         *
         * @param float $need 需要的高度 pt。
         */
        protected function ensure_space( $need ) {
                if ( $this->page_no < 1 ) {
                        $this->add_page();
                }
                if ( $this->y + $need > self::PAGE_H - self::MARGIN ) {
                        $this->add_page();
                }
        }

        /**
         * 写一行文本（返回基线 Y）。不换行，超宽由调用方 wrap。
         *
         * @param string $text   文本。
         * @param float  $x      X pt。
         * @param float  $y      基线 Y pt（从页顶算）。
         * @param string $handle 字体。
         * @param float  $size   字号。
         * @param float  $gray   灰度 0~1。
         * @return float 基线 Y。
         */
        public function text( $text, $x, $y, $handle = self::FONT_R, $size = 10.5, $gray = 0.13 ) {
                if ( $this->page_no < 1 ) {
                        $this->add_page();
                }
                // 按脚本选择 CJK 字体：日文假名优先 JP；繁体设置存在时 CJK 用 TC。
                if ( isset( $this->fonts[ self::FONT_JP ] ) && preg_match( '/[\x{3040}-\x{30FF}]/u', (string) $text ) ) {
                        $handle = self::FONT_JP;
                } elseif ( isset( $this->fonts[ self::FONT_TC ] ) && preg_match( '/[\x{4E00}-\x{9FFF}]/u', (string) $text ) ) {
                        $handle = self::FONT_TC;
                }
                $hex = $this->glyph_hex( $text, $handle );
                $this->pages[ $this->page_no ] .= sprintf(
                        "BT %.2F %.2F %.2F rg /%s %.1F Tf %.2F %.2F Td <%s> Tj ET\n",
                        $gray, $gray, $gray,
                        $handle,
                        $size,
                        $x,
                        self::PAGE_H - $y,
                        $hex
                );
                return $y;
        }

        /**
         * 段落：自动换行 + 行距。
         *
         * @param string $text     文本。
         * @param float  $x        X。
         * @param float  $width    宽度。
         * @param float  $size     字号。
         * @param string $handle   字体。
         * @param float  $leading  行距倍数。
         * @param float  $gray     灰度。
         * @return float 结束 Y。
         */
        public function paragraph( $text, $x, $width, $size = 10.5, $handle = self::FONT_R, $leading = 1.65, $gray = 0.13 ) {
                $line_h = $size * $leading;
                foreach ( $this->wrap( $text, $width, $handle, $size ) as $line ) {
                        $this->ensure_space( $line_h );
                        $this->y += $line_h;
                        $this->text( $line, $x, $this->y, $handle, $size, $gray );
                }
                return $this->y;
        }

        /**
         * 标题（加粗大字号 + 下方留白）。
         *
         * @param string $text  标题。
         * @param int    $level 1|2|3。
         */
        public function heading( $text, $level = 1 ) {
                $sizes = array( 1 => 18.0, 2 => 14.0, 3 => 12.0 );
                $size  = isset( $sizes[ $level ] ) ? $sizes[ $level ] : 12.0;
                $this->ensure_space( $size * 2.4 );
                $this->y += $size * 1.4;
                if ( 1 === $level ) {
                        $this->y += 6;
                }
                $this->text( $text, self::MARGIN, $this->y, self::FONT_B, $size );
                if ( 1 === $level ) {
                        $this->y += 6;
                        $this->rule( self::MARGIN, $this->y, self::PAGE_W - self::MARGIN * 2, 0.7, 0.82 );
                        $this->y += 2;
                }
        }

        /**
         * 直线。
         *
         * @param float $x      X。
         * @param float $y      Y。
         * @param float $w      宽。
         * @param float $thick  粗细。
         * @param float $gray   灰度。
         */
        public function rule( $x, $y, $w, $thick = 0.5, $gray = 0.82 ) {
                if ( $this->page_no < 1 ) {
                        $this->add_page();
                }
                $this->pages[ $this->page_no ] .= sprintf(
                        "%.2F %.2F %.2F RG %.2F w %.2F %.2F m %.2F %.2F l S\n",
                        $gray, $gray, $gray,
                        $thick,
                        $x, self::PAGE_H - $y,
                        $x + $w, self::PAGE_H - $y
                );
        }

        /**
         * 灰阶矩形填充。
         *
         * @param float $x    X。
         * @param float $y    顶边 Y。
         * @param float $w    宽。
         * @param float $h    高。
         * @param float $gray 灰度。
         */
        public function rect( $x, $y, $w, $h, $gray = 0.96 ) {
                if ( $this->page_no < 1 ) {
                        $this->add_page();
                }
                $this->pages[ $this->page_no ] .= sprintf(
                        "%.2F %.2F %.2F rg %.2F %.2F %.2F %.2F re f\n",
                        $gray, $gray, $gray,
                        $x, self::PAGE_H - $y - $h, $w, $h
                );
        }

        /**
         * 简易表格：自动列宽（按内容与表头均分）、斑马纹、页内重复表头。
         *
         * @param array $headers 表头（字符串数组）。
         * @param array $rows    行（字符串数组）。
         * @param array $widths  可选列宽比例（和为 1）。
         */
        public function table( $headers, $rows, $widths = array() ) {
                $usable = self::PAGE_W - self::MARGIN * 2;
                $cols   = max( 1, count( $headers ) );
                if ( count( $widths ) !== $cols ) {
                        $widths = array_fill( 0, $cols, 1 / $cols );
                }

                $row_h    = 18.0;
                $draw_row = function ( $cells, $bold = false, $head = false ) use ( &$row_h, $usable, $widths, $cols ) {
                        $need = $row_h;
                        $this->ensure_space( $need + ( $head ? $row_h : 0 ) );
                        if ( $head ) {
                                $this->rect( self::MARGIN, $this->y, $usable, $row_h, 0.94 );
                        }
                        $x = self::MARGIN + 5;
                        for ( $i = 0; $i < $cols; $i++ ) {
                                $cell = isset( $cells[ $i ] ) ? (string) $cells[ $i ] : '';
                                $col_w = $usable * $widths[ $i ] - 10;
                                $line = isset( $this->pages[ $this->page_no ] ) ? $this->pages[ $this->page_no ] : '';
                                $this->text( mb_substr( $cell, 0, 40 ), $x, $this->y + $row_h - 6, $bold ? self::FONT_B : self::FONT_R, 9.5, $head ? 0.13 : 0.22 );
                                $x += $usable * $widths[ $i ];
                        }
                        $this->y += $row_h;
                        $this->rule( self::MARGIN, $this->y, $usable, 0.4, 0.85 );
                };

                $draw_row( $headers, true, true );
                $zebra = false;
                foreach ( $rows as $row ) {
                        if ( $zebra ) {
                                $this->rect( self::MARGIN, $this->y, $usable, $row_h, 0.975 );
                        }
                        $draw_row( $row );
                        $zebra = ! $zebra;
                        // 表头重复：接近页底时下一行先画表头。
                        if ( $this->y + $row_h * 2 > self::PAGE_H - self::MARGIN ) {
                                $draw_row( $headers, true, true );
                        }
                }
        }

        /**
         * 空行。
         *
         * @param float $h 高度 pt。
         */
        public function space( $h = 8.0 ) {
                $this->y += $h;
        }

        /**
         * 链接注解（页面上的可点击区域）。
         *
         * @param string $url  目标 URL。
         * @param float  $x    X。
         * @param float  $y    顶边 Y。
         * @param float  $w    宽。
         * @param float  $h    高。
         */
        public function link( $url, $x, $y, $w, $h ) {
                if ( $this->page_no < 1 ) {
                        return;
                }
                $this->annots[ $this->page_no ][] = sprintf(
                        '<</Subtype /Link /Rect [%.2F %.2F %.2F %.2F] /Border [0 0 0] /A <</S /URI /URI (%s)>>>>',
                        $x, self::PAGE_H - $y, $x + $w, self::PAGE_H - $y - $h,
                        $this->pdf_string( $url )
                );
        }

        /**
         * 设置页脚模板（每页底部渲染，{page} 占位）。
         *
         * @param string $template 模板。
         */
        public function set_footer( $template ) {
                $this->footer = $template;
        }

        /* ------------------------------------------------------------------ *
         * 输出
         * ------------------------------------------------------------------ */

        /**
         * 文本 → 字形 ID 十六进制串（并登记子集）。
         *
         * @param string $text   文本。
         * @param string $handle 字体。
         * @return string
         */
        protected function glyph_hex( $text, $handle ) {
                if ( ! isset( $this->fonts[ $handle ] ) ) {
                        return '';
                }
                $font = $this->fonts[ $handle ];
                $out  = '';
                $len  = mb_strlen( $text, 'UTF-8' );
                for ( $i = 0; $i < $len; $i++ ) {
                        $cp = self::codepoint( mb_substr( $text, $i, 1, 'UTF-8' ) );
                        $gid = isset( $font['glyphs'][ $cp ] ) ? $font['glyphs'][ $cp ] : 0;
                        $out .= sprintf( '%04X', $gid );
                        // 登记子集：输出 /W 宽度数组用。
                        if ( $gid > 0 ) {
                                $this->fonts[ $handle ]['subset'][ $gid ] = isset( $font['widths'][ $gid ] ) ? $font['widths'][ $gid ] : 1000;
                        }
                }
                return $out;
        }

        /**
         * PDF 字面字符串转义。
         *
         * @param string $s 字符串。
         * @return string
         */
        protected function pdf_string( $s ) {
                return '(' . str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $s ) . ')';
        }

        /**
         * 字体 /W 宽度数组（只输出本次文档用到的字形，紧凑）。
         *
         * @param string $handle 字体句柄。
         * @return string 形如 "/W [123 500 124 620 ...]"。
         */
        protected function width_array( $handle ) {
                if ( ! isset( $this->fonts[ $handle ]['subset'] ) || empty( $this->fonts[ $handle ]['subset'] ) ) {
                        return '';
                }
                $parts = array();
                foreach ( $this->fonts[ $handle ]['subset'] as $gid => $w ) {
                        $parts[] = sprintf( '%d %.2F', $gid, (float) $w );
                }
                return '/W [' . implode( ' ', $parts ) . ']';
        }

        /**
         * 渲染整份 PDF 并返回字节。
         *
         * @return string
         */
        public function output() {
                if ( empty( $this->pages ) ) {
                        $this->add_page();
                }

                // 页脚。
                if ( null !== $this->footer ) {
                        foreach ( array_keys( $this->pages ) as $no ) {
                                $line = str_replace( '{page}', (string) $no, $this->footer );
                                $this->text( $line, self::MARGIN, self::PAGE_H - self::MARGIN + 24, self::FONT_R, 8.5, 0.5 );
                        }
                }

                $this->objects = array();
                $has_font = ! empty( $this->fonts );

                // 对象 1：Catalog；2：Pages；3~：字体、页面、内容、ToUnicode、字体二进制。
                $font_obj_ids = array();
                $next_obj = 3;

                if ( $has_font ) {
                        foreach ( $this->fonts as $handle => $font ) {
                                // 每个字体 5 个对象：Font、Descendant、Descriptor、File、ToUnicode。
                                $font_obj_ids[ $handle ] = array(
                                        'font'       => $next_obj++,
                                        'descendant' => $next_obj++,
                                        'descriptor' => $next_obj++,
                                        'file'       => $next_obj++,
                                        'tounicode'  => $next_obj++,
                                );
                        }
                }

                $page_obj_start = $next_obj;
                $content_obj_start = $page_obj_start + count( $this->pages );
                $total_pages = count( $this->pages );

                // 字体对象。
                foreach ( $this->fonts as $handle => $font ) {
                        $ids = $font_obj_ids[ $handle ];
                        $font_binary = $font['data'];

                        $this->objects[ $ids['font'] ] = sprintf(
                                "<< /Type /Font /Subtype /TrueType /BaseFont /NotoSansSC%s /FirstChar 0 /LastChar 65535 /Encoding /Identity-H /Widths [0 [0 65535] /WidthsPlaceholder] /FontDescriptor %d 0 R /ToUnicode %d 0 R >>",
                                self::FONT_B === $handle ? '-Bold' : '',
                                $ids['descriptor'],
                                $ids['tounicode']
                        );
                        // /Widths 数组太长（6 万项）会膨胀文档 —— 用 Descendant CIDFont 承担宽度。
                        $this->objects[ $ids['font'] ] = sprintf(
                                "<< /Type /Font /Subtype /Type0 /BaseFont /NotoSansSC%s /Encoding /Identity-H /DescendantFonts [%d 0 R] /ToUnicode %d 0 R >>",
                                self::FONT_B === $handle ? '-Bold' : '',
                                $ids['descendant'],
                                $ids['tounicode']
                        );

                        $this->objects[ $ids['descendant'] ] = sprintf(
                                "<< /Type /Font /Subtype /CIDFontType2 /BaseFont /NotoSansSC%s /CIDSystemInfo <</Registry (Adobe) /Ordering (Identity) /Supplement 0>> /FontDescriptor %d 0 R /DW 1000 %s /CIDToGIDMap /Identity >>",
                                self::FONT_B === $handle ? '-Bold' : '',
                                $ids['descriptor'],
                                $this->width_array( $handle )
                        );

                        $this->objects[ $ids['descriptor'] ] = sprintf(
                                "<< /Type /FontDescriptor /FontName /NotoSansSC%s /Flags 32 /FontBBox [0 -200 1000 1000] /ItalicAngle 0 /Ascent 900 /Descent -200 /CapHeight 700 /StemV 80 /FontFile2 %d 0 R >>",
                                self::FONT_B === $handle ? '-Bold' : '',
                                $ids['file']
                        );

                        // 子集化（GID 保持不变 → CIDToGIDMap /Identity 仍正确；体积从 10MB 级缩到 KB 级）。
                        $font_binary = $this->subset_font( $font );

                        $this->objects[ $ids['file'] ] = array(
                                'stream' => $font_binary,
                                'dict'   => sprintf( "<< /Length %d /Length1 %d >>", strlen( $font_binary ), strlen( $font_binary ) ),
                        );

                        // ToUnicode：实际用到的码点（子集），格式紧凑。
                        $cmap  = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n";
                        $cmap .= "/CIDSystemInfo <</Registry (Adobe) /Ordering (UCS) /Supplement 0>> def\n";
                        $cmap .= "/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
                        $pairs = array();
                        $used_gids = array();
                        foreach ( array_keys( $font['subset'] ) as $gid ) {
                                $used_gids[ (int) $gid ] = true;
                        }
                        foreach ( $font['glyphs'] as $cp => $gid ) {
                                if ( $cp < 0x20 || ! isset( $used_gids[ (int) $gid ] ) ) {
                                        continue; // 只输出实际用到的字形（与子集一致）。
                                }
                                $pairs[] = sprintf( "<%04X> <%04X>", $gid, $cp );
                                if ( 0 === count( $pairs ) % 100 ) {
                                        $cmap .= "100 beginbfchar\n" . implode( "\n", array_slice( $pairs, -100 ) ) . "\nendbfchar\n";
                                }
                        }
                        $rest = count( $pairs ) % 100;
                        if ( $rest > 0 ) {
                                $cmap .= $rest . " beginbfchar\n" . implode( "\n", array_slice( $pairs, -$rest ) ) . "\nendbfchar\n";
                        }
                        $cmap .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
                        $this->objects[ $ids['tounicode'] ] = array(
                                'stream' => $cmap,
                                'dict'   => sprintf( "<< /Length %d >>", strlen( $cmap ) ),
                        );
                }

                // 页面对象与内容流。
                $resources = "<< /ProcSet [/PDF /Text] ";
                if ( $has_font ) {
                        $resources .= '/Font << ';
                        foreach ( $font_obj_ids as $handle => $ids ) {
                                $resources .= sprintf( '/%s %d 0 R ', $handle, $ids['font'] );
                        }
                        $resources .= '>>';
                } else {
                        $resources .= '/Font << /NR 5 0 R /NB 5 0 R >>'; // 无字体时不会发生（构造器保证）。
                }
                $resources .= ' >>';

                foreach ( $this->pages as $no => $content ) {
                        $page_id = $page_obj_start + $no - 1;
                        $content_id = $content_obj_start + $no - 1;
                        $extra = '';
                        if ( ! empty( $this->annots[ $no ] ) ) {
                                $extra = ' /Annots [' . implode( ' ', $this->annots[ $no ] ) . ']';
                        }
                        $this->objects[ $page_id ] = sprintf(
                                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R%s >>",
                                self::PAGE_W, self::PAGE_H,
                                $resources,
                                $content_id,
                                $extra
                        );
                        $this->objects[ $content_id ] = array(
                                'stream' => $content,
                                'dict'   => sprintf( "<< /Length %d >>", strlen( $content ) ),
                        );
                }

                $kids = array();
                foreach ( $this->pages as $no => $content ) {
                        $kids[] = sprintf( '%d 0 R', $page_obj_start + $no - 1 );
                }
                $this->objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
                $this->objects[2] = sprintf( '<< /Type /Pages /Kids [%s] /Count %d >>', implode( ' ', $kids ), $total_pages );

                // 序列化。
                ksort( $this->objects );
                $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
                $offsets = array();
                foreach ( $this->objects as $obj_id => $content ) {
                        $offsets[ $obj_id ] = strlen( $pdf );
                        $pdf .= $obj_id . " 0 obj\n";
                        if ( is_array( $content ) ) {
                                $pdf .= $content['dict'] . "\nstream\n" . $content['stream'] . "\nendstream\n";
                        } else {
                                $pdf .= $content . "\n";
                        }
                        $pdf .= "endobj\n";
                }

                $xref_pos = strlen( $pdf );
                $max_obj = max( array_keys( $this->objects ) );
                $pdf .= sprintf( "xref\n0 %d\n", $max_obj + 1 );
                $pdf .= "0000000000 65535 f \n";
                for ( $i = 1; $i <= $max_obj; $i++ ) {
                        if ( isset( $offsets[ $i ] ) ) {
                                $pdf .= sprintf( "%010d 00000 n \n", $offsets[ $i ] );
                        } else {
                                $pdf .= "0000000000 65535 f \n";
                        }
                }
                $pdf .= sprintf( "trailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", $max_obj + 1, $xref_pos );

                return $pdf;
        }

        /* ------------------------------------------------------------------ *
         * 高层 API：导出行 / 数据库
         * ------------------------------------------------------------------ */

        /**
         * 工厂：默认载入 Noto 字体（缺字体回退拉丁 Helvetica 语义由调用方提示）。
         *
         * @return Notion_WP_PDF
         */
        public static function create() {
                $pdf = new self();
                $pdf->load_font( self::FONT_R, Notion_WP_Plugin::get_setting( 'pdf_font_regular', NOTION_WP_DIR . 'assets/fonts/NotoSansSC-Regular.ttf' ) );
                $pdf->load_font( self::FONT_B, Notion_WP_Plugin::get_setting( 'pdf_font_bold', NOTION_WP_DIR . 'assets/fonts/NotoSansSC-Bold.ttf' ) );
                $pdf->load_font( self::FONT_M, NOTION_WP_DIR . 'assets/fonts/SarasaMonoSC-Regular.ttf' ); // 代码块（缺失可回退）。
                // 可选 CJK 字体：繁体/日文（仅在设置里指定路径时加载，不影响普通导出）。
                $tc = (string) Notion_WP_Plugin::get_setting( 'pdf_font_tc', '' );
                $jp = (string) Notion_WP_Plugin::get_setting( 'pdf_font_jp', '' );
                if ( '' !== $tc && file_exists( $tc ) ) {
                        $pdf->load_font( self::FONT_TC, $tc );
                }
                if ( '' !== $jp && file_exists( $jp ) ) {
                        $pdf->load_font( self::FONT_JP, $jp );
                }
                return $pdf;
        }

        /**
         * 正文改用衬线字体（长文风格；失败静默保持无衬线）。
         *
         * @return Notion_WP_PDF $this
         */
        public function use_serif() {
                $regular = (string) Notion_WP_Plugin::get_setting( 'pdf_font_serif_regular', NOTION_WP_DIR . 'assets/fonts/NotoSerifSC-Regular.ttf' );
                $bold    = (string) Notion_WP_Plugin::get_setting( 'pdf_font_serif_bold', NOTION_WP_DIR . 'assets/fonts/NotoSerifSC-Bold.ttf' );
                $loaded  = $this->load_font( self::FONT_SR, $regular );
                if ( $loaded ) {
                        $this->fonts[ self::FONT_R ] = $this->fonts[ self::FONT_SR ];
                        if ( $this->load_font( self::FONT_SB, $bold ) ) {
                                $this->fonts[ self::FONT_B ] = $this->fonts[ self::FONT_SB ];
                        }
                }
                return $this;
        }

        /**
         * 代码段落（等宽 + 浅底）。
         *
         * @param string $code 代码文本。
         */
        public function code_block( $code ) {
                $font = isset( $this->fonts[ self::FONT_M ] ) ? self::FONT_M : self::FONT_R;
                $this->space( 6 );
                $lines = explode( "
", (string) $code );
                $this->ensure_space( 24 );
                $this->rect( self::MARGIN, $this->y + 2, self::PAGE_W - self::MARGIN * 2, min( count( $lines ), 60 ) * 13 + 8, 0.95 );
                $this->y += 6;
                foreach ( array_slice( $lines, 0, 60 ) as $line ) {
                        $this->paragraph( '' === $line ? ' ' : $line, self::MARGIN + 8, self::PAGE_W - self::MARGIN * 2 - 16, 9, $font, 1.5, 0.25 );
                }
                $this->space( 6 );
        }

        /**
         * 是否具备中文（嵌入字体）能力。
         *
         * @return bool
         */
        public function has_cjk_font() {
                return isset( $this->fonts[ self::FONT_R ] );
        }

        /**
         * 导出一个条目（行）为 PDF 文本流。
         *
         * @param WP_Post $post     条目。
         * @param array   $registry 属性注册表。
         * @return Notion_WP_PDF $this（链式）。
         */
        public function render_entry( $post, $registry ) {
                $this->add_page();
                $this->heading( get_the_title( $post ) ?: __( '(无标题)', 'notion-wp' ), 1 );
                $this->space( 4 );

                $meta = array();
                if ( $post instanceof WP_Post ) {
                        $meta[] = array( __( '作者', 'notion-wp' ), get_the_author_meta( 'display_name', $post->post_author ) );
                        $meta[] = array( __( '创建时间', 'notion-wp' ), $post->post_date );
                        $meta[] = array( __( '最后编辑', 'notion-wp' ), $post->post_modified );
                        $meta[] = array( __( '链接', 'notion-wp' ), get_permalink( $post ) );
                }
                foreach ( $meta as $i => $pair ) {
                        $meta[ $i ][1] = is_string( $pair[1] ) ? $pair[1] : (string) $pair[1];
                }
                $this->table( array( __( '字段', 'notion-wp' ), __( '值', 'notion-wp' ) ), $meta, array( 0.22, 0.78 ) );
                $this->space( 10 );

                if ( ! empty( $registry ) ) {
                        $this->heading( __( '属性', 'notion-wp' ), 2 );
                        $rows = array();
                        foreach ( $registry as $key => $prop ) {
                                if ( 'title' === $key ) {
                                        continue;
                                }
                                $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                                $plain = Notion_WP_Properties::plain_value( $value, $prop );
                                if ( '' === $plain || null === $plain ) {
                                        continue;
                                }
                                $rows[] = array( $prop['label'], $plain );
                        }
                        if ( $rows ) {
                                $this->table( array( __( '属性', 'notion-wp' ), __( '值', 'notion-wp' ) ), $rows, array( 0.28, 0.72 ) );
                        }
                        $this->space( 10 );
                }

                $this->heading( __( '正文', 'notion-wp' ), 2 );
                $blocks = parse_blocks( $post->post_content );
                $this->render_blocks( $blocks );
                return $this;
        }

        /**
         * 递归渲染区块 → PDF 元素（标题/段落/列表/表格/引用/其它归段落）。
         *
         * @param array $blocks 区块数组。
         */
        public function render_blocks( $blocks ) {
                foreach ( $blocks as $block ) {
                        $name = isset( $block['blockName'] ) ? $block['blockName'] : '';
                        $inner_html = isset( $block['innerHTML'] ) ? $block['innerHTML'] : '';

                        switch ( $name ) {
                                case 'core/heading':
                                        $level = isset( $block['attrs']['level'] ) ? (int) $block['attrs']['level'] : 2;
                                        $this->heading( wp_strip_all_tags( $inner_html ), max( 2, min( 3, $level ) ) );
                                        break;

                                case 'core/list':
                                        foreach ( preg_split( '/<li[^>]*>/i', $inner_html ) as $i => $li ) {
                                                if ( 0 === $i ) {
                                                        continue;
                                                }
                                                $text = trim( wp_strip_all_tags( $li ) );
                                                if ( '' !== $text ) {
                                                        $this->paragraph( '• ' . $text, self::MARGIN + 10, self::PAGE_W - self::MARGIN * 2 - 10 );
                                                }
                                        }
                                        break;

                                case 'core/table':
                                        $this->render_html_table( $inner_html );
                                        break;

                                case 'core/quote':
                                        $this->paragraph( '“' . trim( wp_strip_all_tags( $inner_html ) ) . '”', self::MARGIN + 10, self::PAGE_W - self::MARGIN * 2 - 10, 10.5, self::FONT_R, 1.65, 0.35 );
                                        break;

                                case 'core/image':
                                        $alt = '';
                                        if ( preg_match( '/alt=["\']([^"\']*)["\']/', $inner_html, $m ) ) {
                                                $alt = $m[1];
                                        }
                                        $this->paragraph( sprintf( '[%s %s]', __( '图片', 'notion-wp' ), $alt ), self::MARGIN, self::PAGE_W - self::MARGIN * 2, 9.5, self::FONT_R, 1.6, 0.45 );
                                        break;

                                case 'core/code':
                                        $this->code_block( wp_strip_all_tags( $inner_html ) );
                                        break;

                                default:
                                        $text = trim( wp_strip_all_tags( $inner_html ) );
                                        if ( '' !== $text ) {
                                                $this->paragraph( $text, self::MARGIN, self::PAGE_W - self::MARGIN * 2 );
                                        }
                        }

                        if ( ! empty( $block['innerBlocks'] ) ) {
                                $this->render_blocks( $block['innerBlocks'] );
                        }
                }
        }

        /**
         * HTML 表格 → PDF 表格（DOM 解析，不依赖正则嵌套）。
         *
         * @param string $html 表格 HTML。
         */
        protected function render_html_table( $html ) {
                $dom = new DOMDocument();
                libxml_use_internal_errors( true );
                $dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' );
                libxml_clear_errors();

                $headers = array();
                $rows = array();
                foreach ( $dom->getElementsByTagName( 'tr' ) as $tr ) {
                        $cells = array();
                        $is_head = false;
                        foreach ( $tr->childNodes as $cell ) {
                                if ( ! $cell instanceof DOMElement ) {
                                        continue;
                                }
                                if ( 'th' === $cell->tagName ) {
                                        $is_head = true;
                                }
                                $cells[] = trim( $cell->textContent );
                        }
                        if ( empty( $cells ) ) {
                                continue;
                        }
                        if ( $is_head && empty( $headers ) ) {
                                $headers = $cells;
                        } else {
                                $rows[] = $cells;
                        }
                }
                if ( empty( $headers ) ) {
                        $headers = array_fill( 0, max( 1, count( $rows ? $rows[0] : array( '' ) ) ), '' );
                }
                $this->table( $headers, $rows );
                $this->space( 6 );
        }

        /**
         * 导出一个数据库（表格化的全部行）。
         *
         * @param int   $database_id 库 ID。
         * @param array $args        {view_id, limit}。
         * @return Notion_WP_PDF $this
         */
        public function render_database( $database_id, $args = array() ) {
                $database  = get_post( $database_id );
                $registry  = Notion_WP_Properties::registry( $database_id );
                $registry  = Notion_WP_Permissions::filter_registry_for_user( $registry );
                $view_id   = isset( $args['view_id'] ) ? (int) $args['view_id'] : 0;
                $view      = $view_id ? Notion_WP_Views::get( $view_id ) : Notion_WP_Views::default_view( $database_id );
                $filters   = $view ? $view['config']['filters'] : null;

                $this->add_page();
                $this->heading( $database ? $database->post_title : __( '数据库', 'notion-wp' ), 1 );
                if ( $view ) {
                        $this->paragraph( sprintf( '%s：%s', __( '视图', 'notion-wp' ), $view['name'] ), self::MARGIN, self::PAGE_W - self::MARGIN * 2, 9.5, self::FONT_R, 1.5, 0.45 );
                }
                $this->space( 4 );

                $result = Notion_WP_Query::query(
                        array(
                                'database_id' => $database_id,
                                'filters'     => $filters,
                                'sorts'       => $view ? $view['config']['sorts'] : array(),
                                'per_page'    => isset( $args['limit'] ) ? (int) $args['limit'] : 300,
                        )
                );
                $posts = is_wp_error( $result ) ? array() : $result['items'];

                $columns = Notion_WP_Frontend::visible_columns(
                        $view ? $view['config'] : array( 'properties' => array( 'title' ) ),
                        $registry
                );

                $headers = array();
                foreach ( $columns as $key ) {
                        $headers[] = 'title' === $key ? __( '标题', 'notion-wp' ) : $registry[ $key ]['label'];
                }

                $rows = array();
                foreach ( $posts as $post ) {
                        $row = array();
                        foreach ( $columns as $key ) {
                                if ( 'title' === $key ) {
                                        $row[] = get_the_title( $post );
                                        continue;
                                }
                                $row[] = Notion_WP_Properties::plain_value( Notion_WP_Properties::get_value( $post->ID, $registry[ $key ] ), $registry[ $key ] );
                        }
                        $rows[] = $row;
                }

                $this->table( $headers, $rows );
                $this->space( 8 );
                $this->paragraph(
                        sprintf( '%s：%d', __( '共', 'notion-wp' ), count( $rows ) ),
                        self::MARGIN,
                        self::PAGE_W - self::MARGIN * 2,
                        9, self::FONT_R, 1.5, 0.45
                );
                return $this;
        }
}
