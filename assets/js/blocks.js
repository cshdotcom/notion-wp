/**
 * Notion WP 区块注册（无构建，使用 wp.element 全局 API）。
 *
 * 服务端渲染区块（database/page-link/toc/breadcrumb/template-button/todo）
 * 的 save 返回 null，全部输出走 render.php（文档 §6.1：save.js 不输出动态内容）。
 * callout 使用 InnerBlocks，save 只存内部内容。
 *
 * Dependency: wp-blocks, wp-element, wp-block-editor, wp-components, wp-i18n,
 *             wp-data, wp-api-fetch, wp-server-side-render（由 PHP 注册声明）。
 */
( function ( wp ) {
        'use strict';

        var el = wp.element.createElement;
        var Fragment = wp.element.Fragment;
        var useState = wp.element.useState;
        var useEffect = wp.element.useEffect;
        var __ = wp.i18n.__;
        var registerBlockType = wp.blocks.registerBlockType;
        var useBlockProps = wp.blockEditor.useBlockProps;
        var useInnerBlocksProps = wp.blockEditor.useInnerBlocksProps;
        var InspectorControls = wp.blockEditor.InspectorControls;
        var RichText = wp.blockEditor.RichText;
        var PanelBody = wp.components.PanelBody;
        var SelectControl = wp.components.SelectControl;
        var TextControl = wp.components.TextControl;
        var ToggleControl = wp.components.ToggleControl;
        var Button = wp.components.Button;
        var Spinner = wp.components.Spinner;
        var ExternalLink = wp.components.ExternalLink;
        var apiFetch = wp.apiFetch;
        var ServerSideRender = wp.serverSideRender.ServerSideRender;

        var CFG = window.NWP_BLOCKS || { restUrl: '/wp-json/notion-wp/v1/', i18n: {}, wizardUrl: '#' };
        var T = CFG.i18n || {};

        /** 通用：防抖 */
        function debounce( fn, wait ) {
                var timer = null;
                return function () {
                        var args = arguments;
                        var context = this;
                        clearTimeout( timer );
                        timer = setTimeout( function () {
                                fn.apply( context, args );
                        }, wait );
                };
        }

        /* --------------------------------------------------------------------
         * 1. notion-wp/database（F1.1）
         * ----------------------------------------------------------------- */
        registerBlockType( 'notion-wp/database', {
                apiVersion: 3,
                title: __( '数据库', 'notion-wp' ),
                icon: 'database',
                category: 'notion-wp',
                description: __( '插入一个可筛选、可排序、可多视图切换的数据表。', 'notion-wp' ),
                keywords: [ 'database', 'table', __( '数据库', 'notion-wp' ), __( '表格', 'notion-wp' ), __( '视图', 'notion-wp' ) ],
                supports: { html: false, align: [ 'wide', 'full' ], anchor: true },
                attributes: {
                        databaseId: { type: 'number', default: 0 },
                        viewId: { type: 'number', default: 0 },
                        viewType: { type: 'string', default: 'table' },
                        height: { type: 'string', default: 'auto' },
                        showToolbar: { type: 'boolean', default: true },
                        compact: { type: 'boolean', default: false }
                },

                edit: function ( props ) {
                        var attributes = props.attributes;
                        var setAttributes = props.setAttributes;
                        var blockProps = useBlockProps( { className: 'nwp-block-database' } );

                        var databasesState = useState( [] );
                        var databases = databasesState[ 0 ];
                        var setDatabases = databasesState[ 1 ];
                        var viewsState = useState( [] );
                        var views = viewsState[ 0 ];
                        var setViews = viewsState[ 1 ];

                        // 拉取数据库列表。
                        useEffect( function () {
                                apiFetch( { path: CFG.restUrl + 'databases' } ).then( function ( list ) {
                                        setDatabases( list || [] );
                                } ).catch( function () {
                                        setDatabases( [] );
                                } );
                        }, [] );

                        // 选中库后拉取视图。
                        useEffect( function () {
                                if ( ! attributes.databaseId ) {
                                        setViews( [] );
                                        return;
                                }
                                apiFetch( { path: CFG.restUrl + 'views?database_id=' + attributes.databaseId } ).then( function ( list ) {
                                        setViews( list || [] );
                                } ).catch( function () {
                                        setViews( [] );
                                } );
                        }, [ attributes.databaseId ] );

                        var databaseOptions = [ { value: 0, label: T.chooseDatabase || __( '选择数据库', 'notion-wp' ) } ].concat(
                                ( databases || [] ).map( function ( db ) {
                                        return { value: db.id, label: db.icon + ' ' + db.title };
                                } )
                        );
                        var viewOptions = [ { value: 0, label: __( '默认视图', 'notion-wp' ) } ].concat(
                                ( views || [] ).map( function ( view ) {
                                        return { value: view.id, label: view.name };
                                } )
                        );

                        var inspector = el(
                                InspectorControls,
                                {},
                                el(
                                        PanelBody,
                                        { title: __( '数据库设置', 'notion-wp' ), initialOpen: true },
                                        el( SelectControl, {
                                                label: __( '数据库', 'notion-wp' ),
                                                value: attributes.databaseId,
                                                options: databaseOptions,
                                                onChange: function ( value ) {
                                                        setAttributes( { databaseId: parseInt( value, 10 ) || 0, viewId: 0 } );
                                                }
                                        } ),
                                        attributes.databaseId > 0 ? el( SelectControl, {
                                                label: __( '视图', 'notion-wp' ),
                                                value: attributes.viewId,
                                                options: viewOptions,
                                                onChange: function ( value ) {
                                                        setAttributes( { viewId: parseInt( value, 10 ) || 0 } );
                                                }
                                        } ) : null,
                                        el( SelectControl, {
                                                label: __( '高度', 'notion-wp' ),
                                                value: attributes.height,
                                                options: [
                                                        { value: 'auto', label: T.auto || __( '自适应', 'notion-wp' ) },
                                                        { value: '400px', label: '400px' },
                                                        { value: '600px', label: '600px' }
                                                ],
                                                onChange: function ( value ) {
                                                        setAttributes( { height: value } );
                                                }
                                        } ),
                                        el( ToggleControl, {
                                                label: T.showToolbar || __( '显示工具栏（筛选/搜索/新建）', 'notion-wp' ),
                                                checked: attributes.showToolbar,
                                                onChange: function ( value ) {
                                                        setAttributes( { showToolbar: value } );
                                                }
                                        } ),
                                        el( ToggleControl, {
                                                label: T.compact || __( '紧凑模式', 'notion-wp' ),
                                                checked: attributes.compact,
                                                onChange: function ( value ) {
                                                        setAttributes( { compact: value } );
                                                }
                                        } )
                                )
                        );

                        var body;
                        if ( ! attributes.databaseId ) {
                                // databaseId=0：选择卡（F1.1 编辑态 1）。
                                body = el(
                                        'div',
                                        { className: 'nwp-block-picker' },
                                        el( 'p', {}, T.chooseDatabase || __( '选择一个数据库，或新建一个。', 'notion-wp' ) ),
                                        el( 'div', { className: 'nwp-block-picker-actions' },
                                                el( SelectControl, {
                                                        value: 0,
                                                        options: databaseOptions,
                                                        onChange: function ( value ) {
                                                                setAttributes( { databaseId: parseInt( value, 10 ) || 0 } );
                                                        }
                                                } ),
                                                CFG.canManageDb ? el(
                                                        Button,
                                                        {
                                                                variant: 'primary',
                                                                href: CFG.wizardUrl,
                                                                target: '_blank',
                                                                rel: 'noopener'
                                                        },
                                                        T.newDatabase || __( '新建数据库', 'notion-wp' )
                                                ) : null
                                        )
                                );
                        } else {
                                // 已选择：只读预览 + 编辑入口（F1.1 编辑态 2）。
                                body = el(
                                        'div',
                                        { className: 'nwp-block-preview' },
                                        el( ServerSideRender, {
                                                block: 'notion-wp/database',
                                                attributes: attributes
                                        } ),
                                        el(
                                                ExternalLink,
                                                { href: CFG.manageUrl, className: 'nwp-block-edit-link' },
                                                T.editDatabase || __( '编辑此数据库', 'notion-wp' )
                                        )
                                );
                        }

                        return el( Fragment, {}, inspector, el( 'div', blockProps, body ) );
                },

                // 动态区块：保存空，前台走 render.php（§F6 之 8）。
                save: function () {
                        return null;
                }
        } );

        /* --------------------------------------------------------------------
         * 2. notion-wp/page-link（F1.2）
         * ----------------------------------------------------------------- */
        registerBlockType( 'notion-wp/page-link', {
                apiVersion: 3,
                title: __( '页面链接', 'notion-wp' ),
                icon: 'admin-links',
                category: 'notion-wp',
                description: __( '链接站内页面或文章，保存 post ID，标题变更后自动更新。', 'notion-wp' ),
                keywords: [ 'link', 'page', __( '链接', 'notion-wp' ), __( '页面', 'notion-wp' ) ],
                supports: { html: false, anchor: true },
                attributes: {
                        postId: { type: 'number', default: 0 },
                        titleSnapshot: { type: 'string', default: '' },
                        variant: { type: 'string', default: 'inline' },
                        showIcon: { type: 'boolean', default: true },
                        showDescription: { type: 'boolean', default: false },
                        target: { type: 'string', default: '_self' }
                },

                edit: function ( props ) {
                        var attributes = props.attributes;
                        var setAttributes = props.setAttributes;
                        var blockProps = useBlockProps( { className: 'nwp-block-page-link' } );

                        var state = useState( { results: [], loading: false } );
                        var data = state[ 0 ];
                        var setData = state[ 1 ];

                        var doSearch = debounce( function ( q ) {
                                if ( ! q || q.length < 1 ) {
                                 setData( { results: [], loading: false } );
                                        return;
                                }
                                setData( { results: [], loading: true } );
                                apiFetch( { path: CFG.restUrl + 'search?q=' + encodeURIComponent( q ) + '&per_page=8' } ).then( function ( results ) {
                                        setData( { results: results || [], loading: false } );
                                } ).catch( function () {
                                        setData( { results: [], loading: false } );
                                } );
                        }, 250 ); // 防抖 250ms（§6.5）。

                        var inspector = el(
                                InspectorControls,
                                {},
                                el(
                                        PanelBody,
                                        { title: __( '链接设置', 'notion-wp' ), initialOpen: true },
                                        el( SelectControl, {
                                                label: T.variant || __( '展示方式', 'notion-wp' ),
                                                value: attributes.variant,
                                                options: [
                                                        { value: 'inline', label: T.inline || __( '行内链接', 'notion-wp' ) },
                                                        { value: 'card', label: T.card || __( '卡片', 'notion-wp' ) }
                                                ],
                                                onChange: function ( value ) {
                                                        setAttributes( { variant: value } );
                                                }
                                        } ),
                                        el( ToggleControl, {
                                                label: T.showIcon || __( '显示图标', 'notion-wp' ),
                                                checked: attributes.showIcon,
                                                onChange: function ( value ) {
                                                        setAttributes( { showIcon: value } );
                                                }
                                        } ),
                                        attributes.variant === 'card' ? el( ToggleControl, {
                                                label: T.showDescription || __( '显示摘要', 'notion-wp' ),
                                                checked: attributes.showDescription,
                                                onChange: function ( value ) {
                                                        setAttributes( { showDescription: value } );
                                                }
                                        } ) : null,
                                        el( ToggleControl, {
                                                label: T.openInNewTab || __( '在新窗口打开', 'notion-wp' ),
                                                checked: attributes.target === '_blank',
                                                onChange: function ( value ) {
                                                        setAttributes( { target: value ? '_blank' : '_self' } );
                                                }
                                        } )
                                )
                        );

                        var body;
                        if ( ! attributes.postId ) {
                                body = el(
                                        'div',
                                        { className: 'nwp-block-picker' },
                                        el( TextControl, {
                                                placeholder: T.searchPages || __( '搜索页面或文章…', 'notion-wp' ),
                                                onChange: doSearch
                                        } ),
                                        data.loading ? el( Spinner, {} ) : null,
                                        ! data.loading && data.results.length === 0 ? el( 'p', { className: 'nwp-block-picker-hint' }, __( '输入关键词搜索站内内容。', 'notion-wp' ) ) : null,
                                        el(
                                                'ul',
                                                { className: 'nwp-search-results' },
                                                ( data.results || [] ).map( function ( item ) {
                                                        return el(
                                                                'li',
                                                                { key: item.id },
                                                                el(
                                                                        Button,
                                                                        {
                                                                                variant: 'tertiary',
                                                                                onClick: function () {
                                                                                        setAttributes( {
                                                                                                postId: item.id,
                                                                                                titleSnapshot: item.title
                                                                                        } );
                                                                                }
                                                                        },
                                                                        ( item.icon ? item.icon + ' ' : '' ) + item.title + '（' + item.typeLabel + '）'
                                                                )
                                                        );
                                                } )
                                        )
                                );
                        } else {
                                body = el(
                                        'div',
                                        { className: 'nwp-block-preview' },
                                        el( ServerSideRender, {
                                                block: 'notion-wp/page-link',
                                                attributes: attributes
                                        } ),
                                        el(
                                                'div',
                                                { className: 'nwp-block-preview-actions' },
                                                el(
                                                        Button,
                                                        {
                                                                variant: 'secondary',
                                                                isSmall: true,
                                                                onClick: function () {
                                                                        setAttributes( { postId: 0, titleSnapshot: '' } );
                                                                }
                                                        },
                                                        T.change || __( '更换', 'notion-wp' )
                                                )
                                        )
                                );
                        }

                        return el( Fragment, {}, inspector, el( 'div', blockProps, body ) );
                },

                save: function () {
                        return null;
                }
        } );

        /* --------------------------------------------------------------------
         * 3. notion-wp/callout（F1.3，InnerBlocks；不嵌套 callout）
         * ----------------------------------------------------------------- */
        registerBlockType( 'notion-wp/callout', {
                apiVersion: 3,
                title: __( '提示块', 'notion-wp' ),
                icon: 'format-aside',
                category: 'notion-wp',
                description: __( '带图标与色调的提示内容，支持折叠。', 'notion-wp' ),
                keywords: [ 'callout', __( '提示', 'notion-wp' ), __( '注意', 'notion-wp' ) ],
                supports: { html: false, anchor: true },
                attributes: {
                        icon: { type: 'string', default: '💡' },
                        tone: { type: 'string', 'default': 'info' },
                        title: { type: 'string', default: '' },
                        collapsible: { type: 'boolean', default: false },
                        defaultOpen: { type: 'boolean', default: true }
                },

                edit: function ( props ) {
                        var attributes = props.attributes;
                        var setAttributes = props.setAttributes;
                        var blockProps = useBlockProps( { className: 'nwp-callout nwp-callout-' + attributes.tone } );

                        var innerBlocksProps = useInnerBlocksProps(
                                { className: 'nwp-callout-body' },
                                {
                                        allowedBlocks: [
                                                'core/paragraph',
                                                'core/heading',
                                                'core/list',
                                                'core/quote',
                                                'core/image',
                                                'core/table',
                                                'core/code',
                                                'core/buttons',
                                                'notion-wp/todo'
                                        ],
                                        renderAppender: wp.blockEditor.InnerBlocks.ButtonBlockAppender
                                }
                        );

                        var inspector = el(
                                InspectorControls,
                                {},
                                el(
                                        PanelBody,
                                        { title: __( '提示设置', 'notion-wp' ), initialOpen: true },
                                        el( TextControl, {
                                                label: T.icon || __( '图标（emoji）', 'notion-wp' ),
                                                value: attributes.icon,
                                                onChange: function ( value ) {
                                                        setAttributes( { icon: value } );
                                                }
                                        } ),
                                        el( SelectControl, {
                                                label: T.tone || __( '色调', 'notion-wp' ),
                                                value: attributes.tone,
                                                options: [
                                                        { value: 'info', label: __( '信息（蓝）', 'notion-wp' ) },
                                                        { value: 'warning', label: __( '注意（黄）', 'notion-wp' ) },
                                                        { value: 'success', label: __( '成功（绿）', 'notion-wp' ) },
                                                        { value: 'danger', label: __( '危险（红）', 'notion-wp' ) },
                                                        { value: 'neutral', label: __( '说明（灰）', 'notion-wp' ) }
                                                ],
                                                onChange: function ( value ) {
                                                        setAttributes( { tone: value } );
                                                }
                                        } ),
                                        el( TextControl, {
                                                label: T.calloutTitle || __( '标题', 'notion-wp' ),
                                                value: attributes.title,
                                                onChange: function ( value ) {
                                                        setAttributes( { title: value } );
                                                }
                                        } ),
                                        el( ToggleControl, {
                                                label: T.collapsible || __( '可折叠', 'notion-wp' ),
                                                checked: attributes.collapsible,
                                                onChange: function ( value ) {
                                                        setAttributes( { collapsible: value } );
                                                }
                                        } ),
                                        attributes.collapsible ? el( ToggleControl, {
                                                label: T.defaultOpen || __( '默认展开', 'notion-wp' ),
                                                checked: attributes.defaultOpen,
                                                onChange: function ( value ) {
                                                        setAttributes( { defaultOpen: value } );
                                                }
                                        } ) : null
                                )
                        );

                        return el(
                                Fragment,
                                {},
                                inspector,
                                el(
                                        'div',
                                        blockProps,
                                        el(
                                                'div',
                                                { className: 'nwp-callout-head' },
                                                el( 'span', { className: 'nwp-callout-icon', 'aria-hidden': true }, attributes.icon || '💡' ),
                                                el( TextControl, {
                                                        className: 'nwp-callout-title-input',
                                                        placeholder: T.calloutTitle || __( '标题', 'notion-wp' ),
                                                        value: attributes.title,
                                                        onChange: function ( value ) {
                                                                setAttributes( { title: value } );
                                                        }
                                                } )
                                        ),
                                        el( 'div', innerBlocksProps )
                                )
                        );
                },

                // 只存内部内容，包装结构由 render.php 输出（F1.3）。
                save: function () {
                        var innerBlocksProps = useInnerBlocksProps.save( { className: 'nwp-callout-body' } );
                        return el( 'div', innerBlocksProps );
                }
        } );

        /* --------------------------------------------------------------------
         * 4. notion-wp/toc（F1.4）
         * ----------------------------------------------------------------- */
        registerBlockType( 'notion-wp/toc', {
                apiVersion: 3,
                title: __( '目录', 'notion-wp' ),
                icon: 'list-view',
                category: 'notion-wp',
                description: __( '根据页面标题自动生成带锚点的目录。', 'notion-wp' ),
                keywords: [ 'toc', __( '目录', 'notion-wp' ), __( '大纲', 'notion-wp' ) ],
                supports: { html: false },
                attributes: {
                        maxLevel: { type: 'number', default: 3 },
                        collapsible: { type: 'boolean', default: false },
                        title: { type: 'string', default: '' },
                        sticky: { type: 'boolean', default: false }
                },

                edit: function ( props ) {
                        var attributes = props.attributes;
                        var setAttributes = props.setAttributes;
                        var blockProps = useBlockProps( { className: 'nwp-block-toc' } );

                        var inspector = el(
                                InspectorControls,
                                {},
                                el(
                                        PanelBody,
                                        { title: __( '目录设置', 'notion-wp' ), initialOpen: true },
                                        el( SelectControl, {
                                                label: T.maxLevel || __( '显示到层级', 'notion-wp' ),
                                                value: attributes.maxLevel,
                                                options: [
                                                        { value: 2, label: 'H2' },
                                                        { value: 3, label: 'H2 + H3' },
                                                        { value: 4, label: 'H2 + H3 + H4' }
                                                ],
                                                onChange: function ( value ) {
                                                        setAttributes( { maxLevel: parseInt( value, 10 ) } );
                                                }
                                        } ),
                                        el( TextControl, {
                                                label: T.tocTitle || __( '标题', 'notion-wp' ),
                                                value: attributes.title,
                                                placeholder: __( '目录', 'notion-wp' ),
                                                onChange: function ( value ) {
                                                        setAttributes( { title: value } );
                                                }
                                        } )
                                )
                        );

                        return el(
                                Fragment,
                                {},
                                inspector,
                                el(
                                        'div',
                                        blockProps,
                                        el( ServerSideRender, {
                                                block: 'notion-wp/toc',
                                                attributes: attributes
                                        } )
                                )
                        );
                },

                save: function () {
                        return null;
                }
        } );

        /* --------------------------------------------------------------------
         * 5. notion-wp/breadcrumb（F1.5）
         * ----------------------------------------------------------------- */
        registerBlockType( 'notion-wp/breadcrumb', {
                apiVersion: 3,
                title: __( '面包屑', 'notion-wp' ),
                icon: 'ellipsis',
                category: 'notion-wp',
                description: __( '自动生成「首页 / 父级 / 当前页面」导航路径。', 'notion-wp' ),
                keywords: [ 'breadcrumb', __( '面包屑', 'notion-wp' ), __( '导航', 'notion-wp' ) ],
                supports: { html: false },
                attributes: {
                        showHome: { type: 'boolean', default: true },
                        homeLabel: { type: 'string', default: '' },
                        separator: { type: 'string', default: '/' },
                        includeCurrent: { type: 'boolean', default: true }
                },

                edit: function ( props ) {
                        var attributes = props.attributes;
                        var setAttributes = props.setAttributes;
                        var blockProps = useBlockProps( { className: 'nwp-block-breadcrumb' } );

                        var inspector = el(
                                InspectorControls,
                                {},
                                el(
                                        PanelBody,
                                        { title: __( '面包屑设置', 'notion-wp' ), initialOpen: true },
                                        el( ToggleControl, {
                                                label: __( '显示首页', 'notion-wp' ),
                                                checked: attributes.showHome,
                                                onChange: function ( value ) {
                                                        setAttributes( { showHome: value } );
                                                }
                                        } ),
                                        el( TextControl, {
                                                label: __( '首页文案', 'notion-wp' ),
                                                value: attributes.homeLabel,
                                                placeholder: __( '首页', 'notion-wp' ),
                                                onChange: function ( value ) {
                                                        setAttributes( { homeLabel: value } );
                                                }
                                        } ),
                                        el( TextControl, {
                                                label: __( '分隔符', 'notion-wp' ),
                                                value: attributes.separator,
                                                onChange: function ( value ) {
                                                        setAttributes( { separator: value } );
                                                }
                                        } ),
                                        el( ToggleControl, {
                                                label: __( '包含当前页', 'notion-wp' ),
                                                checked: attributes.includeCurrent,
                                                onChange: function ( value ) {
                                                        setAttributes( { includeCurrent: value } );
                                                }
                                        } )
                                )
                        );

                        return el(
                                Fragment,
                                {},
                                inspector,
                                el(
                                        'div',
                                        blockProps,
                                        el( ServerSideRender, {
                                                block: 'notion-wp/breadcrumb',
                                                attributes: attributes
                                        } )
                                )
                        );
                },

                save: function () {
                        return null;
                }
        } );

        /* --------------------------------------------------------------------
         * 6. notion-wp/template-button（F1.6）
         * ----------------------------------------------------------------- */
        registerBlockType( 'notion-wp/template-button', {
                apiVersion: 3,
                title: __( '模板按钮', 'notion-wp' ),
                icon: 'playlist-add',
                category: 'notion-wp',
                description: __( '点击插入一组预设内容（会议记录、周报、项目简报）。', 'notion-wp' ),
                keywords: [ 'template', __( '模板', 'notion-wp' ), __( '插入', 'notion-wp' ) ],
                supports: { html: false },
                attributes: {
                        templateSlug: { type: 'string', 'default': 'meeting-notes' },
                        label: { type: 'string', default: '' },
                        icon: { type: 'string', default: '📋' },
                        tone: { type: 'string', default: 'info' },
                        multiple: { type: 'boolean', default: true }
                },

                edit: function ( props ) {
                        var attributes = props.attributes;
                        var setAttributes = props.setAttributes;
                        var blockProps = useBlockProps( { className: 'nwp-block-template-button' } );

                        var inspector = el(
                                InspectorControls,
                                {},
                                el(
                                        PanelBody,
                                        { title: __( '模板按钮设置', 'notion-wp' ), initialOpen: true },
                                        el( SelectControl, {
                                                label: T.template || __( '模板', 'notion-wp' ),
                                                value: attributes.templateSlug,
                                                options: [
                                                        { value: 'meeting-notes', label: T.meetingNotes || __( '会议记录', 'notion-wp' ) },
                                                        { value: 'weekly-report', label: T.weeklyReport || __( '周报', 'notion-wp' ) },
                                                        { value: 'project-brief', label: T.projectBrief || __( '项目简报', 'notion-wp' ) }
                                                ],
                                                onChange: function ( value ) {
                                                        setAttributes( { templateSlug: value } );
                                                }
                                        } ),
                                        el( TextControl, {
                                                label: T.templateLabel || __( '按钮文字', 'notion-wp' ),
                                                value: attributes.label,
                                                placeholder: __( '插入模板', 'notion-wp' ),
                                                onChange: function ( value ) {
                                                        setAttributes( { label: value } );
                                                }
                                        } ),
                                        el( TextControl, {
                                                label: T.icon || __( '图标（emoji）', 'notion-wp' ),
                                                value: attributes.icon,
                                                onChange: function ( value ) {
                                                        setAttributes( { icon: value } );
                                                }
                                        } )
                                )
                        );

                        return el(
                                Fragment,
                                {},
                                inspector,
                                el(
                                        'div',
                                        blockProps,
                                        el(
                                                'div',
                                                { className: 'nwp-template-button-wrap' },
                                                el(
                                                        Button,
                                                        {
                                                                variant: 'primary',
                                                                onClick: function () {
                                                                        // 编辑器内：插入模板内容（插入是复制，F1.6 边界）。
                                                                        var templateMap = {
                                                                                'meeting-notes': 'meeting-notes',
                                                                                'weekly-report': 'weekly-report',
                                                                                'project-brief': 'project-brief'
                                                                        };
                                                                        var slug = templateMap[ attributes.templateSlug ] || 'meeting-notes';
                                                                        apiFetch( {
                                                                                path: CFG.restUrl + 'quick-create',
                                                                                method: 'POST',
                                                                                data: {
                                                                                        title: ( T.template || __( '模板', 'notion-wp' ) ) + ' - ' + slug,
                                                                                        post_type: 'post',
                                                                                        status: 'draft',
                                                                                        template: slug
                                                                                }
                                                                        } ).then( function ( response ) {
                                                                                window.alert( response.message ); // 创建草稿供查看/编辑（简单可靠的编辑器内反馈）。
                                                                        } ).catch( function ( error ) {
                                                                                window.alert( ( error && error.message ) || __( '操作失败，请重试。', 'notion-wp' ) );
                                                                        } );
                                                                }
                                                        },
                                                        ( attributes.icon ? attributes.icon + ' ' : '' ) + ( attributes.label || __( '插入模板', 'notion-wp' ) )
                                                ),
                                                el( 'p', { className: 'nwp-template-button-hint' }, __( '在编辑器中点击可插入模板内容；前台仅展示。', 'notion-wp' ) )
                                        )
                                )
                        );
                },

                save: function () {
                        return null;
                }
        } );

        /* --------------------------------------------------------------------
         * 7. notion-wp/todo（F1.7）
         * ----------------------------------------------------------------- */
        registerBlockType( 'notion-wp/todo', {
                apiVersion: 3,
                title: __( '待办', 'notion-wp' ),
                icon: 'yes-alt',
                category: 'notion-wp',
                description: __( '可勾选的待办事项，勾选状态持久保存。', 'notion-wp' ),
                keywords: [ 'todo', 'task', __( '待办', 'notion-wp' ), __( '任务', 'notion-wp' ) ],
                supports: { html: false, anchor: true },
                attributes: {
                        id: { type: 'string', default: '' },
                        text: { type: 'string', default: '' },
                        checked: { type: 'boolean', default: false },
                        dueDate: { type: 'string', default: '' },
                        assignee: { type: 'number', default: 0 },
                        locked: { type: 'boolean', default: false }
                },

                edit: function ( props ) {
                        var attributes = props.attributes;
                        var setAttributes = props.setAttributes;
                        var blockProps = useBlockProps( { className: 'nwp-todo' + ( attributes.checked ? ' is-checked' : '' ) } );

                        // 自动生成唯一 id（同一 id 不能重复，F1.7）。
                        useEffect( function () {
                                if ( ! attributes.id ) {
                                        setAttributes( {
                                                id: 'td-' + Date.now().toString( 36 ) + '-' + Math.random().toString( 36 ).slice( 2, 8 )
                                        } );
                                }
                        }, [] );

                        var inspector = el(
                                InspectorControls,
                                {},
                                el(
                                        PanelBody,
                                        { title: __( '待办设置', 'notion-wp' ), initialOpen: false },
                                        el( TextControl, {
                                                label: T.dueDate || __( '截止日期（可选）', 'notion-wp' ),
                                                type: 'date',
                                                value: attributes.dueDate,
                                                onChange: function ( value ) {
                                                        setAttributes( { dueDate: value } );
                                                }
                                        } )
                                )
                        );

                        return el(
                                Fragment,
                                {},
                                inspector,
                                el(
                                        'div',
                                        blockProps,
                                        el(
                                                'label',
                                                { className: 'nwp-todo-label' },
                                                el( 'input', {
                                                        type: 'checkbox',
                                                        className: 'nwp-todo-checkbox',
                                                        checked: !! attributes.checked,
                                                        onChange: function ( event ) {
                                                                setAttributes( { checked: event.target.checked } );
                                                        }
                                                } ),
                                                el( RichText, {
                                                        className: 'nwp-todo-text',
                                                        tagName: 'span',
                                                        placeholder: T.todoText || __( '待办内容…', 'notion-wp' ),
                                                        value: attributes.text,
                                                        onChange: function ( value ) {
                                                                setAttributes( { text: value } );
                                                        }
                                                } )
                                        ),
                                        attributes.dueDate ? el( 'time', { className: 'nwp-todo-due', dateTime: attributes.dueDate }, attributes.dueDate ) : null
                                )
                        );
                },

                save: function () {
                        return null;
                }
        } );
} )( window.wp );
