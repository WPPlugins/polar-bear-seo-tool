/**
 * Settings app shell: navigation, loading, dirty state and saving.
 */

import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { applyFilters } from '@wordpress/hooks';
import { useDispatch } from '@wordpress/data';
import { store as commandsStore } from '@wordpress/commands';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';

import Dashboard from './pages/Dashboard';
import General from './pages/General';
import Titles from './pages/Titles';
import Tools from './pages/Tools';
import Automation from './pages/Automation';
import Sitemap from './pages/Sitemap';
import Redirects from './pages/Redirects';
import Monitor404 from './pages/Monitor404';
import Indexing from './pages/Indexing';
import Links from './pages/Links';
import Images from './pages/Images';
import Local from './pages/Local';
import Woo from './pages/Woo';
import Roles from './pages/Roles';
import Audit from './pages/Audit';
import Setup from './pages/Setup';
import SearchConsole from './pages/SearchConsole';
import { paletteCommands } from './commands';
import Icon from './icons';

const data = window.pbseoAdmin || {};

/**
 * Navigation items; hidden when the user lacks the capability
 * (the WooCommerce page also when WooCommerce is not active).
 *
 * @return {Array} Pages.
 */
function pages() {
	const caps = data.caps || {};
	/**
	 * Filters the settings pages; add-ons append { id, label, icon, Component, cap }.
	 */
	return applyFilters( 'pbseo.admin.pages', [
		{
			id: 'dashboard',
			label: __( 'Overview', 'polar-bear-seo-tool' ),
			icon: '◎',
			Component: Dashboard,
			cap: 'pbseo_general',
			wide: true,
		},
		{
			id: 'setup',
			label: __( 'Setup', 'polar-bear-seo-tool' ),
			icon: '★',
			Component: Setup,
			cap: 'pbseo_general',
			hidden: true,
		},
		{
			id: 'audit',
			label: __( 'Site Audit', 'polar-bear-seo-tool' ),
			icon: '✓',
			Component: Audit,
			cap: 'pbseo_site_audit',
			wide: true,
		},
		{
			id: 'search-console',
			label: __( 'Search Console', 'polar-bear-seo-tool' ),
			icon: '↗',
			Component: SearchConsole,
			cap: 'pbseo_analytics',
			wide: true,
		},
		{
			id: 'general',
			label: __( 'General', 'polar-bear-seo-tool' ),
			icon: '⚙',
			Component: General,
			cap: 'pbseo_general',
		},
		{
			id: 'titles',
			label: __( 'Titles & Meta', 'polar-bear-seo-tool' ),
			icon: 'T',
			Component: Titles,
			cap: 'pbseo_titles',
		},
		{
			id: 'sitemap',
			label: __( 'Sitemap', 'polar-bear-seo-tool' ),
			icon: '≡',
			Component: Sitemap,
			cap: 'pbseo_sitemap',
		},
		{
			id: 'redirects',
			label: __( 'Redirects', 'polar-bear-seo-tool' ),
			icon: '↪',
			Component: Redirects,
			cap: 'pbseo_redirections',
			wide: true,
		},
		{
			id: '404',
			label: __( '404 Monitor', 'polar-bear-seo-tool' ),
			icon: '!',
			Component: Monitor404,
			cap: 'pbseo_404',
			wide: true,
		},
		{
			id: 'local',
			label: __( 'Local SEO', 'polar-bear-seo-tool' ),
			icon: '⌖',
			Component: Local,
			cap: 'pbseo_titles',
		},
		{
			id: 'woocommerce',
			label: __( 'WooCommerce', 'polar-bear-seo-tool' ),
			icon: '🛒',
			Component: Woo,
			cap: 'pbseo_titles',
		},
		{
			id: 'images',
			label: __( 'Image SEO', 'polar-bear-seo-tool' ),
			icon: '▣',
			Component: Images,
			cap: 'pbseo_general',
		},
		{
			id: 'links',
			label: __( 'Links', 'polar-bear-seo-tool' ),
			icon: '⛓',
			Component: Links,
			cap: 'pbseo_general',
		},
		{
			id: 'indexing',
			label: __( 'Instant Indexing', 'polar-bear-seo-tool' ),
			icon: '⚡',
			Component: Indexing,
			cap: 'pbseo_general',
		},
		{
			id: 'automation',
			label: __( 'Automation & MCP', 'polar-bear-seo-tool' ),
			icon: '⇄',
			Component: Automation,
			cap: 'pbseo_general',
		},
		{
			id: 'roles',
			label: __( 'Role Manager', 'polar-bear-seo-tool' ),
			icon: '⚿',
			Component: Roles,
			cap: 'pbseo_role_manager',
		},
		{
			id: 'tools',
			label: __( 'Tools', 'polar-bear-seo-tool' ),
			icon: '⚒',
			Component: Tools,
			cap: 'pbseo_general',
		},
	] ).filter(
		( p ) => caps[ p.cap ] && ( p.id !== 'woocommerce' || data.wooActive )
	);
}

/**
 * Deep clone via JSON (settings are plain data).
 *
 * @param {*} value Value.
 * @return {*} Copy.
 */
const clone = ( value ) => JSON.parse( JSON.stringify( value ) );

/**
 * Current page id from the URL hash.
 *
 * @param {Array} list Pages.
 * @return {string} Page id.
 */
function pageFromHash( list ) {
	const id = window.location.hash.replace( /^#\/?/, '' );
	return list.some( ( p ) => p.id === id ) ? id : list[ 0 ]?.id;
}

export default function App() {
	const list = useMemo( pages, [] );
	const [ page, setPage ] = useState( () => pageFromHash( list ) );
	const [ saved, setSaved ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ objects, setObjects ] = useState( () => ( {
		post_types: Object.fromEntries(
			( data.postTypes || [] ).map( ( t ) => [ t.name, t.saved ] )
		),
		taxonomies: Object.fromEntries(
			( data.taxonomies || [] ).map( ( t ) => [ t.name, t.saved ] )
		),
	} ) );
	const [ savedObjects, setSavedObjects ] = useState( objects );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ theme, setTheme ] = useState( () => {
		try {
			return window.localStorage.getItem( 'pbseo-theme' ) || 'dark';
		} catch ( e ) {
			return 'dark';
		}
	} );

	const toggleTheme = () => {
		const next = theme === 'dark' ? 'light' : 'dark';
		setTheme( next );
		try {
			window.localStorage.setItem( 'pbseo-theme', next );
		} catch ( e ) {}
	};

	const {
		registerCommand,
		unregisterCommand,
		open: openPalette,
	} = useDispatch( commandsStore );

	const loadSettings = useCallback( () => {
		apiFetch( { path: '/pbseo/v1/settings' } )
			.then( ( result ) => {
				setSaved( result );
				setDraft( clone( result ) );
			} )
			.catch( ( error ) =>
				setNotice( { status: 'error', text: error.message } )
			);
	}, [] );

	useEffect( loadSettings, [ loadSettings ] );

	useEffect( () => {
		const onHash = () => setPage( pageFromHash( list ) );
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [ list ] );

	const dirty = useMemo(
		() =>
			!! saved &&
			( JSON.stringify( saved ) !== JSON.stringify( draft ) ||
				JSON.stringify( savedObjects ) !== JSON.stringify( objects ) ),
		[ saved, draft, objects, savedObjects ]
	);

	useEffect( () => {
		const warn = ( event ) => {
			if ( dirty ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );

	/**
	 * Updates a value by dot path in the draft.
	 */
	const set = useCallback( ( path, value ) => {
		setDraft( ( current ) => {
			const next = clone( current );
			const keys = path.split( '.' );
			let node = next;
			keys.slice( 0, -1 ).forEach( ( key ) => {
				node[ key ] =
					node[ key ] &&
					typeof node[ key ] === 'object' &&
					! Array.isArray( node[ key ] )
						? node[ key ]
						: {};
				node = node[ key ];
			} );
			node[ keys[ keys.length - 1 ] ] = value;
			return next;
		} );
	}, [] );

	const setObject = useCallback( ( kind, name, key, value ) => {
		setObjects( ( current ) => ( {
			...current,
			[ kind ]: {
				...current[ kind ],
				[ name ]: { ...current[ kind ][ name ], [ key ]: value },
			},
		} ) );
	}, [] );

	/**
	 * Saves the draft, optionally with extra dot-path values on top.
	 *
	 * @param {Object} overrides Path => value.
	 */
	const saveWith = ( overrides = {} ) => {
		setSaving( true );
		setNotice( null );
		const body = clone( draft );
		Object.entries( overrides ).forEach( ( [ path, value ] ) => {
			const keys = path.split( '.' );
			let node = body;
			keys.slice( 0, -1 ).forEach( ( key ) => {
				node[ key ] = node[ key ] || {};
				node = node[ key ];
			} );
			node[ keys[ keys.length - 1 ] ] = value;
		} );
		body.titles = {
			...( body.titles || {} ),
			post_types: objects.post_types,
			taxonomies: objects.taxonomies,
		};
		// Only send sections the user may change.
		const caps = data.caps || {};
		Object.entries( data.sectionCaps || {} ).forEach(
			( [ section, cap ] ) => {
				if ( ! caps[ cap ] ) {
					delete body[ section ];
				}
			}
		);
		apiFetch( { path: '/pbseo/v1/settings', method: 'POST', data: body } )
			.then( ( result ) => {
				setSaved( result );
				setDraft( clone( result ) );
				setSavedObjects( objects );
				setNotice( {
					status: 'success',
					text: __( 'Settings saved.', 'polar-bear-seo-tool' ),
				} );
			} )
			.catch( ( error ) =>
				setNotice( { status: 'error', text: error.message } )
			)
			.finally( () => setSaving( false ) );
	};

	const save = () => saveWith();

	const reset = () => {
		setDraft( clone( saved ) );
		setObjects( savedObjects );
	};

	const current = list.find( ( p ) => p.id === page ) || list[ 0 ];
	const go = ( id ) => {
		setNotice( null );
		window.location.hash = '/' + id;
		setPage( id );
	};

	// Our pages and actions in WordPress's command palette.
	useEffect( () => {
		const commands = paletteCommands( list, ( id ) => {
			window.location.hash = '/' + id;
		} );
		commands.forEach( ( c ) =>
			registerCommand( {
				name: 'pbseo/' + c.id,
				label: c.label,
				searchLabel: c.label + ' ' + ( c.keywords || '' ),
				icon: <Icon name={ c.icon } fallback={ c.glyph } />,
				callback: ( { close } ) => {
					close();
					c.run();
				},
			} )
		);
		return () =>
			commands.forEach( ( c ) => unregisterCommand( 'pbseo/' + c.id ) );
	}, [ list, registerCommand, unregisterCommand ] );

	return (
		<div className={ `pbseo-app is-${ theme }` }>
			<aside className="pbseo-rail">
				<div className="pbseo-rail__brand" title={ data.version }>
					<span className="pbseo-rail__mark" aria-hidden="true" />
					<span className="pbseo-rail__label">
						{ data.brand?.menu ||
							__( 'SEO Tool', 'polar-bear-seo-tool' ) }
					</span>
				</div>
				<nav aria-label={ __( 'SEO settings', 'polar-bear-seo-tool' ) }>
					{ list
						.filter( ( p ) => ! p.hidden )
						.map( ( p ) => (
							<button
								type="button"
								key={ p.id }
								className={
									'pbseo-rail__item' +
									( p.id === current?.id ? ' is-active' : '' )
								}
								aria-current={
									p.id === current?.id ? 'page' : undefined
								}
								onClick={ () => go( p.id ) }
							>
								<Icon name={ p.id } fallback={ p.icon } />
								<span className="pbseo-rail__label">
									{ p.label }
								</span>
							</button>
						) ) }
				</nav>
				<button
					type="button"
					className="pbseo-rail__item pbseo-rail__theme"
					onClick={ toggleTheme }
				>
					<Icon name={ theme === 'dark' ? 'sun' : 'moon' } />
					<span className="pbseo-rail__label">
						{ theme === 'dark'
							? __( 'Light theme', 'polar-bear-seo-tool' )
							: __( 'Dark theme', 'polar-bear-seo-tool' ) }
					</span>
				</button>
			</aside>

			<div className="pbseo-body">
				<div className="pbseo-topbar">
					<span className="pbseo-topbar__title">
						{ data.brand?.name ||
							__( 'Polar Bear SEO Tool', 'polar-bear-seo-tool' ) }
					</span>
					<button
						type="button"
						className="pbseo-topbar__command"
						onClick={ () => openPalette() }
						aria-keyshortcuts="Control+K"
					>
						<Icon name="command" size={ 16 } />
						<span>
							{ __(
								'Search pages, actions and posts…',
								'polar-bear-seo-tool'
							) }
						</span>
						<kbd dir="ltr">Ctrl K</kbd>
					</button>
				</div>
				<main
					className={
						'pbseo-main' + ( current?.wide ? ' is-wide' : '' )
					}
				>
					{ data.bridge?.active && (
						<Notice
							status="info"
							isDismissible={ false }
							className="pbseo-bridge-notice"
						>
							{ __(
								'Bridge mode is on: another SEO plugin is active, so this plugin prints nothing on your pages and saves SEO data into that plugin’s fields. Change this under Tools.',
								'polar-bear-seo-tool'
							) }
							{ data.bridge.label
								? ` (${ data.bridge.label })`
								: '' }
						</Notice>
					) }
					{ notice && (
						<Notice
							status={ notice.status }
							onRemove={ () => setNotice( null ) }
							className="pbseo-notice"
						>
							{ notice.text }
						</Notice>
					) }
					{ ! draft ? (
						<div className="pbseo-loading">
							<Spinner />
						</div>
					) : (
						current && (
							<current.Component
								data={ data }
								settings={ draft }
								set={ set }
								objects={ objects }
								setObject={ setObject }
								go={ go }
								save={ saveWith }
								saving={ saving }
								dirty={ dirty }
								reload={ loadSettings }
							/>
						)
					) }
				</main>
			</div>

			<div
				className={ 'pbseo-savebar' + ( dirty ? ' is-visible' : '' ) }
				aria-hidden={ ! dirty }
			>
				<span className="pbseo-savebar__text">
					{ __( 'You have unsaved changes.', 'polar-bear-seo-tool' ) }
				</span>
				<Button
					variant="tertiary"
					onClick={ reset }
					disabled={ saving }
				>
					{ __( 'Discard', 'polar-bear-seo-tool' ) }
				</Button>
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ saving }
					disabled={ saving }
				>
					{ __( 'Save changes', 'polar-bear-seo-tool' ) }
				</Button>
			</div>
		</div>
	);
}
