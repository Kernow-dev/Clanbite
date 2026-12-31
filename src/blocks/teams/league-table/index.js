import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import { BlockFieldsEdit } from '../../shared/block-fields';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/league-table';
import './style.scss';

const icon = clanbiteBlockIcon();

// Columns that only some sports use: the sport chosen under Matches says whether to show them unless the block does.
const columnChoices = [
	{ value: 'auto', label: __( 'Let the sport decide', 'clanbite' ) },
	{ value: 'show', label: __( 'Show', 'clanbite' ) },
	{ value: 'hide', label: __( 'Hide', 'clanbite' ) },
];

const panels = [
	{
		title: __( 'Standings', 'clanbite' ),
		fields: [
			{
				key: 'competition',
				type: 'competition',
				label: __( 'Competition', 'clanbite' ),
				help: __(
					'Only the matches of one competition or season. A table of a competition is built from its finished matches.',
					'clanbite'
				),
			},
			{
				key: 'source',
				label: __( 'Records come from', 'clanbite' ),
				type: 'select',
				options: [
					{
						value: 'record',
						label: __(
							'Wins, draws and losses on each team profile',
							'clanbite'
						),
					},
					{
						value: 'matches',
						label: __( 'Finished matches', 'clanbite' ),
					},
				],
			},
			{
				key: 'rankBy',
				label: __( 'Rank by', 'clanbite' ),
				type: 'select',
				options: [
					{ value: 'points', label: __( 'Points', 'clanbite' ) },
					{ value: 'winrate', label: __( 'Win rate', 'clanbite' ) },
					{ value: 'wins', label: __( 'Wins', 'clanbite' ) },
				],
			},
			{
				key: 'winPoints',
				label: __( 'Points for a win', 'clanbite' ),
				help: __(
					'-1 uses the points of the sport chosen under Clanbite → Settings → Matches.',
					'clanbite'
				),
				type: 'range',
				min: -1,
				max: 10,
			},
			{
				key: 'drawPoints',
				label: __( 'Points for a draw', 'clanbite' ),
				help: __(
					'-1 uses the points of the sport chosen under Clanbite → Settings → Matches.',
					'clanbite'
				),
				type: 'range',
				min: -1,
				max: 10,
			},
			{
				key: 'minPlayed',
				label: __( 'Fewest matches to be listed', 'clanbite' ),
				type: 'range',
				min: 0,
				max: 20,
			},
			{
				key: 'limit',
				label: __( 'Teams to show', 'clanbite' ),
				type: 'range',
				min: 1,
				max: 100,
			},
		],
	},
	{
		title: __( 'Columns and display', 'clanbite' ),
		fields: [
			{
				key: 'showAvatars',
				label: __( 'Team avatars', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showPlayed',
				label: __( 'Played', 'clanbite' ),
				type: 'toggle',
			},
			{ key: 'showWins', label: __( 'Won', 'clanbite' ), type: 'toggle' },
			{
				key: 'showDraws',
				label: __( 'Drawn', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showLosses',
				label: __( 'Lost', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showWinRate',
				label: __( 'Win rate', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'winRateColumn',
				label: __( 'Win rate, when switched on', 'clanbite' ),
				type: 'select',
				options: columnChoices,
			},
			{
				key: 'forColumn',
				label: __( 'Points for', 'clanbite' ),
				type: 'select',
				options: columnChoices,
			},
			{
				key: 'againstColumn',
				label: __( 'Points against', 'clanbite' ),
				type: 'select',
				options: columnChoices,
			},
			{
				key: 'differenceColumn',
				label: __( 'Points difference', 'clanbite' ),
				type: 'select',
				options: columnChoices,
			},
			{
				key: 'bonusColumn',
				label: __( 'Bonus points', 'clanbite' ),
				type: 'select',
				options: columnChoices,
			},
			{
				key: 'showPoints',
				label: __( 'Points', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'enableSort',
				label: __( 'Let visitors sort by a column', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'highlightTeam',
				label: __( 'Highlight the team on the page', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'teamId',
				label: __( 'Highlight this team (ID)', 'clanbite' ),
				type: 'id',
				when: { highlightTeam: true },
			},
			{
				key: 'striped',
				label: __( 'Striped rows', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'emptyText',
				label: __( 'Empty message', 'clanbite' ),
				placeholder: __(
					'No team has played a match yet.',
					'clanbite'
				),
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
