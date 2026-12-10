<?php

namespace Barryvdh\TranslationManager\Tests;

use Barryvdh\TranslationManager\Events\TranslationsExportedEvent;
use Barryvdh\TranslationManager\Models\Translation;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

class ImportExportTest extends TestCase
{
    public function test_php_files_survive_a_round_trip(): void
    {
        $messages = ['welcome' => 'Welcome', 'nested' => ['bye' => 'Bye'], 'zero' => '0', 'A sentence.' => 'Yes.'];
        $this->writePhp('lang/en/messages.php', $messages);

        $this->assertSame(4, $this->manager()->importTranslations());
        unlink($this->root.'/lang/en/messages.php');

        $this->manager()->exportTranslations('messages');

        $this->assertEquals($messages, $this->readPhp('lang/en/messages.php'));
        $this->assertSame(0, Translation::where('status', Translation::STATUS_CHANGED)->count());
    }

    public function test_nested_groups_are_imported_and_exported(): void
    {
        $this->writePhp('lang/en/admin/users/list.php', ['title' => 'Users']);

        $this->manager()->importTranslations();
        $this->assertSame('Users', $this->valueOf('title', 'admin/users/list'));
        unlink($this->root.'/lang/en/admin/users/list.php');

        $this->manager()->exportTranslations('admin/users/list');

        $this->assertSame(['title' => 'Users'], $this->readPhp('lang/en/admin/users/list.php'));
    }

    public function test_vendor_files_keep_their_file_names(): void
    {
        $this->writePhp('lang/vendor/shop/en/messages.php', ['cart' => 'Cart']);
        $this->writePhp('lang/vendor/shop/en/validation.php', ['required' => 'Required']);
        $this->writePhp('lang/vendor/blog/nl/posts.php', ['title' => 'Berichten']);

        $this->assertSame(3, $this->manager()->importTranslations());
        $this->assertSame('Cart', $this->valueOf('cart', 'vendor/shop/messages'));
        $this->assertSame('Berichten', $this->valueOf('title', 'vendor/blog/posts', 'nl'));

        (new Filesystem)->deleteDirectory($this->root.'/lang/vendor');
        $this->manager()->exportAllTranslations();

        $this->assertSame(['cart' => 'Cart'], $this->readPhp('lang/vendor/shop/en/messages.php'));
        $this->assertSame(['required' => 'Required'], $this->readPhp('lang/vendor/shop/en/validation.php'));
        $this->assertSame(['title' => 'Berichten'], $this->readPhp('lang/vendor/blog/nl/posts.php'));
    }

    public function test_vendor_groups_from_earlier_versions_export_to_messages_php(): void
    {
        $this->addTranslation('cart', 'Cart', 'vendor/shop');

        $this->manager()->exportTranslations('vendor/shop');

        $this->assertSame(['cart' => 'Cart'], $this->readPhp('lang/vendor/shop/en/messages.php'));
    }

    public function test_json_files_survive_a_round_trip(): void
    {
        $strings = ['Hello world' => 'Hallo wereld', 'Version 2.0' => 'Versie 2.0'];
        $this->writeFile('lang/nl.json', json_encode($strings));

        $this->assertSame(2, $this->manager()->importTranslations());
        unlink($this->root.'/lang/nl.json');

        $this->manager()->exportTranslations(null, null, null, true);

        $this->assertSame($strings, $this->readJson('lang/nl.json'));
        $this->assertFileDoesNotExist($this->root.'/lang/1');
    }

    public function test_json_files_are_counted_once_when_vendor_files_exist(): void
    {
        $this->writeFile('lang/en.json', json_encode(['Hi' => 'Hi']));
        $this->writePhp('lang/vendor/a/en/x.php', ['k' => 'v']);
        $this->writePhp('lang/vendor/b/en/x.php', ['k' => 'v']);

        $this->assertSame(3, $this->manager()->importTranslations());
    }

    public function test_existing_values_are_only_overwritten_with_replace(): void
    {
        $this->writePhp('lang/en/messages.php', ['welcome' => 'From file', 'zero' => 'From file']);
        $this->addTranslation('welcome', 'From database');
        $this->addTranslation('zero', '0');

        $this->manager()->importTranslations();
        $this->assertSame('From database', $this->valueOf('welcome'));
        $this->assertSame('0', $this->valueOf('zero'));

        $this->manager()->importTranslations(true);
        $this->assertSame('From file', $this->valueOf('welcome'));
        $this->assertSame('From file', $this->valueOf('zero'));
    }

    public function test_excluded_groups_are_neither_imported_nor_exported(): void
    {
        $this->configure('exclude_groups', ['validation']);
        $this->writePhp('lang/en/validation.php', ['required' => 'Required']);

        $this->assertSame(0, $this->manager()->importTranslations());

        $this->addTranslation('required', 'Changed', 'validation');
        $this->manager()->exportAllTranslations();

        $this->assertSame(['required' => 'Required'], $this->readPhp('lang/en/validation.php'));
    }

    public function test_keys_are_sorted_when_configured(): void
    {
        $this->configure('sort_keys', true);
        $this->addTranslation('b', 'B');
        $this->addTranslation('a', 'A');

        $this->manager()->exportTranslations('messages');

        $this->assertSame(['a', 'b'], array_keys($this->readPhp('lang/en/messages.php')));
    }

    public function test_a_missing_language_directory_imports_nothing(): void
    {
        rmdir($this->root.'/lang');

        $this->assertSame(0, $this->manager()->importTranslations());
        $this->assertSame(['en'], $this->manager()->getLocales());
    }

    public function test_exporting_dispatches_an_event_once(): void
    {
        Event::fake([TranslationsExportedEvent::class]);
        $this->addTranslation('a', 'A');
        $this->addTranslation('b', 'B', 'other');

        $this->manager()->exportAllTranslations();

        Event::assertDispatchedTimes(TranslationsExportedEvent::class, 1);
    }

    public function test_group_names_cannot_leave_the_language_directory(): void
    {
        foreach (['../outside', 'a/../../outside', '/etc/outside', 'a\\..\\outside', 'a//b'] as $group) {
            $this->addTranslation('key', 'value', $group);

            try {
                $this->manager()->exportTranslations($group);
                $this->fail("Group [{$group}] was accepted.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->manager()->exportAllTranslations();

        $this->assertFileDoesNotExist($this->root.'/outside.php');
        $this->assertSame([], glob($this->root.'/lang/*'));
    }

    public function test_locales_cannot_leave_the_language_directory(): void
    {
        $this->addTranslation('key', 'value', 'messages', '../outside');
        $this->addTranslation('Hi', 'Hi', '_json', '../outside');

        $this->manager()->exportAllTranslations();

        $this->assertFileDoesNotExist($this->root.'/outside/messages.php');
        $this->assertFileDoesNotExist($this->root.'/outside.json');

        $this->expectException(InvalidArgumentException::class);
        $this->manager()->addLocale('../outside');
    }

    public function test_ignored_locales_stay_ignored_after_another_is_restored(): void
    {
        $this->manager()->removeLocale('de');
        $this->manager()->removeLocale('fr');
        $this->manager()->addLocale('de');

        mkdir($this->root.'/lang/fr');

        $this->assertSame(['de', 'en'], $this->manager()->getLocales());
    }
}
