/**
 * Block editor script: registers the Game details dynamic block.
 */
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/game-details';
import './style.scss';

const panels = [
	{
		title: __( 'Game', 'clanbite' ),
		fields: [
			{
				key: 'game',
				label: __( 'Show this game', 'clanbite' ),
				help: __( 'Leave empty on a game’s own page.', 'clanbite' ),
				type: 'game',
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
