import { ServerPreview } from '../../shared/server-preview';
import { TeamControl, GroupControl } from '../../shared/team-control';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export default function Edit( { attributes, setAttributes } ) {
	const { scopeType, teamId, groupId } = attributes;

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Context', 'clanbite' ) }>
					{ scopeType === 'group' ? (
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
					) : (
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
				</PanelBody>
			</InspectorControls>
			<ServerPreview
				block="clanbite/event-list"
				attributes={ attributes }
			/>
		</div>
	);
}
