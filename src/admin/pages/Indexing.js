/**
 * Instant indexing with IndexNow: settings, manual submission and log.
 */

import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Notice,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';

import { Row, Section } from '../../common/components';

export default function Indexing( { data, settings, set, dirty } ) {
	const s = settings.instant_indexing || {};
	const enabled = !! settings.modules?.instant_indexing;
	const [ status, setStatus ] = useState( null );
	const [ urls, setUrls ] = useState( '' );
	const [ sending, setSending ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const load = useCallback( () => {
		apiFetch( { path: '/pbseo/v1/indexnow' } )
			.then( setStatus )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );
	useEffect( load, [ load, enabled ] );

	const submit = () => {
		const list = urls
			.split( /\s+/ )
			.map( ( u ) => u.trim() )
			.filter( Boolean );
		setSending( true );
		apiFetch( {
			path: '/pbseo/v1/indexnow/submit',
			method: 'POST',
			data: { urls: list },
		} )
			.then( ( entry ) => {
				setNotice( {
					status: entry.ok ? 'success' : 'warning',
					text: `${ entry.status || '' } ${ entry.message }`.trim(),
				} );
				if ( entry.ok ) {
					setUrls( '' );
				}
				load();
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: e.message } ) )
			.finally( () => setSending( false ) );
	};

	const newKey = () => {
		apiFetch( { path: '/pbseo/v1/indexnow/key', method: 'POST' } )
			.then( load )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	};

	const types = ( data.postTypes || [] ).filter(
		( t ) => t.name !== 'attachment'
	);
	const selected = s.post_types || [];

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Instant Indexing', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Tell Bing, Yandex and other IndexNow search engines about new and updated pages right away, instead of waiting for them to crawl.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'Instant Indexing is off, so nothing is sent.',
						'polar-bear-seo-tool'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () =>
							set( 'modules.instant_indexing', true )
						}
					>
						{ __(
							'Turn it on (then save)',
							'polar-bear-seo-tool'
						) }
					</Button>
				</Notice>
			) }
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }

			<Section
				title={ __( 'Settings', 'polar-bear-seo-tool' ) }
				description={ __(
					'When this module is on, the address of each submitted page is sent to api.indexnow.org, which shares it with the participating search engines. Google does not use IndexNow; it finds pages through your sitemap.',
					'polar-bear-seo-tool'
				) }
			>
				<Row
					label={ __(
						'Submit automatically',
						'polar-bear-seo-tool'
					) }
					help={ __(
						'When a post is published or updated. Posts set to noindex are never sent.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Send on publish and update',
							'polar-bear-seo-tool'
						) }
						checked={ !! s.auto_submit }
						onChange={ ( v ) =>
							set( 'instant_indexing.auto_submit', v )
						}
					/>
				</Row>
				<Row label={ __( 'Content types', 'polar-bear-seo-tool' ) }>
					<div className="pbseo-checkgrid">
						{ types.map( ( t ) => (
							<CheckboxControl
								key={ t.name }
								__nextHasNoMarginBottom
								label={ t.label }
								checked={ selected.includes( t.name ) }
								onChange={ ( v ) =>
									set(
										'instant_indexing.post_types',
										v
											? [ ...selected, t.name ]
											: selected.filter(
													( n ) => n !== t.name
											  )
									)
								}
							/>
						) ) }
					</div>
				</Row>
				<Row
					label={ __( 'API key', 'polar-bear-seo-tool' ) }
					help={ __(
						'Search engines read this key from your site to confirm the submissions come from you. Create a new one if it leaked.',
						'polar-bear-seo-tool'
					) }
				>
					{ status?.key ? (
						<div className="pbseo-keybox">
							<code>{ status.key }</code>
							{ status.keyUrl && (
								<ExternalLink href={ status.keyUrl }>
									{ __(
										'Check key file',
										'polar-bear-seo-tool'
									) }
								</ExternalLink>
							) }
							<Button
								variant="secondary"
								size="small"
								onClick={ newKey }
							>
								{ __( 'New key', 'polar-bear-seo-tool' ) }
							</Button>
						</div>
					) : (
						<p className="pbseo-muted">
							{ __(
								'A key is created when the module is turned on.',
								'polar-bear-seo-tool'
							) }
						</p>
					) }
				</Row>
			</Section>

			<Section
				title={ __( 'Submit URLs', 'polar-bear-seo-tool' ) }
				description={ __(
					'One URL per line. Only addresses on this site are sent.',
					'polar-bear-seo-tool'
				) }
			>
				<div className="pbseo-section-body">
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'URLs', 'polar-bear-seo-tool' ) }
						hideLabelFromVision
						rows={ 5 }
						placeholder={ data.homeUrl + 'sample-post/' }
						value={ urls }
						onChange={ setUrls }
					/>
					<Button
						variant="primary"
						onClick={ submit }
						isBusy={ sending }
						disabled={
							sending || ! enabled || dirty || ! urls.trim()
						}
					>
						{ __( 'Submit', 'polar-bear-seo-tool' ) }
					</Button>
				</div>
			</Section>

			<Section
				title={ __( 'Recent submissions', 'polar-bear-seo-tool' ) }
			>
				{ ! status?.log?.length ? (
					<p className="pbseo-empty">
						{ __( 'Nothing sent yet.', 'polar-bear-seo-tool' ) }
					</p>
				) : (
					<div className="pbseo-table-wrap">
						<table className="pbseo-table">
							<thead>
								<tr>
									<th>
										{ __( 'Time', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __( 'URLs', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __(
											'Result',
											'polar-bear-seo-tool'
										) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ status.log.map( ( entry, i ) => (
									<tr key={ i }>
										<td className="pbseo-table__date">
											{ new Date(
												entry.time
											).toLocaleString() }
											<br />
											<span className="pbseo-muted">
												{ entry.source }
											</span>
										</td>
										<td>
											{ entry.urls.map( ( u ) => (
												<div
													key={ u }
													className="pbseo-break"
												>
													<code>{ u }</code>
												</div>
											) ) }
											{ entry.count >
												entry.urls.length && (
												<span className="pbseo-muted">
													{ sprintf(
														/* translators: %d: number of more URLs. */
														_n(
															'and %d more',
															'and %d more',
															entry.count -
																entry.urls
																	.length,
															'polar-bear-seo-tool'
														),
														entry.count -
															entry.urls.length
													) }
												</span>
											) }
										</td>
										<td>
											<span
												className={ `pbseo-badge ${
													entry.ok
														? 'is-good'
														: 'is-bad'
												}` }
											>
												{ entry.status || '—' }
											</span>{ ' ' }
											{ entry.message }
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
