# Clanbite

Clanbite is a community management plugin for clubs, teams and leagues: sports clubs, school societies, esports teams, gaming clans and any group with teams, fixtures and meetings.

**Building an add-on?** Start with [DEVELOPERS.md](DEVELOPERS.md): what you want to do, the one function that does it, and a small working example add-on in `docs/example-addon/`.

## Fitting the theme (block themes)

Clanbite looks like part of the active block theme without any setting. `Theme_Fit` reads the theme's resolved global styles (`wp_get_global_styles()`: `theme.json`, the chosen style variation, the owner's Site Editor changes) and prints one `:root` rule after the `clanbite-tokens` stylesheet:

| Token | Comes from |
|---|---|
| `--clanbite-surface`, `--clanbite-on-surface` | the theme's page background and text colour |
| `--clanbite-accent`, `--clanbite-on-accent` | the theme's button background and button text colour (the Button block's, else the button element's) |
| `--clanbite-button-radius` | the shape of the theme's Button block (else its button element), exactly: a pill theme gets pill buttons |
| `--clanbite-button-font-family`, `-font-size`, `-font-weight`, `-letter-spacing`, `-text-transform` | how the theme sets its Button block in type (each falls back to the button element on its own) |
| `--clanbite-radius`, `-small`, `-medium`, `-large` | the same rounding, softened and capped at 12px, for fields and cards (a pill theme does not get pill cards) |

Fonts and buttons need nothing: Clanbite sets no font of its own, and its buttons are WordPress's `wp-element-button`, which the theme styles. Use the tokens, never fixed colours or radii, in a block's CSS (`var(--clanbite-radius-large, 12px)`). A theme that says nothing about its button shape (Twenty Twenty-Five, for one) gets WordPress's own Button block default, a pill; change that with `clanbite_theme_fit_default_button_radius`. Only plain colours and lengths are accepted from a theme; anything else (a gradient, a variable) is ignored. Adjust with the `clanbite_theme_fit_tokens` filter, switch off with `clanbite_theme_fit_enabled`, or set your own `:root { --clanbite-accent: … }`, which wins. Classic themes keep the static fallbacks.

## Components registry (shared UI that extensions and third parties use)

A component is a piece of UI or behaviour that more than one extension shows (an avatar, reaction chips, the @mention picker). It has one provider; everything else asks the registry instead of calling the provider's functions or building a copy.

```php
// Provider: register on the action.
add_action( 'clanbite_register_components', function () {
	clanbite_register_component( 'reaction-summary', array(
		'label'    => __( 'Reaction chips', 'my-plugin' ),
		'provider' => 'my_extension',
		'version'  => '1.0.0',
		'requires' => array( 'reactions' ),
		'render'   => fn( array $args ): string => my_render_chips( $args ),
		'enqueue'  => fn() => wp_enqueue_style( 'my-chips' ),
	) );
} );

// Consumer: no function_exists() on someone else's code.
if ( clanbite_has_component( 'reaction-summary' ) ) {
	clanbite_enqueue_component( 'reaction-summary' );
	echo clanbite_render_component( 'reaction-summary', array( 'surface' => 'forums', /* … */ ) );
}
```

- **API:** `clanbite_register_component()`, `clanbite_get_component()`, `clanbite_get_components()`, `clanbite_has_component()` (false when the component or anything in its `requires` is missing), `clanbite_render_component()` (an empty string when unavailable), `clanbite_enqueue_component()` (also enqueues what it requires).
- **Built in:** `avatar` (`mode`: `static` or `interactive`), `toasts` and `popups` (`clanbite.popups.announce()` / `allowOpen()`: the one implementation of the `clanbite.popup.toggled` action and `clanbite.popup.shouldOpen` filter, used by the user menu, the notification bell and the challenge dialog). Popovers shown by an Interactivity `hidden` binding join in by carrying `data-clanbite-popup="name"`: the client watches their `hidden` attribute and announces every open and close (the feed and the forums name theirs `reaction-picker`, `reaction-tooltip`, `post-menu`, `share-menu`, `composer-menu` and `forum-post-menu`; the event's `root` is that element). While open, a marked popup is lifted into the browser's top layer (Popover API) at the spot its own CSS gave it, so nothing can cover or clip it; add `data-clanbite-float="off"` to keep one in the flow. Open paths call `allowOpen()` first, so a `clanbite.popup.shouldOpen` filter can keep any of them closed. Social Kit adds `reactions`, `reaction-summary`, `reaction-picker` and `mentions`.
- **Replacing one:** register the same slug with `'replace' => true` (or filter `clanbite_components`) and every consumer uses yours.
- **Hooks:** action `clanbite_register_components`; filters `clanbite_components`, `clanbite_component_available`, `clanbite_component_args` (and `clanbite_component_args_{slug}`), `clanbite_component_html`. Pass `surface` in the arguments so the component adds `is-{surface}` for per-surface styling.
- **Browser:** `window.clanbite.components` (`register()`, `get()`, `has()`) is the same registry for scripts (`clanbite.components.get( 'reactions' )?.toggle( … )`); handle `clanbite-components`.
- **Support:** Tools → Site Health → Info lists every component with its provider, version and any missing requirement.

## Reports and moderation (shared by every extension)

Members can report content from any extension, and moderators work from one queue: **Clanbite → Reports** in the admin, or the **Reports queue** block on any page for moderators who do not use wp-admin (notifications link to that page once the site has one). Both draw the same view (`Reports\Queue_View`), which asks `Reports\Service` who may see and handle what.

**Who handles reports.** Site managers handle all of them. A group's managers and a team's captains handle only reports from their own group or team, and only when the site owner has switched that on (General → Moderation, off by default). Mark a target `'community' => true` when its handlers are the community's own managers, and core applies the setting to its `can_handle`, `scope` and `notify` for you. Whatever the setting, nobody sees or handles a report about their own content (the report records the content's author), and a group or team never handles a report about itself: register those targets without `community`. Moderated by people the site owner appoints elsewhere (forum moderators)? Leave `community` off.

**Keeping a report private.** For community targets, with the setting on and the content in a group or team, the reporter's form offers "send this to the site's moderators only". Such a report (`escalated`) is invisible to the group's or team's managers: no queue entry, no notice, no handling. `clanbite_report_content( $user, $type, $id, $reason, true )` does the same from code, and `Service::can_escalate()` says when it applies.

```php
add_action( 'clanbite_register_report_targets', static function () {
	clanbite_register_report_target( 'my_thing', array(
		'label'      => __( 'My thing', 'my-plugin' ),
		// Describe the content; return a WP_Error when it does not exist or may not be reported.
		'resolve'    => static fn( int $id ) => array(
			'author_id'  => 12,          // 0 when there is no author.
			'title'      => 'A title',
			'excerpt'    => 'A short excerpt',
			'url'        => 'https://example.test/thing/' . $id,
			'context_id' => 3,           // The forum, group or team it belongs to.
		),
		// Who handles a report about it, and which parts of the site they moderate (`true` = every report of this type).
		'can_handle' => static fn( int $viewer, object $report ): bool => my_user_moderates( $viewer, (int) $report->context_id ),
		'scope'      => static fn( int $viewer ) => my_moderated_ids( $viewer ),
		'actions'    => array(
			'remove' => array(
				'label'    => __( 'Remove it', 'my-plugin' ),
				'callback' => static function ( object $report, int $moderator_id ) { /* … */ return true; },
			),
		),
	) );
} );

echo clanbite_render_report_button( 'my_thing', $id, array( 'context' => 'my-area' ) );
```

The `clanbite/report-button` block does the same on team and player pages (and, through the `clanbite_report_button_target` filter, any other page). Filters: `clanbite_report_can_submit`, `clanbite_report_button_visible`, `clanbite_report_actions`, `clanbite_reports_manages_all`, `clanbite_reports_rate_limit`. Actions: `clanbite_report_created`, `clanbite_report_handled`; in the browser `clanbite.reports.created`. Reports that Clanbite Forums collected before reports moved into core are copied once, with their original numbers, by maintenance step 9.

## The “⋯” action menu (shared by every extension)

```php
echo clanbite_render_action_menu(
	array(
		array( 'id' => 'edit', 'label' => __( 'Edit', 'my-plugin' ) ),
		array( 'id' => 'delete', 'label' => __( 'Delete', 'my-plugin' ), 'variant' => 'danger' ),
	),
	array( 'context' => 'my_post', 'object_type' => 'my_post', 'object_id' => $post_id )
);
```

```js
wp.hooks.addAction( 'clanbite.menu.picked', 'my-plugin', ( id, { objectType, objectId } ) => {
	if ( objectType === 'my_post' && id === 'edit' ) { /* … */ }
} );
```

Core supplies the trigger, ARIA, keyboard handling, outside-click and the popup layer, so nothing else needs a dropdown of its own. Entries a template renders later (Interactivity `data-wp-each`) use the same `data-clanbite-menu*` attributes; see `AGENTS.md`. Filters: `clanbite_action_menu_items` and `clanbite_action_menu_items_{context}`, `clanbite_action_menu_html`; in the browser `clanbite.menu.items` and `clanbite.menus.render()`. To report from an entry, call `window.clanbite.reports.open( 'my_type', id )`.

## Settings screens (players, teams, groups and your own)

> Checkboxes inside a section are drawn as switches (a look only; the input is still a checkbox). To keep a plain checkbox, add `data-clanbite-checkbox` to the input, or give the whole section `'class' => 'has-plain-checkboxes'` (good for long pick-many lists).

Every front-end settings page is the same component: a list of sections on the left, the open section on the right. A *screen* is registered once; *sections* are added by core and by any extension, in the same way.

```php
// A screen for something of your own (teams and groups are registered by Clanbite).
add_action( 'clanbite_register_settings_screens', static function () {
	clanbite_register_settings_screen( 'my_thing', array(
		'label'      => __( 'Thing settings', 'my-plugin' ),
		'can_access' => static fn( int $id, int $user_id ): bool => my_user_owns_thing( $user_id, $id ),
		'url'        => static fn( int $id ): string => my_thing_settings_url( $id ),
	) );
} );

// A section on any screen, including ones you did not write.
add_action( 'clanbite_register_settings_sections', static function () {
	clanbite_register_settings_section( 'team', 'my_section', array(
		'title'       => __( 'Streaming', 'my-plugin' ),
		'description' => __( 'Where your team streams', 'my-plugin' ),
		'priority'    => 50,
		// Fields only: Clanbite supplies the form, the nonce, the Save button and the notices.
		'render'      => static function ( int $team_id ) {
			echo '<p><label for="url">' . esc_html__( 'Channel', 'my-plugin' ) . '</label><input id="url" name="stream_url" value="' . esc_attr( (string) get_post_meta( $team_id, 'stream_url', true ) ) . '" /></p>';
		},
		'save'        => static function ( int $team_id, array $data ) {
			update_post_meta( $team_id, 'stream_url', esc_url_raw( (string) ( $data['stream_url'] ?? '' ) ) );
			return true; // Or array( 'message' => '…', 'reload' => true ), or a WP_Error.
		},
	) );
} );
```

Each section has its own address (`…/manage/?section=my_section`) and its own Save, sent over `POST clanbite/v1/settings/{screen}/{object_id}/{section}`; a section with no `save` is a plain panel for live actions. Hide a section from some people with `can`, group sections under headings with `groups` / `group`. Filters: `clanbite_settings_sections` and `clanbite_settings_sections_{screen}`, `clanbite_settings_can_save`. Actions: `clanbite_settings_section_saved`, `clanbite_settings_before_section`, `clanbite_settings_after_section`; in the browser the filter `clanbite.settings.data` and the action `clanbite.settings.saved`. Sections added with the older `clanbite_team_manage_form_sections` filter still appear.

## Avatar and cover images for teams, groups and your own entities

Teams and groups use the same avatar and cover editor as players: pick a picture, drag the focal point and zoom in. To give your own post-based entity the same editor:

```php
add_filter( 'clanbite_entity_media_types', static function ( $types ) {
	$types['clan'] = array(
		'post_type'  => 'my_clan',
		'avatar_key' => 'my_clan_avatar_id', // Post meta holding the attachment ID.
		'cover_key'  => 'my_clan_cover_id',
		'subdir'     => 'my-plugin/clans/%d',
		'label'      => __( 'clan', 'my-plugin' ),
	);
	return $types;
} );

// In a settings section (with `uploads` => true):
clanbite_render_entity_media_editor( 'clan', $clan_id );
// When the section is saved (after your own permission check):
clanbite_save_entity_media( 'clan', $clan_id, $nonce_action, $nonce_key );
// Draw the cover as an <img> with this style so position and zoom apply:
$style = clanbite_get_entity_cover_style( 'clan', $clan_id );
```

Team pages also get a **Players** tab (Teams setting, filter `clanbite_team_players_tab_enabled`), and with Social Kit a **Media** tab for teams and groups.

## Rewards: let Points and Awards reward your extension

Register an event once and it is available to **Clanbite Points** (as an earning action the site owner can price) and to **Clanbite Awards** (as a quest trigger), without your plugin depending on either. Repeats are dropped for you.

```php
add_action( 'clanbite_register_reward_events', function () {
	clanbite_register_reward_event( 'my_plugin_boss_killed', array(
		'label'   => __( 'Defeat a boss', 'my-plugin' ),
		'group'   => __( 'My plugin', 'my-plugin' ),
		'hook'    => 'my_plugin_boss_killed', // An action you already fire…
		'args'    => 2,                       // …with two arguments…
		'subject' => 1,                       // …the first of which is the user ID.
		'ref'     => static fn( $user_id, array $args ): string => 'boss:' . $args[1], // Rewarded once per boss and person.
	) );

	// Something a clan (not a person) earns. Points pays players only; Awards counts it for clans.
	clanbite_register_reward_event( 'my_plugin_clan_won', array(
		'label'   => __( 'Win a war', 'my-plugin' ),
		'scope'   => 'clan',
		'hook'    => 'my_plugin_war_won',
		'subject' => 1,
	) );
} );

// An event with no hook: announce it yourself. The same `ref` is rewarded only once per subject.
clanbite_reward_event( 'my_plugin_boss_killed', $user_id, array( 'ref' => 'boss:dragon' ) );
```

Options: `once` (once per subject ever), `ref` (what makes two events different), `condition` (ignore some firings), `resolve` (several subjects, or a computed amount, per firing), `amount`, `requires` and `available` (hide the event unless something exists). To add a new kind of recipient for awards, register a *scope*:

```php
add_action( 'clanbite_awards_register_scopes', function () {
	clanbite_awards_register_scope( 'clan', array(
		'label'     => __( 'Clans', 'my-plugin' ),
		'singular'  => __( 'clan', 'my-plugin' ),
		'name'      => static fn( int $id ): string => get_the_title( $id ),
		'url'       => static fn( int $id ): string => (string) get_permalink( $id ),
		'exists'    => static fn( int $id ): bool => 'my_clan' === get_post_type( $id ),
		'search'    => static fn( string $term ): array => my_find_clans( $term ), // Each: array( 'id' => int, 'name' => string ).
		'can_see'   => static fn( int $id, int $viewer ): bool => true,
		'is_member' => static fn( int $id, int $viewer ): bool => my_is_in_clan( $viewer, $id ), // Who sees the clan's quest progress.
		'resolve'   => static fn( $block ): int => is_singular( 'my_clan' ) ? (int) get_queried_object_id() : 0,
		'post_type' => 'my_clan', // Its awards go when a clan is deleted.
	) );
} );
```

Clans then appear in the awards and quests admin, in the give-an-award screen and in the awards blocks. Core registers these events itself: creating, joining and playing for a team, winning a match, confirming a result, RSVPs, completing a profile and sending a challenge. (The Steam extension has its own points actions and award triggers for linking, achievements and playtime.) Social Kit adds groups, group posts and "a member joins a group" (a group event, for quests such as "reach 50 members").

## Invite links

Managers of a team or group make a link (valid for 30 minutes up to never, usable once, a set number of times or without limit) from **Settings → Invite links**. Whoever opens `/invite/{code}/` sees what they are invited to and joins with one click; Clanbite records who invited whom.

```php
// Make something else joinable by link.
add_action( 'clanbite_register_invite_targets', static function () {
	clanbite_register_invite_target( 'clan', array(
		'label'      => __( 'clan', 'my-plugin' ),
		'describe'   => static fn( int $id ) => array( 'name' => get_the_title( $id ), 'url' => get_permalink( $id ), 'members' => my_member_count( $id ) ), // Or a WP_Error.
		'can_create' => static fn( int $id, int $user ): bool => my_user_manages( $id, $user ),
		'is_member'  => static fn( int $id, int $user ): bool => my_is_member( $id, $user ),
		'can_join'   => static fn( int $id, int $user ) => my_is_banned( $id, $user ) ? new WP_Error( 'banned', 'You cannot join.' ) : true,
		'join'       => static fn( int $id, int $user, object $link ) => my_add_member( $id, $user ) ? true : new WP_Error( 'failed', 'Could not join.' ),
	) );
} );

// React to someone joining through a link (Points and Awards already do).
add_action( 'clanbite_invite_accepted', static function ( $link_id, $invitee_id, $inviter_id, $type, $object_id ) {
	// Once per person and team or group.
}, 10, 5 );

$inviter = clanbite_get_inviter( $user_id, 'team', $team_id ); // 0 when they were not invited by a link.
$count   = clanbite_count_invited_members( $inviter_id );
```

Filters: `clanbite_invite_expiry_choices`, `clanbite_invite_use_choices`, `clanbite_invite_max_active_links`, `clanbite_invite_redeem_rate_limit`, `clanbite_invite_view_rate_limit`. Actions: `clanbite_invite_link_created`, `clanbite_invite_link_revoked`, `clanbite_invite_accepted`. REST: `GET/POST clanbite/v1/invite-links`, `POST clanbite/v1/invite-links/{id}/revoke`, `POST clanbite/v1/invites/{code}/accept`. Clanbite Points can pay the inviter (the action *Someone joined through your invite link*) and Clanbite Awards can count it for quests such as "invite 10 people".

## Player profile tabs

`clanbite_register_player_subpage( 'media', array( 'label' => 'Media', 'capability' => 'exist', 'public' => true, 'player_choice' => true, 'default_blocks' => '<!-- wp:my-plugin/media /-->' ) )` gives you a tab with its own editable page and a per-player visibility choice. Add `can_view` for your own rules, and register the tab only when your admin setting is on.

## Who’s online on avatars

Avatars from `clanbite_render_avatar()` mark players who are online, following each player’s privacy choice. Pass `'show_online' => false` to leave it out. For live avatars (`clanbite_render_avatar_for_interactivity()` with `badge_path`), run your author data through `clanbite_players_add_online_to_author()`. Style it with `--clanbite-avatar-online`, and adjust it with `clanbite_players_online_indicator_style`, `clanbite_players_online_window` and `clanbite_players_is_online_to`.

## Block titles

Section blocks have an optional **Title** setting, printed above the block only when it has something to show. To offer it on your own server-rendered block, add `"supports": { "clanbiteTitle": true }` to `block.json` (or add the name on `clanbite_titled_blocks`), and return nothing when there is nothing to show. `clanbite_block_output_has_content` and `clanbite_block_title_html` adjust the result.

## Image uploads

Wrap an image upload in `clanbite_with_display_copy( 'field', fn() => media_handle_upload( 'field', 0 ) )`, call `clanbite_enqueue_image_upload()` where the form is shown, and in the browser `await window.clanbite.images.append( formData, 'field', file )` (or add `data-clanbite-image-upload` to a plain form). Large pictures then keep their original and get a correctly sized copy, even on servers that cannot resize them. Raise `clanbite_image_server_max_pixels` on a server with plenty of memory.

## Names for players, teams and groups

Site owners can call players, teams and groups something else (Players, Teams and Groups settings). Clanbite replaces the English words in the translated wording of its plugins as it loads; placeholders, markup, addresses and identifiers are never changed, and admin screens keep the standard words. Extensions can join in or adjust it:

- `clanbite_name_text_domains`: add your plugin's text domain.
- `clanbite_name_protected_patterns`: phrases never to rename.
- `clanbite_custom_names`, `clanbite_names_apply`, `clanbite_name_article`: the names, where they apply, and the article before them.
- `clanbite_get_noun( 'player', true, true )`: the plural, capitalised, for wording you build yourself.
- `clanbite_apply_names( $text )`: for text that is not translated.

Sentences translated into other languages keep the translator's words.

## Player, team and group lists

One list engine (`inc/lists/`) draws every list of players, teams or groups: list, grid, cards or avatar stack, with live search, sorting, "load more" or infinite scroll (Interactivity API). The blocks are **Players list**, **Teams list** and **Groups list** (the last appears once an add-on provides groups).

A **source** says who is in a list and who may see it. Registering one is all an add-on has to do: it appears in the block's "Show" menu and, with a `variation`, as its own block in the inserter. Give the variation your plugin's block category slug as `category` so it is listed with your other blocks (stats take the same key).

```php
add_action( 'clanbite_register_list_sources', function (): void {
	clanbite_register_list_source( 'my-supporters', array(
		'type'      => 'player',                 // player, team or group.
		'label'     => __( 'Supporters', 'my-plugin' ),
		'subject'   => 'player',                 // none, player, viewer, team or group.
		'can_view'  => fn( int $owner, int $viewer ): bool => my_can_view( $owner, $viewer ),
		'ids'       => fn( array $context ): array => my_supporter_ids( $context['subject_id'] ),
		'meta'      => fn( int $id, array $context ): string => 'Supporter',
		'variation' => array( 'title' => __( 'Supporters', 'my-plugin' ), 'attributes' => array( 'source' => 'my-supporters', 'layout' => 'list' ) ),
	) );
} );
```

`can_view` runs on every request, including search and "load more". The browser can only ask for lists the server signed (`GET clanbite/v1/lists`). For very large lists use `query` instead of `ids`; `controls` adds editor settings and `actions` adds buttons that call your REST routes. See the PHPDoc of `clanbite_register_list_source()`. In templates: `echo clanbite_render_list( 'player', array( 'source' => 'friends', 'layout' => 'cards' ) );`.

Built-in sources: `players`, `player`, `team-roster`, `birthdays`, `team-birthdays`, `teams`, `player-teams`. Clanbite Social Kit adds friends, mutual friends, friend requests, suggestions, group members and groups; Clanbite Points adds a leaderboard.

## Player birthdays and privacy

Players choose who sees their birthday (everyone, members, friends, only me) and whether others see the year and age. Show birthdays only through `clanbite_players_get_birthday_data()`, which applies those choices; `clanbite_players_get_display_birthday()` returns the stored value and does not. The core users REST route is redacted to match. The **Player birthday** block shows the date, age, both or a countdown, in the site's date format or one chosen in the block.

Single-value player blocks take before and after text (`clanbite_block_affix_html()`). Other new blocks: **Player member since** and **Match countdown**.

## Community numbers

The **Community number** block (`clanbite/stat`) shows one figure, with before and after text, standard or custom wording, a tile or text style, short form (12.4K), an icon, a link and an optional count-up. Each figure is also its own block in the inserter. Core provides total and new players, total teams, a player's team count, and a team's matches played and win rate. Add-ons add forum, group, friend and points figures.

Register your own with `clanbite_register_stat()` on `clanbite_register_stats` (`label`, `value`, and optionally `subject`, `can_view`, `noun`, `controls`, `variation`). Count only what the viewer may see, and return `null`, not 0, when there is no figure. In code: `clanbite_get_stat_value()`, `clanbite_format_stat()`. Filter: `clanbite_stat_value`.

## Named locks

`clanbite_lock_acquire( $name, $wait = 0 )` and `clanbite_lock_release( $name )` let one request at a time do something, on MySQL, MariaDB and SQLite. Release in a `finally` block.

## Live scoring, match timeline and server reports

Events (start, score, kill, objective, penalty, rounds, pause, note, full time) feed the **Match timeline** block and the live score. The **Live scorer** block lets referees and administrators on neither team score from a phone; their scoring updates the match, and Full time records the result. With **Team admins may use the live scorer** on, team admins can score too, shown as unofficial and changing nothing.

### Webhook for game servers and bots

Off until **Clanbite → Settings → Matches → Accept reports from game servers and bots** is ticked. Add each server under **Matches → Reporting servers**; it gets an address and a secret shown once.

```
POST https://example.com/wp-json/clanbite/v1/match-reports/{source}
Content-Type: application/json
X-Clanbite-Timestamp: 1750000000
X-Clanbite-Signature: sha256=<hex HMAC-SHA256 of "{timestamp}.{source}.{body}" with the secret>

{ "match": 123, "events": [
  { "id": "r1", "type": "match_start" },
  { "id": "r2", "type": "score", "team": "home", "points": 1, "player": "nightowl", "period": 1 },
  { "id": "r3", "type": "match_end", "home": 13, "away": 7 }
] }
```

A token source sends `Authorization: Bearer <secret>` (or `X-Clanbite-Token`) instead of the two signature headers.

| Field | Meaning |
|---|---|
| `id` | Required. Your own unique ID for the event (letters, digits, `._:-`, up to 90). A repeat is ignored, so retrying is safe. |
| `match` | Match ID. Or `home_team` and `away_team` (IDs or slugs) when exactly one open match fits. |
| `type` | `match_start`, `score`, `score_set`, `kill`, `objective`, `penalty`, `period_start`, `period_end`, `pause`, `resume`, `note`, `match_end`. |
| `team` | `home`, `away`, a team ID or slug. Required for `score`, `kill`, `objective`, `penalty`. |
| `player` | User ID or profile slug of someone on that team’s roster; otherwise left off. |
| `points` | For `score` (default 1, -1000 to 1000). |
| `home`, `away` | Whole score: required for `score_set`, optional for `match_end`. |
| `period`, `clock` | Round number; seconds. |

Up to 50 events and 64 KB per request, 120 requests a minute. The reply lists `accepted`, `ignored` (index and reason) and `warnings`.

Security: HTTPS only (except local sites); signed requests expire after five minutes; only known fields are read, numbers are bounded and **no text from a server is stored**; an event must tie to an open match on the site (from one hour before to twelve after its start, or marked live), a team in it and a roster player. A source reports only on matches chosen for it in the match editor, unless set to any. **Trusted** sources (never a team’s own) update the match and settle its result, including a disputed one; others are private logs seen by referees, and fill in their own team’s result report.

### Supporting a particular game

```php
add_filter( 'clanbite_match_report_adapters', function ( $adapters ) {
	$adapters['my-game'] = array(
		'label'     => 'My Game server plugin',
		// Receives the decoded request; returns events in the format above. Everything is checked as usual.
		'normalise' => fn( array $payload, array $source ) => array( array( 'id' => $payload['seq'], 'match' => $payload['tag'], 'type' => 'score', 'team' => $payload['winner'] ) ),
	);
	return $adapters;
} );
```

Also: filters `clanbite_match_event_types`, `clanbite_match_event_resolve_team`, `clanbite_match_event_resolve_player` (map game account IDs), `clanbite_match_report_may_report`, `clanbite_match_scorer_authority`; actions `clanbite_match_event_recorded` / `_removed`; PHP `clanbite_matches_add_event()` and `clanbite_matches_get_events()`; REST `GET|POST clanbite/v1/matches/{id}/events`.

## Team feeds

Each team has a **Feed** tab (`/teams/{team}/activity/`, block **Team feed**): matches being played, what is coming up, and the latest events and results. Turn it off under **Matches → Team profile: Feed tab**.

The tab, like Matches and Events, is in the team menu in every teams mode. WordPress's own `/teams/{team}/feed/` (an RSS feed of the team's comments) redirects to it; filter `clanbite_team_feed_redirect_rss_address` to keep the RSS address.

### Team record

A team's wins, losses and draws (`clanbite_team_wins`, `_losses`, `_draws`) follow its published matches through `Extensions\Matches\Team_Records` (`inc/extensions/matches/class-team-records.php`). Each followed match remembers what it added, as the match meta `clanbite_match_record_counted` (a JSON map of team ID to `win`, `loss` or `draw`; `{}` means followed and counting nothing now), so every change is a difference: announcing a result twice adds nothing, a corrected score moves one count, and a match that is reopened, unpublished, trashed or deleted takes its count back (`sync()`, run from `Matches::run_result_checks()` and `transition_post_status`; `on_removed()` on delete). Increments are atomic SQL on the meta row and a column never goes below 0. An opponent from another site has no record here. Numbers entered by hand stay and are adjusted from there; matches finished before records were followed are left alone until a manager presses **Recalculate from matches** (`POST clanbite/v1/teams/{id}/recalculate-record`, `Team_Records::recalculate()`, which replaces the team's numbers from its finished matches, a hundred at a time by ID). Return false from `clanbite_match_updates_team_record` to keep the record yourself; `clanbite_team_record_updated( $team_id, $outcome, $match_id )` fires after each addition. Tests: `php tests/php/team-records.php`.

### Getting started checklist

`Admin\Getting_Started` shows a dismissible (per user) checklist on the Dashboard and the Clanbite screens until the first team and match exist. Steps come from `Getting_Started::steps()` and the filter `clanbite_getting_started_steps` (`id`, `label`, `hint`, `url`, `done`): an add-on adds its own first step there rather than printing a second notice.


## Match results and disputes

Off until **Clanbite → Settings → Matches → Both teams confirm results** is ticked; for matches between two teams on the site. Each team’s admins or editors report from the match page (**Match result** block, in the single match template) and cannot see the other score until both are in. Matching scores confirm the match; different scores, or no reply within the set hours, send it to a referee (the **Match referee** role, or an administrator, on neither team). A decision takes effect after the appeal window; one appeal per team goes to the site owner. The match’s status and scores, and so records, ranks and awards, change only once a result is confirmed or settled, and team managers cannot write them directly.

- State: `clanbite_matches_result_state( $match_id )`. Referees: `clanbite_matches_user_can_referee()`, filter `clanbite_matches_user_can_referee`. Challenge bans: `clanbite_team_challenge_banned_until( $team_id )`.
- REST: `GET clanbite/v1/matches/{id}/result`; `POST …/result/report|evidence|decision|appeal`. `Result_Rest::view()` decides what each viewer may know.
- Actions: `clanbite_match_result_reported`, `_confirmed`, `_disputed`, `_evidence_added`, `_decided`, `_appealed`. Browser: `clanbite.matches.resultReported`, `resultEvidenceAdded`, `resultDecided`, `resultAppealed`; filter `clanbite.matches.resultRequest`.
- History: `{prefix}clanbite_match_result_log`, each entry hashed with the one before (`Result_Log::verify()`), with a `signature` column reserved for matches between two sites.

## Matches, teams, events and onboarding blocks

- **Match results** (recent results, form guide, head-to-head, a player's match history) and **League table** (team profile records or finished matches; sortable). Matches do not record line-ups, so a player's history is that of the teams they are in. Code: `clanbite_matches_get_results()`, `clanbite_matches_get_standings()`.
- **Match countdown**, **Event countdown** and the upcoming events number. Code: `clanbite_events_get_upcoming()`.
- **Profile completion**: the signed-in player's own progress. Add steps with the `clanbite_profile_completion_steps` filter.
- **Players online** (and, with Social Kit, **Online friends**). A signed-in player's last page view is stored at most every five minutes and cleared on sign-out. Players choose who sees it (default: friends, or members on a site without friendships). Code: `clanbite_players_get_online_ids()`.
- **Recruiting teams** and **Team join button**. Self-joining is **off** until *Let players join open teams* is switched on under Teams, and then only for teams that have **saved** "Open join". Route: `POST clanbite/v1/teams/{id}/join`.

**Editor for add-ons:** a server-rendered block can use core's settings-panel editor: `edit: ( props ) => window.clanbite.blockFields.render( name, panels, props )` (see `src/blocks/shared/block-fields.js`). Register such blocks only when `function_exists( 'clanbite_enqueue_block_fields_editor' )`.

## Default avatars and covers

The six default images in Clanbite and Social Kit are original vector artwork, with no third-party images or fonts. Edit the files in `scripts/default-art/`, then run `node scripts/default-art/draw.mjs` (needs Google Chrome; Social Kit must sit next to this plugin). Pass a folder name to draw them there for review first.

## Tests

- PHP: `php tests/php/run.php` boots WordPress (set `WP_LOAD_PATH` if the plugin is not under `wp-content/plugins`) and checks the components registry, relative time and avatar context. It creates and removes its own data: use a development database. Social Kit has the same runner for the shared reactions service and the comment routes.
- JavaScript: `npx wp-scripts test-unit-js tests/js` covers the shared browser scripts (components registry, popups, clipboard; Social Kit: the reactions client).

## Development Principles
- Built for extensibility first.
- Uses modern WordPress APIs and coding standards.
- Keeps extension lifecycle and data access explicit and testable.

## External services

Some Clanbite surfaces load **remote images** for convenience:

- **Gravatar (Automattic):** When a notification includes an actor without a custom Clanbite player avatar, the UI may resolve a portrait via WordPress’s `get_avatar_url()` data source (Gravatar). That request is initiated by the visitor’s browser when the notification row is rendered (typical `<img src="…">` load). No account passwords are sent. Terms: [https://wordpress.com/tos/](https://wordpress.com/tos/) · Privacy: [https://automattic.com/privacy/](https://automattic.com/privacy/).

## Static analysis and compatibility checks

From the plugin root (with Composer dev dependencies installed):

| Command | Purpose |
|--------|---------|
| `composer phpstan` | [PHPStan](https://phpstan.org/) at **level 5** (`phpstan.neon.dist`, `phpstan-bootstrap.php` defines `ABSPATH` for stubs). |
| `composer lint:php` | [PHPCS](https://github.com/squizlabs/PHP_CodeSniffer) with **PHPCompatibilityWP** only (`phpcs.xml.dist`). |

Copy `phpstan.neon.dist` to `phpstan.neon` for local overrides (the latter is gitignored).

**Note:** Full WordPress-Core style sniffs are not part of the default `lint:php` command yet, to avoid large formatting-only churn. You can still run PHPCBF against `WordPress-Core` locally if you want to normalize whitespace.

## WordPress admin (Clanbite menu)

The top-level **Clanbite** menu opens a **React** settings shell (`src/admin/index.js`, built to `assets/dist/clanbite-admin.js`). Every other non-block script and stylesheet lives in `src/assets/` and is built to the same relative path under `assets/dist/`.

- **Tabs:** **General** (core options, `clanbite_general_settings`), **Extensions** (enable/disable; runs uninstallers for removed slugs), then one tab per **root** extension that exposes settings via `Skeleton::get_settings_admin()`.
- **Deep links:** the active tab is stored in the query string as `?page=clanbite&tab=<id>` (e.g. `general`, `extensions`, `ext-clanbite_teams`). Invalid `tab` values fall back to the first tab and the URL is corrected. Save notices stay visible above the tab row when switching tabs.
- **Child extensions** (`parent_slug` set): their settings sections appear **inside the parent extension tab** (grouped with an `<h3>` heading), each group saves its own option row via REST.
- **CPT menus:** Custom post types registered by the plugin should use `'show_in_menu' => 'clanbite'` so list tables appear under this menu (e.g. **Teams** / `clanbite_team`).

Build after changing the admin UI:

```bash
npm run build:admin
```

Uses `webpack.config.cjs` (CopyPlugin removed so only the admin bundle and the scripts and styles from `src/assets/` are emitted into `assets/dist/`; `npm run build:production` runs it together with the block build).

Block sources live under `src/blocks/` (matches, players, teams). The match post sidebar script lives under `src/clanbite-match-editor/src/`. Everything compiles into the plugin root `build/` (plus per-extension `blocks-manifest.php` files). From the plugin root:

```bash
npm ci
npm run build:production   # admin + blocks + manifests + match editor
# or: npm run plugin-zip   # production build then clanbite.zip
```

**REST API** (authenticated; default capability `manage_options`, filterable via `clanbite_admin_rest_manage_capability`):

| Method | Route | Purpose |
|--------|--------|---------|
| `GET` | `/wp-json/clanbite/v1/admin/bootstrap` | Tabs, `optionSchemas`, current `values`, extensions list (`clanbite_admin_rest_bootstrap`). |
| `PUT` | `/wp-json/clanbite/v1/admin/settings/{option_key}` | JSON body: field map; uses each `Abstract_Settings::sanitize()`. |
| `PUT` | `/wp-json/clanbite/v1/admin/extensions` | JSON `{ "installed": ["clanbite_players", ...] }`; uninstalls removed slugs then saves the list. |

To restore a **standalone** PHP submenu for an extension settings class, filter `clanbite_extension_settings_register_submenu` to `true` for that `Abstract_Settings` instance.

**Extending unified admin:** bundled extensions use `Skeleton` + `get_settings_admin()` (or `clanbite_registered_extensions` for community add-ons). Other integration points: **`clanbite_admin_rest_settings_registry`**, **`clanbite_admin_rest_tabs`** (tab `type` `integration` dispatches DOM events `clanbite:admin-integration-mount` / `unmount` on the tab container), **`clanbite_admin_rest_bootstrap`**, and **`window.clanbiteAdmin.bootstrap`** after load. Point/rank icons: filters **`clanbite_points_icon_packs`** / **`clanbite_ranks_icon_packs`** merged into **`clanbite_admin_icon_packs`**. See **`AGENTS.md`** for hook arguments.

#### Admin sub-navigation (every tab)

Any tab of **Clanbite → Settings** (General, Extensions, an extension's own tab, an integration tab) can carry a small sub-menu such as **Settings | Manage members**. The first entry is always the tab's own content; each plugin adds views next to it. Several plugins can register on the same tab.

```php
// On plugins_loaded or init. Tab ids: general, extensions, core-groups, ext-{extension_slug}, or an integration tab id.
clanbite_register_admin_sub_tab(
	'ext-my_extension',
	array(
		'id'         => 'reports',                 // Required. a-z0-9_- ; becomes ?view=reports
		'label'      => __( 'Reports', 'my-addon' ), // Required.
		'slotId'     => 'my-addon-reports',        // Names the container your script mounts into (or pass sectionGroups, below).
		'capability' => 'manage_options',          // Optional (default manage_options).
		'priority'   => 10,                        // Optional. Lower first.
	)
);
```

Core prints an empty container for the active view and fires `clanbite:admin-integration-mount` on it (and `clanbite:admin-integration-unmount` when it goes away) with `event.detail.slotId`. Enqueue your script on the `toplevel_page_clanbite` screen and mount your UI from the event:

```js
document.addEventListener( 'clanbite:admin-integration-mount', ( event ) => {
	if ( event.detail?.slotId === 'my-addon-reports' ) {
		mountReports( event.target ); // wp.element.createRoot( event.target ).render( ... )
	}
} );
```

The mount event can fire **more than once for the same element** (React re-runs the container's effect), and the matching unmount arrives while React is still committing. Mount idempotently (keep one root per element) and unmount on a later tick; see `clanbite-ranks/inc/Extension/ranks-management.js` for a worked example, and `Ranks_Management` for the REST side. The active view is stored in the URL (`admin.php?page=clanbite&tab=ext-my_extension&view=reports`), so it survives refresh and can be linked. `clanbite_register_admin_sub_tab()` wraps the `clanbite_admin_rest_sub_tabs` filter `( $sub_tabs, $tab_id, $tab )`; use the filter directly when you need the tab descriptor. A tab can rename its own first entry with a `settingsLabel` key (via `clanbite_admin_rest_tabs`).

**No script needed for plain settings.** Instead of `slotId`, pass `sectionGroups` and the admin screen renders the fields itself, with a Save button per group: `'sectionGroups' => array( array( 'kind' => 'primary', 'name' => 'Reports', 'slug' => 'reports', 'optionKey' => 'my_addon_reports', 'sections' => $handler->export_rest_schema() ) )`. The option must be registered through `clanbite_admin_rest_settings_registry`. Core uses this for the **Messages** sub-tab on every extension tab.

### Avatar and cover positioning
Player settings → Profile shows a header preview (cover with the shared avatar on it) and two buttons, **Set avatar** and **Set cover image**. Each opens a popup with the image picker, a draggable focal point, a zoom slider (the preview uses the same maths as the server), **Reset position** and **Remove image** (back to the site default); a new upload starts centred. Extend the popup with `wp.hooks`: action `clanbite.playerMedia.dialog` (`{ kind, dialog, extras, getPosition, setPosition }`, add controls into `extras`) and filter `clanbite.playerMedia.maxZoom`; PHP filter `clanbite_player_media_editor_config` changes the editor data and wording. Class: `Extensions\Players\Player_Media`. Values are saved by the normal settings save through hidden fields (`profile_avatar_focal_x/y`, `profile_avatar_zoom`, `profile_avatar_remove`, `profile_cover_position_x/y`, `profile_cover_zoom`, `profile_cover_remove`). **Cover:** the full image is kept; position and zoom are user meta (`clanbite_player_cover_position_x/y`, `clanbite_player_cover_zoom`) applied as `object-position` plus a scale around the focal point (`clanbite_players_get_display_cover_zoom()`). **Avatar:** avatars are drawn in many places from a plain URL, so the chosen square is cut from the original (512 px) and saved as the avatar (`clanbite_player_avatar_id`); the original stays as `clanbite_player_avatar_source_id` with the focal data. Hooks: `clanbite_player_avatar_removed`, `clanbite_player_cover_removed`, filters `clanbite_players_get_display_cover_zoom` and `clanbite_player_settings_success_data`.

### Where members land after signing in
Clanbite → General → **Login → After signing in, send members to**: *the dashboard* (WordPress' default, unchanged), *the home page*, or *a custom page* (a full address or a path such as `/members/`; addresses on other hosts are ignored). Only a plain sign-in from the login page is redirected: when the login request already has a `redirect_to` (a visitor was bounced from a protected page, or opened `/wp-admin/`), that destination is kept. Options live in `clanbite_general_settings` (`login_redirect`, `login_redirect_url`). Developers can vary the destination per user with the filter `clanbite_login_redirect_url` (return an empty string to fall back to the default).

### Skeleton loaders (shared loading placeholders)

One set of loading placeholders for every surface, so a loading avatar, list row or card looks the same in the feed, the forums and your own blocks.

```php
clanbite_enqueue_skeleton();                       // the stylesheet (it also loads the avatar styles)
echo clanbite_render_skeleton( 'avatar', array( 'size' => 'small', 'context' => 'forums' ) );
echo clanbite_render_skeleton( 'text', array( 'lines' => 3 ) );
echo clanbite_render_skeleton( 'card', array( 'media' => true ) );
```

- **Presets:** `avatar`, `line`, `text`, `block`, `circle`, `list-item` (avatar and two lines), `card` (author row, text, optional media).
- **The avatar skeleton matches the real avatar.** It carries the avatar's own size and shape classes (`clanbite-avatar--small`, `clanbite-avatar--shape-hexagon`…), so it is exactly as big and as shaped as the avatar that replaces it (including custom size slugs), and nothing jumps when the content arrives. The shape follows the Players, Teams or Groups avatar setting unless you pass `shape`.
- **Theme it from CSS:** `--clanbite-skeleton-base`, `--clanbite-skeleton-highlight`, `--clanbite-skeleton-radius`, `--clanbite-skeleton-duration` on `:root` (or on one area). The defaults are made from the text colour, so they suit light and dark themes. The highlight moves with a `transform`, and `prefers-reduced-motion` turns the movement off.
- **Add your own:** register a skeleton on `clanbite_register_skeletons` with `clanbite_register_skeleton( $slug, array( 'render' => … ) )` and build it from `clanbite_skeleton_element( 'line' | 'block' | 'circle' | 'avatar', $args )`, so it shares the look and the tokens. `replace => true` swaps a core preset.
- **Filters:** `clanbite_skeleton_args`, `clanbite_skeleton_html`, `clanbite_skeleton_html_{type}`, `clanbite_skeleton_classes`, `clanbite_skeletons`.
- **In the browser** (Interactivity templates, lists that load more): enqueue the `skeleton` component and call `clanbite.skeletons.render( 'avatar', { size: 'small' } )`; it returns the same markup. Extend with `clanbite.skeletons.register( type, build )` and the `clanbite.skeleton.args` / `clanbite.skeleton.html` filters.
- **Content that loads in place (images):** add `clanbite-skeleton-surface` to the box that holds it (you size and round it) and the class `is-loaded` when it has arrived. The surface shows the shared fill and shimmer behind the content and switches both off on `is-loaded`.
- **Accessibility:** a skeleton is decorative (`aria-hidden`). Put `aria-busy="true"` on the region that is loading and remove the skeleton when the content arrives. When the server already sends the real content, show no skeleton at all.

### Toasts (shared popups)

Clanbite ships **one popup system** so a rank-up, a confirmation and an error all look, move and behave the same. Site owners set it once under **Clanbite → Settings → Notifications → Popups**: on/off, position (six corners), default length (3 s to 15 s, a custom number of seconds, or until closed), **pause when hovered** and a **countdown bar** that fills as the popup nears expiry. Popups belong to the **Notifications** extension: with it off, or with **Show popups** switched off (on by default), no popup is shown and the popup options in Ranks and Points are hidden. Check `clanbite_toasts_available()` (filter `clanbite_toasts_available`) to hide your own popup options the same way. Extensions only say what to show.

```js
// 1. Load the library (script AND stylesheet) with one call, on wp_enqueue_scripts or from a block's render.php:
clanbite_enqueue_toasts();
// A script dependency only loads the script: if you list the handle that way,
// also call wp_enqueue_style( 'clanbite-toasts' ), or the popups have no positioning.
wp_enqueue_script( 'my-addon', $url, array( 'clanbite-toasts' ), $ver, true );
// A block can list 'clanbite-toasts' in the "style" array of its block.json instead (core's blocks do).

// 2. Show a toast (works from classic scripts, wp.element apps and Interactivity view modules).
clanbite.toasts.show( {
	id: 'my-addon:saved',           // optional; the same id replaces a toast still on screen
	type: 'success',                // info (default) | success | warning | error
	title: 'Saved',
	message: 'Your changes are live.',   // plain text only; never HTML
	icon: '/wp-content/uploads/x.svg',   // http(s) or root-relative URL
	progress: 70,                   // optional 0-100 bar (not the countdown)
	actions: [ { label: 'View', href: '/players/me/' } ],   // or { label, onClick( event, handle ) }
	source: 'my-addon',             // your slug, for filtering and styling
} );
```

Leave `duration`, `position`, `timer` and `pauseOnHover` unset to follow the site's choices; pass them only when a toast really needs different behaviour (`duration: 0` stays until closed and has no countdown bar). `show()` returns a handle (`{ id, element, dismiss() }`), or `null` when popups are off or a filter suppressed it. `clanbite.toasts.dismiss( id )` closes one toast, `clanbite.toasts.dismiss()` all of them. Toasts are accessible out of the box: a labelled region, `role="status"` (`alert` for errors), a close button, `Escape`, and a pause on keyboard focus.

**Styling from a theme.** The stylesheet has no `!important` and every rule is a single class, so plain theme CSS wins. The quickest way is custom properties in `:root` (or on `.clanbite-toast-stack`): `--clanbite-toast-bg`, `--clanbite-toast-color`, `--clanbite-toast-border`, `--clanbite-toast-radius`, `--clanbite-toast-shadow`, `--clanbite-toast-font-size`, `--clanbite-toast-track` (the countdown bar's track), `--clanbite-toast-action-color`, `--clanbite-toast-close-color`, plus one accent per kind: `--clanbite-toast-info`, `--clanbite-toast-success`, `--clanbite-toast-warning`, `--clanbite-toast-error`. Each falls back to the shared token (`--clanbite-surface`, `--clanbite-on-surface`, `--clanbite-accent`, `--clanbite-success`, `--clanbite-danger`, ...), so a theme that already sets those needs nothing. For anything else, style `.clanbite-toast-item` (and `--success`, `--warning`, `--error`) directly.

**Everything is filterable.** Browser (`wp.hooks`): `clanbite.toasts.settings` (the site defaults for one toast), `clanbite.toasts.payload` (any toast's options), `clanbite.toasts.shouldShow` (suppress), `clanbite.toasts.element` (supply your own markup while keeping the timer, pause and stacking), `clanbite.toasts.container` (where the stacks live, checked on every show), `clanbite.toasts.allowedUrl` (the icon and link URL policy), plus the actions `clanbite.toasts.shown` and `clanbite.toasts.dismissed`. PHP: `clanbite_toast_settings` (validated settings), `clanbite_toast_positions` and `clanbite_toast_durations` (the choices offered in the settings), `clanbite_toast_custom_duration_range` (the shortest and longest custom length, default 1 to 300 seconds), and `clanbite_toast_config` (the final object printed as `window.clanbiteToastConfig`, including the `i18n` strings). Read the validated settings from PHP with `clanbite_get_toast_settings()`. All are documented in `HOOKS.md`. Style with the `--clanbite-toast-*` custom properties or `.clanbite-toast-item`; colours come from the shared tokens, so it fits light and dark themes.

Popup *wording* is registered as a message (see **Messages** below) so it can be customised. Do not build another popup for a new feature: use this one. The notification bell, the player settings screen, the social feed and the Ranks rank-up popup already do.

### Messages (customisable wording)

Every notification title, popup and automatic post that Clanbite and its extensions write is registered as a **message**, so site owners can reword it from the **Messages** sub-tab of the extension that sends it (Teams → Messages, Ranks → Messages, Points → Messages, and so on; messages with no tab of their own are under General → Messages). A third-party extension adds a group with the `clanbite_message_groups` filter and maps it to its extension slug with `clanbite_message_group_extensions`. Each field shows the default as its placeholder and lists the `{placeholders}` it may use; an empty field keeps the default, so defaults stay translatable and keep improving with updates. The rank-up *post* keeps its own templates under Ranks → Social updates.

```php
// Register (on or after init, or add the definition through the clanbite_message_definitions filter).
add_filter( 'clanbite_message_groups', fn( $g ) => $g + array( 'my_addon' => __( 'My add-on', 'my-addon' ) ) );
clanbite_register_message(
	'my_addon_trophy.title',                              // area_name.part
	array(
		'group'        => 'my_addon',
		'label'        => __( 'Trophy won: notification title', 'my-addon' ),
		'description'  => __( 'Sent when a member wins a trophy.', 'my-addon' ),
		'default'      => __( '{user} won {trophy}', 'my-addon' ),
		'placeholders' => array(
			'user'   => __( 'the member', 'my-addon' ),
			'trophy' => __( 'the trophy name', 'my-addon' ),
		),
		// 'multiline' => true,   // textarea instead of a single line
	)
);

// Use it instead of a hard-coded __() string. The result is plain text: escape it where you print it.
$title = clanbite_get_message( 'my_addon_trophy.title', array( 'user' => $name, 'trophy' => $trophy ) );
clanbite_notify( $user_id, 'my_addon_trophy', $title, $args );
```

Use `clanbite_get_message_template( $key )` when the values are only known later (it returns the wording with the `{tokens}` still in place, which is how the Ranks popup hands its wording to JavaScript). A placeholder with no value is left as written, so a typo stays visible. **Filters:** `clanbite_message_groups` (the areas), `clanbite_message_definitions` (add, change or remove any message, including another plugin's default), `clanbite_message_template` (the wording before substitution) and `clanbite_message` (the finished text, for every message; check `$key`). All are documented in `HOOKS.md`. Custom wording is stored text, so a multilingual site should translate it with the `clanbite_message_template` filter rather than rely on `.mo` files. Do not hard-code notification, popup or automatic-post wording in a new feature: register it.

### Add-ons: licensing, installing and updates

**Not part of Clanbite.** WordPress.org does not allow a directory plugin to install or update plugins from another server, so this lives in the separate **Clanbite Add-on Manager**, which people download from clanbite.com. Clanbite must never download, install or update add-ons or the manager, and must not contact the add-on server. It only shows an ordinary link when a site has Clanbite add-ons without the manager (`Compat\Addon_Manager_Notice`). The licence helper functions, hooks and `clanbite/v1/admin/license` routes that were here now come from the manager under the same names: check `function_exists()` before calling them.

### Backward-compatibility promise and add-on compatibility

**The promise.** Within a major version of Clanbite (1.x, 2.x, …) existing add-ons keep working. Core keeps these stable: documented PHP functions and classes (those with PHPDoc, listed in `HOOKS.md` and this README), every documented action and filter and its arguments, REST routes under `clanbite/v1`, registered block names and their attributes, shortcode and template-part names, option keys and extension data formats, and database tables (only ever extended with new columns or tables, never changed or dropped). Something is **deprecated** in a minor release (with a `_deprecated_*` notice and a replacement) and can only be **removed in the next major**. Breaking changes ship only in a major version.

**Add-ons declare what they were built for** in the main plugin file:

```php
 * Requires Clanbite:           ^1.5.0
 * Requires Clanbite Add-ons:   clanbite-points >=1.3 <3, clanbite-forums ^1.2   (optional)
```

`^1.5.0` means "1.5.0 or later, never 2.x"; ranges use space-separated `>=`, `>`, `<=`, `<`, `=`. `Requires Clanbite` is **mandatory**: a release without it is refused by the update server and by the release workflow. Add-ons also keep the standard `Requires PHP` and `Requires at least` headers. The first-party rule for add-ons that depend on each other is the same promise: stay compatible within your own major, and when a depended-on add-on needs a breaking major, first ship a **bridge release** of the dependent add-on that accepts both (`clanbite-points >=1.3 <3`) so sites can update in two safe steps.

**Nothing that can break a site is offered.** The update server compares each release's headers with the versions the site reports (Clanbite, PHP, WordPress and installed add-ons) in both directions, and offers the newest release that fits. New releases roll out gradually, a stale update check cannot install anything because everything is checked again when the customer clicks Update, and core verifies the downloaded package's own headers one more time and refuses to install one that cannot run here. If Clanbite itself later updates past what an installed add-on supports, core switches that add-on off instead of letting it crash the site (see below). If a newer version is held back, the Plugins screen says why ("needs Clanbite ^1.6.0; update Clanbite first").

### Add-on protection when Clanbite itself changes
Clanbite updates arrive from wordpress.org (or an auto-update, or FTP), so nothing outside the site can gate them. Core therefore protects the site itself: any plugin whose main file declares `Requires Clanbite` (and first-party add-ons without the header, which are assumed to be built for Clanbite 1.x) is checked against the Clanbite that is actually installed, together with its `Requires Clanbite Add-ons`, `Requires PHP` and `Requires at least`. A plugin that cannot run is **deactivated silently** (none of its code runs, including its deactivation hooks), the reason is stored, and an admin notice, an explanatory row on the Plugins screen and a Site Health entry say what happened. It is **switched back on automatically** (in the admin or cron) as soon as it is compatible again, for example after you update it.

The check runs right after Clanbite or any plugin is updated or installed (judged against the new version found on disk, before the next request loads old add-ons on the new core), right after a plugin is activated, and on the first request after anything relevant changed (an FTP update, a manual downgrade). Clanbite's own update row also warns **before** you update: "Clanbite 2.0.0 is not compatible with these add-ons, which would be turned off until updated". Opt out with `define( 'CLANBITE_DISABLE_ADDON_GUARD', true )` or the `clanbite_addon_guard_enabled` filter (not recommended). Actions: `clanbite_addon_disabled`, `clanbite_addon_reenabled`; filter `clanbite_legacy_addon_constraint`.

### Public REST, team challenges, and cross-site match sync

**All of this is off until a site administrator turns on Clanbite → Settings → General → Connect with other Clanbite sites** (WordPress.org requires informed consent before a plugin contacts other servers). While off, no request is made to another site, the public endpoints below answer `403 clanbite_connections_off`, and remote logos are not shown. Check `clanbite_site_connections_enabled()` before adding anything that contacts another site (filter `clanbite_site_connections_enabled`; returning true stands for the owner's consent).


These routes are **unauthenticated** (defense in depth: nonces, rate limits, and/or HMAC as documented). They exist so other Clanbite installs and the **Team challenge** block can interoperate.

| Method | Route | Purpose |
|--------|--------|---------|
| `GET` | `/wp-json/clanbite/v1/discovery` | Returns `{ clanbite, name, version }` and, when PHP sodium is available, `match_sync` hints for cross-site match signing. |
| `GET` | `/wp-json/clanbite/v1/site-sync-public-key` | Returns `{ clanbite, algorithm: ed25519, public_key }` (base64) so peer installs can verify signed `sync-peer-match` requests. |
| `GET` | `/wp-json/clanbite/v1/public-team` | Query args `slug` or `url` — public metadata for a published `clanbite_team` (title, permalink, logo, motto, country, short description). |
| `GET` | `/wp-json/clanbite/v1/challenge-remote-team` | Same-site proxy: `team_id`, `url`, `challenge_nonce` — server fetches discovery + `public-team` on the remote host (avoids browser CORS). |
| `POST` | `/wp-json/clanbite/v1/team-challenges` | JSON body: `team_id`, `challenge_nonce`, contact fields, optional `opponent_team_url`, `challenger_team_id`, `challenger_team_name`, `challenger_team_logo_id`, `proposed_scheduled_at`, `message`. Creates `clanbite_team_challenge` and notifies challenged team admins (`team_challenge` + accept/decline handlers). Requires **Matches** + **Teams**. |
| `POST` | `/wp-json/clanbite/v1/team-challenge-media` | `multipart/form-data`: `team_id`, `challenge_nonce`, `file` — optional logo (image, max 2MB) for manual challengers; returns `{ id, url }` attachment reference for `challenger_team_logo_id`. |
| `POST` | `/wp-json/clanbite/v1/sync-peer-match` | Signed JSON body (see below). Creates a **mirror** `clanbite_match` on the **challenger’s** site when the challenged site accepts a remote Clanbite challenge. |

**Cross-site mirror (two-way listings):** Each install generates an **Ed25519** keypair (PHP **sodium** extension required) stored in the `clanbite_match_sync_site_keys` option. When a challenge is accepted, if the snapshot came from another Clanbite site (`source: remote`, with `origin` + `remoteTeamId` from `public-team`), the challenged site POSTs to `{origin}/wp-json/clanbite/v1/sync-peer-match` with `X-Clanbite-Sync: v1:{timestamp}:{base64url_signature}` (detached Ed25519 over `{timestamp}\n{json body}`). The receiving site fetches the sender’s public key from `{source_site}wp-json/clanbite/v1/site-sync-public-key` (HTTPS), verifies the signature, then creates the mirror match. **No shared manual secret** — only Clanbite installs that expose the public-key route and accept verified requests participate. For legacy integrations, the `clanbite_cross_site_sync_key` filter can force the older `timestamp:hmac` header using a shared secret. Without sodium and without that filter, mirror push is skipped (the local match on the challenged site still works).

**Filters / actions:** `clanbite_team_challenge_button_visible`, `clanbite_team_challenge_notify_user_ids`, `clanbite_team_challenge_created`, `clanbite_team_challenge_accepted`, `clanbite_team_challenge_declined`, `clanbite_team_challenge_rest_response`, `clanbite_team_challenge_rate_limit`, `clanbite_team_challenge_upload_max_bytes`, `clanbite_team_challenge_remote_allow_http`, `clanbite_cross_site_sync_key`, `clanbite_cross_site_sync_outbound_payload`, `clanbite_cross_site_sync_incoming_payload`, `clanbite_cross_site_sync_verify_source`, `clanbite_cross_site_sync_push_succeeded`, `clanbite_cross_site_sync_push_failed`, `clanbite_cross_site_sync_push_rejected`, `clanbite_cross_site_sync_incoming_created`. See `AGENTS.md` for the hook table.

## Extension System
Extensions are registered through filter-based discovery and loaded by the extension loader.

### Core Rules
- Every extension has a unique slug and semantic version.
- Extensions may declare dependencies (`requires`) and parent-child relationships (`parent_slug`).
- Extensions with unmet requirements must not be enabled.
- Lifecycle methods are available for installer, updater, runtime boot, and uninstaller flows.
- **Required** first-party slug (`clanbite_players` by default) stays enabled; third-party code may adjust the list via the `clanbite_required_extension_slugs` filter (use sparingly). **Notifications** (`clanbite_notifications`) and **Events** (`clanbite_events`) are official and enabled once by default via one-time loader migrations when missing; either can be disabled from **Extensions** like Teams/Matches.
- **Official** extensions are whitelisted in `Loader::get_official_extensions()` and register on `clanbite_official_registered_extensions` with an exact class-name match. Bundled extensions and separate first-party companion plugins both use that path; see **First-party extensions in separate plugins** below (e.g. Social Kit).
- The admin **Core** badge marks only extensions whose code ships **inside the main Clanbite plugin** (`clanbite_core_bundled_extension_slugs`: `clanbite_players`, `clanbite_notifications`, `clanbite_teams`, `clanbite_matches`, `clanbite_events` by default). An extension can be **Official** without being **Core** (external first-party plugin).
- Community and third-party extensions register on `clanbite_registered_extensions` instead. Adjust the bundled list with `clanbite_core_bundled_extension_slugs` if needed.

### Extension loader bootstrap

`Main::$extensions` is **`null` until `init()`** runs. Theme or plugin code that runs earlier must not call `clanbite()->extensions` without a null check.

`Skeleton::can_install()` reads installed slugs via `Extension_Loader::read_installed_extensions_from_options()` so dependency checks work while the loader singleton is still constructing (avoiding a circular access on `clanbite()->extensions`).

### Extension Data Stores
Extensions should persist extension-specific data through a PHP data store abstraction.

- Contract: `Kernowdev\Clanbite\Extensions\Extension_Data_Store`
- Default implementation: `Kernowdev\Clanbite\Extensions\Data_Store_WP`
- Base extension helper methods:
  - `get_data()`
  - `set_data( array $data )`
  - `delete_data()`

Swap implementations with the `clanbite_extension_data_store` filter for custom storage backends.

### Extension-Owned Block Registration
Each extension should register its own blocks and keep its block list local to that extension class.

Block editor categories (registered on `block_categories_all`):

| Slug | Label | Intended blocks |
|------|--------|-----------------|
| `clanbite` | Clanbite | Cross-cutting / generic (e.g. player settings, team create form) |
| `clanbite-players` | Clanbite Players | Players extension (e.g. avatar, cover) |
| `clanbite-teams` | Clanbite Teams | Teams extension (e.g. team card) |
| `clanbite-matches` | Clanbite Matches | Matches extension (match list / match card) |

Set each block’s `category` in `block.json` to one of these slugs.

First-party extensions compile blocks to **`build/{matches|players|teams}/…`** and register them with **`Skeleton::register_extension_block_types_from_metadata_collection()`** (WordPress 6.8+ `wp_register_block_types_from_metadata_collection()`, with fallbacks for older releases). Manifests are generated at `build/…/blocks-manifest.php` during `npm run build:blocks`.

For ad-hoc or third-party blocks that ship as separate compiled folders, you can still use **`Skeleton::register_extension_blocks( array $block_directories )`** (`register_block_type_from_metadata()` per directory). Filters apply only to that path:

- `clanbite_extension_{slug}_block_directories`
- `clanbite_extension_block_directories`

### Global Styles (`theme.json`) and Clanbite blocks

First-party blocks declare `supports` (spacing, color, typography, border, shadow, and link color where relevant) and `selectors` in each block’s `block.json`, so **Appearance → Editor → Styles** can target the right DOM nodes. Dynamic blocks pass the `WP_Block` instance into `get_block_wrapper_attributes( …, $block )` on the front end so those styles apply there too.

**Buttons.** Every Clanbite action button (core and the Forums, Social Kit, Points and Ranks add-ons) is `wp-element-button clanbite-button clanbite-button--{primary|ghost|danger}`, so your theme styles them all with one rule: `styles.elements.button` (and `styles.blocks.core/button` for the `wp-block-button` link form). Out of the box the plugins adapt to the page: colours come from the shared `clanbite-tokens` handle (surface, text, border, accent, danger, success), derived from your theme presets with readable text computed for contrast, and buttons have a zero-specificity default look that any theme rule overrides. Set any token in `:root` (for example `--clanbite-accent`) to change it everywhere. The `clanbite-buttons` style handle (`src/assets/css/clanbite-buttons.css`) only adds the outline (`--ghost`), `--danger`, `--small` and toggle/disabled/focus states. Retune it with `--clanbite-button-danger`, `--clanbite-button-wash` and `--clanbite-focus-ring`, or override the variant classes. The danger colour follows your palette slug `danger`. Add-on authors list `clanbite-buttons` in the `style` array of their `block.json`; see `DESIGN-SYSTEM.md`.

To set **defaults for every Clanbite block** from your theme, merge the `styles.blocks` entries into your theme’s `theme.json` under the existing `styles` key (add `styles.blocks` if it is missing). If a block name is already present, merge objects by hand or replace with your overrides.

Nested keys under each block’s `color` object (`text`, `background`, `link`) mirror that block’s `selectors.color` map in its `block.json`—core maps them onto the inner DOM nodes those selectors describe. Where `selectors` includes `typography` or `filter.duotone`, the scaffold shows matching `styles.blocks[…].typography` / `filter` entries (see `clanbite/player-cover` for `filter.duotone`). Blocks that declare `selectors.border`, or that support spacing, shadows, and other features in `block.json`, accept the usual keys under `styles.blocks[ blockName ]` as in the [Styles reference](https://developer.wordpress.org/themes/global-settings-and-styles/styles/styles-reference/).

The **copy-paste file** below is valid `theme.json`. It adds a small **`clanbite-scaffold-*`** palette, font-size, and duotone presets under `settings` so every `var:preset|color|…`, `var:preset|font-size|…`, and `var:preset|duotone|…` value resolves. Merge into an existing theme by combining those presets with yours (rename slugs if they collide) and merging `styles.blocks`, or use the file as a new block theme starter and swap tokens for your design.

One-off override example (uses CSS variables instead of `var:preset|…`):

```json
"clanbite/team-name": {
	"color": { "text": "var(--wp--preset--color--contrast)" },
	"typography": { "fontSize": "var(--wp--preset--font-size--x-large)" },
	"spacing": { "margin": { "bottom": "var(--wp--preset--spacing--40)" } }
}
```

**Copy-paste scaffold** (full `theme.json`; trim or merge `settings` / `styles` as needed):

```json
{
	"$schema": "https://schemas.wp.org/trunk/theme.json",
	"version": 2,
	"settings": {
		"appearanceTools": true,
		"color": {
			"palette": [
				{
					"color": "#1e1e1e",
					"name": "Clanbite scaffold text",
					"slug": "clanbite-scaffold-text"
				},
				{
					"color": "#ffffff",
					"name": "Clanbite scaffold background",
					"slug": "clanbite-scaffold-bg"
				},
				{
					"color": "#3858e9",
					"name": "Clanbite scaffold accent (links)",
					"slug": "clanbite-scaffold-accent"
				}
			],
			"duotone": [
				{
					"colors": [
						"#1e1e1e",
						"#ffffff"
					],
					"name": "Clanbite scaffold grayscale",
					"slug": "clanbite-scaffold-grayscale"
				}
			]
		},
		"typography": {
			"fontSizes": [
				{
					"name": "Clanbite scaffold medium",
					"slug": "clanbite-scaffold-m",
					"size": "1rem"
				}
			]
		}
	},
	"styles": {
		"blocks": {
			"clanbite/event-calendar": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/event-create-form": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/event-detail": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/event-list": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/event-rsvp": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/match-card": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/match-list": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/notification-bell": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-avatar": {
				"color": {
					"background": "var:preset|color|clanbite-scaffold-bg"
				}
			},
			"clanbite/player-country": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-cover": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				},
				"filter": {
					"duotone": "var:preset|duotone|clanbite-scaffold-grayscale"
				}
			},
			"clanbite/player-display-name": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-handle": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-tagline": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-description": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-website": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-city": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-birthday": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-profile-nav": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-query": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-settings": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-settings-link": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/player-template": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-avatar": {
				"color": {
					"background": "var:preset|color|clanbite-scaffold-bg"
				}
			},
			"clanbite/team-card": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-challenge-button": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-code": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-country": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-cover": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-create-form": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-description": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-draws": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-losses": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-manage-link": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-members-count": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-motto": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-name": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-profile-nav": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/team-wins": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			},
			"clanbite/user-nav": {
				"color": {
					"text": "var:preset|color|clanbite-scaffold-text",
					"background": "var:preset|color|clanbite-scaffold-bg",
					"link": "var:preset|color|clanbite-scaffold-accent"
				},
				"typography": {
					"fontSize": "var:preset|font-size|clanbite-scaffold-m"
				}
			}
		}
	}
}
```

### Extension-Owned FSE Template Registration
Extensions can and should register their own FSE templates, so template availability follows extension activation.

- Use base helper: `Skeleton::register_extension_templates( array $templates )`
- Expected template array shape:
  - key: template slug (for example `player-settings`)
  - value:
    - `title` => translated title string
    - `path` => absolute template file path
- Support template customization through:
  - `clanbite_extension_{slug}_templates`
  - `clanbite_extension_templates`

### Player settings (front-end): plugin actions

The **Player settings** block (`clanbite/player-settings`) uses the Interactivity API store `clanbite-player-settings`. Core exposes a generic **`actions.runPluginAction`** handler so extensions can add buttons or links inside player settings panels **without** inline scripts: the click runs `fetch()` against your URL, sends the WordPress REST nonce, and shows the block’s existing success/error toast.

**Localized config** is attached as `window.CLANBITEPLAYERSETTINGS` when the Players extension enqueues scripts. Default keys:

| Key | Purpose |
|-----|---------|
| `ajax_url` | Admin AJAX URL (legacy profile save). |
| `nonce` | Nonce for `clanbite_profile_settings_save_action`. |
| `rest_url` | Site REST root (for building route URLs in PHP). |
| `rest_nonce` | Nonce for `wp_rest` (sent as `X-WP-Nonce` on plugin actions). |
| `settings_url_base` | (Player settings page only.) Trailing-slash base URL, e.g. `https://example.com/players/settings/`. |
| `settings_initial_nav` | (Player settings page only.) Resolved parent tab slug (`profile`, `account`, `teams`, …). |
| `settings_initial_panel` | (Player settings page only.) Resolved panel slug (`profile-info`, `social-networks`, `account-info`, …). |

**Profile save AJAX (`clanbite_save_player_settings`).** POST to `ajax_url` with `action` set to `clanbite_save_player_settings`, the nonce in `nonce` (same value as localized `nonce`, verified with `clanbite_profile_settings_save_action`), plus the form fields your UI collects (including optional multipart `profile_avatar` / `profile_cover` when uploading inline). The entry point sanitizes POST fields (and whitelists uploads) before `clanbite_save_player_settings_filtered_data` / `clanbite_save_player_settings`; domain saving is delegated to those hooks and related filters; the handler itself does not persist fields.

**Social profiles** — Under **Profile → Social Networks**, core saves one text field per network as user meta `clanbite_player_social_{slug}` (e.g. `clanbite_player_social_facebook`) from POST keys `profile_social_{slug}`. Read values with **`clanbite_players_get_display_social( $slug, $user_id )`**; resolve a shareable URL with **`clanbite_players_get_social_profile_link_url( $slug, $user_id )`** (and **`clanbite_players_normalize_social_profile_link_url( $slug, $raw )`** for raw strings). The **`clanbite/player-social-links`** block prints icon links on profiles and inside **`clanbite/player-template`** loops. Customize the field list with **`clanbite_players_social_profile_field_definitions`**.

On **success**, the JSON body matches `wp_send_json_success()`: `success` is true and `data` is an object with at least:

| Key | Purpose |
|-----|---------|
| `avatarUrl` | Resolved display URL for the logged-in user’s avatar (attachments + defaults, after `clanbite_players_get_display_avatar` filters; REST save uses context `profile_settings_rest`). |
| `coverUrl` | Resolved display URL for the logged-in user’s cover (`clanbite_players_get_display_cover`). |

The player settings screen and related client-side flows can use `avatarUrl` / `coverUrl` after save to refresh previews without a full reload.

On **failure**, `wp_send_json_error()` returns `success: false` and `data` typically includes an `errors` object from `clanbite_save_player_settings_errors`.

### Player and team avatars (URLs, presets, and markup)

The **progress ring** on large avatars is drawn only from real data: the Points and Ranks extensions must both be active and **Show progress on avatar** enabled in the Ranks settings. Otherwise no ring is rendered. To force a ring while styling it, return an integer 0-100 from the `clanbite_avatar_progress_demo_value` filter (`(int|null $demo, int $user_id)`; default `null` renders nothing).


**Admin (Clanbite → Settings → Players / Teams)** — Each extension has three dropdowns that map semantic presets to a WordPress image size (any registered intermediate size or `full`):

| Preset | Intended use (defaults) |
|--------|-------------------------|
| **Large** | Player/team profiles and profile avatar blocks |
| **Medium** | Forum topics, social-style feeds, public team cards |
| **Small** | Comments, replies, notifications, compact nav |

Core registers **Clanbite player** sizes (`clanbite-avatar-large` 512², `clanbite-avatar-medium` 256², `clanbite-avatar-small` 96²) and **Clanbite team** sizes (`clanbite-team-avatar-*` with the same dimensions). Defaults point to those slugs; you can switch a preset to e.g. `thumbnail` or `full`. After changing sizes, run a thumbnail regeneration tool if you need existing uploads resized.

**Player API**

1. **`clanbite_players_get_display_avatar( $user_id, $suppress_filters, $size, $context, $avatar_preset )`** — Returns the URL. Pass **`$avatar_preset`** as `large`, `medium`, or `small` to use the sizes from Players settings (overrides `$size`). When `$avatar_preset` is empty and `$size` is empty, **large** is used. Pass **`$context`** so filters can branch (`player_avatar_block`, `user_nav`, `notifications`, `profile_settings_rest`, etc.). The filter receives the fifth argument **`$avatar_preset`** (`''` when you passed an explicit `$size` only).
2. **`clanbite_players_get_player_avatar_img_html( $user_id, $args )`** — Builds the `<img>`; `$args` may include **`preset`** (`large`/`medium`/`small`) or **`size`** when no preset. Pass **`presentational` => true** when the image sits inside a control that already has an accessible name (e.g. `aria-label` on a menu button); core then emits **`alt=""`** and **`aria-hidden="true"`** after attribute filters run.
3. **`clanbite_players_apply_player_avatar_display_markup( $inner_html, $user_id, $args )`** — Wrap/augment inner markup (`clanbite_players_player_avatar_display_markup`).

**Team API** — **`clanbite_teams_get_display_team_avatar( $team_id, $suppress_filters, $size, $context, $avatar_preset )`** mirrors the player helper and uses **Teams → Team avatar image sizes**. Filter: **`clanbite_teams_get_display_team_avatar`**.

**Blocks** — The **player-avatar** and **team-avatar** blocks expose attribute **`avatarPreset`** (`large` \| `medium` \| `small`, default `large`). Plugin templates set **`large`** on profile headers and **`medium`** on team roster grids; the editor sidebar **Avatar output** panel changes the preset per block.

Third-party code (forums, social feeds, comments) should call these helpers with the appropriate **preset** so site owners control pixels from settings. See **`AGENTS.md`** Hook Reference for related filters (`clanbite_players_resolve_player_avatar_image_size`, `clanbite_teams_resolve_team_avatar_image_size`, etc.).

Extend or override the object with filter **`clanbite_player_settings_frontend_config`** (same array shape as above).

By default, that script is **only** enqueued on the player settings route, on **logged-in** author/player profile views, and on singular content that contains the player-settings / avatar / cover blocks (to avoid nonce + inline script work on unrelated front pages). Use filter **`clanbite_should_enqueue_player_settings_frontend_assets`** with `(bool $enqueue)` to force or extend that behavior for custom templates.

**Deep links:** Each tab and sub-page has a canonical URL: `/players/settings/{nav}/{panel}/` (e.g. `/players/settings/account/account-info/`). `/players/settings/{nav}/` redirects to that nav’s first panel. Invalid slugs redirect to a valid default. The block updates the address bar when you switch tabs (history `pushState` / `replaceState`). After adding or changing rewrite rules, save **Settings → Permalinks** once (or flush rewrite rules) so WordPress routes new paths.

**Markup contract** (on the clicked element, e.g. `<button type="button">`):

| Attribute | Required | Description |
|-----------|----------|-------------|
| `data-wp-on--click="actions.runPluginAction"` | Yes | Wires the Interactivity action. |
| `data-clanbite-action-url` | Yes | Full request URL (typically `rest_url( 'your-namespace/v1/...' )` from PHP). |
| `data-clanbite-action-method` | No | HTTP method; default `POST`. `GET` / `HEAD` omit body. |
| `data-clanbite-action-body` | No | JSON string for the request body (parsed client-side; empty object if omitted). |
| `data-clanbite-action-confirm` | No | If set, `window.confirm()` must pass before the request runs. |
| `data-clanbite-action-remove-closest` | No | CSS selector; on success, `closest(selector)` on the clicked element is removed (e.g. list row). |
- `data-clanbite-action-reload` (any value) — load the page again after success, for lists the server draws (Clanbite 1.9.0+; combine with `-remove-closest` for older versions).
| `data-clanbite-action-success-message` / `data-clanbite-action-error-message` | No | Toast copy; sensible defaults if omitted. |

Your REST route must validate `X-WP-Nonce`, check capabilities, and return appropriate HTTP status codes (`runPluginAction` treats non-OK responses as errors).

### First-party extensions in separate plugins

The official add-ons are Social Kit, Forums, Points, Ranks, Shop and, from 1.8.0, **Support Desk** (`clanbite_support_desk`).

Official extensions that ship outside the main package register on **`clanbite_official_registered_extensions`** and must match the slug → class map in `Loader::get_official_extensions()`. Core validates the class name only; it does not `require` add-on files (the companion plugin must load before Clanbite so the class exists). Those extensions get the **Official** badge but not the **Core** badge unless their slug is also listed in `clanbite_core_bundled_extension_slugs`.

**Example — Clanbite Social Kit (`clanbite_social_kit`):** the separate plugin registers the extension and may mirror domain events (matches, RSVPs, team actions) into an activity feed using the same hooks documented for third-party integrations (`clanbite_match_*`, `clanbite_event_rsvp_updated`, team lifecycle actions, etc.). There is no second registration API — only `clanbite_official_registered_extensions` plus the whitelist entry in `Loader::get_official_extensions()`.

**Example — Clanbite Points (`clanbite_points`):** the separate plugin adds configurable point types, per-action earning rules with caps, rank ladders, and a `clanbite-points/points-balance` block. Companion features award points via `clanbite_points_award()` and may register action labels through `clanbite_points_actions`.

**Example — Clanbite Ranks (`clanbite_ranks`):** the separate plugin adds configurable rank ladders (optional Points tie-in), team ranks, and the `clanbite-ranks/rank-progress` block. Use `clanbite_ranks_extension_active()` before relying on rank helpers.

**Example — Clanbite Shop (`clanbite_shop`):** the separate plugin adds a full shop (products, cart, checkout, orders, subscriptions, downloads, shipping, tax, reports) with Stripe and extendable gateways, an optional Points currency, and a **My purchases** tab in player settings. Use `clanbite_shop_extension_active()` before relying on shop helpers.

### Community extensions

Unaffiliated or custom extensions register on **`clanbite_registered_extensions`**, own their blocks and FSE templates, and document their own hooks.

## Admin Extension Manager
The `Clanbite > Extensions` screen should remain the source of truth for extension state.

- Shows extension metadata (name, description, version, type, requirements).
- Prevents enabling extensions with unmet dependencies.
- Supports multisite-aware storage of installed extension records.
- Offers validation hooks before persistence (`clanbite_validate_installed_extensions`).

## Teams Modes
The Teams extension now supports mode-based behavior through admin settings (`Clanbite > Teams`):

- `single_team`: single organization/team setup (for traditional sports style sites).
- `multiple_teams`: multi-team clan setup under one community.
- `team_directories`: directory mode where users can create and manage teams.
  - Includes block-based FSE templates `teams-create` (`/teams/create/`) and `teams-manage` (`/teams/{slug}/manage/`, BuddyPress-style actions). Legacy `/teams/manage/{slug}/` still resolves. Extend actions via `clanbite_team_front_action_rewrite_slugs` and `clanbite_team_action_dispatch`.
  - **Template files:** Serialized block markup for the Site Editor lives in `templates/**/*.html`. Companion `*.php` files in the same folder call `get_header()` / `get_footer()` and `clanbite_render_block_markup_file()` so classic themes never print raw `<!-- wp:... -->` comments. `Skeleton::register_extension_templates()` reads the `.html` path for `register_block_template()`.
  - **Edit Site (block themes):** Player/team virtual routes still look like author or generic archives to core’s block-template resolver, so the admin bar’s Site Editor link is aligned to the correct `clanbite//…` template via `$_wp_current_template_id` on the `wp` hook (see Players/Teams `set_plugin_block_template_id_for_site_editor`).

Mode helpers available on the teams extension class:
- `get_team_mode()`
- `is_single_team_mode()`
- `is_multiple_teams_mode()`
- `is_team_directories_mode()`

### Team permissions

Site administrators control every team. A team's **admins** can edit it and manage the roles of people on its roster; **editors** can edit the team but not the roster. Neither gets site-wide editing rights.

- Team admins and editors cannot change the team post's author, status, address, password, parent or publish date (filter: `clanbite_team_protected_post_fields`). Teams site admins and roles with `edit_others_posts` can.
- Team admins invite players from the **Roster** tab (when the team allows invitations and Notifications is on). REST, for team admins and teams site admins: `GET clanbite/v1/teams/{id}/invite-search?q=` and `POST clanbite/v1/teams/{id}/invites` (`user_id`). Rules live in `clanbite_teams()->get_invites()` (`Team_Invites::invite()`); an acceptance is checked again. Filters: `clanbite_team_invite_is_still_valid` (return true for invitations your code sends for someone who is not a team admin, or they cannot be accepted) and `clanbite_team_invite_rate_limit` (default 30 per hour).
- The manage screen's roster form cannot add new members; players join by accepting an invitation. Filter `clanbite_team_manage_can_add_member_directly` to allow another approved route. `persist_team_roles_map()` is a trusted server-side API: check consent before calling it with new user IDs.
- With front-end editing off for a team, its admins and editors cannot edit it, whatever their WordPress role, unless that role has `edit_others_posts`.
- Test: `php tests/php/team-permissions.php` (development database only).

### Event and match privacy

- `/wp/v2/clanbite_event` is only for users with `edit_others_posts`; read events through `clanbite/v1/event-posts`.
- Match visibility applies to WordPress' REST, search, pages, archives, feeds, embeds and sitemaps as well as `clanbite/v1/matches` and the blocks.
- A group's privacy is a ceiling on its events, RSVPs and attendees: filter `clanbite_groups_viewer_can_see_content`. Group managers and site admins always pass.
- Test: `php tests/php/content-privacy.php` (development database only).

### Per-Team Options
Each `clanbite_team` post supports individual options:
- Join mode: `open_join`, `join_with_permission`, `invite_only`
- Allow player invites
- Allow front-end team editing
- Allow banning players

These options are managed in the block editor sidebar (no metaboxes) and stored as post meta. PHP-side updates from the Teams extension (for example `update_team_options()` and roster persistence) go through the team data store so all structured fields stay on one path.

### Team entity data store

Team posts (`clanbite_team`) and their structured meta are persisted through a small CRUD layer, separate from the extension-wide option bucket described in [Extension Data Stores](#extension-data-stores).

- **Contract:** `Kernowdev\Clanbite\Extensions\Teams\Team_Data_Store` (`read` / `create` / `update` / `delete` on `Team` entities).
- **Default implementation:** `Kernowdev\Clanbite\Extensions\Teams\Team_Data_Store_CPT` (WordPress post + post meta).
- **Shared meta helpers:** `Kernowdev\Clanbite\Extensions\Data_Stores\WP_Post_Meta_Data_Store` — optional base for CPT-backed stores that need direct meta-table reads/writes in one place.

Swap the implementation with the **`clanbite_team_data_store`** filter. The filter must return a `Team_Data_Store` instance; anything else is ignored and the default CPT store is used.

**Procedural helper:** `clanbite_get_team( int $id )` loads a `Team` via the active store (or `null` if Teams is inactive or the post is not a team).

Third parties can customize the JS UI using JavaScript hooks:
- `clanbite.teams.joinModes`
- `clanbite.teams.optionControls`

JS example (add custom option control):

```js
const { addFilter } = wp.hooks;
const { createElement: el } = wp.element;
const { ToggleControl } = wp.components;

addFilter(
	'clanbite.teams.optionControls',
	'my-plugin/team-options-control',
	( controls, context ) => {
		return [
			...controls,
			el( ToggleControl, {
				key: 'my_custom_toggle',
				label: 'Enable custom team flag',
				checked: !! context.meta.clanbite_team_custom_flag,
				onChange: ( value ) =>
					context.setMetaValue( 'clanbite_team_custom_flag', !! value ),
			} ),
		];
	}
);
```

Teams extension helper methods:
- `get_team_options( int $team_id )`
- `update_team_options( int $team_id, array $options )`
- `can_user_join_team( int $team_id, int $user_id )`
- `can_invite_players( int $team_id )`
- `can_edit_team_frontend( int $team_id )`
- `can_ban_players( int $team_id )`

## Hooking And Customization
When adding new features, expose logical hooks around:
- extension registration and validation
- extension install and runtime checks
- settings sanitization and persistence
- admin interface decision points

### Clanbite Points (companion plugin)

With the **Clanbite Points** plugin and the `clanbite_points` extension enabled:

- **`clanbite_points_actions`** — `(array $actions)` keyed by action slug; each value is `array( 'label' => string )`. Merge additional slugs so site owners can attach rules in **Clanbite → Points**.
- **`clanbite_points_award( int $user_id, string $action_key, array $context = array() )`** — procedural helper; awards according to configured rules and caps. Like the other public Points and Ranks helpers it is available under its **global name** (guard with `function_exists( 'clanbite_points_award' )`); the implementations are namespaced and `inc/functions-global.php` provides the aliases.
- **`clanbite_points_awarded`** — action: `( int $user_id, string $points_type_key, string $action_key, int $amount, int $ledger_id, array $context )` after the ledger row is stored and balance meta is updated.

Core **Players** also fires **`clanbite_player_avatar_updated`** and **`clanbite_player_cover_updated`** with `( int $user_id, int $attachment_id )` after a successful profile avatar or cover upload (used by Points built-in actions; available to other integrations).

### Settings Extensibility
All extension settings can be extended or customized by third parties.

For an extension option key (example: `clanbite_teams_settings`) these dynamic hooks are available (built as `{option_key}_{suffix}`; every suffix starts with `clanbite_` so the full tag stays unique):
- `{option_key}_clanbite_standalone_submenu_parent_slug`
- `{option_key}_clanbite_persisted_option_default_map`
- `{option_key}_clanbite_settings_ui_section_registry`
- `{option_key}_clanbite_settings_ui_section_field_registry`
- `{option_key}_clanbite_settings_field_definition_single`
- `{option_key}_clanbite_settings_field_markup_delegate` (return `true` when custom rendering is handled)
- `{option_key}_clanbite_settings_form_payload_prefilter`
- `{option_key}_clanbite_final_merged_option_values`
- `{option_key}_clanbite_settings_page_shell_before`
- `{option_key}_clanbite_settings_page_shell_after`

Example: add a custom Teams mode and extra settings fields from a third-party plugin:

```php
<?php
/**
 * Plugin Name: Clanbite Teams Pro Modes
 */

// 1) Add a custom teams mode option.
add_filter(
	'clanbite_teams_mode_options',
	function ( array $options ): array {
		$options['academy_mode'] = __( 'Academy mode (junior squads)', 'my-plugin' );

		return $options;
	}
);

// 2) Add fields to the Teams "general" section.
add_filter(
	'clanbite_teams_settings_clanbite_settings_ui_section_field_registry',
	function ( array $fields, string $section_id ): array {
		if ( 'general' !== $section_id ) {
			return $fields;
		}

		$fields['academy_max_players'] = array(
			'label'       => __( 'Academy max players', 'my-plugin' ),
			'type'        => 'text',
			'description' => __( 'Maximum players per academy team.', 'my-plugin' ),
			'default'     => '25',
			'sanitize'    => 'absint',
		);

		return $fields;
	},
	10,
	2
);

// 3) Enforce extra save rules for teams settings.
add_filter(
	'clanbite_teams_settings_clanbite_final_merged_option_values',
	function ( array $output ): array {
		if ( isset( $output['academy_max_players'] ) ) {
			$output['academy_max_players'] = max( 5, absint( $output['academy_max_players'] ) );
		}

		return $output;
	}
);

// 4) Run mode-specific logic when your mode is active.
add_action(
	'clanbite_teams_mode_academy_mode',
	function ( \Kernowdev\Clanbite\Extensions\Teams $teams_extension ): void {
		// Boot academy-specific features here.
	}
);
```

Example: fully custom render a Teams setting field with `{option_key}_clanbite_settings_field_markup_delegate`:

```php
<?php
// Render a custom UI for a specific field and mark it handled.
add_filter(
	'clanbite_teams_settings_clanbite_settings_field_markup_delegate',
	function ( bool $handled, string $field_id, array $field, $value, \Kernowdev\Clanbite\Extensions\Abstract_Settings $settings ): bool {
		if ( 'academy_max_players' !== $field_id ) {
			return $handled;
		}

		printf(
			'<input type="range" min="5" max="60" step="1" name="clanbite_teams_settings[%1$s]" value="%2$d" />',
			esc_attr( $field_id ),
			absint( $value )
		);

		echo ' <span>' . esc_html( absint( $value ) ) . '</span>';
		echo '<p class="description">' . esc_html__( 'Choose max players for academy teams.', 'my-plugin' ) . '</p>';

		// Returning true prevents default field rendering.
		return true;
	},
	10,
	5
);
```

Example: register extension-owned FSE templates from a third-party extension:

```php
<?php
add_filter(
	'clanbite_extension_clanbite_teams_templates',
	function ( array $templates ): array {
		$templates['team-archive'] = array(
			'title' => __( 'Team Archive', 'my-plugin' ),
			'path'  => plugin_dir_path( __FILE__ ) . 'templates/team-archive.php',
		);

		return $templates;
	}
);
```

Create-team form steps are filterable so third-party plugins can add their own steps:

```php
add_filter(
	'clanbite_team_create_form_steps',
	function ( array $steps ): array {
		$steps['custom_rules'] = array(
			'label' => __( 'Step 4: Custom Rules', 'my-plugin' ),
		);

		return $steps;
	}
);

add_action(
	'clanbite_team_create_form_step_custom_rules',
	function (): void {
		echo '<p><label for="my-team-rules">Rules</label><textarea id="my-team-rules" name="my_team_rules"></textarea></p>';
	}
);
```

Create-team step labels are currently:
- `Step 1: Team Details`
- `Step 2: Team Avatar`
- `Step 3: Player invites` (with autocomplete + removable invite chips)

Complete pattern: custom step + save custom data on team creation:

```php
<?php
// 1) Add a custom step to the create-team flow.
add_filter(
	'clanbite_team_create_form_steps',
	function ( array $steps ): array {
		$steps['brand_voice'] = array(
			'label' => __( 'Step 4: Brand Voice', 'my-plugin' ),
		);

		return $steps;
	}
);

// 2) Render custom fields for your step.
add_action(
	'clanbite_team_create_form_step_brand_voice',
	function (): void {
		?>
		<p>
			<label for="my-team-tone"><?php esc_html_e( 'Team Tone', 'my-plugin' ); ?></label>
			<select id="my-team-tone" name="my_team_tone">
				<option value="competitive"><?php esc_html_e( 'Competitive', 'my-plugin' ); ?></option>
				<option value="casual"><?php esc_html_e( 'Casual', 'my-plugin' ); ?></option>
			</select>
		</p>
		<p>
			<label for="my-team-tagline"><?php esc_html_e( 'Public Tagline', 'my-plugin' ); ?></label>
			<input type="text" id="my-team-tagline" name="my_team_tagline" />
		</p>
		<?php
	}
);

// 3) Persist custom data after core team creation succeeds.
add_action(
	'clanbite_team_created',
	function ( int $team_id, int $user_id, array $request ): void {
		$tone    = sanitize_key( wp_unslash( $request['my_team_tone'] ?? '' ) );
		$tagline = sanitize_text_field( wp_unslash( $request['my_team_tagline'] ?? '' ) );

		$allowed_tones = array( 'competitive', 'casual' );
		if ( ! in_array( $tone, $allowed_tones, true ) ) {
			$tone = 'competitive';
		}

		update_post_meta( $team_id, 'my_team_tone', $tone );
		update_post_meta( $team_id, 'my_team_tagline', $tagline );
	},
	10,
	3
);
```

### Documented Hooks

> **Complete reference:** [`HOOKS.md`](HOOKS.md) lists *every* filter and action this plugin fires (PHP and `wp.hooks`), with arguments, generated from the docblock above each call. The Forums, Social Kit, Points and Ranks plugins ship their own `HOOKS.md`. Regenerate with `composer docs:hooks`; `composer docs:hooks:check` fails when it is stale. The list below is a hand-written overview of the main extension flow.

- `clanbite_registered_extensions`
  - Filter returning all third-party extension objects keyed by slug.
  - Args: `array $extensions`
- `clanbite_official_registered_extensions`
  - Filter used by first-party extensions to self-register before whitelist validation.
  - Args: `array $extensions`
- `clanbite_extension_data_store`
  - Filter to swap extension data store implementation.
  - Args: `Extension_Data_Store $data_store`, `string $slug`, `Skeleton $extension`
- `clanbite_extension_{slug}_block_directories`
  - Dynamic filter for extension-specific block build directories.
  - Args: `array $block_directories`, `Skeleton $extension`
- `clanbite_extension_block_directories`
  - Global filter for extension block build directories.
  - Args: `array $block_directories`, `Skeleton $extension`
- `clanbite_extension_{slug}_templates`
  - Dynamic filter for extension-specific FSE templates.
  - Args: `array $templates`, `Skeleton $extension`
- `clanbite_extension_templates`
  - Global filter for extension FSE templates.
  - Args: `array $templates`, `Skeleton $extension`
- `clanbite_can_install_{slug}_extension`
  - Dynamic filter used for extension requirement checks.
  - Args: `bool $can_install`, `Skeleton $extension`
- `clanbite_extension_installer_{slug}`
  - Dynamic action fired by base installer lifecycle.
  - Args: `Skeleton $extension`
- `clanbite_extension_updater_{slug}`
  - Dynamic action fired by base updater lifecycle.
  - Args: `Skeleton $extension`
- `clanbite_extension_uninstaller_{slug}`
  - Dynamic action fired by base uninstaller lifecycle.
  - Args: `Skeleton $extension`
- `clanbite_extension_run_{slug}`
  - Dynamic action fired by base runtime boot lifecycle.
  - Args: `Skeleton $extension`
- `clanbite_validate_installed_extensions`
  - Filter to enforce install policy before persisting extension state.
  - Args: `array $new_installed`, `array $requested`, `array $available_extensions`
- `clanbite_teams_mode`
  - Filter resolved teams mode from teams settings.
  - Args: `string $team_mode`, `Teams $extension`
- `clanbite_teams_mode_options`
  - Filter teams mode options used by teams admin settings.
  - Args: `array $options`, `Admin $admin`
- `clanbite_teams_mode_loaded`
  - Action fired after teams mode has been resolved.
  - Args: `string $team_mode`, `Teams $extension`
- `clanbite_teams_mode_{mode}`
  - Dynamic action fired for mode-specific boot logic.
  - Args: `Teams $extension`
- `clanbite_team_join_modes`
  - Filter available per-team join modes.
  - Args: `array $modes`, `Teams $extension`
- `clanbite_team_options`
  - Filter resolved per-team option map.
  - Args: `array $options`, `int $team_id`, `Teams $extension`
- `clanbite_team_data_store`
  - Filter team entity persistence implementation (must return `Team_Data_Store`; non-instance values fall back to the default CPT store).
  - Args: `Team_Data_Store $store`, `Teams $extension`
- `clanbite_team_options_updated`
  - Action fired after team options save.
  - Args: `int $team_id`, `array $options`, `Teams $extension`
- `clanbite_can_user_join_team`
  - Filter whether a user can join a team.
  - Args: `bool $can_join`, `int $team_id`, `int $user_id`, `array $options`, `Teams $extension`
- `clanbite_team_can_invite_players`
  - Filter team invite capability.
  - Args: `bool $allowed`, `int $team_id`, `array $options`, `Teams $extension`
- `clanbite_team_can_edit_frontend`
  - Filter front-end edit capability.
  - Args: `bool $allowed`, `int $team_id`, `array $options`, `Teams $extension`
- `clanbite_team_can_ban_players`
  - Filter ban capability.
  - Args: `bool $allowed`, `int $team_id`, `array $options`, `Teams $extension`
- `clanbite_matches_rest_query_args`
  - Filter `WP_Query` arguments for `GET /wp-json/clanbite/v1/matches`.
  - Args: `array $args`, `\WP_REST_Request $request`
- `clanbite_match_rest_prepare`
  - Filter each match row for REST collection and single routes.
  - Args: `array $item`, `\WP_Post $post`, `\WP_REST_Request $request`, `string $context` (`collection`|`single`)
- `clanbite_matches_rest_collection_data`
  - Filter the full JSON body for the matches collection route (`matches`, `total`, `pages`).
  - Args: `array $body`, `\WP_REST_Request $request`
- `clanbite_viewer_can_see_match`
  - Filter whether a viewer may see a match (blocks, REST, templates).
  - Args: `bool $can`, `\WP_Post $post`, `int $viewer_id`
- `clanbite_match_card_block_inner_markup` / `clanbite_match_list_block_inner_markup`
  - Filter inner SSR markup for Match Card / Match List blocks (inside the wrapper div).
  - Args: `string $markup`, `array $attributes`, `\WP_Block $block`
- `clanbite_match_block_wrapper_attributes`
  - Filter attributes passed to `get_block_wrapper_attributes()` for Match blocks.
  - Args: `array $wrapper_attrs`, `string $block_name`, `\WP_Block $block`
- `clanbite_block_markup_before_do_blocks`
  - Filter serialized block markup loaded by `clanbite_render_block_markup_file()` before `do_blocks()`.
  - Args: `string $markup`, `string $markup_file`
- `clanbite_render_block_markup_file` *(action)*
  - After markup is filtered; before `do_blocks()` output.
  - Args: `string $markup_file`, `string $markup`
- `clanbite_block_fragment_allowed_html`
  - Filter the tag allow-list for `wp_kses()` on Clanbite block fragments (return a copy; avoid mutating the base array in place).
  - The base list is core's `post` rules plus Clanbite SVG/form tags, with ARIA state attributes (`aria-selected`, `aria-modal`, `aria-haspopup`, `aria-pressed`, `aria-autocomplete`, …) and `tabindex` allowed on every tag that accepts global attributes, so interactive widgets keep their semantics. Event-handler attributes (`on*`) are never allowed; use `data-wp-on--*` Interactivity directives instead.
  - Args: `array $allowed`
- `clanbite_team_challenge_rest_response`
  - Filter JSON payloads from challenge REST routes (`remote_team`, `upload_media`, `create_challenge`).
  - Args: `array $payload`, `string $route_key`, `\WP_REST_Request $request`
- `clanbite_team_challenge_rate_limit`
  - Per-IP hourly request cap for guest challenge endpoints (`challenge` bucket default 20, `remote_team` default 30).
  - Args: `int $limit`, `string $bucket`
- `clanbite_team_challenge_upload_max_bytes`
  - Maximum guest challenge logo upload size in bytes (default 2 MB).
  - Args: `int $max_bytes`, `int $team_id`, `\WP_REST_Request $request`
- `clanbite_team_challenge_remote_allow_http`
  - Whether plain-http remote sites may be challenged. Defaults to true only when `wp_get_environment_type()` is `local` or `development`; remote fetches use `wp_safe_remote_get()` (private/loopback hosts are blocked).
  - Args: `bool $allow`, `string $origin`
- `clanbite_team_challenge_declined` *(action)*
  - After a challenge is marked declined by an authorised user.
  - Args: `int $challenge_id`, `int $challenged_team_id`, `int $user_id`
- `clanbite_admin_rest_manage_capability`
  - Primitive capability required for `clanbite/v1/admin/*` REST routes (default `manage_options`).
  - Args: `string $capability`
- `clanbite_extension_capabilities`
  - Attach optional capability hints to each extension row in admin bootstrap (`capabilities` key).
  - Args: `array $capabilities`, `string $slug`, `Skeleton $extension`
- `clanbite_admin_rest_bootstrap`
  - Filter the full `GET clanbite/v1/admin/bootstrap` payload.
  - Args: `array $data`, `Loader $loader`

## Notifications System

Clanbite includes a core notifications system that supports both simple notifications and interactive notifications with action buttons. The system uses HTTP long polling for real-time updates with filters to swap in WebSocket transport.

The **Notifications** extension (`clanbite_notifications`) must be enabled under **Clanbite → Extensions** for REST routes, the bell block, and persistence to run. Third-party code should call `clanbite_notifications_extension_active()` before assuming notifications exist, or treat a `WP_Error` from `clanbite_notify()` with code `notifications_inactive` as “extension off.”

The **Events** extension (`clanbite_events`) gates the `clanbite_event` post type, RSVP database table, event REST endpoints, and event blocks. Use `clanbite_events_extension_active()` (or `function_exists( 'clanbite_events_are_globally_enabled' )` for feature flags that load with the extension) before relying on event behavior. Team virtual URLs under `/teams/{slug}/events/` are registered only when both **Teams** and **Events** are enabled.

**Player events.** A player can create their own event (`scope: player` on `POST /clanbite/v1/event-posts`) from the **Add event** button on their Events tab, choose who can see it (`visibility`: `public` = anyone, `friends`, `only_me`) and invite friends (`invite_user_ids`; only the owner's friends are accepted, none for `only_me`). Invited friends get an `event_invite` notification and can RSVP; the owner's calendar lists events they created or were invited to, and `GET event-posts?player_user_id=` for someone else returns only that player's events the viewer may see. Friendships are provided by an add-on (Social Kit) through `clanbite_players_get_friend_ids()` and `clanbite_players_are_friends()` (filters `clanbite_players_friend_ids`, `clanbite_players_are_friends`, `clanbite_players_friends_available`). Other hooks: `clanbite_player_events_enabled`, `clanbite_player_event_viewer_can_see`, `clanbite_player_event_invitees` and the action `clanbite_player_event_invites_saved`. URLs: `/players/{nicename}/events/`, `?clanbite_event_view=new` (create form) and `?clanbite_event_view=ID` (one event); `clanbite_events_get_player_events_url()` builds them.

Player merged calendars (`player_user_id` on `GET clanbite/v1/event-posts`) omit team-scoped events when the **Teams** extension is disabled, and omit group-scoped events when no group product is active (default: `clanbite_group` is not registered). Override group detection with `clanbite_groups_feature_active`.

Event list pagination limits are shared with the REST layer: `clanbite_events_rest_default_per_page_paginated`, `clanbite_events_rest_max_per_page_paginated`, and for calendar range queries `clanbite_events_rest_default_per_page_range`, `clanbite_events_rest_max_per_page_range` (SSR and the event calendar block read the default range size from the same helpers).

**Event REST (`POST`/`PUT` `clanbite/v1/event-posts`):** optional JSON field `member_outreach` — `none` (default), `notify` (in-app notification to each roster member), or `rsvp_tentative` (add tentative RSVP rows for members without an existing RSVP, plus notify). Team rosters use the Teams extension membership map (banned users excluded). Group rosters use the `clanbite_group_event_member_user_ids` filter (core supplies an empty list until a groups integration fills it). Adjust recipients with `clanbite_event_member_outreach_user_ids`. After a run, `clanbite_event_member_outreach_completed` fires with counts (`notified`, `rsvp_set`, `skipped`).

### Notification Bell Block

Add the `clanbite/notification-bell` block to display a bell icon with unread count and dropdown. Block attributes:

| Attribute | Type | Default | Description |
|-----------|------|---------|-------------|
| `showDropdown` | boolean | `true` | Show dropdown on click |
| `dropdownCount` | number | `10` | Number of notifications in dropdown |

### Sending Notifications

```php
// Simple notification
clanbite_notify( $user_id, 'mention', 'You were mentioned in a post', [
    'url'      => $post_url,
    'actor_id' => $mentioner_id,
] );

// Interactive notification with actions
clanbite_notify( $user_id, 'team_invite', sprintf( '%s invited you to join %s', $inviter_name, $team_name ), [
    'actor_id'    => $inviter_id,
    'object_type' => 'team',
    'object_id'   => $team_id,
    'url'         => $team_url,
    'actions'     => [
        [
            'key'             => 'accept',
            'label'           => __( 'Accept', 'clanbite' ),
            'style'           => 'primary',
            'handler'         => 'my_team_invite_accept',
            'status'          => 'accepted',
            'success_message' => __( 'You have joined the team!', 'clanbite' ),
        ],
        [
            'key'             => 'decline',
            'label'           => __( 'Decline', 'clanbite' ),
            'style'           => 'secondary',
            'handler'         => 'my_team_invite_decline',
            'status'          => 'declined',
            'success_message' => __( 'Invitation declined.', 'clanbite' ),
        ],
    ],
] );
```

### Action Parameters

| Parameter | Type | Required | Description |
|-----------|------|----------|-------------|
| `key` | string | Yes | Unique action identifier (e.g., 'accept', 'decline') |
| `label` | string | Yes | Button label |
| `style` | string | No | 'primary', 'secondary', or 'danger'. Default 'secondary' |
| `handler` | string | Yes | Handler identifier for the action |
| `status` | string | No | Status to set after action ('accepted', 'declined', 'dismissed') |
| `success_message` | string | No | Message to show on success |
| `confirm` | string/false | No | Confirmation message, or false for no confirm |

### Handling Actions

Extensions register their own action handlers. For example, the Teams extension registers handlers for `team_invite_accept` and `team_invite_decline`. Third-party plugins can register handlers using filters:

```php
// Handle actions by handler identifier (recommended)
add_filter( 'clanbite_notification_action_handler', function( $result, $handler, $notification, $action, $user_id ) {
    // Return early if another handler already processed this
    if ( null !== $result ) {
        return $result;
    }

    if ( 'my_custom_handler' === $handler ) {
        // Perform your action logic
        $object_id = $notification->object_id;
        
        // Return result array
        return [
            'success'  => true,
            'message'  => __( 'Action completed!', 'my-plugin' ),
            'redirect' => get_permalink( $object_id ), // Optional redirect
        ];
    }

    // Return null to pass to next handler
    return null;
}, 10, 5 );

// Or handle by notification type (fires before generic handler)
add_filter( 'clanbite_notification_action_group_invite', function( $result, $notification, $action, $user_id ) {
    if ( 'accept' === $action['key'] ) {
        // Add user to group
        return [
            'success' => true,
            'message' => __( 'You have joined the group!', 'my-plugin' ),
        ];
    }
    return $result;
}, 10, 4 );
```

**Handler registration pattern for extensions:**

```php
class My_Extension {
    public function run(): void {
        // Register notification action handlers
        add_filter( 'clanbite_notification_action_handler', [ $this, 'handle_notification_actions' ], 10, 5 );
    }

    public function handle_notification_actions( $result, $handler, $notification, $action, $user_id ) {
        if ( null !== $result ) {
            return $result;
        }

        switch ( $handler ) {
            case 'my_invite_accept':
                return $this->handle_invite_accept( $notification, $user_id );
            case 'my_invite_decline':
                return $this->handle_invite_decline( $notification, $user_id );
            default:
                return null;
        }
    }
}
```

### Helper Functions

| Function | Description |
|----------|-------------|
| `clanbite_notifications_extension_active()` | Whether `clanbite_notifications` is enabled (use before UI or optional features) |
| `clanbite_notify( $user_id, $type, $title, $args )` | Send a notification |
| `clanbite_get_notifications( $user_id, $page, $per_page, $unread_only )` | Get notifications for a user |
| `clanbite_get_notification( $id )` | Get a single notification |
| `clanbite_get_unread_notification_count( $user_id )` | Get unread count |
| `clanbite_mark_notification_read( $id, $user_id )` | Mark as read |
| `clanbite_mark_all_notifications_read( $user_id )` | Mark all as read |
| `clanbite_delete_notification( $id, $user_id )` | Delete a notification |
| `clanbite_delete_all_notifications( $user_id )` | Delete all for a user |
| `clanbite_delete_notifications_for_object( $type, $id )` | Delete by object |
| `clanbite_execute_notification_action( $id, $action_key, $user_id )` | Execute an action |
| `clanbite_dismiss_notification( $id, $user_id )` | Dismiss a notification |
| `clanbite_get_notifications_url( $user_id )` | Get notifications page URL |
| `clanbite_render_notification( $notification, $compact )` | Render notification HTML |

### REST API Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/clanbite/v1/notifications` | List notifications |
| `GET` | `/clanbite/v1/notifications/poll` | Long polling for real-time updates |
| `GET` | `/clanbite/v1/notifications/count` | Get unread count |
| `GET` | `/clanbite/v1/notifications/{id}` | Get single notification |
| `DELETE` | `/clanbite/v1/notifications/{id}` | Delete notification |
| `POST` | `/clanbite/v1/notifications/{id}/read` | Mark as read |
| `POST` | `/clanbite/v1/notifications/{id}/action` | Execute action |
| `POST` | `/clanbite/v1/notifications/read-all` | Mark all as read |
| `GET` | `/clanbite/v1/notifications/transport` | Get transport config |

### Real-Time Updates (Long Polling)

The notification bell polls `/notifications/poll` on an interval guided by `next_poll` in the response. **Clanbite → Settings → Notifications → Notification bell → Use long-polling** controls whether each poll may block (sleep loop until new items or timeout, default cap **25** seconds via `clanbite_notification_poll_timeout`) or return after a single database read (recommended for busy sites). The filter `clanbite_notification_poll_blocking_wait` can still override the saved setting. The handler does **not** flush the object cache on each iteration (that would clear the entire site cache).

**Polling parameters:**
- `since` - ISO timestamp to get notifications after
- `last_id` - Get notifications with ID greater than this
- `timeout` - Max wait time in seconds (capped by server default, typically 25)

**Response includes:**
- `notifications` - Array of new notifications
- `unread_count` - Current unread count
- `timestamp` - Server timestamp for next poll
- `next_poll` - Recommended interval until next poll (ms)

### WebSocket Support

The system is designed for WebSocket upgrade. Use these filters to provide WebSocket transport:

```js
// JavaScript: Enable WebSocket transport
wp.hooks.addFilter(
    'clanbite.notifications.useWebSocket',
    'my-plugin/websocket',
    ( useWs, context ) => {
        // Return true if WebSocket is available
        return myWebSocketService.isConnected();
    }
);

// Provide WebSocket configuration
wp.hooks.addFilter(
    'clanbite.notifications.webSocketConfig',
    'my-plugin/websocket-config',
    ( config, context ) => {
        return {
            url: 'wss://example.com/notifications',
            authMessage: { token: myAuthToken },
        };
    }
);
```

```php
// PHP: Override polling transport entirely
add_filter( 'clanbite_notification_poll_transport', function( $response, $user_id, $since, $last_id, $request ) {
    // Return a WP_REST_Response to bypass polling
    // Useful for WebSocket-only setups
    return new WP_REST_Response( [
        'transport' => 'websocket',
        'message'   => 'Use WebSocket connection instead',
    ] );
}, 10, 5 );

// Customize transport configuration
add_filter( 'clanbite_notification_transport_config', function( $config, $user_id ) {
    if ( my_websocket_available() ) {
        $config['type'] = 'websocket';
        $config['websocket_url'] = 'wss://example.com/notifications';
    }
    return $config;
}, 10, 2 );
```

### JavaScript Hooks

| Hook | Description |
|------|-------------|
| `clanbite.notifications.useWebSocket` | Return true to use WebSocket transport |
| `clanbite.notifications.webSocketConfig` | Provide WebSocket URL and auth config |
| `clanbite.notifications.received` | Fired when new notifications arrive |
| `clanbite.notifications.polled` | Fired after each successful HTTP poll response or WebSocket message, or from extensions after related mutations (e.g. Points click award). Payload always includes `transport` (`http`, `websocket`, or `synthetic`), `response` (poll JSON or null), and `payload` (WebSocket message or null). Extensions may add fields such as `reason`. Use to sync other UI on the same cadence as the bell. |
| `clanbite.notifications.showToast` | Customize toast notification display |

### PHP Filters

| Filter | Description |
|--------|-------------|
| `clanbite_notification_poll_timeout` | Modify poll timeout |
| `clanbite_notification_poll_blocking_wait` | Override long-polling: `(bool $blocking, int $user_id)` after the Notifications setting is applied. |
| `clanbite_notification_poll_interval` | Modify poll check interval |
| `clanbite_notification_poll_transport` | Override polling with custom transport |
| `clanbite_notification_next_poll_interval` | Modify next poll interval |
| `clanbite_notification_transport_config` | Customize transport configuration |
| `clanbite_notification_action_{type}` | Handle actions for a notification type |
| `clanbite_notification_action_handler` | Generic action handler |
| `clanbite_notification_types` | Register custom notification types |
| `clanbite_render_notification` | Customize notification HTML |
| `clanbite_format_notification_response` | Customize API response format |

### Built-in Notification Types

| Type | Description |
|------|-------------|
| `team_invite` | Team invitation with Accept/Decline actions |
| `team_join` | User joined a team |
| `team_role` | Team role changed |
| `team_removed` | Removed from team |
| `team_challenge` | Match challenge with Accept/Decline |
| `team_match_event` | Match-related scheduled event (e.g. after accept) |
| `team_event` / `group_event` | Roster outreach for manual `clanbite_event` posts |
| `mention` | Mentioned in content |
| `system` | System notifications |

Third-party plugins can register additional types via the `clanbite_notification_types` filter.

## Maintenance Notes
- Keep this README updated when extension architecture, hooks, or setup requirements change.
- Keep public hooks documented with intent and expected arguments.


### Avatars (developer notes)

All avatars (player, team, group; server-rendered or Interactivity) go through `clanbite_render_avatar()` / `clanbite_render_avatar_for_interactivity()` and share the `clanbite-avatars` stylesheet (frame, XP ring, level badge).

- `clanbite_avatar_data` (plus `clanbite_{type}_avatar_data` and `clanbite_avatar_data_{context}`): filter the resolved `shape`, `show_ring`, `show_badge` before markup is built. Runs in both render modes; `$args['mode']` is `static` or `interactive`.
- **Context for every avatar.** Whatever renders an avatar (core or an extension) passes through `clanbite_avatar_resolve_context()`, so every `clanbite_avatar_*` filter and action receives the same `$args`: `type`, `id`, `size`, `context` (the surface, e.g. `social_feed`, `forum`, `group_profile_header`), `viewer_id` (defaults to the current user), `is_viewer` (the viewer is this avatar's own player), `object_type` / `object_id` (the post, reply, notification, activity… it sits in), `extension` (the plugin that rendered it, e.g. `clanbite_social_kit`) and `context_data` (free-form array for anything else). Filter `clanbite_avatar_args` to change them before the avatar is built. Extensions must not draw their own avatar `<img>`: call `clanbite_render_avatar()` (or `_for_interactivity()`) with these keys so third parties can change every avatar in one place.
- `clanbite_avatar_classes`, `clanbite_avatar_img_attributes`, `clanbite_avatar_html` (and `_{context}` / type variants) apply to both modes. The `clanbite_avatar_interactivity_*` filters are kept for back-compat and fire afterwards.
- Ring and badge values: `clanbite_get_avatar_badge()` (filter `clanbite_avatar_badge`), supplied by Ranks via `clanbite_ranks_get_avatar_badge()`.
- Pass a `context` (`forum`, `social_feed`, `user_nav`, `profile`, …) so integrators can target the surface.

## Naming and the old `cp_` prefix

Clanbite names everything with `clanbite`: `clanbite_` for PHP functions, options, meta keys, post types, custom tables and extension slugs (`clanbite_shop`, `clanbite_players`), and `clanbite-` for CSS classes and script handles. Earlier builds used a shorter `cp_` / `cp-` prefix. Version 1.6.7 renames what is stored in the database once, on the first request after the update, as Maintenance step 2 (`Maintenance::run_2()`, which runs `inc/clanbite-cpt-identifier-migration.php` for the post types and then `inc/clanbite-legacy-prefix-migration.php` for everything else; marker options `clanbite_cpt_identifiers_v202611` and `clanbite_legacy_prefix_v1`): the installed-extensions list and per-extension data, post types, post, user, term and comment meta keys, option names, saved template slugs and the add-ons' `{prefix}cp_*` tables. It never overwrites a row that already has the new name. If your own code reads or writes the old names, switch it to the new ones; `clanbite_legacy_prefix_new_name( $old )` returns the new name for any old identifier.

## Player, team and group addresses

The site owner chooses the first word of each kind of address: players (**Settings → Players**), teams (**Settings → Teams**) and, with Social Kit 1.7.0 or later, groups (**Social Kit → Groups**). Never write `/players/`, `/teams/` or `/groups/` into a link or a route check. Only front-end addresses change: REST routes, option keys and template names keep their words.

| Area | Build a link | Read a request path |
|---|---|---|
| Players | `clanbite_players_url( 'jane/events/' )` | `clanbite_players_route_path( $path )` |
| Teams | `clanbite_teams_url( 'alpha/events/' )`, or `get_permalink()` for a team | `clanbite_teams_route_path( $path )` |
| Groups | `get_permalink()` for a group (Social Kit) | query variables |

Old addresses are sent to the new ones. A slug that WordPress, another content type, a page or another area already uses is refused when saved, and the settings screen says why.

- `clanbite_players_slug`, `clanbite_teams_slug`, `clanbite_social_kit_groups_slug` — change the word in code. Flush permalinks after changing what a filter returns.
- `clanbite_url_slug_areas` — an add-on with its own editable slug registers it here, so no other area can take it. The shared helpers are `clanbite_url_slug_problem()`, `clanbite_url_slug_submitted()`, `clanbite_url_slug_route_path()`, `clanbite_url_slug_changed()` and `clanbite_url_slug_redirect_old()`.
- `clanbite_players_profiles_enabled` — whether players have public profile pages. When false, `clanbite_get_player_profile_url()` returns an empty string: show the name or avatar without a link.
- `clanbite_players_tabs_without_profiles` — profile tabs signed-in players can still open while profiles are off (default `notifications`, `events`). Only list tools that check permissions themselves.
- `clanbite_players_directory_card_markup` — the block markup of one card in the player directory (default `templates/players/parts/player-directory-card.html`; player blocks inside it show the card’s player; an empty string lists names only).

## Settings screen fields (third-party extensions)

`Abstract_Settings` field definitions also accept: type `password`; `hidden` (not shown, but its saved value is kept); `reload` (the screen reloads after a save that changed the field, for switches that add or remove tabs); and, inside a repeater, `in_table => false` (edited in the row's form, left out of the table). Call `$this->add_save_warning()` from a sanitiser to tell the owner why a value was not saved. The **Groups** tab only appears when `clanbite_groups_available()` is true (filter of the same name).


## Team servers, feed push, referee desk and evidence pictures (1.13.0)

- **Team reporting servers.** `Team_Report_Sources` adds `clanbite/v1/teams/{team}/report-sources` (GET, POST, PUT/DELETE `/{source}`, POST `/{source}/secret`) for managers of that team. Off by default (Matches setting `team_report_sources`, and the listener must be on; filter `clanbite_match_team_report_sources_enabled`). Max three per team, never trusted, only for matches the team plays in. Sources are still stored by `Report_Sources`; `Report_Sources::for_team()` lists a team's.
- **Feed push.** `Team_Feed_Push` sends `POST` JSON to addresses a team's managers add (`clanbite/v1/teams/{team}/feed-subscribers`). Off by default (Matches setting `feed_push`, filter `clanbite_team_feed_push_enabled`). The body is `type`, `site`, `team`, `cursor`, `more`, `entries`, `removed` and is exactly what `Team_Feed::build()` gives a signed-out viewer. Verify with `X-Clanbite-Signature: t={time},v1={hex}` where `v1 = HMAC-SHA256( secret, "{t}.{body}" )`; reject old timestamps. Filters: `clanbite_team_feed_push_allowed_url`, `clanbite_team_feed_push_body`; actions `clanbite_team_feed_push_delivered` / `_failed`. Delivery runs on WP-Cron (`clanbite_team_feed_push`) with back-off, and a subscriber is switched off after eight failures.
- **Referee desk.** Block `clanbite/referee-desk` and a dashboard widget read `Referee_Desk::queue( $user_id )` (filter `clanbite_referee_desk_queue`). Only matches the person may referee appear; appeals appear for administrators only.
- **Evidence pictures.** `POST clanbite/v1/matches/{id}/result/evidence` also takes multipart `files[]` (PNG, JPEG, WebP; `Evidence_Files`). Pictures are re-encoded, stored under `uploads/clanbite-evidence/{match}/` with random names and served only through `/?clanbite_evidence={match}&file={id}` to people `Result_Rest::view()` lets see the evidence. Filter `clanbite_match_evidence_max_bytes`.
- **Uninstall.** `uninstall.php` removes core data only when General → *Delete all Clanbite data when the plugin is deleted* was on.


## Challenge conversations (1.13.1)

Captains of two teams (team admins and editors, and site administrators) talk about a challenge from the team's **Messages** tab (`/teams/{team}/messages/`, block `clanbite/team-messages`, captains only).

- **Storage.** `Challenge_Threads` keeps one thread per challenge (`clanbite_challenge_threads`) with its messages (`clanbite_challenge_thread_messages`) and `Challenge_Blocks` the blocks (`clanbite_challenge_blocks`). Between two sites each keeps its own copy under the same UUID; side `a` is always the team of the site holding the row. Created by `Maintenance::run_8()`.
- **Kinds.** `open` (the challenge), `text` (with up to three pictures), `proposal` (`host`, `time` or `custom`), `response` (`accept`, `decline`, `withdraw`) and `outcome` (set only when the challenge is accepted or declined). An accepted proposal is written to `agreed` and to the match (`clanbite_match_host_side` = `home`, `away` or `neutral` from this site's view, `clanbite_match_scheduled_at`, `clanbite_match_agreed_details`).
- **Between sites.** `POST clanbite/v1/peer-thread`, signed with the site's Ed25519 key (`Cross_Site_Match_Sync::sign_body()` / `verify_request()`, usable by any code that talks to another Clanbite site). `type` is `open` or `message`. Delivery is queued and retried on WP-Cron (`clanbite_challenge_thread_send`, seven tries). A message is only taken for a thread this site already has with that site and team, and a team that took no part in the challenge is told nothing. A team named in a challenge must confirm it was theirs before replying.
- **Blocks.** `Challenge_Blocks::is_blocked( $team, $peer_site, $peer_team )` is checked for new challenges and for every incoming message; a blocked sender gets an ordinary answer and nothing is stored. Filter `clanbite_challenge_sender_blocked`.
- **REST (captains only).** `GET clanbite/v1/teams/{team}/threads`, `GET|DELETE challenge-threads/{id}`, `POST challenge-threads/{id}/messages` (JSON, or multipart with `files[]`), `/outcome`, `/confirm`, `/block`, `GET teams/{team}/thread-blocks`, `DELETE teams/{team}/thread-blocks/{id}`.
- **Hooks.** Actions `clanbite_challenge_thread_message_added`, `clanbite_challenge_thread_agreed`, `clanbite_challenge_thread_delivery`, `clanbite_challenge_blocked`; filters `clanbite_challenge_thread_outbound_payload`, `clanbite_challenge_thread_accept_site`, `clanbite_challenge_thread_rate_limit`, `clanbite_challenge_thread_site_rate_limit`, `clanbite_challenge_thread_poll_seconds`. Browser actions `clanbite.challengeThreads.*`.
- **Privacy.** Messages are included in WordPress's export and erase tools (`Challenge_Thread_Privacy`).
- **Match page.** Block `clanbite/match-arrangements` shows `clanbite_match_host_side` and `clanbite_match_agreed_details` and, for a captain of one of the teams, a link to the conversation (`Challenge_Threads::by_match()`).
- **Declining.** A declined challenge allows its challenged team one text note (`Challenge_Threads::reason_allowed()`), and the notification's Decline action redirects to the conversation.
- **Tab count.** The Messages label carries `Challenge_Threads::unread_total()` through the `clanbite_team_subpages` filter.

## Sport profiles (1.14.0, built-in sports 1.16.0)

`clanbite_register_sport( $slug, $args )` on the `clanbite_register_sports` action describes how matches work in a sport or game: the word for a part of a match (`period`), the live scorer's buttons (`actions`, each a `score` or `info` event with an optional fixed `points`), league table points (`standings`), whether a match may end level (`draws`), and `modes`, `maps` and `rules` lists. The built-in `esports` profile is Clanbite's original behaviour. The site chooses one under Matches → Sport or game; a match can override it with the `clanbite_match_sport` meta. Every profile's actions are also match event types, so what one sport recorded stays readable after a site changes sport. `clanbite_get_active_sport( $match_id )`, `clanbite_sport_period_label()` and `clanbite_sport_allows_draws()` read it. Filters: `clanbite_sports`, `clanbite_active_sport`. Modes, maps and rules are stored on the profile now; showing and choosing them on a match is not built yet.

**Built-in sports (1.16.0).** Core registers football (soccer, futsal, American, Canadian, Australian rules and Gaelic as variations of one sport), rugby union, sevens and league, basketball, ice hockey, field hockey, handball, water polo, netball, American football, Australian rules, Gaelic games, lacrosse, baseball, softball, ultimate, floorball, and the set-based volleyball, beach volleyball, badminton, table tennis, squash, pickleball, tennis and padel, from `inc/data/sports.php` through `clanbite_builtin_sports()`, *before* the `clanbite_register_sports` action, so registering the same slug there replaces one (never `esports`). `esports` stays the default and the fallback. **A scorer button's `type` is a match event type for the whole site**, so two sports share a slug only when its label, kind and points are identical (`goal`, `yellow_card`); a "goal" worth something else gets its own (`gaelic_goal`, `afl_goal`). `php tests/php/sports.php` fails on a clash. Cricket and individual sports (golf, athletics) are not two-sided matches and are not included.

Profile arguments added in 1.16.0: `group` (`team`, `racket`; only the order of the settings list) and, inside `standings`, `bonus` (declarative rules: `{ type: 'event_count', event: 'try', min: 4, points: 1 }` and `{ type: 'loss_margin', max: 7, points: 1 }`), `points_by_score` (a map such as `'3-2' => 2` that replaces win, draw and loss for a score it names), `tiebreakers` (`difference`, `for`; they separate teams level on points before the win rate) and `columns` (which of `for`, `against`, `difference`, `bonus` a league table shows when the block says "let the sport decide"). A sport that uses any of them builds its league table **from finished matches** (`clanbite_matches_standings_use_matches` to keep the stored record), because bonus points and points for and against need each match; the "four tries" count comes from one batched query of official, un-voided events (`clanbite_matches_event_counts()`).

**A sport, then its variation (1.16.0).** People choose a sport and then its variation: Rugby, then Union, Sevens or League. A profile is still one registered slug (nothing stored changes: `clanbite_matches_settings['sport']`, `clanbite_match_sport` and a game's sport are all that slug); the grouping comes from three optional profile arguments, `family` (the sport this is a variation of), `family_label` (its name) and `variation` (the short name within it). A profile with no `family` is a sport of its own with one variation, and the variation step is hidden. `clanbite_get_sport_groups()` returns the result, ordered esports first, then sports by group and name, with a sport's variations in the order they were registered. The Matches setting and the game editor use it through the generic `grouped_select` admin field type (`'type' => 'grouped_select', 'groups' => array( slug => array( 'label', 'options' => array( value => label ) ) )`: two linked selects, one saved value, and an `<optgroup>` select in the plain-HTML fallback). An add-on that replaces a built-in sport replaces its whole profile, family included.

**Changing sport later (1.16.0).** A match with no sport of its own follows its game's sport, then the site's, each time it is read. That is right for a match still to be played, and wrong for one that has started, whose events add up by the sport's rules and whose league points come from them (a rugby match in progress would otherwise have its tries re-added as volleyball points when the site switched). So **a match is pinned to the sport it is played under** (`clanbite_pin_match_sport()`, the `clanbite_match_sport` meta) when its first official event arrives and when its result is recorded, and then keeps it. Upcoming matches keep following the site. League tables score each match by its own sport (`clanbite_matches_get_standings()` reads each match's sport; points set on the block itself still apply to every match). Upgrading pins matches that already started to the sport the site plays (`Maintenance::run_13()`: one set-based statement, skipping matches that have a sport or a game). A pinned sport that is no longer registered reads as esports. Test: `php tests/php/sport-switch.php`.

**How a match was decided (1.16.0).** A sport can play on when level: profile `overtime` (`label`, `minutes`) gives the scorer a "Start overtime" button, `shootout` (true) a tally of shootout goals for each side. Both are **derived from the event log** (the event types `overtime_start`, `shootout_goal`, `shootout_miss`; `Match_Events::score()` returns `decided` and `shootout` only for a match that was played on) and written by `write_score()` to `clanbite_match_decided` (`overtime` or `shootout`; absent means regulation) and `clanbite_match_shootout_home` / `_away`, so voiding an event takes them back. They are registered meta, locked with the score when result confirmation is on, and editable in the match editor for a result entered by hand. **The scoreboard stays level in a shootout**; `clanbite_match_winner_side( $match_id, $home, $away )` is the one place that names a winner (higher score, else the shootout's winner, else a draw), used for the recorded result (`winner_team_id` and `loser_team_id` follow a shootout), the card, results rows and league tables. A sport's `standings` may add `win_overtime`, `loss_overtime`, `win_shootout` and `loss_shootout` league points (ice hockey is 3-2-1-0); points set on the block itself still apply to every match. `clanbite_format_decided()` and `clanbite_match_decided_label()` give the words ("After overtime", "4–3 on penalties").

**Head-to-head and the match clock (1.16.0).** `tiebreakers` may list `head_to_head` among `difference` and `for`, in the order they should apply. `clanbite_matches_order_rows()` ranks by each key in turn, and head-to-head is a **mini league among the teams still level** (points won against each other), never a comparison of two teams at a time (not a consistent order when three are level). The clock of a sport with timed periods is **derived, never stored**: `Match_Events::clock( $events )` sums the stretches from a start or resume to a pause, the end of a period or full time. The feed's `clock` (`seconds`, `running`, `text`) lets the scorer and timeline tick it up between polls. Test: `php tests/php/match-decided.php`.

**Sports played as sets (1.16.0).** `scoring => { type: 'sets', best_of, points, win_by, cap, decider_points }` plays a match as sets. `Match_Events::score( $events, $sport )` stays a pure fold over the event log (voiding a point recomputes it): each tap adds a point to the set in play, the set closes by the rules, and the match when a side has won a majority. **The match's score (`clanbite_match_home_score` / `away_score`) is sets won**, so results, disputes, standings, sync and the feed need no change. The points of each finished set are kept in `clanbite_match_sets` (a JSON list of home and away pairs, sanitised, locked with the score when result confirmation is on), and `clanbite_match_set_scores()` only returns them while they agree with the score, so a hand-edited result never shows contradicting sets. Tennis and padel count games per set (a cap of 7 stands in for the tiebreak), not points within a game. A sport played as sets never allows a draw. The word "set" is also an old event *kind* (`set` replaces the whole score): the two are unrelated. Tests: `php tests/php/sport-standings.php`, `php tests/php/match-sets.php`.

## Competitions and seasons (1.16.0)

Which league or cup a match belongs to, and which season of it. `Competitions` (`inc/extensions/matches/class-competitions.php`) registers the non-public, hierarchical taxonomy `clanbite_competition` on `clanbite_match`: a top-level term is a competition ("Premiership"), its children are its seasons ("2026/27"). WordPress supplies the term screens, REST, cleanup and an indexed filter, so nothing lives outside its own tables. A match is given a term in the block editor's **Competitions** panel. One season per competition can carry the term meta `clanbite_competition_current` (a checkbox on the term's screen, saved by `Competitions::save_term()`, which clears the others), so a table can follow "the current season" without being edited each year.

`Competitions::resolve( $term_id, $current )` turns what a block chose into the term to filter by (a season, a competition, or a competition's current season; 0 for none or for a term that no longer exists) and `Competitions::tax_query( $term )` gives the `tax_query` (a competition includes its seasons). `clanbite_matches_get_results()` and `clanbite_matches_get_standings()` take `competition`; **a table limited to a competition is always built from its finished matches** (the record kept on a team profile cannot be scoped), and the 500-result window is then bounded by that term. The league table, Match results and Match list blocks have `competitionId` and `competitionCurrent` attributes and a shared editor control, `CompetitionControl` (`src/blocks/shared/competition-control.js`; the `competition` field type of `BlockFieldsEdit`).

**Privacy.** Only names are public. A term's post count includes matches the visitor may not see, so it is removed from REST answers (`rest_prepare_clanbite_competition`); which matches a visitor sees is still `viewer_can_see_match`, including in `wp/v2/clanbite_match?clanbite_competition=…`. Only people with `manage_categories` create terms or mark a season current. Test: `php tests/php/competitions.php`.

## Squads (1.16.0)

**A team's numbers and positions** are one JSON map in the team meta `clanbite_team_member_squad` (`user ID => { number, position }`), read with `Squad::roster( $team_id )` and saved with `Squad::save()` (current members only, a number 0 to 99 once per team, a position a sport registered; a position that was not sent is left alone; entries of people who leave are dropped on `clanbite_team_roster_updated`). Managers edit it in the **Squad** section of the team settings. A sport's profile may list `positions` (`key`, `label`, `short`, `number`; keys are unique across sports, as button types are) and a `squad` size (`starters`, `bench`); `clanbite_get_positions()` finds any position by key whichever sport is active.

**The squad for a match** is picked per side by that team's managers and kept in `clanbite_match_squad_home` / `_away` (`starters` and `bench`, each `{ user, number, position }`, a **snapshot** at selection so a number changed later never rewrites a match that was played, and `published`). `Match_Squad::save()` takes the side's lock, accepts only people on that team's roster, each once, each number once, positions of the match's own sport, and the sport's limits (filter `clanbite_match_squad_limits`); players newly in a published squad are notified (`matches.squad_selected`, reworded under Matches → Messages). `POST clanbite/v1/matches/{id}/squad/{side}` and `GET clanbite/v1/matches/{id}/squad` are the routes; **ids come from the address, never the body**. **A squad is private until published**: `Match_Squad::view( $match_id, $viewer )` is the only way one is read for display and applies both rules (the match must be visible to the viewer; an unpublished side is shown only to its own managers), so a block, a REST answer or an add-on cannot forget them. Names come from the player name component, with no photos; the filter `clanbite_match_squad_player_visible` lets a site hide a player. Actions `clanbite_match_squad_saved`, `clanbite_match_squad_published`, `clanbite_team_squad_saved`; browser actions `clanbite.matches.squadSaved` and `clanbite.matches.squadPublished`.

**Availability** is the match RSVP that already existed (`Event_Rsvp_Data_Access`, event type `match`); the picker shows each roster member's answer, and a stranger's reply never appears. The `clanbite/event-rsvp` block gained `onlyTeams` so the match templates ask only the players on the two teams. Blocks: `clanbite/match-squad` (the published squads), `clanbite/match-squad-editor` (managers only; prints nothing for anyone else) and `clanbite/team-squad` (the roster by position). Juniors' data protection is the site owner's responsibility. Test: `php tests/php/match-squads.php`.

## Games, game modes and maps (1.14.0)

A game is a `clanbite_game` post (`Games`, `inc/extensions/matches/class-games.php`), so it has a title, a featured image (its logo), an excerpt (its summary), content (its page), revisions and the Site Editor, with no custom screens. Its Clanbite details are post meta, edited in the **Game details** panel of the block editor (`src/clanbite-game-editor`): `clanbite_game_sport` (a sport profile), `clanbite_game_modes`, `clanbite_game_maps` and `clanbite_game_public`. Only people who can manage the site edit games (the post type has its own capability names, granted through `user_has_cap` to anyone with `manage_options`; **never map a post type's `edit_post` to `manage_options`**, because WordPress then treats `manage_options` as a meta capability and denies it everywhere).

Only a game with `clanbite_game_public` has a page, an archive entry, a sitemap entry or a public REST entry; any other answers 404 to people who cannot edit it, and is used only to describe teams, players and matches. Templates: `clanbite//single-clanbite_game` and `clanbite//archive-clanbite_game` (classic fallbacks in `templates/games/`), built from core blocks plus `clanbite/game-details` (rules, modes, maps), `clanbite/match-list`, `clanbite/team-list` and `clanbite/player-list`, which narrow to the game on its page by themselves. The address word is the Matches setting `games_slug` (the `games` area of `clanbite_url_slug_areas`).

There can be thousands of games, so nothing loads them all. `Games::search( $text, $limit )` and `GET clanbite/v1/games/search?q=` (signed-in people; `include=1,2` fetches by ID) find them as you type; the block editor control `GameControl` and the front-end picker `game-picker.js` use it.

- **Teams and players** list the games they play as repeated meta (`clanbite_team_game`, user meta `clanbite_player_game`, game IDs, at most 30). People search, add and remove right on the page, in the **Team games** and **Player games** blocks (captains edit their team's, a player only their own): `GET|POST teams/{team}/games`, `DELETE teams/{team}/games/{game}`, `GET|POST players/me/games`, `DELETE players/me/games/{game}`. `Games::for_team()`, `for_player()`, `add_own()`, `remove_own()`.
- **Matches** store `clanbite_match_game` (the game's ID), `clanbite_match_mode`, `clanbite_match_map`; the match editor finds the game by typing. A game's `sport` is the sport profile its matches play by unless the match sets `clanbite_match_sport`. `Games::for_match()`, `apply_to_match()`.
- **Lists** narrow to a game: the Team list, Player list and Match list blocks take a game in their settings (`sourceArgs.game`, `gameId`), the **Team filter** block (`?game=`, `?game_search=`, `?country=`) filters for visitors, and `clanbite_list_source_args` lets any filter form add to a list's settings before it is rendered and its load-more request signed.
- **Conversations** can propose and agree `game`, `mode` and `map`; a name is matched to this site's game by title, and a mode or map it does not have is kept as a plain agreed detail.
- **Requests.** Captains and players cannot create games; they ask: `POST teams/{team}/game-requests`, `POST players/me/game-requests` (kind `game`, `mode` or `map`; at most five waiting per person). The owner answers under Clanbite → Settings → Matches → Games (`GET admin/game-requests`, `POST admin/game-requests/{id}`); approving a game publishes it. Actions: `clanbite_game_requested`, `clanbite_game_request_decided`, `clanbite_own_game_added`, `clanbite_own_game_removed`. Browser actions: `clanbite.games.ownGameAdded`, `.ownGameRemoved`, `.requested`, `clanbite.matches.gameRequestDecided`.

## Realtime (1.14.0)

Instant delivery without tying a site to one service. `inc/realtime.php` is the contract; a **transport** (an adapter plugin) carries the messages. With no transport ready nothing is sent and every surface keeps polling, so a site behaves exactly as before.

- **Publish:** `clanbite_realtime_publish( $channels, $event, $data )` / `clanbite_realtime_publish_to_user( $user_id, $event, $data )`. Send only a signal and IDs (the payload is capped at 8 KB and never carries private text); the browser then re-reads what it may see over REST, so permission checks still apply. Returns false when nothing could be sent: never depend on delivery.
- **Channels:** `clanbite_register_realtime_channel( 'clanbite.{area}.{param}', array( 'public' | 'authorize' => fn( $user_id, $params, $channel ) ) )` on `clanbite_register_realtime_channels`. Core registers `clanbite.user.{user_id}`. **Clanbite decides who may listen** (`clanbite_realtime_user_can_subscribe()`, filter `clanbite_realtime_can_subscribe`); a transport must call it for every subscribe.
- **Transports:** `clanbite_register_realtime_transport( $id, array( 'label', 'is_ready', 'publish' => fn( $channels, $event, $data ): bool, 'client_handle', 'priority' ) )` on `clanbite_register_realtime_transports`. The browser half is a script (`client_handle`) that calls `window.clanbite.realtime.useConnection( { subscribe( channel, cb( event, data ) ) => unsubscribe, onStatus( cb( status ) ) } )`. Anyone can write one for WPSockets, Pusher, Ably, Mercure or their own server; core contains none. Filters: `clanbite_realtime_transport`, `clanbite_realtime_message`, `clanbite_realtime_client_config`; action `clanbite_realtime_published`.
- **Browser:** `clanbite_enqueue_realtime()` in a block's `render.php`, then `window.clanbite.realtime.subscribe( channel, cb )` / `.on( channel, event, cb )` / `.onStatus()` / `.connected`. Actions `clanbite.realtime.received` and `clanbite.realtime.statusChanged`, filter `clanbite.realtime.shouldDeliver`.
- **Live today:** the notification bell; points popups and avatar progress bars (`points` and `rank` events on the person's channel, from the Points and Ranks hooks, once per request); challenge conversations (`thread`, to both teams' captains) and the team nav's Messages count (`thread` and `unread`, re-read from `GET clanbite/v1/challenge-threads/unread`; reading a conversation signals `unread` only when the read position moves); the live match timeline (`clanbite.match.{id}`) and team feeds (`clanbite.team.{id}`); **avatars and covers** (`clanbite.profile.{type}.{id}`, public: the page reads the new address from `GET clanbite/v1/media/{type}/{id}/{kind}`); **online dots** (`clanbite.presence.{user_id}`: `online` carries the length of the visit so a dot runs out by itself, `offline` on sign-out; only people in the player's chosen audience may listen and nothing is sent for "only me"; server-drawn avatars only, feed and forum avatars read the state when they load). Add-ons add their own: Social Kit (`clanbite.social.post.{id}`, other people's reactions and comments), Support Desk (`clanbite.ticket.{id}`, and `clanbite.staff.ticket.{id}` for internal notes). Each surface subscribes, checks at once on a signal, and while the connection is up polls only once a minute as a safety net. Guests have no channel and keep polling.
- **Player names:** `clanbite_get_player_name( $user, array( 'context' => … ) )` and `clanbite_render_player_name()` are the only way Clanbite and its add-ons produce a name. Filter `clanbite_player_name` (or `clanbite_player_name_{context}`) to change names everywhere; the component is also registered as `player-name`.
- **Dates, times, teams and groups:** `clanbite_format_time()` / `clanbite_render_time()` (filter `clanbite_time_text`), `clanbite_get_team_name()` / `clanbite_get_team_url()` / `clanbite_render_team_name()` (filters `clanbite_team_name`, `clanbite_team_url`) and, in Social Kit, `clanbite_social_kit_group_name()` (filter `clanbite_group_name`) are the only way Clanbite and its add-ons show a date, a team or a group. Registered as the `time`, `team-name` components.
- **Allowed HTML, numbers, empty states, confirmation and requests:** `clanbite_allowed_html( $context )` (filter `clanbite_allowed_html`), `clanbite_format_number()` (`clanbite_number_text`), `clanbite_render_empty_state()` (`clanbite_empty_state_text`, `clanbite_empty_state_html`), `window.clanbite.confirm()` (`clanbite.confirm.options`) and `wp.apiFetch()` with Clanbite's middleware (`clanbite.api.request`, `clanbite.api.responded`, `clanbite.api.failed`) are the one way Clanbite and its add-ons do each of these.
- **Guest challenges:** signed-out visitors can challenge a team (nonce plus a per-visitor hourly limit, counted per IPv6 /64). A team can turn this off itself (`clanbite_team_accept_guest_challenges` meta, `clanbite_team_accepts_guest_challenges( $team_id )`); the Challenge button then shows a sign-in link to visitors. Return false from `clanbite_team_challenge_guest_allowed( $allowed, $team_id, $request )` to turn them off for a team or the whole site, or to refuse a request that fails your spam check.
- **Typing indicators:** `clanbite.typing.bind( { root, fields, channel( field ), status( channel ) } )` shows "Sam is typing…" for any text field. Register the channel with `'typing' => true`; the browser only says "I am typing" to `POST clanbite/v1/realtime/typing`, which checks `clanbite_realtime_user_can_type()` (filter `clanbite_realtime_can_type`), stamps the real name on the server (a name can never be forged), holds signals to one per two seconds and publishes `typing` on the channel. Used by challenge conversations (`clanbite.thread.{id}`), the feed's comment box and the forums' reply box. Needs `clanbite_enqueue_typing()`; nothing is sent or shown without a transport.
- **Refresh prompt:** `clanbite.liveRefresh.prompt( key, detail, { message, actionLabel, onAction } )` shows the shared popup once per key from any script (Forums and the home feed use it for new replies and new posts); for a page that cannot redraw itself, print `<span hidden data-clanbite-live-channel="…" data-clanbite-live-event="…" data-clanbite-live-message="…"></span>` and call `clanbite_enqueue_live_refresh()`; `clanbite.liveRefresh` then shows one shared popup with a Refresh button when someone else triggers the event (filter `clanbite.liveRefresh.shouldPrompt`, action `clanbite.liveRefresh.prompted`).
- To add a surface: register a channel (access rule included), publish a signal, subscribe with the client, and keep the polling fallback.
- Test: `php tests/php/realtime.php`.

