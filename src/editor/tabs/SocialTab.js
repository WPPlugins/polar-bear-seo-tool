/**
 * Social tab: Facebook (Open Graph) and X previews with their fields.
 */

import { __ } from '@wordpress/i18n';
import {
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';

import { config } from '../config';
import { ImageField } from '../../common/components';
import { replaceVariables } from '../../common/variables';

/**
 * Share card preview.
 *
 * @param {Object} props             Props.
 * @param          props.kind
 * @param          props.image
 * @param          props.title
 * @param          props.description
 * @param          props.host
 * @param          props.large
 * @return {Element} Card.
 */
function Card( { kind, image, title, description, host, large } ) {
	return (
		<div
			className={
				`pbseo-card pbseo-card--${ kind }` +
				( large ? ' is-large' : ' is-small' )
			}
			dir="auto"
		>
			<div className="pbseo-card__image">
				{ image ? (
					<img src={ image } alt="" />
				) : (
					<span>{ __( 'No image', 'polar-bear-seo-tool' ) }</span>
				) }
			</div>
			<div className="pbseo-card__text">
				<span className="pbseo-card__host" dir="ltr">
					{ host }
				</span>
				<span className="pbseo-card__title">{ title }</span>
				{ kind === 'facebook' && (
					<span className="pbseo-card__desc">{ description }</span>
				) }
			</div>
		</div>
	);
}

export default function SocialTab( { seo } ) {
	let host = '';
	try {
		host = new URL(
			seo.post.permalink || config.homeUrl
		).hostname.toUpperCase();
	} catch ( e ) {
		host = '';
	}
	const ogTitle =
		replaceVariables( seo.meta( 'og_title' ), seo.ctx ) ||
		seo.resolvedTitle;
	const ogDesc =
		replaceVariables( seo.meta( 'og_description' ), seo.ctx ) ||
		seo.resolvedDescription;
	const twTitle =
		replaceVariables( seo.meta( 'twitter_title' ), seo.ctx ) || ogTitle;
	const twDesc =
		replaceVariables( seo.meta( 'twitter_description' ), seo.ctx ) ||
		ogDesc;
	const twImage = seo.meta( 'twitter_image' ) || seo.image;
	const card = seo.meta( 'twitter_card' ) || config.twitterCard;

	return (
		<>
			<PanelBody
				title="Facebook / LinkedIn / WhatsApp"
				className="pbseo-panel"
			>
				<Card
					kind="facebook"
					image={ seo.image }
					title={ ogTitle }
					description={ ogDesc }
					host={ host }
					large
				/>
				<ImageField
					value={ seo.meta( 'og_image_id' ) }
					url={ seo.meta( 'og_image' ) }
					onChange={ ( id, url ) => {
						seo.setMeta( 'og_image_id', id );
						seo.setMeta( 'og_image', url );
					} }
				/>
				<p className="pbseo-muted">
					{ __(
						'Empty = featured image. 1200×630 px works everywhere.',
						'polar-bear-seo-tool'
					) }
				</p>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Title', 'polar-bear-seo-tool' ) }
					placeholder={ seo.resolvedTitle }
					value={ seo.meta( 'og_title' ) || '' }
					onChange={ ( v ) => seo.setMeta( 'og_title', v ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Description', 'polar-bear-seo-tool' ) }
					placeholder={ seo.resolvedDescription }
					value={ seo.meta( 'og_description' ) || '' }
					onChange={ ( v ) => seo.setMeta( 'og_description', v ) }
					rows={ 3 }
				/>
			</PanelBody>

			<PanelBody
				title="X (Twitter)"
				initialOpen={ false }
				className="pbseo-panel"
			>
				<Card
					kind="x"
					image={ twImage }
					title={ twTitle }
					description={ twDesc }
					host={ host }
					large={ card === 'summary_large_image' }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Card type', 'polar-bear-seo-tool' ) }
					value={ seo.meta( 'twitter_card' ) || '' }
					options={ [
						{
							value: '',
							label: __( 'Site default', 'polar-bear-seo-tool' ),
						},
						{
							value: 'summary_large_image',
							label: __( 'Large image', 'polar-bear-seo-tool' ),
						},
						{
							value: 'summary',
							label: __( 'Small image', 'polar-bear-seo-tool' ),
						},
					] }
					onChange={ ( v ) => seo.setMeta( 'twitter_card', v ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Title', 'polar-bear-seo-tool' ) }
					placeholder={ ogTitle }
					value={ seo.meta( 'twitter_title' ) || '' }
					onChange={ ( v ) => seo.setMeta( 'twitter_title', v ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Description', 'polar-bear-seo-tool' ) }
					placeholder={ ogDesc }
					value={ seo.meta( 'twitter_description' ) || '' }
					onChange={ ( v ) =>
						seo.setMeta( 'twitter_description', v )
					}
					rows={ 3 }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="url"
					label={ __( 'Image URL', 'polar-bear-seo-tool' ) }
					help={ __(
						'Empty = the Facebook image.',
						'polar-bear-seo-tool'
					) }
					value={ seo.meta( 'twitter_image' ) || '' }
					onChange={ ( v ) => seo.setMeta( 'twitter_image', v ) }
				/>
			</PanelBody>
		</>
	);
}
