<?php
/**
 * 汇总（Rollup）：沿关联聚合目标属性（文档 F-0512 / §L F-0659~F-0665）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Rollup {

        /**
         * 计算一行的汇总属性。
         *
         * @param int   $post_id  行。
         * @param array $prop     汇总属性定义。
         * @param array $registry 属性注册表。
         * @return array {value: mixed, items?: array} 或 {error: string}。
         */
        public static function compute( $post_id, $prop, $registry ) {
                $settings = isset( $prop['settings'] ) ? $prop['settings'] : array();
                $relation_key = isset( $settings['relation_key'] ) ? $settings['relation_key'] : '';
                $target_key   = isset( $settings['target_key'] ) ? $settings['target_key'] : '';
                $aggregate    = isset( $settings['aggregate'] ) ? $settings['aggregate'] : 'count';

                // 关联方向：正向（本库持有 relation 属性）或反向（汇总"被关联"一方：项目汇总任务数，F-0651 边界）。
                if ( '' === $relation_key ) {
                        return array( 'error' => __( '汇总缺少关联设置。', 'notion-wp' ) );
                }
                if ( isset( $registry[ $relation_key ] ) && 'relation' === $registry[ $relation_key ]['type'] ) {
                        $related_ids = Notion_WP_Relations::get_related( $post_id, $relation_key );
                } else {
                        // 反向关联：谁关联到了我（双向关联的对称边）。
                        $reverse     = Notion_WP_Relations::get_reverse( $post_id, $relation_key, 500 );
                        $related_ids = array();
                        foreach ( $reverse as $edge ) {
                                if ( $edge['relation_key'] === $relation_key ) {
                                        $related_ids[] = (int) $edge['from_id'];
                                }
                        }
                }
                if ( ! empty( $target_key ) && ! isset( $registry[ $target_key ] ) ) {
                        // 目标属性可能在对方库（show_original 等场景按目标库解析）。
                        $target_registry = array();
                        foreach ( $related_ids as $related_id ) {
                                $related_db = Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $related_id ) );
                                if ( $related_db ) {
                                        $target_registry = Notion_WP_Properties::registry( $related_db );
                                        break;
                                }
                        }
                        $registry = array_merge( $registry, $target_registry );
                        if ( ! isset( $registry[ $target_key ] ) ) {
                                return array( 'error' => __( '汇总的目标属性不存在。', 'notion-wp' ) );
                        }
                }

                if ( empty( $related_ids ) ) {
                        // 无关联：显示空而不是 0%（F-0665）。
                        return array( 'value' => in_array( $aggregate, array( 'count', 'unique' ), true ) ? 0 : null );
                }

                // 权限过滤：无权目标不参与统计，避免泄露（F-0595 精神）。
                $user_id      = get_current_user_id();
                $related_ids  = array_filter(
                        $related_ids,
                        static function ( $id ) use ( $user_id ) {
                                return Notion_WP_Permissions::user_can_read_post( $user_id, (int) $id );
                        }
                );

                $values = array();
                foreach ( $related_ids as $related_id ) {
                        if ( '' === $target_key ) {
                                $values[] = null;
                                continue;
                        }
                        $target_prop = $registry[ $target_key ];
                        $values[]    = Notion_WP_Properties::get_value( (int) $related_id, $target_prop );
                }

                switch ( $aggregate ) {
                        case 'count':
                                return array( 'value' => count( $related_ids ) ); // 全部计数（F-0659）。
                        case 'count_values':
                                $non_empty = array_filter( $values, static function ( $v ) {
                                        return null !== $v && '' !== $v && array() !== $v;
                                } );
                                return array( 'value' => count( $non_empty ) );
                        case 'sum':
                                $nums = array_filter( array_map( 'floatval', array_filter( $values, 'is_numeric' ) ) );
                                return array( 'value' => $nums ? array_sum( $nums ) : null );
                        case 'average':
                                $nums = array_filter( array_map( 'floatval', array_filter( $values, 'is_numeric' ) ) );
                                // 空值不进分母（F-0593）。
                                return array( 'value' => $nums ? round( array_sum( $nums ) / count( $nums ), 2 ) : null );
                        case 'min':
                        case 'max':
                                $nums = array_map( 'floatval', array_filter( $values, 'is_numeric' ) );
                                if ( empty( $nums ) ) {
                                        return array( 'value' => null );
                                }
                                return array( 'value' => 'min' === $aggregate ? min( $nums ) : max( $nums ) );
                        case 'earliest':
                        case 'latest':
                                $dates = array();
                                foreach ( $values as $value ) {
                                        $date = is_array( $value ) && isset( $value['start'] ) ? $value['start'] : ( is_string( $value ) ? $value : '' );
                                        if ( $date && strtotime( $date ) ) {
                                                $dates[] = $date;
                                        }
                                }
                                if ( empty( $dates ) ) {
                                        return array( 'value' => null );
                                }
                                sort( $dates );
                                return array( 'value' => 'earliest' === $aggregate ? $dates[0] : end( $dates ) );
                        case 'percent_checked':
                                $checked = 0;
                                $total   = 0;
                                foreach ( $values as $value ) {
                                        if ( is_bool( $value ) ) {
                                                ++$total;
                                                if ( $value ) {
                                                        ++$checked;
                                                }
                                        }
                                }
                                return array( 'value' => $total ? round( $checked / $total * 100, 1 ) : null );
                        case 'unique':
                                $items = array();
                                foreach ( $values as $value ) {
                                        if ( is_array( $value ) ) {
                                                foreach ( $value as $item ) {
                                                        $items[] = (string) $item;
                                                }
                                        } elseif ( null !== $value && '' !== $value ) {
                                                $items[] = (string) $value;
                                        }
                                }
                                return array(
                                        'value' => count( array_unique( $items ) ),
                                        'items' => array_values( array_unique( $items ) ),
                                );
                        case 'show_original':
                                $items = array();
                                foreach ( $values as $index => $value ) {
                                        if ( null === $value || '' === $value || array() === $value ) {
                                                continue;
                                        }
                                        $related = get_post( $related_ids[ $index ] );
                                        $label   = is_array( $value ) ? implode( '、', array_map( 'strval', $value ) ) : (string) $value;
                                        if ( is_bool( $value ) ) {
                                                $label = $value ? __( '是', 'notion-wp' ) : __( '否', 'notion-wp' );
                                        }
                                        $items[] = $related ? $related->post_title . '：' . $label : $label;
                                }
                                return array(
                                        'value' => count( $items ),
                                        'items' => $items,
                                );
                        case 'date_range':
                                $dates = array();
                                foreach ( $values as $value ) {
                                        $date = is_array( $value ) && isset( $value['start'] ) ? $value['start'] : ( is_string( $value ) ? $value : '' );
                                        if ( $date && strtotime( $date ) ) {
                                                $dates[] = $date;
                                        }
                                }
                                if ( empty( $dates ) ) {
                                        return array( 'value' => null );
                                }
                                sort( $dates );
                                return array( 'value' => $dates[0] . ' → ' . end( $dates ) );
                }

                return array( 'error' => __( '未知的汇总方式。', 'notion-wp' ) );
        }
}
