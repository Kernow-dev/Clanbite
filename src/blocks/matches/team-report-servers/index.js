/**
 * Block editor script: registers the Team reporting servers dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/team-report-servers';
import './style.scss';

function Edit() {
	const blockProps = useBlockProps( { className: 'clanbite-team-servers' } );
	return (
		<div { ...blockProps }>
			<h3 className="clanbite-team-servers__title">
				{ __( 'Reporting servers', 'clanbite' ) }
			</h3>
			<p className="clanbite-team-servers__note">
				{ __(
					'Managers of the team add their servers and bots here. Everyone else sees nothing.',
					'clanbite'
				) }
			</p>
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
