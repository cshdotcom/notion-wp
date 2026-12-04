<?php
/**
 * 区块服务端渲染助手：block render.php 与短代码共用的渲染逻辑（文档 §6.1 / 附录 F1）。
 *
 * @package Notion_WP
 */

defined( 'ABSPATH' ) || exit;

class Notion_WP_Blocks {

        /**
         * 数据库区块渲染（F1.1）。
         *
         * @param array $attributes 区块属性。
         * @return string
         */
        public static function render_database_block( $attributes ) {
                $database_id = isset( $attributes['databaseId'] ) ? (int) $attributes['databaseId'] : 0;
                $view_id     = isset( $attributes['viewId'] ) ? (int) $attributes['viewId'] : 0;

                if ( $database_id < 1 ) {
                        return sprintf(
                                '<div class="nwp-block-placeholder">%s</div>',
                                esc_html__( '选择一个数据库，或新建一个。', 'notion-wp' )
                        );
                }

                return Notion_WP_Frontend::render_database(
                        $database_id,
                        $view_id,
                        array(
                                'compact'      => ! empty( $attributes['compact'] ),
                                'show_toolbar' => ! isset( $attributes['showToolbar'] ) || $attributes['showToolbar'],
                        )
                );
        }

        /**
         * 页面链接区块渲染（F1.2：实时标题、私密/不可达兜底、inline/card 变体）。
         *
         * @param array $attributes 区块属性。
         * @return string
         */
        public static function render_page_link_block( $attributes ) {
                $post_id = isset( $attributes['postId'] ) ? (int) $attributes['postId'] : 0;
                $variant = isset( $attributes['variant'] ) && 'card' === $attributes['variant'] ? 'card' : 'inline';
                $snapshot = isset( $attributes['titleSnapshot'] ) ? (string) $attributes['titleSnapshot'] : '';
                $target   = ! empty( $attributes['target'] ) && '_blank' === $attributes['target'] ? ' target="_blank" rel="noopener"' : '';
                $show_description = ! empty( $attributes['showDescription'] );

                $post = $post_id ? get_post( $post_id ) : null;

                if ( ! $post ) {
                        // 目标删除：显示"内容不可用"（不泄露，F1.2）。
                        return sprintf(
                                '<span class="nwp-link-missing">%s%s</span>',
                                $snapshot ? '<span class="nwp-link-snapshot">' . esc_html( $snapshot ) . '</span>' : '',
                                esc_html__( '内容不可用', 'notion-wp' )
                        );
                }

                if ( ! Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $post->ID ) ) {
                        return '<span class="nwp-link-private">' . esc_html__( '私密内容', 'notion-wp' ) . '</span>';
                }

                $icon = get_post_meta( $post->ID, '_nwp_icon', true ) ?: '';
                $type_label = get_post_type_object( $post->post_type ) ? get_post_type_object( $post->post_type )->labels->singular_name : $post->post_type;

                if ( 'inline' === $variant ) {
                        $show_icon = ! isset( $attributes['showIcon'] ) || $attributes['showIcon'];
                        $icon_html = ( $show_icon && $icon ) ? '<span class="nwp-row-icon" aria-hidden="true">' . esc_html( $icon ) . '</span>' : '';
                        return sprintf(
                                '<a class="nwp-page-link nwp-page-link-inline" href="%s"%s data-nwp-link="%d">%s<span class="nwp-page-link-text">%s</span></a>',
                                esc_url( get_permalink( $post ) ),
                                $target,
                                (int) $post->ID,
                                $icon_html,
                                esc_html( $post->post_title )
                        );
                }

                $description = $show_description ? sprintf( '<span class="nwp-page-link-description">%s</span>', esc_html( wp_trim_words( get_the_excerpt( $post ), 24, '…' ) ) ) : '';

                return sprintf(
                        '<a class="nwp-page-link nwp-page-link-card" href="%s"%s data-nwp-link="%d"><span class="nwp-page-link-head">%s<span class="nwp-page-link-title">%s</span></span>%s<span class="nwp-page-link-type">%s</span></a>',
                        esc_url( get_permalink( $post ) ),
                        $target,
                        (int) $post->ID,
                        $icon ? '<span class="nwp-row-icon" aria-hidden="true">' . esc_html( $icon ) . '</span>' : '',
                        esc_html( $post->post_title ),
                        $description,
                        esc_html( $type_label )
                );
        }

        /**
         * 提示块渲染（F1.3：色调 + 图标 + 标题 + 内容；collapsible 用 details）。
         *
         * @param array $attributes 区块属性。
         * @param string $content   InnerBlocks 内容。
         * @return string
         */
        public static function render_callout_block( $attributes, $content ) {
                $icon        = isset( $attributes['icon'] ) ? (string) $attributes['icon'] : '💡';
                $tone        = isset( $attributes['tone'] ) ? (string) $attributes['tone'] : 'info';
                $tone        = in_array( $tone, array( 'info', 'warning', 'success', 'danger', 'neutral' ), true ) ? $tone : 'info';
                $title       = isset( $attributes['title'] ) ? (string) $attributes['title'] : '';
                $collapsible = ! empty( $attributes['collapsible'] );
                $default_open = ! isset( $attributes['defaultOpen'] ) || $attributes['defaultOpen'];

                $tone_labels = array(
                        'info'    => __( '信息', 'notion-wp' ),
                        'warning' => __( '注意', 'notion-wp' ),
                        'success' => __( '成功', 'notion-wp' ),
                        'danger'  => __( '危险', 'notion-wp' ),
                        'neutral' => __( '说明', 'notion-wp' ),
                );

                $head = sprintf(
                        '<span class="nwp-callout-icon" aria-hidden="true">%s</span><span class="nwp-callout-title">%s</span><span class="nwp-callout-tone-label">%s</span>',
                        esc_html( $icon ),
                        esc_html( $title ),
                        esc_html( $tone_labels[ $tone ] ) // 不能只靠颜色传达含义（F-0118）。
                );

                if ( $collapsible ) {
                        return sprintf(
                                '<details class="nwp-callout nwp-callout-%1$s" %2$s><summary class="nwp-callout-head">%3$s</summary><div class="nwp-callout-body">%4$s</div></details>',
                                esc_attr( $tone ),
                                $default_open ? 'open' : '',
                                $head,
                                $content
                        );
                }

                return sprintf(
                        '<div class="nwp-callout nwp-callout-%1$s"><div class="nwp-callout-head">%2$s</div><div class="nwp-callout-body">%3$s</div></div>',
                        esc_attr( $tone ),
                        $head,
                        $content
                );
        }

        /**
         * 目录渲染（F1.4：服务端扫描 heading，复用已有锚点，nav aria-label）。
         *
         * @param int    $post_id   文章。
         * @param int    $max_level 最大层级（2/3/4）。
         * @param string $title     标题。
         * @return string
         */
        public static function render_toc( $post_id = 0, $max_level = 3, $title = '' ) {
                $post_id = $post_id ? (int) $post_id : get_the_ID();
                $post    = get_post( $post_id );
                if ( ! $post || '' === trim( (string) $post->post_content ) ) {
                        return '';
                }

                $max_level = max( 2, min( 4, (int) $max_level ) );
                $title     = '' !== $title ? $title : __( '目录', 'notion-wp' );

                // 扫描 heading 区块（编辑器实时预览由 JS 完成，前台服务端扫描）。
                if ( ! preg_match_all( '/<!-- wp:heading (\{[^\n]*?\}) -->.*?<h(\d)[^>]*>(.*?)<\/h\2>/s', $post->post_content, $matches, PREG_SET_ORDER ) && ! preg_match_all( '/<h([234])[^>]*>(.*?)<\/h\1>/s', $post->post_content, $plain_matches, PREG_SET_ORDER ) ) {
                        $matches = array();
                        foreach ( $plain_matches as $plain ) {
                                $matches[] = array( '', '{}', $plain[1], $plain[2] );
                        }
                }

                $items = array();
                foreach ( $matches as $match ) {
                        $level = (int) $match[2];
                        if ( $level < 2 || $level > $max_level ) {
                                continue;
                        }
                        $attrs = json_decode( $match[1], true );
                        $anchor = is_array( $attrs ) && ! empty( $attrs['anchor'] ) ? (string) $attrs['anchor'] : '';
                        $text   = wp_strip_all_tags( html_entity_decode( $match[3], ENT_QUOTES ) );
                        if ( '' === trim( $text ) ) {
                                continue;
                        }
                        if ( '' === $anchor ) {
                                $anchor = 'nwp-toc-' . sanitize_title( mb_substr( $text, 0, 40 ) );
                        }
                        $items[] = array( 'level' => $level, 'text' => $text, 'anchor' => $anchor );
                }

                if ( empty( $items ) ) {
                        return '';
                }

                $list = '';
                foreach ( $items as $item ) {
                        $list .= sprintf(
                                '<li class="nwp-toc-item nwp-toc-level-%1$d"><a href="#%2$s">%3$s</a></li>',
                                (int) $item['level'],
                                esc_attr( $item['anchor'] ),
                                esc_html( $item['text'] )
                        );
                }

                return sprintf(
                        '<nav class="nwp-toc" aria-label="%1$s"><p class="nwp-toc-title">%2$s</p><ul class="nwp-toc-list">%3$s</ul></nav>',
                        esc_attr__( '目录', 'notion-wp' ),
                        esc_html( $title ),
                        $list
                );
        }

        /**
         * 给正文 heading 注入锚点 id（TOC 链接可跳转；已有 id 不重复生成）。
         *
         * @param string $content 正文。
         * @return string
         */
        public static function inject_heading_anchors( $content ) {
                if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
                        return $content;
                }
                if ( false === stripos( $content, '<h2' ) && false === stripos( $content, '<h3' ) && false === stripos( $content, '<h4' ) ) {
                        return $content;
                }

                return preg_replace_callback(
                        '/<(h[234])([^>]*)>(.*?)<\/\1>/s',
                        static function ( $match ) {
                                $tag     = $match[1];
                                $attrs   = $match[2];
                                $inner   = $match[3];
                                if ( preg_match( '/\sid=["\'][^"\']+["\']/', $attrs ) ) {
                                        return $match[0]; // 已有锚点复用（F1.4）。
                                }
                                $anchor = 'nwp-toc-' . sanitize_title( mb_substr( wp_strip_all_tags( html_entity_decode( $inner, ENT_QUOTES ) ), 0, 40 ) );
                                return sprintf( '<%s id="%s"%s>%s</%s>', $tag, esc_attr( $anchor ), $attrs, $inner, $tag );
                        },
                        $content
                );
        }

        /**
         * 面包屑渲染（F1.5：首页 → 祖先链 → 当前；私密祖先只显示"私密页面"）。
         *
         * @param array $attributes 区块属性。
         * @return string
         */
        public static function render_breadcrumb_block( $attributes ) {
                $show_home = ! isset( $attributes['showHome'] ) || $attributes['showHome'];
                $home_label = isset( $attributes['homeLabel'] ) && '' !== (string) $attributes['homeLabel'] ? (string) $attributes['homeLabel'] : __( '首页', 'notion-wp' );
                $separator = isset( $attributes['separator'] ) && '' !== (string) $attributes['separator'] ? (string) $attributes['separator'] : '/';
                $include_current = ! isset( $attributes['includeCurrent'] ) || $attributes['includeCurrent'];

                $crumbs = array();
                if ( $show_home ) {
                        $crumbs[] = sprintf( '<a href="%s">%s</a>', esc_url( home_url( '/' ) ), esc_html( $home_label ) );
                }

                // 祖先链（循环父子截断，F1.5 边界）。
                $ancestors = array();
                $post      = get_post();
                $guard     = 0;
                $current   = $post ? $post->post_parent : 0;
                while ( $current && $guard < 10 ) {
                        $ancestor = get_post( $current );
                        if ( ! $ancestor ) {
                                break;
                        }
                        array_unshift( $ancestors, $ancestor );
                        $current = $ancestor->post_parent;
                        ++$guard;
                }

                foreach ( $ancestors as $ancestor ) {
                        if ( Notion_WP_Permissions::user_can_read_post( get_current_user_id(), $ancestor->ID ) ) {
                                $crumbs[] = sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( $ancestor ) ), esc_html( $ancestor->post_title ) );
                        } else {
                                $crumbs[] = '<span class="nwp-crumb-private">' . esc_html__( '私密页面', 'notion-wp' ) . '</span>';
                        }
                }

                // CPT 归档层。
                if ( $post && is_post_type_hierarchical( $post->post_type ) === false && $post->post_type !== 'page' ) {
                        $post_type_obj = get_post_type_object( $post->post_type );
                        if ( $post_type_obj && $post_type_obj->has_archive ) {
                                $crumbs[] = sprintf( '<a href="%s">%s</a>', esc_url( get_post_type_archive_link( $post->post_type ) ), esc_html( $post_type_obj->labels->name ) );
                        }
                }

                if ( $include_current && $post ) {
                        $crumbs[] = '<span class="nwp-crumb-current" aria-current="page">' . esc_html( $post->post_title ) . '</span>'; // 当前页不可点击。
                }

                if ( count( $crumbs ) <= 1 ) {
                        return '';
                }

                return sprintf(
                        '<nav class="nwp-breadcrumb" aria-label="%s">%s</nav>',
                        esc_attr__( '面包屑', 'notion-wp' ),
                        implode( ' <span class="nwp-crumb-sep" aria-hidden="true">' . esc_html( $separator ) . '</span> ', $crumbs )
                );
        }

        /**
         * 模板按钮渲染（F1.6：前台点击提示在编辑器中插入）。
         *
         * @param array $attributes 区块属性。
         * @return string
         */
        public static function render_template_button_block( $attributes ) {
                $label = isset( $attributes['label'] ) && '' !== (string) $attributes['label'] ? (string) $attributes['label'] : __( '插入模板', 'notion-wp' );
                $icon  = isset( $attributes['icon'] ) ? (string) $attributes['icon'] : '📋';
                $tone  = isset( $attributes['tone'] ) ? (string) $attributes['tone'] : 'info';

                return sprintf(
                        '<div class="nwp-template-button-wrap"><button type="button" class="nwp-btn nwp-btn-primary nwp-template-button" data-nwp-template="%1$s"><span aria-hidden="true">%2$s</span> %3$s</button><p class="nwp-template-button-hint">%4$s</p></div>',
                        esc_attr( isset( $attributes['templateSlug'] ) ? (string) $attributes['templateSlug'] : '' ),
                        esc_html( $icon ),
                        esc_html( $label ),
                        esc_html__( '在编辑器中点击可插入模板内容；前台仅展示。', 'notion-wp' )
                );
        }

        /**
         * 书签元数据抓取（F-0230）：og:title / og:description / og:image，
         * 7 天 Transient 缓存，失败回退 host（不阻塞渲染）。
         *
         * @param string $url 地址。
         * @return array{title:string, description:string, image:string}
         */
        public static function fetch_bookmark_meta( $url ) {
                $url = esc_url_raw( (string) $url );
                $fallback = array(
                        'title'       => '',
                        'description' => '',
                        'image'       => '',
                );
                if ( '' === $url || ! wp_http_validate_url( $url ) ) {
                        return $fallback;
                }

                $cache_key = 'nwp_bm_' . md5( $url );
                $cached = get_transient( $cache_key );
                if ( is_array( $cached ) ) {
                        return $cached;
                }

                // oEmbed 优先（WP 原生，深度集成：YouTube/推文等有官方结构化数据）。
                $oembed = _wp_oembed_get_object()->get_data( $url );
                if ( $oembed && ! empty( $oembed->title ) ) {
                        $meta = array(
                                'title'       => sanitize_text_field( (string) $oembed->title ),
                                'description' => isset( $oembed->description ) ? sanitize_text_field( (string) $oembed->description ) : '',
                                'image'       => '',
                        );
                        if ( ! empty( $oembed->thumbnail_url ) ) {
                                $meta['image'] = esc_url_raw( (string) $oembed->thumbnail_url );
                        }
                        set_transient( $cache_key, $meta, 7 * DAY_IN_SECONDS );
                        return $meta;
                }

                // 通用 og 抓取。
                $response = wp_safe_remote_get(
                        $url,
                        array(
                                'timeout'    => 6,
                                'user-agent' => 'Notion WP Bookmark (+WordPress)',
                                // 只取头部（图片站正文可能巨大）。
                                'headers'    => array( 'Accept' => 'text/html' ),
                        )
                );
                if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
                        set_transient( $cache_key, $fallback, HOUR_IN_SECONDS ); // 失败短缓存，避免每次重试。
                        return $fallback;
                }

                $html = (string) wp_remote_retrieve_body( $response );
                $html = mb_substr( $html, 0, 200000 ); // 只扫前 200KB。

                $meta = array(
                        'title'       => self::html_meta( $html, array( 'og:title', 'twitter:title' ), '/<title[^>]*>(.*?)<\/title>/is' ),
                        'description' => self::html_meta( $html, array( 'og:description', 'twitter:description', 'description' ) ),
                        'image'       => esc_url_raw( self::html_meta( $html, array( 'og:image', 'twitter:image' ) ) ),
                );
                set_transient( $cache_key, $meta, 7 * DAY_IN_SECONDS );
                return $meta;
        }

        /**
         * 从 HTML 抽 meta 内容（property/name 匹配 + 正则兜底）。
         *
         * @param string   $html         HTML。
         * @param string[] $keys         og/twitter/description 键列表（按优先级）。
         * @param string   $regex_extra 附加正则兜底（可空）。
         * @return string
         */
        protected static function html_meta( $html, $keys, $regex_extra = '' ) {
                foreach ( $keys as $key ) {
                        $quoted = preg_quote( $key, '/' );
                        if ( preg_match( '/<meta[^>]+(?:property|name)=["\']' . $quoted . '["\'][^>]*content=["\']([^"\']*)["\']/i', $html, $m )
                                || preg_match( '/<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . $quoted . '["\']/i', $html, $m ) ) {
                                $value = trim( html_entity_decode( $m[1], ENT_QUOTES ) );
                                if ( '' !== $value ) {
                                        return mb_substr( $value, 0, 300 );
                                }
                        }
                }
                if ( '' !== $regex_extra && preg_match( $regex_extra, $html, $m ) ) {
                        return mb_substr( trim( html_entity_decode( $m[1], ENT_QUOTES ) ), 0, 300 );
                }
                return '';
        }

        /**
         * 待办渲染（F1.7：登录用户 REST 保存；游客 localStorage）。
         *
         * @param array $attributes 区块属性。
         * @return string
         */
        public static function render_todo_block( $attributes ) {
                $text     = isset( $attributes['text'] ) ? (string) $attributes['text'] : '';
                $checked  = ! empty( $attributes['checked'] );
                $block_id = isset( $attributes['id'] ) ? (string) $attributes['id'] : '';
                $due_date = isset( $attributes['dueDate'] ) ? (string) $attributes['dueDate'] : '';
                $post_id  = get_the_ID();

                $due = '';
                if ( '' !== $due_date ) {
                        $overdue = strtotime( $due_date ) < strtotime( current_time( 'Y-m-d' ) ) && ! $checked;
                        $due     = sprintf( '<time class="nwp-todo-due %s" datetime="%s">%s</time>', $overdue ? 'nwp-todo-overdue' : '', esc_attr( $due_date ), esc_html( $due_date ) );
                }

                return sprintf(
                        '<div class="nwp-todo %1$s" data-nwp-todo="%2$s" data-nwp-post="%3$d"><label><input type="checkbox" class="nwp-todo-checkbox" %4$s aria-label="%5$s" /><span class="nwp-todo-text">%6$s</span></label>%7$s</div>',
                        $checked ? 'is-checked' : '',
                        esc_attr( $block_id ),
                        (int) $post_id,
                        $checked ? 'checked' : '',
                        esc_attr( $text ),
                        esc_html( $text ),
                        $due
                );
        }
}
