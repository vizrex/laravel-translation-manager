<?php

namespace Barryvdh\TranslationManager\Tests;

use Barryvdh\TranslationManager\Models\Translation;
use Barryvdh\TranslationManager\TranslationServiceProvider;
use Barryvdh\TranslationManager\Translator;

class FindTest extends TestCase
{
    public function test_it_finds_group_keys_and_strings(): void
    {
        $this->writeFile('src/page.php', <<<'PHP'
            <?php
            echo __('messages.welcome');
            echo trans("admin/users.title");
            echo trans_choice('messages.apples', 2);
            echo Lang::get('messages.lang');
            echo __('Hello world');
            echo __('It\'s done');
            echo __("Say \"hi\" now");
            echo __('messages.welcome');
            $object->trans('ignored.method');
            PHP);
        $this->writeFile('src/view.blade.php', "<p>@lang('messages.blade')</p>");
        $this->writeFile('src/app.vue', "<span>{{ \$trans.get('js.button') }}</span>");
        $this->writeFile('src/node_modules/lib.php', "<?php __('ignored.node');");
        $this->writeFile('src/vendor/lib.php', "<?php __('ignored.vendor');");

        $this->assertSame(9, $this->manager()->findTranslations($this->root.'/src'));

        $found = Translation::all()->map(fn ($t) => $t->group.'|'.$t->key)->sort()->values()->all();

        $this->assertSame([
            '_json|Hello world',
            '_json|It\'s done',
            '_json|Say "hi" now',
            'admin/users|title',
            'js|button',
            'messages|apples',
            'messages|blade',
            'messages|lang',
            'messages|welcome',
        ], $found);
    }

    public function test_found_keys_are_added_even_when_a_site_has_them(): void
    {
        $this->addTranslation('welcome', 'Five', siteId: '5');
        $this->writeFile('src/page.php', "<?php __('messages.welcome');");

        $this->manager()->findTranslations($this->root.'/src');

        $this->assertSame(1, Translation::ofSite()->count());
        $this->assertSame(2, Translation::count());
    }

    public function test_the_translator_records_missing_keys(): void
    {
        $this->app->forgetInstance('translator');
        (new TranslationServiceProvider($this->app))->register();

        $translator = $this->app->make('translator');

        $this->assertInstanceOf(Translator::class, $translator);
        $this->assertSame('messages.unknown', $translator->get('messages.unknown'));
        $this->assertSame(1, Translation::where(['group' => 'messages', 'key' => 'unknown'])->count());
    }
}
