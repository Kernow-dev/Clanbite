/**
 * Block editor script: registers the Match squads dynamic block.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { ServerPreview } from '../../shared/server-preview';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/match-squad';
import './style.scss';

function Edit( { attributes } ) {
	return (
		<div { ...useBlockProps() }>
			<ServerPreview
				block="clanbite/match-squad"
				attributes={ attributes }
			/>
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
