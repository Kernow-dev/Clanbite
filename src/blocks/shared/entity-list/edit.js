/**
 * Editor for the player, team and group list blocks. They share every setting; only the sources differ.
 *
 * Sources come from the server (`window.clanbiteListSources`), so one registered by an add-on appears here with no extra
 * JavaScript, together with its own settings.
 */
import { GameControl } from '../game-control';
import { __, sprintf } from '@wordpress/i18n';
import {
	BlockControls,
	InspectorControls,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
	RangeControl,
	ToolbarGroup,
	ToolbarButton,
	Notice,
} from '@wordpress/components';
import { grid, list, postFeaturedImage, group } from '@wordpress/icons';
import { ServerPreview } from '../server-preview';

export const getSources = () => window.clanbiteListSources || {};

const LAYOUTS = [
	{ value: 'list', label: __( 'List', 'clanbite' ), icon: list },
	{ value: 'grid', label: __( 'Grid', 'clanbite' ), icon: grid },
	{
		value: 'cards',
		label: __( 'Cards', 'clanbite' ),
		icon: postFeaturedImage,
	},
	{ value: 'stack', label: __( 'Avatar stack', 'clanbite' ), icon: group },
];

const DEFAULT_SOURCE = { player: 'players', team: 'teams', group: 'groups' };

export function createListEdit( blockName, type ) {
	return function Edit( { attributes, setAttributes } ) {
		const sources = getSources();
		const slug = attributes.source || DEFAULT_SOURCE[ type ];
		const source = sources[ slug ];
		const { layout, pagination, orderBy, sourceArgs } = attributes;
		const isCards = layout === 'cards';
		const isStack = layout === 'stack';
		const isPlayer = type === 'player';

		const toggle = ( key, label, help ) => (
			<ToggleControl
				key={ key }
				label={ label }
				help={ help }
				checked={ !! attributes[ key ] }
				onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
				__nextHasNoMarginBottom
			/>
		);
		const text = ( key, label, props = {} ) => (
			<TextControl
				label={ label }
				value={ attributes[ key ] || '' }
				onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				{ ...props }
			/>
		);
		const select = ( key, label, options, props = {} ) => (
			<SelectControl
				label={ label }
				value={ attributes[ key ] }
				options={ options }
				onChange={ ( value ) => setAttributes( { [ key ]: value } ) }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				{ ...props }
			/>
		);
		const range = ( key, label, min, max, help ) => (
			<RangeControl
				label={ label }
				help={ help }
				value={ attributes[ key ] }
				min={ min }
				max={ max }
				onChange={ ( value ) =>
					setAttributes( { [ key ]: value ?? min } )
				}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
		);

		const setLayout = ( value ) =>
			setAttributes( {
				layout: value,
				// Rows read best in one column; the other layouts in several.
				...( value === 'list' ? { columns: 1 } : {} ),
				...( value !== 'list' &&
				attributes.columns === 1 &&
				slug !== 'player'
					? { columns: 3 }
					: {} ),
			} );

		const subjectLabels = {
			player: __( 'Player ID', 'clanbite' ),
			team: __( 'Team ID', 'clanbite' ),
			group: __( 'Group ID', 'clanbite' ),
		};

		return (
			<>
				<BlockControls>
					<ToolbarGroup>
						{ LAYOUTS.map( ( option ) => (
							<ToolbarButton
								key={ option.value }
								icon={ option.icon }
								label={ option.label }
								isPressed={ layout === option.value }
								onClick={ () => setLayout( option.value ) }
							/>
						) ) }
					</ToolbarGroup>
				</BlockControls>
				<InspectorControls>
					<PanelBody title={ __( 'List', 'clanbite' ) }>
						<SelectControl
							label={ __( 'Show', 'clanbite' ) }
							help={ source?.description }
							value={ slug }
							options={ Object.entries( sources )
								.filter( ( [ , item ] ) => item.type === type )
								.map( ( [ value, item ] ) => ( {
									value,
									label: item.label,
								} ) ) }
							onChange={ ( value ) =>
								setAttributes( {
									source: value,
									sourceArgs: {},
									subjectId: 0,
								} )
							}
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
						{ ! source && (
							<Notice status="warning" isDismissible={ false }>
								{ __(
									'The plugin that provides this list is not active, so the block shows nothing.',
									'clanbite'
								) }
							</Notice>
						) }
						{ source && subjectLabels[ source.subject ] && (
							<TextControl
								label={ subjectLabels[ source.subject ] }
								help={ __(
									'Leave empty to use the one on the current page.',
									'clanbite'
								) }
								type="number"
								min="0"
								value={ attributes.subjectId || '' }
								onChange={ ( value ) =>
									setAttributes( {
										subjectId: Math.max(
											0,
											parseInt( value, 10 ) || 0
										),
									} )
								}
								__next40pxDefaultSize
								__nextHasNoMarginBottom
							/>
						) }
						{ ( source?.controls || [] ).map( ( control ) => {
							const value =
								sourceArgs?.[ control.key ] ??
								control.default ??
								'';
							const change = ( next ) =>
								setAttributes( {
									sourceArgs: {
										...sourceArgs,
										[ control.key ]: String( next ),
									},
								} );
							if ( control.type === 'game' ) {
								return (
									<GameControl
										key={ control.key }
										label={ control.label }
										value={ Number( value ) || 0 }
										onChange={ ( next ) =>
											change( next || '' )
										}
									/>
								);
							}
							if ( control.type === 'toggle' ) {
								return (
									<ToggleControl
										key={ control.key }
										label={ control.label }
										checked={ value === 'true' }
										onChange={ change }
										__nextHasNoMarginBottom
									/>
								);
							}
							if ( control.type === 'select' ) {
								return (
									<SelectControl
										key={ control.key }
										label={ control.label }
										value={ value }
										options={ Object.entries(
											control.options || {}
										).map( ( [ option, label ] ) => ( {
											value: option,
											label,
										} ) ) }
										onChange={ change }
										__next40pxDefaultSize
										__nextHasNoMarginBottom
									/>
								);
							}
							return (
								<TextControl
									key={ control.key }
									label={ control.label }
									type={
										control.type === 'number'
											? 'number'
											: 'text'
									}
									value={ value }
									onChange={ change }
									__next40pxDefaultSize
									__nextHasNoMarginBottom
								/>
							);
						} ) }
						{ range(
							'perPage',
							isStack
								? __( 'Pictures to show', 'clanbite' )
								: __( 'Entries per page', 'clanbite' ),
							1,
							100
						) }
						{ select(
							'orderBy',
							__( 'Order', 'clanbite' ),
							[
								{
									value: 'default',
									label: source?.ordered
										? __( 'Best match', 'clanbite' )
										: __( 'Default', 'clanbite' ),
								},
								{
									value: 'name',
									label: __( 'Name (A to Z)', 'clanbite' ),
								},
								{
									value: 'name_desc',
									label: __( 'Name (Z to A)', 'clanbite' ),
								},
								{
									value: 'newest',
									label: __( 'Newest first', 'clanbite' ),
								},
								{
									value: 'oldest',
									label: __( 'Oldest first', 'clanbite' ),
								},
								{
									value: 'random',
									label: __( 'Random', 'clanbite' ),
								},
							],
							orderBy === 'random'
								? {
										help: __(
											'A random list has no further pages.',
											'clanbite'
										),
									}
								: {}
						) }
					</PanelBody>

					<PanelBody
						title={ __( 'Layout', 'clanbite' ) }
						initialOpen={ false }
					>
						<SelectControl
							label={ __( 'Layout', 'clanbite' ) }
							value={ layout }
							options={ LAYOUTS }
							onChange={ setLayout }
							__next40pxDefaultSize
							__nextHasNoMarginBottom
						/>
						{ ! isStack &&
							range(
								'columns',
								__( 'Most columns', 'clanbite' ),
								1,
								8,
								__( 'Narrow screens use fewer.', 'clanbite' )
							) }
						{ ! isStack &&
							range(
								'itemGap',
								__(
									'Spacing between entries (px)',
									'clanbite'
								),
								0,
								96,
								__( '0 uses the default.', 'clanbite' )
							) }
						{ isCards && (
							<>
								{ select(
									'cardStyle',
									__( 'Card shape', 'clanbite' ),
									[
										{
											value: 'vertical',
											label: __( 'Tall', 'clanbite' ),
										},
										{
											value: 'horizontal',
											label: __( 'Wide', 'clanbite' ),
										},
									]
								) }
								{ toggle(
									'showCover',
									__( 'Cover image', 'clanbite' )
								) }
							</>
						) }
						{ ( layout === 'grid' ||
							( isCards &&
								attributes.cardStyle === 'vertical' ) ) &&
							select(
								'contentAlign',
								__( 'Alignment', 'clanbite' ),
								[
									{
										value: 'center',
										label: __( 'Centred', 'clanbite' ),
									},
									{
										value: 'left',
										label: __( 'Start', 'clanbite' ),
									},
								]
							) }
					</PanelBody>

					<PanelBody
						title={ __( 'What each entry shows', 'clanbite' ) }
						initialOpen={ false }
					>
						{ ! isStack &&
							toggle( 'showAvatar', __( 'Avatar', 'clanbite' ) ) }
						{ ( attributes.showAvatar || isStack ) && (
							<>
								{ select(
									'avatarSize',
									__( 'Avatar size', 'clanbite' ),
									[
										{
											value: 'small',
											label: __( 'Small', 'clanbite' ),
										},
										{
											value: 'medium',
											label: __( 'Medium', 'clanbite' ),
										},
										{
											value: 'large',
											label: __( 'Large', 'clanbite' ),
										},
									]
								) }
								{ range(
									'avatarWidth',
									__( 'Exact avatar width (px)', 'clanbite' ),
									0,
									320,
									__(
										'0 uses the size chosen above.',
										'clanbite'
									)
								) }
							</>
						) }
						{ isPlayer &&
							( attributes.showAvatar || isStack ) &&
							toggle(
								'showRankBadge',
								__(
									'Rank badge and progress ring',
									'clanbite'
								),
								__(
									'As set up under the Ranks settings.',
									'clanbite'
								)
							) }
						{ ! isStack && (
							<>
								{ toggle(
									'showName',
									__( 'Name', 'clanbite' )
								) }
								{ toggle(
									'showHandle',
									isPlayer
										? __( '@handle', 'clanbite' )
										: __( 'Short code', 'clanbite' )
								) }
								{ toggle(
									'showTagline',
									isPlayer
										? __( 'Tagline', 'clanbite' )
										: __(
												'Motto or description',
												'clanbite'
											)
								) }
								{ type !== 'group' &&
									toggle(
										'showLocation',
										__( 'Location and flag', 'clanbite' )
									) }
								{ ! isPlayer &&
									toggle(
										'showMemberCount',
										__( 'Member count', 'clanbite' )
									) }
								{ toggle(
									'showMemberSince',
									isPlayer
										? __( 'Join date', 'clanbite' )
										: __( 'Date created', 'clanbite' )
								) }
								{ source?.hasMeta &&
									toggle(
										'showMeta',
										__(
											'Extra line from this list',
											'clanbite'
										),
										__(
											'For example a role, birthday or score.',
											'clanbite'
										)
									) }
								{ toggle(
									'showPosition',
									__( 'Position number', 'clanbite' )
								) }
							</>
						) }
					</PanelBody>

					<PanelBody
						title={ __( 'Links and buttons', 'clanbite' ) }
						initialOpen={ false }
					>
						{ toggle(
							'linkItems',
							__( 'Link to profiles', 'clanbite' )
						) }
						{ attributes.linkItems &&
							toggle(
								'openInNewTab',
								__( 'Open in a new tab', 'clanbite' )
							) }
						{ ! isStack && (
							<>
								{ toggle(
									'showButton',
									__( 'Profile button', 'clanbite' )
								) }
								{ attributes.showButton &&
									text(
										'buttonText',
										__( 'Button text', 'clanbite' ),
										{
											placeholder: isPlayer
												? __(
														'View profile',
														'clanbite'
													)
												: __( 'View', 'clanbite' ),
										}
									) }
								{ toggle(
									'showActions',
									__( 'Action buttons', 'clanbite' ),
									__(
										'Buttons such as “Add friend” or “Accept”, when a plugin provides them.',
										'clanbite'
									)
								) }
							</>
						) }
					</PanelBody>

					{ ! isStack && (
						<PanelBody
							title={ __( 'Search and pages', 'clanbite' ) }
							initialOpen={ false }
						>
							{ toggle(
								'enableSearch',
								__( 'Live search', 'clanbite' )
							) }
							{ attributes.enableSearch &&
								text(
									'searchLabel',
									__( 'Search box text', 'clanbite' ),
									{
										placeholder: __(
											'Search by name',
											'clanbite'
										),
									}
								) }
							{ orderBy !== 'random' && (
								<>
									{ toggle(
										'enableSort',
										__( 'Let visitors sort', 'clanbite' )
									) }
									<SelectControl
										label={ __(
											'More entries',
											'clanbite'
										) }
										value={ pagination }
										options={ [
											{
												value: 'none',
												label: __(
													'First page only',
													'clanbite'
												),
											},
											{
												value: 'load-more',
												label: __(
													'“Load more” button',
													'clanbite'
												),
											},
											{
												value: 'infinite',
												label: __(
													'Load while scrolling',
													'clanbite'
												),
											},
										] }
										onChange={ ( value ) =>
											setAttributes( {
												pagination: value,
											} )
										}
										__next40pxDefaultSize
										__nextHasNoMarginBottom
									/>
								</>
							) }
						</PanelBody>
					) }

					<PanelBody
						title={ __( 'Count, link and messages', 'clanbite' ) }
						initialOpen={ false }
					>
						{ toggle(
							'showCount',
							__( 'Show how many there are', 'clanbite' )
						) }
						{ text(
							'viewAllText',
							__( '“View all” text', 'clanbite' )
						) }
						{ text(
							'viewAllUrl',
							__( '“View all” address', 'clanbite' ),
							{
								type: 'url',
								help: sprintf(
									/* translators: %s: example address. */
									__( 'For example %s', 'clanbite' ),
									'/players/'
								),
							}
						) }
						{ toggle(
							'hideWhenEmpty',
							__( 'Hide the block when empty', 'clanbite' )
						) }
						{ ! attributes.hideWhenEmpty &&
							text(
								'emptyText',
								__( 'Empty message', 'clanbite' ),
								{
									placeholder: __(
										'Nothing to show yet.',
										'clanbite'
									),
								}
							) }
					</PanelBody>
				</InspectorControls>
				<div { ...useBlockProps() }>
					<ServerPreview
						block={ blockName }
						attributes={ attributes }
					/>
				</div>
			</>
		);
	};
}
