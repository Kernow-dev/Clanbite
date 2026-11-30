import { ServerPreview } from '../../shared/server-preview';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { TextAffixPanel } from '../../shared/text-affix-controls';
import './editor.scss';

export default function Edit( { attributes, setAttributes } ) {
	return (
		<>
			<InspectorControls>
				<TextAffixPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/player-tagline"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
