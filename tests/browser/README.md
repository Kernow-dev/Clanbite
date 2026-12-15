# Browser checks on a fresh install

`fresh-install.mjs` boots a throwaway WordPress Playground with **a default theme and nothing else**, installs the plugin zips the way a
person would, and looks at the result. It exists because the demo site and clanbite.com both have a custom design, which hides what a
first-time visitor sees.

```
npm run plugin-zip        # in each plugin you want installed (after `composer install --no-dev`)
node tests/browser/fresh-install.mjs                    # block theme (Twenty Twenty-Five), forums and Social Kit
THEME=twentytwentyone node tests/browser/fresh-install.mjs   # a classic theme
node tests/browser/fresh-install.mjs seo                 # one scenario
```

| Scenario | What it checks |
|---|---|
| `looks` | The forum, a topic, the feed, a group, a team and a profile: fonts, panel colours, corner radius and buttons, with a screenshot of each |
| `seo` | As a signed-out visitor: page title, canonical address, description, robots, structured data and every `h1` on the forum pages |

It also prints the site's PHP error log at the end (`PHPLOG`): anything there is a bug a new site owner would hit.

Settings (environment): `THEME`, `ADDONS` (default `clanbite-forums,clanbite-social-kit`), `PLUGINS_DIR` (the folder holding every plugin
checkout), `CHROME_PATH`, `OUT_DIR` (screenshots, default a temp folder). It uses `puppeteer-core`, which comes with `@wordpress/scripts`.

`sandbox-mu.php` is written into the throwaway site as a must-use plugin. **It opens routes that create content and log in as any user.
It is for the Playground only and must never be installed on a real site.** It is not in any release zip.

The Playground frame sometimes dies during a long run ("Attempted to use detached Frame", or a page showing Chrome's sad-face icon).
That is the sandbox, not the plugins: run it again.
