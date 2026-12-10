<?php

namespace Barryvdh\TranslationManager\Tests;

use Barryvdh\TranslationManager\Manager;
use Barryvdh\TranslationManager\ManagerServiceProvider;
use Barryvdh\TranslationManager\Models\Translation;
use Illuminate\Filesystem\Filesystem;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    /** Temporary directory holding the language and storage directories of a test. */
    protected string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/ltm-tests-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/lang', 0777, true);
        mkdir($this->root.'/storage', 0777, true);

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        (new Filesystem)->deleteDirectory($this->root);
    }

    protected function getPackageProviders($app)
    {
        return [ManagerServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app->useLangPath($this->root.'/lang');
        $app->useStoragePath($this->root.'/storage');

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('app.locale', 'en');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }

    protected function defineDatabaseMigrations()
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function manager(): Manager
    {
        return $this->app->make(Manager::class);
    }

    /** Change configuration; must be called before the manager is resolved. */
    protected function configure(string $key, mixed $value): void
    {
        $this->app['config']->set('translation-manager.'.$key, $value);
    }

    protected function writeFile(string $path, string $contents): void
    {
        $path = str_starts_with($path, '/') ? $path : $this->root.'/'.$path;

        (new Filesystem)->ensureDirectoryExists(dirname($path));
        file_put_contents($path, $contents);
    }

    protected function writePhp(string $path, array $translations): void
    {
        $this->writeFile($path, "<?php\n\nreturn ".var_export($translations, true).";\n");
    }

    protected function readPhp(string $path): array
    {
        return require $this->root.'/'.$path;
    }

    protected function readJson(string $path): array
    {
        return json_decode(file_get_contents($this->root.'/'.$path), true);
    }

    protected function addTranslation(string $key, ?string $value, string $group = 'messages', string $locale = 'en', ?string $siteId = null): Translation
    {
        return Translation::create([
            'site_id' => $siteId,
            'locale' => $locale,
            'group' => $group,
            'key' => $key,
            'value' => $value,
        ]);
    }

    protected function valueOf(string $key, string $group = 'messages', string $locale = 'en', ?string $siteId = null): ?string
    {
        return Translation::ofSite($siteId)->where(compact('group', 'locale', 'key'))->value('value');
    }
}
