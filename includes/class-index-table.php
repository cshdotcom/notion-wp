<?php
/**
 * 索引表：可筛选属性的扁平化存储与查询（文档 F-0305 / §10.1 / 附录 A）。
 *
 * 同步规则（附录 A）：
 * - 保存 post 时，删除该 post 的全部索引行，重新写入；
 * - 批量导入时按批写入；
 * - 属性删除时，删除对应 property_key 的索引行。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Index_Table {

        /**
         * 挂载钩子：行保存后同步索引；删除后清理。
         */
        public function register() {
                add_action( 'save_post', array( $this, 'sync_on_save' ), 20, 2 );
                add_action( 'before_delete_post', array( $this, 'clean_on_delete' ) );
                add_action( 'nwp_property_deleted', array( $this, 'clean_property' ), 10, 2 );
                // 每日低峰一致性校验（附录 A）。
                if ( ! wp_next_scheduled( 'nwp_daily_index_check' ) ) {
                        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'nwp_daily_index_check' );
                }
                add_action( 'nwp_daily_index_check', array( $this, 'daily_consistency_check' ) );
        }

        /**
         * 保存行后同步索引。
         *
         * @param int     $post_id 行 ID。
         * @param WP_Post $post    文章对象。
         */
        public function sync_on_save( $post_id, $post ) {
                if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
                        return;
                }
                if ( ! Notion_WP_Post_Types::is_managed_post_type( $post->post_type ) ) {
                        return;
                }
                $database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
                if ( ! $database_id ) {
                        return;
                }
                $registry = Notion_WP_Properties::registry( $database_id );
                self::sync_post( $post_id, $registry );
        }

        /**
         * 同步一行的索引（先删后写）。
         *
         * @param int   $post_id  行 ID。
         * @param array $registry 属性注册表。
         * @return int 写入行数。
         */
        public static function sync_post( $post_id, $registry ) {
                global $wpdb;
                $post_id = (int) $post_id;
                $table   = Notion_WP_Install::table( 'nwp_index' );

                // 删除旧行（附录 A 同步规则）。
                $wpdb->delete( $table, array( 'post_id' => $post_id ), array( '%d' ) );

                $rows = array();
                foreach ( $registry as $key => $prop ) {
                        $value = Notion_WP_Properties::get_value( $post_id, $prop );

                        switch ( $prop['type'] ) {
                                case 'text':
                                case 'url':
                                case 'email':
                                case 'phone':
                                case 'unique_id':
                                        if ( is_string( $value ) && '' !== $value ) {
                                                $rows[] = array( $post_id, $key, mb_substr( $value, 0, 191 ), null, null, null );
                                                // 拼音行（__py: 前缀）：全拼 + 缩写，仅参与全局 LIKE（F-0600）。
                                                $py = Notion_WP_Pinyin::index_payload( $value );
                                                if ( '' !== $py ) {
                                                        $rows[] = array( $post_id, '__py:' . $key, $py, null, null, null );
                                                }
                                        }
                                        break;
                                case 'location':
                                        if ( is_array( $value ) && ! empty( $value['address'] ) ) {
                                                $rows[] = array( $post_id, $key, mb_substr( $value['address'], 0, 191 ), null, null, null );
                                                $py = Notion_WP_Pinyin::index_payload( $value['address'] );
                                                if ( '' !== $py ) {
                                                        $rows[] = array( $post_id, '__py:' . $key, $py, null, null, null );
                                                }
                                        }
                                        break;
                                case 'number':
                                case 'formula':
                                        if ( is_numeric( $value ) ) {
                                                $rows[] = array( $post_id, $key, null, (float) $value, null, null );
                                        } elseif ( is_array( $value ) && isset( $value['value'] ) && is_numeric( $value['value'] ) ) {
                                                $rows[] = array( $post_id, $key, null, (float) $value['value'], null, null );
                                        }
                                        break;
                                case 'select':
                                case 'status':
                                        if ( is_string( $value ) && '' !== $value ) {
                                                $rows[] = array( $post_id, $key, $value, null, null, null );
                                        }
                                        break;
                                case 'multi_select':
                                        foreach ( (array) $value as $item ) {
                                                $rows[] = array( $post_id, $key, (string) $item, null, null, null );
                                        }
                                        break;
                                case 'checkbox':
                                        $rows[] = array( $post_id, $key, null, null, null, $value ? 1 : 0 );
                                        break;
                                case 'date':
                                        $start = is_array( $value ) && ! empty( $value['start'] ) ? $value['start'] : null;
                                        if ( $start && strtotime( $start ) ) {
                                                $rows[] = array( $post_id, $key, null, null, $start, null );
                                        }
                                        break;
                                case 'created_time':
                                        $post_date = get_post_field( 'post_date', $post_id );
                                        if ( $post_date ) {
                                                $rows[] = array( $post_id, $key, null, null, $post_date, null );
                                        }
                                        break;
                                case 'last_edited_time':
                                        $rows[] = array( $post_id, $key, null, null, get_post_field( 'post_modified', $post_id ), null );
                                        break;
                                case 'rollup':
                                        if ( is_array( $value ) && isset( $value['value'] ) ) {
                                                if ( is_numeric( $value['value'] ) ) {
                                                        $rows[] = array( $post_id, $key, null, (float) $value['value'], null, null );
                                                } elseif ( is_string( $value['value'] ) ) {
                                                        $rows[] = array( $post_id, $key, mb_substr( $value['value'], 0, 191 ), null, null, null );
                                                }
                                        }
                                        break;
                                case 'person':
                                        foreach ( (array) $value as $uid ) {
                                                $rows[] = array( $post_id, $key, (string) (int) $uid, null, null, null );
                                        }
                                        break;
                        }
                }

                // 标题拼音（核心搜索 / 视图搜索都能命中）。
                $title = (string) get_post_field( 'post_title', $post_id );
                $title_py = Notion_WP_Pinyin::index_payload( $title );
                if ( '' !== $title_py ) {
                        $rows[] = array( $post_id, '__py:title', $title_py, null, null, null );
                }

                foreach ( $rows as $row ) {
                        $wpdb->insert(
                                $table,
                                array(
                                        'post_id'       => $row[0],
                                        'property_key'  => $row[1],
                                        'value_text'    => $row[2],
                                        'value_num'     => $row[3],
                                        'value_date'    => $row[4],
                                        'value_bool'    => $row[5],
                                ),
                                array( '%d', '%s', '%s', '%f', '%s', '%d' )
                        ); // null 值由 wpdb 自动写 NULL。
                }

                return count( $rows );
        }

        /**
         * 删除行时清理索引与关系。
         */
        public function clean_on_delete( $post_id ) {
                global $wpdb;
                $post_id = (int) $post_id;
                $wpdb->delete( Notion_WP_Install::table( 'nwp_index' ), array( 'post_id' => $post_id ), array( '%d' ) );
                Notion_WP_Relations::delete_all_for( $post_id );
        }

        /**
         * 属性删除时清理对应索引行。
         */
        public function clean_property( $property_key, $database_id ) {
                global $wpdb;
                $key = sanitize_key( (string) $property_key );
                $wpdb->delete(
                        Notion_WP_Install::table( 'nwp_index' ),
                        array( 'property_key' => $key ),
                        array( '%s' )
                );
                // 拼音影子行一并清理。
                $wpdb->delete(
                        Notion_WP_Install::table( 'nwp_index' ),
                        array( 'property_key' => '__py:' . $key ),
                        array( '%s' )
                );
        }

        /**
         * 重建全部索引（WP-CLI / 工具页共用，分批处理）。
         *
         * @param bool   $dry_run 只统计不写入。
         * @param int    $batch   每批数量。
         * @param int    $offset  起始偏移（断点续跑）。
         * @return array {scanned, rebuilt, done}
         */
        public static function rebuild( $dry_run = false, $batch = 100, $offset = 0 ) {
                $post_types = array_merge( array_keys( Notion_WP_Post_Types::managed_post_types() ), array( 'post', 'page' ) );
                $post_types = array_values( array_unique( array_filter( $post_types, 'post_type_exists' ) ) );

                $query = new WP_Query(
                        array(
                                'post_type'      => $post_types,
                                'post_status'    => 'any',
                                'posts_per_page' => $batch,
                                'offset'         => $offset,
                                'fields'         => 'ids',
                                'orderby'        => 'ID',
                                'order'          => 'ASC',
                                'no_found_rows'  => false,
                        )
                );

                $rebuilt = 0;
                foreach ( $query->posts as $post_id ) {
                        $database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
                        if ( ! $database_id ) {
                                continue;
                        }
                        if ( ! $dry_run ) {
                                self::sync_post( $post_id, Notion_WP_Properties::registry( $database_id ) );
                        }
                        ++$rebuilt;
                }

                return array(
                        'scanned' => (int) $query->found_posts,
                        'rebuilt' => $rebuilt,
                        'done'    => $offset + $batch >= (int) $query->found_posts,
                );
        }

        /**
         * 每日一致性校验：抽样比对（附录 A）。
         */
        public function daily_consistency_check() {
                global $wpdb;
                $index_table = Notion_WP_Install::table( 'nwp_index' );

                // 抽 20 行最近内容，若缺索引则补。
                $post_types = array_keys( Notion_WP_Post_Types::managed_post_types() );
                if ( empty( $post_types ) ) {
                        return;
                }
                $posts = get_posts(
                        array(
                                'post_type'      => $post_types,
                                'post_status'    => 'any',
                                'posts_per_page' => 20,
                                'orderby'        => 'modified',
                                'order'          => 'DESC',
                                'fields'         => 'ids',
                        )
                );
                foreach ( $posts as $post_id ) {
                        $count = (int) $wpdb->get_var(
                                $wpdb->prepare( "SELECT COUNT(*) FROM {$index_table} WHERE post_id = %d", (int) $post_id )
                        );
                        if ( 0 === $count ) {
                                $database_id = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) );
                                if ( $database_id ) {
                                        self::sync_post( $post_id, Notion_WP_Properties::registry( $database_id ) );
                                }
                        }
                }
        }
}
