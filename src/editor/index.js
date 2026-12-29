/**
 * Block editor integration: sidebar, toolbar score and pre-publish check.
 */

import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginPrePublishPanel,
	PluginSidebar,
	PluginSidebarMoreMenuItem,
} from '@wordpress/editor';
import { useDispatch } from '@wordpress/data';
import { Button } from '@wordpress/components';

import '../common/expose';
import useSeo from './useSeo';
import Sidebar from './Sidebar';
import { ScoreRing } from '../common/components';
import { scoreBand } from '../analysis';
import './style.scss';

const SIDEBAR = 'pbseo-sidebar';

/**
 * Toolbar icon: small score ring with the number next to it.
 *
 * @param {Object} props       Props.
 * @param {number} props.score Score.
 * @return {Element} Icon.
 */
function ScoreIcon( { score } ) {
	const band = scoreBand( score );
	return (
		<span className={ `pbseo-toolbar-score is-${ band }` }>
			<ScoreRing score={ score } band={ band } size="small" />
			<span className="pbseo-toolbar-score__num">{ score || '–' }</span>
		</span>
	);
}

function Plugin() {
	const seo = useSeo();
	const { openGeneralSidebar } = useDispatch( 'core/edit-post' ) || {};
	const score = seo.analysis.score;
	const failing = ( seo.analysis.groups || [] )
		.flatMap( ( g ) => g.checks )
		.filter( ( c ) => c.status === 'fail' )
		.slice( 0, 5 );

	return (
		<>
			<PluginSidebarMoreMenuItem target={ SIDEBAR }>
				{ __( 'SEO', 'polar-bear-seo-tool' ) }
			</PluginSidebarMoreMenuItem>
			<PluginSidebar
				name={ SIDEBAR }
				title={ __( 'SEO', 'polar-bear-seo-tool' ) }
				icon={ <ScoreIcon score={ score } /> }
				className="pbseo-sidebar"
			>
				<Sidebar seo={ seo } />
			</PluginSidebar>
			<PluginPrePublishPanel
				title={ __( 'SEO check', 'polar-bear-seo-tool' ) }
				initialOpen
				icon={ <ScoreIcon score={ score } /> }
			>
				{ seo.analysis.needsKeyword ? (
					<p>
						{ __(
							'Add a focus keyword to get an SEO score.',
							'polar-bear-seo-tool'
						) }
					</p>
				) : (
					<>
						<p className="pbseo-prepublish__score">
							<ScoreRing
								score={ score }
								band={ scoreBand( score ) }
							/>
							<span>
								{ __( 'SEO score', 'polar-bear-seo-tool' ) }
							</span>
						</p>
						{ failing.length > 0 && (
							<ul className="pbseo-prepublish__list">
								{ failing.map( ( c ) => (
									<li key={ c.id }>{ c.message }</li>
								) ) }
							</ul>
						) }
					</>
				) }
				{ openGeneralSidebar && (
					<Button
						variant="link"
						onClick={ () =>
							openGeneralSidebar( `pbseo/${ SIDEBAR }` )
						}
					>
						{ __( 'Open the SEO panel', 'polar-bear-seo-tool' ) }
					</Button>
				) }
			</PluginPrePublishPanel>
		</>
	);
}

registerPlugin( 'pbseo', { render: Plugin } );
