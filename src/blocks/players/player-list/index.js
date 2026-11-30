import metadata from './block.json';
import { registerListBlock } from '../../shared/entity-list/register';
import { clanbiteBlockIcon } from '../../shared/block-icons/icons/player-list';
import './style.scss';

registerListBlock( metadata, 'player', clanbiteBlockIcon() );
