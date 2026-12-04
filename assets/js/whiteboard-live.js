/**
 * 白板实时同步（轮询版，无 WebSocket 依赖）。
 *
 * 每 5 秒读取 /collab/whiteboard/{post} 的最新版本；版本变化时替换 SVG。
 * 适合共享页面上的只读白板；编辑器内的协作由区块属性保存 + 心跳完成。
 */
( function () {
	'use strict';
	if ( ! window.wp || ! window.wp.apiFetch || document.body.classList.contains( 'wp-admin' ) ) {
		return;
	}
	var boards = Array.prototype.slice.call( document.querySelectorAll( '[data-nwp-whiteboard-post]' ) );
	if ( ! boards.length ) {
		return;
	}
	var apiFetch = wp.apiFetch;
	var restUrl = ( window.NWP_WHITEBOARD && window.NWP_WHITEBOARD.restUrl ) || '/wp-json/notion-wp/v1/';
	var timers = [];

	function parse( html ) {
		var doc = new DOMParser().parseFromString( html, 'text/html' );
		return doc.querySelector( '.nwp-whiteboard' );
	}

	boards.forEach( function ( board ) {
		var postId = board.getAttribute( 'data-nwp-whiteboard-post' );
		var lastVersion = -1;
		var stopped = false;
		var timer = setInterval( function () {
			if ( stopped || document.hidden ) {
				return;
			}
			apiFetch( { path: restUrl.replace( /\/$/, '' ) + '/collab/whiteboard/' + postId } )
				.then( function ( result ) {
					if ( ! result || result.version === lastVersion ) {
						return;
					}
					lastVersion = result.version;
					var next = parse( result.html || '' );
					if ( next ) {
						board.innerHTML = next.innerHTML;
					}
				} )
				.catch( function () {
					/* 网络错误不打断轮询。 */
				} );
		}, 5000 );
		timers.push( timer );
	} );

	document.addEventListener( 'visibilitychange', function () {
		/* 页面隐藏时暂停轮询由 document.hidden 判断；恢复时立即继续。 */
	} );

	window.addEventListener( 'beforeunload', function () {
		timers.forEach( function ( timer ) { clearInterval( timer ); } );
	} );
}() );
