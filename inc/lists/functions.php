<?php
/**
 * Lists of players, teams and groups: the source registry and the queries behind them.
 *
 * One engine draws every list (see `render.php`). A **source** says which entities are in a list and who may see it: core
 * registers all players, team rosters, birthdays and teams; add-ons register friends, group members, leaderboards and so on.
 * Registering a source is all an add-on does. It appears in the editor's "Source" menu and, with a `variation`, as its own
 * block in the inserter, with every layout option, search and "load more" already working.
 *
 * Privacy is the source's job and is checked on every request: `can_view` decides whether the viewer may see the list at all,
 * and the `ids` or `query` callback receives the viewer so it can leave out anything they may not see.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registry storage.
 *
 * @internal
 *
 * @return array{sources: array<string, array<string, mixed>>, collected: bool}
 */
function &clanbite_list_sources_state(): array {
	static $state = array(
		'sources'   => array(),
		'collected' => false,
	);

	return $state;
}

/**
 * Register where a list gets its players, teams or groups. Call it on the `clanbite_register_list_sources` action.
 *
 * @since 1.10.0
 *
 * @param string               $slug Source slug: lowercase letters, digits, `-` and `_`.
 * @param array<string, mixed> $args {
 *     Definition.
 *
 *     @type string   $type            What it lists: `player`, `team` or `group`. Required.
 *     @type string   $label           Name in the editor.
 *     @type string   $description     One sentence for the editor.
 *     @type string   $subject         Whose list it is: `none`, `player` (the profile or loop player), `viewer` (the signed-in
 *                                     visitor), `team` or `group` (the one on screen). Default `none`.
 *     @type callable $ids             `( array $context ): int[]` every ID in the list, in the source's own order. The engine
 *                                     searches, sorts and pages them. Use this or `query`.
 *     @type callable $query           `( array $context ): array{ids: int[], total: int}` one page, for lists too large to load
 *                                     in full. `$context` holds `source`, `subject_id`, `viewer_id`, `args` (the source's
 *                                     controls), `search`, `orderby`, `offset` and `limit`.
 *     @type callable $can_view        `( int $subject_id, int $viewer_id, array $args ): bool`. Default: everyone.
 *     @type callable $meta            `( int $id, array $context ): string` an extra line of plain text under each entry.
 *     @type callable $actions         `( int $id, array $context ): array` buttons on each entry; see
 *                                     {@see clanbite_list_actions_html()}.
 *     @type array    $preview_actions Sample buttons for the editor preview.
 *     @type string   $preview_meta    Sample extra line for the editor preview.
 *     @type bool     $ordered         True when the source's own order matters (birthdays, leaderboards). Default false:
 *                                     "default order" then sorts by name.
 *     @type array    $controls        Extra editor settings, each `array( 'key', 'label', 'type' => select|toggle|number|text,
 *                                     'options' => array( value => label ), 'default' )`. Values arrive in `$context['args']`.
 *     @type array    $variation       `array( 'title', 'description', 'icon', 'attributes' )` to offer the source as its own
 *                                     block in the inserter. Pass a list of such arrays to offer several. Each may also
 *                                     give `category`, an add-on's own inserter group (since 1.12.1); default: the block's.
 * }
 * @return bool True when registered.
 */
function clanbite_register_list_source( string $slug, array $args ): bool {
	$slug  = sanitize_key( $slug );
	$type  = isset( $args['type'] ) ? (string) $args['type'] : '';
	$state = &clanbite_list_sources_state();

	if ( '' === $slug || isset( $state['sources'][ $slug ] ) || ! in_array( $type, array( 'player', 'team', 'group' ), true ) ) {
		return false;
	}
	foreach ( array( 'ids', 'query', 'can_view', 'meta', 'actions' ) as $callback ) {
		if ( isset( $args[ $callback ] ) && ! is_callable( $args[ $callback ] ) ) {
			unset( $args[ $callback ] );
		}
	}
	if ( ! isset( $args['ids'] ) && ! isset( $args['query'] ) ) {
		return false;
	}

	$subject = isset( $args['subject'] ) ? (string) $args['subject'] : 'none';

	$state['sources'][ $slug ] = array_merge(
		array(
			'label'           => $slug,
			'description'     => '',
			'ids'             => null,
			'query'           => null,
			'can_view'        => null,
			'meta'            => null,
			'actions'         => null,
			'preview_actions' => array(),
			'preview_meta'    => '',
			'ordered'         => false,
			'controls'        => array(),
			'variation'       => array(),
		),
		$args,
		array(
			'slug'    => $slug,
			'type'    => $type,
			'subject' => in_array( $subject, array( 'none', 'player', 'viewer', 'team', 'group' ), true ) ? $subject : 'none',
		)
	);

	return true;
}

/**
 * All registered list sources, optionally of one type. Registrations are collected once, from `init` on.
 *
 * @since 1.10.0
 *
 * @param string $type `player`, `team`, `group` or empty for all.
 * @return array<string, array<string, mixed>> Definitions keyed by slug.
 */
function clanbite_get_list_sources( string $type = '' ): array {
	$state = &clanbite_list_sources_state();
	if ( ! $state['collected'] && ( did_action( 'init' ) || doing_action( 'init' ) ) ) {
		$state['collected'] = true;
		/**
		 * Fires once so core and extensions can register list sources with {@see clanbite_register_list_source()}.
		 *
		 * @since 1.10.0
		 */
		do_action( 'clanbite_register_list_sources' );
	}

	if ( '' === $type ) {
		return $state['sources'];
	}

	return array_filter( $state['sources'], static fn( array $source ): bool => $type === $source['type'] );
}

/**
 * One list source.
 *
 * @since 1.10.0
 *
 * @param string $slug Source slug.
 * @return array<string, mixed>|null
 */
function clanbite_get_list_source( string $slug ): ?array {
	$sources = clanbite_get_list_sources();

	return $sources[ $slug ] ?? null;
}

/**
 * The list settings and their defaults. The list blocks' `block.json` attributes mirror these.
 *
 * @since 1.10.0
 *
 * @return array<string, mixed>
 */
function clanbite_list_default_args(): array {
	return array(
		'source'          => '',
		'sourceArgs'      => array(),
		'subjectId'       => 0,
		'layout'          => 'grid',
		'columns'         => 3,
		'itemGap'         => 0,
		'perPage'         => 12,
		'orderBy'         => 'default',
		'pagination'      => 'none',
		'enableSearch'    => false,
		'enableSort'      => false,
		'searchLabel'     => '',
		'showCount'       => false,
		'viewAllText'     => '',
		'viewAllUrl'      => '',
		'emptyText'       => '',
		'hideWhenEmpty'   => false,
		'showAvatar'      => true,
		'avatarSize'      => 'medium',
		'avatarWidth'     => 0,
		'showRankBadge'   => true,
		'showName'        => true,
		'showHandle'      => false,
		'showTagline'     => false,
		'showLocation'    => false,
		'showMemberSince' => false,
		'showMemberCount' => false,
		'showMeta'        => true,
		'showPosition'    => false,
		'linkItems'       => true,
		'openInNewTab'    => false,
		'showCover'       => true,
		'cardStyle'       => 'vertical',
		'contentAlign'    => 'center',
		'showButton'      => false,
		'buttonText'      => '',
		'showActions'     => true,
	);
}

/**
 * The sort orders a visitor or editor can choose for a source.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $source Source definition.
 * @return array<string, string> Value => label. `default` is the source's own order.
 */
function clanbite_list_order_choices( array $source ): array {
	return array(
		'default'   => ! empty( $source['ordered'] ) ? __( 'Best match', 'clanbite' ) : __( 'Default', 'clanbite' ),
		'name'      => __( 'Name (A to Z)', 'clanbite' ),
		'name_desc' => __( 'Name (Z to A)', 'clanbite' ),
		'newest'    => __( 'Newest first', 'clanbite' ),
		'oldest'    => __( 'Oldest first', 'clanbite' ),
		'random'    => __( 'Random', 'clanbite' ),
	);
}

/**
 * Clean list settings from block attributes, a template or a signed request.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $raw  Settings.
 * @param string               $type `player`, `team` or `group`.
 * @return array<string, mixed> Every key of {@see clanbite_list_default_args()}.
 */
function clanbite_list_sanitize_args( array $raw, string $type ): array {
	$defaults = clanbite_list_default_args();
	$args     = array();

	foreach ( $defaults as $key => $default ) {
		$value = $raw[ $key ] ?? $default;
		if ( is_bool( $default ) ) {
			$args[ $key ] = (bool) $value;
		} elseif ( is_int( $default ) ) {
			$args[ $key ] = absint( $value );
		} elseif ( is_array( $default ) ) {
			$args[ $key ] = array();
			foreach ( is_array( $value ) ? $value : array() as $k => $v ) {
				if ( is_scalar( $v ) ) {
					$args[ $key ][ preg_replace( '/[^A-Za-z0-9_]/', '', (string) $k ) ] = sanitize_text_field( (string) $v );
				}
			}
		} else {
			$args[ $key ] = sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		}
	}

	$enums = array(
		'layout'       => array( 'grid', 'list', 'cards', 'stack' ),
		'pagination'   => array( 'none', 'load-more', 'infinite' ),
		'avatarSize'   => array( 'small', 'medium', 'large' ),
		'cardStyle'    => array( 'vertical', 'horizontal' ),
		'contentAlign' => array( 'left', 'center' ),
		'orderBy'      => array( 'default', 'name', 'name_desc', 'newest', 'oldest', 'random' ),
	);
	foreach ( $enums as $key => $allowed ) {
		if ( ! in_array( $args[ $key ], $allowed, true ) ) {
			$args[ $key ] = $defaults[ $key ];
		}
	}

	$args['columns']     = min( 8, max( 1, $args['columns'] ) );
	$args['perPage']     = min( 100, max( 1, $args['perPage'] ) );
	$args['avatarWidth'] = min( 320, $args['avatarWidth'] );
	$args['itemGap']     = min( 96, $args['itemGap'] );
	$args['viewAllUrl']  = esc_url_raw( $args['viewAllUrl'] );

	if ( '' === $args['source'] ) {
		$args['source'] = array(
			'player' => 'players',
			'team'   => 'teams',
			'group'  => 'groups',
		)[ $type ] ?? '';
	}
	$args['source'] = sanitize_key( $args['source'] );

	// A random order cannot be continued: the next page would repeat entries.
	if ( 'random' === $args['orderBy'] ) {
		$args['pagination'] = 'none';
		$args['enableSort'] = false;
	}
	if ( 'stack' === $args['layout'] ) {
		$args['pagination']   = 'none';
		$args['enableSearch'] = false;
		$args['enableSort']   = false;
	}

	return $args;
}

/**
 * The value of one of a source's extra settings.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $context Query context.
 * @param string               $key     Control key.
 * @return string The stored value, or the control's default.
 */
function clanbite_list_source_arg( array $context, string $key ): string {
	if ( isset( $context['args'][ $key ] ) && '' !== (string) $context['args'][ $key ] ) {
		return (string) $context['args'][ $key ];
	}
	$source = clanbite_get_list_source( (string) ( $context['source'] ?? '' ) );
	foreach ( (array) ( $source['controls'] ?? array() ) as $control ) {
		if ( ( $control['key'] ?? '' ) === $key ) {
			return (string) ( $control['default'] ?? '' );
		}
	}

	return '';
}

/**
 * Find whose list it is.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $source     Source definition.
 * @param int                  $subject_id The chosen ID, 0 to work it out from the page.
 * @param \WP_Block|null       $block      Block being rendered.
 * @return int Subject ID; 0 when there is none.
 */
function clanbite_list_resolve_subject( array $source, int $subject_id, ?\WP_Block $block = null ): int {
	$kind = (string) $source['subject'];

	if ( 'none' === $kind ) {
		return 0;
	}
	if ( 'viewer' === $kind ) {
		return get_current_user_id();
	}
	if ( $subject_id < 1 ) {
		$context = $block instanceof \WP_Block && is_array( $block->context ) ? $block->context : array();
		if ( 'player' === $kind ) {
			$subject_id = clanbite_player_blocks_resolve_subject_user_id( $block );
		} elseif ( 'team' === $kind ) {
			$subject_id = ! empty( $context['clanbite/teamId'] ) ? (int) $context['clanbite/teamId'] : (int) clanbite_team_block_resolve_team_id( $context );
		} elseif ( 'group' === $kind ) {
			if ( ! empty( $context['clanbite/groupId'] ) ) {
				$subject_id = (int) $context['clanbite/groupId'];
			} elseif ( ! empty( $context['postId'] ) && 'clanbite_group' === get_post_type( (int) $context['postId'] ) ) {
				$subject_id = (int) $context['postId'];
			} elseif ( 'clanbite_group' === get_post_type( (int) get_queried_object_id() ) && is_singular( 'clanbite_group' ) ) {
				$subject_id = (int) get_queried_object_id();
			}
			if ( $subject_id < 1 && function_exists( 'clanbite_group_profile_nav_context' ) ) {
				$nav        = clanbite_group_profile_nav_context();
				$subject_id = is_array( $nav ) ? absint( $nav['group_id'] ?? 0 ) : 0;
			}
		}
	}

	/**
	 * Filters whose list a list block shows.
	 *
	 * @since 1.10.0
	 *
	 * @param int                  $subject_id Player, team or group ID; 0 for none.
	 * @param array<string, mixed> $source     Source definition.
	 * @param \WP_Block|null       $block      Block being rendered.
	 */
	return absint( apply_filters( 'clanbite_list_subject_id', $subject_id, $source, $block ) );
}

/**
 * Whether a viewer may see a list.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $source      Source definition.
 * @param int                  $subject_id  Whose list.
 * @param int                  $viewer_id   Person looking (0 when signed out).
 * @param array<string, mixed> $source_args The source's extra settings.
 * @return bool
 */
function clanbite_list_can_view( array $source, int $subject_id, int $viewer_id, array $source_args = array() ): bool {
	if ( 'none' !== $source['subject'] && $subject_id < 1 ) {
		return false;
	}
	// Only the signed-in person ever sees a list that is about them alone.
	if ( 'viewer' === $source['subject'] && ( $viewer_id < 1 || $viewer_id !== $subject_id ) ) {
		return false;
	}
	$can = null === $source['can_view'] || (bool) call_user_func( $source['can_view'], $subject_id, $viewer_id, $source_args );

	/**
	 * Filters whether a viewer may see a list of players, teams or groups.
	 *
	 * Narrow access here. Think carefully before returning true for a list the source refused: that overrides a privacy choice.
	 *
	 * @since 1.10.0
	 *
	 * @param bool                 $can        Whether the viewer may see it.
	 * @param array<string, mixed> $source     Source definition.
	 * @param int                  $subject_id Whose list.
	 * @param int                  $viewer_id  Person looking.
	 */
	return (bool) apply_filters( 'clanbite_list_can_view', $can, $source, $subject_id, $viewer_id );
}

/**
 * Search, sort and page a set of player IDs, or all players.
 *
 * Searching covers display names and profile slugs only, never email addresses or login names.
 *
 * @since 1.10.0
 *
 * @param int[]|null           $ids     IDs to choose from; null for every player.
 * @param array<string, mixed> $context Query context (`search`, `orderby`, `offset`, `limit`).
 * @param bool                 $ordered Whether `$ids` is already in the wanted default order.
 * @return array{ids: int[], total: int}
 */
function clanbite_list_page_players( ?array $ids, array $context, bool $ordered = false ): array {
	$empty = array(
		'ids'   => array(),
		'total' => 0,
	);
	if ( null !== $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( array() === $ids ) {
			return $empty;
		}
	}

	$orderby    = (string) ( $context['orderby'] ?? 'default' );
	$search     = trim( (string) ( $context['search'] ?? '' ) );
	$offset     = absint( $context['offset'] ?? 0 );
	$limit      = max( 1, absint( $context['limit'] ?? 12 ) );
	$keep_order = $ordered && null !== $ids && 'default' === $orderby;

	$args = array(
		'fields'      => 'ID',
		'count_total' => true,
		'number'      => $limit,
		'offset'      => $offset,
		'orderby'     => 'display_name',
		'order'       => 'ASC',
	);
	if ( null !== $ids ) {
		$args['include'] = $ids;
	}
	if ( '' !== $search ) {
		$args['search']         = '*' . $search . '*';
		$args['search_columns'] = array( 'display_name', 'user_nicename' );
	}
	if ( 'name_desc' === $orderby ) {
		$args['order'] = 'DESC';
	} elseif ( 'newest' === $orderby || 'oldest' === $orderby ) {
		$args['orderby'] = 'registered';
		$args['order']   = 'newest' === $orderby ? 'DESC' : 'ASC';
	}
	if ( $keep_order || 'random' === $orderby ) {
		unset( $args['offset'] );
		$args['number'] = -1;
		// A random pick from every player on a large site is capped rather than loading them all.
		if ( 'random' === $orderby && null === $ids ) {
			$args['number'] = 2000;
		}
	}

	/**
	 * Filters the user query behind a list of players, for example to hide staff or test accounts.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string, mixed> $args    `WP_User_Query` arguments.
	 * @param array<string, mixed> $context Query context (`source`, `subject_id`, `viewer_id`, …).
	 */
	$args  = (array) apply_filters( 'clanbite_list_user_query_args', $args, $context );
	$query = new \WP_User_Query( $args );
	$found = array_map( 'intval', (array) $query->get_results() );
	$total = (int) $query->get_total();

	if ( 'random' === $orderby ) {
		shuffle( $found );
		$total = count( $found );
		$found = array_slice( $found, 0, $limit );
	} elseif ( $keep_order ) {
		$found = array_values( array_intersect( $ids, $found ) );
		$total = count( $found );
		$found = array_slice( $found, $offset, $limit );
	}

	return array(
		'ids'   => $found,
		'total' => $total,
	);
}

/**
 * Search, sort and page published teams or groups.
 *
 * Password protected posts are left out.
 *
 * @since 1.10.0
 *
 * @param string               $post_type `clanbite_team` or `clanbite_group`.
 * @param int[]|null           $ids       IDs to choose from; null for all of them.
 * @param array<string, mixed> $context   Query context (`search`, `orderby`, `offset`, `limit`).
 * @param bool                 $ordered   Whether `$ids` is already in the wanted default order.
 * @return array{ids: int[], total: int}
 */
function clanbite_list_page_posts( string $post_type, ?array $ids, array $context, bool $ordered = false ): array {
	if ( null !== $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( array() === $ids ) {
			return array(
				'ids'   => array(),
				'total' => 0,
			);
		}
	}

	$orderby = (string) ( $context['orderby'] ?? 'default' );
	$search  = trim( (string) ( $context['search'] ?? '' ) );
	$args    = array(
		'post_type'           => $post_type,
		'post_status'         => 'publish',
		'has_password'        => false,
		'fields'              => 'ids',
		'posts_per_page'      => max( 1, absint( $context['limit'] ?? 12 ) ),
		'offset'              => absint( $context['offset'] ?? 0 ),
		'ignore_sticky_posts' => true,
		'orderby'             => 'title',
		'order'               => 'ASC',
	);
	if ( null !== $ids ) {
		$args['post__in'] = $ids;
	}
	if ( '' !== $search ) {
		$args['s']              = $search;
		$args['search_columns'] = array( 'post_title' );
	}
	if ( 'name_desc' === $orderby ) {
		$args['order'] = 'DESC';
	} elseif ( 'newest' === $orderby || 'oldest' === $orderby ) {
		$args['orderby'] = 'date';
		$args['order']   = 'newest' === $orderby ? 'DESC' : 'ASC';
	} elseif ( 'random' === $orderby ) {
		$args['orderby'] = 'rand';
	} elseif ( $ordered && null !== $ids ) {
		$args['orderby'] = 'post__in';
	}

	/**
	 * Filters the post query behind a list of teams or groups.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string, mixed> $args    `WP_Query` arguments.
	 * @param array<string, mixed> $context Query context.
	 */
	$query = new \WP_Query( (array) apply_filters( 'clanbite_list_post_query_args', $args, $context ) );

	return array(
		'ids'   => array_map( 'intval', (array) $query->posts ),
		'total' => (int) $query->found_posts,
	);
}

/**
 * One page of a source's list. The caller must have checked {@see clanbite_list_can_view()}.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $source  Source definition.
 * @param array<string, mixed> $context Query context.
 * @return array{ids: int[], total: int}
 */
function clanbite_list_query( array $source, array $context ): array {
	if ( null !== $source['query'] ) {
		$result = (array) call_user_func( $source['query'], $context );
	} else {
		$ids    = (array) call_user_func( $source['ids'], $context );
		$result = 'player' === $source['type']
			? clanbite_list_page_players( $ids, $context, (bool) $source['ordered'] )
			: clanbite_list_page_posts( 'team' === $source['type'] ? 'clanbite_team' : 'clanbite_group', $ids, $context, (bool) $source['ordered'] );
	}

	return array(
		'ids'   => array_map( 'intval', (array) ( $result['ids'] ?? array() ) ),
		'total' => (int) ( $result['total'] ?? 0 ),
	);
}

/**
 * Tell the block editor which sources exist, so it can offer them in the "Source" menu and as blocks in the inserter.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_list_editor_data(): void {
	$data = array();
	foreach ( clanbite_get_list_sources() as $slug => $source ) {
		$variations = (array) $source['variation'];
		if ( isset( $variations['title'] ) ) {
			$variations = array( $variations + array( 'name' => $slug ) );
		}
		$data[ $slug ] = array(
			'type'        => $source['type'],
			'label'       => $source['label'],
			'description' => $source['description'],
			'subject'     => $source['subject'],
			'ordered'     => (bool) $source['ordered'],
			'hasActions'  => null !== $source['actions'],
			'hasMeta'     => null !== $source['meta'],
			'controls'    => array_values( (array) $source['controls'] ),
			'variations'  => array_values( $variations ),
		);
	}
	wp_add_inline_script( 'wp-blocks', 'window.clanbiteListSources = ' . wp_json_encode( (object) $data ) . ';', 'before' );
}
add_action( 'enqueue_block_editor_assets', 'clanbite_list_editor_data' );

/**
 * Register the Groups list block once something provides groups (core has no groups of its own).
 *
 * The player and team list blocks are registered by the Players and Teams extensions.
 *
 * @since 1.10.0
 *
 * @return void
 */
function clanbite_list_register_group_block(): void {
	$directory = clanbite()->path . 'build/groups/group-list';
	if ( array() !== clanbite_get_list_sources( 'group' ) && is_dir( $directory ) ) {
		register_block_type_from_metadata( $directory );
	}
}
add_action( 'init', 'clanbite_list_register_group_block', 30 );
