/**
 * Block editor script: registers the Referee desk dynamic block.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { ServerPreview } from '../../shared/server-preview';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/referee-desk';
import './style.scss';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<ServerPreview block="clanbite/referee-desk" attributes={ {} } />
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
