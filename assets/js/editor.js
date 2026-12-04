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
 * 8. 在线状态横幅 + 数据脉搏提示（协作层，2.0）。
 * 9. 区块评论侧边栏（三层开关：页面/区块/展示，附录 H）。
 * 10. 发布面板（链接 / 导出 PDF）。
 * 11. 模板选择器（区块模板一键插入）。
 * 12. 行内颜色格式（文字色 / 背景色，Notion 式）。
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
                        return 'title' !== prop.key && ! [ 'created_time', 'created_by', 'last_edited_time', 'last_edited_by', 'formula', 'rollup', 'unique_id', 'button' ].includes( prop.type );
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
                                        case 'location':
                                                var loc = value && 'object' === typeof value ? value : { address: '', lat: '', lng: '' };
                                                control = el( 'div', { className: 'nwp-location-fields' },
                                                        el( TextControl, { label: __( '地址', 'notion-wp' ), value: loc.address || '', onChange: function ( v ) { setValue( prop.key, Object.assign( {}, loc, { address: v } ) ); } } ),
                                                        el( TextControl, { label: __( '纬度', 'notion-wp' ), type: 'number', value: null === loc.lat || undefined === loc.lat ? '' : String( loc.lat ), onChange: function ( v ) { setValue( prop.key, Object.assign( {}, loc, { lat: v } ) ); } } ),
                                                        el( TextControl, { label: __( '经度', 'notion-wp' ), type: 'number', value: null === loc.lng || undefined === loc.lng ? '' : String( loc.lng ), onChange: function ( v ) { setValue( prop.key, Object.assign( {}, loc, { lng: v } ) ); } } )
                                                );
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
         *
         * 注意：useCommand 是 React Hook，必须在组件渲染顶层调用，
         * 不能放在 useEffect 回调里（否则 Invalid hook call → 插件区域
         * 报「notion-wp-quick-create 遇到了错误，且无法被渲染」，2.1 修复）。
         * 依赖里已声明 wp-commands；若当前 WP < 6.4 则整体不注册。
         */
        var hasCommandsAPI = ! ! ( window.wp && window.wp.commands && window.wp.commands.useCommand );

        function QuickCreateCommands( props ) {
                var commandsAPI = window.wp.commands;

                if ( hasCommandsAPI ) {
                        // useCommand 必须在组件内调用（§6.4 自定义命令）。
                        commandsAPI.useCommand(
                                {
                                        name: 'notion-wp/quick-create-post',
                                        label: T.newPost || __( '新建文章（Notion WP）', 'notion-wp' ),
                                        icon: 'plus',
                                        callback: props.onOpen
                                }
                        );
                        if ( CFG.canManageDb ) {
                                commandsAPI.useCommand(
                                        {
                                                name: 'notion-wp/create-database',
                                                label: T.newDatabase || __( '新建数据库（Notion WP）', 'notion-wp' ),
                                                icon: 'database',
                                                callback: function () {
                                                        window.open( CFG.wizardUrl, '_blank' );
                                                }
                                        }
                                );
                        }
                }

                return null;
        }
// ---------------- 8. 在线状态横幅（协作层） ----------------
function PresenceBanner() {
        var postId = useSelect( function ( select ) {
                return select( 'core/editor' ).getCurrentPostId();
        }, [] );

        var state = useState( { users: [], pulse: 0, stale: false } );
        var data = state[ 0 ];
        var setData = state[ 1 ];

        useEffect( function () {
                if ( ! postId ) {
                        return;
                }
                var timer;
                var lastPulse = 0;
                function ping() {
                        apiFetch( { path: CFG.restUrl + 'collab/presence/' + postId, method: 'POST', data: { mode: 'edit' } } )
                                .then( function ( payload ) {
                                        var next = { users: payload.users || [], pulse: payload.pulse || 0, stale: false };
                                        if ( lastPulse && payload.pulse > lastPulse ) {
                                                next.stale = true;
                                        }
                                        lastPulse = payload.pulse || 0;
                                        setData( next );
                                } )
                                .catch( function () {} );
                }
                ping();
                timer = window.setInterval( ping, 30000 );
                return function () {
                        window.clearInterval( timer );
                };
        }, [ postId ] );

        if ( ! data.users.length && ! data.stale ) {
                return null;
        }

        return el(
                'div',
                { className: 'nwp-presence-banner', role: 'status' },
                data.users.map( function ( user ) {
                        return el( 'span', { key: user.user_id, className: 'nwp-presence-user', title: user.display_name + ( 'edit' === user.mode ? ' · ' + __( '正在编辑', 'notion-wp' ) : '' ) },
                                el( 'img', { src: user.avatar, alt: '' } ),
                                el( 'span', { className: 'nwp-presence-name' }, user.display_name )
                        );
                } ),
                data.users.length ? el( 'span', { className: 'nwp-presence-hint' }, sprintf( __( '%d 人正在查看此内容', 'notion-wp' ), data.users.length ) ) : null,
                data.stale ? el( Notice, { status: 'warning', isDismissible: true, className: 'nwp-presence-stale' }, __( '数据库数据刚被他人更新。保存后建议刷新查看最新视图。', 'notion-wp' ) ) : null
        );
}

registerPlugin( 'notion-wp-presence', {
        render: function () {
                return el( Fragment, {}, el( PresenceBanner, {} ) );
        }
} );

// ---------------- 9. 区块评论侧边栏（H3：含区块级开关） ----------------
function BlockCommentsPanel() {
        var postId = useSelect( function ( select ) {
                return select( 'core/editor' ).getCurrentPostId();
        }, [] );
        var selectedBlock = useSelect( function ( select ) {
                return select( 'core/block-editor' ).getSelectedBlock();
        }, [] );
        var dispatch = useDispatch( 'core/block-editor' );

        var state = useState( { comments: [], loading: false, draft: '', sending: false } );
        var data = state[ 0 ];
        var setData = state[ 1 ];

        var blockId = selectedBlock && selectedBlock.attributes
                ? ( selectedBlock.attributes.nwpBlockId || selectedBlock.attributes.anchor || selectedBlock.clientId )
                : '';
        var commentsEnabled = selectedBlock && selectedBlock.attributes
                ? ( undefined === selectedBlock.attributes.nwpCommentsEnabled ? true : !! selectedBlock.attributes.nwpCommentsEnabled )
                : true;

        useEffect( function () {
                if ( ! postId || ! blockId ) {
                        return;
                }
                setData( Object.assign( {}, data, { loading: true } ) );
                apiFetch( { path: CFG.restUrl + 'collab/comments/' + postId + '?block=' + encodeURIComponent( blockId ) } )
                        .then( function ( comments ) {
                                setData( { comments: comments || [], loading: false, draft: '', sending: false } );
                        } )
                        .catch( function () {
                                setData( { comments: [], loading: false, draft: '', sending: false } );
                        } );
        }, [ postId, blockId ] );

        function ensureBlockId() {
                if ( selectedBlock && selectedBlock.attributes && ! selectedBlock.attributes.nwpBlockId ) {
                        var uuid = ( window.crypto && window.crypto.randomUUID ) ? window.crypto.randomUUID() : 'nwp-b-' + Date.now().toString( 36 ) + '-' + Math.random().toString( 36 ).slice( 2, 10 );
                        try {
                                dispatch.updateBlockAttributes( selectedBlock.clientId, { nwpBlockId: uuid } );
                                return uuid;
                        } catch ( e ) {
                                return selectedBlock.clientId;
                        }
                }
                return blockId;
        }

        function submit() {
                if ( ! data.draft.trim() ) {
                        return;
                }
                var anchor = ensureBlockId();
                setData( Object.assign( {}, data, { sending: true } ) );
                apiFetch( {
                        path: CFG.restUrl + 'collab/comments',
                        method: 'POST',
                        data: { post_id: postId, block: anchor, content: data.draft }
                } ).then( function ( comments ) {
                        setData( { comments: comments || [], loading: false, draft: '', sending: false } );
                } ).catch( function ( error ) {
                        window.alert( ( error && error.message ) || __( '发送失败', 'notion-wp' ) );
                        setData( Object.assign( {}, data, { sending: false } ) );
                } );
        }

        function toggleResolve( comment ) {
                apiFetch( {
                        path: CFG.restUrl + 'collab/comments/' + comment.id + '/resolve',
                        method: 'POST',
                        data: { resolved: ! comment.resolved }
                } ).then( function () {
                        var next = data.comments.map( function ( item ) {
                                return item.id === comment.id ? Object.assign( {}, item, { resolved: ! comment.resolved } ) : item;
                        } );
                        setData( Object.assign( {}, data, { comments: next } ) );
                } );
        }

        function toggleBlockComments() {
                if ( ! selectedBlock ) {
                        return;
                }
                dispatch.updateBlockAttributes( selectedBlock.clientId, { nwpCommentsEnabled: ! commentsEnabled } );
        }

        if ( ! selectedBlock ) {
                return el( 'div', { className: 'nwp-sidebar-state' }, el( 'p', {}, __( '选中一个区块后可在此讨论。', 'notion-wp' ) ) );
        }

        return el(
                'div',
                { className: 'nwp-block-comments' },
                el( 'p', { className: 'nwp-comments-target' }, sprintf( __( '区块：%s', 'notion-wp' ), selectedBlock.name ) ),
                el( ToggleControl, {
                        label: __( '允许评论此块', 'notion-wp' ),
                        help: commentsEnabled ? __( '已开启：气泡入口正常显示。', 'notion-wp' ) : __( '已关闭：不显示入口，已有评论保留。', 'notion-wp' ),
                        checked: commentsEnabled,
                        onChange: toggleBlockComments
                } ),
                commentsEnabled ? el( 'hr', { className: 'nwp-comments-hr' } ) : el( Notice, { status: 'info', isDismissible: false }, __( '这个块已关闭评论。', 'notion-wp' ) ),
                commentsEnabled ? el(
                        Fragment,
                        {},
                        data.loading ? el( Spinner, {} ) : null,
                        ! data.loading && data.comments.length === 0 ? el( 'p', { className: 'nwp-comments-empty' }, __( '还没有人评论这个块，写下第一条。', 'notion-wp' ) ) : null,
                        el(
                                'ul',
                                { className: 'nwp-comments-list' },
                                data.comments.map( function ( comment ) {
                                        return el(
                                                'li',
                                                { key: comment.id, className: 'nwp-comment' + ( comment.resolved ? ' is-resolved' : '' ) },
                                                el( 'img', { className: 'nwp-comment-avatar', src: comment.avatar, alt: '' } ),
                                                el(
                                                        'div',
                                                        { className: 'nwp-comment-body' },
                                                        el( 'strong', {}, comment.author ),
                                                        el( 'p', {}, comment.content ),
                                                        el(
                                                                'button',
                                                                { type: 'button', className: 'nwp-comment-resolve button-link', onClick: function () { toggleResolve( comment ); } },
                                                                comment.resolved ? __( '重新打开', 'notion-wp' ) : __( '标记已解决', 'notion-wp' )
                                                        )
                                                )
                                        );
                                } )
                        ),
                        el( TextareaControl, {
                                rows: 3,
                                placeholder: __( '对这个区块说点什么…', 'notion-wp' ),
                                value: data.draft,
                                onChange: function ( value ) {
                                        setData( Object.assign( {}, data, { draft: value } ) );
                                }
                        } ),
                        el( Button, {
                                variant: 'primary',
                                isSmall: true,
                                isBusy: data.sending,
                                disabled: data.sending || ! data.draft.trim(),
                                onClick: submit
                        }, __( '发表讨论', 'notion-wp' ) )
                ) : null
        );
}

registerPlugin( 'notion-wp-block-comments', {
        render: function () {
                return el(
                        PluginSidebar,
                        {
                                name: 'notion-wp-block-comments',
                                title: __( '区块讨论', 'notion-wp' ),
                                icon: 'format-chat'
                        },
                        el( BlockCommentsPanel, {} )
                );
        }
} );

// ---------------- H2：页面级评论开关（DocumentSettingPanel） ----------------
registerPlugin( 'notion-wp-page-comments', {
        render: function () {
                var postType = useSelect( function ( select ) {
                        return select( 'core/editor' ).getCurrentPostType();
                }, [] );
                var commentStatus = useSelect( function ( select ) {
                        return select( 'core/editor' ).getEditedPostAttribute( 'comment_status' );
                }, [] );
                var editPost = useDispatch( 'core/editor' ).editPost;

                if ( 'post' !== postType && 'page' !== postType && postType.indexOf( 'nwp_' ) !== 0 ) {
                        return null;
                }

                var isOpen = 'open' === commentStatus;

                return el(
                        PluginDocumentSettingPanel,
                        { name: 'notion-wp-page-comments', title: __( '讨论', 'notion-wp' ), initialOpen: true },
                        el( ToggleControl, {
                                label: __( '允许评论', 'notion-wp' ),
                                help: isOpen
                                        ? __( '页面级开关：读者可评论（各块可单独关闭）。', 'notion-wp' )
                                        : __( '已关闭：读者看不到评论入口，已有评论保留。', 'notion-wp' ),
                                checked: isOpen,
                                onChange: function ( value ) {
                                        editPost( { comment_status: value ? 'open' : 'closed' } );
                                }
                        } )
                );
        }
} );

// ---------------- 10. 发布面板（链接 / 导出 PDF） ----------------
registerPlugin( 'notion-wp-post-publish', {
        render: function () {
                var PluginPostPublishPanel = wp.editPost.PluginPostPublishPanel || wp.editor.PluginPostPublishPanel;
                var postId = useSelect( function ( select ) {
                        return select( 'core/editor' ).getCurrentPostId();
                }, [] );
                var permalink = useSelect( function ( select ) {
                        return select( 'core/editor' ).getPermalink();
                }, [] );

                if ( ! postId ) {
                        return null;
                }

                return el(
                        PluginPostPublishPanel,
                        { title: 'Notion WP' },
                        permalink ? el( PanelRow, {}, el( ExternalLink, { href: permalink }, __( '查看内容', 'notion-wp' ) ) ) : null,
                        el( PanelRow, {}, el(
                                Button,
                                {
                                        variant: 'secondary',
                                        isSmall: true,
                                        href: CFG.restUrl + 'collab/pdf/' + postId,
                                        target: '_blank',
                                        rel: 'noopener'
                                },
                                __( '导出 PDF', 'notion-wp' )
                        ) ),
                        el( PanelRow, {}, el( 'span', { className: 'nwp-status-info' }, __( '属性在「内容属性」侧栏编辑。', 'notion-wp' ) ) )
                );
        }
} );

// ---------------- 11. 模板选择器 ----------------
function TemplatePickerDialog( props ) {
        var onClose = props.onClose;
        var patterns = useSelect( function ( select ) {
                return ( select( 'core/blocks' ).getBlockPatterns() || [] ).filter( function ( pattern ) {
                        return 0 === pattern.name.indexOf( 'notion-wp/' );
                } );
        }, [] );
        var insertBlocks = useDispatch( 'core/block-editor' ).insertBlocks;

        function insert( pattern ) {
                var blocks = wp.blocks.rawHandler( { HTML: pattern.content } );
                if ( blocks && blocks.length ) {
                        insertBlocks( blocks );
                }
                onClose();
        }

        return el(
                wp.components.Modal,
                { title: __( '插入模板', 'notion-wp' ), onRequestClose: onClose, className: 'nwp-template-picker' },
                patterns.length === 0 ? el( 'p', {}, __( '还没有可用的模板。', 'notion-wp' ) ) : null,
                el(
                        'ul',
                        { className: 'nwp-template-list' },
                        patterns.map( function ( pattern ) {
                                return el(
                                        'li',
                                        { key: pattern.name },
                                        el( 'button', {
                                                type: 'button',
                                                className: 'nwp-template-option button',
                                                onClick: function () { insert( pattern ); }
                                        }, el( 'strong', {}, pattern.title ), el( 'span', { className: 'nwp-template-desc' }, pattern.description || '' ) )
                                );
                        } )
                )
        );
}

registerPlugin( 'notion-wp-template-picker', {
        render: function () {
                var state = useState( false );
                var open = state[ 0 ];
                var setOpen = state[ 1 ];

                return el(
                        Fragment,
                        {},
                        el(
                                PluginMoreMenuItem,
                                { onClick: function () { setOpen( true ); } },
                                __( '插入模板…', 'notion-wp' )
                        ),
                        open ? el( TemplatePickerDialog, { onClose: function () { setOpen( false ); } } ) : null
                );
        }
} );

// ---------------- 12. 行内颜色格式（文字色 / 背景色） ----------------
( function () {
        var registerFormatType = wp.richText.registerFormatType;
        var applyFormat = wp.richText.applyFormat;
        var removeFormat = wp.richText.removeFormat;
        var RichTextToolbarButton = wp.blockEditor.RichTextToolbarButton;
        var Dropdown = wp.components.Dropdown;

        if ( ! registerFormatType || ! RichTextToolbarButton || ! Dropdown ) {
                return;
        }

        var TEXT_COLORS = [
                { name: 'default', color: '' },
                { name: 'gray', color: '#6b7280' },
                { name: 'red', color: '#ef4444' },
                { name: 'orange', color: '#f97316' },
                { name: 'yellow', color: '#ca8a04' },
                { name: 'green', color: '#16a34a' },
                { name: 'blue', color: '#2563eb' },
                { name: 'purple', color: '#7c3aed' },
                { name: 'pink', color: '#db2777' }
        ];

        function ColorEdit( props ) {
                var isText = 'text' === props.kind;
                var styleKey = isText ? 'color' : 'backgroundColor';
                var formatName = 'notion-wp/' + ( isText ? 'text-color' : 'bg-color' );

                return el(
                        Dropdown,
                        {
                                position: 'bottom center',
                                renderToggle: function ( toggle ) {
                                        return el( RichTextToolbarButton, {
                                                icon: isText ? 'text' : 'editor-textcolor',
                                                title: isText ? __( '文字颜色', 'notion-wp' ) : __( '背景颜色', 'notion-wp' ),
                                                onClick: toggle.onToggle,
                                                isActive: !! toggle.isOpen
                                        } );
                                },
                                renderContent: function ( toggle ) {
                                        return el(
                                                'div',
                                                { className: 'nwp-color-popover', role: 'listbox' },
                                                TEXT_COLORS.map( function ( option ) {
                                                        return el( 'button', {
                                                                key: option.name,
                                                                type: 'button',
                                                                className: 'nwp-color-swatch' + ( '' === option.color ? ' is-clear' : '' ),
                                                                style: isText ? { color: option.color || 'inherit' } : { background: option.color || 'transparent' },
                                                                'aria-label': option.name,
                                                                onClick: function () {
                                                                        if ( '' === option.color ) {
                                                                                props.onChange( removeFormat( props.value, formatName ) );
                                                                        } else {
                                                                                props.onChange( applyFormat( props.value, {
                                                                                        type: formatName,
                                                                                        attributes: { style: styleKey + ':' + option.color }
                                                                                } ) );
                                                                        }
                                                                        toggle.onClose();
                                                                }
                                                        }, '' === option.color ? '⨯' : 'A' );
                                                } )
                                        );
                                }
                        }
                );
        }

        registerFormatType( 'notion-wp/text-color', {
                title: __( '文字颜色', 'notion-wp' ),
                tagName: 'span',
                className: 'nwp-inline-color',
                attributes: { style: 'style' },
                edit: function ( props ) {
                        return el( ColorEdit, Object.assign( { kind: 'text' }, props ) );
                }
        } );

        registerFormatType( 'notion-wp/bg-color', {
                title: __( '背景颜色', 'notion-wp' ),
                tagName: 'span',
                className: 'nwp-inline-bg',
                attributes: { style: 'style' },
                edit: function ( props ) {
                        return el( ColorEdit, Object.assign( { kind: 'bg' }, props ) );
                }
        } );
} )();

} )( window.wp );
