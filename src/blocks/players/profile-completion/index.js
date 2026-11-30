import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import { BlockFieldsEdit } from '../../shared/block-fields';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/profile-completion';
import './style.scss';

const icon = clanbiteBlockIcon();

const panels = [
	{
		title: __( 'Profile completion', 'clanbite' ),
		fields: [
			{
				key: 'showPercent',
				label: __( 'Percentage', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showBar',
				label: __( 'Progress bar', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showNext',
				label: __( 'Button for the next step', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'showSteps',
				label: __( 'List of steps', 'clanbite' ),
				type: 'select',
				options: [
					{
						value: 'toggle',
						label: __( 'Behind a link', 'clanbite' ),
					},
					{
						value: 'always',
						label: __( 'Always shown', 'clanbite' ),
					},
					{ value: 'never', label: __( 'Hidden', 'clanbite' ) },
				],
			},
			{
				key: 'showDone',
				label: __( 'Include finished steps', 'clanbite' ),
				type: 'toggle',
				when: { showSteps: [ 'toggle', 'always' ] },
			},
			{
				key: 'hideWhenComplete',
				label: __( 'Hide once complete', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'completeText',
				label: __( 'Message when complete', 'clanbite' ),
				when: { hideWhenComplete: false },
				placeholder: __( 'Your profile is complete. 🎉', 'clanbite' ),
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
