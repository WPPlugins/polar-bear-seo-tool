/**
 * Automation & MCP: how other tools and AI clients connect.
 */

import { __ } from '@wordpress/i18n';
import { Button, ExternalLink, Notice } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useState } from '@wordpress/element';

import { Section } from '../../common/components';

/**
 * Code block with a copy button.
 *
 * @param {Object} props      Props.
 * @param {string} props.code Code.
 * @return {Element} Block.
 */
function Code( { code } ) {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( code, () => {
		setCopied( true );
		setTimeout( () => setCopied( false ), 1500 );
	} );
	return (
		<div className="pbseo-code">
			<pre dir="ltr">{ code }</pre>
			<Button
				ref={ ref }
				size="small"
				variant="secondary"
				className="pbseo-code__copy"
			>
				{ copied
					? __( 'Copied', 'polar-bear-seo-tool' )
					: __( 'Copy', 'polar-bear-seo-tool' ) }
			</Button>
		</div>
	);
}

export default function Automation( { data } ) {
	const rest = ( data.restUrl || '' ).replace( /\/$/, '' );
	const mcpConfig = JSON.stringify(
		{
			mcpServers: {
				wordpress: {
					command: 'npx',
					args: [ '-y', '@automattic/mcp-wordpress-remote@latest' ],
					env: {
						WP_API_URL: `${ rest }/mcp/mcp-adapter-default-server`,
						WP_API_USERNAME: 'your-username',
						WP_API_PASSWORD: 'xxxx xxxx xxxx xxxx xxxx xxxx',
					},
				},
			},
		},
		null,
		2
	);
	const publishExample = `curl -X POST "${ rest }/pbseo/v1/publish" \\
  -u "your-username:xxxx xxxx xxxx xxxx xxxx xxxx" \\
  -H "Content-Type: application/json" \\
  -d '{
    "title": "Post title",
    "content": "<p>Post content</p>",
    "status": "draft",
    "categories": ["News"],
    "seo": {
      "title": "%title% %sep% %sitename%",
      "description": "Meta description",
      "focus_keywords": ["main keyword", "second keyword"],
      "schema": [{ "@type": "FAQPage", "mainEntity": [] }]
    }
  }'`;

	const abilities = [
		[
			'pbseo/get-status',
			__(
				'Plugin status, supported fields and variables',
				'polar-bear-seo-tool'
			),
		],
		[
			'pbseo/get-post-seo',
			__( 'Read the SEO data of a post', 'polar-bear-seo-tool' ),
		],
		[
			'pbseo/update-post-seo',
			__( 'Change the SEO data of a post', 'polar-bear-seo-tool' ),
		],
		[
			'pbseo/get-term-seo',
			__(
				'Read the SEO data of a category or tag',
				'polar-bear-seo-tool'
			),
		],
		[
			'pbseo/update-term-seo',
			__(
				'Change the SEO data of a category or tag',
				'polar-bear-seo-tool'
			),
		],
		[
			'pbseo/publish-post',
			__(
				'Create or update a post with content and SEO in one step',
				'polar-bear-seo-tool'
			),
		],
	];

	return (
		<>
			<header className="pbseo-page-header">
				<h1>{ __( 'Automation & MCP', 'polar-bear-seo-tool' ) }</h1>
				<p>
					{ __(
						'Connect publishing tools and AI assistants. They sign in as a WordPress user and can only do what that user is allowed to do.',
						'polar-bear-seo-tool'
					) }
				</p>
			</header>

			<Section
				title={ __(
					'1. Create an Application Password',
					'polar-bear-seo-tool'
				) }
			>
				<p>
					{ __(
						'Create it for the user the tool should act as. Use a user with the Editor role if the tool only needs to publish posts.',
						'polar-bear-seo-tool'
					) }
				</p>
				<ExternalLink href={ data.appPassword }>
					{ __(
						'Open Application Passwords',
						'polar-bear-seo-tool'
					) }
				</ExternalLink>
			</Section>

			<Section
				title={ __(
					'2. Connect an MCP client (Claude and others)',
					'polar-bear-seo-tool'
				) }
				description={ __(
					'This plugin registers its tools with the WordPress Abilities API. The MCP Adapter plugin publishes them to MCP clients.',
					'polar-bear-seo-tool'
				) }
			>
				{ ! data.abilities && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'The Abilities API needs WordPress 6.9 or newer.',
							'polar-bear-seo-tool'
						) }
					</Notice>
				) }
				{ data.abilities && ! data.mcpAdapter && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Install and activate the MCP Adapter plugin to connect MCP clients.',
							'polar-bear-seo-tool'
						) }
					</Notice>
				) }
				<p>
					{ __(
						'Example client configuration (replace the user name and password):',
						'polar-bear-seo-tool'
					) }
				</p>
				<Code code={ mcpConfig } />
				<h3 className="pbseo-subtitle">
					{ __(
						'Tools this plugin provides',
						'polar-bear-seo-tool'
					) }
				</h3>
				<ul className="pbseo-abilities">
					{ abilities.map( ( [ name, desc ] ) => (
						<li key={ name }>
							<code>{ name }</code>
							<span>{ desc }</span>
						</li>
					) ) }
				</ul>
			</Section>

			<Section
				title={ __( '3. Or use the REST API', 'polar-bear-seo-tool' ) }
				description={ __(
					'Publish a post with all its SEO data in one request:',
					'polar-bear-seo-tool'
				) }
			>
				<Code code={ publishExample } />
				<p>
					{ __( 'Other routes:', 'polar-bear-seo-tool' ) }{ ' ' }
					<code>GET /pbseo/v1/status</code>,{ ' ' }
					<code>GET|POST /pbseo/v1/meta/post/{ '{id}' }</code>,{ ' ' }
					<code>GET|POST /pbseo/v1/meta/term/{ '{id}' }</code>
				</p>
			</Section>
		</>
	);
}
