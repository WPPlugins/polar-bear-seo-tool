/**
 * Registers the plugin's blocks.
 */

import { registerBlockType } from '@wordpress/blocks';

import faq from './faq';
import howto from './howto';
import toc from './toc';
import breadcrumbs from './breadcrumbs';
import business from './business';
import './style.scss';
import './editor.scss';

[ faq, howto, toc, breadcrumbs, business ].forEach(
	( { metadata, settings } ) => registerBlockType( metadata, settings )
);
