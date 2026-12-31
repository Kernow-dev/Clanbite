=== Clanbite: Teams, Matches & Leagues for Clubs, Esports and Communities ===
Contributors: kernowdev
Tags: teams, sports, events, esports, community
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.16.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run a club, team or league on WordPress: player profiles, team pages, matches, scores, league tables and events. For sports, esports and any group.

== Description ==

Clanbite is for running a club, a team or a league from your own WordPress site. Each member gets a profile and each team gets a page with its roster and record. Matches, results and events go on a calendar everyone can see, and a league table works itself out.

It is built for **sports clubs, school and university societies, esports teams, gaming clans and youth leagues**, and any group with teams, fixtures and meetings. You do not need to be a gamer: choose rugby, football, netball, volleyball and more as your sport, or keep the default for video games.

It sits alongside the chat tool you already use, such as WhatsApp or Discord, rather than replacing it. Chat stays there. Rosters, fixtures, results and match history live here, where they stay put and anyone can find them.

The plugin is free, including live scoring, referees for disputed results and challenges between sites. Forums, points, ranks, a shop and a support desk are optional add-ons, sold separately at [clanbite.com](https://clanbite.com/shop/).

[Website](https://clanbite.com) | [Developer docs](https://developer.clanbite.com) | [GitHub](https://github.com/Kernow-dev/Clanbite) | [Report a bug](https://github.com/Kernow-dev/Clanbite/issues)

= Get going in minutes =

Switch on Teams, Matches and Events under **Clanbite → Extensions**, choose **Single team**, **Multiple teams** or **Team directories** under Settings → Teams, then add a team, a match and a meeting. A checklist on your Dashboard walks you through it.

= Sports, leagues and seasons =

* Pick your sport under **Clanbite → Settings → Matches**: football (soccer, futsal, American, Canadian, Australian rules, Gaelic), rugby, basketball, hockey, handball, netball, baseball, volleyball, tennis, padel and more than a dozen others. **Esports and games stay the default.**
* Each sport has its own scoring buttons, wording, league points and bonus points, with overtime, shootouts and a match clock where the sport needs them
* Leagues, cups and **seasons**, with a table that follows the current season
* **Squads** with shirt numbers and positions, private until the captain publishes them

= Player profiles =

* A public profile for every player, plus a player directory
* Avatars and covers that players can drag and zoom into position, in circle, square or hexagon shapes, with an online dot each player can hide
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

* Both teams confirm a result before it counts (optional), with a time limit, and a referee can settle a dispute, with a tamper-evident history of every step
* A live scorer for team admins and referees, and a public match timeline that updates as it happens
* **Report webhook** (off until you turn it on): a game server or Discord bot can send signed scores and events, and anything that doesn't match a real match or player is ignored
* Team managers can add their own reporting servers, and teams can push their feed to other sites (both off until you allow them)
* A referee desk lists results waiting for a decision, and teams can add pictures as private evidence
* Captains of opposing teams can message each other about a match, with a block button for spam

= Team feeds =

* Every team gets a **Feed** tab with its public matches, results and live scores, with a posts-per-page setting and pagination, a Load more button or load on scroll
* An optional feed API (off by default) that other sites can read, so a rival's site or a stats page can follow your team in near real time

= Team challenges between websites =

Two Clanbite sites can send each other challenges and share matches, once both site owners turn this on. A rival clicks **Challenge** on your team page and enters the address of their Clanbite site; your team admins get a notification and can accept or decline; if they accept, the match is created on your site **and sent to theirs**. Matches are signed with Ed25519 keys that each site creates for itself, so there are no API keys or shared passwords to swap.

Opponents who don't use Clanbite can still challenge you by filling in their team's details, and each team chooses whether it accepts challenges.

*Off by default: turn on **Connect with other Clanbite sites** under Clanbite → Settings → General. Two-way match listings need the Teams and Matches extensions, HTTPS and the PHP sodium extension on both sites.*

= Notifications =

* A notification bell with an unread count, plus a full notifications page
* Accept or decline a team challenge straight from the notification
* On-screen popups: you choose where they appear and how long they stay
* Change the wording of notifications and popups in the settings

= Blocks and templates =

More than 50 blocks for players, teams, matches, events and navigation, with templates you can edit in the Site Editor (classic theme templates are included too), and a **Visibility container** block that shows content to guests, signed-in members or particular roles.

= Official add-ons =

Separate plugins from [clanbite.com](https://clanbite.com/shop/), not part of this download. Clanbite does not install or update them: the free Clanbite Add-on Manager, which you can [get from clanbite.com](https://clanbite.com/add-on-manager/), does that. Some need a paid licence.

* **Social Kit:** activity feeds, friends, groups, reactions, @mentions, polls and webhooks for Discord, Slack and more
* **Forums:** discussions, topic following and moderation
* **Points** and **Ranks:** XP, rank ladders and progress rings on avatars
* **Shop:** merchandise, downloads, licence keys and subscriptions
* **Support Desk:** private tickets and help articles

= For developers =

Build your own extensions, hook into documented actions and filters, use the REST API, and register blocks, profile tabs and notification actions.

* [Developer documentation](https://developer.clanbite.com)
* [Hook reference](https://github.com/Kernow-dev/Clanbite/blob/main/HOOKS.md)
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

No. It started with gaming clans and esports teams, and they are still well covered, but it works just as well for sports clubs, school and university societies, youth leagues and any group with teams, fixtures and meetings. Choose your sport under Clanbite → Settings → Matches, from football and rugby to netball, volleyball and padel.

= Can I run a league with a table and seasons? =

Yes. Give a league or cup its seasons under Matches → Competitions, and the league table counts the results by itself, with the sport's own points and bonus points. A table can follow the current season so you do not have to edit it each year.

= I only have one team. Can I use it? =

Yes. Set Teams to **Single team** under Clanbite → Settings → Teams. Matches, events and the team feed work the same way.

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

= 1.16.0 - 2026-12-31 =

**Sports**
* Clanbite now includes the major sports out of the box. Choose one under Clanbite → Settings → Matches → Sport or game; **Esports and games stays the default**, so nothing changes for a site that never touches it. New: **Football** with every code (association football or soccer, futsal, American, Canadian, Australian rules, Gaelic football and hurling), rugby union, rugby sevens, rugby league, basketball (5v5 and 3x3), ice hockey, field hockey, handball, water polo, netball, lacrosse, baseball, softball, ultimate and floorball, and, played as sets, volleyball, beach volleyball, badminton, table tennis, squash, pickleball, tennis and padel. Each brings its own scorer buttons and points, wording for halves, quarters or sets, the right league points and a short rules summary.
* **Bonus points and tiebreakers in league tables.** A rugby table now gives the try bonus (four tries) and the losing bonus (lost by seven or fewer). Tables can also show points for, against and difference, and sports use goal or points difference to separate teams level on points. These tables are built from finished matches.
* **Sports played as sets.** The live scorer counts points within a set, closes the set by the sport's rules (win by two, a cap, a shorter deciding set) and the match when it is won. A match's score is sets won, so results, disputes and tables work as for any sport, and the points of each set show in the scorer, the timeline and the results list. The match editor has a field for them.
* **Choose a sport, then its variation:** Football, then Soccer, American, Canadian, Australian rules or Gaelic; Rugby, then Union, Sevens or League; Volleyball, then Indoor or Beach; Hockey, then Field or Ice; Basketball, then 5v5 or 3x3. Sports with one version just show the sport. Basketball 3x3 is new.
* **Changing sport later is safe.** A match is fixed to the sport it was played under from its first event, so choosing another sport never changes a match in progress or a finished one, and league tables score each match by its own sport. Matches still to be played follow the site's sport. On upgrade, matches that already started keep the sport the site plays now.
* The league table block has four new column settings (points for, against, difference, bonus) that follow the chosen sport unless you say otherwise.
* Developers: `clanbite_register_sport()` profiles take `group`, `family`, `family_label`, `variation`, `scoring`, and `standings` `bonus`, `points_by_score`, `tiebreakers` and `columns`. A built-in sport can be replaced by registering the same slug. New filter `clanbite_matches_standings_use_matches`, a `grouped_select` admin field type, and `clanbite_builtin_sports()`, `clanbite_get_sport_groups()`, `clanbite_pin_match_sport()`, `clanbite_sport_uses_sets()`, `clanbite_match_set_scores()` and `clanbite_format_set_scores()`.

**Seasons and squads**
* **Competitions and seasons.** Give a league or cup, and each of its seasons, under Matches → Competitions; put a match in one in the match editor. A league table, a results list or a match list can be limited to a competition or a season, or to a competition's **current season** (mark one season current, and a table follows it without being edited each year). Only names are public.
* **Squads.** Give each player a shirt number and, if you like, a position (rugby, football, basketball, volleyball, hockey, handball, netball, baseball and American football have their positions) in the **Squad** section of the team settings. On a match page, the team's managers pick the starters and substitutes, see who said they are available, and publish the squad. **A squad is private until it is published**, then shows to anyone who can see the match; picked players are told. There is a **Team squad** block too. Names and numbers only, no photos unless you ask.
* **Overtime and shootouts.** Sports that can be played on when level have a button for it, and a penalty shootout tally. A match decided that way is recorded as such: the winner of a shootout wins the match, the card says "2–1 on penalties", and ice hockey's table gives 3 points for a win in regulation, 2 for an overtime or shootout win and 1 for losing in either.
* **A match clock** for sports with timed periods, ticking up on the scorer and the match page.
* **Tennis and padel by the point:** 15, 30, 40, deuce and advantage (a golden point for padel), a tiebreak at six games all.
* Tables can use **head-to-head** to separate teams level on points, as a mini league among them.

**Fixed after first-run feedback**
* **Matches, Events and Feed are in the team menu on every site**, not only when teams have their own directory. Before, a site in the default single-team mode saw only Home, Players and Settings and had to type the address of the others.
* **A team's wins, losses and draws now follow its matches.** When a published match is finished its result is added to the teams on your site that played it (a loss to an opponent from another site counts too). A corrected score moves the count from one column to another, and a match that is reopened, trashed or deleted takes its count back. Numbers you typed in by hand are kept and adjusted from there. Matches finished before this update are not counted: use **Recalculate from matches** in the team settings to count them (it replaces the numbers on the team). Developers can switch it off with `clanbite_match_updates_team_record`.
* **Team code, motto and country typed in wp-admin are saved.** The Team options panel in the team editor showed the fields but the team's details were never sent to the server; the same fix saves the team's record and options there.
* **Searching for a player to invite works** on the team settings page.
* **The Event calendar and Event list blocks find their team.** On a team page, on a team's Events tab, or on a site with only one team they need no setting; otherwise the block has a team or group picker (search by name) instead of a number. A page with no team no longer shows "No team context for events." to visitors, and editors are told to choose a team.
* **The challenge Messages section is in the team settings in every teams mode**, not only for team directories.
* **Searching for players to invite** can be used with the arrow keys, and the search box is tied to its status message for screen readers.
* **A getting started checklist** on the Dashboard and the Clanbite screens (choose how teams work, add a team, add a match, plan an event) until you hide it, and plainer wording for the three team modes.
* **League tables read up to 2,500 finished matches** (was 500, which dropped the oldest results from a very large league and showed wrong totals). Change it with `clanbite_standings_matches_limit`.
* `/teams/{team}/feed/` (WordPress's own RSS address, which showed as a page of code) now opens the team's Feed tab.
* The first line of an event's address is no longer indented.
* Developers: filters `clanbite_events_block_team_id`, `clanbite_match_updates_team_record`, `clanbite_team_feed_redirect_rss_address`, `clanbite_standings_matches_limit` and `clanbite_getting_started_steps`, the action `clanbite_team_record_updated`, `POST clanbite/v1/teams/{id}/recalculate-record`, and `clanbite_events_resolve_team_id()`.

**Smaller**
* The match card's score now follows the live scorer without a reload, and the match editor shows which sport a match is played under and whether it is fixed yet.
* League tables without a win rate for sports whose tables show points for and against; headings stay plain on any theme.
* A mirrored match created from a challenge from another Clanbite site now uses the same sport.
* Developers: `Competitions`, `Match_Squad`, `Squad`, `clanbite_match_winner_side()`, `clanbite_get_positions()`, and the filters `clanbite_match_squad_limits`, `clanbite_match_squad_player_visible`, plus the actions `clanbite_match_squad_saved`, `clanbite_match_squad_published` and `clanbite_team_squad_saved`. The recorded-result action's `winner_team_id` follows a shootout.

= 1.15.2 - 2026-12-18 =

**Search engines**
* One structured-data graph per page. Clanbite and its add-ons now send their schema.org data to one place, which prints a single graph, or adds it to the graph of Yoast SEO, Rank Math or All in One SEO when one is active, so a page no longer carries two competing sets of markup. If the SEO plugin prints no schema on a page, Clanbite prints its own in the footer. Developers add their own with the new `clanbite_schema_collect` action.
* With an SEO plugin active, Clanbite no longer prints its own Open Graph and Twitter tags next to the plugin's.
* Better link previews: every shareable page (players, teams, groups, matches, and the topics, products, help articles and feed posts of the add-ons) now prints the complete set of tags that Facebook, LinkedIn, WhatsApp, Discord, Slack and Telegram read (title, description, address, picture with its size and description, language) and the card X reads. A page with no picture uses the site icon. Developers use `clanbite_social_tags()` and the filters `clanbite_social_tags_args`, `clanbite_social_tags`, `clanbite_seo_default_image` and `clanbite_seo_twitter_site`.
* Forum topics, shop pages and other pages that an SEO plugin would describe as the wrong page get the right title, description, address and tags from Yoast SEO, Rank Math and All in One SEO (`clanbite_seo_filter()`), and the cart, checkout and similar pages stay out of search results under All in One SEO too (`clanbite_seo_robots()`).
* Player, team, group and match pages, and the team and match lists, now have breadcrumbs. Pages that had only a profile or event now also name the site and its organisation.
* A match now names its teams and its venue, or marks itself as played online, which Google needs before it shows an event.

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

[Changelog for 1.13.0 and earlier](https://plugins.svn.wordpress.org/clanbite/trunk/changelog.txt)

== Upgrade Notice ==

= 1.16.0 =
Major sports built in with bonus points and set scoring, seasons, squads, overtime and shootouts, a match clock, and fixes to the team menu, team records and inviting players.

= 1.15.2 =
One structured-data graph per page that works with Yoast SEO, Rank Math and All in One SEO, plus breadcrumbs and better match markup.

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
