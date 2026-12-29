/**
 * Search Console: connect with the site owner's own Google OAuth client, then
 * clicks, impressions, CTR and position with top queries and pages.
 */

import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	ExternalLink,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';

import { Row, Section } from '../../common/components';

const RESULTS = {
	connected: [
		'success',
		__( 'Search Console is connected.', 'polar-bear-seo-tool' ),
	],
	state: [
		'error',
		__(
			'The sign-in expired or came from another tab. Please try again.',
			'polar-bear-seo-tool'
		),
	],
	access_denied: [
		'warning',
		__( 'You did not allow access in Google.', 'polar-bear-seo-tool' ),
	],
	denied: [
		'warning',
		__( 'Google did not send an access code.', 'polar-bear-seo-tool' ),
	],
	token: [
		'error',
		__(
			'Google did not give an access token. Check the client secret and that the redirect URI below is added to the OAuth client exactly as shown.',
			'polar-bear-seo-tool'
		),
	],
	redirect_uri_mismatch: [
		'error',
		__(
			'The redirect URI is missing from your OAuth client in Google Cloud. Copy it from step 3 below.',
			'polar-bear-seo-tool'
		),
	],
};

/**
 * Number in the site's locale.
 *
 * @param {number} n      Number.
 * @param {number} digits Fraction digits.
 * @return {string} Text.
 */
export const fmt = ( n, digits = 0 ) =>
	Number( n || 0 ).toLocaleString( undefined, {
		maximumFractionDigits: digits,
		minimumFractionDigits: digits,
	} );

/**
 * Copy-to-clipboard field.
 *
 * @param {Object} props       Props.
 * @param {string} props.value Value.
 * @return {Element} Element.
 */
function CopyField( { value } ) {
	const [ copied, setCopied ] = useState( false );
	return (
		<div className="pbseo-gsc-copy">
			<code>{ value }</code>
			<Button
				variant="secondary"
				size="small"
				onClick={ () =>
					window.navigator.clipboard
						?.writeText( value )
						.then( () => setCopied( true ) )
				}
			>
				{ copied
					? __( 'Copied', 'polar-bear-seo-tool' )
					: __( 'Copy', 'polar-bear-seo-tool' ) }
			</Button>
		</div>
	);
}

/**
 * Setup guide and credentials form.
 *
 * @param {Object}   props        Props.
 * @param {Object}   props.status Status.
 * @param {Function} props.update Status setter.
 * @return {Element} Element.
 */
function Setup( { status, update } ) {
	const [ clientId, setClientId ] = useState( status.client_id || '' );
	const [ secret, setSecret ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );

	const saveCredentials = () => {
		setBusy( 'save' );
		setError( '' );
		return apiFetch( {
			path: '/pbseo/v1/gsc/credentials',
			method: 'POST',
			data: { client_id: clientId, client_secret: secret },
		} )
			.then( ( res ) => {
				setSecret( '' );
				update( res );
				return res;
			} )
			.catch( ( e ) => {
				setError( e.message );
				throw e;
			} )
			.finally( () => setBusy( '' ) );
	};

	const connect = () => {
		const ready =
			status.configured && ! secret && clientId === status.client_id
				? Promise.resolve()
				: saveCredentials();
		ready
			.then( () => {
				setBusy( 'connect' );
				return apiFetch( {
					path: '/pbseo/v1/gsc/auth-url',
					method: 'POST',
				} );
			} )
			.then( ( res ) => {
				window.location.href = res.url;
			} )
			.catch( ( e ) => {
				setError( e.message );
				setBusy( '' );
			} );
	};

	return (
		<Section
			title={ __(
				'Connect Google Search Console',
				'polar-bear-seo-tool'
			) }
			description={ __(
				'Free and private: you create your own Google app once (about 10 minutes), and your site then reads Search Console directly from Google. No account with us, no data through our servers.',
				'polar-bear-seo-tool'
			) }
		>
			<ol className="pbseo-gsc-steps">
				<li>
					<strong>
						{ __(
							'Create a Google Cloud project',
							'polar-bear-seo-tool'
						) }
					</strong>
					<p>
						{ __(
							'Sign in with the Google account that has access to your site in Search Console, and create a project (any name).',
							'polar-bear-seo-tool'
						) }{ ' ' }
						<ExternalLink href="https://console.cloud.google.com/projectcreate">
							{ __( 'Open Google Cloud', 'polar-bear-seo-tool' ) }
						</ExternalLink>
					</p>
				</li>
				<li>
					<strong>
						{ __(
							'Turn on the Search Console API',
							'polar-bear-seo-tool'
						) }
					</strong>
					<p>
						{ __(
							'In that project, enable "Google Search Console API".',
							'polar-bear-seo-tool'
						) }{ ' ' }
						<ExternalLink href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com">
							{ __( 'Open the API page', 'polar-bear-seo-tool' ) }
						</ExternalLink>
					</p>
				</li>
				<li>
					<strong>
						{ __(
							'Set up the consent screen',
							'polar-bear-seo-tool'
						) }
					</strong>
					<p>
						{ __(
							'Under "Google Auth Platform", choose External, fill in the app name and your email, and add your own Google account as a test user. Then click "Publish app" so the connection does not expire after 7 days (Google may show an "unverified app" warning: click Advanced and continue, it is your own app).',
							'polar-bear-seo-tool'
						) }{ ' ' }
						<ExternalLink href="https://console.cloud.google.com/auth/overview">
							{ __(
								'Open the consent screen',
								'polar-bear-seo-tool'
							) }
						</ExternalLink>
					</p>
				</li>
				<li>
					<strong>
						{ __(
							'Create an OAuth client',
							'polar-bear-seo-tool'
						) }
					</strong>
					<p>
						{ __(
							'Under Clients, create a client of type "Web application" and add these two values:',
							'polar-bear-seo-tool'
						) }{ ' ' }
						<ExternalLink href="https://console.cloud.google.com/auth/clients">
							{ __( 'Open Clients', 'polar-bear-seo-tool' ) }
						</ExternalLink>
					</p>
					<span className="pbseo-gsc-label">
						{ __(
							'Authorized JavaScript origin',
							'polar-bear-seo-tool'
						) }
					</span>
					<CopyField value={ status.origin } />
					<span className="pbseo-gsc-label">
						{ __(
							'Authorized redirect URI',
							'polar-bear-seo-tool'
						) }
					</span>
					<CopyField value={ status.redirectUri } />
				</li>
				<li>
					<strong>
						{ __(
							'Paste the client ID and secret here',
							'polar-bear-seo-tool'
						) }
					</strong>
					<div className="pbseo-gsc-form">
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Client ID', 'polar-bear-seo-tool' ) }
							value={ clientId }
							placeholder="…apps.googleusercontent.com"
							onChange={ setClientId }
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Client secret',
								'polar-bear-seo-tool'
							) }
							type="password"
							autoComplete="off"
							value={ secret }
							placeholder={
								status.configured
									? __(
											'Saved. Type to replace it.',
											'polar-bear-seo-tool'
									  )
									: ''
							}
							onChange={ setSecret }
						/>
					</div>
				</li>
			</ol>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<div className="pbseo-button-row">
				<Button
					variant="primary"
					onClick={ connect }
					isBusy={ busy === 'connect' }
					disabled={
						!! busy ||
						! clientId ||
						( ! status.configured && ! secret )
					}
				>
					{ __( 'Connect to Google', 'polar-bear-seo-tool' ) }
				</Button>
			</div>
		</Section>
	);
}

/**
 * Line chart of one daily metric, with a hover crosshair and tooltip.
 *
 * @param {Object}  props        Props.
 * @param {Array}   props.points Points { date, value }.
 * @param {boolean} props.invert Lower is better (position): draw best at the top.
 * @param {string}  props.label  Metric name.
 * @param {number}  props.digits Fraction digits.
 * @return {Element} Element.
 */
export function LineChart( { points, invert, label, digits } ) {
	const [ hover, setHover ] = useState( null );
	const W = 720;
	const H = 220;
	const pad = { top: 12, right: 12, bottom: 26, left: 44 };
	const values = points.map( ( p ) => p.value );
	const max = Math.max( ...values, invert ? 1 : 0 );
	const min = invert ? Math.min( ...values, max ) : 0;
	const top = max === min ? max + 1 : max;
	const x = ( i ) =>
		pad.left +
		( points.length > 1
			? ( i / ( points.length - 1 ) ) * ( W - pad.left - pad.right )
			: 0 );
	const y = ( v ) => {
		const t = ( v - min ) / ( top - min || 1 );
		const ratio = invert ? t : 1 - t;
		return pad.top + ratio * ( H - pad.top - pad.bottom );
	};
	const path = points
		.map(
			( p, i ) =>
				`${ i ? 'L' : 'M' }${ x( i ).toFixed( 1 ) },${ y(
					p.value
				).toFixed( 1 ) }`
		)
		.join( '' );
	const ticks = [ 0, 0.5, 1 ].map( ( t ) => min + ( top - min ) * t );
	const dateLabel = ( d ) =>
		new Date( d + 'T00:00:00' ).toLocaleDateString( undefined, {
			month: 'short',
			day: 'numeric',
		} );

	const onMove = ( e ) => {
		const box = e.currentTarget.getBoundingClientRect();
		const px = ( ( e.clientX - box.left ) / box.width ) * W;
		const step =
			( W - pad.left - pad.right ) / Math.max( 1, points.length - 1 );
		const i = Math.round( ( px - pad.left ) / step );
		setHover( Math.max( 0, Math.min( points.length - 1, i ) ) );
	};

	if ( ! points.length ) {
		return (
			<p className="pbseo-muted">
				{ __( 'No data for this period yet.', 'polar-bear-seo-tool' ) }
			</p>
		);
	}
	const h = hover !== null ? points[ hover ] : null;

	return (
		<div className="pbseo-gsc-chart">
			<svg
				viewBox={ `0 0 ${ W } ${ H }` }
				role="img"
				aria-label={ sprintf(
					/* translators: %s: metric name, e.g. Clicks. */
					__( '%s per day', 'polar-bear-seo-tool' ),
					label
				) }
				onMouseMove={ onMove }
				onMouseLeave={ () => setHover( null ) }
			>
				{ ticks.map( ( t ) => (
					<g key={ t }>
						<line
							x1={ pad.left }
							x2={ W - pad.right }
							y1={ y( t ) }
							y2={ y( t ) }
							className="pbseo-gsc-chart__grid"
						/>
						<text
							x={ pad.left - 8 }
							y={ y( t ) + 4 }
							className="pbseo-gsc-chart__axis"
							textAnchor="end"
						>
							{ fmt( t, digits ) }
						</text>
					</g>
				) ) }
				{ [ 0, points.length - 1 ].map( ( i ) => (
					<text
						key={ i }
						x={ x( i ) }
						y={ H - 6 }
						className="pbseo-gsc-chart__axis"
						textAnchor={ i ? 'end' : 'start' }
					>
						{ dateLabel( points[ i ].date ) }
					</text>
				) ) }
				<path d={ path } className="pbseo-gsc-chart__line" />
				{ h && (
					<g>
						<line
							x1={ x( hover ) }
							x2={ x( hover ) }
							y1={ pad.top }
							y2={ H - pad.bottom }
							className="pbseo-gsc-chart__cross"
						/>
						<circle
							cx={ x( hover ) }
							cy={ y( h.value ) }
							r="4.5"
							className="pbseo-gsc-chart__dot"
						/>
					</g>
				) }
				<rect x="0" y="0" width={ W } height={ H } fill="transparent" />
			</svg>
			{ h && (
				<div
					className="pbseo-gsc-chart__tip"
					style={ {
						insetInlineStart: `${ ( x( hover ) / W ) * 100 }%`,
					} }
				>
					<span>{ dateLabel( h.date ) }</span>
					<strong>
						{ label }: { fmt( h.value, digits ) }
					</strong>
				</div>
			) }
		</div>
	);
}

/**
 * Table of top queries or pages.
 *
 * @param {Object} props       Props.
 * @param {string} props.title Title.
 * @param {Array}  props.rows  Rows.
 * @param {string} props.kind  query|page.
 * @return {Element} Element.
 */
function TopTable( { title, rows, kind } ) {
	const home = window.pbseoAdmin?.homeUrl || '';
	return (
		<div className="pbseo-gsc-table">
			<h3>{ title }</h3>
			{ ! rows.length ? (
				<p className="pbseo-muted">
					{ __( 'No data yet.', 'polar-bear-seo-tool' ) }
				</p>
			) : (
				<table>
					<thead>
						<tr>
							<th>
								{ kind === 'page'
									? __( 'Page', 'polar-bear-seo-tool' )
									: __( 'Query', 'polar-bear-seo-tool' ) }
							</th>
							<th>{ __( 'Clicks', 'polar-bear-seo-tool' ) }</th>
							<th>
								{ __( 'Impressions', 'polar-bear-seo-tool' ) }
							</th>
							<th>{ __( 'Position', 'polar-bear-seo-tool' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( r ) => (
							<tr key={ r.key }>
								<td className="pbseo-gsc-table__key">
									{ kind === 'page' ? (
										<a
											href={ r.key }
											target="_blank"
											rel="noreferrer"
										>
											{ decodeURI(
												r.key.replace( home, '/' )
											) }
										</a>
									) : (
										r.key
									) }
								</td>
								<td>{ fmt( r.clicks ) }</td>
								<td>{ fmt( r.impressions ) }</td>
								<td>{ fmt( r.position, 1 ) }</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
		</div>
	);
}

const METRICS = () => [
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

/**
 * Report view.
 *
 * @param {Object}   props        Props.
 * @param {Object}   props.status Status.
 * @param {Function} props.update Status setter.
 * @return {Element} Element.
 */
function Report( { status, update } ) {
	const [ days, setDays ] = useState( 28 );
	const [ metric, setMetric ] = useState( 'clicks' );
	const [ report, setReport ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ loading, setLoading ] = useState( false );

	const load = useCallback(
		( refresh = false ) => {
			if ( ! status.property ) {
				return;
			}
			setLoading( true );
			setError( '' );
			apiFetch( {
				path: addQueryArgs( '/pbseo/v1/gsc/report', {
					days,
					refresh: refresh ? 1 : undefined,
				} ),
			} )
				.then( setReport )
				.catch( ( e ) => setError( e.message ) )
				.finally( () => setLoading( false ) );
		},
		[ days, status.property ]
	);
	useEffect( () => load(), [ load ] );

	const points = useMemo(
		() =>
			( report?.daily || [] ).map( ( d ) => ( {
				date: d.date,
				value:
					metric === 'ctr'
						? d.impressions
							? ( d.clicks / d.impressions ) * 100
							: 0
						: d[ metric ],
			} ) ),
		[ report, metric ]
	);

	const disconnect = () =>
		apiFetch( { path: '/pbseo/v1/gsc/disconnect', method: 'POST' } ).then(
			update
		);
	const setProperty = ( property ) =>
		apiFetch( {
			path: '/pbseo/v1/gsc/property',
			method: 'POST',
			data: { property },
		} )
			.then( update )
			.catch( ( e ) => setError( e.message ) );

	const current = METRICS().find( ( m ) => m.key === metric );

	return (
		<>
			<Section
				title={ __( 'Search Console', 'polar-bear-seo-tool' ) }
				description={
					status.email
						? sprintf(
								/* translators: %s: Google account email. */
								__(
									'Connected as %s. Data is read from Google and kept on your site for up to 6 hours.',
									'polar-bear-seo-tool'
								),
								status.email
						  )
						: __(
								'Connected. Data is read from Google and kept on your site for up to 6 hours.',
								'polar-bear-seo-tool'
						  )
				}
				actions={
					<Button
						variant="tertiary"
						isDestructive
						onClick={ disconnect }
					>
						{ __( 'Disconnect', 'polar-bear-seo-tool' ) }
					</Button>
				}
			>
				<Row label={ __( 'Property', 'polar-bear-seo-tool' ) }>
					<SelectControl
						__nextHasNoMarginBottom
						value={ status.property }
						options={ [
							...( status.property
								? []
								: [
										{
											value: '',
											label: __(
												'Choose…',
												'polar-bear-seo-tool'
											),
										},
								  ] ),
							...( status.sites || [] ).map( ( s ) => ( {
								value: s.url,
								label: s.url,
							} ) ),
						] }
						onChange={ setProperty }
					/>
					{ ! ( status.sites || [] ).length && (
						<p className="pbseo-muted">
							{ __(
								'This Google account has no Search Console properties. Add and verify your site in Search Console, or connect another account.',
								'polar-bear-seo-tool'
							) }
						</p>
					) }
				</Row>
			</Section>

			{ status.property && (
				<Section>
					<div className="pbseo-gsc-toolbar">
						<div
							className="pbseo-gsc-range"
							role="group"
							aria-label={ __(
								'Date range',
								'polar-bear-seo-tool'
							) }
						>
							{ [ 7, 28, 90 ].map( ( d ) => (
								<Button
									key={ d }
									size="small"
									variant={
										d === days ? 'primary' : 'tertiary'
									}
									aria-pressed={ d === days }
									onClick={ () => setDays( d ) }
								>
									{ sprintf(
										/* translators: %d: number of days. */
										__( '%d days', 'polar-bear-seo-tool' ),
										d
									) }
								</Button>
							) ) }
						</div>
						<Button
							variant="tertiary"
							size="small"
							onClick={ () => load( true ) }
							disabled={ loading }
						>
							{ __( 'Refresh', 'polar-bear-seo-tool' ) }
						</Button>
					</div>

					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }
					{ loading && ! report && <Spinner /> }
					{ report && (
						<>
							<div className="pbseo-gsc-kpis">
								{ METRICS().map( ( m ) => {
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
										<button
											type="button"
											key={ m.key }
											className={ `pbseo-gsc-kpi${
												metric === m.key
													? ' is-active'
													: ''
											}` }
											onClick={ () => setMetric( m.key ) }
											aria-pressed={ metric === m.key }
										>
											<span className="pbseo-gsc-kpi__label">
												{ m.label }
											</span>
											<span className="pbseo-gsc-kpi__value">
												{ fmt( now, m.digits ) }
												{ m.suffix || '' }
											</span>
											{ change !== null && (
												<span
													className={ `pbseo-gsc-kpi__change ${
														good
															? 'is-good'
															: 'is-bad'
													}` }
												>
													{ change > 0 ? '▲' : '▼' }{ ' ' }
													{ fmt(
														Math.abs( change ),
														1
													) }
													%
												</span>
											) }
										</button>
									);
								} ) }
							</div>
							<LineChart
								points={ points }
								invert={ !! current.lowerIsBetter }
								label={ current.label }
								digits={ current.digits }
							/>
							<p className="pbseo-muted">
								{ sprintf(
									/* translators: 1: start date, 2: end date. */
									__(
										'%1$s to %2$s, compared with the period before. Google shows data with about 2 days delay.',
										'polar-bear-seo-tool'
									),
									report.range.start,
									report.range.end
								) }
							</p>
							<div className="pbseo-gsc-tables">
								<TopTable
									title={ __(
										'Top queries',
										'polar-bear-seo-tool'
									) }
									rows={ report.queries }
									kind="query"
								/>
								<TopTable
									title={ __(
										'Top pages',
										'polar-bear-seo-tool'
									) }
									rows={ report.pages }
									kind="page"
								/>
							</div>
						</>
					) }
				</Section>
			) }
		</>
	);
}

export default function SearchConsole() {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const result = new URLSearchParams( window.location.search ).get( 'gsc' );
	const notice = result ? RESULTS[ result ] || [ 'error', result ] : null;

	useEffect( () => {
		apiFetch( { path: '/pbseo/v1/gsc' } )
			.then( setStatus )
			.catch( ( e ) => setError( e.message ) );
	}, [] );

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	if ( ! status ) {
		return <Spinner />;
	}
	return (
		<>
			{ notice && (
				<Notice status={ notice[ 0 ] } isDismissible={ false }>
					{ notice[ 1 ] }
				</Notice>
			) }
			{ status.error && (
				<Notice status="error" isDismissible={ false }>
					{ status.error }
				</Notice>
			) }
			{ status.connected ? (
				<Report status={ status } update={ setStatus } />
			) : (
				<Setup status={ status } update={ setStatus } />
			) }
		</>
	);
}
