/**
 * Text helpers shared by the analysis engine and the UI.
 * Persian/Arabic aware: Arabic forms of ی and ک are unified, diacritics and
 * tatweel removed, ZWNJ treated like a space so "بهینه‌سازی" matches "بهینه سازی".
 */

const ARABIC_TO_PERSIAN = {
	ي: 'ی', // ي -> ی
	ى: 'ی', // ى -> ی
	ك: 'ک', // ك -> ک
	ة: 'ه', // ة -> ه
	أ: 'ا', // أ -> ا
	إ: 'ا', // إ -> ا
	آ: 'ا', // آ -> ا
};

const DIGITS = {
	'۰': '0',
	'۱': '1',
	'۲': '2',
	'۳': '3',
	'۴': '4',
	'۵': '5',
	'۶': '6',
	'۷': '7',
	'۸': '8',
	'۹': '9',
	'٠': '0',
	'١': '1',
	'٢': '2',
	'٣': '3',
	'٤': '4',
	'٥': '5',
	'٦': '6',
	'٧': '7',
	'٨': '8',
	'٩': '9',
};

/**
 * Normalizes text for matching.
 *
 * @param {string} text Text.
 * @return {string} Normalized text.
 */
export function normalize( text ) {
	return String( text || '' )
		.toLowerCase()
		.replace(
			/[\u064A\u0649\u0643\u0629\u0623\u0625\u0622]/g,
			( c ) => ARABIC_TO_PERSIAN[ c ]
		)
		.replace( /[\u06F0-\u06F9\u0660-\u0669]/g, ( d ) => DIGITS[ d ] )
		.replace( /[\u064B-\u065F\u0670\u0640]/g, '' )
		.replace( /[\u200C\u200D\u00A0\s]+/g, ' ' )
		.trim();
}

/**
 * Removes HTML tags and decodes entities.
 *
 * @param {string} html HTML.
 * @return {string} Plain text.
 */
export function stripHtml( html ) {
	const source = String( html || '' )
		.replace( /<!--[\s\S]*?-->/g, ' ' )
		.replace( /<(script|style)[\s\S]*?<\/\1>/gi, ' ' )
		.replace( /<\/(p|div|h[1-6]|li|blockquote|tr|br)>/gi, '$& ' );
	if ( typeof window !== 'undefined' && window.DOMParser ) {
		const doc = new window.DOMParser().parseFromString(
			source,
			'text/html'
		);
		return ( doc.body.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}
	return source
		.replace( /<[^>]+>/g, ' ' )
		.replace( /\s+/g, ' ' )
		.trim();
}

/**
 * Splits text into words (Unicode letters/numbers).
 *
 * @param {string} text Plain text.
 * @return {string[]} Words.
 */
export function words( text ) {
	return (
		normalize( text ).match( /[\p{L}\p{N}\p{M}]+(?:['’][\p{L}]+)*/gu ) || []
	);
}

/**
 * Escapes a string for use in a RegExp.
 *
 * @param {string} text Text.
 * @return {string} Escaped text.
 */
export function escapeRegExp( text ) {
	return text.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' );
}

/**
 * Persian suffixes that may follow a keyword word, after a space (ZWNJ is a
 * space after normalize) or attached: plural, ezafe, comparatives, possessives.
 */
const FA_SUFFIXES = [
	'هایی',
	'های',
	'ها',
	'ترین',
	'تر',
	'ای',
	'ات',
	'ان',
	'یی',
	'ی',
	'شان',
	'تان',
	'مان',
	'اش',
	'ام',
	'ش',
	'م',
	'ت',
];

/**
 * Regular expression source for one keyword word with its inflections.
 *
 * @param {string} word Normalized word.
 * @return {string} Pattern.
 */
function wordPattern( word ) {
	const escaped = escapeRegExp( word );
	if ( /[\u0600-\u06FF]/.test( word ) ) {
		return escaped + '(?: ?(?:' + FA_SUFFIXES.join( '|' ) + '))?';
	}
	if ( /^[a-z]+$/.test( word ) ) {
		return escaped + "(?:s|es|'s|’s)?";
	}
	return escaped;
}

/**
 * Builds the matcher for a keyword: whole words, inflections allowed, and for
 * Persian the words may be written apart, with a half-space or together.
 *
 * @param {string} keyword Keyword.
 * @return {RegExp|null} Pattern.
 */
function keywordPattern( keyword ) {
	const parts = normalize( keyword )
		.split( /[\s-]+/ )
		.filter( Boolean );
	if ( ! parts.length ) {
		return null;
	}
	let source = '';
	parts.forEach( ( part, i ) => {
		if ( i > 0 ) {
			const persian =
				/[\u0600-\u06FF]$/.test( parts[ i - 1 ] ) &&
				/^[\u0600-\u06FF]/.test( part );
			source += persian ? '[\\s-]?' : '[\\s-]+';
		}
		source += wordPattern( part );
	} );
	return new RegExp(
		'(^|[^\\p{L}\\p{N}])' + source + '(?=$|[^\\p{L}\\p{N}])',
		'gu'
	);
}

/**
 * Counts occurrences of a keyword in text. Persian and Arabic letter forms,
 * half-spaces, plurals and common suffixes count as the same keyword
 * ("کتاب‌های آموزشی" matches "کتاب آموزشی"; "plugins" matches "plugin").
 *
 * @param {string} text    Text.
 * @param {string} keyword Keyword.
 * @return {number} Count.
 */
export function countKeyword( text, keyword ) {
	const pattern = keywordPattern( keyword );
	if ( ! pattern ) {
		return 0;
	}
	return ( normalize( text ).match( pattern ) || [] ).length;
}

/**
 * Whether text contains the keyword as a phrase.
 *
 * @param {string} text    Text.
 * @param {string} keyword Keyword.
 * @return {boolean} Contains.
 */
export function hasKeyword( text, keyword ) {
	return countKeyword( text, keyword ) > 0;
}

/**
 * Converts a keyword to its URL slug form for URL checks.
 *
 * @param {string} keyword Keyword.
 * @return {string} Slug form.
 */
export function slugify( keyword ) {
	return normalize( keyword )
		.replace( /[^\p{L}\p{N}]+/gu, '-' )
		.replace( /^-+|-+$/g, '' );
}

let canvas;

/**
 * Pixel width of text in a font (for SERP truncation estimates).
 *
 * @param {string} text Text.
 * @param {string} font CSS font.
 * @return {number} Width in px.
 */
export function textWidth( text, font ) {
	if ( typeof document === 'undefined' ) {
		return String( text ).length * 8;
	}
	canvas = canvas || document.createElement( 'canvas' );
	const ctx = canvas.getContext( '2d' );
	ctx.font = font;
	return ctx.measureText( String( text ) ).width;
}

/**
 * Truncates text to fit a pixel width, adding an ellipsis.
 *
 * @param {string} text Text.
 * @param {number} max  Max width in px.
 * @param {string} font CSS font.
 * @return {string} Text that fits.
 */
export function fitWidth( text, max, font ) {
	if ( textWidth( text, font ) <= max ) {
		return text;
	}
	let low = 0;
	let high = text.length;
	while ( low < high ) {
		const mid = Math.ceil( ( low + high ) / 2 );
		if ( textWidth( text.slice( 0, mid ) + ' …', font ) <= max ) {
			low = mid;
		} else {
			high = mid - 1;
		}
	}
	return text.slice( 0, low ).replace( /[\s\p{P}]+$/u, '' ) + ' …';
}
