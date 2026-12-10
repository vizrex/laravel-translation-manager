<?php

namespace Barryvdh\TranslationManager;

use Illuminate\Translation\Translator as LaravelTranslator;

class Translator extends LaravelTranslator
{
    protected ?Manager $manager = null;

    /**
     * Get the translation for the given key, recording it when it is missing.
     *
     * @param  string  $key
     * @param  string|null  $locale
     * @param  bool  $fallback
     * @return string|array
     */
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        // Look up without the fallback locale first, to detect missing keys.
        $result = parent::get($key, $replace, $locale, false);

        if ($result !== $key) {
            return $result;
        }

        $this->notifyMissingKey($key);

        return parent::get($key, $replace, $locale, $fallback);
    }

    public function setTranslationManager(Manager $manager): void
    {
        $this->manager = $manager;
    }

    protected function notifyMissingKey($key): void
    {
        [$namespace, $group, $item] = $this->parseKey($key);

        if ($this->manager && $namespace === '*' && $group && $item) {
            $this->manager->missingKey($namespace, $group, $item);
        }
    }
}
