/**
 * WooCommerce: product structured data, brand source, hidden products.
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import { Row, Section } from '../../common/components';

export default function Woo( { data, settings, set } ) {
	const s = settings.woocommerce || {};
	const enabled = !! settings.modules?.woocommerce;
	const taxonomies = ( data.taxonomies || [] ).filter(
		( t ) => t.name !== 'product_cat' && t.name !== 'product_tag'
	);

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'WooCommerce', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Product rich results: price, stock, ratings, brand and product numbers in the structured data of every product page.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! data.wooActive && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'WooCommerce is not active on this site. These settings apply once it is.',
						'polar-bear-seo-tool'
					) }
				</Notice>
			) }
			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The WooCommerce module is off.',
						'polar-bear-seo-tool'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => set( 'modules.woocommerce', true ) }
					>
						{ __(
							'Turn it on (then save)',
							'polar-bear-seo-tool'
						) }
					</Button>
				</Notice>
			) }

			<Section title={ __( 'Products', 'polar-bear-seo-tool' ) }>
				<Row
					label={ __( 'Product schema', 'polar-bear-seo-tool' ) }
					help={ __(
						'Replaces the structured data WooCommerce prints, so there is one complete Product per page.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Add Product structured data',
							'polar-bear-seo-tool'
						) }
						checked={ !! s.product_schema }
						onChange={ ( v ) =>
							set( 'woocommerce.product_schema', v )
						}
					/>
				</Row>
				<Row
					label={ __( 'Hidden products', 'polar-bear-seo-tool' ) }
					help={ __(
						'Products with catalog visibility "Hidden" get noindex and are left out of the sitemap.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Noindex hidden products',
							'polar-bear-seo-tool'
						) }
						checked={ !! s.noindex_hidden }
						onChange={ ( v ) =>
							set( 'woocommerce.noindex_hidden', v )
						}
					/>
				</Row>
			</Section>

			<Section
				title={ __( 'Brand', 'polar-bear-seo-tool' ) }
				description={ __(
					'Google shows the brand in product results. Without a brand taxonomy, each product gets a Brand field next to its SKU.',
					'polar-bear-seo-tool'
				) }
			>
				<Row label={ __( 'Brand taxonomy', 'polar-bear-seo-tool' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						value={ s.brand_taxonomy || '' }
						options={ [
							{
								value: '',
								label: __(
									'Detect (Brands, or a "brand" attribute)',
									'polar-bear-seo-tool'
								),
							},
							...taxonomies.map( ( t ) => ( {
								value: t.name,
								label: sprintf(
									'%1$s (%2$s)',
									t.label,
									t.name
								),
							} ) ),
						] }
						onChange={ ( v ) =>
							set( 'woocommerce.brand_taxonomy', v )
						}
					/>
				</Row>
				<Row
					label={ __( 'Default brand', 'polar-bear-seo-tool' ) }
					help={ __(
						'Used when a product has no brand, for example your shop name if you sell your own products.',
						'polar-bear-seo-tool'
					) }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						value={ s.default_brand || '' }
						onChange={ ( v ) =>
							set( 'woocommerce.default_brand', v )
						}
					/>
				</Row>
			</Section>

			<Section
				title={ __( 'Template variables', 'polar-bear-seo-tool' ) }
			>
				<p className="pbseo-section-body">
					{ __(
						'Use these in product titles and descriptions:',
						'polar-bear-seo-tool'
					) }{ ' ' }
					<code>%wc_price%</code> <code>%wc_sku%</code>{ ' ' }
					<code>%wc_shortdesc%</code> <code>%wc_brand%</code>
				</p>
			</Section>
		</>
	);
}
