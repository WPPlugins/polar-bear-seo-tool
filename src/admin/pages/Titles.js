/**
 * Titles & Meta: templates and default robots for every kind of page.
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	SelectControl,
	TabPanel,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import {
	Row,
	RobotsControl,
	Section,
	VariableInput,
} from '../../common/components';
import { replaceVariables, sampleContext } from '../../common/variables';

/**
 * Title + description rows with previews.
 *
 * @param {Object} props               Props.
 * @param          props.data
 * @param          props.title
 * @param          props.description
 * @param          props.onTitle
 * @param          props.onDescription
 * @param          props.ctx
 * @return {Element} Rows.
 */
function TemplateRows( {
	data,
	title,
	description,
	onTitle,
	onDescription,
	ctx,
} ) {
	return (
		<>
			<Row
				label={ __( 'Title template', 'polar-bear-seo-tool' ) }
				help={ __(
					'Used when a page has no SEO title of its own',
					'polar-bear-seo-tool'
				) }
			>
				<VariableInput
					label={ __( 'Title template', 'polar-bear-seo-tool' ) }
					value={ title }
					onChange={ onTitle }
					variables={ data.variables }
					preview={ replaceVariables( title, ctx ) }
					limit={ 60 }
				/>
			</Row>
			{ onDescription && (
				<Row
					label={ __(
						'Description template',
						'polar-bear-seo-tool'
					) }
					help={ __(
						'Used when a page has no meta description of its own',
						'polar-bear-seo-tool'
					) }
				>
					<VariableInput
						multiline
						label={ __(
							'Description template',
							'polar-bear-seo-tool'
						) }
						value={ description }
						onChange={ onDescription }
						variables={ data.variables }
						preview={ replaceVariables( description, ctx ) }
						limit={ 160 }
					/>
				</Row>
			) }
		</>
	);
}

export default function Titles( { data, settings, set, objects, setObject } ) {
	const t = settings.titles || {};
	const ctx = sampleContext( {
		siteName: data.siteName,
		siteDesc: data.siteDesc,
		separator: settings.general?.separator,
	} );

	const tabs = [
		{ name: 'home', title: __( 'Homepage', 'polar-bear-seo-tool' ) },
		{ name: 'types', title: __( 'Post types', 'polar-bear-seo-tool' ) },
		{
			name: 'taxonomies',
			title: __( 'Taxonomies', 'polar-bear-seo-tool' ),
		},
		{
			name: 'archives',
			title: __( 'Archives & other pages', 'polar-bear-seo-tool' ),
		},
		{ name: 'robots', title: __( 'Robots', 'polar-bear-seo-tool' ) },
	];

	const schemaOptions = [
		{ value: 'none', label: __( 'None', 'polar-bear-seo-tool' ) },
		{ value: 'WebPage', label: 'WebPage' },
		{ value: 'Article', label: 'Article' },
		{ value: 'BlogPosting', label: 'BlogPosting' },
		{ value: 'NewsArticle', label: 'NewsArticle' },
		{ value: 'TechArticle', label: 'TechArticle' },
	];

	const renderTab = ( tab ) => {
		switch ( tab.name ) {
			case 'home':
				return (
					<Section
						title={ __( 'Homepage', 'polar-bear-seo-tool' ) }
						description={ __(
							'Title and description of the front page.',
							'polar-bear-seo-tool'
						) }
					>
						<TemplateRows
							data={ data }
							ctx={ { ...ctx, title: data.siteName } }
							title={ t.home_title }
							description={ t.home_description }
							onTitle={ ( v ) => set( 'titles.home_title', v ) }
							onDescription={ ( v ) =>
								set( 'titles.home_description', v )
							}
						/>
						<Row label={ __( 'Robots', 'polar-bear-seo-tool' ) }>
							<RobotsControl
								value={ t.home_robots }
								onChange={ ( v ) =>
									set( 'titles.home_robots', v )
								}
							/>
						</Row>
					</Section>
				);
			case 'types':
				return ( data.postTypes || [] ).map( ( type ) => {
					const s = objects.post_types[ type.name ] || type.defaults;
					const change = ( key ) => ( value ) =>
						setObject( 'post_types', type.name, key, value );
					return (
						<Section
							key={ type.name }
							title={ type.label }
							description={ <code>{ type.name }</code> }
						>
							<TemplateRows
								data={ data }
								ctx={ {
									...ctx,
									pt_single: type.label,
									pt_plural: type.label,
								} }
								title={ s.title }
								description={ s.description }
								onTitle={ change( 'title' ) }
								onDescription={ change( 'description' ) }
							/>
							{ type.hasArchive && (
								<Row
									label={ __(
										'Archive title',
										'polar-bear-seo-tool'
									) }
								>
									<VariableInput
										label={ __(
											'Archive title',
											'polar-bear-seo-tool'
										) }
										value={ s.archive_title }
										onChange={ change( 'archive_title' ) }
										variables={ data.variables }
										preview={ replaceVariables(
											s.archive_title,
											{ ...ctx, pt_plural: type.label }
										) }
									/>
								</Row>
							) }
							<Row
								label={ __(
									'Schema type',
									'polar-bear-seo-tool'
								) }
								help={ __(
									'Automatic schema for this post type',
									'polar-bear-seo-tool'
								) }
							>
								<SelectControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									value={ s.schema }
									options={ schemaOptions }
									onChange={ change( 'schema' ) }
								/>
							</Row>
							<Row
								label={ __(
									'Default robots',
									'polar-bear-seo-tool'
								) }
							>
								<RobotsControl
									value={ s.robots }
									onChange={ change( 'robots' ) }
								/>
							</Row>
							<Row
								label={ __(
									'SEO panel in the editor',
									'polar-bear-seo-tool'
								) }
							>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Show',
										'polar-bear-seo-tool'
									) }
									checked={ !! s.show_metabox }
									onChange={ change( 'show_metabox' ) }
								/>
							</Row>
						</Section>
					);
				} );
			case 'taxonomies':
				return ( data.taxonomies || [] ).map( ( tax ) => {
					const s = objects.taxonomies[ tax.name ] || tax.defaults;
					const change = ( key ) => ( value ) =>
						setObject( 'taxonomies', tax.name, key, value );
					return (
						<Section
							key={ tax.name }
							title={ tax.label }
							description={ <code>{ tax.name }</code> }
						>
							<TemplateRows
								data={ data }
								ctx={ { ...ctx, term: tax.label } }
								title={ s.title }
								description={ s.description }
								onTitle={ change( 'title' ) }
								onDescription={ change( 'description' ) }
							/>
							<Row
								label={ __(
									'Default robots',
									'polar-bear-seo-tool'
								) }
							>
								<RobotsControl
									value={ s.robots }
									onChange={ change( 'robots' ) }
								/>
							</Row>
						</Section>
					);
				} );
			case 'archives':
				return (
					<>
						<Section
							title={ __(
								'Author archives',
								'polar-bear-seo-tool'
							) }
						>
							<TemplateRows
								data={ data }
								ctx={ ctx }
								title={ t.author_title }
								description={ t.author_description }
								onTitle={ ( v ) =>
									set( 'titles.author_title', v )
								}
								onDescription={ ( v ) =>
									set( 'titles.author_description', v )
								}
							/>
							<Row
								label={ __(
									'Hide from search engines',
									'polar-bear-seo-tool'
								) }
								help={ __(
									'Good for single-author sites',
									'polar-bear-seo-tool'
								) }
							>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'No index',
										'polar-bear-seo-tool'
									) }
									checked={ !! t.author_noindex }
									onChange={ ( v ) =>
										set( 'titles.author_noindex', v )
									}
								/>
							</Row>
						</Section>
						<Section
							title={ __(
								'Date archives',
								'polar-bear-seo-tool'
							) }
						>
							<TemplateRows
								data={ data }
								ctx={ ctx }
								title={ t.date_title }
								onTitle={ ( v ) =>
									set( 'titles.date_title', v )
								}
							/>
							<Row
								label={ __(
									'Hide from search engines',
									'polar-bear-seo-tool'
								) }
							>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'No index',
										'polar-bear-seo-tool'
									) }
									checked={ !! t.date_noindex }
									onChange={ ( v ) =>
										set( 'titles.date_noindex', v )
									}
								/>
							</Row>
						</Section>
						<Section
							title={ __(
								'Search results',
								'polar-bear-seo-tool'
							) }
						>
							<TemplateRows
								data={ data }
								ctx={ ctx }
								title={ t.search_title }
								onTitle={ ( v ) =>
									set( 'titles.search_title', v )
								}
							/>
						</Section>
						<Section
							title={ __( '404 page', 'polar-bear-seo-tool' ) }
						>
							<TemplateRows
								data={ data }
								ctx={ {
									...ctx,
									title: __(
										'Page not found',
										'polar-bear-seo-tool'
									),
								} }
								title={ t.not_found_title }
								onTitle={ ( v ) =>
									set( 'titles.not_found_title', v )
								}
							/>
						</Section>
					</>
				);
			case 'robots':
				return (
					<Section
						title={ __(
							'Robots rules for the whole site',
							'polar-bear-seo-tool'
						) }
					>
						{ [
							[
								'noindex_search',
								__(
									'No index search results',
									'polar-bear-seo-tool'
								),
							],
							[
								'noindex_empty_terms',
								__(
									'No index empty categories and tags',
									'polar-bear-seo-tool'
								),
							],
							[
								'noindex_paginated',
								__(
									'No index page 2 and later of archives',
									'polar-bear-seo-tool'
								),
							],
							[
								'noindex_password',
								__(
									'No index password-protected posts',
									'polar-bear-seo-tool'
								),
							],
						].map( ( [ key, label ] ) => (
							<Row key={ key } label={ label }>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ label }
									checked={ !! t[ key ] }
									onChange={ ( v ) =>
										set( `titles.${ key }`, v )
									}
								/>
							</Row>
						) ) }
						<Row
							label={ __(
								'Max snippet length',
								'polar-bear-seo-tool'
							) }
							help={ __(
								'-1 = no limit, 0 = no snippet',
								'polar-bear-seo-tool'
							) }
						>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								type="number"
								min={ -1 }
								value={ t.max_snippet }
								onChange={ ( v ) =>
									set(
										'titles.max_snippet',
										parseInt( v, 10 ) || 0
									)
								}
							/>
						</Row>
						<Row
							label={ __(
								'Max image preview',
								'polar-bear-seo-tool'
							) }
						>
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								value={ t.max_image_preview }
								options={ [
									{
										value: 'large',
										label: __(
											'Large',
											'polar-bear-seo-tool'
										),
									},
									{
										value: 'standard',
										label: __(
											'Standard',
											'polar-bear-seo-tool'
										),
									},
									{
										value: 'none',
										label: __(
											'None',
											'polar-bear-seo-tool'
										),
									},
								] }
								onChange={ ( v ) =>
									set( 'titles.max_image_preview', v )
								}
							/>
						</Row>
						<Row
							label={ __(
								'Max video preview (seconds)',
								'polar-bear-seo-tool'
							) }
							help={ __(
								'-1 = no limit',
								'polar-bear-seo-tool'
							) }
						>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								type="number"
								min={ -1 }
								value={ t.max_video_preview }
								onChange={ ( v ) =>
									set(
										'titles.max_video_preview',
										parseInt( v, 10 ) || 0
									)
								}
							/>
						</Row>
					</Section>
				);
		}
		return null;
	};

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Titles & Meta', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ sprintf(
						/* translators: %s: example variable. */
						__(
							'Templates fill in titles and descriptions automatically. Type %s or use the variable button to insert variables.',
							'polar-bear-seo-tool'
						),
						'%title%'
					) }
				</p>
			</header>
			<TabPanel className="pbseo-tabs" tabs={ tabs }>
				{ renderTab }
			</TabPanel>
		</>
	);
}
