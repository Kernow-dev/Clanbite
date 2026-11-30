/**
 * Player avatar block editor.
 */
import { __ } from '@wordpress/i18n';
import { ServerPreview } from '../../shared/server-preview';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import { EntityLinkInspector } from '../../shared/entity-link-inspector';
import './editor.scss';

const AVATAR_PRESET_OPTIONS = [
	{
		label: __( 'Large: profiles', 'clanbite' ),
		value: 'large',
	},
	{
		label: __( 'Medium: feeds and lists', 'clanbite' ),
		value: 'medium',
	},
	{
		label: __( 'Small: tight spaces', 'clanbite' ),
		value: 'small',
	},
];

export default function Edit( { attributes, setAttributes } ) {
	const { avatarPreset } = attributes;

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Avatar', 'clanbite' ) }>
					<SelectControl
						label={ __( 'Image size', 'clanbite' ) }
						help={ __(
							'Uses the matching size from Clanbite → Players → Player avatar image sizes.',
							'clanbite'
						) }
						value={ avatarPreset || 'large' }
						options={ AVATAR_PRESET_OPTIONS }
						onChange={ ( value ) =>
							setAttributes( {
								avatarPreset: value || 'large',
							} )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
			<EntityLinkInspector
				attributes={ attributes }
				setAttributes={ setAttributes }
				toggleLabel={ __( 'Link image to player profile', 'clanbite' ) }
			/>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/player-avatar"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
