import { __, sprintf } from '@wordpress/i18n';
import {
	createInterpolateElement,
	useRef,
	useState,
} from '@wordpress/element';
import { Badge, Button, Dialog, Select, Switch } from '@bsf/force-ui';
import { CopyCheckIcon, CopyIcon, Download } from 'lucide-react';
import ContentSection from '../components/ContentSection';
import zipAiIcon from '@Image/zip-ai.jpg';

const MCP_ADAPTER_PLUGIN_URL = 'https://wordpress.org/plugins/mcp-adapter/';
const ZIP_AI_PLUGIN_URL = 'https://wordpress.org/plugins/zip-ai/';

const CopyButton = ( { textToCopy, isCopied, setIsCopied } ) => (
	<Button
		size="md"
		variant="outline"
		onClick={ () => {
			if ( textToCopy ) {
				navigator.clipboard.writeText( textToCopy );
				setIsCopied( true );
				setTimeout( () => setIsCopied( false ), 500 );
			}
		} }
		icon={
			isCopied ? (
				<CopyCheckIcon className="text-support-success" />
			) : (
				<CopyIcon className="text-icon-primary" />
			)
		}
		aria-label={ __( 'Copy to clipboard', 'sureforms' ) }
	/>
);

const MCP_CLIENTS = [
	{
		value: 'claude-desktop',
		label: __( 'Claude Desktop', 'sureforms' ),
		configFile: __(
			'~/Library/Application Support/Claude/claude_desktop_config.json (macOS) or %APPDATA%\\Claude\\claude_desktop_config.json (Windows)',
			'sureforms'
		),
		docsUrl: 'https://docs.claude.com/en/docs/mcp',
		rootKey: 'mcpServers',
	},
	{
		value: 'claude-code',
		label: __( 'Claude Code', 'sureforms' ),
		configFile: __(
			'.mcp.json (project) or ~/.claude.json (global)',
			'sureforms'
		),
		docsUrl: 'https://code.claude.com/docs/en/mcp',
		rootKey: 'mcpServers',
		cliCommand:
			'claude mcp add sureforms -- npx -y @automattic/mcp-wordpress-remote@latest',
	},
	{
		value: 'cursor',
		label: __( 'Cursor', 'sureforms' ),
		configFile: __( '~/.cursor/mcp.json', 'sureforms' ),
		docsUrl: 'https://docs.cursor.com/en/context/mcp',
		rootKey: 'mcpServers',
	},
	{
		value: 'vscode',
		label: __( 'VS Code (Copilot)', 'sureforms' ),
		configFile: __(
			'.vscode/mcp.json (project) or settings.json > mcp.servers (global)',
			'sureforms'
		),
		docsUrl:
			'https://code.visualstudio.com/docs/copilot/customization/mcp-servers',
		rootKey: 'servers',
	},
	{
		value: 'continue',
		label: __( 'Continue', 'sureforms' ),
		configFile: __( '~/.continue/config.yaml or config.json', 'sureforms' ),
		docsUrl: 'https://docs.continue.dev/customize/deep-dives/mcp',
		rootKey: 'mcpServers',
		arrayFormat: true,
	},
	{
		value: 'other',
		label: __( 'Other', 'sureforms' ),
		configFile: __( "Your client's MCP configuration file", 'sureforms' ),
		docsUrl:
			'https://modelcontextprotocol.io/docs/develop/connect-local-servers',
		rootKey: 'mcpServers',
	},
];

const getClientConfig = ( client, mcpEndpointUrl ) => {
	const baseServer = {
		command: 'npx',
		args: [ '-y', '@automattic/mcp-wordpress-remote@latest' ],
		env: {
			WP_API_URL: mcpEndpointUrl,
			WP_API_USERNAME: srfm_admin.current_user_login || '',
			WP_API_PASSWORD: 'your-application-password',
		},
	};

	if ( client.arrayFormat ) {
		return {
			mcpServers: [
				{
					name: 'sureforms',
					...baseServer,
				},
			],
		};
	}

	return {
		[ client.rootKey ]: {
			sureforms: baseServer,
		},
	};
};

const SetupInstructions = ( { mcpEndpointUrl } ) => {
	const [ isConfigCopied, setIsConfigCopied ] = useState( false );
	const [ isCliCopied, setIsCliCopied ] = useState( false );
	const [ selectedClient, setSelectedClient ] = useState( 'claude-desktop' );

	const applicationPasswordsUrl = `${ srfm_admin.site_url }/wp-admin/profile.php#application-passwords-section`;

	const client = MCP_CLIENTS.find( ( c ) => c.value === selectedClient );
	const mcpConfig = JSON.stringify(
		getClientConfig( client, mcpEndpointUrl ),
		null,
		2
	);

	return (
		<div className="space-y-4">
			<h3 className="text-base font-semibold text-text-primary m-0">
				{ __( 'Connect Your AI Client', 'sureforms' ) }
			</h3>
			<Select
				value={ selectedClient }
				onChange={ ( value ) => setSelectedClient( value ) }
			>
				<Select.Button
					type="button"
					label={ __( 'AI Client', 'sureforms' ) }
					render={ ( value ) =>
						MCP_CLIENTS.find( ( c ) => c.value === value )?.label ||
						value
					}
				/>
				<Select.Portal id="srfm-settings-container">
					<Select.Options>
						{ MCP_CLIENTS.map( ( c ) => (
							<Select.Option key={ c.value } value={ c.value }>
								{ c.label }
							</Select.Option>
						) ) }
					</Select.Options>
				</Select.Portal>
			</Select>
			<ol className="list-decimal space-y-2 text-sm text-text-secondary m-0 pl-4">
				<li>
					{ __( 'Create an Application Password — ', 'sureforms' ) }
					<a
						href={ applicationPasswordsUrl }
						target="_blank"
						rel="noopener noreferrer"
						className="text-field-helper underline"
					>
						{ __( 'Open Application Passwords', 'sureforms' ) }
					</a>
				</li>
				{ client.cliCommand && (
					<li>
						{ __(
							'Or use this CLI command to add the server quickly (you will still need to set the environment variables):',
							'sureforms'
						) }
						<div className="relative mt-2">
							<pre className="bg-background-tertiary rounded-lg p-4 pr-12 overflow-x-auto text-[13px] leading-relaxed font-mono text-text-secondary m-0">
								{ client.cliCommand }
							</pre>
							<div className="absolute top-2 right-2">
								<CopyButton
									textToCopy={ client.cliCommand }
									isCopied={ isCliCopied }
									setIsCopied={ setIsCliCopied }
								/>
							</div>
						</div>
					</li>
				) }
				<li>
					{ __( 'Copy the JSON config below into: ', 'sureforms' ) }
					<code className="text-[13px] bg-background-tertiary px-1.5 py-0.5 rounded">
						{ client.configFile }
					</code>
				</li>
				<li>
					{ __(
						'Replace "your-application-password" with the password from Step 1.',
						'sureforms'
					) }
				</li>
			</ol>
			<div className="relative">
				<pre className="bg-background-tertiary rounded-lg p-4 pr-12 overflow-x-auto text-[13px] leading-relaxed font-mono text-text-secondary m-0">
					{ mcpConfig }
				</pre>
				<div className="absolute top-2 right-2">
					<CopyButton
						textToCopy={ mcpConfig }
						isCopied={ isConfigCopied }
						setIsCopied={ setIsConfigCopied }
					/>
				</div>
			</div>
			<p className="text-xs text-text-tertiary m-0">
				{ __(
					"SureForms has its own MCP server, at the WP_API_URL above. Its tools are not listed on the MCP Adapter's default server.",
					'sureforms'
				) }
			</p>
			<p className="text-xs text-text-tertiary m-0">
				{ __(
					"WP_API_URL — your site's MCP endpoint. WP_API_USERNAME — your WordPress username. WP_API_PASSWORD — the application password you generated.",
					'sureforms'
				) }{ ' ' }
				<a
					href={ client.docsUrl }
					target="_blank"
					rel="noopener noreferrer"
					className="text-field-helper underline"
				>
					{ __( 'View setup docs', 'sureforms' ) }
				</a>
			</p>
		</div>
	);
};

const PLUGINS = {
	adapter: {
		slug: 'mcp-adapter',
		init: 'mcp-adapter/mcp-adapter.php',
		name: __( 'MCP Adapter', 'sureforms' ),
	},
	zipAi: {
		slug: 'zip-ai',
		init: 'zip-ai/zip-ai.php',
		name: __( 'ZIP AI', 'sureforms' ),
	},
};

const postAction = ( body ) =>
	wp.apiFetch( {
		url: srfm_admin.ajax_url,
		method: 'POST',
		body,
	} );

const installPlugin = async ( slug ) => {
	const formData = new window.FormData();
	formData.append( 'action', 'sureforms_recommended_plugin_install' );
	formData.append( '_ajax_nonce', srfm_admin.plugin_installer_nonce );
	formData.append( 'slug', slug );

	const response = await postAction( formData );
	if ( ! response.success ) {
		throw new Error(
			response?.data?.errorMessage ||
				__( 'The plugin could not be installed.', 'sureforms' )
		);
	}
};

const activatePlugin = async ( slug, init ) => {
	const formData = new window.FormData();
	formData.append( 'action', 'sureforms_recommended_plugin_activate' );
	formData.append(
		'security',
		srfm_admin.sfPluginManagerNonce ?? srfm_admin.sf_plugin_manager_nonce
	);
	formData.append( 'init', init );
	formData.append( 'slug', slug );

	const response = await postAction( formData );
	if ( ! response.success ) {
		throw new Error(
			response?.data?.message ||
				__( 'The plugin could not be activated.', 'sureforms' )
		);
	}
};

// install_plugins is not granted on every site (multisite subsites, or a
// DISALLOW_FILE_MODS install), but a plugin already on disk doesn't need it.
// Every setup ends in an activation, which needs activate_plugins (see
// Admin_Ajax::required_plugin_activate).
const canSetUpPlugin = ( status ) =>
	!! srfm_admin?.can_activate_plugins &&
	( 'installed' === status || !! srfm_admin?.can_install_plugins );

/**
 * Installs (when needed) and activates one plugin from PLUGINS, then reloads
 * the page. One setup runs at a time: clicks that land while a setup is in
 * flight, such as a second click during the dialog's exit animation, are
 * ignored.
 *
 * @param {Object} initialStatuses Plugin key => `active`, `installed` or `not_installed`.
 */
const usePluginSetup = ( initialStatuses ) => {
	const [ statuses, setStatuses ] = useState( initialStatuses );
	const [ busyLabel, setBusyLabel ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const inFlight = useRef( false );

	const setUp = async ( key ) => {
		if ( inFlight.current ) {
			return;
		}
		inFlight.current = true;
		const { slug, init, name } = PLUGINS[ key ];
		setError( '' );
		try {
			if ( 'installed' !== statuses[ key ] ) {
				// translators: %s: plugin name.
				setBusyLabel( sprintf( __( 'Installing %s…', 'sureforms' ), name ) );
				await installPlugin( slug );
				// A retry after a failed activation must not install it again.
				setStatuses( ( prev ) => ( { ...prev, [ key ]: 'installed' } ) );
			}
			// translators: %s: plugin name.
			setBusyLabel( sprintf( __( 'Activating %s…', 'sureforms' ), name ) );
			await activatePlugin( slug, init );
			window.location.reload();
		} catch ( e ) {
			setError(
				e?.message ||
					__( 'Something went wrong. Please try again.', 'sureforms' )
			);
			setBusyLabel( '' );
			inFlight.current = false;
		}
	};

	return { statuses, busyLabel, error, setUp };
};

const zipAiActionLabel = ( zipAiStatus ) =>
	'installed' === zipAiStatus
		? __( 'Activate ZIP AI', 'sureforms' )
		: __( 'Install & Activate ZIP AI', 'sureforms' );

const ZipAiDialog = ( {
	open,
	zipAiStatus,
	onConfirm,
	onSkip,
	onClose,
	skipLabel = __( 'Skip', 'sureforms' ),
} ) => (
	<Dialog
		design="simple"
		exitOnEsc
		scrollLock
		setOpen={ onClose }
		open={ open }
	>
		<Dialog.Backdrop />
		<Dialog.Panel className="gap-0">
			<Dialog.Header>
				<div className="flex items-center justify-between">
					<div className="flex items-center gap-1.5">
						<img
							className="w-6 h-6 rounded"
							src={ zipAiIcon }
							alt=""
						/>
						<Dialog.Title>
							{ __( 'ZIP AI', 'sureforms' ) }
						</Dialog.Title>
					</div>
					<Dialog.CloseButton
						onClick={ onClose }
						aria-label={ __( 'Close', 'sureforms' ) }
					/>
				</div>
			</Dialog.Header>
			<Dialog.Body className="mt-3 space-y-2">
				<span className="block font-semibold text-base leading-6 text-text-primary">
					{ __(
						'Build and Manage Forms by Chatting with AI!',
						'sureforms'
					) }
				</span>
				<Dialog.Description>
					{ __(
						'ZIP AI is a free AI agent that lives right inside your WordPress dashboard. Just ask, and it creates forms, updates fields, and pulls up entries for you using SureForms. It includes the MCP Adapter, so nothing else needs to be installed.',
						'sureforms'
					) }{ ' ' }
					<a
						href={ ZIP_AI_PLUGIN_URL }
						target="_blank"
						rel="noopener noreferrer"
						className="text-field-helper underline"
					>
						{ __( 'Learn more', 'sureforms' ) }
					</a>
				</Dialog.Description>
				<p className="text-sm text-text-tertiary m-0">
					{ __(
						'Activating ZIP AI turns on AI abilities (including edit and delete) and the MCP server in SureForms and in the other supported plugins and themes active on this site, such as SureCart, SureDonation and SureMembers. Deactivating ZIP AI does not turn them off again; each plugin has its own setting.',
						'sureforms'
					) }
				</p>
			</Dialog.Body>
			<Dialog.Footer>
				<Button
					variant={ onSkip ? 'outline' : 'primary' }
					onClick={ onConfirm }
				>
					{ zipAiActionLabel( zipAiStatus ) }
				</Button>
				{ onSkip && (
					<Button variant="primary" onClick={ onSkip }>
						{ skipLabel }
					</Button>
				) }
			</Dialog.Footer>
		</Dialog.Panel>
	</Dialog>
);

const SetupStatus = ( { busyLabel, error } ) => (
	<>
		<span className="sr-only" aria-live="polite">
			{ busyLabel }
		</span>
		{ error && (
			<p className="text-sm text-support-error m-0" role="alert">
				{ error }
			</p>
		) }
	</>
);

const McpAdapterPrompt = ( { adapterStatus } ) => {
	const { statuses, busyLabel, error, setUp } = usePluginSetup( {
		adapter: adapterStatus,
		zipAi: srfm_admin?.zip_ai_status || 'not_installed',
	} );
	const [ isDialogOpen, setIsDialogOpen ] = useState( false );
	const isInstalled = 'installed' === statuses.adapter;
	const isBusy = '' !== busyLabel;
	const offerZipAi =
		'active' !== statuses.zipAi && canSetUpPlugin( statuses.zipAi );
	// Without install_plugins an installed ZIP AI can still be activated, and
	// it brings the adapter with it.
	const canSetUpAdapter = canSetUpPlugin( statuses.adapter );

	const run = ( key ) => {
		setIsDialogOpen( false );
		setUp( key );
	};

	const onSetUpClick = () => {
		if ( offerZipAi ) {
			setIsDialogOpen( true );
			return;
		}
		setUp( 'adapter' );
	};

	const buttonLabel = () => {
		if ( isBusy ) {
			return busyLabel;
		}
		if ( ! canSetUpAdapter ) {
			return zipAiActionLabel( statuses.zipAi );
		}
		return isInstalled
			? __( 'Activate MCP Adapter', 'sureforms' )
			: __( 'Install & Activate MCP Adapter', 'sureforms' );
	};

	// The plugin the main button sets up: ZIP AI when the adapter cannot be set up here.
	const buttonTargetStatus = canSetUpAdapter
		? statuses.adapter
		: statuses.zipAi;

	const introText = () => {
		// Only reachable with ZIP AI on disk: without install_plugins, canSetUpPlugin() needs it installed.
		if ( ! canSetUpAdapter && offerZipAi ) {
			return __(
				'Connecting AI clients to your forms needs the MCP Adapter. ZIP AI, which is installed on this site, includes it: activate ZIP AI to set it up.',
				'sureforms'
			);
		}
		if ( isInstalled ) {
			return __(
				'The MCP Adapter plugin is installed but not active. Activate it to configure MCP settings.',
				'sureforms'
			);
		}
		return canSetUpAdapter
			? __(
				'The MCP Adapter plugin is required to connect AI clients to your forms. It is free on WordPress.org and can be installed from here.',
				'sureforms'
			  )
			: __(
				'The MCP Adapter plugin is required to connect AI clients to your forms. It is free on WordPress.org.',
				'sureforms'
			  );
	};

	const renderAction = () => {
		if ( canSetUpAdapter || offerZipAi ) {
			return (
				<div className="flex items-center gap-3">
					<Button
						variant="primary"
						size="md"
						onClick={ onSetUpClick }
						disabled={ isBusy }
						loading={ isBusy }
						icon={
							'installed' === buttonTargetStatus ? null : (
								<Download className="size-4" />
							)
						}
						iconPosition="left"
					>
						{ buttonLabel() }
					</Button>
				</div>
			);
		}
		return (
			<p className="text-sm text-text-secondary m-0">
				{ createInterpolateElement(
					__(
						'You do not have permission to set up plugins on this site. Ask an administrator to install and activate <a>MCP Adapter</a>.',
						'sureforms'
					),
					{
						a: (
							<a
								href={ MCP_ADAPTER_PLUGIN_URL }
								target="_blank"
								rel="noopener noreferrer"
								className="text-field-helper underline"
							>
								{ __( 'MCP Adapter', 'sureforms' ) }
							</a>
						),
					}
				) }
			</p>
		);
	};

	return (
		<div className="space-y-4">
			<p className="text-sm text-text-secondary m-0">{ introText() }</p>
			{ renderAction() }
			<SetupStatus busyLabel={ busyLabel } error={ error } />
			<ZipAiDialog
				open={ isDialogOpen }
				zipAiStatus={ statuses.zipAi }
				onConfirm={ () => run( 'zipAi' ) }
				onSkip={ canSetUpAdapter ? () => run( 'adapter' ) : undefined }
				onClose={ () => setIsDialogOpen( false ) }
			/>
		</div>
	);
};

// Offered on the configured screen too, so sites already running the
// standalone MCP Adapter can still add ZIP AI.
const ZipAiOffer = ( { hasUnsavedChanges } ) => {
	const { statuses, busyLabel, error, setUp } = usePluginSetup( {
		zipAi: srfm_admin?.zip_ai_status || 'not_installed',
	} );
	const [ isDialogOpen, setIsDialogOpen ] = useState( false );
	const isBusy = '' !== busyLabel;

	return (
		<div className="space-y-4">
			<p className="text-sm text-text-secondary m-0">
				{ __(
					'Chat with ZIP AI inside your dashboard to create forms, update fields, and pull up entries.',
					'sureforms'
				) }
			</p>
			<Button
				variant="outline"
				size="md"
				onClick={ () => setIsDialogOpen( true ) }
				disabled={ isBusy || hasUnsavedChanges }
				loading={ isBusy }
			>
				{ isBusy ? busyLabel : zipAiActionLabel( statuses.zipAi ) }
			</Button>
			{ /* Setup ends in a page reload, which would drop unsaved settings. */ }
			{ hasUnsavedChanges && (
				<p className="text-sm text-text-secondary m-0">
					{ __(
						'Save your changes before setting up ZIP AI.',
						'sureforms'
					) }
				</p>
			) }
			<SetupStatus busyLabel={ busyLabel } error={ error } />
			<ZipAiDialog
				open={ isDialogOpen }
				zipAiStatus={ statuses.zipAi }
				onConfirm={ () => {
					setIsDialogOpen( false );
					setUp( 'zipAi' );
				} }
				onSkip={ () => setIsDialogOpen( false ) }
				onClose={ () => setIsDialogOpen( false ) }
				skipLabel={ __( 'Not now', 'sureforms' ) }
			/>
		</div>
	);
};

const MCPPage = ( {
	loading,
	mcpTabOptions,
	updateGlobalSettings,
	hasUnsavedChanges,
} ) => {
	const mcpEndpointUrl = srfm_admin.mcp_endpoint_url;
	const adapterStatus = srfm_admin?.mcp_adapter_status || 'not_installed';
	const isAdapterActive = 'active' === adapterStatus;
	const zipAiStatus = srfm_admin?.zip_ai_status || 'not_installed';
	const offerZipAi =
		'active' !== zipAiStatus && canSetUpPlugin( zipAiStatus );

	const EditAbilitiesContent = () => {
		return (
			<Switch
				label={ {
					heading: __( 'Enable Edit Abilities', 'sureforms' ),
					description: __(
						'When enabled, AI clients can create new forms, update form titles, fields, and settings, duplicate forms, and modify entry statuses. When disabled, these abilities are unregistered and AI clients can only read your data.',
						'sureforms'
					),
				} }
				value={ mcpTabOptions.srfm_abilities_api_edit }
				onChange={ ( value ) =>
					updateGlobalSettings(
						'srfm_abilities_api_edit',
						value,
						'mcp-settings'
					)
				}
			/>
		);
	};

	const DeleteAbilitiesContent = () => {
		return (
			<Switch
				label={ {
					heading: __( 'Enable Delete Abilities', 'sureforms' ),
					description: __(
						'When enabled, AI clients can permanently delete forms and entries. Deleted data cannot be recovered. When disabled, delete abilities are unregistered. Edit abilities can still change a form, including removing its fields and email notifications.',
						'sureforms'
					),
				} }
				value={ mcpTabOptions.srfm_abilities_api_delete }
				onChange={ ( value ) =>
					updateGlobalSettings(
						'srfm_abilities_api_delete',
						value,
						'mcp-settings'
					)
				}
			/>
		);
	};

	const MCPServerContent = () => {
		return (
			<>
				<Switch
					label={ {
						heading: __( 'Enable MCP Server', 'sureforms' ),
						description: (
							<>
								<p>
									{ __(
										'Creates a dedicated SureForms MCP endpoint that AI clients like Claude can connect to. When disabled, the endpoint is removed and external AI clients cannot discover or call any SureForms abilities.',
										'sureforms'
									) }{ ' ' }
									<a
										href="https://developer.wordpress.org/apis/abilities/"
										target="_blank"
										rel="noopener noreferrer"
										className="text-field-helper"
									>
										{ __( 'Learn more', 'sureforms' ) }
									</a>
								</p>
							</>
						),
					} }
					value={ mcpTabOptions.srfm_mcp_server }
					onChange={ ( value ) =>
						updateGlobalSettings(
							'srfm_mcp_server',
							value,
							'mcp-settings'
						)
					}
				/>
			</>
		);
	};

	const ExperimentalBadge = () => (
		<Badge
			label={ __( 'Experimental', 'sureforms' ) }
			size="xs"
			variant="neutral"
		/>
	);

	const AbilitiesApiContent = () => {
		return (
			<Switch
				label={ {
					heading: __( 'Enable Abilities', 'sureforms' ),
					description: __(
						'Register SureForms abilities with the WordPress Abilities API. When enabled, AI clients can list, read, create, edit, and delete your forms and entries. When disabled, no abilities are registered and AI clients cannot perform any actions on your forms.',
						'sureforms'
					),
				} }
				value={ mcpTabOptions.srfm_abilities_api }
				onChange={ ( value ) =>
					updateGlobalSettings(
						'srfm_abilities_api',
						value,
						'mcp-settings'
					)
				}
			/>
		);
	};

	if ( ! isAdapterActive ) {
		return (
			<div className="space-y-6">
				<ContentSection
					loading={ loading }
					title={
						<span className="flex items-center gap-2">
							{ __( 'MCP Adapter Required', 'sureforms' ) }
							<ExperimentalBadge />
						</span>
					}
					content={
						<McpAdapterPrompt adapterStatus={ adapterStatus } />
					}
				/>
			</div>
		);
	}

	return (
		<div className="space-y-6">
			<ContentSection
				loading={ loading }
				title={
					<span className="flex items-center gap-2">
						{ __( 'Enable Abilities', 'sureforms' ) }
						<ExperimentalBadge />
					</span>
				}
				content={ AbilitiesApiContent() }
			/>
			{ mcpTabOptions.srfm_abilities_api && (
				<>
					<ContentSection
						loading={ loading }
						title={
							<span className="flex items-center gap-2">
								{ __( 'Abilities API — Edit', 'sureforms' ) }
								<ExperimentalBadge />
							</span>
						}
						content={ EditAbilitiesContent() }
					/>
					<ContentSection
						loading={ loading }
						title={
							<span className="flex items-center gap-2">
								{ __( 'Abilities API — Delete', 'sureforms' ) }
								<ExperimentalBadge />
							</span>
						}
						content={ DeleteAbilitiesContent() }
					/>
					<ContentSection
						loading={ loading }
						title={
							<span className="flex items-center gap-2">
								{ __( 'MCP Server', 'sureforms' ) }
								<ExperimentalBadge />
							</span>
						}
						content={ MCPServerContent() }
					/>
					{ mcpTabOptions.srfm_mcp_server && (
						<ContentSection
							loading={ loading }
							title={ __(
								'Connect Your AI Client',
								'sureforms'
							) }
							content={
								<SetupInstructions
									mcpEndpointUrl={ mcpEndpointUrl }
								/>
							}
						/>
					) }
				</>
			) }
			{ offerZipAi && (
				<ContentSection
					loading={ loading }
					title={ __( 'ZIP AI', 'sureforms' ) }
					content={
						<ZipAiOffer hasUnsavedChanges={ hasUnsavedChanges } />
					}
				/>
			) }
		</div>
	);
};

export default MCPPage;
