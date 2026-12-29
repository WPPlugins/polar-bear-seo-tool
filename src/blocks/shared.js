/**
 * Helpers shared by the blocks.
 */

import { __ } from '@wordpress/i18n';
import { SelectControl } from '@wordpress/components';

/**
 * Short random ID for list items (stable keys and anchors).
 *
 * @return {string} ID.
 */
export const uid = () => Math.random().toString( 36 ).slice( 2, 10 );

/**
 * Replaces one item of a list.
 *
 * @param {Array}  list  List.
 * @param {number} index Index.
 * @param {Object} patch Changes.
 * @return {Array} New list.
 */
export const patchItem = ( list, index, patch ) =>
	list.map( ( item, i ) => ( i === index ? { ...item, ...patch } : item ) );

/**
 * Moves an item up (-1) or down (1).
 *
 * @param {Array}  list  List.
 * @param {number} index Index.
 * @param {number} dir   Direction.
 * @return {Array} New list.
 */
export function moveItem( list, index, dir ) {
	const target = index + dir;
	if ( target < 0 || target >= list.length ) {
		return list;
	}
	const next = [ ...list ];
	[ next[ index ], next[ target ] ] = [ next[ target ], next[ index ] ];
	return next;
}

/**
 * Heading level picker.
 *
 * @param {Object}   props          Props.
 * @param {number}   props.value    Level.
 * @param {Function} props.onChange Change handler.
 * @return {Element} Control.
 */
export function HeadingLevel( { value, onChange } ) {
	return (
		<SelectControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ __( 'Heading level', 'polar-bear-seo-tool' ) }
			value={ String( value ) }
			options={ [ 2, 3, 4, 5, 6 ].map( ( level ) => ( {
				value: String( level ),
				label: 'H' + level,
			} ) ) }
			onChange={ ( v ) => onChange( parseInt( v, 10 ) ) }
		/>
	);
}

/**
 * Anchor slug from heading text (keeps non-Latin letters such as Persian).
 *
 * @param {string} text Text.
 * @return {string} Slug.
 */
export function slugify( text ) {
	return (
		text
			.replace( /<[^>]*>/g, '' )
			.replace( /&[a-z0-9#]+;/gi, ' ' )
			.toLowerCase()
			.trim()
			.replace( /[^\p{L}\p{N}\s-]/gu, '' )
			.replace( /[\s-]+/g, '-' )
			.replace( /^-|-$/g, '' )
			.slice( 0, 60 ) || 'section'
	);
}

/**
 * Small SVG icons (dashicons are not loaded inside the editor canvas).
 *
 * @param {string} d Path data.
 * @return {Element} Icon.
 */
const svg = ( d ) => (
	<svg
		xmlns="http://www.w3.org/2000/svg"
		viewBox="0 0 24 24"
		width="20"
		height="20"
		aria-hidden="true"
		focusable="false"
	>
		<path d={ d } fill="currentColor" />
	</svg>
);

export const icons = {
	up: svg( 'M12 8.6l-6 6 1.4 1.4 4.6-4.6 4.6 4.6 1.4-1.4z' ),
	down: svg( 'M12 15.4l6-6-1.4-1.4-4.6 4.6-4.6-4.6L6 9.4z' ),
	trash: svg(
		'M9 3h6l1 2h4v2H4V5h4l1-2zm-3 6h12l-1 12H7L6 9zm4 2v8h1.5v-8H10zm3.5 0v8H15v-8h-1.5z'
	),
	plus: svg( 'M11 5h2v6h6v2h-6v6h-2v-6H5v-2h6z' ),
	image: svg(
		'M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1zm1 2v9.6l3.5-3.5 2.5 2.5 4-4 2 2V6H6zm3 3.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3z'
	),
};
