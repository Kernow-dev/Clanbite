/**
 * Block editor script: registers the Team messages dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/team-messages';
import './style.scss';

function Edit() {
	const blockProps = useBlockProps( { className: 'clanbite-messages' } );
	return (
		<div { ...blockProps }>
			<p>
				{ __(
					'The team’s captains read and write their challenge conversations here. Everyone else sees nothing.',
					'clanbite'
				) }
			</p>
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
