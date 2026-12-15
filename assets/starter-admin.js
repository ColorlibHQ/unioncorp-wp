( function () {
	const form = document.getElementById( 'cl-options' );
	if ( ! form ) {
		return;
	}
	const refresh = () => form.requestSubmit( form.querySelector( '[value="preview"]' ) );
	const logo = document.getElementById( 'cl-logo' );
	if ( window.wp && wp.media ) {
		logo.hidden = false;
		const applyButton = form.querySelector( '[value="apply"]' );
		logo.addEventListener( 'click', () => {
			const frame = wp.media( { multiple: false, library: { type: 'image' } } );
			frame.on( 'select', () => {
				form.elements.confirm.checked = false;
				applyButton.disabled = true;
				form.elements.logo.value = frame.state().get( 'selection' ).first().id;
				refresh();
			} );
			frame.open();
		} );
	}
	form.addEventListener( 'change', ( event ) => {
		if ( event.target.name === 'layout' ) {
			form.elements.view.value = 'home';
			form.elements.view.disabled = form.elements.layout.value === 'one';
		}
		if ( event.target.name !== 'confirm' ) {
			form.elements.confirm.checked = false;
			refresh();
		}
	} );
	const apply = form.querySelector( '[value="apply"]' );
	apply.disabled = true;
	form.addEventListener( 'change', () => {
		apply.disabled = ! form.elements.confirm.checked;
	} );
	refresh();
}() );
