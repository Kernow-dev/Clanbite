/**
 * The editor for a server-rendered block, built from a list of settings: a live server preview plus inspector panels.
 *
 * Core blocks import it. Add-ons call `window.clanbite.blockFields.render()` from their block's `edit`, so every plugin's
 * settings look and behave the same.
 *
 * A field is `{ key, type, label, help, options, min, max, placeholder, when }`. `type` is `text` (default), `textarea`,
 * `id` (a whole number, empty for 0), `game` (search for a game; stores its ID), `competition` (a competition, then its season; stores `competitionId` and `competitionCurrent`), `toggle`, `select` or `range`. `when` shows the field only while other attributes
 * match: `{ display: 'list' }` or `{ display: [ 'list', 'form' ] }`.
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	RangeControl,
} from '@wordpress/components';
import { ServerPreview } from './server-preview';
import { GameControl } from './game-control';
import { CompetitionControl } from './competition-control';

const matches = ( when, attributes ) =>
	Object.entries( when || {} ).every( ( [ key, expected ] ) =>
		[].concat( expected ).includes( attributes[ key ] )
	);

function Field( { field, attributes, setAttributes } ) {
	const { key, type = 'text', label, help, placeholder } = field;
	const value = attributes[ key ];
	const set = ( next ) => setAttributes( { [ key ]: next } );
	const shared = { label, help, __nextHasNoMarginBottom: true };

	if ( type === 'game' ) {
		return (
			<GameControl
				label={ label }
				help={ help }
				value={ Number( value ) || 0 }
				onChange={ set }
			/>
		);
	}
	if ( type === 'competition' ) {
		return (
			<CompetitionControl
				label={ label }
				help={ help }
				attributes={ attributes }
				setAttributes={ setAttributes }
			/>
		);
	}
	if ( type === 'toggle' ) {
		return (
			<ToggleControl
				{ ...shared }
				checked={ !! value }
				onChange={ set }
			/>
		);
	}
	if ( type === 'select' ) {
		return (
			<SelectControl
				{ ...shared }
				value={ value }
				options={ field.options }
				onChange={ set }
				__next40pxDefaultSize
			/>
		);
	}
	if ( type === 'range' ) {
		return (
			<RangeControl
				{ ...shared }
				value={ value }
				min={ field.min }
				max={ field.max }
				onChange={ ( next ) => set( next ?? field.min ) }
				__next40pxDefaultSize
			/>
		);
	}
	if ( type === 'textarea' ) {
		return (
			<TextareaControl
				{ ...shared }
				value={ value || '' }
				placeholder={ placeholder }
				onChange={ set }
			/>
		);
	}
	const isId = type === 'id';

	return (
		<TextControl
			{ ...shared }
			type={ isId ? 'number' : 'text' }
			min={ isId ? 0 : undefined }
			value={ value || '' }
			placeholder={ placeholder }
			onChange={ ( next ) =>
				set( isId ? Math.max( 0, parseInt( next, 10 ) || 0 ) : next )
			}
			__next40pxDefaultSize
		/>
	);
}

export function BlockFieldsEdit( {
	name,
	panels,
	attributes,
	setAttributes,
	children,
} ) {
	return (
		<>
			<InspectorControls>
				{ panels.map( ( panel, index ) => (
					<PanelBody
						key={ panel.title }
						title={ panel.title }
						initialOpen={ index === 0 }
					>
						{ panel.fields
							.filter( ( field ) =>
								matches( field.when, attributes )
							)
							.map( ( field ) => (
								<Field
									key={ field.key }
									field={ field }
									attributes={ attributes }
									setAttributes={ setAttributes }
								/>
							) ) }
					</PanelBody>
				) ) }
				{ children }
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview block={ name } attributes={ attributes } />
			</div>
		</>
	);
}
