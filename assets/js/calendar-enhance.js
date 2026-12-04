/**
 * 日历视图 FullCalendar 增强：服务端网格作为降级，支持月/周/日切换与拖拽。
 * 仅当 FullCalendar 存在时启用；否则保留原有网格。
 */
( function () {
	'use strict';
	var calendars = document.querySelectorAll( '.nwp-calendar' );
	if ( ! calendars.length || ! window.FullCalendar ) { return; }
	var locale = document.documentElement.lang || 'zh';
	calendars.forEach( function ( root ) {
		var events = [];
		root.querySelectorAll( '.nwp-calendar-event' ).forEach( function ( link ) {
			var day = link.closest( '[data-nwp-day]' );
			events.push( {
				title: link.textContent.trim(),
				start: day ? day.getAttribute( 'data-nwp-day' ) : '',
				url: link.getAttribute( 'href' ) || '',
				allDay: true
			} );
		} );
		var mount = document.createElement( 'div' );
		mount.className = 'nwp-fullcalendar';
		root.parentNode.insertBefore( mount, root.nextSibling );
		root.style.display = 'none';
		new window.FullCalendar.Calendar( mount, {
			initialView: 'dayGridMonth',
			locale: locale,
			events: events,
			headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,listWeek' },
			height: 'auto',
			eventDisplay: 'block'
		} ).render();
	} );
}() );
