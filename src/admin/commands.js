/**
 * Our pages and actions for WordPress's command palette (Ctrl/Cmd + K).
 * Add-ons add commands with the `pbseo.commands` filter.
 */

import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

const data = window.pbseoAdmin || {};

/**
 * Pages and actions for a command palette (ours or WordPress's).
 *
 * @param {Array}    pages Pages.
 * @param {Function} go    Navigates to a page.
 * @return {Array} Commands { id, group, label, icon, glyph, run }.
 */
export function paletteCommands( pages, go ) {
	const base = [
		...pages
			.filter( ( p ) => ! p.hidden )
			.map( ( p ) => ( {
				id: 'page-' + p.id,
				group: __( 'Pages', 'polar-bear-seo-tool' ),
				label: sprintf(
					/* translators: %s: settings page name. */
					__( 'SEO: %s', 'polar-bear-seo-tool' ),
					p.label
				),
				keywords: p.label,
				icon: p.id,
				glyph: p.icon,
				run: () => go( p.id ),
			} ) ),
		{
			id: 'sitemap',
			group: __( 'Actions', 'polar-bear-seo-tool' ),
			label: __( 'Open the sitemap', 'polar-bear-seo-tool' ),
			icon: 'sitemap',
			run: () =>
				window.open(
					( data.homeUrl || '/' ) + 'sitemap_index.xml',
					'_blank',
					'noopener'
				),
		},
	];
	/**
	 * Filters the commands; add { id, group, label, icon, run }.
	 */
	return applyFilters( 'pbseo.commands', base, { go, data } );
}
