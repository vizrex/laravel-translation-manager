<?php

namespace Barryvdh\TranslationManager\Console;

use Barryvdh\TranslationManager\Manager;
use Illuminate\Console\Command;

class ResetCommand extends Command
{
    protected $signature = 'translations:reset';

    protected $description = 'Delete all translations from the database';

    public function __construct(protected Manager $manager)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->manager->truncateTranslations();

        $this->info('All translations are deleted');

        return self::SUCCESS;
    }
}
