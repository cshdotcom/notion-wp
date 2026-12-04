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
        var TextareaControl = wp.components.TextareaControl;
        var CheckboxControl = wp.components.CheckboxControl;
        var registerBlockVariation = wp.blocks.registerBlockVariation;
        var registerBlockStyle = wp.blocks.registerBlockStyle;
        var createBlock = wp.blocks.createBlock;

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
                transforms: {
                        from: [
                                {
                                        type: 'block',
                                        blocks: [ 'core/quote' ],
                                        transform: function ( attrs, innerBlocks ) {
                                                return createBlock( 'notion-wp/callout', { tone: 'neutral', icon: '❝', title: window.wp.i18n.__( '引用', 'notion-wp' ) }, innerBlocks );
                                        }
                                },
                                {
                                        type: 'block',
                                        blocks: [ 'core/paragraph' ],
                                        transform: function ( attrs ) {
                                                return createBlock( 'notion-wp/callout', {}, [ createBlock( 'core/paragraph', { content: attrs.content } ) ] );
                                        }
                                }
                        ],
                        to: [
                                {
                                        type: 'block',
                                        blocks: [ 'core/quote' ],
                                        transform: function ( attrs, innerBlocks ) {
                                                return createBlock( 'core/quote', {}, innerBlocks );
                                        }
                                }
                        ]
                },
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

/**
 * Notion WP 2.0 区块扩展：bookmark / whiteboard / math + 变体 + 样式 + 转换。
 *
 * 由 scripts/append-blocks.py 生成并入 assets/js/blocks.js 尾部
 * （IIFE 内、依赖前置声明已就位）。此文件是开发视图，构建即拼接。
 */
/* global wp, NWP_BLOCKS */

// ---------------- 书签区块（F-0230） ----------------
registerBlockType( 'notion-wp/bookmark', {
	title: T.bookmarkTitle || __( '书签', 'notion-wp' ),
	description: T.bookmarkDesc || __( '网页书签卡片：自动抓取标题、摘要与预览图。', 'notion-wp' ),
	icon: el( 'span', { 'aria-hidden': true }, '🔗' ),
	keywords: [ 'bookmark', 'link', '书签' ],
	attributes: {
		url: { type: 'string', default: '' },
		title: { type: 'string', default: '' },
		description: { type: 'string', default: '' },
		image: { type: 'string', default: '' },
		showImage: { type: 'boolean', default: true },
		compact: { type: 'boolean', default: false },
		newTab: { type: 'boolean', default: false }
	},
	edit: function ( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = useBlockProps( { className: 'nwp-block-bookmark' } );

		function fetchMeta() {
			if ( ! attributes.url ) {
				return;
			}
			apiFetch( { path: 'notion-wp/v1/bookmark-meta?url=' + encodeURIComponent( attributes.url ) } )
				.then( function ( meta ) {
					setAttributes( {
						title: meta.title || '',
						description: meta.description || '',
						image: meta.image || ''
					} );
				} )
				.catch( function () {
					setAttributes( { title: attributes.title || attributes.url } );
				} );
		}

		var inspector = el(
			InspectorControls,
			{},
			el(
				PanelBody,
				{ title: __( '书签设置', 'notion-wp' ), initialOpen: true },
				el( TextControl, {
					label: __( '链接', 'notion-wp' ),
					type: 'url',
					value: attributes.url,
					onChange: function ( value ) {
						setAttributes( { url: value } );
					},
					onBlur: fetchMeta
				} ),
				el( Button, {
					variant: 'secondary',
					isSmall: true,
					onClick: fetchMeta
				}, __( '重新抓取', 'notion-wp' ) ),
				el( ToggleControl, {
					label: __( '显示预览图', 'notion-wp' ),
					checked: attributes.showImage,
					onChange: function ( value ) {
						setAttributes( { showImage: value } );
					}
				} ),
				el( ToggleControl, {
					label: __( '紧凑模式', 'notion-wp' ),
					checked: attributes.compact,
					onChange: function ( value ) {
						setAttributes( { compact: value } );
					}
				} ),
				el( ToggleControl, {
					label: __( '在新窗口打开', 'notion-wp' ),
					checked: attributes.newTab,
					onChange: function ( value ) {
						setAttributes( { newTab: value } );
					}
				} )
			)
		);

		var preview = attributes.url ? el(
			'div',
			{ className: 'nwp-bookmark' + ( attributes.compact ? ' nwp-bookmark-compact' : '' ) + ( attributes.showImage && attributes.image ? ' has-image' : '' ) },
			el(
				'a',
				{ className: 'nwp-bookmark-link', href: attributes.url, onClick: function ( e ) { e.preventDefault(); } },
				attributes.showImage && attributes.image ? el( 'span', {
					className: 'nwp-bookmark-image',
					style: { backgroundImage: 'url(' + attributes.image + ')' }
				} ) : null,
				el(
					'span',
					{ className: 'nwp-bookmark-body' },
					attributes.title ? el( 'span', { className: 'nwp-bookmark-title' }, attributes.title ) : null,
					attributes.description ? el( 'span', { className: 'nwp-bookmark-description' }, attributes.description ) : null,
					el( 'span', { className: 'nwp-bookmark-domain' }, attributes.url.replace( /^https?:\/\/(www\.)?/, '' ).split( '/' )[ 0 ] )
				)
			)
		) : el( 'div', { className: 'nwp-block-placeholder' }, T.bookmarkPlaceholder || __( '粘贴一个链接作为书签。', 'notion-wp' ) );

		return el( Fragment, {}, inspector, el( 'div', blockProps, preview ) );
	},
	save: function () {
		return null;
	}
} );

// ---------------- 公式区块（KaTeX，F-0088） ----------------
registerBlockType( 'notion-wp/math', {
	title: T.mathTitle || __( '公式', 'notion-wp' ),
	description: T.mathDesc || __( 'LaTeX 数学公式，本地 KaTeX 渲染。', 'notion-wp' ),
	icon: el( 'span', { 'aria-hidden': true }, '∑' ),
	keywords: [ 'math', 'latex', 'katex', '公式' ],
	attributes: {
		expression: { type: 'string', default: '' },
		display: { type: 'boolean', default: true },
		source: { type: 'string', default: '' }
	},
	edit: function ( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = useBlockProps( { className: 'nwp-block-math' } );
		var ref = wp.element.useRef( null );

		wp.element.useEffect( function () {
			if ( ref.current && window.katex && attributes.expression ) {
				try {
					window.katex.render( attributes.expression, ref.current, {
						displayMode: attributes.display,
						throwOnError: false
					} );
				} catch ( e ) {
					ref.current.textContent = attributes.expression;
				}
			}
		}, [ attributes.expression, attributes.display ] );

		var inspector = el(
			InspectorControls,
			{},
			el(
				PanelBody,
				{ title: __( '公式设置', 'notion-wp' ), initialOpen: true },
				el( ToggleControl, {
					label: __( '独立成行（关闭 = 行内样式）', 'notion-wp' ),
					checked: attributes.display,
					onChange: function ( value ) {
						setAttributes( { display: value } );
					}
				} ),
				el( TextControl, {
					label: __( '备注（screen reader 可见）', 'notion-wp' ),
					value: attributes.source,
					onChange: function ( value ) {
						setAttributes( { source: value } );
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
				el( TextareaControl, {
					className: 'nwp-math-input',
					rows: 2,
					placeholder: 'E = mc^2',
					value: attributes.expression,
					onChange: function ( value ) {
						setAttributes( { expression: value } );
					}
				} ),
				el( 'div', { className: 'nwp-math-preview', ref: ref } )
			)
		);
	},
	save: function () {
		return null;
	}
} );

// ---------------- 白板区块（canvas 编辑器 + 服务端 SVG 同构渲染） ----------------
var WB_COLORS = [ 'yellow', 'blue', 'green', 'pink', 'purple', 'gray' ];
var WB_PALETTE = {
	yellow: '#fef3c7', blue: '#dbeafe', green: '#dcfce7',
	pink: '#fce7f3', purple: '#ede9fe', gray: '#f3f4f6'
};

registerBlockType( 'notion-wp/whiteboard', {
	title: T.whiteboardTitle || __( '白板', 'notion-wp' ),
	description: T.whiteboardDesc || __( '自由画布：便签、图形、手绘、连接线。', 'notion-wp' ),
	icon: el( 'span', { 'aria-hidden': true }, '🎨' ),
	keywords: [ 'whiteboard', 'canvas', '白板', '便签' ],
	attributes: {
		data: { type: 'string', default: '' },
		width: { type: 'number', default: 1200 },
		height: { type: 'number', default: 720 },
		background: { type: 'string', default: 'grid' }
	},
	edit: function ( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var blockProps = useBlockProps( { className: 'nwp-block-whiteboard' } );

		var state = wp.element.useState( function () {
			try {
				var parsed = JSON.parse( attributes.data || '{}' );
				return { elements: Array.isArray( parsed.elements ) ? parsed.elements : [] };
			} catch ( e ) {
				return { elements: [] };
			}
		} );
		var board = state[ 0 ];
		var setBoard = state[ 1 ];

		var ui = wp.element.useState( {
			tool: 'select',
			color: 'yellow',
			selected: -1,
			drawing: null,
			linkFrom: null,
			editingText: null
		} );
		var uiState = ui[ 0 ];
		var setUi = ui[ 1 ];

		var history = wp.element.useRef( [ attributes.data || '{"elements":[]}' ] );
		var svgRef = wp.element.useRef( null );

		function commit( nextElements, skipHistory ) {
			var payload = JSON.stringify( { elements: nextElements } );
			setBoard( { elements: nextElements } );
			setAttributes( { data: payload } );
			if ( ! skipHistory ) {
				history.current.push( payload );
				if ( history.current.length > 50 ) {
					history.current.shift();
				}
			}
		}

		function undo() {
			if ( history.current.length < 2 ) {
				return;
			}
			history.current.pop();
			var prev = history.current[ history.current.length - 1 ];
			try {
				setBoard( JSON.parse( prev ) );
				setAttributes( { data: prev } );
				setUi( { tool: 'select', color: uiState.color, selected: -1, drawing: null, linkFrom: null, editingText: null } );
			} catch ( e ) {}
		}

		function pointFromEvent( event ) {
			var rect = svgRef.current.getBoundingClientRect();
			return {
				x: ( event.clientX - rect.left ) / rect.width * attributes.width,
				y: ( event.clientY - rect.top ) / rect.height * attributes.height
			};
		}

		function autoSide( fromEl, toEl ) {
			var fx = fromEl.x + ( fromEl.w || 0 ) / 2;
			var tx = toEl.x + ( toEl.w || 0 ) / 2;
			return tx >= fx ? [ 'right', 'left' ] : [ 'left', 'right' ];
		}

		function onPointerDown( event ) {
			if ( 'pen' === uiState.tool ) {
				var p = pointFromEvent( event );
				setUi( Object.assign( {}, uiState, {
					drawing: { type: 'path', points: [ [ p.x, p.y ] ], stroke: '#374151' }
				} ) );
				return;
			}
			if ( 'note' === uiState.tool || 'rect' === uiState.tool || 'ellipse' === uiState.tool || 'text' === uiState.tool ) {
				var pt = pointFromEvent( event );
				var preset = {
					note: { w: 180, h: 120, text: '' },
					rect: { w: 160, h: 100, text: '' },
					ellipse: { w: 140, h: 100, text: '' },
					text: { w: 200, h: 40, text: T.whiteboardText || '文字' }
				}[ uiState.tool ];
				var el1 = Object.assign( {
					type: uiState.tool,
					x: pt.x - preset.w / 2,
					y: pt.y - preset.h / 2,
					color: uiState.color
				}, preset );
				var next = board.elements.concat( [ el1 ] );
				commit( next );
				setUi( Object.assign( {}, uiState, { tool: 'select', selected: next.length - 1, editingText: ( 'note' === uiState.tool || 'text' === uiState.tool ) ? next.length - 1 : null } ) );
				return;
			}
			if ( 'arrow' === uiState.tool ) {
				// 命中检测：找点中的元素。
				var pt2 = pointFromEvent( event );
				var hit = -1;
				board.elements.forEach( function ( item, i ) {
					if ( 'arrow' === item.type ) {
						return;
					}
					if ( pt2.x >= item.x && pt2.x <= item.x + ( item.w || 0 ) && pt2.y >= item.y && pt2.y <= item.y + ( item.h || 0 ) ) {
						hit = i;
					}
				} );
				if ( hit < 0 ) {
					return;
				}
				if ( null === uiState.linkFrom ) {
					setUi( Object.assign( {}, uiState, { linkFrom: hit } ) );
				} else if ( hit !== uiState.linkFrom ) {
					var a = board.elements[ uiState.linkFrom ];
					var b = board.elements[ hit ];
					var sides = autoSide( a, b );
					commit( board.elements.concat( [ {
						type: 'arrow',
						from: { id: uiState.linkFrom, side: sides[ 0 ] },
						to: { id: hit, side: sides[ 1 ] }
					} ] ) );
					setUi( Object.assign( {}, uiState, { linkFrom: null, tool: 'select' } ) );
				}
				return;
			}
			// select：命中元素 → 拖动状态。
			var pt3 = pointFromEvent( event );
			var hitEl = -1;
			board.elements.forEach( function ( item, i ) {
				if ( 'arrow' === item.type ) {
					return;
				}
				if ( pt3.x >= item.x && pt3.x <= item.x + ( item.w || 0 ) && pt3.y >= item.y && pt3.y <= item.y + ( item.h || 0 ) ) {
					hitEl = i;
				}
			} );
			setUi( Object.assign( {}, uiState, {
				selected: hitEl,
				dragging: hitEl >= 0 ? { index: hitEl, offsetX: pt3.x - board.elements[ hitEl ].x, offsetY: pt3.y - board.elements[ hitEl ].y } : null
			} ) );
		}

		function onPointerMove( event ) {
			if ( uiState.drawing && 'path' === uiState.drawing.type ) {
				var p = pointFromEvent( event );
				var pts = uiState.drawing.points.concat( [ [ p.x, p.y ] ] );
				setUi( Object.assign( {}, uiState, { drawing: { type: 'path', points: pts, stroke: uiState.drawing.stroke } } ) );
				return;
			}
			if ( uiState.dragging ) {
				var pt = pointFromEvent( event );
				var next = board.elements.slice();
				var el0 = Object.assign( {}, next[ uiState.dragging.index ], {
					x: pt.x - uiState.dragging.offsetX,
					y: pt.y - uiState.dragging.offsetY
				} );
				next[ uiState.dragging.index ] = el0;
				commit( next, true );
			}
		}

		function onPointerUp() {
			if ( uiState.drawing && uiState.drawing.points && uiState.drawing.points.length > 2 ) {
				commit( board.elements.concat( [ uiState.drawing ] ) );
			}
			if ( uiState.dragging ) {
				commit( board.elements );
			}
			setUi( Object.assign( {}, uiState, { drawing: null, dragging: null } ) );
		}

		function deleteSelected() {
			if ( uiState.selected < 0 ) {
				return;
			}
			commit( board.elements.filter( function ( _, i ) {
				return i !== uiState.selected;
			} ) );
			setUi( Object.assign( {}, uiState, { selected: -1, editingText: null } ) );
		}

		function anchor( element, side ) {
			var w = element.w || 0;
			var h = element.h || 0;
			switch ( side ) {
				case 'right': return { x: element.x + w, y: element.y + h / 2 };
				case 'top': return { x: element.x + w / 2, y: element.y };
				case 'bottom': return { x: element.x + w / 2, y: element.y + h };
				default: return { x: element.x, y: element.y + h / 2 };
			}
		}

		function renderElement( element, i ) {
			var color = WB_PALETTE[ element.color ] || '#f3f4f6';
			var isSel = i === uiState.selected;
			switch ( element.type ) {
				case 'note':
					return el(
						'g',
						{ key: i },
						el( 'rect', { x: element.x, y: element.y, width: element.w, height: element.h, rx: 3, fill: color, stroke: isSel ? '#2563eb' : '#d1d5db', strokeWidth: isSel ? 2 : 1 } ),
						el( 'foreignObject', { x: element.x + 8, y: element.y + 8, width: Math.max( 0, element.w - 16 ), height: Math.max( 0, element.h - 16 ) },
							el( 'div', { xmlns: 'http://www.w3.org/1999/xhtml', className: 'nwpwb-note-text' }, element.text || '' )
						)
					);
				case 'rect':
					return el( 'g', { key: i },
						el( 'rect', { x: element.x, y: element.y, width: element.w, height: element.h, rx: 4, fill: color, fillOpacity: 0.75, stroke: isSel ? '#2563eb' : '#9ca3af', strokeWidth: 1.5 } ),
						element.text ? el( 'text', { x: element.x + element.w / 2, y: element.y + element.h / 2 + 5, className: 'nwpwb-text', textAnchor: 'middle' }, element.text ) : null
					);
				case 'ellipse':
					return el( 'g', { key: i },
						el( 'ellipse', { cx: element.x + element.w / 2, cy: element.y + element.h / 2, rx: element.w / 2, ry: element.h / 2, fill: color, fillOpacity: 0.75, stroke: isSel ? '#2563eb' : '#9ca3af', strokeWidth: 1.5 } ),
						element.text ? el( 'text', { x: element.x + element.w / 2, y: element.y + element.h / 2 + 5, className: 'nwpwb-text', textAnchor: 'middle' }, element.text ) : null
					);
				case 'text':
					return el( 'text', { key: i, x: element.x, y: element.y + 18, className: 'nwpwb-text nwpwb-text-free' }, element.text || '' );
				case 'path':
					return el( 'path', { key: i, d: element.points.map( function ( pt, idx ) { return ( 0 === idx ? 'M' : 'L' ) + pt[ 0 ] + ' ' + pt[ 1 ]; } ).join( ' ' ), fill: 'none', stroke: element.stroke || '#374151', strokeWidth: 2.5, strokeLinecap: 'round', strokeLinejoin: 'round' } );
				case 'arrow':
					var fromEl = board.elements[ element.from.id ];
					var toEl = board.elements[ element.to.id ];
					if ( ! fromEl || ! toEl ) {
						return null;
					}
					var a = anchor( fromEl, element.from.side );
					var b = anchor( toEl, element.to.side );
					var mx = a.x + ( b.x > a.x ? 24 : -24 );
					var d = 'M' + a.x + ' ' + a.y + ' L' + mx + ' ' + a.y + ' L' + mx + ' ' + b.y + ' L' + b.x + ' ' + b.y;
					var head = b.x >= a.x ? 'M' + b.x + ' ' + b.y + ' l-9 -5 l0 10 z' : 'M' + b.x + ' ' + b.y + ' l9 -5 l0 10 z';
					return el( 'g', { key: i, className: 'nwpwb-arrow' },
						el( 'path', { d: d, fill: 'none', stroke: '#6b7280', strokeWidth: 2 } ),
						el( 'path', { d: head, fill: '#6b7280' } )
					);
				default:
					return null;
			}
		}

		var tools = [
			[ 'select', '⇱' ], [ 'note', '🗒' ], [ 'text', '𝐓' ], [ 'rect', '▭' ],
			[ 'ellipse', '◯' ], [ 'pen', '✎' ], [ 'arrow', '→' ]
		];

		var editingEl = null !== uiState.editingText ? board.elements[ uiState.editingText ] : null;

		var inspector = el(
			InspectorControls,
			{},
			el(
				PanelBody,
				{ title: __( '白板设置', 'notion-wp' ), initialOpen: false },
				el( SelectControl, {
					label: __( '背景', 'notion-wp' ),
					value: attributes.background,
					options: [
						{ value: 'grid', label: __( '网格', 'notion-wp' ) },
						{ value: 'dots', label: __( '圆点', 'notion-wp' ) },
						{ value: 'plain', label: __( '空白', 'notion-wp' ) }
					],
					onChange: function ( value ) {
						setAttributes( { background: value } );
					}
				} ),
				el( Button, {
					variant: 'secondary',
					isSmall: true,
					onClick: undo
				}, __( '撤销', 'notion-wp' ) ),
				' ',
				el( Button, {
					variant: 'secondary',
					isSmall: true,
					onClick: deleteSelected
				}, __( '删除选中', 'notion-wp' ) )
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
					{ className: 'nwpwb-toolbar', role: 'toolbar', 'aria-label': __( '白板工具', 'notion-wp' ) },
					tools.map( function ( pair ) {
						return el( 'button', {
							key: pair[ 0 ],
							type: 'button',
							className: 'nwpwb-tool' + ( uiState.tool === pair[ 0 ] ? ' is-active' : '' ),
							'aria-pressed': uiState.tool === pair[ 0 ],
							title: pair[ 0 ],
							onClick: function () {
								setUi( Object.assign( {}, uiState, { tool: pair[ 0 ], linkFrom: null } ) );
							}
						}, pair[ 1 ] );
					} ),
					el( 'span', { className: 'nwpwb-colors' }, WB_COLORS.map( function ( c ) {
						return el( 'button', {
							key: c,
							type: 'button',
							className: 'nwpwb-color' + ( uiState.color === c ? ' is-active' : '' ),
							style: { background: WB_PALETTE[ c ] },
							'aria-label': c,
							onClick: function () {
								setUi( Object.assign( {}, uiState, { color: c } ) );
							}
						} );
					} ) ),
					null !== uiState.linkFrom ? el( 'span', { className: 'nwpwb-hint' }, __( '点击目标元素完成连接', 'notion-wp' ) ) : null
				),
				el(
					'svg',
					{
						ref: svgRef,
						className: 'nwpwb-canvas bg-' + attributes.background,
						viewBox: '0 0 ' + attributes.width + ' ' + attributes.height,
						role: 'application',
						'aria-label': __( '白板画布', 'notion-wp' ),
						onPointerDown: onPointerDown,
						onPointerMove: onPointerMove,
						onPointerUp: onPointerUp,
						onPointerLeave: onPointerUp,
						style: { touchAction: 'none' }
					},
					board.elements.map( renderElement ),
					uiState.drawing ? renderElement( uiState.drawing, -1 ) : null
				),
				editingEl ? el( 'textarea', {
					className: 'nwpwb-text-editor',
					value: editingEl.text || '',
					placeholder: __( '输入文字…', 'notion-wp' ),
					onChange: function ( event ) {
						var next = board.elements.slice();
						next[ uiState.editingText ] = Object.assign( {}, editingEl, { text: event.target.value } );
						commit( next, true );
					},
					onBlur: function () {
						commit( board.elements );
						setUi( Object.assign( {}, uiState, { editingText: null } ) );
					},
					style: {
						left: ( editingEl.x / attributes.width * 100 ) + '%',
						top: ( editingEl.y / attributes.height * 100 ) + '%',
						width: ( ( editingEl.w || 200 ) / attributes.width * 100 ) + '%'
					}
				} ) : null
			)
		);
	},
	save: function () {
		return null;
	}
} );

// ---------------- 区块变体（F-0064：同一区块的快捷预设） ----------------
if ( registerBlockVariation ) {
	[
		{ name: 'info', title: __( '提示 · 信息', 'notion-wp' ), icon: '💡', tone: 'info', iconEmoji: '💡' },
		{ name: 'warning', title: __( '提示 · 注意', 'notion-wp' ), icon: '⚠️', tone: 'warning', iconEmoji: '⚠️' },
		{ name: 'success', title: __( '提示 · 成功', 'notion-wp' ), icon: '✅', tone: 'success', iconEmoji: '✅' },
		{ name: 'danger', title: __( '提示 · 危险', 'notion-wp' ), icon: '⛔', tone: 'danger', iconEmoji: '⛔' },
		{ name: 'quote', title: __( '提示 · 引用', 'notion-wp' ), icon: '❝', tone: 'neutral', iconEmoji: '❝' }
	].forEach( function ( preset ) {
		registerBlockVariation( 'notion-wp/callout', {
			name: preset.name,
			title: preset.title,
			icon: el( 'span', { 'aria-hidden': true }, preset.icon ),
			attributes: { tone: preset.tone, icon: preset.iconEmoji },
			isDefault: 'info' === preset.name
		} );
	} );
}

// ---------------- 区块样式（F-0065：外观切换） ----------------
if ( registerBlockStyle ) {
	registerBlockStyle( 'notion-wp/callout', [
		{ name: 'default', label: __( '默认', 'notion-wp' ), isDefault: true },
		{ name: 'outline', label: __( '描边', 'notion-wp' ) },
		{ name: 'solid', label: __( '实底', 'notion-wp' ) },
		{ name: 'sticky', label: __( '便签', 'notion-wp' ) }
	] );
	registerBlockStyle( 'notion-wp/database', [
		{ name: 'default', label: __( '默认', 'notion-wp' ), isDefault: true },
		{ name: 'borderless', label: __( '无边框', 'notion-wp' ) },
		{ name: 'shadow', label: __( '浮起', 'notion-wp' ) }
	] );
}

/* 区块转换在 blocks.js 的 callout 注册中直接声明（transforms 字段）。 */

} )( window.wp );
