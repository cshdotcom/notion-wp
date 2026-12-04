<?php
/**
 * 文章类型注册：数据库容器 CPT + 动态业务 CPT（文档 §4.1 / §6.7）。
 *
 * 原则：行即 post（F-0274），不自建内容表；每个数据库绑定一个 CPT；
 * 一个 CPT 可被多个数据库复用，但共享同一批属性。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Post_Types {

        /**
         * 数据库容器 CPT。
         */
        const DATABASE_CPT = 'nwp_database';

        /**
         * 挂载钩子。
         */
        public function register() {
                add_action( 'init', array( $this, 'register_post_types' ), 5 );
                add_action( 'init', array( $this, 'register_post_statuses' ), 9 );
        }

        /**
         * 注册全部文章类型。
         */
        public function register_post_types() {
                // 数据库容器（F-0248 整页数据库）。
                register_post_type(
                        self::DATABASE_CPT,
                        array(
                                'labels'              => array(
                                        'name'          => __( '数据库', 'notion-wp' ),
                                        'singular_name' => __( '数据库', 'notion-wp' ),
                                        'add_new_item'  => __( '新建数据库', 'notion-wp' ),
                                        'edit_item'     => __( '编辑数据库', 'notion-wp' ),
                                        'not_found'     => __( '还没有数据库。创建一个，用来管理项目、任务或客户。', 'notion-wp' ),
                                ),
                                'public'              => true,
                                'show_in_rest'        => true, // F-0003：show_in_rest 必须为 true。
                                'has_archive'         => true,
                                'exclude_from_search' => false,
                                'show_in_menu'        => 'notion-wp',
                                'show_in_admin_bar'   => current_user_can( 'nwp_manage_databases' ),
                                'menu_position'       => 10,
                                'supports'            => array( 'title', 'editor', 'revisions', 'custom-fields' ),
                                'capability_type'     => 'page',
                                'rewrite'             => array( 'slug' => 'nwp-database', 'with_front' => false ),
                        )
                );

                // 动态业务 CPT（存在 option 中的清单，文档 §6.7）。
                foreach ( self::managed_post_types() as $post_type => $args ) {
                        if ( post_type_exists( $post_type ) ) {
                                continue;
                        }
                        register_post_type( $post_type, $args );
                }
        }

        /**
         * 自定义文章状态：归档（F-0032）。
         */
        public function register_post_statuses() {
                register_post_status(
                        'nwp_archived',
                        array(
                                'label'                     => __( '已归档', 'notion-wp' ),
                                'public'                    => false,
                                'internal'                  => false,
                                'exclude_from_search'       => true,
                                'show_in_admin_status_list' => true,
                                /* translators: %s: 计数 */
                                'label_count'               => _n_noop( '已归档 <span class="count">(%s)</span>', '已归档 <span class="count">(%s)</span>', 'notion-wp' ),
                        )
                );
        }

        /**
         * 动态业务 CPT 配置清单（存 option，激活/建库时写入）。
         *
         * @return array<string, array>
         */
        public static function managed_post_types() {
                $option = (array) get_option( NOTION_WP_CPT_OPTION, array() );
                $types  = array();

                foreach ( $option as $entry ) {
                        if ( empty( $entry['post_type'] ) ) {
                                continue;
                        }
                        $types[ $entry['post_type'] ] = self::cpt_args( $entry );
                }

                // 允许插件扩展（过滤器统一 nwp_ 前缀，文档 §16.2）。
                return apply_filters( 'nwp_managed_post_types', $types );
        }

        /**
         * 由配置项生成 register_post_type 参数。
         *
         * @param array $entry 配置（post_type / label / icon 等）。
         * @return array
         */
        protected static function cpt_args( $entry ) {
                $labels = array(
                        'name'          => $entry['label'],
                        'singular_name' => $entry['label'],
                        'add_new_item'  => sprintf( /* translators: %s: 类型名 */ __( '新建%s', 'notion-wp' ), $entry['label'] ),
                        'edit_item'     => sprintf( /* translators: %s: 类型名 */ __( '编辑%s', 'notion-wp' ), $entry['label'] ),
                );

                return array(
                        'labels'              => $labels,
                        'public'              => true,
                        'show_in_rest'        => true,
                        'has_archive'         => true,
                        'hierarchical'        => ! empty( $entry['hierarchical'] ),
                        'show_in_menu'        => true,
                        'menu_icon'           => isset( $entry['icon'] ) && $entry['icon'] ? $entry['icon'] : 'dashicons-index-card',
                        'menu_position'       => 30,
                        'supports'            => array( 'title', 'editor', 'thumbnail', 'comments', 'revisions', 'custom-fields', 'excerpt', 'author' ),
                        'capability_type'     => 'post',
                        'taxonomies'          => array( 'nwp_tag' ),
                        'rewrite'             => array( 'slug' => $entry['post_type'], 'with_front' => false ),
                );
        }

        /**
         * slug 规则：nwp_{slug}，仅小写字母数字下划线，总长 ≤ 20（文档 §6.7）。
         *
         * @param string $slug 用户输入。
         * @return string|WP_Error
         */
        public static function validate_cpt_slug( $slug ) {
                $slug = sanitize_key( $slug );
                if ( '' === $slug ) {
                        return new WP_Error( 'nwp_bad_request', __( '标识只能包含小写字母、数字和下划线。', 'notion-wp' ), array( 'status' => 400 ) );
                }
                $post_type = 'nwp_' . $slug;
                if ( strlen( $post_type ) > 20 ) {
                        return new WP_Error(
                                'nwp_bad_request',
                                sprintf( /* translators: %d: 最大长度 */ __( '类型标识过长，"nwp_%s" 超出 20 字符上限。', 'notion-wp' ), $slug ),
                                array( 'status' => 400 )
                        );
                }
                if ( post_type_exists( $post_type ) ) {
                        return new WP_Error( 'nwp_conflict', __( '同名内容类型已存在，请换一个标识。', 'notion-wp' ), array( 'status' => 409 ) );
                }
                return $post_type;
        }

        /**
         * 新建数据库（文档 §6.7 服务层，向导与 WP-CLI 共用）。
         *
         * 步骤：注册 CPT → 建容器页 → 写属性 → 建视图 → 示例行 → flush；
         * 任一步失败回滚，不留半套。
         *
         * @param array $args {
         *     @type string $name          数据库名（必填）。
         *     @type string $slug          新 CPT 标识（与 post_type 二选一）。
         *     @type string $post_type     复用已有类型（post/page/CPT）。
         *     @type string $icon          emoji 图标。
         *     @type string $template      模板：project|task|crm|content|book|blank。
         *     @type bool   $create_page   是否创建容器页（默认 true）。
         *     @type bool   $sample_data   是否写入示例数据。
         *     @type string $visibility    publish|private（默认 private，F-0795 公开需显式）。
         *     @type int    $author        创建者。
         *     @type array  $properties    自定义属性（覆盖模板）。
         *     @type array  $views         自定义视图（覆盖模板）。
         * }
         * @return array|WP_error 成功返回 { database_id, post_type }。
         */
        public static function create_database( $args ) {
                $name = isset( $args['name'] ) ? trim( (string) $args['name'] ) : '';
                if ( '' === $name ) {
                        return new WP_Error( 'nwp_title_required', __( '数据库名称不能为空。请填写名称后重试。', 'notion-wp' ), array( 'status' => 422, 'field' => 'name' ) );
                }

                $author     = isset( $args['author'] ) ? (int) $args['author'] : get_current_user_id();
                $template   = isset( $args['template'] ) ? $args['template'] : 'blank';
                $visibility = ( isset( $args['visibility'] ) && 'publish' === $args['visibility'] ) ? 'publish' : 'private';

                // ---- 第一步：确定内容类型 ----
                $created_cpt = false;
                if ( ! empty( $args['post_type'] ) && post_type_exists( $args['post_type'] ) ) {
                        $post_type = $args['post_type'];
                } else {
                        $slug = isset( $args['slug'] ) ? trim( (string) $args['slug'] ) : '';
                        if ( '' === $slug ) {
                                // 中文名自动生成 ASCII 标识：语义字典 → 英文 slug → db_N（附录 C1 支持中文命名）。
                                $slug = Notion_WP_Properties::key_from_label( $name );
                                if ( preg_match( '/^prop_\d+$/', $slug ) ) {
                                        $option = (array) get_option( NOTION_WP_CPT_OPTION, array() );
                                        $slug   = 'db' . ( count( $option ) + 1 );
                                }
                        }
                        $slug_check = self::validate_cpt_slug( $slug );
                        if ( is_wp_error( $slug_check ) ) {
                                return $slug_check;
                        }
                        $post_type = $slug_check;

                        // 写入 CPT 清单（先写配置再注册，本进程内即可用）。
                        $option   = (array) get_option( NOTION_WP_CPT_OPTION, array() );
                        $option[] = array(
                                'post_type' => $post_type,
                                'label'     => $name,
                                'icon'      => isset( $args['menu_icon'] ) ? $args['menu_icon'] : 'dashicons-index-card',
                        );
                        if ( ! update_option( NOTION_WP_CPT_OPTION, $option, false ) ) {
                                return new WP_Error( 'nwp_server_error', __( '无法保存内容类型配置。', 'notion-wp' ), array( 'status' => 500 ) );
                        }
                        $created_cpt = true;
                        register_post_type( $post_type, self::cpt_args( array(
                                'post_type' => $post_type,
                                'label'     => $name,
                                'icon'      => isset( $args['menu_icon'] ) ? $args['menu_icon'] : 'dashicons-index-card',
                        ) ) );
                }

                $rollback = function () use ( $created_cpt, $post_type ) {
                        if ( $created_cpt ) {
                                $option = (array) get_option( NOTION_WP_CPT_OPTION, array() );
                                $option = array_values( array_filter( $option, static function ( $e ) use ( $post_type ) {
                                        return $e['post_type'] !== $post_type;
                                } ) );
                                update_option( NOTION_WP_CPT_OPTION, $option, false );
                        }
                };

                // ---- 第二步：容器页（nwp_database 类型）----
                $container_id = wp_insert_post(
                        array(
                                'post_type'    => self::DATABASE_CPT,
                                'post_title'   => $name,
                                'post_content' => isset( $args['description'] ) ? $args['description'] : '',
                                'post_status'  => $visibility,
                                'post_author'  => $author,
                        ),
                        true
                );
                if ( is_wp_error( $container_id ) ) {
                        $rollback();
                        return $container_id;
                }

                update_post_meta( $container_id, '_nwp_post_type', $post_type );
                update_post_meta( $container_id, '_nwp_icon', isset( $args['icon'] ) ? $args['icon'] : '📊' );

                // ---- 第三步：属性（模板或自定义）----
                $properties = isset( $args['properties'] ) ? $args['properties'] : Notion_WP_Templates::property_presets( $template );
                $properties = Notion_WP_Properties::normalize_registry( $properties, $post_type );
                update_post_meta( $container_id, '_nwp_properties', wp_json_encode( $properties, JSON_UNESCAPED_UNICODE ) );
                wp_cache_delete( 'nwp_registry_' . $container_id, 'notion-wp' ); // normalize 内 global_key_map 可能已缓存空注册表，写入后必须失效。

                // ---- 第四步：视图（模板或自定义）----
                $views = isset( $args['views'] ) ? $args['views'] : Notion_WP_Templates::view_presets( $template, $properties );
                foreach ( $views as $index => $view ) {
                        $created = Notion_WP_Views::create( $container_id, $view, $author, 0 === $index );
                        if ( is_wp_error( $created ) ) {
                                $rollback();
                                wp_delete_post( $container_id, true );
                                return $created;
                        }
                }

                // ---- 第五步：示例数据（可选）----
                if ( ! empty( $args['sample_data'] ) ) {
                        $samples = Notion_WP_Templates::sample_rows( $template, $container_id );
                        foreach ( $samples as $sample ) {
                                $sample['post_type'] = $post_type;
                                $sample['author']    = $author;
                                Notion_WP_Entries::create( $sample );
                        }
                }

                // ---- 第六步：flush rewrite（仅此刻，文档 §6.7）----
                if ( $created_cpt ) {
                        flush_rewrite_rules( false );
                }

                /**
                 * 数据库创建完成。
                 *
                 * @param int $container_id 容器页 ID。
                 * @param string $post_type 绑定的内容类型。
                 */
                do_action( 'nwp_database_created', $container_id, $post_type );

                return array(
                        'database_id' => (int) $container_id,
                        'post_type'   => $post_type,
                        'admin_url'   => admin_url( 'admin.php?page=notion-wp-database&id=' . $container_id ),
                        'edit_url'    => get_edit_post_link( $container_id, 'raw' ),
                );
        }

        /**
         * 删除数据库（F-0293：删配置不删数据 / 移入回收站 / 彻底删除）。
         *
         * 2.1：进入回收站前先把视图/属性/成员等配置快照进 post meta，
         * 恢复时完整还原（旧版删库时直接清掉视图行，恢复后视图全丢）。
         *
         * @param int    $database_id 容器页 ID。
         * @param string $mode        config|trash|purge。
         * @return true|WP_Error
         */
        public static function delete_database( $database_id, $mode = 'config' ) {
                global $wpdb;

                $database_id = (int) $database_id;
                $post_type   = self::database_post_type( $database_id );
                if ( ! $post_type ) {
                        return new WP_Error( 'nwp_not_found', __( '数据库不存在或已删除。', 'notion-wp' ), array( 'status' => 404 ) );
                }

                if ( 'purge' === $mode ) {
                        // 彻底删除：清理视图与索引数据。
                        $views_table = Notion_WP_Install::table( 'nwp_views' );
                        $wpdb->delete( $views_table, array( 'database_id' => $database_id ), array( '%d' ) );
                        wp_cache_delete( 'nwp_views_' . $database_id, 'notion-wp' ); // 2.1：视图缓存失效。
                } else {
                        // 进回收站：先快照全部视图行，再从表里移除（恢复时还原）。
                        self::snapshot_for_trash( $database_id );
                        $views_table = Notion_WP_Install::table( 'nwp_views' );
                        $wpdb->delete( $views_table, array( 'database_id' => $database_id ), array( '%d' ) );
                        wp_cache_delete( 'nwp_views_' . $database_id, 'notion-wp' ); // 2.1：视图缓存失效。
                }

                if ( 'config' === $mode ) {
                        wp_trash_post( $database_id ); // 仅删配置，行保留。
                        return true;
                }

                // 行处理。
                $entries = get_posts(
                        array(
                                'post_type'      => $post_type,
                                'post_status'    => 'any',
                                'posts_per_page' => -1,
                                'fields'         => 'ids',
                        )
                );
                foreach ( $entries as $entry_id ) {
                        if ( 'purge' === $mode ) {
                                wp_delete_post( $entry_id, true );
                        } else {
                                wp_trash_post( $entry_id );
                        }
                }

                if ( 'purge' === $mode ) {
                        // 清理索引与关系。
                        $index_table = Notion_WP_Install::table( 'nwp_index' );
                        foreach ( $entries as $entry_id ) {
                                $wpdb->delete( $index_table, array( 'post_id' => $entry_id ), array( '%d' ) );
                        }
                        // 清理 CPT 注册（没有其他数据库使用时）。
                        $still_used = get_posts(
                                array(
                                        'post_type'      => self::DATABASE_CPT,
                                        'post_status'    => 'any',
                                        'posts_per_page' => 1,
                                        'fields'         => 'ids',
                                        'meta_key'       => '_nwp_post_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                                        'meta_value'     => $post_type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                                )
                        );
                        if ( empty( $still_used ) && 0 === strpos( $post_type, 'nwp_' ) ) {
                                $option = (array) get_option( NOTION_WP_CPT_OPTION, array() );
                                $option = array_values( array_filter( $option, static function ( $e ) use ( $post_type ) {
                                        return $e['post_type'] !== $post_type;
                                } ) );
                                update_option( NOTION_WP_CPT_OPTION, $option, false );
                                flush_rewrite_rules( false );
                        }
                        delete_post_meta( $database_id, '_nwp_trash_snapshot' );
                        wp_delete_post( $database_id, true );
                } else {
                        wp_trash_post( $database_id );
                }

                /**
                 * 数据库删除完成。
                 *
                 * @param int    $database_id 容器页 ID。
                 * @param string $mode 模式。
                 */
                do_action( 'nwp_database_deleted', $database_id, $mode );

                return true;
        }

        /**
         * 进回收站前快照数据库配置（2.1：视图 / 属性 / 成员 / 图标）。
         *
         * @param int $database_id 容器页 ID。
         */
        protected static function snapshot_for_trash( $database_id ) {
                global $wpdb;
                $views_table = Notion_WP_Install::table( 'nwp_views' );
                $views       = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$views_table} WHERE database_id = %d", $database_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $snapshot    = array(
                        'trashed_at' => time(),
                        'post_type'  => self::database_post_type( $database_id ),
                        'views'      => is_array( $views ) ? $views : array(),
                );
                update_post_meta( $database_id, '_nwp_trash_snapshot', wp_slash( wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE ) ) );
        }

        /**
         * 从回收站恢复数据库（2.1：还原快照的视图 + 取消回收站状态）。
         *
         * @param int $database_id 容器页 ID。
         * @return true|WP_Error
         */
        public static function restore_database( $database_id ) {
                global $wpdb;

                $database_id = (int) $database_id;
                $database    = get_post( $database_id );
                if ( ! $database || self::DATABASE_CPT !== $database->post_type ) {
                        return new WP_Error( 'nwp_not_found', __( '数据库不存在或已删除。', 'notion-wp' ), array( 'status' => 404 ) );
                }
                if ( 'trash' !== $database->post_status ) {
                        return new WP_Error( 'nwp_bad_request', __( '这个数据库不在回收站里。', 'notion-wp' ), array( 'status' => 400 ) );
                }

                // 1. 恢复文章状态。
                if ( ! wp_untrash_post( $database_id ) ) {
                        return new WP_Error( 'nwp_restore_failed', __( '恢复失败，请重试。', 'notion-wp' ), array( 'status' => 500 ) );
                }
                wp_update_post( array( 'ID' => $database_id, 'post_status' => 'publish' ) );

                // 2. 还原视图（快照存在时；config 在快照里是 JSON 字符串）。
                $raw      = get_post_meta( $database_id, '_nwp_trash_snapshot', true );
                $snapshot = $raw ? json_decode( (string) $raw, true ) : null;
                if ( is_array( $snapshot ) && ! empty( $snapshot['views'] ) ) {
                        foreach ( $snapshot['views'] as $view ) {
                                if ( ! is_array( $view ) || empty( $view['name'] ) || empty( $view['type'] ) ) {
                                        continue;
                                }
                                $config = isset( $view['config'] ) ? json_decode( (string) $view['config'], true ) : array();
                                Notion_WP_Views::create(
                                        $database_id,
                                        array(
                                                'name'   => (string) $view['name'],
                                                'type'   => (string) $view['type'],
                                                'config' => is_array( $config ) ? $config : array(),
                                        ),
                                        isset( $view['created_by'] ) ? (int) $view['created_by'] : 0,
                                        ! empty( $view['is_default'] )
                                );
                        }
                }
                delete_post_meta( $database_id, '_nwp_trash_snapshot' );

                /**
                 * 数据库已从回收站恢复。
                 *
                 * @param int $database_id 容器页 ID。
                 */
                do_action( 'nwp_database_restored', $database_id );

                return true;
        }

        /**
         * 查询数据库绑定的内容类型。
         *
         * @param int $database_id 容器页 ID。
         * @return string 空串表示无效。
         */
        public static function database_post_type( $database_id ) {
                $database_id = (int) $database_id;
                if ( $database_id < 1 ) {
                        return '';
                }
                $post_type = get_post_meta( $database_id, '_nwp_post_type', true );
                return $post_type ? (string) $post_type : '';
        }

        /**
         * 按内容类型找第一个数据库（同 CPT 多库场景取最新）。
         *
         * @param string $post_type 内容类型。
         * @return int 0 表示无。
         */
        /**
         * 数据库 ID → 对应 CPT 名（post_type_for_database 别名，供导入器使用）。
         *
         * @param int $database_id 数据库.
         * @return string
         */
        public static function post_type_for_database( $database_id ) {
                return self::database_post_type( $database_id );
        }

        public static function database_id_for_post_type( $post_type ) {
                $found = get_posts(
                        array(
                                'post_type'      => self::DATABASE_CPT,
                                'post_status'    => array( 'publish', 'private' ),
                                'posts_per_page' => 1,
                                'fields'         => 'ids',
                                'orderby'        => 'ID',
                                'order'          => 'ASC',
                                'meta_key'       => '_nwp_post_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                                'meta_value'     => $post_type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                        )
                );
                return $found ? (int) $found[0] : 0;
        }

        /**
         * 全部数据库（含配置），供列表与 REST 使用。
         *
         * @return array<int, array>
         */
        public static function all_databases() {
                $posts = get_posts(
                        array(
                                'post_type'      => self::DATABASE_CPT,
                                'post_status'    => array( 'publish', 'private' ),
                                'posts_per_page' => -1,
                                'orderby'        => 'title',
                                'order'          => 'ASC',
                        )
                );

                $databases = array();
                foreach ( $posts as $post ) {
                        $post_type = self::database_post_type( $post->ID );
                        if ( ! $post_type ) {
                                continue;
                        }
                        $count_query = new WP_Query(
                                array(
                                        'post_type'      => $post_type,
                                        'post_status'    => 'any',
                                        'posts_per_page' => -1,
                                        'fields'         => 'ids',
                                        'no_found_rows'  => true,
                                )
                        );
                        $databases[ $post->ID ] = array(
                                'id'         => (int) $post->ID,
                                'title'      => $post->post_title,
                                'icon'       => get_post_meta( $post->ID, '_nwp_icon', true ) ?: '📊',
                                'status'     => $post->post_status,
                                'post_type'  => $post_type,
                                'type_label' => get_post_type_object( $post_type ) ? get_post_type_object( $post_type )->labels->singular_name : $post_type,
                                'entries'    => (int) $count_query->post_count,
                                'permalink'  => get_permalink( $post ),
                                'can_edit'   => current_user_can( 'nwp_manage_database', $post->ID ),
                        );
                }

                return $databases;
        }

        /**
         * 当前内容是否属于某个受管理的类型。
         *
         * @param string $post_type 类型名。
         * @return bool
         */
        public static function is_managed_post_type( $post_type ) {
                if ( self::DATABASE_CPT === $post_type ) {
                        return false;
                }
                if ( post_type_exists( $post_type ) && array_key_exists( $post_type, self::managed_post_types() ) ) {
                        return true;
                }
                // 也支持绑定到 post/page 的数据库。
                return (int) self::database_id_for_post_type( $post_type ) > 0;
        }
}
