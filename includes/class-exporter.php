<?php
/**
 * 导出器：CSV（带 BOM）/ Markdown / JSON + 区块模板内容（文档 §R）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Exporter {

        /**
         * 挂载钩子。
         */
        public function register() {
                add_action( 'admin_post_nwp_export', array( $this, 'stream_export' ) );
        }

        /**
         * 收集可导出的行（按权限过滤，F-0854）。
         *
         * @param int  $database_id 库。
         * @param int  $view_id     视图（可选，导出可见列与筛选结果）。
         * @param bool $respect_view 是否应用视图筛选。
         * @return array {posts, registry, columns}|WP_Error
         */
        public static function collect( $database_id, $view_id = 0, $respect_view = true ) {
                $database_id = (int) $database_id;
                $post_type   = Notion_WP_Post_Types::database_post_type( $database_id );
                if ( ! $post_type ) {
                        return new WP_Error( 'nwp_not_found', __( '数据库不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                $registry = Notion_WP_Properties::registry( $database_id );
                $registry = Notion_WP_Permissions::filter_registry_for_user( $registry );

                $args = array(
                        'database_id' => $database_id,
                        'per_page'    => 100,
                );
                $columns = array_keys( $registry );

                if ( $view_id && $respect_view ) {
                        $view = Notion_WP_Views::get( $view_id );
                        if ( $view ) {
                                $args['filters'] = $view['config']['filters'];
                                $args['sorts']   = $view['config']['sorts'];
                                $columns         = $view['config']['properties']; // 导出当前视图的可见列（F-0335）。
                        }
                }

                // 分页取全（单库建议 ≤ 5 万行；此处每次 100 条防超时）。
                $posts = array();
                $page  = 1;
                while ( true ) {
                        $args['page'] = $page;
                        $result       = Notion_WP_Query::query( $args );
                        if ( is_wp_error( $result ) ) {
                                return $result;
                        }
                        foreach ( $result['items'] as $post ) {
                                $posts[] = $post;
                        }
                        if ( ! $result['has_more'] || $page > 500 ) {
                                break;
                        }
                        ++$page;
                }

                // 字段级权限：无权字段不导出（§9.4）。
                return array(
                        'posts'    => $posts,
                        'registry' => $registry,
                        'columns'  => array_values( array_intersect( $columns, array_keys( $registry ) ) ),
                );
        }

        /**
         * 导出为 CSV 字符串（BOM 头，Excel 中文正常，F-0837 / §11.9）。
         */
        public static function to_csv( $database_id, $view_id = 0 ) {
                $data = self::collect( $database_id, $view_id );
                if ( is_wp_error( $data ) ) {
                        return $data;
                }

                $out   = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
                $rows  = array();

                // 表头：属性 label。
                $headers = array( __( '标题', 'notion-wp' ) );
                foreach ( $data['columns'] as $key ) {
                        if ( 'title' === $key ) {
                                continue;
                        }
                        $headers[] = $data['registry'][ $key ]['label'];
                }
                $rows[] = $headers;

                foreach ( $data['posts'] as $post ) {
                        $row = array( $post->post_title );
                        foreach ( $data['columns'] as $key ) {
                                if ( 'title' === $key ) {
                                        continue;
                                }
                                $prop  = $data['registry'][ $key ];
                                $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                                $row[] = self::stringify_value( $value, $prop ); // 多值分隔符、日期 ISO（F-0535）。
                        }
                        $rows[] = $row;
                }

                foreach ( $rows as $row ) {
                        fputcsv( $out, $row ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
                }
                rewind( $out );
                $csv = (string) stream_get_contents( $out );
                fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

                // UTF-8 BOM（F6 之 3）。
                return "\xEF\xBB\xBF" . $csv;
        }

        /**
         * 导出为 Markdown（每行一节，F-0839）。
         */
        public static function to_markdown( $database_id, $view_id = 0 ) {
                $data = self::collect( $database_id, $view_id );
                if ( is_wp_error( $data ) ) {
                        return $data;
                }

                $lines = array();
                $database = get_post( $database_id );

                foreach ( $data['posts'] as $post ) {
                        $lines[] = '# ' . $post->post_title;
                        $lines[] = '';

                        // 属性 front matter。
                        $lines[] = '---';
                        foreach ( $data['columns'] as $key ) {
                                if ( 'title' === $key ) {
                                        continue;
                                }
                                $prop  = $data['registry'][ $key ];
                                $value = Notion_WP_Properties::get_value( $post->ID, $prop );
                                if ( null !== $value && '' !== $value && array() !== $value ) {
                                        $lines[] = $prop['label'] . ': ' . self::stringify_value( $value, $prop );
                                }
                        }
                        $lines[] = '---';
                        $lines[] = '';

                        // 正文（数据库等复杂块降级为提示，F-0839）。
                        $markdown = self::blocks_to_markdown( $post->post_content );
                        if ( '' !== $markdown ) {
                                $lines[] = $markdown;
                                $lines[] = '';
                        }
                }

                return implode( "\n", $lines );
        }

        /**
         * 导出为 JSON（迁移格式，含库配置，F-0853 / F-0858）。
         */
        /**
         * 导出为完整 HTML 页面（含内联 CSS，可直接打印/存档）。
         *
         * @param int $database_id 库。
         * @param int $view_id     视图。
         * @return string
         */
        public static function to_html( $database_id, $view_id = 0 ) {
                $data = self::collect( $database_id, $view_id );
                if ( is_wp_error( $data ) ) {
                        return '<p>' . esc_html( $data->get_error_message() ) . '</p>';
                }
                $database = get_post( $database_id );
                $registry = $data['registry'];
                $columns  = $data['columns'];
                $title    = $database ? $database->post_title : __( '数据库', 'notion-wp' );
                $rows     = array();
                foreach ( $data['posts'] as $post ) {
                        $row = array( 'title' => get_the_title( $post ) );
                        foreach ( $columns as $key ) {
                                if ( 'title' === $key || ! isset( $registry[ $key ] ) ) {
                                        continue;
                                }
                                $row[ $key ] = Notion_WP_Properties::plain_value( Notion_WP_Properties::get_value( $post->ID, $registry[ $key ] ), $registry[ $key ] );
                        }
                        $rows[] = $row;
                }
                ob_start();
                echo '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8" /><meta name="viewport" content="width=device-width, initial-scale=1" /><title>' . esc_html( $title ) . '</title>';
                echo '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Noto Sans SC",sans-serif;margin:32px;color:#1f2226}h1{font-size:24px;margin:0 0 16px}table{border-collapse:collapse;width:100%;font-size:14px}th,td{border:1px solid #d9d9d9;padding:8px 10px;text-align:left;vertical-align:top}th{background:#f5f5f4}tr:nth-child(even) td{background:#fafafa}.meta{color:#666;font-size:12px;margin-bottom:16px}</style>';
                echo '</head><body><h1>' . esc_html( $title ) . '</h1><p class="meta">' . esc_html( sprintf( __( '导出于 %1$s · 共 %2$d 行', 'notion-wp' ), current_time( 'Y-m-d H:i' ), count( $rows ) ) ) . '</p>';
                echo '<table><thead><tr><th>' . esc_html__( '标题', 'notion-wp' ) . '</th>';
                foreach ( $columns as $key ) {
                        if ( 'title' === $key || ! isset( $registry[ $key ] ) ) {
                                continue;
                        }
                        echo '<th>' . esc_html( $registry[ $key ]['label'] ) . '</th>';
                }
                echo '</tr></thead><tbody>';
                foreach ( $rows as $row ) {
                        echo '<tr><td>' . esc_html( $row['title'] ) . '</td>';
                        foreach ( $columns as $key ) {
                                if ( 'title' === $key || ! isset( $registry[ $key ] ) ) {
                                        continue;
                                }
                                echo '<td>' . esc_html( isset( $row[ $key ] ) ? (string) $row[ $key ] : '' ) . '</td>';
                        }
                        echo '</tr>';
                }
                echo '</tbody></table></body></html>';
                return (string) ob_get_clean();
        }

        public static function to_json( $database_id ) {
                $data = self::collect( $database_id, 0, false );
                if ( is_wp_error( $data ) ) {
                        return $data;
                }

                $entries = array();
                foreach ( $data['posts'] as $post ) {
                        $properties = array();
                        foreach ( $data['registry'] as $key => $prop ) {
                                if ( 'title' === $key ) {
                                        continue;
                                }
                                $properties[ $key ] = Notion_WP_Properties::get_value( $post->ID, $prop );
                        }
                        $entries[] = array(
                                'title'      => $post->post_title,
                                'content'    => $post->post_content,
                                'created_at' => $post->post_date,
                                'status'     => $post->post_status,
                                'properties' => $properties,
                        );
                }

                $payload = array(
                        'version'     => NOTION_WP_VERSION,
                        'exported_at' => current_time( 'mysql' ),
                        'database'    => array(
                                'id'         => (int) $database_id,
                                'name'       => get_the_title( $database_id ),
                                'post_type'  => Notion_WP_Post_Types::database_post_type( $database_id ),
                                'properties' => array_values( $data['registry'] ),
                                'views'      => Notion_WP_Views::for_database( $database_id ),
                        ),
                        'entries'     => $entries,
                );

                return wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
        }

        /**
         * 属性值 → 导出字符串（稳定格式便于再导入，F-0535）。
         */
        public static function stringify_value( $value, $prop ) {
                if ( is_array( $value ) ) {
                        if ( isset( $value['start'] ) ) { // date。
                                $out = substr( $value['start'], 0, 10 );
                                if ( ! empty( $value['end'] ) ) {
                                        $out .= ' ~ ' . substr( $value['end'], 0, 10 );
                                }
                                return $out;
                        }
                        return implode( ', ', array_map( 'strval', $value ) );
                }
                if ( is_bool( $value ) ) {
                        return $value ? '1' : '0';
                }
                if ( null === $value ) {
                        return '';
                }
                // 公式导出计算结果而不是表达式（F6 之 25）。
                if ( is_array( $prop ) && isset( $prop['type'] ) && 'formula' === $prop['type'] ) {
                        return isset( $value['value'] ) ? (string) $value['value'] : '';
                }
                return (string) $value;
        }

        /**
         * 区块内容 → Markdown（保留层级、列表、代码、链接，F-0839）。
         */
        public static function blocks_to_markdown( $content ) {
                // 剥离区块注释。
                $html = preg_replace( '/<!--\s*\/?wp:[a-z0-9\-\/]+.*?-->/s', '', (string) $content );
                if ( '' === trim( $html ) ) {
                        return '';
                }

                $markdown = $html;
                $markdown = preg_replace( '/<h1[^>]*>(.*?)<\/h1>/si', "# $1\n", $markdown );
                $markdown = preg_replace( '/<h2[^>]*>(.*?)<\/h2>/si', "## $1\n", $markdown );
                $markdown = preg_replace( '/<h3[^>]*>(.*?)<\/h3>/si', "### $1\n", $markdown );
                $markdown = preg_replace( '/<h4[^>]*>(.*?)<\/h4>/si', "#### $1\n", $markdown );
                $markdown = preg_replace( '/<li[^>]*>(.*?)<\/li>/si', "- $1\n", $markdown );
                $markdown = preg_replace( '/<blockquote[^>]*>(.*?)<\/blockquote>/si', "> $1\n", $markdown );
                $markdown = preg_replace( '/<pre[^>]*><code[^>]*>(.*?)<\/code><\/pre>/si', "```\n$1\n```\n", $markdown );
                $markdown = preg_replace( '/<a [^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/si', '[$2]($1)', $markdown );
                $markdown = preg_replace( '/<img [^>]*src="([^"]*)"[^>]*alt="([^"]*)"[^>]*>/si', '![$2]($1)', $markdown );
                $markdown = preg_replace( '/<img [^>]*src="([^"]*)"[^>]*>/si', '![]($1)', $markdown );
                $markdown = preg_replace( '/<(strong|b)[^>]*>(.*?)<\/\1>/si', '**$2**', $markdown );
                $markdown = preg_replace( '/<(em|i)[^>]*>(.*?)<\/\1>/si', '*$2*', $markdown );
                $markdown = preg_replace( '/<hr[^>]*>/si', "\n---\n", $markdown );

                // 数据库等自定义块降级为链接占位（F-0839 边界）。
                $markdown = preg_replace_callback(
                        '/<div class="[^"]*nwp-database[^"]*"[^>]*>.*?<\/div>/si',
                        static function () {
                                return '[' . __( '数据库视图，请在原站查看', 'notion-wp' ) . ']';
                        },
                        $markdown
                );

                // 残留标签剥掉，保留文字。
                $markdown = preg_replace( '/<\/?(p|div|span|ul|ol|section|figure|figcaption)[^>]*>/si', "\n", $markdown );
                $markdown = preg_replace( '/<[^>]+>/', '', $markdown );

                // 压缩空行。
                $markdown = preg_replace( "/\n{3,}/", "\n\n", $markdown );
                return trim( $markdown );
        }

        /**
         * Markdown → 区块内容（导入用，F-0838）。
         */
        public static function markdown_to_blocks( $markdown ) {
                $blocks = array();
                $lines  = explode( "\n", (string) $markdown );

                $buffer = array();
                $flush_paragraph = static function () use ( &$buffer, &$blocks ) {
                        if ( ! empty( $buffer ) ) {
                                $text   = implode( '<br>', array_map( 'esc_html', $buffer ) );
                                $blocks[] = '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';
                                $buffer  = array();
                        }
                };

                foreach ( $lines as $line ) {
                        $trimmed = trim( $line );
                        if ( '' === $trimmed ) {
                                $flush_paragraph();
                                continue;
                        }
                        if ( preg_match( '/^(#{1,6})\s+(.+)$/', $trimmed, $matches ) ) {
                                $flush_paragraph();
                                $level    = min( 6, strlen( $matches[1] ) );
                                $blocks[] = sprintf( '<!-- wp:heading {"level":%d} --><h%2$d>%3$s</h%2$d><!-- /wp:heading -->', $level, $level, esc_html( $matches[2] ) );
                                continue;
                        }
                        if ( preg_match( '/^[-*]\s+\[( |x)\]\s+(.+)$/', $trimmed, $matches ) ) {
                                $flush_paragraph();
                                $checked  = 'x' === strtolower( $matches[1] );
                                $blocks[] = '<!-- wp:notion-wp/todo {"text":' . wp_json_encode( $matches[2], JSON_UNESCAPED_UNICODE ) . ',"checked":' . ( $checked ? 'true' : 'false' ) . '} --><!-- /wp:notion-wp/todo -->';
                                continue;
                        }
                        if ( preg_match( '/^[-*]\s+(.+)$/', $trimmed, $matches ) ) {
                                $flush_paragraph();
                                $blocks[] = '<!-- wp:list-item --><li>' . esc_html( $matches[1] ) . '</li><!-- /wp:list-item -->';
                                continue;
                        }
                        if ( preg_match( '/^>\s+(.+)$/', $trimmed, $matches ) ) {
                                $flush_paragraph();
                                $blocks[] = '<!-- wp:quote --><blockquote><p>' . esc_html( $matches[1] ) . '</p></blockquote><!-- /wp:quote -->';
                                continue;
                        }
                        if ( '---' === $trimmed || '***' === $trimmed ) {
                                $flush_paragraph();
                                $blocks[] = '<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity"/><!-- /wp:separator -->';
                                continue;
                        }
                        $buffer[] = $trimmed;
                }
                $flush_paragraph();

                // 独立 list-item 包一层 list。
                $joined = implode( "\n", $blocks );
                $joined = preg_replace(
                        '/(<!-- wp:list-item -->.*?<!-- \/wp:list-item -->\n?)+/s',
                        "<!-- wp:list --><ul>\n$0</ul><!-- /wp:list -->\n",
                        $joined
                );

                return $joined;
        }

        /**
         * 行模板内容（快速新建 /template，F-0798）。
         *
         * @param string $template 模板 slug。
         * @return string 区块内容。
         */
        public static function template_content( $template ) {
                switch ( $template ) {
                        case 'meeting-notes':
                                return Notion_WP_Templates::meeting_notes_content();
                        case 'weekly-report':
                                return Notion_WP_Templates::weekly_report_content();
                        case 'project-brief':
                                return Notion_WP_Templates::project_brief_content();
                        default:
                                return '';
                }
        }

        /**
         * admin-post 流式输出导出文件（限时令牌 + nonce）。
         */
        public function stream_export() {
                $token = isset( $_GET['token'] ) ? preg_replace( '/[^a-z0-9]/i', '', (string) wp_unslash( $_GET['token'] ) ) : '';
                $nonce = isset( $_GET['_wpnonce'] ) ? (string) wp_unslash( $_GET['_wpnonce'] ) : '';

                if ( '' === $token || ! wp_verify_nonce( $nonce, 'nwp_export_' . $token ) ) {
                        wp_die( __( '这个链接已失效，请重新导出。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }

                $payload = get_transient( 'nwp_export_' . $token );
                if ( ! is_array( $payload ) ) {
                        wp_die( __( '导出链接已过期（10 分钟有效），请重新导出。', 'notion-wp' ), '', array( 'response' => 410 ) );
                }

                if ( ! current_user_can( 'nwp_export' ) || (int) $payload['user_id'] !== get_current_user_id() ) {
                        wp_die( __( '你没有权限导出。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }

                delete_transient( 'nwp_export_' . $token ); // 一次性下载。

                $database_id = (int) $payload['database_id'];
                $format      = $payload['format'];
                $view_id     = isset( $payload['view_id'] ) ? (int) $payload['view_id'] : 0;

                switch ( $format ) {
                        case 'markdown':
                                $content = self::to_markdown( $database_id, $view_id );
                                $mime    = 'text/markdown; charset=utf-8';
                                $ext     = 'md';
                                break;
                        case 'json':
                                $content = self::to_json( $database_id );
                                $mime    = 'application/json; charset=utf-8';
                                $ext     = 'json';
                                break;
                        default:
                                $content = self::to_csv( $database_id, $view_id );
                                $mime    = 'text/csv; charset=utf-8';
                                $ext     = 'csv';
                }

                if ( is_wp_error( $content ) ) {
                        wp_die( $content->get_error_message(), '', array( 'response' => 404 ) );
                }

                $filename = get_the_title( $database_id ) . '-' . date( 'Ymd-His' ) . '.' . $ext;

                nocache_headers();
                header( 'Content-Type: ' . $mime );
                header( 'Content-Disposition: ' . Notion_WP_Files::content_disposition( $filename ) ); // 2.1：RFC 5987 中文名。
                header( 'Content-Length: ' . strlen( $content ) );

                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 导出文件内容。
                echo $content;
                exit;
        }
}
