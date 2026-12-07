=== Clanbite: Gaming Clan & Esports Team Website ===
Contributors: kernowdev
Tags: community, esports, gaming, teams, clan
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.13.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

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

Connections with other Clanbite websites are off until a site administrator turns them on. Avatars in notifications may come from Gravatar. The External services section above explains both, including what is sent.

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

= 1.8.1 - 2026-11-26 =
* Changed: a new Clanbite logo, with a simpler admin menu icon that stays clear at small sizes.
* Changed: the settings screen header shows the new logo, which includes the name, in place of the separate title.
* Fixed: when several requests arrived together after an update, each could check the add-ons at once, so an add-on being turned back on could run its activation steps more than once.

= 1.8.0 - 2026-11-25 =
* New: Clanbite can run the Clanbite Support Desk add-on (a private support desk with tickets, support staff and purchase-based support).

= 1.7.1 - 2026-11-25 =
* Important, if you use Clanbite add-ons and are updating from 1.6.10 or earlier: install the free Clanbite Add-on Manager (1.0.1 or later on PHP 8.2 or 8.3) from https://clanbite.com/add-on-manager/ **before** updating, or your add-ons will stop receiving updates until you do.
* Changed: Clanbite now works on PHP 8.2 or later (1.7.0 needed PHP 8.4), so sites on PHP 8.2 and 8.3 can get the security fixes in 1.7.0. Some add-on releases still need PHP 8.4.
* Changed: added answers about requirements, privacy and reporting security problems to the FAQ, and filled in the changelog.

= 1.7.0 - 2026-11-25 =
* Important, if you use Clanbite add-ons: install the free Clanbite Add-on Manager from https://clanbite.com/add-on-manager/ **before** updating, or your add-ons will stop receiving updates until you do. Your licence activation is kept.
* Changed: installing, licensing and updating add-ons has been removed from Clanbite, as WordPress.org does not allow a directory plugin to install or update plugins from another server. The Licence tab now comes from the Add-on Manager, and Clanbite no longer contacts the add-on server.
* For developers: the licence and updater code has moved to the Add-on Manager. Its `clanbite_*` functions, hooks and `clanbite/v1/admin/license` routes are only available while the manager is active, and the `Kernowdev\Clanbite\Updates` classes no longer exist. The add-on compatibility classes are now in `Kernowdev\Clanbite\Compat`.
* Changed: connections with other Clanbite sites (two-way team challenges and match listings) are now off until a site administrator turns on "Connect with other Clanbite sites" under Clanbite → Settings → General. If you used them, turn it on after updating.
* Changed: the challenge form only looks up another site when the challenger chooses "Look up team" or sends the challenge, and explains what that does.
* Security: events, including players' "Only me" events, could be read through the WordPress REST API (`/wp/v2/clanbite_event`) without signing in. That route is now limited to users who can edit other people's content.
* Security: match visibility now also applies to WordPress REST and search, match pages, archives, feeds, link previews and sitemaps. Restricted matches could be read through these.
* Security: events in request-to-join and invite-only groups are only for the group, even if marked Public, including their RSVPs and attendee lists; banned players cannot see a group's events (needs the matching Clanbite Social Kit update).
* Security: event list totals and searches no longer count events the viewer cannot see.
* Fixed: turning scheduled events off for a team or group did not stay off.
* Fixed: the tabs on the front-end team management screen did not work, because their script was missing from the plugin package.
* New: team admins can invite players at any time from the Roster tab of the team management screen: search by name or username, send an invitation, and see who has not replied yet. Needs the Notifications extension.
* Changed: an invitation can no longer be accepted once its sender may no longer invite or the team has turned invitations off. On one-team sites it waits until the player has left their other team.
* Fixed: after declining an invitation, a player could not be invited again by the same person.
* Fixed: a player who turned team invites off could still be found and invited.
* Fixed: a team that turned challenges off kept accepting them.
* Security: team admins and editors can no longer change a team's author, status, address, password, parent or publish date, through the REST API, wp-admin or any other route. Please update.
* Security: stored team roster roles can no longer be edited through WordPress' custom field permissions.
* Security: the team manage screen can only change or remove people already on the roster; new members join by accepting an invitation. Teams site admins can still add people, and developers can use the `clanbite_team_manage_can_add_member_directly` filter.
* Security: turning off front-end editing for a team now also applies to team owners whose WordPress role (such as Author) previously kept access through the REST API and wp-admin.
* Changed: Clanbite now requires PHP 8.4 or later.
* Fixed: the Player settings block in the block inserter had no icon like the other blocks.
* New: shared skeleton loaders. `clanbite_render_skeleton()` (and `clanbite.skeletons.render()` in the browser) draws loading placeholders for avatars, lines, text, blocks, list items and cards with one look, themed through `--clanbite-skeleton-*` CSS properties and extended with `clanbite_register_skeleton()`. The avatar skeleton matches the real avatar's size and shape. A `clanbite-skeleton-surface` class gives images the same shimmer while they load. The event calendar's month, week, day and list loading placeholders now use them too, so the whole plugin family shares one loading look.
* Fixed: the “Developers” button in the Clanbite admin header opened the main website instead of the developer documentation (developer.clanbite.com).
* Changed: the whole notification in the bell dropdown and on the notifications page is now clickable, not just its title. Keyboard focus, middle-click and “mark as read” work as before.
* Changed: built with the latest WordPress build tools.

= 1.6.10 - 2026-11-21 =
* Changed: every script and stylesheet the plugin serves is now built with `@wordpress/scripts` and minified for production (smaller downloads, same behaviour); no setting or API changes.

= 1.6.9 - 2026-11-20 =
* Fixed: a notification bell on a page left open for a long time (or after the nonce expired) kept failing with 403 errors until the page was reloaded. It now asks WordPress for a fresh nonce and carries on, and stops asking when the visitor is signed out.

= 1.6.8 - 2026-11-19 =
* Fixed: the 1.6.7 package could not load (a development file its autoloader listed was missing), which caused a critical error on update. This release is built with production dependencies only. No other changes.

= 1.6.7 - 2026-11-19 =
* Changed: every stored name that still used the old `cp_` prefix (extension slugs, the group post type, meta keys, options and the add-ons' tables) now uses `clanbite_`. A one-time upgrade moves existing data across; nothing needs doing by hand. Add-ons that read the old names must update. The player Events page now picks an event with `?clanbite_event_view=`, and the event-post visibility filter is `clanbite_event_post_viewer_can_see`.
* Improved: blocks now look like the front end in the block editor (server-rendered previews with sample content where a site has none).
* Maintenance: the developer-docs workflow is pinned to a reviewed commit, passes only the secrets it needs, and a manual republish now requires a published release tag.

= 1.6.6 - 2026-11-18 =
* New: the official Clanbite Shop add-on is recognised as a first-party extension (`clanbite_shop`).

= 1.6.5 - 2026-11-17 =
* Fix: block stylesheets (of Clanbite and every add-on) are now versioned by their build time, so a browser or CDN that cached the old CSS loads the new one after an update.

= 1.6.4 =
* New: players can create their own events and invite friends. Each event has a privacy setting: Anyone, Friends or Only me. Invited friends get a notification and can RSVP; the player's Events tab shows their own calendar (events they created or were invited to) and, to visitors, only the events their privacy setting allows.
* Settings: a new **Events** tab holds everything for events: the on/off switch (was under General), "Let players create their own events", and the Events tab toggles for player, team and group profiles (were on the Players, Teams and Groups tabs). Your existing values are carried over.
* Settings: "Enable team ranks" and the rank status-update switch now live only under Ranks (the duplicate switch on the Players tab is gone).
* Fix: open popups (reaction tooltips and pickers, post and share menus) move into the browser's top layer so no post, card or avatar can cover or clip them.

= 1.6.3 - 2026-11-17 =
* Players can choose which part of their avatar and cover image is shown: in Player settings → Profile, "Set avatar" and "Set cover image" open a popup where you choose an image, drag the focal point, zoom, reset the position or remove the image to go back to the default. The avatar is cut to the chosen square (the original is kept so you can reposition it later). Developers can add their own controls to the popup (see the README).
* Components registry: avatars, popups, clipboard, relative time and the extensions' own pieces (reactions, @mentions) are registered once and used by every extension, so third parties change them in one place. See the README (clanbite_register_component(), clanbite_render_component(), window.clanbite.components).
* Avatars carry where they are shown (a class such as is-forum or is-social-feed) and who is looking, for per-surface styling and filters (clanbite_avatar_args).
* Popups share one lifecycle: clanbite.popup.toggled and clanbite.popup.shouldOpen now cover the user menu, notification bell, challenge dialog and the feed and forum menus and pickers.
* Relative time ("5 minutes ago") is built in one place with a filter (clanbite_human_time_ago).
* Social links on player profiles show the correct icons again (Steam, Facebook, X, Instagram, Discord, TikTok, Bluesky, Reddit, Mastodon).
* Fix: the avatar saved from the position popup is shown correctly instead of an older cached picture.
* Fix: the XP ring around a hexagon avatar starts at the top (12 o'clock) instead of at the left of the top corner, and no longer animates on page load.
* Fix: avatars no longer cover popups that open above them (reaction tooltips over the friends card).
* Fix: the player notifications page layout (the "Mark all as read" button and each notification) is no longer broken by stray paragraphs.

= 1.6.2 - 2026-11-16 =
* Notifications now show the same avatar as the rest of the site (shape, XP ring and rank badge), in the bell and on the notifications page.

= 1.6.1 - 2026-11-16 =
* Fixes: the "After signing in, send members to" setting now works with the normal login form (it was ignored because the form always sends the dashboard address). Settings that move members after sign-in leave a destination chosen by another plugin alone, and updating Clanbite no longer reruns the one-time post-type migration.

= 1.6.0 - 2026-11-15 =
* Install add-ons from the Licence tab: it lists every add-on your licence includes (and the free ones, even without a licence) with Install and Activate buttons, so there is nothing to download by hand. Packages are checked and signed like updates.
* New setting under Clanbite → General → Login: send members to the dashboard, the home page or a custom page after they sign in.
* A tidier Licence tab, and updates that no longer show a "not tested with your version of WordPress" warning when the add-on is tested with your WordPress release line.
* Free add-ons can be updated without a licence.
* Add-on updates: Clanbite add-ons that carry a licence can now be updated from Plugins → Updates. Enter your licence key under Clanbite → Settings → Licence, or use the Activate link under the add-on on the Plugins screen. Updates are checked against your licence, verified before they install, and only offered when they work with your version of Clanbite.
* Add-on safety guard: if an add-on declares that it cannot run on the installed Clanbite, Clanbite switches it off with a notice instead of letting it break the site, and switches it back on once it is compatible.

= 1.5.0 - 2026-11-13 =
* New shared popups ("toasts") for every Clanbite extension: one position, length and look. Settings under Notifications → Popups: on/off, position (six corners), how long they stay (a preset or your own number of seconds), pause when hovered, and a countdown bar that fills as a popup nears expiry. Developers use `clanbite.toasts.show()`; everything is filterable (`clanbite.toasts.*` in the browser, `clanbite_toast_*` in PHP).
* The notification bell and the player settings screen now use the shared popups.
* New Messages sub-tab on each extension's settings tab (Teams → Messages, Ranks → Messages, …): customise the wording of notifications, popups and automatic posts. Teams, Events and the player settings popups are included; extensions register their own with `clanbite_register_message()` (see README).
* Admin: dropdown labels are sentence case like the rest of the screen, and the settings code documentation was completed.

= 1.4.0 - 2026-11-13 =
* Redesigned Clanbite → Settings to match the WordPress admin: full-width header with tabs, white cards, native buttons, toggles and modals, a responsive layout, and a save confirmation that stays in view.
* New sub-navigation for every settings tab, for extensions to add their own views: `clanbite_register_admin_sub_tab()` and the `clanbite_admin_rest_sub_tabs` filter (see README).
* The Clanbite menu icon now follows the admin colour scheme (hover, active and custom schemes).
* Player avatars carry `data-clanbite-avatar-type` and `data-clanbite-avatar-id`, so the Ranks extension can update the ring and badge without a page refresh.

= 1.3.0 - 2026-11-12 =
* Tested up to WordPress 7.1.
* New shared avatar system: shaped frame (circle, square, hexagon), XP progress ring and level badge, filterable with `clanbite_avatar_data`.
* New shared form layout (`clanbite-forms`) for team and group management; fixes for the team cover and profile header on dark themes.
* Shared button variant `clanbite-button--plain`.

= 1.2.0 - 2026-07-17 =
* New: each Clanbite block has its own icon in the block editor.
* Changed: reworked block styles around shared styles for common parts such as buttons, avatars and covers, with a documented design system.

= 1.1.0 - 2026-05-22 =
* WordPress 7.0 compatibility verified.
* Added PHP 8.2+ and WordPress 6.7+ requirements validation.
* Fixed block category duplication prevention.
* Improved extension version comparison safety.
* Enhanced code documentation and error handling.

= 1.0.0 =
* Initial WordPress.org release.
* Unified maintenance step and database schema versioning for new installs.

== Upgrade Notice ==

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
