/* Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later. */
/*
 * Driver portal: a cross-page view transition that the browser skips (for example when coming from wp-admin) is not an
 * error. Catch the transition's promises so the browser console stays clean. Hand-written source, no build step.
 */
window.addEventListener( 'pagereveal', function ( event ) {
	var transition = event.viewTransition;
	if ( ! transition ) {
		return;
	}
	[ transition.ready, transition.finished, transition.updateCallbackDone ].forEach( function ( promise ) {
		if ( promise ) {
			promise.catch( function () {} );
		}
	} );
} );
