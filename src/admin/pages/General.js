/**
 * General: separator, site identity (knowledge graph), social and verification.
 */

import { __ } from '@wordpress/i18n';
import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

import { ImageField, Row, Section } from '../../common/components';

const SEPARATORS = [ '-', '–', '—', '|', '·', '•', '»', '~', '›', '⋆', '/' ];

/**
 * Attachment URL from an ID.
 *
 * @param {number} id Attachment ID.
 * @return {string} URL.
 */
function useMediaUrl( id ) {
	return useSelect(
		( select ) =>
			id ? select( coreStore ).getMedia( id )?.source_url || '' : '',
		[ id ]
	);
}

export default function General( { data, settings, set } ) {
	const g = settings.general || {};
	const logoUrl = useMediaUrl( g.entity_logo );
	const imageUrl = useMediaUrl( g.default_image );
	const profiles = g.social_profiles?.length ? g.social_profiles : [ '' ];
	const verification = g.verification || {};

	const setProfile = ( index, value ) => {
		const next = [ ...profiles ];
		next[ index ] = value;
		set( 'general.social_profiles', next );
	};

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'General', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Who the site belongs to, how titles are separated and how links look when shared.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			<Section
				title={ __( 'Title separator', 'polar-bear-seo-tool' ) }
				description={ __(
					'Used by the separator variable between parts of a title.',
					'polar-bear-seo-tool'
				) }
			>
				<div
					className="pbseo-chips"
					role="radiogroup"
					aria-label={ __(
						'Title separator',
						'polar-bear-seo-tool'
					) }
				>
					{ SEPARATORS.map( ( sep ) => (
						<button
							type="button"
							role="radio"
							aria-checked={ g.separator === sep }
							key={ sep }
							className={
								'pbseo-chip' +
								( g.separator === sep ? ' is-selected' : '' )
							}
							onClick={ () => set( 'general.separator', sep ) }
						>
							{ sep }
						</button>
					) ) }
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						className="pbseo-chips__custom"
						label={ __( 'Custom', 'polar-bear-seo-tool' ) }
						value={
							SEPARATORS.includes( g.separator )
								? ''
								: g.separator
						}
						onChange={ ( value ) =>
							value && set( 'general.separator', value )
						}
						maxLength={ 5 }
					/>
				</div>
				<p className="pbseo-example">
					{ __( 'Example:', 'polar-bear-seo-tool' ) }{ ' ' }
					<strong>{ `${ __( 'Post title', 'polar-bear-seo-tool' ) } ${
						g.separator
					} ${ data.siteName }` }</strong>
				</p>
			</Section>

			<Section
				title={ __( 'Site identity', 'polar-bear-seo-tool' ) }
				description={ __(
					'Shown to search engines as the publisher of the site (knowledge graph).',
					'polar-bear-seo-tool'
				) }
			>
				<Row
					label={ __(
						'This site represents',
						'polar-bear-seo-tool'
					) }
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ g.entity_type }
						options={ [
							{
								value: 'organization',
								label: __(
									'An organization or business',
									'polar-bear-seo-tool'
								),
							},
							{
								value: 'person',
								label: __( 'A person', 'polar-bear-seo-tool' ),
							},
						] }
						onChange={ ( value ) =>
							set( 'general.entity_type', value )
						}
					/>
				</Row>
				<Row
					label={ __( 'Name', 'polar-bear-seo-tool' ) }
					help={ __( 'Empty = site title', 'polar-bear-seo-tool' ) }
				>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ g.entity_name }
						placeholder={ data.siteName }
						onChange={ ( value ) =>
							set( 'general.entity_name', value )
						}
					/>
				</Row>
				<Row
					label={ __( 'Logo', 'polar-bear-seo-tool' ) }
					help={ __(
						'Square, at least 112×112 px. Empty = theme logo',
						'polar-bear-seo-tool'
					) }
				>
					<ImageField
						value={ g.entity_logo }
						url={ logoUrl }
						onChange={ ( id ) => set( 'general.entity_logo', id ) }
					/>
				</Row>
				<Row
					label={ __( 'Social profiles', 'polar-bear-seo-tool' ) }
					help={ __(
						'Full URLs of the official profiles',
						'polar-bear-seo-tool'
					) }
				>
					<div className="pbseo-list">
						{ profiles.map( ( url, index ) => (
							<div className="pbseo-list__item" key={ index }>
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									type="url"
									value={ url }
									placeholder="https://"
									label={ __(
										'Profile URL',
										'polar-bear-seo-tool'
									) }
									hideLabelFromVision
									onChange={ ( value ) =>
										setProfile( index, value )
									}
								/>
								<Button
									size="small"
									icon="no-alt"
									label={ __(
										'Remove',
										'polar-bear-seo-tool'
									) }
									onClick={ () =>
										set(
											'general.social_profiles',
											profiles.filter(
												( _, i ) => i !== index
											)
										)
									}
								/>
							</div>
						) ) }
						<Button
							variant="secondary"
							size="compact"
							onClick={ () =>
								set( 'general.social_profiles', [
									...profiles,
									'',
								] )
							}
						>
							{ __( 'Add profile', 'polar-bear-seo-tool' ) }
						</Button>
					</div>
				</Row>
				<Row
					label={ __(
						'Site search in results',
						'polar-bear-seo-tool'
					) }
					help={ __(
						'Adds a SearchAction to the WebSite schema',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Enabled', 'polar-bear-seo-tool' ) }
						checked={ !! settings.schema?.website_search_action }
						onChange={ ( value ) =>
							set( 'schema.website_search_action', value )
						}
					/>
				</Row>
			</Section>

			<Section
				title={ __( 'Social sharing', 'polar-bear-seo-tool' ) }
				description={ __(
					'Defaults for Facebook, LinkedIn, X and messaging apps when a page has no image or values of its own.',
					'polar-bear-seo-tool'
				) }
			>
				<Row
					label={ __( 'Default share image', 'polar-bear-seo-tool' ) }
					help={ __(
						'1200×630 px recommended',
						'polar-bear-seo-tool'
					) }
				>
					<ImageField
						value={ g.default_image }
						url={ imageUrl }
						onChange={ ( id ) =>
							set( 'general.default_image', id )
						}
					/>
				</Row>
				<Row label={ __( 'X card type', 'polar-bear-seo-tool' ) }>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ g.twitter_card }
						options={ [
							{
								value: 'summary_large_image',
								label: __(
									'Large image',
									'polar-bear-seo-tool'
								),
							},
							{
								value: 'summary',
								label: __(
									'Small image',
									'polar-bear-seo-tool'
								),
							},
						] }
						onChange={ ( value ) =>
							set( 'general.twitter_card', value )
						}
					/>
				</Row>
				<Row label={ __( 'X username', 'polar-bear-seo-tool' ) }>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ g.twitter_site }
						placeholder="@username"
						onChange={ ( value ) =>
							set( 'general.twitter_site', value )
						}
					/>
				</Row>
				<Row
					label={ __( 'Facebook app ID', 'polar-bear-seo-tool' ) }
					help={ __( 'Optional', 'polar-bear-seo-tool' ) }
				>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ g.facebook_app_id }
						onChange={ ( value ) =>
							set( 'general.facebook_app_id', value )
						}
					/>
				</Row>
			</Section>

			<Section
				title={ __(
					'Search engine verification',
					'polar-bear-seo-tool'
				) }
				description={ __(
					'Paste only the code from the verification meta tag (the content value), not the whole tag.',
					'polar-bear-seo-tool'
				) }
			>
				{ [
					[ 'google', 'Google Search Console' ],
					[ 'bing', 'Bing Webmaster Tools' ],
					[ 'yandex', 'Yandex Webmaster' ],
					[ 'baidu', 'Baidu Webmaster Tools' ],
					[ 'pinterest', 'Pinterest' ],
					[ 'norton', 'Norton Safe Web' ],
				].map( ( [ key, label ] ) => (
					<Row key={ key } label={ label }>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							value={ verification[ key ] || '' }
							onChange={ ( value ) =>
								set(
									`general.verification.${ key }`,
									value
										.replace(
											/.*content=["']([^"']+)["'].*/i,
											'$1'
										)
										.trim()
								)
							}
						/>
					</Row>
				) ) }
			</Section>
		</>
	);
}
