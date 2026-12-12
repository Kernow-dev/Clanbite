/**
 * Registers the Game details panel in the block editor sidebar for `clanbite_game`: how the game is scored, its game modes and
 * maps, and whether it has a page of its own. The logo is the post's featured image, the summary its excerpt and the page its
 * content, so the rest is the ordinary editor.
 */
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import {
	SelectControl,
	TextareaControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const LINES = ( list ) => ( Array.isArray( list ) ? list.join( '\n' ) : '' );
const TO_LIST = ( text ) =>
	text
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean );

function GameDetails() {
	const type = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const [ meta, setMeta ] = useEntityProp( 'postType', type, 'meta' );
	if ( type !== 'clanbite_game' ) {
		return null;
	}
	const patch = ( key, value ) => setMeta( { ...meta, [ key ]: value } );
	const sports = window.clanbiteGameEditor?.sports ?? {};
	const options = [
		{ value: '', label: __( 'Use the site’s sport', 'clanbite' ) },
		...Object.entries( sports ).map( ( [ value, label ] ) => ( {
			value,
			label,
		} ) ),
	];
	return (
		<PluginDocumentSettingPanel
			name="clanbite-game-details"
			title={ __( 'Game details', 'clanbite' ) }
		>
			<ToggleControl
				label={ __( 'Give this game its own page', 'clanbite' ) }
				help={
					meta?.clanbite_game_public
						? __(
								'Visitors can open this game’s page and see its modes, maps, matches, teams and players.',
								'clanbite'
							)
						: __(
								'Only used to describe teams, players and matches. It has no page of its own.',
								'clanbite'
							)
				}
				checked={ !! meta?.clanbite_game_public }
				onChange={ ( v ) => patch( 'clanbite_game_public', v ) }
				__nextHasNoMarginBottom
			/>
			<SelectControl
				label={ __( 'Scoring', 'clanbite' ) }
				help={ __(
					'Sets the live scorer’s buttons, wording and league table points for matches of this game.',
					'clanbite'
				) }
				value={ meta?.clanbite_game_sport ?? '' }
				options={ options }
				onChange={ ( v ) => patch( 'clanbite_game_sport', v ) }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			<TextControl
				label={ __( 'Steam app number (optional)', 'clanbite' ) }
				help={ __(
					'The number in the game’s Steam store address (store.steampowered.com/app/NUMBER). With it, members’ Steam games show this page and its picture.',
					'clanbite'
				) }
				value={ meta?.clanbite_game_steam_appid ?? '' }
				onChange={ ( v ) =>
					patch( 'clanbite_game_steam_appid', v.replace( /\D/g, '' ) )
				}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			<TextareaControl
				label={ __( 'Game modes, one per line', 'clanbite' ) }
				value={ LINES( meta?.clanbite_game_modes ) }
				rows={ 4 }
				onChange={ ( v ) =>
					patch( 'clanbite_game_modes', TO_LIST( v ) )
				}
				__nextHasNoMarginBottom
			/>
			<TextareaControl
				label={ __( 'Maps, one per line', 'clanbite' ) }
				value={ LINES( meta?.clanbite_game_maps ) }
				rows={ 4 }
				onChange={ ( v ) =>
					patch( 'clanbite_game_maps', TO_LIST( v ) )
				}
				__nextHasNoMarginBottom
			/>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'clanbite-game-details', { render: GameDetails } );
