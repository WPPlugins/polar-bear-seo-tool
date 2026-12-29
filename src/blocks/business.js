/**
 * Business info block: rendered by PHP from the Local SEO settings.
 */

import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from '../../blocks/business/block.json';

const PARTS = [
	[ 'showName', __( 'Name', 'polar-bear-seo-tool' ) ],
	[ 'showAddress', __( 'Address', 'polar-bear-seo-tool' ) ],
	[ 'showPhone', __( 'Phone', 'polar-bear-seo-tool' ) ],
	[ 'showEmail', __( 'Email', 'polar-bear-seo-tool' ) ],
	[ 'showHours', __( 'Opening hours', 'polar-bear-seo-tool' ) ],
	[ 'showMap', __( 'Directions link', 'polar-bear-seo-tool' ) ],
];

function Empty() {
	return (
		<p className="pbseo-block-help">
			{ __(
				'Fill in your business details under SEO Tool → Local SEO to show them here.',
				'polar-bear-seo-tool'
			) }
		</p>
	);
}

function Edit( { attributes, setAttributes } ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Show', 'polar-bear-seo-tool' ) }>
					{ PARTS.map( ( [ key, label ] ) => (
						<ToggleControl
							key={ key }
							__nextHasNoMarginBottom
							label={ label }
							checked={ attributes[ key ] }
							onChange={ ( v ) =>
								setAttributes( { [ key ]: v } )
							}
						/>
					) ) }
				</PanelBody>
			</InspectorControls>
			<ServerSideRender
				block={ metadata.name }
				attributes={ attributes }
				EmptyResponsePlaceholder={ Empty }
			/>
		</div>
	);
}

export default {
	metadata,
	settings: {
		edit: Edit,
		save: () => null,
	},
};
