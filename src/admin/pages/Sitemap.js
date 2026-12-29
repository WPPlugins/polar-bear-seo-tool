/**
 * Sitemap settings: which content is listed, links per file, images, exclusions.
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	CheckboxControl,
	ExternalLink,
	Notice,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import { Row, Section } from '../../common/components';

/**
 * Adds or removes a name from an exclusion list.
 *
 * @param {string[]} list     Current list.
 * @param {string}   name     Name.
 * @param {boolean}  included Whether it should be in the sitemap.
 * @return {string[]} New list.
 */
function toggleExcluded( list, name, included ) {
	const set = new Set( list || [] );
	if ( included ) {
		set.delete( name );
	} else {
		set.add( name );
	}
	return [ ...set ];
}

/**
 * Checkbox list of post types or taxonomies.
 *
 * @param {Object}   props
 * @param {Array}    props.items    Items with name, label, saved.
 * @param {string[]} props.excluded Excluded names.
 * @param {Function} props.onChange Receives the new exclusion list.
 * @return {Element} List.
 */
function TypeList( { items, excluded, onChange } ) {
	return (
		<div className="pbseo-checkgrid">
			{ items.map( ( item ) => {
				const noindex = ( item.saved?.robots || [] ).includes(
					'noindex'
				);
				return (
					<CheckboxControl
						__nextHasNoMarginBottom
						key={ item.name }
						label={ item.label }
						help={
							noindex
								? __(
										'Set to noindex under Titles & Meta, so it is left out.',
										'polar-bear-seo-tool'
								  )
								: item.name
						}
						checked={
							! noindex && ! excluded.includes( item.name )
						}
						disabled={ noindex }
						onChange={ ( checked ) =>
							onChange(
								toggleExcluded( excluded, item.name, checked )
							)
						}
					/>
				);
			} ) }
		</div>
	);
}

export default function Sitemap( { data, settings, set, objects } ) {
	const s = settings.sitemap || {};
	const info = data.sitemap || {};
	const enabled = !! settings.modules?.sitemap;
	const withSaved = ( list, kind ) =>
		( list || [] ).map( ( item ) => ( {
			...item,
			saved: objects?.[ kind ]?.[ item.name ] || item.saved,
		} ) );

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Sitemap', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'An XML sitemap lists the pages search engines should crawl. It updates by itself when you publish or change content.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ data.bridge?.active && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Bridge mode is on, so the other SEO plugin’s sitemap is used and these settings have no effect.',
						'polar-bear-seo-tool'
					) }
				</Notice>
			) }

			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The sitemap module is off.',
						'polar-bear-seo-tool'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => set( 'modules.sitemap', true ) }
					>
						{ __( 'Turn it on', 'polar-bear-seo-tool' ) }
					</Button>
				</Notice>
			) }

			<Section
				title={ __( 'Your sitemap', 'polar-bear-seo-tool' ) }
				description={ __(
					'Submit this address in Google Search Console and Bing Webmaster Tools. It is also listed in robots.txt.',
					'polar-bear-seo-tool'
				) }
			>
				<div className="pbseo-sitemap-url">
					<code>{ info.url }</code>
					<ExternalLink href={ info.url }>
						{ __( 'Open', 'polar-bear-seo-tool' ) }
					</ExternalLink>
					<ExternalLink href={ info.robots }>robots.txt</ExternalLink>
				</div>
				{ ! info.permalinks && (
					<p className="pbseo-muted">
						{ __(
							'Your site uses plain permalinks, so the sitemap has a query-string address. Choose another permalink structure for a /sitemap_index.xml address.',
							'polar-bear-seo-tool'
						) }{ ' ' }
						<a href={ info.permalink }>
							{ __(
								'Permalink settings',
								'polar-bear-seo-tool'
							) }
						</a>
					</p>
				) }
				{ ! info.public && (
					<p className="pbseo-warning">
						{ __(
							'“Discourage search engines from indexing this site” is on (Settings › Reading), so the sitemap is not added to robots.txt.',
							'polar-bear-seo-tool'
						) }
					</p>
				) }
			</Section>

			<Section title={ __( 'Options', 'polar-bear-seo-tool' ) }>
				<Row
					label={ __( 'Links per sitemap', 'polar-bear-seo-tool' ) }
					help={ __(
						'Large sites are split into several files. 200 works well for most sites; at most 2000.',
						'polar-bear-seo-tool'
					) }
				>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 10 }
						max={ 2000 }
						value={ s.links_per_sitemap ?? 200 }
						onChange={ ( v ) =>
							set(
								'sitemap.links_per_sitemap',
								parseInt( v, 10 ) || 0
							)
						}
					/>
				</Row>
				<Row
					label={ __( 'Images', 'polar-bear-seo-tool' ) }
					help={ __(
						'Adds the featured image and images in the content, so they can show up in image search.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Include images', 'polar-bear-seo-tool' ) }
						checked={ !! s.include_images }
						onChange={ ( v ) => set( 'sitemap.include_images', v ) }
					/>
				</Row>
				<Row
					label={ __( 'Authors', 'polar-bear-seo-tool' ) }
					help={ __(
						'Lists author archive pages. Leave off on single-author sites.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Include authors', 'polar-bear-seo-tool' ) }
						checked={ !! s.authors }
						disabled={ !! settings.titles?.author_noindex }
						help={
							settings.titles?.author_noindex
								? __(
										'Author archives are noindex under Titles & Meta.',
										'polar-bear-seo-tool'
								  )
								: undefined
						}
						onChange={ ( v ) => set( 'sitemap.authors', v ) }
					/>
				</Row>
				<Row
					label={ __( 'Exclude posts', 'polar-bear-seo-tool' ) }
					help={ __(
						'Post or page IDs, separated by commas. Noindex posts and posts with a canonical URL elsewhere are left out automatically.',
						'polar-bear-seo-tool'
					) }
				>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						placeholder="12, 34"
						value={ s.exclude_posts || '' }
						onChange={ ( v ) => set( 'sitemap.exclude_posts', v ) }
					/>
				</Row>
				<Row
					label={ __( 'Exclude terms', 'polar-bear-seo-tool' ) }
					help={ __(
						'Category or tag IDs, separated by commas.',
						'polar-bear-seo-tool'
					) }
				>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						placeholder="5, 8"
						value={ s.exclude_terms || '' }
						onChange={ ( v ) => set( 'sitemap.exclude_terms', v ) }
					/>
				</Row>
			</Section>

			<Section
				title={ __( 'Post types', 'polar-bear-seo-tool' ) }
				description={ __(
					'Content types listed in the sitemap.',
					'polar-bear-seo-tool'
				) }
			>
				<TypeList
					items={ withSaved( data.postTypes, 'post_types' ) }
					excluded={ s.exclude_post_types || [] }
					onChange={ ( list ) =>
						set( 'sitemap.exclude_post_types', list )
					}
				/>
			</Section>

			<Section
				title={ __( 'Taxonomies', 'polar-bear-seo-tool' ) }
				description={ sprintf(
					/* translators: %s: example taxonomy name. */
					__(
						'Archive pages of categories and other taxonomies. Only terms with published posts are listed (for example %s).',
						'polar-bear-seo-tool'
					),
					__( 'Categories', 'polar-bear-seo-tool' )
				) }
			>
				<TypeList
					items={ withSaved( data.taxonomies, 'taxonomies' ) }
					excluded={ s.exclude_taxonomies || [] }
					onChange={ ( list ) =>
						set( 'sitemap.exclude_taxonomies', list )
					}
				/>
			</Section>
		</>
	);
}
