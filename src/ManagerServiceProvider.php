<?php

namespace Barryvdh\TranslationManager;

use Illuminate\Support\ServiceProvider;

class ManagerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/translation-manager.php', 'translation-manager');

        $this->app->singleton('translation-manager', fn ($app) => $app->make(Manager::class));
    }

    public function boot(): void
    {
        $viewPath = __DIR__.'/../resources/views';

        $this->loadViewsFrom($viewPath, 'translation-manager');
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        $this->publishes([__DIR__.'/../config/translation-manager.php' => config_path('translation-manager.php')], 'config');
        $this->publishes([$viewPath => resource_path('views/vendor/translation-manager')], 'views');
        $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'migrations');

        $this->commands([
            Console\CleanCommand::class,
            Console\ExportCommand::class,
            Console\FindCommand::class,
            Console\ImportCommand::class,
            Console\ResetCommand::class,
        ]);
    }
}
