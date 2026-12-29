/**
 * Import from other SEO plugins (shown on the Tools page).
 */

import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

import { Section } from '../../common/components';

/**
 * Labels per import step.
 *
 * @return {Object} Step => label.
 */
function stepLabels() {
	return {
		settings: __( 'Settings', 'polar-bear-seo-tool' ),
		posts: __( 'Posts and pages', 'polar-bear-seo-tool' ),
		terms: __( 'Categories and tags', 'polar-bear-seo-tool' ),
		users: __( 'Authors', 'polar-bear-seo-tool' ),
		redirects: __( 'Redirects', 'polar-bear-seo-tool' ),
	};
}

/**
 * One source with step choices and progress.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.source   Detected source.
 * @param {boolean}  props.disabled Whether importing is blocked.
 * @param {Function} props.onDone   Called with the final state.
 * @param {boolean}  props.busy     Another import is running.
 * @param {Function} props.setBusy  Marks an import as running.
 */
function SourceCard( { source, disabled, onDone, busy, setBusy } ) {
	const labels = stepLabels();
	const available = Object.keys( labels ).filter(
		( step ) => source.counts[ step ] > 0
	);
	const [ steps, setSteps ] = useState( available );
	const [ overwrite, setOverwrite ] = useState( false );
	const [ state, setState ] = useState( null );
	const [ error, setError ] = useState( null );

	const run = async () => {
		setBusy( true );
		setError( null );
		try {
			let current = await apiFetch( {
				path: '/pbseo/v1/import',
				method: 'POST',
				data: { source: source.id, steps, overwrite },
			} );
			setState( current );
			while ( ! current.done ) {
				current = await apiFetch( {
					path: '/pbseo/v1/import/continue',
					method: 'POST',
					data: { state: current },
				} );
				setState( current );
			}
			onDone( current );
		} catch ( e ) {
			setError( e.message );
		}
		setBusy( false );
	};

	const running = state && ! state.done && busy;

	return (
		<div className="pbseo-import">
			<div className="pbseo-import__head">
				<h3>{ source.label }</h3>
				<Button
					variant="primary"
					onClick={ run }
					disabled={ disabled || busy || ! steps.length }
					isBusy={ running }
				>
					{ running
						? __( 'Importing…', 'polar-bear-seo-tool' )
						: sprintf(
								/* translators: %s: plugin name, e.g. Rank Math. */
								__( 'Import from %s', 'polar-bear-seo-tool' ),
								source.label
						  ) }
				</Button>
			</div>
			<div className="pbseo-checkgrid">
				{ available.map( ( step ) => (
					<CheckboxControl
						key={ step }
						__nextHasNoMarginBottom
						label={
							'settings' === step
								? labels[ step ]
								: `${ labels[ step ] } (${ source.counts[ step ] })`
						}
						checked={ steps.includes( step ) }
						disabled={ busy }
						onChange={ ( v ) =>
							setSteps(
								v
									? available.filter(
											( s ) =>
												s === step ||
												steps.includes( s )
									  )
									: steps.filter( ( s ) => s !== step )
							)
						}
					/>
				) ) }
			</div>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Overwrite values already set in this plugin',
					'polar-bear-seo-tool'
				) }
				help={
					overwrite
						? __(
								'Imported values replace what you already entered here.',
								'polar-bear-seo-tool'
						  )
						: __(
								'Only empty fields and settings still at their defaults are filled.',
								'polar-bear-seo-tool'
						  )
				}
				checked={ overwrite }
				disabled={ busy }
				onChange={ setOverwrite }
			/>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ state && (
				<div className="pbseo-import__result" aria-live="polite">
					{ running && <Spinner /> }
					<ul>
						{ state.steps.map( ( step ) => (
							<li key={ step }>
								<span>{ labels[ step ] }</span>
								<strong>
									{ state.done ||
									state.steps.indexOf( step ) <
										state.steps.indexOf( state.step )
										? '✓ '
										: '' }
									{ state.stats[ step ] || 0 }
								</strong>
							</li>
						) ) }
					</ul>
					{ state.done && state.skipped > 0 && (
						<p className="pbseo-muted">
							{ sprintf(
								/* translators: %d: number of items. */
								__(
									'%d items had nothing new to import or already existed.',
									'polar-bear-seo-tool'
								),
								state.skipped
							) }
						</p>
					) }
					{ state.errors?.length > 0 && (
						<details>
							<summary>
								{ sprintf(
									/* translators: %d: number of errors. */
									__(
										'%d redirects could not be imported',
										'polar-bear-seo-tool'
									),
									state.errors.length
								) }
							</summary>
							<ul>
								{ state.errors.map( ( text, i ) => (
									<li key={ i }>
										<code>{ text }</code>
									</li>
								) ) }
							</ul>
						</details>
					) }
				</div>
			) }
		</div>
	);
}

export default function ImportSection( { dirty, reload } ) {
	const [ sources, setSources ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ finished, setFinished ] = useState( false );

	useEffect( () => {
		apiFetch( { path: '/pbseo/v1/import' } )
			.then( ( result ) => setSources( result.sources ) )
			// Only administrators can import; others do not see the section.
			.catch( () => setSources( false ) );
	}, [] );

	if ( false === sources ) {
		return null;
	}

	return (
		<Section
			title={ __( 'Import SEO data', 'polar-bear-seo-tool' ) }
			description={ __(
				'Copy titles, descriptions, focus keywords, robots, social data, schema, settings and redirects from another SEO plugin. Nothing is deleted from that plugin, and it can be deactivated before you import.',
				'polar-bear-seo-tool'
			) }
		>
			{ ! sources && (
				<div className="pbseo-loading">
					<Spinner />
				</div>
			) }
			{ sources && sources.length === 0 && (
				<p className="pbseo-empty">
					{ __(
						'No data from Rank Math, Yoast SEO, SEOPress or All in One SEO was found on this site.',
						'polar-bear-seo-tool'
					) }
				</p>
			) }
			{ dirty && sources?.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'Save or discard your unsaved changes before importing.',
						'polar-bear-seo-tool'
					) }
				</Notice>
			) }
			{ finished && (
				<Notice
					status="success"
					onRemove={ () => setFinished( false ) }
				>
					{ __(
						'Import finished. Check a few pages, then deactivate the other SEO plugin so only one plugin prints tags.',
						'polar-bear-seo-tool'
					) }
				</Notice>
			) }
			{ sources?.map( ( source ) => (
				<SourceCard
					key={ source.id }
					source={ source }
					disabled={ dirty }
					busy={ busy }
					setBusy={ setBusy }
					onDone={ ( state ) => {
						setFinished( true );
						if ( state.steps.includes( 'settings' ) ) {
							reload();
						}
					} }
				/>
			) ) }
		</Section>
	);
}
