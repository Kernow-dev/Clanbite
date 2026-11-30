import { __ } from '@wordpress/i18n';
import { ServerPreview } from '../../shared/server-preview';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, ToggleControl, SelectControl } from '@wordpress/components';
import { TextAffixPanel } from '../../shared/text-affix-controls';
import './editor.scss';

export default function Edit( { attributes, setAttributes } ) {
	const { showCode, countryDisplay, flagFirst } = attributes;

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Country display', 'clanbite' ) }>
					<SelectControl
						label={ __( 'Show', 'clanbite' ) }
						value={ countryDisplay || 'both' }
						options={ [
							{
								label: __( 'Flag and country', 'clanbite' ),
								value: 'both',
							},
							{
								label: __( 'Flag only', 'clanbite' ),
								value: 'flag',
							},
							{
								label: __( 'Country only', 'clanbite' ),
								value: 'text',
							},
						] }
						onChange={ ( v ) =>
							setAttributes( { countryDisplay: v || 'both' } )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					{ countryDisplay === 'both' || ! countryDisplay ? (
						<SelectControl
							label={ __( 'Order', 'clanbite' ) }
							value={ flagFirst ? 'flag' : 'text' }
							options={ [
								{
									label: __( 'Flag first', 'clanbite' ),
									value: 'flag',
								},
								{
									label: __( 'Country first', 'clanbite' ),
									value: 'text',
								},
							] }
							onChange={ ( v ) =>
								setAttributes( { flagFirst: v === 'flag' } )
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					) : null }
					<ToggleControl
						label={ __( 'Show country code in text', 'clanbite' ) }
						checked={ !! showCode }
						onChange={ ( v ) =>
							setAttributes( { showCode: !! v } )
						}
						help={ __(
							'When the country name is shown, append the ISO code in parentheses.',
							'clanbite'
						) }
						__nextHasNoMarginBottom
					/>
				</PanelBody>
				<TextAffixPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/player-country"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
