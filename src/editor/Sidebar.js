/**
 * Editor sidebar with tabs.
 */

import { __ } from '@wordpress/i18n';
import { TabPanel } from '@wordpress/components';
import { applyFilters } from '@wordpress/hooks';

import { config } from './config';
import GeneralTab from './tabs/GeneralTab';
import AdvancedTab from './tabs/AdvancedTab';
import SocialTab from './tabs/SocialTab';
import SchemaTab from './tabs/SchemaTab';

export default function Sidebar( { seo } ) {
	const allowed = config.tabs || {};
	const tabs = applyFilters( 'pbseo.editor.tabs', [
		{
			name: 'general',
			title: __( 'General', 'polar-bear-seo-tool' ),
			Component: GeneralTab,
		},
		{
			name: 'advanced',
			title: __( 'Advanced', 'polar-bear-seo-tool' ),
			Component: AdvancedTab,
		},
		{
			name: 'social',
			title: __( 'Social', 'polar-bear-seo-tool' ),
			Component: SocialTab,
		},
		{
			name: 'snippet',
			title: __( 'Schema', 'polar-bear-seo-tool' ),
			Component: SchemaTab,
		},
	] ).filter( ( t ) => allowed[ t.name ] !== false );

	if ( tabs.length === 1 ) {
		const Only = tabs[ 0 ].Component;
		return <Only seo={ seo } />;
	}
	return (
		<TabPanel className="pbseo-editor-tabs" tabs={ tabs }>
			{ ( tab ) => <tab.Component seo={ seo } /> }
		</TabPanel>
	);
}
