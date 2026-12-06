/**
 * Block editor script: registers the Match timeline dynamic block.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { ServerPreview } from '../../shared/server-preview';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/match-timeline';
import './style.scss';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<ServerPreview block="clanbite/match-timeline" attributes={ {} } />
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
