<?php

namespace Barryvdh\TranslationManager\Console;

use Barryvdh\TranslationManager\Manager;
use Illuminate\Console\Command;

class CleanCommand extends Command
{
    protected $signature = 'translations:clean';

    protected $description = 'Delete translations that have no value';

    public function __construct(protected Manager $manager)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->manager->cleanTranslations();

        $this->info('Done cleaning translations');

        return self::SUCCESS;
    }
}
