/**
 * 404 monitor: URLs that were not found, with one-click redirects.
 */

import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';

import { Row, Section } from '../../common/components';
import { RedirectEditor } from './Redirects';

const PER_PAGE = 25;

/**
 * Short local date and time.
 *
 * @param {string} iso ISO date.
 * @return {string} Date.
 */
function when( iso ) {
	const date = new Date( iso );
	return Number.isNaN( date.getTime() )
		? ''
		: date.toLocaleString( undefined, {
				dateStyle: 'medium',
				timeStyle: 'short',
		  } );
}

/**
 * Host of a URL, for a compact referrer column.
 *
 * @param {string} url URL.
 * @return {string} Host.
 */
function host( url ) {
	try {
		return new URL( url ).host;
	} catch ( e ) {
		return url;
	}
}

export default function Monitor404( { settings, set } ) {
	const m = settings.monitor_404 || {};
	const enabled = !! settings.modules?.monitor_404;
	const [ query, setQuery ] = useState( {
		search: '',
		orderby: 'last_accessed',
		page: 1,
	} );
	const [ searchText, setSearchText ] = useState( '' );
	const [ result, setResult ] = useState( null );
	const [ selected, setSelected ] = useState( [] );
	const [ redirecting, setRedirecting ] = useState( null );
	const [ notice, setNotice ] = useState( null );

	const load = useCallback( () => {
		apiFetch( {
			path: addQueryArgs( '/pbseo/v1/404', {
				...query,
				per_page: PER_PAGE,
			} ),
		} )
			.then( ( data ) => {
				setResult( data );
				setSelected( [] );
			} )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [ query ] );

	useEffect( load, [ load ] );

	const remove = ( ids ) => {
		apiFetch( {
			path: '/pbseo/v1/404/bulk',
			method: 'POST',
			data: { ids },
		} )
			.then( load )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	};

	const clearAll = () => {
		if (
			// eslint-disable-next-line no-alert
			! window.confirm(
				__(
					'Delete every entry in the 404 log? This cannot be undone.',
					'polar-bear-seo-tool'
				)
			)
		) {
			return;
		}
		apiFetch( { path: '/pbseo/v1/404/clear', method: 'POST' } )
			.then( load )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	};

	const items = result?.items || [];
	const allSelected =
		items.length > 0 && items.every( ( i ) => selected.includes( i.id ) );

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( '404 Monitor', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Addresses visitors and search engines asked for that do not exist. Redirect the ones that matter to the right page.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The 404 monitor is off, so nothing new is recorded.',
						'polar-bear-seo-tool'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => set( 'modules.monitor_404', true ) }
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
				title={ __( 'Not found', 'polar-bear-seo-tool' ) }
				description={
					result
						? sprintf(
								/* translators: %d: number of URLs. */
								_n(
									'%d URL',
									'%d URLs',
									result.total,
									'polar-bear-seo-tool'
								),
								result.total
						  )
						: undefined
				}
				actions={
					result?.total > 0 && (
						<Button
							variant="secondary"
							isDestructive
							onClick={ clearAll }
						>
							{ __( 'Clear log', 'polar-bear-seo-tool' ) }
						</Button>
					)
				}
			>
				<div className="pbseo-toolbar">
					<form
						className="pbseo-toolbar__search"
						onSubmit={ ( event ) => {
							event.preventDefault();
							setQuery( {
								...query,
								search: searchText,
								page: 1,
							} );
						} }
					>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							type="search"
							label={ __( 'Search URLs', 'polar-bear-seo-tool' ) }
							hideLabelFromVision
							placeholder={ __(
								'Search URLs…',
								'polar-bear-seo-tool'
							) }
							value={ searchText }
							onChange={ setSearchText }
						/>
					</form>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Sort', 'polar-bear-seo-tool' ) }
						hideLabelFromVision
						value={ query.orderby }
						options={ [
							{
								value: 'last_accessed',
								label: __(
									'Most recent',
									'polar-bear-seo-tool'
								),
							},
							{
								value: 'hits',
								label: __( 'Most hits', 'polar-bear-seo-tool' ),
							},
							{
								value: 'created',
								label: __(
									'First seen',
									'polar-bear-seo-tool'
								),
							},
						] }
						onChange={ ( v ) =>
							setQuery( { ...query, orderby: v, page: 1 } )
						}
					/>
					{ selected.length > 0 && (
						<Button
							variant="secondary"
							isDestructive
							onClick={ () => remove( selected ) }
						>
							{ sprintf(
								/* translators: %d: number of selected entries. */
								__( 'Delete %d', 'polar-bear-seo-tool' ),
								selected.length
							) }
						</Button>
					) }
				</div>

				{ ! result && (
					<div className="pbseo-loading">
						<Spinner />
					</div>
				) }
				{ result && items.length === 0 && (
					<p className="pbseo-empty">
						{ query.search
							? __( 'No URLs match.', 'polar-bear-seo-tool' )
							: __(
									'No 404 errors recorded. 🎉',
									'polar-bear-seo-tool'
							  ) }
					</p>
				) }
				{ items.length > 0 && (
					<div className="pbseo-table-wrap">
						<table className="pbseo-table pbseo-table--404">
							<thead>
								<tr>
									<th className="pbseo-table__check">
										<CheckboxControl
											__nextHasNoMarginBottom
											aria-label={ __(
												'Select all',
												'polar-bear-seo-tool'
											) }
											checked={ allSelected }
											onChange={ ( v ) =>
												setSelected(
													v
														? items.map(
																( i ) => i.id
														  )
														: []
												)
											}
										/>
									</th>
									<th>
										{ __( 'URL', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __( 'Hits', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __(
											'Last seen',
											'polar-bear-seo-tool'
										) }
									</th>
									<th>
										{ __(
											'Referrer',
											'polar-bear-seo-tool'
										) }
									</th>
									<th>
										<span className="screen-reader-text">
											{ __(
												'Actions',
												'polar-bear-seo-tool'
											) }
										</span>
									</th>
								</tr>
							</thead>
							<tbody>
								{ items.map( ( item ) => (
									<tr key={ item.id }>
										<td className="pbseo-table__check">
											<CheckboxControl
												__nextHasNoMarginBottom
												aria-label={ __(
													'Select',
													'polar-bear-seo-tool'
												) }
												checked={ selected.includes(
													item.id
												) }
												onChange={ ( v ) =>
													setSelected(
														v
															? [
																	...selected,
																	item.id,
															  ]
															: selected.filter(
																	( id ) =>
																		id !==
																		item.id
															  )
													)
												}
											/>
										</td>
										<td>
											<a
												href={ item.url }
												target="_blank"
												rel="noreferrer"
											>
												<code>{ item.uri }</code>
											</a>
										</td>
										<td className="pbseo-table__num">
											{ item.hits }
										</td>
										<td className="pbseo-table__date">
											{ when( item.last_accessed ) }
										</td>
										<td className="pbseo-table__ref">
											{ item.referer ? (
												<a
													href={ item.referer }
													target="_blank"
													rel="noreferrer"
													title={ item.referer }
												>
													{ host( item.referer ) }
												</a>
											) : (
												<span className="pbseo-muted">
													—
												</span>
											) }
										</td>
										<td className="pbseo-table__actions">
											<Button
												size="small"
												variant="secondary"
												onClick={ () =>
													setRedirecting( {
														sources: [
															{
																pattern:
																	item.uri,
																comparison:
																	'exact',
															},
														],
														url_to: '',
														header_code:
															settings
																.redirections
																?.default_type ||
															301,
														status: 'active',
													} )
												}
											>
												{ __(
													'Redirect',
													'polar-bear-seo-tool'
												) }
											</Button>
											<Button
												size="small"
												variant="tertiary"
												isDestructive
												onClick={ () =>
													remove( [ item.id ] )
												}
											>
												{ __(
													'Delete',
													'polar-bear-seo-tool'
												) }
											</Button>
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</div>
				) }
				{ result && result.pages > 1 && (
					<div className="pbseo-pager">
						<Button
							variant="secondary"
							size="small"
							disabled={ query.page <= 1 }
							onClick={ () =>
								setQuery( { ...query, page: query.page - 1 } )
							}
						>
							{ __( 'Previous', 'polar-bear-seo-tool' ) }
						</Button>
						<span>
							{ sprintf(
								/* translators: 1: current page, 2: total pages. */
								__(
									'Page %1$d of %2$d',
									'polar-bear-seo-tool'
								),
								query.page,
								result.pages
							) }
						</span>
						<Button
							variant="secondary"
							size="small"
							disabled={ query.page >= result.pages }
							onClick={ () =>
								setQuery( { ...query, page: query.page + 1 } )
							}
						>
							{ __( 'Next', 'polar-bear-seo-tool' ) }
						</Button>
					</div>
				) }
			</Section>

			<Section
				title={ __( 'Options', 'polar-bear-seo-tool' ) }
				description={ __(
					'The log keeps the address, the number of hits, the last referring page and browser. IP addresses are never stored.',
					'polar-bear-seo-tool'
				) }
			>
				<Row
					label={ __( 'Maximum entries', 'polar-bear-seo-tool' ) }
					help={ __(
						'When the log is full, the URLs not seen for the longest time are removed.',
						'polar-bear-seo-tool'
					) }
				>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 10 }
						max={ 100000 }
						value={ m.limit ?? 1000 }
						onChange={ ( v ) =>
							set( 'monitor_404.limit', parseInt( v, 10 ) || 0 )
						}
					/>
				</Row>
				<Row
					label={ __( 'Query strings', 'polar-bear-seo-tool' ) }
					help={ __(
						'Group /page?utm_source=x and /page as one URL.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Ignore query strings',
							'polar-bear-seo-tool'
						) }
						checked={ !! m.ignore_query }
						onChange={ ( v ) =>
							set( 'monitor_404.ignore_query', v )
						}
					/>
				</Row>
				<Row
					label={ __( 'Bots', 'polar-bear-seo-tool' ) }
					help={ __(
						'Skip crawlers and scripts. Leave off to also see which missing URLs Google asks for.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Ignore bots', 'polar-bear-seo-tool' ) }
						checked={ !! m.ignore_bots }
						onChange={ ( v ) =>
							set( 'monitor_404.ignore_bots', v )
						}
					/>
				</Row>
				<Row
					label={ __( 'Exclude', 'polar-bear-seo-tool' ) }
					help={ __(
						'One per line. URLs containing this text are not logged, e.g. wp-content/ or .map',
						'polar-bear-seo-tool'
					) }
				>
					<TextareaControl
						__nextHasNoMarginBottom
						rows={ 4 }
						value={ m.exclude_paths || '' }
						onChange={ ( v ) =>
							set( 'monitor_404.exclude_paths', v )
						}
					/>
				</Row>
			</Section>

			{ redirecting && (
				<RedirectEditor
					initial={ redirecting }
					onClose={ () => setRedirecting( null ) }
					onSaved={ () => {
						setRedirecting( null );
						setNotice( {
							status: 'success',
							text: __(
								'Redirect added. The URL was removed from the log.',
								'polar-bear-seo-tool'
							),
						} );
						load();
					} }
				/>
			) }
		</>
	);
}
