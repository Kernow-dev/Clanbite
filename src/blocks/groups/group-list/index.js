import metadata from './block.json';
import { registerListBlock } from '../../shared/entity-list/register';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/group-list';
import './style.scss';

registerListBlock( metadata, 'group', clanbiteBlockIcon() );
