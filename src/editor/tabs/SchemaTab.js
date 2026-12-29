/**
 * Schema tab: automatic schema summary plus extra schema.org nodes edited as JSON.
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Dropdown,
	MenuGroup,
	MenuItem,
	PanelBody,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

import { config } from '../config';

/**
 * Starting points for common types. Values are placeholders the user replaces.
 *
 * @return {Object} Type => node.
 */
function templates() {
	return {
		FAQPage: {
			'@type': 'FAQPage',
			mainEntity: [
				{
					'@type': 'Question',
					name: __( 'Question?', 'polar-bear-seo-tool' ),
					acceptedAnswer: {
						'@type': 'Answer',
						text: __( 'Answer.', 'polar-bear-seo-tool' ),
					},
				},
			],
		},
		HowTo: {
			'@type': 'HowTo',
			name: '',
			totalTime: 'PT30M',
			step: [ { '@type': 'HowToStep', name: '', text: '' } ],
		},
		Product: {
			'@type': 'Product',
			name: '',
			image: '',
			description: '',
			sku: '',
			brand: { '@type': 'Brand', name: '' },
			offers: {
				'@type': 'Offer',
				price: '',
				priceCurrency: 'USD',
				availability: 'https://schema.org/InStock',
				url: '',
			},
		},
		Event: {
			'@type': 'Event',
			name: '',
			startDate: '',
			endDate: '',
			eventAttendanceMode:
				'https://schema.org/OfflineEventAttendanceMode',
			location: { '@type': 'Place', name: '', address: '' },
		},
		Recipe: {
			'@type': 'Recipe',
			name: '',
			image: '',
			recipeIngredient: [ '' ],
			recipeInstructions: [ { '@type': 'HowToStep', text: '' } ],
			totalTime: 'PT45M',
		},
		Course: {
			'@type': 'Course',
			name: '',
			description: '',
			provider: { '@type': 'Organization', name: config.siteName || '' },
		},
		LocalBusiness: {
			'@type': 'LocalBusiness',
			name: config.siteName || '',
			address: {
				'@type': 'PostalAddress',
				streetAddress: '',
				addressLocality: '',
				addressCountry: '',
			},
			telephone: '',
			openingHours: 'Mo-Fr 09:00-17:00',
		},
		VideoObject: {
			'@type': 'VideoObject',
			name: '',
			description: '',
			thumbnailUrl: '',
			uploadDate: '',
			contentUrl: '',
		},
		JobPosting: {
			'@type': 'JobPosting',
			title: '',
			description: '',
			datePosted: '',
			hiringOrganization: {
				'@type': 'Organization',
				name: config.siteName || '',
			},
			jobLocation: {
				'@type': 'Place',
				address: { '@type': 'PostalAddress', addressCountry: '' },
			},
		},
		Custom: { '@type': 'Thing' },
	};
}

/**
 * One editable node.
 *
 * @param {Object} props          Props.
 * @param          props.node
 * @param          props.onChange
 * @param          props.onRemove
 * @return {Element} Editor.
 */
function NodeEditor( { node, onChange, onRemove } ) {
	const [ text, setText ] = useState( () => JSON.stringify( node, null, 2 ) );
	const [ error, setError ] = useState( '' );

	// Re-sync when the node changes from outside (not from typing here).
	useEffect( () => {
		setText( ( current ) => {
			try {
				if (
					JSON.stringify( JSON.parse( current ) ) ===
					JSON.stringify( node )
				) {
					return current;
				}
			} catch ( e ) {}
			return JSON.stringify( node, null, 2 );
		} );
	}, [ node ] );

	const commit = ( value ) => {
		setText( value );
		try {
			const parsed = JSON.parse( value );
			if (
				! parsed ||
				typeof parsed !== 'object' ||
				Array.isArray( parsed ) ||
				! parsed[ '@type' ]
			) {
				setError(
					__(
						'The node must be a JSON object with an "@type".',
						'polar-bear-seo-tool'
					)
				);
				return;
			}
			setError( '' );
			onChange( parsed );
		} catch ( e ) {
			setError(
				__( 'Invalid JSON:', 'polar-bear-seo-tool' ) + ' ' + e.message
			);
		}
	};

	const type = Array.isArray( node[ '@type' ] )
		? node[ '@type' ].join( ', ' )
		: node[ '@type' ];
	return (
		<div className="pbseo-schema-node">
			<div className="pbseo-schema-node__head">
				<strong>{ type }</strong>
				<Button
					size="small"
					variant="tertiary"
					isDestructive
					onClick={ onRemove }
				>
					{ __( 'Remove', 'polar-bear-seo-tool' ) }
				</Button>
			</div>
			<TextareaControl
				__nextHasNoMarginBottom
				className="pbseo-schema-node__json"
				label={ sprintf(
					/* translators: %s: schema type. */
					__( '%s JSON-LD', 'polar-bear-seo-tool' ),
					type
				) }
				hideLabelFromVision
				value={ text }
				onChange={ commit }
				rows={ 10 }
				dir="ltr"
				spellCheck={ false }
			/>
			{ error && <p className="pbseo-warning">{ error }</p> }
		</div>
	);
}

export default function SchemaTab( { seo } ) {
	const nodes = seo.meta( 'schema' ) || [];
	const auto =
		config.schemaType && config.schemaType !== 'none'
			? config.schemaType
			: '';
	const replacesAuto = nodes.some( ( n ) =>
		[
			'Article',
			'BlogPosting',
			'NewsArticle',
			'TechArticle',
			'ScholarlyArticle',
			'Report',
		].includes( n[ '@type' ] )
	);

	const update = ( next ) => seo.setMeta( 'schema', next );

	return (
		<PanelBody className="pbseo-panel">
			<div className="pbseo-schema-auto">
				<span className="pbseo-field__label">
					{ __( 'Automatic schema', 'polar-bear-seo-tool' ) }
				</span>
				<p>
					{ [
						'WebPage',
						'BreadcrumbList',
						auto && ! replacesAuto ? auto : null,
						auto && ! replacesAuto ? 'Person' : null,
					]
						.filter( Boolean )
						.join( ' · ' ) }
				</p>
				{ replacesAuto && (
					<p className="pbseo-muted">
						{ __(
							'Your article node below replaces the automatic one.',
							'polar-bear-seo-tool'
						) }
					</p>
				) }
			</div>

			{ nodes.map( ( node, index ) => (
				<NodeEditor
					key={ index }
					node={ node }
					onChange={ ( value ) =>
						update(
							nodes.map( ( n, i ) => ( i === index ? value : n ) )
						)
					}
					onRemove={ () =>
						update( nodes.filter( ( _, i ) => i !== index ) )
					}
				/>
			) ) }

			<Dropdown
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						variant="secondary"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						className="pbseo-schema-add"
					>
						{ __( 'Add schema', 'polar-bear-seo-tool' ) }
					</Button>
				) }
				renderContent={ ( { onClose } ) => (
					<MenuGroup>
						{ Object.entries( templates() ).map(
							( [ name, node ] ) => (
								<MenuItem
									key={ name }
									onClick={ () => {
										update( [ ...nodes, node ] );
										onClose();
									} }
								>
									{ name === 'Custom'
										? __(
												'Custom (any type)',
												'polar-bear-seo-tool'
										  )
										: name }
								</MenuItem>
							)
						) }
					</MenuGroup>
				) }
			/>
			<p className="pbseo-muted">
				{ __(
					'Only describe what is visible on the page. Search engines may ignore or penalize schema that does not match the content.',
					'polar-bear-seo-tool'
				) }
			</p>
		</PanelBody>
	);
}
