<?php
/**
 * 权限系统：能力表、角色映射、行级/字段级权限（文档 §9 / §O / 附录 F5）。
 *
 * 校验顺序（§9.2）：登录（或分享令牌）→ nonce（写）→ 能力 → 对象权限 →
 * 字段权限 → 数据校验；任何一步失败立即返回。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Permissions {

        /**
         * 能力表（文档 §9.1）。
         *
         * @return array<string, array{label: string, roles: string[]}>
         */
        public static function capabilities() {
                return array(
                        // 2.1：查看类能力对全部登录角色开放（普通用户也能浏览数据库，
                        // 行级/字段级权限仍会进一步裁剪可见范围）。
                        'nwp_view_databases'   => array( 'label' => __( '查看数据库列表', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) ),
                        'nwp_view_database'    => array( 'label' => __( '查看数据库', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) ),
                        'nwp_view_entries'     => array( 'label' => __( '查询行', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) ),
                        'nwp_view_entry'       => array( 'label' => __( '查看单行', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' ) ),
                        'nwp_create_entry'     => array( 'label' => __( '新建行', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author' ) ),
                        'nwp_edit_entry'       => array( 'label' => __( '编辑行', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author' ) ),
                        'nwp_delete_entry'     => array( 'label' => __( '删除行', 'notion-wp' ), 'roles' => array( 'administrator', 'editor' ) ),
                        'nwp_edit_database'    => array( 'label' => __( '新建/编辑数据库结构', 'notion-wp' ), 'roles' => array( 'administrator', 'editor' ) ),
                        'nwp_manage_databases' => array( 'label' => __( '删除/管理全部数据库', 'notion-wp' ), 'roles' => array( 'administrator' ) ),
                        'nwp_manage_database'  => array( 'label' => __( '改库设置', 'notion-wp' ), 'roles' => array( 'administrator' ) ),
                        'nwp_manage_schema'    => array( 'label' => __( '改属性（schema）', 'notion-wp' ), 'roles' => array( 'administrator' ) ),
                        'nwp_manage_views'     => array( 'label' => __( '改视图', 'notion-wp' ), 'roles' => array( 'administrator', 'editor' ) ),
                        'nwp_import'           => array( 'label' => __( '导入', 'notion-wp' ), 'roles' => array( 'administrator', 'editor' ) ),
                        'nwp_export'           => array( 'label' => __( '导出', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author' ) ),
                        // 2.1：作者可分享自己能读的内容（只读令牌，安全）。
                        'nwp_share'            => array( 'label' => __( '分享', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author' ) ),
                        // 2.1：AI 动作只发送用户显式选中的文本，作者可用。
                        'nwp_use_ai'           => array( 'label' => __( '使用 AI', 'notion-wp' ), 'roles' => array( 'administrator', 'editor', 'author' ) ),
                        // 附录 H16：新增强化能力。
                        'nwp_manage_features'  => array( 'label' => __( '改功能开关', 'notion-wp' ), 'roles' => array( 'administrator' ) ),
                        'nwp_moderate_comments' => array( 'label' => __( '审核区块评论', 'notion-wp' ), 'roles' => array( 'administrator', 'editor' ) ),
                        'nwp_manage_templates' => array( 'label' => __( '管理模板库', 'notion-wp' ), 'roles' => array( 'administrator', 'editor' ) ),
                );
        }

        /**
         * 挂载钩子：激活时授权 + 对象能力映射。
         */
        public function register() {
                add_filter( 'map_meta_cap', array( $this, 'map_meta_cap' ), 10, 4 );
        }

        /**
         * 给默认角色授予插件能力（激活与升级时调用）。
         */
        /**
         * 审计日志（附录 H16.7）：开关变更、库结构变更、批量删除。
         *
         * @param string $action      动作（feature_changed / schema_changed / bulk_delete …）。
         * @param string $object_type 对象类型。
         * @param int    $object_id   对象 ID。
         * @param array  $detail      详情。
         * @return int 日志 ID。
         */
        public static function audit( $action, $object_type, $object_id = 0, $detail = array() ) {
                global $wpdb;
                $wpdb->insert(
                        Notion_WP_Install::table( 'nwp_audit_log' ),
                        array(
                                'user_id'     => get_current_user_id(),
                                'action'      => sanitize_key( (string) $action ),
                                'object_type' => sanitize_key( (string) $object_type ),
                                'object_id'   => (int) $object_id,
                                'detail'      => wp_json_encode( $detail, JSON_UNESCAPED_UNICODE ),
                                'ip'          => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
                                'created_at'  => current_time( 'mysql' ),
                        ),
                        array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
                );
                return (int) $wpdb->insert_id;
        }

        /**
         * 同步角色能力：补齐缺失、移除已不再授予的能力（升级/矩阵变更时调用）。
         *
         * 注意：只移除插件自己的 nwp_* 能力，不碰核心能力。
         */
        public static function reconcile_capabilities() {
                $capabilities = apply_filters( 'nwp_role_capabilities', self::capabilities() );
                $plugin_caps  = array_keys( self::capabilities() );
                $wp_roles     = wp_roles();
                if ( ! $wp_roles ) {
                        return;
                }
                foreach ( $wp_roles->roles as $role_name => $role_data ) {
                        $role = get_role( $role_name );
                        if ( ! $role ) {
                                continue;
                        }
                        // 先移除所有插件能力，再按矩阵重新授予。
                        foreach ( $plugin_caps as $cap ) {
                                if ( $role->has_cap( $cap ) ) {
                                        $role->remove_cap( $cap );
                                }
                        }
                        foreach ( $capabilities as $cap => $spec ) {
                                if ( in_array( $role_name, $spec['roles'], true ) ) {
                                        $role->add_cap( $cap );
                                }
                        }
                }
        }

        public static function grant_capabilities() {
                $capabilities = self::capabilities();
                /**
                 * 调整角色能力映射（文档 F5：矩阵是默认值，允许过滤器调整）。
                 *
                 * @param array $capabilities 能力表。
                 */
                $capabilities = apply_filters( 'nwp_role_capabilities', $capabilities );

                foreach ( $capabilities as $cap => $spec ) {
                        foreach ( $spec['roles'] as $role_name ) {
                                $role = get_role( $role_name );
                                if ( $role && ! $role->has_cap( $cap ) ) {
                                        $role->add_cap( $cap );
                                }
                        }
                }
        }

        /**
         * 对象级能力：nwp_manage_database / nwp_edit_entry 等 meta cap 映射。
         *
         * @param array  $caps    结果。
         * @param string $cap     请求的能力。
         * @param int    $user_id 用户。
         * @param array  $args    上下文参数（通常为对象 ID）。
         * @return array
         */
        public function map_meta_cap( $caps, $cap, $user_id, $args ) {
                switch ( $cap ) {
                        case 'nwp_manage_database':
                        case 'nwp_manage_schema':
                                // 库级操作仅管理员（矩阵 F5）。
                                return array( 'manage_options' );
                        case 'nwp_edit_entry':
                        case 'nwp_delete_entry':
                                $post_id = isset( $args[0] ) ? (int) $args[0] : 0;
                                $post    = $post_id ? get_post( $post_id ) : null;
                                if ( $post ) {
                                        // 编辑可管理所有作者内容；作者仅自己的（矩阵 F5 说明）。
                                        if ( (int) $post->post_author === $user_id && user_can( $user_id, 'edit_posts' ) ) {
                                                return array( 'exist' );
                                        }
                                        if ( user_can( $user_id, 'edit_others_posts' ) ) {
                                                return array( 'exist' );
                                        }
                                        return array( 'do_not_allow' );
                                }
                                return array( 'nwp_edit_entry' );
                }
                return $caps;
        }

        /**
         * 当前用户是否可读某 post（搜索 / 关联显示 / 反向链接共用，F-0759）。
         *
         * @param int $user_id 用户。
         * @param int $post_id 内容。
         * @return bool
         */
        public static function user_can_read_post( $user_id, $post_id ) {
                $post = get_post( $post_id );
                if ( ! $post ) {
                        return false;
                }
                $post_status_obj = get_post_status_object( $post->post_status );
                if ( ! $post_status_obj ) {
                        return false;
                }
                // H22 记录级：行所属库不可见则整行不可见（公开库除外，管理员始终可见）。
                $database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
                if ( $database_id && ! Notion_WP_Members::can_view( $database_id, $user_id ) ) {
                        return false;
                }
                if ( $post_status_obj->public ) {
                        return self::row_visible_to_user( $user_id, $post_id );
                }
                if ( $post_status_obj->protected && (int) $post->post_author === $user_id ) {
                        return true; // 作者可读自己的草稿。
                }
                if ( 'private' === $post->post_status ) {
                        if ( (int) $post->post_author === $user_id ) {
                                return self::row_visible_to_user( $user_id, $post_id );
                        }
                        // 有 edit_others 权限的可读（read_private_posts 对 capability_type=post 的类型）。
                        return user_can( $user_id, 'read_private_posts' ) && self::row_visible_to_user( $user_id, $post_id );
                }
                return false;
        }

        /**
         * 行级可见性：_nwp_visible_users / _nwp_visible_roles（§9.3）。
         */
        public static function row_visible_to_user( $user_id, $post_id ) {
                $users = get_post_meta( $post_id, '_nwp_visible_users', true );
                $roles = get_post_meta( $post_id, '_nwp_visible_roles', true );

                if ( '' === $users && '' === $roles ) {
                        return true; // 未设置 = 不限。
                }

                $user = $user_id ? get_userdata( $user_id ) : null;
                if ( ! $user ) {
                        return false; // 设置了限制但没有用户上下文。
                }

                if ( user_can( $user_id, 'manage_options' ) ) {
                        return true; // 管理员总可见（用于管理，不泄露给前台）。
                }

                if ( '' !== $users ) {
                        $allowed = array_map( 'intval', (array) json_decode( (string) $users, true ) );
                        if ( in_array( (int) $user_id, $allowed, true ) ) {
                                return true;
                        }
                }
                if ( '' !== $roles ) {
                        $allowed_roles = (array) json_decode( (string) $roles, true );
                        foreach ( $user->roles as $role ) {
                                if ( in_array( $role, $allowed_roles, true ) ) {
                                        return true;
                                }
                        }
                }
                return false;
        }

        /**
         * 行级限制查询范围（先过滤再查询，§9.3）。
         *
         * @param int    $user_id   用户。
         * @param string $post_type 类型。
         * @return array {mode: none|exclude|include, ids: int[]}
         */
        public static function row_restriction( $user_id, $post_type ) {
                global $wpdb;

                if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'edit_others_posts' ) ) {
                        return array( 'mode' => 'none', 'ids' => array() ); // 编辑级以上不受行级限制影响（可管理全部）。
                }

                // 有可见性限制的行（数量通常很小）。
                $restricted = $wpdb->get_col(
                        $wpdb->prepare(
                                "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
                                 WHERE meta_key = %s AND meta_value != ''",
                                '_nwp_visible_users'
                        )
                );
                $restricted_roles = $wpdb->get_col(
                        $wpdb->prepare(
                                "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
                                 WHERE meta_key = %s AND meta_value != ''",
                                '_nwp_visible_roles'
                        )
                );
                $restricted = array_unique( array_map( 'intval', array_merge( (array) $restricted, (array) $restricted_roles ) ) );
                if ( empty( $restricted ) ) {
                        return array( 'mode' => 'none', 'ids' => array() );
                }

                // 限定在本类型的行内。
                $typed = array_filter(
                        $restricted,
                        static function ( $post_id ) use ( $post_type ) {
                                return get_post_type( $post_id ) === $post_type;
                        }
                );

                $hidden = array();
                foreach ( $typed as $post_id ) {
                        if ( ! self::row_visible_to_user( $user_id, $post_id ) ) {
                                $hidden[] = $post_id;
                        }
                }

                if ( empty( $hidden ) ) {
                        return array( 'mode' => 'none', 'ids' => array() );
                }
                return array( 'mode' => 'exclude', 'ids' => $hidden );
        }

        /**
         * 用户在某类型下可见的状态集（查询前置，F-0595）。
         *
         * @param string $post_type 类型。
         * @return string[]
         */
        public static function visible_statuses( $post_type ) {
                if ( current_user_can( 'edit_others_posts' ) ) {
                        // 编辑级：库里看到全部非回收站行（Notion 语义）。
                        return array( 'publish', 'private', 'draft', 'pending', 'future', 'nwp_archived' );
                }
                if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
                        // 作者：公开 + 私密（自己可读的由 WP 与行级权限再过滤）+ 自己草稿。
                        return array( 'publish', 'private', 'draft', 'pending', 'future' );
                }
                // 订阅者/游客：仅公开。
                return array( 'publish' );
        }

        /**
         * 字段级权限：当前用户可见的属性（F-0541 / §9.4）。
         *
         * @param array $registry 属性注册表。
         * @return array 过滤后的注册表。
         */
        public static function filter_registry_for_user( $registry ) {
                return Notion_WP_Field_Permissions::prune_registry( $registry, get_current_user_id() );
        }

        /**
         * register_post_meta auth_callback：常规字段。
         */
        public static function meta_auth_can_edit() {
                return is_user_logged_in() && current_user_can( 'edit_posts' );
        }

        /**
         * register_post_meta auth_callback：按字段 cap。
         *
         * @param bool   $allowed  是否允许。
         * @param string $meta_key meta key。
         * @param int    $post_id  文章。
         * @return bool
         */
        public static function meta_auth_property( $allowed, $meta_key, $post_id ) {
                if ( ! is_user_logged_in() || ! current_user_can( 'edit_post', $post_id ) ) {
                        return false; // REST 权限只验登录是常见漏洞（§F6 之 6）：必须验对象权限。
                }
                // 字段级 cap。
                $database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
                if ( $database_id ) {
                        $registry = Notion_WP_Properties::registry( $database_id );
                        if ( isset( $registry[ $meta_key ] ) && ! empty( $registry[ $meta_key ]['cap'] ) ) {
                                return current_user_can( $registry[ $meta_key ]['cap'] );
                        }
                }
                return true;
        }

        /**
         * 分享令牌校验（F-0767 / §9.6：只读、可撤销、可过期、不可提升）。
         *
         * @param string $token 令牌。
         * @return array|null {database_id, expires, scope} 或 null。
         */
        public static function validate_share_token( $token, $password = '' ) {
                $data = Notion_WP_Share_Tokens::validate( $token, $password );
                if ( $data ) {
                        return array(
                                'database_id' => (int) $data['object_id'],
                                'object_id'   => (int) $data['object_id'],
                                'scope'       => $data['scope'],
                                'type'        => $data['type'],
                        );
                }
                // 兼容 1.x 旧令牌（存于 _nwp_share_tokens 且无 type 字段）。
                $token = preg_replace( '/[^a-z0-9]/i', '', (string) $token );
                if ( strlen( $token ) < 16 ) {
                        return null;
                }
                $hash     = wp_hash_password( $token ); // 不可逆存储（§9.6 存哈希）。
                $databases = get_posts(
                        array(
                                'post_type'      => 'nwp_database',
                                'post_status'    => 'any',
                                'posts_per_page' => -1,
                        )
                );
                foreach ( $databases as $database ) {
                        $stored = get_post_meta( $database->ID, '_nwp_share_tokens', true );
                        if ( ! $stored ) {
                                continue;
                        }
                        $tokens = json_decode( $stored, true );
                        if ( ! is_array( $tokens ) ) {
                                continue;
                        }
                        foreach ( $tokens as $entry ) {
                                if ( isset( $entry['hash'] ) && wp_check_password( $token, $entry['hash'] ) ) {
                                        if ( ! empty( $entry['expires'] ) && time() > (int) $entry['expires'] ) {
                                                return null; // 已过期。
                                        }
                                        return array(
                                                'database_id' => (int) $database->ID,
                                                'scope'       => isset( $entry['scope'] ) ? $entry['scope'] : 'read',
                                        );
                                }
                        }
                }
                return null;
        }
}
