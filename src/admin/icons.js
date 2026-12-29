/**
 * Line icons for the navigation (24×24, drawn with the current text color).
 */

const PATHS = {
	dashboard: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
	setup: 'M12 3l2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5z',
	audit: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM16.5 16.5L21 21M8 11l2 2 4-4',
	'search-console': 'M3 17l6-6 4 4 8-8M15 7h6v6',
	general:
		'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1',
	titles: 'M4 6V4h16v2M12 4v16M9 20h6',
	sitemap:
		'M10 3h4v4h-4zM3 17h4v4H3zM10 17h4v4h-4zM17 17h4v4h-4zM12 7v5M5 17v-5h14v5',
	redirects: 'M4 7h12l-4-4M16 7l-4 4M20 17H8l4-4M8 17l4 4',
	404: 'M12 3l10 18H2zM12 10v4M12 17.5v.5',
	local: 'M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11zM12 7.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
	woocommerce:
		'M3 4h2l2.5 11h11L21 7H6.5M9 20a1 1 0 1 0 0-.01M18 20a1 1 0 1 0 0-.01',
	images: 'M4 4h16v16H4zM4 16l5-5 4 4 3-3 4 4M15 8.5a.5.5 0 1 0 0-.01',
	links: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
	indexing: 'M13 2L4 14h7l-1 8 9-12h-7z',
	automation: 'M8 3v4M16 3v4M6 7h12v5a6 6 0 0 1-12 0zM12 18v3',
	roles: 'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM2 21a7 7 0 0 1 14 0M17 11l2 2 3-3',
	tools: 'M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z',
	// Add-on pages.
	ai: 'M12 3l2.2 5.8L20 11l-5.8 2.2L12 19l-2.2-5.8L4 11l5.8-2.2zM19 3v4M17 5h4',
	bulk: 'M4 6h16M4 12h16M4 18h10',
	locations:
		'M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11zM12 7.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
	'news-video': 'M3 5h14v14H3zM17 10l4-3v10l-4-3',
	'white-label': 'M20 12l-8 8-9-9V3h8zM7.5 7.5a.5.5 0 1 0 0-.01',
	// Interface.
	command: 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM16.5 16.5L21 21',
	sun: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4',
	moon: 'M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10z',
	post: 'M6 3h9l4 4v14H6zM9 12h7M9 16h7',
	arrow: 'M5 12h14M13 6l6 6-6 6',
};

/**
 * Icon by name; unknown names fall back to the glyph given by an add-on.
 *
 * @param {Object} props          Props.
 * @param {string} props.name     Icon name.
 * @param {string} props.fallback Text glyph.
 * @param {number} props.size     Size in px.
 * @return {Element} Element.
 */
export default function Icon( { name, fallback = '•', size = 20 } ) {
	const d = PATHS[ name ];
	if ( ! d ) {
		return (
			<span className="pbseo-icon-glyph" aria-hidden="true">
				{ fallback }
			</span>
		);
	}
	return (
		<svg
			width={ size }
			height={ size }
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="1.8"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
		>
			<path d={ d } />
		</svg>
	);
}
