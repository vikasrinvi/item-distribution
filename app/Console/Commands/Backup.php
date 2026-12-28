<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class Backup extends Command
{
    protected $signature = 'cloth:backup {why=manual : A word for the file name}';

    protected $description = 'Make a backup now';

    public function handle(BackupService $backups): int
    {
        $made = $backups->make(preg_replace('/[^a-z-]/', '', $this->argument('why')) ?: 'manual');
        $this->info('Backup made: '.$made['file']);
        $made['warning'] && $this->warn(__(...$made['warning']));

        return self::SUCCESS;
    }
}
