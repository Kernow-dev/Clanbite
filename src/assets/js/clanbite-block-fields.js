/**
 * Shares core's settings-panel block editor with add-ons (see src/blocks/shared/block-fields.js).
 */
import { createElement } from '@wordpress/element';
import { BlockFieldsEdit } from '../../blocks/shared/block-fields';

window.clanbite = window.clanbite || {};
window.clanbite.blockFields = {
	render: ( name, panels, props ) =>
		createElement( BlockFieldsEdit, { ...props, name, panels } ),
};
