/**
 * Local SEO: business type, address, contact and opening hours of one location.
 */

import { __ } from '@wordpress/i18n';
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';

import { Row, Section } from '../../common/components';

const DAYS = [
	[ 'Monday', __( 'Mon', 'polar-bear-seo-tool' ) ],
	[ 'Tuesday', __( 'Tue', 'polar-bear-seo-tool' ) ],
	[ 'Wednesday', __( 'Wed', 'polar-bear-seo-tool' ) ],
	[ 'Thursday', __( 'Thu', 'polar-bear-seo-tool' ) ],
	[ 'Friday', __( 'Fri', 'polar-bear-seo-tool' ) ],
	[ 'Saturday', __( 'Sat', 'polar-bear-seo-tool' ) ],
	[ 'Sunday', __( 'Sun', 'polar-bear-seo-tool' ) ],
];

export default function Local( { data, settings, set } ) {
	const s = settings.local_seo || {};
	const enabled = !! settings.modules?.local_seo;
	const isPerson = settings.general?.entity_type === 'person';
	const hours = s.hours || [];
	const field = ( key, label, props = {} ) => (
		<Row label={ label }>
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				value={ s[ key ] || '' }
				onChange={ ( v ) => set( `local_seo.${ key }`, v ) }
				{ ...props }
			/>
		</Row>
	);
	const setHours = ( next ) => set( 'local_seo.hours', next );
	const patch = ( i, changes ) =>
		setHours(
			hours.map( ( row, j ) =>
				j === i ? { ...row, ...changes } : row
			)
		);

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Local SEO', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Describe your business location so search engines can show your address, phone and opening hours. Show the same details on your site with the Business Info block or the [pbseo_business] shortcode.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __( 'Local SEO is off.', 'polar-bear-seo-tool' ) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => set( 'modules.local_seo', true ) }
					>
						{ __(
							'Turn it on (then save)',
							'polar-bear-seo-tool'
						) }
					</Button>
				</Notice>
			) }
			{ isPerson && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Your site represents a person (General settings), so business structured data is not added. Change it to Organization to use Local SEO.',
						'polar-bear-seo-tool'
					) }
				</Notice>
			) }

			<Section
				title={ __( 'Business', 'polar-bear-seo-tool' ) }
				description={ __(
					'The name and logo come from General settings → Knowledge graph.',
					'polar-bear-seo-tool'
				) }
			>
				<Row label={ __( 'Business type', 'polar-bear-seo-tool' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						value={ s.business_type || 'LocalBusiness' }
						options={ ( data.businessTypes || [] ).map( ( t ) => ( {
							value: t,
							label: t.replace( /([a-z])([A-Z])/g, '$1 $2' ),
						} ) ) }
						onChange={ ( v ) =>
							set( 'local_seo.business_type', v )
						}
					/>
				</Row>
				{ field( 'phone', __( 'Phone', 'polar-bear-seo-tool' ), {
					type: 'tel',
					help: __(
						'With country code, for example +98 21 1234 5678.',
						'polar-bear-seo-tool'
					),
				} ) }
				{ field( 'email', __( 'Email', 'polar-bear-seo-tool' ), {
					type: 'email',
				} ) }
				{ field(
					'price_range',
					__( 'Price range', 'polar-bear-seo-tool' ),
					{
						help: __(
							'For example $$ or 100–500 USD.',
							'polar-bear-seo-tool'
						),
					}
				) }
			</Section>

			<Section title={ __( 'Address', 'polar-bear-seo-tool' ) }>
				{ field(
					'street',
					__( 'Street address', 'polar-bear-seo-tool' )
				) }
				{ field( 'locality', __( 'City', 'polar-bear-seo-tool' ) ) }
				{ field(
					'region',
					__( 'State or province', 'polar-bear-seo-tool' )
				) }
				{ field(
					'postal_code',
					__( 'Postal code', 'polar-bear-seo-tool' )
				) }
				{ field( 'country', __( 'Country', 'polar-bear-seo-tool' ), {
					help: __(
						'Two-letter code such as IR, US or DE.',
						'polar-bear-seo-tool'
					),
				} ) }
				{ field( 'latitude', __( 'Latitude', 'polar-bear-seo-tool' ), {
					help: __(
						'Optional. Right-click your location in a map app to copy it, for example 35.6892.',
						'polar-bear-seo-tool'
					),
				} ) }
				{ field(
					'longitude',
					__( 'Longitude', 'polar-bear-seo-tool' )
				) }
			</Section>

			<Section
				title={ __( 'Opening hours', 'polar-bear-seo-tool' ) }
				description={ __(
					'Add one row per set of days with the same hours. Leave empty if you have no public hours.',
					'polar-bear-seo-tool'
				) }
			>
				<div className="pbseo-section-body">
					{ hours.map( ( row, i ) => (
						<div className="pbseo-hours-row" key={ i }>
							<div className="pbseo-hours-row__days">
								{ DAYS.map( ( [ day, label ] ) => (
									<CheckboxControl
										key={ day }
										__nextHasNoMarginBottom
										label={ label }
										checked={ ( row.days || [] ).includes(
											day
										) }
										onChange={ ( v ) =>
											patch( i, {
												days: DAYS.map(
													( [ d ] ) => d
												).filter( ( d ) =>
													d === day
														? v
														: (
																row.days || []
														  ).includes( d )
												),
											} )
										}
									/>
								) ) }
							</div>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								type="time"
								label={ __( 'Opens', 'polar-bear-seo-tool' ) }
								value={ row.opens || '' }
								onChange={ ( v ) => patch( i, { opens: v } ) }
							/>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								type="time"
								label={ __( 'Closes', 'polar-bear-seo-tool' ) }
								value={ row.closes || '' }
								onChange={ ( v ) => patch( i, { closes: v } ) }
							/>
							<Button
								variant="tertiary"
								isDestructive
								size="small"
								onClick={ () =>
									setHours(
										hours.filter( ( r, j ) => j !== i )
									)
								}
							>
								{ __( 'Remove', 'polar-bear-seo-tool' ) }
							</Button>
						</div>
					) ) }
					<Button
						variant="secondary"
						onClick={ () =>
							setHours( [
								...hours,
								{
									days: [
										'Monday',
										'Tuesday',
										'Wednesday',
										'Thursday',
										'Friday',
									],
									opens: '09:00',
									closes: '17:00',
								},
							] )
						}
					>
						{ __( 'Add hours', 'polar-bear-seo-tool' ) }
					</Button>
				</div>
			</Section>
		</>
	);
}
