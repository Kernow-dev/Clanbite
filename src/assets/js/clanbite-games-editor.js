/**
 * Mounts the games editor in player settings and on the team manage form.
 *
 * The panel itself (search, add, remove, ask for a game) is the shared games editor; this only finds the roots the server printed.
 */
import { mountGamesEditor } from '../../blocks/shared/games-editor';

const mounted = new WeakSet();

function mountAll() {
	document
		.querySelectorAll( '.clanbite-games-editor[data-kind]' )
		.forEach( ( root ) => {
			if ( ! mounted.has( root ) ) {
				mounted.add( root );
				mountGamesEditor( root );
			}
		} );
}

// Settings panels and manage-form steps may be put on the page after this script runs.
new window.MutationObserver( mountAll ).observe( document.documentElement, {
	childList: true,
	subtree: true,
} );
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mountAll );
} else {
	mountAll();
}
