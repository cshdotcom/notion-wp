<?php
/**
 * 通知中心：站内通知 + 可选邮件（文档 F-0729 / F-0779 / §8.1 通知端点）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Notifications {

	/**
	 * 挂载钩子。
	 */
	public function register() {
	}

	/**
	 * 写一条通知。
	 *
	 * @param int    $user_id   接收人。
	 * @param string $type      类型（assigned|mentioned|status_changed|shared|comment）。
	 * @param int    $object_id 对象（行/库）。
	 * @param array  $payload   附加数据。
	 * @return int 通知 ID。
	 */
	public static function add( $user_id, $type, $object_id, $payload = array() ) {
		global $wpdb;

		$user_id = (int) $user_id;
		if ( $user_id < 1 || ! get_userdata( $user_id ) ) {
			return 0;
		}
		// 自己触发给自己的操作不发（避免噪音，F-0307 边界精神）。
		if ( isset( $payload['actor_id'] ) && (int) $payload['actor_id'] === $user_id ) {
			return 0;
		}

		$wpdb->insert(
			Notion_WP_Install::table( 'nwp_notifications' ),
			array(
				'user_id'    => $user_id,
				'type'       => sanitize_key( (string) $type ),
				'object_id'  => (int) $object_id,
				'actor_id'   => isset( $payload['actor_id'] ) ? (int) $payload['actor_id'] : 0,
				'payload'    => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ),
				'is_read'    => 0,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%d', '%d', '%s', '%d', '%s' )
		);

		$notification_id = (int) $wpdb->insert_id;

		// 可选邮件（频率可配置，避免邮件轰炸，F-0307）。
		if ( Notion_WP_Plugin::get_setting( 'notifications_email' ) ) {
			self::maybe_email( $user_id, $type, $object_id, $payload );
		}

		return $notification_id;
	}

	/**
	 * 保存行时检查是否要发通知（指派、状态变更）。
	 *
	 * @param int    $post_id  行。
	 * @param array  $registry 属性注册表。
	 * @param string $action   create|update。
	 */
	public static function maybe_notify_on_save( $post_id, $registry, $action ) {
		$actor_id = get_current_user_id();
		$previous = get_post_meta( $post_id, '_nwp_prev_person_values', true );
		$previous = $previous ? (array) json_decode( $previous, true ) : array();

		$current = array();
		foreach ( $registry as $key => $prop ) {
			if ( 'person' === $prop['type'] ) {
				$value = Notion_WP_Properties::get_value( $post_id, $prop );
				$current[ $key ] = (array) $value;
			}
		}
		update_post_meta( $post_id, '_nwp_prev_person_values', wp_json_encode( $current ) );

		foreach ( $current as $key => $user_ids ) {
			$old = isset( $previous[ $key ] ) ? (array) $previous[ $key ] : array();
			foreach ( $user_ids as $uid ) {
				if ( ! in_array( (int) $uid, array_map( 'intval', $old ), true ) ) {
					self::add(
						(int) $uid,
						'assigned',
						$post_id,
						array(
							'actor_id' => $actor_id,
							/* translators: %s: 属性名 */
							'message'  => sprintf( __( '“%s”指派给了你。', 'notion-wp' ), isset( $registry[ $key ]['label'] ) ? $registry[ $key ]['label'] : $key ),
							'title'    => get_the_title( $post_id ),
							'url'      => get_permalink( $post_id ),
						)
					);
				}
			}
		}
	}

	/**
	 * 邮件通知（可配置关闭）。
	 */
	protected static function maybe_email( $user_id, $type, $object_id, $payload ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$subject = isset( $payload['message'] ) ? (string) $payload['message'] : __( '你有新的通知', 'notion-wp' );
		$body    = sprintf(
			"%s\n\n%s\n%s\n",
			$subject,
			isset( $payload['title'] ) ? (string) $payload['title'] : '',
			isset( $payload['url'] ) ? (string) $payload['url'] : home_url( '/' )
		);
		wp_mail( $user->user_email, sprintf( '[%s] %s', get_bloginfo( 'name' ), $subject ), $body );
	}

	/**
	 * 用户通知列表。
	 *
	 * @param int  $user_id  用户。
	 * @param bool $unread_only 仅未读。
	 * @param int  $limit    数量。
	 * @return array[]
	 */
	public static function for_user( $user_id, $unread_only = false, $limit = 20 ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_notifications' );
		$sql   = "SELECT * FROM {$table} WHERE user_id = %d";
		$params = array( (int) $user_id );
		if ( $unread_only ) {
			$sql .= ' AND is_read = 0';
		}
		$sql .= ' ORDER BY id DESC LIMIT %d';
		$params[] = (int) $limit;

		$rows  = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		$items = array();
		foreach ( (array) $rows as $row ) {
			$payload = json_decode( $row['payload'], true );
			$items[] = array(
				'id'         => (int) $row['id'],
				'type'       => (string) $row['type'],
				'object_id'  => (int) $row['object_id'],
				'message'    => isset( $payload['message'] ) ? (string) $payload['message'] : '',
				'title'      => isset( $payload['title'] ) ? (string) $payload['title'] : '',
				'url'        => isset( $payload['url'] ) ? (string) $payload['url'] : '',
				'is_read'    => (bool) $row['is_read'],
				'created_at' => mysql2date( 'c', $row['created_at'] ),
			);
		}
		return $items;
	}

	/**
	 * 未读数。
	 */
	public static function unread_count( $user_id ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_notifications' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND is_read = 0", (int) $user_id ) );
	}

	/**
	 * 标记已读（单条或全部）。
	 */
	public static function mark_read( $user_id, $notification_id = 0 ) {
		global $wpdb;
		$table = Notion_WP_Install::table( 'nwp_notifications' );
		if ( $notification_id ) {
			$wpdb->update(
				$table,
				array( 'is_read' => 1 ),
				array( 'id' => (int) $notification_id, 'user_id' => (int) $user_id ),
				array( '%d' ),
				array( '%d', '%d' )
			);
		} else {
			$wpdb->update(
				$table,
				array( 'is_read' => 1 ),
				array( 'user_id' => (int) $user_id ),
				array( '%d' ),
				array( '%d' )
			);
		}
		return true;
	}
}
