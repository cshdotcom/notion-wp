/**
 * Notion WP 后台脚本：快速新建弹窗（管理栏 + 首页按钮共用）。
 *
 * Config: window.NWP_ADMIN { restUrl, nonce }
 */
( function () {
	'use strict';

	var CFG = window.NWP_ADMIN || { restUrl: '/wp-json/notion-wp/v1/' };

	function api( path, options ) {
		options = options || {};
		options.headers = options.headers || {};
		options.headers[ 'Content-Type' ] = 'application/json';
		options.headers[ 'X-WP-Nonce' ] = CFG.nonce;
		if ( options.data ) {
			options.method = options.method || 'POST';
			options.body = JSON.stringify( options.data );
		}
		options.credentials = 'same-origin';
		return fetch( CFG.restUrl + path, options ).then( function ( response ) {
			if ( ! response.ok ) {
				return response.json().then( function ( body ) {
					throw new Error( ( body && body.message ) || 'Request failed' );
				}, function () {
					throw new Error( 'Request failed' );
				} );
			}
			return response.json();
		} );
	}

	function openDialog() {
		var overlay = document.createElement( 'div' );
		overlay.className = 'nwp-admin-modal-overlay';
		overlay.setAttribute( 'role', 'dialog' );
		overlay.setAttribute( 'aria-modal', 'true' );

		var dialog = document.createElement( 'div' );
		dialog.className = 'nwp-admin-modal';
		dialog.innerHTML =
			'<h3>' + ( window.nwpAdminI18n && window.nwpAdminI18n.newPost || '新建文章' ) + '</h3>' +
			'<input type="text" placeholder="' + ( window.nwpAdminI18n && window.nwpAdminI18n.titlePlaceholder || '输入标题，回车创建草稿' ) + '" />' +
			'<select><option value="post">文章</option><option value="page">页面</option></select>' +
			'<select><option value="draft">草稿</option><option value="pending">待审</option><option value="publish">直接发布</option></select>' +
			'<div class="nwp-admin-modal-actions">' +
			'<button type="button" class="button button-primary nwp-admin-submit">创建</button>' +
			'<button type="button" class="button nwp-admin-cancel">取消</button>' +
			'</div>';
		overlay.appendChild( dialog );
		document.body.appendChild( overlay );

		var input = dialog.querySelector( 'input' );
		var typeSelect = dialog.querySelectorAll( 'select' )[ 0 ];
		var statusSelect = dialog.querySelectorAll( 'select' )[ 1 ];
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
			api( 'quick-create', {
				data: {
					title: title,
					post_type: typeSelect.value,
					status: statusSelect.value
				}
			} ).then( function ( response ) {
				close();
				window.alert( response.message );
				if ( window.confirm( ( window.nwpAdminI18n && window.nwpAdminI18n.continueEdit || '继续编辑？' ) ) ) {
					window.location.href = response.edit_link;
				}
			} ).catch( function ( error ) {
				window.alert( error.message );
			} );
		}

		dialog.querySelector( '.nwp-admin-submit' ).addEventListener( 'click', submit );
		dialog.querySelector( '.nwp-admin-cancel' ).addEventListener( 'click', close );
		input.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				submit();
			}
			if ( event.key === 'Escape' ) {
				close();
			}
		} );
		overlay.addEventListener( 'click', function ( event ) {
			if ( event.target === overlay ) {
				close();
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		// 管理栏入口。
		var barItem = document.querySelector( '#wp-admin-bar-nwp-quick-create a' );
		if ( barItem ) {
			barItem.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				openDialog();
			} );
		}
		// 首页按钮。
		document.querySelectorAll( '[data-nwp-quick-create]' ).forEach( function ( button ) {
			button.addEventListener( 'click', openDialog );
		} );
	} );
} )();
