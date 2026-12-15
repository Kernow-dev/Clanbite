/**
 * Block editor script: registers the Reports queue dynamic block (server-rendered; no settings of its own).
 */
import { registerBlockType } from '@wordpress/blocks';
import { BlockFieldsEdit } from '../../shared/block-fields';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/reports-queue';
import './style.scss';

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: ( props ) => (
		<BlockFieldsEdit { ...props } name={ metadata.name } panels={ [] } />
	),
	save: () => null,
} );
