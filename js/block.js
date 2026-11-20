( function ( wp, settings ) {
	var __ = wp.i18n.__;
	var el = wp.element.createElement;

	wp.blocks.registerBlockType( 'lws-advent-calendar/calendar', {
		edit: function () {
			var fieldset = [
				el( 'p', { key: 'text' }, __( 'The calendar shows here on the published page.', 'lws-advent-calendar' ) ),
			];
			if ( settings && settings.settingsUrl ) {
				fieldset.push(
					el(
						'a',
						{ key: 'link', href: settings.settingsUrl, target: '_blank', rel: 'noopener' },
						__( 'Calendar settings', 'lws-advent-calendar' )
					)
				);
			}
			return el(
				'div',
				wp.blockEditor.useBlockProps( { className: 'components-placeholder lws-advent-calendar-block' } ),
				el( 'div', { className: 'components-placeholder__label' }, __( 'Advent Calendar', 'lws-advent-calendar' ) ),
				el( 'div', { className: 'components-placeholder__fieldset' }, fieldset )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp, window.codefaeriesAdventCalendarBlock );
