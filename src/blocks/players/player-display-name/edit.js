import { __ } from '@wordpress/i18n';
import { ServerPreview } from '../../shared/server-preview';
import {
	BlockControls,
	HeadingLevelDropdown,
	InspectorControls,
	useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';
import { TextAffixPanel } from '../../shared/text-affix-controls';
import { EntityLinkInspector } from '../../shared/entity-link-inspector';
import './editor.scss';

const ELEMENTS = [
	{ value: 'p', label: __( 'Paragraph', 'clanbite' ) },
	{ value: 'h1', label: __( 'Heading 1', 'clanbite' ) },
	{ value: 'h2', label: __( 'Heading 2', 'clanbite' ) },
	{ value: 'h3', label: __( 'Heading 3', 'clanbite' ) },
	{ value: 'h4', label: __( 'Heading 4', 'clanbite' ) },
	{ value: 'h5', label: __( 'Heading 5', 'clanbite' ) },
	{ value: 'h6', label: __( 'Heading 6', 'clanbite' ) },
	{ value: 'div', label: '<div>' },
	{ value: 'span', label: '<span>' },
];

export default function Edit( { attributes, setAttributes } ) {
	const tagName = attributes.tagName || 'p';
	const isHeading = /^h[1-6]$/.test( tagName );

	return (
		<>
			{ isHeading && (
				<BlockControls group="block">
					<HeadingLevelDropdown
						value={ Number( tagName.slice( 1 ) ) }
						onChange={ ( level ) =>
							setAttributes( { tagName: `h${ level }` } )
						}
					/>
				</BlockControls>
			) }
			<EntityLinkInspector
				attributes={ attributes }
				setAttributes={ setAttributes }
				toggleLabel={ __( 'Link to player profile', 'clanbite' ) }
			/>
			<InspectorControls>
				<PanelBody
					title={ __( 'HTML element', 'clanbite' ) }
					initialOpen={ false }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Element', 'clanbite' ) }
						help={ __(
							'A page has one level 1 heading: use it for the name on a profile page, and a paragraph in lists.',
							'clanbite'
						) }
						value={ tagName }
						options={ ELEMENTS }
						onChange={ ( value ) =>
							setAttributes( { tagName: value } )
						}
					/>
				</PanelBody>
				<TextAffixPanel
					attributes={ attributes }
					setAttributes={ setAttributes }
				/>
			</InspectorControls>
			<div { ...useBlockProps() }>
				<ServerPreview
					block="clanbite/player-display-name"
					attributes={ attributes }
				/>
			</div>
		</>
	);
}
