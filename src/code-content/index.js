import { registerBlockType } from '@wordpress/blocks';
import Edit from './edit';
import Save from './save';

registerBlockType('ica/code-content', {
  edit: Edit,
  save: Save,
});
