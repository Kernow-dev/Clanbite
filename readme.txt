=== Clanbite: Gaming Clan & Esports Team Website ===
Contributors: kernowdev
Tags: community, esports, gaming, teams, clan
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.15.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Promote My Plugin: pmp-J9FU-MN52

Run your gaming clan or esports team on WordPress: player profiles, team pages, matches, events and challenges between clan websites.

== Description ==

Clanbite is for running a gaming clan or esports team from your own WordPress site. Each player gets a profile and each team gets a page with its roster and record. Matches, results and events go on a calendar everyone can see.

It sits alongside Discord rather than replacing it. Chat stays there. Rosters, match history and results live here, where they stay put and anyone can find them.

The plugin is free, including live scoring, referees for disputed results and challenges between sites. Forums, points, ranks, a shop and a support desk are optional add-ons, sold separately at [clanbite.com](https://clanbite.com/shop/).

[Website](https://clanbite.com) | [Developer docs](https://developer.clanbite.com) | [GitHub](https://github.com/Kernow-dev/Clanbite) | [Report a bug](https://github.com/Kernow-dev/Clanbite/issues)

= Player profiles =

* A public profile for every player, plus a player directory
* Avatars and cover images that players can drag and zoom into position
* Circle, square or hexagon avatars
* An online dot or ring on avatars, which each player can hide
* Tagline, bio, location, birthday, website and social links
* Profile settings that players manage from the front of your site

= Teams =

* Run **one team**, **several teams** under one clan, or a **team directory** where members create their own
* Admin, editor, member and banned roles
* Invite players when you create a team or at any time afterwards, and they join when they accept (needs the Notifications extension)
* Team pages with avatar, cover, motto, country, roster and win, loss and draw records
* Create and manage teams from the front of your site

= Matches, events and RSVPs =

* Publish matches with teams, times and scores, then show them as cards or lists
* Month, week, day and list calendar views
* In-person and virtual events with RSVPs
* Events for teams, and for groups when a groups add-on is installed
* Personal player events with invitations and privacy settings (friend features need the Social Kit add-on)

= Match results, live scoring and disputes =

* Both teams confirm a result before it counts (optional), with a time limit, and a referee can settle a dispute
* A tamper-evident history of every report, confirmation and decision
* A live scorer for team admins and referees, and a public match timeline that updates as it happens
* **Report webhook** (off until you turn it on): a game server or Discord bot can send scores and events to your site, signed and checked, and anything that doesn't match a real match or player is ignored
* Team managers can add their own reporting servers, and teams can push their feed to other sites as it changes (both off until you allow them)
* A referee desk lists results waiting for a decision, and teams can add pictures as private evidence
* Team captains talk to the captains of teams they play, on this site or another, to agree who hosts and when, with a block button for spam
* Developers can add support for any game with an adapter

= Team feeds =

* Every team gets a **Feed** tab with its public matches, results and live scores, with a posts-per-page setting and pagination, a Load more button or load on scroll
* An optional feed API (off by default) that other sites can read, so a rival's site or a stats page can follow your team in near real time

= Team challenges between websites =

Two Clanbite sites can send each other challenges and share matches, once both site owners turn this on.

1. A rival visits your team page, clicks **Challenge**, and enters the address of their Clanbite site.
2. Clanbite looks up their team and pulls in its public details.
3. Your team admins get a notification and can accept or decline.
4. Accept, and the match is created on your site **and sent to theirs**, so both communities have it listed.

Matches sent between sites are signed with Ed25519 keys that each site creates for itself, so there are no API keys or shared passwords to swap.

Opponents who don't use Clanbite can still challenge you by filling in their team's details, and each team chooses whether it accepts challenges.

*Connections between sites are off by default: turn on **Connect with other Clanbite sites** under Clanbite → Settings → General. Two-way match listings need that, plus the Teams and Matches extensions, HTTPS and the PHP sodium extension, on both sites.*

= Notifications =

* A notification bell with an unread count, plus a full notifications page
* Accept or decline a team challenge straight from the notification
* On-screen popups: you choose where they appear and how long they stay
* Change the wording of notifications and popups in the settings

= Blocks and templates =

Clanbite comes with more than 50 blocks for players, teams, matches, events and navigation. Build your pages with them, and edit the included templates in the Site Editor on block themes. Classic theme templates are included too.

There's also a **Visibility container** block that shows content to guests, signed-in members or particular roles.

= Choose your features =

Players is always on. Turn on Teams, Matches, Events and Notifications under **Clanbite → Extensions** when you need them.

= Official add-ons =

These are separate plugins, available from [clanbite.com](https://clanbite.com/shop/). They are not part of this download, and Clanbite does not install or update them: their installation and updates are handled by the free Clanbite Add-on Manager, which you can also [get from clanbite.com](https://clanbite.com/add-on-manager/). Some add-ons may need a paid licence.

* **Social Kit:** activity feeds, friends, groups, reactions, @mentions, polls and webhooks for Discord, Slack and other services
* **Forums:** discussions, topic following and moderation tools
* **Points:** your own XP or reputation points with earning rules and limits
* **Ranks:** rank ladders, team ranks and progress rings on avatars
* **Shop:** merchandise, downloads, licence keys and subscriptions
* **Support Desk:** private support tickets and help articles

= For developers =

You can build your own extensions that sit alongside the official ones, hook into documented actions and filters, use the REST API, register your own blocks, profile tabs and notification actions, and style it to match your theme.

* [Developer documentation](https://developer.clanbite.com)
* [Developer guide (README)](https://github.com/Kernow-dev/Clanbite/blob/main/README.md)
* [Hook reference](https://github.com/Kernow-dev/Clanbite/blob/main/HOOKS.md)
* [Design system](https://github.com/Kernow-dev/Clanbite/blob/main/DESIGN-SYSTEM.md)
* [Source code on GitHub](https://github.com/Kernow-dev/Clanbite)

== External services ==

Clanbite connects to the following outside services.

= Gravatar =

Notifications show an avatar for the person involved. If they have no Clanbite avatar, WordPress may supply a Gravatar image URL, which the viewer's browser then loads. Gravatar is run by Automattic: [terms](https://wordpress.com/tos/) and [privacy policy](https://automattic.com/privacy/).

= Other Clanbite websites (off until you turn it on) =

Clanbite only connects to other websites for team challenges and matches after a site administrator turns on **Connect with other Clanbite sites** under Clanbite → Settings → General. It is off by default. While it is off, your site makes none of the requests below and its endpoints for other sites refuse to answer.

When it is on:

* **Looking up a challenger's team:** when a challenger chooses "Look up team", or sends a challenge with their site's address, your server requests that address to confirm it runs Clanbite and to read the team's public details. The form explains this beside the field. WordPress identifies your site in the request, including your site address and WordPress version, and the other site sees your server's IP address.
* **Accepting a challenge from another Clanbite site:** your server sends that site the match and challenge reference numbers, their team's number on their site, your team's name, page address and logo address, the match time and visibility, your site address, and a signature. It copies the match onto their site.
* **Requests from other sites:** they can ask your site whether it runs Clanbite (including the version), for a published team's public details and for your public signing key. They can send a signed match; your server then requests the sender's public signing key from their site to check it.
* **Images:** a challenger's or opponent's logo may be loaded from their site, so a visitor's browser contacts it.
* **Conversations about a challenge:** once a team is challenged by a team on another Clanbite site, or challenges one, your server sends that site signed messages about it: that the challenge exists (with the challenger's name and message, and the team's name, page address and logo address), whether it was accepted or declined, and what the captains write to each other, including proposals for who hosts and when, and any pictures they attach (up to 1 MB each). Messages are sent only to the site of the team in that challenge, and are stored on both sites. Each side can delete its own copy only. A team or site can be blocked, after which nothing from it is stored.

These sites are run by their own owners, under their own terms and privacy policies. Nothing is sent to the author of Clanbite.

= Sites you choose to send team updates to (off until you turn it on) =

Only after a site administrator turns on **Push team feed updates to other sites** under Clanbite → Settings → Matches, and a team manager adds an https address on the team's Feed tab, your site sends that address updates about the team. Nothing is sent otherwise.

* **What is sent:** a signed JSON message with your site address, the team's name and page address, and the same match events a signed-out visitor can read in the team's feed (match titles and addresses, scores and events). It is sent within seconds of each change, and again if a delivery failed.
* **Who receives it:** only the address the team manager entered. The receiver sees your server's IP address. Addresses on private networks are refused, and one that keeps failing is switched off.

These addresses belong to other people, under their own terms and privacy policies. Nothing is sent to the author of Clanbite.

= Steam, run by Valve Corporation (off until you turn it on) =

The optional **Steam** extension is not installed by default. After a site administrator installs it under Clanbite → Extensions **and** ticks **Allow this site to contact Steam** under Clanbite → Steam, members can sign in with Steam, link their Steam account and, if the administrator adds a Steam Web API key, show their Steam profile. Until both are done your site makes no request to Steam.

* **Signing in or linking (steamcommunity.com):** when a visitor chooses "Sign in with Steam" or "Link Steam", their browser is sent to Steam's OpenID sign-in page, where they sign in to Steam themselves (this site never sees their Steam password). Steam sends the browser back with a signed answer, and your server asks `https://steamcommunity.com/openid/login` to confirm it. What is sent to Steam: this site's address and, for the confirmation, Steam's own answer. What comes back: the visitor's public Steam ID. No Steam Web API key is needed for this.
* **Profile and games (api.steampowered.com):** only for members who linked Steam, and only when the administrator has entered a Steam Web API key, your server asks `https://api.steampowered.com` in the background (never while a page loads) for that member's public Steam profile (name and profile address), level, ban record, owned games with hours played, and achievements of their most played games. Members who are on the site are also asked every few minutes what they are playing. Requests carry the member's Steam ID and your key. The API is limited to 100,000 calls a day per key, and Clanbite counts calls and stops before that. Each site owner must use their own key under Valve's [Web API terms](https://steamcommunity.com/dev/apiterms).
* **Game pictures (Steam's image servers):** only if the administrator chooses "Steam's picture" for games that have no page on the site, visitors' browsers load a game's picture from Steam's servers. The default is not to, and a game page on your site always shows its own picture.
* **Profile picture copy (avatars.steamstatic.com):** once, when a new member is created by signing in with Steam, and only if **Copy the Steam picture when a member registers** is on, your server downloads that member's Steam profile picture from Steam's image servers and stores it as their avatar here. It never repeats and never replaces a picture they chose.
* **What is stored here:** the Steam ID, the profile fields received, owned games with hours played and unlocked achievements, only for members who linked Steam. A member chooses who sees each kind of it under Privacy → Steam, and until they choose nothing is shown to anyone else. Unlinking deletes all of it, and WordPress's personal-data export and erase tools include it.

Steam is run by Valve Corporation under its own [terms](https://store.steampowered.com/subscriber_agreement/) and [privacy policy](https://store.steampowered.com/privacy_agreement/). Nothing is sent to the author of Clanbite. Clanbite is not endorsed by or affiliated with Valve; Steam and the Steam logo are trademarks of Valve Corporation.

== Human-readable source code ==

JavaScript and CSS shipped in this plugin (for example `build/**/index.js`, block `view.js` bundles, and `assets/dist/clanbite-admin.js`) are **compiled and minified** for performance. Per the [WordPress plugin guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/#4-code-must-be-mostly-human-readable), the original source is publicly available so it can be reviewed, studied, and forked.

**Public repository (canonical source tree):** https://github.com/Kernow-dev/Clanbite

The WordPress.org plugin download omits the `src/` tree and Node tooling to keep installs small; those files are in the repository above at the same paths as this release’s tag/branch.

**Where to read the non-compiled code**

* **Block editor and front-end blocks** — `src/blocks/` (matches, players, teams, events, notifications, core blocks). Each block’s `index.js`, `edit.js`, `view.js`, and related modules compile into matching paths under `build/` (for example `src/blocks/events/event-calendar/` → `build/events/event-calendar/`).
* **Clanbite admin (React settings shell)** — `src/admin/` → `assets/dist/clanbite-admin.js` (see `webpack.config.cjs` in the repository).
* **Match post editor sidebar** — `src/clanbite-match-editor/src/` → `build/clanbite-match-editor/`.

**Third-party JavaScript** used at build time (for example `@wordpress/scripts` and `@wordpress/*` packages) is declared in `package.json` / `package-lock.json` in that repository. Those packages are open-source; versions are pinned in the lockfile for reproducible builds.

**Rebuild production assets** (from a clone of the repository, with Node.js and npm installed):

1. `npm ci`
2. `npm run build:production` — runs the admin webpack build, then the block build (including block manifests and related steps). Equivalent to the assets in a release ZIP.
3. Optional: `npm run build:admin` or `npm run build:blocks` to rebuild only the admin bundle or only blocks (see `package.json` `"scripts"` for other targets such as `plugin-zip`).

For PHP architecture, hooks, and REST, see the bundled `README.md`.

== Installation ==

**Requirements:** WordPress 6.9 or later and PHP 8.2 or later.

1. In your WordPress dashboard, go to **Plugins → Add New**, search for **Clanbite**, then click **Install Now** and **Activate**. You can also upload the ZIP file.
2. Open **Clanbite** in the admin menu and review the **General** settings.
3. Go to **Clanbite → Extensions** and switch on what you need. Matches also needs Teams.
4. If your player or team pages show "not found", go to **Settings → Permalinks** and click **Save Changes**.
5. Add Clanbite blocks to your pages and navigation. The User Navigation and Notification Bell blocks are a good start.

== Frequently Asked Questions ==

= What is free and what is paid? =
The Clanbite plugin and everything described above is free. The add-ons (Forums, Social Kit, Points, Ranks, Awards, Shop and Support Desk) are separate plugins sold at [clanbite.com](https://clanbite.com/shop/); each shows its own price and licence there. Clanbite works fully without them.

= Do I still need Discord? =
Probably, for chat. Clanbite keeps your rosters, results, match history and calendar on your own site. The Social Kit add-on can send your site's activity to Discord or Slack.

= Is Clanbite only for gaming? =

No. It’s made for gaming clans and esports teams, but sports clubs and other team-based groups can use it too.

= How do challenges between two websites work? =

Both site owners first turn on **Connect with other Clanbite sites** (off by default). Your challenger then enters their Clanbite site address on your team's challenge form. If you accept, the match is created on your site and a copy is sent to theirs. See "Challenge other communities" in the description for the requirements.

= Does my opponent need Clanbite? =

No. They can still send a challenge by entering their team's details. They need Clanbite if they want the accepted match to appear on their own site automatically.

= Does it work with my theme? =

Clanbite supports block themes, including templates you can edit in the Site Editor, and includes templates for classic themes. Its buttons follow your theme's button styles.

= Do I have to use every feature? =

No. Players is required, and you can switch the other bundled extensions on or off under **Clanbite → Extensions**.

= Can I change the wording of notifications? =

Yes. Look for the **Messages** tab within each extension's settings.

= Can I build my own extensions? =

Yes. Start with the [developer documentation](https://developer.clanbite.com) and the [hook reference](https://github.com/Kernow-dev/Clanbite/blob/main/HOOKS.md).

= What do I need to run Clanbite? =

WordPress 6.9 or later and PHP 8.2 or later. Your host or the Site Health screen (Tools → Site Health → Info) can tell you which PHP version your site uses.

= Where is my community's data, and who can see it? =

Clanbite keeps its data on your own WordPress site, and nothing is sent to the author of Clanbite. Matches and events have visibility settings, so you can keep them to the right people. A player's personal events can also be kept to themselves.

Connections with other Clanbite websites, and the optional Steam extension, are off until a site administrator turns them on. Avatars in notifications may come from Gravatar. The External services section above explains each, including what is sent.

= How do I report a security problem? =

Please report it privately, not in the support forum or a public issue. Use [Report a vulnerability](https://github.com/Kernow-dev/Clanbite/security/advisories/new) on GitHub, and see our [security policy](https://github.com/Kernow-dev/Clanbite/blob/main/SECURITY.md).

= Where do I get help? =

For help setting up your site, use the [support forum](https://wordpress.org/support/plugin/clanbite/). To report a bug or suggest a feature, open an issue on [GitHub](https://github.com/Kernow-dev/Clanbite/issues).

== Screenshots ==

1. A team page: cover, badge, country, record, profile tabs and member cards.
2. The player directory, with a card for each player's cover, avatar and tagline.
3. A team's events calendar in list view, with month, week and day views a click away.
4. The Extensions settings screen: switch on only the features your community needs.

== Changelog ==

= 1.15.1 - 2026-12-14 =

**Scaling**
* Built to stay quick with very many players, teams and posts. The list of who is online is now read from a small indexed table instead of scanning every account (about 3 million rows read down to about a thousand on a site of 500,000 players), and it is exact from the moment you update.
* Searching players as you type (team invitations, lists, group and award searches) keeps matching any part of a name on a normal site. On a site with more than 100,000 accounts it matches the start of a login, nickname or email instead, which uses an index; change the limit with the `clanbite_player_search_infix_limit` filter.
* The background job that rebuilds avatar sizes moves forward by ID, so it no longer slows down as it nears the end.
* Privacy erasure of match results visits only the matches a person took part in, not every match on the site.
* Removing the Matches or Events extension deletes their content in batches, and carries on in the background on a very large site instead of timing out.

**New**
* Clanbite now fits your block theme by itself. It reads the theme's real design (its `theme.json`, the style variation you picked and anything changed in the Site Editor) and uses the theme's page and text colours, the colour of its buttons, and the shape and type of its buttons (font, size, weight) for every Clanbite block and add-on: a theme with pill buttons gets pill buttons, a square theme gets square buttons and cards, and a theme that does not say gets WordPress's own button shape. Before, Clanbite looked for colours called "primary" or "accent" and fell back to WordPress's own blue, which many themes do not use. Developers can adjust it with the `clanbite_theme_fit_tokens` filter or turn it off with `clanbite_theme_fit_enabled`; a site's own `:root { --clanbite-accent: … }` still wins.
* A Reports screen: Clanbite → Reports for site managers, and a Reports entry in the menu for a group manager, team captain or forum moderator, listing only what they may handle. Until now reports could be made but only read over the REST API. Resolve or ignore a report, run the extra actions an add-on offers, and write back to the reporter.
* Who handles reports is now a choice: only site managers by default. Under General → Moderation a site owner can let group managers and team captains handle reports from their own group or team. They never handle a report about their own content, or about their group or team itself. A reporter can also keep a report for site moderators only; the group's or team's managers never see it.
* A Reports queue block puts the same queue on a page of your site, for moderators who do not use wp-admin. Notifications link to that page when the site has one.
* Moderators are told when something is reported in their area (needs Clanbite Notifications). An add-on names its own moderators with the new `notify` setting of `clanbite_register_report_target()`, and the filter `clanbite_report_moderators` changes who is told.
* Members can report an event from its page, and the report goes to the shared reports queue. The host of an event is not offered it.

**Improved**
* The notification bell loads the people behind a list of notifications in one query instead of one each, so its regular check costs the same however many notifications there are.
* A task-based guide for developers (`DEVELOPERS.md`) and a small working example add-on, which a test keeps in step with the code.

= 1.15.0 - 2026-12-12 =

**New**
* Rewards for any extension: register an event once with `clanbite_register_reward_event()` and Clanbite Points can pay it and Clanbite Awards can count it, with a repeat of the same event never rewarded twice. Core registers events for teams, matches, challenges, event RSVPs and profiles, so these now earn points as well as counting for awards.
* Invite links for teams, with a time limit (from 30 minutes to never) and a use limit (once for one person, a set number, or no limit). Opening a link never joins anyone: the person sees what they are invited to and presses Join. Clanbite records who invited whom, and add-ons can pay or reward the inviter. Other plugins can make anything joinable by link with `clanbite_register_invite_target()`.
* Reports and moderation in core: report a team or a player, and add-ons register their own content (the forums already do). One queue for moderators, a shared Report button and block, and the actions `clanbite_report_created` and `clanbite_report_handled`.
* One settings screen for players, teams and groups: a list of sections with its own address for each, one Save button per section, and the same look everywhere. Add-ons add their own sections with `clanbite_register_settings_section()`. Checkboxes on these screens are drawn as switches (keep a plain one with `data-clanbite-checkbox`).
* The avatar and cover editor players have (drag the focal point, zoom in) now works for teams, and for groups with Social Kit. Add-ons can use it for their own post-based entities with `clanbite_render_entity_media_editor()`.
* Team pages have a public Players tab (a Teams setting turns it off), and with Social Kit a Media tab for teams and groups.
* Team settings now hold the connected game servers, the captains' Messages and Delete team, as sections of the same settings screen.
* One shared "⋯" menu for posts, cards and rows, with keyboard use and a single place for add-ons to hook into.
* Steam, as an optional extension that does nothing until an administrator turns it on and allows the site to contact Steam: members sign in with or link Steam, show the games they play with hours and achievements on their profile, and choose who sees each part. Nothing is fetched while a page loads.
* The teams archive uses the team list and shows a Create team button only when team creation is allowed.

**Improved**
* Team pages: the motto sits under the team name, a team without a description shows nothing instead of "No description yet", the menu no longer touches the cover image, and page templates use the theme's wide width.
* Team and group forms use the full width, and the team Branding tab is no longer squashed.
* Settings: the section list is grouped, the open section is a card, and every save reports success or the problem on the section itself.
* The invitation page has a proper main heading and a page title of its own.
* Tested with WordPress 7.2.

= 1.14.0 - 2026-12-08 =

**New**
* Games, game modes and maps. A game is edited like any page in the block editor: a title, a logo (the featured image), a summary, the page itself and a Game details panel for how it is scored, its game modes and maps, and whether it has a page of its own (yoursite.com/games/your-game/, editable in the Site Editor, with a list at /games/). Teams and players choose the games they play by searching and adding them right on their page with the new **Team games** and **Player games** blocks, and a match says which game, mode and map it is. Team, Player and Match lists can be narrowed to a game, a **Team filter** block lets visitors filter teams by game and country, and a game's page lists its matches, teams and players. Only the site owner adds games; captains and players can ask for one and the owner approves.
* Sport profiles: a match now follows a chosen sport or game (Matches settings, or per match). The live scorer's buttons and wording, the points in league tables and whether a match may end level come from it, and add-ons can register their own with `clanbite_register_sport()`. The built-in profile is what Clanbite always did, so nothing changes unless you choose another.
* Each team can switch off challenges from visitors who are not signed in (Manage team and the team editor); they are then offered a sign-in link instead of the form. Guest challenges can also be refused with the new `clanbite_team_challenge_guest_allowed` filter (for turning them off, or for a spam check), and the per-visitor limit now counts an IPv6 visitor's whole /64 block, so rotating addresses no longer resets it.
* "Sam is typing…" in challenge conversations, under a comment box in the feed and under the forum reply box, when a realtime service is connected. Only the fact that someone is typing is shared, never what they type, and the name always comes from the server.
* Instant updates, for any provider. Clanbite can now push changes to the browser through any WebSocket or push service that has a small adapter, with no service built in or required. Without one, everything polls exactly as before. With an adapter active, the notification bell, points popups, avatar progress bars, team captain conversations, live match timelines, team feeds, avatars and covers, online dots, other people's reactions and comments, and support ticket replies update the moment something happens. Developers: see Realtime in the README.

**Fixed**
* WordPress 7.2 compatibility: the player settings page showed every settings panel at once, and the event list and event creation form lost their loading, paging and message states. Derived values in these screens are now proper getters, and a check (`npm run check:interactivity`) stops the same mistake coming back.
* Tested with WordPress 7.2.

= 1.13.1 - 2026-12-07 =

**New**
* Conversations between team captains. When a team challenges another, on this site or on another Clanbite site, both teams' captains get a private conversation under the team's new **Messages** tab. They see accepted or declined (with a reason), agree who hosts, when to play and details such as the map, send pictures, and are notified of replies. Between two sites the messages are signed and delivered within seconds, and each site keeps its own copy.
* Block a team to stop it challenging or writing to yours. Administrators can block a whole site. A blocked sender is told nothing.
* A team named in a challenge from another site must confirm it was theirs before replying, so nobody can start a conversation in a team's name.
* A **Match arrangements** block on the match page shows who hosts and any other agreed details, with a link back to the conversation for the two teams' captains.
* The Messages tab shows how many messages are waiting.
* A team that declines a challenge can add one note saying why, from the conversation it is sent to after declining.
* For developers: `Challenge_Threads`, signed messages to other Clanbite sites with `Cross_Site_Match_Sync::sign_body()`, and the hooks listed in HOOKS.md.

**Improved**
* Plugin page: a clearer name and opening, a plain statement of what is free and what is paid, and a shorter path to the features people look for.
* Pictures added as evidence on a disputed result, and pictures in conversations, can now be opened (they were refused by mistake when the page was loaded).

**Fixed**
* A badly formed signature sent to the match sync address caused an error instead of being refused.

= 1.13.0 - 2026-12-06 =

**New**
* Confirmed match results. Off until you switch it on under Clanbite → Settings → Matches. Each team reports the score from the match page without seeing the other’s; matching scores are confirmed, different ones go to a referee.
* A “Match referee” role. Referees see both reports and the evidence, give a written decision, and can find a report false and pause that team’s challenges. A team can appeal once to the site owner.
* A Match result block for the match page, and a tamper-evident history of every report, piece of evidence and decision.
* A live scorer for phones: referees score a match from the match page, and their scoring updates the match and records the result at full time.
* A match timeline block with the live score, which updates on the page as the match is played.
* A webhook that game servers and bots can report matches to. It is off until you turn it on. You add each server under Matches → Reporting servers, every report is checked against the matches, teams and players on your site, and anything that cannot be tied to them is ignored.
* A Feed tab on each team page with its live matches, what is coming up and the latest results.
* A team feed that other sites and apps can follow live. It is off until you allow it under Matches.
* Feeds choose how many entries to show and how more are reached: a “Load more” button, load as you scroll, or numbered pages (Matches settings, or per Team feed block).
* For developers: add support for a game or server with the `clanbite_match_report_adapters` filter; `clanbite_matches_add_event()` and `clanbite_matches_get_events()`; `clanbite_lock_acquire()` and `clanbite_lock_release()`, locks that also work on SQLite. See README.md.

* Conversations between team captains. When one team challenges another, on this site or another Clanbite site, both captains get a private conversation under the team's new **Messages** tab. They see accepted or declined (with a reason), propose and agree who hosts, when to play and other details such as the map, send pictures, and are told of replies by notification. Between two sites the messages are signed and delivered within seconds, and each side keeps its own copy.
* Block a team, or (for administrators) a whole site, to stop challenges and messages from pests and spam.
* Team managers can add their own reporting servers from the team's Feed tab (off until the owner allows it under Matches). A team's server only adds the team's own unofficial scoring to that team's matches.
* Teams can push their feed to other sites: a manager gives an https address and your site sends it signed updates within seconds. Off until the owner turns it on under Matches.
* A Referee desk block and dashboard widget listing the results waiting for a decision.
* Teams can add pictures (PNG, JPEG or WebP) as evidence on a disputed result. They are private to the two teams, referees and the site owner.

**Improved**
* Deleting the plugin can now remove all of its data: tick **Delete all Clanbite data when the plugin is deleted** under Clanbite → Settings → General. It is off by default, so nothing is lost unless you choose it.
* Classic themes: Clanbite pages now have a single main area, and the create-team and create-event pages each have one main heading.
* Results settled in the match editor, by confirmation or by a referee now also appear in the timeline and on team feeds.
* Faster live pages: a team’s feed now takes about a dozen database queries instead of hundreds, and a long match timeline about a dozen instead of one for every entry.
* Accessibility: a screen reader now announces only the live score when it changes, not the whole timeline; the live scorer says aloud what a second tap on Full time will do; event links in the calendar are easier to read.
* Adding a reporting server now shows a ready-to-run example that sends a first report.

**Fixed**
* Sending a team challenge works again. The routes behind the challenge button were not being registered.
* Signed-out visitors now see the Matches tab on team pages.
* The reporting webhook now also works for sites behind a proxy that ends the secure connection.
* On sites using SQLite, including the WordPress.org Live Preview, finished matches are now recorded for ranks and awards.

= 1.12.1 - 2026-12-04 =
* Match editor: saving now sends only what you changed, so it no longer undoes updates made to the match while it was open, and a linked away team can’t keep an outside opponent’s old details.
* Match editor: choose the start from a calendar in your site’s time zone, instead of typing it in GMT.
* Match editor: pick teams by name instead of typing ID numbers, name an opponent who isn’t on your site, and see scores of 0.
* Fixed: the Match details panel in the match editor now shows the teams, time, status, scores and venue already saved.
* For add-ons: their entries in the Community number and list blocks can now be listed in their own block inserter group.

= 1.12.0 - 2026-12-03 =
* Fixed: block previews in the editor show their sample content again.
* Fixed: a finished match is recorded once, only after both scores are saved, and is tried again if recording fails part way.
* Fixed: American Samoa and the Australia and United Kingdom numeric country codes show the right flags.
* Accessibility: the notifications page no longer has a second main heading under the player’s name.
* For developers: every action in the browser now fires a documented `wp.hooks` action (see HOOKS.md).
* Saving your player settings now updates your avatar, cover and profile details on the page straight away. Add-ons can listen to the new `clanbite.playerSettings.saved` browser action.
* New: the Awards add-on can now show awards and quests on player and team profiles, and team pages can be made public by add-ons.
* Security: a match challenge sent to another Clanbite site now refuses addresses on private networks.
* Accessibility: profile pages keep their header inside the main area, have a single main heading, and no longer skip heading levels. The player name block can be a heading, paragraph or other tag.
* Fixed: country flags are stored once however the country code is written, and the default avatars and covers are lighter.
* Faster: the plugin does less work when WordPress starts, and the player directory loads fewer database rows.

= 1.11.0 - 2026-12-02 =
* New: original artwork for the default player and team avatars and cover images.
* Fixed: the notifications page now uses your theme’s content width.
* Fixed: on block themes, a match page now uses your theme’s header and footer, and you can edit it in the Site Editor. The Match card block shows the match on the page, or each one in a Query Loop.
* Fixed: a theme’s own player or team profile header file is now used.
* Fixed: on classic themes the players directory could show the wrong template.
* Fixed: some light boxes and hard-to-read messages on dark themes.
* For theme designers: corner sizes can now be changed with --clanbite-radius-small, -medium and -large. Nothing looks different until you set them.
* Faster: cover images now come in several sizes, so phones no longer download the full picture. Player cards use small copies.
* Faster: far fewer background checks while a page sits idle.
* Blocks now show a preview in the block inserter, and searching finds them by more words.
* Accessibility: the notification bell icon is hidden from screen readers, and its animation stops if you ask for less motion.
* Fixed: team member counts could include deleted accounts.
* Fixed: avatars looked soft. Clanbite’s avatar sizes were never created, so every avatar was served as a 150 pixel thumbnail. Avatars now come in several sizes, so high resolution screens load a sharp one; the cropped avatar is 1,024 pixels, cut from your original where possible and compressed much less. Existing avatars are rebuilt in the background after updating.
* New: a Teams tab on player profiles. Turn it off in the Teams settings, and each player can choose who sees their Teams and Events tabs under Privacy.
* New for developers: profile tabs that visitors can open, with their own editable page template and a per-player “who can see it” choice.
* New: player avatars can show who’s online, with a green dot, or a soft green glow, inside the avatar or around the outside of it. Choose the style, or turn it off, under the Players settings.
* Each player’s “Who can see when you are online” setting decides who sees it, and “Only me” hides it. Feed and forum avatars show it too.
* Players with the site open now stay online while their notifications are checked.
* Changed: player pages are titled with the player’s name, your word for a player and your site’s name, for example “BettyBlue, Player on My Clan”, including when an SEO plugin such as Yoast is active.
* Changed: the choices for who sees your birthday, your age and your online status are now on a Privacy tab in player settings, which sites have with or without Social Kit.

= 1.10.0 - 2026-11-30 =
* Clearer, plainer wording in settings, help text, block descriptions and messages.
* New: lists, results, countdowns, galleries and other section blocks, including those in Clanbite add-ons, have an optional Title setting. The title is shown only when the block has something to show.
* Fixed: the Match card and Player social links blocks no longer show visitors their editor placeholder.
* Fixed (performance): a very large picture the server could not resize was sent to every visitor at full size. The original is now kept untouched and pages show a copy no more than 2,560 pixels, plus WordPress’s smaller sizes; when the server cannot make that copy, the uploader’s browser does. A picture nobody can resize is turned down with a message, and the picture it would have replaced stays. Pictures already uploaded this way need uploading again.
* Smaller default player and team pictures.
* New: call players, teams and groups whatever your community does, for example “Warriors” and “Clans”. Set the names under the Players, Teams and Groups settings; they replace the standard English words in what members see across all Clanbite plugins. Admin screens and web addresses keep their own settings, and nothing changes until you enter a name.
* New blocks: player, team and group lists with several layouts, search, sorting and paging; community numbers; Member since; profile completion; match countdown, match results and league table; event countdown; and a team join button. Blocks for matches, teams, groups and events need those features switched on.
* New: the Birthday block can show the birth date or the age, follows your site's date format, and takes text before and after it.
* New: the City, Country, Display name, Handle, Tagline and Website blocks also take text before and after.
* New: players choose who can see their birthday, and whether the year is shown.
* Security: a birthday the viewer is not allowed to see is no longer included in the WordPress users REST API.
* New: a Teams setting lets players join open teams themselves. It is off until you turn it on.
* New for developers: add your own lists with `clanbite_register_list_source()` and your own numbers with `clanbite_register_stat()`.

= 1.9.2 - 2026-11-27 =
* Plugin page: marked as tested with WordPress 7.2 (checked on release candidate 2), added screenshots and release dates, and moved the add-on upgrade warning to where the Updates screen shows it. No changes to how Clanbite works.

= 1.9.1 - 2026-11-27 =
* Ready for WordPress 7.2: matches are left out of its new random-post addresses (/random/), which could otherwise reveal a restricted match.
* Fixed: the plugin directory did not offer the Live Preview because its setup file was too large.
* Fixed: a site that had chosen "random" for its player, team or group addresses is moved back to the default word, because WordPress 7.2 uses /random/ itself. Old links are redirected.
* Also includes everything listed under 1.9.0.

= 1.9.0 - 2026-11-26 =
* New: the player directory shows player cards with covers, avatars and taglines instead of a list of names.
* New: choose the words used in player, team and (with Social Kit 1.7.0) group addresses, for example /members/ or /clans/. Old addresses are sent to the new ones.
* Changed: "Enable profiles" now only hides the public player directory and profile pages. Account settings, avatars, blocks, notifications and events keep working; before, turning it off disabled most of the Players extension.
* New: settings screens say why a value was not saved.
* New: add-ons can have a player settings button reload the page after it succeeds (`data-clanbite-action-reload`).
* Fixed (performance): after an add-on was updated, its updater ran again on every page load. On a test site a plain page went from 88 database queries to 35.
* Fixed: the Groups settings tab only appears when groups are switched on.
* Fixed: long values in a settings table no longer break out of their card.
* Fixed: pages served by a plugin template on block themes, such as the group directory, now have a page title and the mobile viewport tag.
* Fixed: the team manage and team matches pages answered "404 Not Found" although they showed.
* Fixed: the team matches page showed empty placeholders instead of the team's header.
* Fixed: player and team names on cover images were hard to read on light themes.
* Fixed: the Accept and Decline buttons on the player notifications page did nothing (they only worked in the notification bell).
* Fixed: on the player notifications page, button text sat low and stray spacing appeared in the list.
* Fixed: long event names made calendar columns uneven and could push a day out of view.
* Fixed: upcoming and cancelled matches no longer show a "0 – 0" score, and match lists put the details on their own line.
* New: a Live Preview for the plugin directory, with a small demo community.
* Fixed: signing in from the account settings address now returns you there.
* Improved accessibility: page titles for account settings, team matches and create team, and labels for the team record and member role fields.

[Changelog for 1.8.1 and earlier](https://plugins.svn.wordpress.org/clanbite/trunk/changelog.txt)

== Upgrade Notice ==

= 1.15.1 =
Adds the Reports screen for moderators, a notice to moderators when something is reported, and reporting for events.

= 1.15.0 =
Adds invite links, reports, one settings screen for players, teams and groups, and the avatar and cover editor for teams. Update Clanbite Social Kit and Clanbite Forums to their matching releases.

= 1.14.0 =
Games, modes and maps on matches (all optional), sport profiles, and instant updates through any realtime service. Fixes the player settings page, which showed every panel on WordPress 7.2. Back up first.

= 1.13.1 =
Conversations between team captains about a challenge, with blocking, and a fix for a crash on a badly signed message. Back up first.

= 1.13.0 =
New, all optional: confirmed match results with referees, a live scorer and timeline, and a webhook for game servers. Back up first.

= 1.12.1 =
Fixes the match editor, which loaded blank, and adds team and date pickers. Add-ons can group all their blocks in the inserter.

= 1.12.0 =
Needed by the new Awards add-on. Also tightens security for match challenges between sites and improves accessibility of profile pages.

= 1.11.0 =
Avatars can now show who’s online. Use Clanbite add-ons and have 1.6.10 or earlier? First install the free Add-on Manager from clanbite.com, or add-ons stop updating.

= 1.10.0 =
New blocks and birthday privacy. Use Clanbite add-ons and have 1.6.10 or earlier? First install the free Add-on Manager from clanbite.com, or add-ons stop updating. Two-way challenges will be off until enabled in General settings.

= 1.9.2 =
Use Clanbite add-ons and have 1.6.10 or earlier? First install the free Add-on Manager from clanbite.com, or add-ons stop updating. Two-way challenges will be off until enabled in General settings.

= 1.7.1 =
Using add-ons? Install the free Add-on Manager from clanbite.com first. Now runs on PHP 8.2+. From 1.6.10 or earlier, two-way challenges are off until enabled in General settings.

= 1.7.0 =
Using Clanbite add-ons? Install the free Add-on Manager from clanbite.com first. Two-way challenges are now off until you turn them on in General settings.

= 1.1.0 =
WordPress 7.0 compatible. Includes improved requirements checking and minor bug fixes. Safe to upgrade.

= 1.0.0 =
First public release on WordPress.org. If you tested pre-release builds, visit Permalinks and save once after upgrading.
