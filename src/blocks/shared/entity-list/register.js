/**
 * Register a list block, and one inserter entry (block variation) for each source that asks for one.
 */
import { registerBlockType, registerBlockVariation } from '@wordpress/blocks';
import { createListEdit, getSources } from './edit';

export function registerListBlock( metadata, type, icon ) {
	registerBlockType( metadata, {
		icon,
		edit: createListEdit( metadata.name, type ),
		save: () => null,
	} );

	Object.values( getSources() )
		.filter( ( source ) => source.type === type )
		.flatMap( ( source ) => source.variations || [] )
		.forEach( ( variation ) => {
			registerBlockVariation( metadata.name, {
				name: variation.name,
				title: variation.title,
				description: variation.description,
				// An add-on files its own entry under its own inserter group.
				...( variation.category && { category: variation.category } ),
				icon: variation.icon || icon,
				attributes: variation.attributes,
				scope: [ 'inserter', 'transform' ],
				isActive: [ 'source', 'layout' ],
			} );
		} );
}
