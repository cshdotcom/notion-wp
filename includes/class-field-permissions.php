<?php
/**
 * 字段级权限（附录 H23）。
 *
 * 属性可配置：
 * - read_roles  array|string  可读角色（空 = 所有人）。
 * - write_roles array|string  可写角色（空 = 所有人）。
 * - cap         string        兼容旧版：要求该 capability 才可读写。
 *
 * 规则：
 * 1. 管理员始终可读写。
 * 2. 无读权限的字段在 REST、列表、导出中直接消失（不显示 ***）。
 * 3. 无写权限的字段更新时被忽略并返回 ignored_fields。
 * 4. 敏感字段禁止出现在筛选与排序选项中，防止二分法猜值。
 * 5. 公式/汇总引用敏感字段时结果降级为 "—"，不能算出真值。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Field_Permissions {

	/**
	 * 属性是否对用户可读。
	 *
	 * @param array $prop    属性定义。
	 * @param int   $user_id 用户，0 = 当前。
	 * @return bool
	 */
	public static function can_read( $prop, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return ! self::is_restricted( $prop, 'read' );
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		if ( ! empty( $prop['cap'] ) && ! user_can( $user_id, $prop['cap'] ) ) {
			return false;
		}
		$roles = self::roles( $prop, 'read' );
		if ( empty( $roles ) ) {
			return true;
		}
		return self::user_in_roles( $user_id, $roles );
	}

	/**
	 * 属性是否对用户可写。
	 *
	 * @param array $prop    属性定义。
	 * @param int   $user_id 用户。
	 * @return bool
	 */
	public static function can_write( $prop, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		if ( ! empty( $prop['cap'] ) && ! user_can( $user_id, $prop['cap'] ) ) {
			return false;
		}
		$roles = self::roles( $prop, 'write' );
		if ( empty( $roles ) ) {
			return true;
		}
		return self::user_in_roles( $user_id, $roles );
	}

	/**
	 * 取属性的角色配置。
	 *
	 * @param array  $prop 属性。
	 * @param string $mode read|write。
	 * @return string[]
	 */
	public static function roles( $prop, $mode = 'read' ) {
		$key = 'read' === $mode ? 'read_roles' : 'write_roles';
		$raw = isset( $prop[ $key ] ) ? $prop[ $key ] : ( isset( $prop['settings'][ $key ] ) ? $prop['settings'][ $key ] : array() );
		if ( is_string( $raw ) ) {
			$raw = '' === $raw ? array() : preg_split( '/\s*,\s*/', $raw );
		}
		$raw = is_array( $raw ) ? $raw : array();
		return array_values( array_filter( array_map( 'sanitize_key', $raw ) ) );
	}

	/**
	 * 是否受限（配置了角色或 cap）。
	 *
	 * @param array  $prop 属性。
	 * @param string $mode read|write。
	 * @return bool
	 */
	public static function is_restricted( $prop, $mode = 'read' ) {
		return ! empty( $prop['cap'] ) || ! empty( self::roles( $prop, $mode ) );
	}

	/**
	 * 用户是否属于任一角色。
	 *
	 * @param int      $user_id 用户。
	 * @param string[] $roles   角色列表。
	 * @return bool
	 */
	public static function user_in_roles( $user_id, $roles ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$user_roles = (array) $user->roles;
		foreach ( (array) $roles as $role ) {
			if ( 'all' === $role || in_array( $role, $user_roles, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 裁剪注册表（不可读属性直接移除）。
	 *
	 * @param array $registry 注册表。
	 * @param int   $user_id  用户。
	 * @return array
	 */
	public static function prune_registry( $registry, $user_id = 0 ) {
		$out = array();
		foreach ( (array) $registry as $key => $prop ) {
			if ( self::can_read( $prop, $user_id ) ) {
				$out[ $key ] = $prop;
			}
		}
		return $out;
	}

	/**
	 * 裁剪单行属性。
	 *
	 * @param array $entry    序列化行。
	 * @param array $registry 注册表。
	 * @param int   $user_id  用户。
	 * @return array
	 */
	public static function prune_entry( $entry, $registry, $user_id = 0 ) {
		if ( empty( $entry['properties'] ) || ! is_array( $entry['properties'] ) ) {
			return $entry;
		}
		foreach ( array_keys( $entry['properties'] ) as $key ) {
			if ( isset( $registry[ $key ] ) && ! self::can_read( $registry[ $key ], $user_id ) ) {
				unset( $entry['properties'][ $key ] );
			}
		}
		return $entry;
	}

	/**
	 * 裁剪多行。
	 *
	 * @param array $rows     行列表。
	 * @param array $registry 注册表。
	 * @param int   $user_id  用户。
	 * @return array
	 */
	public static function prune_rows( $rows, $registry, $user_id = 0 ) {
		return array_map(
			static function ( $row ) use ( $registry, $user_id ) {
				return self::prune_entry( $row, $registry, $user_id );
			},
			(array) $rows
		);
	}

	/**
	 * 导出前裁剪（H27 第 3 条：导出必须重新按权限生成）。
	 *
	 * @param array $rows     行。
	 * @param array $registry 注册表。
	 * @param int   $user_id  用户。
	 * @param array $headers  表头（引用，同步移除敏感列）。
	 * @return array
	 */
	public static function prune_export( $rows, $registry, $user_id = 0, &$headers = array() ) {
		$allowed = array();
		foreach ( (array) $registry as $key => $prop ) {
			if ( self::can_read( $prop, $user_id ) ) {
				$allowed[ $key ] = true;
			}
		}
		if ( is_array( $headers ) ) {
			foreach ( array_keys( $headers ) as $key ) {
				$header_key = is_array( $headers[ $key ] ) && isset( $headers[ $key ]['key'] ) ? $headers[ $key ]['key'] : $key;
				if ( ! isset( $allowed[ $header_key ] ) && ! in_array( $header_key, array( 'title', 'id', 'status', 'created_at', 'updated_at' ), true ) ) {
					unset( $headers[ $key ] );
				}
			}
		}
		return self::prune_rows( $rows, $registry, $user_id );
	}

	/**
	 * 过滤写入字段，返回被忽略的字段列表。
	 *
	 * @param array $input    传入属性。
	 * @param array $registry 注册表。
	 * @param int   $user_id  用户。
	 * @param array $ignored  输出：被忽略字段。
	 * @return array 允许写入的属性。
	 */
	public static function filter_write( $input, $registry, $user_id = 0, &$ignored = array() ) {
		$allowed = array();
		$ignored = array();
		foreach ( (array) $input as $key => $value ) {
			if ( ! isset( $registry[ $key ] ) ) {
				continue;
			}
			if ( self::can_write( $registry[ $key ], $user_id ) ) {
				$allowed[ $key ] = $value;
			} else {
				$ignored[] = $key;
			}
		}
		return $allowed;
	}

	/**
	 * 敏感字段是否可筛选/排序。
	 *
	 * @param array $prop    属性。
	 * @param int   $user_id 用户。
	 * @return bool
	 */
	public static function can_filter( $prop, $user_id = 0 ) {
		return self::can_read( $prop, $user_id ) && ! self::is_restricted( $prop, 'read' );
	}

	/**
	 * 从视图配置中移除无权的筛选/排序键。
	 *
	 * @param array $config   视图配置。
	 * @param array $registry 注册表。
	 * @param int   $user_id  用户。
	 * @return array
	 */
	public static function guard_view_config( $config, $registry, $user_id = 0 ) {
		if ( ! empty( $config['filters'] ) && is_array( $config['filters'] ) ) {
			$config['filters'] = self::guard_filter_tree( $config['filters'], $registry, $user_id );
		}
		if ( ! empty( $config['sorts'] ) && is_array( $config['sorts'] ) ) {
			$config['sorts'] = array_values(
				array_filter(
					$config['sorts'],
					static function ( $sort ) use ( $registry, $user_id ) {
						$key = isset( $sort['key'] ) ? $sort['key'] : '';
						return '' === $key || ! isset( $registry[ $key ] ) || self::can_filter( $registry[ $key ], $user_id );
					}
				)
			);
		}
		return $config;
	}

	/**
	 * 递归保护筛选树。
	 *
	 * @param array $tree     筛选树。
	 * @param array $registry 注册表。
	 * @param int   $user_id  用户。
	 * @return array
	 */
	public static function guard_filter_tree( $tree, $registry, $user_id ) {
		if ( empty( $tree['conditions'] ) || ! is_array( $tree['conditions'] ) ) {
			return $tree;
		}
		$out = array();
		foreach ( $tree['conditions'] as $condition ) {
			if ( isset( $condition['conditions'] ) ) {
				$nested = self::guard_filter_tree( $condition, $registry, $user_id );
				if ( ! empty( $nested['conditions'] ) ) {
					$out[] = $nested;
				}
				continue;
			}
			$key = isset( $condition['key'] ) ? $condition['key'] : '';
			if ( '' === $key || ! isset( $registry[ $key ] ) || self::can_filter( $registry[ $key ], $user_id ) ) {
				$out[] = $condition;
			}
		}
		$tree['conditions'] = $out;
		return $tree;
	}

	/**
	 * 公式/汇总引用了敏感字段时，结果降级。
	 *
	 * @param string $expression 公式表达式。
	 * @param array  $registry   注册表。
	 * @param int    $user_id    用户。
	 * @return bool 是否应降级。
	 */
	public static function formula_should_mask( $expression, $registry, $user_id = 0 ) {
		if ( ! preg_match_all( '/prop\(\s*["\']([^"\']+)["\']\s*\)/', (string) $expression, $matches ) ) {
			return false;
		}
		foreach ( $matches[1] as $label_or_key ) {
			foreach ( (array) $registry as $key => $prop ) {
				if ( ( $key === $label_or_key || ( isset( $prop['label'] ) && $prop['label'] === $label_or_key ) ) && ! self::can_read( $prop, $user_id ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * 掩码值（H29：用 — 而不是 ***）。
	 *
	 * @return string
	 */
	public static function mask() {
		return '—';
	}
}
