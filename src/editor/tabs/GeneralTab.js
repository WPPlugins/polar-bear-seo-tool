/**
 * General tab: Google preview, title, description, focus keywords, checks.
 */

import { __, sprintf } from '@wordpress/i18n';
import { Button, FormTokenField, PanelBody } from '@wordpress/components';
import { useState } from '@wordpress/element';

import { config } from '../config';
import { ScoreRing, VariableInput } from '../../common/components';
import { fitWidth, textWidth } from '../../common/text';
import { groupLabel, scoreBand } from '../../analysis';
import { BUILDER_NAMES } from '../../common/builder';

const VARIABLES = {
	title: __( 'Post title', 'polar-bear-seo-tool' ),
	sep: __( 'Separator', 'polar-bear-seo-tool' ),
	sitename: __( 'Site title', 'polar-bear-seo-tool' ),
	sitedesc: __( 'Site tagline', 'polar-bear-seo-tool' ),
	excerpt: __( 'Excerpt or start of the content', 'polar-bear-seo-tool' ),
	category: __( 'Primary category', 'polar-bear-seo-tool' ),
	focuskw: __( 'Focus keyword', 'polar-bear-seo-tool' ),
	currentyear: __( 'Current year', 'polar-bear-seo-tool' ),
	currentmonth: __( 'Current month', 'polar-bear-seo-tool' ),
	date: __( 'Publish date', 'polar-bear-seo-tool' ),
	modified: __( 'Last modified date', 'polar-bear-seo-tool' ),
	name: __( 'Author name', 'polar-bear-seo-tool' ),
};

const TITLE_FONT = '20px Arial, sans-serif';
const DESC_FONT = '14px Arial, sans-serif';
const TITLE_MAX = 600;
const DESC_MAX = 920;

/**
 * Google-like result preview.
 *
 * @param {Object} props             Props.
 * @param          props.title
 * @param          props.description
 * @param          props.permalink
 * @param          props.mobile
 * @return {Element} Preview.
 */
function SerpPreview( { title, description, permalink, mobile } ) {
	let host = '';
	let path = [];
	try {
		const url = new URL( permalink );
		host = url.hostname.replace( /^www\./, '' );
		path = decodeURIComponent( url.pathname )
			.split( '/' )
			.filter( Boolean );
	} catch ( e ) {
		host = '';
	}
	const titleMax = mobile ? 520 : TITLE_MAX;
	const descMax = mobile ? 680 : DESC_MAX;
	return (
		<div
			className={ 'pbseo-serp' + ( mobile ? ' is-mobile' : '' ) }
			dir="auto"
		>
			<div className="pbseo-serp__site">
				<span className="pbseo-serp__favicon" aria-hidden="true">
					{ ( config.siteName || '?' ).slice( 0, 1 ) }
				</span>
				<span className="pbseo-serp__site-text">
					<span className="pbseo-serp__name">
						{ config.siteName }
					</span>
					<span className="pbseo-serp__url" dir="ltr">
						{ [ 'https://' + host, ...path ].join( ' › ' ) }
					</span>
				</span>
			</div>
			<div className="pbseo-serp__title">
				{ fitWidth( title || '', titleMax, TITLE_FONT ) }
			</div>
			<div className="pbseo-serp__desc">
				{ fitWidth( description || '', descMax, DESC_FONT ) }
			</div>
		</div>
	);
}

/**
 * Length meter (pixels and characters).
 *
 * @param {Object} props       Props.
 * @param          props.text
 * @param          props.font
 * @param          props.max
 * @param          props.chars
 * @return {Element} Meter.
 */
function Meter( { text, font, max, chars } ) {
	const width = textWidth( text || '', font );
	const ratio = Math.min( 1, width / max );
	const tooLong = width > max;
	const tooShort = ( text || '' ).length < chars * 0.5;
	const band = tooLong || tooShort ? ( tooLong ? 'bad' : 'ok' ) : 'good';
	return (
		<div className={ `pbseo-meter is-${ band }` }>
			<span
				className="pbseo-meter__bar"
				style={ { width: `${ ratio * 100 }%` } }
			/>
			<span className="pbseo-meter__text">
				{ sprintf(
					/* translators: 1: characters used, 2: recommended characters, 3: pixels used, 4: pixel limit. */
					__(
						'%1$d / %2$d characters · %3$d / %4$d px',
						'polar-bear-seo-tool'
					),
					( text || '' ).length,
					chars,
					Math.round( width ),
					max
				) }
			</span>
		</div>
	);
}

const ICONS = { pass: '✓', warn: '!', fail: '✕' };

export default function GeneralTab( { seo } ) {
	const [ mobile, setMobile ] = useState( false );
	const { analysis, keywords } = seo;
	const band = scoreBand( analysis.score );

	return (
		<>
			<PanelBody className="pbseo-panel">
				<div className="pbseo-score-head">
					<ScoreRing score={ analysis.score } band={ band } />
					<div>
						<strong>
							{ __( 'SEO score', 'polar-bear-seo-tool' ) }
						</strong>
						<span className="pbseo-muted">
							{ analysis.needsKeyword
								? __(
										'Add a focus keyword to start the analysis.',
										'polar-bear-seo-tool'
								  )
								: sprintf(
										/* translators: %d: number of words. */
										__( '%d words', 'polar-bear-seo-tool' ),
										analysis.stats.wordCount
								  ) }
						</span>
					</div>
				</div>

				{ seo.builder?.name && (
					<p className="pbseo-builder-note">
						{ sprintf(
							/* translators: %s: page builder name, e.g. Elementor. */
							__(
								'Content is read from the page as %s builds it.',
								'polar-bear-seo-tool'
							),
							BUILDER_NAMES[ seo.builder.name ] ||
								seo.builder.name
						) }{ ' ' }
						<Button
							variant="link"
							onClick={ seo.builder.refresh }
							disabled={ seo.builder.loading }
						>
							{ seo.builder.loading
								? __( 'Reading…', 'polar-bear-seo-tool' )
								: __( 'Refresh', 'polar-bear-seo-tool' ) }
						</Button>
					</p>
				) }

				<div
					className="pbseo-serp-switch"
					role="group"
					aria-label={ __( 'Preview device', 'polar-bear-seo-tool' ) }
				>
					<Button
						size="small"
						variant={ mobile ? 'tertiary' : 'secondary' }
						onClick={ () => setMobile( false ) }
						aria-pressed={ ! mobile }
					>
						{ __( 'Desktop', 'polar-bear-seo-tool' ) }
					</Button>
					<Button
						size="small"
						variant={ mobile ? 'secondary' : 'tertiary' }
						onClick={ () => setMobile( true ) }
						aria-pressed={ mobile }
					>
						{ __( 'Mobile', 'polar-bear-seo-tool' ) }
					</Button>
				</div>
				<SerpPreview
					title={ seo.resolvedTitle }
					description={ seo.resolvedDescription }
					permalink={ seo.post.permalink }
					mobile={ mobile }
				/>

				<div className="pbseo-field">
					<span className="pbseo-field__label">
						{ __( 'SEO title', 'polar-bear-seo-tool' ) }
					</span>
					<VariableInput
						label={ __( 'SEO title', 'polar-bear-seo-tool' ) }
						value={ seo.meta( 'title' ) }
						placeholder={ config.titleTemplate }
						onChange={ ( v ) => seo.setMeta( 'title', v ) }
						variables={ VARIABLES }
					/>
					<Meter
						text={ seo.resolvedTitle }
						font={ TITLE_FONT }
						max={ TITLE_MAX }
						chars={ 60 }
					/>
				</div>

				<div className="pbseo-field">
					<span className="pbseo-field__label">
						{ __( 'Meta description', 'polar-bear-seo-tool' ) }
					</span>
					<VariableInput
						multiline
						label={ __(
							'Meta description',
							'polar-bear-seo-tool'
						) }
						value={ seo.meta( 'description' ) }
						placeholder={ config.descTemplate }
						onChange={ ( v ) => seo.setMeta( 'description', v ) }
						variables={ VARIABLES }
					/>
					<Meter
						text={ seo.resolvedDescription }
						font={ DESC_FONT }
						max={ DESC_MAX }
						chars={ 160 }
					/>
				</div>

				<div className="pbseo-field">
					<FormTokenField
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Focus keywords', 'polar-bear-seo-tool' ) }
						value={ keywords }
						onChange={ ( tokens ) =>
							seo.setMeta(
								'focus_keywords',
								tokens
									.map( ( t ) =>
										( typeof t === 'string'
											? t
											: t.value
										).trim()
									)
									.filter( Boolean )
							)
						}
						tokenizeOnSpace={ false }
						placeholder={ __(
							'Type and press Enter',
							'polar-bear-seo-tool'
						) }
					/>
					<p className="pbseo-muted">
						{ __(
							'The first keyword is the primary one and is scored; the others are checked for use.',
							'polar-bear-seo-tool'
						) }
					</p>
				</div>
			</PanelBody>

			{ ( analysis.groups || [] ).map( ( group ) => {
				const passed = group.checks.filter(
					( c ) => c.status === 'pass'
				).length;
				const errors = group.checks.length - passed;
				return (
					<PanelBody
						key={ group.id }
						className="pbseo-checks"
						initialOpen={ group.id === 'basic' }
						title={
							<span className="pbseo-checks__title">
								{ groupLabel( group.id ) }
								<span
									className={
										'pbseo-pill' +
										( errors ? ' is-warn' : ' is-good' )
									}
								>
									{ errors
										? sprintf(
												/* translators: %d: number of open items. */
												__(
													'%d to fix',
													'polar-bear-seo-tool'
												),
												errors
										  )
										: __(
												'All good',
												'polar-bear-seo-tool'
										  ) }
								</span>
							</span>
						}
					>
						<ul className="pbseo-checklist">
							{ group.checks.map( ( check ) => (
								<li
									key={ check.id }
									className={ `is-${ check.status }` }
								>
									<span
										className="pbseo-checklist__icon"
										aria-hidden="true"
									>
										{ ICONS[ check.status ] }
									</span>
									<span>{ check.message }</span>
								</li>
							) ) }
						</ul>
					</PanelBody>
				);
			} ) }
		</>
	);
}
