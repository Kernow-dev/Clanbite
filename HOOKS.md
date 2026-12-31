# clanbite hook reference

> **Generated file: do not edit.** Source of truth is the docblock above each `apply_filters()` / `do_action()` call
> (and the JSDoc above each `wp.hooks` call). Edit that, then run `php scripts/generate-hooks-doc.php`.
> `php scripts/generate-hooks-doc.php --check` fails when this file is stale.

**611 PHP hooks and 96 JavaScript hooks**.

Dynamic hook names use placeholders: `{type}`, `{context}`, `{slug}`… stand for the value that is substituted at run time.

## Contents

- [Admin](#admin) (12)
- [Avatars](#avatars) (43)
- [Events](#events) (25)
- [Extensions](#extensions) (27)
- [General](#general) (170)
- [Matches](#matches) (77)
- [Notifications](#notifications) (21)
- [Players](#players) (109)
- [Profile sub-pages and groups](#profile-sub-pages-and-groups) (14)
- [Teams](#teams) (113)
- [JavaScript hooks](#javascript-hooks) (96)

## Admin

#### `clanbite_admin_icon_packs`

*Filter* · `inc/admin/class-admin-rest.php`

Filters the icon packs offered by the admin icon picker.

Packs from the Points and Ranks companions are merged in afterwards and deduplicated by pack id.

| Parameter | Type | Description |
| --- | --- | --- |
| `$packs` | `array<int, array<string, mixed>>` | Icon pack definitions, each with an `id`. Return a list, not an associative array. |

#### `clanbite_admin_icon_picker_i18n`

*Filter* · `inc/admin/class-admin-rest.php`

Filters the translated UI strings passed to the admin icon picker.

| Parameter | Type | Description |
| --- | --- | --- |
| `$icon_picker_i18n` | `array<string, string>` | Label map (for example `clear`). |

#### `clanbite_admin_infer_icon_pack_scope`

*Filter* · `inc/admin/class-admin-rest.php`

Filter: `clanbite_admin_infer_icon_pack_scope` — default `all` when a pack row has no `scope`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$scope` | `string` | Default scope. |
| `$id` | `string` | Sanitized pack id. |

#### `clanbite_admin_rest_bootstrap`

*Filter* · `inc/admin/class-admin-rest.php`

Filter: `clanbite_admin_rest_bootstrap` — full payload for `GET clanbite/v1/admin/bootstrap`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array<string, mixed>` | Bootstrap body (`tabs`, `values`, `extensions`, …). |
| `$loader` | `Loader` | Extension loader instance. |

#### `clanbite_admin_rest_manage_capability`

*Filter* · `inc/admin/class-admin-rest.php`

Filter: `clanbite_admin_rest_manage_capability` — primitive capability required for `clanbite/v1/admin/*` routes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$capability` | `string` | Default `manage_options`. |

*Also fired in:* `inc/extensions/matches/class-games.php`, `inc/extensions/matches/class-match-events-rest.php`, `inc/steam/class-steam-admin-screen.php`

#### `clanbite_admin_rest_settings_registry`

*Filter* · `inc/admin/class-admin-settings.php`

Filter: `clanbite_admin_rest_settings_registry`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `array<string, Abstract_Settings>` | Option key => handler. |
| `$loader` | `Loader` | Extension loader. |

#### `clanbite_admin_rest_sub_tabs`

*Filter* · `inc/admin/class-admin-rest.php`

Filter: `clanbite_admin_rest_sub_tabs` — sub-navigation entries for one tab of Clanbite → Settings.

Runs once per tab (any type). Append arrays with `id`, `label`, `slotId` and optionally `capability`
(default `manage_options`) and `priority` (default 10). Prefer `clanbite_register_admin_sub_tab()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sub_tabs` | `array<int, array<string, mixed>>` | Entries registered so far for this tab. |
| `$tab_id` | `string` | Tab id (`general`, `extensions`, `core-groups`, `ext-{slug}`, or an integration tab id). |
| `$tab` | `array<string, mixed>` | The tab descriptor. |

**Since:** 1.4.0

#### `clanbite_admin_rest_tabs`

*Filter* · `inc/admin/class-admin-rest.php`

Filter: `clanbite_admin_rest_tabs`.

Tabs may carry `settingsLabel` (label of the tab's own sub-navigation entry; default "Settings"). Add sub-navigation
entries with `clanbite_register_admin_sub_tab()` or the `clanbite_admin_rest_sub_tabs` filter instead of editing `subTabs` here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$tabs` | `array<int, array<string, mixed>>` | Tab descriptors (`type`: `general`\|`extensions`\|`extension`\|`integration`). |
| `$loader` | `Loader` | Extension loader. |

#### `clanbite_extension_capabilities`

*Filter* · `inc/admin/class-admin-rest.php`

Filter: `clanbite_extension_capabilities` — optional capability hints for an extension row in admin bootstrap JSON.

Use associative keys meaningful to your integration (e.g. `manage`, `configure`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$capabilities` | `array<string, mixed>` | Default empty; merged keys surface on the extension row as `capabilities`. |
| `$slug` | `string` | Extension slug. |
| `$extension` | `Skeleton` | Extension instance. |

#### `clanbite_getting_started_steps`

*Filter* · `inc/admin/class-getting-started.php`

Filters the "getting started" steps shown on the Clanbite screens.

| Parameter | Type | Description |
| --- | --- | --- |
| `$steps` | `array<int, array{id: string, label: string, hint: string, url: string, done: bool}>` | Steps in order. |

**Since:** 1.16.0

#### `clanbite_login_redirect_url`

*Filter* · `inc/admin/class-general-settings.php`

Filters where a member is sent after a plain sign-in.

Return an empty string to keep the WordPress default (the dashboard). The destination must be on this site or an allowed
redirect host: WordPress passes it through `wp_safe_redirect()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Destination chosen in the settings (empty for "Dashboard"). |
| `$user` | `\WP_User` | Signed-in user. |
| `$mode` | `string` | Setting value: `dashboard`, `home` or `custom`. |

**Since:** 1.6.0

#### `clanbite_validate_installed_extensions`

*Filter* · `inc/admin/class-admin-rest.php`

Filters the extension slugs that will be saved after the admin Extensions screen validates the request.

| Parameter | Type | Description |
| --- | --- | --- |
| `$new` | `array<int,    string>` | Validated slugs that will be stored. |
| `$requested` | `array<int,    string>` | Slugs the admin requested. |
| `$available` | `array<string, \Kernowdev\Clanbite\Extensions\Skeleton>` | Registered extensions keyed by slug. |

## Avatars

#### `clanbite_after_avatar_inner`

*Action* · `inc/avatar-helpers.php`

Action: After avatar inner content.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array` | Avatar arguments. |

#### `clanbite_after_{type}_avatar_inner`

*Action* · `inc/avatar-helpers.php`

Fires after the inner markup of a type-specific avatar.

Type-specific variant of `clanbite_after_avatar_inner`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_avatar_alt_text`

*Filter* · `inc/avatar-helpers.php`

Filter avatar alt text.

| Parameter | Type | Description |
| --- | --- | --- |
| `$alt` | `string` | Alt text. |
| `$type` | `string` | Entity type. |
| `$id` | `int` | Entity ID. |

#### `clanbite_avatar_args`

*Filter* · `inc/avatar-helpers.php`

Filters an avatar's arguments before it is built, in both render modes.

Use it to add context for the other `clanbite_avatar_*` filters or to change how one avatar renders, for example to force a
smaller size in a surface you own. Keep the keys documented on `clanbite_render_avatar()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Avatar arguments including `type`, `id`, `size`, `context`, `viewer_id`, `is_viewer`, `object_type`, `object_id`, `extension` and `context_data`. |

#### `clanbite_avatar_badge`

*Filter* · `inc/avatar-helpers.php`

Filters the XP ring / rank badge data of an avatar.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array<string, mixed>` | Keys `show_progress`, `progress` (0-100), `show_badge`, `level`, `level_text`, `label`, `icon_url`. |
| `$type` | `string` | Avatar type (`player`, `team`, `group`). |
| `$id` | `int` | Entity ID. |

#### `clanbite_avatar_classes`

*Filter* · `inc/avatar-helpers.php`

Filter avatar container classes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `array` | CSS classes. |
| `$args` | `array` | Avatar arguments (includes 'context' key). |

#### `clanbite_avatar_classes_{context}`

*Filter* · `inc/avatar-helpers.php`

Filters the avatar CSS classes for one context (for example `forum`, `social_feed`).

Context-specific variant of `clanbite_avatar_classes`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `string[]` | CSS classes. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_avatar_data`

*Filter* · `inc/avatar-helpers.php`

Filters the resolved avatar data (shape, ring and badge visibility) for every avatar.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array<string, mixed>` | Resolved data: `shape`, `show_ring`, `show_badge`, and in static mode `badge`. |
| `$args` | `array<string, mixed>` | Render arguments (`type`, `id`, `size`, `context`, `mode`, …). |

#### `clanbite_avatar_data_{context}`

*Filter* · `inc/avatar-helpers.php`

Filters the resolved avatar data for one context (for example `forum`, `social_feed`, `user_nav`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array<string, mixed>` | Resolved data: `shape`, `show_ring`, `show_badge`, and in static mode `badge`. |
| `$args` | `array<string, mixed>` | Render arguments (`type`, `id`, `size`, `context`, `mode`, …). |

#### `clanbite_avatar_html`

*Filter* · `inc/avatar-helpers.php`

Filter the complete avatar HTML output.

This is the main filter point for customizing avatar rendering.
Third-party developers should use this filter to customize ALL avatars
across the site in one place.

| Parameter | Type | Description |
| --- | --- | --- |
| `$output` | `string` | Avatar HTML markup. |
| `$args` | `array` | Avatar arguments (includes 'context' key for targeting specific locations). |

#### `clanbite_avatar_html_{context}`

*Filter* · `inc/avatar-helpers.php`

Filters the avatar HTML for one context.

Context-specific variant of `clanbite_avatar_html`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$output` | `string` | Avatar markup. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_avatar_img_attributes`

*Filter* · `inc/avatar-helpers.php`

Filter avatar image attributes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$img_attrs` | `array` | Image attributes. |
| `$args` | `array` | Avatar arguments (includes 'context' key). |

#### `clanbite_avatar_img_attributes_{context}`

*Filter* · `inc/avatar-helpers.php`

Filters the avatar `<img>` attributes for one context.

Context-specific variant of `clanbite_avatar_img_attributes`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$img_attrs` | `array<string, string\|bool>` | Attribute map. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_avatar_interactivity_classes`

*Filter* · `inc/avatar-helpers.php`

Filter avatar classes for Interactivity API contexts.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `array` | CSS classes. |
| `$args` | `array` | Avatar arguments. |

#### `clanbite_avatar_interactivity_classes_{context}`

*Filter* · `inc/avatar-helpers.php`

Filters the Interactivity-API avatar CSS classes for one context.

Context-specific variant of `clanbite_avatar_interactivity_classes`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `string[]` | CSS classes. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, …); see `clanbite_render_avatar_for_interactivity()`. |

#### `clanbite_avatar_interactivity_content`

*Action* · `inc/avatar-helpers.php`

Action: Add custom content to Interactivity API avatars.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array` | Avatar arguments. |

#### `clanbite_avatar_interactivity_content_{context}`

*Action* · `inc/avatar-helpers.php`

Fires to add content inside an Interactivity-API avatar for one context.

Context-specific variant of `clanbite_avatar_interactivity_content`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, …); see `clanbite_render_avatar_for_interactivity()`. |

#### `clanbite_avatar_interactivity_html`

*Filter* · `inc/avatar-helpers.php`

Filter the complete Interactivity API avatar HTML.

| Parameter | Type | Description |
| --- | --- | --- |
| `$output` | `string` | Avatar HTML markup. |
| `$args` | `array` | Avatar arguments. |

#### `clanbite_avatar_interactivity_html_{context}`

*Filter* · `inc/avatar-helpers.php`

Filters the Interactivity-API avatar HTML for one context.

Context-specific variant of `clanbite_avatar_interactivity_html`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$output` | `string` | Avatar markup. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, …); see `clanbite_render_avatar_for_interactivity()`. |

#### `clanbite_avatar_interactivity_img_attributes`

*Filter* · `inc/avatar-helpers.php`

Filter image attributes for Interactivity API contexts.

| Parameter | Type | Description |
| --- | --- | --- |
| `$img_attrs` | `array` | Image attributes. |
| `$args` | `array` | Avatar arguments. |

#### `clanbite_avatar_interactivity_img_attributes_{context}`

*Filter* · `inc/avatar-helpers.php`

Filters the Interactivity-API avatar `<img>` attributes for one context.

Context-specific variant of `clanbite_avatar_interactivity_img_attributes`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$img_attrs` | `array<string, string\|bool>` | Attribute map. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, …); see `clanbite_render_avatar_for_interactivity()`. |

#### `clanbite_avatar_overlays`

*Action* · `inc/avatar-helpers.php`

Action: After avatar overlays.

Use this to add custom overlays (badges, status indicators, etc.).

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array` | Avatar arguments (includes 'context' key). |

#### `clanbite_avatar_overlays_{context}`

*Action* · `inc/avatar-helpers.php`

Fires when overlays (badges, status) are rendered for an avatar in one context.

Context-specific variant of `clanbite_avatar_overlays`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_avatar_profile_url`

*Filter* · `inc/avatar-helpers.php`

Filter profile URL.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Profile URL. |
| `$type` | `string` | Entity type. |
| `$id` | `int` | Entity ID. |

#### `clanbite_avatar_progress_demo_value`

*Filter* · `inc/avatar-helpers.php`

Filters a fixed progress value to draw when no real rank progress is available.

By default no XP ring is drawn unless a Ranks ladder has "Show progress on avatar" enabled. Return an integer from 0
to 100 to force a ring, for example while styling it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$demo` | `int\|null` | Progress percentage, or null to render nothing (default). |
| `$user_id` | `int` | User ID the avatar belongs to. |

#### `clanbite_avatar_url`

*Filter* · `inc/avatar-helpers.php`

Filter avatar URL.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Avatar URL. |
| `$type` | `string` | Entity type. |
| `$id` | `int` | Entity ID. |
| `$size` | `string` | Size. |
| `$context` | `string` | Context. |

#### `clanbite_before_avatar_inner`

*Action* · `inc/avatar-helpers.php`

Action: Before avatar inner content.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array` | Avatar arguments. |

#### `clanbite_before_{type}_avatar_inner`

*Action* · `inc/avatar-helpers.php`

Fires before the inner markup of a type-specific avatar.

Type-specific variant of `clanbite_before_avatar_inner`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_country_display_html`

*Filter* · `inc/functions-country-flags.php`

Filter full inner HTML for country blocks (flag + text layout).

| Parameter | Type | Description |
| --- | --- | --- |
| `$inner` | `string` | Built HTML. |
| `$attributes` | `array<string, mixed>` | Block attributes. |
| `$code` | `string` | Raw storage code. |
| `$label` | `string` | Resolved display label. |
| `$entity` | `string` | `team` or `player`. |
| `$block_name` | `string` | Block name. |
| `$block` | `\WP_Block\|null` | Block instance. |

#### `clanbite_country_flag_asset_slug`

*Filter* · `inc/functions-country-flags.php`

Filters the file slug used to find the bundled SVG flag for a country.

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | Lowercased file slug. |
| `$normalized_code` | `string` | Normalized country code. |
| `$context` | `array<string, mixed>` | Rendering context. |

#### `clanbite_country_flag_file_path`

*Filter* · `inc/functions-country-flags.php`

Filter resolved flag SVG path on disk.

| Parameter | Type | Description |
| --- | --- | --- |
| `$path` | `string` | Absolute path or empty. |
| `$normalized_code` | `string` | Normalized country code. |
| `$context` | `array` | Arbitrary context: `entity`, `block_name`, `block`, etc. |

#### `clanbite_country_flag_html`

*Filter* · `inc/functions-country-flags.php`

Replace default flag markup entirely. Return non-empty HTML to skip the default &lt;img&gt;.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Empty string by default. |
| `$context` | `array` | Keys: `code`, `alt`, plus passthrough from the caller. |

#### `clanbite_country_flag_img_html`

*Filter* · `inc/functions-country-flags.php`

Filter the default flag &lt;img&gt; HTML after it is built.

| Parameter | Type | Description |
| --- | --- | --- |
| `$img` | `string` | Full img element string. |
| `$context` | `array` | Same as `clanbite_country_flag_html`. |

#### `clanbite_country_flag_slug_aliases`

*Filter* · `inc/functions-country-flags.php`

Map ISO codes to an existing Flagpack filename when alpha-2 SVG is absent.

| Parameter | Type | Description |
| --- | --- | --- |
| `$aliases` | `array<string, string>` | Uppercase code => lowercase slug (no `.svg`). |
| `$normalized_code` | `string` | Requested code. |
| `$context` | `array<string, mixed>` | Optional context. |

#### `clanbite_country_flag_url`

*Filter* · `inc/functions-country-flags.php`

Filter flag asset URL (CDN, different bundle, or empty to hide default file-based URL).

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Default URL from bundled assets. |
| `$normalized_code` | `string` | Normalized country code. |
| `$url_context` | `array` | Includes `slug` plus `entity`, `block_name`, `block`, `attributes`. |

#### `clanbite_default_avatar_url`

*Filter* · `inc/avatar-helpers.php`

Filter default avatar URL.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Default URL. |
| `$type` | `string` | Entity type. |

#### `clanbite_groups_get_avatar_alt`

*Filter* · `inc/avatar-helpers.php`

Resolves the alt text for a group's avatar.

Core ships no group implementation; the plugin that owns `clanbite_group` should return the text here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$alt` | `string` | Alt text (empty by default). |
| `$id` | `int` | Group ID. |

#### `clanbite_groups_get_display_avatar`

*Filter* · `inc/avatar-helpers.php`

Resolves a group's avatar URL.

Core ships no group implementation; the plugin that owns `clanbite_group` should return the URL here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Avatar URL (empty by default). |
| `$id` | `int` | Group ID. |
| `$size` | `string\|int[]` | Image size slug or dimensions. |
| `$context` | `string` | Rendering context. |

#### `clanbite_groups_get_profile_url`

*Filter* · `inc/avatar-helpers.php`

Resolves a group's profile URL for avatar links.

Core ships no group implementation; the plugin that owns `clanbite_group` should return the URL here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Profile URL (empty by default). |
| `$id` | `int` | Group ID. |

#### `clanbite_{type}_avatar_classes`

*Filter* · `inc/avatar-helpers.php`

Filters the avatar CSS classes for one entity type (`player`, `team`, `group`).

Type-specific variant of `clanbite_avatar_classes`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `string[]` | CSS classes. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_{type}_avatar_data`

*Filter* · `inc/avatar-helpers.php`

Filters the resolved avatar data for one entity type (`player`, `team`, `group`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array<string, mixed>` | Resolved data: `shape`, `show_ring`, `show_badge`, and in static mode `badge`. |
| `$args` | `array<string, mixed>` | Render arguments (`type`, `id`, `size`, `context`, `mode`, …). |

#### `clanbite_{type}_avatar_html`

*Filter* · `inc/avatar-helpers.php`

Filters the avatar HTML for one entity type (`player`, `team`, `group`).

Type-specific variant of `clanbite_avatar_html`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$output` | `string` | Avatar markup. |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

#### `clanbite_{type}_avatar_overlays`

*Action* · `inc/avatar-helpers.php`

Fires when overlays (badges, status) are rendered for a type-specific avatar.

Type-specific variant of `clanbite_avatar_overlays`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Avatar arguments (`type`, `id`, `size`, `context`, `shape`, …); see `clanbite_render_avatar()`. |

## Events

#### `clanbite_event_attendees_visibility`

*Filter* · `inc/events/class-events.php`

Filter attendee visibility for an event.

| Parameter | Type | Description |
| --- | --- | --- |
| `$visibility` | `string` | `public` or `hidden`. |
| `$event_type` | `string` | Event type slug. |
| `$event_id` | `int` | Event ID. |

#### `clanbite_event_calendar_create_url`

*Filter* · `src/blocks/events/event-calendar/render.php`

Filter calendar “add event” link (team/group).

| Parameter | Type | Description |
| --- | --- | --- |
| `$create_url` | `string` | URL or empty. |
| `$scope_api` | `string` | `team`, `group`, or `player`. |
| `$team_id` | `int` | Team ID when applicable. |
| `$group_id` | `int` | Group ID when applicable. |

#### `clanbite_event_can_view_attendees`

*Filter* · `inc/events/class-event-rsvp-rest-controller.php`

Filter whether attendee list can be viewed.

Use this to allow team members/admins to see attendee lists even when
the event is set to `hidden`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can_view_attendees` | `bool` | Whether attendee list can be viewed. |
| `$event_type` | `string` | Event type slug. |
| `$event_id` | `int` | Event ID. |
| `$viewer_id` | `int` | Viewer user ID (0 for anon). |

#### `clanbite_event_member_outreach_completed`

*Action* · `inc/events/class-event-member-outreach.php`

Fires after event member outreach runs for a `clanbite_event`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$event_id` | `int` | Event post ID. |
| `$mode` | `string` | Outreach mode. |
| `$result` | `array<string, mixed>` | `notified`, `rsvp_set`, `skipped` counts. |

#### `clanbite_event_member_outreach_user_ids`

*Filter* · `inc/events/class-event-member-outreach.php`

Filter user IDs included in event member outreach (notifications / tentative RSVPs).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_ids` | `list<int>` | User IDs. |
| `$event_id` | `int` | `clanbite_event` post ID. |
| `$scope` | `string` | `clanbite_event_scope` meta (`team` or `group`). |
| `$team_id` | `int` | Team post ID when scope is team. |
| `$group_id` | `int` | Group object ID when scope is group. |
| `$mode` | `string` | Outreach mode (`none`, `notify`, `rsvp_tentative`). |

#### `clanbite_event_post_viewer_can_see`

*Filter* · `inc/events/class-event-permissions.php`

Filter whether a viewer can see a published `clanbite_event`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether the viewer can see the event. |
| `$post` | `\WP_Post` | Event post. |
| `$viewer_id` | `int` | Viewer user ID. |

#### `clanbite_event_rsvp_updated`

*Action* · `inc/events/class-event-rsvp-data-access.php`

Fires when a user's RSVP changes for an event.

Third-party extensions can hook this (e.g. activity feeds).

| Parameter | Type | Description |
| --- | --- | --- |
| `$event_type` | `string` | Event type slug. |
| `$event_id` | `int` | Event ID. |
| `$user_id` | `int` | User ID. |
| `$new_status` | `string` | New RSVP status. |
| `$old_status` | `string\|null` | Old RSVP status (null when first set). |

#### `clanbite_event_user_can_manage`

*Filter* · `inc/events/class-event-permissions.php`

Filter whether a user can manage a `clanbite_event`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether the user can manage. |
| `$post_id` | `int` | Event post ID. |
| `$user_id` | `int` | User ID. |

#### `clanbite_event_viewer_can_see`

*Filter* · `inc/events/class-events.php`

Filter whether the viewer can see an event.

Use this to enforce visibility rules for custom event types (e.g. Groups).

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether the viewer can see the event. |
| `$event_type` | `string` | Event type slug. |
| `$event_id` | `int` | Event ID. |
| `$viewer_id` | `int` | Viewer user ID (0 for anon). |

#### `clanbite_events_block_team_id`

*Filter* · `inc/extensions/events/functions.php`

Filters the team an events block shows events for.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID, 0 when none could be worked out. |
| `$chosen` | `int` | Team ID set in the block, 0 for none. |
| `$block` | `\WP_Block\|null` | The block. |

**Since:** 1.16.0

#### `clanbite_events_extension_active`

*Filter* · `inc/extensions/events/functions.php`

Filter whether the Events extension is considered active.

| Parameter | Type | Description |
| --- | --- | --- |
| `$active` | `bool` | True when `clanbite_events` is in the installed-extensions option. |

#### `clanbite_events_player_calendar_group_ids`

*Filter* · `inc/events/functions.php`

Filter group IDs included in a player’s merged event calendar REST query.

| Parameter | Type | Description |
| --- | --- | --- |
| `$group_ids` | `int[]` | Group post IDs (empty by default). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_events_player_calendar_team_ids`

*Filter* · `inc/events/functions.php`

Filter team IDs included in a player’s merged event calendar REST query.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_ids` | `int[]` | Team post IDs. |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_events_rest_default_per_page_paginated`

*Filter* · `inc/events/functions.php`

Filter default page size for paginated event list queries (no calendar window).

| Parameter | Type | Description |
| --- | --- | --- |
| `$default` | `int` | Default per_page before clamping to the paginated max. |

#### `clanbite_events_rest_default_per_page_range`

*Filter* · `inc/events/functions.php`

Filter default page size for ranged event queries (calendar SSR + `fetchEvents`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$default` | `int` | Default per_page before request clamping. |

#### `clanbite_events_rest_max_per_page_paginated`

*Filter* · `inc/events/functions.php`

Filter maximum page size for paginated event list queries.

| Parameter | Type | Description |
| --- | --- | --- |
| `$max` | `int` | Upper bound for `per_page` when no start/end window is set. |

#### `clanbite_events_rest_max_per_page_range`

*Filter* · `inc/events/functions.php`

Filter maximum page size for ranged event queries.

| Parameter | Type | Description |
| --- | --- | --- |
| `$max` | `int` | Upper bound for `per_page` when a start/end window is set. |

#### `clanbite_events_rest_visibility_scan_limit`

*Filter* · `inc/events/class-event-entity-rest-controller.php`

Filters how many matching events a list request checks, in the requested order, before paging.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 1000. |

**Since:** 1.7.0

#### `clanbite_group_event_member_user_ids`

*Filter* · `inc/events/class-event-member-outreach.php`

Provide WordPress user IDs for members of a group-scoped event’s roster.

Core leaves this empty; a `clanbite_group` integration should filter and return IDs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_ids` | `int[]` | Default empty. |
| `$group_id` | `int` | Group object ID. |

#### `clanbite_group_events_create_url`

*Filter* · `src/blocks/events/event-calendar/render.php`

Filter URL for “add event” from the group event calendar (extension-defined).

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | URL or empty. |
| `$group_id` | `int` | Group post ID. |

#### `clanbite_groups_feature_active`

*Filter* · `inc/events/functions.php`

Filter whether group-scoped events may appear in a player’s merged calendar.

Default: true when the `clanbite_group` post type is registered (group product active).

| Parameter | Type | Description |
| --- | --- | --- |
| `$active` | `bool` | Whether group events are included. |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_event_invitees`

*Filter* · `inc/events/functions.php`

Filters who can be invited to a player event.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `int[]` | Friend user IDs that will be invited. |
| `$event_id` | `int` | Event post ID. |
| `$owner_id` | `int` | Owner user ID. |

#### `clanbite_player_event_invites_saved`

*Action* · `inc/events/functions.php`

Fires after the invitations on a player event were saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$event_id` | `int` | Event post ID. |
| `$invited` | `int[]` | Everyone now invited. |
| `$added` | `int[]` | Newly invited just now. |

#### `clanbite_player_event_viewer_can_see`

*Filter* · `inc/events/class-event-permissions.php`

Filter whether a viewer can see a player-owned event.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether the viewer can see the event. |
| `$post` | `\WP_Post` | Event post. |
| `$viewer_id` | `int` | Viewer user ID (0 for guests). |
| `$visibility` | `string` | `public`, `friends` or `only_me`. |

#### `clanbite_player_events_enabled`

*Filter* · `inc/events/functions.php`

Filters whether players can create their own events.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default: events are globally enabled. |

## Extensions

#### `clanbite_can_install_{slug}_extension`

*Filter* · `inc/extensions/class-extension-skeleton.php`

Allows more specific checks to run to determine if an extension can be installed or ran.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can_install` | `bool` | Current install status (core version, then requires satisfied against `$installed_slugs`). |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_core_bundled_extension_slugs`

*Filter* · `inc/extensions/class-extension-loader.php`

Filter slugs treated as shipped with the core Clanbite plugin (not separate first-party add-ons).

| Parameter | Type | Description |
| --- | --- | --- |
| `$slugs` | `list<string>` | Default: `clanbite_players`, `clanbite_notifications`, `clanbite_teams`, `clanbite_matches`, `clanbite_events`, `clanbite_steam`. |

#### `clanbite_extension_block_directories`

*Filter* · `inc/extensions/class-extension-skeleton.php`

Filter block directories for all extensions.

| Parameter | Type | Description |
| --- | --- | --- |
| `$block_directories` | `array<int, string>` | Block directories. |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_data_store`

*Filter* · `inc/extensions/class-extension-skeleton.php`

Filter the extension data store implementation.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data_store` | `Extension_Data_Store` | Default WordPress-backed data store instance. |
| `$slug` | `string` | Extension slug. |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_installer_{slug}`

*Action* · `inc/extensions/class-extension-skeleton.php`

Fires when an extension installer runs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_run_{slug}`

*Action* · `inc/extensions/class-extension-skeleton.php`

Fires when an extension runtime boot method executes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_settings_register_submenu`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filters whether an extension's settings are also registered as a classic submenu under Clanbite.

The unified React admin keeps this false.

| Parameter | Type | Description |
| --- | --- | --- |
| `$register` | `bool` | Whether to register the submenu. |
| `$settings` | `\Kernowdev\Clanbite\Extensions\Abstract_Settings` | Settings instance. |

#### `clanbite_extension_templates`

*Filter* · `inc/extensions/class-extension-skeleton.php`

Filter templates for all extensions.

| Parameter | Type | Description |
| --- | --- | --- |
| `$templates` | `array<string, array<string, string>>` | Template definitions. |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_uninstaller_{slug}`

*Action* · `inc/extensions/class-extension-skeleton.php`

Fires when an extension uninstaller runs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_updater_{slug}`

*Action* · `inc/extensions/class-extension-skeleton.php`

Fires when an extension updater runs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_{slug}_block_directories`

*Filter* · `inc/extensions/class-extension-skeleton.php`

Filter block directories for a specific extension.

| Parameter | Type | Description |
| --- | --- | --- |
| `$block_directories` | `array<int, string>` | Block directories. |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_extension_{slug}_templates`

*Filter* · `inc/extensions/class-extension-skeleton.php`

Filter templates for a specific extension.

Template array shape:
- key: template slug (without namespace), e.g. "player-settings"
- value: [
    'title'       => 'Template Title',
    'path'        => '/absolute/path/to/template.php',
    'description' => 'Optional. Shown in the Site Editor.',
    'post_types'  => array( 'post' ), // Optional. WP 6.7+ plugin templates only.
  ]

| Parameter | Type | Description |
| --- | --- | --- |
| `$templates` | `array<string, array<string, string>>` | Template definitions. |
| `$extension` | `Skeleton` | Extension object. |

#### `clanbite_install_events_extension_by_default`

*Filter* · `inc/extensions/class-extension-loader.php`

Whether to auto-enable the Events extension the first time the loader runs on a site.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enable` | `bool` | Default true. |

#### `clanbite_install_notifications_extension_by_default`

*Filter* · `inc/extensions/class-extension-loader.php`

Whether to auto-enable the Notifications extension the first time the loader runs on a site.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enable` | `bool` | Default true. |

#### `clanbite_official_registered_extensions`

*Filter* · `inc/extensions/class-extension-loader.php`

Allows our extensions to self register when installed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extensions` | `array<string, Skeleton>` | Registered first-party extensions keyed by slug. |

#### `clanbite_registered_extensions`

*Filter* · `inc/extensions/class-extension-loader.php`

Allow developers to add their own extensions via this hook.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extensions` | `array<string, Skeleton>` | Registered extension objects keyed by slug. |

#### `clanbite_required_extension_slugs`

*Filter* · `inc/extensions/class-extension-loader.php`

Filter extension slugs treated as required core extensions.

| Parameter | Type | Description |
| --- | --- | --- |
| `$slugs` | `list<string>` | Required slugs (e.g. `clanbite_players`). |

#### `{option_key}_clanbite_final_merged_option_values`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filter the merged, field-sanitized option array before persistence.

Dynamic hook: `{option_key}_clanbite_final_merged_option_values`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$output` | `array<string, mixed>` | Merged settings. |
| `$input` | `array<string, mixed>` | Raw input (same shape as passed to sanitize). |

#### `{option_key}_clanbite_persisted_option_default_map`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filter extension settings defaults before registration.

Dynamic hook: `{option_key}_clanbite_persisted_option_default_map`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$default_settings` | `array` | Default settings map. |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_settings_field_definition_single`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filter a single field config before registration.

Dynamic hook: `{option_key}_clanbite_settings_field_definition_single`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$field` | `array` | Field config. |
| `$field_id` | `string` | Field id. |
| `$section_id` | `string` | Section id. |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_settings_field_markup_delegate`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Allow full field rendering override.

Return true to signal rendering handled by a custom callback.

Dynamic hook: `{option_key}_clanbite_settings_field_markup_delegate`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$handled` | `bool` | Whether rendering has already been handled. |
| `$id` | `string` | Field id. |
| `$field` | `array` | Field config. |
| `$value` | `mixed` | Current field value. |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_settings_form_payload_prefilter`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filter raw settings payload before field-level sanitization.

Dynamic hook: `{option_key}_clanbite_settings_form_payload_prefilter`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$input` | `array` | Raw input. |
| `$fields` | `array` | Flat field config map. |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_settings_page_shell_after`

*Action* · `inc/extensions/class-extension-admin-settings.php`

Fires after the classic settings page shell markup.

Dynamic hook: `{option_key}_clanbite_settings_page_shell_after`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_settings_page_shell_before`

*Action* · `inc/extensions/class-extension-admin-settings.php`

Fires before the classic settings page shell markup.

Dynamic hook: `{option_key}_clanbite_settings_page_shell_before`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_settings_ui_section_field_registry`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filter section fields before they are registered.

Dynamic hook: `{option_key}_clanbite_settings_ui_section_field_registry`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$fields` | `array` | Field config map. |
| `$section_id` | `string` | Section id. |
| `$section` | `array` | Section config. |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_settings_ui_section_registry`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filter all sections before they are registered.

Dynamic hook: `{option_key}_clanbite_settings_ui_section_registry`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sections` | `array` | Sections array. |
| `$settings` | `Abstract_Settings` | Settings class instance. |

#### `{option_key}_clanbite_standalone_submenu_parent_slug`

*Filter* · `inc/extensions/class-extension-admin-settings.php`

Filters the parent menu slug of the classic standalone settings submenu.

Dynamic hook: `{option_key}_clanbite_standalone_submenu_parent_slug`, where `option_key` is this settings
bucket's option name (for example `clanbite_players_settings`). Only used when the submenu is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$parent_slug` | `string` | Parent menu slug (default `clanbite`). |
| `$settings` | `\Kernowdev\Clanbite\Extensions\Abstract_Settings` | Settings instance. |

## General

#### `big_image_size_threshold`

*Filter* · `inc/large-images.php`

This filter is documented in wp-admin/includes/image.php

_No arguments._

#### `clanbite_abilities_active_extensions_list`

*Filter* · `inc/Abilities_Api.php`

Filter the payload returned by the `clanbite/active-extensions` ability.

| Parameter | Type | Description |
| --- | --- | --- |
| `$list` | `list<array{slug: string, name: string, description: string, version: string}>` | Extensions. |

#### `clanbite_abilities_registered`

*Action* · `inc/Abilities_Api.php`

Fires after Clanbite registers core abilities (WordPress 6.9+).

Companion plugins may call `wp_register_ability()` here to add more abilities
in the same category using slug `clanbite` via `Abilities_Api::CATEGORY`.

_No arguments._

#### `clanbite_action_menu_html`

*Filter* · `inc/action-menu.php`

Filters the finished markup of an action menu.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | The menu. |
| `$items` | `list<array<string, mixed>>` | Its items. |
| `$args` | `array<string, mixed>` | How it was asked for. |

**Since:** 1.15.0

#### `clanbite_action_menu_items`

*Filter* · `inc/action-menu.php`

Filters the items of an action menu, for every menu on the site.

| Parameter | Type | Description |
| --- | --- | --- |
| `$items` | `array<int, array<string, mixed>>` | Items (`id`, `label`, `enabled`, `variant`, `url`). |
| `$context` | `string` | Where the menu is shown. |
| `$object_type` | `string` | What it is about. |
| `$object_id` | `int` | The ID of that thing. |

**Since:** 1.15.0

#### `clanbite_action_menu_items_{context}`

*Filter* · `inc/action-menu.php`

This filter is documented in inc/action-menu.php

_No arguments._

#### `clanbite_addon_disabled`

*Action* · `inc/compat/class-compat-monitor.php`

Fires after an incompatible add-on was deactivated.

| Parameter | Type | Description |
| --- | --- | --- |
| `$file` | `string` | Plugin file. |
| `$reasons` | `string[]` | Why it cannot run. |
| `$core` | `string` | Clanbite version it was judged against. |

**Since:** 1.6.0

#### `clanbite_addon_guard_enabled`

*Filter* · `inc/compat/class-compat-monitor.php`

Filters whether incompatible add-ons are deactivated automatically.

Return false to only show warnings (not recommended: an incompatible add-on can crash the site).

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

**Since:** 1.6.0

#### `clanbite_addon_reenabled`

*Action* · `inc/compat/class-compat-monitor.php`

Fires after an add-on that was switched off came back because it is compatible again.

| Parameter | Type | Description |
| --- | --- | --- |
| `$file` | `string` | Plugin file. |

**Since:** 1.6.0

#### `clanbite_allowed_html`

*Filter* · `inc/clanbite-block-render-escape.php`

Filters the HTML Clanbite allows in one place. The one filter to extend what a Clanbite output may contain.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `array<string, array<string, bool>>` | Tag => attributes map. |
| `$context` | `string` | `fragment`, `affix`, `list`, `notification`, `card` or `forum_post`. |

**Since:** 1.15.0

*Also fired in:* `inc/extensions/notifications/functions.php`, `inc/functions-block-text.php`, `inc/lists/render.php`

#### `clanbite_avatar_image_quality`

*Filter* · `inc/avatar-images.php`

Filters the compression quality of avatar images (1 to 100).

| Parameter | Type | Description |
| --- | --- | --- |
| `$quality` | `int` | Default 92. |

**Since:** 1.11.0

#### `clanbite_block_entity_link_url`

*Filter* · `inc/functions-block-entity-link.php`

Filter permalink used for linked player/team blocks.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | URL. |
| `$block_name` | `string` | Block name. |
| `$entity_id` | `int` | User or team post ID. |
| `$block` | `\WP_Block\|null` | Block instance. |

#### `clanbite_block_fragment_allowed_html`

*Filter* · `inc/clanbite-block-render-escape.php`

Filter: `clanbite_block_fragment_allowed_html` — extend safe tags/attributes for `wp_kses()` on block fragments.

Do not mutate the passed array in place; return an altered copy when adding keys.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `array<string, array<string, bool>>` | Base allow-list (post rules plus Clanbite SVG tags). |

#### `clanbite_block_markup_before_do_blocks`

*Filter* · `inc/functions-block-templates.php`

Filter serialized block markup before `do_blocks()` runs for a Clanbite template file.

| Parameter | Type | Description |
| --- | --- | --- |
| `$markup` | `string` | Raw markup read from `$markup_file`. |
| `$markup_file` | `string` | Absolute path to the template source file. |

#### `clanbite_block_output_has_content`

*Filter* · `inc/block-title.php`

Filters whether a block's output counts as showing something, which decides whether its title is printed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$shows` | `bool` | Whether there is something to show. |
| `$html` | `string` | Block output. |

**Since:** 1.10.0

#### `clanbite_block_title_html`

*Filter* · `inc/block-title.php`

Filters a block with its title.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Title and block. |
| `$content` | `string` | Block output alone. |
| `$title` | `string` | Title text. |
| `$block` | `array<string, mixed>` | Parsed block. |

**Since:** 1.10.0

#### `clanbite_component_args`

*Filter* · `inc/components.php`

Filters the arguments a component renders with, for every component.

Runs before the provider's callback: add context (`surface`, `object_type`…), or change an argument for one place.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Arguments passed by the caller. |
| `$slug` | `string` | Component slug. |
| `$def` | `array<string, mixed>` | Component definition. |

**Since:** 1.6.3

#### `clanbite_component_args_{slug}`

*Filter* · `inc/components.php`

This filter is documented in inc/components.php (clanbite_component_args).

_No arguments._

#### `clanbite_component_available`

*Filter* · `inc/components.php`

Filters whether a component is considered available (for example to switch one off for a site setting).

| Parameter | Type | Description |
| --- | --- | --- |
| `$available` | `bool` | Whether it is available so far. |
| `$slug` | `string` | Component slug. |
| `$def` | `array<string, mixed>` | Its definition. |

**Since:** 1.6.3

#### `clanbite_component_html`

*Filter* · `inc/components.php`

Filters a component's HTML, for every component.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Markup. |
| `$slug` | `string` | Component slug. |
| `$args` | `array<string, mixed>` | Arguments it was rendered with. |
| `$def` | `array<string, mixed>` | Component definition. |

**Since:** 1.6.3

#### `clanbite_components`

*Filter* · `inc/components.php`

Filters the registered components, for example to remove or swap one site-wide.

| Parameter | Type | Description |
| --- | --- | --- |
| `$components` | `array<string, array<string, mixed>>` | Definitions keyed by slug. |

**Since:** 1.6.3

#### `clanbite_cover_image_loading`

*Filter* · `inc/large-images.php`

Filters how a cover image loads.

| Parameter | Type | Description |
| --- | --- | --- |
| `$load` | `array<string, string>` | `fetchpriority` or `loading` attributes. |
| `$count` | `int` | Which cover this is on the page, starting at 1. |

**Since:** 1.11.0

#### `clanbite_custom_names`

*Filter* · `inc/names.php`

Filters the site's own names for players, teams and groups.

Runs while translations load, so do not call translation functions inside it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$names` | `array<string, array{singular: string, plural: string}>` | Chosen names; empty when none are set. |

**Since:** 1.10.0

#### `clanbite_editor_preview_demo`

*Filter* · `inc/class-editor-preview.php`

Filter the demo data the editor previews use.

| Parameter | Type | Description |
| --- | --- | --- |
| `$all` | `array<string, array<string, mixed>>` | Demo values keyed by kind (`player`, `team`, …). |

#### `clanbite_editor_preview_end`

*Action* · `inc/class-editor-preview.php`

Fires when a block preview finished rendering.

_No arguments._

#### `clanbite_editor_preview_start`

*Action* · `inc/class-editor-preview.php`

Fires when a block preview starts rendering. Plugins can add their own demo-data filters here; they are removed with `'clanbite_editor_preview_end'`.

_No arguments._

#### `clanbite_empty_state_html`

*Filter* · `inc/functions-empty-state.php`

Filters the markup of an empty-list message.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Escaped markup. |
| `$message` | `string` | What it says (after the text filters). |
| `$args` | `array<string, mixed>` | `context`, `tag`, `class`, `attrs`, `action`. |

**Since:** 1.15.0

#### `clanbite_empty_state_text`

*Filter* · `inc/functions-empty-state.php`

Filters the wording of an empty-list message, everywhere Clanbite shows one.

| Parameter | Type | Description |
| --- | --- | --- |
| `$message` | `string` | What it says. |
| `$args` | `array<string, mixed>` | `context`, `tag`, `class`, `attrs`, `action`. |

**Since:** 1.15.0

#### `clanbite_empty_state_text_{context}`

*Filter* · `inc/functions-empty-state.php`

Filters the wording of an empty-list message in one place. The dynamic part is the context.

| Parameter | Type | Description |
| --- | --- | --- |
| `$message` | `string` | What it says. |
| `$args` | `array<string, mixed>` | `context`, `tag`, `class`, `attrs`, `action`. |

**Since:** 1.15.0

#### `clanbite_entity_media_saved`

*Action* · `inc/class-entity-media.php`

Fires after an entity's avatar or cover has been saved from the shared editor.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | Kind slug (`team`, `group`, …). |
| `$id` | `int` | Entity post ID. |
| `$actor` | `int` | Person who saved. |

**Since:** 1.15.0

#### `clanbite_entity_media_types`

*Filter* · `inc/class-entity-media.php`

Filters the kinds of entity that use the shared avatar and cover editor.

Each entry: `post_type`, `avatar_key` and `cover_key` (post meta holding the attachment IDs), `subdir` (a path under uploads
with one `%d` for the entity ID) and `label` (a lowercase noun, used in the editor's wording).

| Parameter | Type | Description |
| --- | --- | --- |
| `$types` | `array<string, array<string, string>>` | Kinds keyed by slug (`team` is built in). |

**Since:** 1.15.0

#### `clanbite_human_time_ago`

*Filter* · `inc/functions-time.php`

Filters relative time wording shown by Clanbite and its extensions.

| Parameter | Type | Description |
| --- | --- | --- |
| `$text` | `string` | Relative text such as "5 minutes ago". |
| `$timestamp` | `int` | Unix timestamp of the moment. |
| `$now` | `int` | Unix timestamp it was measured from. |

**Since:** 1.6.3

#### `clanbite_image_is_uploaded_file`

*Filter* · `inc/large-images.php`

Filters whether a file counts as part of this upload. For automated tests and unusual hosting only: the path always comes from PHP's own upload list.

| Parameter | Type | Description |
| --- | --- | --- |
| `$uploaded` | `bool` | Whether PHP received the file in this request. |
| `$path` | `string` | Temporary file. |

**Since:** 1.10.0

#### `clanbite_image_server_max_pixels`

*Filter* · `inc/large-images.php`

Filters the largest picture, in pixels (width times height), that the server resizes itself.

Raise it on a server with plenty of memory. Larger pictures are resized by the uploader's browser.

| Parameter | Type | Description |
| --- | --- | --- |
| `$pixels` | `int` | Default 25,000,000, for example 5,000 by 5,000. |

**Since:** 1.10.0

#### `clanbite_invite_accepted`

*Action* · `inc/invites/class-invites-service.php`

Fires when someone joined through an invite link, once per person and team or group. Points and Awards listen to it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$link_id` | `int` | The link they used. |
| `$invitee_id` | `int` | The person who joined. |
| `$inviter_id` | `int` | The person who made the link. |
| `$target_type` | `string` | What they joined (`team`, `group`). |
| `$object_id` | `int` | The team or group. |

**Since:** 1.15.0

#### `clanbite_invite_expiry_choices`

*Filter* · `inc/invites/functions.php`

Filters how long an invite link can last (key => label and seconds; 0 seconds means never).

| Parameter | Type | Description |
| --- | --- | --- |
| `$choices` | `array<string, array{label: string, seconds: int}>` | The choices. |

**Since:** 1.15.0

#### `clanbite_invite_link_created`

*Action* · `inc/invites/class-invites-service.php`

Fires after an invite link was made.

| Parameter | Type | Description |
| --- | --- | --- |
| `$link` | `object` | Link row (`id`, `code`, `target_type`, `object_id`, `creator_id`, `expires_at`, `max_uses`). |

**Since:** 1.15.0

#### `clanbite_invite_link_revoked`

*Action* · `inc/invites/class-invites-service.php`

Fires after an invite link was taken away.

| Parameter | Type | Description |
| --- | --- | --- |
| `$link` | `object` | Link row. |
| `$user_id` | `int` | Person who removed it. |

**Since:** 1.15.0

#### `clanbite_invite_max_active_links`

*Filter* · `inc/invites/class-invites-service.php`

Filters how many working invite links one team or group may have at a time.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 25. |
| `$type` | `string` | Target type. |
| `$object_id` | `int` | What people are invited to. |

**Since:** 1.15.0

#### `clanbite_invite_redeem_rate_limit`

*Filter* · `inc/invites/class-invites-service.php`

Filters how many invitations one person may try to accept in ten minutes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 15. |

**Since:** 1.15.0

#### `clanbite_invite_use_choices`

*Filter* · `inc/invites/functions.php`

Filters how many people one invite link can bring in (number => label; 0 means no limit).

| Parameter | Type | Description |
| --- | --- | --- |
| `$choices` | `array<int, string>` | The choices. |

**Since:** 1.15.0

#### `clanbite_invite_view_rate_limit`

*Filter* · `inc/invites/class-invites-landing.php`

Filters how many times one visitor may open invitation pages in ten minutes (this is what stops someone trying codes at random).

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 60. |

**Since:** 1.15.0

#### `clanbite_legacy_addon_constraint`

*Filter* · `inc/compat/class-compat-monitor.php`

Filters the Clanbite versions assumed for a first-party add-on that has no `Requires Clanbite` header.

| Parameter | Type | Description |
| --- | --- | --- |
| `$constraint` | `string` | Default `^1.0.0`. |
| `$data` | `array<string, mixed>` | Plugin data. |

**Since:** 1.6.0

#### `clanbite_list_can_view`

*Filter* · `inc/lists/functions.php`

Filters whether a viewer may see a list of players, teams or groups.

Narrow access here. Think carefully before returning true for a list the source refused: that overrides a privacy choice.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether the viewer may see it. |
| `$source` | `array<string, mixed>` | Source definition. |
| `$subject_id` | `int` | Whose list. |
| `$viewer_id` | `int` | Person looking. |

**Since:** 1.10.0

#### `clanbite_list_item`

*Filter* · `inc/lists/render.php`

Filters the facts one list entry shows. Return null to leave the entry out of the page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$item` | `array<string, mixed>\|null` | The entry. |
| `$args` | `array<string, mixed>` | List settings. |
| `$context` | `array<string, mixed>` | Query context. |

**Since:** 1.10.0

#### `clanbite_list_item_actions`

*Filter* · `inc/lists/render.php`

Filters the buttons on one list entry. See `clanbite_list_actions_html()` for the shape of each.

| Parameter | Type | Description |
| --- | --- | --- |
| `$actions` | `array<int, array<string, mixed>>` | Buttons. |
| `$item` | `array<string, mixed>` | The entry (`type`, `id`, `name`, …). |
| `$args` | `array<string, mixed>` | List settings. |
| `$context` | `array<string, mixed>` | Query context. |

**Since:** 1.10.0

#### `clanbite_list_item_html`

*Filter* · `inc/lists/render.php`

Filters the markup of one list entry before it is sanitised.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Entry markup (an `<li>`). |
| `$item` | `array<string, mixed>` | The entry. |
| `$args` | `array<string, mixed>` | List settings. |

**Since:** 1.10.0

#### `clanbite_list_post_query_args`

*Filter* · `inc/lists/functions.php`

Filters the post query behind a list of teams or groups.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | `WP_Query` arguments. |
| `$context` | `array<string, mixed>` | Query context. |

**Since:** 1.10.0

#### `clanbite_list_source_args`

*Filter* · `inc/lists/render.php`

Filters a list's source settings for this request, before the list is built and its load-more request signed. A filter form such as the Team filter block adds what the visitor chose here, so every page of the list follows it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$source_args` | `array<string, string>` | The block's source settings. |
| `$args` | `array<string, mixed>` | The list's settings. |
| `$type` | `string` | `player`, `team` or `group`. |

**Since:** 1.14.0

#### `clanbite_list_subject_id`

*Filter* · `inc/lists/functions.php`

Filters whose list a list block shows.

| Parameter | Type | Description |
| --- | --- | --- |
| `$subject_id` | `int` | Player, team or group ID; 0 for none. |
| `$source` | `array<string, mixed>` | Source definition. |
| `$block` | `\WP_Block\|null` | Block being rendered. |

**Since:** 1.10.0

#### `clanbite_list_user_query_args`

*Filter* · `inc/lists/functions.php`

Filters the user query behind a list of players, for example to hide staff or test accounts.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | `WP_User_Query` arguments. |
| `$context` | `array<string, mixed>` | Query context (`source`, `subject_id`, `viewer_id`, …). |

**Since:** 1.10.0

#### `clanbite_message`

*Filter* · `inc/messages.php`

Filters a finished message.

Runs on every message, so check `$key` before changing anything.

| Parameter | Type | Description |
| --- | --- | --- |
| `$message` | `string` | The message with placeholders filled in. |
| `$key` | `string` | Message key. |
| `$vars` | `array<string, scalar>` | The values that were substituted. |
| `$template` | `string` | The wording before substitution. |

**Since:** 1.5.0

#### `clanbite_message_definitions`

*Filter* · `inc/messages.php`

Filters the registered messages (see `clanbite_register_message()` for the shape of each entry).

Core and every extension add their messages here, so a plugin can also change another plugin's default wording
or remove a message from the Messages sub-tabs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$definitions` | `array<string, array<string, mixed>>` | Message key => definition. |

**Since:** 1.5.0

#### `clanbite_message_group_extensions`

*Filter* · `inc/messages.php`

Filters which extension's settings tab lists each message group.

Map the group you added with `clanbite_message_groups` to your extension slug so its messages appear under your
extension's own **Messages** sub-tab. A group left out of the map is listed under General → Messages.

| Parameter | Type | Description |
| --- | --- | --- |
| `$map` | `array<string, string>` | Group slug => extension slug (`clanbite_teams`), or `general`. |

**Since:** 1.5.0

#### `clanbite_message_groups`

*Filter* · `inc/messages.php`

Filters the groups messages are listed under (one per extension; see `clanbite_message_group_extensions`).

Add a group for your extension, then pass its slug as `group` when you register messages.

| Parameter | Type | Description |
| --- | --- | --- |
| `$groups` | `array<string, string>` | Group slug => translated label. |

**Since:** 1.5.0

#### `clanbite_message_template`

*Filter* · `inc/messages.php`

Filters a message's wording before its placeholders are filled in.

| Parameter | Type | Description |
| --- | --- | --- |
| `$template` | `string` | Wording: the site owner's version, or the default. |
| `$key` | `string` | Message key, for example `team_invite.title`. |
| `$is_default` | `bool` | Whether `$template` is the registered default (no custom wording saved). |

**Since:** 1.5.0

#### `clanbite_name_article`

*Filter* · `inc/names.php`

Filters the English article put before a site's own name.

| Parameter | Type | Description |
| --- | --- | --- |
| `$article` | `string` | `a` or `an`, chosen from the first letter. |
| `$name` | `string` | The name that follows. |

**Since:** 1.10.0

#### `clanbite_name_protected_patterns`

*Filter* · `inc/names.php`

Filters the patterns whose matches are never renamed, such as phrases where "team" means the site's own staff.

| Parameter | Type | Description |
| --- | --- | --- |
| `$patterns` | `string[]` | Regular expression fragments without delimiters, matched without regard to case. They must not contain capturing groups. |

**Since:** 1.10.0

#### `clanbite_name_text_domains`

*Filter* · `inc/names.php`

Filters the text domains whose wording uses the site's own names for players, teams and groups.

| Parameter | Type | Description |
| --- | --- | --- |
| `$domains` | `string[]` | Text domains. |

**Since:** 1.10.0

#### `clanbite_names_apply`

*Filter* · `inc/names.php`

Filters whether the site's own names are used in this request.

Runs while translations load, so do not call translation functions inside it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$apply` | `bool` | False in wp-admin. |

**Since:** 1.10.0

#### `clanbite_number_text`

*Filter* · `inc/functions-number.php`

Filters a number as Clanbite shows it, everywhere.

| Parameter | Type | Description |
| --- | --- | --- |
| `$text` | `string` | The text, for example `1,234`. |
| `$number` | `float` | The number. |
| `$args` | `array<string, mixed>` | `decimals`, `context`. |

**Since:** 1.15.0

#### `clanbite_number_text_{context}`

*Filter* · `inc/functions-number.php`

Filters a number in one place. The dynamic part is the context.

| Parameter | Type | Description |
| --- | --- | --- |
| `$text` | `string` | The text. |
| `$number` | `float` | The number. |
| `$args` | `array<string, mixed>` | `decimals`, `context`. |

**Since:** 1.15.0

#### `clanbite_player_media_editor_config`

*Filter* · `inc/class-entity-media.php`

This filter is documented in inc/extensions/players/class-extension-players.php

_No arguments._

*Also fired in:* `inc/extensions/players/class-extension-players.php`

#### `clanbite_player_page_title`

*Filter* · `inc/Front_Seo.php`

Filters the title of a player's page, as used for the browser tab and shared links.

| Parameter | Type | Description |
| --- | --- | --- |
| `$title` | `string` | Title. |
| `$player_id` | `int` | Player. |

**Since:** 1.11.0

#### `clanbite_public_team_response`

*Filter* · `inc/class-public-rest.php`

Filter the public team payload exposed to other Clanbite sites.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array` | Response data. |
| `$post` | `WP_Post` | Team post. |

#### `clanbite_realtime_can_subscribe`

*Filter* · `inc/realtime.php`

Filters whether a person may listen to a realtime channel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `bool` | Result of the channel's own rule (false for an unregistered channel). |
| `$channel` | `string` | Channel name. |
| `$user_id` | `int` | User ID, 0 for a guest. |

#### `clanbite_realtime_can_type`

*Filter* · `inc/realtime.php`

Filters whether a person may show "is typing" on a realtime channel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `bool` | Whether the channel allows typing and the person may listen to it. |
| `$channel` | `string` | Channel name. |
| `$user_id` | `int` | User ID. |

#### `clanbite_realtime_client_config`

*Filter* · `inc/realtime.php`

Filters the browser configuration for realtime. Never add secrets here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$config` | `array<string,mixed>` | Configuration. |

#### `clanbite_realtime_message`

*Filter* · `inc/realtime.php`

Filters a realtime message before it is sent. Return false to drop it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$message` | `array{channels:string[],event:string,data:array}\|false` | The message. |
| `$transport` | `array<string,mixed>` | The transport that will carry it. |

#### `clanbite_realtime_published`

*Action* · `inc/realtime.php`

Fires after a message was handed to a transport (or failed).

| Parameter | Type | Description |
| --- | --- | --- |
| `$message` | `array<string,mixed>` | The message. |
| `$sent` | `bool` | Whether the transport accepted it. |
| `$transport` | `string` | Transport id. |

#### `clanbite_realtime_transport`

*Filter* · `inc/realtime.php`

Filters the transport that delivers realtime messages.

| Parameter | Type | Description |
| --- | --- | --- |
| `$chosen` | `array<string,mixed>\|null` | The first ready transport (by priority), or null. |
| `$transports` | `array<string,array>` | Every registered transport. |

#### `clanbite_register_components`

*Action* · `inc/components.php`

Fires once when components are collected: call `clanbite_register_component()` here.

Core registers its own (`avatar`, `toasts`) first; extensions register theirs (Social Kit: `reactions`,
`reaction-summary`, `reaction-picker`, `mentions`). A third party can replace one with the `replace` argument.

_No arguments._

**Since:** 1.6.3

#### `clanbite_register_invite_targets`

*Action* · `inc/invites/functions.php`

Fires once so core and extensions can register what people can be invited to with `clanbite_register_invite_target()`.

_No arguments._

**Since:** 1.15.0

#### `clanbite_register_list_sources`

*Action* · `inc/lists/functions.php`

Fires once so core and extensions can register list sources with `clanbite_register_list_source()`.

_No arguments._

**Since:** 1.10.0

#### `clanbite_register_realtime_channels`

*Action* · `inc/realtime.php`

Register the channels an add-on publishes on, with `clanbite_register_realtime_channel()`.

_No arguments._

#### `clanbite_register_realtime_transports`

*Action* · `inc/realtime.php`

Register realtime transports and channels.

A transport adapter calls `clanbite_register_realtime_transport()` here; an add-on calls `clanbite_register_realtime_channel()`
for the channels it publishes on.

_No arguments._

#### `clanbite_register_report_targets`

*Action* · `inc/reports/functions.php`

Fires once so core and extensions can register what members may report with `clanbite_register_report_target()`.

_No arguments._

**Since:** 1.15.0

#### `clanbite_register_reward_events`

*Action* · `inc/rewards/class-rewards.php`

Fires once when reward events are collected. Register yours with `clanbite_register_reward_event()`.

_No arguments._

**Since:** 1.15.0

#### `clanbite_register_settings_screens`

*Action* · `inc/settings-screens/functions.php`

Fires once so core and extensions can register settings screens with `clanbite_register_settings_screen()`.

_No arguments._

**Since:** 1.15.0

#### `clanbite_register_settings_sections`

*Action* · `inc/settings-screens/functions.php`

Fires once so core and extensions can add sections to any settings screen with `clanbite_register_settings_section()`.

_No arguments._

**Since:** 1.15.0

#### `clanbite_register_skeletons`

*Action* · `inc/skeleton.php`

Fires once when skeletons are collected: call `clanbite_register_skeleton()` here.

Core registers its presets (`avatar`, `line`, `text`, `block`, `circle`, `card`, `list-item`) first; a third party can
replace one with the `replace` argument.

_No arguments._

**Since:** 1.7.0

#### `clanbite_register_stats`

*Action* · `inc/stats/functions.php`

Fires once so core and extensions can register numbers with `clanbite_register_stat()`.

_No arguments._

**Since:** 1.10.0

#### `clanbite_render_block_markup_file`

*Action* · `inc/functions-block-templates.php`

Fires before Clanbite echoes template markup through `do_blocks()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$markup_file` | `string` | Absolute path to the template source file. |
| `$markup` | `string` | Markup after `clanbite_block_markup_before_do_blocks`. |

#### `clanbite_report_actions`

*Filter* · `inc/reports/class-reports-service.php`

Filters the extra actions a moderator has on one report.

| Parameter | Type | Description |
| --- | --- | --- |
| `$actions` | `array<string, array<string, mixed>>` | Action ID => definition. |
| `$report` | `object` | Report row. |
| `$user_id` | `int` | The moderator. |

**Since:** 1.15.0

#### `clanbite_report_button_target`

*Filter* · `src/blocks/core/report-button/render.php`

Filters what the Report button block reports on this page. Return the type and ID of any registered report target (see `clanbite_register_report_target()`), for a page that is about something other than a team or a player.

| Parameter | Type | Description |
| --- | --- | --- |
| `$resolved` | `array{0: string, 1: int}` | Target type and ID (empty type and 0 when the page is about neither). |
| `$attributes` | `array` | Block attributes. |
| `$block` | `WP_Block` | Block instance. |

#### `clanbite_report_button_visible`

*Filter* · `inc/reports/class-reports-button.php`

Filters whether to show the Report button to this viewer for this content.

| Parameter | Type | Description |
| --- | --- | --- |
| `$show` | `bool` | Default true. |
| `$type` | `string` | Target type. |
| `$id` | `int` | What would be reported. |
| `$viewer` | `int` | Person looking. |

**Since:** 1.15.0

#### `clanbite_report_can_submit`

*Filter* · `inc/reports/class-reports-service.php`

Filters whether a person may submit a report (a ban from reporting, a rate limit). Return a WP_Error to refuse.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `true\|WP_Error` | True to allow. |
| `$reporter_id` | `int` | Who is reporting. |
| `$type` | `string` | Target type. |
| `$target_id` | `int` | What is reported. |

**Since:** 1.15.0

#### `clanbite_report_created`

*Action* · `inc/reports/class-reports-service.php`

Fires when someone reports something.

| Parameter | Type | Description |
| --- | --- | --- |
| `$report_id` | `int` | The new report. |
| `$reporter_id` | `int` | Who reported it. |
| `$type` | `string` | Target type. |
| `$target_id` | `int` | What was reported. |

**Since:** 1.15.0

#### `clanbite_report_handled`

*Action* · `inc/reports/class-reports-service.php`

Fires after a report was handled.

| Parameter | Type | Description |
| --- | --- | --- |
| `$report_id` | `int` | The report. |
| `$status` | `string` | `ignored` or `resolved`. |
| `$handler` | `int` | The moderator. |
| `$actions` | `string[]` | The extra actions that were run. |
| `$response` | `string` | What the moderator told the reporter (may be empty). |

**Since:** 1.15.0

#### `clanbite_report_moderators`

*Filter* · `inc/reports/class-reports-admin.php`

Filters who is told that something was reported.

Each person is still checked with the target's own rule for who handles a report, so adding someone here never shows them a
report they could not open.

| Parameter | Type | Description |
| --- | --- | --- |
| `$ids` | `int[]` | User IDs to tell (site managers and the target's own moderators). |
| `$report` | `object` | The report row. |
| `$content` | `array<string, mixed>` | What was reported (`title`, `excerpt`, `url`, `author_id`, `context_id`, `parent_id`). |

#### `clanbite_reports_community_moderation`

*Filter* · `inc/reports/functions.php`

Filters whether community managers (group managers, team captains) handle reports from their own group or team.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Whether the site owner turned the setting on. |

**Since:** 1.15.1

#### `clanbite_reports_manages_all`

*Filter* · `inc/reports/class-reports-service.php`

Filters whether a person handles every report on the site, whatever it is about. Default: administrators.

| Parameter | Type | Description |
| --- | --- | --- |
| `$manages` | `bool` | Whether the person manages all reports. |
| `$user_id` | `int` | Person. |

**Since:** 1.15.0

#### `clanbite_reports_rate_limit`

*Filter* · `inc/reports/class-reports-service.php`

Filters how many reports one person may make per hour.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Reports per hour (default 20). |

**Since:** 1.15.0

#### `clanbite_reward_event`

*Action* · `inc/rewards/class-rewards.php`

Fires when something rewardable happened, once per real-world event.

Clanbite Points listens to pay `player` events and Clanbite Awards to count them for any scope; add your own listener to react
as well (a leaderboard, a log). The matching action `clanbite_reward_event_{key}` fires right after with the first argument removed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | Event key. |
| `$subject_id` | `int` | Who or what earned it (user, team, group …, depending on `$scope`). |
| `$scope` | `string` | `player`, `team`, `group` or a scope an add-on registered. |
| `$context` | `array<string, mixed>` | `scope`, `amount`, `ref` (empty when the event is not once-only) and `args` (the hook's arguments). |

**Since:** 1.15.0

#### `clanbite_reward_event_`

*Action* · `inc/rewards/class-rewards.php`

Fires for one specific reward event; see `clanbite_reward_event`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$subject_id` | `int` | Who or what earned it. |
| `$scope` | `string` | Scope of the subject. |
| `$context` | `array<string, mixed>` | `scope`, `amount`, `ref` and `args`. |

**Since:** 1.15.0

#### `clanbite_reward_events`

*Filter* · `inc/rewards/class-rewards.php`

Filters the registered reward events.

Prefer `clanbite_register_reward_event()`; use this filter to remove or adjust an event another plugin registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$events` | `array<string, array<string, mixed>>` | Events by key. |

**Since:** 1.15.0

#### `clanbite_schema_bridge`

*Filter* · `inc/class-schema.php`

Which SEO plugin Clanbite merges its schema into.

Return an empty string to always print Clanbite's own graph (for example when the SEO plugin's schema is switched off).

| Parameter | Type | Description |
| --- | --- | --- |
| `$plugin` | `string` | `yoast`, `rankmath`, `aioseo` or an empty string. |

**Since:** 1.15.2

#### `clanbite_schema_collect`

*Action* · `inc/class-schema.php`

Collect schema nodes for the current page: call `clanbite_schema_add()` with `@graph` nodes.

Runs once, early in `wp_head` and before any SEO plugin prints, so the queried object, `is_singular()` and the rest of the
request are available. Print nothing here.

_No arguments._

**Since:** 1.15.2

#### `clanbite_schema_enabled`

*Filter* · `inc/class-schema.php`

Master switch for every Clanbite schema.org output (all plugins).

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

**Since:** 1.15.2

#### `clanbite_schema_fallback_output`

*Filter* · `inc/class-schema.php`

Whether to print Clanbite's schema in the footer when the SEO plugin printed none on this page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$print` | `bool` | Default true. |

**Since:** 1.15.2

#### `clanbite_schema_graph`

*Filter* · `inc/class-schema.php`

Filters the schema nodes Clanbite plugins queued for this page, before they are printed or merged into an SEO plugin's graph.

| Parameter | Type | Description |
| --- | --- | --- |
| `$nodes` | `array<int, array<string, mixed>>` | `@graph` nodes. |

**Since:** 1.15.2

#### `clanbite_schema_page_nodes`

*Filter* · `inc/schema.php`

Filters the page and breadcrumb nodes built for a Clanbite page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$nodes` | `array<int, array<string, mixed>>` | The `WebPage` (first) and, when a trail was given, the `BreadcrumbList`. |
| `$args` | `array<string, mixed>` | The page description passed to the helper. |

**Since:** 1.15.2

#### `clanbite_schema_site_nodes`

*Filter* · `inc/class-schema.php`

Filters the `WebSite` and `Organization` nodes added to Clanbite's own graph (used only when no SEO plugin prints them).

| Parameter | Type | Description |
| --- | --- | --- |
| `$nodes` | `array<int, array<string, mixed>>` | The two nodes. |

**Since:** 1.15.2

#### `clanbite_seo_archive_description`

*Filter* · `inc/Front_Seo.php`

Filters the description printed for the teams and matches lists.

| Parameter | Type | Description |
| --- | --- | --- |
| `$description` | `string` | Meta description. |
| `$type` | `string` | `clanbite_team` or `clanbite_match`. |

**Since:** 1.11.0

#### `clanbite_seo_bridge_hooks`

*Filter* · `inc/class-seo-bridge.php`

Filters the names of the SEO plugin filters Clanbite attaches page values to.

| Parameter | Type | Description |
| --- | --- | --- |
| `$hooks` | `array<string, string[]>` | Field (`title`, `description`, `canonical`, `og_title`, `og_description`, `og_url`, `og_image`) to filter names. |

**Since:** 1.15.2

#### `clanbite_seo_default_image`

*Filter* · `inc/class-social-tags.php`

Filters the picture used in a link preview when the page has none of its own.

| Parameter | Type | Description |
| --- | --- | --- |
| `$image` | `array{url: string, width: int, height: int, alt: string}\|null` | Picture (null for none). |

**Since:** 1.15.2

#### `clanbite_seo_enabled`

*Filter* · `inc/Front_Seo.php`

Master switch for Clanbite front SEO (titles, robots, OG, JSON-LD).

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

*Also fired in:* `inc/class-schema.php`

#### `clanbite_seo_group_graph`

*Filter* · `inc/Front_Seo.php`

Extra JSON-LD @graph nodes for a Social Kit group (`clanbite_group`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$extra_graph` | `array<int, array<string, mixed>>` | Nodes. |
| `$post_id` | `int` | Group post ID. |

#### `clanbite_seo_match_event`

*Filter* · `inc/Front_Seo.php`

Filters the `SportsEvent` node of a match (location, teams, status…).

| Parameter | Type | Description |
| --- | --- | --- |
| `$event` | `array<string, mixed>` | The node. |
| `$post_id` | `int` | Match post ID. |

**Since:** 1.15.2

#### `clanbite_seo_match_graph`

*Filter* · `inc/Front_Seo.php`

Extra JSON-LD @graph nodes for a match (single `clanbite_match`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$extra_graph` | `array<int, array<string, mixed>>` | Nodes. |
| `$post_id` | `int` | Post ID. |

#### `clanbite_seo_output_json_ld`

*Filter* · `inc/Front_Seo.php`

Whether to print JSON-LD script tags.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

*Also fired in:* `inc/class-schema.php`

#### `clanbite_seo_output_open_graph`

*Filter* · `inc/Front_Seo.php`

Whether to print Open Graph and Twitter Card meta tags.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

#### `clanbite_seo_output_site_graph`

*Filter* · `inc/class-schema.php`

Whether to add the `WebSite` and `Organization` nodes to Clanbite's own graph when no SEO plugin supplies them.

When it is off, references to them (`isPartOf`, `publisher`, `seller`…) are removed so nothing points at a node that is not there.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

**Since:** 1.15.2

#### `clanbite_seo_player_graph`

*Filter* · `inc/Front_Seo.php`

Extra JSON-LD @graph nodes for a player profile (merged after core nodes).

| Parameter | Type | Description |
| --- | --- | --- |
| `$extra_graph` | `array<int, array<string, mixed>>` | Nodes. |
| `$user_id` | `int` | User ID. |

#### `clanbite_seo_team_graph`

*Filter* · `inc/Front_Seo.php`

Extra JSON-LD @graph nodes for a team profile.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extra_graph` | `array<int, array<string, mixed>>` | Nodes. |
| `$team_id` | `int` | Team post ID. |

#### `clanbite_seo_twitter_site`

*Filter* · `inc/class-social-tags.php`

Filters the handle of the site's X (Twitter) account, printed as `twitter:site` (for example `@clanbite`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$handle` | `string` | Default empty (nothing printed). |

**Since:** 1.15.2

#### `clanbite_settings_after_section`

*Action* · `inc/settings-screens/class-renderer.php`

Fires after a section's contents.

| Parameter | Type | Description |
| --- | --- | --- |
| `$screen` | `string` | Screen ID. |
| `$section` | `string` | Section ID. |
| `$object_id` | `int` | What the settings are about. |

**Since:** 1.15.0

#### `clanbite_settings_before_section`

*Action* · `inc/settings-screens/class-renderer.php`

Fires before a section's contents.

| Parameter | Type | Description |
| --- | --- | --- |
| `$screen` | `string` | Screen ID. |
| `$section` | `string` | Section ID. |
| `$object_id` | `int` | What the settings are about. |

**Since:** 1.15.0

#### `clanbite_settings_can_save`

*Filter* · `inc/settings-screens/class-save.php`

Filters whether a section may be saved right now. Return a WP_Error to refuse (a locked team, a rate limit).

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `true\|WP_Error` | True to allow. |
| `$screen` | `string` | Screen ID. |
| `$section` | `string` | Section ID. |
| `$object_id` | `int` | What the settings are about. |
| `$user_id` | `int` | Person saving. |

**Since:** 1.15.0

#### `clanbite_settings_section_saved`

*Action* · `inc/settings-screens/class-save.php`

Fires after a section was saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$screen` | `string` | Screen ID. |
| `$section` | `string` | Section ID. |
| `$object_id` | `int` | What the settings are about. |
| `$result` | `array<string, mixed>` | What the save callback returned (`message`, `reload`). |
| `$user_id` | `int` | Person who saved. |

**Since:** 1.15.0

#### `clanbite_settings_sections`

*Filter* · `inc/settings-screens/functions.php`

Filters every section of every settings screen: add, remove or reorder. Prefer `clanbite_register_settings_section()` to add one.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sections` | `array<string, array<string, mixed>>` | Section ID => definition. |
| `$screen` | `string` | Screen ID. |
| `$object_id` | `int` | What the settings are about. |
| `$user_id` | `int` | Person looking. |

**Since:** 1.15.0

#### `clanbite_settings_sections_{screen}`

*Filter* · `inc/settings-screens/functions.php`

This filter is documented in inc/settings-screens/functions.php

_No arguments._

#### `clanbite_single_main_landmark`

*Filter* · `clanbite.php`

Filters whether a Clanbite PHP page on a classic theme is kept to one `main` landmark.

| Parameter | Type | Description |
| --- | --- | --- |
| `$one` | `bool` | Default true. |
| `$template` | `string` | Template file chosen for the request. |

**Since:** 1.13.0

#### `clanbite_site_connections_enabled`

*Filter* · `inc/functions-site-connections.php`

Filters whether connections with other Clanbite sites are allowed.

Returning true counts as the site owner's consent: only do so when they have agreed to what is sent.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Whether the administrator turned the setting on. |

**Since:** 1.7.0

#### `clanbite_skeleton_args`

*Filter* · `inc/skeleton.php`

Filters the arguments of a skeleton before it is built.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Arguments passed to `clanbite_render_skeleton()`. |
| `$type` | `string` | Skeleton slug. |

**Since:** 1.7.0

#### `clanbite_skeleton_classes`

*Filter* · `inc/skeleton.php`

Filters the CSS classes of a skeleton primitive.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `string[]` | CSS classes. |
| `$type` | `string` | Skeleton preset the primitive belongs to. |
| `$args` | `array<string, mixed>` | Arguments passed to `clanbite_skeleton_element()`. |

**Since:** 1.7.0

#### `clanbite_skeleton_html`

*Filter* · `inc/skeleton.php`

Filters the finished HTML of any skeleton: the one place to restyle or replace them all.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | HTML. |
| `$type` | `string` | Skeleton slug. |
| `$args` | `array<string, mixed>` | Arguments the skeleton was built with. |

**Since:** 1.7.0

#### `clanbite_skeleton_html_{type}`

*Filter* · `inc/skeleton.php`

Filters the finished HTML of one kind of skeleton (`clanbite_skeleton_html_avatar`, `clanbite_skeleton_html_card`…).

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | HTML. |
| `$args` | `array<string, mixed>` | Arguments the skeleton was built with. |

**Since:** 1.7.0

#### `clanbite_skeletons`

*Filter* · `inc/skeleton.php`

Filters the registered skeletons, for example to remove or swap one site-wide.

| Parameter | Type | Description |
| --- | --- | --- |
| `$skeletons` | `array<string, array<string, mixed>>` | Definitions keyed by slug. |

**Since:** 1.7.0

#### `clanbite_social_tags`

*Filter* · `inc/class-social-tags.php`

Filters the finished link preview tags.

| Parameter | Type | Description |
| --- | --- | --- |
| `$tags` | `string[]` | One tag per entry (complete `<meta … />` elements). |
| `$args` | `array<string, mixed>` | The page. |

**Since:** 1.15.2

#### `clanbite_social_tags_args`

*Filter* · `inc/class-social-tags.php`

Filters the values the link preview tags are built from.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | The page (see `Social_Tags::html()`). |

**Since:** 1.15.2

#### `clanbite_stat_value`

*Filter* · `inc/stats/functions.php`

Filters a community number.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `int\|float\|null` | The number; null for none. |
| `$slug` | `string` | Stat slug. |
| `$subject_id` | `int` | Whose number. |
| `$viewer_id` | `int` | Person looking. |
| `$stat_args` | `array<string, mixed>` | The stat's extra settings. |

**Since:** 1.10.0

#### `clanbite_steam_achievement_unlocked`

*Action* · `inc/steam/class-steam-sync.php`

Fires when a member unlocks an achievement that was not there at the previous sync (not for the first sync).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Member. |
| `$appid` | `int` | Steam app ID. |
| `$name` | `string` | Steam's name for the achievement. |

**Since:** 1.15.0

#### `clanbite_steam_avatar_hosts`

*Filter* · `inc/steam/class-steam-avatar-import.php`

Filters which hosts a Steam avatar may be downloaded from (regular expressions matched against the whole host name).

| Parameter | Type | Description |
| --- | --- | --- |
| `$patterns` | `array<int, string>` | Host patterns. |

**Since:** 1.15.0

#### `clanbite_steam_ban_detected`

*Action* · `inc/steam/class-steam-sync.php`

Fires the first time a member's Steam account is seen with a VAC or game ban. Staff only: never show it publicly.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Member. |
| `$bans` | `array<string, mixed>` | Steam's ban record. |

**Since:** 1.15.0

#### `clanbite_steam_before_redirect`

*Action* · `inc/steam/class-steam-flow.php`

Fires just before the sign-in flow sends the visitor elsewhere.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Destination. |

**Since:** 1.15.0

#### `clanbite_steam_can_see`

*Filter* · `inc/steam/class-steam-visibility.php`

Filters whether a viewer may see a kind of a member's Steam information.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `bool` | Whether the member's own choice allows it. |
| `$user_id` | `int` | Member whose information it is. |
| `$kind` | `string` | `games`, `playtime`, `achievements`, `status` or `friends`. |
| `$viewer_id` | `int` | Person looking (0 when signed out). |

**Since:** 1.15.0

#### `clanbite_steam_connected`

*Filter* · `inc/extensions/steam/functions.php`

Filters whether Clanbite may contact Steam.

| Parameter | Type | Description |
| --- | --- | --- |
| `$connected` | `bool` | Whether the extension is installed and the owner ticked "Connect to Steam". |

**Since:** 1.15.0

#### `clanbite_steam_extension_active`

*Filter* · `inc/extensions/steam/functions.php`

Filters whether the Steam extension is considered active.

| Parameter | Type | Description |
| --- | --- | --- |
| `$active` | `bool` | True when `clanbite_steam` is in the installed-extensions option. |

**Since:** 1.15.0

#### `clanbite_steam_game`

*Filter* · `inc/steam/class-steam-library.php`

Filters a Steam game as shown on the site, after it was matched to a game page and its picture chosen.

| Parameter | Type | Description |
| --- | --- | --- |
| `$game` | `array<string, mixed>` | `appid`, `name`, `url`, `image`, `matched`, `steam_image`. |
| `$page` | `array<string, mixed>\|null` | The matching game page, or null. |

**Since:** 1.15.0

#### `clanbite_steam_image_url`

*Filter* · `inc/steam/class-steam-library.php`

Filters the address of Steam's picture for a game, which is only used when the owner chose "Steam's picture" for games without one of their own.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Address. |
| `$appid` | `int` | Steam app ID. |

**Since:** 1.15.0

#### `clanbite_steam_linked`

*Action* · `inc/steam/class-steam-accounts.php`

Fires when a member links a Steam account (also when one registers through Steam).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Member. |
| `$steam_id` | `string` | 64-bit Steam ID. |

**Since:** 1.15.0

#### `clanbite_steam_playtime_milestone`

*Action* · `inc/steam/class-steam-sync.php`

Fires when a member's total Steam playtime passes 10, 50, 100, 250, 500, 1,000, 2,500, 5,000 or 10,000 hours.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Member. |
| `$step` | `int` | The milestone, in hours. |
| `$hours` | `int` | Total hours now. |

**Since:** 1.15.0

#### `clanbite_steam_rate_limit`

*Filter* · `inc/steam/class-steam-flow.php`

Filters how many times a visitor may start a Steam sign-in per hour.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Starts per hour (default 30). |

**Since:** 1.15.0

#### `clanbite_steam_registered`

*Action* · `inc/steam/class-steam-accounts.php`

Fires after a member was created by signing in with Steam, before they are signed in.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | New member. |
| `$steam_id` | `string` | 64-bit Steam ID. |
| `$summary` | `array<string, mixed>\|null` | Steam's profile summary, when it could be fetched. |

**Since:** 1.15.0

#### `clanbite_steam_registration_open`

*Filter* · `inc/steam/class-steam-accounts.php`

Filters whether a new visitor may create an account by signing in with Steam.

| Parameter | Type | Description |
| --- | --- | --- |
| `$open` | `bool` | Whether registration is open under the Steam setting. |

**Since:** 1.15.0

#### `clanbite_steam_synced`

*Action* · `inc/steam/class-steam-sync.php`

Fires after a member's Steam data was refreshed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Member. |
| `$profile` | `array<string, mixed>` | What is stored about the member's Steam profile. |
| `$full` | `bool` | Whether games and achievements were refreshed. |

**Since:** 1.15.0

#### `clanbite_steam_unlinked`

*Action* · `inc/steam/class-steam-accounts.php`

Fires after a member's Steam account was unlinked and its stored data deleted.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Member. |
| `$steam_id` | `string` | The Steam ID that was linked. |

**Since:** 1.15.0

#### `clanbite_theme_fit_default_button_radius`

*Filter* · `inc/class-theme-fit.php`

Filters the button shape used when a block theme does not declare one (WordPress's own Button block default, a pill).

| Parameter | Type | Description |
| --- | --- | --- |
| `$radius` | `string` | A length in pixels such as `9999px` or `0`. |

**Since:** 1.15.1

#### `clanbite_theme_fit_enabled`

*Filter* · `inc/class-theme-fit.php`

Filters whether Clanbite takes its colours and rounding from the active block theme.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

**Since:** 1.15.1

#### `clanbite_theme_fit_tokens`

*Filter* · `inc/class-theme-fit.php`

Filters the tokens taken from the theme, before they are printed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$tokens` | `array<string, string>` | CSS custom property => value (every value has been checked as a plain colour or length). |
| `$styles` | `array<string, mixed>` | The theme's merged global styles. |

**Since:** 1.15.1

#### `clanbite_time_html`

*Filter* · `inc/functions-time.php`

Filters a `<time>` element Clanbite prints.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Escaped markup. |
| `$ts` | `int` | Unix timestamp of the moment. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_time_text`

*Filter* · `inc/functions-time.php`

Filters a date or time as Clanbite shows it, everywhere.

| Parameter | Type | Description |
| --- | --- | --- |
| `$text` | `string` | The text. |
| `$ts` | `int` | Unix timestamp of the moment. |
| `$args` | `array<string, mixed>` | `type`, `format`, `context`, `gmt`, `now`. |

**Since:** 1.15.0

#### `clanbite_time_text_{context}`

*Filter* · `inc/functions-time.php`

Filters a date or time in one place. The dynamic part is the context.

| Parameter | Type | Description |
| --- | --- | --- |
| `$text` | `string` | The text. |
| `$ts` | `int` | Unix timestamp of the moment. |
| `$args` | `array<string, mixed>` | `type`, `format`, `context`, `gmt`, `now`. |

**Since:** 1.15.0

#### `clanbite_titled_blocks`

*Filter* · `inc/block-title.php`

Filters which blocks offer a title.

Runs while blocks register, so add to it before `init`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$blocks` | `string[]` | Block names. |

**Since:** 1.10.0

#### `clanbite_toast_config`

*Filter* · `inc/toasts.php`

Filters the configuration object sent to the browser as `window.clanbiteToastConfig`.

This is the last word before the page prints: use it to change any value (including the `i18n` strings) or to
pass your own keys to a script that reads the config.

| Parameter | Type | Description |
| --- | --- | --- |
| `$browser_config` | `array<string, mixed>` | `enabled`, `position`, `positions` (allowed slugs), `duration` (ms, 0 = until closed), `max`, `pauseOnHover`, `showTimer`, `i18n`. |
| `$settings` | `array<string, mixed>` | The validated settings from `clanbite_get_toast_settings()`. |

**Since:** 1.5.0

#### `clanbite_toast_custom_duration_range`

*Filter* · `inc/toasts.php`

Filters the range allowed for a custom popup length (Settings → Notifications → Popups).

| Parameter | Type | Description |
| --- | --- | --- |
| `$range` | `array{min: int, max: int}` | Shortest and longest length in whole seconds (default 1 to 300). |

**Since:** 1.5.0

#### `clanbite_toast_durations`

*Filter* · `inc/toasts.php`

Filters how long a toast can stay on screen (the choices in Settings → Notifications → Popups).

Keys are whole seconds as strings, or `custom` (the seconds typed into the custom length field); `0` means "until it
is closed". `5` must stay in the list: it is the fallback.

| Parameter | Type | Description |
| --- | --- | --- |
| `$choices` | `array<string, string>` | Seconds => translated label. |

**Since:** 1.5.0

#### `clanbite_toast_positions`

*Filter* · `inc/toasts.php`

Filters the screen positions a toast can appear in (the choices in Settings → Notifications → Popups).

A position you add needs a matching `.clanbite-toast-stack--{slug}` rule in your CSS. `top-right` must stay in the
list: it is the fallback.

| Parameter | Type | Description |
| --- | --- | --- |
| `$positions` | `array<string, string>` | Position slug => translated label. |

**Since:** 1.5.0

#### `clanbite_toast_settings`

*Filter* · `inc/toasts.php`

Filters the toast settings before they are used (PHP) and sent to the browser (`clanbiteToastConfig`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$settings` | `array{enabled: bool, position: string, duration_ms: int, max: int, pause_on_hover: bool, show_timer: bool}` | `enabled`; `position` (a key of `clanbite_toast_positions()`); `duration_ms` (0 = until closed); `max` (toasts shown at once per corner); `pause_on_hover` (hovering pauses the countdown); `show_timer` (the countdown bar along the bottom of each toast). |

**Since:** 1.5.0

#### `clanbite_toasts_available`

*Filter* · `inc/toasts.php`

Filters whether popups are available (Notifications is on and "Show popups" is not switched off).

| Parameter | Type | Description |
| --- | --- | --- |
| `$available` | `bool` | False when the Notifications extension or its "Show popups" switch is off. |

**Since:** 1.5.0

#### `clanbite_url_slug_areas`

*Filter* · `inc/url-slugs.php`

Filter the areas with an editable address slug. An add-on that owns such an area adds it, so no other area can take its slug.

| Parameter | Type | Description |
| --- | --- | --- |
| `$areas` | `array<string, array{default: string, post_type: string, current: callable}>` | Areas. |

**Since:** 1.9.0

#### `clanbite_visibility_container_editor_script_handle`

*Filter* · `clanbite.php`

Filter the editor script handle used to localize visibility-container role data.

Default is the handle WordPress registered for the block’s `editorScript` (from block.json).

| Parameter | Type | Description |
| --- | --- | --- |
| `$handle` | `string` | Editor script handle. |

#### `clanbite_visibility_container_should_show`

*Filter* · `inc/Blocks/Visibility_Container.php`

Whether to render the visibility container’s inner blocks for this request.

| Parameter | Type | Description |
| --- | --- | --- |
| `$visible` | `bool` | Resolved visibility before this filter. |
| `$attributes` | `array<string, mixed>` | Block attributes. |
| `$block` | `\WP_Block\|null` | Block instance. |

#### `clanbite_wordban_masked_html`

*Filter* · `inc/class-wordban.php`

Filter HTML after the word mask runs on text nodes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$out` | `string` | Masked HTML. |
| `$html` | `string` | Original HTML. |

#### `clanbite_wordban_masked_plain_text`

*Filter* · `inc/class-wordban.php`

Filter plain text after the word mask runs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$out` | `string` | Masked text. |
| `$text` | `string` | Original text. |

#### `clanbite_wordban_merged_tokens`

*Filter* · `inc/class-wordban.php`

Filter merged canonical banned tokens/phrases after defaults and the option list are combined.

Each entry is either a single normalized token (letters only) or a space-separated phrase of tokens.

| Parameter | Type | Description |
| --- | --- | --- |
| `$merged` | `array<int, string>` | Merged list. |

#### `login_redirect`

*Filter* · `inc/steam/class-steam-flow.php`

WordPress's own filter for where a member goes after signing in; Clanbite's "after sign-in" setting hooks it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$target` | `string` | Where to go. |
| `$redirect` | `string` | Where the visitor asked to go, if anywhere. |
| `$user` | `\WP_User\|\WP_Error` | The member. |

#### `wp_authenticate_user`

*Filter* · `inc/steam/class-steam-accounts.php`

WordPress's own filter for refusing a member at sign-in, applied here exactly as for a password sign-in.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `\WP_User\|\WP_Error` | The member, or an error to refuse them. |
| `$password` | `string` | No password is involved with Steam, so this is empty. |

**Since:** 1.15.0

#### `wp_login`

*Action* · `inc/steam/class-steam-accounts.php`

WordPress's own sign-in action, fired here so Points, Awards and memberships see a normal sign-in.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_login` | `string` | Username. |
| `$user` | `\WP_User` | The member. |

## Matches

#### `clanbite_active_sport`

*Filter* · `inc/extensions/matches/sports.php`

Filters the slug of the sport in use.

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | Slug from the match, or else from the Matches setting. |
| `$match_id` | `int` | Match post ID, or 0 when asking for the site's own. |

**Since:** 1.14.0

#### `clanbite_cross_site_sync_incoming_created`

*Action* · `inc/class-cross-site-match-sync.php`

Fires after this site created a match from a peer sync request.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | New local `clanbite_match` ID. |
| `$body` | `array` | Request body. |
| `$home_team_id` | `int` | Local home team ID. |

#### `clanbite_cross_site_sync_incoming_payload`

*Filter* · `inc/class-cross-site-match-sync.php`

Filter incoming peer-sync body after signature verification (mutate with care).

| Parameter | Type | Description |
| --- | --- | --- |
| `$body` | `array` | Decoded JSON body. |
| `$source_host` | `string` | Normalized host from `source_site` (may be empty before you fix `source_site`). |

#### `clanbite_cross_site_sync_key`

*Filter* · `inc/class-cross-site-match-sync.php`

Filter the legacy HMAC key for cross-site match sync (optional).

When non-empty, requests use the older `timestamp:hex_hmac` header instead of Ed25519 `v1:…`.
Prefer the default automatic Ed25519 handshake; use this only for backward compatibility.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | Legacy shared secret; empty uses automatic per-site keys. |

#### `clanbite_cross_site_sync_outbound_payload`

*Filter* · `inc/class-cross-site-match-sync.php`

Filter outbound peer-sync payload before signing and POST.

| Parameter | Type | Description |
| --- | --- | --- |
| `$body` | `array` | Payload (do not remove required keys without replacing behavior). |
| `$challenge_id` | `int` | Local challenge ID. |
| `$match_id` | `int` | Local match ID. |
| `$challenged_team_id` | `int` | Challenged team ID on this site. |
| `$snapshot` | `array` | Remote snapshot from the challenge form. |

#### `clanbite_cross_site_sync_push_failed`

*Action* · `inc/class-cross-site-match-sync.php`

Fires when outbound peer match sync fails (HTTP transport or WP_Error).

| Parameter | Type | Description |
| --- | --- | --- |
| `$response` | `\WP_Error` | Error object. |
| `$url` | `string` | Remote REST URL. |
| `$body` | `array` | Payload that was sent. |

#### `clanbite_cross_site_sync_push_rejected`

*Action* · `inc/class-cross-site-match-sync.php`

Fires when the peer returns a non-success sync response.

| Parameter | Type | Description |
| --- | --- | --- |
| `$code` | `int` | HTTP status. |
| `$data` | `array` | Decoded body (may be empty). |
| `$url` | `string` | Remote REST URL. |
| `$body` | `array` | Outbound payload. |

#### `clanbite_cross_site_sync_push_succeeded`

*Action* · `inc/class-cross-site-match-sync.php`

Fires after a peer site successfully stored the mirrored match.

| Parameter | Type | Description |
| --- | --- | --- |
| `$challenge_id` | `int` | Local challenge ID. |
| `$local_match_id` | `int` | Local match ID. |
| `$peer_match_id` | `int` | Match ID on the peer site. |
| `$peer_origin` | `string` | Peer site origin URL. |
| `$body` | `array` | Outbound payload. |

#### `clanbite_cross_site_sync_verify_source`

*Filter* · `inc/class-cross-site-match-sync.php`

Whether to accept an incoming sync from this source host after the signature is valid.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allow` | `bool` | Default true. |
| `$source_host` | `string` | Normalized host from `source_site`. |
| `$body` | `array` | Full decoded body. |

#### `clanbite_game_request_decided`

*Action* · `inc/extensions/matches/class-games.php`

Fires after the site owner answered a request for a game, mode or map.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `array<string, mixed>` | The request, with its new `status`. |

**Since:** 1.14.0

#### `clanbite_game_requested`

*Action* · `inc/extensions/matches/class-games.php`

Fires after a captain or player asked for a game, mode or map.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `array<string, mixed>` | The request. |

**Since:** 1.14.0

#### `clanbite_games_slug`

*Filter* · `inc/extensions/matches/class-games.php`

Filters the first part of game page addresses. After changing it, flush the permalinks (Settings → Permalinks → Save).

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | Saved slug, or an empty string for the default. |

**Since:** 1.14.0

#### `clanbite_match_block_wrapper_attributes`

*Filter* · `src/blocks/matches/match-card/render.php`

Filter: `clanbite_match_block_wrapper_attributes` — attribute array passed to `get_block_wrapper_attributes()` for Match blocks.

| Parameter | Type | Description |
| --- | --- | --- |
| `$wrapper_attrs` | `array` | Attribute map (empty default). |
| `$block_name` | `string` | Block name (e.g. `clanbite/match-card`). |
| `$block` | `WP_Block` | Block instance. |

*Also fired in:* `src/blocks/matches/match-list/render.php`

#### `clanbite_match_card_block_inner_markup`

*Filter* · `src/blocks/matches/match-card/render.php`

Filter: `clanbite_match_card_block_inner_markup` — inner HTML for the Match card block (inside the wrapper div).

| Parameter | Type | Description |
| --- | --- | --- |
| `$markup` | `string` | Default inner markup. |
| `$attrs` | `array` | Block attributes. |
| `$block` | `WP_Block` | Block instance. |

#### `clanbite_match_event_item`

*Filter* · `inc/extensions/matches/class-match-events-view.php`

Filters how one match event is described on the timeline and in REST.

| Parameter | Type | Description |
| --- | --- | --- |
| `$item` | `array<string, mixed>` | What is shown. |
| `$event` | `array<string, mixed>` | Stored event. |

**Since:** 1.13.0

#### `clanbite_match_event_recorded`

*Action* · `inc/extensions/matches/class-match-events.php`

Fires after a match event was stored.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$event_id` | `int` | Event ID. |
| `$row` | `array<string, mixed>` | Stored fields, including `authority` and `source_id`. |

**Since:** 1.13.0

#### `clanbite_match_event_removed`

*Action* · `inc/extensions/matches/class-match-events.php`

Fires after a match event was taken back.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$event_id` | `int` | Event ID. |
| `$user_id` | `int` | Who removed it. |

**Since:** 1.13.0

#### `clanbite_match_event_resolve_player`

*Filter* · `inc/extensions/matches/class-match-events.php`

Filters which player a reference names, for example to map game account IDs to members. The result must still be on a roster in the match.

| Parameter | Type | Description |
| --- | --- | --- |
| `$player` | `int` | User ID matched by ID or profile slug, or 0. |
| `$reference` | `mixed` | What was sent (an integer or string). |
| `$match_id` | `int` | Match post ID. |
| `$source_id` | `int` | Reporting server, or 0 for a person. |

**Since:** 1.13.0

#### `clanbite_match_event_resolve_team`

*Filter* · `inc/extensions/matches/class-match-events.php`

Filters which team a reference names, for example to map a server's own team names. The result must still be a published team, and one that is in the match.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team` | `int` | Team ID matched by ID or slug, or 0. |
| `$reference` | `mixed` | What was sent (an integer or string). |
| `$source_id` | `int` | Reporting server, or 0 for a person. |

**Since:** 1.13.0

#### `clanbite_match_event_types`

*Filter* · `inc/extensions/matches/class-match-events.php`

Filters the kinds of match event, so an add-on can add its own (a goal, a bomb plant, a lap).

| Parameter | Type | Description |
| --- | --- | --- |
| `$types` | `array<string, array{label: string, kind: string, side: bool}>` | Keyed by type slug (max 32 characters). |

**Since:** 1.13.0

#### `clanbite_match_evidence_max_bytes`

*Filter* · `inc/extensions/matches/class-evidence-files.php`

Filters the largest evidence picture accepted, in bytes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$bytes` | `int` | Default 5 MB. |

**Since:** 1.13.0

#### `clanbite_match_evidence_trust_upload`

*Filter* · `inc/extensions/matches/class-evidence-files.php`

Filters whether a file that PHP did not receive as an upload may be taken (for tests and for code that hands over its own files). Real requests never need this.

| Parameter | Type | Description |
| --- | --- | --- |
| `$trust` | `bool` | Whether to trust the file. Default false. |
| `$file` | `array<string, mixed>` | The `$_FILES` entry. |

**Since:** 1.13.0

#### `clanbite_match_list_block_inner_markup`

*Filter* · `src/blocks/matches/match-list/render.php`

Filter: `clanbite_match_list_block_inner_markup` — inner HTML for the Match list block (inside the wrapper div).

| Parameter | Type | Description |
| --- | --- | --- |
| `$markup` | `string` | Default inner markup. |
| `$attributes` | `array` | Block attributes. |
| `$block` | `WP_Block` | Block instance. |

#### `clanbite_match_report_adapters`

*Filter* · `inc/extensions/matches/class-report-webhook.php`

Filters the report formats. Add one to support a particular game or server plugin: its `normalise` callback receives the decoded request and the source, and returns a list of events in Clanbite's format (each with `id`, `type` and either `match` or `home_team` and `away_team`). Everything it returns is checked exactly like the native format.

| Parameter | Type | Description |
| --- | --- | --- |
| `$adapters` | `array<string, array{label: string, normalise: callable\|null}>` | Keyed by slug. |

**Since:** 1.13.0

#### `clanbite_match_report_event`

*Filter* · `inc/extensions/matches/class-report-webhook.php`

Filters one event of a report before it is checked, for example to translate a field, add the match it belongs to, or drop it. Return the event, or false to ignore it. It still has to pass every check afterwards.

| Parameter | Type | Description |
| --- | --- | --- |
| `$raw` | `array<string, mixed>` | The event, in Clanbite's format. |
| `$source` | `array<string, mixed>` | The reporting source, without its secret. |
| `$index` | `int` | Its place in the report. |

**Since:** 1.13.0

#### `clanbite_match_report_ignored`

*Action* · `inc/extensions/matches/class-report-webhook.php`

Fires when an event in a report was not taken, with the reason (`no_matching_match`, `unknown_team`, `duplicate` and so on).

| Parameter | Type | Description |
| --- | --- | --- |
| `$source` | `array<string, mixed>` | The reporting source, without its secret. |
| `$index` | `int` | Its place in the report. |
| `$reason` | `string` | Why it was ignored. |
| `$raw` | `array<string, mixed>` | The event as sent. |

**Since:** 1.13.0

#### `clanbite_match_report_listener_enabled`

*Filter* · `inc/extensions/matches/class-report-sources.php`

Filters whether the match report webhook listens.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | The Matches setting, false unless the owner ticked it. |

**Since:** 1.13.0

#### `clanbite_match_report_may_report`

*Filter* · `inc/extensions/matches/class-report-webhook.php`

Filters whether a reporting source may report on a match now.

| Parameter | Type | Description |
| --- | --- | --- |
| `$may` | `bool` | Whether it may. |
| `$source` | `array<string, mixed>` | Source, without its secret. |
| `$match_id` | `int` | Match post ID. |

**Since:** 1.13.0

#### `clanbite_match_report_rate_limit`

*Filter* · `inc/extensions/matches/class-report-webhook.php`

Filters how many deliveries a source may make a minute.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 120. |
| `$source` | `array<string, mixed>` | Source, without its secret. |

**Since:** 1.13.0

#### `clanbite_match_report_received`

*Action* · `inc/extensions/matches/class-report-webhook.php`

Fires after a report from a reporting source was processed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$source` | `array<string, mixed>` | The reporting source, without its secret. |
| `$accepted` | `int` | Events taken. |
| `$ignored` | `int` | Events ignored. |

**Since:** 1.13.0

#### `clanbite_match_report_require_https`

*Filter* · `inc/extensions/matches/class-report-webhook.php`

Filters whether reports must arrive over HTTPS. Local and development sites are excused.

| Parameter | Type | Description |
| --- | --- | --- |
| `$required` | `bool` | Whether to refuse plain HTTP. |

**Since:** 1.13.0

#### `clanbite_match_rest_prepare`

*Filter* · `inc/extensions/matches/class-matches-rest.php`

Filter: `clanbite_match_rest_prepare` — shaped match row for REST (`collection` or `single`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$item` | `array<string, mixed>` | Row data. |
| `$post` | `WP_Post` | Match post. |
| `$request` | `WP_REST_Request` | Request instance. |
| `$context` | `string` | `collection` or `single`. |

#### `clanbite_match_result_appealed`

*Action* · `inc/extensions/matches/class-result-disputes.php`

Fires after a team appealed a referee's decision.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$team` | `int` | Appealing team ID. |
| `$user_id` | `int` | Who appealed. |

**Since:** 1.13.0

#### `clanbite_match_result_confirmed`

*Action* · `inc/extensions/matches/class-result-disputes.php`

Fires when both teams reported the same score and it became the result.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$home` | `int` | Home score. |
| `$away` | `int` | Away score. |

**Since:** 1.13.0

#### `clanbite_match_result_decided`

*Action* · `inc/extensions/matches/class-result-disputes.php`

Fires when a referee's or the site owner's decision becomes the result. Use it for consequences of your own, such as taking points from a team found to have reported falsely.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$decision` | `array<string, mixed>` | `home`, `away`, `reason`, `finding`, `fault_team`, `ban_days`, `user`, `time`. |

**Since:** 1.13.0

#### `clanbite_match_result_disputed`

*Action* · `inc/extensions/matches/class-result-disputes.php`

Fires when a match result becomes disputed and needs a referee.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$reason` | `string` | `mismatch` (the reports differ) or `no_reply` (one team did not answer in time). |

**Since:** 1.13.0

#### `clanbite_match_result_evidence_added`

*Action* · `inc/extensions/matches/class-result-disputes.php`

Fires after a team added evidence to a disputed match result.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$team` | `int` | Team ID. |
| `$user_id` | `int` | Who added it. |

**Since:** 1.13.0

#### `clanbite_match_result_recorded`

*Action* · `inc/extensions/matches/class-extension-matches.php`

Fires when a match is finished and its result is final.

Use it for rewards, awards and statistics. `winner_team_id` and `loser_team_id` are 0 for a draw, and also 0 for a side that
is an external opponent (not a team on this site). It fires once for a match, except that a delivery interrupted by an error
is repeated: make what you do safe to repeat.

| Parameter | Type | Description |
| --- | --- | --- |
| `$post_id` | `int` | Match post ID. |
| `$result` | `array<string, mixed>` | Keys: `home_team_id`, `away_team_id`, `home_score`, `away_score`, `winner_team_id`, `loser_team_id`. |
| `$extension` | `Matches` | Matches extension instance. |

**Since:** 1.11.0

#### `clanbite_match_result_reported`

*Action* · `inc/extensions/matches/class-result-disputes.php`

Fires after a team reported a match score. The score is not included: the other team may not know it yet.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$team` | `int` | Reporting team ID. |
| `$user_id` | `int` | Who reported. |

**Since:** 1.13.0

#### `clanbite_match_saved`

*Action* · `inc/extensions/matches/class-extension-matches.php`

Fires after Clanbite validates a match post on save.

Use to trigger side-effects (e.g. optional activity-feed integrations) when a match is
scheduled/updated and its visibility may affect who should see it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$post_id` | `int` | Match post ID. |
| `$post` | `WP_Post` | Match post object. |
| `$extension` | `Matches` | Matches extension instance. |

#### `clanbite_match_scorer_authority`

*Filter* · `inc/extensions/matches/class-match-events-view.php`

Filters who may use the live scorer, and with what authority.

| Parameter | Type | Description |
| --- | --- | --- |
| `$authority` | `string` | `official`, `shared` or empty. |
| `$match_id` | `int` | Match post ID. |
| `$user_id` | `int` | User ID. |

**Since:** 1.13.0

#### `clanbite_match_squad_enabled`

*Filter* · `inc/extensions/matches/class-match-squad.php`

Filters whether a match offers squad picking.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | True when the match's sport lists positions. |
| `$match_id` | `int` | Match post ID. |

**Since:** 1.16.0

#### `clanbite_match_squad_limits`

*Filter* · `inc/extensions/matches/class-match-squad.php`

Filters how many starters and substitutes a match's squad may have.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limits` | `array{starters: int, bench: int}` | Sizes from the match's sport. |
| `$match_id` | `int` | Match post ID. |

**Since:** 1.16.0

#### `clanbite_match_squad_player_visible`

*Filter* · `inc/extensions/matches/class-match-squad.php`

Filters whether a player appears in a squad shown to this person. Return false to hide a player (a site that must not name its junior members, say). The person's own team managers always see their own selection.

| Parameter | Type | Description |
| --- | --- | --- |
| `$visible` | `bool` | Whether the player is shown. Default true. |
| `$user_id` | `int` | The player. |
| `$match_id` | `int` | Match post ID. |
| `$viewer` | `int` | Person looking, 0 for a visitor. |

**Since:** 1.16.0

#### `clanbite_match_squad_published`

*Action* · `inc/extensions/matches/class-match-squad.php`

Fires when a side's squad is published, the first time and after it was taken back.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$side` | `string` | `home` or `away`. |
| `$squad` | `array<string, mixed>` | The squad as stored. |
| `$user_id` | `int` | Who published it. |

**Since:** 1.16.0

#### `clanbite_match_squad_saved`

*Action* · `inc/extensions/matches/class-match-squad.php`

Fires after a side's squad was saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match_id` | `int` | Match post ID. |
| `$side` | `string` | `home` or `away`. |
| `$squad` | `array<string, mixed>` | The squad as stored (`starters`, `bench`, `published`). |
| `$user_id` | `int` | Who saved it. |

**Since:** 1.16.0

#### `clanbite_match_team_report_sources_enabled`

*Filter* · `inc/extensions/matches/class-report-sources.php`

Filters whether team managers may add their own reporting servers.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | The Matches setting, false unless the owner ticked it (and the listener is on). |

#### `clanbite_match_updates_team_record`

*Filter* · `inc/extensions/matches/class-team-records.php`

Filters whether a finished match is added to the wins, losses and draws stored on its teams.

Return false when another record is kept elsewhere (a league's own table, an import). The record is what the Team wins,
Team losses and Team record blocks show.

| Parameter | Type | Description |
| --- | --- | --- |
| `$update` | `bool` | Whether to update the teams' records. Default true. |
| `$match_id` | `int` | Match post ID. |
| `$result` | `array<string, mixed>` | Keys: `home_team_id`, `away_team_id`, `home_score`, `away_score`, `winner_team_id`, `loser_team_id`. Empty when the match no longer has a result. |

**Since:** 1.16.0

#### `clanbite_matches_defaults`

*Filter* · `inc/extensions/matches/class-extension-matches-admin.php`

Filter default Matches extension settings before they are merged with stored options.

| Parameter | Type | Description |
| --- | --- | --- |
| `$defaults` | `array<string, mixed>` | Keyed by option field id. |

#### `clanbite_matches_rest_collection_data`

*Filter* · `inc/extensions/matches/class-matches-rest.php`

Filter: `clanbite_matches_rest_collection_data` — JSON body for `GET clanbite/v1/matches` before encoding.

| Parameter | Type | Description |
| --- | --- | --- |
| `$body` | `array<string, mixed>` | Keys: `matches`, `total`, `pages`. |
| `$request` | `WP_REST_Request` | REST request instance. |

#### `clanbite_matches_rest_query_args`

*Filter* · `inc/extensions/matches/class-matches-rest.php`

Filter: `clanbite_matches_rest_query_args` — arguments passed to `WP_Query` for the matches collection route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Query arguments (invalid combinations may trigger SQL errors). |
| `$request` | `WP_REST_Request` | REST request instance. |

#### `clanbite_matches_result_confirmation_enabled`

*Filter* · `inc/extensions/matches/class-result-disputes.php`

Filters whether match results are confirmed by both teams.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | The Matches setting. |

**Since:** 1.13.0

#### `clanbite_matches_results`

*Filter* · `inc/extensions/matches/results.php`

Filters finished match results. They are already limited to what the viewer may see.

| Parameter | Type | Description |
| --- | --- | --- |
| `$results` | `array<int, array<string, mixed>>` | Results, newest first. |
| `$args` | `array<string, mixed>` | Query arguments. |

**Since:** 1.10.0

#### `clanbite_matches_sections`

*Filter* · `inc/extensions/matches/class-extension-matches-admin.php`

Filter Matches settings sections (tabs/sections in React or classic UI).

| Parameter | Type | Description |
| --- | --- | --- |
| `$sections` | `array<string, array<string, mixed>>` | Section id => config with `title` and `fields`. |

#### `clanbite_matches_standings`

*Filter* · `inc/extensions/matches/results.php`

Filters the league standings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$rows` | `array<int, array<string, mixed>>` | Standings, best first. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.10.0

#### `clanbite_matches_standings_use_matches`

*Filter* · `inc/extensions/matches/results.php`

Filters whether the league table is built from finished matches instead of the record kept on each team.

A sport that uses bonus points, a score table or tiebreakers always asks for it, because those need each match. Return false to keep
the stored record, at the cost of those features.

| Parameter | Type | Description |
| --- | --- | --- |
| `$use_matches` | `bool` | Whether to build the table from finished matches. |
| `$sport` | `array<string, mixed>` | The active sport's standings settings. |
| `$args` | `array<string, mixed>` | Arguments of the table. |

**Since:** 1.16.0

#### `clanbite_matches_user_can_referee`

*Filter* · `inc/extensions/matches/class-result-disputes.php`

Filters who may referee a match.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether they may. |
| `$match_id` | `int` | Match post ID. |
| `$user_id` | `int` | User ID. |

**Since:** 1.13.0

#### `clanbite_own_game_added`

*Action* · `inc/extensions/matches/class-games.php`

Fires after a team or a player added a game they play.

| Parameter | Type | Description |
| --- | --- | --- |
| `$kind` | `string` | `team` or `player`. |
| `$id` | `int` | Team post ID or user ID. |
| `$game` | `int` | Game ID. |

**Since:** 1.14.0

#### `clanbite_own_game_removed`

*Action* · `inc/extensions/matches/class-games.php`

Fires after a team or a player took a game off the games they play.

| Parameter | Type | Description |
| --- | --- | --- |
| `$kind` | `string` | `team` or `player`. |
| `$id` | `int` | Team post ID or user ID. |
| `$game` | `int` | Game ID. |

**Since:** 1.14.0

#### `clanbite_referee_desk_queue`

*Filter* · `inc/extensions/matches/class-referee-desk.php`

Filters the matches on the referee desk for a person.

| Parameter | Type | Description |
| --- | --- | --- |
| `$rows` | `array<int, array<string, mixed>>` | Rows: `id`, `title`, `url`, `teams`, `state`, `label`, `note`, `when`. |
| `$user_id` | `int` | The person looking. |

**Since:** 1.13.0

#### `clanbite_register_sports`

*Action* · `inc/extensions/matches/sports.php`

Fires when sport profiles are collected. Register yours with `clanbite_register_sport()`.

_No arguments._

**Since:** 1.14.0

#### `clanbite_sports`

*Filter* · `inc/extensions/matches/sports.php`

Filters the sport profiles.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sports` | `array<string, array<string, mixed>>` | Profiles keyed by slug, each already checked. |

**Since:** 1.14.0

#### `clanbite_standings_matches_limit`

*Filter* · `inc/extensions/matches/results.php`

Filters how many finished matches a league table reads.

A table is built from every finished match of its scope, newest first, so a table over more than this many would leave out the
oldest and show wrong totals. They are read a hundred at a time, so a high value costs time, not memory. Scope a table to a
season (Competitions) to keep it short.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Matches read. Default 2500. |

**Since:** 1.16.0

#### `clanbite_team_feed`

*Filter* · `inc/extensions/matches/class-team-feed.php`

Filters a team's feed before it is sent or shown.

| Parameter | Type | Description |
| --- | --- | --- |
| `$feed` | `array<string, mixed>` | Feed. |
| `$team` | `int` | Team post ID. |
| `$viewer` | `int` | Viewer (0 for anyone). |

**Since:** 1.13.0

#### `clanbite_team_feed_api_enabled`

*Filter* · `inc/extensions/matches/class-team-feed.php`

Filters whether other sites may read team feeds.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | The Matches setting, false unless the owner ticked it. |

**Since:** 1.13.0

#### `clanbite_team_feed_paging`

*Filter* · `inc/extensions/matches/class-team-feed.php`

Filters how a team feed pages its entries.

| Parameter | Type | Description |
| --- | --- | --- |
| `$paging` | `array{perPage: int, mode: string}` | `perPage` (1 to 100) and `mode` (`loadMore`, `scroll` or `pages`). |
| `$attributes` | `array<string, mixed>` | Block attributes. |

**Since:** 1.13.0

#### `clanbite_team_feed_push_allowed_url`

*Filter* · `inc/extensions/matches/class-team-feed-push.php`

Filters whether an address may receive a team's updates. Private network addresses are refused when sending, whatever this says.

| Parameter | Type | Description |
| --- | --- | --- |
| `$ok` | `bool` | Whether the address is allowed. |
| `$url` | `string` | The address. |

#### `clanbite_team_feed_push_body`

*Filter* · `inc/extensions/matches/class-team-feed-push.php`

Filters what is pushed to a team's subscriber. Only what a signed-out visitor could read in the team feed belongs here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$body` | `array<string, mixed>` | The payload: `type`, `site`, `team`, `cursor`, `more`, `entries`, `removed`. |
| `$team` | `int` | Team post ID. |
| `$subscriber` | `array<string, mixed>` | The subscriber, without its secret. |

#### `clanbite_team_feed_push_delivered`

*Action* · `inc/extensions/matches/class-team-feed-push.php`

Fires after a team's update was delivered to a subscriber.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team` | `int` | Team post ID. |
| `$subscriber` | `array<string, mixed>` | The subscriber, without its secret. |
| `$body` | `array<string, mixed>` | What was sent. |

#### `clanbite_team_feed_push_enabled`

*Filter* · `inc/extensions/matches/class-team-feed-push.php`

Filters whether this site pushes team feed updates to the sites and bots team managers add.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | The Matches setting, false unless the owner ticked it. |

#### `clanbite_team_feed_push_failed`

*Action* · `inc/extensions/matches/class-team-feed-push.php`

Fires after a delivery to a team's subscriber failed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team` | `int` | Team post ID. |
| `$subscriber` | `array<string, mixed>` | The subscriber, without its secret. |
| `$error` | `string` | What went wrong. |

#### `clanbite_team_feed_rate_limit`

*Filter* · `inc/extensions/matches/class-team-feed.php`

Filters how often one address may read team feeds, per minute.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 120. |

**Since:** 1.13.0

#### `clanbite_team_feed_redirect_rss_address`

*Filter* · `inc/extensions/matches/class-team-feed.php`

Filters whether a team's `/feed/` address goes to its Feed tab instead of WordPress's RSS feed of the team's comments.

| Parameter | Type | Description |
| --- | --- | --- |
| `$redirect` | `bool` | Whether to redirect. Default true. |
| `$team_id` | `int` | Team post ID. |

**Since:** 1.16.0

#### `clanbite_team_feed_wait_places`

*Filter* · `inc/extensions/matches/class-team-feed.php`

Filters how many readers may wait for news at once on the whole site. 0 turns waiting off.

| Parameter | Type | Description |
| --- | --- | --- |
| `$places` | `int` | Default 5. |

**Since:** 1.13.0

#### `clanbite_team_record_updated`

*Action* · `inc/extensions/matches/class-team-records.php`

Fires after a finished match was added to a team's record.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$outcome` | `string` | `win`, `loss` or `draw`. |
| `$match_id` | `int` | Match post ID. |

**Since:** 1.16.0

#### `clanbite_team_squad_saved`

*Action* · `inc/extensions/matches/class-squad.php`

Fires after a team's shirt numbers and positions were saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$map` | `array<int, array{number: int\|null, position: string}>` | User ID => number and position, as stored. |

**Since:** 1.16.0

#### `clanbite_viewer_can_see_match`

*Filter* · `inc/extensions/matches/class-extension-matches.php`

Filter whether a viewer may see a match (REST, blocks, templates).

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Default decision from Clanbite visibility rules. |
| `$post` | `WP_Post` | Match post. |
| `$viewer_id` | `int` | Viewer user ID (0 for guests). |

## Notifications

#### `clanbite_before_insert_notification`

*Filter* · `inc/extensions/notifications/class-notification-data-access.php`

Filter notification data before insertion.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array` | Notification data. |

#### `clanbite_format_notification_response`

*Filter* · `inc/extensions/notifications/class-notification-rest-controller.php`

Filter formatted notification for API response.

| Parameter | Type | Description |
| --- | --- | --- |
| `$formatted` | `array` | Formatted notification. |
| `$notification` | `object` | Original notification object. |

#### `clanbite_notification_action_`

*Filter* · `inc/extensions/notifications/class-notification-data-access.php`

Execute a notification action.

Handlers should return an array with 'success', 'message', and optionally 'redirect'.

| Parameter | Type | Description |
| --- | --- | --- |
| `$result` | `array\|null` | Initial result (null). |
| `$notification` | `object` | Notification object. |
| `$action` | `array` | Action config. |
| `$user_id` | `int` | User ID. |

#### `clanbite_notification_action_handler`

*Filter* · `inc/extensions/notifications/class-notification-data-access.php`

Generic notification action handler.

| Parameter | Type | Description |
| --- | --- | --- |
| `$result` | `array\|null` | Initial result (null). |
| `$handler` | `string` | Handler identifier. |
| `$notification` | `object` | Notification object. |
| `$action` | `array` | Action config. |
| `$user_id` | `int` | User ID. |

#### `clanbite_notification_deleted`

*Action* · `inc/extensions/notifications/class-notification-data-access.php`

Fires after a notification is deleted.

| Parameter | Type | Description |
| --- | --- | --- |
| `$notification_id` | `int` | Notification ID. |
| `$user_id` | `int` | User ID. |

#### `clanbite_notification_hydrate`

*Filter* · `inc/extensions/notifications/class-notification-data-access.php`

Filter a notification after hydration.

| Parameter | Type | Description |
| --- | --- | --- |
| `$row` | `object` | Notification object. |

#### `clanbite_notification_inserted`

*Action* · `inc/extensions/notifications/class-notification-data-access.php`

Fires after a notification is inserted.

| Parameter | Type | Description |
| --- | --- | --- |
| `$notification_id` | `int` | Notification ID. |
| `$data` | `array` | Notification data. |

#### `clanbite_notification_next_poll_interval`

*Filter* · `inc/extensions/notifications/class-notification-rest-controller.php`

Filter the next poll interval.

| Parameter | Type | Description |
| --- | --- | --- |
| `$next_poll` | `int` | Next poll interval in milliseconds. |
| `$new_notifications` | `array` | New notifications found. |
| `$user_id` | `int` | User ID. |

#### `clanbite_notification_poll_blocking_wait`

*Filter* · `inc/extensions/notifications/class-notification-rest-controller.php`

Filters whether `/notifications/poll` may sleep in a loop until it times out or new items arrive (long-polling).

| Parameter | Type | Description |
| --- | --- | --- |
| `$blocking` | `bool` | Defaults to the Notifications setting `poll_long_polling`. |
| `$user_id` | `int` | Polling user ID. |

#### `clanbite_notification_poll_interval`

*Filter* · `inc/extensions/notifications/class-notification-rest-controller.php`

Filter the polling check interval.

| Parameter | Type | Description |
| --- | --- | --- |
| `$interval` | `int` | Interval in seconds. |
| `$user_id` | `int` | User ID. |

#### `clanbite_notification_poll_tick`

*Action* · `inc/extensions/notifications/class-notification-rest-controller.php`

Action fired during each poll iteration.

Can be used to check for other real-time events.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | User ID. |
| `$since` | `string` | Since timestamp. |
| `$last_id` | `int` | Last notification ID. |

#### `clanbite_notification_poll_timeout`

*Filter* · `inc/extensions/notifications/class-notification-rest-controller.php`

Filter the polling timeout.

| Parameter | Type | Description |
| --- | --- | --- |
| `$timeout` | `int` | Timeout in seconds. |
| `$user_id` | `int` | User ID. |

#### `clanbite_notification_poll_transport`

*Filter* · `inc/extensions/notifications/class-notification-rest-controller.php`

Filter to use alternative transport (e.g., WebSockets).

Return a WP_REST_Response to bypass polling entirely.

| Parameter | Type | Description |
| --- | --- | --- |
| `$response` | `WP_REST_Response\|null` | Response or null to continue with polling. |
| `$user_id` | `int` | User ID. |
| `$since` | `string` | Since timestamp. |
| `$last_id` | `int` | Last notification ID. |
| `$request` | `WP_REST_Request` | Original request. |

#### `clanbite_notification_read`

*Action* · `inc/extensions/notifications/class-notification-data-access.php`

Fires after a notification is marked as read.

| Parameter | Type | Description |
| --- | --- | --- |
| `$notification_id` | `int` | Notification ID. |
| `$user_id` | `int` | User ID. |

#### `clanbite_notification_status_changed`

*Action* · `inc/extensions/notifications/class-notification-data-access.php`

Fires after a notification status is updated.

| Parameter | Type | Description |
| --- | --- | --- |
| `$notification_id` | `int` | Notification ID. |
| `$status` | `string` | New status. |

#### `clanbite_notification_transport_config`

*Filter* · `inc/extensions/notifications/class-notification-rest-controller.php`

Filter the notification transport configuration.

Use this to provide WebSocket configuration when available.

| Parameter | Type | Description |
| --- | --- | --- |
| `$config` | `array` | Transport configuration. |
| `$user_id` | `int` | Current user ID. |

#### `clanbite_notification_types`

*Filter* · `inc/extensions/notifications/functions.php`

Filter registered notification types.

Third-party developers can add their own types here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$types` | `array<string, array{label: string, icon: string}>` | Notification types. |

#### `clanbite_notifications_all_read`

*Action* · `inc/extensions/notifications/class-notification-data-access.php`

Fires after all notifications are marked as read.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | User ID. |
| `$count` | `int` | Number marked read. |

#### `clanbite_notifications_extension_active`

*Filter* · `inc/extensions/notifications/functions.php`

Filter whether notifications are considered active for theme and third-party checks.

| Parameter | Type | Description |
| --- | --- | --- |
| `$active` | `bool` | True when `clanbite_notifications` is in the installed-extensions option. |

#### `clanbite_player_notifications_page_markup`

*Filter* · `inc/extensions/notifications/functions.php`

Filter the full notifications subpage markup.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | HTML output. |

#### `clanbite_render_notification`

*Filter* · `inc/extensions/notifications/functions.php`

Filter the rendered notification HTML.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Rendered HTML. |
| `$notification` | `object` | Notification object. |
| `$compact` | `bool` | Compact mode. |

## Players

#### `clanbite_after_account_info_fields`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires after the fields on the Account Info settings panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |
| `$user` | `\WP_User` | Profile owner. |

#### `clanbite_after_player_name`

*Action* · `inc/player-name.php`

Fires after a player's name (print a badge, rank or tag beside it).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `\WP_User` | Player. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_after_profile_info_fields`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires after the fields on the Profile Info settings panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |
| `$user` | `\WP_User` | Profile owner. |

#### `clanbite_after_social_networks_fields`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires after the Social Networks fields on the player settings screen.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_before_account_info_fields`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires before the fields on the Account Info settings panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |
| `$user` | `\WP_User` | Profile owner. |

#### `clanbite_before_player_name`

*Action* · `inc/player-name.php`

Fires before a player's name (print something that belongs in front of it, such as a clan tag).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `\WP_User` | Player. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_before_profile_avatar_fields`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires before the avatar and cover upload fields on the Profile Info settings panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_before_profile_info_fields`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires before the fields on the Profile Info settings panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |
| `$user` | `\WP_User` | Profile owner. |

#### `clanbite_before_social_networks_fields`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires before the Social Networks fields on the player settings screen.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_load_player_settings_template`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the template used for the player settings route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$template` | `string` | Resolved template path. |

#### `clanbite_load_player_subpage_template`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filter the resolved player subpage template path.

| Parameter | Type | Description |
| --- | --- | --- |
| `$resolved` | `string` | Resolved path (may be empty). |
| `$sub` | `string` | Subpage slug. |
| `$located` | `string` | Theme or plugin PHP path. |

#### `clanbite_load_players_directory_template`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the resolved template path for the players directory.

| Parameter | Type | Description |
| --- | --- | --- |
| `$path` | `string` | Resolved template path. |
| `$located_theme_path` | `string` | Template path found in the active theme, if any. |

#### `clanbite_player_avatar_img_after`

*Action* · `inc/extensions/players/functions.php`

Fires after the player avatar &lt;img&gt; HTML is built.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | User ID. |
| `$args` | `array` | Arguments from `clanbite_players_get_player_avatar_img_html()`. |
| `$url` | `string` | Avatar URL. |
| `$html` | `string` | Built &lt;img&gt; markup. |

#### `clanbite_player_avatar_img_before`

*Action* · `inc/extensions/players/functions.php`

Fires before the player avatar &lt;img&gt; is built (URL is resolved).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | User ID. |
| `$args` | `array` | Arguments passed to `clanbite_players_get_player_avatar_img_html()`. |
| `$url` | `string` | Avatar URL. |

#### `clanbite_player_avatar_removed`

*Action* · `inc/extensions/players/class-player-media.php`

Fires after a player removed their avatar (the default avatar is shown again).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Player. |

**Since:** 1.6.3

#### `clanbite_player_avatar_updated`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires after the player successfully uploads a new profile avatar attachment.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |
| `$attachment_id` | `int` | New attachment ID. |

*Also fired in:* `inc/steam/class-steam-avatar-import.php`

#### `clanbite_player_cover_removed`

*Action* · `inc/extensions/players/class-player-media.php`

Fires after a player removed their cover image (the default cover is shown again).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Player. |

**Since:** 1.6.3

#### `clanbite_player_cover_updated`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires after the player successfully uploads a new profile cover attachment.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | Profile owner user ID. |
| `$attachment_id` | `int` | New attachment ID. |

#### `clanbite_player_handle_block_text`

*Filter* · `src/blocks/players/player-handle/render.php`

Filters the @ handle string for the Player @ handle block.

| Parameter | Type | Description |
| --- | --- | --- |
| `$text` | `string` | Full display string (normally includes leading @). |
| `$user_id` | `int` | Resolved player user ID. |
| `$nicename` | `string` | Nicename without @. |
| `$block` | `WP_Block` | Block instance. |

#### `clanbite_player_name`

*Filter* · `inc/player-name.php`

Filters what a player is called, everywhere Clanbite shows or sends a name.

Return plain text (it is escaped where it is printed). Use `$args['context']` to change a name only in some places and
`$args['viewer_id']` to change it for some viewers.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | Name. |
| `$user_id` | `int` | Player (user) ID. |
| `$args` | `array<string, mixed>` | `context`, `viewer_id`, `fallback`. |
| `$user` | `\WP_User` | Player. |

**Since:** 1.15.0

#### `clanbite_player_name_args`

*Filter* · `inc/player-name.php`

Filters the arguments of a player name before it is built.

| Parameter | Type | Description |
| --- | --- | --- |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_player_name_classes`

*Filter* · `inc/player-name.php`

Filters the CSS classes of a player name.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `array<int, string>` | Classes. |
| `$args` | `array<string, mixed>` | Arguments. |
| `$user` | `\WP_User` | Player. |

**Since:** 1.15.0

#### `clanbite_player_name_html`

*Filter* · `inc/player-name.php`

Filters a player name's markup.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Escaped markup. |
| `$user` | `\WP_User` | Player. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_player_name_html_{context}`

*Filter* · `inc/player-name.php`

Filters a player name's markup in one place. The dynamic part is the context.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Escaped markup. |
| `$user` | `\WP_User` | Player. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_player_name_{context}`

*Filter* · `inc/player-name.php`

Filters what a player is called in one place. The dynamic part is the context (`feed`, `forum`, `notification`…).

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | Name. |
| `$user_id` | `int` | Player (user) ID. |
| `$args` | `array<string, mixed>` | `context`, `viewer_id`, `fallback`. |
| `$user` | `\WP_User` | Player. |

**Since:** 1.15.0

#### `clanbite_player_profile_home_label`

*Filter* · `src/blocks/players/profile-nav/render.php`

Filter the label for the player profile home link.

| Parameter | Type | Description |
| --- | --- | --- |
| `$label` | `string` | Default label. |
| `$user_id` | `int` | Player user ID. |

#### `clanbite_player_profile_nav_show_settings_link`

*Filter* · `src/blocks/players/player-settings-link/render.php`

Filter: `clanbite_player_profile_nav_show_settings_link` — show Settings on this profile.

| Parameter | Type | Description |
| --- | --- | --- |
| `$show` | `bool` | Whether to show the link. |
| `$user_id` | `int` | Player user ID. |

*Also fired in:* `src/blocks/players/profile-nav/render.php`

#### `clanbite_player_profile_settings_nav_label`

*Filter* · `src/blocks/players/profile-nav/render.php`

Filter: `clanbite_player_profile_settings_nav_label` — label for the Settings item.

| Parameter | Type | Description |
| --- | --- | --- |
| `$label` | `string` | Default label. |
| `$user_id` | `int` | Player user ID. |

#### `clanbite_player_profile_settings_url`

*Filter* · `src/blocks/players/player-settings-link/render.php`

Filter: `clanbite_player_profile_settings_url` — URL for the Settings item (player account settings).

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Default URL. |
| `$user_id` | `int` | Player user ID (profile being viewed / settings owner). |

*Also fired in:* `src/blocks/players/profile-nav/render.php`

#### `clanbite_player_profile_url`

*Filter* · `inc/extensions/players/functions.php`

Filter the canonical player profile URL for a user.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Profile URL. |
| `$user_id` | `int` | User ID. |

#### `clanbite_player_query_member_user_ids`

*Filter* · `inc/extensions/players/functions-player-query.php`

Filter member user IDs after resolving the player query (team roster + exclusions + meta + default ordering).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_ids` | `list<int>` | User IDs in display order. |
| `$team_id` | `int` | Team post ID. |
| `$query_options` | `array<string, mixed>` | Normalized query options. |
| `$block` | `\WP_Block\|null` | Player template block, if available. |

#### `clanbite_player_search_infix_limit`

*Filter* · `inc/extensions/players/functions.php`

Filters how many accounts a site may have before player searches match the start of a name instead of any part of it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 100000. Return a very large number to always match any part (slow on big sites). |

**Since:** 1.15.1

#### `clanbite_player_settings_before_nav`

*Action* · `src/blocks/players/player-settings/render.php`

Fires before the player settings navigation is rendered.

_No arguments._

#### `clanbite_player_settings_frontend_config`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the data localized as `CLANBITEPLAYERSETTINGS` for the player settings front end.

Keys include `ajax_url`, `nonce`, `rest_url`, `rest_nonce` and, on the settings screen, `settings_url_base`, `settings_initial_nav`, `settings_initial_panel`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$config` | `array<string, mixed>` | Localized configuration. |

#### `clanbite_player_settings_panel_{id}`

*Action* · `inc/extensions/players/class-player-settings-screen.php`

Renders the content of one player settings sub-panel.

The dynamic portion is the sub-navigation slug (for example `profile-info`, `account-info`).

_No arguments._

**Since:** 1.15.0

#### `clanbite_player_settings_success_data`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the data sent back after player settings were saved (the page uses it to refresh previews).

| Parameter | Type | Description |
| --- | --- | --- |
| `$success_data` | `array<string, mixed>` | Data so far (`avatarUrl`, `coverUrl`). |
| `$user_id` | `int` | Player. |

**Since:** 1.6.3

#### `clanbite_player_settings_update_account_firstname`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the account first name before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_account_lastname`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the account last name before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_birthday`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the profile birthday before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_city`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the profile city before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_country`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the profile country code before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_description`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the profile description before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_display_cover_position_x`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the horizontal cover focal position before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_display_cover_position_y`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the vertical cover focal position before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_display_name`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the display name before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_social_profile_value`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters a social profile value before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `string\|WP_Error` | Sanitized string, or WP_Error to reject. |
| `$slug` | `string` | Field slug (e.g. `facebook`). |
| `$user_id` | `int` | User ID. |

#### `clanbite_player_settings_update_tagline`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the profile tagline before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_settings_update_website`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the profile website before it is saved from player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | Sanitized value; return a `WP_Error` to reject it (its message is shown next to the field). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_player_social_links_block_items`

*Filter* · `src/blocks/players/player-social-links/render.php`

Filters the list of social links rendered by the Player Social Links block.

| Parameter | Type | Description |
| --- | --- | --- |
| `$items` | `array<int, array{slug: string, url: string, label: string}>` | Links to render. |
| `$user_id` | `int` | Resolved player user ID. |
| `$block` | `WP_Block` | Block instance. |

#### `clanbite_players_are_friends`

*Filter* · `inc/extensions/players/functions.php`

Filters whether two players are accepted friends.

| Parameter | Type | Description |
| --- | --- | --- |
| `$are_friends` | `bool` | Default false. |
| `$user_a` | `int` | First player user ID. |
| `$user_b` | `int` | Second player user ID. |

#### `clanbite_players_avatar_shape`

*Filter* · `inc/extensions/players/functions.php`

Filter the player avatar shape.

| Parameter | Type | Description |
| --- | --- | --- |
| `$shape` | `string` | Avatar shape. |

#### `clanbite_players_birthday_default_visibility`

*Filter* · `inc/extensions/players/birthday.php`

Filters who may see the birthday of a player who has not chosen yet.

| Parameter | Type | Description |
| --- | --- | --- |
| `$visibility` | `string` | `everyone` (default), `members`, `friends` or `only_me`. |
| `$user_id` | `int` | Player. |

**Since:** 1.10.0

#### `clanbite_players_can_view_birthday`

*Filter* · `inc/extensions/players/birthday.php`

Filters whether a viewer may see a player's birthday.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Result of the player's own privacy choice. |
| `$user_id` | `int` | Player. |
| `$viewer_id` | `int` | Person looking (0 when signed out). |

**Since:** 1.10.0

#### `clanbite_players_countries_filters`

*Filter* · `inc/extensions/players/functions.php`

Filter the countries before returning

| Parameter | Type | Description |
| --- | --- | --- |
| `$countries` | `array` | countries array for filtering |

#### `clanbite_players_defaults`

*Filter* · `inc/extensions/players/class-extension-players-admin.php`

Filters the default Players settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$defaults` | `array<string, mixed>` | Defaults keyed by setting. |

#### `clanbite_players_directory_card_markup`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the block markup of one card in the player directory. Player blocks inside it show the card's player. Return an empty string to list names only.

| Parameter | Type | Description |
| --- | --- | --- |
| `$markup` | `string` | Block markup. |
| `$user_id` | `int` | Player. |

**Since:** 1.9.0

#### `clanbite_players_directory_per_page`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the page size of the players directory shortcode.

| Parameter | Type | Description |
| --- | --- | --- |
| `$per_page` | `int` | Users per page (default 20). |

#### `clanbite_players_friend_ids`

*Filter* · `inc/extensions/players/functions.php`

Filters the accepted friends of a player.

| Parameter | Type | Description |
| --- | --- | --- |
| `$friend_ids` | `int[]` | Friend user IDs. Default empty. |
| `$user_id` | `int` | Player user ID. |

#### `clanbite_players_friends_available`

*Filter* · `inc/extensions/players/functions.php`

Filters whether player friendships are available.

Core has no friendships of its own: an add-on that does (Social Kit) returns true here and answers the two filters below.

| Parameter | Type | Description |
| --- | --- | --- |
| `$available` | `bool` | Default false. |

#### `clanbite_players_get_account_firstname`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players account first name, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$first_name` | `string` | Account first name. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_account_fullname`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players account full name, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$full_name` | `string` | Account full name. |
| `$player_id` | `int` | Player (user) ID. |
| `$first_name` | `string` | Account first name. |
| `$last_name` | `string` | Account last name. |

#### `clanbite_players_get_account_lastname`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players account last name, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$last_name` | `string` | Account last name. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_default_avatar`

*Filter* · `inc/extensions/players/functions.php`

Filters the default player avatar URL.

| Parameter | Type | Description |
| --- | --- | --- |
| `$default_avatar` | `string` | Default avatar URL (setting or bundled image). |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_default_cover`

*Filter* · `inc/extensions/players/functions.php`

Filters the default player cover URL.

| Parameter | Type | Description |
| --- | --- | --- |
| `$default_cover` | `string` | Default cover URL (setting or bundled image). |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_age`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display age, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$age` | `string` | Computed age. |
| `$player_id` | `int` | Player (user) ID. |
| `$birthday` | `string` | Birthday the age was computed from. |

#### `clanbite_players_get_display_avatar`

*Filter* · `inc/extensions/players/functions.php`

Filters the resolved player avatar image URL after attachment/default resolution.

Return a URL string; consumers (REST, img[src], notifications) expect a URL, not HTML. Use
`clanbite_players_get_player_avatar_img_html()` for markup.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_avatar` | `string` | URL. |
| `$player_id` | `int` | User ID. |
| `$size` | `string\|array` | Size used for attachment resolution. |
| `$context` | `string` | Surface key (empty string when not passed by caller). |
| `$avatar_preset` | `string` | `large`, `medium`, `small`, or empty when an explicit size was used. |

#### `clanbite_players_get_display_avatar_id`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display avatar attachment ID, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$avatar_id` | `int` | Avatar attachment ID (0 when unset). |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_bio`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display bio, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$bio` | `string` | Profile description. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_birthday`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display birthday, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$birthday` | `string` | Birthday (`Y-m-d`, empty when unset). |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_city`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display city, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$city` | `string` | Profile city. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_country`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display country, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$country` | `string` | Country name or code, per `$return_type`. |
| `$player_id` | `int` | Player (user) ID. |
| `$return_type` | `string` | What was requested: `name` or `code`. |

#### `clanbite_players_get_display_cover`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display cover, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$cover` | `string` | Cover image URL. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_cover_id`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display cover attachment ID, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$cover_id` | `int` | Cover attachment ID (0 when unset). |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_cover_position_x`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display cover position on the X axis, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$position` | `float` | Horizontal focal position, 0 to 1. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_cover_position_y`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display cover position on the Y axis, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$position` | `float` | Vertical focal position, 0 to 1. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_cover_zoom`

*Filter* · `inc/extensions/players/functions.php`

Filters the zoom of a player's cover image.

| Parameter | Type | Description |
| --- | --- | --- |
| `$zoom` | `float` | Zoom between 1 and 4. |
| `$player_id` | `int` | Player (user) ID. |

**Since:** 1.6.3

#### `clanbite_players_get_display_name`

*Filter* · `inc/player-name.php`

Filters a player's display name. Older name; kept so existing code keeps working. Prefer `clanbite_player_name`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$display_name` | `string` | Name. |
| `$player_id` | `int` | Player (user) ID. |
| `$player` | `\WP_User` | Player user object. |

#### `clanbite_players_get_display_social`

*Filter* · `inc/extensions/players/functions.php`

Filters a player’s social profile field after reading user meta.

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `string` | Stored value. |
| `$slug` | `string` | Field slug (e.g. `facebook`, `x`). |
| `$player_id` | `int` | User ID. |

#### `clanbite_players_get_display_tagline`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display tagline, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$tagline` | `string` | Profile tagline. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_get_display_website`

*Filter* · `inc/extensions/players/functions.php`

Allows filtering of the players display website, this can be bypassed by setting $suppress_filters param to true.

| Parameter | Type | Description |
| --- | --- | --- |
| `$website` | `string` | Profile website. |
| `$player_id` | `int` | Player (user) ID. |

#### `clanbite_players_image_size_choices_for_settings`

*Filter* · `inc/extensions/players/functions.php`

Filters selectable image size slugs for Clanbite avatar settings dropdowns.

| Parameter | Type | Description |
| --- | --- | --- |
| `$out` | `array<string, string>` | Slug => label. |

#### `clanbite_players_is_online_to`

*Filter* · `inc/extensions/players/presence.php`

Filters whether a player shows as online to a viewer.

| Parameter | Type | Description |
| --- | --- | --- |
| `$online` | `bool` | Result of the last visit and the player's privacy choice. |
| `$user_id` | `int` | Player. |
| `$viewer_id` | `int` | Person looking (0 when signed out). |

**Since:** 1.11.0

#### `clanbite_players_online_default_visibility`

*Filter* · `inc/extensions/players/presence.php`

Filters who may see that a player who has not chosen is online.

| Parameter | Type | Description |
| --- | --- | --- |
| `$visibility` | `string` | Default `friends`, or `members` on a site without friendships. |
| `$user_id` | `int` | Player. |

**Since:** 1.10.0

#### `clanbite_players_online_indicator_style`

*Filter* · `inc/extensions/players/presence.php`

Filters how avatars show that a player is online.

| Parameter | Type | Description |
| --- | --- | --- |
| `$style` | `string` | `dot` (top right), `ring` (a ring inside the frame), `outer` (a ring around the avatar) or `off`. |

**Since:** 1.11.0

#### `clanbite_players_online_window`

*Filter* · `inc/extensions/players/presence.php`

Filters how recently a player must have been seen to show as online on avatars.

The time of a visit is saved at most every five minutes, so values under 5 are raised to 5.

| Parameter | Type | Description |
| --- | --- | --- |
| `$minutes` | `int` | Default 15. |

**Since:** 1.11.0

#### `clanbite_players_player_avatar_block_parts`

*Filter* · `inc/extensions/players/functions.php`

Filters layout parts for the player avatar block when preset is `large`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$parts` | `array<string, string>` | { @type string $clip_inner Markup inside `.clanbite-player-avatar__clip`. @type string $after_clip Sibling markup after the clip (e.g. rank progress). @type string $avatar_extra_class Extra classes on `.clanbite-player-avatar` (space-separated). @type string $rank_overlay_html Rank icons outside the circular clip (sibling in `.clanbite-player-avatar__media`). } |
| `$user_id` | `int` | User ID. |
| `$args` | `array<string, mixed>` | Avatar args from the block. |
| `$display_inner` | `string` | Markup before splitting (same as default `clip_inner`). |

#### `clanbite_players_player_avatar_display_markup`

*Filter* · `inc/extensions/players/functions.php`

Filters inner player avatar markup after core builds the image or empty-state fragment.

| Parameter | Type | Description |
| --- | --- | --- |
| `$inner` | `string` | HTML. |
| `$user_id` | `int` | User ID. |
| `$args` | `array` | Context from the caller (e.g. `context`, `size`). |

#### `clanbite_players_player_avatar_img_attributes`

*Filter* · `inc/extensions/players/functions.php`

Filters attributes for the player avatar &lt;img&gt; element before the tag is built.

| Parameter | Type | Description |
| --- | --- | --- |
| `$attr` | `array` | Attribute name => value. Omitted or empty values are skipped (except alt may be empty). |
| `$user_id` | `int` | User ID. |
| `$args` | `array` | Arguments from `clanbite_players_get_player_avatar_img_html()`. |
| `$url` | `string` | Avatar URL. |

#### `clanbite_players_player_avatar_img_html`

*Filter* · `inc/extensions/players/functions.php`

Filters the player avatar &lt;img&gt; HTML fragment.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Markup. |
| `$user_id` | `int` | User ID. |
| `$args` | `array` | Arguments from `clanbite_players_get_player_avatar_img_html()`. |
| `$url` | `string` | Avatar URL. |

#### `clanbite_players_profiles_enabled`

*Filter* · `inc/extensions/players/functions.php`

Filter whether players have public profile pages.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | The saved setting. |

**Since:** 1.9.0

#### `clanbite_players_resolve_player_avatar_image_size`

*Filter* · `inc/extensions/players/functions.php`

Filters the resolved image size slug for a player avatar preset.

| Parameter | Type | Description |
| --- | --- | --- |
| `$size` | `string` | Sanitized size slug. |
| `$preset` | `string` | `large`, `medium`, or `small`. |
| `$raw` | `string` | Value from settings before sanitization. |
| `$fallback` | `string` | Default slug for this preset. |

#### `clanbite_players_sections`

*Filter* · `inc/extensions/players/class-extension-players-admin.php`

Filters the Players settings sections and fields shown in the admin.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sections` | `array<string, array<string, mixed>>` | Sections keyed by id. |

#### `clanbite_players_settings_nav_items`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the top-level player settings navigation.

Add entries keyed by slug, each with `label` and `description`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$items` | `array<string, array<string, string>>` | Navigation items. |

*Also fired in:* `inc/extensions/players/class-player-settings-screen.php`

#### `clanbite_players_settings_nav_{group}_sub_items`

*Filter* · `inc/extensions/players/class-player-settings-screen.php`

This filter is documented in src/blocks/players/player-settings/render.php

_No arguments._

#### `clanbite_players_settings_nav_{nav}_sub_items`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the sub-navigation of one player settings section.

The dynamic portion is the top-level navigation slug (for example `profile`, `account`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$items` | `array<string, array<string, string>>` | Sub-navigation items keyed by slug (`label`, `description`). |

#### `clanbite_players_slug`

*Filter* · `inc/extensions/players/functions.php`

Filter the first part of player addresses. After changing what this returns, flush the permalinks (Settings → Permalinks).

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | Saved slug, or an empty string for the default. |

**Since:** 1.9.0

#### `clanbite_players_social_profile_field_definitions`

*Filter* · `inc/extensions/players/functions.php`

Filters social profile fields shown in player settings and registered as user meta.

| Parameter | Type | Description |
| --- | --- | --- |
| `$definitions` | `array<string, array{label: string, placeholder: string}>` | Slug => label and placeholder. |

#### `clanbite_players_social_profile_link_url`

*Filter* · `inc/extensions/players/functions.php`

Filters the final social profile link URL for a player.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | URL or empty. |
| `$slug` | `string` | Field slug. |
| `$player_id` | `int` | User ID. |
| `$raw` | `string` | Raw meta value. |

#### `clanbite_players_social_profile_svg_icon`

*Filter* · `inc/extensions/players/functions.php`

Filters the inline SVG markup for a social profile icon.

| Parameter | Type | Description |
| --- | --- | --- |
| `$markup` | `string` | SVG HTML. |
| `$slug` | `string` | Field slug. |

#### `clanbite_players_tabs_without_profiles`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filter the profile tabs signed-in players can still open while profiles are off. Only list tabs that are tools with their own permission checks, never ones that show a player's profile.

| Parameter | Type | Description |
| --- | --- | --- |
| `$tabs` | `array<int, string>` | Tab slugs. |

**Since:** 1.9.0

*Also fired in:* `src/blocks/players/profile-nav/render.php`

#### `clanbite_profile_completion_steps`

*Filter* · `inc/extensions/players/profile-completion.php`

Filters the steps to a complete profile. Add-ons add their own, for example "add a friend".

| Parameter | Type | Description |
| --- | --- | --- |
| `$out` | `array<string, array{label: string, done: bool, url: string}>` | Steps. |
| `$user_id` | `int` | Player. |

**Since:** 1.10.0

#### `clanbite_redirect_author_archive_to_players_url`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filter the 301 target when redirecting core author archives to player profile URLs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$target` | `string` | Full URL. |
| `$user` | `\WP_User` | Queried author. |

#### `clanbite_save_player_settings`

*Action* · `inc/extensions/players/class-extension-players.php`

Fires after player settings POST data and uploads are sanitized.

| Parameter | Type | Description |
| --- | --- | --- |
| `$filtered_data` | `array<string, mixed>` | Mutable copy from the filter above (defaults to fully sanitized POST). |
| `$data` | `array<string, mixed>` | Same sanitized POST snapshot passed to the filter (immutable reference for handlers). |
| `$files` | `array<string, array<string, mixed>>` | Whitelisted upload fields only (`profile_avatar`, `profile_cover`). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_save_player_settings_errors`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters the field errors reported after a player settings save.

Keys are input names (for example `account_first_name`); a non-empty array fails the request.

| Parameter | Type | Description |
| --- | --- | --- |
| `$errors` | `array<string, string>` | Error messages keyed by input name. |

#### `clanbite_save_player_settings_filtered_data`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filter sanitized player settings POST data before save handlers run.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array<string, mixed>` | Sanitized field map (see `clanbite_sanitize_player_settings_post_array()`). |
| `$user_id` | `int` | Profile owner user ID. |

#### `clanbite_save_player_settings_save_status`

*Filter* · `inc/extensions/players/class-extension-players.php`

Filters whether a player settings save is considered successful.

Handlers hooked to `clanbite_save_player_settings` return false here to fail the request.

| Parameter | Type | Description |
| --- | --- | --- |
| `$saved` | `bool` | Whether the save succeeded (default true). |

#### `clanbite_should_enqueue_player_settings_frontend_assets`

*Filter* · `inc/extensions/players/class-extension-players.php`

Whether to enqueue the inline script that defines `CLANBITEPLAYERSETTINGS`.

Return true if a custom template or block needs REST/ajax nonces outside the
default routes (player settings URL, author profile, or singular posts that
contain the player-settings block).

| Parameter | Type | Description |
| --- | --- | --- |
| `$enqueue` | `bool` | Default decision from core heuristics. |

#### `clanbite_user_nav_guest_links`

*Filter* · `inc/extensions/players/functions.php`

Filter guest navigation links.

Allows third-party plugins to add, remove, or modify links
shown to non-logged-in users.

| Parameter | Type | Description |
| --- | --- | --- |
| `$links` | `array` | Array of guest links. |

#### `clanbite_user_nav_menu_items`

*Filter* · `inc/extensions/players/functions.php`

Filter user navigation menu items.

Allows third-party plugins to add, remove, or modify menu items
in the user navigation dropdown.

| Parameter | Type | Description |
| --- | --- | --- |
| `$items` | `array` | Array of menu items. |
| `$user_id` | `int` | Current user ID. |

## Profile sub-pages and groups

#### `clanbite_group_profile_nav_context`

*Filter* · `inc/groups/functions.php`

Virtual group profile context when not on a singular `clanbite_group` post.

| Parameter | Type | Description |
| --- | --- | --- |
| `$context` | `array<string, mixed>\|null` | Context or null. |

#### `clanbite_group_subpages`

*Filter* · `inc/profile-subpages.php`

Filters the registered profile sub-pages (tabs) for one context.

The hook name depends on the context: `clanbite_player_subpages`, `clanbite_team_subpages` or
`clanbite_group_subpages` (extensions can add contexts through `clanbite_profile_subpage_registry_map`).
Prefer `clanbite_register_profile_subpage()` and its player/team/group wrappers for adding a tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `array<string, array<string, mixed>>` | Registered sub-pages keyed by slug. Each entry has `label`, `template_id`, `default_blocks`, `capability` and `position`. |

#### `clanbite_groups_available`

*Filter* · `inc/groups/functions.php`

Filter whether the site has groups.

| Parameter | Type | Description |
| --- | --- | --- |
| `$available` | `bool` | True when the `clanbite_group` content type is registered. |

**Since:** 1.9.0

#### `clanbite_groups_avatar_shape`

*Filter* · `inc/groups/functions.php`

Filter the group avatar shape.

| Parameter | Type | Description |
| --- | --- | --- |
| `$shape` | `string` | Avatar shape. |

#### `clanbite_groups_manage_url`

*Filter* · `inc/groups/functions.php`

Filter the group “settings” / manage URL used in group profile navigation.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | URL or empty string. |
| `$group_id` | `int` | Group ID. |

#### `clanbite_groups_user_can_manage`

*Filter* · `inc/groups/functions.php`

Filter whether the user may open group settings from the profile nav.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether the link should show. Default false. |
| `$group_id` | `int` | Group ID. |
| `$user_id` | `int` | User ID. |

#### `clanbite_groups_user_is_member`

*Filter* · `inc/groups/functions.php`

Filter whether a user counts as a group member for core features (events, etc.).

| Parameter | Type | Description |
| --- | --- | --- |
| `$is_member` | `bool` | Whether the user is a member. |
| `$group_id` | `int` | Group ID. |
| `$user_id` | `int` | User ID. |

#### `clanbite_groups_viewer_can_see_content`

*Filter* · `inc/groups/functions.php`

Filters whether a viewer may see a group's content.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Default true. |
| `$group_id` | `int` | Group post ID. |
| `$user_id` | `int` | Viewer (0 when signed out). |

**Since:** 1.7.0

#### `clanbite_player_subpages`

*Filter* · `inc/profile-subpages.php`

Filters the registered profile sub-pages (tabs) for one context.

The hook name depends on the context: `clanbite_player_subpages`, `clanbite_team_subpages` or
`clanbite_group_subpages` (extensions can add contexts through `clanbite_profile_subpage_registry_map`).
Prefer `clanbite_register_profile_subpage()` and its player/team/group wrappers for adding a tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `array<string, array<string, mixed>>` | Registered sub-pages keyed by slug. Each entry has `label`, `template_id`, `default_blocks`, `capability` and `position`. |

#### `clanbite_profile_subpage_nav_visible`

*Filter* · `inc/profile-subpages.php`

Whether a subpage tab is shown in profile navigation for this viewer and subject.

For `player` context, the default is false when the viewer is not the profile owner (owner-only tabs).
Return true from this filter to expose a tab to other visitors (public subpage).

| Parameter | Type | Description |
| --- | --- | --- |
| `$visible` | `bool` | Default after capability and owner checks. |
| `$context` | `string` | Context slug. |
| `$slug` | `string` | Subpage slug. |
| `$object_id` | `int` | Subject id (meaning per context). |
| `$config` | `array` | Subpage config. |

#### `clanbite_profile_subpage_registry_map`

*Filter* · `inc/profile-subpages.php`

Register additional profile subpage contexts (third-party entity profiles).

| Parameter | Type | Description |
| --- | --- | --- |
| `$map` | `array<string, array{globals_key: string, filter: string, template_prefix: string}>` | Context slug => config. |

#### `clanbite_profile_subpages_nav_enabled`

*Filter* · `inc/profile-subpages.php`

Whether profile subpage navigation is enabled for a core context.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |
| `$context` | `string` | Context slug (`player`, `team`, `group`). |

#### `clanbite_profile_subpages_nav_enabled_for_unknown_context`

*Filter* · `inc/profile-subpages.php`

Whether profile subpage navigation is enabled for a custom context.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |
| `$context` | `string` | Context slug. |

#### `clanbite_team_subpages`

*Filter* · `inc/profile-subpages.php`

Filters the registered profile sub-pages (tabs) for one context.

The hook name depends on the context: `clanbite_player_subpages`, `clanbite_team_subpages` or
`clanbite_group_subpages` (extensions can add contexts through `clanbite_profile_subpage_registry_map`).
Prefer `clanbite_register_profile_subpage()` and its player/team/group wrappers for adding a tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `array<string, array<string, mixed>>` | Registered sub-pages keyed by slug. Each entry has `label`, `template_id`, `default_blocks`, `capability` and `position`. |

## Teams

#### `clanbite_after_team_create_form`

*Action* · `src/blocks/teams/team-create-form/render.php`

Fires after the create-team form markup.

_No arguments._

#### `clanbite_after_team_name`

*Action* · `inc/team-name.php`

Fires after a team's name (print a badge or rank beside it).

| Parameter | Type | Description |
| --- | --- | --- |
| `$post` | `\WP_Post` | The team. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_before_team_create_form`

*Action* · `src/blocks/teams/team-create-form/render.php`

Fires before the create-team form markup.

_No arguments._

#### `clanbite_before_team_invite`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires before a team invite notification is sent.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team ID. |
| `$user_id` | `int` | User being invited. |
| `$inviter_id` | `int` | User sending the invite. |

#### `clanbite_before_team_name`

*Action* · `inc/team-name.php`

Fires before a team's name (print a tag or badge that belongs in front of it).

| Parameter | Type | Description |
| --- | --- | --- |
| `$post` | `\WP_Post` | The team. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_can_user_join_team`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter team join permission.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can_join` | `bool` | Whether user can join. |
| `$team_id` | `int` | Team post ID. |
| `$user_id` | `int` | User ID. |
| `$options` | `array` | Team options. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_challenge_blocked`

*Action* · `inc/extensions/teams/class-challenge-blocks.php`

Fires after a team or site was blocked.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | The blocking team (0 for the whole site). |
| `$peer_site` | `string` | Blocked site key (empty for this site). |
| `$peer_team_id` | `int` | Blocked team (0 for every team of the site). |
| `$user_id` | `int` | Who blocked. |

**Since:** 1.13.1

#### `clanbite_challenge_sender_blocked`

*Filter* · `inc/extensions/teams/class-challenge-blocks.php`

Filters whether a sender is blocked from a team.

| Parameter | Type | Description |
| --- | --- | --- |
| `$blocked` | `bool` | Whether the sender is blocked. |
| `$team_id` | `int` | The receiving team on this site. |
| `$peer_site` | `string` | The sender's site (empty for this site). |
| `$peer_team_id` | `int` | The sender's team. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_accept_site`

*Filter* · `inc/extensions/teams/class-challenge-thread-peer.php`

Filters whether messages from a site are accepted at all, after its signature is known to be good.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allow` | `bool` | Whether to accept. Default true. |
| `$site` | `string` | The sending site. |
| `$body` | `array<string, mixed>` | The request. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_agreed`

*Action* · `inc/extensions/teams/class-challenge-threads.php`

Fires after what two teams agreed was written to the match.

| Parameter | Type | Description |
| --- | --- | --- |
| `$match` | `int` | Match post ID. |
| `$agreed` | `array<string, mixed>` | What was agreed: `host` (`home`, `away` or `neutral`), `time`, `custom`. |
| `$thread` | `array<string, mixed>` | The thread. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_delivery`

*Action* · `inc/extensions/teams/class-challenge-thread-peer.php`

Fires after an attempt to deliver a thread message to the other site.

| Parameter | Type | Description |
| --- | --- | --- |
| `$delivered` | `bool` | Whether it was delivered. |
| `$message` | `array<string, mixed>` | The message. |
| `$thread` | `array<string, mixed>` | The thread. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_message_added`

*Action* · `inc/extensions/teams/class-challenge-threads.php`

Fires after a message was added to a challenge thread, written here or received from the other site.

| Parameter | Type | Description |
| --- | --- | --- |
| `$thread` | `array<string, mixed>` | The thread. |
| `$message` | `array<string, mixed>` | The message. |
| `$outgoing` | `bool` | True when written on this site. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_outbound_payload`

*Filter* · `inc/extensions/teams/class-challenge-thread-peer.php`

Filters what is sent to the other site for a thread message, before it is signed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$body` | `array<string, mixed>` | The payload. |
| `$thread` | `array<string, mixed>` | The thread. |
| `$message` | `array<string, mixed>` | The message. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_poll_seconds`

*Filter* · `src/blocks/teams/team-messages/render.php`

Filters how often (in seconds) the Messages tab checks for new messages while it is open. 0 turns checking off.

| Parameter | Type | Description |
| --- | --- | --- |
| `$seconds` | `int` | Default 8. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_rate_limit`

*Filter* · `inc/extensions/teams/class-challenge-threads.php`

Filters how many messages one person may send in a thread in ten minutes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 30. |

**Since:** 1.13.1

#### `clanbite_challenge_thread_site_rate_limit`

*Filter* · `inc/extensions/teams/class-challenge-thread-peer.php`

Filters how many thread messages one other site may send in an hour.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Default 300. |

**Since:** 1.13.1

#### `clanbite_create_team_post_status`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the post status of a newly created team (for example `pending` to require moderation).

| Parameter | Type | Description |
| --- | --- | --- |
| `$post_status` | `string` | Post status (default `publish`). |
| `$user_id` | `int` | Creating user ID. |

#### `clanbite_enable_team_create_invites_step`

*Filter* · `src/blocks/teams/team-create-form/render.php`

Filters whether the Player invites step is part of the create-team wizard.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | Default true. |

#### `clanbite_load_team_action_template`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter template for custom team actions (when not handled above).

| Parameter | Type | Description |
| --- | --- | --- |
| `$template` | `string` | Current template path. |
| `$team_action` | `string` | Action slug. |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension. |

#### `clanbite_load_team_create_template`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the template used for the create-team route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$template` | `string` | Resolved template path. |

#### `clanbite_load_team_manage_template`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the template used for the team management route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$template` | `string` | Resolved template path. |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_pre_insert_team_slug`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the slug of a team that is about to be created.

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | Sanitized slug derived from the name. |
| `$team_name` | `string` | Submitted team name. |
| `$user_id` | `int` | Creating user ID. |

#### `clanbite_team_action_dispatch`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires when a team front action URL is resolved (BuddyPress-style dispatch).

Use to authorize, redirect, or enqueue for custom actions from
`clanbite_team_front_action_rewrite_slugs`. Return a template path
from a callback on `clanbite_load_team_action_template` if needed.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_action` | `string` | Action slug (e.g. manage). |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension. |

#### `clanbite_team_action_url`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter URL for a team front action.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Full URL. |
| `$team_id` | `int` | Team post ID. |
| `$action` | `string` | Action slug. |
| `$extension` | `Teams` | Teams extension. |

#### `clanbite_team_before_delete`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires before a team is permanently deleted from the front-end manage UI.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_can_ban_players`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters whether players can be banned from a team (defaults to the team's `allow_ban_players` option).

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `bool` | Whether banning is allowed. |
| `$team_id` | `int` | Team post ID. |
| `$options` | `array<string,                        mixed>` | Team options. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_can_edit_frontend`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters whether a team may be edited on the front end (defaults to the team's `allow_frontend_edit` option).

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `bool` | Whether front-end editing is allowed. |
| `$team_id` | `int` | Team post ID. |
| `$options` | `array<string,                        mixed>` | Team options. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_can_invite_players`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters whether players can be invited to a team (defaults to the team's `allow_invites` option).

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `bool` | Whether inviting is allowed. |
| `$team_id` | `int` | Team post ID. |
| `$options` | `array<string,                        mixed>` | Team options. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_challenge_accepted`

*Action* · `inc/extensions/teams/class-team-challenges.php`

Fires after a team challenge is accepted and the match exists.

| Parameter | Type | Description |
| --- | --- | --- |
| `$challenge_id` | `int` | Challenge post ID. |
| `$match_id` | `int` | New `clanbite_match` ID. |
| `$challenged_team_id` | `int` | Home team ID. |

#### `clanbite_team_challenge_button_visible`

*Filter* · `src/blocks/teams/team-challenge-button/render.php`

Whether to output the team challenge UI.

| Parameter | Type | Description |
| --- | --- | --- |
| `$visible` | `bool` | Default visibility. |
| `$team_id` | `int` | Team post ID. |
| `$block` | `WP_Block` | Block instance. |

#### `clanbite_team_challenge_created`

*Action* · `inc/extensions/teams/class-team-challenges.php`

Fires after a team challenge is stored and notifications are queued.

| Parameter | Type | Description |
| --- | --- | --- |
| `$challenge_id` | `int` | Challenge post ID (`clanbite_team_challenge`). |
| `$challenged_team_id` | `int` | Challenged `clanbite_team` ID. |

#### `clanbite_team_challenge_declined`

*Action* · `inc/extensions/teams/class-team-challenges.php`

Fires after a pending team challenge is declined by an authorised team representative.

| Parameter | Type | Description |
| --- | --- | --- |
| `$challenge_id` | `int` | Challenge post ID (`clanbite_team_challenge`). |
| `$challenged_team_id` | `int` | Challenged team ID. |
| `$user_id` | `int` | Acting user ID. |

#### `clanbite_team_challenge_guest_allowed`

*Filter* · `inc/extensions/teams/class-team-challenges.php`

Filters whether a signed-out visitor may challenge a team. Return false to turn guest challenges off for a team or the whole site, or to refuse a request your spam check rejects (honeypot, captcha, reputation). Logged-in people are never checked here.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allowed` | `bool` | Whether the guest may continue (default true). |
| `$team_id` | `int` | Team being challenged. |
| `$request` | `WP_REST_Request` | The request, for the spam check to read. |

**Since:** 1.15.0

#### `clanbite_team_challenge_notify_user_ids`

*Filter* · `inc/extensions/teams/class-team-challenges.php`

Filter who receives team challenge notifications for a team.

| Parameter | Type | Description |
| --- | --- | --- |
| `$out` | `array` | User IDs. |
| `$team_id` | `int` | Team ID. |

#### `clanbite_team_challenge_rate_limit`

*Filter* · `inc/extensions/teams/class-team-challenges.php`

Filters the per-IP hourly request limit for guest challenge endpoints.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Maximum requests per hour per IP (default 20 for `challenge`, 30 for `remote_team`). |
| `$bucket` | `string` | Counter bucket: `challenge` or `remote_team`. |

#### `clanbite_team_challenge_remote_allow_http`

*Filter* · `inc/extensions/teams/class-team-challenges.php`

Filters whether plain-http remote sites may be contacted for challenges.

Defaults to true only on `local` / `development` environments; production requires https.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allow_http` | `bool` | Whether http origins are allowed. |
| `$origin` | `string` | Resolved remote origin (scheme + host + port). |

#### `clanbite_team_challenge_rest_response`

*Filter* · `inc/extensions/teams/class-team-challenges.php`

Filter: `clanbite_team_challenge_rest_response` — JSON payload for challenge REST endpoints before encoding.

| Parameter | Type | Description |
| --- | --- | --- |
| `$payload` | `array<string, mixed>` | Body array. |
| `$route_key` | `string` | `remote_team`, `upload_media`, or `create_challenge`. |
| `$request` | `WP_REST_Request` | Request instance. |

#### `clanbite_team_challenge_upload_max_bytes`

*Filter* · `inc/extensions/teams/class-team-challenges.php`

Filters the maximum size of a guest challenge logo upload.

| Parameter | Type | Description |
| --- | --- | --- |
| `$max_bytes` | `int` | Maximum size in bytes (default 2 MB). |
| `$team_id` | `int` | Challenged team post ID. |
| `$request` | `WP_REST_Request` | Upload request. |

#### `clanbite_team_create_form_step`

*Action* · `src/blocks/teams/team-create-form/render.php`

Render a custom create-team step.

| Parameter | Type | Description |
| --- | --- | --- |
| `$step_key` | `string` | Step key. |
| `$step` | `array` | Step config. |
| `$step_number` | `int` | Step number. |

#### `clanbite_team_create_form_step_{step_key}`

*Action* · `src/blocks/teams/team-create-form/render.php`

Fires inside one step of the create-team wizard.

The dynamic portion is the step key (for example `basic_details`, `invites`, `matches`). Step-specific variant of `clanbite_team_create_form_step`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$step` | `array<string, mixed>` | Step configuration. |
| `$step_number` | `int` | 1-based step number. |

#### `clanbite_team_create_form_steps`

*Filter* · `src/blocks/teams/team-create-form/render.php`

Filter create-team form steps.

Third parties can add custom steps by appending a new keyed array item.
Each step may include:
- label (string) — default in-step heading fallback.
- title (string) — short tab title; falls back to label.
- description (string) — short tab subtitle (optional).

| Parameter | Type | Description |
| --- | --- | --- |
| `$steps` | `array` | Step map. |

#### `clanbite_team_create_invite_tokens`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter pending invite tokens parsed from create-team flow.

| Parameter | Type | Description |
| --- | --- | --- |
| `$invite_tokens` | `array` | Parsed invite values. |
| `$new_team_id` | `int` | Team post ID. |
| `$user_id` | `int` | Creator ID. |

#### `clanbite_team_create_url`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the URL of the create-team page.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Create-team URL. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_created`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after a team is created via the block-based create team form.

| Parameter | Type | Description |
| --- | --- | --- |
| `$new_team_id` | `int` | Team post ID. |
| `$user_id` | `int` | Creator user ID. |
| `$request` | `array` | Sanitized POST-shaped map (see `clanbite_sanitize_team_create_post_array()`), including custom form fields. |

#### `clanbite_team_data_store`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter team persistence implementation.

| Parameter | Type | Description |
| --- | --- | --- |
| `$store` | `Team_Data_Store` | Default CPT-backed store. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_deleted`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after a team has been permanently deleted from the front-end manage UI.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID (no longer exists as a post). |
| `$user_id` | `int` | User who performed the deletion. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_front_action_rewrite_slugs`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Register additional team front actions (BuddyPress-style URLs).

Each key becomes a rewrite segment: teams/{team_slug}/{key}/
Handle routing in `clanbite_team_action_dispatch` or template_include.

| Parameter | Type | Description |
| --- | --- | --- |
| `$actions` | `array` | Slug => label. |
| `$extension` | `Teams` | Teams extension. |

#### `clanbite_team_invite_accepted`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after a user accepts a team invite.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team ID. |
| `$user_id` | `int` | User who accepted. |
| `$notification` | `object` | The notification object. |

#### `clanbite_team_invite_declined`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after a user declines a team invite.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team ID. |
| `$user_id` | `int` | User who declined. |
| `$notification` | `object` | The notification object. |

#### `clanbite_team_invite_is_still_valid`

*Filter* · `inc/extensions/teams/class-team-invites.php`

Filters whether a team invitation can still be accepted.

Return true for invitations your own code sends on behalf of someone who is not a team admin.

| Parameter | Type | Description |
| --- | --- | --- |
| `$valid` | `bool` | Whether the invitation is still valid. |
| `$team_id` | `int` | Team post ID. |
| `$user_id` | `int` | Invited user ID. |
| `$inviter_id` | `int` | User who sent it. |

**Since:** 1.7.0

#### `clanbite_team_invite_rate_limit`

*Filter* · `inc/extensions/teams/class-team-invites.php`

Filters how many invitations one user may send per hour.

| Parameter | Type | Description |
| --- | --- | --- |
| `$limit` | `int` | Invitations per hour (default 30; 0 removes the limit). |
| `$inviter_id` | `int` | Inviting user ID. |
| `$team_id` | `int` | Team post ID. |

**Since:** 1.7.0

#### `clanbite_team_invite_sent`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after a team invite notification is sent.

| Parameter | Type | Description |
| --- | --- | --- |
| `$notification_id` | `int` | Notification ID. |
| `$team_id` | `int` | Team ID. |
| `$user_id` | `int` | User being invited. |
| `$inviter_id` | `int` | User sending the invite. |

#### `clanbite_team_join_modes`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter available team join modes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$modes` | `array` | Team join modes. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_manage_after_delete_redirect`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Redirect URL after a successful front-end team deletion.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Destination URL. |
| `$team_id` | `int` | Deleted team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_manage_after_section`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after a manage form section’s inner markup.

| Parameter | Type | Description |
| --- | --- | --- |
| `$section_id` | `string` | Section key (e.g. profile, team_options). |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_manage_before_save`

*Action* · `inc/extensions/teams/class-extension-teams.php`

This action is documented in this file (`clanbite_team_manage_before_save`).

_No arguments._

#### `clanbite_team_manage_can_add_member_directly`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters whether the manage screen may add someone who is not yet on the roster, without an invitation.

| Parameter | Type | Description |
| --- | --- | --- |
| `$allow` | `bool` | Default true for teams site admins only. |
| `$user_id` | `int` | User being added. |
| `$team_id` | `int` | Team post ID. |
| `$actor_id` | `int` | User saving the roster. |

**Since:** 1.7.0

#### `clanbite_team_manage_form_after`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after the team manage screen.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_manage_form_before`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires before the team manage form markup (after capability checks).

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_manage_form_sections`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter registered sections for the front-end team manage form.

Add, remove, or reorder sections. Third-party sections should use a unique string key.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sections` | `array<string, array{title: string, priority: int, callback: callable}>` | Section key => config. |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_manage_form_tabs`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter tab definitions for the team settings (order and labels).

Each item: `id` (section id), `title`, `description` (optional).

| Parameter | Type | Description |
| --- | --- | --- |
| `$tabs` | `array<int, array{id: string, title: string, description: string}>` |  |
| `$team_id` | `int` |  |
| `$extension` | `Teams` |  |

#### `clanbite_team_manage_should_render_delete_form`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters whether the delete-team form is shown on the front-end management screen.

| Parameter | Type | Description |
| --- | --- | --- |
| `$show` | `bool` | Whether to show the form (defaults to the current user's delete capability). |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_manage_should_render_section`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

This filter is documented in inc/extensions/teams/class-extension-teams.php

_No arguments._

#### `clanbite_team_manage_tab_descriptions`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the short description under each tab of the team manage form.

| Parameter | Type | Description |
| --- | --- | --- |
| `$descriptions` | `array<string, string>` | Section key => description. |

#### `clanbite_team_manage_url`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the front-end management URL of a team.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Management URL. |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_media_ajax_saved`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after team avatar/cover media was saved via Ajax from front-end blocks.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_member_count`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the number of members counted for a team.

| Parameter | Type | Description |
| --- | --- | --- |
| `$count` | `int` | Member count. |
| `$team_id` | `int` | Team post ID. |
| `$exclude_banned` | `bool` | Whether banned members were excluded. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_member_roles_map`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter resolved team roster map.

| Parameter | Type | Description |
| --- | --- | --- |
| `$out` | `array` | User ID => role. |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension. |

#### `clanbite_team_name`

*Filter* · `inc/team-name.php`

Filters what a team is called, everywhere Clanbite shows or sends a team name.

Return plain text; tags are removed afterwards.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name (as `get_the_title()` gives it). |
| `$team_id` | `int` | Team post ID. |
| `$args` | `array<string, mixed>` | `context`, `viewer_id`, `plain`, `fallback`. |
| `$post` | `\WP_Post` | The team. |

**Since:** 1.15.0

#### `clanbite_team_name_classes`

*Filter* · `inc/team-name.php`

Filters the CSS classes of a team name.

| Parameter | Type | Description |
| --- | --- | --- |
| `$classes` | `array<int, string>` | Classes. |
| `$args` | `array<string, mixed>` | Arguments. |
| `$post` | `\WP_Post` | The team. |

**Since:** 1.15.0

#### `clanbite_team_name_html`

*Filter* · `inc/team-name.php`

Filters a team name's markup.

| Parameter | Type | Description |
| --- | --- | --- |
| `$html` | `string` | Markup. |
| `$post` | `\WP_Post` | The team. |
| `$args` | `array<string, mixed>` | Arguments. |

**Since:** 1.15.0

#### `clanbite_team_name_{context}`

*Filter* · `inc/team-name.php`

Filters what a team is called in one place. The dynamic part is the context.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name. |
| `$team_id` | `int` | Team post ID. |
| `$args` | `array<string, mixed>` | `context`, `viewer_id`, `plain`, `fallback`. |
| `$post` | `\WP_Post` | The team. |

**Since:** 1.15.0

#### `clanbite_team_options`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter resolved team options.

| Parameter | Type | Description |
| --- | --- | --- |
| `$options` | `array` | Team options map. |
| `$team_id` | `int` | Team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_options_updated`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after team options are updated.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$sanitized` | `array` | Sanitized options map. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_players_tab_enabled`

*Filter* · `inc/extensions/teams/class-team-players-tab.php`

Filters whether team pages have a Players tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$on` | `bool` | Whether the tab is on (the Teams setting "Players tab on team pages"). |

**Since:** 1.15.0

#### `clanbite_team_profile_home_label`

*Filter* · `src/blocks/teams/profile-nav/render.php`

Filter the label for the team profile home link.

| Parameter | Type | Description |
| --- | --- | --- |
| `$label` | `string` | Default label. |
| `$team_id` | `int` | Team post ID. |

#### `clanbite_team_profile_nav_show_settings_link`

*Filter* · `src/blocks/teams/profile-nav/render.php`

Filter: `clanbite_team_profile_nav_show_settings_link` — show the Settings link (team manage URL).

Default: team admins/editors (and site teams admins), matching `clanbite_teams_user_can_manage`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$show` | `bool` | Whether to show the link. |
| `$team_id` | `int` | Team post ID. |

#### `clanbite_team_profile_route_current_slug`

*Filter* · `inc/extensions/teams/functions.php`

Filters which team menu entry is highlighted on a team page added by an add-on.

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | Menu entry slug (empty for none). |
| `$action` | `string` | The `clanbite_team_action` of the request, such as `awards`. |

**Since:** 1.12.0

#### `clanbite_team_profile_settings_nav_label`

*Filter* · `src/blocks/teams/profile-nav/render.php`

Filter: `clanbite_team_profile_settings_nav_label` — label for the Settings item.

| Parameter | Type | Description |
| --- | --- | --- |
| `$label` | `string` | Default label. |
| `$team_id` | `int` | Team post ID. |

#### `clanbite_team_profile_url_for_slug`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter the team profile URL built from a slug (no virtual action segment).

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Full URL. |
| `$slug` | `string` | Sanitized `post_name`. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_team_protected_post_fields`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the team post columns a restricted user (such as a team admin or editor) may not change.

| Parameter | Type | Description |
| --- | --- | --- |
| `$fields` | `string[]` | Protected `wp_posts` column names. |
| `$team_id` | `int` | Team post ID. |
| `$user_id` | `int` | Current user ID. |

**Since:** 1.7.0

#### `clanbite_team_public_actions`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filters the team pages (`/teams/{team}/{action}/`) that signed-out visitors may open.

Every other action sends a visitor to the login screen first. An add-on that adds a page everyone may see (a team's awards, say)
adds its action here, and must still apply its own privacy to what the page shows.

| Parameter | Type | Description |
| --- | --- | --- |
| `$actions` | `string[]` | Public action slugs. Default `events` and `matches`. |
| `$extension` | `Teams` | Teams extension. |

**Since:** 1.12.0

#### `clanbite_team_roster_updated`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after a team's roster has been saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID. |
| `$roster` | `array<int,                           string>` | Saved roster: user ID => role slug. |
| `$extension` | `\Kernowdev\Clanbite\Extensions\Teams` | Teams extension. |

#### `clanbite_team_roster_user_ids`

*Filter* · `inc/extensions/teams/functions.php`

Filter roster user IDs before rendering a team player loop.

| Parameter | Type | Description |
| --- | --- | --- |
| `$ids` | `list<int>` | Ordered user IDs. |
| `$team_id` | `int` | Team post ID. |
| `$exclude_banned` | `bool` | Whether banned members were omitted. |

#### `clanbite_team_self_joined`

*Action* · `inc/extensions/teams/self-join.php`

Fires after a player joined a team at their own request.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team. |
| `$user_id` | `int` | Player. |

**Since:** 1.10.0

*Also fired in:* `inc/invites/class-invites-targets.php`

#### `clanbite_team_url`

*Filter* · `inc/team-name.php`

Filters a team's address, everywhere Clanbite links to it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | The address. |
| `$team_id` | `int` | Team post ID. |
| `$args` | `array<string, mixed>` | `context`, `viewer_id`. |

**Since:** 1.15.0

#### `clanbite_team_virtual_route_team_id`

*Filter* · `inc/extensions/teams/functions.php`

Filters the team of a team page added by an add-on (a front action registered with `clanbite_team_front_action_rewrite_slugs`).

The team profile header and menu ask this to know whose page they are on. Return the team post ID when `$action` is yours,
otherwise return the value unchanged.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_id` | `int` | Team post ID (0 when none of the built-in routes matched). |
| `$action` | `string` | The `clanbite_team_action` of the request, such as `awards`. |

**Since:** 1.12.0

#### `clanbite_teams_after_create_redirect`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter redirect URL after successful team creation.

Default: the new team’s permalink (`/teams/{slug}/`), not the archive with query args.

| Parameter | Type | Description |
| --- | --- | --- |
| `$redirect` | `string` | Redirect URL. |
| `$team_id` | `int` | New team post ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_teams_auto_roster_synced`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after default team roster memberships are applied for a user.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user_id` | `int` | User ID. |

#### `clanbite_teams_avatar_shape`

*Filter* · `inc/extensions/teams/functions.php`

Filter the team avatar shape.

| Parameter | Type | Description |
| --- | --- | --- |
| `$shape` | `string` | Avatar shape. |

#### `clanbite_teams_default_avatar_url`

*Filter* · `inc/extensions/teams/functions.php`

Filter default team avatar URL when the team has no custom avatar.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Resolved URL. |
| `$team_id` | `int` | Team post ID (0 if unknown). |

#### `clanbite_teams_default_cover_url`

*Filter* · `inc/extensions/teams/functions.php`

Filter default team cover URL when the team has no custom cover.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | Resolved URL. |
| `$team_id` | `int` | Team post ID (0 if unknown). |

#### `clanbite_teams_defaults`

*Filter* · `inc/extensions/teams/class-extension-teams-admin.php`

Filters the default Teams settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `$defaults` | `array<string, mixed>` | Defaults keyed by setting. |

#### `clanbite_teams_get_display_team_avatar`

*Filter* · `inc/extensions/teams/functions.php`

Filters the resolved team avatar image URL.

| Parameter | Type | Description |
| --- | --- | --- |
| `$url` | `string` | URL. |
| `$team_id` | `int` | Team post ID. |
| `$size` | `string\|array` | Size used for attachment resolution. |
| `$context` | `string` | Surface key. |
| `$avatar_preset` | `string` | `large`, `medium`, `small`, or empty when an explicit size was used. |

#### `clanbite_teams_global_auto_join_team_ids`

*Filter* · `inc/extensions/teams/functions.php`

Filter default auto-join team post IDs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$ids` | `int[]` | Sanitized team post IDs. |

#### `clanbite_teams_mode`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter resolved teams mode.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_mode` | `string` | Resolved teams mode. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_teams_mode_loaded`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Fires after teams mode has been resolved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$team_mode` | `string` | Team mode slug. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_teams_mode_options`

*Filter* · `inc/extensions/teams/class-extension-teams-admin.php`

Filter teams mode options.

| Parameter | Type | Description |
| --- | --- | --- |
| `$options` | `array` | Mode options keyed by mode slug. |
| `$admin` | `Admin` | Teams admin settings instance. |

#### `clanbite_teams_mode_{team_mode}`

*Action* · `inc/extensions/teams/class-extension-teams.php`

Dynamic teams mode hook for mode-specific boot behavior.

| Parameter | Type | Description |
| --- | --- | --- |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_teams_player_team_membership_options`

*Filter* · `inc/extensions/teams/class-extension-teams-admin.php`

Filter global player team membership options (Teams settings UI).

| Parameter | Type | Description |
| --- | --- | --- |
| `$options` | `array` | Key-value map. |
| `$admin` | `Admin` | Teams admin instance. |

#### `clanbite_teams_resolve_team_avatar_image_size`

*Filter* · `inc/extensions/teams/functions.php`

Filters the resolved image size slug for a team avatar preset.

| Parameter | Type | Description |
| --- | --- | --- |
| `$size` | `string` | Sanitized size slug. |
| `$preset` | `string` | `large`, `medium`, or `small`. |
| `$raw` | `string` | Value from settings before sanitization. |
| `$fallback` | `string` | Default slug for this preset. |

#### `clanbite_teams_sections`

*Filter* · `inc/extensions/teams/class-extension-teams-admin.php`

Filters the Teams settings sections and fields shown in the admin.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sections` | `array<string, array<string, mixed>>` | Sections keyed by id. |

#### `clanbite_teams_self_join_enabled`

*Filter* · `inc/extensions/teams/self-join.php`

Filters whether players may join open teams themselves.

| Parameter | Type | Description |
| --- | --- | --- |
| `$enabled` | `bool` | The Teams setting (off by default). |

**Since:** 1.10.0

#### `clanbite_teams_should_auto_roster_sync_user`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Whether to apply default team roster membership for this user.

| Parameter | Type | Description |
| --- | --- | --- |
| `$run` | `bool` | Default true. |
| `$user_id` | `int` | User ID. |

#### `clanbite_teams_site_admin_capability`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Primitive capability required to manage any team as a site administrator.

| Parameter | Type | Description |
| --- | --- | --- |
| `$cap` | `string` | Capability name. Default `manage_options`. |
| `$user_id` | `int` | User ID. |

#### `clanbite_teams_slug`

*Filter* · `inc/extensions/teams/functions.php`

Filter the first part of team addresses. After changing what this returns, flush the permalinks (Settings → Permalinks).

| Parameter | Type | Description |
| --- | --- | --- |
| `$slug` | `string` | Saved slug, or an empty string for the default. |

**Since:** 1.9.0

#### `clanbite_teams_user_can_create_team`

*Filter* · `inc/extensions/teams/functions.php`

Filters whether a person may create a team.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether they may. |
| `$user_id` | `int` | The person. |

**Since:** 1.15.0

#### `clanbite_user_accepts_team_invites`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter whether a user accepts team invites.

| Parameter | Type | Description |
| --- | --- | --- |
| `$accepts` | `bool` | Whether invites are accepted. |
| `$user_id` | `int` | User ID. |
| `$extension` | `Teams` | Teams extension. |

#### `clanbite_user_can_appear_in_team_invite_search`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter final invite-search visibility for a user.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether to include the user. |
| `$user_id` | `int` | User ID. |
| `$extension` | `Teams` | Teams extension. |

#### `clanbite_user_can_delete_team_on_frontend`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter whether the user may delete a team from the front-end manage UI.

| Parameter | Type | Description |
| --- | --- | --- |
| `$can` | `bool` | Whether deletion is allowed. |
| `$team_id` | `int` | Team post ID. |
| `$user_id` | `int` | User ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_user_managed_team_ids`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter resolved managed team IDs for a user.

| Parameter | Type | Description |
| --- | --- | --- |
| `$ids` | `array` | Unique team post IDs. |
| `$user_id` | `int` | User ID. |
| `$extension` | `Teams` | Teams extension instance. |

#### `clanbite_user_team_membership_count`

*Filter* · `inc/extensions/teams/class-extension-teams.php`

Filter how many team memberships count toward global limits.

| Parameter | Type | Description |
| --- | --- | --- |
| `$count` | `int` | Membership count. |
| `$user_id` | `int` | User ID. |
| `$extension` | `Teams` | Teams extension. |

#### `the_content`

*Filter* · `src/blocks/teams/team-description/render.php`

This filter is documented in wp-includes/post-template.php

_No arguments._

## JavaScript hooks

Registered with `wp.hooks.addFilter()` / `addAction()` on the front end or in the editor.

#### `clanbite.admin.extensionsSaved`

*Action (JavaScript, `wp.hooks`)* · `src/admin/index.js`

Fires after extensions were switched on or off, just before the page reloads.

| Parameter | Type | Description |
| --- | --- | --- |
| `result` | `{unknown}` | Server response. |
| `installed` | `{string[]}` | Extension slugs now enabled. |

#### `clanbite.admin.settingsSaved`

*Action (JavaScript, `wp.hooks`)* · `src/admin/index.js`

Fires after a settings tab was saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `result` | `{unknown}` | Server response. |
| `optionKey` | `{string}` | Option that was saved. |
| `values` | `{Object}` | What was sent. |

#### `clanbite.api.failed`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-api.js`

Fires when a request could not be made at all (offline, blocked).

| Parameter | Type | Description |
| --- | --- | --- |
| `url` | `{string}` | The address (or REST path). |
| `method` | `{string}` | The HTTP method. |
| `error` | `{Error}` | What went wrong. |

#### `clanbite.api.request`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-api.js`

Filters a request before the browser code sends it to the server.

| Parameter | Type | Description |
| --- | --- | --- |
| `options` | `{Object}` | The `wp.apiFetch()` options (`path` or `url`, `method`, `data`, `headers`, `body`, `parse`…). |

#### `clanbite.api.responded`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-api.js`

Fires when the server answered a request the browser code made.

| Parameter | Type | Description |
| --- | --- | --- |
| `url` | `{string}` | The address (or REST path). |
| `method` | `{string}` | The HTTP method. |
| `status` | `{number}` | The HTTP status (200 when `apiFetch` returned already-parsed data). |
| `ok` | `{boolean}` | Whether the status was a success. |

#### `clanbite.challengeThreads.blocked`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-messages/view.js`

Fires after a captain blocked a team (or an administrator a whole site) from a conversation.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `thread` | `{number}` | Conversation ID. |
| `scope` | `{string}` | `team` or `site`. |

#### `clanbite.challengeThreads.confirmed`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-messages/view.js`

Fires after a captain confirmed their team sent a challenge it was named in.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `thread` | `{number}` | Conversation ID. |

#### `clanbite.challengeThreads.deleted`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-messages/view.js`

Fires after a captain deleted their team's copy of a conversation.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `thread` | `{number}` | Conversation ID. |
| `result` | `{Object}` | The REST route's answer. |

#### `clanbite.challengeThreads.gameRequested`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-messages/view.js`

Fires after a captain asked the site owner for a game, game mode or map.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `result` | `{Object}` | The request. |

#### `clanbite.challengeThreads.messageSent`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-messages/view.js`

Fires after a captain wrote a message, proposal or answer in a challenge conversation.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `thread` | `{number}` | Conversation ID. |
| `kind` | `{string}` | `text`, `proposal` or `response`. |
| `result` | `{Object}` | The conversation, with the new message last. |

#### `clanbite.challengeThreads.outcomeGiven`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-messages/view.js`

Fires after a captain accepted or declined a challenge from the conversation.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `thread` | `{number}` | Conversation ID. |
| `answer` | `{string}` | `accept` or `decline`. |
| `result` | `{Object}` | The conversation after the answer. |

#### `clanbite.challengeThreads.unblocked`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-messages/view.js`

Fires after a captain lifted a block on a team or site.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `block` | `{number}` | Block ID. |
| `result` | `{Object}` | The REST route's answer. |

#### `clanbite.components.registered`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-components.js`

Fires when a component registers its browser API.

| Parameter | Type | Description |
| --- | --- | --- |
| `slug` | `{string}` | Component slug. |
| `api` | `{Object}` | The registered API. |

#### `clanbite.confirm.answered`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-confirm.js`

Fires after the visitor answered a confirmation.

| Parameter | Type | Description |
| --- | --- | --- |
| `answer` | `{boolean}` | True when they confirmed. |
| `message` | `{string}` | What was asked. |
| `settings` | `{Object}` | The options it was shown with. |

#### `clanbite.confirm.native`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-confirm.js`

Filters whether to use the browser's own confirm box instead of the shared dialog.

| Parameter | Type | Description |
| --- | --- | --- |
| `useNative` | `{boolean}` | Default false. |
| `message` | `{string}` | What is about to happen. |

#### `clanbite.confirm.options`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-confirm.js`

Filters the options of a confirmation dialog before it opens (`title`, `confirmLabel`, `cancelLabel`, `danger`, `context`).

| Parameter | Type | Description |
| --- | --- | --- |
| `options` | `{Object}` | Options. |
| `message` | `{string}` | What is about to happen. |

#### `clanbite.events.eventSaved`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/events/event-create-form/view.js`

Fires after an event was created or changed, before the page moves on.

| Parameter | Type | Description |
| --- | --- | --- |
| `event` | `{Object}` | The event as the server returned it. |
| `isEdit` | `{boolean}` | True when an existing event was changed. |

#### `clanbite.events.rsvpChanged`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/events/event-rsvp/view.js`

Fires after the member answered an event.

| Parameter | Type | Description |
| --- | --- | --- |
| `status` | `{string}` | Their answer. |
| `rsvpUrl` | `{string}` | REST address that was written to (holds the event ID). |
| `result` | `{Object}` | Server response. |

#### `clanbite.games.ownGameAdded`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/shared/games-editor.js`

Fires after a team captain or a player added a game they play.

| Parameter | Type | Description |
| --- | --- | --- |
| `kind` | `{string}` | `team` or `player`. |
| `id` | `{number}` | Team post ID (0 for a player). |
| `game` | `{Object}` | The game added. |
| `games` | `{Array}` | Every game now listed. |

#### `clanbite.games.ownGameRemoved`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/shared/games-editor.js`

Fires after a team captain or a player took a game off the games they play.

| Parameter | Type | Description |
| --- | --- | --- |
| `kind` | `{string}` | `team` or `player`. |
| `id` | `{number}` | Team post ID (0 for a player). |
| `game` | `{Object}` | The game removed. |
| `games` | `{Array}` | Every game now listed. |

#### `clanbite.games.requested`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/shared/games-editor.js`

Fires after a team captain or a player asked the site owner for a game that is not listed.

| Parameter | Type | Description |
| --- | --- | --- |
| `kind` | `{string}` | `team` or `player`. |
| `id` | `{number}` | Team post ID (0 for a player). |
| `request` | `{Object}` | The request. |

#### `clanbite.list.actionCompleted`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/shared/entity-list/view.js`

Fires after a list entry's button (such as follow or remove) succeeded.

| Parameter | Type | Description |
| --- | --- | --- |
| `url` | `{string}` | REST address that was written to. |
| `button` | `{HTMLElement}` | The button. |
| `result` | `{Object}` | Server response. |

#### `clanbite.liveRefresh.prompted`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-live-refresh.js`

Fires after the refresh prompt was shown.

| Parameter | Type | Description |
| --- | --- | --- |
| `key` | `{string}` | The prompt's key. |
| `detail` | `{Object}` | `{ channel, event, data }`. |

#### `clanbite.liveRefresh.shouldPrompt`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-live-refresh.js`

Filters whether to prompt the reader to refresh.

| Parameter | Type | Description |
| --- | --- | --- |
| `prompt` | `{boolean}` | Whether to show the popup. |
| `info` | `{Object}` | `{ channel, event, key, data }`. |

#### `clanbite.matches.eventRecorded`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-scorer/view.js`

Fires after a scorer recorded a match event.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `sent` | `{Object}` | Event fields sent. |
| `view` | `{Object}` | The feed as this viewer may see it. |

#### `clanbite.matches.eventRemoved`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-scorer/view.js`

Fires after a scorer took a match event back.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `eventId` | `{number}` | Event removed. |
| `view` | `{Object}` | The feed as this viewer may see it. |

#### `clanbite.matches.eventRequest`

*Filter (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-scorer/view.js`

Filters what the live scorer sends for one tap.

| Parameter | Type | Description |
| --- | --- | --- |
| `event` | `{Object}` | Event fields. |
| `matchId` | `{number}` | Match ID. |

#### `clanbite.matches.gameRequestDecided`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/admin/games.js`

Fires after the site owner approved or declined a request for a game, game mode or map.

| Parameter | Type | Description |
| --- | --- | --- |
| `result` | `{Object}` | The request after the decision. |
| `name` | `{string}` | What was asked for. |

#### `clanbite.matches.reportSourceCreated`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/admin/match-sources.js`

Fires after the site owner added a reporting server.

| Parameter | Type | Description |
| --- | --- | --- |
| `id` | `{number}` | Server ID. |

#### `clanbite.matches.reportSourceDeleted`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/admin/match-sources.js`

Fires after the site owner removed a reporting server.

| Parameter | Type | Description |
| --- | --- | --- |
| `id` | `{number}` | Server ID. |

#### `clanbite.matches.reportSourceRotated`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/admin/match-sources.js`

Fires after the site owner replaced a reporting server’s secret.

| Parameter | Type | Description |
| --- | --- | --- |
| `id` | `{number}` | Server ID. |

#### `clanbite.matches.reportSourceUpdated`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/admin/match-sources.js`

Fires after the site owner changed a reporting server.

| Parameter | Type | Description |
| --- | --- | --- |
| `id` | `{number}` | Server ID. |

#### `clanbite.matches.resultAppealed`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-result/view.js`

Fires after a team appealed a decision.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `result` | `{Object}` | The result as this viewer may see it. |

#### `clanbite.matches.resultDecided`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-result/view.js`

Fires after a referee decided a result.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `result` | `{Object}` | The result as this viewer may see it. |

#### `clanbite.matches.resultEvidenceAdded`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-result/view.js`

Fires after a team added evidence to a disputed result.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `result` | `{Object}` | The result as this viewer may see it. |

#### `clanbite.matches.resultReported`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-result/view.js`

Fires after a team reported a match score.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `result` | `{Object}` | The result as this viewer may see it. |

#### `clanbite.matches.resultRequest`

*Filter (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-result/view.js`

Filters what the Match result block sends.

| Parameter | Type | Description |
| --- | --- | --- |
| `body` | `{Object}` | Request body. |
| `kind` | `{string}` | `report`, `evidence`, `decision` or `appeal`. |
| `matchId` | `{number}` | Match ID. |

#### `clanbite.matches.squadPublished`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-squad-editor/view.js`

Fires after a manager published a side's squad from the match page.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `side` | `{string}` | `home` or `away`. |
| `squads` | `{Object}` | Both squads as this person now sees them. |

#### `clanbite.matches.squadSaved`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-squad-editor/view.js`

Fires after a manager saved a side's squad from the match page.

| Parameter | Type | Description |
| --- | --- | --- |
| `matchId` | `{number}` | Match ID. |
| `side` | `{string}` | `home` or `away`. |
| `squads` | `{Object}` | Both squads as this person now sees them. |

#### `clanbite.matches.teamFeedInterval`

*Filter (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-feed/view.js`

Filters how often a team's feed page asks for news.

| Parameter | Type | Description |
| --- | --- | --- |
| `milliseconds` | `{number}` | Default 15000; never less than 5000. |
| `teamId` | `{number}` | Team ID. |

#### `clanbite.matches.teamFeedPageChanged`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-feed/view.js`

Fires after a team feed showed more entries or another page.

| Parameter | Type | Description |
| --- | --- | --- |
| `teamId` | `{number}` | Team ID. |
| `page` | `{number}` | The page now shown (the last one loaded, when loading more). |

#### `clanbite.matches.teamFeedSubscriberCreated`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager added an address that receives the team's feed updates.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `subscriber` | `{Object}` | The new subscriber (no secret; it is shown once to the manager). |

#### `clanbite.matches.teamFeedSubscriberDeleted`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager removed a feed subscriber.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `subscriber` | `{number}` | Subscriber ID. |
| `result` | `{Object}` | The REST route's answer. |

#### `clanbite.matches.teamFeedSubscriberSecretRotated`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager gave a feed subscriber a new secret.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `subscriber` | `{number}` | Subscriber ID. |

#### `clanbite.matches.teamFeedSubscriberUpdated`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager turned a feed subscriber on or off.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `result` | `{Object}` | The subscriber as the REST route returned it (no secret). |

#### `clanbite.matches.teamPickerQuery`

*Filter (JavaScript, `wp.hooks`)* · `src/clanbite-match-editor/src/index.js`

Filters which teams the match editor's team picker asks for.

| Parameter | Type | Description |
| --- | --- | --- |
| `query` | `{Object}` | REST query for `clanbite_team` posts. |
| `side` | `{string}` | `home` or `away`. |

#### `clanbite.matches.teamReportSourceCreated`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager added a reporting server.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `source` | `{Object}` | The new server (no secret; the secret is shown once to the manager). |

#### `clanbite.matches.teamReportSourceDeleted`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager removed a reporting server.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `source` | `{number}` | Reporting server ID. |
| `result` | `{Object}` | The REST route's answer. |

#### `clanbite.matches.teamReportSourceSecretRotated`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager gave a reporting server a new secret.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `source` | `{number}` | Reporting server ID. |

#### `clanbite.matches.teamReportSourceUpdated`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/matches/team-report-servers/view.js`

Fires after a team manager turned a team reporting server on or off.

| Parameter | Type | Description |
| --- | --- | --- |
| `team` | `{number}` | Team post ID. |
| `result` | `{Object}` | The server as the REST route returned it (no secret). |

#### `clanbite.matches.timelineInterval`

*Filter (JavaScript, `wp.hooks`)* · `src/blocks/matches/match-timeline/view.js`

Filters how often a live match page asks for news.

| Parameter | Type | Description |
| --- | --- | --- |
| `milliseconds` | `{number}` | Default 10000; never less than 3000. |
| `matchId` | `{number}` | Match ID. |

#### `clanbite.media.updated`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-live-media.js`

Fires after a picture on this page was swapped for a new one.

| Parameter | Type | Description |
| --- | --- | --- |
| `type` | `{string}` | `player` or `team`. |
| `id` | `{number}` | User or team ID. |
| `kind` | `{string}` | `avatar` or `cover`. |
| `node` | `{HTMLElement}` | The avatar or cover element. |
| `picture` | `{Object}` | `{ url, srcset, sizes }` from the server. |

#### `clanbite.menu.items`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-menu.js`

Filters the entries of a menu built in the browser.

| Parameter | Type | Description |
| --- | --- | --- |
| `items` | `{Array}` | The entries. |
| `args` | `{Object}` | How the menu was asked for. |

#### `clanbite.menu.picked`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-menu.js`

Fires when someone picks an entry of a "⋯" menu.

| Parameter | Type | Description |
| --- | --- | --- |
| `id` | `{string}` | The entry's ID. |
| `detail` | `{Object}` | `{ id, context, objectType, objectId, host, item }`. |

#### `clanbite.messages.unreadChanged`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-live-nav.js`

Fires after the Messages count in the team settings was updated.

| Parameter | Type | Description |
| --- | --- | --- |
| `unread` | `{number}` | Messages waiting for the signed-in captain. |

#### `clanbite.notifications.accessibleConfirm`

*Filter (JavaScript, `wp.hooks`)* · `src/blocks/notifications/notification-bell/view.js`

Filters the confirmation dialog shown before a notification action that asks for confirmation.

Return a Promise that resolves to `true` (confirmed) or `false` to replace the built-in accessible dialog;
return `null` to keep it.

| Parameter | Type | Description |
| --- | --- | --- |
| `custom` | `{null}` | Default `null` (use the built-in dialog). |
| `message` | `{string}` | Plain-text confirmation message from the server. |

#### `clanbite.notifications.actionCompleted`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-player-notifications-page.js`

Fires after the member answered a notification (such as accepting an invitation).

| Parameter | Type | Description |
| --- | --- | --- |
| `id` | `{string}` | Notification ID. |
| `action` | `{string}` | Action key. |
| `data` | `{Object}` | Server response. |

*Also fired in:* `src/blocks/notifications/notification-bell/view.js`

#### `clanbite.notifications.allRead`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/notifications/notification-bell/view.js`

Fires after the member marked every notification as read.

_No arguments._

#### `clanbite.notifications.pollDelay`

*Filter (JavaScript, `wp.hooks`)* · `src/blocks/notifications/notification-bell/view.js`

Filters the delay before the notification bell checks again.

| Parameter | Type | Description |
| --- | --- | --- |
| `delay` | `{number}` | Milliseconds. |
| `detail` | `{{ wanted: number, idle: boolean }}` | `wanted` is what the server asked for; `idle` is true after a minute without input. |

#### `clanbite.notifications.polled`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/notifications/notification-bell/view.js`

Fires after each successful notification poll (HTTP or WebSocket) so other UI can sync on the same cadence.

The Points companion also fires it with `transport: 'synthetic'` after it awards points for a button click.

| Parameter | Type | Description |
| --- | --- | --- |
| `detail` | `{{ transport: string, response: Object\|null, payload: Object\|null }}` | `transport` is `http`, `websocket` or `synthetic`; `response` is the poll REST JSON for `http`; `payload` is the message for `websocket`. |

#### `clanbite.notifications.read`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-player-notifications-page.js`

Fires after a notification was marked as read.

| Parameter | Type | Description |
| --- | --- | --- |
| `id` | `{string}` | Notification ID. |

*Also fired in:* `src/blocks/notifications/notification-bell/view.js`

#### `clanbite.notifications.received`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/notifications/notification-bell/view.js`

Fires when a poll or WebSocket message delivers new notifications (not on polls with nothing new).

For a signal on every successful poll, use `clanbite.notifications.polled` instead.

| Parameter | Type | Description |
| --- | --- | --- |
| `notifications` | `{Array<Object>}` | New notification objects, newest first (empty when the Points companion mirrors a server-side change). |

#### `clanbite.notifications.showToast`

*Filter (JavaScript, `wp.hooks`)* · `src/blocks/notifications/notification-bell/view.js`

Lets a handler show the toast itself. Return a truthy value after rendering to skip the shared popup.

Prefer the shared `clanbite.toasts.*` filters (for example `clanbite.toasts.payload`) to change how every popup looks.

| Parameter | Type | Description |
| --- | --- | --- |
| `handled` | `{boolean}` | Default `false`. |
| `message` | `{string}` | Toast message. |
| `type` | `{string}` | `info`, `success` or `error`. |

#### `clanbite.playerMedia.dialog`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-player-media-editor.js`

Fires when the avatar or cover popup opens, so add-ons can add their own controls to it.

| Parameter | Type | Description |
| --- | --- | --- |
| `context` | `{Object}` | What is open. |
| `context.kind` | `{string}` | `avatar` or `cover`. |
| `context.dialog` | `{HTMLElement}` | The popup element. |
| `context.extras` | `{HTMLElement}` | An empty container for your controls. |
| `unknown}` | `{( ...args: unknown[] ) =>` | context.getPosition Returns the current `{ x, y, zoom }`. |
| `unknown}` | `{( ...args: unknown[] ) =>` | context.setPosition Sets the position (`{ x, y, zoom }`) and redraws the preview. |

#### `clanbite.playerMedia.maxZoom`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-player-media-editor.js`

Filters the largest zoom the avatar and cover editor offers.

| Parameter | Type | Description |
| --- | --- | --- |
| `zoom` | `{number}` | Largest zoom (the server clamps to 4). |
| `kind` | `{string}` | `avatar` or `cover`. |

#### `clanbite.playerSettings.actionCompleted`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-settings.js`

Fires after a plugin's button in player settings (`data-clanbite-action-url`) succeeded. The older name of `clanbite.settings.actionCompleted`, kept for code written for the player settings page.

| Parameter | Type | Description |
| --- | --- | --- |
| `url` | `{string}` | REST address that was written to. |
| `method` | `{string}` | HTTP method. |
| `button` | `{HTMLElement}` | The button. |

#### `clanbite.playerSettings.saved`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-settings.js`

Fires after the signed-in member saved a section of their player settings.

| Parameter | Type | Description |
| --- | --- | --- |
| `fields` | `{Object}` | Field names and values that were sent. |
| `result` | `{Object}` | Server response data (such as new avatar and cover addresses). |

#### `clanbite.popup.shouldOpen`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-popups.js`

Filters whether a Clanbite popup may open. Return `false` to keep it closed.

| Parameter | Type | Description |
| --- | --- | --- |
| `allow` | `{boolean}` | Default `true`. |
| `detail` | `{{ name: string, root: Element }}` | `name` identifies the popup; `root` is its element. |

#### `clanbite.popup.toggled`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-popups.js`

Fires whenever a Clanbite popup opens or closes, however it was triggered.

| Parameter | Type | Description |
| --- | --- | --- |
| `detail` | `{{ name: string, open: boolean, root: Element }}` | `name` identifies the popup; `root` is its element. |

#### `clanbite.presence.changed`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-live-media.js`

Fires after a player's online dot changed on this page.

| Parameter | Type | Description |
| --- | --- | --- |
| `userId` | `{number}` | Player. |
| `online` | `{boolean}` | Whether they are online now. |

#### `clanbite.realtime.received`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-realtime.js`

Fires for every realtime message that reaches this page.

| Parameter | Type | Description |
| --- | --- | --- |
| `channel` | `{string}` | Channel name. |
| `event` | `{string}` | Event name. |
| `data` | `{unknown}` | Payload (a signal and IDs; read the REST API for content). |

#### `clanbite.realtime.shouldDeliver`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-realtime.js`

Filters whether a realtime message is delivered to listeners. Return false to drop it.

| Parameter | Type | Description |
| --- | --- | --- |
| `deliver` | `{boolean}` | Whether to deliver. |
| `message` | `{{channel: string, event: string, data: unknown}}` | The message. |

#### `clanbite.realtime.statusChanged`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-realtime.js`

Fires when the realtime connection changes state.

| Parameter | Type | Description |
| --- | --- | --- |
| `status` | `{string}` | `connected`, `connecting` or `disconnected`. |

#### `clanbite.reports.created`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-report.js`

Fires after someone reported something.

| Parameter | Type | Description |
| --- | --- | --- |
| `type` | `{string}` | The target type (`forum_reply`, `team`…). |
| `id` | `{number}` | What was reported. |
| `result` | `{Object}` | The server's answer (`id`, and `escalated` when it went to site moderators only). |

#### `clanbite.settings.actionCompleted`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-settings.js`

Fires after a button in a settings section (`data-clanbite-action-url`) succeeded.

| Parameter | Type | Description |
| --- | --- | --- |
| `url` | `{string}` | REST address that was called. |
| `method` | `{string}` | HTTP method. |
| `button` | `{HTMLElement}` | The button. |

#### `clanbite.settings.data`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-settings.js`

Filters the fields a settings section sends when it is saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `data` | `{FormData}` | The fields. |
| `screen` | `{string}` | Screen ID (`team`, `group`…). |
| `section` | `{string}` | Section ID. |
| `form` | `{HTMLElement}` | The form. |

#### `clanbite.settings.saved`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-settings.js`

Fires after a settings section was saved.

| Parameter | Type | Description |
| --- | --- | --- |
| `screen` | `{string}` | Screen ID. |
| `section` | `{string}` | Section ID. |
| `objectId` | `{number}` | What the settings are about. |
| `result` | `{Object}` | The server's answer (`message`, `reload`). |
| `fields` | `{Object}` | The text fields that were sent, by name. |

#### `clanbite.skeleton.args`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-skeleton.js`

Filters the arguments of a skeleton before it is built.

| Parameter | Type | Description |
| --- | --- | --- |
| `args` | `{Object}` | Arguments passed to `clanbite.skeletons.render()`. |
| `type` | `{string}` | Skeleton type. |

#### `clanbite.skeleton.html`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-skeleton.js`

Filters the finished HTML of any skeleton: the one place to restyle or replace them all.

| Parameter | Type | Description |
| --- | --- | --- |
| `html` | `{string}` | HTML. |
| `type` | `{string}` | Skeleton type. |
| `args` | `{Object}` | Arguments the skeleton was built with. |

#### `clanbite.steam.adminActionDone`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/admin/steam.js`

Fires after a site owner used a Steam admin tool (created a game page, refreshed or unlinked a member).

| Parameter | Type | Description |
| --- | --- | --- |
| `event` | `{string}` | `gamePageCreated`, `memberRefreshed` or `memberUnlinked`. |
| `result` | `{Object}` | The server's answer. |

#### `clanbite.teams.challengeLogoUploaded`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-challenge-button/view.js`

Fires after a challenger uploaded a team logo.

| Parameter | Type | Description |
| --- | --- | --- |
| `data` | `{Object}` | Server response. |

#### `clanbite.teams.challengeSent`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-challenge-button/view.js`

Fires after a team challenge was sent.

| Parameter | Type | Description |
| --- | --- | --- |
| `data` | `{Object}` | Server response. |
| `body` | `{Object}` | What was sent. |

#### `clanbite.teams.inviteSent`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-manage-form/view.js`

Fires after a team invitation was sent.

| Parameter | Type | Description |
| --- | --- | --- |
| `userId` | `{number}` | Player invited. |
| `body` | `{Object}` | Server response. |

#### `clanbite.teams.joinModes`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/admin/team-options-editor.js`

Filters the join-mode options offered in the team editor's Membership panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `joinModes` | `{Array<{label: string, value: string}>}` | Options (`open_join`, `join_with_permission`, `invite_only` by default). |
| `meta` | `{Object}` | Current team post meta. |

#### `clanbite.teams.joined`

*Action (JavaScript, `wp.hooks`)* · `src/blocks/teams/team-join-button/view.js`

Fires after the member joined a team.

| Parameter | Type | Description |
| --- | --- | --- |
| `url` | `{string}` | REST address that was written to (holds the team ID). |
| `result` | `{Object}` | Server response. |

#### `clanbite.teams.optionControls`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/admin/team-options-editor.js`

Filters the controls rendered in the team editor's Membership panel.

Append `wp.element` elements to add your own options; persist them with `setMetaValue()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `controls` | `{Array}` | React elements for the panel. |
| `unknown,` | `{{ meta: Object, setMetaValue: ( ...args: unknown[] ) => unknown, patchMeta: ( ...args: unknown[] ) =>` | components: Object, element: Object }} context Editor helpers. |

#### `clanbite.time.text`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-time.js`

Filters a date or time drawn in the browser.

| Parameter | Type | Description |
| --- | --- | --- |
| `text` | `{string}` | The text. |
| `date` | `{Date}` | The moment. |
| `args` | `{Object}` | `type`, `context`, `viewer`. |

#### `clanbite.toasts.allowedUrl`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Filters whether a URL may be used in a toast (icon image or action link).

The default allows `http(s)://` and root-relative URLs only. Return `true` to allow another scheme you trust
(for example a `data:` image), or `false` to block a host.

| Parameter | Type | Description |
| --- | --- | --- |
| `allowed` | `{boolean}` | Default decision. |
| `url` | `{string}` | The URL. |
| `context` | `{string}` | `icon` or `action`. |

#### `clanbite.toasts.container`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Filters the element the toast stacks are added to (default `document.body`).

Checked every time a toast is shown, and an existing stack is moved when the answer changes, so you can
return a dialog or full-screen element only while it is open. Return another element when toasts must live
inside something else, for example a dialog that makes the rest of the page inert.

| Parameter | Type | Description |
| --- | --- | --- |
| `parent` | `{HTMLElement}` | Default parent. |
| `position` | `{string}` | The stack's position slug. |

#### `clanbite.toasts.dismissed`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Fires after a toast is dismissed.

| Parameter | Type | Description |
| --- | --- | --- |
| `handle` | `{{id: string, element: HTMLElement}}` | The toast handle. |
| `payload` | `{Object}` | Toast options. |
| `reason` | `{string}` | `timeout`, `close`, `escape`, `action`, `replaced`, `overflow` or `api`. |

#### `clanbite.toasts.element`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Lets a handler build the toast element itself (custom markup).

Return an `HTMLElement` to use it instead of the default. Clanbite still places it in the stack and runs the
timer, hover pause, `Escape` and overflow handling; add your own close control that calls `handle.dismiss()`.
Return `null` (the default) for the standard toast.

| Parameter | Type | Description |
| --- | --- | --- |
| `element` | `{HTMLElement\|null}` | Default `null`. |
| `payload` | `{Object}` | Toast options. |
| `handle` | `{{id: string, element: HTMLElement}}` | The toast handle (`element` is set after this filter). |

#### `clanbite.toasts.payload`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Filters a toast's options before it is shown.

Use it to adjust wording, duration or position for every toast, or only one `source`. Return the (modified)
options object.

| Parameter | Type | Description |
| --- | --- | --- |
| `payload` | `{Object}` | Normalised options: `id`, `type`, `title`, `message`, `icon`, `progress`, `duration` (ms), `timer`, `pauseOnHover`, `position`, `dismissible`, `actions`, `className`, `source`. |

#### `clanbite.toasts.settings`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Filters the site-wide popup settings for one toast, after the server's values are applied.

Use it to change the defaults for particular toasts (for example a longer time for one `source`). Settings
an extension passes to `show()` itself still win over these.

| Parameter | Type | Description |
| --- | --- | --- |
| `settings` | `{Object}` | `enabled`, `position`, `duration` (ms, 0 = until closed), `max` (toasts per corner), `timer` (countdown bar), `pauseOnHover`. |
| `options` | `{Object}` | The options passed to `clanbite.toasts.show()`. |

#### `clanbite.toasts.shouldShow`

*Filter (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Filters whether a toast is shown. Return `false` to suppress it.

| Parameter | Type | Description |
| --- | --- | --- |
| `show` | `{boolean}` | Default `true`. |
| `payload` | `{Object}` | Normalised toast options (see `clanbite.toasts.payload`). |

#### `clanbite.toasts.shown`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-toasts.js`

Fires after a toast is on screen.

| Parameter | Type | Description |
| --- | --- | --- |
| `handle` | `{{id: string, element: HTMLElement}}` | The toast handle. |
| `payload` | `{Object}` | Toast options. |

#### `clanbite.typing.sent`

*Action (JavaScript, `wp.hooks`)* · `src/assets/js/clanbite-typing.js`

Fires after the server was told this person is typing on a channel.

| Parameter | Type | Description |
| --- | --- | --- |
| `channel` | `{string}` | The realtime channel. |
