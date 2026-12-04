<?php
/**
 * 白板区块渲染：JSON 数据 → SVG（与编辑器同一几何，F-0916 白板的落地版）。
 *
 * 数据结构（assets/js/blocks.js 序列化）：
 * { "elements": [
 *     { "type": "note|rect|ellipse|text|path|arrow",
 *       "x","y","w","h","color","text",
 *       "points": [[x,y],...]（path 手绘）,
 *       "from": {"id":n,"side":"left|right|top|bottom"},
 *       "to":   {"id":n,"side":"..."}（arrow 连接） } ] }
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

/* H6：服务端输出块评论锚点（data-nwp-block / data-nwp-comments）。 */
( function () {
        $__nwp_block_id   = isset( $attributes['nwpBlockId'] ) ? (string) $attributes['nwpBlockId'] : '';
        $__nwp_comments   = ! isset( $attributes['nwpCommentsEnabled'] ) || $attributes['nwpCommentsEnabled'];
        if ( '' === $__nwp_block_id && isset( $attributes['anchor'] ) ) {
                $__nwp_block_id = (string) $attributes['anchor'];
        }
        if ( '' !== $__nwp_block_id && ! defined( 'NWP_BLOCK_RENDERING_NESTED' ) ) {
                ob_start();
        }
} )();

$attributes = isset( $attributes ) ? $attributes : array();

$raw_data = isset( $attributes['data'] ) ? (string) $attributes['data'] : '';
$width    = isset( $attributes['width'] ) ? max( 320, min( 4000, (int) $attributes['width'] ) ) : 1200;
$height   = isset( $attributes['height'] ) ? max( 240, min( 4000, (int) $attributes['height'] ) ) : 720;
$background = isset( $attributes['background'] ) ? (string) $attributes['background'] : 'grid';

$board = json_decode( $raw_data, true );
if ( ! is_array( $board ) || empty( $board['elements'] ) || ! is_array( $board['elements'] ) ) {
	// 空白板：编辑态显示占位，前台静默（不给访客空框）。
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		printf( '<div class="nwp-block-placeholder">%s</div>', esc_html__( '空白板：在编辑器里添加便签、图形或手绘。', 'notion-wp' ) );
	}
	return;
}

$elements = $board['elements'];

// 颜色板（与编辑器一致）。
$palette = array(
	'yellow' => '#fef3c7',
	'blue'   => '#dbeafe',
	'green'  => '#dcfce7',
	'pink'   => '#fce7f3',
	'purple' => '#ede9fe',
	'gray'   => '#f3f4f6',
);

/**
 * 元素锚点坐标（箭头端点）。
 *
 * @param array $element 元素。
 * @param string $side   left|right|top|bottom。
 * @return array{x: float, y: float}
 */
$anchor = static function ( $element, $side ) {
	$x = (float) $element['x'];
	$y = (float) $element['y'];
	$w = isset( $element['w'] ) ? (float) $element['w'] : 0.0;
	$h = isset( $element['h'] ) ? (float) $element['h'] : 0.0;
	switch ( $side ) {
		case 'right':
			return array( 'x' => $x + $w, 'y' => $y + $h / 2 );
		case 'top':
			return array( 'x' => $x + $w / 2, 'y' => $y );
		case 'bottom':
			return array( 'x' => $x + $w / 2, 'y' => $y + $h );
		default:
			return array( 'x' => $x, 'y' => $y + $h / 2 );
	}
};

$bg = '';
if ( 'grid' === $background ) {
	$bg = '<rect width="100%" height="100%" fill="#fafafa"/><path d="" fill="none"/>';
	// 网格用 pattern。
	$bg = sprintf(
		'<defs><pattern id="nwpwb-%s" width="24" height="24" patternUnits="userSpaceOnUse"><rect width="24" height="24" fill="#fbfbfc"/><circle cx="1" cy="1" r="1" fill="#e5e7eb"/></pattern></defs><rect width="100%%" height="100%%" fill="url(#nwpwb-%s)"/>',
		esc_attr( uniqid() ),
		esc_attr( uniqid() )
	);
	// uniqid 两次不同会导致 fill 对不上 —— 修正：同一 id。
	$id = 'nwpwb-' . substr( md5( (string) wp_json_encode( $elements ) ), 0, 8 );
	$bg = sprintf(
		'<defs><pattern id="%1$s" width="24" height="24" patternUnits="userSpaceOnUse"><rect width="24" height="24" fill="#fbfbfc"/><circle cx="1" cy="1" r="1" fill="#e5e7eb"/></pattern></defs><rect width="100%%" height="100%%" fill="url(#%1$s)"/>',
		esc_attr( $id )
	);
} elseif ( 'dots' === $background ) {
	$id = 'nwpwb-' . substr( md5( (string) wp_json_encode( $elements ) ), 0, 8 );
	$bg = sprintf(
		'<defs><pattern id="%1$s" width="18" height="18" patternUnits="userSpaceOnUse"><circle cx="1.5" cy="1.5" r="1.2" fill="#e5e7eb"/></pattern></defs><rect width="100%%" height="100%%" fill="url(#%1$s)"/>',
		esc_attr( $id )
	);
}

$body = '';

foreach ( $elements as $index => $el ) {
	if ( ! is_array( $el ) ) {
		continue;
	}
	$type  = isset( $el['type'] ) ? (string) $el['type'] : '';
	$color = isset( $el['color'] ) && isset( $palette[ $el['color'] ] ) ? $palette[ $el['color'] ] : '#f3f4f6';
	$x     = isset( $el['x'] ) ? (float) $el['x'] : 0.0;
	$y     = isset( $el['y'] ) ? (float) $el['y'] : 0.0;
	$w     = isset( $el['w'] ) ? (float) $el['w'] : 0.0;
	$h     = isset( $el['h'] ) ? (float) $el['h'] : 0.0;
	$text  = isset( $el['text'] ) ? (string) $el['text'] : '';

	switch ( $type ) {
		case 'note':
			$body .= sprintf(
				'<g class="nwpwb-el nwpwb-note"><rect x="%.1F" y="%.1F" width="%.1F" height="%.1F" rx="3" fill="%s" stroke="#d1d5db" stroke-width="1"/>%s</g>',
				$x, $y, $w, $h, $color,
				'' !== $text
					? sprintf(
						'<foreignObject x="%.1F" y="%.1F" width="%.1F" height="%.1F"><div xmlns="http://www.w3.org/1999/xhtml" class="nwpwb-note-text">%s</div></foreignObject>',
						$x + 8, $y + 8, max( 0, $w - 16 ), max( 0, $h - 16 ),
						esc_html( $text )
					)
					: ''
			);
			break;

		case 'rect':
			$body .= sprintf(
				'<g class="nwpwb-el"><rect x="%.1F" y="%.1F" width="%.1F" height="%.1F" rx="4" fill="%s" fill-opacity="0.75" stroke="%s" stroke-width="1.5"/>%s</g>',
				$x, $y, $w, $h, $color, '#9ca3af',
				'' !== $text
					? sprintf( '<text x="%.1F" y="%.1F" class="nwpwb-text" text-anchor="middle">%s</text>', $x + $w / 2, $y + $h / 2 + 5, esc_html( $text ) )
					: ''
			);
			break;

		case 'ellipse':
			$body .= sprintf(
				'<g class="nwpwb-el"><ellipse cx="%.1F" cy="%.1F" rx="%.1F" ry="%.1F" fill="%s" fill-opacity="0.75" stroke="%s" stroke-width="1.5"/>%s</g>',
				$x + $w / 2, $y + $h / 2, $w / 2, $h / 2, $color, '#9ca3af',
				'' !== $text
					? sprintf( '<text x="%.1F" y="%.1F" class="nwpwb-text" text-anchor="middle">%s</text>', $x + $w / 2, $y + $h / 2 + 5, esc_html( $text ) )
					: ''
			);
			break;

		case 'text':
			$body .= sprintf(
				'<g class="nwpwb-el"><text x="%.1F" y="%.1F" class="nwpwb-text nwpwb-text-free">%s</text></g>',
				$x, $y + 18, esc_html( $text )
			);
			break;

		case 'path':
			$d = '';
			foreach ( (array) ( isset( $el['points'] ) ? $el['points'] : array() ) as $point ) {
				$point = (array) $point;
				$d .= ( '' === $d ? 'M' : 'L' ) . round( (float) $point[0], 1 ) . ' ' . round( (float) $point[1], 1 ) . ' ';
			}
			$stroke = isset( $el['stroke'] ) ? (string) $el['stroke'] : '#374151';
			$body .= sprintf(
				'<g class="nwpwb-el"><path d="%s" fill="none" stroke="%s" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></g>',
				esc_attr( trim( $d ) ),
				esc_attr( $stroke )
			);
			break;

		case 'arrow':
			$from = isset( $el['from'] ) && is_array( $el['from'] ) ? $el['from'] : null;
			$to   = isset( $el['to'] ) && is_array( $el['to'] ) ? $el['to'] : null;
			if ( ! $from || ! $to ) {
				break;
			}
			$from_el = isset( $elements[ (int) $from['id'] ] ) && is_array( $elements[ (int) $from['id'] ] ) ? $elements[ (int) $from['id'] ] : null;
			$to_el   = isset( $elements[ (int) $to['id'] ] ) && is_array( $elements[ (int) $to['id'] ] ) ? $elements[ (int) $to['id'] ] : null;
			if ( ! $from_el || ! $to_el ) {
				break;
			}
			$a = $anchor( $from_el, isset( $from['side'] ) ? $from['side'] : 'right' );
			$b = $anchor( $to_el, isset( $to['side'] ) ? $to['side'] : 'left' );

			// 直角折线：出边横向 → 纵向 → 入边横向。
			$mx = $a['x'] + ( $b['x'] > $a['x'] ? 24 : -24 );
			$d  = sprintf( 'M%.1F %.1F L%.1F %.1F L%.1F %.1F L%.1F %.1F', $a['x'], $a['y'], $mx, $a['y'], $mx, $b['y'], $b['x'], $b['y'] );

			$in_v = 'left' === $to['side'] || 'right' === $to['side'];
			$head = $in_v
				? sprintf( 'M%.1F %.1F l-8 -5 l0 10 z', $b['x'], $b['y'], $b['x'] > $a['x'] ? -1 : 1 )
				: sprintf( 'M%.1F %.1F l-5 -8 l10 0 z', $b['x'], $b['y'] );
			if ( $b['x'] < $a['x'] && $in_v ) {
				$head = sprintf( 'M%.1F %.1F l8 -5 l0 10 z', $b['x'], $b['y'] );
			}

			$body .= sprintf(
				'<g class="nwpwb-el nwpwb-arrow"><path d="%s" fill="none" stroke="#6b7280" stroke-width="2"/><path d="%s" fill="#6b7280"/></g>',
				esc_attr( $d ),
				esc_attr( $head )
			);
			break;
	}
}

printf(
	'<figure class="nwp-whiteboard bg-%1$s"%2$s data-nwp-whiteboard-post="%8$d"><svg viewBox="0 0 %3$d %4$d" width="100%%" role="img" aria-label="%5$s" preserveAspectRatio="xMidYMid meet">%6$s%7$s</svg><figcaption class="screen-reader-text">%5$s</figcaption></figure>',
	esc_attr( $background ),
	'',
	(int) $width,
	(int) $height,
	esc_attr__( '白板示意图（便签与图形）', 'notion-wp' ),
	$bg, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内部已转义。
	$body, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内部已转义。
	(int) get_the_ID()
);
