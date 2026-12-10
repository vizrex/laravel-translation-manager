<?php

namespace Barryvdh\TranslationManager\Tests;

use Barryvdh\TranslationManager\Models\Translation;

class CommandTest extends TestCase
{
    public function test_import(): void
    {
        $this->writePhp('lang/en/messages.php', ['title' => 'From file']);

        $this->artisan('translations:import')
            ->expectsOutput('Done importing, processed 1 items!')
            ->assertSuccessful();

        $this->assertSame('From file', $this->valueOf('title'));
    }

    public function test_import_replace(): void
    {
        $this->writePhp('lang/en/messages.php', ['title' => 'From file']);
        $this->addTranslation('title', 'From database');

        $this->artisan('translations:import')->assertSuccessful();
        $this->assertSame('From database', $this->valueOf('title'));

        $this->artisan('translations:import -R')->assertSuccessful();
        $this->assertSame('From file', $this->valueOf('title'));

        Translation::query()->update(['value' => 'From database']);

        $this->artisan('translations:import', ['--replace' => true])->assertSuccessful();
        $this->assertSame('From file', $this->valueOf('title'));
    }

    public function test_import_with_a_path_and_a_site(): void
    {
        $this->writePhp('custom/en/messages.php', ['title' => 'Custom']);

        $this->artisan('translations:import', ['path' => $this->root.'/custom', 'siteId' => '5'])->assertSuccessful();
        $this->assertSame('Custom', $this->valueOf('title', siteId: '5'));

        $this->artisan('translations:import', ['path' => $this->root.'/custom'])->assertSuccessful();
        $this->assertSame('Custom', $this->valueOf('title'));
    }

    public function test_import_fails_for_a_missing_path(): void
    {
        $this->artisan('translations:import', ['path' => $this->root.'/nowhere'])->assertFailed();
    }

    public function test_export_one_group(): void
    {
        $this->addTranslation('title', 'Title');

        $this->artisan('translations:export messages')
            ->expectsOutput('Done writing language files for the messages group')
            ->assertSuccessful();

        $this->assertSame(['title' => 'Title'], $this->readPhp('lang/en/messages.php'));
    }

    public function test_export_json(): void
    {
        $this->addTranslation('Hello', 'Hello', '_json');

        foreach (['--json', '-J', '_json'] as $argument) {
            $this->artisan("translations:export {$argument}")->assertSuccessful();

            $this->assertSame(['Hello' => 'Hello'], $this->readJson('lang/en.json'));
            unlink($this->root.'/lang/en.json');
        }
    }

    public function test_export_all(): void
    {
        $this->addTranslation('title', 'Title');
        $this->addTranslation('Hello', 'Hello', '_json');

        foreach (['--all', '-A', '"*"'] as $argument) {
            $this->artisan("translations:export {$argument}")->assertSuccessful();

            $this->assertSame(['title' => 'Title'], $this->readPhp('lang/en/messages.php'));
            $this->assertSame(['Hello' => 'Hello'], $this->readJson('lang/en.json'));
            unlink($this->root.'/lang/en/messages.php');
            unlink($this->root.'/lang/en.json');
        }
    }

    public function test_export_to_a_path_for_a_site(): void
    {
        $this->addTranslation('title', 'Five', siteId: '5');
        $this->addTranslation('Hello', 'Five', '_json', siteId: '5');
        $out = $this->root.'/five';

        $this->artisan('translations:export', ['group' => 'messages', 'path' => $out, 'siteId' => '5'])->assertSuccessful();
        $this->assertSame(['title' => 'Five'], $this->readPhp('five/en/messages.php'));

        $this->artisan('translations:export', ['group' => '', 'path' => $out, 'siteId' => '5', '--json' => true])->assertSuccessful();
        $this->assertSame(['Hello' => 'Five'], $this->readJson('five/en.json'));

        unlink($out.'/en/messages.php');
        $this->artisan('translations:export', ['group' => '*', 'path' => $out, 'siteId' => '5'])->assertSuccessful();
        $this->assertSame(['title' => 'Five'], $this->readPhp('five/en/messages.php'));
    }

    public function test_export_rejects_invalid_arguments(): void
    {
        $this->artisan('translations:export')->assertFailed();
        $this->artisan('translations:export messages --json')->assertFailed();
        $this->artisan('translations:export messages --all')->assertFailed();
        $this->artisan('translations:export --json --all')->assertFailed();
        $this->artisan('translations:export ../outside')->assertFailed();
    }

    public function test_export_reports_excluded_groups(): void
    {
        $this->configure('exclude_groups', ['messages']);
        $this->addTranslation('title', 'Title');

        $this->artisan('translations:export messages')
            ->expectsOutputToContain('excluded')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($this->root.'/lang/en/messages.php');
    }

    public function test_find(): void
    {
        $this->writeFile('app/page.php', "<?php __('messages.title');");
        $this->app->setBasePath($this->root.'/app');

        $this->artisan('translations:find')
            ->expectsOutput('Done searching, found 1 translation keys!')
            ->assertSuccessful();
    }

    public function test_clean_deletes_only_empty_translations(): void
    {
        $this->addTranslation('empty', null);
        $this->addTranslation('filled', 'Filled');

        $this->artisan('translations:clean')->assertSuccessful();

        $this->assertSame(['filled'], Translation::pluck('key')->all());
    }

    public function test_reset_deletes_everything(): void
    {
        $this->addTranslation('a', 'A');
        $this->addTranslation('b', 'B', siteId: '5');

        $this->artisan('translations:reset')->assertSuccessful();

        $this->assertSame(0, Translation::count());
    }
}
