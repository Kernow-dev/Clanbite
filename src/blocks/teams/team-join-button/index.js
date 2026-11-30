import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import metadata from './block.json';
import { BlockFieldsEdit } from '../../shared/block-fields';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/team-join-button';
import './style.scss';

const icon = clanbiteBlockIcon();

const panels = [
	{
		title: __( 'Join button', 'clanbite' ),
		fields: [
			{
				key: 'teamId',
				label: __( 'Team ID', 'clanbite' ),
				type: 'id',
				help: __(
					'Leave empty for the team on the page. The button only appears where Teams settings allow joining and the team has saved “Open join”.',
					'clanbite'
				),
			},
			{
				key: 'buttonText',
				label: __( 'Button text', 'clanbite' ),
				placeholder: __( 'Join team', 'clanbite' ),
			},
			{
				key: 'joinedText',
				label: __( 'Message after joining', 'clanbite' ),
				placeholder: __( 'Welcome to the team!', 'clanbite' ),
			},
			{
				key: 'showLoginLink',
				label: __( 'Ask visitors to sign in', 'clanbite' ),
				type: 'toggle',
			},
			{
				key: 'loginText',
				label: __( 'Sign-in text', 'clanbite' ),
				when: { showLoginLink: true },
				placeholder: __( 'Sign in to join', 'clanbite' ),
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
