/**
 * Content of posts made with a page builder (Elementor, Bricks, Divi…): the
 * analysis reads the rendered page from the server instead of post_content.
 */

import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';

/**
 * Builder names shown to the user.
 */
export const BUILDER_NAMES = {
	elementor: 'Elementor',
	bricks: 'Bricks',
	divi: 'Divi',
	beaver: 'Beaver Builder',
	oxygen: 'Oxygen',
	thrive: 'Thrive Architect',
	brizy: 'Brizy',
	wpbakery: 'WPBakery',
};

/**
 * Rendered builder content of a post.
 *
 * @param {number}  postId  Post ID.
 * @param {string}  builder Builder slug, '' when none.
 * @param {boolean} saved   Changes to true each time the post finishes saving.
 * @return {{content: (string|null), loading: boolean, refresh: Function}} State; content is null until loaded or when there is no builder.
 */
export function useBuilderContent( postId, builder, saved = false ) {
	const [ content, setContent ] = useState( null );
	const [ loading, setLoading ] = useState( false );
	const request = useRef( 0 );

	const refresh = useCallback( () => {
		if ( ! builder || ! postId ) {
			return;
		}
		const id = ++request.current;
		setLoading( true );
		apiFetch( { path: `/pbseo/v1/render/${ postId }` } )
			.then( ( res ) => {
				if ( id === request.current ) {
					setContent( res?.content || '' );
				}
			} )
			.catch( () => {} )
			.finally( () => {
				if ( id === request.current ) {
					setLoading( false );
				}
			} );
	}, [ postId, builder ] );

	useEffect( () => {
		refresh();
	}, [ refresh ] );

	useEffect( () => {
		if ( saved ) {
			refresh();
		}
	}, [ saved, refresh ] );

	return { content: builder ? content : null, loading, refresh };
}
