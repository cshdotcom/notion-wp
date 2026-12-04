<?php
/**
 * 分享令牌（附录 H25）。
 *
 * 令牌类型：read（只读）、comment（只读 + 评论）、download（仅附件下载）。
 * 默认不提供"可编辑"令牌；需要时单独开且必须设过期。
 *
 * 存储：随机 32 字节 token，库里只存 hash；明文只在生成时返回一次。
 * 范围：单页、整库、单行、单个附件。默认单页。
 * 属性：过期时间（默认 7 天）、最大访问次数（默认不限）、访问密码（可选）、
 * 可随时撤销、可选绑定 referer 域名。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Share_Tokens {

        const META_KEY = '_nwp_share_tokens';

        /**
         * 作用域标签。
         *
         * @return array<string, string>
         */
        public static function scopes() {
                return array(
                        'read'     => __( '只读', 'notion-wp' ),
                        'comment'  => __( '只读 + 评论', 'notion-wp' ),
                        'download' => __( '仅附件下载', 'notion-wp' ),
                );
        }

        /**
         * 对象类型标签。
         *
         * @return array<string, string>
         */
        public static function object_types() {
                return array(
                        'page'       => __( '单页', 'notion-wp' ),
                        'database'   => __( '整库', 'notion-wp' ),
                        'entry'      => __( '单行', 'notion-wp' ),
                        'attachment' => __( '单个附件', 'notion-wp' ),
                );
        }

        /**
         * 挂载。
         */
        public function register() {
                add_action( 'template_redirect', array( $this, 'maybe_enforce_noindex' ) );
                add_action( 'nwp_share_token_accessed', array( $this, 'audit_access' ), 10, 3 );
        }

        /**
         * 生成令牌。
         *
         * @param array $args {object_type, object_id, scope, expires_in, max_uses, password, referer, label}。
         * @param int   $user_id 操作者。
         * @return array|WP_Error {token, url, expires, scope, object_id}
         */
        public static function create( $args, $user_id = 0 ) {
                $user_id = $user_id ? (int) $user_id : get_current_user_id();
                $object_type = isset( $args['object_type'] ) ? sanitize_key( $args['object_type'] ) : 'page';
                $object_id   = isset( $args['object_id'] ) ? (int) $args['object_id'] : 0;
                $scope       = isset( $args['scope'] ) ? sanitize_key( $args['scope'] ) : 'read';

                if ( ! isset( self::object_types()[ $object_type ] ) ) {
                        return new WP_Error( 'nwp_bad_request', __( '未知的分享对象类型。', 'notion-wp' ), array( 'status' => 400 ) );
                }
                if ( ! isset( self::scopes()[ $scope ] ) ) {
                        return new WP_Error( 'nwp_bad_request', __( '未知的分享范围。', 'notion-wp' ), array( 'status' => 400 ) );
                }
                $object = get_post( $object_id );
                if ( ! $object ) {
                        return new WP_Error( 'nwp_not_found', __( '分享对象不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                if ( ! current_user_can( 'edit_post', $object_id ) && ! ( user_can( $user_id, 'nwp_share' ) && Notion_WP_Permissions::user_can_read_post( $user_id, $object_id ) ) ) {
                        return new WP_Error( 'nwp_forbidden', __( '你没有权限分享这个对象。', 'notion-wp' ), array( 'status' => 403 ) );
                }

                $expires_in = isset( $args['expires_in'] ) ? (int) $args['expires_in'] : 7 * DAY_IN_SECONDS;
                if ( $expires_in > 0 && $expires_in < HOUR_IN_SECONDS ) {
                        $expires_in = HOUR_IN_SECONDS;
                }
                $token      = wp_generate_password( 32, false, false );
                $entry      = array(
                        'hash'      => wp_hash_password( $token ),
                        'scope'     => $scope,
                        'type'      => $object_type,
                        'expires'   => $expires_in > 0 ? time() + $expires_in : 0,
                        'max_uses'  => isset( $args['max_uses'] ) ? max( 0, (int) $args['max_uses'] ) : 0,
                        'uses'      => 0,
                        'password'  => ! empty( $args['password'] ) ? wp_hash_password( (string) $args['password'] ) : '',
                        'referer'   => ! empty( $args['referer'] ) ? esc_url_raw( (string) $args['referer'] ) : '',
                        'label'     => isset( $args['label'] ) ? sanitize_text_field( (string) $args['label'] ) : '',
                        'created'   => time(),
                        'created_by'=> $user_id,
                        'revoked'   => 0,
                );

                $tokens = self::all( $object_id );
                if ( count( $tokens ) >= 20 ) {
                        return new WP_Error( 'nwp_bad_request', __( '分享链接数量已达上限（20），请先撤销旧的链接。', 'notion-wp' ), array( 'status' => 422 ) );
                }
                $tokens[] = $entry;
                update_post_meta( $object_id, self::META_KEY, wp_json_encode( $tokens, JSON_UNESCAPED_UNICODE ) );

                Notion_WP_Permissions::audit( 'share_created', 'post', $object_id, array( 'scope' => $scope, 'type' => $object_type ) );

                $url = add_query_arg( array( 'nwp_share' => $token ), get_permalink( $object_id ) );
                return array(
                        'token'     => $token,
                        'url'       => $url,
                        'expires'   => $entry['expires'],
                        'scope'     => $scope,
                        'object_id' => $object_id,
                );
        }

        /**
         * 撤销令牌。
         *
         * @param int    $object_id 对象。
         * @param string $token     明文令牌（可空，空则全部撤销）。
         * @return true|WP_Error
         */
        public static function revoke( $object_id, $token = '' ) {
                if ( ! current_user_can( 'edit_post', $object_id ) && ! current_user_can( 'nwp_share' ) ) {
                        return new WP_Error( 'nwp_forbidden', __( '你没有权限撤销分享。', 'notion-wp' ), array( 'status' => 403 ) );
                }
                $tokens = self::all( $object_id );
                if ( '' === $token ) {
                        update_post_meta( $object_id, self::META_KEY, wp_json_encode( array() ) );
                        Notion_WP_Permissions::audit( 'share_revoked_all', 'post', $object_id );
                        return true;
                }
                $found = false;
                foreach ( $tokens as &$entry ) {
                        if ( isset( $entry['hash'] ) && wp_check_password( $token, $entry['hash'] ) ) {
                                $entry['revoked'] = 1;
                                $found            = true;
                        }
                }
                unset( $entry );
                if ( ! $found ) {
                        return new WP_Error( 'nwp_not_found', __( '分享链接不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                update_post_meta( $object_id, self::META_KEY, wp_json_encode( $tokens, JSON_UNESCAPED_UNICODE ) );
                Notion_WP_Permissions::audit( 'share_revoked', 'post', $object_id );
                return true;
        }

        /**
         * 更新令牌属性（范围 / 有效期 / 次数上限 / 标签，2.1 分享管理）。
         *
         * @param int    $object_id 对象。
         * @param int    $index     令牌下标。
         * @param array  $fields    {scope?, expires?, max_uses?, label?}。
         * @param int    $user_id   操作者。
         * @return true|WP_Error
         */
        public static function update( $object_id, $index, $fields = array(), $user_id = 0 ) {
                $user_id = $user_id ? (int) $user_id : get_current_user_id();
                if ( ! current_user_can( 'edit_post', $object_id ) && ! user_can( $user_id, 'nwp_share' ) ) {
                        return new WP_Error( 'nwp_forbidden', __( '你没有权限管理这个分享。', 'notion-wp' ), array( 'status' => 403 ) );
                }
                $tokens = self::all( $object_id );
                if ( ! isset( $tokens[ $index ] ) ) {
                        return new WP_Error( 'nwp_not_found', __( '分享链接不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                $entry = $tokens[ $index ];

                if ( isset( $fields['scope'] ) ) {
                        $scope = sanitize_key( (string) $fields['scope'] );
                        if ( ! isset( self::scopes()[ $scope ] ) ) {
                                return new WP_Error( 'nwp_bad_request', __( '未知的分享范围。', 'notion-wp' ), array( 'status' => 400 ) );
                        }
                        $entry['scope'] = $scope;
                }
                if ( isset( $fields['expires'] ) ) {
                        // 秒；0 = 永不过期；正数必须是未来时间。
                        $expires = max( 0, (int) $fields['expires'] );
                        if ( $expires > 0 && $expires <= time() ) {
                                return new WP_Error( 'nwp_bad_request', __( '有效期必须晚于当前时间。', 'notion-wp' ), array( 'status' => 400 ) );
                        }
                        $entry['expires'] = $expires;
                }
                if ( isset( $fields['max_uses'] ) ) {
                        $entry['max_uses'] = max( 0, (int) $fields['max_uses'] );
                }
                if ( isset( $fields['label'] ) ) {
                        $entry['label'] = sanitize_text_field( (string) $fields['label'] );
                }

                $tokens[ $index ] = $entry;
                update_post_meta( $object_id, self::META_KEY, wp_json_encode( $tokens, JSON_UNESCAPED_UNICODE ) );
                Notion_WP_Permissions::audit( 'share_updated', 'post', $object_id, array( 'index' => $index ) );
                return true;
        }

        /**
         * 删除单条令牌记录（区别于撤销：删除后列表不再显示）。
         *
         * @param int $object_id 对象。
         * @param int $index     令牌下标。
         * @return true|WP_Error
         */
        public static function remove( $object_id, $index ) {
                if ( ! current_user_can( 'edit_post', $object_id ) && ! current_user_can( 'nwp_share' ) ) {
                        return new WP_Error( 'nwp_forbidden', __( '你没有权限删除这个分享。', 'notion-wp' ), array( 'status' => 403 ) );
                }
                $tokens = self::all( $object_id );
                if ( ! isset( $tokens[ $index ] ) ) {
                        return new WP_Error( 'nwp_not_found', __( '分享链接不存在。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                unset( $tokens[ $index ] );
                update_post_meta( $object_id, self::META_KEY, wp_json_encode( array_values( $tokens ), JSON_UNESCAPED_UNICODE ) );
                Notion_WP_Permissions::audit( 'share_deleted', 'post', $object_id, array( 'index' => $index ) );
                return true;
        }

        /**
         * 列出令牌（不含明文）。
         *
         * @param int $object_id 对象。
         * @return array
         */
        public static function all( $object_id ) {
                $raw = get_post_meta( (int) $object_id, self::META_KEY, true );
                $tokens = $raw ? json_decode( $raw, true ) : array();
                return is_array( $tokens ) ? $tokens : array();
        }

        /**
         * 校验令牌。
         *
         * @param string $token    明文令牌。
         * @param string $password 访问密码（可选）。
         * @return array|null {object_id, scope, type, entry}
         */
        public static function validate( $token, $password = '' ) {
                $token = preg_replace( '/[^a-z0-9]/i', '', (string) $token );
                if ( strlen( $token ) < 16 ) {
                        return null;
                }
                // 按对象查找：先查最近创建的分享对象（meta 查询），避免全表扫描。
                $posts = get_posts(
                        array(
                                'post_type'      => 'any',
                                'post_status'    => 'any',
                                'posts_per_page' => 50,
                                'meta_key'       => self::META_KEY,
                                'orderby'        => 'modified',
                                'order'          => 'DESC',
                        )
                );
                foreach ( $posts as $post ) {
                        $tokens = self::all( $post->ID );
                        foreach ( $tokens as $entry ) {
                                if ( empty( $entry['hash'] ) || ! wp_check_password( $token, $entry['hash'] ) ) {
                                        continue;
                                }
                                if ( ! empty( $entry['revoked'] ) ) {
                                        return null;
                                }
                                if ( ! empty( $entry['expires'] ) && time() > (int) $entry['expires'] ) {
                                        return null;
                                }
                                if ( ! empty( $entry['max_uses'] ) && ( isset( $entry['uses'] ) ? (int) $entry['uses'] : 0 ) >= (int) $entry['max_uses'] ) {
                                        return null;
                                }
                                if ( ! empty( $entry['password'] ) && ( '' === $password || ! wp_check_password( $password, $entry['password'] ) ) ) {
                                        return null;
                                }
                                if ( ! empty( $entry['referer'] ) ) {
                                        $referer = isset( $_SERVER['HTTP_REFERER'] ) ? wp_parse_url( (string) $_SERVER['HTTP_REFERER'], PHP_URL_HOST ) : '';
                                        if ( ! $referer || false === strpos( $referer, wp_parse_url( $entry['referer'], PHP_URL_HOST ) ) ) {
                                                return null;
                                        }
                                }
                                // 记录使用次数与审计（每次请求只记一次，避免列表接口刷爆）。
                                // 兼容旧数据：1.x 令牌可能没有 uses 键（2.1 修复 Undefined array key warning）。
                                $entry['uses'] = ( isset( $entry['uses'] ) ? (int) $entry['uses'] : 0 ) + 1;
                                if ( ! isset( $entry['created'] ) ) {
                                        $entry['created'] = 0;
                                }
                                if ( ! isset( $entry['max_uses'] ) ) {
                                        $entry['max_uses'] = 0;
                                }
                                if ( ! isset( $entry['revoked'] ) ) {
                                        $entry['revoked'] = 0;
                                }
                                self::update_entry( $post->ID, $entry );
                                do_action( 'nwp_share_token_accessed', $post->ID, $entry, $token );
                                return array(
                                        'object_id' => (int) $post->ID,
                                        'scope'     => isset( $entry['scope'] ) ? $entry['scope'] : 'read',
                                        'type'      => isset( $entry['type'] ) ? $entry['type'] : 'page',
                                        'entry'     => $entry,
                                );
                        }
                }
                return null;
        }

        /**
         * 更新单个令牌记录。
         *
         * @param int   $object_id 对象。
         * @param array $updated   令牌记录。
         */
        protected static function update_entry( $object_id, $updated ) {
                $tokens = self::all( $object_id );
                foreach ( $tokens as $i => $entry ) {
                        if ( isset( $entry['hash'], $updated['hash'] ) && $entry['hash'] === $updated['hash'] ) {
                                $tokens[ $i ] = $updated;
                                break;
                        }
                }
                update_post_meta( $object_id, self::META_KEY, wp_json_encode( $tokens, JSON_UNESCAPED_UNICODE ) );
        }

        /**
         * 令牌访问审计（保留 30 天，由审计 GC 清理）。
         *
         * @param int    $object_id 对象。
         * @param array  $entry     令牌记录。
         * @param string $token     令牌（不入库，只记 hash 前缀）。
         */
        public function audit_access( $object_id, $entry, $token ) {
                Notion_WP_Permissions::audit(
                        'share_accessed',
                        'post',
                        $object_id,
                        array(
                                'scope'  => isset( $entry['scope'] ) ? $entry['scope'] : 'read',
                                'prefix' => substr( wp_hash( $token ), 0, 12 ),
                                'ip'     => isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '',
                        )
                );
        }

        /**
         * 分享页输出 noindex（防收录）。
         */
        public function maybe_enforce_noindex() {
                if ( ! empty( $_GET['nwp_share'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                        add_filter( 'wp_robots', array( $this, 'no_robots' ) );
                }
        }

        /**
         * 机器人指令。
         *
         * @param array $robots 现有指令。
         * @return array
         */
        public function no_robots( $robots ) {
                if ( ! is_array( $robots ) ) {
                        $robots = array();
                }
                $robots['noindex']  = true;
                $robots['nofollow'] = true;
                return $robots;
        }

        /**
         * 令牌是否允许评论。
         *
         * @param string $token 明文。
         * @return bool
         */
        public static function can_comment( $token ) {
                $data = self::validate( $token );
                return $data && in_array( $data['scope'], array( 'comment' ), true );
        }
}
