# Laravel Translation Manager

[![Tests](https://github.com/vizrex/laravel-translation-manager/actions/workflows/tests.yml/badge.svg)](https://github.com/vizrex/laravel-translation-manager/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/vizrex/laravel-translation-manager.svg)](https://packagist.org/packages/vizrex/laravel-translation-manager)
[![Total Downloads](https://img.shields.io/packagist/dt/vizrex/laravel-translation-manager.svg)](https://packagist.org/packages/vizrex/laravel-translation-manager)
[![License](https://img.shields.io/packagist/l/vizrex/laravel-translation-manager.svg)](LICENSE)

Edit your Laravel translation files in the browser.

The package imports your language files into a database table, gives you a web interface to edit them, and exports the result back to files. It does not replace Laravel's translator, so there is no overhead in production and your translations stay in version control.

This is [Vizrex](https://github.com/vizrex)'s maintained fork of [barryvdh/laravel-translation-manager](https://github.com/barryvdh/laravel-translation-manager). It adds support for importing from and exporting to custom language directories, and for keeping separate translations per site.

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Web interface](#web-interface)
- [Artisan commands](#artisan-commands)
- [Multiple sites](#multiple-sites)
- [Detecting missing translations](#detecting-missing-translations)
- [Auto translate](#auto-translate)
- [Using it from code](#using-it-from-code)
- [Upgrading](#upgrading)
- [Security](#security)

## Requirements

| Laravel | PHP          |
|---------|--------------|
| 13.x    | 8.3 or newer |
| 12.x    | 8.2 or newer |

## Installation

```bash
composer require vizrex/laravel-translation-manager
```

Publish the migrations and run them:

```bash
php artisan vendor:publish --provider="Barryvdh\TranslationManager\ManagerServiceProvider" --tag=migrations
php artisan migrate
```

Then import your existing language files:

```bash
php artisan translations:import
```

The web interface is now available at `/translations` for signed-in users. Read [Security](#security) before you deploy it.

> The PHP namespace is still `Barryvdh\TranslationManager`, so this package cannot be installed next to `barryvdh/laravel-translation-manager`.

## Configuration

Publishing the configuration file is optional:

```bash
php artisan vendor:publish --provider="Barryvdh\TranslationManager\ManagerServiceProvider" --tag=config
```

`config/translation-manager.php` has these settings:

| Setting | Default | Description |
|---|---|---|
| `route` | prefix `translations`, middleware `web` and `auth` | Route group of the web interface. |
| `delete_enabled` | `true` | Allow deleting keys in the web interface. |
| `exclude_groups` | `[]` | Groups that are never imported, edited or exported, for example `['validation']`. Use `_json` for the JSON translations. |
| `sort_keys` | `false` | Write keys in alphabetical order when exporting. |
| `trans_functions` | `trans`, `__`, `@lang`, … | Function names that `translations:find` searches for. |
| `db_connection` | `null` | Database connection for the translations table. Also settable with `TRANSLATION_MANAGER_DB_CONNECTION`. |

To customise the page itself, publish the view to `resources/views/vendor/translation-manager`:

```bash
php artisan vendor:publish --provider="Barryvdh\TranslationManager\ManagerServiceProvider" --tag=views
```

## Web interface

On the start page you can:

- import the language files, either adding only new translations or replacing existing ones;
- search your source code for translation keys;
- open a group, or create a new one;
- add and remove locales;
- publish all groups.

On a group page you can add keys, click any translation to edit it (<kbd>Ctrl</kbd>/<kbd>⌘</kbd> + <kbd>Enter</kbd> saves, <kbd>Esc</kbd> cancels), delete keys, auto translate missing values, and publish the group.

**Edits only take effect after you publish them**, which writes the language files. Your application needs write access to the language directory.

Removing a locale deletes its translations from the database and hides it from the interface. It does not delete any files.

The stylesheet (Bootstrap 5) is loaded from the jsDelivr CDN, and the page uses an inline script and style. Allow these if you send a Content Security Policy.

## Artisan commands

### Import

```bash
php artisan translations:import [path] [siteId] [--replace]
```

Reads a language directory into the database:

| File | Group name |
|---|---|
| `lang/{locale}/messages.php` | `messages` |
| `lang/{locale}/admin/users.php` | `admin/users` |
| `lang/vendor/{package}/{locale}/messages.php` | `vendor/{package}/messages` |
| `lang/{locale}.json` | `_json` |

| Argument / option | Description |
|---|---|
| `path` | Language directory to read. Defaults to your application's. |
| `siteId` | [Site](#multiple-sites) to store the translations under. |
| `-R`, `--replace` | Overwrite values that are already in the database. By default they are kept. |

### Find

```bash
php artisan translations:find
```

Scans the `.php`, `.twig` and `.vue` files of your application (except `vendor`, `node_modules` and `storage`) for translation calls, and adds the keys it finds to the database without a value. Keys such as `messages.welcome` go into their group; plain strings such as `__('Welcome back')` go into `_json`.

### Export

```bash
php artisan translations:export [group] [path] [siteId] [--json] [--all]
```

```bash
php artisan translations:export messages     # one group
php artisan translations:export admin/users  # a nested group
php artisan translations:export --json       # the JSON translations
php artisan translations:export --all        # everything
```

| Argument / option | Description |
|---|---|
| `group` | Group to export. `"*"` means all groups and `_json` the JSON translations. |
| `path` | Language directory to write to. Defaults to your application's. |
| `siteId` | Only export the translations of this [site](#multiple-sites). |
| `-J`, `--json` | Export the JSON translations. |
| `-A`, `--all` | Export all groups. |

> Exporting **overwrites** the language files. Comments and custom formatting in them are lost. Translations without a value are not written.

### Clean

```bash
php artisan translations:clean
```

Deletes all translations that have no value, for every site.

### Reset

```bash
php artisan translations:reset
```

Deletes **all** translations from the database, for every site, without asking for confirmation. Export first if you want to keep your changes.

## Multiple sites

If one application manages the language files of several sites, give each import a site identifier (any string or number). Translations with different identifiers are stored separately, even when group and key are the same.

```bash
# Import the language files of site 5
php artisan translations:import /var/www/site-five/lang 5

# Write them back
php artisan translations:export messages /var/www/site-five/lang 5
php artisan translations:export "*" /var/www/site-five/lang 5
php artisan translations:export _json /var/www/site-five/lang 5
```

The path and the site identifier are independent. Pass `""` to skip the path:

```bash
# Your application's language files, stored under site 5
php artisan translations:import "" 5
```

An export without a site identifier contains only the translations that have none.

The web interface, `translations:find` and missing key detection work **only with translations that have no site identifier**; they never change a site's rows. `translations:clean` and `translations:reset` affect all rows.

## Detecting missing translations

`translations:find` cannot see keys that are built at runtime. To record those as they are used, register the package's translation provider after Laravel's. In `bootstrap/providers.php`:

```php
return [
    App\Providers\AppServiceProvider::class,
    Barryvdh\TranslationManager\TranslationServiceProvider::class,
];
```

Every `group.key` that is requested but not translated is then added to the database. It queries the database for each missing key, so use it during development only.

## Auto translate

The **Use Auto Translate** button fills the empty translations of a group from another locale. It requires [tanmuhittin/laravel-google-translate](https://github.com/tanmuhittin/laravel-google-translate):

```bash
composer require tanmuhittin/laravel-google-translate:^2.4
php artisan vendor:publish --provider="Tanmuhittin\LaravelGoogleTranslate\LaravelGoogleTranslateServiceProvider"
```

Add your Google Translate API key to `config/laravel_google_translate.php`. See that package's documentation for the other translation services it supports. The text being translated is sent to the service you choose.

The target locale must already exist. Existing translations are never overwritten, and the results still need to be published.

## Using it from code

```php
$manager = app('translation-manager');

$manager->importTranslations(replace: false, base: '/path/to/lang', siteId: 5);
$manager->exportTranslations('messages', '/path/to/lang', 5);
$manager->exportTranslations(json: true);
$manager->exportAllTranslations('/path/to/lang', 5);
$manager->findTranslations();
```

`Barryvdh\TranslationManager\Events\TranslationsExportedEvent` is dispatched after an export, for example to clear caches or commit the files.

## Upgrading

Version 1.0 is a major update, both from earlier versions of this fork and from `barryvdh/laravel-translation-manager`. See the [changelog](CHANGELOG.md) for the full list.

1. **Export your translations** with the old version, so your files are up to date.
2. Replace the package. If you used the upstream one:

   ```bash
   composer remove barryvdh/laravel-translation-manager
   composer require vizrex/laravel-translation-manager
   ```

3. Publish and run the new migration, which adds the `site_id` column. It is skipped if you added that column yourself; in that case make sure the column is nullable and that translations belonging to no site have `NULL` in it, not `0` or an empty string.

   ```bash
   php artisan vendor:publish --provider="Barryvdh\TranslationManager\ManagerServiceProvider" --tag=migrations
   php artisan migrate
   ```

4. If you published the config file, make sure the route middleware includes `web`: `['web', 'auth']`.
5. If you published the view, publish it again with `--tag=views --force` and re-apply your changes.
6. If you call the manager from your own code, check the arguments:

   | Method | 1.0 signature |
   |---|---|
   | `importTranslations` | `($replace, $base, $siteId, $importGroup)` |
   | `exportTranslations` | `($group, $groupPath, $siteId, $json)` |

   Upstream's `exportTranslations($group, true)` becomes `exportTranslations($group, json: true)`.

7. If you translate package (`vendor`) files, run `php artisan translations:import` again. Their groups are now named `vendor/{package}/{file}`. Delete the old `vendor/{package}` groups so they do not overwrite `messages.php`:

   ```php
   // php artisan tinker
   Barryvdh\TranslationManager\Models\Translation::where('group', 'vendor/{package}')->delete();
   ```

## Security

Anyone who can open the web interface can change your language files, which are PHP files that your application executes. Values are escaped when written, but translations often end up in your pages, so only trusted people should have access.

The default `auth` middleware lets **every signed-in user** in. If your application has public registration, add an authorization check:

```php
// config/translation-manager.php
'route' => [
    'prefix' => 'translations',
    'middleware' => ['web', 'auth', 'can:manage-translations'],
],
```

```php
// app/Providers/AppServiceProvider.php, in boot()
Gate::define('manage-translations', fn (User $user) => $user->is_admin);
```

If you find a security problem, please report it privately to the maintainers instead of opening a public issue.

## Development

```bash
composer install
composer test
vendor/bin/pint
```

## Credits

- [Barry vd. Heuvel](https://github.com/barryvdh), original author, and the [upstream contributors](https://github.com/barryvdh/laravel-translation-manager/graphs/contributors). This release includes upstream version 0.6.9.
- Zeshan Farooqi ([Vizrex](https://github.com/vizrex)), maintainer of this fork.

## License

The MIT License. See [LICENSE](LICENSE).
