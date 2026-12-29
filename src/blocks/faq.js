/**
 * FAQ block: questions and answers with FAQPage schema (added by PHP).
 */

import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import { Button, PanelBody } from '@wordpress/components';

import metadata from '../../blocks/faq/block.json';
import { HeadingLevel, icons, moveItem, patchItem, uid } from './shared';

function Edit( { attributes, setAttributes } ) {
	const { questions, headingLevel } = attributes;
	const tag = 'h' + headingLevel;
	const set = ( next ) => setAttributes( { questions: next } );
	const add = () =>
		set( [ ...questions, { id: uid(), question: '', answer: '' } ] );
	const list = questions.length
		? questions
		: [ { id: 'new', question: '', answer: '' } ];

	return (
		<div { ...useBlockProps( { className: 'pbseo-faq' } ) }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'polar-bear-seo-tool' ) }>
					<HeadingLevel
						value={ headingLevel }
						onChange={ ( v ) =>
							setAttributes( { headingLevel: v } )
						}
					/>
					<p className="pbseo-block-help">
						{ __(
							'The questions are added to the page as FAQPage structured data.',
							'polar-bear-seo-tool'
						) }
					</p>
				</PanelBody>
			</InspectorControls>
			{ list.map( ( item, index ) => (
				<div className="pbseo-faq__item" key={ item.id }>
					<RichText
						tagName={ tag }
						className="pbseo-faq__question"
						placeholder={ __( 'Question…', 'polar-bear-seo-tool' ) }
						value={ item.question }
						allowedFormats={ [] }
						onChange={ ( v ) =>
							set(
								questions.length
									? patchItem( questions, index, {
											question: v,
									  } )
									: [ { id: uid(), question: v, answer: '' } ]
							)
						}
					/>
					<RichText
						tagName="div"
						multiline={ false }
						className="pbseo-faq__answer"
						placeholder={ __( 'Answer…', 'polar-bear-seo-tool' ) }
						value={ item.answer }
						onChange={ ( v ) =>
							set(
								questions.length
									? patchItem( questions, index, {
											answer: v,
									  } )
									: [ { id: uid(), question: '', answer: v } ]
							)
						}
					/>
					{ questions.length > 0 && (
						<div className="pbseo-block-item-tools">
							<Button
								size="small"
								icon={ icons.up }
								label={ __( 'Move up', 'polar-bear-seo-tool' ) }
								disabled={ index === 0 }
								onClick={ () =>
									set( moveItem( questions, index, -1 ) )
								}
							/>
							<Button
								size="small"
								icon={ icons.down }
								label={ __(
									'Move down',
									'polar-bear-seo-tool'
								) }
								disabled={ index === questions.length - 1 }
								onClick={ () =>
									set( moveItem( questions, index, 1 ) )
								}
							/>
							<Button
								size="small"
								icon={ icons.trash }
								isDestructive
								label={ __(
									'Remove question',
									'polar-bear-seo-tool'
								) }
								onClick={ () =>
									set(
										questions.filter(
											( _, i ) => i !== index
										)
									)
								}
							/>
						</div>
					) }
				</div>
			) ) }
			<Button variant="secondary" icon={ icons.plus } onClick={ add }>
				{ __( 'Add question', 'polar-bear-seo-tool' ) }
			</Button>
		</div>
	);
}

function save( { attributes } ) {
	const { questions, headingLevel } = attributes;
	const tag = 'h' + headingLevel;
	return (
		<div { ...useBlockProps.save( { className: 'pbseo-faq' } ) }>
			{ questions
				.filter( ( item ) => item.question )
				.map( ( item ) => (
					<div
						className="pbseo-faq__item"
						id={ 'faq-' + item.id }
						key={ item.id }
					>
						<RichText.Content
							tagName={ tag }
							className="pbseo-faq__question"
							value={ item.question }
						/>
						<RichText.Content
							tagName="div"
							className="pbseo-faq__answer"
							value={ item.answer }
						/>
					</div>
				) ) }
		</div>
	);
}

export default { metadata, settings: { edit: Edit, save } };
