/**
 * 图表视图 Chart.js 增强：读取 data-nwp-chart，替换 CSS 柱状图。
 * 无 Chart.js 时保留服务端 CSS 图表。
 */
( function () {
	'use strict';
	var nodes = document.querySelectorAll( '[data-nwp-chart]' );
	if ( ! nodes.length || ! window.Chart ) { return; }
	nodes.forEach( function ( node ) {
		var data;
		try { data = JSON.parse( node.getAttribute( 'data-nwp-chart' ) ); } catch ( e ) { return; }
		var canvas = document.createElement( 'canvas' );
		node.appendChild( canvas );
		var type = data.kind === 'donut' ? 'doughnut' : ( data.kind === 'line' ? 'line' : 'bar' );
		new window.Chart( canvas, {
			type: type,
			data: {
				labels: data.labels,
				datasets: [ {
					label: '',
					data: data.values,
					backgroundColor: data.colors,
					borderWidth: 0
				} ]
			},
			options: {
				responsive: true,
				plugins: { legend: { display: type === 'doughnut' } },
				scales: type === 'bar' ? { y: { beginAtZero: true } } : {}
			}
		} );
	} );
}() );
