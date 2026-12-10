<?php

namespace Barryvdh\TranslationManager\Tests;

use Barryvdh\TranslationManager\Models\Translation;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Str;

class WebTest extends TestCase
{
    protected function tearDown(): void
    {
        Str::flushMacros();

        parent::tearDown();
    }

    private function signIn(): static
    {
        return $this->actingAs(new GenericUser(['id' => 1]));
    }

    public function test_guests_have_no_access(): void
    {
        $this->getJson('/translations')->assertUnauthorized();
        $this->postJson('/translations/publish/messages')->assertUnauthorized();
    }

    public function test_the_index_lists_groups_of_no_site(): void
    {
        $this->addTranslation('a', 'A', 'visible');
        $this->addTranslation('a', 'A', 'hidden', siteId: '5');
        $this->addTranslation('a', 'A', 'excluded');
        $this->configure('exclude_groups', ['excluded']);

        $this->signIn()->get('/translations')
            ->assertOk()
            ->assertSee('Import groups')
            ->assertSee('value="visible"', false)
            ->assertDontSee('value="hidden"', false)
            ->assertDontSee('value="excluded"', false);
    }

    public function test_a_group_page_shows_its_translations(): void
    {
        $this->addTranslation('title', 'Default title');
        $this->addTranslation('title', 'Site title', siteId: '5');

        foreach (['/translations/view/messages', '/translations/messages'] as $url) {
            $this->signIn()->get($url)
                ->assertOk()
                ->assertSee('Default title')
                ->assertSee('Publish translations')
                ->assertDontSee('Site title');
        }
    }

    public function test_output_is_escaped(): void
    {
        $this->addTranslation('"><script>key()</script>', '<script>value()</script> &amp;');

        $this->signIn()->get('/translations/view/messages')
            ->assertOk()
            ->assertDontSee('<script>key()', false)
            ->assertDontSee('<script>value()', false)
            ->assertSee('&lt;script&gt;value()&lt;/script&gt; &amp;amp;', false);
    }

    public function test_the_group_name_in_the_url_is_escaped(): void
    {
        $this->signIn()->get('/translations/view/'.rawurlencode('"><img src=x onerror=alert(1)>'))
            ->assertOk()
            ->assertDontSee('<img src=x', false);
    }

    public function test_editing(): void
    {
        $this->addTranslation('title', 'Site title', siteId: '5');

        $this->signIn()->postJson('/translations/edit/messages', ['name' => 'en|title', 'value' => 'New'])
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);

        $this->assertSame('New', $this->valueOf('title'));
        $this->assertSame('Site title', $this->valueOf('title', siteId: '5'));

        $this->postJson('/translations/edit/messages', ['name' => 'en|title', 'value' => '0'])->assertOk();
        $this->assertSame('0', $this->valueOf('title'));

        $this->postJson('/translations/edit/messages', ['name' => 'en|title', 'value' => ''])->assertOk();
        $this->assertNull($this->valueOf('title'));
    }

    public function test_editing_validates_its_input(): void
    {
        $this->signIn();

        $this->postJson('/translations/edit/messages', [])->assertUnprocessable();
        $this->postJson('/translations/edit/messages', ['name' => 'no-separator'])->assertUnprocessable();
        $this->postJson('/translations/edit/messages', ['name' => '../x|key', 'value' => 'v'])->assertUnprocessable();
        $this->postJson('/translations/edit/a%5Cb', ['name' => 'en|key', 'value' => 'v'])->assertUnprocessable();

        $this->assertSame(0, Translation::count());
    }

    public function test_excluded_groups_cannot_be_changed(): void
    {
        $this->configure('exclude_groups', ['messages']);
        $this->addTranslation('title', 'Title');
        $this->signIn();

        $this->postJson('/translations/edit/messages', ['name' => 'en|title', 'value' => 'x'])->assertForbidden();
        $this->postJson('/translations/add/messages', ['keys' => 'x'])->assertForbidden();
        $this->postJson('/translations/delete/messages/title')->assertForbidden();
        $this->postJson('/translations/publish/messages')->assertForbidden();

        $this->assertSame('Title', $this->valueOf('title'));
    }

    public function test_adding_keys(): void
    {
        $this->signIn()->from('/translations/view/messages')
            ->post('/translations/add/messages', ['keys' => "one\r\n two \n\n0"])
            ->assertRedirect('/translations/view/messages');

        $this->assertSame(['0', 'one', 'two'], Translation::orderBy('key')->pluck('key')->all());
    }

    public function test_deleting(): void
    {
        $this->addTranslation('title', 'Default');
        $this->addTranslation('title', 'Five', siteId: '5');

        $this->signIn()->postJson('/translations/delete/messages/title')->assertOk();

        $this->assertNull($this->valueOf('title'));
        $this->assertSame('Five', $this->valueOf('title', siteId: '5'));
    }

    public function test_deleting_a_key_that_does_not_fit_in_a_url(): void
    {
        $this->addTranslation('Yes/No?', 'Value', '_json');
        $this->addTranslation('No?', 'Other', '_json');

        $this->signIn()->postJson('/translations/delete/_json/-', ['key' => 'Yes/No?'])->assertOk();

        $this->assertSame(['No?'], Translation::pluck('key')->all());
    }

    public function test_deleting_can_be_disabled(): void
    {
        $this->configure('delete_enabled', false);
        $this->addTranslation('title', 'Title');

        $this->signIn()->postJson('/translations/delete/messages/title')->assertForbidden();

        $this->assertSame('Title', $this->valueOf('title'));
    }

    public function test_importing(): void
    {
        $this->writePhp('lang/en/messages.php', ['title' => 'From file']);
        $this->addTranslation('title', 'From database');
        $this->signIn();

        $this->postJson('/translations/import', ['replace' => '0'])->assertExactJson(['status' => 'ok', 'counter' => 1]);
        $this->assertSame('From database', $this->valueOf('title'));

        $this->postJson('/translations/import', ['replace' => '1'])->assertOk();
        $this->assertSame('From file', $this->valueOf('title'));

        $this->postJson('/translations/import', ['replace' => 'maybe'])->assertUnprocessable();
    }

    public function test_finding(): void
    {
        $this->writeFile('app/page.php', "<?php __('messages.title');");
        $this->app->setBasePath($this->root.'/app');

        $this->signIn()->postJson('/translations/find')->assertExactJson(['status' => 'ok', 'counter' => 1]);
    }

    public function test_publishing(): void
    {
        $this->addTranslation('title', 'Title');
        $this->addTranslation('page', 'Page', 'admin/pages');
        $this->addTranslation('Hello', 'Hello', '_json');
        $this->addTranslation('title', 'Five', siteId: '5');
        $this->signIn();

        $this->postJson('/translations/publish/messages')->assertOk();
        $this->assertSame(['title' => 'Title'], $this->readPhp('lang/en/messages.php'));

        $this->postJson('/translations/publish/admin/pages')->assertOk();
        $this->assertSame(['page' => 'Page'], $this->readPhp('lang/en/admin/pages.php'));

        $this->postJson('/translations/publish/_json')->assertOk();
        $this->assertSame(['Hello' => 'Hello'], $this->readJson('lang/en.json'));

        unlink($this->root.'/lang/en/messages.php');
        $this->postJson('/translations/publish/*')->assertOk();
        $this->assertSame(['title' => 'Title'], $this->readPhp('lang/en/messages.php'));
    }

    public function test_publishing_rejects_path_traversal(): void
    {
        $this->addTranslation('key', 'value', '../../outside');

        $this->signIn()->postJson('/translations/publish/'.rawurlencode('a\\..\\b'))->assertUnprocessable();
        $this->postJson('/translations/publish/a//b')->assertUnprocessable();
        $this->postJson('/translations/publish/*')->assertOk();

        $this->assertFileDoesNotExist(dirname($this->root).'/outside.php');
        $this->assertSame([], glob($this->root.'/lang/*'));
    }

    public function test_adding_a_group(): void
    {
        $this->signIn()->post('/translations/groups/add', ['new-group' => '../new group'])
            ->assertRedirect('/translations/view/newgroup');

        $this->from('/translations')->post('/translations/groups/add', ['new-group' => ''])
            ->assertRedirect('/translations');
    }

    public function test_adding_and_removing_locales(): void
    {
        $this->signIn()->post('/translations/locales/add', ['new-locale' => '../pt_BR'])->assertRedirect();
        $this->assertDirectoryExists($this->root.'/lang/pt_BR');
        $this->assertDirectoryDoesNotExist($this->root.'/pt_BR');

        $this->addTranslation('title', 'Titulo', locale: 'pt_BR');

        $this->post('/translations/locales/remove', ['remove-locale' => ['pt_BR' => '1']])->assertRedirect();
        $this->assertSame(0, Translation::count());
        $this->assertSame(['en'], $this->manager()->getLocales());
    }

    public function test_removing_locales_validates_its_input(): void
    {
        $this->signIn()->postJson('/translations/locales/remove')->assertUnprocessable();
    }

    public function test_auto_translate_fills_only_missing_values(): void
    {
        mkdir($this->root.'/lang/nl');
        $this->addTranslation('a', 'Apple');
        $this->addTranslation('b', 'Banana');
        $this->addTranslation('b', 'Banaan', locale: 'nl');
        $this->addTranslation('c', null);

        Str::macro('apiTranslateWithAttributes', fn (string $text, string $locale, ?string $base = null) => "{$locale}:{$text}");

        $this->signIn()->post('/translations/translate-missing', ['base-locale' => 'en', 'new-locale' => 'nl', 'file' => 'messages'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('nl:Apple', $this->valueOf('a', locale: 'nl'));
        $this->assertSame('Banaan', $this->valueOf('b', locale: 'nl'));
        $this->assertNull($this->valueOf('c', locale: 'nl'));
    }

    public function test_auto_translate_explains_a_missing_package(): void
    {
        mkdir($this->root.'/lang/nl');

        $this->signIn()->postJson('/translations/translate-missing', ['base-locale' => 'en', 'new-locale' => 'nl', 'file' => 'messages'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['new-locale' => 'tanmuhittin/laravel-google-translate']);
    }

    public function test_auto_translate_validates_its_input(): void
    {
        $this->signIn();

        $this->postJson('/translations/translate-missing')->assertUnprocessable();
        $this->postJson('/translations/translate-missing', ['base-locale' => 'xx', 'new-locale' => 'en', 'file' => 'messages'])
            ->assertJsonValidationErrors('base-locale');
        $this->postJson('/translations/translate-missing', ['base-locale' => 'en', 'new-locale' => '../xx', 'file' => 'messages'])
            ->assertJsonValidationErrors('new-locale');
        $this->postJson('/translations/translate-missing', ['base-locale' => 'en', 'new-locale' => 'en', 'file' => '../x'])
            ->assertUnprocessable();
    }
}
