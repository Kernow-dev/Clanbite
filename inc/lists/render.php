<?php
/**
 * Lists of players, teams and groups: markup.
 *
 * @package clanbite
 */

defined( 'ABSPATH' ) || exit;

/**
 * The facts a list entry can show.
 *
 * @since 1.10.0
 *
 * @param string               $type    `player`, `team` or `group`.
 * @param int                  $id      User or post ID.
 * @param array<string, mixed> $args    List settings.
 * @param array<string, mixed> $context Query context.
 * @return array<string, mixed>|null Null when the entry no longer exists.
 */
function clanbite_list_item( string $type, int $id, array $args, array $context ): ?array {
	$item = array(
		'type'    => $type,
		'id'      => $id,
		'name'    => '',
		'url'     => '',
		'handle'  => '',
		'tagline' => '',
		'country' => '',
		'city'    => '',
		'since'   => '',
		'members' => null,
		'cover'   => '',
		'meta'    => '',
		'actions' => array(),
	);

	if ( 'player' === $type ) {
		$user = get_userdata( $id );
		if ( ! $user ) {
			return null;
		}
		$item['name'] = clanbite_get_player_name( $id, array( 'context' => 'list' ) );
		$item['url']  = (string) clanbite_get_player_profile_url( $id );
		if ( $args['showHandle'] ) {
			$item['handle'] = '@' . $user->user_nicename;
		}
		if ( $args['showTagline'] ) {
			$item['tagline'] = (string) clanbite_players_get_display_tagline( $id );
		}
		if ( $args['showLocation'] ) {
			$item['country'] = (string) get_user_meta( $id, 'clanbite_player_country', true );
			$item['city']    = (string) clanbite_players_get_display_city( $id );
		}
		if ( $args['showMemberSince'] ) {
			/* translators: %s: month and year. */
			$item['since'] = sprintf( __( 'Joined %s', 'clanbite' ), (string) wp_date( _x( 'F Y', 'member since month', 'clanbite' ), (int) strtotime( $user->user_registered . ' UTC' ) ) );
		}
		if ( 'cards' === $args['layout'] && $args['showCover'] ) {
			// Cards are small: a 768 pixel copy is sharp on high resolution screens and far lighter than the original.
			$item['cover'] = (string) clanbite_players_get_display_cover( $id, false, 'medium_large' );
		}
	} else {
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post ) {
			return null;
		}
		$item['name'] = get_the_title( $post );
		$item['url']  = (string) get_permalink( $post );
		if ( $args['showHandle'] ) {
			$item['handle'] = (string) get_post_meta( $id, 'team' === $type ? 'clanbite_team_code' : 'clanbite_group_code', true );
		}
		if ( $args['showTagline'] ) {
			$item['tagline'] = 'team' === $type ? (string) get_post_meta( $id, 'clanbite_team_motto', true ) : '';
			if ( '' === $item['tagline'] ) {
				$item['tagline'] = wp_trim_words( wp_strip_all_tags( strip_shortcodes( '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content ) ), 18 );
			}
		}
		if ( $args['showLocation'] && 'team' === $type ) {
			$item['country'] = (string) get_post_meta( $id, 'clanbite_team_country', true );
		}
		if ( $args['showMemberSince'] ) {
			/* translators: %s: month and year. */
			$item['since'] = sprintf( __( 'Since %s', 'clanbite' ), (string) get_the_date( _x( 'F Y', 'member since month', 'clanbite' ), $post ) );
		}
		if ( $args['showMemberCount'] ) {
			$item['members'] = 'team' === $type
				? (int) clanbite_team_get_member_count( $id )
				: (int) get_post_meta( $id, 'clanbite_group_member_count', true );
		}
		if ( 'cards' === $args['layout'] && $args['showCover'] ) {
			$cover_id      = (int) get_post_meta( $id, 'team' === $type ? 'clanbite_team_cover_id' : 'clanbite_group_cover_id', true );
			$item['cover'] = $cover_id > 0 ? (string) wp_get_attachment_image_url( $cover_id, 'medium_large' ) : '';
			if ( '' === $item['cover'] && 'team' === $type ) {
				$item['cover'] = (string) clanbite_teams_get_default_cover_url( $id );
			}
		}
	}

	$source = clanbite_get_list_source( $args['source'] );
	if ( $source && $args['showMeta'] && null !== $source['meta'] ) {
		$item['meta'] = (string) call_user_func( $source['meta'], $id, $context );
	}
	if ( $source && $args['showActions'] && null !== $source['actions'] && (int) $context['viewer_id'] > 0 ) {
		$item['actions'] = (array) call_user_func( $source['actions'], $id, $context );
	}
	if ( $source && ! empty( $context['preview'] ) ) {
		if ( '' === $item['meta'] && $args['showMeta'] ) {
			$item['meta'] = (string) $source['preview_meta'];
		}
		if ( array() === $item['actions'] && $args['showActions'] ) {
			$item['actions'] = (array) $source['preview_actions'];
		}
	}
	if ( $args['showActions'] && (int) $context['viewer_id'] > 0 ) {
		/**
		 * Filters the buttons on one list entry. See {@see clanbite_list_actions_html()} for the shape of each.
		 *
		 * @since 1.10.0
		 *
		 * @param array<int, array<string, mixed>> $actions Buttons.
		 * @param array<string, mixed>             $item    The entry (`type`, `id`, `name`, …).
		 * @param array<string, mixed>             $args    List settings.
		 * @param array<string, mixed>             $context Query context.
		 */
		$item['actions'] = (array) apply_filters( 'clanbite_list_item_actions', $item['actions'], $item, $args, $context );
	}

	/**
	 * Filters the facts one list entry shows. Return null to leave the entry out of the page.
	 *
	 * @since 1.10.0
	 *
	 * @param array<string, mixed>|null $item    The entry.
	 * @param array<string, mixed>      $args    List settings.
	 * @param array<string, mixed>      $context Query context.
	 */
	return apply_filters( 'clanbite_list_item', $item, $args, $context );
}

/**
 * Buttons for a list entry. Each one calls a REST route as the signed-in visitor.
 *
 * @since 1.10.0
 *
 * @param array<int, array<string, mixed>> $actions Each `array( 'id', 'label', 'path' (REST route without the leading slash),
 *                                                  'body' (optional array), 'style' => primary|ghost|danger, 'done' (text that
 *                                                  replaces the buttons), 'remove' (true to take the entry off the list) )`.
 * @param string                           $name    Entry name, so each button has a distinct accessible label.
 * @return string
 */
function clanbite_list_actions_html( array $actions, string $name ): string {
	$html = '';
	foreach ( $actions as $action ) {
		if ( ! is_array( $action ) || empty( $action['label'] ) || empty( $action['path'] ) ) {
			continue;
		}
		$style = in_array( $action['style'] ?? '', array( 'primary', 'ghost', 'danger' ), true ) ? $action['style'] : 'primary';
		/* translators: 1: button text, 2: player, team or group name. */
		$aria  = sprintf( __( '%1$s: %2$s', 'clanbite' ), (string) $action['label'], $name );
		$html .= sprintf(
			'<button type="button" class="wp-element-button clanbite-button clanbite-button--%1$s clanbite-button--small clanbite-entity-list__action clanbite-entity-list__action--%2$s" aria-label="%3$s" data-clanbite-list-action="%2$s" data-url="%4$s" data-body="%5$s" data-done="%6$s" data-remove="%7$s">%8$s</button>',
			esc_attr( $style ),
			esc_attr( sanitize_key( (string) ( $action['id'] ?? 'action' ) ) ),
			esc_attr( $aria ),
			esc_url( rest_url( ltrim( (string) $action['path'], '/' ) ) ),
			esc_attr( (string) wp_json_encode( (object) ( $action['body'] ?? array() ) ) ),
			esc_attr( (string) ( $action['done'] ?? __( 'Done', 'clanbite' ) ) ),
			empty( $action['remove'] ) ? '0' : '1',
			esc_html( (string) $action['label'] )
		);
	}

	return '' === $html ? '' : '<div class="clanbite-entity-list__actions">' . $html . '</div>';
}

/**
 * Tags a list entry may contain.
 *
 * @since 1.10.0
 *
 * @return array<string, array<string, bool>>
 */
function clanbite_list_allowed_html(): array {
	$allowed = clanbite_block_fragment_allowed_html();
	foreach ( array( 'div', 'span', 'li' ) as $tag ) {
		$allowed[ $tag ] = array_merge(
			(array) ( $allowed[ $tag ] ?? array() ),
			array(
				'class'                        => true,
				'style'                        => true,
				'title'                        => true,
				'aria-hidden'                  => true,
				'data-clanbite-avatar-type'    => true,
				'data-clanbite-avatar-id'      => true,
				'data-clanbite-avatar-size'    => true,
				'data-clanbite-avatar-context' => true,
			)
		);
	}
	$allowed['a']      = array_merge(
		(array) ( $allowed['a'] ?? array() ),
		array(
			'aria-hidden' => true,
			'aria-label'  => true,
			'tabindex'    => true,
			'target'      => true,
			'rel'         => true,
		)
	);
	$allowed['button'] = array_merge(
		(array) ( $allowed['button'] ?? array() ),
		array(
			'type'                      => true,
			'class'                     => true,
			'aria-label'                => true,
			'disabled'                  => true,
			'data-clanbite-list-action' => true,
			'data-url'                  => true,
			'data-body'                 => true,
			'data-done'                 => true,
			'data-remove'               => true,
		)
	);

	/**
	 * Filters the HTML Clanbite allows in one place. The one filter to extend what a Clanbite output may contain.
	 *
	 * @since 1.15.0
	 *
	 * @param array<string, array<string, bool>> $allowed Tag => attributes map.
	 * @param string                             $context  `fragment`, `affix`, `list`, `notification`, `card` or `forum_post`.
	 */
	return (array) apply_filters( 'clanbite_allowed_html', $allowed, 'list' );
}

/**
 * One list entry as an `<li>`.
 *
 * @since 1.10.0
 *
 * @param array<string, mixed> $item     Entry from {@see clanbite_list_item()}.
 * @param array<string, mixed> $args     List settings.
 * @param int                  $position 1-based place in the whole list.
 * @return string
 */
function clanbite_list_item_html( array $item, array $args, int $position ): string {
	$url    = $args['linkItems'] ? (string) $item['url'] : '';
	$target = $args['openInNewTab'] ? ' target="_blank" rel="noopener"' : '';
	$stack  = 'stack' === $args['layout'];
	$cards  = 'cards' === $args['layout'];
	$name   = (string) $item['name'];

	$avatar = '';
	if ( $args['showAvatar'] || $stack ) {
		$avatar = clanbite_render_avatar(
			array(
				'type'          => $item['type'],
				'id'            => (int) $item['id'],
				'size'          => $args['avatarSize'],
				'context'       => 'list',
				// Null follows the Ranks settings, as everywhere else; false is only ever the editor's own choice.
				'show_rank'     => $args['showRankBadge'] ? null : false,
				'show_progress' => $args['showRankBadge'] ? null : false,
				'extension'     => 'clanbite',
				'object_type'   => 'list',
				'context_data'  => array( 'source' => $args['source'] ),
			)
		);
		if ( '' !== $url ) {
			// With the name linked next to it, the picture link is only for pointers.
			$label  = $args['showName'] && ! $stack ? ' tabindex="-1" aria-hidden="true"' : ' aria-label="' . esc_attr( $name ) . '"';
			$avatar = '<a class="clanbite-entity-list__avatar-link" href="' . esc_url( $url ) . '"' . $target . $label . '>' . $avatar . '</a>';
		}
		$avatar = '<div class="clanbite-entity-list__avatar">' . $avatar . '</div>';
	}

	if ( $stack ) {
		return '<li class="clanbite-entity-list__item" title="' . esc_attr( $name ) . '">' . $avatar
			. ( '' === $url ? '<span class="screen-reader-text">' . esc_html( $name ) . '</span>' : '' ) . '</li>';
	}

	$body = '';
	if ( $args['showName'] ) {
		$body .= '' === $url
			? '<span class="clanbite-entity-list__name">' . esc_html( $name ) . '</span>'
			: '<a class="clanbite-entity-list__name" href="' . esc_url( $url ) . '"' . $target . '>' . esc_html( $name ) . '</a>';
	}
	foreach ( array( 'handle', 'tagline' ) as $field ) {
		if ( '' !== $item[ $field ] ) {
			$body .= '<span class="clanbite-entity-list__' . $field . '">' . esc_html( $item[ $field ] ) . '</span>';
		}
	}
	if ( '' !== $item['country'] || '' !== $item['city'] ) {
		$place = '';
		$names = array();
		if ( '' !== $item['country'] ) {
			$label   = (string) clanbite_team_country_label( $item['country'] );
			$place   = (string) clanbite_country_flag_img_html(
				clanbite_normalize_country_code( $item['country'] ),
				$label,
				array(
					'class'      => 'clanbite-entity-list__flag',
					'width'      => 18,
					'height'     => 14,
					'entity'     => $item['type'],
					'decorative' => true,
				)
			);
			$names[] = $label;
		}
		if ( '' !== $item['city'] ) {
			array_unshift( $names, $item['city'] );
		}
		$body .= '<span class="clanbite-entity-list__location">' . $place . '<span>' . esc_html( implode( ', ', array_filter( $names ) ) ) . '</span></span>';
	}
	if ( null !== $item['members'] ) {
		/* translators: %s: number of members. */
		$body .= '<span class="clanbite-entity-list__members">' . esc_html( sprintf( _n( '%s member', '%s members', $item['members'], 'clanbite' ), clanbite_format_number( $item['members'] ) ) ) . '</span>';
	}
	if ( '' !== $item['since'] ) {
		$body .= '<span class="clanbite-entity-list__since">' . esc_html( $item['since'] ) . '</span>';
	}
	if ( '' !== $item['meta'] ) {
		$body .= '<span class="clanbite-entity-list__meta">' . esc_html( $item['meta'] ) . '</span>';
	}

	$footer = clanbite_list_actions_html( (array) $item['actions'], $name );
	if ( $args['showButton'] && '' !== (string) $item['url'] ) {
		$text = '' !== $args['buttonText'] ? $args['buttonText'] : ( 'player' === $item['type'] ? __( 'View profile', 'clanbite' ) : __( 'View', 'clanbite' ) );
		/* translators: 1: button text, 2: player, team or group name. */
		$footer .= '<a class="wp-element-button clanbite-button clanbite-button--ghost clanbite-button--small clanbite-entity-list__button" href="' . esc_url( $item['url'] ) . '"' . $target . ' aria-label="' . esc_attr( sprintf( __( '%1$s: %2$s', 'clanbite' ), $text, $name ) ) . '">' . esc_html( $text ) . '</a>';
	}

	$inner = '';
	if ( $cards && $args['showCover'] ) {
		$inner .= '<div class="clanbite-entity-list__cover"' . ( '' !== $item['cover'] ? ' style="background-image:url(' . esc_url( $item['cover'] ) . ')"' : '' ) . ' aria-hidden="true"></div>';
	}
	if ( $args['showPosition'] ) {
		$inner .= '<span class="clanbite-entity-list__position">' . esc_html( clanbite_format_number( $position ) ) . '</span>';
	}
	$inner .= $avatar;
	if ( '' !== $body ) {
		$inner .= '<div class="clanbite-entity-list__body">' . $body . '</div>';
	}
	if ( '' !== $footer ) {
		$inner .= '<div class="clanbite-entity-list__footer">' . $footer . '</div>';
	}

	$html = '<li class="clanbite-entity-list__item clanbite-entity-list__item--' . esc_attr( $item['type'] ) . '">' . $inner . '</li>';

	/**
	 * Filters the markup of one list entry before it is sanitised.
	 *
	 * @since 1.10.0
	 *
	 * @param string               $html Entry markup (an `<li>`).
	 * @param array<string, mixed> $item The entry.
	 * @param array<string, mixed> $args List settings.
	 */
	return (string) apply_filters( 'clanbite_list_item_html', $html, $item, $args );
}

/**
 * The entries of one page, as sanitised `<li>` markup.
 *
 * @since 1.10.0
 *
 * @param int[]                $ids     Entry IDs.
 * @param string               $type    `player`, `team` or `group`.
 * @param array<string, mixed> $args    List settings.
 * @param array<string, mixed> $context Query context.
 * @return string
 */
function clanbite_list_items_html( array $ids, string $type, array $args, array $context ): string {
	if ( array() === $ids ) {
		return '';
	}
	if ( 'player' === $type ) {
		cache_users( $ids );
		update_meta_cache( 'user', $ids );
	} else {
		_prime_post_caches( $ids, false, true );
	}

	$html     = '';
	$position = absint( $context['offset'] ?? 0 );
	foreach ( $ids as $id ) {
		++$position;
		$item = clanbite_list_item( $type, (int) $id, $args, $context );
		if ( is_array( $item ) ) {
			$html .= clanbite_list_item_html( $item, $args, $position );
		}
	}

	return wp_kses( $html, clanbite_list_allowed_html() );
}

/**
 * "12 players", "1 team".
 *
 * @since 1.10.0
 *
 * @param string $type  `player`, `team` or `group`.
 * @param int    $total Number of entries.
 * @return string
 */
function clanbite_list_count_text( string $type, int $total ): string {
	$number = clanbite_format_number( $total );
	if ( 'team' === $type ) {
		/* translators: %s: number of teams. */
		return sprintf( _n( '%s team', '%s teams', $total, 'clanbite' ), $number );
	}
	if ( 'group' === $type ) {
		/* translators: %s: number of groups. */
		return sprintf( _n( '%s group', '%s groups', $total, 'clanbite' ), $number );
	}

	/* translators: %s: number of players. */
	return sprintf( _n( '%s player', '%s players', $total, 'clanbite' ), $number );
}

/**
 * Sign list settings so the browser can ask for more of exactly this list and no other.
 *
 * @since 1.10.0
 *
 * @param string $payload Encoded settings.
 * @return string
 */
function clanbite_list_sign( string $payload ): string {
	return wp_hash( 'clanbite-list|' . $payload );
}

/**
 * A complete list of players, teams or groups.
 *
 * Use it in templates and plugins as well as from the list blocks:
 * `echo clanbite_render_list( 'player', array( 'source' => 'friends', 'layout' => 'cards' ) );`
 * The result is sanitised HTML.
 *
 * @since 1.10.0
 *
 * @param string               $type  `player`, `team` or `group`.
 * @param array<string, mixed> $raw   Settings; see {@see clanbite_list_default_args()}.
 * @param \WP_Block|null       $block Block being rendered, for its context and styling.
 * @return string Empty when the viewer may not see the list, or it is empty and set to hide.
 */
function clanbite_render_list( string $type, array $raw, ?\WP_Block $block = null ): string {
	$args   = clanbite_list_sanitize_args( $raw, $type );
	$source = clanbite_get_list_source( $args['source'] );
	if ( ! $source || $type !== $source['type'] ) {
		return '';
	}

	/**
	 * Filters a list's source settings for this request, before the list is built and its load-more request signed. A filter form
	 * such as the Team filter block adds what the visitor chose here, so every page of the list follows it.
	 *
	 * @since 1.14.0
	 *
	 * @param array<string, string> $source_args The block's source settings.
	 * @param array<string, mixed>  $args        The list's settings.
	 * @param string                $type        `player`, `team` or `group`.
	 */
	$args['sourceArgs'] = clanbite_list_sanitize_args( array( 'sourceArgs' => (array) apply_filters( 'clanbite_list_source_args', $args['sourceArgs'], $args, $type ) ), $type )['sourceArgs'];

	$preview   = clanbite_is_editor_preview();
	$viewer_id = get_current_user_id();
	$subject   = clanbite_list_resolve_subject( $source, $args['subjectId'], $block );
	$allowed   = clanbite_list_can_view( $source, $subject, $viewer_id, $args['sourceArgs'] );

	$context = array(
		'source'     => $args['source'],
		'subject_id' => $subject,
		'viewer_id'  => $viewer_id,
		'args'       => $args['sourceArgs'],
		'search'     => '',
		'orderby'    => $args['orderBy'],
		'offset'     => 0,
		'limit'      => $args['perPage'],
		'preview'    => false,
	);
	$result  = $allowed ? clanbite_list_query( $source, $context ) : array(
		'ids'   => array(),
		'total' => 0,
	);

	// The editor shows what the list will look like even when there is nobody in it yet: a few real entries stand in.
	if ( $preview && array() === $result['ids'] ) {
		$sample             = array_merge( $context, array( 'limit' => min( 6, $args['perPage'] ) ) );
		$result             = 'player' === $type
			? clanbite_list_page_players( null, $sample )
			: clanbite_list_page_posts( 'team' === $type ? 'clanbite_team' : 'clanbite_group', null, $sample );
		$context['preview'] = true;
		$allowed            = true;
	}

	if ( ! $allowed ) {
		return '';
	}

	$total = $result['total'];
	$items = clanbite_list_items_html( $result['ids'], $type, $args, $context );
	if ( '' === $items && $args['hideWhenEmpty'] && ! $preview ) {
		return '';
	}

	wp_enqueue_style( 'clanbite-avatars' );

	$classes = array(
		'clanbite-entity-list',
		'clanbite-entity-list--' . $type,
		'is-layout-' . $args['layout'],
		'is-source-' . $args['source'],
		'is-content-' . $args['contentAlign'],
	);
	if ( 'cards' === $args['layout'] ) {
		$classes[] = 'is-card-' . $args['cardStyle'];
	}
	$style = '--clanbite-list-columns:' . $args['columns'] . ';';
	if ( $args['itemGap'] > 0 ) {
		$style .= '--clanbite-list-gap:' . $args['itemGap'] . 'px;';
	}
	if ( $args['avatarWidth'] > 0 ) {
		$style .= '--clanbite-list-avatar-size:' . $args['avatarWidth'] . 'px;';
	}

	$interactive = 'stack' !== $args['layout'] && ! $context['preview'];

	// Only what differs from the defaults travels with the signed request.
	$defaults = clanbite_list_default_args();
	$changed  = array_filter( $args, static fn( $value, string $key ): bool => $value !== $defaults[ $key ], ARRAY_FILTER_USE_BOTH );
	$payload  = base64_encode( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Compact transport of signed settings.
		(string) wp_json_encode(
			array(
				'type'    => $type,
				'subject' => $subject,
				'args'    => $changed,
			)
		)
	);

	$wp_context = array(
		'payload'      => $payload,
		'signature'    => clanbite_list_sign( $payload ),
		'page'         => 1,
		'perPage'      => $args['perPage'],
		'search'       => '',
		'sort'         => $args['orderBy'],
		'hasMore'      => 'none' !== $args['pagination'] && $total > $args['perPage'],
		'isEmpty'      => '' === $items,
		'isLoading'    => false,
		'countText'    => clanbite_list_count_text( $type, $total ),
		'announcement' => '',
		'error'        => '',
		'request'      => 0,
	);

	if ( $interactive ) {
		wp_interactivity_config(
			'clanbite/lists',
			array(
				'restUrl' => esc_url_raw( rest_url( 'clanbite/v1/lists' ) ),
				// Signed-in requests need the nonce; leaving it out for visitors keeps cached pages working.
				'nonce'   => $viewer_id > 0 ? wp_create_nonce( 'wp_rest' ) : '',
				'error'   => __( 'Something went wrong. Please try again.', 'clanbite' ),
			)
		);
	}

	$wrapper_extra = array(
		'class' => implode( ' ', $classes ),
		'style' => $style,
	);
	if ( $block instanceof \WP_Block && \WP_Block_Supports::$block_to_render ) {
		$wrapper = get_block_wrapper_attributes( $wrapper_extra, $block );
	} else {
		$wrapper = 'class="' . esc_attr( $wrapper_extra['class'] ) . '" style="' . esc_attr( $style ) . '"';
	}

	$uid        = wp_unique_id( 'clanbite-list-' );
	$empty_text = '' !== $args['emptyText'] ? $args['emptyText'] : __( 'Nothing to show yet.', 'clanbite' );
	$more       = $total - count( $result['ids'] );

	ob_start();
	?>
	<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above or by get_block_wrapper_attributes(). ?>
		<?php if ( $interactive ) : ?>
			data-wp-interactive="clanbite/lists"
			<?php echo wp_interactivity_data_wp_context( $wp_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
			data-wp-class--is-loading="context.isLoading"
		<?php endif; ?>
	>
		<?php if ( $args['showCount'] ) : ?>
			<div class="clanbite-entity-list__header">
				<span class="clanbite-entity-list__count" <?php echo $interactive ? 'data-wp-text="context.countText"' : ''; ?>><?php echo esc_html( $wp_context['countText'] ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( $args['enableSearch'] || $args['enableSort'] ) : ?>
			<div class="clanbite-entity-list__toolbar">
				<?php if ( $args['enableSearch'] ) : ?>
					<?php $search_label = '' !== $args['searchLabel'] ? $args['searchLabel'] : __( 'Search by name', 'clanbite' ); ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $uid . '-search' ); ?>"><?php echo esc_html( $search_label ); ?></label>
					<input type="search" id="<?php echo esc_attr( $uid . '-search' ); ?>" class="clanbite-entity-list__search" placeholder="<?php echo esc_attr( $search_label ); ?>" maxlength="60" autocomplete="off" data-wp-on--input="actions.search">
				<?php endif; ?>
				<?php if ( $args['enableSort'] ) : ?>
					<label class="screen-reader-text" for="<?php echo esc_attr( $uid . '-sort' ); ?>"><?php esc_html_e( 'Sort by', 'clanbite' ); ?></label>
					<select id="<?php echo esc_attr( $uid . '-sort' ); ?>" class="clanbite-entity-list__sort" data-wp-on--change="actions.sort">
						<?php foreach ( array_diff_key( clanbite_list_order_choices( $source ), array( 'random' => 1 ) ) as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $args['orderBy'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="clanbite-entity-list__region" <?php echo $interactive ? 'data-wp-on--click="actions.itemAction"' : ''; ?>>
			<ul class="clanbite-entity-list__items" role="list">
				<?php echo $items; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitised by clanbite_list_items_html(). ?>
				<?php if ( 'stack' === $args['layout'] && $more > 0 ) : ?>
					<li class="clanbite-entity-list__more">
						<?php if ( '' !== $args['viewAllUrl'] ) : ?>
							<a href="<?php echo esc_url( $args['viewAllUrl'] ); ?>">+<?php echo esc_html( clanbite_format_number( $more ) ); ?></a>
						<?php else : ?>
							<span>+<?php echo esc_html( clanbite_format_number( $more ) ); ?></span>
						<?php endif; ?>
					</li>
				<?php endif; ?>
			</ul>
		</div>

		<?php
		$list_empty_attrs = array();
		if ( $interactive ) {
			$list_empty_attrs['data-wp-bind--hidden'] = '!context.isEmpty';
		}
		if ( '' !== $items ) {
			$list_empty_attrs['hidden'] = true;
		}
		echo wp_kses(
			clanbite_render_empty_state(
				(string) $empty_text,
				array(
					'context' => 'list',
					'class'   => 'clanbite-entity-list__empty',
					'attrs'   => $list_empty_attrs,
				)
			),
			array(
				'p' => array(
					'class'                => true,
					'hidden'               => true,
					'data-wp-bind--hidden' => true,
				),
			)
		);
		?>

		<?php if ( $interactive ) : ?>
			<p class="clanbite-entity-list__error" role="alert" data-wp-bind--hidden="!context.error" data-wp-text="context.error" hidden></p>
			<p class="screen-reader-text" role="status" data-wp-text="context.announcement"></p>
		<?php endif; ?>

		<?php if ( 'none' !== $args['pagination'] && ( $interactive || $context['preview'] ) ) : ?>
			<div class="clanbite-entity-list__pagination" <?php echo 'infinite' === $args['pagination'] && $interactive ? 'data-wp-init="callbacks.observe"' : ''; ?>>
				<button type="button" class="wp-element-button clanbite-button clanbite-button--ghost clanbite-entity-list__load-more" data-wp-on--click="actions.loadMore" data-wp-bind--hidden="!context.hasMore" data-wp-bind--disabled="context.isLoading"<?php echo $wp_context['hasMore'] ? '' : ' hidden'; ?>><?php esc_html_e( 'Load more', 'clanbite' ); ?></button>
			</div>
		<?php endif; ?>

		<?php if ( '' !== $args['viewAllUrl'] && '' !== $args['viewAllText'] ) : ?>
			<p class="clanbite-entity-list__view-all"><a href="<?php echo esc_url( $args['viewAllUrl'] ); ?>"><?php echo esc_html( $args['viewAllText'] ); ?></a></p>
		<?php endif; ?>
	</div>
	<?php

	return (string) ob_get_clean();
}
