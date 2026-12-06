/**
 * Block editor script: registers the Team feed dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import { BlockFieldsEdit } from '../../shared/block-fields';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/team-feed';
import './style.scss';

const panels = [
	{
		title: __( 'Loading entries', 'clanbite' ),
		fields: [
			{
				key: 'perPage',
				label: __( 'Entries per page', 'clanbite' ),
				help: __(
					'0 uses the number set under Clanbite → Settings → Matches.',
					'clanbite'
				),
				type: 'range',
				min: 0,
				max: 100,
			},
			{
				key: 'paginationMode',
				label: __( 'How more entries are loaded', 'clanbite' ),
				type: 'select',
				options: [
					{
						value: '',
						label: __( 'Use the Matches setting', 'clanbite' ),
					},
					{
						value: 'loadMore',
						label: __( '“Load more” button', 'clanbite' ),
					},
					{
						value: 'scroll',
						label: __( 'Load as you scroll', 'clanbite' ),
					},
					{
						value: 'pages',
						label: __( 'Numbered pages', 'clanbite' ),
					},
				],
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
