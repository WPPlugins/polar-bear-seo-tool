/**
 * Redirects: list, search, add / edit, bulk actions, URL tester and module options.
 *
 * Redirects are saved right away through the REST API; the options at the
 * bottom go through the normal settings save bar.
 */

import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';

import { Row, Section } from '../../common/components';

const PER_PAGE = 20;

/**
 * Labels of redirect types.
 *
 * @return {Object} Code => label.
 */
function typeLabels() {
	return {
		301: __( '301 Moved permanently', 'polar-bear-seo-tool' ),
		302: __( '302 Found (temporary)', 'polar-bear-seo-tool' ),
		307: __( '307 Temporary redirect', 'polar-bear-seo-tool' ),
		410: __( '410 Content deleted', 'polar-bear-seo-tool' ),
		451: __( '451 Unavailable for legal reasons', 'polar-bear-seo-tool' ),
	};
}

/**
 * Labels of comparisons.
 *
 * @return {Object} Comparison => label.
 */
function comparisonLabels() {
	return {
		exact: __( 'Exact', 'polar-bear-seo-tool' ),
		contains: __( 'Contains', 'polar-bear-seo-tool' ),
		start: __( 'Starts with', 'polar-bear-seo-tool' ),
		end: __( 'Ends with', 'polar-bear-seo-tool' ),
		regex: __( 'Regex', 'polar-bear-seo-tool' ),
	};
}

const toOptions = ( labels ) =>
	Object.entries( labels ).map( ( [ value, label ] ) => ( {
		value,
		label,
	} ) );

const noDestination = ( code ) => [ 410, 451 ].includes( Number( code ) );

/**
 * Add / edit form in a modal.
 *
 * @param {Object}   props
 * @param {Object}   props.initial Redirect to edit, or defaults.
 * @param {Function} props.onClose Close handler.
 * @param {Function} props.onSaved Called with the saved redirect.
 * @return {Element} Modal.
 */
export function RedirectEditor( { initial, onClose, onSaved } ) {
	const [ item, setItem ] = useState( initial );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const sources = item.sources.length
		? item.sources
		: [ { pattern: '', comparison: 'exact' } ];

	const setSource = ( index, key, value ) => {
		const next = sources.map( ( s, i ) =>
			i === index ? { ...s, [ key ]: value } : s
		);
		setItem( { ...item, sources: next } );
	};

	const save = ( event ) => {
		event.preventDefault();
		setBusy( true );
		setError( '' );
		apiFetch( {
			path: item.id
				? `/pbseo/v1/redirects/${ item.id }`
				: '/pbseo/v1/redirects',
			method: 'POST',
			data: {
				sources: sources.filter( ( s ) => s.pattern.trim() ),
				url_to: item.url_to,
				header_code: Number( item.header_code ),
				status: item.status,
			},
		} )
			.then( onSaved )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Modal
			title={
				item.id
					? __( 'Edit redirect', 'polar-bear-seo-tool' )
					: __( 'Add redirect', 'polar-bear-seo-tool' )
			}
			onRequestClose={ onClose }
			className="pbseo-modal"
			size="medium"
		>
			<form onSubmit={ save }>
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				<p className="pbseo-field__label">
					{ __( 'Source URLs', 'polar-bear-seo-tool' ) }
				</p>
				{ sources.map( ( source, index ) => (
					<div className="pbseo-source" key={ index }>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Source', 'polar-bear-seo-tool' ) }
							hideLabelFromVision
							placeholder={
								source.comparison === 'regex'
									? '^/blog/(.*)'
									: '/old-page/'
							}
							value={ source.pattern }
							onChange={ ( v ) =>
								setSource( index, 'pattern', v )
							}
						/>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Comparison', 'polar-bear-seo-tool' ) }
							hideLabelFromVision
							value={ source.comparison }
							options={ toOptions( comparisonLabels() ) }
							onChange={ ( v ) =>
								setSource( index, 'comparison', v )
							}
						/>
						{ sources.length > 1 && (
							<Button
								icon="no-alt"
								label={ __(
									'Remove source',
									'polar-bear-seo-tool'
								) }
								onClick={ () =>
									setItem( {
										...item,
										sources: sources.filter(
											( _, i ) => i !== index
										),
									} )
								}
							/>
						) }
					</div>
				) ) }
				<Button
					variant="link"
					onClick={ () =>
						setItem( {
							...item,
							sources: [
								...sources,
								{ pattern: '', comparison: 'exact' },
							],
						} )
					}
				>
					{ __( '+ Add another source', 'polar-bear-seo-tool' ) }
				</Button>
				<p className="pbseo-muted">
					{ __(
						'Paste a full URL or a path. Case and a trailing slash are ignored. Regex sources can pass groups to the destination as $1, $2…',
						'polar-bear-seo-tool'
					) }
				</p>

				<div className="pbseo-modal__grid">
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Type', 'polar-bear-seo-tool' ) }
						value={ String( item.header_code ) }
						options={ toOptions( typeLabels() ) }
						onChange={ ( v ) =>
							setItem( { ...item, header_code: Number( v ) } )
						}
					/>
					{ ! noDestination( item.header_code ) && (
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Destination', 'polar-bear-seo-tool' ) }
							placeholder="/new-page/"
							value={ item.url_to }
							onChange={ ( v ) =>
								setItem( { ...item, url_to: v } )
							}
						/>
					) }
				</div>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Active', 'polar-bear-seo-tool' ) }
					checked={ item.status === 'active' }
					onChange={ ( v ) =>
						setItem( {
							...item,
							status: v ? 'active' : 'inactive',
						} )
					}
				/>
				<div className="pbseo-modal__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'polar-bear-seo-tool' ) }
					</Button>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save redirect', 'polar-bear-seo-tool' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

/**
 * Checks which redirect a URL hits.
 *
 * @return {Element} Tester.
 */
function Tester() {
	const [ url, setUrl ] = useState( '' );
	const [ result, setResult ] = useState( null );

	const run = ( event ) => {
		event.preventDefault();
		if ( ! url.trim() ) {
			return;
		}
		apiFetch( {
			path: addQueryArgs( '/pbseo/v1/redirects/test', { url } ),
		} )
			.then( setResult )
			.catch( ( e ) => setResult( { error: e.message } ) );
	};

	let message = null;
	if ( result?.error ) {
		message = <p className="pbseo-warning">{ result.error }</p>;
	} else if ( result && ! result.matched ) {
		message = (
			<p className="pbseo-muted">
				{ __( 'No redirect matches this URL.', 'polar-bear-seo-tool' ) }
			</p>
		);
	} else if ( result ) {
		message = (
			<p className="pbseo-test-result">
				{ result.target
					? sprintf(
							/* translators: 1: HTTP code, 2: destination URL. */
							__(
								'Redirects (%1$d) to %2$s',
								'polar-bear-seo-tool'
							),
							result.redirect.header_code,
							result.target
					  )
					: sprintf(
							/* translators: %d: HTTP code. */
							__(
								'Answers with status %d',
								'polar-bear-seo-tool'
							),
							result.redirect.header_code
					  ) }
			</p>
		);
	}

	return (
		<form className="pbseo-tester" onSubmit={ run }>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Test a URL', 'polar-bear-seo-tool' ) }
				placeholder="/old-page/"
				value={ url }
				onChange={ setUrl }
			/>
			<Button variant="secondary" type="submit">
				{ __( 'Test', 'polar-bear-seo-tool' ) }
			</Button>
			{ message }
		</form>
	);
}

export default function Redirects( { settings, set } ) {
	const r = settings.redirections || {};
	const enabled = !! settings.modules?.redirections;
	const [ query, setQuery ] = useState( { search: '', status: '', page: 1 } );
	const [ searchText, setSearchText ] = useState( '' );
	const [ result, setResult ] = useState( null );
	const [ selected, setSelected ] = useState( [] );
	const [ editing, setEditing ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ bulkAction, setBulkAction ] = useState( '' );

	const load = useCallback( () => {
		apiFetch( {
			path: addQueryArgs( '/pbseo/v1/redirects', {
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

	const runBulk = ( action, ids ) => {
		if (
			action === 'delete' &&
			// eslint-disable-next-line no-alert
			! window.confirm(
				sprintf(
					/* translators: %d: number of redirects. */
					_n(
						'Delete %d redirect? This cannot be undone.',
						'Delete %d redirects? This cannot be undone.',
						ids.length,
						'polar-bear-seo-tool'
					),
					ids.length
				)
			)
		) {
			return;
		}
		apiFetch( {
			path: '/pbseo/v1/redirects/bulk',
			method: 'POST',
			data: { ids, action },
		} )
			.then( () => {
				setBulkAction( '' );
				load();
			} )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	};

	const newItem = () => ( {
		sources: [ { pattern: '', comparison: 'exact' } ],
		url_to: '',
		header_code: r.default_type || 301,
		status: 'active',
	} );

	const items = result?.items || [];
	const allSelected =
		items.length > 0 && items.every( ( i ) => selected.includes( i.id ) );
	const comparisons = comparisonLabels();

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Redirects', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Send visitors and search engines from old or deleted URLs to the right page.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The redirects module is off, so these redirects do not run.',
						'polar-bear-seo-tool'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => set( 'modules.redirections', true ) }
					>
						{ __( 'Turn it on', 'polar-bear-seo-tool' ) }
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
				title={ __( 'Redirects', 'polar-bear-seo-tool' ) }
				actions={
					<Button
						variant="primary"
						onClick={ () => setEditing( newItem() ) }
					>
						{ __( 'Add redirect', 'polar-bear-seo-tool' ) }
					</Button>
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
							label={ __(
								'Search redirects',
								'polar-bear-seo-tool'
							) }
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
						label={ __( 'Status', 'polar-bear-seo-tool' ) }
						hideLabelFromVision
						value={ query.status }
						options={ [
							{
								value: '',
								label: __(
									'All statuses',
									'polar-bear-seo-tool'
								),
							},
							{
								value: 'active',
								label: __( 'Active', 'polar-bear-seo-tool' ),
							},
							{
								value: 'inactive',
								label: __( 'Inactive', 'polar-bear-seo-tool' ),
							},
						] }
						onChange={ ( v ) =>
							setQuery( { ...query, status: v, page: 1 } )
						}
					/>
					{ selected.length > 0 && (
						<div className="pbseo-toolbar__bulk">
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Bulk action',
									'polar-bear-seo-tool'
								) }
								hideLabelFromVision
								value={ bulkAction }
								options={ [
									{
										value: '',
										label: sprintf(
											/* translators: %d: number of selected redirects. */
											__(
												'%d selected…',
												'polar-bear-seo-tool'
											),
											selected.length
										),
									},
									{
										value: 'activate',
										label: __(
											'Activate',
											'polar-bear-seo-tool'
										),
									},
									{
										value: 'deactivate',
										label: __(
											'Deactivate',
											'polar-bear-seo-tool'
										),
									},
									{
										value: 'delete',
										label: __(
											'Delete',
											'polar-bear-seo-tool'
										),
									},
								] }
								onChange={ setBulkAction }
							/>
							<Button
								variant="secondary"
								disabled={ ! bulkAction }
								onClick={ () =>
									runBulk( bulkAction, selected )
								}
							>
								{ __( 'Apply', 'polar-bear-seo-tool' ) }
							</Button>
						</div>
					) }
				</div>

				{ ! result && (
					<div className="pbseo-loading">
						<Spinner />
					</div>
				) }
				{ result && items.length === 0 && (
					<p className="pbseo-empty">
						{ query.search || query.status
							? __( 'No redirects match.', 'polar-bear-seo-tool' )
							: __(
									'No redirects yet. When you change the URL of a published post, a redirect is added here automatically.',
									'polar-bear-seo-tool'
							  ) }
					</p>
				) }
				{ items.length > 0 && (
					<div className="pbseo-table-wrap">
						<table className="pbseo-table">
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
										{ __( 'From', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __( 'To', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __( 'Type', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __( 'Hits', 'polar-bear-seo-tool' ) }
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
									<tr
										key={ item.id }
										className={
											item.status === 'active'
												? ''
												: 'is-inactive'
										}
									>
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
											{ item.sources.map( ( s, i ) => (
												<div
													key={ i }
													className="pbseo-table__source"
												>
													<code>
														/
														{ s.pattern.replace(
															/^\//,
															''
														) }
													</code>
													{ s.comparison !==
														'exact' && (
														<span className="pbseo-badge">
															{
																comparisons[
																	s.comparison
																]
															}
														</span>
													) }
												</div>
											) ) }
											{ item.status !== 'active' && (
												<span className="pbseo-badge is-muted">
													{ __(
														'Inactive',
														'polar-bear-seo-tool'
													) }
												</span>
											) }
										</td>
										<td className="pbseo-table__to">
											{ item.url_to ? (
												<code>{ item.url_to }</code>
											) : (
												<span className="pbseo-muted">
													—
												</span>
											) }
										</td>
										<td>
											<span
												className={ `pbseo-code-badge is-${ item.header_code }` }
											>
												{ item.header_code }
											</span>
										</td>
										<td className="pbseo-table__num">
											{ item.hits }
										</td>
										<td className="pbseo-table__actions">
											<Button
												size="small"
												variant="tertiary"
												onClick={ () =>
													setEditing( item )
												}
											>
												{ __(
													'Edit',
													'polar-bear-seo-tool'
												) }
											</Button>
											<Button
												size="small"
												variant="tertiary"
												isDestructive
												onClick={ () =>
													runBulk( 'delete', [
														item.id,
													] )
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
								/* translators: 1: current page, 2: total pages, 3: total redirects. */
								__(
									'Page %1$d of %2$d (%3$d redirects)',
									'polar-bear-seo-tool'
								),
								query.page,
								result.pages,
								result.total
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
				<Tester />
			</Section>

			<Section title={ __( 'Options', 'polar-bear-seo-tool' ) }>
				<Row
					label={ __(
						'Redirect changed URLs',
						'polar-bear-seo-tool'
					) }
					help={ __(
						'When the slug or parent of a published post changes, add a 301 from the old URL automatically.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Automatic redirects',
							'polar-bear-seo-tool'
						) }
						checked={ !! r.auto_post_redirect }
						onChange={ ( v ) =>
							set( 'redirections.auto_post_redirect', v )
						}
					/>
				</Row>
				<Row
					label={ __( 'Default type', 'polar-bear-seo-tool' ) }
					help={ __(
						'Preselected when you add a redirect.',
						'polar-bear-seo-tool'
					) }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ String( r.default_type || 301 ) }
						options={ toOptions( typeLabels() ).slice( 0, 3 ) }
						onChange={ ( v ) =>
							set( 'redirections.default_type', Number( v ) )
						}
					/>
				</Row>
				<Row
					label={ __(
						'Pages not found (404)',
						'polar-bear-seo-tool'
					) }
					help={ __(
						'What happens when no page and no redirect matches. Showing the 404 page is best for SEO; redirecting every missing page can be treated as a “soft 404”.',
						'polar-bear-seo-tool'
					) }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ r.fallback || 'default' }
						options={ [
							{
								value: 'default',
								label: __(
									'Show the 404 page (recommended)',
									'polar-bear-seo-tool'
								),
							},
							{
								value: 'homepage',
								label: __(
									'Redirect to the homepage',
									'polar-bear-seo-tool'
								),
							},
							{
								value: 'custom',
								label: __(
									'Redirect to a URL',
									'polar-bear-seo-tool'
								),
							},
						] }
						onChange={ ( v ) => set( 'redirections.fallback', v ) }
					/>
					{ r.fallback === 'custom' && (
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							type="url"
							label={ __( 'URL', 'polar-bear-seo-tool' ) }
							placeholder="https://"
							value={ r.fallback_url || '' }
							onChange={ ( v ) =>
								set( 'redirections.fallback_url', v )
							}
						/>
					) }
				</Row>
			</Section>

			{ editing && (
				<RedirectEditor
					initial={ editing }
					onClose={ () => setEditing( null ) }
					onSaved={ () => {
						setEditing( null );
						setNotice( {
							status: 'success',
							text: __(
								'Redirect saved.',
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
