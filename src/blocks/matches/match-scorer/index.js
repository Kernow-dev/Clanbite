/**
 * Block editor script: registers the Live scorer dynamic block.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { ServerPreview } from '../../shared/server-preview';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/match-scorer';
import './style.scss';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<ServerPreview block="clanbite/match-scorer" attributes={ {} } />
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
