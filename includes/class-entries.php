<?php
/**
 * 行（Entry）CRUD 服务：REST / 导入 / 向导共用的同一套逻辑（§16.2 不重复）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Entries {

	/**
	 * 创建一行。
	 *
	 * @param array $args {
	 *     @type string $post_type   类型。
	 *     @type string $title       标题（必填）。
	 *     @type string $content     正文（wp_kses_post 清洗）。
	 *     @type string $status      草稿/发布/待审/私密。
	 *     @type int    $author      作者。
	 *     @type array  $properties  属性值 {key: value}。
	 *     @type int    $parent      父级。
	 *     @type int    $menu_order  顺序。
	 * }
	 * @return array|WP_Error 行数据。
	 */
	public static function create( $args ) {
		$post_type = isset( $args['post_type'] ) ? (string) $args['post_type'] : '';
		$title     = isset( $args['title'] ) ? trim( (string) $args['title'] ) : '';
		$author    = isset( $args['author'] ) ? (int) $args['author'] : get_current_user_id();

		if ( '' === $title ) {
			return new WP_Error( 'nwp_title_required', __( '标题不能为空。请填写标题后重试。', 'notion-wp' ), array( 'status' => 422, 'field' => 'title' ) );
		}
		if ( ! $post_type || ! post_type_exists( $post_type ) ) {
			return new WP_Error( 'nwp_bad_request', __( '内容类型不存在。', 'notion-wp' ), array( 'status' => 400 ) );
		}

		// 重复标题：允许创建（自动加后缀），但明确告知（文档 §11.5 / C8）。
		$duplicate_notice = '';
		$existing = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'any',
				'title'          => $title,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			$duplicate_notice = __( '已存在同名内容，别名将自动添加后缀。', 'notion-wp' );
		}

		$status = isset( $args['status'] ) ? (string) $args['status'] : 'draft';
		if ( ! in_array( $status, array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) {
			$status = 'draft';
		}

		$postarr = array(
			'post_type'    => $post_type,
			'post_title'   => $title,
			'post_status'  => $status,
			'post_author'  => $author,
			'menu_order'   => isset( $args['menu_order'] ) ? (int) $args['menu_order'] : 0,
		);
		if ( isset( $args['content'] ) ) {
			$postarr['post_content'] = wp_kses_post( (string) $args['content'] ); // 不允许未过滤 HTML（§8.3）。
		}
		if ( isset( $args['parent'] ) ) {
			$postarr['post_parent'] = (int) $args['parent'];
		}
		if ( isset( $args['date'] ) ) {
			$postarr['post_date'] = (string) $args['date']; // 导入保留原始时间（F-0513）。
			$postarr['post_date_gmt'] = get_gmt_from_date( (string) $args['date'] );
		}

		$post_id = wp_insert_post( $postarr, true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// 属性写入。
		if ( ! empty( $args['properties'] ) && is_array( $args['properties'] ) ) {
			$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
			if ( $database_id ) {
				$registry = Notion_WP_Properties::registry( $database_id );
				foreach ( $args['properties'] as $key => $value ) {
					if ( isset( $registry[ $key ] ) ) {
						Notion_WP_Properties::update_value( $post_id, $registry[ $key ], $value );
					}
					// 未知属性键忽略并记录日志，不报错（§8.3）。
				}
			}
		}

		update_post_meta( $post_id, '_nwp_last_editor', $author );

		self::after_write( $post_id, 'create' );

		$result = self::serialize( $post_id );
		if ( $duplicate_notice ) {
			$result['notice'] = $duplicate_notice;
		}
		return $result;
	}

	/**
	 * 更新一行（部分更新：只改传入字段，null 清空，F-0865）。
	 *
	 * @param int   $post_id 行。
	 * @param array $args    title/content/status/properties/menu_order。
	 * @return array|WP_Error
	 */
	public static function update( $post_id, $args ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}

		$postarr = array( 'ID' => (int) $post_id );

		if ( array_key_exists( 'title', $args ) ) {
			$title = trim( (string) $args['title'] );
			if ( '' === $title ) {
				return new WP_Error( 'nwp_title_required', __( '标题不能为空。请填写标题后重试。', 'notion-wp' ), array( 'status' => 422, 'field' => 'title' ) );
			}
			$postarr['post_title'] = $title;
		}
		if ( array_key_exists( 'content', $args ) ) {
			$postarr['post_content'] = wp_kses_post( (string) $args['content'] );
		}
		if ( isset( $args['status'] ) && in_array( $args['status'], array( 'draft', 'pending', 'publish', 'private', 'future', 'trash', 'nwp_archived' ), true ) ) {
			$postarr['post_status'] = (string) $args['status'];
		}
		if ( isset( $args['menu_order'] ) ) {
			$postarr['menu_order'] = (int) $args['menu_order'];
		}
		if ( isset( $args['parent'] ) ) {
			$postarr['post_parent'] = (int) $args['parent'];
		}

		$updated = wp_update_post( $postarr, true );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		update_post_meta( $post_id, '_nwp_last_editor', get_current_user_id() );

		// 属性更新（H23：无写权限的字段被忽略并回传 ignored_fields）。
		$ignored = array();
		if ( isset( $args['properties'] ) && is_array( $args['properties'] ) ) {
			$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post->post_type );
			if ( $database_id ) {
				$registry = Notion_WP_Properties::registry( $database_id );
				$allowed  = Notion_WP_Field_Permissions::filter_write( $args['properties'], $registry, get_current_user_id(), $ignored );
				foreach ( $allowed as $key => $value ) {
					$result = Notion_WP_Properties::update_value( $post_id, $registry[ $key ], $value );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
				}
			}
		}

		self::after_write( $post_id, 'update' );

		$result = self::serialize( $post_id );
		if ( ! empty( $ignored ) ) {
			$result['ignored_fields'] = $ignored;
		}
		return $result;
	}

	/**
	 * 删除（默认回收站，force 永久，F-0866）。
	 */
	public static function delete( $post_id, $force = false ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'nwp_not_found', __( '内容不存在。', 'notion-wp' ), array( 'status' => 404 ) );
		}
		$result = $force ? wp_delete_post( $post_id, true ) : wp_trash_post( $post_id );
		if ( ! $result ) {
			return new WP_Error( 'nwp_server_error', __( '删除失败，请重试。', 'notion-wp' ), array( 'status' => 500 ) );
		}
		/**
		 * 行删除后触发（缓存插件监听，F-0960）。
		 *
		 * @param int  $post_id 行。
		 * @param bool $force   是否永久。
		 */
		do_action( 'nwp_entry_deleted', (int) $post_id, $force );
		return true;
	}

	/**
	 * 写入后统一处理：唯一 ID 分配、公式/汇总计算、索引同步、缓存失效、Webhook。
	 *
	 * @param int    $post_id 行。
	 * @param string $action  create|update。
	 */
	public static function after_write( $post_id, $action = 'update' ) {
		// H28：每次成功写入递增版本号（乐观锁）。
		update_post_meta( (int) $post_id, '_nwp_version', (int) get_post_meta( (int) $post_id, '_nwp_version', true ) + 1 );
		$post_type   = get_post_type( $post_id );
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
		if ( ! $database_id ) {
			return;
		}
		$registry = Notion_WP_Properties::registry( $database_id );

		// 唯一 ID 分配（创建时，F-0517）。
		if ( 'create' === $action ) {
			foreach ( $registry as $prop ) {
				if ( 'unique_id' === $prop['type'] && '' === get_post_meta( $post_id, $prop['key'], true ) ) {
					Notion_WP_Properties::allocate_unique_id( $post_id, $prop );
				}
			}
		}

		// 公式 + 汇总：先公式后汇总（汇总可能引用公式结果）。
		foreach ( $registry as $prop ) {
			if ( 'formula' === $prop['type'] && ! empty( $prop['settings']['expression'] ) ) {
				$value = Notion_WP_Formula::evaluate_row( $prop['settings']['expression'], $post_id, $registry );
				update_post_meta( $post_id, '_nwp_computed_' . $prop['key'], wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) );
			}
		}
		foreach ( $registry as $prop ) {
			if ( 'rollup' === $prop['type'] ) {
				$value = Notion_WP_Rollup::compute( $post_id, $prop, $registry );
				update_post_meta( $post_id, '_nwp_computed_' . $prop['key'], wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) );
			}
		}

		// 关联对方的公式/汇总失效（依赖变更要失效缓存，F-0666）。
		$reverse = Notion_WP_Relations::get_reverse( $post_id, '', 50 );
		foreach ( $reverse as $edge ) {
			$from_type = get_post_type( $edge['from_id'] );
			$from_db   = Notion_WP_Post_Types::database_id_for_post_type( $from_type );
			if ( $from_db ) {
				$from_registry = Notion_WP_Properties::registry( $from_db );
				foreach ( $from_registry as $prop ) {
					if ( 'rollup' === $prop['type'] ) {
						$value = Notion_WP_Rollup::compute( $edge['from_id'], $prop, $from_registry );
						update_post_meta( $edge['from_id'], '_nwp_computed_' . $prop['key'], wp_json_encode( $value, JSON_UNESCAPED_UNICODE ) );
					}
				}
			}
		}

		// 索引同步。
		Notion_WP_Index_Table::sync_post( $post_id, $registry );

		// 反向链接解析（保存时，不在渲染时写库，F1.2 边界）。
		Notion_WP_Backlinks::parse_and_store( $post_id );

		// 缓存失效（按对象，不清整站，§10.2）。
		self::flush_cache( $post_id );

		// 通知（指派等）。
		Notion_WP_Notifications::maybe_notify_on_save( $post_id, $registry, $action );

		/**
		 * 行写入完成（缓存插件 / Webhook 监听，F-0960）。
		 *
		 * @param int    $post_id 行。
		 * @param string $action  动作。
		 */
		do_action( 'nwp_entry_updated', (int) $post_id, $action );
	}

	/**
	 * 缓存失效。
	 */
	public static function flush_cache( $post_id ) {
		wp_cache_delete( 'nwp_ids_' . md5( get_post_type( $post_id ) . '|publish' ), 'notion-wp' );
		wp_cache_delete( 'nwp_registry_' . Notion_WP_Post_Types::database_id_for_post_type( get_post_type( $post_id ) ), 'notion-wp' );
	}

	/**
	 * 序列化一行（REST 响应 / 前端渲染数据）。
	 *
	 * @param int  $post_id  行。
	 * @param bool $for_edit 是否面向编辑器（含全部属性原始值）。
	 * @return array
	 */
	public static function serialize( $post_id, $for_edit = false ) {
		$post       = get_post( $post_id );
		$post_type  = $post->post_type;
		$database_id = Notion_WP_Post_Types::database_id_for_post_type( $post_type );
		$registry   = $database_id ? Notion_WP_Properties::registry( $database_id ) : array();
		$registry   = Notion_WP_Permissions::filter_registry_for_user( $registry ); // 字段级权限裁剪（§9.4）。

		$data = array(
			'id'         => (int) $post_id,
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'author'     => (int) $post->post_author,
			'created_at' => mysql2date( 'c', $post->post_date ),
			'modified_at' => mysql2date( 'c', $post->post_modified ),
			'permalink'  => get_permalink( $post ),
			'edit_link'  => current_user_can( 'edit_post', $post_id ) ? get_edit_post_link( $post_id, 'raw' ) : '',
			'canEdit'    => current_user_can( 'edit_post', $post_id ), // 服务端逐条计算（§8.2）。
			'icon'       => get_post_meta( $post_id, '_nwp_icon', true ) ?: '',
			'cover'      => get_the_post_thumbnail_url( $post_id, 'medium' ) ?: '',
			'excerpt'    => get_the_excerpt( $post ),
			'properties' => array(),
		);

		foreach ( $registry as $key => $prop ) {
			if ( 'title' === $key ) {
				continue;
			}
			$value = Notion_WP_Properties::get_value( $post_id, $prop );
			if ( $for_edit ) {
				$data['properties'][ $key ] = $value;
			} else {
				$data['properties'][ $key ] = array(
					'raw'     => $value,
					'display' => Notion_WP_Properties::render_value( $value, $prop ),
					'type'    => $prop['type'],
					'label'   => $prop['label'],
				);
			}
		}

		return $data;
	}
}
