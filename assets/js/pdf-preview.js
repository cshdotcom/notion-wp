/**
 * 导出中心 PDF 预览（ES Module）。
 * 依赖 PDF.js 4.x；只渲染第一页，完整导出仍用下载。
 */
import * as pdfjsLib from '../vendor/pdfjs/pdf.min.mjs';

( async function () {
	'use strict';
	const button = document.getElementById( 'nwp-pdf-preview' );
	const canvasHost = document.getElementById( 'nwp-pdf-canvas' );
	const select = document.getElementById( 'nwp-export-db' );
	if ( ! button || ! canvasHost || ! select ) { return; }
	const cfg = window.NWP_PDF_PREVIEW || {};
	pdfjsLib.GlobalWorkerOptions.workerSrc = cfg.workerUrl || '';

	button.addEventListener( 'click', async function () {
		const id = select.value;
		if ( ! id ) { return; }
		button.disabled = true;
		button.textContent = '加载中…';
		try {
			const response = await fetch( cfg.restUrl + 'pdf/' + id, { credentials: 'same-origin' } );
			if ( ! response.ok ) { throw new Error( 'HTTP ' + response.status ); }
			const data = await response.arrayBuffer();
			const pdf = await pdfjsLib.getDocument( { data } ).promise;
			const page = await pdf.getPage( 1 );
			const viewport = page.getViewport( { scale: 1.4 } );
			const canvas = document.createElement( 'canvas' );
			canvas.width = viewport.width;
			canvas.height = viewport.height;
			canvasHost.innerHTML = '';
			canvasHost.appendChild( canvas );
			await page.render( { canvasContext: canvas.getContext( '2d' ), viewport } ).promise;
		} catch ( e ) {
			canvasHost.textContent = '预览失败：' + e.message;
		} finally {
			button.disabled = false;
			button.textContent = '预览 PDF';
		}
	} );
}() );
