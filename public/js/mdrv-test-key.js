/* Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later. */
/*
 * Settings page: the "Test" button next to an API key asks the server (admin-ajax action mdrv_dlv_test_key) whether the
 * key works and shows the answer next to the button. Hand-written source, no build step.
 * MdrvTestKey.nonce is printed by wp_localize_script on the Metro Driver settings screen only.
 */
document.querySelectorAll( '.mdrv-test-key' ).forEach( function ( button ) {
	button.addEventListener( 'click', function () {
		var output = button.parentNode.querySelector( '.mdrv-test-out' );
		var form = new FormData();

		output.textContent = 'Testing...';
		form.append( 'action', 'mdrv_dlv_test_key' );
		form.append( 'which', button.dataset.which );
		form.append( '_wpnonce', MdrvTestKey.nonce );

		fetch( ajaxurl, { method: 'POST', body: form, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				output.textContent = ( json && json.data && json.data.message ) || 'No answer';
			} )
			.catch( function () {
				output.textContent = 'Failed';
			} );
	} );
} );
