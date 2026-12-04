/**
 * Notion WP 后台数据表格（2.1）。
 *
 * 在「数据库管理页」内直接浏览与编辑数据，不需要跳转到 WP 原生列表页：
 * - 搜索（防抖 350ms）/ 视图切换 / 属性筛选 / 点列头排序 / 分页
 * - 行内编辑：点单元格即改（按属性类型渲染编辑器），Enter/失焦保存，
 *   Esc 取消；失败恢复原值
 * - 新建行（表头行内输入标题回车）、删除行（进 WP 回收站）
 * - 实时：NWP_LIVE（WebSocket，失败自动降级 REST）推送变化时提示刷新
 *
 * 数据全部走 REST：GET/PATCH/POST/DELETE /notion-wp/v1/entries。
 *
 * @package Notion_WP
 */
( function ( window, document ) {
        'use strict';

        var CFG = window.NWP_DB_TABLE || null;
        if ( ! CFG || ! CFG.databaseId ) {
                return;
        }

        var apiFetch = window.wp && window.wp.apiFetch ? window.wp.apiFetch : null;
        var T = CFG.i18n || {};

        var state = {
                viewId: CFG.defaultViewId || 0,
                search: '',
                filters: {},   // key → value（select 用 is；multi_select 用 contains）
                sorts: [],     // [{key, direction}]
                page: 1,
                perPage: CFG.perPage || 20,
                total: 0,
                loading: false,
                rows: [],
                editing: null, // {rowId, key}
                error: ''
        };

        var root = document.getElementById( 'nwp-db-table-root' );
        if ( ! root ) {
                return;
        }

        /* ---------------- 属性辅助 ---------------- */

        function propByKey( key ) {
                return CFG.registry && CFG.registry[ key ] ? CFG.registry[ key ] : null;
        }

        function editableProps() {
                var list = [];
                Object.keys( CFG.registry || {} ).forEach( function ( key ) {
                        var prop = CFG.registry[ key ];
                        if ( 'title' === key ) {
                                return;
                        }
                        if ( [ 'formula', 'rollup', 'created_time', 'created_by', 'last_edited_time', 'last_edited_by', 'unique_id', 'button' ].indexOf( prop.type ) !== -1 ) {
                                return; // 只读类型。
                        }
                        list.push( prop );
                } );
                return list;
        }

        function columnProps() {
                // 列顺序：registry 顺序；最多展示 CFG.maxColumns（默认 6）列，其余在行内编辑面板里改。
                var list = [];
                Object.keys( CFG.registry || {} ).forEach( function ( key ) {
                        var prop = CFG.registry[ key ];
                        if ( 'title' === key ) {
                                return;
                        }
                        list.push( prop );
                } );
                return list.slice( 0, CFG.maxColumns || 6 );
        }

        function escapeHtml( text ) {
                var div = document.createElement( 'div' );
                div.textContent = null === text || undefined === text ? '' : String( text );
                return div.innerHTML;
        }

        /* ---------------- 数据加载 ---------------- */

        function buildQuery() {
                var params = [
                        'database_id=' + CFG.databaseId,
                        'page=' + state.page,
                        'per_page=' + state.perPage
                ];
                if ( state.viewId ) {
                        params.push( 'view_id=' + state.viewId );
                }
                if ( state.search ) {
                        params.push( 'search=' + encodeURIComponent( state.search ) );
                }
                var conditions = [];
                Object.keys( state.filters ).forEach( function ( key ) {
                        var value = state.filters[ key ];
                        if ( '' === value || null === value || undefined === value ) {
                                return;
                        }
                        var prop = propByKey( key );
                        var operator = prop && 'multi_select' === prop.type ? 'contains' : 'is';
                        conditions.push( { key: key, operator: operator, value: value } );
                } );
                if ( conditions.length ) {
                        params.push( 'filters=' + encodeURIComponent( JSON.stringify( { relation: 'and', conditions: conditions } ) ) );
                }
                if ( state.sorts.length ) {
                        params.push( 'sorts=' + encodeURIComponent( JSON.stringify( state.sorts ) ) );
                }
                return params.join( '&' );
        }

        function load() {
                if ( state.loading ) {
                        return;
                }
                state.loading = true;
                state.error = '';
                render();

                var request = apiFetch
                        ? apiFetch( { path: CFG.restUrl + 'entries?' + buildQuery() } )
                        : window.fetch( CFG.restUrl + 'entries?' + buildQuery(), {
                                credentials: 'same-origin',
                                headers: CFG.nonce ? { 'X-WP-Nonce': CFG.nonce } : {}
                        } ).then( function ( res ) { return res.json(); } );

                request.then( function ( payload ) {
                        state.loading = false;
                        state.rows = payload.items || [];
                        state.total = payload.total || 0;
                        state.page = payload.page || state.page;
                        render();
                } ).catch( function ( err ) {
                        state.loading = false;
                        state.error = ( err && err.message ) || T.loadFailed || '加载失败，请重试。';
                        render();
                } );
        }

        /* ---------------- 行内编辑 ---------------- */

        function startEdit( rowId, key ) {
                var row = null;
                state.rows.forEach( function ( item ) {
                        if ( String( item.id ) === String( rowId ) ) {
                                row = item;
                        }
                } );
                if ( ! row ) {
                        return;
                }
                if ( ! row.canEdit ) {
                        window.alert( T.noPermission || '无编辑权限' );
                        return;
                }
                state.editing = { rowId: rowId, key: key };
                render();
                var input = root.querySelector( '[data-nwp-edit-input]' );
                if ( input ) {
                        if ( input.focus ) {
                                input.focus();
                        }
                        if ( input.select && 'text' === input.type ) {
                                input.select();
                        }
                }
        }

        function cancelEdit() {
                state.editing = null;
                render();
        }

        function saveEdit( rawValue ) {
                var edit = state.editing;
                if ( ! edit ) {
                        return;
                }
                var patch = { properties: {} };
                if ( 'title' === edit.key ) {
                        patch = { title: rawValue };
                } else {
                        patch.properties[ edit.key ] = rawValue;
                }

                var request = apiFetch
                        ? apiFetch( { path: CFG.restUrl + 'entries/' + edit.rowId, method: 'PATCH', data: patch } )
                        : window.fetch( CFG.restUrl + 'entries/' + edit.rowId, {
                                method: 'PATCH',
                                credentials: 'same-origin',
                                headers: ( CFG.nonce ? { 'X-WP-Nonce': CFG.nonce } : {} ),
                                body: JSON.stringify( patch )
                        } ).then( function ( res ) { return res.json(); } );

                request.then( function ( updated ) {
                        state.editing = null;
                        if ( updated && updated.id ) {
                                state.rows = state.rows.map( function ( item ) {
                                        return String( item.id ) === String( updated.id ) ? updated : item;
                                } );
                        }
                        render();
                        flashNotice( T.saved || '已保存' );
                } ).catch( function ( err ) {
                        state.editing = null;
                        render();
                        window.alert( ( err && err.message ) || T.saveFailed || '保存失败，已恢复原值。' );
                } );
        }

        function createRow( title ) {
                if ( ! title || ! title.trim() ) {
                        return;
                }
                var request = apiFetch
                        ? apiFetch( { path: CFG.restUrl + 'entries', method: 'POST', data: { database_id: CFG.databaseId, title: title.trim(), status: CFG.defaultStatus || 'publish' } } )
                        : window.fetch( CFG.restUrl + 'entries', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: CFG.nonce ? { 'X-WP-Nonce': CFG.nonce } : {},
                                body: JSON.stringify( { database_id: CFG.databaseId, title: title.trim(), status: CFG.defaultStatus || 'publish' } )
                        } ).then( function ( res ) { return res.json(); } );

                request.then( function ( created ) {
                        if ( created && created.id ) {
                                state.page = 1;
                                load(); // 重新加载当前页（排序/筛选可能影响位置）。
                                flashNotice( T.created || '已创建' );
                        }
                } ).catch( function ( err ) {
                        window.alert( ( err && err.message ) || T.createFailed || '创建失败，请重试。' );
                } );
        }

        function trashRow( rowId ) {
                if ( ! window.confirm( T.confirmDelete || '将删除这条内容，可在回收站恢复。' ) ) {
                        return;
                }
                var request = apiFetch
                        ? apiFetch( { path: CFG.restUrl + 'entries/' + rowId, method: 'DELETE' } )
                        : window.fetch( CFG.restUrl + 'entries/' + rowId, {
                                method: 'DELETE',
                                credentials: 'same-origin',
                                headers: CFG.nonce ? { 'X-WP-Nonce': CFG.nonce } : {}
                        } );

                request.then( function () {
                        state.rows = state.rows.filter( function ( item ) {
                                return String( item.id ) !== String( rowId );
                        } );
                        state.total = Math.max( 0, state.total - 1 );
                        render();
                        flashNotice( T.deleted || '已移入回收站' );
                } ).catch( function ( err ) {
                        window.alert( ( err && err.message ) || T.deleteFailed || '删除失败，请重试。' );
                } );
        }

        /* ---------------- 编辑器渲染（按属性类型） ---------------- */

        function editorFor( prop, raw ) {
                var name = 'data-nwp-edit-input';
                var value = raw;

                switch ( prop.type ) {
                        case 'select':
                        case 'status':
                                var opts = '<option value="">' + escapeHtml( T.unset || '未设置' ) + '</option>';
                                ( prop.options || [] ).forEach( function ( option ) {
                                        opts += '<option value="' + escapeHtml( option.value ) + '"' + ( option.value === value ? ' selected' : '' ) + '>' + escapeHtml( option.label ) + '</option>';
                                } );
                                return '<select ' + name + ' class="nwp-cell-editor">' + opts + '</select>';
                        case 'multi_select':
                                var boxes = '';
                                ( prop.options || [] ).forEach( function ( option ) {
                                        var checked = Array.isArray( value ) && value.indexOf( option.value ) !== -1;
                                        boxes += '<label class="nwp-multi-edit"><input type="checkbox" ' + name + ' data-value="' + escapeHtml( option.value ) + '" ' + ( checked ? 'checked' : '' ) + ' /> ' + escapeHtml( option.label ) + '</label>';
                                } );
                                return '<div class="nwp-multi-editor">' + boxes + '<div class="nwp-multi-actions"><button type="button" class="button button-small button-primary" data-nwp-edit-save>' + escapeHtml( T.save || '保存' ) + '</button> <button type="button" class="button button-small" data-nwp-edit-cancel>' + escapeHtml( T.cancel || '取消' ) + '</button></div></div>';
                        case 'checkbox':
                                return '<input type="checkbox" ' + name + ' ' + ( value ? 'checked' : '' ) + ' />';
                        case 'number':
                                return '<input type="number" ' + name + ' class="nwp-cell-editor" value="' + ( null === value || undefined === value ? '' : escapeHtml( value ) ) + '" step="any" />';
                        case 'date':
                                var start = value && value.start ? String( value.start ).slice( 0, 10 ) : '';
                                return '<input type="date" ' + name + ' class="nwp-cell-editor" value="' + escapeHtml( start ) + '" />';
                        case 'url':
                                return '<input type="url" ' + name + ' class="nwp-cell-editor" value="' + escapeHtml( value || '' ) + '" />';
                        case 'email':
                                return '<input type="email" ' + name + ' class="nwp-cell-editor" value="' + escapeHtml( value || '' ) + '" />';
                        case 'phone':
                                return '<input type="tel" ' + name + ' class="nwp-cell-editor" value="' + escapeHtml( value || '' ) + '" />';
                        case 'person':
                                var ids = Array.isArray( value ) ? value.join( ',' ) : ( value ? String( value ) : '' );
                                return '<input type="text" ' + name + ' class="nwp-cell-editor" placeholder="' + escapeHtml( T.userIds || '用户 ID，逗号分隔' ) + '" value="' + escapeHtml( ids ) + '" />';
                        case 'text':
                        default:
                                return '<input type="text" ' + name + ' class="nwp-cell-editor" value="' + escapeHtml( value || '' ) + '" />';
                }
        }

        function rawFromEditor( input ) {
                var prop = state.editing ? propByKey( state.editing.key ) : null;
                var type = prop ? prop.type : 'text';

                if ( 'multi_select' === type ) {
                        var selected = [];
                        root.querySelectorAll( '[data-nwp-edit-input][data-value]' ).forEach( function ( box ) {
                                if ( box.checked ) {
                                        selected.push( box.getAttribute( 'data-value' ) );
                                }
                        } );
                        return selected;
                }
                if ( 'checkbox' === type ) {
                        return !! input.checked;
                }
                if ( 'number' === type ) {
                        return '' === input.value ? null : parseFloat( input.value );
                }
                if ( 'date' === type ) {
                        return input.value ? { start: input.value } : null;
                }
                if ( 'person' === type ) {
                        return input.value.split( ',' ).map( function ( s ) {
                                return parseInt( s.trim(), 10 );
                        } ).filter( function ( n ) {
                                return ! isNaN( n );
                        } );
                }
                if ( 'select' === type || 'status' === type ) {
                        return '' === input.value ? null : input.value;
                }
                return input.value;
        }

        /* ---------------- 渲染 ---------------- */

        var noticeTimer = null;
        function flashNotice( text ) {
                var bar = root.querySelector( '[data-nwp-notice]' );
                if ( bar ) {
                        bar.textContent = text;
                        bar.className = 'nwp-table-notice is-visible';
                        if ( noticeTimer ) {
                                window.clearTimeout( noticeTimer );
                        }
                        noticeTimer = window.setTimeout( function () {
                                bar.className = 'nwp-table-notice';
                        }, 2500 );
                }
        }

        function filterableProps() {
                return editableProps().filter( function ( prop ) {
                        return [ 'select', 'status', 'multi_select' ].indexOf( prop.type ) !== -1;
                } );
        }

        function totalPages() {
                return Math.max( 1, Math.ceil( state.total / state.perPage ) );
        }

        function render() {
                var html = '';

                /* 工具栏 */
                html += '<div class="nwp-dt-toolbar">';
                html += '<div class="nwp-dt-views" role="tablist">';
                ( CFG.views || [] ).forEach( function ( view ) {
                        html += '<button type="button" role="tab" class="nwp-dt-view' + ( String( view.id ) === String( state.viewId ) ? ' is-active' : '' ) + '" data-nwp-view="' + view.id + '" aria-selected="' + ( String( view.id ) === String( state.viewId ) ? 'true' : 'false' ) + '">' + escapeHtml( view.name ) + '</button>';
                } );
                html += '</div>';
                html += '<div class="nwp-dt-actions">';
                html += '<input type="search" data-nwp-search class="nwp-dt-search" placeholder="' + escapeHtml( T.search || '搜索…' ) + '" value="' + escapeHtml( state.search ) + '" aria-label="' + escapeHtml( T.search || '搜索' ) + '" />';
                filterableProps().forEach( function ( prop ) {
                        html += '<select data-nwp-filter="' + escapeHtml( prop.key ) + '" class="nwp-dt-filter" aria-label="' + escapeHtml( prop.label ) + '">';
                        html += '<option value="">' + escapeHtml( prop.label ) + '：' + escapeHtml( T.all || '全部' ) + '</option>';
                        ( prop.options || [] ).forEach( function ( option ) {
                                var current = state.filters[ prop.key ];
                                html += '<option value="' + escapeHtml( option.value ) + '"' + ( current === option.value ? ' selected' : '' ) + '>' + escapeHtml( option.label ) + '</option>';
                        } );
                        html += '</select>';
                } );
                if ( Object.keys( state.filters ).some( function ( key ) { return state.filters[ key ]; } ) ) {
                        html += '<button type="button" class="button" data-nwp-clear-filters>' + escapeHtml( T.clearFilters || '清除筛选' ) + '</button>';
                }
                if ( CFG.canCreate ) {
                        html += '<button type="button" class="button button-primary" data-nwp-new>' + escapeHtml( T.newEntry || '新建' ) + '</button>';
                }
                html += '<span class="nwp-dt-live" data-nwp-live-mode title="' + escapeHtml( T.liveHint || '实时通道' ) + '">' + ( window.NWP_LIVE && 'ws' === window.NWP_LIVE.mode ? '⚡' : '⟳' ) + '</span>';
                html += '</div>';
                html += '</div>';

                /* 新建行（行内，不跳转） */
                if ( state.creating ) {
                        html += '<div class="nwp-dt-create-row">';
                        html += '<input type="text" data-nwp-create-input class="nwp-dt-create-input" placeholder="' + escapeHtml( T.titlePlaceholder || '输入标题，回车创建' ) + '" />';
                        html += '<button type="button" class="button button-primary" data-nwp-create-submit>' + escapeHtml( T.create || '创建' ) + '</button>';
                        html += '<button type="button" class="button" data-nwp-create-cancel>' + escapeHtml( T.cancel || '取消' ) + '</button>';
                        html += '</div>';
                }

                /* 状态行 */
                html += '<div class="nwp-table-notice" data-nwp-notice role="status"></div>';
                if ( state.error ) {
                        html += '<div class="notice notice-error inline"><p>' + escapeHtml( state.error ) + '</p></div>';
                }
                if ( state.liveDirty ) {
                        html += '<div class="notice notice-warning inline nwp-dt-dirty"><p>' + escapeHtml( T.dataChanged || '数据刚被他人更新' ) + ' <button type="button" class="button button-small" data-nwp-refresh>' + escapeHtml( T.refreshNow || '刷新' ) + '</button></p></div>';
                }

                /* 表格 */
                html += '<table class="wp-list-table widefat fixed striped nwp-dt-table"><thead><tr>';
                html += '<th class="nwp-dt-title-col"><button type="button" class="nwp-dt-sort" data-nwp-sort="title">' + escapeHtml( T.title || '标题' ) + sortMark( 'title' ) + '</button></th>';
                columnProps().forEach( function ( prop ) {
                        html += '<th><button type="button" class="nwp-dt-sort" data-nwp-sort="' + escapeHtml( prop.key ) + '">' + escapeHtml( prop.label ) + sortMark( prop.key ) + '</button></th>';
                } );
                html += '<th class="nwp-dt-status-col">' + escapeHtml( T.status || '状态' ) + '</th>';
                html += '<th class="nwp-dt-actions-col">' + escapeHtml( T.actions || '操作' ) + '</th>';
                html += '</tr></thead><tbody>';

                if ( state.loading && ! state.rows.length ) {
                        html += '<tr><td colspan="' + ( columnProps().length + 3 ) + '" class="nwp-dt-empty">' + escapeHtml( T.loading || '加载中…' ) + '</td></tr>';
                } else if ( ! state.rows.length ) {
                        html += '<tr><td colspan="' + ( columnProps().length + 3 ) + '" class="nwp-dt-empty">' + escapeHtml( state.search || Object.keys( state.filters ).some( function ( k ) { return state.filters[ k ]; } ) ? ( T.noResults || '没有符合条件的内容。' ) : ( T.empty || '还没有内容，点右上角「新建」创建第一条。' ) ) + '</td></tr>';
                } else {
                        state.rows.forEach( function ( row ) {
                                html += renderRow( row );
                        } );
                }
                html += '</tbody></table>';

                /* 分页 */
                html += '<div class="nwp-dt-pagination tablenav"><div class="tablenav-pages">';
                html += '<span class="displaying-num">' + escapeHtml( ( state.total || 0 ) + ' ' + ( T.items || '项' ) ) + '</span> ';
                if ( totalPages() > 1 ) {
                        html += '<button type="button" class="button" data-nwp-page="prev"' + ( state.page <= 1 ? ' disabled' : '' ) + '>‹</button> ';
                        html += '<span class="nwp-dt-page-indicator">' + state.page + ' / ' + totalPages() + '</span> ';
                        html += '<button type="button" class="button" data-nwp-page="next"' + ( state.page >= totalPages() ? ' disabled' : '' ) + '>›</button>';
                }
                html += '</div></div>';

                root.innerHTML = html;
                bindEvents();
        }

        function sortMark( key ) {
                var found = state.sorts.filter( function ( s ) { return s.key === key; } );
                if ( ! found.length ) {
                        return '';
                }
                return ' ' + ( 'desc' === found[ 0 ].direction ? '↓' : '↑' );
        }

        function renderRow( row ) {
                var edit = state.editing;
                var html = '<tr data-nwp-row="' + row.id + '">';

                // 标题列（可编辑）。
                if ( edit && String( edit.rowId ) === String( row.id ) && 'title' === edit.key ) {
                        html += '<td class="nwp-dt-title-col">' + editorFor( { type: 'text' }, row.title ) + '</td>';
                } else {
                        html += '<td class="nwp-dt-title-col"><a class="nwp-dt-title row-title" href="#" data-nwp-edit="' + row.id + '" data-nwp-edit-key="title">' + ( row.icon ? escapeHtml( row.icon ) + ' ' : '' ) + escapeHtml( row.title || ( T.titlePlaceholder || '（无标题）' ) ) + '</a></td>';
                }

                // 属性列。
                columnProps().forEach( function ( prop ) {
                        var cell = row.properties ? row.properties[ prop.key ] : null;
                        var isEditing = edit && String( edit.rowId ) === String( row.id ) && edit.key === prop.key;
                        if ( isEditing ) {
                                html += '<td>' + editorFor( prop, cell ? cell.raw : null ) + '</td>';
                                return;
                        }
                        var display = cell && cell.display ? cell.display : '<span class="nwp-empty-cell">—</span>';
                        var editable = row.canEdit && -1 === [ 'relation', 'files' ].indexOf( prop.type );
                        html += '<td class="nwp-dt-cell' + ( editable ? ' nwp-dt-cell-editable' : '' ) + '"' + ( editable ? ' data-nwp-edit="' + row.id + '" data-nwp-edit-key="' + escapeHtml( prop.key ) + '" title="' + escapeHtml( T.clickToEdit || '点击编辑' ) + '"' : '' ) + '>' + display + '</td>';
                } );

                // 状态列。
                html += '<td><span class="nwp-status nwp-status-' + escapeHtml( row.status ) + '">' + escapeHtml( statusLabel( row.status ) ) + '</span></td>';

                // 操作列。
                html += '<td class="nwp-dt-actions-col">';
                if ( row.edit_link ) {
                        html += '<a class="button button-small" href="' + escapeHtml( row.edit_link ) + '" target="_blank" rel="noopener">' + escapeHtml( T.openEditor || '编辑器' ) + '</a> ';
                        html += '<a class="button button-small" href="' + escapeHtml( row.permalink ) + '" target="_blank" rel="noopener">' + escapeHtml( T.view || '查看' ) + '</a> ';
                }
                if ( row.canEdit && CFG.canDelete ) {
                        html += '<button type="button" class="button button-small button-link-delete" data-nwp-trash="' + row.id + '">' + escapeHtml( T.trash || '回收站' ) + '</button>';
                }
                html += '</td></tr>';
                return html;
        }

        function statusLabel( status ) {
                var map = {
                        publish: T.published || '已发布',
                        draft: T.draft || '草稿',
                        pending: T.pending || '待审',
                        private: T.private || '私密',
                        future: T.scheduled || '定时',
                        trash: T.trashed || '回收站'
                };
                return map[ status ] || status;
        }

        /* ---------------- 事件绑定 ---------------- */

        var searchTimer = null;

        function bindEvents() {
                var el;

                el = root.querySelector( '[data-nwp-search]' );
                if ( el ) {
                        el.addEventListener( 'input', function ( event ) {
                                window.clearTimeout( searchTimer );
                                var value = event.target.value;
                                searchTimer = window.setTimeout( function () {
                                        state.search = value;
                                        state.page = 1;
                                        load();
                                }, 350 );
                        } );
                }

                root.querySelectorAll( '[data-nwp-view]' ).forEach( function ( button ) {
                        button.addEventListener( 'click', function () {
                                state.viewId = parseInt( button.getAttribute( 'data-nwp-view' ), 10 );
                                state.page = 1;
                                load();
                        } );
                } );

                root.querySelectorAll( '[data-nwp-filter]' ).forEach( function ( select ) {
                        select.addEventListener( 'change', function () {
                                state.filters[ select.getAttribute( 'data-nwp-filter' ) ] = select.value;
                                state.page = 1;
                                load();
                        } );
                } );

                el = root.querySelector( '[data-nwp-clear-filters]' );
                if ( el ) {
                        el.addEventListener( 'click', function () {
                                state.filters = {};
                                state.page = 1;
                                load();
                        } );
                }

                root.querySelectorAll( '[data-nwp-sort]' ).forEach( function ( button ) {
                        button.addEventListener( 'click', function () {
                                var key = button.getAttribute( 'data-nwp-sort' );
                                var current = state.sorts.filter( function ( s ) { return s.key === key; } ) [ 0 ];
                                if ( ! current ) {
                                        state.sorts = [ { key: key, direction: 'asc' } ];
                                } else if ( 'asc' === current.direction ) {
                                        state.sorts = [ { key: key, direction: 'desc' } ];
                                } else {
                                        state.sorts = [];
                                }
                                load();
                        } );
                } );

                el = root.querySelector( '[data-nwp-new]' );
                if ( el ) {
                        el.addEventListener( 'click', function () {
                                state.creating = true;
                                render();
                                var input = root.querySelector( '[data-nwp-create-input]' );
                                if ( input ) {
                                        input.focus();
                                }
                        } );
                }

                el = root.querySelector( '[data-nwp-create-submit]' );
                if ( el ) {
                        el.addEventListener( 'click', function () {
                                var input = root.querySelector( '[data-nwp-create-input]' );
                                if ( input && input.value.trim() ) {
                                        createRow( input.value );
                                        state.creating = false;
                                }
                        } );
                }

                el = root.querySelector( '[data-nwp-create-cancel]' );
                if ( el ) {
                        el.addEventListener( 'click', function () {
                                state.creating = false;
                                render();
                        } );
                }

                el = root.querySelector( '[data-nwp-create-input]' );
                if ( el ) {
                        el.addEventListener( 'keydown', function ( event ) {
                                if ( 'Enter' === event.key ) {
                                        event.preventDefault();
                                        if ( el.value.trim() ) {
                                                createRow( el.value );
                                                state.creating = false;
                                        }
                                } else if ( 'Escape' === event.key ) {
                                        state.creating = false;
                                        render();
                                }
                        } );
                }

                root.querySelectorAll( '[data-nwp-page]' ).forEach( function ( button ) {
                        button.addEventListener( 'click', function () {
                                var target = button.getAttribute( 'data-nwp-page' );
                                if ( 'prev' === target && state.page > 1 ) {
                                        state.page -= 1;
                                } else if ( 'next' === target && state.page < totalPages() ) {
                                        state.page += 1;
                                } else {
                                        return;
                                }
                                load();
                        } );
                } );

                root.querySelectorAll( '[data-nwp-trash]' ).forEach( function ( button ) {
                        button.addEventListener( 'click', function () {
                                trashRow( button.getAttribute( 'data-nwp-trash' ) );
                        } );
                } );

                root.querySelectorAll( '[data-nwp-edit]' ).forEach( function ( node ) {
                        node.addEventListener( 'click', function ( event ) {
                                if ( node.tagName === 'A' ) {
                                        event.preventDefault();
                                }
                                startEdit( node.getAttribute( 'data-nwp-edit' ), node.getAttribute( 'data-nwp-edit-key' ) );
                        } );
                } );

                // 当前编辑器保存/取消。
                var editor = root.querySelector( '[data-nwp-edit-input]' );
                if ( editor ) {
                        var editProp = state.editing && 'title' !== state.editing.key ? propByKey( state.editing.key ) : null;
                        var editType = editProp ? editProp.type : 'text';

                        editor.addEventListener( 'keydown', function ( event ) {
                                if ( 'Escape' === event.key ) {
                                        event.preventDefault();
                                        cancelEdit();
                                } else if ( 'Enter' === event.key && -1 !== [ 'text', 'number', 'url', 'email', 'tel' ].indexOf( editor.type ) ) {
                                        event.preventDefault();
                                        saveEdit( rawFromEditor( editor ) );
                                }
                        } );
                        if ( 'multi_select' === editType ) {
                                // 多选：仅按钮提交（每个勾选不单独保存）。
                        } else if ( 'SELECT' === editor.tagName || 'checkbox' === editType || 'date' === editType ) {
                                editor.addEventListener( 'change', function () {
                                        saveEdit( rawFromEditor( editor ) );
                                } );
                        } else {
                                editor.addEventListener( 'blur', function () {
                                        // blur 触发时编辑可能已被 Enter 保存（state.editing 已清空）。
                                        if ( state.editing ) {
                                                saveEdit( rawFromEditor( editor ) );
                                        }
                                } );
                        }
                        // 多选编辑器的保存/取消按钮。
                        var saveBtn = root.querySelector( '[data-nwp-edit-save]' );
                        if ( saveBtn ) {
                                saveBtn.addEventListener( 'click', function () {
                                        saveEdit( rawFromEditor( editor ) );
                                } );
                        }
                        var cancelBtn = root.querySelector( '[data-nwp-edit-cancel]' );
                        if ( cancelBtn ) {
                                cancelBtn.addEventListener( 'click', cancelEdit );
                        }
                }

                el = root.querySelector( '[data-nwp-refresh]' );
                if ( el ) {
                        el.addEventListener( 'click', function () {
                                state.liveDirty = false;
                                load();
                        } );
                }
        }

        /* ---------------- 实时（WebSocket 优先，自动降级） ---------------- */

        if ( window.NWP_LIVE ) {
                window.NWP_LIVE.subscribeDatabase( CFG.databaseId );
                window.NWP_LIVE.on( function ( message ) {
                        if ( 'pulse' === message.type && Number( message.database ) === Number( CFG.databaseId ) ) {
                                if ( ! state.loading ) {
                                        state.liveDirty = true;
                                        render();
                                }
                        } else if ( 'mode' === message.type ) {
                                render();
                        }
                } );
        }

        /* ---------------- 启动 ---------------- */

        load();
} )( window, document );
