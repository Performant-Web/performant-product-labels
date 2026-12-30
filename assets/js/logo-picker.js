/* Opens WordPress's own media modal and writes the chosen image's ID into the form (SPEC §7, v0.3). */
( () => {
	const button = document.getElementById( 'perflabels-logo-choose' );
	const field = document.getElementById( 'perflabels-logo-id' );
	if ( ! button || ! field || ! window.wp || ! window.wp.media ) {
		return;
	}
	let frame;
	// With JavaScript the number box is replaced by the modal.
	field.type = 'hidden';
	const label = document.getElementById( 'perflabels-logo-id-label' );
	if ( label ) {
		label.hidden = true;
	}
	button.addEventListener( 'click', ( event ) => {
		event.preventDefault();
		if ( ! frame ) {
			frame = window.wp.media( {
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', () => {
				const chosen = frame
					.state()
					.get( 'selection' )
					.first()
					.toJSON();
				field.value = chosen.id;
				field.form.submit();
			} );
		}
		frame.open();
	} );
} )();
