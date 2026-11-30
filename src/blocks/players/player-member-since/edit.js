import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody } from '@wordpress/components';
import { ServerPreview } from '../../shared/server-preview';
import { TextAffixPanel } from '../../shared/text-affix-controls';
import { DateFormatControls } from '../../shared/date-format-controls';
import './editor.scss';

export default function Edit( { attributes, setAttributes } ) {
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Member since', 'clanbite' ) }>
					<DateFormatControls
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</PanelBody>
				<TextAffixPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
					prefixPlaceholder={ __( 'Member since', 'clanbite' ) }
				/>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/player-member-since"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
