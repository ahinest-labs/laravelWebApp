# Laravel Web App — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## 2.0.0 - 2026-12-19

### Breaking changes

- The Composer package name changes from `edwinylil1/laravelwebapp` to `ahinest/laravelwebapp`. Composer now derives versions from Git. The replacement uses `self.version`, so a 1.x requirement must be changed explicitly.
- PHP now requires `^8.1` and Laravel requires 10, 11, 12 or 13, subject to the framework's own PHP minimum.
- Invalid known manifest values and non-JSON data now fail generation. Put public extensions in `manifest.custom`. The Worker uses a separate public notice instead of caching the application's pages and bundles.

Follow the [upgrade guide](README.md#upgrading-from-100) to reconcile published files and regenerate static output.

### Added

- Added the standalone offline HTML file and a built-in fallback when storage is unavailable.
- Added integration tests with a production-only Composer consumer, cached application restarts, filesystem failure tests, Node and Chromium tests, and separate main and legacy CI workflows.

### Changed

- Configuration now loads before routes and fills missing keys without merging lists. Root middleware takes precedence over the historical manifest setting.
- Blade chooses icons deterministically and supports partial or empty image collections. Application URLs and built-in resources now follow the installation base independently of the bundle CDN.
- Distribution rules exclude private files, development infrastructure and local results. The PHP namespace, discovery, publication tags and historical module files remain available.

### Fixed

- Prevented duplicate routes and missing view paths during cache generation. Kept Artisan deployment available after HTTP boot.
- Corrected image MIME detection, shortcuts without icons and the 96 × 96 PNG. Dynamic errors return generic JSON with status 500.
- Manifest deployment checks encoding and complete writes before renaming a closed temporary file, preserving the previous file on failure.

### Security

- Restricted public fields and validated custom overrides, nested values, navigation origin and manifest scope.
- Restricted Worker storage to a public offline document. Activation removes only older package cache versions in its own scope.
- Isolated compatibility exceptions for specific Laravel 10, Laravel 11 and Carbon versions. Audits report the known advisories and reject new ones.

## [1.0.0](https://github.com/ahinest-labs/laravelWebApp/tree/1.0.0)

Initial stable release under `edwinylil1/laravelwebapp` with the manifest route and command, Blade directive, publishable images, offline route and Service Worker.
