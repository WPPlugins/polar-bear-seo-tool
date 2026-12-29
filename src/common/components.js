/**
 * Small UI building blocks shared by the settings screen and the editor.
 */

import { __ } from '@wordpress/i18n';
import {
	Button,
	CheckboxControl,
	Dropdown,
	MenuGroup,
	MenuItem,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { MediaUpload } from '@wordpress/media-utils';

/**
 * Card-like section with a title and optional description.
 *
 * @param {Object} props             Props.
 * @param          props.title
 * @param          props.description
 * @param          props.children
 * @param          props.actions
 * @return {Element} Section.
 */
export function Section( { title, description, children, actions } ) {
	return (
		<section className="pbseo-section">
			{ ( title || description || actions ) && (
				<header className="pbseo-section__header">
					<div>
						<h2 className="pbseo-section__title">{ title }</h2>
						{ description && (
							<p className="pbseo-section__desc">
								{ description }
							</p>
						) }
					</div>
					{ actions && (
						<div className="pbseo-section__actions">
							{ actions }
						</div>
					) }
				</header>
			) }
			<div className="pbseo-section__body">{ children }</div>
		</section>
	);
}

/**
 * A labelled row: label + help on one side, control on the other.
 *
 * @param {Object} props          Props.
 * @param          props.label
 * @param          props.help
 * @param          props.children
 * @return {Element} Row.
 */
export function Row( { label, help, children } ) {
	return (
		<div className="pbseo-row">
			<div className="pbseo-row__label">
				<span className="pbseo-row__title">{ label }</span>
				{ help && <span className="pbseo-row__help">{ help }</span> }
			</div>
			<div className="pbseo-row__control">{ children }</div>
		</div>
	);
}

/**
 * Text or textarea input with an "Insert variable" menu and live preview.
 *
 * @param {Object}   props             Props.
 * @param {string}   props.value       Value.
 * @param {Function} props.onChange    Change handler.
 * @param {Object}   props.variables   Variable catalog (name => description).
 * @param {boolean}  props.multiline   Textarea instead of input.
 * @param {string}   props.preview     Preview text (already replaced).
 * @param {string}   props.label       Accessible label.
 * @param {string}   props.placeholder Placeholder.
 * @param {number}   props.limit       Character count to warn above.
 * @return {Element} Control.
 */
export function VariableInput( {
	value,
	onChange,
	variables,
	multiline,
	preview,
	label,
	placeholder,
	limit,
} ) {
	const ref = useRef();
	const Control = multiline ? TextareaControl : TextControl;

	const insert = ( name, close ) => {
		// e.g. %title% or %customfield(key)% (the user then edits "key").
		const token = '%' + name + '%';
		const el = ref.current?.querySelector( 'input,textarea' );
		const current = value || '';
		if ( el && typeof el.selectionStart === 'number' ) {
			const start = el.selectionStart;
			const end = el.selectionEnd;
			const before = current.slice( 0, start );
			const spacer = before && ! /\s$/.test( before ) ? ' ' : '';
			onChange( before + spacer + token + current.slice( end ) );
		} else {
			onChange( ( current ? current + ' ' : '' ) + token );
		}
		close();
	};

	const length = ( preview || '' ).length;

	return (
		<div className="pbseo-varinput" ref={ ref }>
			<div className="pbseo-varinput__field">
				<Control
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ label }
					hideLabelFromVision={ !! label }
					value={ value || '' }
					placeholder={ placeholder }
					onChange={ onChange }
					rows={ 3 }
				/>
				{ variables && (
					<Dropdown
						className="pbseo-varinput__menu"
						popoverProps={ { placement: 'bottom-end' } }
						renderToggle={ ( { isOpen, onToggle } ) => (
							<Button
								size="small"
								variant="tertiary"
								onClick={ onToggle }
								aria-expanded={ isOpen }
								className="pbseo-varinput__toggle"
								label={ __(
									'Insert variable',
									'polar-bear-seo-tool'
								) }
								showTooltip
							>
								%
							</Button>
						) }
						renderContent={ ( { onClose } ) => (
							<MenuGroup
								label={ __(
									'Variables',
									'polar-bear-seo-tool'
								) }
								className="pbseo-varinput__list"
							>
								{ Object.entries( variables ).map(
									( [ name, desc ] ) => (
										<MenuItem
											key={ name }
											onClick={ () =>
												insert( name, onClose )
											}
											info={ desc }
										>
											{ '%' + name + '%' }
										</MenuItem>
									)
								) }
							</MenuGroup>
						) }
					/>
				) }
			</div>
			{ preview !== undefined && (
				<div className="pbseo-varinput__preview">
					<span className="pbseo-varinput__preview-text">
						{ preview || '—' }
					</span>
					{ limit ? (
						<span
							className={
								'pbseo-count' +
								( length > limit ? ' is-over' : '' )
							}
						>
							{ length } / { limit }
						</span>
					) : null }
				</div>
			) }
		</div>
	);
}

/**
 * Robots flags as a group of checkboxes.
 *
 * @param {Object}   props          Props.
 * @param {string[]} props.value    Flags.
 * @param {Function} props.onChange Change handler.
 * @return {Element} Control.
 */
export function RobotsControl( { value, onChange } ) {
	const flags = value || [];
	const options = [
		[
			'noindex',
			__( 'No index', 'polar-bear-seo-tool' ),
			__( 'Keep out of search results', 'polar-bear-seo-tool' ),
		],
		[
			'nofollow',
			__( 'No follow', 'polar-bear-seo-tool' ),
			__( 'Do not follow links on the page', 'polar-bear-seo-tool' ),
		],
		[
			'noarchive',
			__( 'No archive', 'polar-bear-seo-tool' ),
			__( 'Do not show a cached copy', 'polar-bear-seo-tool' ),
		],
		[
			'nosnippet',
			__( 'No snippet', 'polar-bear-seo-tool' ),
			__( 'Do not show a text snippet', 'polar-bear-seo-tool' ),
		],
		[
			'noimageindex',
			__( 'No image index', 'polar-bear-seo-tool' ),
			__( 'Do not index images on the page', 'polar-bear-seo-tool' ),
		],
	];
	return (
		<div className="pbseo-robots">
			{ options.map( ( [ flag, label, help ] ) => (
				<CheckboxControl
					__nextHasNoMarginBottom
					key={ flag }
					label={ label }
					help={ help }
					checked={ flags.includes( flag ) }
					onChange={ ( on ) =>
						onChange(
							on
								? [ ...flags, flag ]
								: flags.filter( ( f ) => f !== flag )
						)
					}
				/>
			) ) }
		</div>
	);
}

/**
 * Image picker storing an attachment ID.
 *
 * @param {Object}   props          Props.
 * @param {number}   props.value    Attachment ID.
 * @param {string}   props.url      Current image URL for the preview.
 * @param {Function} props.onChange Called with (id, url).
 * @return {Element} Control.
 */
export function ImageField( { value, url, onChange } ) {
	return (
		<MediaUpload
			allowedTypes={ [ 'image' ] }
			value={ value }
			onSelect={ ( media ) => onChange( media.id, media.url ) }
			render={ ( { open } ) => (
				<div className="pbseo-image">
					{ url ? (
						<button
							type="button"
							className="pbseo-image__preview"
							onClick={ open }
						>
							<img src={ url } alt="" />
						</button>
					) : null }
					<div className="pbseo-image__buttons">
						<Button
							variant="secondary"
							size="compact"
							onClick={ open }
						>
							{ url
								? __( 'Replace image', 'polar-bear-seo-tool' )
								: __( 'Choose image', 'polar-bear-seo-tool' ) }
						</Button>
						{ value ? (
							<Button
								variant="tertiary"
								size="compact"
								isDestructive
								onClick={ () => onChange( 0, '' ) }
							>
								{ __( 'Remove', 'polar-bear-seo-tool' ) }
							</Button>
						) : null }
					</div>
				</div>
			) }
		/>
	);
}

/**
 * Round score badge.
 *
 * @param {Object} props       Props.
 * @param {number} props.score Score.
 * @param {string} props.band  good|ok|bad|none.
 * @param {string} props.size  small|large.
 * @return {Element} Badge.
 */
export function ScoreRing( { score, band, size = 'large' } ) {
	const radius = size === 'large' ? 26 : 9;
	const stroke = size === 'large' ? 6 : 3;
	const box = ( radius + stroke ) * 2;
	const circumference = 2 * Math.PI * radius;
	const offset =
		circumference *
		( 1 - Math.max( 0, Math.min( 100, score || 0 ) ) / 100 );
	return (
		<span
			className={ `pbseo-ring pbseo-ring--${ size } is-${ band }` }
			role="img"
			aria-label={ `${ score } / 100` }
		>
			<svg
				width={ box }
				height={ box }
				viewBox={ `0 0 ${ box } ${ box }` }
				aria-hidden="true"
			>
				<circle
					className="pbseo-ring__track"
					cx={ box / 2 }
					cy={ box / 2 }
					r={ radius }
					strokeWidth={ stroke }
					fill="none"
				/>
				<circle
					className="pbseo-ring__value"
					cx={ box / 2 }
					cy={ box / 2 }
					r={ radius }
					strokeWidth={ stroke }
					fill="none"
					strokeDasharray={ circumference }
					strokeDashoffset={ offset }
					strokeLinecap="round"
					transform={ `rotate(-90 ${ box / 2 } ${ box / 2 })` }
				/>
			</svg>
			{ size === 'large' && (
				<span className="pbseo-ring__label">{ score || 0 }</span>
			) }
		</span>
	);
}
