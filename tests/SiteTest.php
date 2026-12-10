<?php

namespace Barryvdh\TranslationManager\Tests;

use Barryvdh\TranslationManager\Models\Translation;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class SiteTest extends TestCase
{
    public function test_the_migrations_add_an_optional_site_column(): void
    {
        $this->assertTrue(Schema::hasColumn('ltm_translations', 'site_id'));
        $this->assertNull($this->addTranslation('a', 'A')->fresh()->site_id);
    }

    public function test_the_site_migration_can_be_run_when_the_column_already_exists(): void
    {
        $migration = require __DIR__.'/../database/migrations/2026_12_11_000000_add_site_id_to_translations_table.php';

        $migration->up();
        $this->assertTrue(Schema::hasColumn('ltm_translations', 'site_id'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('ltm_translations', 'site_id'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('ltm_translations', 'site_id'));
    }

    public function test_a_custom_path_is_imported_for_a_site(): void
    {
        $this->writePhp('lang/en/messages.php', ['title' => 'Default']);
        $this->writePhp('site/en/messages.php', ['title' => 'Site five']);
        $this->writePhp('site/vendor/shop/en/cart.php', ['empty' => 'Empty']);
        $this->writeFile('site/en.json', json_encode(['Hello' => 'Hello from five']));

        $this->manager()->importTranslations();
        $this->assertSame(3, $this->manager()->importTranslations(false, $this->root.'/site', 5));

        $this->assertSame('Default', $this->valueOf('title'));
        $this->assertSame('Site five', $this->valueOf('title', siteId: '5'));
        $this->assertSame('Empty', $this->valueOf('empty', 'vendor/shop/cart', siteId: '5'));
        $this->assertSame('Hello from five', $this->valueOf('Hello', '_json', siteId: '5'));
        $this->assertNull($this->valueOf('Hello', '_json'));
    }

    public function test_a_custom_path_and_a_site_work_independently(): void
    {
        $this->writePhp('custom/en/messages.php', ['from' => 'custom']);
        $this->writePhp('lang/en/other.php', ['from' => 'default']);

        $this->manager()->importTranslations(false, $this->root.'/custom');
        $this->manager()->importTranslations(false, null, 'blue');

        $this->assertSame('custom', $this->valueOf('from'));
        $this->assertSame('default', $this->valueOf('from', 'other', siteId: 'blue'));
    }

    public function test_each_export_only_contains_its_own_site(): void
    {
        $this->addTranslation('title', 'Default');
        $this->addTranslation('title', 'Five', siteId: '5');
        $this->addTranslation('title', 'Six', siteId: '6');
        $this->addTranslation('Hello', 'Default hello', '_json');
        $this->addTranslation('Hello', 'Five hello', '_json', siteId: '5');

        $this->manager()->exportAllTranslations();
        $this->manager()->exportAllTranslations($this->root.'/five', 5);
        $this->manager()->exportTranslations('messages', $this->root.'/six', 6);

        $this->assertSame(['title' => 'Default'], $this->readPhp('lang/en/messages.php'));
        $this->assertSame(['Hello' => 'Default hello'], $this->readJson('lang/en.json'));
        $this->assertSame(['title' => 'Five'], $this->readPhp('five/en/messages.php'));
        $this->assertSame(['Hello' => 'Five hello'], $this->readJson('five/en.json'));
        $this->assertSame(['title' => 'Six'], $this->readPhp('six/en/messages.php'));
    }

    public function test_exporting_one_site_leaves_the_status_of_others(): void
    {
        $default = $this->addTranslation('title', 'Default');
        $site = $this->addTranslation('title', 'Five', siteId: '5');
        Translation::query()->update(['status' => Translation::STATUS_CHANGED]);

        $this->manager()->exportTranslations('messages', $this->root.'/five', '5');

        $this->assertSame(Translation::STATUS_CHANGED, (int) $default->fresh()->status);
        $this->assertSame(Translation::STATUS_SAVED, (int) $site->fresh()->status);
    }

    public function test_removing_a_locale_keeps_the_rows_of_sites(): void
    {
        $this->addTranslation('title', 'Default', locale: 'nl');
        $this->addTranslation('title', 'Five', locale: 'nl', siteId: '5');

        $this->manager()->removeLocale('nl');

        $this->assertNull($this->valueOf('title', locale: 'nl'));
        $this->assertSame('Five', $this->valueOf('title', locale: 'nl', siteId: '5'));
    }

    public function test_a_custom_path_that_does_not_exist_is_reported(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->manager()->importTranslations(false, $this->root.'/nowhere');
    }
}
