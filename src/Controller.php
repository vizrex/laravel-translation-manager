<?php

namespace Barryvdh\TranslationManager;

use Barryvdh\TranslationManager\Models\Translation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Web interface. It only reads and writes translations that belong to no site.
 */
class Controller extends BaseController
{
    public function __construct(protected Manager $manager) {}

    public function getIndex($group = null): View
    {
        $groups = Translation::ofSite()
            ->selectDistinctGroup()
            ->whereNotIn('group', $this->manager->getConfig('exclude_groups'))
            ->orderBy('group')
            ->pluck('group', 'group')
            ->all();

        $rows = Translation::ofSite()->where('group', $group)->orderBy('key')->get();

        $translations = [];

        foreach ($rows as $translation) {
            $translations[$translation->key][$translation->locale] = $translation;
        }

        return view('translation-manager::index')
            ->with('translations', $translations)
            ->with('locales', $this->manager->getLocales())
            ->with('groups', ['' => 'Choose a group'] + $groups)
            ->with('group', $group)
            ->with('numTranslations', $rows->count())
            ->with('numChanged', $rows->where('status', Translation::STATUS_CHANGED)->count())
            ->with('editUrl', $group ? action([self::class, 'postEdit'], [$group]) : null)
            ->with('deleteEnabled', (bool) $this->manager->getConfig('delete_enabled'));
    }

    public function getView($group = null): View
    {
        return $this->getIndex($group);
    }

    public function postAdd(Request $request, $group): RedirectResponse
    {
        $this->guardGroup($group);

        $data = $request->validate(['keys' => ['required', 'string']]);

        foreach (preg_split('/\R/', $data['keys']) as $key) {
            $key = trim($key);

            if ($key !== '') {
                $this->manager->missingKey('*', $group, $key);
            }
        }

        return redirect()->back();
    }

    public function postEdit(Request $request, $group): array
    {
        $this->guardGroup($group);

        $data = $request->validate([
            'name' => ['required', 'string', 'regex:/^[^|]+\|.+$/s'],
            'value' => ['nullable', 'string'],
        ]);

        [$locale, $key] = explode('|', $data['name'], 2);

        abort_unless($this->manager->isValidLocale($locale), 422, 'Invalid locale.');

        $this->saveTranslation($group, $locale, $key, $data['value'] ?? null);

        return ['status' => 'ok'];
    }

    public function postDelete(Request $request, $group, $key): array
    {
        $this->guardGroup($group);

        abort_unless($this->manager->getConfig('delete_enabled'), 403, 'Deleting translations is disabled.');

        // Keys may contain characters such as "/" or "?" that do not survive in a URL,
        // so the web interface sends the key in the request body.
        $data = $request->validate(['key' => ['nullable', 'string']]);

        Translation::ofSite()
            ->where('group', $group)
            ->where('key', $data['key'] ?? $key)
            ->delete();

        return ['status' => 'ok'];
    }

    public function postImport(Request $request): array
    {
        $request->validate(['replace' => ['nullable', 'boolean']]);

        $counter = $this->manager->importTranslations($request->boolean('replace'));

        return ['status' => 'ok', 'counter' => $counter];
    }

    public function postFind(): array
    {
        return ['status' => 'ok', 'counter' => $this->manager->findTranslations()];
    }

    public function postPublish($group): array
    {
        if ($group !== '*') {
            $this->guardGroup($group);
        }

        $this->manager->exportTranslations($group);

        return ['status' => 'ok'];
    }

    public function postAddGroup(Request $request): RedirectResponse
    {
        $data = $request->validate(['new-group' => ['nullable', 'string']]);

        $group = $this->sanitizeFilename($data['new-group'] ?? '');

        if ($group === '') {
            return redirect()->back();
        }

        return redirect()->action([self::class, 'getView'], [$group]);
    }

    public function postAddLocale(Request $request): RedirectResponse
    {
        $data = $request->validate(['new-locale' => ['nullable', 'string']]);

        $locale = $this->sanitizeFilename($data['new-locale'] ?? '');

        if ($locale !== '' && $locale !== 'vendor' && ! in_array($locale, $this->manager->getLocales(), true)) {
            $this->manager->addLocale($locale);
        }

        return redirect()->back();
    }

    public function postRemoveLocale(Request $request): RedirectResponse
    {
        $data = $request->validate(['remove-locale' => ['required', 'array']]);

        foreach (array_keys($data['remove-locale']) as $locale) {
            $this->manager->removeLocale((string) $locale);
        }

        return redirect()->back();
    }

    /**
     * Fill the empty translations of a group using tanmuhittin/laravel-google-translate.
     */
    public function postTranslateMissing(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'base-locale' => ['required', 'string'],
            'new-locale' => ['required', 'string'],
            'file' => ['required', 'string'],
        ]);

        $group = $data['file'];
        $this->guardGroup($group);

        $locales = $this->manager->getLocales();
        $baseLocale = $data['base-locale'];
        $newLocale = $this->sanitizeFilename($data['new-locale']);

        if (! in_array($baseLocale, $locales, true)) {
            throw ValidationException::withMessages(['base-locale' => 'The base locale does not exist.']);
        }

        if (! in_array($newLocale, $locales, true)) {
            throw ValidationException::withMessages(['new-locale' => 'The target locale does not exist. Add it first.']);
        }

        if (! Str::hasMacro('apiTranslateWithAttributes')) {
            throw ValidationException::withMessages([
                'new-locale' => 'Auto translation requires the tanmuhittin/laravel-google-translate package. '
                    .'Install it with: composer require tanmuhittin/laravel-google-translate',
            ]);
        }

        $translated = Translation::ofTranslatedGroup($group, null)
            ->where('locale', $newLocale)
            ->pluck('key')
            ->flip();

        $sources = Translation::ofTranslatedGroup($group, null)->where('locale', $baseLocale)->get();

        foreach ($sources as $source) {
            if ($source->value === '' || $translated->has($source->key)) {
                continue;
            }

            $this->saveTranslation(
                $group,
                $newLocale,
                $source->key,
                Str::apiTranslateWithAttributes($source->value, $newLocale, $baseLocale)
            );
        }

        return redirect()->back();
    }

    protected function saveTranslation(string $group, string $locale, string $key, ?string $value): void
    {
        $translation = Translation::firstOrNew([
            'site_id' => null,
            'locale' => $locale,
            'group' => $group,
            'key' => $key,
        ]);

        $translation->value = $value === '' ? null : $value;
        $translation->status = Translation::STATUS_CHANGED;
        $translation->save();
    }

    protected function guardGroup($group): void
    {
        abort_unless($this->manager->isValidGroup($group), 422, 'Invalid translation group.');

        abort_if(
            in_array($group, $this->manager->getConfig('exclude_groups'), true),
            403,
            'This translation group is excluded.'
        );
    }

    protected function sanitizeFilename($input): string
    {
        return str_replace(
            ['<', '>', '%', '/', '\\', '.', ' ', '"', "'", '#', '?', '|', "\0"],
            '',
            Str::ascii(trim((string) $input))
        );
    }
}
