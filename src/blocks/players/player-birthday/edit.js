import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { ServerPreview } from '../../shared/server-preview';
import { TextAffixPanel } from '../../shared/text-affix-controls';
import { DateFormatControls } from '../../shared/date-format-controls';
import './editor.scss';

export default function Edit( { attributes, setAttributes } ) {
	const {
		display,
		hideYear,
		ageTemplate,
		agePosition,
		showIcon,
		celebrate,
		todayText,
	} = attributes;
	const showsDate = display === 'date' || display === 'date_age';
	const showsAge = display === 'age' || display === 'date_age';

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Birthday', 'clanbite' ) }>
					<SelectControl
						label={ __( 'Show', 'clanbite' ) }
						help={ __(
							'Players choose who sees their birthday and can keep their age private. The block follows their choice.',
							'clanbite'
						) }
						value={ display }
						options={ [
							{
								value: 'date',
								label: __( 'Birth date', 'clanbite' ),
							},
							{ value: 'age', label: __( 'Age', 'clanbite' ) },
							{
								value: 'date_age',
								label: __( 'Birth date and age', 'clanbite' ),
							},
							{
								value: 'countdown',
								label: __(
									'Days until next birthday',
									'clanbite'
								),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { display: value } )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					{ showsDate && (
						<>
							<DateFormatControls
								attributes={ attributes }
								setAttributes={ setAttributes }
							/>
							<ToggleControl
								label={ __( 'Leave out the year', 'clanbite' ) }
								checked={ hideYear }
								onChange={ ( value ) =>
									setAttributes( { hideYear: value } )
								}
								__nextHasNoMarginBottom
							/>
						</>
					) }
					{ showsAge && (
						<TextControl
							label={ __( 'Age wording', 'clanbite' ) }
							// translators: %s is typed as shown; it marks where the age goes.
							help={ __(
								/* translators: %s marks where the age goes. */
								'%s is replaced by the age, for example “%s years old”.',
								'clanbite'
							) }
							placeholder={
								display === 'age'
									? '%s'
									: /* translators: %s marks where the age goes. */
										__( '(age %s)', 'clanbite' )
							}
							value={ ageTemplate }
							onChange={ ( value ) =>
								setAttributes( { ageTemplate: value } )
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					) }
					{ display === 'date_age' && (
						<SelectControl
							label={ __( 'Age position', 'clanbite' ) }
							value={ agePosition }
							options={ [
								{
									value: 'after',
									label: __( 'After the date', 'clanbite' ),
								},
								{
									value: 'before',
									label: __( 'Before the date', 'clanbite' ),
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { agePosition: value } )
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					) }
					<ToggleControl
						label={ __( 'Show a cake icon', 'clanbite' ) }
						checked={ showIcon }
						onChange={ ( value ) =>
							setAttributes( { showIcon: value } )
						}
						__nextHasNoMarginBottom
					/>
					{ display !== 'countdown' && (
						<ToggleControl
							label={ __( 'Celebrate on the day', 'clanbite' ) }
							checked={ celebrate }
							onChange={ ( value ) =>
								setAttributes( { celebrate: value } )
							}
							__nextHasNoMarginBottom
						/>
					) }
					{ ( celebrate || display === 'countdown' ) && (
						<TextControl
							label={ __( 'Message on the day', 'clanbite' ) }
							placeholder={ __(
								'Birthday today! 🎉',
								'clanbite'
							) }
							value={ todayText }
							onChange={ ( value ) =>
								setAttributes( { todayText: value } )
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					) }
				</PanelBody>
				<TextAffixPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
					prefixPlaceholder={ __( 'Born', 'clanbite' ) }
				/>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/player-birthday"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
