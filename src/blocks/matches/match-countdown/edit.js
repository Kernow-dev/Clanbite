import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { ServerPreview } from '../../shared/server-preview';

export default function Edit( { attributes, setAttributes } ) {
	const toggle = ( key, label ) => (
		<ToggleControl
			label={ label }
			checked={ !! attributes[ key ] }
			onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
			__nextHasNoMarginBottom
		/>
	);
	const text = ( key, label, placeholder = '' ) => (
		<TextControl
			label={ label }
			placeholder={ placeholder }
			value={ attributes[ key ] }
			onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
	const id = ( key, label, help ) => (
		<TextControl
			label={ label }
			help={ help }
			type="number"
			min="0"
			value={ attributes[ key ] || '' }
			onChange={ ( value ) =>
				setAttributes( {
					[ key ]: Math.max( 0, parseInt( value, 10 ) || 0 ),
				} )
			}
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Which match', 'clanbite' ) }>
					{ id(
						'teamId',
						__( 'Team ID', 'clanbite' ),
						__(
							'Leave empty for the team on the page, or the next match on the site.',
							'clanbite'
						)
					) }
					{ id(
						'matchId',
						__( 'Match ID', 'clanbite' ),
						__( 'Count down to one particular match.', 'clanbite' )
					) }
					{ toggle(
						'hideWhenEmpty',
						__( 'Hide when there is no upcoming match', 'clanbite' )
					) }
					{ ! attributes.hideWhenEmpty &&
						text(
							'emptyText',
							__( 'Message when there is none', 'clanbite' ),
							__( 'No upcoming matches.', 'clanbite' )
						) }
				</PanelBody>
				<PanelBody title={ __( 'Display', 'clanbite' ) }>
					{ toggle( 'showTeams', __( 'Team names', 'clanbite' ) ) }
					{ attributes.showTeams &&
						toggle(
							'showAvatars',
							__( 'Team avatars', 'clanbite' )
						) }
					{ toggle( 'showSeconds', __( 'Seconds', 'clanbite' ) ) }
					{ toggle( 'showDate', __( 'Date and time', 'clanbite' ) ) }
					{ toggle( 'showVenue', __( 'Venue', 'clanbite' ) ) }
					{ text(
						'startedText',
						__( 'Message once it starts', 'clanbite' ),
						__( 'The match has started!', 'clanbite' )
					) }
					{ toggle( 'showButton', __( 'Button', 'clanbite' ) ) }
					{ attributes.showButton &&
						text(
							'buttonText',
							__( 'Button text', 'clanbite' ),
							__( 'Match details', 'clanbite' )
						) }
					<SelectControl
						label={ __( 'Alignment', 'clanbite' ) }
						value={ attributes.textAlign }
						options={ [
							{
								value: 'left',
								label: __( 'Start', 'clanbite' ),
							},
							{
								value: 'center',
								label: __( 'Centred', 'clanbite' ),
							},
							{ value: 'right', label: __( 'End', 'clanbite' ) },
						] }
						onChange={ ( value ) =>
							setAttributes( { textAlign: value } )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/match-countdown"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
