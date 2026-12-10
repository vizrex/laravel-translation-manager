# Changelog

This project follows [Semantic Versioning](https://semver.org).

## 1.0.0 - 2026-12-11

First release as `vizrex/laravel-translation-manager`. It includes upstream [barryvdh/laravel-translation-manager](https://github.com/barryvdh/laravel-translation-manager) up to version 0.6.9.

See [Upgrading](README.md#upgrading) for the steps.

### Breaking changes

- The package is now `vizrex/laravel-translation-manager`. The PHP namespace is unchanged.
- Requires PHP 8.2 or newer and Laravel 12 or 13.
- A new migration adds the `site_id` column and must be run.
- The default route middleware is `['web', 'auth']` instead of `auth`.
- `exportTranslations()` takes `($group, $groupPath, $siteId, $json)`.
- Package translations are grouped as `vendor/{package}/{file}`. Previously all files of a package ended up in one group.
- The web view was rewritten; previously published copies should be published again.
- The auto translate package is optional and has to be installed separately.
- The unused `exclude_langs` setting was removed.
- Exporting all groups dispatches `TranslationsExportedEvent` once.

### Fixed

- Import and export failed on new installations because no migration created `site_id`.
- JSON import threw an `ArgumentCountError`.
- JSON publishing from the web interface wrote to the wrong location.
- `translations:import --replace` was ignored.
- The path and site arguments only worked when both were given, and were not applied to JSON files, vendor files or "export all".
- Nested groups could not be exported.
- Package translations were exported to the wrong file.
- Values of `"0"` were treated as empty.
- `translations:find` reported the wrong number of keys, missed strings with escaped quotes, `$trans.get()` calls and keys directly after an HTML tag, and scanned `node_modules`.
- Errors in applications without a `lang` directory.
- Restoring a removed locale could also restore other removed locales.
- Keys containing characters such as `/` or `?` could not be deleted in the web interface.
- PHP 8.2 deprecation warning in the translator.

### Security

- Group and locale names that would write outside the language directory are rejected.
- All input to the web interface is validated, and refused requests return 403 or 422.
- All output in the web interface is escaped.
- Replaced outdated front-end libraries with known vulnerabilities (Bootstrap 3, jQuery 1.11, x-editable, jquery-cookie, jquery-ujs) with Bootstrap 5 and plain JavaScript.
- The web interface never reads or changes the translations of a site.

### Changed

- `translations:export` no longer requires a group when `--json` or `--all` is used.
- Added a test suite, code style checks and continuous integration for all supported versions.
