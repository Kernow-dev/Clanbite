/**
 * Community number block, with one inserter entry for each number that asks for it.
 */
import { registerBlockType, registerBlockVariation } from '@wordpress/blocks';
import metadata from './block.json';
import Edit from './edit';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/stat';
import './style.scss';

const icon = clanbiteBlockIcon();

registerBlockType( metadata, { icon, edit: Edit, save: () => null } );

Object.entries( window.clanbiteStats || {} ).forEach( ( [ name, stat ] ) => {
	if ( stat.variation?.title ) {
		registerBlockVariation( metadata.name, {
			name,
			icon,
			title: stat.variation.title,
			description: stat.variation.description,
			// An add-on files its own entry under its own inserter group.
			...( stat.variation.category && {
				category: stat.variation.category,
			} ),
			attributes: stat.variation.attributes,
			scope: [ 'inserter', 'transform' ],
			isActive: [ 'stat' ],
		} );
	}
} );
