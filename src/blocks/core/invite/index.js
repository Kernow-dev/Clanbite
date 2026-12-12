/**
 * Block editor script: registers the Invitation dynamic block.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import metadata from './block.json';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/invite';
import './style.scss';

function Edit() {
	return (
		<div { ...useBlockProps() }>
			<div className="clanbite-invite">
				<p className="clanbite-invite__eyebrow">
					{ __( 'You are invited to join', 'clanbite' ) }
				</p>
				<h2 className="clanbite-invite__name">
					{ __( 'A team or group', 'clanbite' ) }
				</h2>
				<button
					type="button"
					className="wp-element-button clanbite-button clanbite-button--primary"
					disabled
				>
					{ __( 'Join', 'clanbite' ) }
				</button>
			</div>
		</div>
	);
}

registerBlockType( metadata, {
	icon: clanbiteBlockIcon(),
	edit: Edit,
	save: () => null,
} );
