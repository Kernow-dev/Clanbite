# Building on Clanbite

This is the short route into Clanbite for a third-party developer: what you want to do, the one function that does it, and the test that proves it works. Every row is a registry: **you describe your thing, Clanbite supplies the screens, rules and hooks around it.** Do not build a second copy of anything in the table.

Start from the working example in [`docs/example-addon/`](docs/example-addon/clanbite-example-addon.php). It is a single small plugin that registers an extension, something members can report, a reward event and customisable wording, and it is run by [`tests/php/example-addon.php`](tests/php/example-addon.php), so it cannot drift from the code.

## What do you want to do?

| I want to… | Use | Read / test |
|---|---|---|
| Add a switchable feature to Clanbite → Extensions | A class extending `Kernowdev\Clanbite\Extensions\Skeleton`, added on `clanbite_registered_extensions` | `docs/example-addon`, `tests/php/example-addon.php` |
| Let members report my content | `clanbite_register_report_target()` on `clanbite_register_report_targets` | `tests/php/reports.php` |
| Pay Points or count towards Awards when something happens | `clanbite_register_reward_event()` on `clanbite_register_reward_events` | `tests/php/rewards.php` |
| Show or pick a match squad, or add positions to a sport | `Match_Squad::view()` / `save()`; `positions` and `squad` on `clanbite_register_sport()` | `tests/php/match-squads.php` |
| Limit a league table, results or match list to one competition or season | `Competitions::resolve()` + the `competitionId` block attribute (a taxonomy: competition, then its season terms) | `tests/php/competitions.php` |
| Add a sport, or change how one is scored and tabled | `clanbite_register_sport()` on `clanbite_register_sports` (replaces a built-in sport of the same slug) | `tests/php/sports.php`, `sport-standings.php`, `match-sets.php` |
| Show a number (members, matches, posts) anywhere | `clanbite_register_stat()` on `clanbite_register_stats` | `tests/php/stats.php` (reads and draws every registered number) |
| Show a list of players, teams or groups | `clanbite_register_list_source()` on `clanbite_register_list_sources` | `tests/php/lists-and-birthdays.php` |
| Add a settings page for players, teams or groups | `clanbite_register_settings_section()` on `clanbite_register_settings_sections` | `tests/php/settings-screens.php` |
| Add something people can join with a link | `clanbite_register_invite_target()` | `tests/php/invites.php` |
| Add a "⋯" menu to a card or row | `clanbite_render_action_menu()` | `tests/php/action-menu.php` |
| Let the site owner reword my notifications | `clanbite_register_message()` and `clanbite_get_message()` | `tests/php/example-addon.php` |
| Add a tab to a player, team or group profile | `clanbite_register_profile_subpage()` and its wrappers | `inc/profile-subpages.php` (documented in its docblocks) |
| Change an avatar, a name, a date or a number everywhere | The one filter for it (`clanbite_avatar_html`, `clanbite_player_name`, `clanbite_time_text`, `clanbite_number_text`) | `tests/php/player-name.php` |
| React in the browser | `wp.hooks.addAction( 'clanbite.<area>.<event>', … )` | [`HOOKS.md`](HOOKS.md) lists every one |

The full list of components, with their rules, is the table in [`AGENTS.md`](AGENTS.md); every hook, with its arguments and source file, is generated into [`HOOKS.md`](HOOKS.md).

## Rules that keep your add-on working

- **Gate on global function names**, never on a class or a namespaced function: `if ( function_exists( 'clanbite_register_report_target' ) )`. A namespaced function is invisible to `function_exists()`. Declare `Requires Clanbite: ^x.y.z` in your plugin header (the add-on guard switches off a plugin that cannot run on the installed Clanbite).
- **Everything is additive within a major version.** Documented functions, hooks and their arguments, `clanbite/v1` routes, block names and option keys are not removed or changed in meaning; deprecations come a minor early with a replacement named.
- **Every browser write fires an action** (`clanbite.<area>.<event>`, past tense, only on success), and offers a filter where someone could reasonably change what is sent. `php tests/php/browser-hooks.php` checks your own `src/` too.
- **Use the shared components** instead of your own: avatars (`clanbite_render_avatar()`), names (`clanbite_get_player_name()`), dates (`clanbite_format_time()`), empty states, confirmation boxes, popups, skeleton loaders. One filter then changes them for every plugin.
- **Wording belongs in the message registry**, not in code, so the site owner can change it.
- **Wrap and test.** Write a `tests/php/<name>.php` that creates what it needs and removes it again (see `tests/php/harness.php`); the repository runs every file in that folder in CI.

## Check your work

```
composer lint:php            # WordPress coding standards, security and PHP 8.2 compatibility
composer docs:hooks:check    # HOOKS.md matches the docblocks above your hooks
php tests/php/<your-test>.php
```
