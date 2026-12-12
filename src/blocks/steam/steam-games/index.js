/**
 * Block editor script: registers the Steam games dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/steam-games';
import './style.scss';

const panels = [
	{
		title: __( 'Display', 'clanbite' ),
		fields: [
			{
				key: 'layout',
				label: __( 'Layout', 'clanbite' ),
				type: 'select',
				options: [
					{ value: 'grid', label: __( 'Pictures', 'clanbite' ) },
					{ value: 'list', label: __( 'List', 'clanbite' ) },
				],
			},
			{
				key: 'sort',
				label: __( 'Order', 'clanbite' ),
				type: 'select',
				options: [
					{
						value: 'recent',
						label: __( 'Played lately', 'clanbite' ),
					},
					{ value: 'played', label: __( 'Most hours', 'clanbite' ) },
					{ value: 'name', label: __( 'Name', 'clanbite' ) },
				],
			},
			{
				key: 'count',
				label: __( 'How many games', 'clanbite' ),
				type: 'range',
				min: 1,
				max: 48,
			},
			{
				key: 'showHours',
				label: __( 'Show hours played', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showPlaying',
				label: __( 'Show what they are playing now', 'clanbite' ),
				type: 'toggle',
			},
		],
	},
];

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: ( props ) => (
		<BlockFieldsEdit
			{ ...props }
			name={ metadata.name }
			panels={ panels }
		/>
	),
	save: () => null,
} );
