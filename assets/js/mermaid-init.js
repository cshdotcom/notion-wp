/**
 * Mermaid 初始化（仅当前台含图表块时加载）。
 */
( function () {
	'use strict';
	if ( ! window.mermaid ) { return; }
	window.mermaid.initialize( { startOnLoad: false, securityLevel: 'strict', theme: 'neutral' } );
	window.mermaid.run( { querySelector: '.mermaid' } );
}() );
