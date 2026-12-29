/**
 * Content analysis engine. Pure function: input in, score and checks out.
 */

import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

import {
	countKeyword,
	hasKeyword,
	normalize,
	slugify,
	stripHtml,
	words,
} from '../common/text';
import { POWER_WORDS, SENTIMENT_WORDS } from './wordlists';

/**
 * @typedef {Object} AnalysisInput
 * @property {string}   title       Final SEO title.
 * @property {string}   description Final meta description.
 * @property {string}   slug        Post slug (decoded).
 * @property {string}   permalink   Full permalink.
 * @property {string}   content     Post content (HTML).
 * @property {string[]} keywords    Focus keywords; the first is primary.
 * @property {string}   homeUrl     Site home URL (for internal links).
 * @property {string}   locale      Site locale, e.g. fa_IR.
 */

/**
 * Status values.
 */
export const PASS = 'pass';
export const WARN = 'warn';
export const FAIL = 'fail';

/**
 * Parses links, headings, images and paragraphs from HTML.
 *
 * @param {string} html    HTML.
 * @param {string} homeUrl Home URL.
 * @return {Object} Parts.
 */
function parse( html, homeUrl ) {
	const parts = {
		links: [],
		headings: [],
		images: [],
		paragraphs: [],
		hasVideo: false,
		hasToc: false,
	};
	const source = String( html || '' );
	parts.hasToc =
		/wp:pbseo\/toc|table-of-contents|ez-toc|wp-block-table-of-contents|class="[^"]*\btoc\b/i.test(
			source
		);
	parts.hasVideo = /<(video|iframe)[\s>]|wp:(video|embed)/i.test( source );

	if ( typeof window === 'undefined' || ! window.DOMParser ) {
		return parts;
	}
	const doc = new window.DOMParser().parseFromString( source, 'text/html' );
	let home;
	try {
		home = new URL( homeUrl );
	} catch ( e ) {
		home = null;
	}
	doc.querySelectorAll( 'a[href]' ).forEach( ( a ) => {
		const href = a.getAttribute( 'href' ) || '';
		if ( /^(#|mailto:|tel:|javascript:)/i.test( href ) ) {
			return;
		}
		let internal = true;
		try {
			const url = new URL( href, homeUrl );
			internal =
				! home ||
				url.hostname.replace( /^www\./, '' ) ===
					home.hostname.replace( /^www\./, '' );
		} catch ( e ) {
			internal = true;
		}
		const rel = ( a.getAttribute( 'rel' ) || '' ).toLowerCase();
		parts.links.push( {
			internal,
			nofollow: /nofollow|sponsored|ugc/.test( rel ),
		} );
	} );
	doc.querySelectorAll( 'h2,h3,h4,h5,h6' ).forEach( ( h ) =>
		parts.headings.push( h.textContent || '' )
	);
	doc.querySelectorAll( 'img' ).forEach( ( img ) =>
		parts.images.push( img.getAttribute( 'alt' ) || '' )
	);
	doc.querySelectorAll( 'p' ).forEach( ( p ) =>
		parts.paragraphs.push( p.textContent || '' )
	);
	return parts;
}

/**
 * Words needed for a full score on content length.
 *
 * @param {number} count Word count.
 * @return {number} Fraction 0..1.
 */
function lengthScore( count ) {
	if ( count >= 2500 ) {
		return 1;
	}
	if ( count >= 2000 ) {
		return 0.8;
	}
	if ( count >= 1500 ) {
		return 0.6;
	}
	if ( count >= 1000 ) {
		return 0.4;
	}
	if ( count >= 600 ) {
		return 0.2;
	}
	return 0;
}

/**
 * Runs the analysis.
 *
 * @param {AnalysisInput} input Input.
 * @return {{score:number, groups:Array, stats:Object}} Result.
 */
export function analyze( input ) {
	const keywords = ( input.keywords || [] )
		.map( ( k ) => String( k ).trim() )
		.filter( Boolean );
	const keyword = keywords[ 0 ] || '';
	const text = stripHtml( input.content );
	const allWords = words( text );
	const wordCount = allWords.length;

	if ( ! keyword ) {
		return {
			score: 0,
			groups: [],
			stats: { wordCount },
			needsKeyword: true,
		};
	}

	const lang = ( input.locale || '' ).slice( 0, 2 ) === 'fa' ? 'fa' : 'en';
	const lists = applyFilters( 'pbseo.analysis.wordlists', {
		power: POWER_WORDS,
		sentiment: SENTIMENT_WORDS,
	} );

	const parts = parse( input.content, input.homeUrl );
	const title = input.title || '';

	const checks = [];
	const add = ( group, id, weight, status, message, earned ) => {
		checks.push( {
			group,
			id,
			weight,
			status,
			message,
			earned:
				earned !== undefined ? earned : status === PASS ? weight : 0,
		} );
	};

	// Basic SEO.
	const inTitle = hasKeyword( title, keyword );
	add(
		'basic',
		'title_keyword',
		8,
		inTitle ? PASS : FAIL,
		inTitle
			? __(
					'The focus keyword is in the SEO title.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Add the focus keyword to the SEO title.',
					'polar-bear-seo-tool'
			  )
	);

	const inDesc = hasKeyword( input.description, keyword );
	add(
		'basic',
		'description_keyword',
		5,
		inDesc ? PASS : FAIL,
		inDesc
			? __(
					'The focus keyword is in the meta description.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Add the focus keyword to the meta description.',
					'polar-bear-seo-tool'
			  )
	);

	const slug = normalize( decodeURIComponent( input.slug || '' ) );
	const slugKw = slugify( keyword );
	const inUrl =
		slug &&
		( slug.includes( slugKw ) ||
			slug.replace( /-/g, ' ' ).includes( normalize( keyword ) ) );
	add(
		'basic',
		'url_keyword',
		5,
		inUrl ? PASS : FAIL,
		inUrl
			? __( 'The focus keyword is in the URL.', 'polar-bear-seo-tool' )
			: __(
					'Use the focus keyword in the URL (slug).',
					'polar-bear-seo-tool'
			  )
	);

	const intro = allWords
		.slice( 0, Math.max( 50, Math.ceil( wordCount * 0.1 ) ) )
		.join( ' ' );
	const inIntro = hasKeyword( intro, keyword );
	add(
		'basic',
		'intro_keyword',
		5,
		inIntro ? PASS : FAIL,
		inIntro
			? __(
					'The focus keyword appears at the start of the content.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Use the focus keyword in the first 10% of the content.',
					'polar-bear-seo-tool'
			  )
	);

	const occurrences = countKeyword( text, keyword );
	add(
		'basic',
		'content_keyword',
		5,
		occurrences > 0 ? PASS : FAIL,
		occurrences > 0
			? __(
					'The focus keyword is used in the content.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Use the focus keyword in the content.',
					'polar-bear-seo-tool'
			  )
	);

	const lenFraction = lengthScore( wordCount );
	add(
		'basic',
		'content_length',
		8,
		lenFraction >= 1 ? PASS : lenFraction > 0 ? WARN : FAIL,
		sprintf(
			/* translators: %d: number of words. */
			_n(
				'The content is %d word long. Aim for 600 words or more; 2,500+ scores best.',
				'The content is %d words long. Aim for 600 words or more; 2,500+ scores best.',
				wordCount,
				'polar-bear-seo-tool'
			),
			wordCount
		),
		Math.round( 8 * lenFraction )
	);

	// Additional.
	const inHeading = parts.headings.some( ( h ) => hasKeyword( h, keyword ) );
	add(
		'additional',
		'subheading_keyword',
		4,
		inHeading ? PASS : FAIL,
		inHeading
			? __(
					'The focus keyword is in a subheading (H2–H6).',
					'polar-bear-seo-tool'
			  )
			: __(
					'Use the focus keyword in at least one subheading.',
					'polar-bear-seo-tool'
			  )
	);

	const inAlt = parts.images.some( ( alt ) => hasKeyword( alt, keyword ) );
	add(
		'additional',
		'image_alt_keyword',
		4,
		inAlt ? PASS : FAIL,
		inAlt
			? __(
					'An image has the focus keyword in its alt text.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Add an image with the focus keyword in its alt text.',
					'polar-bear-seo-tool'
			  )
	);

	const kwWords = words( keyword ).length || 1;
	const density = wordCount ? ( occurrences * kwWords * 100 ) / wordCount : 0;
	let densityStatus = FAIL;
	let densityEarned = 0;
	if ( density >= 0.5 && density <= 2.5 ) {
		densityStatus = PASS;
		densityEarned = 6;
	} else if ( density > 0 && density < 0.5 ) {
		densityStatus = WARN;
		densityEarned = 2;
	}
	add(
		'additional',
		'keyword_density',
		6,
		densityStatus,
		sprintf(
			/* translators: 1: keyword density percent, 2: number of times the keyword was found. */
			__(
				'Keyword density is %1$s%% (found %2$d times). Aim for 0.5%%–2.5%%.',
				'polar-bear-seo-tool'
			),
			density.toFixed( 2 ),
			occurrences
		),
		densityEarned
	);

	const urlLength = ( input.permalink || '' ).length;
	add(
		'additional',
		'url_length',
		2,
		urlLength && urlLength <= 75 ? PASS : WARN,
		sprintf(
			/* translators: %d: number of characters. */
			__(
				'The URL is %d characters long. Keep it under 75.',
				'polar-bear-seo-tool'
			),
			urlLength
		)
	);

	const external = parts.links.filter( ( l ) => ! l.internal );
	add(
		'additional',
		'external_links',
		4,
		external.length ? PASS : FAIL,
		external.length
			? __(
					'The content links to other websites.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Link to at least one relevant external source.',
					'polar-bear-seo-tool'
			  )
	);

	const dofollow = external.some( ( l ) => ! l.nofollow );
	add(
		'additional',
		'dofollow_external',
		2,
		dofollow ? PASS : WARN,
		dofollow
			? __(
					'At least one external link is followed.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Add at least one followed (not nofollow) external link.',
					'polar-bear-seo-tool'
			  )
	);

	const internal = parts.links.filter( ( l ) => l.internal );
	add(
		'additional',
		'internal_links',
		5,
		internal.length ? PASS : FAIL,
		internal.length
			? __(
					'The content links to other pages of this site.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Add internal links to related pages of this site.',
					'polar-bear-seo-tool'
			  )
	);

	// Title readability.
	const titleNorm = normalize( title );
	const pos = titleNorm.indexOf( normalize( keyword ) );
	const nearStart = pos >= 0 && pos <= titleNorm.length / 2;
	add(
		'title',
		'title_keyword_start',
		3,
		nearStart ? PASS : WARN,
		nearStart
			? __(
					'The focus keyword is near the start of the title.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Move the focus keyword closer to the start of the title.',
					'polar-bear-seo-tool'
			  )
	);

	const titleWords = words( title );
	const titleHas = ( list ) =>
		( list || [] ).some(
			( w ) =>
				hasKeyword( titleNorm, w ) ||
				titleWords.includes( normalize( w ) )
		);
	const sentiment =
		SENTIMENT_WORDS[ lang ] &&
		( titleHas( lists.sentiment[ lang ].positive ) ||
			titleHas( lists.sentiment[ lang ].negative ) );
	add(
		'title',
		'title_sentiment',
		2,
		sentiment ? PASS : WARN,
		sentiment
			? __(
					'The title has a positive or negative sentiment word.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Use a positive or negative sentiment word in the title.',
					'polar-bear-seo-tool'
			  )
	);

	const power = titleHas( lists.power[ lang ] );
	add(
		'title',
		'title_power_word',
		2,
		power ? PASS : WARN,
		power
			? __( 'The title has a power word.', 'polar-bear-seo-tool' )
			: __(
					'Add a power word to the title (for example "complete", "proven", "easy").',
					'polar-bear-seo-tool'
			  )
	);

	const number = /\d/.test( normalize( title ) );
	add(
		'title',
		'title_number',
		2,
		number ? PASS : WARN,
		number
			? __( 'The title has a number.', 'polar-bear-seo-tool' )
			: __(
					'Titles with a number tend to get more clicks.',
					'polar-bear-seo-tool'
			  )
	);

	// Content readability.
	add(
		'readability',
		'toc',
		2,
		parts.hasToc ? PASS : WARN,
		parts.hasToc
			? __(
					'The content has a table of contents.',
					'polar-bear-seo-tool'
			  )
			: __(
					'Add a table of contents to long content.',
					'polar-bear-seo-tool'
			  )
	);

	const longParagraphs = parts.paragraphs.filter(
		( p ) => words( p ).length > 120
	).length;
	add(
		'readability',
		'short_paragraphs',
		3,
		longParagraphs ? WARN : PASS,
		longParagraphs
			? sprintf(
					/* translators: %d: number of long paragraphs. */
					_n(
						'%d paragraph is longer than 120 words. Split it up.',
						'%d paragraphs are longer than 120 words. Split them up.',
						longParagraphs,
						'polar-bear-seo-tool'
					),
					longParagraphs
			  )
			: __(
					'Paragraphs are short and easy to read.',
					'polar-bear-seo-tool'
			  )
	);

	const media = parts.images.length > 0 || parts.hasVideo;
	add(
		'readability',
		'media',
		4,
		media ? PASS : FAIL,
		media
			? __( 'The content has images or video.', 'polar-bear-seo-tool' )
			: __( 'Add images or video to the content.', 'polar-bear-seo-tool' )
	);

	// Secondary keywords (information only, not scored).
	keywords.slice( 1 ).forEach( ( kw, index ) => {
		const found = hasKeyword( text, kw ) || hasKeyword( title, kw );
		checks.push( {
			group: 'secondary',
			id: `secondary_${ index }`,
			weight: 0,
			earned: 0,
			status: found ? PASS : WARN,
			message: found
				? sprintf(
						/* translators: %s: keyword. */
						__(
							'"%s" is used in the content.',
							'polar-bear-seo-tool'
						),
						kw
				  )
				: sprintf(
						/* translators: %s: keyword. */
						__(
							'"%s" is not used in the content or title yet.',
							'polar-bear-seo-tool'
						),
						kw
				  ),
		} );
	} );

	const filtered = applyFilters( 'pbseo.analysis.checks', checks, input );
	const total = filtered.reduce( ( sum, c ) => sum + c.weight, 0 );
	const earned = filtered.reduce(
		( sum, c ) => sum + Math.min( c.weight, c.earned ),
		0
	);
	const groupOrder = [
		'basic',
		'additional',
		'title',
		'readability',
		'secondary',
	];

	return {
		score: total ? Math.round( ( earned / total ) * 100 ) : 0,
		groups: groupOrder
			.map( ( id ) => ( {
				id,
				checks: filtered.filter( ( c ) => c.group === id ),
			} ) )
			.filter( ( g ) => g.checks.length ),
		stats: { wordCount, density, occurrences },
	};
}

/**
 * Human label of a check group.
 *
 * @param {string} id Group id.
 * @return {string} Label.
 */
export function groupLabel( id ) {
	switch ( id ) {
		case 'basic':
			return __( 'Basic SEO', 'polar-bear-seo-tool' );
		case 'additional':
			return __( 'Additional', 'polar-bear-seo-tool' );
		case 'title':
			return __( 'Title readability', 'polar-bear-seo-tool' );
		case 'readability':
			return __( 'Content readability', 'polar-bear-seo-tool' );
		case 'secondary':
			return __( 'Secondary keywords', 'polar-bear-seo-tool' );
	}
	return id;
}

/**
 * Color band of a score.
 *
 * @param {number} score Score 0..100.
 * @return {'good'|'ok'|'bad'|'none'} Band.
 */
export function scoreBand( score ) {
	if ( score >= 80 ) {
		return 'good';
	}
	if ( score >= 50 ) {
		return 'ok';
	}
	return score > 0 ? 'bad' : 'none';
}
