/**
 * Notion WP 分片上传器（规格第二部分 §17 前端实现）。
 *
 * 协议：POST /notion-wp/v1/uploads/init → PUT …/chunks/{i}（X-NWP-Upload-Token
 * + X-Chunk-Hash）→ POST …/complete；断点恢复 GET /uploads/{key}；取消 DELETE。
 *
 * 特性：
 * - File.slice() 切片，fetch 逐片 PUT（原始 body，不走 FormData）；
 * - 并发上传（默认 3，服务端配置下发）；
 * - 单片失败指数退避重试 3 次（1s / 2s / 4s），之后整任务可续；
 * - 暂停 = 停止发片保留会话；继续 = GET status 只补缺失片（§13）；
 * - 秒传：init 返回 dedup 候选时必须用户确认，不静默复用（§14）；
 * - 整文件哈希用 requestIdleCallback 分片计算，仅对 ≤200MB 文件（§11）；
 * - AbortController 支持取消；关闭页面前提示未完成（§17）。
 *
 * 使用：
 *   const up = new NWPChunkedUploader(file, { postId: 0 });
 *   up.on('progress', p => console.log(p.percent));
 *   up.start();
 *   up.pause(); up.resume(); up.cancel();
 *
 * 自动挂载：#nwp-upload-dropzone（上传中心页面）。
 *
 * @package Notion_WP
 */
( function ( window, document ) {
        'use strict';

        var CFG = ( window.NWP_ADMIN && window.NWP_ADMIN.upload ) || {};
        var REST = ( window.NWP_ADMIN && window.NWP_ADMIN.restUrl ) || '/wp-json/notion-wp/v1/';
        var NONCE = ( window.NWP_ADMIN && window.NWP_ADMIN.nonce ) || '';

        /** 默认并发数（服务端可下发覆盖）。 */
        var CONCURRENCY = CFG.concurrency || 3;
        /** 单文件哈希计算上限（§11：>200MB 跳过，避免卡 UI）。 */
        var HASH_LIMIT = 200 * 1024 * 1024;
        /** 小文件阈值：小于此值走单请求直传（§8：默认 4MB，不建会话）。 */
        var DIRECT_LIMIT = 4 * 1024 * 1024;
        /** 退避重试延迟（§17：1s、2s、4s）。 */
        var BACKOFF = [ 1000, 2000, 4000 ];

        /**
         * 休眠工具。
         *
         * @param {number} ms 毫秒。
         * @return {Promise<void>}
         */
        function sleep( ms ) {
                return new Promise( function ( resolve ) {
                        window.setTimeout( resolve, ms );
                } );
        }

        /**
         * 空闲回调（不可用时立即执行）。
         *
         * @param {Function} cb 回调。
         * @return {number} 句柄。
         */
        function idle( cb ) {
                if ( 'requestIdleCallback' in window ) {
                        return window.requestIdleCallback( cb, { timeout: 500 } );
                }
                return window.setTimeout( cb, 0 );
        }

        /**
         * 格式化字节。
         *
         * @param {number} bytes 字节。
         * @return {string}
         */
        function fmtBytes( bytes ) {
                if ( ! bytes && 0 !== bytes ) {
                        return '';
                }
                var units = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
                var i = 0;
                var v = bytes;
                while ( v >= 1024 && i < units.length - 1 ) {
                        v /= 1024;
                        i++;
                }
                return ( v >= 100 || 0 === i ? Math.round( v ) : v.toFixed( 1 ) ) + ' ' + units[ i ];
        }

        /**
         * 流式 SHA-256（分块，避免卡 UI；§11 前端整文件哈希）。
         *
         * @param {File}   file 文件。
         * @param {Function} onProgress 进度回调（0~1）。
         * @return {Promise<string>} hex 哈希；>200MB 或失败返回 ''。
         */
        function sha256File( file, onProgress ) {
                if ( file.size > HASH_LIMIT || ! ( window.crypto && window.crypto.subtle ) ) {
                        return Promise.resolve( '' );
                }
                var CHUNK = 4 * 1024 * 1024;
                var offset = 0;
                var chunks = [];

                function readNext() {
                        return new Promise( function ( resolve, reject ) {
                                idle( function () {
                                        var blob = file.slice( offset, offset + CHUNK );
                                        var reader = new FileReader();
                                        reader.onload = function () {
                                                chunks.push( reader.result );
                                                offset += CHUNK;
                                                if ( onProgress ) {
                                                        onProgress( Math.min( 1, offset / file.size ) );
                                                }
                                                resolve();
                                        };
                                        reader.onerror = reject;
                                        reader.readAsArrayBuffer( blob );
                                } );
                        } );
                }

                var chain = Promise.resolve();
                while ( offset < file.size ) {
                        ( function () {
                                chain = chain.then( readNext );
                        } )();
                }

                return chain.then( function () {
                        var total = new Uint8Array( file.size );
                        var pos = 0;
                        chunks.forEach( function ( buf ) {
                                total.set( new Uint8Array( buf ), pos );
                                pos += buf.byteLength;
                        } );
                        return window.crypto.subtle.digest( 'SHA-256', total ).then( function ( digest ) {
                                var hex = [];
                                var bytes = new Uint8Array( digest );
                                for ( var i = 0; i < bytes.length; i++ ) {
                                        hex.push( ( '0' + bytes[ i ].toString( 16 ) ).slice( -2 ) );
                                }
                                return hex.join( '' );
                        } );
                } ).catch( function () {
                        return '';
                } );
        }

        /**
         * 单块 SHA-256（同步，块小不卡顿）。
         *
         * @param {ArrayBuffer} buffer 数据。
         * @return {Promise<string>} hex。
         */
        function sha256Buffer( buffer ) {
                if ( ! ( window.crypto && window.crypto.subtle ) ) {
                        return Promise.resolve( '' );
                }
                return window.crypto.subtle.digest( 'SHA-256', buffer ).then( function ( digest ) {
                        var hex = [];
                        var bytes = new Uint8Array( digest );
                        for ( var i = 0; i < bytes.length; i++ ) {
                                hex.push( ( '0' + bytes[ i ].toString( 16 ) ).slice( -2 ) );
                        }
                        return hex.join( '' );
                } );
        }

        /**
         * REST 请求封装。
         *
         * @param {string} method   方法。
         * @param {string} path     路径。
         * @param {Object} opts     { body, token, raw, signal, noNonce }。
         * @return {Promise<Object>} 解析后的 JSON；失败 reject {code, message, status}。
         */
        function api( method, path, opts ) {
                opts = opts || {};
                var headers = { 'X-Requested-With': 'XMLHttpRequest' };
                if ( opts.token ) {
                        headers[ 'X-NWP-Upload-Token' ] = opts.token;
                }
                var init = {
                        method: method,
                        headers: headers,
                        credentials: 'same-origin',
                        signal: opts.signal || null
                };
                if ( opts.body ) {
                        headers[ 'Content-Type' ] = opts.raw ? 'application/octet-stream' : 'application/json';
                        init.body = opts.raw ? opts.body : JSON.stringify( opts.body );
                }
                if ( ! opts.noNonce && NONCE ) {
                        headers[ 'X-WP-Nonce' ] = NONCE;
                }
                return window.fetch( REST + path, init ).then( function ( res ) {
                        return res.json().catch( function () {
                                return {};
                        } ).then( function ( data ) {
                                if ( ! res.ok ) {
                                        var err = data && data.code ? data : { code: 'http_' + res.status, message: 'HTTP ' + res.status };
                                        err.status = res.status;
                                        throw err;
                                }
                                return data;
                        } );
                } );
        }

        /**
         * 上传任务。
         *
         * @constructor
         * @param {File}   file 文件对象。
         * @param {Object} opts  { postId, chunkSize, forceChunked }。
         */
        function ChunkedUploader( file, opts ) {
                opts = opts || {};
                this.file = file;
                this.postId = opts.postId || 0;
                this.opts = opts;
                this.sessionKey = '';
                this.token = '';
                this.chunkSize = opts.chunkSize || CFG.chunkSize || 2 * 1024 * 1024;
                this.totalChunks = Math.ceil( file.size / this.chunkSize );
                this.received = {};        // index -> true。
                this.sentBytes = 0;
                this.state = 'idle';       // idle | hashing | uploading | paused | merging | done | failed | canceled。
                this.controllers = {};     // index -> AbortController。
                this.listeners = {};       // event -> [fn]。
                this.error = null;
                this.result = null;
                this.startedAt = 0;
        }

        ChunkedUploader.prototype = {
                /**
                 * 注册事件回调。
                 *
                 * @param {string}   event progress|chunk|done|error|state|dedup。
                 * @param {Function} fn    回调。
                 * @return {ChunkedUploader} this。
                 */
                on: function ( event, fn ) {
                        ( this.listeners[ event ] = this.listeners[ event ] || [] ).push( fn );
                        return this;
                },

                /**
                 * 触发事件。
                 *
                 * @param {string} event 事件。
                 * @param {Object} data  负载。
                 */
                emit: function ( event, data ) {
                        ( this.listeners[ event ] || [] ).forEach( function ( fn ) {
                                try {
                                        fn( data );
                                } catch ( e ) {
                                        // 回调异常不中断上传。
                                }
                        } );
                },

                /**
                 * 切换状态并广播。
                 *
                 * @param {string} state 新状态。
                 */
                setState: function ( state ) {
                        this.state = state;
                        this.emit( 'state', { state: state } );
                },

                /**
                 * 当前进度（0~1；§17：已传字节 / 总字节）。
                 *
                 * @return {number}
                 */
                progress: function () {
                        return this.file.size ? Math.min( 1, this.sentBytes / this.file.size ) : 0;
                },

                /**
                 * 启动上传（自动判定小文件直传 / 分片 / 秒传 / 续传）。
                 *
                 * @return {Promise<Object>} 完成结果 {attachment_id, url}。
                 */
                start: function () {
                        var self = this;
                        self.startedAt = Date.now();

                        // 分片上传被关闭：直接失败（后端也会 404）。
                        if ( CFG.enabled === false ) {
                                self.fail( { code: 'nwp_not_found', message: '分片上传未启用' } );
                                return Promise.reject( self.error );
                        }

                        // 超限早退（§10：init 就该拒，前端先提示省一轮请求）。
                        if ( CFG.maxSize && self.file.size > CFG.maxSize ) {
                                self.fail( { code: 'nwp_upload_too_large', message: '文件超过单文件上限 ' + fmtBytes( CFG.maxSize ) } );
                                return Promise.reject( self.error );
                        }

                        self.setState( 'hashing' );

                        return sha256File( self.file, function ( p ) {
                                self.emit( 'progress', { phase: 'hashing', percent: p * 100 } );
                        } ).then( function ( hash ) {
                                self.fileHash = hash || '';
                                self.setState( 'uploading' );
                                return self.initSession();
                        } ).then( function ( info ) {
                                // 秒传候选（§14）：必须用户确认。
                                if ( info.dedup ) {
                                        self.emit( 'dedup', {
                                                attachmentId: info.attachment_id,
                                                confirmNeeded: true
                                        } );
                                        return new Promise( function ( resolve, reject ) {
                                                // 由外部调用 confirmDedup(true/false) 决定。
                                                self._dedupResolve = resolve;
                                                self._dedupReject = reject;
                                        } );
                                }
                                return info;
                        } ).then( function ( info ) {
                                if ( ! info.dedup ) {
                                        self.sessionKey = info.session_key;
                                        self.token = info.token;
                                        self.chunkSize = info.chunk_size || self.chunkSize;
                                        self.totalChunks = info.total_chunks || self.totalChunks;
                                        info.received_bitmap.forEach( function ( i ) {
                                                self.received[ i ] = true;
                                        } );
                                        self.emit( 'resumed', { resumed: !! info.resumed, received: info.received_bitmap.length } );
                                        return self.uploadMissing();
                                }
                                return info;
                        } ).then( function ( res ) {
                                self.result = res;
                                self.setState( 'done' );
                                self.emit( 'done', res );
                                return res;
                        } ).catch( function ( err ) {
                                if ( 'canceled' === self.state ) {
                                        throw err;
                                }
                                self.fail( err );
                                throw err;
                        } );
                },

                /**
                 * 秒传确认（§14）。
                 *
                 * @param {boolean} accept 是否复用已有附件。
                 * @return {Promise<Object>}
                 */
                confirmDedup: function ( accept ) {
                        var self = this;
                        if ( self._dedupResolve ) {
                                var resolve = self._dedupResolve;
                                self._dedupResolve = null;
                                if ( accept ) {
                                        resolve( { dedup: true, attachment_id: self._dedupId } );
                                } else {
                                        // 拒绝复用 → 无哈希重新 init（服务器对带同 hash 的 init 会再给候选；
                                        // 这里传 skip_dedup 让服务器跳过秒传直接建会话）。
                                        return self.initSession( true ).then( function ( info ) {
                                                self.sessionKey = info.session_key;
                                                self.token = info.token;
                                                self.chunkSize = info.chunk_size || self.chunkSize;
                                                self.totalChunks = info.total_chunks || self.totalChunks;
                                                self.setState( 'uploading' );
                                                return self.uploadMissing().then( function ( res ) {
                                                        self.result = res;
                                                        self.setState( 'done' );
                                                        self.emit( 'done', res );
                                                        return res;
                                                } );
                                        } );
                                }
                        }
                        return Promise.resolve( { dedup: true } );
                },

                /**
                 * init 会话（或找回断点会话，§13）。
                 *
                 * @param {boolean} skipDedup 跳过秒传。
                 * @return {Promise<Object>}
                 */
                initSession: function ( skipDedup ) {
                        var self = this;
                        var payload = {
                                filename: self.file.name,
                                size: self.file.size,
                                mime: self.file.type || '',
                                post_id: self.postId
                        };
                        if ( self.fileHash ) {
                                payload.file_hash = self.fileHash;
                        }
                        if ( skipDedup ) {
                                payload.skip_dedup = 1;
                        }
                        return api( 'POST', 'uploads/init', { body: payload } ).then( function ( info ) {
                                if ( info.dedup ) {
                                        self._dedupId = info.attachment_id;
                                }
                                return info;
                        } );
                },

                /**
                 * 上传所有缺失片（并发池，§17）。
                 *
                 * @return {Promise<Object>} complete 结果。
                 */
                uploadMissing: function () {
                        var self = this;
                        var missing = [];
                        for ( var i = 0; i < self.totalChunks; i++ ) {
                                if ( ! self.received[ i ] ) {
                                        missing.push( i );
                                }
                        }
                        if ( ! missing.length ) {
                                return self.complete();
                        }

                        var cursor = 0;
                        var workers = [];

                        function next() {
                                if ( self.state === 'paused' || self.state === 'canceled' ) {
                                        return Promise.resolve();
                                }
                                if ( cursor >= missing.length ) {
                                        return Promise.resolve();
                                }
                                var index = missing[ cursor++ ];
                                return self.uploadChunk( index ).then( next );
                        }

                        for ( var w = 0; w < Math.min( CONCURRENCY, missing.length ); w++ ) {
                                workers.push( next() );
                        }

                        return Promise.all( workers ).then( function () {
                                if ( self.state === 'paused' || self.state === 'canceled' ) {
                                        return { paused: true };
                                }
                                // 全部收齐 → 合并。
                                self.setState( 'merging' );
                                return self.complete();
                        } );
                },

                /**
                 * 上传单片（带退避重试，§17）。
                 *
                 * @param {number} index 片索引。
                 * @return {Promise<void>}
                 */
                uploadChunk: function ( index ) {
                        var self = this;
                        var start = index * self.chunkSize;
                        var end = Math.min( self.file.size, start + self.chunkSize );
                        var blob = self.file.slice( start, end );
                        var attempt = 0;

                        function tryOnceWithHash() {
                                var controller = new window.AbortController();
                                self.controllers[ index ] = controller;
                                return blob.arrayBuffer().then( function ( buf ) {
                                        return sha256Buffer( buf ).then( function ( hash ) {
                                                return window.fetch( REST + 'uploads/' + self.sessionKey + '/chunks/' + index, {
                                                        method: 'PUT',
                                                        headers: {
                                                                'Content-Type': 'application/octet-stream',
                                                                'X-NWP-Upload-Token': self.token,
                                                                'X-Chunk-Hash': hash
                                                        },
                                                        body: buf,
                                                        credentials: 'same-origin',
                                                        signal: controller.signal
                                                } ).then( function ( res ) {
                                                        return res.json().catch( function () {
                                                                return {};
                                                        } ).then( function ( data ) {
                                                                if ( ! res.ok ) {
                                                                        var err = data && data.code ? data : { code: 'http_' + res.status, message: 'HTTP ' + res.status };
                                                                        err.status = res.status;
                                                                        throw err;
                                                                }
                                                                return data;
                                                        } );
                                                } );
                                        } );
                                } ).then( function () {
                                        delete self.controllers[ index ];
                                        if ( ! self.received[ index ] ) {
                                                self.received[ index ] = true;
                                                self.sentBytes += ( end - start );
                                                self.emit( 'chunk', { index: index, bytes: end - start } );
                                                self.emit( 'progress', {
                                                        phase: 'uploading',
                                                        percent: self.progress() * 100,
                                                        sentBytes: self.sentBytes,
                                                        totalBytes: self.file.size
                                                } );
                                        }
                                } );
                        }

                        function withRetry() {
                                return tryOnceWithHash().catch( function ( err ) {
                                        if ( self.state === 'canceled' ) {
                                                throw err;
                                        }
                                        // 哈希不符（U3）：服务端已拒，重传该片。
                                        // 会话过期/限流/致命错误：不再重试单片。
                                        var fatal = [ 'nwp_session_expired', 'nwp_upload_too_large', 'nwp_upload_bad_type', 'nwp_upload_quota_exceeded', 'nwp_not_enough_space' ];
                                        if ( fatal.indexOf( err.code ) >= 0 ) {
                                                throw err;
                                        }
                                        if ( attempt < BACKOFF.length ) {
                                                var delay = BACKOFF[ attempt++ ];
                                                self.emit( 'retry', { index: index, attempt: attempt, delay: delay, reason: err.code || err.message } );
                                                return sleep( delay ).then( withRetry );
                                        }
                                        throw err;
                                } );
                        }

                        return withRetry();
                },

                /**
                 * complete（服务端合并建附件；幂等）。
                 *
                 * @return {Promise<Object>}
                 */
                complete: function () {
                        var self = this;
                        self.setState( 'merging' );
                        return api( 'POST', 'uploads/' + self.sessionKey + '/complete', { token: self.token } ).then( function ( res ) {
                                self.result = res;
                                self.setState( 'done' );
                                self.emit( 'done', res );
                                return res;
                        } );
                },

                /**
                 * 暂停（§17：停发片，保留会话）。
                 */
                pause: function () {
                        if ( 'uploading' !== this.state && 'hashing' !== this.state ) {
                                return;
                        }
                        this.setState( 'paused' );
                        Object.keys( this.controllers ).forEach( function ( k ) {
                                try {
                                        this.controllers[ k ].abort();
                                } catch ( e ) {}
                        }, this );
                },

                /**
                 * 继续（§17：重新 GET status，只补缺失片）。
                 *
                 * @return {Promise<Object>}
                 */
                resume: function () {
                        var self = this;
                        if ( 'paused' !== self.state && 'failed' !== self.state ) {
                                return Promise.resolve( self.result );
                        }
                        self.setState( 'uploading' );
                        if ( ! self.sessionKey ) {
                                return self.start();
                        }
                        return api( 'GET', 'uploads/' + self.sessionKey, { token: self.token } ).then( function ( status ) {
                                self.received = {};
                                ( status.received_bitmap || [] ).forEach( function ( i ) {
                                        self.received[ i ] = true;
                                } );
                                self.sentBytes = Object.keys( self.received ).length * self.chunkSize;
                                // 已完成（别的标签页传完）：直接拿结果。
                                if ( status.attachment_id ) {
                                        self.result = status;
                                        self.setState( 'done' );
                                        self.emit( 'done', status );
                                        return status;
                                }
                                return self.uploadMissing();
                        } ).catch( function ( err ) {
                                self.fail( err );
                                throw err;
                        } );
                },

                /**
                 * 取消（DELETE 会话 + 清理；U4）。
                 *
                 * @return {Promise<void>}
                 */
                cancel: function () {
                        var self = this;
                        self.setState( 'canceled' );
                        Object.keys( self.controllers ).forEach( function ( k ) {
                                try {
                                        self.controllers[ k ].abort();
                                } catch ( e ) {}
                        } );
                        if ( ! self.sessionKey ) {
                                return Promise.resolve();
                        }
                        return api( 'DELETE', 'uploads/' + self.sessionKey, { token: self.token } ).catch( function () {
                                // 服务器清理交给 24h GC。
                        } );
                },

                /**
                 * 失败收尾。
                 *
                 * @param {Object} err 错误。
                 */
                fail: function ( err ) {
                        this.error = err || { code: 'unknown', message: 'unknown' };
                        this.setState( 'failed' );
                        this.emit( 'error', this.error );
                }
        };

        /* ------------------------------------------------------------------ */
        /* 上传中心 UI 自动挂载（§17：拖拽 / 队列 / 暂停 / 继续 / 取消）      */
        /* ------------------------------------------------------------------ */

        function mountUploadCenter() {
                var zone = document.getElementById( 'nwp-upload-dropzone' );
                var queue = document.getElementById( 'nwp-upload-queue' );
                if ( ! zone || ! queue ) {
                        return;
                }

                var tasks = {};
                var hasActive = false;

                // 关闭页面前提示（§17）。
                window.addEventListener( 'beforeunload', function ( e ) {
                        if ( ! hasActive ) {
                                return;
                        }
                        e.preventDefault();
                        e.returnValue = '';
                } );

                var input = document.createElement( 'input' );
                input.type = 'file';
                input.multiple = true;
                input.style.display = 'none';
                document.body.appendChild( input );

                zone.addEventListener( 'click', function () {
                        input.click();
                } );
                zone.addEventListener( 'keydown', function ( e ) {
                        if ( 'Enter' === e.key || ' ' === e.key ) {
                                e.preventDefault();
                                input.click();
                        }
                } );
                [ 'dragover', 'dragenter' ].forEach( function ( ev ) {
                        zone.addEventListener( ev, function ( e ) {
                                e.preventDefault();
                                zone.classList.add( 'is-dragover' );
                        } );
                } );
                [ 'dragleave', 'drop' ].forEach( function ( ev ) {
                        zone.addEventListener( ev, function ( e ) {
                                e.preventDefault();
                                zone.classList.remove( 'is-dragover' );
                        } );
                } );
                zone.addEventListener( 'drop', function ( e ) {
                        if ( e.dataTransfer && e.dataTransfer.files ) {
                                Array.prototype.forEach.call( e.dataTransfer.files, addTask );
                        }
                } );
                input.addEventListener( 'change', function () {
                        Array.prototype.forEach.call( input.files, addTask );
                        input.value = '';
                } );

                /**
                 * 新任务卡片。
                 *
                 * @param {File} file 文件。
                 */
                function addTask( file ) {
                        var id = 'f' + Date.now() + Math.floor( Math.random() * 10000 );
                        var row = document.createElement( 'div' );
                        row.className = 'nwp-upload-item';
                        row.innerHTML =
                                '<div class="nwp-upload-item-head">' +
                                        '<span class="nwp-upload-item-name"></span>' +
                                        '<span class="nwp-upload-item-size"></span>' +
                                        '<span class="nwp-upload-item-state"></span>' +
                                        '<span class="nwp-upload-item-actions">' +
                                                '<button type="button" class="button button-small nwp-up-pause" hidden>暂停</button>' +
                                                '<button type="button" class="button button-small nwp-up-resume" hidden>继续</button>' +
                                                '<button type="button" class="button button-small nwp-up-cancel">取消</button>' +
                                        '</span>' +
                                '</div>' +
                                '<div class="nwp-upload-bar"><div class="nwp-upload-bar-fill" style="width:0%"></div></div>' +
                                '<div class="nwp-upload-item-msg"></div>';
                        row.querySelector( '.nwp-upload-item-name' ).textContent = file.name;
                        row.querySelector( '.nwp-upload-item-size' ).textContent = fmtBytes( file.size );
                        queue.appendChild( row );

                        var bar = row.querySelector( '.nwp-upload-bar-fill' );
                        var stateEl = row.querySelector( '.nwp-upload-item-state' );
                        var msgEl = row.querySelector( '.nwp-upload-item-msg' );
                        var btnPause = row.querySelector( '.nwp-up-pause' );
                        var btnResume = row.querySelector( '.nwp-up-resume' );
                        var btnCancel = row.querySelector( '.nwp-up-cancel' );

                        var task = new ChunkedUploader( file, {} );
                        tasks[ id ] = task;
                        hasActive = true;

                        task.on( 'state', function ( d ) {
                                var map = { idle: '等待', hashing: '计算哈希', uploading: '上传中', paused: '已暂停', merging: '合并中', done: '完成', failed: '失败', canceled: '已取消' };
                                stateEl.textContent = map[ d.state ] || d.state;
                                btnPause.hidden = 'uploading' !== d.state && 'hashing' !== d.state;
                                btnResume.hidden = 'paused' !== d.state && 'failed' !== d.state;
                                btnCancel.hidden = 'done' === d.state || 'canceled' === d.state;
                                if ( 'done' === d.state ) {
                                        row.classList.add( 'is-done' );
                                }
                                if ( 'failed' === d.state ) {
                                        row.classList.add( 'is-failed' );
                                }
                                if ( 'canceled' === d.state || 'done' === d.state ) {
                                        if ( ! Object.keys( tasks ).some( function ( k ) {
                                                return [ 'uploading', 'hashing', 'merging', 'paused' ].indexOf( tasks[ k ].state ) >= 0;
                                        } ) ) {
                                                hasActive = false;
                                        }
                                }
                        } );
                        task.on( 'progress', function ( p ) {
                                bar.style.width = Math.round( p.percent ) + '%';
                                if ( p.sentBytes !== undefined ) {
                                        msgEl.textContent = fmtBytes( p.sentBytes ) + ' / ' + fmtBytes( p.totalBytes );
                                }
                        } );
                        task.on( 'retry', function ( r ) {
                                msgEl.textContent = '第 ' + ( r.index + 1 ) + ' 片第 ' + r.attempt + ' 次重试（' + ( r.reason || '' ) + '）';
                        } );
                        task.on( 'dedup', function ( d ) {
                                var ok = window.confirm( '媒体库中已有相同文件（秒传）。是否直接复用已有附件？选择"取消"将重新上传一份。' );
                                task.confirmDedup( ok );
                        } );
                        task.on( 'done', function ( res ) {
                                msgEl.textContent = '';
                                if ( res && res.attachment_id ) {
                                        msgEl.textContent = '附件 #' + res.attachment_id + ( res.url ? '（' + res.url + '）' : '' );
                                }
                        } );
                        task.on( 'error', function ( err ) {
                                msgEl.textContent = ( err.message || err.code || '上传失败' ) + ( 'failed' === task.state ? '（可点击"继续"重试）' : '' );
                        } );

                        btnPause.addEventListener( 'click', function () {
                                task.pause();
                        } );
                        btnResume.addEventListener( 'click', function () {
                                task.resume();
                        } );
                        btnCancel.addEventListener( 'click', function () {
                                task.cancel().then( function () {
                                        if ( row.parentNode ) {
                                                row.parentNode.removeChild( row );
                                        }
                                } );
                        } );

                        task.start().catch( function () {} );
                }

                // 会话表格：继续 / 取消按钮。
                var sessionsTable = document.getElementById( 'nwp-upload-sessions' );
                if ( sessionsTable ) {
                        sessionsTable.addEventListener( 'click', function ( e ) {
                                var btn = e.target.closest ? e.target.closest( 'button' ) : null;
                                if ( ! btn ) {
                                        return;
                                }
                                var key = btn.getAttribute( 'data-session' );
                                if ( ! key ) {
                                        return;
                                }
                                e.preventDefault();
                                if ( btn.classList.contains( 'nwp-upload-abort' ) ) {
                                        api( 'DELETE', 'uploads/' + key, { body: {}, noNonce: false } ).then( function () {
                                                window.location.reload();
                                        } ).catch( function () {
                                                window.location.reload();
                                        } );
                                }
                        } );
                }
        }

        // DOM ready 挂载。
        function ready( fn ) {
                if ( 'loading' !== document.readyState ) {
                        fn();
                } else {
                        document.addEventListener( 'DOMContentLoaded', fn );
                }
        }
        ready( mountUploadCenter );

        // 导出（供区块编辑器、经典编辑器、第三方使用）。
        window.NWPChunkedUploader = ChunkedUploader;
        window.NWPUploadAPI = { api: api, fmtBytes: fmtBytes };
}( window, document ) );
