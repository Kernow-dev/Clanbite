/**
 * Block editor script: registers the Match result dynamic block.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { ServerPreview } from '../../shared/server-preview';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/match-result';
import './style.scss';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<ServerPreview block="clanbite/match-result" attributes={ {} } />
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
