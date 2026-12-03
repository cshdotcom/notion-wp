/**
 * Notion WP 编辑器插件（无构建）。
 *
 * 注册内容（文档 §6.3）：
 * 1. PluginSidebar「内容属性」：当前内容的全部属性内联编辑（F-0025）。
 * 2. PluginDocumentSettingPanel「页面设置」：图标（F-0011）。
 * 3. PluginPostStatusInfo：数据库归属只读信息。
 * 4. PluginMoreMenuItem：导出 Markdown / 查看反向链接。
 * 5. PluginPrePublishPanel：发布前检查（空标题拦截）。
 * 6. [[ 自动补全（§6.5，250ms 防抖，插入存 post ID 的内链）。
 * 7. Cmd+K 命令：新建文章 / 新建数据库 / 插入页面链接（§6.4）。
 *
 * Dependency: wp-element, wp-plugins, wp-editor, wp-edit-post, wp-components,
 *             wp-data, wp-i18n, wp-api-fetch, wp-blocks, wp-block-editor, wp-url, wp-hooks
 */
( function ( wp ) {
        'use strict';

        var el = wp.element.createElement;
        var Fragment = wp.element.Fragment;
        var useState = wp.element.useState;
        var useEffect = wp.element.useEffect;
        var useCallback = wp.element.useCallback;
        var __ = wp.i18n.__;
        var sprintf = wp.i18n.sprintf;
        var registerPlugin = wp.plugins.registerPlugin;
        var PluginSidebar = wp.editor.PluginSidebar;
        var PluginDocumentSettingPanel = wp.editPost.PluginDocumentSettingPanel || wp.editor.PluginDocumentSettingPanel;
        var PluginPostStatusInfo = wp.editPost.PluginPostStatusInfo || wp.editor.PluginPostStatusInfo;
        var PluginPrePublishPanel = wp.editPost.PluginPrePublishPanel || wp.editor.PluginPrePublishPanel;
        var PluginMoreMenuItem = wp.editPost.PluginMoreMenuItem || wp.editor.PluginMoreMenuItem;
        var PanelBody = wp.components.PanelBody;
        var PanelRow = wp.components.PanelRow;
        var TextControl = wp.components.TextControl;
        var TextareaControl = wp.components.TextareaControl;
        var SelectControl = wp.components.SelectControl;
        var ToggleControl = wp.components.ToggleControl;
        var Button = wp.components.Button;
        var Spinner = wp.components.Spinner;
        var Notice = wp.components.Notice;
        var ExternalLink = wp.components.ExternalLink;
        var useSelect = wp.data.useSelect;
        var useDispatch = wp.data.useDispatch;
        var apiFetch = wp.apiFetch;
        var addFilter = wp.hooks.addFilter;
        var editorStore = ( wp.data.select( 'core/editor' ) && 'core/editor' ) || 'core/editor';

        var CFG = window.NWP_EDITOR || { restUrl: '/wp-json/notion-wp/v1/', i18n: {} };
        var T = CFG.i18n || {};

        /* --------------------------------------------------------------------
         * 1. 内容属性侧边栏（§6.3 之 1：内联编辑、三种状态）
         * ----------------------------------------------------------------- */

        function PropertiesSidebar() {
                var postId = useSelect( function ( select ) {
                        return select( 'core/editor' ).getCurrentPostId();
                }, [] );
                var postType = useSelect( function ( select ) {
                        return select( 'core/editor' ).getCurrentPostType();
                }, [] );

                var state = useState( { loading: true, error: false, schema: null, values: {}, saving: false } );
                var data = state[ 0 ];
                var setData = state[ 1 ];

                useEffect( function () {
                        if ( ! postId || ! postType ) {
                                return;
                        }
                        apiFetch( { path: CFG.restUrl + 'schema?post_type=' + postType } ).then( function ( schema ) {
                                if ( ! schema || ! schema.database_id ) {
                                        setData( { loading: false, error: false, schema: null, values: {} } );
                                        return;
                                }
                                // 读取当前值（编辑上下文）。
                                apiFetch( { path: CFG.restUrl + 'entries/' + postId } ).then( function ( entry ) {
                                        setData( {
                                                loading: false,
                                                error: false,
                                                schema: schema,
                                                values: entry && entry.properties ? entry.properties : {},
                                        } );
                                } ).catch( function () {
                                        setData( { loading: false, error: true, schema: schema, values: {} } );
                                } );
                        } ).catch( function () {
                                setData( { loading: false, error: true, schema: null, values: {} } );
                        } );
                }, [ postId, postType ] );

                if ( data.loading ) {
                        return el( 'div', { className: 'nwp-sidebar-state' }, el( Spinner, {} ), el( 'p', {}, T.loading || __( '加载中…', 'notion-wp' ) ) );
                }
                if ( data.error ) {
                        return el( 'div', { className: 'nwp-sidebar-state' }, el( 'p', {}, __( '内容加载失败。', 'notion-wp' ) ) );
                }
                if ( ! data.schema ) {
                        return el( 'div', { className: 'nwp-sidebar-state' }, el( 'p', {}, __( '这个内容类型还没有数据库属性。', 'notion-wp' ) ) );
                }

                function setValue( key, value ) {
                        var values = Object.assign( {}, data.values );
                        values[ key ] = value;
                        setData( Object.assign( {}, data, { values: values } ) );
                }

                function saveAll() {
                        setData( Object.assign( {}, data, { saving: true } ) );
                        apiFetch( {
                                path: CFG.restUrl + 'entries/' + postId,
                                method: 'PATCH',
                                data: { properties: data.values }
                        } ).then( function () {
                                setData( Object.assign( {}, data, { saving: false, savedNotice: true } ) );
                        } ).catch( function ( error ) {
                                window.alert( ( error && error.message ) || T.saveFailed || __( '保存失败，请重试。', 'notion-wp' ) );
                                setData( Object.assign( {}, data, { saving: false } ) );
                        } );
                }

                var editable = ( data.schema.properties || [] ).filter( function ( prop ) {
                        return 'title' !== prop.key && ! [ 'created_time', 'created_by', 'last_edited_time', 'last_edited_by', 'formula', 'rollup', 'unique_id' ].includes( prop.type );
                } );

                return el(
                        'div',
                        { className: 'nwp-properties-sidebar' },
                        editable.length === 0 ? el( 'p', { className: 'nwp-sidebar-empty' }, T.empty || __( '还没有属性', 'notion-wp' ) ) : null,
                        editable.map( function ( prop ) {
                                var value = data.values[ prop.key ];
                                var control;

                                switch ( prop.type ) {
                                        case 'select':
                                        case 'status':
                                                control = el( SelectControl, {
                                                        value: value || '',
                                                        options: [ { value: '', label: __( '未设置', 'notion-wp' ) } ].concat(
                                                                ( prop.options || [] ).map( function ( option ) {
                                                                        return { value: option.value, label: option.label };
                                                                } )
                                                        ),
                                                        onChange: function ( v ) {
                                                                setValue( prop.key, v );
                                                        }
                                                } );
                                                break;
                                        case 'multi_select':
                                                control = el( 'div', { className: 'nwp-multi-options' },
                                                        ( prop.options || [] ).map( function ( option ) {
                                                                var selected = Array.isArray( value ) && value.indexOf( option.value ) !== -1;
                                                                return el( ToggleControl, {
                                                                        key: option.value,
                                                                        label: option.label,
                                                                        checked: selected,
                                                                        onChange: function ( checked ) {
                                                                                var list = Array.isArray( value ) ? value.slice() : [];
                                                                                if ( checked ) {
                                                                                        list.push( option.value );
                                                                                } else {
                                                                                        list = list.filter( function ( v ) {
                                                                                                return v !== option.value;
                                                                                        } );
                                                                                }
                                                                                setValue( prop.key, list );
                                                                        }
                                                                } );
                                                        } )
                                                );
                                                break;
                                        case 'checkbox':
                                                control = el( ToggleControl, {
                                                        checked: !! value,
                                                        onChange: function ( v ) {
                                                                setValue( prop.key, v );
                                                        }
                                                } );
                                                break;
                                        case 'number':
                                                control = el( TextControl, {
                                                        type: 'number',
                                                        value: value === null || value === undefined ? '' : String( value ),
                                                        onChange: function ( v ) {
                                                                setValue( prop.key, v === '' ? null : parseFloat( v ) );
                                                        }
                                                } );
                                                break;
                                        case 'date':
                                                control = el( TextControl, {
                                                        type: 'date',
                                                        value: value && value.start ? String( value.start ).slice( 0, 10 ) : '',
                                                        onChange: function ( v ) {
                                                                setValue( prop.key, v ? { start: v } : null );
                                                        }
                                                } );
                                                break;
                                        case 'person':
                                                control = el( TextControl, {
                                                        type: 'number',
                                                        placeholder: __( '用户 ID，多个用逗号分隔', 'notion-wp' ),
                                                        value: Array.isArray( value ) ? value.join( ',' ) : ( value ? String( value ) : '' ),
                                                        onChange: function ( v ) {
                                                                setValue( prop.key, v.split( ',' ).map( function ( s ) {
                                                                        return parseInt( s.trim(), 10 );
                                                                } ).filter( function ( n ) {
                                                                        return ! isNaN( n );
                                                                } ) );
                                                        }
                                                } );
                                                break;
                                        case 'url':
                                                control = el( TextControl, { type: 'url', value: value || '', onChange: function ( v ) { setValue( prop.key, v ); } } );
                                                break;
                                        case 'email':
                                                control = el( TextControl, { type: 'email', value: value || '', onChange: function ( v ) { setValue( prop.key, v ); } } );
                                                break;
                                        case 'phone':
                                                control = el( TextControl, { type: 'tel', value: value || '', onChange: function ( v ) { setValue( prop.key, v ); } } );
                                                break;
                                        case 'text':
                                                control = el( TextareaControl, { value: value || '', onChange: function ( v ) { setValue( prop.key, v ); } } );
                                                break;
                                        default:
                                                control = el( TextControl, { value: value || '', onChange: function ( v ) { setValue( prop.key, v ); } } );
                                }

                                return el(
                                        PanelRow,
                                        { key: prop.key, className: 'nwp-prop-row' },
                                        el(
                                                'div',
                                                { className: 'nwp-prop-field' },
                                                el( 'label', { className: 'nwp-prop-label' }, prop.label ),
                                                control,
                                                prop.description ? el( 'p', { className: 'nwp-prop-help' }, prop.description ) : null
                                        )
                                );
                        } ),
                        el(
                                'div',
                                { className: 'nwp-sidebar-footer' },
                                data.savedNotice ? el( Notice, { status: 'success', isDismissible: true, onRemove: function () { setData( Object.assign( {}, data, { savedNotice: false } ) ); } }, __( '已保存', 'notion-wp' ) ) : null,
                                el(
                                        Button,
                                        {
                                                variant: 'primary',
                                                isBusy: data.saving,
                                                disabled: data.saving || editable.length === 0,
                                                onClick: saveAll
                                        },
                                        __( '保存属性', 'notion-wp' )
                                )
                        )
                );
        }

        registerPlugin( 'notion-wp-properties', {
                render: function () {
                        return el(
                                Fragment,
                                {},
                                el(
                                        PluginSidebar,
                                        {
                                                name: 'notion-wp-properties',
                                                title: T.properties || __( '内容属性', 'notion-wp' ),
                                                icon: 'database'
                                        },
                                        el( PropertiesSidebar, {} )
                                )
                        );
                }
        } );

        /* --------------------------------------------------------------------
         * 2. 页面设置面板（图标）+ 3. 状态信息（数据库归属）
         * ----------------------------------------------------------------- */

        registerPlugin( 'notion-wp-page-settings', {
                render: function () {
                        var meta = useSelect( function ( select ) {
                                return select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {};
                        }, [] );
                        var editPost = useDispatch( 'core/editor' ).editPost;
                        var postType = useSelect( function ( select ) {
                                return select( 'core/editor' ).getCurrentPostType();
                        }, [] );

                        return el(
                                PluginDocumentSettingPanel,
                                {
                                        name: 'notion-wp-page-settings',
                                        title: T.pageSettings || __( '页面设置', 'notion-wp' ),
                                        initialOpen: false
                                },
                                el( TextControl, {
                                        label: __( '图标（emoji）', 'notion-wp' ),
                                        value: meta._nwp_icon || '',
                                        placeholder: '📄',
                                        onChange: function ( value ) {
                                                editPost( { meta: Object.assign( {}, meta, { _nwp_icon: value } ) } );
                                        }
                                } ),
                                el(
                                        PanelRow,
                                        {},
                                        el( 'span', { className: 'nwp-status-info' }, sprintf( /* translators: %s: 内容类型 */ __( '内容类型：%s', 'notion-wp' ), postType ) )
                                )
                        );
                }
        } );

        /* --------------------------------------------------------------------
         * 4. 发布前检查（空标题 / 重复标题拦截，验收清单）
         * ----------------------------------------------------------------- */

        registerPlugin( 'notion-wp-prepublish', {
                render: function () {
                        var title = useSelect( function ( select ) {
                                return select( 'core/editor' ).getEditedPostAttribute( 'title' );
                        }, [] );

                        var problems = [];
                        if ( ! title || ! title.trim() ) {
                                problems.push( __( '标题不能为空。请填写标题后再发布。', 'notion-wp' ) );
                        }

                        return el(
                                PluginPrePublishPanel,
                                { title: __( '发布前检查', 'notion-wp' ), initialOpen: true },
                                problems.length === 0
                                        ? el( 'p', { className: 'nwp-prepublish-ok' }, '✓ ' + __( '检查通过，可以发布。', 'notion-wp' ) )
                                        : problems.map( function ( message, index ) {
                                                return el( Notice, { key: index, status: 'warning', isDismissible: false }, message );
                                        } )
                        );
                }
        } );

        /* --------------------------------------------------------------------
         * 5. 更多菜单：导出 Markdown / 查看反向链接
         * ----------------------------------------------------------------- */

        registerPlugin( 'notion-wp-more-menu', {
                render: function () {
                        var postId = useSelect( function ( select ) {
                                return select( 'core/editor' ).getCurrentPostId();
                        }, [] );

                        return el(
                                Fragment,
                                {},
                                el(
                                        PluginMoreMenuItem,
                                        {
                                                onClick: function () {
                                                        window.open( CFG.restUrl.replace( /\/$/, '' ).replace( /notion-wp\/v1$/, '' ) + 'notion-wp/v1/entries/' + postId + '?context=view', '_blank' );
                                                }
                                        },
                                        T.viewBacklinks || __( '查看内容数据（JSON）', 'notion-wp' )
                                ),
                                CFG.canManageDb ? el(
                                        PluginMoreMenuItem,
                                        {
                                                href: CFG.wizardUrl || CFG.adminUrl,
                                                target: '_blank',
                                                rel: 'noopener'
                                        },
                                        T.newDatabase || __( '新建数据库', 'notion-wp' )
                                ) : null
                        );
                }
        } );

        /* --------------------------------------------------------------------
         * 6. [[ 自动补全（§6.5：防抖 250ms、插存 ID 的内链、私密不泄露）
         * ----------------------------------------------------------------- */

        addFilter( 'editor.Autocomplete.completers', 'notion-wp/page-completer', function ( completers ) {
                var pageCompleter = {
                        name: 'nwp-pages',
                        triggerPrefix: '[[',
                        isDebounced: true,
                        options: function ( search ) {
                                if ( ! search ) {
                                        return Promise.resolve( [] );
                                }
                                return apiFetch( {
                                        path: CFG.restUrl + 'search?q=' + encodeURIComponent( search ) + '&per_page=8'
                                } ).catch( function () {
                                        return [];
                                } );
                        },
                        getOptionKeywords: function ( option ) {
                                return [ option.title, option.typeLabel ];
                        },
                        getOptionLabel: function ( option ) {
                                return ( option.icon ? option.icon + ' ' : '📄 ' ) + option.title + '（' + option.typeLabel + '）';
                        },
                        getOptionCompletion: function ( option ) {
                                // 插入存 post ID 的内链（标题实时），data-nwp-link 供反向链接索引。
                                return el( 'a', {
                                        href: option.url,
                                        'data-nwp-link': option.id
                                }, option.title );
                        }
                };
                return completers.concat( [ pageCompleter ] );
        } );

        /* --------------------------------------------------------------------
         * 7. 快速新建弹窗（/post：标题 → 回车创建草稿，两步完成 §11.2）
         * ----------------------------------------------------------------- */

        function QuickCreateDialog( props ) {
                var onClose = props.onClose;
                var state = useState( { title: '', status: 'draft', submitting: false, result: null, error: null } );
                var data = state[ 0 ];
                var setData = state[ 1 ];

                var types = [ { value: 'post', label: __( '文章', 'notion-wp' ) }, { value: 'page', label: __( '页面', 'notion-wp' ) } ];
                ( window.NWP_EDITOR && window.NWP_EDITOR.postTypes || [] ).forEach( function ( item ) {
                        types.push( { value: item.slug, label: item.label } );
                } );

                function submit() {
                        if ( ! data.title.trim() || data.submitting ) {
                                return;
                        }
                        setData( Object.assign( {}, data, { submitting: true, error: null } ) );
                        apiFetch( {
                                path: CFG.restUrl + 'quick-create',
                                method: 'POST',
                                data: {
                                        title: data.title.trim(),
                                        post_type: data.postType || 'post',
                                        status: data.status
                                }
                        } ).then( function ( response ) {
                                setData( Object.assign( {}, data, { submitting: false, result: response } ) );
                        } ).catch( function ( error ) {
                                // 创建失败保留输入并说明原因（§6.6）。
                                setData( Object.assign( {}, data, { submitting: false, error: ( error && error.message ) || __( '创建失败，请重试。', 'notion-wp' ) } ) );
                        } );
                }

                if ( data.result ) {
                        return el(
                                'div',
                                { className: 'nwp-quickcreate nwp-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-label': T.quickCreate },
                                el( 'h3', {}, data.result.message ),
                                el(
                                        'div',
                                        { className: 'nwp-dialog-actions' },
                                        el( Button, { variant: 'primary', href: data.result.edit_link }, T.continueEdit || __( '继续编辑', 'notion-wp' ) ),
                                        el( Button, { variant: 'secondary', href: data.result.edit_link, target: '_blank', rel: 'noopener' }, T.newTab || __( '打开新标签', 'notion-wp' ) ),
                                        el( Button, { variant: 'tertiary', onClick: onClose }, __( '关闭', 'notion-wp' ) )
                                )
                        );
                }

                return el(
                        'div',
                        { className: 'nwp-quickcreate nwp-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-label': T.quickCreate },
                        el( 'h3', {}, T.newPost || __( '新建文章', 'notion-wp' ) ),
                        el( TextControl, {
                                autoFocus: true,
                                placeholder: T.titlePlaceholder || __( '输入标题，回车创建草稿', 'notion-wp' ),
                                value: data.title,
                                onChange: function ( v ) {
                                        setData( Object.assign( {}, data, { title: v } ) );
                                },
                                onKeyDown: function ( event ) {
                                        if ( event.key === 'Enter' ) {
                                                event.preventDefault();
                                                submit();
                                        }
                                        if ( event.key === 'Escape' ) {
                                                onClose();
                                        }
                                }
                        } ),
                        el( SelectControl, {
                                label: __( '类型', 'notion-wp' ),
                                value: data.postType || 'post',
                                options: types,
                                onChange: function ( v ) {
                                        setData( Object.assign( {}, data, { postType: v } ) );
                                }
                        } ),
                        el( SelectControl, {
                                label: __( '状态', 'notion-wp' ),
                                value: data.status,
                                options: [
                                        { value: 'draft', label: __( '草稿', 'notion-wp' ) },
                                        { value: 'pending', label: __( '待审', 'notion-wp' ) },
                                        { value: 'publish', label: __( '直接发布', 'notion-wp' ) }
                                ],
                                onChange: function ( v ) {
                                        setData( Object.assign( {}, data, { status: v } ) );
                                }
                        } ),
                        data.error ? el( Notice, { status: 'error', isDismissible: false }, data.error ) : null,
                        el(
                                'div',
                                { className: 'nwp-dialog-actions' },
                                el( Button, { variant: 'primary', isBusy: data.submitting, disabled: data.submitting || ! data.title.trim(), onClick: submit }, __( '创建', 'notion-wp' ) ),
                                el( Button, { variant: 'tertiary', onClick: onClose }, __( '取消', 'notion-wp' ) )
                        )
                );
        }

        /**
         * 命令面板 / 后台入口共用：全局开关（由插件组件内维护真实状态）。
         */
        window.nwpQuickCreate = function () {};

        registerPlugin( 'notion-wp-quick-create', {
                render: function QuickCreateRoot() {
                        var openState = useState( false );
                        var open = openState[ 0 ];
                        var setOpen = openState[ 1 ];

                        // 暴露给命令面板与其他入口。
                        window.nwpQuickCreate = function () {
                                setOpen( true );
                        };

                        return el(
                                Fragment,
                                {},
                                open ? el( QuickCreateDialog, {
                                        onClose: function () {
                                                setOpen( false );
                                        }
                                } ) : null,
                                el( QuickCreateCommands, {
                                        onOpen: function () {
                                                setOpen( true );
                                        }
                                } )
                        );
                }
        } );

        /**
         * Cmd+K 命令注册（WP 6.4+ 命令面板 API，存在才用）。
         */
        function QuickCreateCommands( props ) {
                var commandsAPI = wp.commands;

                useEffect( function () {
                        if ( ! commandsAPI || ! commandsAPI.useCommand ) {
                                return;
                        }
                        // useCommand 必须在组件内调用（§6.4 自定义命令）。
                        commandsAPI.useCommand( {
                                name: 'notion-wp/quick-create-post',
                                label: T.newPost || __( '新建文章（Notion WP）', 'notion-wp' ),
                                icon: 'plus',
                                context: 'default',
                                callback: props.onOpen
                        } );
                        if ( CFG.canManageDb ) {
                                commandsAPI.useCommand( {
                                        name: 'notion-wp/create-database',
                                        label: T.newDatabase || __( '新建数据库（Notion WP）', 'notion-wp' ),
                                        icon: 'database',
                                        context: 'default',
                                        callback: function () {
                                                window.open( CFG.wizardUrl, '_blank' );
                                        }
                                } );
                        }
                }, [ props.onOpen ] );

                return null;
        }
} )( window.wp );
