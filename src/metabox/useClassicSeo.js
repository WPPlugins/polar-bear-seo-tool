/**
 * Same shape as the block editor's useSeo(), for the classic editor and the
 * term edit screen: document data is read from the form fields, and changed
 * SEO fields are written as JSON into a hidden input saved with the form.
 */

import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { useBuilderContent } from '../common/builder';

import { analyze } from '../analysis';
import { config } from '../editor/config';
import { stripHtml } from '../common/text';
import { makeContext, replaceVariables } from '../common/variables';

const isTerm = config.objectType === 'term';

/**
 * Value of a form field.
 *
 * @param {string} selector CSS selector.
 * @return {string} Value.
 */
function field( selector ) {
	const el = document.querySelector( selector );
	return el ? el.value || '' : '';
}

/**
 * Content of a textarea that may be replaced by TinyMCE.
 *
 * @param {string} id Textarea ID.
 * @return {string} HTML.
 */
function editorContent( id ) {
	const mce = window.tinymce?.get( id );
	if ( mce && ! mce.isHidden() ) {
		return mce.getContent();
	}
	return field( '#' + id );
}

/**
 * Snapshot of the document being edited.
 *
 * @return {Object} Document data.
 */
function readDocument() {
	if ( isTerm ) {
		return {
			title: field( '#name' ),
			content: editorContent( 'description' ),
			excerpt: '',
			slug: field( '#slug' ),
			categories: [],
		};
	}
	const checked = document.querySelectorAll(
		'#categorychecklist input:checked'
	);
	const categories = checked.length
		? Array.from( checked ).map( ( input ) => ( {
				id: parseInt( input.value, 10 ),
				name: input.parentElement?.textContent.trim() || '',
		  } ) )
		: config.categories || [];
	const slugEl = document.querySelector( '#editable-post-name-full' );
	return {
		title: field( '#title' ),
		content: editorContent( 'content' ),
		excerpt: field( '#excerpt' ),
		slug: field( '#post_name' ) || slugEl?.textContent || '',
		categories,
	};
}

/**
 * Truncates plain text at a word boundary.
 *
 * @param {string} text  Text.
 * @param {number} limit Characters.
 * @return {string} Text.
 */
function truncate( text, limit ) {
	if ( text.length <= limit ) {
		return text;
	}
	const cut = text.slice( 0, limit + 1 );
	const space = cut.lastIndexOf( ' ' );
	return (
		( space > limit * 0.6
			? cut.slice( 0, space )
			: cut.slice( 0, limit )
		).replace( /[\s.,;:،؛-]+$/u, '' ) + '…'
	);
}

export default function useClassicSeo() {
	const initial = useMemo( () => config.values || {}, [] );
	const [ values, setValues ] = useState( initial );
	const [ doc, setDoc ] = useState( readDocument );

	// The form has no change events for TinyMCE etc., so poll lightly.
	useEffect( () => {
		const timer = setInterval( () => {
			const next = readDocument();
			setDoc( ( prev ) =>
				JSON.stringify( prev ) === JSON.stringify( next ) ? prev : next
			);
		}, 1000 );
		return () => clearInterval( timer );
	}, [] );

	// Only changed fields are submitted.
	useEffect( () => {
		const input = document.getElementById( 'pbseo-fields' );
		if ( ! input ) {
			return;
		}
		const changed = {};
		Object.keys( values ).forEach( ( key ) => {
			if (
				JSON.stringify( values[ key ] ) !==
				JSON.stringify( initial[ key ] )
			) {
				changed[ key ] = values[ key ];
			}
		} );
		input.value = Object.keys( changed ).length
			? JSON.stringify( changed )
			: '';
	}, [ values, initial ] );

	const meta = useCallback( ( name ) => values[ name ], [ values ] );
	const setMeta = useCallback(
		( name, value ) =>
			setValues( ( prev ) => ( { ...prev, [ name ]: value } ) ),
		[]
	);

	const rawKeywords = values.focus_keywords;
	const keywords = useMemo( () => rawKeywords || [], [ rawKeywords ] );

	const built = useBuilderContent(
		'post' === config.objectType ? config.objectId : 0,
		config.builder
	);
	const content = built.content !== null ? built.content : doc.content;

	const post = useMemo(
		() => ( {
			id: config.objectId,
			title: doc.title,
			content: doc.content,
			excerpt: doc.excerpt,
			slug: doc.slug,
			permalink: config.permalink || '',
			meta: values,
			categoryIds: doc.categories.map( ( c ) => c.id ),
			categories: doc.categories,
			tags: [],
			author: null,
			featured: null,
		} ),
		[ doc, values ]
	);

	const ctx = useMemo( () => {
		const plain = stripHtml( content );
		const primary =
			doc.categories.find( ( c ) => c.id === values.primary_term ) ||
			doc.categories[ 0 ];
		return makeContext( config, {
			title: doc.title,
			term: doc.title,
			term_description: truncate( plain, 156 ),
			excerpt: truncate( doc.excerpt || plain, 156 ),
			excerpt_only: doc.excerpt ? truncate( doc.excerpt, 156 ) : '',
			category: primary?.name || '',
			categories: doc.categories.map( ( c ) => c.name ).join( ', ' ),
			focuskw: keywords[ 0 ] || '',
			pt_single: config.singular,
			pt_plural: config.plural,
			id: String( config.objectId || '' ),
		} );
	}, [ doc, content, values.primary_term, keywords ] );

	const resolvedTitle = replaceVariables(
		values.title || config.titleTemplate,
		ctx
	);
	const resolvedDescription = replaceVariables(
		values.description || config.descTemplate,
		ctx
	);

	const input = useMemo(
		() => ( {
			title: resolvedTitle,
			description: resolvedDescription,
			slug: doc.slug,
			permalink: config.permalink || '',
			content,
			keywords,
			homeUrl: config.homeUrl,
			locale: config.locale,
		} ),
		[ resolvedTitle, resolvedDescription, doc.slug, content, keywords ]
	);
	const [ analysis, setAnalysis ] = useState( () => analyze( input ) );
	useEffect( () => {
		const timer = setTimeout( () => setAnalysis( analyze( input ) ), 600 );
		return () => clearTimeout( timer );
	}, [ input ] );

	return {
		post,
		meta,
		setMeta,
		ctx,
		keywords,
		resolvedTitle,
		resolvedDescription,
		analysis,
		builder: { name: config.builder || '', ...built },
		image: values.og_image || '',
	};
}
