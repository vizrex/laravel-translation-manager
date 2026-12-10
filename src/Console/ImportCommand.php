<?php

namespace Barryvdh\TranslationManager\Console;

use Barryvdh\TranslationManager\Manager;
use Illuminate\Console\Command;
use InvalidArgumentException;

class ImportCommand extends Command
{
    protected $signature = 'translations:import
        {path? : Language directory to import from (defaults to the application lang directory)}
        {siteId? : Site to store the translations under}
        {--R|replace : Replace existing translations with the values from the files}';

    protected $description = 'Import translations from the language files into the database';

    public function __construct(protected Manager $manager)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        try {
            $counter = $this->manager->importTranslations(
                (bool) $this->option('replace'),
                $this->argument('path'),
                $this->argument('siteId')
            );
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Done importing, processed {$counter} items!");

        return self::SUCCESS;
    }
}
