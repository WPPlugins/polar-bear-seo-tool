/**
 * Site audit: site-wide checks with a score and fix links.
 */

import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

import { Section } from '../../common/components';

const ORDER = { fail: 0, warning: 1, info: 2, pass: 3 };

export default function Audit( { go } ) {
	const [ result, setResult ] = useState( undefined );
	const [ running, setRunning ] = useState( false );
	const [ error, setError ] = useState( null );

	const run = () => {
		setRunning( true );
		setError( null );
		apiFetch( { path: '/pbseo/v1/audit', method: 'POST' } )
			.then( setResult )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setRunning( false ) );
	};

	useEffect( () => {
		apiFetch( { path: '/pbseo/v1/audit' } )
			.then( ( last ) => ( last ? setResult( last ) : run() ) )
			.catch( ( e ) => setError( e.message ) );
	}, [] );

	const labels = {
		fail: __( 'Fix', 'polar-bear-seo-tool' ),
		warning: __( 'Improve', 'polar-bear-seo-tool' ),
		info: __( 'Note', 'polar-bear-seo-tool' ),
		pass: __( 'Good', 'polar-bear-seo-tool' ),
	};
	const checks = [ ...( result?.checks || [] ) ].sort(
		( a, b ) => ORDER[ a.status ] - ORDER[ b.status ]
	);
	const level = ( score ) => {
		if ( score >= 80 ) {
			return 'good';
		}
		return score >= 50 ? 'ok' : 'bad';
	};

	const fixLink = ( fix ) => {
		if ( ! fix ) {
			return null;
		}
		if ( fix.startsWith( '#/' ) ) {
			return (
				<Button variant="link" onClick={ () => go( fix.slice( 2 ) ) }>
					{ __( 'Open settings', 'polar-bear-seo-tool' ) }
				</Button>
			);
		}
		return <a href={ fix }>{ __( 'Open', 'polar-bear-seo-tool' ) }</a>;
	};

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Site Audit', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Checks the settings and content that affect the whole site in search. Nothing is sent outside your site.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>
			{ error && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			{ result === undefined && <Spinner /> }
			{ result && (
				<Section>
					<div className="pbseo-audit-head">
						<div
							className={ `pbseo-audit-score is-${ level(
								result.score
							) }` }
						>
							<strong>{ result.score }</strong>
							<span>/100</span>
						</div>
						<div>
							<p>
								{ sprintf(
									/* translators: 1: failed checks, 2: checks to improve, 3: passed checks. */
									__(
										'%1$d to fix, %2$d to improve, %3$d passed.',
										'polar-bear-seo-tool'
									),
									checks.filter(
										( c ) => c.status === 'fail'
									).length,
									checks.filter(
										( c ) => c.status === 'warning'
									).length,
									checks.filter(
										( c ) => c.status === 'pass'
									).length
								) }
							</p>
							<p className="pbseo-muted">
								{ sprintf(
									/* translators: %s: date and time. */
									__( 'Last run: %s', 'polar-bear-seo-tool' ),
									new Date( result.time ).toLocaleString()
								) }
							</p>
							<Button
								variant="primary"
								onClick={ run }
								isBusy={ running }
								disabled={ running }
							>
								{ __( 'Run again', 'polar-bear-seo-tool' ) }
							</Button>
						</div>
					</div>
				</Section>
			) }
			{ result && (
				<Section title={ __( 'Checks', 'polar-bear-seo-tool' ) }>
					<ul className="pbseo-audit-list">
						{ checks.map( ( c ) => (
							<li key={ c.id } className={ `is-${ c.status }` }>
								<span className="pbseo-audit-badge">
									{ labels[ c.status ] }
								</span>
								<div>
									<strong>{ c.label }</strong>
									<p>{ c.message }</p>
									{ c.status !== 'pass' && fixLink( c.fix ) }
								</div>
							</li>
						) ) }
					</ul>
				</Section>
			) }
		</>
	);
}
