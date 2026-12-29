/**
 * Advanced tab: robots, canonical, breadcrumbs, primary category, pillar flag.
 */

import { __ } from '@wordpress/i18n';
import {
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import { config } from '../config';
import { RobotsControl } from '../../common/components';

export default function AdvancedTab( { seo } ) {
	const custom = !! seo.meta( 'robots_custom' );
	const robots = seo.meta( 'robots' ) || [];
	const defaults = config.defaultRobots || [];

	return (
		<>
			<PanelBody
				title={ __( 'Robots meta', 'polar-bear-seo-tool' ) }
				className="pbseo-panel"
			>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Use the default for this post type',
						'polar-bear-seo-tool'
					) }
					help={
						custom
							? __(
									'This post has its own robots settings.',
									'polar-bear-seo-tool'
							  )
							: __( 'Default:', 'polar-bear-seo-tool' ) +
							  ' ' +
							  ( defaults.length
									? defaults.join( ', ' )
									: 'index, follow' )
					}
					checked={ ! custom }
					onChange={ ( useDefault ) => {
						seo.setMeta( 'robots_custom', ! useDefault );
						if ( ! useDefault && ! robots.length ) {
							seo.setMeta( 'robots', defaults );
						}
					} }
				/>
				{ custom && (
					<RobotsControl
						value={ robots }
						onChange={ ( v ) => seo.setMeta( 'robots', v ) }
					/>
				) }
				{ custom && robots.includes( 'noindex' ) && (
					<p className="pbseo-warning">
						{ __(
							'This post will not appear in search results.',
							'polar-bear-seo-tool'
						) }
					</p>
				) }
			</PanelBody>

			<PanelBody
				title={ __( 'Snippet limits', 'polar-bear-seo-tool' ) }
				initialOpen={ false }
				className="pbseo-panel"
			>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					min={ -1 }
					label={ __( 'Max snippet length', 'polar-bear-seo-tool' ) }
					help={ __(
						'Empty = site default. -1 = no limit.',
						'polar-bear-seo-tool'
					) }
					value={ seo.meta( 'max_snippet' ) ?? '' }
					onChange={ ( v ) =>
						seo.setMeta(
							'max_snippet',
							v === '' ? null : parseInt( v, 10 )
						)
					}
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Max image preview', 'polar-bear-seo-tool' ) }
					value={ seo.meta( 'max_image_preview' ) || '' }
					options={ [
						{
							value: '',
							label: __( 'Site default', 'polar-bear-seo-tool' ),
						},
						{
							value: 'large',
							label: __( 'Large', 'polar-bear-seo-tool' ),
						},
						{
							value: 'standard',
							label: __( 'Standard', 'polar-bear-seo-tool' ),
						},
						{
							value: 'none',
							label: __( 'None', 'polar-bear-seo-tool' ),
						},
					] }
					onChange={ ( v ) => seo.setMeta( 'max_image_preview', v ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					min={ -1 }
					label={ __(
						'Max video preview (seconds)',
						'polar-bear-seo-tool'
					) }
					help={ __(
						'Empty = site default. -1 = no limit.',
						'polar-bear-seo-tool'
					) }
					value={ seo.meta( 'max_video_preview' ) ?? '' }
					onChange={ ( v ) =>
						seo.setMeta(
							'max_video_preview',
							v === '' ? null : parseInt( v, 10 )
						)
					}
				/>
			</PanelBody>

			<PanelBody
				title={ __( 'URLs & structure', 'polar-bear-seo-tool' ) }
				className="pbseo-panel"
			>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="url"
					label={ __( 'Canonical URL', 'polar-bear-seo-tool' ) }
					help={ __(
						'Only when another URL holds the original version of this content.',
						'polar-bear-seo-tool'
					) }
					placeholder={ seo.post.permalink }
					value={ seo.meta( 'canonical' ) || '' }
					onChange={ ( v ) => seo.setMeta( 'canonical', v ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Breadcrumb title', 'polar-bear-seo-tool' ) }
					placeholder={ seo.post.title }
					value={ seo.meta( 'breadcrumb_title' ) || '' }
					onChange={ ( v ) => seo.setMeta( 'breadcrumb_title', v ) }
				/>
				{ config.hasCategories && seo.post.categories.length > 1 && (
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Primary category',
							'polar-bear-seo-tool'
						) }
						help={ __(
							'Used in breadcrumbs and the category variable.',
							'polar-bear-seo-tool'
						) }
						value={ String( seo.meta( 'primary_term' ) || '' ) }
						options={ [
							{
								value: '',
								label: __(
									'First category',
									'polar-bear-seo-tool'
								),
							},
							...seo.post.categories.map( ( c ) => ( {
								value: String( c.id ),
								label: c.name,
							} ) ),
						] }
						onChange={ ( v ) =>
							seo.setMeta(
								'primary_term',
								parseInt( v, 10 ) || 0
							)
						}
					/>
				) }
				{ config.objectType !== 'term' && (
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Pillar content', 'polar-bear-seo-tool' ) }
						help={ __(
							'Mark the most important, in-depth posts of the site.',
							'polar-bear-seo-tool'
						) }
						checked={ !! seo.meta( 'pillar' ) }
						onChange={ ( v ) => seo.setMeta( 'pillar', v ) }
					/>
				) }
			</PanelBody>
		</>
	);
}
