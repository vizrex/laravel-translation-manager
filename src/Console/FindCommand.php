<?php

namespace Barryvdh\TranslationManager\Console;

use Barryvdh\TranslationManager\Manager;
use Illuminate\Console\Command;

class FindCommand extends Command
{
    protected $signature = 'translations:find';

    protected $description = 'Find translation keys in PHP, Twig and Vue files';

    public function __construct(protected Manager $manager)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $counter = $this->manager->findTranslations();

        $this->info("Done searching, found {$counter} translation keys!");

        return self::SUCCESS;
    }
}
