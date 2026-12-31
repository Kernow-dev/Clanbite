import { ServerPreview } from '../../shared/server-preview';
import { TeamControl, GroupControl } from '../../shared/team-control';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit( { attributes, setAttributes } ) {
	const { scopeType, teamId, groupId, playerUserId, defaultView } =
		attributes;
	const blockProps = useBlockProps( {
		className: 'clanbite-event-calendar-editor',
	} );

	return (
		<div { ...blockProps }>
			<InspectorControls>
				<PanelBody title={ __( 'Context', 'clanbite' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Scope', 'clanbite' ) }
						value={ scopeType }
						options={ [
							{
								label: __( 'Team', 'clanbite' ),
								value: 'team',
							},
							{
								label: __( 'Group', 'clanbite' ),
								value: 'group',
							},
							{
								label: __(
									'Player (own profile only)',
									'clanbite'
								),
								value: 'player',
							},
						] }
						onChange={ ( v ) => setAttributes( { scopeType: v } ) }
					/>
					{ scopeType === 'team' && (
						<TeamControl
							label={ __( 'Team', 'clanbite' ) }
							help={ __(
								'Leave on “The team of this page” to show the team whose page this is, or the only team of the site.',
								'clanbite'
							) }
							value={ teamId }
							onChange={ ( id ) =>
								setAttributes( { teamId: id } )
							}
						/>
					) }
					{ scopeType === 'group' && (
						<GroupControl
							label={ __( 'Group', 'clanbite' ) }
							help={ __(
								'Leave on “The group of this page” to show the group whose page this is.',
								'clanbite'
							) }
							value={ groupId }
							onChange={ ( id ) =>
								setAttributes( { groupId: id } )
							}
						/>
					) }
					{ scopeType === 'player' && (
						<TextControl
							help={ __(
								'Enter 0 to use the player whose profile is being viewed. Only that player can see the calendar.',
								'clanbite'
							) }
							label={ __( 'User ID override', 'clanbite' ) }
							type="number"
							value={ playerUserId || '' }
							onChange={ ( v ) =>
								setAttributes( {
									playerUserId: parseInt( v, 10 ) || 0,
								} )
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
					) }
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Default view', 'clanbite' ) }
						value={ defaultView }
						options={ [
							{
								label: __( 'Month', 'clanbite' ),
								value: 'month',
							},
							{
								label: __( 'Week', 'clanbite' ),
								value: 'week',
							},
							{ label: __( 'Day', 'clanbite' ), value: 'day' },
							{
								label: __( 'List', 'clanbite' ),
								value: 'list',
							},
						] }
						onChange={ ( v ) =>
							setAttributes( { defaultView: v } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<ServerPreview
				block="clanbite/event-calendar"
				attributes={ attributes }
			/>
		</div>
	);
}
