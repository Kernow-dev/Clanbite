# Plugin Check on the built zip

The WordPress.org Plugin Check, static checks only, without WP-CLI. Extract the release zip (it is what ships) and point the script at the folder:

```
mkdir /tmp/pc && unzip -q clanbite.zip -d /tmp/pc
WP_LOAD_PATH=/path/to/wp-load.php php tests/plugin-check/run.php /tmp/pc/clanbite results.json
```

Needs the Plugin Check plugin installed in the same WordPress. Exit code 0 means no errors and no warnings.

**Expected results:** core reports 0 and 0. Every add-on reports exactly one error, `plugin_updater_detected`, caused by its `Update URI` header (add-ons are
updated by Clanbite's own server, not WordPress.org); an add-on submitted to WordPress.org would drop that header. Anything else is a bug to fix in the change
that introduced it (see "Database" and "Warnings" in `AGENTS.md`).

The runtime checks need WP-CLI's separate environment and are not run here.
