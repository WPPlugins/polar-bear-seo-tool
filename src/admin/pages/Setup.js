/**
 * First-run setup wizard: import, who the site is, social profiles, features.
 * Uses the same settings draft as every page and saves at the end.
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	RadioControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { useState } from '@wordpress/element';

import { ImageField, Row, Section } from '../../common/components';
import ImportSection from './Import';

export default function Setup( {
	data,
	settings,
	set,
	save,
	saving,
	dirty,
	reload,
	go,
} ) {
	const [ step, setStep ] = useState( 0 );
	const g = settings.general || {};
	const modules = settings.modules || {};
	const logoUrl = useSelect(
		( select ) =>
			g.entity_logo
				? select( coreStore ).getMedia( g.entity_logo )?.source_url ||
				  ''
				: '',
		[ g.entity_logo ]
	);

	const features = [
		[
			'sitemap',
			__( 'XML sitemap', 'polar-bear-seo-tool' ),
			__( 'Lists your pages for search engines.', 'polar-bear-seo-tool' ),
		],
		[
			'redirections',
			__( 'Redirects', 'polar-bear-seo-tool' ),
			__(
				'Sends old addresses to new ones; changed post URLs are redirected automatically.',
				'polar-bear-seo-tool'
			),
		],
		[
			'monitor_404',
			__( '404 monitor', 'polar-bear-seo-tool' ),
			__(
				'Records addresses that were not found.',
				'polar-bear-seo-tool'
			),
		],
		[
			'link_counter',
			__( 'Link counter', 'polar-bear-seo-tool' ),
			__(
				'Counts internal links and finds orphan pages.',
				'polar-bear-seo-tool'
			),
		],
		[
			'image_seo',
			__( 'Image SEO', 'polar-bear-seo-tool' ),
			__( 'Adds missing image ALT text.', 'polar-bear-seo-tool' ),
		],
		[
			'breadcrumbs',
			__( 'Breadcrumbs', 'polar-bear-seo-tool' ),
			__(
				'Breadcrumbs block, shortcode and structured data.',
				'polar-bear-seo-tool'
			),
		],
		[
			'local_seo',
			__( 'Local SEO', 'polar-bear-seo-tool' ),
			__(
				'For businesses with an address customers visit.',
				'polar-bear-seo-tool'
			),
		],
		[
			'instant_indexing',
			__( 'Instant indexing', 'polar-bear-seo-tool' ),
			__(
				'Sends new pages to Bing and Yandex (IndexNow) when published.',
				'polar-bear-seo-tool'
			),
		],
		...( data.wooActive
			? [
					[
						'woocommerce',
						__( 'WooCommerce', 'polar-bear-seo-tool' ),
						__( 'Product rich results.', 'polar-bear-seo-tool' ),
					],
			  ]
			: [] ),
	];

	const steps = [
		{
			title: __( 'Bring your SEO data', 'polar-bear-seo-tool' ),
			body: (
				<>
					<p className="pbseo-setup__lead">
						{ __(
							'If you used another SEO plugin, import its titles, descriptions, settings and redirects first. You can also do this later under Tools.',
							'polar-bear-seo-tool'
						) }
					</p>
					<ImportSection dirty={ dirty } reload={ reload } />
				</>
			),
		},
		{
			title: __( 'Who runs this site?', 'polar-bear-seo-tool' ),
			body: (
				<Section
					description={ __(
						'Search engines use this for the knowledge panel and structured data.',
						'polar-bear-seo-tool'
					) }
				>
					<Row label={ __( 'This site is', 'polar-bear-seo-tool' ) }>
						<RadioControl
							selected={ g.entity_type || 'organization' }
							options={ [
								{
									value: 'organization',
									label: __(
										'A company or organization',
										'polar-bear-seo-tool'
									),
								},
								{
									value: 'person',
									label: __(
										'A person',
										'polar-bear-seo-tool'
									),
								},
							] }
							onChange={ ( v ) =>
								set( 'general.entity_type', v )
							}
						/>
					</Row>
					<Row label={ __( 'Name', 'polar-bear-seo-tool' ) }>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							value={ g.entity_name || '' }
							placeholder={ data.siteName }
							onChange={ ( v ) =>
								set( 'general.entity_name', v )
							}
						/>
					</Row>
					<Row
						label={
							g.entity_type === 'person'
								? __( 'Photo', 'polar-bear-seo-tool' )
								: __( 'Logo', 'polar-bear-seo-tool' )
						}
						help={ __(
							'Square, at least 112×112 px.',
							'polar-bear-seo-tool'
						) }
					>
						<ImageField
							value={ g.entity_logo }
							url={ logoUrl }
							onChange={ ( id ) =>
								set( 'general.entity_logo', id )
							}
						/>
					</Row>
				</Section>
			),
		},
		{
			title: __( 'Social profiles', 'polar-bear-seo-tool' ),
			body: (
				<Section
					description={ __(
						'Links to your official profiles tie them to your site in search. One per line; leave empty if you have none.',
						'polar-bear-seo-tool'
					) }
				>
					<Row label={ __( 'Profile URLs', 'polar-bear-seo-tool' ) }>
						<textarea
							className="pbseo-setup__profiles"
							rows={ 5 }
							value={ ( g.social_profiles || [] ).join( '\n' ) }
							placeholder="https://www.instagram.com/…"
							onChange={ ( e ) =>
								set(
									'general.social_profiles',
									e.target.value.split( '\n' )
								)
							}
						/>
					</Row>
					<Row
						label={ __(
							'X (Twitter) username',
							'polar-bear-seo-tool'
						) }
					>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							value={ g.twitter_site || '' }
							placeholder="@example"
							onChange={ ( v ) =>
								set( 'general.twitter_site', v )
							}
						/>
					</Row>
				</Section>
			),
		},
		{
			title: __( 'Choose features', 'polar-bear-seo-tool' ),
			body: (
				<Section
					description={ __(
						'Turn on what you need; everything can be changed later on the dashboard.',
						'polar-bear-seo-tool'
					) }
				>
					{ features.map( ( [ id, label, help ] ) => (
						<Row key={ id } label={ label } help={ help }>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __( 'On', 'polar-bear-seo-tool' ) }
								checked={ !! modules[ id ] }
								onChange={ ( v ) =>
									set( `modules.${ id }`, v )
								}
							/>
						</Row>
					) ) }
				</Section>
			),
		},
	];

	const last = step === steps.length - 1;
	const finish = () => {
		set( 'general.setup_done', true );
		save( { 'general.setup_done': true } );
		go( 'audit' );
	};

	return (
		<div className="pbseo-setup">
			<header className="pbseo-page-header">
				<p className="pbseo-muted">
					{ sprintf(
						/* translators: 1: current step, 2: number of steps. */
						__(
							'Setup – step %1$d of %2$d',
							'polar-bear-seo-tool'
						),
						step + 1,
						steps.length
					) }
				</p>
				<h1>{ steps[ step ].title }</h1>
			</header>
			<ol className="pbseo-setup__dots" aria-hidden="true">
				{ steps.map( ( s, i ) => (
					<li
						key={ i }
						className={ i <= step ? 'is-done' : undefined }
					/>
				) ) }
			</ol>

			{ steps[ step ].body }

			<div className="pbseo-button-row pbseo-setup__nav">
				{ step > 0 && (
					<Button
						variant="secondary"
						onClick={ () => setStep( step - 1 ) }
					>
						{ __( 'Back', 'polar-bear-seo-tool' ) }
					</Button>
				) }
				{ ! last && (
					<Button
						variant="primary"
						onClick={ () => setStep( step + 1 ) }
					>
						{ __( 'Continue', 'polar-bear-seo-tool' ) }
					</Button>
				) }
				{ last && (
					<Button
						variant="primary"
						isBusy={ saving }
						disabled={ saving }
						onClick={ finish }
					>
						{ __(
							'Save and check my site',
							'polar-bear-seo-tool'
						) }
					</Button>
				) }
				<Button variant="tertiary" onClick={ () => go( 'dashboard' ) }>
					{ __( 'Skip setup', 'polar-bear-seo-tool' ) }
				</Button>
			</div>
		</div>
	);
}
