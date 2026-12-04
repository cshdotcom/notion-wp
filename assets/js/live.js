/**
 * Notion WP 实时通道（2.1）：WebSocket 优先，REST 自动降级。
 *
 * 用法：
 *   NWP_LIVE.subscribeDatabase( dbId )  // 订阅某数据库的变化（脉搏/行事件）
 *   NWP_LIVE.on( listener )             // 监听消息：{type:'pulse'|'entry'|'mode', ...}
 *   NWP_LIVE.mode                       // 'ws' | 'rest'
 *   NWP_LIVE.connected                  // WebSocket 是否在线
 *
 * 行为：
 * - 后台设置里配置了 WebSocket 地址（live_ws_url）时优先连接 WS 网关，
 *   断线自动重连（指数退避，最多 5 次），仍失败则自动降级为 REST 轮询
 *   （默认 30s 一次，间隔可配）。
 * - 未配置地址时直接运行在 REST 轮询模式，行为与旧版一致。
 * - WS 网关协议（JSON 文本帧）：
 *     客户端 → {action:'subscribe', database:<id>, token:<wp_rest nonce>}
 *     客户端 → {action:'ping'}（25s 心跳）
 *     网关 →  {type:'pulse', database:<id>, pulse:<int>}
 *     网关 →  {type:'entry', event:'update'|'create'|'trashed', database:<id>, id:<post_id>}
 *
 * 无第三方依赖（前端与后台共用；wp.apiFetch 可用则用之，否则用 fetch）。
 *
 * @package Notion_WP
 */
( function ( window, document ) {
	'use strict';

	if ( window.NWP_LIVE ) {
		return; // 已初始化。
	}

	var CFG = window.NWP_LIVE_CFG || {};
	var state = {
		mode: 'rest',          // 'ws' | 'rest'
		connected: false,
		socket: null,
		retries: 0,
		maxRetries: 5,
		pingTimer: null,
		pollTimer: null,
		polling: false,
		subscriptions: {},     // dbId → true
		lastPulse: {},         // dbId → int
		listeners: [],
		apiFetch: ( window.wp && window.wp.apiFetch ) || null
	};

	function emit( message ) {
		state.listeners.forEach( function ( fn ) {
			try {
				fn( message );
			} catch ( e ) {
				// 单个监听器出错不影响其他。
			}
		} );
		try {
			window.dispatchEvent( new CustomEvent( 'nwp:live', { detail: message } ) );
		} catch ( e ) {}
	}

	function setMode( mode ) {
		if ( state.mode === mode ) {
			return;
		}
		state.mode = mode;
		emit( { type: 'mode', mode: mode } );
	}

	/* ---------------- REST 轮询（降级模式） ---------------- */

	function apiGet( path ) {
		if ( state.apiFetch ) {
			return state.apiFetch( { path: path } );
		}
		return window.fetch( CFG.restUrl + path, {
			credentials: 'same-origin',
			headers: CFG.nonce ? { 'X-WP-Nonce': CFG.nonce } : {}
		} ).then( function ( res ) {
			if ( ! res.ok ) {
				throw new Error( 'HTTP ' + res.status );
			}
			return res.json();
		} );
	}

	function pollAll() {
		Object.keys( state.subscriptions ).forEach( function ( dbId ) {
			apiGet( 'collab/pulse/' + dbId ).then( function ( payload ) {
				var pulse = payload && payload.pulse ? payload.pulse : 0;
				if ( state.lastPulse[ dbId ] && pulse > state.lastPulse[ dbId ] ) {
					emit( { type: 'pulse', database: Number( dbId ), pulse: pulse } );
				}
				state.lastPulse[ dbId ] = pulse;
			} ).catch( function () {} );
		} );
	}

	function startRestPolling() {
		if ( state.polling ) {
			return;
		}
		state.polling = true;
		setMode( 'rest' );
		pollAll();
		state.pollTimer = window.setInterval( pollAll, ( CFG.pollInterval || 30 ) * 1000 );
	}

	function stopRestPolling() {
		if ( state.pollTimer ) {
			window.clearInterval( state.pollTimer );
			state.pollTimer = null;
		}
		state.polling = false;
	}

	/* ---------------- WebSocket（优先模式） ---------------- */

	function connect() {
		var url = CFG.wsUrl || '';
		if ( ! url || 'WebSocket' in window === false ) {
			startRestPolling();
			return;
		}

		var socket;
		try {
			socket = new window.WebSocket( url );
		} catch ( e ) {
			startRestPolling();
			return;
		}
		state.socket = socket;

		socket.onopen = function () {
			state.connected = true;
			state.retries = 0;
			stopRestPolling();
			setMode( 'ws' );
			// 补发订阅。
			Object.keys( state.subscriptions ).forEach( function ( dbId ) {
				socket.send( JSON.stringify( { action: 'subscribe', database: Number( dbId ), token: CFG.nonce || '' } ) );
			} );
			// 心跳保活（常见网关 60s 空闲断开）。
			state.pingTimer = window.setInterval( function () {
				if ( socket.readyState === 1 ) {
					socket.send( JSON.stringify( { action: 'ping' } ) );
				}
			}, 25000 );
			emit( { type: 'open' } );
		};

		socket.onmessage = function ( event ) {
			var message = null;
			try {
				message = JSON.parse( event.data );
			} catch ( e ) {
				return;
			}
			if ( message && message.type && 'pulse' === message.type ) {
				state.lastPulse[ String( message.database ) ] = message.pulse;
			}
			if ( message && message.type ) {
				emit( message );
			}
		};

		socket.onclose = function () {
			state.connected = false;
			if ( state.pingTimer ) {
				window.clearInterval( state.pingTimer );
				state.pingTimer = null;
			}
			if ( state.retries < state.maxRetries ) {
				state.retries += 1;
				window.setTimeout( connect, Math.min( 1000 * state.retries * 2, 30000 ) );
			} else {
				// 重试预算用尽：降级到 REST 轮询（自动降级，2.1）。
				startRestPolling();
			}
		};

		socket.onerror = function () {
			try {
				socket.close();
			} catch ( e ) {}
		};
	}

	/* ---------------- 公开 API ---------------- */

	window.NWP_LIVE = {
		get mode() {
			return state.mode;
		},
		get connected() {
			return state.connected;
		},
		subscribeDatabase: function ( dbId ) {
			dbId = Number( dbId );
			if ( ! dbId ) {
				return;
			}
			state.subscriptions[ String( dbId ) ] = true;
			if ( state.connected && state.socket && state.socket.readyState === 1 ) {
				state.socket.send( JSON.stringify( { action: 'subscribe', database: dbId, token: CFG.nonce || '' } ) );
			}
			if ( state.mode === 'rest' && ! state.polling ) {
				startRestPolling();
			}
		},
		on: function ( listener ) {
			if ( 'function' === typeof listener ) {
				state.listeners.push( listener );
			}
		},
		off: function ( listener ) {
			state.listeners = state.listeners.filter( function ( fn ) {
				return fn !== listener;
			} );
		},
		refreshNow: pollAll
	};

	// 启动：有地址先试 WS，失败自动降级；没地址直接 REST。
	connect();
} )( window, document );
