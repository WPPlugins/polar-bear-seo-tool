/**
 * Breadcrumbs block (rendered by PHP with the real trail of each page).
 */

import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';

import metadata from '../../blocks/breadcrumbs/block.json';

function Edit( { attributes, setAttributes } ) {
	const { separator, showCurrent } = attributes;
	const title = useSelect(
		( select ) =>
			select( 'core/editor' )?.getEditedPostAttribute?.( 'title' ) || '',
		[]
	);
	const items = [
		__( 'Home', 'polar-bear-seo-tool' ),
		__( 'Category', 'polar-bear-seo-tool' ),
		...( showCurrent
			? [ title || __( 'Current page', 'polar-bear-seo-tool' ) ]
			: [] ),
	];
	return (
		<nav { ...useBlockProps( { className: 'pbseo-breadcrumbs' } ) }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'polar-bear-seo-tool' ) }>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Separator', 'polar-bear-seo-tool' ) }
						value={ separator }
						onChange={ ( v ) =>
							setAttributes( { separator: v.slice( 0, 5 ) } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show the current page',
							'polar-bear-seo-tool'
						) }
						checked={ showCurrent }
						onChange={ ( v ) =>
							setAttributes( { showCurrent: v } )
						}
					/>
					<p className="pbseo-block-help">
						{ __(
							'Preview only: each page shows its real path. Add this block to a template to show it on every page.',
							'polar-bear-seo-tool'
						) }
					</p>
				</PanelBody>
			</InspectorControls>
			<ol className="pbseo-breadcrumbs__list">
				{ items.map( ( name, i ) => (
					<li key={ i } className="pbseo-breadcrumbs__item">
						{ i > 0 && (
							<span
								className="pbseo-breadcrumbs__sep"
								aria-hidden="true"
							>
								{ separator }
							</span>
						) }
						{ i < items.length - 1 || ! showCurrent ? (
							// eslint-disable-next-line jsx-a11y/anchor-is-valid
							<a href="#" onClick={ ( e ) => e.preventDefault() }>
								{ name }
							</a>
						) : (
							<span aria-current="page">{ name }</span>
						) }
					</li>
				) ) }
			</ol>
		</nav>
	);
}

export default { metadata, settings: { edit: Edit } };
