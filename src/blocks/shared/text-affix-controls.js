/**
 * "Before and after text" settings shared by the single-value blocks.
 *
 * The server side is clanbite_block_affix_html().
 */
import { __ } from '@wordpress/i18n';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';

export function TextAffixPanel( {
	attributes,
	setAttributes,
	prefixPlaceholder = '',
	postfixPlaceholder = '',
	showEmptyText = true,
} ) {
	const { prefix, postfix, affixSpacing, emptyText } = attributes;

	return (
		<PanelBody title={ __( 'Before and after text', 'clanbite' ) }>
			<TextControl
				label={ __( 'Text before', 'clanbite' ) }
				value={ prefix || '' }
				placeholder={ prefixPlaceholder }
				onChange={ ( value ) => setAttributes( { prefix: value } ) }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			<TextControl
				label={ __( 'Text after', 'clanbite' ) }
				value={ postfix || '' }
				placeholder={ postfixPlaceholder }
				onChange={ ( value ) => setAttributes( { postfix: value } ) }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			<ToggleControl
				label={ __( 'Space around the value', 'clanbite' ) }
				help={ __(
					'Turn off to remove the space, for example to put “#” right before the value.',
					'clanbite'
				) }
				checked={ affixSpacing !== false }
				onChange={ ( value ) =>
					setAttributes( { affixSpacing: value } )
				}
				__nextHasNoMarginBottom
			/>
			{ showEmptyText && (
				<TextControl
					label={ __( 'Text when empty', 'clanbite' ) }
					help={ __(
						'Shown instead when there is nothing to display. Leave blank to hide the block.',
						'clanbite'
					) }
					value={ emptyText || '' }
					onChange={ ( value ) =>
						setAttributes( { emptyText: value } )
					}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			) }
		</PanelBody>
	);
}
