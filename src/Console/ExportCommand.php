<?php

namespace Barryvdh\TranslationManager\Console;

use Barryvdh\TranslationManager\Manager;
use Illuminate\Console\Command;
use InvalidArgumentException;

class ExportCommand extends Command
{
    protected $signature = 'translations:export
        {group? : Group to export, "*" for all, "_json" for the JSON translations}
        {path? : Language directory to write to (defaults to the application lang directory)}
        {siteId? : Only export the translations of this site}
        {--J|json : Export the JSON translations}
        {--A|all : Export all groups}';

    protected $description = 'Export translations from the database to language files';

    public function __construct(protected Manager $manager)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $group = (string) $this->argument('group');
        $json = (bool) $this->option('json');
        $all = (bool) $this->option('all');

        if ($json && $all) {
            $this->error('Use either --json or --all, not both.');

            return self::FAILURE;
        }

        if ($json) {
            if ($group !== '' && $group !== Manager::JSON_GROUP) {
                $this->error('You cannot use both a group argument and the --json option.');

                return self::FAILURE;
            }

            $group = Manager::JSON_GROUP;
        }

        if ($all) {
            if ($group !== '' && $group !== '*') {
                $this->error('You cannot use both a group argument and the --all option.');

                return self::FAILURE;
            }

            $group = '*';
        }

        if ($group === '') {
            $this->error('Specify a group, or use the --json or --all option.');

            return self::FAILURE;
        }

        if (in_array($group, $this->manager->getConfig('exclude_groups'), true)) {
            $this->warn("The group {$group} is excluded in the configuration, nothing was exported.");

            return self::SUCCESS;
        }

        try {
            $this->manager->exportTranslations($group, $this->argument('path'), $this->argument('siteId'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(match ($group) {
            '*' => 'Done writing language files for all groups',
            Manager::JSON_GROUP => 'Done writing JSON language files',
            default => "Done writing language files for the {$group} group",
        });

        return self::SUCCESS;
    }
}
