/**
 * Client-side preview of %variable% templates. Mirrors includes/Meta/Variables.php
 * closely enough for live previews; the server value is the source of truth.
 */

import { escapeRegExp } from './text';

/**
 * Replaces variables in a template.
 *
 * @param {string} template Template.
 * @param {Object} ctx      Values by variable name.
 * @return {string} Text.
 */
export function replaceVariables( template, ctx ) {
	const text = String( template || '' ).replace(
		/%([a-z_]+)(?:\(([^)%]*)\))?%/g,
		( match, name, arg ) => {
			if ( name === 'customfield' || name === 'customterm' ) {
				return ctx[ `${ name }:${ arg }` ] ?? '';
			}
			const value = ctx[ name ];
			return value === undefined || value === null
				? match
				: String( value );
		}
	);
	return tidy( text, ctx.sep );
}

/**
 * Removes double spaces and dangling separators.
 *
 * @param {string} text Text.
 * @param {string} sep  Separator.
 * @return {string} Tidy text.
 */
export function tidy( text, sep ) {
	let out = String( text ).replace( /\s+/g, ' ' ).trim();
	const s = String( sep || '' ).trim();
	if ( s ) {
		const q = escapeRegExp( s );
		out = out.replace( new RegExp( `(${ q })(\\s*${ q })+`, 'g' ), '$1' );
		out = out.replace(
			new RegExp( `^(\\s*${ q }\\s*)+|(\\s*${ q }\\s*)+$`, 'g' ),
			''
		);
	}
	return out.trim();
}

/**
 * Builds a context with global variables filled in.
 *
 * @param {Object} base  Site data (siteName, siteDesc, separator).
 * @param {Object} extra Page values.
 * @return {Object} Context.
 */
export function makeContext( base, extra = {} ) {
	const now = new Date();
	return {
		sep: base.separator || '-',
		sitename: base.siteName || '',
		sitedesc: base.siteDesc || '',
		currentyear: String( now.getFullYear() ),
		currentmonth: now.toLocaleString(
			base.locale ? base.locale.replace( '_', '-' ) : undefined,
			{ month: 'long' }
		),
		currentday: String( now.getDate() ),
		currentdate: now.toLocaleDateString(
			base.locale ? base.locale.replace( '_', '-' ) : undefined
		),
		page: '',
		pagenumber: '1',
		pagetotal: '1',
		...extra,
	};
}

/**
 * Sample context for the settings screen previews.
 *
 * @param {Object} base Site data.
 * @return {Object} Context.
 */
export function sampleContext( base ) {
	return makeContext( base, {
		title: 'Sample post title',
		parent_title: 'Parent page',
		excerpt:
			'A short summary of the post that search engines may show under the title.',
		excerpt_only: 'A short summary of the post.',
		date: new Date().toLocaleDateString(),
		modified: new Date().toLocaleDateString(),
		category: 'News',
		categories: 'News, Guides',
		tag: 'seo',
		tags: 'seo, wordpress',
		term: 'News',
		term_description: 'All news posts.',
		search_query: 'search words',
		name: 'Author Name',
		user_description: 'Author bio.',
		focuskw: 'focus keyword',
		pt_single: 'Post',
		pt_plural: 'Posts',
		id: '123',
	} );
}
