<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class Restore extends Command
{
    protected $signature = 'cloth:restore {file : The backup .zip file} {--yes : Do not ask}';

    protected $description = 'Replace all data with the contents of a backup';

    public function handle(BackupService $backups): int
    {
        if (! is_file($this->argument('file'))) {
            $this->error('File not found.');

            return self::FAILURE;
        }
        if (! $this->option('yes') && ! $this->confirm('This replaces ALL data now in the system. Continue?')) {
            return self::FAILURE;
        }
        $this->info('First saving the present data...');
        $this->line($backups->make('before-restore')['file']);
        $backups->restore($this->argument('file'));
        $this->info('Backup restored.');

        return self::SUCCESS;
    }
}
