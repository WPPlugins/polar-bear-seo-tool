/**
 * Collects everything the editor panel needs: post data, SEO meta, resolved
 * title/description and the content analysis (debounced).
 */

import { useDispatch, useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { store as coreStore } from '@wordpress/core-data';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';

import { analyze } from '../analysis';
import { useBuilderContent } from '../common/builder';
import { stripHtml } from '../common/text';
import { makeContext, replaceVariables } from '../common/variables';

import { config } from './config';

export { config };

const META = '_pbseo_';

/**
 * Truncates plain text at a word boundary like the PHP excerpt.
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

export default function useSeo() {
	const post = useSelect( ( select ) => {
		const editor = select( editorStore );
		const core = select( coreStore );
		const categoryIds = editor.getEditedPostAttribute( 'categories' ) || [];
		const tagIds = editor.getEditedPostAttribute( 'tags' ) || [];
		const authorId = editor.getEditedPostAttribute( 'author' );
		const mediaId = editor.getEditedPostAttribute( 'featured_media' );
		const termQuery = ( ids ) =>
			ids.length
				? { include: ids, per_page: 100, context: 'view' }
				: null;
		return {
			id: editor.getCurrentPostId(),
			title: editor.getEditedPostAttribute( 'title' ) || '',
			content: editor.getEditedPostContent() || '',
			excerpt: editor.getEditedPostAttribute( 'excerpt' ) || '',
			slug: editor.getEditedPostSlug() || '',
			permalink: editor.getPermalink() || '',
			date: editor.getEditedPostAttribute( 'date' ),
			modified: editor.getEditedPostAttribute( 'modified' ),
			meta: editor.getEditedPostAttribute( 'meta' ) || {},
			categoryIds,
			categories: termQuery( categoryIds )
				? core.getEntityRecords(
						'taxonomy',
						'category',
						termQuery( categoryIds )
				  ) || []
				: [],
			tags: termQuery( tagIds )
				? core.getEntityRecords(
						'taxonomy',
						'post_tag',
						termQuery( tagIds )
				  ) || []
				: [],
			author: authorId ? core.getUser( authorId ) : null,
			featured: mediaId ? core.getMedia( mediaId ) : null,
		};
	}, [] );

	const { editPost } = useDispatch( editorStore );

	// Page builders: analyse the rendered page, refreshed after each save.
	const justSaved = useSelect( ( select ) => {
		const editor = select( editorStore );
		return (
			! editor.isSavingPost() &&
			! editor.isAutosavingPost() &&
			editor.didPostSaveRequestSucceed()
		);
	}, [] );
	const built = useBuilderContent( post.id, config.builder, justSaved );
	const content = built.content !== null ? built.content : post.content;

	const meta = useCallback(
		( field ) => post.meta[ META + field ],
		[ post.meta ]
	);
	const setMeta = useCallback(
		( field, value ) => editPost( { meta: { [ META + field ]: value } } ),
		[ editPost ]
	);

	const rawKeywords = post.meta[ META + 'focus_keywords' ];
	// Stable reference so the analysis does not re-run on every render.
	const keywords = useMemo( () => rawKeywords || [], [ rawKeywords ] );

	const ctx = useMemo( () => {
		const plain = stripHtml( content );
		const primary =
			post.categories.find( ( c ) => c.id === meta( 'primary_term' ) ) ||
			post.categories[ 0 ];
		const locale = ( config.locale || 'en_US' ).replace( '_', '-' );
		const fmt = ( d ) =>
			d ? new Date( d ).toLocaleDateString( locale ) : '';
		return makeContext( config, {
			title: post.title,
			excerpt: truncate( post.excerpt || plain, 156 ),
			excerpt_only: post.excerpt ? truncate( post.excerpt, 156 ) : '',
			category: primary?.name || '',
			categories: post.categories.map( ( c ) => c.name ).join( ', ' ),
			tag: post.tags[ 0 ]?.name || '',
			tags: post.tags.map( ( t ) => t.name ).join( ', ' ),
			date: fmt( post.date ),
			modified: fmt( post.modified ),
			name: post.author?.name || '',
			focuskw: keywords[ 0 ] || '',
			pt_single: config.singular,
			pt_plural: config.plural,
			id: String( post.id || '' ),
			parent_title: '',
		} );
	}, [ post, content, keywords, meta ] );

	const resolvedTitle = replaceVariables(
		meta( 'title' ) || config.titleTemplate,
		ctx
	);
	const resolvedDescription = replaceVariables(
		meta( 'description' ) || config.descTemplate,
		ctx
	);

	// Analysis runs 600 ms after the last change.
	const input = useMemo(
		() => ( {
			title: resolvedTitle,
			description: resolvedDescription,
			slug: post.slug,
			permalink: post.permalink,
			content,
			keywords,
			homeUrl: config.homeUrl,
			locale: config.locale,
		} ),
		[
			resolvedTitle,
			resolvedDescription,
			post.slug,
			post.permalink,
			content,
			keywords,
		]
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
		image: meta( 'og_image' ) || post.featured?.source_url || '',
	};
}
