/**
 * Settings screen entry.
 */

import { createRoot } from '@wordpress/element';

import '../common/expose';
import App from './App';
import './style.scss';

const root = document.getElementById( 'pbseo-admin-root' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
