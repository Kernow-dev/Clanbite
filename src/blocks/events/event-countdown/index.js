import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import { BlockFieldsEdit } from '../../shared/block-fields';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/event-countdown';
import './style.scss';

const icon = clanbiteBlockIcon();

const panels = [
	{
		title: __( 'Which event', 'clanbite' ),
		fields: [
			{
				key: 'teamId',
				label: __( 'Team ID', 'clanbite' ),
				type: 'id',
				help: __(
					'Leave empty for the team or group on the page, or the next event on the site.',
					'clanbite'
				),
			},
			{ key: 'groupId', label: __( 'Group ID', 'clanbite' ), type: 'id' },
			{
				key: 'hideWhenEmpty',
				label: __( 'Hide when there is no upcoming event', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'emptyText',
				label: __( 'Message when there is none', 'clanbite' ),
				placeholder: __( 'No upcoming events.', 'clanbite' ),
			},
		],
	},
	{
		title: __( 'Display', 'clanbite' ),
		fields: [
			{
				key: 'showTitle',
				label: __( 'Event name', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showSeconds',
				label: __( 'Seconds', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showDate',
				label: __( 'Date and time', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'startedText',
				label: __( 'Message once it starts', 'clanbite' ),
				placeholder: __( 'The event has started!', 'clanbite' ),
			},
			{
				key: 'showButton',
				label: __( 'Button', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'buttonText',
				label: __( 'Button text', 'clanbite' ),
				when: { showButton: true },
				placeholder: __( 'Event details', 'clanbite' ),
			},
			{
				key: 'textAlign',
				label: __( 'Alignment', 'clanbite' ),
				type: 'select',
				options: [
					{ value: 'left', label: __( 'Start', 'clanbite' ) },
					{ value: 'center', label: __( 'Centred', 'clanbite' ) },
					{ value: 'right', label: __( 'End', 'clanbite' ) },
				],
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
