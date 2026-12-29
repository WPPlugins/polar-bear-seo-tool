/**
 * Role manager: which roles may use each part of the plugin.
 */

import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

import { Section } from '../../common/components';

export default function Roles() {
	const [ state, setState ] = useState( null );
	const [ changes, setChanges ] = useState( {} );
	const [ saving, setSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	useEffect( () => {
		apiFetch( { path: '/pbseo/v1/roles' } )
			.then( setState )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [] );

	const value = ( role, cap ) =>
		changes[ role.name ]?.[ cap ] ?? role.caps[ cap ];

	const toggle = ( role, cap, v ) =>
		setChanges( ( c ) => ( {
			...c,
			[ role.name ]: { ...( c[ role.name ] || {} ), [ cap ]: v },
		} ) );

	const save = () => {
		setSaving( true );
		apiFetch( {
			path: '/pbseo/v1/roles',
			method: 'POST',
			data: { roles: changes },
		} )
			.then( ( result ) => {
				setState( result );
				setChanges( {} );
				setNotice( {
					status: 'success',
					text: __( 'Roles saved.', 'polar-bear-seo-tool' ),
				} );
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: e.message } ) )
			.finally( () => setSaving( false ) );
	};

	const changed = Object.keys( changes ).length > 0;

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Role Manager', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Choose what each user role may do in this plugin. Administrators always have every permission.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			{ ! state && <Spinner /> }
			{ state?.roles
				.filter( ( role ) => ! role.locked )
				.map( ( role ) => (
					<Section key={ role.name } title={ role.label }>
						<div className="pbseo-section-body">
							<div className="pbseo-checkgrid">
								{ state.capabilities.map(
									( { cap, label } ) => (
										<CheckboxControl
											key={ cap }
											__nextHasNoMarginBottom
											label={ label }
											checked={ !! value( role, cap ) }
											onChange={ ( v ) =>
												toggle( role, cap, v )
											}
										/>
									)
								) }
							</div>
						</div>
					</Section>
				) ) }
			{ state && (
				<div className="pbseo-button-row">
					<Button
						variant="primary"
						onClick={ save }
						isBusy={ saving }
						disabled={ saving || ! changed }
					>
						{ __( 'Save roles', 'polar-bear-seo-tool' ) }
					</Button>
					<Button
						variant="tertiary"
						disabled={ saving || ! changed }
						onClick={ () => setChanges( {} ) }
					>
						{ __( 'Discard', 'polar-bear-seo-tool' ) }
					</Button>
				</div>
			) }
		</>
	);
}
