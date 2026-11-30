import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
	RangeControl,
} from '@wordpress/components';
import { ServerPreview } from '../../shared/server-preview';
import { TextAffixPanel } from '../../shared/text-affix-controls';

export default function Edit( { attributes, setAttributes } ) {
	const stats = window.clanbiteStats || {};
	const stat = stats[ attributes.stat ];

	const toggle = ( key, label, help ) => (
		<ToggleControl
			label={ label }
			help={ help }
			checked={ !! attributes[ key ] }
			onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
			__nextHasNoMarginBottom
		/>
	);
	const select = ( key, label, options ) => (
		<SelectControl
			label={ label }
			value={ attributes[ key ] }
			options={ options }
			onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
	const text = ( key, label, props = {} ) => (
		<TextControl
			label={ label }
			value={ attributes[ key ] || '' }
			onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			{ ...props }
		/>
	);

	const subjects = {
		player: __( 'Player ID', 'clanbite' ),
		team: __( 'Team ID', 'clanbite' ),
		group: __( 'Group ID', 'clanbite' ),
	};

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Number', 'clanbite' ) }>
					<SelectControl
						label={ __( 'Show', 'clanbite' ) }
						help={ stat?.description }
						value={ attributes.stat }
						options={ Object.entries( stats ).map(
							( [ value, item ] ) => ( {
								value,
								label: item.label,
							} )
						) }
						onChange={ ( value ) =>
							setAttributes( {
								stat: value,
								statArgs: {},
								subjectId: 0,
							} )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					{ subjects[ stat?.subject ] && (
						<TextControl
							label={ subjects[ stat.subject ] }
							help={ __(
								'Leave empty to use the one on the current page.',
								'clanbite'
							) }
							type="number"
							min="0"
							value={ attributes.subjectId || '' }
							onChange={ ( value ) =>
								setAttributes( {
									subjectId: Math.max(
										0,
										parseInt( value, 10 ) || 0
									),
								} )
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					) }
					{ ( stat?.controls || [] ).map( ( control ) => {
						const props = {
							key: control.key,
							label: control.label,
							value:
								attributes.statArgs?.[ control.key ] ??
								control.default ??
								'',
							onChange: ( value ) =>
								setAttributes( {
									statArgs: {
										...attributes.statArgs,
										[ control.key ]: String( value ),
									},
								} ),
							__next40pxDefaultSize: true,
							__nextHasNoMarginBottom: true,
						};
						return control.type === 'select' ? (
							<SelectControl
								{ ...props }
								key={ control.key }
								options={ Object.entries(
									control.options || {}
								).map( ( [ value, label ] ) => ( {
									value,
									label,
								} ) ) }
							/>
						) : (
							<TextControl
								{ ...props }
								key={ control.key }
								type={ control.type }
							/>
						);
					} ) }
					{ toggle(
						'hideWhenZero',
						__( 'Hide when zero', 'clanbite' )
					) }
				</PanelBody>
				<PanelBody title={ __( 'Appearance', 'clanbite' ) }>
					{ select( 'layout', __( 'Style', 'clanbite' ), [
						{ value: 'inline', label: __( 'Text', 'clanbite' ) },
						{ value: 'tile', label: __( 'Tile', 'clanbite' ) },
					] ) }
					{ select(
						'labelPosition',
						__( 'Wording position', 'clanbite' ),
						[
							{
								value: 'after',
								label: __( 'After the number', 'clanbite' ),
							},
							{
								value: 'before',
								label: __( 'Before the number', 'clanbite' ),
							},
							{
								value: 'above',
								label: __( 'Above', 'clanbite' ),
							},
							{
								value: 'below',
								label: __( 'Below', 'clanbite' ),
							},
							{
								value: 'none',
								label: __( 'No wording', 'clanbite' ),
							},
						]
					) }
					{ attributes.labelPosition !== 'none' &&
						text( 'label', __( 'Wording', 'clanbite' ), {
							help: __(
								'Leave empty for the standard words, which change for one or many.',
								'clanbite'
							),
						} ) }
					<RangeControl
						label={ __( 'Number size (px)', 'clanbite' ) }
						help={ __( '0 follows the text size.', 'clanbite' ) }
						value={ attributes.valueSize }
						min={ 0 }
						max={ 120 }
						onChange={ ( value ) =>
							setAttributes( { valueSize: value ?? 0 } )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					{ select( 'textAlign', __( 'Alignment', 'clanbite' ), [
						{ value: '', label: __( 'Default', 'clanbite' ) },
						{ value: 'left', label: __( 'Start', 'clanbite' ) },
						{ value: 'center', label: __( 'Centred', 'clanbite' ) },
						{ value: 'right', label: __( 'End', 'clanbite' ) },
					] ) }
					{ stat?.format === 'number' &&
						toggle(
							'compact',
							__( 'Shorten large numbers', 'clanbite' ),
							__( 'For example 12.4K.', 'clanbite' )
						) }
					{ toggle(
						'animate',
						__( 'Count up when it scrolls into view', 'clanbite' )
					) }
					{ toggle( 'showIcon', __( 'Icon', 'clanbite' ) ) }
					{ attributes.showIcon &&
						text( 'icon', __( 'Icon or emoji', 'clanbite' ), {
							placeholder: stat?.icon,
						} ) }
					{ text( 'linkUrl', __( 'Link address', 'clanbite' ), {
						type: 'url',
					} ) }
				</PanelBody>
				<TextAffixPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/stat"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
