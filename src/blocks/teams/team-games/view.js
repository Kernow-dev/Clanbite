/**
 * Team games: lets a team's captains search for games and add or remove them on the team's page.
 */
import { mountGamesEditor } from '../../shared/games-editor';

document
	.querySelectorAll( '.clanbite-games-block[data-kind="team"]' )
	.forEach( mountGamesEditor );
