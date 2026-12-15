# Changelog

## 2.0.0 — Unreleased

- Rebuilt as a self-contained Kirby 6 plugin for PHP 8.3+.
- Updated to scssphp 2.1 through Composer.
- Registered `snippet('scss')` directly in the plugin.
- Added namespaced configuration, custom entry selection, custom asset-root support and optional source maps.
- Replaced timestamp-based invalidation with source/content hashes.
- Detect and repair overwritten CSS, missing maps and outdated map files after deployments.
- Generate relative source maps without absolute development-machine paths.
- Serialize compilation and replace output files atomically.
- Preserve the last successful output when SCSS compilation fails.
- Added compiler and Kirby integration tests, CI and a packaged release ZIP workflow.

### Breaking changes

- Kirby 6 and PHP 8.3 or later are required.
- Remove the old site-level `snippets/scss.php` override.
- Replace the old distributed folders with the new plugin directory.

The old `scssNestedCheck` option is still recognized during migration. Source SCSS files and site content stay unchanged.
