<?php
/**
 * 公式引擎：词法解析 → 递归下降语法树 → 求值（文档 §K F-0601~F-0650）。
 *
 * 覆盖 95% 真实需求：prop() 取值、算术/比较/逻辑、三元、if/ifs、字符串、
 * 数字、日期、列表函数；带类型区分、除零保护、环检测、长度与递归限制。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Formula {

        const MAX_LENGTH   = 2000; // 表达式最大长度。
        const MAX_DEPTH    = 64;   // 递归深度上限（防栈溢出）。
        const MAX_STEPS    = 20000; // 求值步数上限（防拖垮站点，F-0296）。

        /**
         * 挂载钩子。
         */
        public function register() {
        }

        /**
         * 表达式 → Token 流。
         *
         * @param string $expr 表达式。
         * @return array|WP_Error
         */
        public static function tokenize( $expr ) {
                $expr   = (string) $expr;
                $length = strlen( $expr );
                $tokens = array();
                $i      = 0;

                while ( $i < $length ) {
                        $char = $expr[ $i ];

                        // 空白。
                        if ( ctype_space( $char ) ) {
                                ++$i;
                                continue;
                        }

                        // 数字（含小数）。
                        if ( ctype_digit( $char ) || ( '.' === $char && $i + 1 < $length && ctype_digit( $expr[ $i + 1 ] ) ) ) {
                                $start = $i;
                                while ( $i < $length && ( ctype_digit( $expr[ $i ] ) || '.' === $expr[ $i ] ) ) {
                                        ++$i;
                                }
                                $number = substr( $expr, $start, $i - $start );
                                if ( substr_count( $number, '.' ) > 1 ) {
                                        return new WP_Error( 'nwp_formula_syntax', sprintf( /* translators: %s: 数字 */ __( '数字“%s”格式错误。', 'notion-wp' ), $number ) );
                                }
                                $tokens[] = array( 'type' => 'number', 'value' => (float) $number );
                                continue;
                        }

                        // 字符串（单双引号）。
                        if ( "'" === $char || '"' === $char ) {
                                $quote = $char;
                                $start = $i + 1;
                                $value = '';
                                ++$i;
                                while ( $i < $length && $expr[ $i ] !== $quote ) {
                                        if ( '\\' === $expr[ $i ] && $i + 1 < $length ) {
                                                $next = $expr[ $i + 1 ];
                                                if ( 'n' === $next ) {
                                                        $value .= "\n";
                                                } elseif ( 't' === $next ) {
                                                        $value .= "\t";
                                                } else {
                                                        $value .= $next;
                                                }
                                                $i += 2;
                                                continue;
                                        }
                                        $value .= $expr[ $i ];
                                        ++$i;
                                }
                                if ( $i >= $length ) {
                                        return new WP_Error( 'nwp_formula_syntax', __( '字符串缺少结束引号。', 'notion-wp' ) );
                                }
                                ++$i; // 跳过结束引号。
                                $tokens[] = array( 'type' => 'string', 'value' => $value );
                                continue;
                        }

                        // 标识符 / true / false。
                        if ( preg_match( '/[A-Za-z_\x{4e00}-\x{9fa5}]/u', $char ) ) {
                                $start = $i;
                                while ( $i < $length && preg_match( '/[A-Za-z0-9_\x{4e00}-\x{9fa5}]/u', $expr[ $i ] ) ) {
                                        ++$i;
                                }
                                $word = substr( $expr, $start, $i - $start );
                                if ( 'true' === strtolower( $word ) ) {
                                        $tokens[] = array( 'type' => 'bool', 'value' => true );
                                } elseif ( 'false' === strtolower( $word ) ) {
                                        $tokens[] = array( 'type' => 'bool', 'value' => false );
                                } else {
                                        $tokens[] = array( 'type' => 'ident', 'value' => $word );
                                }
                                continue;
                        }

                        // 三元。
                        if ( '?' === $char || ':' === $char ) {
                                $tokens[] = array( 'type' => 'op', 'value' => $char );
                                ++$i;
                                continue;
                        }

                        // 双字符运算符。
                        $two = substr( $expr, $i, 2 );
                        if ( in_array( $two, array( '==', '!=', '>=', '<=', '&&', '||' ), true ) ) {
                                $tokens[] = array( 'type' => 'op', 'value' => $two );
                                $i += 2;
                                continue;
                        }

                        // 单字符运算符。
                        if ( in_array( $char, array( '+', '-', '*', '/', '%', '>', '<', '!', '(', ')', ',' ), true ) ) {
                                $tokens[] = array( 'type' => 'op', 'value' => $char );
                                ++$i;
                                continue;
                        }

                        return new WP_Error( 'nwp_formula_syntax', sprintf( /* translators: %s: 字符 */ __( '无法识别的字符“%s”。', 'notion-wp' ), $char ) );
                }

                return $tokens;
        }

        /**
         * 解析为 AST。
         *
         * 优先级：三元 < || < && < 比较 < 加减 < 乘除模 < 一元 < 原子。
         *
         * @param string $expr 表达式。
         * @return array|WP_Error
         */
        public static function parse( $expr ) {
                if ( strlen( (string) $expr ) > self::MAX_LENGTH ) {
                        return new WP_Error( 'nwp_formula_syntax', sprintf( /* translators: %d: 最大长度 */ __( '公式最长 %d 个字符。', 'notion-wp' ), self::MAX_LENGTH ) );
                }
                $tokens = self::tokenize( $expr );
                if ( is_wp_error( $tokens ) ) {
                        return $tokens;
                }

                $pos    = 0;
                $parsed = self::parse_ternary( $tokens, $pos );
                if ( is_wp_error( $parsed ) ) {
                        return $parsed;
                }
                if ( $pos < count( $tokens ) ) {
                        return new WP_Error( 'nwp_formula_syntax', __( '公式存在多余的字符。', 'notion-wp' ) );
                }
                return $parsed;
        }

        protected static function peek( $tokens, $pos, $offset = 0 ) {
                $index = $pos + $offset;
                return isset( $tokens[ $index ] ) ? $tokens[ $index ] : null;
        }

        protected static function match_op( $tokens, &$pos, $ops ) {
                $token = self::peek( $tokens, $pos );
                if ( $token && 'op' === $token['type'] && in_array( $token['value'], $ops, true ) ) {
                        ++$pos;
                        return $token['value'];
                }
                return null;
        }

        protected static function parse_ternary( $tokens, &$pos, $depth = 0 ) {
                if ( $depth > self::MAX_DEPTH ) {
                        return new WP_Error( 'nwp_formula_syntax', __( '公式嵌套过深。', 'notion-wp' ) );
                }
                $cond = self::parse_or( $tokens, $pos, $depth );
                if ( is_wp_error( $cond ) ) {
                        return $cond;
                }
                if ( self::match_op( $tokens, $pos, array( '?' ) ) ) {
                        $then = self::parse_ternary( $tokens, $pos, $depth + 1 );
                        if ( is_wp_error( $then ) ) {
                                return $then;
                        }
                        if ( ! self::match_op( $tokens, $pos, array( ':' ) ) ) {
                                return new WP_Error( 'nwp_formula_syntax', __( '三元表达式缺少“:”。', 'notion-wp' ) );
                        }
                        $else = self::parse_ternary( $tokens, $pos, $depth + 1 );
                        if ( is_wp_error( $else ) ) {
                                return $else;
                        }
                        return array( 'type' => 'cond', 'cond' => $cond, 'then' => $then, 'else' => $else );
                }
                return $cond;
        }

        protected static function parse_or( $tokens, &$pos, $depth ) {
                $left = self::parse_and( $tokens, $pos, $depth );
                if ( is_wp_error( $left ) ) {
                        return $left;
                }
                while ( self::match_op( $tokens, $pos, array( '||' ) ) ) {
                        $right = self::parse_and( $tokens, $pos, $depth );
                        if ( is_wp_error( $right ) ) {
                                return $right;
                        }
                        $left = array( 'type' => 'binop', 'op' => '||', 'left' => $left, 'right' => $right );
                }
                return $left;
        }

        protected static function parse_and( $tokens, &$pos, $depth ) {
                $left = self::parse_comparison( $tokens, $pos, $depth );
                if ( is_wp_error( $left ) ) {
                        return $left;
                }
                while ( self::match_op( $tokens, $pos, array( '&&' ) ) ) {
                        $right = self::parse_comparison( $tokens, $pos, $depth );
                        if ( is_wp_error( $right ) ) {
                                return $right;
                        }
                        $left = array( 'type' => 'binop', 'op' => '&&', 'left' => $left, 'right' => $right );
                }
                return $left;
        }

        protected static function parse_comparison( $tokens, &$pos, $depth ) {
                $left = self::parse_additive( $tokens, $pos, $depth );
                if ( is_wp_error( $left ) ) {
                        return $left;
                }
                while ( $op = self::match_op( $tokens, $pos, array( '==', '!=', '>=', '<=', '>', '<' ) ) ) {
                        $right = self::parse_additive( $tokens, $pos, $depth );
                        if ( is_wp_error( $right ) ) {
                                return $right;
                        }
                        $left = array( 'type' => 'binop', 'op' => $op, 'left' => $left, 'right' => $right );
                }
                return $left;
        }

        protected static function parse_additive( $tokens, &$pos, $depth ) {
                $left = self::parse_multiplicative( $tokens, $pos, $depth );
                if ( is_wp_error( $left ) ) {
                        return $left;
                }
                while ( $op = self::match_op( $tokens, $pos, array( '+', '-' ) ) ) {
                        $right = self::parse_multiplicative( $tokens, $pos, $depth );
                        if ( is_wp_error( $right ) ) {
                                return $right;
                        }
                        $left = array( 'type' => 'binop', 'op' => $op, 'left' => $left, 'right' => $right );
                }
                return $left;
        }

        protected static function parse_multiplicative( $tokens, &$pos, $depth ) {
                $left = self::parse_unary( $tokens, $pos, $depth );
                if ( is_wp_error( $left ) ) {
                        return $left;
                }
                while ( $op = self::match_op( $tokens, $pos, array( '*', '/', '%' ) ) ) {
                        $right = self::parse_unary( $tokens, $pos, $depth );
                        if ( is_wp_error( $right ) ) {
                                return $right;
                        }
                        $left = array( 'type' => 'binop', 'op' => $op, 'left' => $left, 'right' => $right );
                }
                return $left;
        }

        protected static function parse_unary( $tokens, &$pos, $depth ) {
                if ( $op = self::match_op( $tokens, $pos, array( '!', '-' ) ) ) {
                        $operand = self::parse_unary( $tokens, $pos, $depth + 1 );
                        if ( is_wp_error( $operand ) ) {
                                return $operand;
                        }
                        return array( 'type' => 'unop', 'op' => $op, 'operand' => $operand );
                }
                return self::parse_atom( $tokens, $pos, $depth );
        }

        protected static function parse_atom( $tokens, &$pos, $depth ) {
                $token = self::peek( $tokens, $pos );

                if ( null === $token ) {
                        return new WP_Error( 'nwp_formula_syntax', __( '公式意外结束。', 'notion-wp' ) );
                }

                // 分组。
                if ( 'op' === $token['type'] && '(' === $token['value'] ) {
                        ++$pos;
                        $inner = self::parse_ternary( $tokens, $pos, $depth + 1 );
                        if ( is_wp_error( $inner ) ) {
                                return $inner;
                        }
                        if ( ! self::match_op( $tokens, $pos, array( ')' ) ) ) {
                                return new WP_Error( 'nwp_formula_syntax', __( '缺少右括号。', 'notion-wp' ) );
                        }
                        return $inner;
                }

                // 字面量。
                if ( in_array( $token['type'], array( 'number', 'string', 'bool' ), true ) ) {
                        ++$pos;
                        return array( 'type' => 'lit', 'value' => $token['value'], 'kind' => $token['type'] );
                }

                // 标识符：函数调用或属性引用。
                if ( 'ident' === $token['type'] ) {
                        ++$pos;
                        $name = $token['value'];

                        // prop("...") / prop("...", "fallback")。
                        if ( 'prop' === strtolower( $name ) ) {
                                if ( ! self::match_op( $tokens, $pos, array( '(' ) ) ) {
                                        return new WP_Error( 'nwp_formula_syntax', __( 'prop() 需要括号，如 prop("状态")。', 'notion-wp' ) );
                                }
                                $args = self::parse_args( $tokens, $pos, $depth );
                                if ( is_wp_error( $args ) ) {
                                        return $args;
                                }
                                if ( count( $args ) < 1 ) {
                                        return new WP_Error( 'nwp_formula_syntax', __( 'prop() 至少需要一个参数，如 prop("状态")。', 'notion-wp' ) );
                                }
                                return array( 'type' => 'prop', 'args' => $args );
                        }

                        // 其他函数。
                        if ( self::match_op( $tokens, $pos, array( '(' ) ) ) {
                                $args = self::parse_args( $tokens, $pos, $depth );
                                if ( is_wp_error( $args ) ) {
                                        return $args;
                                }
                                return array( 'type' => 'call', 'name' => strtolower( $name ), 'args' => $args );
                        }

                        return new WP_Error(
                                'nwp_formula_syntax',
                                sprintf( /* translators: %s: 标识符 */ __( '“%s”不是有效的公式。取属性值请用 prop("属性名")。', 'notion-wp' ), $name )
                        );
                }

                return new WP_Error( 'nwp_formula_syntax', sprintf( /* translators: %s: 记号 */ __( '公式在此处出现“%s”，无法继续解析。', 'notion-wp' ), $token['value'] ) );
        }

        protected static function parse_args( $tokens, &$pos, $depth ) {
                $args = array();
                // 空参数列表。
                $next = self::peek( $tokens, $pos );
                if ( $next && 'op' === $next['type'] && ')' === $next['value'] ) {
                        ++$pos;
                        return $args;
                }
                while ( true ) {
                        $arg = self::parse_ternary( $tokens, $pos, $depth + 1 );
                        if ( is_wp_error( $arg ) ) {
                                return $arg;
                        }
                        $args[] = $arg;
                        if ( self::match_op( $tokens, $pos, array( ',' ) ) ) {
                                continue;
                        }
                        if ( self::match_op( $tokens, $pos, array( ')' ) ) ) {
                                return $args;
                        }
                        return new WP_Error( 'nwp_formula_syntax', __( '函数参数列表缺少“)”或“,”。', 'notion-wp' ) );
                }
        }

        /* ---------------------------------------------------------------------
         * 求值
         * ------------------------------------------------------------------ */

        /**
         * 对一行求值公式。
         *
         * @param string   $expr    公式。
         * @param int      $post_id 行。
         * @param array    $registry 属性注册表。
         * @return array {value: mixed, type: string} 或 {error: string}。
         */
        public static function evaluate_row( $expr, $post_id, $registry ) {
                $ast = self::parse( $expr );
                if ( is_wp_error( $ast ) ) {
                        return array( 'error' => $ast->get_error_message() );
                }

                $state = array( 'steps' => 0 );
                $value = self::eval_node( $ast, $post_id, $registry, $state );
                if ( is_wp_error( $value ) ) {
                        return array( 'error' => $value->get_error_message() );
                }
                return array( 'value' => self::normalize_result( $value ) );
        }

        /**
         * 归一化结果（bool → 保留，数组保持，其它标量化）。
         */
        protected static function normalize_result( $value ) {
                if ( is_array( $value ) ) {
                        return $value;
                }
                if ( is_bool( $value ) ) {
                        return $value;
                }
                return $value;
        }

        /**
         * 求值 AST 节点。
         *
         * @return mixed|WP_Error
         */
        protected static function eval_node( $node, $post_id, $registry, &$state ) {
                if ( ++ $state['steps'] > self::MAX_STEPS ) {
                        return new WP_Error( 'nwp_formula_limit', __( '公式计算步数超限，请简化表达式。', 'notion-wp' ) );
                }

                switch ( $node['type'] ) {
                        case 'lit':
                                return $node['value'];

                        case 'prop':
                                return self::eval_prop( $node['args'], $post_id, $registry, $state );

                        case 'cond':
                                $cond = self::eval_node( $node['cond'], $post_id, $registry, $state );
                                if ( is_wp_error( $cond ) ) {
                                        return $cond;
                                }
                                return self::eval_node( self::truthy( $cond ) ? $node['then'] : $node['else'], $post_id, $registry, $state );

                        case 'unop':
                                $value = self::eval_node( $node['operand'], $post_id, $registry, $state );
                                if ( is_wp_error( $value ) ) {
                                        return $value;
                                }
                                if ( '!' === $node['op'] ) {
                                        return ! self::truthy( $value );
                                }
                                if ( ! is_numeric( $value ) ) {
                                        return new WP_Error( 'nwp_formula_type', __( '取负号需要数字。', 'notion-wp' ) );
                                }
                                return -(float) $value;

                        case 'binop':
                                return self::eval_binop( $node, $post_id, $registry, $state );

                        case 'call':
                                return self::eval_call( $node, $post_id, $registry, $state );
                }

                return new WP_Error( 'nwp_formula_syntax', __( '未知的公式节点。', 'notion-wp' ) );
        }

        /**
         * 求值属性引用（支持按 label 或 key，F-0602）。
         */
        protected static function eval_prop( $args, $post_id, $registry, &$state ) {
                $name_node = $args[0];
                $name      = self::eval_node( $name_node, $post_id, $registry, $state );
                if ( is_wp_error( $name ) ) {
                        return $name;
                }
                $name = (string) $name;

                // 先按 key 匹配，再按 label 匹配。
                $prop = null;
                if ( isset( $registry[ $name ] ) ) {
                        $prop = $registry[ $name ];
                } else {
                        foreach ( $registry as $item ) {
                                if ( $item['label'] === $name ) {
                                        $prop = $item;
                                        break;
                                }
                        }
                }
                if ( null === $prop ) {
                        // 兜底默认值（第二参数）。
                        if ( isset( $args[1] ) ) {
                                return self::eval_node( $args[1], $post_id, $registry, $state );
                        }
                        return new WP_Error(
                                'nwp_formula_prop',
                                sprintf( /* translators: %s: 属性名 */ __( '公式引用的属性“%s”不存在。', 'notion-wp' ), $name )
                        );
                }

                $value = Notion_WP_Properties::get_value( $post_id, $prop );

                // formula/rollup 依赖值已缓存（避免递归）。
                if ( in_array( $prop['type'], array( 'date' ), true ) && is_array( $value ) ) {
                        return $value['start']; // 日期范围取开始（dateStart 语义）。
                }
                if ( 'checkbox' === $prop['type'] ) {
                        return (bool) $value;
                }
                return $value;
        }

        /**
         * 二元运算。
         */
        protected static function eval_binop( $node, $post_id, $registry, &$state ) {
                $op = $node['op'];

                // 短路求值（F-0606）。
                if ( '&&' === $op || '||' === $op ) {
                        $left = self::eval_node( $node['left'], $post_id, $registry, $state );
                        if ( is_wp_error( $left ) ) {
                                return $left;
                        }
                        if ( '&&' === $op && ! self::truthy( $left ) ) {
                                return false;
                        }
                        if ( '||' === $op && self::truthy( $left ) ) {
                                return true;
                        }
                        $right = self::eval_node( $node['right'], $post_id, $registry, $state );
                        if ( is_wp_error( $right ) ) {
                                return $right;
                        }
                        return self::truthy( $right );
                }

                $left = self::eval_node( $node['left'], $post_id, $registry, $state );
                if ( is_wp_error( $left ) ) {
                        return $left;
                }
                $right = self::eval_node( $node['right'], $post_id, $registry, $state );
                if ( is_wp_error( $right ) ) {
                        return $right;
                }

                switch ( $op ) {
                        case '+':
                                if ( is_string( $left ) && is_string( $right ) ) {
                                        return $left . $right; // 字符串拼接（F-0604）。
                                }
                                $check = self::need_numeric( $left, $right );
                                if ( is_wp_error( $check ) ) {
                                        return $check;
                                }
                                return (float) $left + (float) $right;
                        case '-':
                                $check = self::need_numeric( $left, $right );
                                if ( is_wp_error( $check ) ) {
                                        return $check;
                                }
                                return (float) $left - (float) $right;
                        case '*':
                                $check = self::need_numeric( $left, $right );
                                if ( is_wp_error( $check ) ) {
                                        return $check;
                                }
                                return (float) $left * (float) $right;
                        case '/':
                                $check = self::need_numeric( $left, $right );
                                if ( is_wp_error( $check ) ) {
                                        return $check;
                                }
                                if ( 0.0 === (float) $right ) {
                                        return null; // 除零返回空而不是致命（F-0622）。
                                }
                                return (float) $left / (float) $right;
                        case '%':
                                $check = self::need_numeric( $left, $right );
                                if ( is_wp_error( $check ) ) {
                                        return $check;
                                }
                                if ( 0.0 === (float) $right ) {
                                        return null;
                                }
                                return fmod( (float) $left, (float) $right );
                        case '==':
                                return self::loose_equal( $left, $right );
                        case '!=':
                                return ! self::loose_equal( $left, $right );
                        case '>':
                        case '<':
                        case '>=':
                        case '<=':
                                // 日期字符串可直接比较（Y-m-d 格式保序）。
                                if ( is_string( $left ) && is_string( $right ) && ! is_numeric( $left ) && ! is_numeric( $right ) ) {
                                        $left  = strtotime( $left );
                                        $right = strtotime( $right );
                                        if ( false === $left || false === $right ) {
                                                return new WP_Error( 'nwp_formula_type', __( '日期比较需要合法的日期值。', 'notion-wp' ) );
                                        }

                                } else {
                                        $check = self::need_numeric( $left, $right );
                                        if ( is_wp_error( $check ) ) {
                                                return $check;
                                        }
                                }
                                switch ( $op ) {
                                        case '>':
                                                return (float) $left > (float) $right;
                                        case '<':
                                                return (float) $left < (float) $right;
                                        case '>=':
                                                return (float) $left >= (float) $right;
                                        case '<=':
                                                return (float) $left <= (float) $right;
                                }
                                return false;
                }

                return new WP_Error( 'nwp_formula_syntax', __( '未知的运算符。', 'notion-wp' ) );
        }

        /**
         * 函数调用。
         */
        protected static function eval_call( $node, $post_id, $registry, &$state ) {
                $name = $node['name'];
                $args = array();

                // 惰性函数：if / ifs 只求值需要的分支。
                if ( 'if' === $name ) {
                        if ( count( $node['args'] ) < 2 ) {
                                return new WP_Error( 'nwp_formula_args', __( 'if() 至少需要 2 个参数：if(条件, 真值)。', 'notion-wp' ) );
                        }
                        $cond = self::eval_node( $node['args'][0], $post_id, $registry, $state );
                        if ( is_wp_error( $cond ) ) {
                                return $cond;
                        }
                        $branch = self::truthy( $cond ) ? $node['args'][1] : ( isset( $node['args'][2] ) ? $node['args'][2] : null );
                        if ( null === $branch ) {
                                return false;
                        }
                        return self::eval_node( $branch, $post_id, $registry, $state );
                }
                if ( 'ifs' === $name ) {
                        $pairs = count( $node['args'] );
                        $i     = 0;
                        while ( $i + 1 < $pairs ) {
                                $cond = self::eval_node( $node['args'][ $i ], $post_id, $registry, $state );
                                if ( is_wp_error( $cond ) ) {
                                        return $cond;
                                }
                                if ( self::truthy( $cond ) ) {
                                        return self::eval_node( $node['args'][ $i + 1 ], $post_id, $registry, $state );
                                }
                                $i += 2;
                        }
                        return ( 0 === $pairs % 2 && $pairs > 0 ) ? self::eval_node( $node['args'][ $pairs - 1 ], $post_id, $registry, $state ) : false;
                }

                // 其余函数先求值全部参数。
                foreach ( $node['args'] as $arg ) {
                        $value = self::eval_node( $arg, $post_id, $registry, $state );
                        if ( is_wp_error( $value ) ) {
                                return $value;
                        }
                        $args[] = $value;
                }

                switch ( $name ) {
                        // ---- 判空 / 长度 ----
                        case 'empty':
                                $v = isset( $args[0] ) ? $args[0] : null;
                                return null === $v || '' === $v || array() === $v || 0.0 === (float) $v; // Notion 语义：0 也算空（F-0610）。
                        case 'length':
                                $v = isset( $args[0] ) ? $args[0] : '';
                                if ( is_array( $v ) ) {
                                        return (float) count( $v );
                                }
                                return (float) mb_strlen( (string) $v ); // 中文按字符计（F-0611）。
                        case 'substring':
                                $s     = isset( $args[0] ) ? (string) $args[0] : '';
                                $start = isset( $args[1] ) ? max( 0, (int) $args[1] ) : 0;
                                $len   = isset( $args[2] ) ? (int) $args[2] : null;
                                return null === $len ? mb_substr( $s, $start ) : mb_substr( $s, $start, $len ); // 越界返回空不报错（F-0612）。
                        case 'contains':
                                $haystack = isset( $args[0] ) ? (string) $args[0] : '';
                                $needle   = isset( $args[1] ) ? (string) $args[1] : '';
                                return false !== mb_stripos( $haystack, $needle );
                        case 'includes':
                                $list = isset( $args[0] ) ? (array) $args[0] : array();
                                return in_array( isset( $args[1] ) ? $args[1] : null, $list, false ); // 列表成员（F-0644）。
                        case 'test':
                                $subject = isset( $args[0] ) ? (string) $args[0] : '';
                                $pattern = isset( $args[1] ) ? (string) $args[1] : '';
                                if ( strlen( $pattern ) > 200 ) {
                                        return new WP_Error( 'nwp_formula_limit', __( '正则表达式过长。', 'notion-wp' ) ); // 防 ReDoS（F-0614）。
                                }
                                $result = @preg_match( '/' . str_replace( '/', '\/', $pattern ) . '/u', $subject, $matches );
                                if ( false === $result ) {
                                        return new WP_Error( 'nwp_formula_type', __( '正则表达式无效。', 'notion-wp' ) );
                                }
                                return 1 === $result;
                        case 'replace':
                        case 'replaceall':
                                $subject = isset( $args[0] ) ? (string) $args[0] : '';
                                $search  = isset( $args[1] ) ? (string) $args[1] : '';
                                $replace = isset( $args[2] ) ? (string) $args[2] : '';
                                if ( '' === $search ) {
                                        return new WP_Error( 'nwp_formula_type', __( '替换的查找内容不能为空。', 'notion-wp' ) ); // F-0617。
                                }
                                return 'replace' === $name
                                        ? preg_replace( '/' . preg_quote( $search, '/' ) . '/u', $replace, $subject, 1 )
                                        : str_replace( $search, $replace, $subject );
                        case 'lower':
                                return mb_strtolower( isset( $args[0] ) ? (string) $args[0] : '' );
                        case 'upper':
                                return mb_strtoupper( isset( $args[0] ) ? (string) $args[0] : '' );
                        case 'repeat':
                                $s     = isset( $args[0] ) ? (string) $args[0] : '';
                                $times = isset( $args[1] ) ? (int) $args[1] : 0;
                                return str_repeat( $s, max( 0, min( 100, $times ) ) ); // 次数上限（F-0619）。

                        // ---- 数字 ----
                        case 'round':
                                $v   = isset( $args[0] ) ? (float) $args[0] : 0.0;
                                $pre = isset( $args[1] ) ? (int) $args[1] : 0;
                                return round( $v, max( 0, min( 6, $pre ) ) );
                        case 'ceil':
                                return (float) ceil( isset( $args[0] ) ? (float) $args[0] : 0.0 );
                        case 'floor':
                                return (float) floor( isset( $args[0] ) ? (float) $args[0] : 0.0 );
                        case 'abs':
                                return (float) abs( isset( $args[0] ) ? (float) $args[0] : 0.0 );
                        case 'min':
                        case 'max':
                                $nums = self::flatten_numbers( $args );
                                if ( empty( $nums ) ) {
                                        return null;
                                }
                                return 'min' === $name ? min( $nums ) : max( $nums );
                        case 'mod':
                                if ( empty( $args ) || 0.0 === (float) $args[1] ) {
                                        return null;
                                }
                                return fmod( (float) $args[0], (float) $args[1] );
                        case 'pow':
                                return pow( (float) $args[0], (float) $args[1] );
                        case 'sqrt':
                                $v = (float) $args[0];
                                return $v < 0 ? null : sqrt( $v ); // 负数开方返回空（F-0624）。
                        case 'sum':
                                $nums = self::flatten_numbers( $args );
                                return $nums ? array_sum( $nums ) : null;
                        case 'average':
                                $nums = self::flatten_numbers( $args );
                                return $nums ? array_sum( $nums ) / count( $nums ) : null; // 空列表返回空（F-0628）。
                        case 'tonumber':
                                $v = isset( $args[0] ) ? $args[0] : null;
                                if ( is_array( $v ) ) {
                                        return new WP_Error( 'nwp_formula_type', __( '无法把列表转为数字。', 'notion-wp' ) );
                                }
                                return is_numeric( $v ) ? (float) $v : null; // 失败返回空（F-0629）。

                        // ---- 日期 ----
                        case 'now':
                                return current_time( 'Y-m-d H:i:s' );
                        case 'today':
                                return current_time( 'Y-m-d' );
                        case 'timestamp':
                                $d = isset( $args[0] ) ? (string) $args[0] : '';
                                $t = strtotime( $d );
                                return false === $t ? null : (float) $t;
                        case 'year':
                        case 'month':
                        case 'day':
                                $t = strtotime( isset( $args[0] ) ? (string) $args[0] : '' );
                                if ( false === $t ) {
                                        return null;
                                }
                                $map = array( 'year' => 'Y', 'month' => 'n', 'day' => 'j' );
                                return (float) date( $map[ $name ], $t );
                        case 'formatdate':
                                $d      = isset( $args[0] ) ? (string) $args[0] : '';
                                $format = isset( $args[1] ) ? (string) $args[1] : 'Y-m-d';
                                $format = str_replace( array( 'YYYY', 'MM', 'DD' ), array( 'Y', 'm', 'd' ), $format ); // Notion 风格格式。
                                $t      = strtotime( $d );
                                return false === $t ? null : date_i18n( $format, $t );
                        case 'dateadd':
                        case 'datesubtract':
                                $d     = isset( $args[0] ) ? (string) $args[0] : '';
                                $n     = isset( $args[1] ) ? (int) $args[1] : 0;
                                $unit  = isset( $args[2] ) ? (string) $args[2] : 'days';
                                $t     = strtotime( $d );
                                if ( false === $t ) {
                                        return null;
                                }
                                if ( 'datesubtract' === $name ) {
                                        $n = -$n;
                                }
                                $units = array( 'years' => 'year', 'months' => 'month', 'weeks' => 'week', 'days' => 'day', 'hours' => 'hour', 'minutes' => 'minute' );
                                $unit  = isset( $units[ $unit ] ) ? $units[ $unit ] : 'day';
                                $result = strtotime( "{$n} {$unit}", $t );
                                return false === $result ? null : date( 'Y-m-d H:i:s', $result );
                        case 'datebetween':
                                $a    = strtotime( isset( $args[0] ) ? (string) $args[0] : '' );
                                $b    = strtotime( isset( $args[1] ) ? (string) $args[1] : '' );
                                $unit = isset( $args[2] ) ? (string) $args[2] : 'days';
                                if ( false === $a || false === $b ) {
                                        return null;
                                }
                                switch ( $unit ) {
                                        case 'years':
                                                return (float) round( ( $b - $a ) / ( 365.25 * DAY_IN_SECONDS ) );
                                        case 'months':
                                                return (float) round( ( $b - $a ) / ( 30.44 * DAY_IN_SECONDS ) );
                                        case 'weeks':
                                                return (float) round( ( $b - $a ) / WEEK_IN_SECONDS );
                                        case 'hours':
                                                return (float) round( ( $b - $a ) / HOUR_IN_SECONDS );
                                        case 'minutes':
                                                return (float) round( ( $b - $a ) / MINUTE_IN_SECONDS );
                                        default:
                                                return (float) round( ( $b - $a ) / DAY_IN_SECONDS );
                                }

                        // ---- 列表 ----
                        case 'first':
                                $list = isset( $args[0] ) ? (array) $args[0] : array();
                                return $list ? $list[0] : null;
                        case 'last':
                                $list = isset( $args[0] ) ? (array) $args[0] : array();
                                return $list ? end( $list ) : null;
                        case 'at':
                                $list  = isset( $args[0] ) ? (array) $args[0] : array();
                                $index = isset( $args[1] ) ? (int) $args[1] : 0;
                                return isset( $list[ $index ] ) ? $list[ $index ] : null; // 越界返回空（F-0640）。
                        case 'join':
                                $list = isset( $args[0] ) ? (array) $args[0] : array();
                                $sep  = isset( $args[1] ) ? (string) $args[1] : '、';
                                return implode( $sep, array_map( 'strval', $list ) );
                        case 'split':
                                $s    = isset( $args[0] ) ? (string) $args[0] : '';
                                $sep  = isset( $args[1] ) ? (string) $args[1] : '';
                                if ( '' === $sep ) {
                                        return new WP_Error( 'nwp_formula_type', __( 'split() 的分隔符不能为空。', 'notion-wp' ) );
                                }
                                return array_values( array_filter( explode( $sep, $s ) ) );
                        case 'concat':
                                $out = array();
                                foreach ( $args as $arg ) {
                                        foreach ( (array) $arg as $item ) {
                                                $out[] = is_scalar( $item ) ? (string) $item : '';
                                        }
                                }
                                return $out;
                        case 'unique':
                                $list = isset( $args[0] ) ? (array) $args[0] : array();
                                return array_values( array_unique( $list ) );
                        case 'sort':
                                $list = isset( $args[0] ) ? (array) $args[0] : array();
                                sort( $list );
                                return $list;
                        case 'reverse':
                                $list = isset( $args[0] ) ? (array) $args[0] : array();
                                return array_reverse( $list );

                        // ---- 格式化 ----
                        case 'format':
                                $v = isset( $args[0] ) ? $args[0] : null;
                                if ( is_array( $v ) ) {
                                        return implode( '、', array_map( 'strval', $v ) );
                                }
                                if ( is_bool( $v ) ) {
                                        return $v ? __( '是', 'notion-wp' ) : __( '否', 'notion-wp' );
                                }
                                return is_null( $v ) ? '' : (string) $v;
                }

                return new WP_Error(
                        'nwp_formula_func',
                        sprintf( /* translators: %s: 函数名 */ __( '未知的公式函数“%s”。', 'notion-wp' ), $name )
                );
        }

        /**
         * 展平参数为数字列表（min/max/sum/average 支持多参数或列表）。
         */
        protected static function flatten_numbers( $args ) {
                $nums = array();
                foreach ( $args as $arg ) {
                        if ( is_array( $arg ) ) {
                                foreach ( $arg as $item ) {
                                        if ( is_numeric( $item ) ) {
                                                $nums[] = (float) $item;
                                        }
                                }
                        } elseif ( is_numeric( $arg ) ) {
                                $nums[] = (float) $arg;
                        }
                }
                return $nums;
        }

        /**
         * 真值语义。
         */
        protected static function truthy( $value ) {
                if ( is_bool( $value ) ) {
                        return $value;
                }
                if ( null === $value ) {
                        return false;
                }
                if ( is_array( $value ) ) {
                        return ! empty( $value );
                }
                if ( '' === $value ) {
                        return false;
                }
                if ( is_numeric( $value ) ) {
                        return 0.0 !== (float) $value;
                }
                return true;
        }

        /**
         * 宽松相等。
         */
        protected static function loose_equal( $a, $b ) {
                if ( is_bool( $a ) || is_bool( $b ) ) {
                        return self::truthy( $a ) === self::truthy( $b );
                }
                if ( is_numeric( $a ) && is_numeric( $b ) ) {
                        return (float) $a === (float) $b;
                }
                return (string) $a === (string) $b;
        }

        /**
         * 数值类型检查（字符串与数字相加要报错，不能静默转 0 —— F-0604）。
         */
        protected static function need_numeric( $left, $right ) {
                $bad = array();
                if ( ! is_numeric( $left ) && ! is_null( $left ) ) {
                        $bad[] = is_string( $left ) ? $left : gettype( $left );
                }
                if ( ! is_numeric( $right ) && ! is_null( $right ) ) {
                        $bad[] = is_string( $right ) ? $right : gettype( $right );
                }
                if ( $bad ) {
                        // 抛错由调用方捕获；此处直接返回错误对象。
                        $error = new WP_Error(
                                'nwp_formula_type',
                                sprintf( /* translators: %s: 值 */ __( '算术运算需要数字，遇到“%s”。', 'notion-wp' ), implode( '”、“', $bad ) )
                        );
                        return $error;
                }
                return null;
        }

        /**
         * 依赖检查：公式引用了哪些属性 key（供环检测与失效，F-0540）。
         *
         * @param string $expr 公式。
         * @return string[] 属性 key 列表（可能含 label，交由上层解析）。
         */
        public static function extract_dependencies( $expr ) {
                $deps = array();
                if ( preg_match_all( '/prop\(\s*["\']([^"\']+)["\']\s*[,)]/u', (string) $expr, $matches ) ) {
                        foreach ( $matches[1] as $name ) {
                                $deps[] = $name;
                        }
                }
                return array_values( array_unique( $deps ) );
        }

        /**
         * 环检测：某属性的公式是否（间接）依赖自身（F-0540 / F-0296）。
         *
         * @param string $expr     公式。
         * @param array  $registry 属性注册表。
         * @param string $self_key 起点 key。
         * @param array  $visited 已访问 key。
         * @return bool
         */
        public static function has_cycle( $expr, $registry, $self_key, $visited = array() ) {
                if ( in_array( $self_key, $visited, true ) ) {
                        return true;
                }
                $visited[] = $self_key;

                foreach ( self::extract_dependencies( $expr ) as $name ) {
                        $key = isset( $registry[ $name ] ) ? $name : '';
                        if ( '' === $key ) {
                                foreach ( $registry as $item ) {
                                        if ( $item['label'] === $name ) {
                                                $key = $item['key'];
                                                break;
                                        }
                                }
                        }
                        if ( '' === $key ) {
                                continue;
                        }
                        if ( $key === $self_key ) {
                                return true;
                        }
                        if ( isset( $registry[ $key ] ) && 'formula' === $registry[ $key ]['type'] ) {
                                if ( self::has_cycle( $registry[ $key ]['settings']['expression'], $registry, $key, $visited ) ) {
                                        return true;
                                }
                        }
                }
                return false;
        }
}
