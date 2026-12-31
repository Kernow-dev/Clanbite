/**
 * Match list block: inspector controls for query attributes.
 */
import { __ } from '@wordpress/i18n';
import { ServerPreview } from '../../shared/server-preview';
import { GameControl } from '../../shared/game-control';
import { CompetitionControl } from '../../shared/competition-control';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl, SelectControl } from '@wordpress/components';

const STATUS_OPTIONS = [
	{ label: __( 'Any status', 'clanbite' ), value: '' },
	{ label: __( 'Scheduled', 'clanbite' ), value: 'scheduled' },
	{ label: __( 'Live', 'clanbite' ), value: 'live' },
	{ label: __( 'Finished', 'clanbite' ), value: 'finished' },
	{ label: __( 'Cancelled', 'clanbite' ), value: 'cancelled' },
];

export default function Edit( { attributes, setAttributes } ) {
	const { teamId, gameId, limit, statusFilter, order } = attributes;

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Match list', 'clanbite' ) }>
					<TextControl
						label={ __( 'Team post ID (optional)', 'clanbite' ) }
						help={ __(
							'Only show this team’s matches. Enter the team’s ID, or 0 for all teams.',
							'clanbite'
						) }
						type="number"
						value={ teamId || '' }
						onChange={ ( v ) =>
							setAttributes( { teamId: parseInt( v, 10 ) || 0 } )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<CompetitionControl
						label={ __( 'Competition', 'clanbite' ) }
						help={ __(
							'Only the matches of one competition or season.',
							'clanbite'
						) }
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
					<GameControl
						label={ __( 'Only matches of this game', 'clanbite' ) }
						value={ gameId || 0 }
						onChange={ ( next ) =>
							setAttributes( { gameId: next } )
						}
					/>
					<TextControl
						label={ __( 'Max matches', 'clanbite' ) }
						help={ __(
							'Enter 0 to use the number set in the match settings.',
							'clanbite'
						) }
						type="number"
						value={ limit || '' }
						onChange={ ( v ) =>
							setAttributes( { limit: parseInt( v, 10 ) || 0 } )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Status filter', 'clanbite' ) }
						value={ statusFilter }
						options={ STATUS_OPTIONS }
						onChange={ ( v ) =>
							setAttributes( { statusFilter: v } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Sort by scheduled time', 'clanbite' ) }
						value={ order }
						options={ [
							{
								label: __( 'Ascending', 'clanbite' ),
								value: 'asc',
							},
							{
								label: __( 'Descending', 'clanbite' ),
								value: 'desc',
							},
						] }
						onChange={ ( v ) => setAttributes( { order: v } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<ServerPreview
				block="clanbite/match-list"
				attributes={ attributes }
			/>
		</div>
	);
}
