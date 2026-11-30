/**
 * Date format settings for blocks that print a date. The server side is clanbite_block_date_format().
 */
import { __, sprintf } from '@wordpress/i18n';
import { SelectControl, TextControl } from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';

const SAMPLE = '2001-06-18T12:00:00';

const FORMATS = [
	'F j, Y',
	'j F Y',
	'M j, Y',
	'd/m/Y',
	'm/d/Y',
	'd.m.Y',
	'Y-m-d',
	'F Y',
	'F j',
	'j F',
];

export function DateFormatControls( { attributes, setAttributes } ) {
	const { dateFormat, customDateFormat } = attributes;
	const siteFormat = getSettings().formats.date;

	return (
		<>
			<SelectControl
				label={ __( 'Date format', 'clanbite' ) }
				value={ dateFormat || '' }
				options={ [
					{
						value: '',
						label: sprintf(
							/* translators: %s: today's example in the site's date format. */
							__( 'Site setting (%s)', 'clanbite' ),
							dateI18n( siteFormat, SAMPLE )
						),
					},
					...FORMATS.map( ( format ) => ( {
						value: format,
						label: dateI18n( format, SAMPLE ),
					} ) ),
					{ value: 'custom', label: __( 'Custom…', 'clanbite' ) },
				] }
				onChange={ ( value ) => setAttributes( { dateFormat: value } ) }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
			{ dateFormat === 'custom' && (
				<TextControl
					label={ __( 'Custom date format', 'clanbite' ) }
					help={ sprintf(
						/* translators: %s: example of the typed date format. */
						__( 'PHP date letters. Example: %s', 'clanbite' ),
						dateI18n( customDateFormat || siteFormat, SAMPLE )
					) }
					value={ customDateFormat || '' }
					onChange={ ( value ) =>
						setAttributes( { customDateFormat: value } )
					}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			) }
		</>
	);
}
