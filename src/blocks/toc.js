/**
 * Table of contents block: lists the headings of the post and gives every
 * heading an anchor so the links work.
 */

import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	RichText,
	useBlockProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl, ToggleControl } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';

import metadata from '../../blocks/toc/block.json';
import { slugify } from './shared';

/**
 * All heading blocks in document order, including nested ones.
 *
 * @param {Array} blocks Blocks.
 * @return {Array} Heading blocks.
 */
function findHeadings( blocks ) {
	return blocks.flatMap( ( block ) => [
		...( block.name === 'core/heading' ? [ block ] : [] ),
		...findHeadings( block.innerBlocks || [] ),
	] );
}

/**
 * Plain text of a rich-text attribute.
 *
 * @param {*} value Attribute value (string or RichTextData).
 * @return {string} Text.
 */
function plain( value ) {
	// A parsed document is inert: scripts and event handlers in it never run.
	const doc = new window.DOMParser().parseFromString(
		String( value ?? '' ),
		'text/html'
	);
	return ( doc.body.textContent || '' ).trim();
}

function Edit( { attributes, setAttributes } ) {
	const { title, headings, minLevel, maxLevel, ordered } = attributes;
	const blocks = useSelect(
		( select ) => findHeadings( select( blockEditorStore ).getBlocks() ),
		[]
	);
	const { updateBlockAttributes } = useDispatch( blockEditorStore );

	// Default title in the editor's language, stored once.
	useEffect( () => {
		if ( title === undefined ) {
			setAttributes( {
				title: __( 'Table of contents', 'polar-bear-seo-tool' ),
			} );
		}
	}, [ title, setAttributes ] );

	// Keep anchors and the stored list in step with the headings.
	useEffect( () => {
		const used = new Set();
		const list = [];
		blocks.forEach( ( block ) => {
			const level = block.attributes.level || 2;
			const text = plain( block.attributes.content );
			if ( ! text ) {
				return;
			}
			let anchor = block.attributes.anchor;
			if ( ! anchor || used.has( anchor ) ) {
				const base = slugify( text );
				anchor = base;
				for ( let n = 2; used.has( anchor ); n++ ) {
					anchor = base + '-' + n;
				}
				updateBlockAttributes( block.clientId, { anchor } );
			}
			used.add( anchor );
			if ( level >= minLevel && level <= maxLevel ) {
				list.push( { level, text, anchor } );
			}
		} );
		if ( JSON.stringify( list ) !== JSON.stringify( headings ) ) {
			setAttributes( { headings: list } );
		}
	}, [
		blocks,
		minLevel,
		maxLevel,
		headings,
		setAttributes,
		updateBlockAttributes,
	] );

	const ListTag = ordered ? 'ol' : 'ul';
	const levels = [ 2, 3, 4, 5, 6 ].map( ( level ) => ( {
		value: String( level ),
		label: 'H' + level,
	} ) );

	return (
		<nav { ...useBlockProps( { className: 'pbseo-toc' } ) }>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'polar-bear-seo-tool' ) }>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'From level', 'polar-bear-seo-tool' ) }
						value={ String( minLevel ) }
						options={ levels }
						onChange={ ( v ) =>
							setAttributes( {
								minLevel: parseInt( v, 10 ),
								maxLevel: Math.max(
									parseInt( v, 10 ),
									maxLevel
								),
							} )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'To level', 'polar-bear-seo-tool' ) }
						value={ String( maxLevel ) }
						options={ levels.filter(
							( l ) => parseInt( l.value, 10 ) >= minLevel
						) }
						onChange={ ( v ) =>
							setAttributes( { maxLevel: parseInt( v, 10 ) } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Numbered list', 'polar-bear-seo-tool' ) }
						checked={ ordered }
						onChange={ ( v ) => setAttributes( { ordered: v } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<RichText
				tagName="p"
				className="pbseo-toc__title"
				placeholder={ __( 'Title (optional)', 'polar-bear-seo-tool' ) }
				allowedFormats={ [] }
				value={ title || '' }
				onChange={ ( v ) => setAttributes( { title: v } ) }
			/>
			{ headings.length ? (
				<ListTag className="pbseo-toc__list">
					{ headings.map( ( h ) => (
						<li
							key={ h.anchor }
							className={ `pbseo-toc__item pbseo-toc__level-${
								h.level - minLevel
							}` }
						>
							<a href={ '#' + h.anchor }>{ h.text }</a>
						</li>
					) ) }
				</ListTag>
			) : (
				<p className="pbseo-block-help">
					{ __(
						'Add headings to the post and they will appear here.',
						'polar-bear-seo-tool'
					) }
				</p>
			) }
		</nav>
	);
}

function save( { attributes } ) {
	const { title, headings, minLevel, ordered } = attributes;
	const ListTag = ordered ? 'ol' : 'ul';
	if ( ! headings.length ) {
		return null;
	}
	return (
		<nav
			{ ...useBlockProps.save( {
				className: 'pbseo-toc',
				'aria-label': title ? undefined : 'Table of contents',
			} ) }
		>
			{ title && (
				<RichText.Content
					tagName="p"
					className="pbseo-toc__title"
					value={ title }
				/>
			) }
			<ListTag className="pbseo-toc__list">
				{ headings.map( ( h ) => (
					<li
						key={ h.anchor }
						className={ `pbseo-toc__item pbseo-toc__level-${
							h.level - minLevel
						}` }
					>
						<a href={ '#' + h.anchor }>{ h.text }</a>
					</li>
				) ) }
			</ListTag>
		</nav>
	);
}

export default { metadata, settings: { edit: Edit, save } };
