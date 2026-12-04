<?php
/**
 * 拼音引擎：汉字 → 无声调全拼 / 声母缩写（F-0600 边界的正式实现）。
 *
 * 数据来自 includes/data/pinyin-table.php（scripts/gen-pinyin.py 生成，
 * 覆盖 CJK 基本区 20902+ 字，含多音字备选）。
 *
 * 用途：
 * 1. 索引同步时为标题与文本属性写入拼音行（__py: / __pi: 前缀，仅参与
 *    全局 LIKE 搜索，不影响筛选与排序的精确键匹配）；
 * 2. 搜索时把输入里的汉字转换为全拼/缩写一并匹配 —— "xiangmu" / "xm"
 *    都能找到「项目」。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Pinyin {

	/**
	 * 拼音表（懒加载）。
	 *
	 * @var array<string, string>|null
	 */
	private static $table = null;

	/**
	 * 全拼缓存。
	 *
	 * @var array<string, string>
	 */
	private static $cache = array();

	/**
	 * 加载拼音表（一次）。
	 *
	 * @return array<string, string>
	 */
	protected static function table() {
		if ( null === self::$table ) {
			self::$table = array();
			$file = NOTION_WP_DIR . 'includes/data/pinyin-table.php';
			if ( is_readable( $file ) ) {
				$loaded = include $file;
				if ( is_array( $loaded ) ) {
					self::$table = $loaded;
				}
			}
			/**
			 * 追加/覆盖拼音映射（例如补充扩展区生僻字）。
			 *
			 * @param array<string, string> $table 字 => 'pinyin|pinyin2'。
			 */
			self::$table = apply_filters( 'nwp_pinyin_table', self::$table );
		}
		return self::$table;
	}

	/**
	 * 表是否可用（数据文件缺失时优雅降级为不转换）。
	 *
	 * @return bool
	 */
	public static function is_available() {
		return ! empty( self::table() );
	}

	/**
	 * 单字转拼音（主读音）。
	 *
	 * @param string $char 单个字符。
	 * @return string 空串表示无映射。
	 */
	public static function char( $char ) {
		$table = self::table();
		if ( ! isset( $table[ $char ] ) ) {
			return '';
		}
		$readings = explode( '|', $table[ $char ] );
		return $readings[0];
	}

	/**
	 * 字符串 → 无空格全拼（未知字符原样保留，非汉字直接拼入）。
	 *
	 * "项目计划" → "xiangmujihua"
	 *
	 * @param string $text 文本。
	 * @return string
	 */
	public static function full( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$cache_key = md5( $text );
		if ( isset( self::$cache[ $cache_key ] ) ) {
			return self::$cache[ $cache_key ];
		}

		$table = self::table();
		$out   = '';
		$len   = mb_strlen( $text, 'UTF-8' );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = mb_substr( $text, $i, 1, 'UTF-8' );
			if ( isset( $table[ $ch ] ) ) {
				$out .= explode( '|', $table[ $ch ] )[0];
			} else {
				$out .= strtolower( $ch );
			}
		}

		if ( count( self::$cache ) > 500 ) {
			self::$cache = array(); // 简单防膨胀。
		}
		self::$cache[ $cache_key ] = $out;

		return $out;
	}

	/**
	 * 字符串 → 声母缩写（每个汉字取拼音首字母，非汉字拼入小写原样）。
	 *
	 * "项目计划" → "xmjh"
	 *
	 * @param string $text 文本。
	 * @return string
	 */
	public static function initials( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$table = self::table();
		$out   = '';
		$len   = mb_strlen( $text, 'UTF-8' );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = mb_substr( $text, $i, 1, 'UTF-8' );
			if ( isset( $table[ $ch ] ) ) {
				$out .= substr( explode( '|', $table[ $ch ] )[0], 0, 1 );
			} else {
				$out .= strtolower( $ch );
			}
		}
		return $out;
	}

	/**
	 * 文本是否包含汉字。
	 *
	 * @param string $text 文本。
	 * @return bool
	 */
	public static function has_hanzi( $text ) {
		return (bool) preg_match( '/[\x{4E00}-\x{9FFF}]/u', (string) $text );
	}

	/**
	 * 生成一条索引行需要的拼音载荷：全拼 + 空格 + 缩写。
	 *
	 * 存成一行（value_text）让 LIKE 同时命中两种形态：
	 * "xiangmujihua xmjh"。全拼是无空格串，用户输入 "xiangmu" 用
	 * %like% 命中；缩写 "xmjh" 供 "xm"/"xmjh" 命中。
	 *
	 * @param string $text 文本。
	 * @return string 空串表示不需要索引。
	 */
	public static function index_payload( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text || ! self::has_hanzi( $text ) || ! self::is_available() ) {
			return '';
		}
		$full = self::full( $text );
		if ( '' === $full ) {
			return '';
		}
		return $full . ' ' . self::initials( $text );
	}

	/**
	 * 搜索词展开：把搜索词变成多个候选形式。
	 *
	 * - 纯 ASCII：原样返回（匹配原始文本与拼音行都靠它）。
	 * - 含汉字：原样（匹配原文） + 全拼 + 缩写（匹配拼音行）。
	 *
	 * @param string $term 搜索词。
	 * @return string[] 去重后的候选列表。
	 */
	public static function search_terms( $term ) {
		$term = trim( (string) $term );
		if ( '' === $term ) {
			return array();
		}
		$terms = array( $term );
		if ( self::has_hanzi( $term ) && self::is_available() ) {
			$full      = self::full( $term );
			$initials  = self::initials( $term );
			if ( '' !== $full ) {
				$terms[] = $full;
			}
			if ( '' !== $initials && $initials !== $full ) {
				$terms[] = $initials;
			}
		}
		return array_values( array_unique( $terms ) );
	}
}
