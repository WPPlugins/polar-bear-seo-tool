/**
 * Tools: bridge mode and data handling.
 */

import { __ } from '@wordpress/i18n';
import {
	Button,
	ExternalLink,
	Notice,
	SelectControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

import { Row, Section } from '../../common/components';
import ImportSection from './Import';

export default function Tools( { data, settings, set, dirty, reload } ) {
	const g = settings.general || {};
	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Tools', 'polar-bear-seo-tool' ) }</h1>
			</header>

			<Section
				title={ __(
					'Working with another SEO plugin',
					'polar-bear-seo-tool'
				) }
				description={ __(
					'When Rank Math, Yoast SEO, SEOPress or All in One SEO is active, bridge mode lets that plugin keep printing the tags while this plugin writes SEO data into its fields (for example from the REST API or MCP).',
					'polar-bear-seo-tool'
				) }
			>
				<Row
					label={ __( 'Bridge mode', 'polar-bear-seo-tool' ) }
					help={
						data.bridge?.label
							? __( 'Detected:', 'polar-bear-seo-tool' ) +
							  ' ' +
							  data.bridge.label
							: __(
									'No other SEO plugin detected',
									'polar-bear-seo-tool'
							  )
					}
				>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						value={ g.bridge }
						options={ [
							{
								value: 'auto',
								label: __(
									'Automatic (recommended)',
									'polar-bear-seo-tool'
								),
							},
							{
								value: 'off',
								label: __(
									'Off: always print this plugin’s tags',
									'polar-bear-seo-tool'
								),
							},
						] }
						onChange={ ( v ) => set( 'general.bridge', v ) }
					/>
					{ g.bridge === 'off' && data.bridge?.plugin && (
						<p className="pbseo-warning">
							{ __(
								'Both plugins will print titles, meta and schema. Deactivate the other SEO plugin to avoid duplicate tags.',
								'polar-bear-seo-tool'
							) }
						</p>
					) }
				</Row>
			</Section>

			<Section
				title={ __( 'robots.txt', 'polar-bear-seo-tool' ) }
				description={ __(
					'Tells crawlers which parts of the site they may visit. Leave empty to keep the WordPress rules. The sitemap line is added automatically while the sitemap is on.',
					'polar-bear-seo-tool'
				) }
			>
				<div className="pbseo-section-body">
					{ data.robots?.file && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'A robots.txt file exists in your site folder, so these rules are not used. Delete or rename that file to edit robots.txt here.',
								'polar-bear-seo-tool'
							) }
						</Notice>
					) }
					{ data.robots && ! data.robots.public && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'Search engines are asked not to index this site (Settings → Reading), so WordPress blocks every crawler and these rules are not used.',
								'polar-bear-seo-tool'
							) }
						</Notice>
					) }
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Rules', 'polar-bear-seo-tool' ) }
						hideLabelFromVision
						className="pbseo-code-textarea"
						rows={ 10 }
						placeholder={ data.robots?.defaults }
						value={ g.robots_txt || '' }
						onChange={ ( v ) => set( 'general.robots_txt', v ) }
					/>
					<div className="pbseo-button-row">
						{ ! g.robots_txt && (
							<Button
								variant="secondary"
								onClick={ () =>
									set(
										'general.robots_txt',
										data.robots?.defaults || ''
									)
								}
							>
								{ __(
									'Start from the WordPress rules',
									'polar-bear-seo-tool'
								) }
							</Button>
						) }
						{ data.robots?.url && (
							<ExternalLink href={ data.robots.url }>
								{ __(
									'View robots.txt',
									'polar-bear-seo-tool'
								) }
							</ExternalLink>
						) }
					</div>
				</div>
			</Section>

			<ImportSection dirty={ dirty } reload={ reload } />

			<Section title={ __( 'Uninstall', 'polar-bear-seo-tool' ) }>
				<Row
					label={ __(
						'Remove all data on uninstall',
						'polar-bear-seo-tool'
					) }
					help={ __(
						'Deletes settings and every SEO title, description and schema saved by this plugin when you delete it. Cannot be undone.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Remove data', 'polar-bear-seo-tool' ) }
						checked={ !! g.remove_data }
						onChange={ ( v ) => set( 'general.remove_data', v ) }
					/>
				</Row>
			</Section>
		</>
	);
}
