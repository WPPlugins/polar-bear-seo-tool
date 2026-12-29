/**
 * Shares the UI pieces with add-ons (the Pro add-on reads window.pbseo.ui
 * inside its components, so load order does not matter).
 */

import * as components from './components';
import * as text from './text';

window.pbseo = window.pbseo || {};
window.pbseo.ui = { ...( window.pbseo.ui || {} ), ...components };
window.pbseo.text = text;
