/**
 * Image SEO: ALT and title templates, letter case, avatar ALT.
 */

import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import { Row, Section } from '../../common/components';

export default function Images( { settings, set } ) {
	const s = settings.image_seo || {};
	const enabled = !! settings.modules?.image_seo;
	const cases = [
		{ value: 'none', label: __( 'Keep as is', 'polar-bear-seo-tool' ) },
		{
			value: 'sentence',
			label: __( 'Sentence case', 'polar-bear-seo-tool' ),
		},
		{ value: 'title', label: __( 'Title Case', 'polar-bear-seo-tool' ) },
		{ value: 'lower', label: __( 'lower case', 'polar-bear-seo-tool' ) },
		{ value: 'upper', label: __( 'UPPER CASE', 'polar-bear-seo-tool' ) },
	];
	const varsHelp = sprintf(
		/* translators: 1: list of image variables, 2: list of post variables. */
		__(
			'Image variables: %1$s. Post variables such as %2$s also work.',
			'polar-bear-seo-tool'
		),
		'%imagename%, %imagetitle%, %imagecaption%',
		'%title%, %sitename%, %focuskw%'
	);

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Image SEO', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Fill in missing ALT and title text of images when the page is shown. Your media library is not changed, and ALT text you wrote yourself is kept.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			{ ! enabled && (
				<Notice status="warning" isDismissible={ false }>
					{ __( 'Image SEO is off.', 'polar-bear-seo-tool' ) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => set( 'modules.image_seo', true ) }
					>
						{ __(
							'Turn it on (then save)',
							'polar-bear-seo-tool'
						) }
					</Button>
				</Notice>
			) }

			<Section title={ __( 'ALT text', 'polar-bear-seo-tool' ) }>
				<Row
					label={ __( 'Add missing ALT', 'polar-bear-seo-tool' ) }
					help={ __(
						'ALT text describes the image to screen readers and image search.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Add ALT to images without one',
							'polar-bear-seo-tool'
						) }
						checked={ !! s.add_alt }
						onChange={ ( v ) => set( 'image_seo.add_alt', v ) }
					/>
				</Row>
				<Row label={ __( 'ALT template', 'polar-bear-seo-tool' ) }>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						value={ s.alt_template || '' }
						help={ varsHelp }
						disabled={ ! s.add_alt }
						onChange={ ( v ) => set( 'image_seo.alt_template', v ) }
					/>
				</Row>
				<Row label={ __( 'ALT letter case', 'polar-bear-seo-tool' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						value={ s.alt_case || 'none' }
						options={ cases }
						onChange={ ( v ) => set( 'image_seo.alt_case', v ) }
					/>
				</Row>
				<Row label={ __( 'Avatars', 'polar-bear-seo-tool' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Give avatars the person’s name as ALT',
							'polar-bear-seo-tool'
						) }
						checked={ !! s.avatar_alt }
						onChange={ ( v ) => set( 'image_seo.avatar_alt', v ) }
					/>
				</Row>
			</Section>

			<Section title={ __( 'Title attribute', 'polar-bear-seo-tool' ) }>
				<Row
					label={ __( 'Add missing title', 'polar-bear-seo-tool' ) }
					help={ __(
						'Shown as a tooltip on hover. It has little effect on rankings.',
						'polar-bear-seo-tool'
					) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Add title to images without one',
							'polar-bear-seo-tool'
						) }
						checked={ !! s.add_title }
						onChange={ ( v ) => set( 'image_seo.add_title', v ) }
					/>
				</Row>
				<Row label={ __( 'Title template', 'polar-bear-seo-tool' ) }>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						value={ s.title_template || '' }
						help={ varsHelp }
						disabled={ ! s.add_title }
						onChange={ ( v ) =>
							set( 'image_seo.title_template', v )
						}
					/>
				</Row>
				<Row label={ __( 'Title letter case', 'polar-bear-seo-tool' ) }>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						value={ s.title_case || 'none' }
						options={ cases }
						onChange={ ( v ) => set( 'image_seo.title_case', v ) }
					/>
				</Row>
			</Section>
		</>
	);
}
