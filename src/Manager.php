<?php

namespace Barryvdh\TranslationManager;

use Barryvdh\TranslationManager\Events\TranslationsExportedEvent;
use Barryvdh\TranslationManager\Models\Translation;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Finder\Finder;

class Manager
{
    public const JSON_GROUP = '_json';

    /** @var Application */
    protected $app;

    /** @var Filesystem */
    protected $files;

    /** @var Dispatcher */
    protected $events;

    /** @var array<string, mixed> */
    protected $config;

    /** @var list<string> */
    protected $locales = [];

    /** @var list<string> */
    protected $ignoreLocales = [];

    /** @var string */
    protected $ignoreFilePath;

    public function __construct(Application $app, Filesystem $files, Dispatcher $events)
    {
        $this->app = $app;
        $this->files = $files;
        $this->events = $events;
        $this->config = $app['config']['translation-manager'];
        $this->ignoreFilePath = $app->storagePath('.ignore_locales');
        $this->ignoreLocales = $this->getIgnoredLocales();
    }

    /**
     * Import language files into the database.
     *
     * A language directory holds `{locale}/*.php`, `{locale}.json` and
     * `vendor/{package}/{locale}/*.php` files.
     *
     * @param  bool  $replace  Overwrite values that already exist in the database.
     * @param  string|null  $base  Language directory to read; defaults to the application's.
     * @param  int|string|null  $siteId  Site to store the translations under.
     * @param  string|false|null  $importGroup  Only import PHP files with this name.
     * @return int Number of translations processed.
     *
     * @throws InvalidArgumentException When a custom language directory does not exist.
     */
    public function importTranslations($replace = false, $base = null, $siteId = null, $importGroup = null): int
    {
        $customPath = filled($base);
        $langPath = $customPath ? rtrim($base, '/\\') : $this->app->langPath();

        if (! $this->files->isDirectory($langPath)) {
            if ($customPath) {
                throw new InvalidArgumentException("Language directory [{$base}] does not exist.");
            }

            return 0;
        }

        $counter = 0;

        foreach ($this->files->directories($langPath) as $directory) {
            if (basename($directory) !== 'vendor') {
                // The application's own files go through Laravel's loader, which also
                // merges in the framework defaults. Custom paths are read as they are.
                $counter += $this->importLocaleDirectory($directory, '', ! $customPath, (bool) $replace, $siteId, $importGroup);

                continue;
            }

            foreach ($this->files->directories($directory) as $packagePath) {
                $prefix = 'vendor/'.basename($packagePath).'/';

                foreach ($this->files->directories($packagePath) as $localePath) {
                    $counter += $this->importLocaleDirectory($localePath, $prefix, false, (bool) $replace, $siteId, $importGroup);
                }
            }
        }

        return $counter + $this->importJsonFiles($langPath, $customPath, (bool) $replace, $siteId);
    }

    /**
     * Import all PHP files of a single locale directory.
     */
    protected function importLocaleDirectory(string $path, string $groupPrefix, bool $useLoader, bool $replace, $siteId, $importGroup): int
    {
        $locale = basename($path);
        $counter = 0;

        foreach ($this->files->allFiles($path) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $name = $file->getBasename('.php');
            $relativeName = str_replace('\\', '/', substr($file->getRelativePathname(), 0, -4));
            $group = $groupPrefix.$relativeName;

            if (($importGroup && $importGroup !== $name) || $this->isExcludedGroup($name) || $this->isExcludedGroup($group)) {
                continue;
            }

            $translations = $useLoader
                ? $this->app['translation.loader']->load($locale, $relativeName)
                : $this->files->getRequire($file->getPathname());

            if (! is_array($translations)) {
                continue;
            }

            foreach (Arr::dot($translations) as $key => $value) {
                $counter += (int) $this->importTranslation($key, $value, $locale, $group, $replace, $siteId);
            }
        }

        return $counter;
    }

    /**
     * Import the `{locale}.json` files of a language directory.
     */
    protected function importJsonFiles(string $langPath, bool $customPath, bool $replace, $siteId): int
    {
        if ($this->isExcludedGroup(self::JSON_GROUP)) {
            return 0;
        }

        $counter = 0;

        foreach ($this->files->files($langPath) as $file) {
            if ($file->getExtension() !== 'json') {
                continue;
            }

            $locale = $file->getBasename('.json');

            $translations = $customPath
                ? json_decode($this->files->get($file->getPathname()), true)
                : $this->app['translation.loader']->load($locale, '*', '*');

            if (! is_array($translations)) {
                continue;
            }

            foreach ($translations as $key => $value) {
                $counter += (int) $this->importTranslation($key, $value, $locale, self::JSON_GROUP, $replace, $siteId);
            }
        }

        return $counter;
    }

    /**
     * Store a single translation. Existing values are kept unless $replace is true.
     *
     * @return bool False when the value is not a string and was skipped.
     */
    public function importTranslation($key, $value, $locale, $group, $replace = false, $siteId = null): bool
    {
        if (is_array($value)) {
            return false;
        }

        $value = (string) $value;

        $translation = Translation::firstOrNew([
            'site_id' => $this->normalizeSiteId($siteId),
            'locale' => (string) $locale,
            'group' => (string) $group,
            'key' => (string) $key,
        ]);

        // Flag rows where the database differs from the file.
        $translation->status = $translation->value === $value ? Translation::STATUS_SAVED : Translation::STATUS_CHANGED;

        if ($replace || blank($translation->value)) {
            $translation->value = $value;
        }

        $translation->save();

        return true;
    }

    /**
     * Scan PHP, Twig and Vue files for translation calls and add unknown keys to the database.
     *
     * @param  string|null  $path  Directory to scan; defaults to the application root.
     * @return int Number of unique keys found.
     */
    public function findTranslations($path = null): int
    {
        $path = $path ?: $this->app->basePath();
        $groupKeys = [];
        $stringKeys = [];
        $functions = implode('|', array_map(
            fn (string $function): string => preg_quote($function, '/'),
            $this->config['trans_functions']
        ));

        // Keys in `group.key` form, e.g. __('messages.welcome').
        $groupPattern =
            '(?<![\w|])(?<!->)'.            // Not part of a longer name, a filter or a method call
            "(?:{$functions})".             // One of the translation functions
            '\(\s*'.                        // Opening parenthesis
            '[\'"]'.                        // Opening quote
            '('.                            // Capture:
            '[\/a-zA-Z0-9_-]+'.             // the group
            '(?:[.](?! )[^\'")]+)+'.        // followed by one or more key segments
            ')'.
            '[\'"]'.                        // Closing quote
            '\s*[\),]';                     // Closing parenthesis or next argument

        // Any quoted string, used for JSON translations, e.g. __('Welcome back').
        $stringPattern =
            '[^\w]'.
            "(?:{$functions})".
            '\(\s*'.
            '(?P<quote>[\'"])'.                              // Opening quote
            '(?P<string>(?:\\\\.|(?!\k{quote})[^\\\\])*)'.   // Content, allowing escaped characters
            '\k{quote}'.                                     // Matching closing quote
            '\s*[\),]';

        $finder = Finder::create()
            ->files()
            ->in($path)
            ->exclude(['storage', 'vendor', 'node_modules'])
            ->name(['*.php', '*.twig', '*.vue']);

        foreach ($finder as $file) {
            $contents = $file->getContents();

            if (preg_match_all("/{$groupPattern}/siU", $contents, $matches)) {
                array_push($groupKeys, ...$matches[1]);
            }

            if (! preg_match_all("/{$stringPattern}/siU", $contents, $matches)) {
                continue;
            }

            foreach ($matches['string'] as $index => $string) {
                $quote = $matches['quote'][$index];
                $key = strtr($string, ['\\'.$quote => $quote, '\\\\' => '\\']);

                // `group.key` strings are handled by the group pattern.
                if ($key === '' || preg_match('/^[\/a-zA-Z0-9_-]+([.][^) ]+)+$/s', $key)) {
                    continue;
                }

                // Skip namespaced keys (package::file.key), unless they are sentences.
                if (Str::contains($key, '::') && Str::contains($key, '.') && ! Str::contains($key, ' ')) {
                    continue;
                }

                $stringKeys[] = $key;
            }
        }

        $groupKeys = array_unique($groupKeys);
        $stringKeys = array_unique($stringKeys);

        foreach ($groupKeys as $key) {
            [$group, $item] = explode('.', $key, 2);
            $this->missingKey('', $group, $item);
        }

        foreach ($stringKeys as $key) {
            $this->missingKey('', self::JSON_GROUP, $key);
        }

        return count($groupKeys) + count($stringKeys);
    }

    /**
     * Register a key, without a value, in the application's default locale.
     */
    public function missingKey($namespace, $group, $key): void
    {
        if ($this->isExcludedGroup($group) || ! $this->isValidGroup($group)) {
            return;
        }

        Translation::firstOrCreate([
            'site_id' => null,
            'locale' => $this->app['config']['app.locale'],
            'group' => $group,
            'key' => $key,
        ]);
    }

    /**
     * Write translations from the database back to language files.
     *
     * @param  string|null  $group  Group to export, `*` for everything.
     * @param  string|null  $groupPath  Language directory to write to; defaults to the application's.
     * @param  int|string|null  $siteId  Only export the translations of this site.
     * @param  bool  $json  Export the JSON translations instead of a group.
     *
     * @throws InvalidArgumentException When the group name would escape the language directory.
     */
    public function exportTranslations($group = null, $groupPath = null, $siteId = null, $json = false): void
    {
        if ($group === '*' && ! $json) {
            $this->exportAllTranslations($groupPath, $siteId);

            return;
        }

        if ($json || $group === self::JSON_GROUP) {
            $this->writeJsonFiles($this->exportPath($groupPath), $siteId);
        } elseif (filled($group)) {
            if (! $this->isValidGroup($group)) {
                throw new InvalidArgumentException("Invalid translation group [{$group}].");
            }

            $this->writeGroupFiles($group, $this->exportPath($groupPath), $siteId);
        }

        $this->events->dispatch(new TranslationsExportedEvent);
    }

    /**
     * Export every group, including the JSON translations.
     *
     * @param  string|null  $groupPath  Language directory to write to; defaults to the application's.
     * @param  int|string|null  $siteId  Only export the translations of this site.
     */
    public function exportAllTranslations($groupPath = null, $siteId = null): void
    {
        $basePath = $this->exportPath($groupPath);

        $groups = Translation::ofSite($siteId)->whereNotNull('value')->selectDistinctGroup()->pluck('group');

        foreach ($groups as $group) {
            if ($group === self::JSON_GROUP) {
                $this->writeJsonFiles($basePath, $siteId);
            } elseif ($this->isValidGroup($group)) {
                $this->writeGroupFiles($group, $basePath, $siteId);
            }
        }

        $this->events->dispatch(new TranslationsExportedEvent);
    }

    protected function exportPath($groupPath): string
    {
        return filled($groupPath) ? rtrim($groupPath, '/\\') : $this->app->langPath();
    }

    protected function writeGroupFiles(string $group, string $basePath, $siteId): void
    {
        if ($this->isExcludedGroup($group)) {
            return;
        }

        $tree = $this->makeTree(
            Translation::ofTranslatedGroup($group, $siteId)
                ->orderByGroupKeys(Arr::get($this->config, 'sort_keys', false))
                ->get()
        );

        foreach ($tree as $locale => $groups) {
            if (! isset($groups[$group]) || ! $this->isValidLocale((string) $locale)) {
                continue;
            }

            $path = $this->groupFilePath($basePath, (string) $locale, $group);

            $this->files->ensureDirectoryExists(dirname($path));
            $this->files->put($path, "<?php\n\nreturn ".var_export($groups[$group], true).';'.PHP_EOL);
        }

        Translation::ofTranslatedGroup($group, $siteId)->update(['status' => Translation::STATUS_SAVED]);
    }

    /**
     * Package groups are named `vendor/{package}/{file}`. Groups named just
     * `vendor/{package}`, as imported by earlier versions, map to messages.php.
     */
    protected function groupFilePath(string $basePath, string $locale, string $group): string
    {
        if (! Str::startsWith($group, 'vendor/')) {
            return "{$basePath}/{$locale}/{$group}.php";
        }

        [, $package, $file] = array_pad(explode('/', $group, 3), 3, 'messages');

        return "{$basePath}/vendor/{$package}/{$locale}/{$file}.php";
    }

    protected function writeJsonFiles(string $basePath, $siteId): void
    {
        if ($this->isExcludedGroup(self::JSON_GROUP)) {
            return;
        }

        $tree = $this->makeTree(
            Translation::ofTranslatedGroup(self::JSON_GROUP, $siteId)
                ->orderByGroupKeys(Arr::get($this->config, 'sort_keys', false))
                ->get(),
            true
        );

        foreach ($tree as $locale => $groups) {
            if (! isset($groups[self::JSON_GROUP]) || ! $this->isValidLocale((string) $locale)) {
                continue;
            }

            $this->files->ensureDirectoryExists($basePath);
            $this->files->put(
                "{$basePath}/{$locale}.json",
                json_encode($groups[self::JSON_GROUP], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            );
        }

        Translation::ofTranslatedGroup(self::JSON_GROUP, $siteId)->update(['status' => Translation::STATUS_SAVED]);
    }

    protected function makeTree($translations, $json = false): array
    {
        $array = [];

        foreach ($translations as $translation) {
            $locale = $translation->locale;
            $group = $translation->group;

            // JSON keys and sentences are stored as-is, not in dot notation.
            if ($json || Str::contains($translation->key, ' ') || Str::endsWith($translation->key, '.')) {
                $this->jsonSet($array[$locale][$group], $translation->key, $translation->value);
            } else {
                Arr::set($array[$locale][$group], $translation->key, $translation->value);
            }
        }

        return $array;
    }

    public function jsonSet(&$array, $key, $value)
    {
        if (is_null($key)) {
            return $array = $value;
        }

        $array[$key] = $value;

        return $array;
    }

    /**
     * Delete translations that have no value, for all sites.
     */
    public function cleanTranslations(): void
    {
        Translation::whereNull('value')->delete();
    }

    /**
     * Delete all translations, for all sites.
     */
    public function truncateTranslations(): void
    {
        Translation::truncate();
    }

    /**
     * Locales known from the configuration, the database and the language directory.
     *
     * @return list<string>
     */
    public function getLocales(): array
    {
        if (empty($this->locales)) {
            $locales = array_merge(
                [$this->app['config']['app.locale']],
                Translation::ofSite()->distinct()->pluck('locale')->all()
            );

            $langPath = $this->app->langPath();

            if ($this->files->isDirectory($langPath)) {
                foreach ($this->files->directories($langPath) as $directory) {
                    if (basename($directory) !== 'vendor') {
                        $locales[] = basename($directory);
                    }
                }
            }

            $locales = array_unique($locales);
            sort($locales);
            $this->locales = $locales;
        }

        return array_values(array_diff($this->locales, $this->ignoreLocales));
    }

    /**
     * Create the directory for a locale and stop ignoring it.
     *
     * @throws InvalidArgumentException When the locale is not a valid directory name.
     */
    public function addLocale($locale): bool
    {
        if (! $this->isValidLocale($locale)) {
            throw new InvalidArgumentException("Invalid locale [{$locale}].");
        }

        $this->ignoreLocales = array_values(array_diff($this->ignoreLocales, [$locale]));
        $this->saveIgnoredLocales();
        $this->locales = [];

        $directory = $this->app->langPath($locale);

        if ($this->files->isDirectory($directory)) {
            return true;
        }

        return $this->files->makeDirectory($directory, 0755, true);
    }

    /**
     * Hide a locale and delete its translations. Rows belonging to a site are kept.
     */
    public function removeLocale($locale): bool
    {
        if (blank($locale)) {
            return false;
        }

        $this->ignoreLocales = array_values(array_unique(array_merge($this->ignoreLocales, [$locale])));
        $this->saveIgnoredLocales();

        Translation::ofSite()->where('locale', $locale)->delete();

        return true;
    }

    protected function getIgnoredLocales(): array
    {
        if (! $this->files->exists($this->ignoreFilePath)) {
            return [];
        }

        $result = json_decode($this->files->get($this->ignoreFilePath), true);

        return is_array($result) ? array_values($result) : [];
    }

    protected function saveIgnoredLocales(): void
    {
        $this->files->put($this->ignoreFilePath, json_encode($this->ignoreLocales));
    }

    /**
     * Whether a group name stays inside the language directory. Slashes are
     * allowed for groups in sub directories.
     */
    public function isValidGroup($group): bool
    {
        foreach (explode('/', (string) $group) as $segment) {
            if (! $this->isValidLocale($segment)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a locale is usable as a single file or directory name.
     */
    public function isValidLocale($locale): bool
    {
        $locale = (string) $locale;

        return ! in_array($locale, ['', '.', '..'], true) && strpbrk($locale, "/\\\0") === false;
    }

    protected function isExcludedGroup($group): bool
    {
        return in_array($group, $this->config['exclude_groups'], true);
    }

    protected function normalizeSiteId($siteId): ?string
    {
        return blank($siteId) ? null : (string) $siteId;
    }

    public function getConfig($key = null)
    {
        return $key === null ? $this->config : ($this->config[$key] ?? null);
    }
}
