/**
 * How-to block: steps with HowTo schema (added by PHP).
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	InspectorControls,
	MediaUpload,
	MediaUploadCheck,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import { Button, PanelBody, TextControl } from '@wordpress/components';

import metadata from '../../blocks/howto/block.json';
import { HeadingLevel, icons, moveItem, patchItem, uid } from './shared';

/**
 * "Total time: 1 hour 20 minutes" text.
 *
 * @param {number} hours   Hours.
 * @param {number} minutes Minutes.
 * @return {string} Text.
 */
function durationText( hours, minutes ) {
	const parts = [];
	if ( hours ) {
		/* translators: %d: number of hours. */
		parts.push( sprintf( __( '%d h', 'polar-bear-seo-tool' ), hours ) );
	}
	if ( minutes ) {
		/* translators: %d: number of minutes. */
		parts.push( sprintf( __( '%d min', 'polar-bear-seo-tool' ), minutes ) );
	}
	return parts.join( ' ' );
}

function Edit( { attributes, setAttributes } ) {
	const { description, hours, minutes, steps, headingLevel } = attributes;
	const tag = 'h' + headingLevel;
	const set = ( next ) => setAttributes( { steps: next } );
	// The visible text is stored so the saved markup never depends on the editor language.
	const setTime = ( h, m ) =>
		setAttributes( {
			hours: h,
			minutes: m,
			timeText:
				h || m
					? __( 'Total time:', 'polar-bear-seo-tool' ) +
					  ' ' +
					  durationText( h, m )
					: '',
		} );
	const list = steps.length ? steps : [ { id: 'new', title: '', text: '' } ];
	const update = ( index, patch ) =>
		set(
			steps.length
				? patchItem( steps, index, patch )
				: [ { id: uid(), title: '', text: '', ...patch } ]
		);

	return (
		<div { ...useBlockProps( { className: 'pbseo-howto' } ) }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'polar-bear-seo-tool' ) }>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 0 }
						label={ __(
							'Total time: hours',
							'polar-bear-seo-tool'
						) }
						value={ hours || '' }
						onChange={ ( v ) =>
							setTime(
								Math.max( 0, parseInt( v, 10 ) || 0 ),
								minutes
							)
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						min={ 0 }
						max={ 59 }
						label={ __(
							'Total time: minutes',
							'polar-bear-seo-tool'
						) }
						value={ minutes || '' }
						onChange={ ( v ) =>
							setTime(
								hours,
								Math.min(
									59,
									Math.max( 0, parseInt( v, 10 ) || 0 )
								)
							)
						}
					/>
					<HeadingLevel
						value={ headingLevel }
						onChange={ ( v ) =>
							setAttributes( { headingLevel: v } )
						}
					/>
					<p className="pbseo-block-help">
						{ __(
							'The steps are added to the page as HowTo structured data, named after the post title.',
							'polar-bear-seo-tool'
						) }
					</p>
				</PanelBody>
			</InspectorControls>
			<RichText
				tagName="p"
				className="pbseo-howto__description"
				placeholder={ __(
					'Short introduction (optional)…',
					'polar-bear-seo-tool'
				) }
				value={ description }
				onChange={ ( v ) => setAttributes( { description: v } ) }
			/>
			{ ( hours > 0 || minutes > 0 ) && (
				<p className="pbseo-howto__duration">
					{ __( 'Total time:', 'polar-bear-seo-tool' ) }{ ' ' }
					{ durationText( hours, minutes ) }
				</p>
			) }
			<ol className="pbseo-howto__steps">
				{ list.map( ( step, index ) => (
					<li className="pbseo-howto__step" key={ step.id }>
						<RichText
							tagName={ tag }
							className="pbseo-howto__step-title"
							placeholder={ __(
								'Step title…',
								'polar-bear-seo-tool'
							) }
							allowedFormats={ [] }
							value={ step.title }
							onChange={ ( v ) => update( index, { title: v } ) }
						/>
						{ step.imageUrl && (
							<img
								className="pbseo-howto__image"
								src={ step.imageUrl }
								alt=""
							/>
						) }
						<RichText
							tagName="div"
							className="pbseo-howto__text"
							placeholder={ __(
								'Describe this step…',
								'polar-bear-seo-tool'
							) }
							value={ step.text }
							onChange={ ( v ) => update( index, { text: v } ) }
						/>
						<div className="pbseo-block-item-tools">
							<MediaUploadCheck>
								<MediaUpload
									allowedTypes={ [ 'image' ] }
									value={ step.imageId }
									onSelect={ ( media ) =>
										update( index, {
											imageId: media.id,
											imageUrl:
												media.sizes?.large?.url ||
												media.url,
										} )
									}
									render={ ( { open } ) => (
										<Button
											size="small"
											icon={ icons.image }
											onClick={ open }
										>
											{ step.imageUrl
												? __(
														'Change image',
														'polar-bear-seo-tool'
												  )
												: __(
														'Add image',
														'polar-bear-seo-tool'
												  ) }
										</Button>
									) }
								/>
							</MediaUploadCheck>
							{ step.imageUrl && (
								<Button
									size="small"
									isDestructive
									onClick={ () =>
										update( index, {
											imageId: 0,
											imageUrl: '',
										} )
									}
								>
									{ __(
										'Remove image',
										'polar-bear-seo-tool'
									) }
								</Button>
							) }
							{ steps.length > 0 && (
								<>
									<Button
										size="small"
										icon={ icons.up }
										label={ __(
											'Move up',
											'polar-bear-seo-tool'
										) }
										disabled={ index === 0 }
										onClick={ () =>
											set( moveItem( steps, index, -1 ) )
										}
									/>
									<Button
										size="small"
										icon={ icons.down }
										label={ __(
											'Move down',
											'polar-bear-seo-tool'
										) }
										disabled={ index === steps.length - 1 }
										onClick={ () =>
											set( moveItem( steps, index, 1 ) )
										}
									/>
									<Button
										size="small"
										icon={ icons.trash }
										isDestructive
										label={ __(
											'Remove step',
											'polar-bear-seo-tool'
										) }
										onClick={ () =>
											set(
												steps.filter(
													( _, i ) => i !== index
												)
											)
										}
									/>
								</>
							) }
						</div>
					</li>
				) ) }
			</ol>
			<Button
				variant="secondary"
				icon={ icons.plus }
				onClick={ () =>
					set( [ ...steps, { id: uid(), title: '', text: '' } ] )
				}
			>
				{ __( 'Add step', 'polar-bear-seo-tool' ) }
			</Button>
		</div>
	);
}

function save( { attributes } ) {
	const { description, timeText, steps, headingLevel } = attributes;
	const tag = 'h' + headingLevel;
	return (
		<div { ...useBlockProps.save( { className: 'pbseo-howto' } ) }>
			{ description && (
				<RichText.Content
					tagName="p"
					className="pbseo-howto__description"
					value={ description }
				/>
			) }
			{ timeText && (
				<p className="pbseo-howto__duration">{ timeText }</p>
			) }
			<ol className="pbseo-howto__steps">
				{ steps
					.filter( ( step ) => step.title || step.text )
					.map( ( step ) => (
						<li
							className="pbseo-howto__step"
							id={ 'step-' + step.id }
							key={ step.id }
						>
							<RichText.Content
								tagName={ tag }
								className="pbseo-howto__step-title"
								value={ step.title }
							/>
							{ step.imageUrl && (
								<img
									className="pbseo-howto__image"
									src={ step.imageUrl }
									alt=""
								/>
							) }
							<RichText.Content
								tagName="div"
								className="pbseo-howto__text"
								value={ step.text }
							/>
						</li>
					) ) }
			</ol>
		</div>
	);
}

export default { metadata, settings: { edit: Edit, save } };
