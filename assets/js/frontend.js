/**
 * Notion WP 前端交互（无依赖、无构建）。
 *
 * 覆盖：筛选面板、临时筛选、搜索、加载更多、行内编辑（乐观更新 + 失败回滚）、
 * 看板拖拽改值、日历翻月与拖拽改日期、待办勾选（登录写服务器/游客 localStorage）、
 * 表格排序、快速新建弹窗、toast、移动端适配。
 *
 * Config: window.NWP_FRONTEND { restUrl, nonce, loggedIn, canCreate, canEdit, i18n }
 */
( function () {
        'use strict';

        var CFG = window.NWP_FRONTEND || { restUrl: '/wp-json/notion-wp/v1/', i18n: {} };
        var T = CFG.i18n || {};

        function $( selector, root ) {
                return ( root || document ).querySelector( selector );
        }
        function $$( selector, root ) {
                return Array.prototype.slice.call( ( root || document ).querySelectorAll( selector ) );
        }

        /** REST 请求 */
        function api( path, options ) {
                options = options || {};
                options.headers = options.headers || {};
                options.headers[ 'Content-Type' ] = 'application/json';
                if ( CFG.nonce ) {
                        options.headers[ 'X-WP-Nonce' ] = CFG.nonce;
                }
                if ( options.data && ! options.method ) {
                        options.method = 'POST';
                        options.body = JSON.stringify( options.data );
                } else if ( options.data ) {
                        options.body = JSON.stringify( options.data );
                }
                options.credentials = 'same-origin';
                return fetch( CFG.restUrl + path, options ).then( function ( response ) {
                        if ( ! response.ok ) {
                                return response.json().then( function ( body ) {
                                        throw new Error( ( body && body.message ) || T.networkError || 'Network error' );
                                }, function () {
                                        throw new Error( T.networkError || 'Network error' );
                                } );
                        }
                        return response.json();
                } );
        }

        /** Toast（§12.1：role=status / alert） */
        function toast( message, options ) {
                options = options || {};
                var existing = $( '.nwp-toast-region' );
                if ( ! existing ) {
                        existing = document.createElement( 'div' );
                        existing.className = 'nwp-toast-region';
                        existing.setAttribute( 'role', options.alert ? 'alert' : 'status' );
                        existing.setAttribute( 'aria-live', 'polite' );
                        document.body.appendChild( existing );
                }
                var item = document.createElement( 'div' );
                item.className = 'nwp-toast' + ( options.alert ? ' nwp-toast-alert' : '' );
                item.textContent = message;
                if ( options.actionLabel && options.action ) {
                        var action = document.createElement( 'button' );
                        action.type = 'button';
                        action.className = 'nwp-toast-action';
                        action.textContent = options.actionLabel;
                        action.addEventListener( 'click', function () {
                                options.action();
                                item.remove();
                        } );
                        item.appendChild( action );
                }
                existing.appendChild( item );
                setTimeout( function () {
                        item.classList.add( 'is-leaving' );
                        setTimeout( function () {
                                item.remove();
                        }, 300 );
                }, options.timeout || 4000 );
        }

        function debounce( fn, wait ) {
                var timer = null;
                return function () {
                        var args = arguments;
                        clearTimeout( timer );
                        timer = setTimeout( function () {
                                fn.apply( null, args );
                        }, wait );
                };
        }

        function escapeHtml( text ) {
                var div = document.createElement( 'div' );
                div.textContent = null == text ? '' : String( text );
                return div.innerHTML;
        }

        /* --------------------------------------------------------------------
         * 数据库容器控制器
         * ----------------------------------------------------------------- */

        function DatabaseController( root ) {
                this.root = root;
                this.databaseId = parseInt( root.getAttribute( 'data-nwp-database' ), 10 );
                this.viewId = parseInt( root.getAttribute( 'data-nwp-view' ), 10 );
                this.perPage = parseInt( root.getAttribute( 'data-nwp-perpage' ) || '20', 10 );
                this.page = 1;
                this.search = '';
                this.filters = null;
                this.editors = {};
                this.init();
        }

        DatabaseController.prototype.init = function () {
                var self = this;

                // 搜索（防抖 300ms，F-0488）。
                var searchInput = $( '[data-nwp-search]', this.root );
                if ( searchInput ) {
                        searchInput.addEventListener( 'input', debounce( function ( event ) {
                                self.search = event.target.value.trim();
                                self.page = 1;
                                self.reload();
                        }, 300 ) );
                }

                // 筛选面板开关。
                var filterToggle = $( '[data-nwp-filter-toggle]', this.root );
                var filterPanel = $( '[data-nwp-filter-panel]', this.root );
                if ( filterToggle && filterPanel ) {
                        filterToggle.addEventListener( 'click', function () {
                                var hidden = filterPanel.hidden;
                                filterPanel.hidden = ! hidden;
                                filterToggle.setAttribute( 'aria-expanded', hidden ? 'true' : 'false' );
                        } );
                }

                // 筛选：添加条件 / 应用 / 清除。
                var filterAdd = $( '[data-nwp-filter-add]', this.root );
                if ( filterAdd ) {
                        filterAdd.addEventListener( 'click', function () {
                                self.addConditionRow();
                        } );
                }
                var filterApply = $( '[data-nwp-filter-apply]', this.root );
                if ( filterApply ) {
                        filterApply.addEventListener( 'click', function () {
                                self.filters = self.readConditions();
                                self.page = 1;
                                self.reload();
                        } );
                }
                var filterClear = $( '[data-nwp-filter-clear]', this.root );
                if ( filterClear ) {
                        filterClear.addEventListener( 'click', function () {
                                self.filters = null;
                                $( '[data-nwp-filter-conditions]', self.root ).innerHTML = '';
                                self.page = 1;
                                self.reload();
                        } );
                }

                // 加载更多。
                this.root.addEventListener( 'click', function ( event ) {
                        var loadMore = event.target.closest( '[data-nwp-load-more]' );
                        if ( loadMore ) {
                                self.page += 1;
                                self.loadMore();
                        }
                } );

                // 新建。
                $$( '[data-nwp-new]', this.root ).forEach( function ( button ) {
                        button.addEventListener( 'click', function () {
                                quickCreateDialog( self.databaseId, function () {
                                        self.reload();
                                } );
                        } );
                } );

                // 看板列内新建（带分组值，F-0354）。
                $$( '[data-nwp-new-in]', this.root ).forEach( function ( button ) {
                        button.addEventListener( 'click', function () {
                                quickCreateDialog( self.databaseId, function () {
                                        self.reload();
                                }, button.getAttribute( 'data-nwp-new-in' ), self.groupKey() );
                        } );
                } );

                // 表头排序。
                $$( '[data-nwp-sort]', this.root ).forEach( function ( th ) {
                        ( th.getAttribute( 'role' ) === 'button' ? [ 'click', 'keydown' ] : [ 'click' ] ).forEach( function ( eventName ) {
                                th.addEventListener( eventName, function ( event ) {
                                        if ( eventName === 'keydown' && event.key !== 'Enter' && event.key !== ' ' ) {
                                                return;
                                        }
                                        event.preventDefault();
                                        var key = th.getAttribute( 'data-nwp-sort' );
                                        var current = th.getAttribute( 'aria-sort' );
                                        var direction = current === 'ascending' ? 'desc' : 'asc';
                                        self.sorts = [ { key: key, direction: direction } ];
                                        self.page = 1;
                                        self.reload();
                                } );
                        } );
                } );

                // 行内编辑（§7.3）。
                this.root.addEventListener( 'click', function ( event ) {
                        var cell = event.target.closest( '.nwp-cell-editable' );
                        if ( ! cell || cell.querySelector( 'input, select, textarea' ) ) {
                                return;
                        }
                        event.preventDefault();
                        self.beginCellEdit( cell );
                } );

                // 看板拖拽（F-0339：放下才写库）。
                this.initBoardDrag();

                // 日历（翻月 / 拖拽改日期）。
                this.initCalendar();

                // 待办勾选。
                this.initTodos();
        };

        DatabaseController.prototype.groupKey = function () {
                var board = $( '.nwp-board', this.root );
                return board ? board.getAttribute( 'data-nwp-group-key' ) : '';
        };

        DatabaseController.prototype.requestArgs = function () {
                var args = 'database_id=' + this.databaseId + '&view_id=' + this.viewId + '&page=' + this.page;
                args += '&per_page=' + ( this.perPage || 20 );
                if ( this.search ) {
                        args += '&search=' + encodeURIComponent( this.search );
                }
                if ( this.filters ) {
                        args += '&filters=' + encodeURIComponent( JSON.stringify( this.filters ) );
                }
                if ( this.sorts ) {
                        args += '&sorts=' + encodeURIComponent( JSON.stringify( this.sorts ) );
                }
                return args;
        };

        DatabaseController.prototype.reload = function () {
                var self = this;
                this.setLoading( true );
                api( 'entries?' + this.requestArgs() ).then( function ( response ) {
                        self.renderEntries( response );
                } ).catch( function ( error ) {
                        toast( error.message || T.networkError || 'Network error', { alert: true } );
                        self.setLoading( false );
                } );
        };

        DatabaseController.prototype.loadMore = function () {
                var self = this;
                api( 'entries?' + this.requestArgs() ).then( function ( response ) {
                        self.appendEntries( response );
                } ).catch( function ( error ) {
                        toast( error.message || T.networkError, { alert: true } );
                } );
        };

        DatabaseController.prototype.setLoading = function ( loading ) {
                this.root.classList.toggle( 'is-loading', loading );
                var progress = $( '.nwp-progress', this.root );
                if ( loading ) {
                        if ( ! progress ) {
                                progress = document.createElement( 'div' );
                                progress.className = 'nwp-progress';
                                progress.setAttribute( 'role', 'status' );
                                this.root.insertBefore( progress, this.root.firstChild );
                        }
                } else if ( progress ) {
                        progress.remove();
                }
        };

        /** 渲染拉回的行（表格/列表/画廊追加行；看板重排卡片） */
        DatabaseController.prototype.renderEntries = function ( response ) {
                var body = $( '[data-nwp-rows]', this.root );
                var self = this;

                if ( response.items.length === 0 ) {
                        this.renderEmpty();
                        return;
                }

                if ( body && body.tagName === 'TBODY' ) {
                        body.innerHTML = '';
                        response.items.forEach( function ( item ) {
                                body.appendChild( self.buildTableRow( item ) );
                        } );
                        this.updatePagination( response );
                        this.setLoading( false );
                } else if ( body ) {
                        body.innerHTML = '';
                        response.items.forEach( function ( item ) {
                                body.appendChild( self.buildCard( item ) );
                        } );
                        this.updatePagination( response );
                        this.setLoading( false );
                }
                this.initBoardDrag();
        };

        DatabaseController.prototype.appendEntries = function ( response ) {
                var self = this;
                var body = $( '[data-nwp-rows]', this.root );
                if ( body ) {
                        response.items.forEach( function ( item ) {
                                body.appendChild( body.tagName === 'TBODY' ? self.buildTableRow( item ) : self.buildCard( item ) );
                        } );
                        this.updatePagination( response );
                }
        };

        DatabaseController.prototype.renderEmpty = function () {
                var body = $( '[data-nwp-rows]', this.root );
                if ( body ) {
                        body.innerHTML = '';
                        var tr = document.createElement( body.tagName === 'TBODY' ? 'tr' : 'div' );
                        tr.className = 'nwp-empty-state';
                        var cell = document.createElement( body.tagName === 'TBODY' ? 'td' : 'div' );
                        if ( body.tagName === 'TBODY' ) {
                                tr.appendChild( cell );
                        }
                        cell.colSpan = 100;
                        var hasFilter = !! ( this.filters || this.search );
                        cell.innerHTML = '<div class="nwp-empty-inner"><p class="nwp-empty-title"></p><p class="nwp-empty-message"></p></div>';
                        $( '.nwp-empty-title', cell ).textContent = hasFilter ? ( T.noResults || '没有符合条件的内容' ) : ( T.empty || '还没有内容' );
                        $( '.nwp-empty-message', cell ).textContent = hasFilter ? ( T.clearFilters || '清除筛选看看全部' ) : ( T.empty || '创建第一条，或从 CSV 导入。' );
                        if ( hasFilter ) {
                                var clear = document.createElement( 'button' );
                                clear.type = 'button';
                                clear.className = 'nwp-btn nwp-btn-ghost';
                                clear.textContent = T.clearFilters || '清除筛选';
                                clear.addEventListener( 'click', this.resetFilters.bind( this ) );
                                $( '.nwp-empty-inner', cell ).appendChild( clear );
                        }
                        if ( body.tagName === 'TBODY' ) {
                                body.appendChild( tr );
                        } else {
                                body.appendChild( cell );
                        }
                }
                this.setLoading( false );
        };

        DatabaseController.prototype.resetFilters = function () {
                this.filters = null;
                this.search = '';
                this.sorts = null;
                var searchInput = $( '[data-nwp-search]', this.root );
                if ( searchInput ) {
                        searchInput.value = '';
                }
                var conditions = $( '[data-nwp-filter-conditions]', this.root );
                if ( conditions ) {
                        conditions.innerHTML = '';
                }
                this.reload();
        };

        DatabaseController.prototype.updatePagination = function ( response ) {
                var pagination = $( '.nwp-pagination', this.root );
                var shown = this.page * ( this.perPage || 20 );
                if ( response.has_more ) {
                        if ( ! pagination ) {
                                pagination = document.createElement( 'div' );
                                pagination.className = 'nwp-pagination';
                                var info = document.createElement( 'span' );
                                info.className = 'nwp-pagination-info';
                                pagination.appendChild( info );
                                var more = document.createElement( 'button' );
                                more.type = 'button';
                                more.className = 'nwp-btn nwp-btn-ghost';
                                more.setAttribute( 'data-nwp-load-more', '1' );
                                pagination.appendChild( more );
                                $( '.nwp-view-body', this.root ).appendChild( pagination );
                        }
                        $( '.nwp-pagination-info', pagination ).textContent = '已显示 ' + Math.min( shown, response.total ) + ' / 共 ' + response.total;
                        $( '[data-nwp-load-more]', pagination ).textContent = T.loadMore || '加载更多';
                } else if ( pagination ) {
                        $( '.nwp-pagination-info', pagination ).textContent = '共 ' + response.total + ' 条';
                        $( '[data-nwp-load-more]', pagination ) && $( '[data-nwp-load-more]', pagination ).remove();
                }
        };

        /** 由 REST 数据构建表格行 */
        DatabaseController.prototype.buildTableRow = function ( item ) {
                var self = this;
                var tr = document.createElement( 'tr' );
                tr.setAttribute( 'data-nwp-row', item.id );
                tr.setAttribute( 'data-nwp-open', 'full' );

                var columns = $$( 'thead th', this.root ).map( function ( th ) {
                        return th.getAttribute( 'data-nwp-sort' );
                } );

                columns.forEach( function ( key ) {
                        var td = document.createElement( 'td' );
                        td.setAttribute( 'data-nwp-cell', key );
                        var isTitle = columns.indexOf( key ) === 0 && key === 'title';
                        if ( isTitle ) {
                                td.className = 'nwp-td nwp-col-title';
                                var link = document.createElement( 'a' );
                                link.className = 'nwp-title-link';
                                link.href = item.permalink;
                                var span = document.createElement( 'span' );
                                span.className = 'nwp-title-text';
                                span.textContent = item.title;
                                link.appendChild( span );
                                td.appendChild( link );
                        } else {
                                var prop = item.properties[ key ];
                                td.className = 'nwp-td';
                                if ( prop && CFG.canEdit && ! [ 'created_time', 'created_by', 'last_edited_time', 'last_edited_by', 'formula', 'rollup', 'unique_id' ].includes( prop.type ) ) {
                                        td.className += ' nwp-cell-editable';
                                        td.setAttribute( 'data-nwp-type', prop.type );
                                }
                                if ( prop ) {
                                        td.innerHTML = prop.display;
                                } else {
                                        td.innerHTML = '<span class="nwp-empty-cell">—</span>';
                                }
                        }
                        tr.appendChild( td );
                } );
                return tr;
        };

        /** 构建卡片（画廊/列表） */
        DatabaseController.prototype.buildCard = function ( item ) {
                var card = document.createElement( 'article' );
                card.className = 'nwp-card';
                card.setAttribute( 'data-nwp-row', item.id );
                var title = document.createElement( 'h3' );
                title.className = 'nwp-card-title';
                var link = document.createElement( 'a' );
                link.href = item.permalink;
                link.textContent = item.title;
                title.appendChild( link );
                card.appendChild( title );
                return card;
        };

        /* ---------------- 筛选面板 ---------------- */

        DatabaseController.prototype.schemaPromise = function () {
                if ( ! this._schemaPromise ) {
                        this._schemaPromise = api( 'databases/' + this.databaseId + '/schema' );
                }
                return this._schemaPromise;
        };

        DatabaseController.prototype.addConditionRow = function () {
                var self = this;
                this.schemaPromise().then( function ( schema ) {
                        var container = $( '[data-nwp-filter-conditions]', self.root );
                        var row = document.createElement( 'div' );
                        row.className = 'nwp-filter-row';

                        var propOptions = schema.properties.map( function ( prop ) {
                                return { value: prop.key, label: prop.label, prop: prop };
                        } );

                        var select = document.createElement( 'select' );
                        select.className = 'nwp-filter-prop';
                        select.setAttribute( 'aria-label', '属性' );
                        propOptions.forEach( function ( option ) {
                                var opt = document.createElement( 'option' );
                                opt.value = option.value;
                                opt.textContent = option.label;
                                select.appendChild( opt );
                        } );

                        var opSelect = document.createElement( 'select' );
                        opSelect.className = 'nwp-filter-op';
                        opSelect.setAttribute( 'aria-label', '条件' );

                        var valueInput = document.createElement( 'input' );
                        valueInput.type = 'text';
                        valueInput.className = 'nwp-filter-value';
                        valueInput.setAttribute( 'aria-label', '值' );

                        var remove = document.createElement( 'button' );
                        remove.type = 'button';
                        remove.className = 'nwp-btn nwp-btn-ghost nwp-filter-remove';
                        remove.textContent = '×';
                        remove.setAttribute( 'aria-label', '删除条件' );
                        remove.addEventListener( 'click', function () {
                                row.remove();
                        } );

                        function refreshOperators() {
                                var key = select.value;
                                var prop = null;
                                schema.properties.forEach( function ( item ) {
                                        if ( item.key === key ) {
                                                prop = item;
                                        }
                                } );
                                var operators = operatorsFor( prop );
                                opSelect.innerHTML = '';
                                operators.forEach( function ( op ) {
                                        var opt = document.createElement( 'option' );
                                        opt.value = op.value;
                                        opt.textContent = op.label;
                                        opSelect.appendChild( opt );
                                } );
                                // 值控件随属性类型变化（F-0562）。
                                if ( prop && [ 'select', 'status' ].indexOf( prop.type ) !== -1 ) {
                                        valueInput.outerHTML = '';
                                        var valueSelect = document.createElement( 'select' );
                                        valueSelect.className = 'nwp-filter-value';
                                        valueSelect.setAttribute( 'aria-label', '值' );
                                        ( prop.options || [] ).forEach( function ( option ) {
                                                var opt = document.createElement( 'option' );
                                                opt.value = option.value;
                                                opt.textContent = option.label;
                                                valueSelect.appendChild( opt );
                                        } );
                                        valueInput = valueSelect;
                                        row.insertBefore( valueSelect, remove );
                                } else if ( prop && prop.type === 'checkbox' ) {
                                        valueInput.type = 'hidden';
                                        valueInput.value = '1';
                                } else {
                                        valueInput.type = prop && prop.type === 'number' ? 'number' : 'text';
                                }
                        }

                        select.addEventListener( 'change', refreshOperators );
                        refreshOperators();

                        row.appendChild( select );
                        row.appendChild( opSelect );
                        row.appendChild( valueInput );
                        row.appendChild( remove );
                        container.appendChild( row );
                } );
        };

        DatabaseController.prototype.readConditions = function () {
                var conditions = [];
                $$( '.nwp-filter-row', this.root ).forEach( function ( row ) {
                        var key = $( '.nwp-filter-prop', row ).value;
                        var operator = $( '.nwp-filter-op', row ).value;
                        var value = $( '.nwp-filter-value', row ).value;
                        if ( ! key || ! operator ) {
                                return;
                        }
                        conditions.push( { key: key, operator: operator, value: value } );
                } );
                if ( ! conditions.length ) {
                        return null;
                }
                return { relation: 'and', conditions: conditions };
        };

        /** 按属性类型提供操作符（F-0533 操作符注册表） */
        function operatorsFor( prop ) {
                if ( ! prop ) {
                        return [ { value: 'contains', label: '包含' } ];
                }
                switch ( prop.type ) {
                        case 'title':
                        case 'text':
                        case 'url':
                        case 'email':
                        case 'phone':
                                return [
                                        { value: 'contains', label: '包含' },
                                        { value: 'not_contains', label: '不包含' },
                                        { value: 'is', label: '等于' },
                                        { value: 'starts_with', label: '开头是' },
                                        { value: 'ends_with', label: '结尾是' },
                                        { value: 'is_empty', label: '为空' },
                                        { value: 'is_not_empty', label: '不为空' }
                                ];
                        case 'number':
                                return [
                                        { value: 'eq', label: '=' },
                                        { value: 'neq', label: '≠' },
                                        { value: 'gt', label: '>' },
                                        { value: 'lt', label: '<' },
                                        { value: 'gte', label: '≥' },
                                        { value: 'lte', label: '≤' },
                                        { value: 'is_empty', label: '为空' },
                                        { value: 'is_not_empty', label: '不为空' }
                                ];
                        case 'select':
                        case 'status':
                                return [
                                        { value: 'is', label: '是' },
                                        { value: 'is_not', label: '不是' },
                                        { value: 'is_empty', label: '为空' },
                                        { value: 'is_not_empty', label: '不为空' }
                                ];
                        case 'multi_select':
                                return [
                                        { value: 'has_any', label: '包含任一' },
                                        { value: 'has_all', label: '包含全部' },
                                        { value: 'is_empty', label: '为空' },
                                        { value: 'is_not_empty', label: '不为空' }
                                ];
                        case 'date':
                        case 'created_time':
                        case 'last_edited_time':
                                return [
                                        { value: 'is', label: '是' },
                                        { value: 'before', label: '早于' },
                                        { value: 'after', label: '晚于' },
                                        { value: 'on_or_before', label: '当天或更早' },
                                        { value: 'on_or_after', label: '当天或更晚' },
                                        { value: 'is_empty', label: '为空' },
                                        { value: 'is_not_empty', label: '不为空' }
                                ];
                        case 'person':
                                return [
                                        { value: 'is', label: '是' },
                                        { value: 'is_not', label: '不是' },
                                        { value: 'is_me', label: '是我' },
                                        { value: 'is_not_me', label: '不是我' },
                                        { value: 'is_empty', label: '未分配' },
                                        { value: 'is_not_empty', label: '已分配' }
                                ];
                        case 'checkbox':
                                return [
                                        { value: 'is_checked', label: '已勾选' },
                                        { value: 'is_unchecked', label: '未勾选' }
                                ];
                        case 'relation':
                                return [
                                        { value: 'is_related_to', label: '关联到' },
                                        { value: 'is_empty', label: '无关联' },
                                        { value: 'is_not_empty', label: '有关联' }
                                ];
                        default:
                                return [ { value: 'contains', label: '包含' } ];
                }
        }

        /* ---------------- 行内编辑（§7.3：失焦保存 / ESC 取消 / 乐观更新） ---------------- */

        DatabaseController.prototype.beginCellEdit = function ( cell ) {
                var self = this;
                var row = cell.closest( '[data-nwp-row]' );
                var entryId = parseInt( row.getAttribute( 'data-nwp-row' ), 10 );
                var key = cell.getAttribute( 'data-nwp-cell' );
                var type = cell.getAttribute( 'data-nwp-type' ) || 'text';
                var originalHTML = cell.innerHTML;

                var input;
                if ( type === 'checkbox' ) {
                        // 复选框直接切换（乐观更新，F-0109）。
                        this.patchCell( cell, entryId, key, cell.querySelector( '.nwp-is-checked' ) ? false : true, originalHTML );
                        return;
                }
                if ( type === 'select' || type === 'status' ) {
                        this.schemaPromise().then( function ( schema ) {
                                var prop = schema.properties.filter( function ( item ) {
                                        return item.key === key;
                                } )[ 0 ];
                                if ( ! prop ) {
                                        return;
                                }
                                var select = document.createElement( 'select' );
                                var empty = document.createElement( 'option' );
                                empty.value = '';
                                empty.textContent = '—';
                                select.appendChild( empty );
                                ( prop.options || [] ).forEach( function ( option ) {
                                        var opt = document.createElement( 'option' );
                                        opt.value = option.value;
                                        opt.textContent = option.label;
                                        select.appendChild( opt );
                                } );
                                cell.innerHTML = '';
                                cell.appendChild( select );
                                select.focus();
                                function commit() {
                                        var value = select.value;
                                        self.patchCell( cell, entryId, key, value, originalHTML );
                                }
                                select.addEventListener( 'change', commit );
                                select.addEventListener( 'blur', commit );
                                select.addEventListener( 'keydown', function ( event ) {
                                        if ( event.key === 'Escape' ) {
                                                cell.innerHTML = originalHTML;
                                        }
                                } );
                        } );
                        return;
                }

                input = document.createElement( 'input' );
                input.type = type === 'number' ? 'number' : ( type === 'date' ? 'date' : 'text' );
                input.className = 'nwp-cell-input';
                var text = cell.textContent.trim();
                if ( text && text !== '—' ) {
                        input.value = type === 'date' ? text : text;
                }
                cell.innerHTML = '';
                cell.appendChild( input );
                input.focus();

                function commit() {
                        var value = input.value;
                        self.patchCell( cell, entryId, key, value === '' ? null : value, originalHTML );
                }
                input.addEventListener( 'blur', commit );
                input.addEventListener( 'keydown', function ( event ) {
                        if ( event.key === 'Enter' ) {
                                commit();
                        }
                        if ( event.key === 'Escape' ) {
                                cell.innerHTML = originalHTML; // ESC 取消（§7.3）。
                        }
                } );
        };

        DatabaseController.prototype.patchCell = function ( cell, entryId, key, value, originalHTML ) {
                var self = this;
                var payload = {};
                payload[ key ] = value;

                // 乐观更新：立即显示"保存中"。
                cell.classList.add( 'is-saving' );
                api( 'entries/' + entryId + '/properties/' + key, {
                        method: 'PATCH',
                        data: { value: value }
                } ).then( function ( response ) {
                        cell.classList.remove( 'is-saving' );
                        cell.innerHTML = response.display; // 成功：用服务端渲染替换。
                } ).catch( function ( error ) {
                        // 失败回滚 + toast（验收 C4）。
                        cell.classList.remove( 'is-saving' );
                        cell.innerHTML = originalHTML;
                        toast( T.saveFailed || '保存失败，已恢复原值。', { alert: true } );
                } );
        };

        /* ---------------- 看板拖拽 ---------------- */

        DatabaseController.prototype.initBoardDrag = function () {
                var self = this;
                $$( '.nwp-card[draggable]', this.root ).forEach( function ( card ) {
                        card.addEventListener( 'dragstart', function ( event ) {
                                event.dataTransfer.setData( 'text/plain', card.getAttribute( 'data-nwp-row' ) );
                                event.dataTransfer.effectAllowed = 'move';
                                card.classList.add( 'is-dragging' );
                        } );
                        card.addEventListener( 'dragend', function () {
                                card.classList.remove( 'is-dragging' );
                        } );
                } );

                $$( '[data-nwp-droppable]', this.root ).forEach( function ( column ) {
                        column.addEventListener( 'dragover', function ( event ) {
                                event.preventDefault();
                                column.classList.add( 'is-drop-target' );
                        } );
                        column.addEventListener( 'dragleave', function () {
                                column.classList.remove( 'is-drop-target' );
                        } );
                        column.addEventListener( 'drop', function ( event ) {
                                event.preventDefault();
                                column.classList.remove( 'is-drop-target' );
                                var entryId = event.dataTransfer.getData( 'text/plain' );
                                var groupValue = column.getAttribute( 'data-nwp-group' );
                                var card = $( '[data-nwp-row="' + entryId + '"]', self.root );
                                if ( ! entryId || ! card || groupValue === null ) {
                                        return;
                                }
                                var cardsContainer = column.querySelector( '[data-nwp-cards]' ) || column;
                                var previousParent = card.parentElement;

                                // 乐观移动；失败回弹（F-0339）。
                                cardsContainer.insertBefore( card, cardsContainer.querySelector( '[data-nwp-new-in]' ) );
                                self.patchCell( card, entryId, self.groupKey(), groupValue, '' );
                                // 回弹处理：patch 失败时 reload。
                                setTimeout( function () {
                                        if ( card.parentElement === previousParent ) {
                                                self.reload();
                                        }
                                }, 1500 );
                        } );
                } );
        };

        /* ---------------- 日历 ---------------- */

        DatabaseController.prototype.initCalendar = function () {
                var self = this;
                var calendar = $( '.nwp-calendar', this.root );
                if ( ! calendar ) {
                        return;
                }
                var dateKey = calendar.getAttribute( 'data-nwp-date-key' );
                var monthAttr = calendar.getAttribute( 'data-nwp-month' );

                function shiftMonth( months ) {
                        var current = new Date( monthAttr + 'T00:00:00' );
                        current.setMonth( current.getMonth() + months );
                        monthAttr = current.toISOString().slice( 0, 8 ) + '01';
                        loadMonth( monthAttr );
                }

                function loadMonth( monthStart ) {
                        var endDate = new Date( monthStart + 'T00:00:00' );
                        endDate.setMonth( endDate.getMonth() + 1 );
                        endDate.setDate( 0 );
                        api(
                                'entries?database_id=' + self.databaseId +
                                '&view_id=' + self.viewId +
                                '&per_page=100' +
                                '&filters=' + encodeURIComponent( JSON.stringify( {
                                        relation: 'and',
                                        conditions: [
                                                { key: dateKey, operator: 'on_or_after', value: monthStart },
                                                { key: dateKey, operator: 'on_or_before', value: endDate.toISOString().slice( 0, 10 ) }
                                        ]
                                } ) )
                        ).then( function ( response ) {
                                renderMonth( monthStart, response.items );
                        } ).catch( function () {
                                toast( T.networkError || '网络连接失败。检查网络后重试。', { alert: true } );
                        } );
                }

                function renderMonth( monthStart, items ) {
                        var title = $( '.nwp-calendar-title', calendar );
                        var date = new Date( monthStart + 'T00:00:00' );
                        title.textContent = date.getFullYear() + '年' + ( date.getMonth() + 1 ) + '月';
                        calendar.setAttribute( 'data-nwp-month', monthStart );

                        // 清空全部日期格事件。
                        $$( '.nwp-calendar-day', calendar ).forEach( function ( day ) {
                                $$( ':scope > .nwp-calendar-event, :scope > .nwp-calendar-more', day ).forEach( function ( node ) {
                                        node.remove();
                                } );
                                day.classList.remove( 'nwp-today', 'nwp-out-month' );
                                var dayStr = day.getAttribute( 'data-nwp-day' );
                                day.classList.toggle( 'nwp-out-month', dayStr.slice( 0, 7 ) !== monthStart.slice( 0, 7 ) );
                                var today = new Date().toISOString().slice( 0, 10 );
                                day.classList.toggle( 'nwp-today', dayStr === today );
                        } );

                        // 事件按日分桶（F-0371：非本月淡化由 out-month 样式处理）。
                        var buckets = {};
                        items.forEach( function ( item ) {
                                var value = item.properties[ dateKey ] && item.properties[ dateKey ].raw;
                                if ( value && value.start ) {
                                        var day = String( value.start ).slice( 0, 10 );
                                        if ( ! buckets[ day ] ) {
                                                buckets[ day ] = [];
                                        }
                                        buckets[ day ].push( item );
                                }
                        } );
                        Object.keys( buckets ).forEach( function ( day ) {
                                var cell = $( '.nwp-calendar-day[data-nwp-day="' + day + '"]', calendar );
                                if ( ! cell ) {
                                        return;
                                }
                                buckets[ day ].slice( 0, 3 ).forEach( function ( item ) {
                                        var event = document.createElement( 'a' );
                                        event.className = 'nwp-calendar-event';
                                        event.href = item.permalink;
                                        event.setAttribute( 'draggable', 'true' );
                                        event.setAttribute( 'data-nwp-row', item.id );
                                        event.textContent = item.title;
                                        cell.appendChild( event );
                                } );
                                if ( buckets[ day ].length > 3 ) {
                                        var more = document.createElement( 'span' );
                                        more.className = 'nwp-calendar-more';
                                        more.textContent = '+' + ( buckets[ day ].length - 3 );
                                        cell.appendChild( more );
                                }
                        } );

                        // 拖拽改日期（F-0376）。
                        $$( '.nwp-calendar-event[draggable]', calendar ).forEach( function ( node ) {
                                node.addEventListener( 'dragstart', function ( event ) {
                                        event.dataTransfer.setData( 'text/plain', node.getAttribute( 'data-nwp-row' ) );
                                } );
                        } );
                        $$( '.nwp-calendar-day', calendar ).forEach( function ( day ) {
                                day.addEventListener( 'dragover', function ( event ) {
                                        event.preventDefault();
                                } );
                                day.addEventListener( 'drop', function ( event ) {
                                        event.preventDefault();
                                        var entryId = event.dataTransfer.getData( 'text/plain' );
                                        var newDate = day.getAttribute( 'data-nwp-day' );
                                        if ( entryId && newDate ) {
                                                api( 'entries/' + entryId + '/properties/' + dateKey, {
                                                        method: 'PATCH',
                                                        data: { value: { start: newDate } }
                                                } ).then( function () {
                                                        loadMonth( monthAttr );
                                                } ).catch( function () {
                                                        toast( T.saveFailed || '保存失败，已恢复原值。', { alert: true } );
                                                        loadMonth( monthAttr );
                                                } );
                                        }
                                } );
                        } );
                }

                $( '[data-nwp-cal-prev]', calendar ) && $( '[data-nwp-cal-prev]', calendar ).addEventListener( 'click', function () {
                        shiftMonth( -1 );
                } );
                $( '[data-nwp-cal-next]', calendar ) && $( '[data-nwp-cal-next]', calendar ).addEventListener( 'click', function () {
                        shiftMonth( 1 );
                } );
                $( '[data-nwp-cal-today]', calendar ) && $( '[data-nwp-cal-today]', calendar ).addEventListener( 'click', function () {
                        var now = new Date();
                        monthAttr = now.toISOString().slice( 0, 8 ) + '01';
                        loadMonth( monthAttr );
                } );
        };

        /* ---------------- 待办勾选（F1.7 / F-0109） ---------------- */

        DatabaseController.prototype.initTodos = function () {
                $$( '.nwp-todo', this.root ).forEach( function ( todo ) {
                        initSingleTodo( todo );
                } );
        };

        function initSingleTodo( todo ) {
                var checkbox = $( '.nwp-todo-checkbox', todo );
                if ( ! checkbox || checkbox.dataset.nwpBound ) {
                        return;
                }
                checkbox.dataset.nwpBound = '1';
                checkbox.addEventListener( 'change', function () {
                        var postId = parseInt( todo.getAttribute( 'data-nwp-post' ), 10 );
                        var blockId = todo.getAttribute( 'data-nwp-todo' );
                        var checked = checkbox.checked;
                        todo.classList.toggle( 'is-checked', checked );

                        if ( ! CFG.loggedIn || ! CFG.nonce ) {
                                // 游客：仅本机生效（F-0109）。
                                try {
                                        localStorage.setItem( 'nwp-todo-' + blockId, checked ? '1' : '0' );
                                } catch ( e ) {}
                                toast( T.localOnly || '勾选仅在本机生效' );
                                return;
                        }
                        api( 'todos/' + postId, {
                                method: 'PATCH',
                                data: { block_id: blockId, checked: checked }
                        } ).catch( function () {
                                checkbox.checked = ! checked; // 回滚。
                                todo.classList.toggle( 'is-checked', ! checked );
                                toast( T.saveFailed || '保存失败，已恢复原值。', { alert: true } );
                        } );
                } );

                // 游客恢复本机状态。
                if ( ! CFG.loggedIn ) {
                        try {
                                var stored = localStorage.getItem( 'nwp-todo-' + todo.getAttribute( 'data-nwp-todo' ) );
                                if ( stored === '1' ) {
                                        checkbox.checked = true;
                                        todo.classList.add( 'is-checked' );
                                }
                        } catch ( e ) {}
                }
        }

        /* --------------------------------------------------------------------
         * 快速新建弹窗（前台右下浮动按钮 + 表格"新建"，§6.6）
         * ----------------------------------------------------------------- */

        function quickCreateDialog( databaseId, onDone, groupValue, groupKey ) {
                var overlay = document.createElement( 'div' );
                overlay.className = 'nwp-modal-overlay';
                overlay.setAttribute( 'role', 'dialog' );
                overlay.setAttribute( 'aria-modal', 'true' );
                overlay.setAttribute( 'aria-label', T.newEntry || '新建' );

                var dialog = document.createElement( 'div' );
                dialog.className = 'nwp-modal';
                dialog.innerHTML =
                        '<h3 class="nwp-modal-title"></h3>' +
                        '<input type="text" class="nwp-modal-input" placeholder="' + ( T.titlePlaceholder || '无标题' ) + '" />' +
                        '<div class="nwp-modal-actions">' +
                        '<button type="button" class="nwp-btn nwp-btn-primary nwp-modal-submit"></button>' +
                        '<button type="button" class="nwp-btn nwp-btn-ghost nwp-modal-cancel"></button>' +
                        '</div>';
                overlay.appendChild( dialog );
                document.body.appendChild( overlay );

                $( '.nwp-modal-title', dialog ).textContent = T.newEntry || '新建';
                $( '.nwp-modal-submit', dialog ).textContent = T.newEntry || '新建';
                $( '.nwp-modal-cancel', dialog ).textContent = '取消';

                var input = $( '.nwp-modal-input', dialog );
                input.focus();

                function close() {
                        overlay.remove();
                }
                function submit() {
                        var title = input.value.trim();
                        if ( ! title ) {
                                input.focus();
                                return;
                        }
                        // 需要知道 post_type：用 schema 查。
                        api( 'databases/' + databaseId + '/schema' ).then( function () {
                                return api( 'databases/' + databaseId );
                        } ).then( function ( database ) {
                                var properties = {};
                                if ( groupValue && groupKey && groupValue !== '__empty' ) {
                                        properties[ groupKey ] = groupValue;
                                }
                                return api( 'entries', {
                                        data: {
                                                database_id: databaseId,
                                                title: title,
                                                status: 'draft',
                                                properties: properties
                                        }
                                } );
                        } ).then( function ( entry ) {
                                close();
                                toast( ( T.created || '已创建' ) + '：' + title, {
                                        actionLabel: T.undo || '撤销',
                                        action: function () {
                                                api( 'entries/' + entry.id, { method: 'DELETE' } ).then( function () {
                                                        toast( T.deleted || '已移入回收站' );
                                                        onDone && onDone();
                                                } );
                                        }
                                } );
                                onDone && onDone();
                        } ).catch( function ( error ) {
                                toast( error.message || T.saveFailed || '保存失败', { alert: true } );
                        } );
                }

                $( '.nwp-modal-submit', dialog ).addEventListener( 'click', submit );
                $( '.nwp-modal-cancel', dialog ).addEventListener( 'click', close );
                input.addEventListener( 'keydown', function ( event ) {
                        if ( event.key === 'Enter' ) {
                                submit();
                        }
                        if ( event.key === 'Escape' ) {
                                close(); // Esc 全局退出（F-1000）。
                        }
                } );
                overlay.addEventListener( 'click', function ( event ) {
                        if ( event.target === overlay ) {
                                close();
                        }
                } );
        }

        /* --------------------------------------------------------------------
         * 前台浮动新建按钮（§6.6 入口 3，可关闭）
         * ----------------------------------------------------------------- */

        function initFloatingButton() {
                var button = $( '[data-nwp-float-create]' );
                if ( ! button ) {
                        return;
                }
                button.addEventListener( 'click', function () {
                        quickCreateDialog( parseInt( button.getAttribute( 'data-nwp-db' ), 10 ), function () {
                                window.location.reload();
                        } );
                } );
                var dismiss = $( '[data-nwp-float-dismiss]', button );
                if ( dismiss ) {
                        dismiss.addEventListener( 'click', function ( event ) {
                                event.stopPropagation();
                                button.remove();
                                try {
                                        localStorage.setItem( 'nwp-float-hidden', '1' );
                                } catch ( e ) {}
                        } );
                }
                try {
                        if ( localStorage.getItem( 'nwp-float-hidden' ) === '1' ) {
                                button.remove();
                        }
                } catch ( e ) {}
        }

        /* --------------------------------------------------------------------
         * 目录滚动高亮（F-0234，节流 IntersectionObserver）
         * ----------------------------------------------------------------- */

        function initTocHighlight() {
                var toc = $( '.nwp-toc' );
                if ( ! toc || ! ( 'IntersectionObserver' in window ) ) {
                        return;
                }
                var links = {};
                $$( 'a[href^="#"]', toc ).forEach( function ( link ) {
                        links[ link.getAttribute( 'href' ).slice( 1 ) ] = link;
                } );
                var targets = Object.keys( links ).map( function ( id ) {
                        return document.getElementById( id );
                } ).filter( Boolean );

                if ( ! targets.length ) {
                        return;
                }
                var observer = new IntersectionObserver( function ( entries ) {
                        entries.forEach( function ( entry ) {
                                if ( entry.isIntersecting ) {
                                        Object.values( links ).forEach( function ( link ) {
                                                link.classList.remove( 'is-active' );
                                        } );
                                        links[ entry.target.id ] && links[ entry.target.id ].classList.add( 'is-active' );
                                }
                        } );
                }, { rootMargin: '-20% 0px -70% 0px' } );
                targets.forEach( function ( target ) {
                        observer.observe( target );
                } );
        }


        /* --------------------------------------------------------------------
         * 2.0：地图视图（Leaflet 本地打包；OSM 瓦片）+ 点聚合
         * ----------------------------------------------------------------- */

        function initMaps() {
                var maps = window.NWP_MAPS || [];
                $$( '[data-nwp-map]' ).forEach( function ( root, index ) {
                        var canvas = root.querySelector( '[data-nwp-map-canvas]' );
                        var cfg = maps[ index ] || ( window.NWP_MAPS_DATA && window.NWP_MAPS_DATA[ index ] );
                        if ( ! canvas || ! window.L || ! cfg ) {
                                return;
                        }
                        var map = window.L.map( canvas, { scrollWheelZoom: false } );
                        window.L.tileLayer( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                maxZoom: 18,
                                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                        } ).addTo( map );

                        var markers = ( cfg.markers || [] ).filter( function ( marker ) {
                                return isFinite( marker.lat ) && isFinite( marker.lng );
                        } );

                        // 聚合：手动网格合并（不引入 leaflet.markercluster 额外依赖）。
                        var groups = {};
                        markers.forEach( function ( marker ) {
                                var cell = Math.round( marker.lat * 20 ) + ':' + Math.round( marker.lng * 20 );
                                ( groups[ cell ] = groups[ cell ] || [] ).push( marker );
                        } );

                        var bounds = [];
                        Object.keys( groups ).forEach( function ( cell ) {
                                var list = groups[ cell ];
                                var first = list[ 0 ];
                                var html = '<div class="nwp-map-pop"><a href="' + first.url + '"><strong>' +
                                        ( first.icon ? first.icon + ' ' : '' ) + escapeHtml( first.title ) + '</a></strong>' +
                                        ( first.address ? '<p>' + escapeHtml( first.address ) + '</p>' : '' ) + first.props;
                                if ( list.length > 1 ) {
                                        html += '<p class="nwp-map-pop-count">' + list.length + ' 个地点</p><ul>' +
                                                list.slice( 0, 12 ).map( function ( m ) {
                                                        return '<li><a href="' + m.url + '">' + escapeHtml( m.title ) + '</a></li>';
                                                } ).join( '' ) + '</ul>';
                                }
                                html += '</div>';

                                var marker = window.L.marker( [ first.lat, first.lng ] ).addTo( map )
                                        .bindPopup( html, { maxWidth: 280 } );
                                if ( list.length > 1 ) {
                                        marker.bindTooltip( String( list.length ), { permanent: true, direction: 'top', className: 'nwp-map-cluster' } );
                                }
                                bounds.push( [ first.lat, first.lng ] );
                        } );

                        if ( bounds.length > 1 ) {
                                map.fitBounds( bounds, { padding: [ 24, 24 ] } );
                        } else if ( bounds.length === 1 ) {
                                map.setView( bounds[ 0 ], cfg.zoom || 11 );
                        } else {
                                map.setView( [ 35, 105 ], 3 );
                        }
                        // 滚轮缩放需点一次激活（避免页面滚动被劫持）。
                        map.on( 'click', function () { if ( ! map.scrollWheelZoom.enabled() ) { map.scrollWheelZoom.enable(); } } );
                        map.on( 'mouseout', function () { map.scrollWheelZoom.disable(); } );
                } );
        }

        /* --------------------------------------------------------------------
         * 2.0：甘特依赖箭头（SVG 覆盖层，几何按行条位置计算）
         * ----------------------------------------------------------------- */

        function initTimelineArrows() {
                $$( '.nwp-timeline' ).forEach( function ( timeline ) {
                        var svg = timeline.querySelector( '.nwp-timeline-svg' );
                        var depsRaw = timeline.getAttribute( 'data-nwp-deps' );
                        if ( ! svg || ! depsRaw ) {
                                return;
                        }
                        var deps;
                        try {
                                deps = JSON.parse( depsRaw );
                        } catch ( e ) {
                                return;
                        }
                        if ( ! deps || ! deps.length ) {
                                return;
                        }

                        function draw() {
                                var rowsWrap = timeline.querySelector( '.nwp-timeline-rows' );
                                svg.setAttribute( 'viewBox', '0 0 ' + rowsWrap.scrollWidth + ' ' + rowsWrap.scrollHeight );
                                svg.style.width = rowsWrap.scrollWidth + 'px';
                                svg.style.height = rowsWrap.scrollHeight + 'px';
                                var paths = '';
                                deps.forEach( function ( dep, i ) {
                                        var fromBar = timeline.querySelector( '[data-nwp-row-id="' + dep.from + '"] .nwp-timeline-bar' );
                                        var toBar = timeline.querySelector( '[data-nwp-row-id="' + dep.to + '"] .nwp-timeline-bar' );
                                        if ( ! fromBar || ! toBar ) {
                                                return;
                                        }
                                        var wrap = timeline.getBoundingClientRect();
                                        var fb = fromBar.getBoundingClientRect();
                                        var tb = toBar.getBoundingClientRect();
                                        var x1 = fb.right - wrap.left;
                                        var y1 = fb.top + fb.height / 2 - wrap.top;
                                        var x2 = tb.left - wrap.left;
                                        var y2 = tb.top + tb.height / 2 - wrap.top;
                                        var mx = x1 + ( x2 > x1 ? 18 : -18 );
                                        // 直角折线 + 箭头头部（终点向左）。
                                        paths += '<path d="M' + x1 + ' ' + y1 + ' L' + mx + ' ' + y1 + ' L' + mx + ' ' + y2 + ' L' + ( x2 + 2 ) + ' ' + y2 +
                                                '" class="nwp-dep-line" data-dep="' + i + '"></path>';
                                        paths += '<path d="M' + x2 + ' ' + y2 + ' l-8 -4 l0 8 z" class="nwp-dep-head" data-dep="' + i + '"></path>';
                                } );
                                svg.innerHTML = paths;
                        }

                        draw();
                        window.addEventListener( 'resize', debounce( draw, 150 ) );
                        timeline.addEventListener( 'scroll', function () {
                                svg.style.transform = 'translateX(' + timeline.scrollLeft + 'px)';
                        }, true );
                } );
        }

        /* --------------------------------------------------------------------
         * 2.0：KaTeX 公式渲染（math 区块；失败保留原文）
         * ----------------------------------------------------------------- */

        function initMath() {
                var nodes = $$( '[data-nwp-math]' );
                if ( ! nodes.length || ! window.katex ) {
                        return;
                }
                nodes.forEach( function ( node ) {
                        var expr = node.getAttribute( 'data-nwp-math' );
                        var display = '1' === node.getAttribute( 'data-display' );
                        var target = node.querySelector( '.nwp-math-rendered' );
                        if ( ! target ) {
                                target = document.createElement( 'span' );
                                target.className = 'nwp-math-rendered';
                                node.insertBefore( target, node.firstChild );
                        }
                        try {
                                window.katex.render( expr, target, { displayMode: display, throwOnError: false } );
                        } catch ( e ) {
                                target.textContent = expr; // F-0650：错误不白屏。
                        }
                } );
        }

        /* --------------------------------------------------------------------
         * 2.0：数据脉搏（视图自动刷新提示，30s 轮询）
         * ----------------------------------------------------------------- */

        function initPulse() {
                if ( ! CFG.loggedIn ) {
                        return;
                }
                $$( '[data-nwp-pulse]' ).forEach( function ( seed ) {
                        var databaseId = seed.getAttribute( 'data-nwp-pulse' );
                        var last = parseInt( seed.textContent, 10 ) || 0;

                        // 2.1：WebSocket 实时通道在线时不再轮询（失败自动降级到下面的 REST 轮询）。
                        if ( window.NWP_LIVE ) {
                                window.NWP_LIVE.subscribeDatabase( databaseId );
                                window.NWP_LIVE.on( function ( message ) {
                                        if ( 'pulse' === message.type && String( message.database ) === String( databaseId ) && message.pulse > last ) {
                                                last = message.pulse;
                                                notifyRefresh();
                                        }
                                } );
                        }

                        window.setInterval( function () {
                                if ( window.NWP_LIVE && window.NWP_LIVE.connected ) {
                                        return; // WS 在线时跳过本轮 REST 轮询。
                                }
                                api( 'collab/pulse/' + databaseId ).then( function ( payload ) {
                                        if ( payload.pulse > last ) {
                                                last = payload.pulse;
                                                notifyRefresh();
                                        }
                                } ).catch( function () {} );
                        }, 30000 );
                } );
        }

        function notifyRefresh() {
                if ( $( '.nwp-pulse-toast' ) ) {
                        return;
                }
                var toast = document.createElement( 'div' );
                toast.className = 'nwp-pulse-toast';
                toast.setAttribute( 'role', 'status' );
                toast.innerHTML = '<span>' + ( T.dataChanged || '数据刚被他人更新' ) + '</span> <button type="button" class="nwp-btn nwp-btn-ghost nwp-btn-xs">' + ( T.refreshNow || '刷新' ) + '</button> <button type="button" class="nwp-pulse-close" aria-label="×">×</button>';
                document.body.appendChild( toast );
                toast.querySelector( '.nwp-btn' ).addEventListener( 'click', function () {
                        window.location.reload();
                } );
                toast.querySelector( '.nwp-pulse-close' ).addEventListener( 'click', function () {
                        toast.remove();
                } );
        }

        /* --------------------------------------------------------------------
         * 2.0：区块评论气泡 + 抽屉（附录 H6）
         * ----------------------------------------------------------------- */

        function initBlockComments() {
                // 页面级开关：body data。
                if ( '0' === document.body.getAttribute( 'data-nwp-page-comments' ) ) {
                        return;
                }
                if ( ! CFG.loggedIn || ! CFG.postId ) {
                        return; // 访客走底部无 JS 总览（服务端渲染）。
                }

                var drawer = document.createElement( 'aside' );
                drawer.className = 'nwp-comments-drawer';
                drawer.setAttribute( 'role', 'dialog' );
                drawer.setAttribute( 'aria-label', T.commentsTitle || '区块讨论' );
                drawer.hidden = true;
                document.body.appendChild( drawer );

                var currentBlock = null;

                function loadComments( blockId ) {
                        return api( 'collab/comments/' + CFG.postId + '?block=' + encodeURIComponent( blockId ) ).catch( function () {
                                return [];
                        } );
                }

                function renderDrawer( blockId, comments ) {
                        var open = comments.filter( function ( c ) { return ! c.resolved; } );
                        var resolved = comments.filter( function ( c ) { return c.resolved; } );
                        var html = '<header><strong>' + ( T.commentsTitle || '区块讨论' ) + '</strong>' +
                                '<button type="button" class="nwp-comments-close" aria-label="' + ( T.close || '关闭' ) + '">×</button></header>';
                        html += '<ul class="nwp-comments-list">';
                        open.slice( 0, 20 ).forEach( function ( c ) {
                                html += '<li class="nwp-comment"><img class="nwp-comment-avatar" src="' + c.avatar + '" alt="">' +
                                        '<div class="nwp-comment-body"><strong>' + escapeHtml( c.author ) + '</strong><p>' + escapeHtml( c.content ) + '</p>' +
                                        '<button type="button" class="nwp-comment-resolve" data-id="' + c.id + '">' + ( T.markResolved || '标记已解决' ) + '</button></div></li>';
                        } );
                        html += '</ul>';
                        if ( resolved.length ) {
                                html += '<details class="nwp-comments-resolved"><summary>' + ( T.resolved || '已解决' ) + '（' + resolved.length + '）</summary><ul class="nwp-comments-list">' +
                                        resolved.map( function ( c ) {
                                                return '<li class="nwp-comment is-resolved"><img class="nwp-comment-avatar" src="' + c.avatar + '" alt="">' +
                                                        '<div class="nwp-comment-body"><strong>' + escapeHtml( c.author ) + '</strong><p>' + escapeHtml( c.content ) + '</p></div></li>';
                                        } ).join( '' ) + '</ul></details>';
                        }
                        if ( ! comments.length ) {
                                html += '<p class="nwp-comments-empty">' + ( T.commentEmpty || '还没有人评论这个块，写下第一条。' ) + '</p>';
                        }
                        html += '<footer><textarea rows="3" placeholder="' + ( T.commentPlaceholder || '对这个区块说点什么…' ) + '"></textarea>' +
                                '<button type="button" class="nwp-btn nwp-btn-primary nwp-btn-sm">' + ( T.send || '发表讨论' ) + '</button></footer>';
                        drawer.innerHTML = html;

                        drawer.querySelector( '.nwp-comments-close' ).addEventListener( 'click', closeDrawer );
                        drawer.querySelector( 'footer button' ).addEventListener( 'click', function () {
                                var text = drawer.querySelector( 'textarea' ).value.trim();
                                if ( ! text ) {
                                        return;
                                }
                                api( 'collab/comments', {
                                        method: 'POST',
                                        data: { post_id: CFG.postId, block: blockId, content: text }
                                } ).then( function ( comments ) {
                                        renderDrawer( blockId, comments || [] );
                                } ).catch( function ( error ) {
                                        window.alert( ( error && error.message ) || ( T.saveFailed || '发送失败' ) );
                                } );
                        } );
                        $$( '.nwp-comment-resolve', drawer ).forEach( function ( btn ) {
                                btn.addEventListener( 'click', function () {
                                        api( 'collab/comments/' + btn.getAttribute( 'data-id' ) + '/resolve', {
                                                method: 'POST',
                                                data: { resolved: true }
                                        } ).then( function () {
                                                loadComments( blockId ).then( function ( comments ) {
                                                        renderDrawer( blockId, comments );
                                                } );
                                        } );
                                } );
                        } );
                }

                function openDrawer( blockId ) {
                        currentBlock = blockId;
                        drawer.hidden = false;
                        document.body.classList.add( 'nwp-drawer-open' );
                        location.hash = 'comment-' + blockId; // H6：可分享定位。
                        renderDrawer( blockId, [] );
                        loadComments( blockId ).then( function ( comments ) {
                                if ( currentBlock === blockId ) {
                                        renderDrawer( blockId, comments );
                                }
                        } );
                        var textarea = drawer.querySelector( 'textarea' );
                        if ( textarea ) {
                                textarea.focus();
                        }
                }

                function closeDrawer() {
                        drawer.hidden = true;
                        document.body.classList.remove( 'nwp-drawer-open' );
                        currentBlock = null;
                        // H6：关闭不清 hash，避免破坏锚点。
                }

                // 气泡按钮：每个可评论块右侧（hover / 移动端常显小号）。
                $$( '[data-nwp-block]' ).forEach( function ( node ) {
                        if ( '0' === node.getAttribute( 'data-nwp-comments' ) ) {
                                return; // 块级关闭：不渲染入口。
                        }
                        var btn = document.createElement( 'button' );
                        btn.type = 'button';
                        btn.className = 'nwp-comment-bubble';
                        btn.setAttribute( 'aria-label', T.commentsTitle || '区块讨论' );
                        btn.textContent = '💬';
                        btn.addEventListener( 'click', function ( e ) {
                                e.preventDefault();
                                e.stopPropagation();
                                openDrawer( node.getAttribute( 'data-nwp-block' ) );
                        } );
                        node.appendChild( btn );
                } );

                // Esc 关闭（H9）。
                document.addEventListener( 'keydown', function ( e ) {
                        if ( 'Escape' === e.key && ! drawer.hidden ) {
                                closeDrawer();
                        }
                        // Cmd/Ctrl+Shift+M：当前视口内第一个可评论块（H9 键盘）。
                        if ( ( e.metaKey || e.ctrlKey ) && e.shiftKey && 'M' === e.key.toUpperCase() ) {
                                var first = $( '[data-nwp-block][data-nwp-comments="1"]' ) || $( '[data-nwp-block]' );
                                if ( first ) {
                                        openDrawer( first.getAttribute( 'data-nwp-block' ) );
                                }
                        }
                } );
        }

        /* --------------------------------------------------------------------
         * 2.0：按钮属性（Notion Button：设置属性 / 打开链接）
         * ----------------------------------------------------------------- */

        function initPropertyButtons() {
                $$( '.nwp-property-button' ).forEach( function ( btn ) {
                        btn.addEventListener( 'click', function () {
                                var postId = btn.closest( '[data-nwp-row]' );
                                postId = postId ? postId.getAttribute( 'data-nwp-row' ) : CFG.postId;
                                if ( ! postId ) {
                                        return;
                                }
                                var key = btn.getAttribute( 'data-nwp-button' );
                                api( 'collab/button/' + postId + '/' + key, { method: 'POST' } ).then( function ( result ) {
                                        if ( 'open_url' === result.action ) {
                                                window.open( result.url, '_blank', 'noopener' );
                                                return;
                                        }
                                        // set_property：轻提示 + 就地重载视图数据。
                                        if ( window.nwpToast ) {
                                                window.nwpToast( T.saved || '已更新' );
                                        } else {
                                                btn.classList.add( 'is-done' );
                                        }
                                } ).catch( function ( error ) {
                                        window.alert( ( error && error.message ) || ( T.saveFailed || '操作失败' ) );
                                } );
                        } );
                } );
        }

        window.nwpToast = function ( message ) {
                var toast = document.createElement( 'div' );
                toast.className = 'nwp-pulse-toast';
                toast.setAttribute( 'role', 'status' );
                toast.innerHTML = '<span>' + escapeHtml( message ) + '</span>';
                document.body.appendChild( toast );
                window.setTimeout( function () {
                        toast.classList.add( 'is-leaving' );
                        window.setTimeout( function () { toast.remove(); }, 300 );
                }, 2400 );
        };

        /* --------------------------------------------------------------------
         * 启动
         * ----------------------------------------------------------------- */

        document.addEventListener( 'DOMContentLoaded', function () {
                $$( '.nwp-database' ).forEach( function ( root ) {
                        root._nwpController = new DatabaseController( root );
                } );
                $$( '.nwp-todo' ).forEach( function ( todo ) {
                        initSingleTodo( todo );
                } );
                initFloatingButton();
                initTocHighlight();
                initMaps();
                initTimelineArrows();
                initMath();
                initPulse();
                initBlockComments();
                initPropertyButtons();

                // 移动端筛选抽屉（§7.6：底部抽屉）。
                var filterToggle = $( '[data-nwp-filter-toggle]' );
                if ( filterToggle ) {
                        filterToggle.addEventListener( 'click', function () {
                                document.body.classList.toggle( 'nwp-filter-open' );
                        } );
                }
        } );
} )();
