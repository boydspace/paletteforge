# PaletteForge for YOOtheme Pro

Reusable named design palettes for the native YOOtheme Pro page builder, by Andrew M. Boyd. This independently developed plugin is not affiliated with YOOtheme.

## Install and test

Download `boydspace-paletteforge.zip` from the Releases page, upload through WordPress Plugins > Add New > Upload Plugin, activate, and open Settings > PaletteForge. Create a palette and reopen the YOOtheme Builder.

**Version 0.2.2 is a staging preview.** PHP 8.1+, WordPress 6.2+, and YOOtheme Pro are required. Builder integration targets the supplied YOOtheme 5.0.59 source. Verify a published test page for cards, tiles, sections, buttons, overlays, text and alerts before deploying on a live site.

If you installed the 0.1.x prototype, deactivate and remove its plugin files first. PaletteForge copies the prototype's palette registry on activation if its own registry does not yet exist; no legacy options are deleted. Existing custom style identifiers remain unchanged until you choose to rename them. If the old JP YOOtheme Tertiary plugin is enabled, it continues to control its three style identifiers until deactivated. Import legacy palettes first, and test the migration, including custom CSS and light/inverse mode, on staging. Non-hex colors and arbitrary custom CSS are not automatically imported.

## Manage styles

Choose **Edit** to change a style's identifier. Identifiers must be unique, lowercase, and contain only letters, numbers and hyphens. New or renamed identifiers use the `ysm-` prefix. PaletteForge preserves prior identifiers as CSS aliases without rewriting YOOtheme page content. When editing a previously saved element, select the current identifier in the builder. Old identifiers cannot be reused by a different style while their aliases exist.

Choose **Delete** from the saved styles list or editor. Confirm the deletion and select either a compatible replacement palette or remove without replacement. A replacement inherits the deleted style's current and historical CSS identifiers; deleting without replacement removes those selectors and may affect existing layouts. The plugin does not enumerate or rewrite YOOtheme page assignments. Clear any external site/page caches and reopen the builder after making changes.

## Updates

PaletteForge checks the public GitHub repository's latest stable release through the native WordPress update API. Releases must use a `vMAJOR.MINOR.PATCH` tag and contain the explicitly named `boydspace-paletteforge.zip` asset. The updater follows the Serviam verified-release flow: it verifies the public repository owner, release asset URL and SHA-256 digest, ignores drafts and prereleases, uses HTTPS, and checks the downloaded ZIP checksum and extracted plugin folder/version. Successful checks are cached for one hour. Clicking Dashboard > Updates > Check Again clears both the PaletteForge release cache and WordPress's plugin update cache. It does not require a GitHub token or enable automatic installs by itself. Use each site's WordPress auto-updates setting if desired, preferably after staging verification. Production sites should not yet enable automatic updates for this preview. Upgrading from v0.2.0 or v0.2.1 may require a one-time manual ZIP installation if the older updater's cache is stale.

## Develop and release

The repository contains only independent plugin source, tests, and workflow files; the commercial theme and legacy plugin are not included. Work on Laragon or another staging environment. Run `php tests/smoke.php`, `php -l` on the PHP files and `node --check boydspace-paletteforge/admin.js`.

When ready for a release, update the plugin header and asset versions, update CHANGELOG.md, commit, and push a matching version tag (for example `v0.2.0`). The release workflow validates the version, runs tests, packages only the plugin directory, and publishes the ZIP to GitHub Releases. Do not push a release tag until the version has been approved for distribution.

## Known limitations

The WordPress settings screen is separate from the native YOOtheme Style Editor; component-specific overrides, gradients, export/import files, exact legacy inverse styles and full native hover behavior are not yet implemented. The CSS preview is representative rather than a faithful rendering of the current theme. There is no fixed palette count; server and editor resource limits still apply.

License: GPL-2.0-or-later.
