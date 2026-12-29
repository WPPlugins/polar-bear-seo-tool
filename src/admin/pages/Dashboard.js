/**
 * Dashboard: status overview and module switches.
 */

import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Spinner, ToggleControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

import { Section } from '../../common/components';
import { LineChart, fmt } from './SearchConsole';

/**
 * Modules that exist in this version. Others are added as they ship.
 *
 * @return {Array} Modules.
 */
function modules() {
	return [
		{
			id: 'titles',
			label: __( 'Titles & Meta', 'polar-bear-seo-tool' ),
			desc: __(
				'SEO titles, meta descriptions, robots, canonical URLs, Open Graph and X cards.',
				'polar-bear-seo-tool'
			),
			page: 'titles',
			locked: true,
		},
		{
			id: 'schema',
			label: __( 'Schema', 'polar-bear-seo-tool' ),
			desc: __(
				'Linked JSON-LD graph: organization, website, page, breadcrumbs, article and your own schema per post.',
				'polar-bear-seo-tool'
			),
		},
		{
			id: 'sitemap',
			label: __( 'Sitemap', 'polar-bear-seo-tool' ),
			desc: __(
				'XML sitemap of posts, pages, categories and images, split into files and kept up to date by itself.',
				'polar-bear-seo-tool'
			),
			page: 'sitemap',
		},
		{
			id: 'redirections',
			label: __( 'Redirects', 'polar-bear-seo-tool' ),
			desc: __(
				'301, 302, 307, 410 and 451 redirects with regex, hit counts, and automatic redirects when a post URL changes.',
				'polar-bear-seo-tool'
			),
			page: 'redirects',
		},
		{
			id: 'monitor_404',
			label: __( '404 Monitor', 'polar-bear-seo-tool' ),
			desc: __(
				'Records addresses that were not found, with hits and referrer, so you can redirect them in one click.',
				'polar-bear-seo-tool'
			),
			page: '404',
		},
		{
			id: 'woocommerce',
			label: __( 'WooCommerce', 'polar-bear-seo-tool' ),
			desc: __(
				'Product structured data with price, stock, brand, GTIN and reviews; hidden products are kept out of search.',
				'polar-bear-seo-tool'
			),
			page: 'woocommerce',
		},
		{
			id: 'local_seo',
			label: __( 'Local SEO', 'polar-bear-seo-tool' ),
			desc: __(
				'Business type, address, phone and opening hours as LocalBusiness structured data, plus a Business Info block.',
				'polar-bear-seo-tool'
			),
			page: 'local',
		},
		{
			id: 'image_seo',
			label: __( 'Image SEO', 'polar-bear-seo-tool' ),
			desc: __(
				'Adds missing ALT and title text to images from a template and fixes their letter case.',
				'polar-bear-seo-tool'
			),
			page: 'images',
		},
		{
			id: 'link_counter',
			label: __( 'Link Counter', 'polar-bear-seo-tool' ),
			desc: __(
				'Counts internal, external and incoming links for every post and lists orphan pages.',
				'polar-bear-seo-tool'
			),
			page: 'links',
		},
		{
			id: 'instant_indexing',
			label: __( 'Instant Indexing', 'polar-bear-seo-tool' ),
			desc: __(
				'Send new and updated pages to Bing, Yandex and other IndexNow engines as soon as they are published.',
				'polar-bear-seo-tool'
			),
			page: 'indexing',
		},
		{
			id: 'automation',
			label: __( 'Automation & MCP', 'polar-bear-seo-tool' ),
			desc: __(
				'Let tools and AI agents read SEO data and publish posts with SEO through the Abilities API (MCP).',
				'polar-bear-seo-tool'
			),
			page: 'automation',
		},
	];
}

const KPIS = () => [
	{ key: 'clicks', label: __( 'Clicks', 'polar-bear-seo-tool' ), digits: 0 },
	{
		key: 'impressions',
		label: __( 'Impressions', 'polar-bear-seo-tool' ),
		digits: 0,
	},
	{
		key: 'ctr',
		label: __( 'CTR', 'polar-bear-seo-tool' ),
		digits: 1,
		suffix: '%',
	},
	{
		key: 'position',
		label: __( 'Avg. position', 'polar-bear-seo-tool' ),
		digits: 1,
		lowerIsBetter: true,
	},
];

const LEVELS = () => ( {
	fail: __( 'Important', 'polar-bear-seo-tool' ),
	warning: __( 'Medium', 'polar-bear-seo-tool' ),
} );

/**
 * Site score, Search Console numbers, chart, open issues and agent activity.
 *
 * @param {Object}   props      Props.
 * @param {Object}   props.data Admin data.
 * @param {Function} props.go   Navigates to a page.
 * @return {Element} Element.
 */
function Overview( { data, go } ) {
	const caps = data.caps || {};
	const [ audit, setAudit ] = useState( undefined );
	const [ gsc, setGsc ] = useState( null );
	const [ report, setReport ] = useState( null );
	const [ reportState, setReportState ] = useState( '' );
	const [ activity, setActivity ] = useState( [] );
	const [ running, setRunning ] = useState( false );

	useEffect( () => {
		if ( caps.pbseo_site_audit ) {
			apiFetch( { path: '/pbseo/v1/audit' } )
				.then( setAudit )
				.catch( () => setAudit( null ) );
		} else {
			setAudit( null );
		}
		if ( caps.pbseo_analytics ) {
			apiFetch( { path: '/pbseo/v1/gsc' } )
				.then( ( status ) => {
					setGsc( status );
					if ( status.connected && status.property ) {
						setReportState( 'loading' );
						return apiFetch( {
							path: '/pbseo/v1/gsc/report?days=28',
						} )
							.then( ( result ) => {
								setReport( result );
								setReportState( '' );
							} )
							.catch( ( error ) =>
								setReportState( error.message )
							);
					}
				} )
				.catch( () => {} );
		}
		apiFetch( { path: '/pbseo/v1/activity' } )
			.then( setActivity )
			.catch( () => {} );
	}, [ caps.pbseo_site_audit, caps.pbseo_analytics ] );

	const runAudit = () => {
		setRunning( true );
		apiFetch( { path: '/pbseo/v1/audit', method: 'POST' } )
			.then( setAudit )
			.finally( () => setRunning( false ) );
	};

	const issues = ( audit?.checks || [] )
		.filter( ( c ) => c.status === 'fail' || c.status === 'warning' )
		.sort(
			( a, b ) =>
				( a.status === 'fail' ? -1 : 0 ) -
				( b.status === 'fail' ? -1 : 0 )
		);
	const points = ( report?.daily || [] ).map( ( d ) => ( {
		date: d.date,
		value: d.clicks,
	} ) );
	const when = ( time ) =>
		new Date( time * 1000 ).toLocaleString( undefined, {
			month: 'short',
			day: 'numeric',
			hour: '2-digit',
			minute: '2-digit',
		} );

	return (
		<>
			<div className="pbseo-kpis">
				{ caps.pbseo_site_audit && (
					<div className="pbseo-kpi">
						<span className="pbseo-kpi__label">
							{ __( 'Site score', 'polar-bear-seo-tool' ) }
						</span>
						{ audit === undefined && <Spinner /> }
						{ audit && (
							<>
								<span className="pbseo-kpi__value">
									{ fmt( audit.score ) }
									<small> / { fmt( 100 ) }</small>
								</span>
								<span
									className="pbseo-kpi__bar"
									aria-hidden="true"
								>
									<span
										style={ { width: `${ audit.score }%` } }
									/>
								</span>
							</>
						) }
						{ audit === null && (
							<Button
								variant="primary"
								size="small"
								onClick={ runAudit }
								isBusy={ running }
								disabled={ running }
							>
								{ __( 'Check my site', 'polar-bear-seo-tool' ) }
							</Button>
						) }
					</div>
				) }
				{ report &&
					KPIS().map( ( m ) => {
						const now = report.totals[ m.key ];
						const before = report.previous[ m.key ];
						const change = before
							? ( ( now - before ) / before ) * 100
							: null;
						const good =
							change === null || change === 0
								? null
								: change > 0 !== !! m.lowerIsBetter;
						return (
							<div className="pbseo-kpi" key={ m.key }>
								<span className="pbseo-kpi__label">
									{ m.label }
								</span>
								<span className="pbseo-kpi__value">
									{ fmt( now, m.digits ) }
									{ m.suffix || '' }
								</span>
								{ change !== null && (
									<span
										className={ `pbseo-kpi__change ${
											good ? 'is-good' : 'is-bad'
										}` }
									>
										{ good ? '▲' : '▼' }{ ' ' }
										{ fmt( Math.abs( change ), 1 ) }%
									</span>
								) }
							</div>
						);
					} ) }
				{ caps.pbseo_analytics && ! gsc && (
					<div className="pbseo-kpi pbseo-kpi--wide">
						<Spinner />
					</div>
				) }
				{ caps.pbseo_analytics && gsc && ! report && (
					<div className="pbseo-kpi pbseo-kpi--wide">
						<span className="pbseo-kpi__label">
							{ __(
								'Google Search Console',
								'polar-bear-seo-tool'
							) }
						</span>
						{ reportState === 'loading' && <Spinner /> }
						<span>
							{ reportState &&
								reportState !== 'loading' &&
								reportState }
							{ ! reportState && gsc?.connected
								? __(
										'Choose your property to see clicks, impressions and positions here.',
										'polar-bear-seo-tool'
								  )
								: '' }
							{ ! reportState &&
								! gsc?.connected &&
								__(
									'Connect it for free to see clicks, impressions and positions here.',
									'polar-bear-seo-tool'
								) }
						</span>
						<Button
							variant="secondary"
							size="small"
							onClick={ () => go( 'search-console' ) }
						>
							{ gsc?.connected
								? __(
										'Open Search Console',
										'polar-bear-seo-tool'
								  )
								: __( 'Connect', 'polar-bear-seo-tool' ) }
						</Button>
					</div>
				) }
			</div>

			<div className="pbseo-grid">
				{ report && (
					<section className="pbseo-card">
						<header className="pbseo-card__head">
							<h2>
								{ __(
									'Clicks per day',
									'polar-bear-seo-tool'
								) }
							</h2>
							<span className="pbseo-muted">
								{ __( 'Last 28 days', 'polar-bear-seo-tool' ) }
							</span>
						</header>
						<LineChart
							points={ points }
							label={ __( 'Clicks', 'polar-bear-seo-tool' ) }
							digits={ 0 }
						/>
					</section>
				) }
				{ caps.pbseo_site_audit && audit && (
					<section className="pbseo-card">
						<header className="pbseo-card__head">
							<h2>{ __( 'Issues', 'polar-bear-seo-tool' ) }</h2>
							<span className="pbseo-muted">
								{ sprintf(
									/* translators: %s: date and time. */
									__( 'Checked %s', 'polar-bear-seo-tool' ),
									new Date( audit.time ).toLocaleDateString()
								) }
							</span>
						</header>
						{ ! issues.length ? (
							<p className="pbseo-muted">
								{ __(
									'No issues found. Nice work.',
									'polar-bear-seo-tool'
								) }
							</p>
						) : (
							<ul className="pbseo-issues">
								{ issues.slice( 0, 6 ).map( ( c ) => (
									<li
										key={ c.id }
										className={ `is-${ c.status }` }
									>
										<span
											className="pbseo-issues__dot"
											aria-hidden="true"
										/>
										<span className="pbseo-issues__text">
											{ c.fix ? (
												<a href={ c.fix }>
													{ c.label }
												</a>
											) : (
												c.label
											) }
											<span className="pbseo-muted">
												{ c.message }
											</span>
										</span>
										<span className="pbseo-issues__level">
											{ LEVELS()[ c.status ] }
										</span>
									</li>
								) ) }
							</ul>
						) }
						<div className="pbseo-card__foot">
							<Button
								variant="tertiary"
								size="small"
								onClick={ runAudit }
								isBusy={ running }
								disabled={ running }
							>
								{ __( 'Check again', 'polar-bear-seo-tool' ) }
							</Button>
							<Button
								variant="tertiary"
								size="small"
								onClick={ () => go( 'audit' ) }
							>
								{ __( 'All checks →', 'polar-bear-seo-tool' ) }
							</Button>
						</div>
					</section>
				) }
				{ report && (
					<section className="pbseo-card">
						<header className="pbseo-card__head">
							<h2>
								{ __( 'Top queries', 'polar-bear-seo-tool' ) }
							</h2>
						</header>
						<table className="pbseo-mini-table">
							<thead>
								<tr>
									<th>
										{ __( 'Query', 'polar-bear-seo-tool' ) }
									</th>
									<th>
										{ __(
											'Clicks',
											'polar-bear-seo-tool'
										) }
									</th>
									<th>
										{ __(
											'Impressions',
											'polar-bear-seo-tool'
										) }
									</th>
									<th>
										{ __(
											'Position',
											'polar-bear-seo-tool'
										) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ report.queries.slice( 0, 6 ).map( ( r ) => (
									<tr key={ r.key }>
										<td>{ r.key }</td>
										<td>{ fmt( r.clicks ) }</td>
										<td>{ fmt( r.impressions ) }</td>
										<td>{ fmt( r.position, 1 ) }</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</section>
				) }
				<section className="pbseo-card">
					<header className="pbseo-card__head">
						<h2>
							{ __(
								'AI agent and API activity',
								'polar-bear-seo-tool'
							) }
						</h2>
					</header>
					{ ! activity.length ? (
						<p className="pbseo-muted">
							{ __(
								'Changes made by AI agents (MCP) and the publishing API show up here.',
								'polar-bear-seo-tool'
							) }
						</p>
					) : (
						<ul className="pbseo-activity">
							{ activity.map( ( a ) => (
								<li key={ a.time + a.action + a.message }>
									<time>{ when( a.time ) }</time>
									<span>
										{ a.link ? (
											<a href={ a.link }>{ a.message }</a>
										) : (
											a.message
										) }
										{ a.user && (
											<span className="pbseo-muted">
												{ a.user }
											</span>
										) }
									</span>
								</li>
							) ) }
						</ul>
					) }
					{ ! data.abilities && (
						<p className="pbseo-muted">
							{ __(
								'AI agents need WordPress 6.9 or newer (Abilities API).',
								'polar-bear-seo-tool'
							) }
						</p>
					) }
				</section>
			</div>
		</>
	);
}

export default function Dashboard( { data, settings, set, go } ) {
	const bridge = data.bridge || {};
	const status = [
		{
			label: __( 'Front-end output', 'polar-bear-seo-tool' ),
			value: bridge.active
				? /* translators: %s: name of another SEO plugin. */
				  __(
						'Handled by another SEO plugin (bridge mode)',
						'polar-bear-seo-tool'
				  ) + ( bridge.label ? ` — ${ bridge.label }` : '' )
				: __(
						'This plugin prints titles, meta and schema',
						'polar-bear-seo-tool'
				  ),
			ok: true,
		},
		{
			label: __( 'Abilities API', 'polar-bear-seo-tool' ),
			value: data.abilities
				? __( 'Available', 'polar-bear-seo-tool' )
				: __( 'Needs WordPress 6.9 or newer', 'polar-bear-seo-tool' ),
			ok: data.abilities,
		},
		{
			label: __( 'MCP Adapter', 'polar-bear-seo-tool' ),
			value: data.mcpAdapter
				? __( 'Active', 'polar-bear-seo-tool' )
				: __(
						'Not installed (optional, needed for MCP clients)',
						'polar-bear-seo-tool'
				  ),
			ok: data.mcpAdapter,
		},
	];

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Overview', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Your site’s search health at a glance.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! settings.general?.setup_done && (
				<div className="pbseo-setup-banner">
					<p>
						{ __(
							'New here? The setup takes two minutes: import from your old SEO plugin, describe your site and pick features.',
							'polar-bear-seo-tool'
						) }
					</p>
					<Button variant="primary" onClick={ () => go( 'setup' ) }>
						{ __( 'Start setup', 'polar-bear-seo-tool' ) }
					</Button>
				</div>
			) }

			<Overview data={ data } go={ go } />

			<div className="pbseo-status">
				{ status.map( ( item ) => (
					<div
						key={ item.label }
						className={
							'pbseo-status__item' +
							( item.ok ? ' is-ok' : ' is-warn' )
						}
					>
						<span
							className="pbseo-status__dot"
							aria-hidden="true"
						/>
						<div>
							<span className="pbseo-status__label">
								{ item.label }
							</span>
							<span className="pbseo-status__value">
								{ item.value }
							</span>
						</div>
					</div>
				) ) }
			</div>

			<Section
				title={ __( 'Modules', 'polar-bear-seo-tool' ) }
				description={ __(
					'Switch features on or off. Features that are off load no code.',
					'polar-bear-seo-tool'
				) }
			>
				<div className="pbseo-modules">
					{ modules().map( ( mod ) => {
						const on =
							mod.locked || !! settings.modules?.[ mod.id ];
						return (
							<div
								key={ mod.id }
								className={
									'pbseo-module' + ( on ? ' is-on' : '' )
								}
							>
								<div className="pbseo-module__head">
									<h3>{ mod.label }</h3>
									<ToggleControl
										__nextHasNoMarginBottom
										label={ mod.label }
										className="pbseo-module__toggle"
										checked={ on }
										disabled={ mod.locked }
										onChange={ ( value ) =>
											set( `modules.${ mod.id }`, value )
										}
									/>
								</div>
								<p>{ mod.desc }</p>
								{ mod.page &&
									on &&
									( mod.id !== 'woocommerce' ||
										data.wooActive ) && (
										<button
											type="button"
											className="pbseo-link"
											onClick={ () => go( mod.page ) }
										>
											{ __(
												'Settings →',
												'polar-bear-seo-tool'
											) }
										</button>
									) }
							</div>
						);
					} ) }
				</div>
			</Section>
		</>
	);
}
