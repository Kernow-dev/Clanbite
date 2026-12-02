/**
 * Match card block: choose match post ID.
 */
import { __ } from '@wordpress/i18n';
import { ServerPreview } from '../../shared/server-preview';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl } from '@wordpress/components';

export default function Edit( { attributes, setAttributes, context } ) {
	const { matchId } = attributes;

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Match card', 'clanbite' ) }>
					<TextControl
						label={ __( 'Match post ID', 'clanbite' ) }
						help={ __(
							'Leave empty to show the match on the page, or each match in a Query Loop.',
							'clanbite'
						) }
						type="number"
						value={ matchId || '' }
						onChange={ ( v ) =>
							setAttributes( { matchId: parseInt( v, 10 ) || 0 } )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
			<ServerPreview
				block="clanbite/match-card"
				attributes={
					attributes.matchId || context?.postType !== 'clanbite_match'
						? attributes
						: { ...attributes, matchId: context.postId }
				}
			/>
		</div>
	);
}
