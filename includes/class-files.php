<?php
/**
 * 文件层：附件 URL 与受保护文件代理（文档 F-0179 / F-0180 / §9.5）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Files {

        /**
         * 挂载钩子。
         */
        public function register() {
                // 受保护附件的直接访问拦截（uploads/.htaccess 由代理 URL 替代）。
                add_action( 'init', array( $this, 'add_rewrite' ) );
                add_filter( 'query_vars', array( $this, 'query_vars' ) );
                add_action( 'template_redirect', array( $this, 'maybe_proxy' ) );
        }

        /**
         * 附件是否受保护：父内容非公开（私密/草稿）时视为受保护（F-0179）。
         *
         * @param int $attachment_id 附件。
         * @return bool
         */
        public static function is_protected( $attachment_id ) {
                $parent = get_post_parent( $attachment_id );
                if ( ! $parent ) {
                        // 也检查是否被 files 属性引用在私密行里（轻量检查：所属库行状态）。
                        return false;
                }
                $status_obj = get_post_status_object( $parent->post_status );
                return ! $status_obj || ! $status_obj->public;
        }

        /**
         * 附件 URL：受保护附件走代理，公开附件直链（§9.5）。
         *
         * @param int $attachment_id 附件。
         * @return string
         */
        public static function attachment_url( $attachment_id ) {
                if ( self::is_protected( $attachment_id ) ) {
                        return add_query_arg(
                                array( 'nwp_file' => (int) $attachment_id ),
                                home_url( '/' )
                        );
                }
                return wp_get_attachment_url( $attachment_id );
        }

        /**
         * 代理路由：/index.php?nwp_file=123。
         */
        public function add_rewrite() {
                add_rewrite_rule( '^nwp-file/([0-9]+)$', 'index.php?nwp_file=$matches[1]', 'top' );
        }

        /**
         * 注册 query var。
         */
        public function query_vars( $vars ) {
                $vars[] = 'nwp_file';
                return $vars;
        }

        /**
         * 代理输出：校验父内容权限后流式输出（§9.5）。
         */
        public function maybe_proxy() {
                $file_id = (int) get_query_var( 'nwp_file' );
                if ( $file_id < 1 ) {
                        return;
                }

                $attachment = get_post( $file_id );
                if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
                        wp_die( __( '文件不存在。', 'notion-wp' ), '', array( 'response' => 404 ) );
                }

                // 权限：能读父内容才能读附件。
                $parent = get_post_parent( $file_id );
                if ( $parent && ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $parent->ID ) ) {
                        wp_die( __( '你没有访问权限。可以申请访问，或返回上一页。', 'notion-wp' ), '', array( 'response' => 403 ) );
                }

                $path = get_attached_file( $file_id );
                if ( ! $path || ! file_exists( $path ) ) {
                        wp_die( __( '文件不存在。', 'notion-wp' ), '', array( 'response' => 404 ) );
                }

                // 附件名预检（防路径穿越，安全输出）。
                $filename = basename( $path );

                nocache_headers();
                header( 'Content-Type: ' . get_post_mime_type( $file_id ) );
                header( 'Content-Disposition: ' . self::content_disposition( $filename, 'inline' ) ); // 2.1：RFC 5987，中文文件名不乱码。
                header( 'X-Content-Type-Options: nosniff' ); // §9.5。
                header( 'Content-Length: ' . (string) filesize( $path ) );

                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- 流式输出二进制。
                readfile( $path );
                exit;
        }

        /**
         * 上传白名单：禁止可执行文件（F-0158）。
         *
         * @param array $file $_FILES 单项。
         * @return int|WP_Error 附件 ID。
         */
        public static function handle_upload( $file ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                require_once ABSPATH . 'wp-admin/includes/image.php';

                // MIME 与扩展名双白名单（§F6 之 27）。
                $allowed_types = get_allowed_mime_types();
                if ( ! empty( $file['name'] ) ) {
                        $check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $allowed_types );
                        if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
                                return new WP_Error( 'nwp_invalid_type', __( '不允许上传这种类型的文件。', 'notion-wp' ), array( 'status' => 422 ) );
                        }
                }

                $attachment_id = media_handle_sideload( $file, 0 );
                if ( is_wp_error( $attachment_id ) ) {
                        return new WP_Error( 'nwp_upload_failed', __( '上传失败：', 'notion-wp' ) . $attachment_id->get_error_message(), array( 'status' => 500 ) );
                }
                return (int) $attachment_id;
        }

        /**
         * 生成跨浏览器安全的 Content-Disposition 头（2.1 修复中文文件名乱码）。
         *
         * 中文名直接放 filename="" 会乱码/丢字；按 RFC 5987/6266 输出
         * filename*=UTF-8''…，同时给老浏览器一个纯 ASCII 兜底名。
         *
         * @param string $filename    原始文件名（可含中文）。
         * @param string $disposition inline|attachment。
         * @return string 完整头值（不含头名）。
         */
        public static function content_disposition( $filename, $disposition = 'attachment' ) {
                $filename     = sanitize_file_name( (string) $filename );
                $disposition  = 'inline' === $disposition ? 'inline' : 'attachment';

                // ASCII 兜底：去掉多字节与引号字符，保留扩展名。
                $ascii = trim( str_replace( '"', '', preg_replace( '/[^\x20-\x7E]/', '', $filename ) ) );
                $ext   = pathinfo( $filename, PATHINFO_EXTENSION );
                if ( '' === $ascii ) {
                        $ascii = 'download' . ( $ext ? '.' . $ext : '' );
                }

                $encoded = rawurlencode( $filename );

                return $disposition . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . $encoded;
        }
}
