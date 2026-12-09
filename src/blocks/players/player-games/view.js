/**
 * Player games: lets a player search for games and add or remove them on their own profile.
 */
import { mountGamesEditor } from '../../shared/games-editor';

document
	.querySelectorAll( '.clanbite-games-block[data-kind="player"]' )
	.forEach( mountGamesEditor );
