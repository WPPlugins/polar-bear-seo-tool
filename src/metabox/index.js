/**
 * SEO box for the classic editor and the term edit screen.
 */

import { createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';

import '../common/expose';
import useClassicSeo from './useClassicSeo';
import Sidebar from '../editor/Sidebar';
import './style.scss';

function Box() {
	const seo = useClassicSeo();
	return <Sidebar seo={ seo } />;
}

domReady( () => {
	const root = document.getElementById( 'pbseo-metabox-root' );
	if ( root ) {
		createRoot( root ).render( <Box /> );
	}
} );
