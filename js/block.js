( function ( wp, settings ) {
	var __ = wp.i18n.__;
	var el = wp.element.createElement;

	wp.blocks.registerBlockType( 'lws-advent-calendar/calendar', {
		edit: function ( props ) {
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
			var calendars = settings && settings.calendars ? settings.calendars : [];
			var inspector = null;
			if ( calendars.length > 1 ) {
				inspector = el(
					wp.blockEditor.InspectorControls,
					{ key: 'inspector' },
					el(
						wp.components.PanelBody,
						{ title: __( 'Calendar', 'lws-advent-calendar' ) },
						el( wp.components.SelectControl, {
							label: __( 'Calendar to show', 'lws-advent-calendar' ),
							value: String( props.attributes.calendar || 1 ),
							options: calendars.map( function ( calendar ) {
								return { value: String( calendar.id ), label: calendar.title };
							} ),
							onChange: function ( value ) {
								props.setAttributes( { calendar: parseInt( value, 10 ) || 1 } );
							},
						} )
					)
				);
			}
			return el(
				wp.element.Fragment,
				null,
				inspector,
				el(
					'div',
					wp.blockEditor.useBlockProps( { className: 'components-placeholder lws-advent-calendar-block' } ),
					el( 'div', { className: 'components-placeholder__label' }, __( 'Advent Calendar', 'lws-advent-calendar' ) ),
					el( 'div', { className: 'components-placeholder__fieldset' }, fieldset )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp, window.codefaeriesAdventCalendarBlock );
