/**
 * The optional block title in the editor (see inc/block-title.php).
 *
 * Adds the "Title" settings to every block that offers one. Previews are drawn on the server, which prints the title only
 * when the block has something to show.
 */
const { addFilter } = window.wp.hooks;
const { createHigherOrderComponent } = window.wp.compose;
const { createElement, Fragment } = window.wp.element;
const { InspectorControls } = window.wp.blockEditor;
const { PanelBody, TextControl, SelectControl } = window.wp.components;
const { __, sprintf } = window.wp.i18n;

const listed = window.clanbiteTitledBlocks || [];
const offersTitle = ( name, settings ) =>
	listed.includes( name ) || Boolean( settings?.supports?.clanbiteTitle );

addFilter(
	'blocks.registerBlockType',
	'clanbite/block-title/attributes',
	( settings, name ) =>
		offersTitle( name, settings )
			? {
					...settings,
					supports: { ...settings.supports, clanbiteTitle: true },
					attributes: {
						...settings.attributes,
						heading: { type: 'string', default: '' },
						headingLevel: { type: 'number', default: 3 },
					},
				}
			: settings
);

addFilter(
	'editor.BlockEdit',
	'clanbite/block-title/settings',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) => {
			const type = window.wp.blocks.getBlockType( props.name );
			if ( ! type?.supports?.clanbiteTitle ) {
				return createElement( BlockEdit, props );
			}
			const { heading = '', headingLevel = 3 } = props.attributes;

			return createElement(
				Fragment,
				null,
				createElement( BlockEdit, props ),
				props.isSelected &&
					createElement(
						InspectorControls,
						null,
						createElement(
							PanelBody,
							{
								title: __( 'Title', 'clanbite' ),
								initialOpen: Boolean( heading ),
							},
							createElement( TextControl, {
								label: __( 'Title', 'clanbite' ),
								help: __(
									'Shown above the block only when it has something to show. Leave empty for no title, or add your own Heading block.',
									'clanbite'
								),
								value: heading,
								onChange: ( value ) =>
									props.setAttributes( { heading: value } ),
								__next40pxDefaultSize: true,
								__nextHasNoMarginBottom: true,
							} ),
							heading &&
								createElement( SelectControl, {
									label: __( 'Heading level', 'clanbite' ),
									value: String( headingLevel ),
									options: [ 2, 3, 4, 5, 6 ].map(
										( level ) => ( {
											value: String( level ),
											label: sprintf(
												/* translators: %d: heading level. */
												__( 'H%d', 'clanbite' ),
												level
											),
										} )
									),
									onChange: ( value ) =>
										props.setAttributes( {
											headingLevel: Number( value ),
										} ),
									__next40pxDefaultSize: true,
									__nextHasNoMarginBottom: true,
								} )
						)
					)
			);
		},
		'withClanbiteBlockTitle'
	)
);
