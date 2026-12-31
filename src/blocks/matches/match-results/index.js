import { __ } from '@wordpress/i18n';
import { registerBlockType, registerBlockVariation } from '@wordpress/blocks';
import metadata from './block.json';
import { BlockFieldsEdit } from '../../shared/block-fields';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/match-results';
import './style.scss';

const icon = clanbiteBlockIcon();

const panels = [
	{
		title: __( 'Which matches', 'clanbite' ),
		fields: [
			{
				key: 'competition',
				type: 'competition',
				label: __( 'Competition', 'clanbite' ),
				help: __(
					'Only the matches of one competition or season.',
					'clanbite'
				),
			},
			{
				key: 'scope',
				label: __( 'Matches of', 'clanbite' ),
				type: 'select',
				help: __(
					'A player’s results are those of their current teams, because matches don’t record who played.',
					'clanbite'
				),
				options: [
					{
						value: 'auto',
						label: __(
							'The team on the page, or every match',
							'clanbite'
						),
					},
					{ value: 'team', label: __( 'One team', 'clanbite' ) },
					{
						value: 'player',
						label: __( 'A player’s teams', 'clanbite' ),
					},
					{ value: 'site', label: __( 'Every match', 'clanbite' ) },
				],
			},
			{
				key: 'teamId',
				label: __( 'Team ID', 'clanbite' ),
				type: 'id',
				help: __( 'Leave empty for the team on the page.', 'clanbite' ),
				when: { scope: [ 'auto', 'team' ] },
			},
			{
				key: 'playerId',
				label: __( 'Player ID', 'clanbite' ),
				type: 'id',
				help: __(
					'Leave empty for the player on the page.',
					'clanbite'
				),
				when: { scope: 'player' },
			},
			{
				key: 'opponentId',
				label: __( 'Only against this team (ID)', 'clanbite' ),
				type: 'id',
				help: __(
					'Choose an opponent for a head-to-head.',
					'clanbite'
				),
			},
			{
				key: 'count',
				label: __( 'How many to show', 'clanbite' ),
				type: 'range',
				min: 1,
				max: 50,
			},
		],
	},
	{
		title: __( 'Display', 'clanbite' ),
		fields: [
			{
				key: 'display',
				label: __( 'Style', 'clanbite' ),
				type: 'select',
				options: [
					{
						value: 'list',
						label: __( 'List of results', 'clanbite' ),
					},
					{ value: 'form', label: __( 'Form guide', 'clanbite' ) },
				],
			},
			{
				key: 'showSummary',
				label: __( 'Wins, draws and losses totals', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showOutcome',
				label: __( 'Win, draw or loss badge', 'clanbite' ),
				type: 'toggle',
				when: { display: 'list' },
			},
			{
				key: 'showScore',
				label: __( 'Scores', 'clanbite' ),
				type: 'toggle',
				when: { display: 'list' },
			},
			{
				key: 'showDate',
				label: __( 'Date', 'clanbite' ),
				type: 'toggle',
				when: { display: 'list' },
			},
			{
				key: 'showAvatars',
				label: __( 'Team avatars', 'clanbite' ),
				type: 'toggle',
				when: { display: 'list' },
			},
			{
				key: 'pageSize',
				label: __( 'Show this many, then “Show more”', 'clanbite' ),
				type: 'range',
				help: __( '0 shows them all at once.', 'clanbite' ),
				when: { display: 'list' },
				min: 0,
				max: 25,
			},
			{
				key: 'hideWhenEmpty',
				label: __( 'Hide when there are no results', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'emptyText',
				label: __( 'Empty message', 'clanbite' ),
				placeholder: __( 'No results yet.', 'clanbite' ),
			},
		],
	},
];

registerBlockType( metadata, {
	icon,
	edit: ( props ) => (
		<BlockFieldsEdit
			{ ...props }
			name={ metadata.name }
			panels={ panels }
		/>
	),
	save: () => null,
} );

registerBlockVariation( metadata.name, {
	icon,
	name: 'recent-results',
	title: __( 'Recent results', 'clanbite' ),
	description: __( 'The latest finished matches.', 'clanbite' ),
	attributes: { display: 'list' },
	isActive: [ 'display', 'scope' ],
	scope: [ 'inserter', 'transform' ],
} );

registerBlockVariation( metadata.name, {
	icon,
	name: 'team-form',
	title: __( 'Team form guide', 'clanbite' ),
	description: __( 'A team’s last results as W, D and L.', 'clanbite' ),
	attributes: { display: 'form', scope: 'auto', count: 5 },
	isActive: [ 'display' ],
	scope: [ 'inserter', 'transform' ],
} );

registerBlockVariation( metadata.name, {
	icon,
	name: 'head-to-head',
	title: __( 'Head-to-head', 'clanbite' ),
	description: __( 'The record between two teams.', 'clanbite' ),
	attributes: { scope: 'team', showSummary: true, count: 5 },
	isActive: [ 'scope', 'showSummary' ],
	scope: [ 'inserter', 'transform' ],
} );

registerBlockVariation( metadata.name, {
	icon,
	name: 'player-match-history',
	title: __( 'Player match history', 'clanbite' ),
	description: __( 'Results of the teams a player is in.', 'clanbite' ),
	attributes: { scope: 'player', count: 10, pageSize: 5 },
	isActive: [ 'scope' ],
	scope: [ 'inserter', 'transform' ],
} );
