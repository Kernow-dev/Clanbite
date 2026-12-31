/**
 * Registers the Match details panel in the block editor document sidebar for `clanbite_match`.
 */
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useSelect, select as readStore } from '@wordpress/data';
import { useEntityProp, store as coreStore } from '@wordpress/core-data';
import {
	PanelRow,
	TextControl,
	SelectControl,
	ComboboxControl,
	BaseControl,
	Button,
	Dropdown,
	DateTimePicker,
} from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Save only the match details this editor changed.
 *
 * The block editor sends every detail back, as it was when the match was opened, so a save would undo anything written since:
 * from another tab, a result recorded by the site, or an add-on. WordPress keeps two people out of the same editor, but not those.
 *
 * @param {Object} options apiFetch request.
 * @param {Object} next    The next middleware.
 * @return {Promise} The request.
 */
function saveChangedMatchDetails( options, next ) {
	const found = /^\/wp\/v2\/clanbite_match\/(\d+)(\?|$)/.exec(
		options.path || ''
	);
	const sent = options.data?.meta;
	if ( ! found || options.method !== 'PUT' || ! sent ) {
		return next( options );
	}
	const saved = readStore( coreStore ).getEntityRecord(
		'postType',
		'clanbite_match',
		Number( found[ 1 ] )
	)?.meta;
	if ( ! saved ) {
		return next( options );
	}
	const meta = Object.fromEntries(
		Object.entries( sent ).filter(
			( [ key, value ] ) =>
				! key.startsWith( 'clanbite_match_' ) || value !== saved[ key ]
		)
	);
	const data = { ...options.data, meta };
	if ( meta.clanbite_match_status === 'finished' ) {
		// A score still showing its first 0 is part of the result being declared.
		data.clanbite_confirm_scores = true;
	}
	return next( { ...options, data } );
}

window.wp.apiFetch.use( saveChangedMatchDetails );

const STATUS_OPTIONS = [
	{ label: __( 'Scheduled', 'clanbite' ), value: 'scheduled' },
	{ label: __( 'Live', 'clanbite' ), value: 'live' },
	{ label: __( 'Finished', 'clanbite' ), value: 'finished' },
	{ label: __( 'Cancelled', 'clanbite' ), value: 'cancelled' },
];

/**
 * A post title as plain text.
 *
 * @param {string} html Title as WordPress sends it.
 * @return {string} Text with entities decoded.
 */
function plainTitle( html ) {
	return (
		new window.DOMParser().parseFromString( html, 'text/html' ).body
			.textContent || ''
	);
}

/**
 * Choose a team by name.
 *
 * @param {Object} props
 * @param {string} props.label    Field label.
 * @param {string} props.help     Help text.
 * @param {string} props.side     `home` or `away`.
 * @param {number} props.value    Chosen team ID, 0 for none.
 * @param {Object} props.onChange Called with the new team ID.
 */
function TeamPicker( { label, help, side, value, onChange } ) {
	const [ search, setSearch ] = useState( '' );
	const options = useSelect(
		( select ) => {
			const core = select( coreStore );
			/**
			 * Filters which teams the match editor's team picker asks for.
			 *
			 * @param {Object} query REST query for `clanbite_team` posts.
			 * @param {string} side  `home` or `away`.
			 */
			const query = window.wp.hooks.applyFilters(
				'clanbite.matches.teamPickerQuery',
				{
					per_page: 20,
					status: 'publish',
					orderby: search ? 'relevance' : 'title',
					order: search ? 'desc' : 'asc',
					_fields: 'id,title',
					...( search && { search } ),
				},
				side
			);
			const found =
				core.getEntityRecords( 'postType', 'clanbite_team', query ) ||
				[];
			// The chosen team keeps its name even when the search no longer finds it.
			const chosen = value
				? core.getEntityRecord( 'postType', 'clanbite_team', value )
				: null;
			const teams =
				chosen && ! found.some( ( team ) => team.id === chosen.id )
					? [ chosen, ...found ]
					: found;
			return teams.map( ( team ) => ( {
				value: String( team.id ),
				label:
					plainTitle(
						team.title?.rendered || team.title?.raw || ''
					) ||
					/* translators: %d: team ID. */
					sprintf( __( 'Team %d', 'clanbite' ), team.id ),
			} ) );
		},
		[ search, value, side ]
	);

	return (
		<ComboboxControl
			label={ label }
			help={ help }
			value={ value ? String( value ) : null }
			options={ options }
			onChange={ ( next ) => onChange( parseInt( next, 10 ) || 0 ) }
			onFilterValueChange={ setSearch }
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
}

/**
 * Choose when a match starts, in the site's own time zone. The match stores GMT.
 *
 * @param {Object} props
 * @param {string} props.value    Stored time, `YYYY-MM-DD HH:MM:SS` in GMT.
 * @param {Object} props.onChange Called with the new stored time.
 */
function MatchTime( { value, onChange } ) {
	const wpDate = window.wp.date;
	const { formats, timezone } = wpDate.getSettings();
	const stored = /^\d{4}-\d\d-\d\d \d\d:\d\d/.test( value || '' )
		? new Date( value.replace( ' ', 'T' ) + 'Z' )
		: null;
	const zone =
		timezone.string ||
		`UTC${ Number( timezone.offset ) < 0 ? '' : '+' }${ timezone.offset }`;

	return (
		<BaseControl
			id="clanbite-match-time"
			label={ __( 'Starts', 'clanbite' ) }
			help={ sprintf(
				/* translators: %s: time zone name, such as Europe/London. */
				__( 'In the site’s time zone, %s.', 'clanbite' ),
				zone
			) }
			__nextHasNoMarginBottom
		>
			<Dropdown
				popoverProps={ { placement: 'left-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						id="clanbite-match-time"
						variant="secondary"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						__next40pxDefaultSize
					>
						{ stored
							? wpDate.dateI18n( formats.datetime, stored )
							: __( 'Choose date and time', 'clanbite' ) }
					</Button>
				) }
				renderContent={ () => (
					<DateTimePicker
						currentDate={
							stored
								? wpDate.dateI18n( 'Y-m-d\\TH:i:s', stored )
								: null
						}
						is12Hour={ /(?<!\\)a/i.test( formats.time ) }
						onChange={ ( next ) =>
							onChange(
								next
									? wpDate
											.getDate( next )
											.toISOString()
											.slice( 0, 19 )
											.replace( 'T', ' ' )
									: ''
							)
						}
					/>
				) }
			/>
		</BaseControl>
	);
}

/**
 * Which reporting server may send this match's events. Only the site owner sees it, and only once servers exist.
 *
 * @param {Object}                          props          Props.
 * @param {number}                          props.value    Chosen server.
 * @param {(...args: unknown[]) => unknown} props.onChange Called with a server ID, or 0.
 * @return {?Object} Control.
 */
function ReportingServer( { value, onChange } ) {
	const [ sources, setSources ] = useState( [] );
	useEffect( () => {
		window.wp
			.apiFetch( { path: '/clanbite/v1/admin/match-sources' } )
			.then( ( data ) => setSources( data.sources || [] ) )
			// Anyone else is refused, and sees no control.
			.catch( () => setSources( [] ) );
	}, [] );
	if ( ! sources.length ) {
		return null;
	}
	return (
		<PanelRow>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Reporting server', 'clanbite' ) }
				help={ __(
					'Only this server may report on the match.',
					'clanbite'
				) }
				value={ String( value ) }
				options={ [
					{ value: '0', label: __( 'None chosen', 'clanbite' ) },
					...sources.map( ( source ) => ( {
						value: String( source.id ),
						label: source.name,
					} ) ),
				] }
				onChange={ ( next ) => onChange( Number( next ) ) }
			/>
		</PanelRow>
	);
}

/**
 * Game, game mode and map of a match. There can be thousands of games, so the game is found by typing its name.
 *
 * @param {Object}                          props       Props.
 * @param {Object}                          props.meta  The match's details.
 * @param {(...args: unknown[]) => unknown} props.patch Changes one detail.
 * @return {Element} The fields.
 */
function GameFields( { meta, patch } ) {
	const gameId = Number( meta?.clanbite_match_game ) || 0;
	const [ options, setOptions ] = useState( [] );
	const [ game, setGame ] = useState( null );
	const search = ( text ) =>
		apiFetch( {
			path: `/clanbite/v1/games/search?q=${ encodeURIComponent(
				text || ''
			) }&limit=20`,
		} )
			.then( ( result ) =>
				setOptions(
					result.games.map( ( g ) => ( {
						value: g.id,
						label: g.name,
					} ) )
				)
			)
			.catch( () => {} );
	useEffect( () => {
		search( '' );
	}, [] );
	useEffect( () => {
		if ( ! gameId ) {
			setGame( null );
			return;
		}
		apiFetch( {
			path: `/clanbite/v1/games/search?include=${ gameId }`,
		} )
			.then( ( result ) => setGame( result.games[ 0 ] || null ) )
			.catch( () => setGame( null ) );
	}, [ gameId ] );
	const all =
		game && ! options.some( ( o ) => o.value === game.id )
			? [ { value: game.id, label: game.name }, ...options ]
			: options;
	const list = ( items ) => [
		{ value: '', label: __( 'Not set', 'clanbite' ) },
		...items.map( ( value ) => ( { value, label: value } ) ),
	];
	return (
		<>
			<PanelRow>
				<ComboboxControl
					label={ __( 'Game', 'clanbite' ) }
					value={ gameId || null }
					options={ [
						{ value: 0, label: __( 'Not set', 'clanbite' ) },
						...all,
					] }
					onChange={ ( v ) => {
						patch( 'clanbite_match_game', Number( v ) || 0 );
						// A mode or map belongs to one game.
						patch( 'clanbite_match_mode', '' );
						patch( 'clanbite_match_map', '' );
					} }
					onFilterValueChange={ search }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelRow>
			{ game && game.modes.length > 0 && (
				<PanelRow>
					<SelectControl
						label={ __( 'Game mode', 'clanbite' ) }
						value={ meta?.clanbite_match_mode ?? '' }
						options={ list( game.modes ) }
						onChange={ ( v ) => patch( 'clanbite_match_mode', v ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelRow>
			) }
			{ game && game.maps.length > 0 && (
				<PanelRow>
					<SelectControl
						label={ __( 'Map', 'clanbite' ) }
						value={ meta?.clanbite_match_map ?? '' }
						options={ list( game.maps ) }
						onChange={ ( v ) => patch( 'clanbite_match_map', v ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelRow>
			) }
		</>
	);
}

/**
 * The points of each set, for a sport played as sets (volleyball, badminton, tennis). The scores above are then sets won; this is the
 * detail behind them, such as "25-20, 22-25", stored as a list of home and away pairs.
 *
 * @param {Object}                                 props       Component props.
 * @param {Object}                                 props.meta  Post meta.
 * @param {( key: string, value: string ) => void} props.patch Saves one meta value.
 */
function SetScores( { meta, patch } ) {
	const stored = meta?.clanbite_match_sets ?? '';
	const [ text, setText ] = useState( () => {
		try {
			return JSON.parse( stored || '[]' )
				.map( ( set ) => `${ set[ 0 ] }-${ set[ 1 ] }` )
				.join( ', ' );
		} catch {
			return '';
		}
	} );
	// Only for sports played as sets, or a match that already has set scores.
	if ( ! window.clanbiteMatchEditor?.usesSets && ! stored ) {
		return null;
	}

	const change = ( value ) => {
		setText( value );
		if ( value.trim() === '' ) {
			patch( 'clanbite_match_sets', '' );
			return;
		}
		const sets = value.split( ',' ).map( ( part ) => {
			const found = part
				.trim()
				.match( /^(\d{1,4})\s*[-–:]\s*(\d{1,4})$/ );
			return found
				? [ Number( found[ 1 ] ), Number( found[ 2 ] ) ]
				: null;
		} );
		// Saved only while every set reads as two numbers, so a half-typed line never overwrites a good list.
		if ( sets.length <= 9 && sets.every( Boolean ) ) {
			patch( 'clanbite_match_sets', JSON.stringify( sets ) );
		}
	};

	return (
		<PanelRow>
			<TextControl
				label={ __( 'Set scores', 'clanbite' ) }
				help={ __(
					'Points of each set, home first, such as 25–20, 22–25. The scores above are the sets won.',
					'clanbite'
				) }
				value={ text }
				onChange={ change }
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
		</PanelRow>
	);
}

/**
 * How the match was decided, for a result entered by hand: in regulation, in overtime, or by a shootout (with its goals). The live scorer
 * fills these in by itself. Offered only for a sport that can be played on when level.
 *
 * @param {Object}                                          props       Component props.
 * @param {Object}                                          props.meta  Post meta.
 * @param {( key: string, value: string | number ) => void} props.patch Saves one meta value.
 */
function DecidedIn( { meta, patch } ) {
	const config = window.clanbiteMatchEditor ?? {};
	const decided = meta?.clanbite_match_decided ?? '';
	if ( ! config.playsOn && ! config.shootout && ! decided ) {
		return null;
	}
	const options = [
		{ value: '', label: __( 'In regulation time', 'clanbite' ) },
		{ value: 'overtime', label: __( 'After overtime', 'clanbite' ) },
		...( config.shootout || decided === 'shootout'
			? [
					{
						value: 'shootout',
						label: __( 'By a shootout', 'clanbite' ),
					},
				]
			: [] ),
	];
	return (
		<>
			<PanelRow>
				<SelectControl
					label={ __( 'Decided', 'clanbite' ) }
					value={ decided }
					options={ options }
					onChange={ ( v ) => patch( 'clanbite_match_decided', v ) }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelRow>
			{ decided === 'shootout' ? (
				<PanelRow>
					<TextControl
						label={ __( 'Shootout goals, home', 'clanbite' ) }
						type="number"
						value={ meta?.clanbite_match_shootout_home ?? 0 }
						onFocus={ ( event ) => event.target.select() }
						onChange={ ( v ) =>
							patch(
								'clanbite_match_shootout_home',
								parseInt( v, 10 ) || 0
							)
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<TextControl
						label={ __( 'away', 'clanbite' ) }
						type="number"
						value={ meta?.clanbite_match_shootout_away ?? 0 }
						onFocus={ ( event ) => event.target.select() }
						onChange={ ( v ) =>
							patch(
								'clanbite_match_shootout_away',
								parseInt( v, 10 ) || 0
							)
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelRow>
			) : null }
		</>
	);
}

/**
 * Which sport the match is played under, and whether it is fixed yet. A match takes the site's sport until it starts, and keeps the sport
 * it began under after that, so changing the site's sport later never changes a match that has started or finished.
 */
function SportNote() {
	const { sport, sportFixed } = window.clanbiteMatchEditor ?? {};
	if ( ! sport ) {
		return null;
	}
	return (
		<PanelRow>
			<p className="description">
				{ sportFixed
					? sprintf(
							/* translators: %s: sport, such as Rugby union. */
							__(
								'Sport: %s (fixed when the match started)',
								'clanbite'
							),
							sport
						)
					: sprintf(
							/* translators: %s: sport, such as Rugby union. */
							__(
								'Sport: %s (follows the site’s sport until the match starts)',
								'clanbite'
							),
							sport
						) }
			</p>
		</PanelRow>
	);
}

function MatchMetaFields() {
	const [ meta, setMeta ] = useEntityProp(
		'postType',
		'clanbite_match',
		'meta'
	);

	const patch = ( key, value ) => {
		setMeta( { ...meta, [ key ]: value } );
	};

	const home = meta?.clanbite_match_home_team_id ?? 0;
	const away = meta?.clanbite_match_away_team_id ?? 0;
	const scheduled = meta?.clanbite_match_scheduled_at ?? '';
	const status = meta?.clanbite_match_status ?? 'scheduled';
	const homeScore = meta?.clanbite_match_home_score ?? 0;
	const awayScore = meta?.clanbite_match_away_score ?? 0;
	const venue = meta?.clanbite_match_venue ?? '';
	return (
		<>
			<PanelRow>
				<TeamPicker
					side="home"
					label={ __( 'Home team', 'clanbite' ) }
					help={ __( 'Start typing a team’s name.', 'clanbite' ) }
					value={ home }
					onChange={ ( id ) =>
						patch( 'clanbite_match_home_team_id', id )
					}
				/>
			</PanelRow>
			<PanelRow>
				<TeamPicker
					side="away"
					label={ __( 'Away team', 'clanbite' ) }
					help={ __(
						'Leave empty if they don’t have a team on this site.',
						'clanbite'
					) }
					value={ away }
					onChange={ ( id ) =>
						setMeta( {
							...meta,
							clanbite_match_away_team_id: id,
							// A team on this site replaces any outside opponent's details.
							...( id && {
								clanbite_match_away_external_label: '',
								clanbite_match_away_external_logo_url: '',
								clanbite_match_away_external_profile_url: '',
							} ),
						} )
					}
				/>
			</PanelRow>
			{ ! away && (
				<PanelRow>
					<TextControl
						label={ __( 'Opponent’s name', 'clanbite' ) }
						help={ __(
							'For a team that isn’t on this site.',
							'clanbite'
						) }
						value={ meta?.clanbite_match_away_external_label ?? '' }
						onChange={ ( v ) =>
							patch( 'clanbite_match_away_external_label', v )
						}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelRow>
			) }
			<PanelRow>
				<MatchTime
					value={ scheduled }
					onChange={ ( v ) =>
						patch( 'clanbite_match_scheduled_at', v )
					}
				/>
			</PanelRow>
			<PanelRow>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Match status', 'clanbite' ) }
					value={ status }
					options={ STATUS_OPTIONS }
					onChange={ ( v ) => patch( 'clanbite_match_status', v ) }
				/>
			</PanelRow>
			<PanelRow>
				<TextControl
					label={ __( 'Home score', 'clanbite' ) }
					type="number"
					value={ homeScore }
					// So typing replaces the 0 rather than adding to it.
					onFocus={ ( event ) => event.target.select() }
					onChange={ ( v ) =>
						patch(
							'clanbite_match_home_score',
							parseInt( v, 10 ) || 0
						)
					}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelRow>
			<PanelRow>
				<TextControl
					label={ __( 'Away score', 'clanbite' ) }
					type="number"
					value={ awayScore }
					// So typing replaces the 0 rather than adding to it.
					onFocus={ ( event ) => event.target.select() }
					onChange={ ( v ) =>
						patch(
							'clanbite_match_away_score',
							parseInt( v, 10 ) || 0
						)
					}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelRow>
			<SportNote />
			<SetScores meta={ meta } patch={ patch } />
			<DecidedIn meta={ meta } patch={ patch } />
			<GameFields meta={ meta } patch={ patch } />
			<PanelRow>
				<TextControl
					label={ __( 'Venue', 'clanbite' ) }
					value={ venue }
					onChange={ ( v ) => patch( 'clanbite_match_venue', v ) }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</PanelRow>
			<ReportingServer
				value={ meta?.clanbite_match_report_source ?? 0 }
				onChange={ ( id ) =>
					patch( 'clanbite_match_report_source', id )
				}
			/>
		</>
	);
}

function MatchDocumentPanel() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);

	if ( postType !== 'clanbite_match' ) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="clanbite-match-details"
			title={ __( 'Match details', 'clanbite' ) }
			className="clanbite-match-document-panel"
		>
			<MatchMetaFields />
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'clanbite-match-sidebar', {
	render: MatchDocumentPanel,
} );
