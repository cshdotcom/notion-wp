/**
 * 导入中心浏览器端预览：DOCX 用 mammoth，XLSX 用 SheetJS。
 * 只读取文件头几行，不上传；真正导入仍由 PHP 完成。
 */
( function () {
	'use strict';
	var input = document.getElementById( 'nwp-import-file' );
	var preview = document.getElementById( 'nwp-import-preview' );
	if ( ! input || ! preview ) { return; }

	function clear() { preview.innerHTML = ''; }

	input.addEventListener( 'change', function () {
		var file = input.files && input.files[0];
		if ( ! file ) { clear(); return; }
		var name = file.name.toLowerCase();
		if ( name.endsWith( '.docx' ) && window.mammoth ) {
			var reader = new FileReader();
			reader.onload = function () {
				window.mammoth.extractRawText( { arrayBuffer: reader.result } ).then( function ( result ) {
					preview.innerHTML = '<h3>DOCX 预览（前 2000 字）</h3><pre>' + escapeHtml( result.value.slice( 0, 2000 ) ) + '</pre>';
				} ).catch( function ( e ) { preview.textContent = '预览失败：' + e.message; } );
			};
			reader.readAsArrayBuffer( file );
		} else if ( ( name.endsWith( '.xlsx' ) || name.endsWith( '.xls' ) ) && window.XLSX ) {
			var reader2 = new FileReader();
			reader2.onload = function () {
				try {
					var wb = window.XLSX.read( reader2.result, { type: 'array' } );
					var sheet = wb.Sheets[ wb.SheetNames[0] ];
					var rows = window.XLSX.utils.sheet_to_json( sheet, { header: 1 } ).slice( 0, 10 );
					preview.innerHTML = '<h3>XLSX 预览（前 10 行）</h3>' + tableHtml( rows );
				} catch ( e ) { preview.textContent = '预览失败：' + e.message; }
			};
			reader2.readAsArrayBuffer( file );
		} else {
			clear();
		}
	} );

	function escapeHtml( s ) {
		return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[ c ]; } );
	}
	function tableHtml( rows ) {
		if ( ! rows.length ) { return '<p>空表</p>'; }
		var html = '<table class="widefat striped"><thead><tr>';
		rows[0].forEach( function ( cell ) { html += '<th>' + escapeHtml( cell ) + '</th>'; } );
		html += '</tr></thead><tbody>';
		rows.slice( 1 ).forEach( function ( row ) {
			html += '<tr>';
			row.forEach( function ( cell ) { html += '<td>' + escapeHtml( cell ) + '</td>'; } );
			html += '</tr>';
		} );
		html += '</tbody></table>';
		return html;
	}
}() );
