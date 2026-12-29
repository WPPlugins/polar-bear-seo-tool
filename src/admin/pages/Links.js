/**
 * Link counter: index progress and orphan pages (no internal link points to them).
 */

import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';

import { Section } from '../../common/components';

export default function Links( { settings, set } ) {
	const enabled = !! settings.modules?.link_counter;
	const [ status, setStatus ] = useState( null );
	const [ running, setRunning ] = useState( false );
	const [ error, setError ] = useState( null );

	const load = useCallback( () => {
		apiFetch( { path: '/pbseo/v1/links' } )
			.then( setStatus )
			.catch( ( e ) => setError( e.message ) );
	}, [] );
	useEffect( load, [ load ] );

	const run = async ( reset ) => {
		setRunning( true );
		setError( null );
		try {
			let first = true;
			let res;
			do {
				res = await apiFetch( {
					path: '/pbseo/v1/links/index',
					method: 'POST',
					data: { reset: reset && first },
				} );
				first = false;
				setStatus( ( s ) => ( { ...s, remaining: res.remaining } ) );
			} while ( res.remaining > 0 && res.done > 0 );
			load();
		} catch ( e ) {
			setError( e.message );
		}
		setRunning( false );
	};

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Links', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Counts the internal and external links in every post and how many internal links point to it. The counts show in a Links column in your post lists.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The link counter is off, so new posts are not read.',
						'polar-bear-seo-tool'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => set( 'modules.link_counter', true ) }
					>
						{ __(
							'Turn it on (then save)',
							'polar-bear-seo-tool'
						) }
					</Button>
				</Notice>
			) }
			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }

			<Section
				title={ __( 'Link index', 'polar-bear-seo-tool' ) }
				description={ __(
					'Posts are read again each time they are saved. Run this once for posts written before the plugin was installed.',
					'polar-bear-seo-tool'
				) }
			>
				<div className="pbseo-section-body">
					{ ! status && <Spinner /> }
					{ status && (
						<p>
							{ status.remaining > 0
								? sprintf(
										/* translators: %d: number of posts. */
										_n(
											'%d published post has not been read yet.',
											'%d published posts have not been read yet.',
											status.remaining,
											'polar-bear-seo-tool'
										),
										status.remaining
								  )
								: __(
										'All published posts are indexed.',
										'polar-bear-seo-tool'
								  ) }
						</p>
					) }
					<div className="pbseo-button-row">
						<Button
							variant="primary"
							isBusy={ running }
							disabled={ running || ! status?.remaining }
							onClick={ () => run( false ) }
						>
							{ __( 'Index posts', 'polar-bear-seo-tool' ) }
						</Button>
						<Button
							variant="secondary"
							disabled={ running }
							onClick={ () => run( true ) }
						>
							{ __( 'Rebuild all', 'polar-bear-seo-tool' ) }
						</Button>
					</div>
				</div>
			</Section>

			<Section
				title={ __( 'Orphan pages', 'polar-bear-seo-tool' ) }
				description={ __(
					'Published content that no other post links to. Search engines and visitors find these pages harder; link to them from related posts.',
					'polar-bear-seo-tool'
				) }
			>
				{ status && ! status.orphans.length && (
					<p className="pbseo-empty">
						{ __(
							'No orphan pages. Every published post has at least one internal link pointing to it.',
							'polar-bear-seo-tool'
						) }
					</p>
				) }
				{ !! status?.orphans?.length && (
					<div className="pbseo-table-wrap">
						<table className="pbseo-table">
							<thead>
								<tr>
									<th>
										{ __( 'Title', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __( 'Type', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __(
											'Internal / external links out',
											'polar-bear-seo-tool'
										) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ status.orphans.map( ( p ) => (
									<tr key={ p.id }>
										<td>
											<a href={ p.edit }>
												{ p.title ||
													__(
														'(no title)',
														'polar-bear-seo-tool'
													) }
											</a>
											<br />
											<a
												className="pbseo-muted pbseo-break"
												href={ p.url }
												target="_blank"
												rel="noreferrer"
											>
												{ p.url }
											</a>
										</td>
										<td>{ p.type }</td>
										<td>
											{ p.internal } / { p.external }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</div>
				) }
			</Section>
		</>
	);
}
