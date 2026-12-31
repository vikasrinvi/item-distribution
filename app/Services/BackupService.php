<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/** Backups are plain zip files that need no MySQL tools to make or to restore. */
class BackupService
{
    /** Parents come before children, so a restore can insert in this order. */
    private const TABLES = ['roles', 'role_permissions', 'users', 'settings', 'item_categories', 'items', 'financial_years', 'item_rates', 'item_prices', 'item_price_logs', 'suppliers', 'destinations', 'people', 'departments', 'department_item', 'department_user', 'item_user', 'vehicles', 'drivers', 'saved_reports', 'receipts', 'receipt_lines', 'issues', 'issue_lines', 'stock_corrections', 'stock_movements', 'import_batches', 'import_rows', 'activity_log', 'photos', 'chats', 'chat_messages'];

    private const KEEP_DAYS = 30;

    public function folder(): string
    {
        $dir = storage_path('app/backups');
        is_dir($dir) || mkdir($dir, 0775, true);

        return $dir;
    }

    /** @return array{file: string, warning: ?array} */
    public function make(string $why = 'manual'): array
    {
        $file = $this->folder().'/backup-'.now()->format('Y-m-d-His').'-'.$why.'.zip';
        $zip = new ZipArchive();
        if ($zip->open($file.'.part', ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot write the backup file.');
        }
        $tmp = [];
        DB::transaction(function () use ($zip, &$tmp) {
            // During an update the new tables do not exist yet.
            foreach (array_filter(self::TABLES, fn ($t) => Schema::hasTable($t)) as $table) {
                $tmp[] = $path = tempnam(sys_get_temp_dir(), 'bkp');
                $h = fopen($path, 'w');
                $key = $table === 'settings' ? 'key' : 'id';
                DB::table($table)->orderBy($key)->chunk(1000, function ($rows) use ($h) {
                    foreach ($rows as $r) {
                        fwrite($h, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
                    }
                });
                fclose($h);
                $zip->addFile($path, "tables/$table.jsonl");
            }
        });
        foreach (glob(storage_path('app/attachments/*')) ?: [] as $a) {
            $zip->addFile($a, 'attachments/'.basename($a));
        }
        $zip->addFromString('about.json', json_encode(['made_at' => now()->toIso8601String(), 'version' => config('app.version')]));
        $ok = $zip->close();
        array_map('unlink', $tmp);
        if (! $ok || ! rename($file.'.part', $file)) {
            throw new RuntimeException('Cannot finish the backup file.');
        }
        $this->removeOld($this->folder());

        return ['file' => $file, 'warning' => $this->copyToSecondDrive($file)];
    }

    /** The warning is kept as text and values, and translated when it is shown. */
    private function copyToSecondDrive(string $file): ?array
    {
        $dir = Setting::get('backup_path');
        if (! $dir) {
            return ['Backup is only on this computer. Set a second backup folder in Settings.', []];
        }
        if (! is_dir($dir) || ! @copy($file, rtrim($dir, '/\\').DIRECTORY_SEPARATOR.basename($file))) {
            return ['Backup could not be copied to :folder. Check that the drive is connected.', ['folder' => $dir]];
        }
        $this->removeOld($dir);

        return null;
    }

    private function removeOld(string $dir): void
    {
        foreach (glob(rtrim($dir, '/\\').'/backup-*.zip') ?: [] as $f) {
            if (filemtime($f) < now()->subDays(self::KEEP_DAYS)->getTimestamp()) {
                @unlink($f);
            }
        }
    }

    public function list(): array
    {
        $files = glob($this->folder().'/backup-*.zip') ?: [];
        rsort($files);

        return $files;
    }

    public function madeToday(): bool
    {
        return (bool) glob($this->folder().'/backup-'.now()->format('Y-m-d').'-*.zip');
    }

    /** Replaces everything in the database with the contents of the backup. */
    public function restore(string $file): void
    {
        $zip = new ZipArchive();
        if ($zip->open($file) !== true || $zip->locateName('tables/users.jsonl') === false) {
            throw new RuntimeException('This is not a backup file of this system.');
        }
        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($zip) {
                // A backup from version 1 has no roles or departments; the present ones are kept.
                $tables = array_values(array_filter(self::TABLES, fn ($t) => $zip->locateName("tables/$t.jsonl") !== false));
                $old = ! in_array('roles', $tables, true);
                $roles = DB::table('roles')->whereNotNull('key')->pluck('id', 'key');
                if (! in_array('item_prices', $tables, true)) {
                    DB::table('item_price_logs')->delete();
                    DB::table('item_prices')->delete();
                }
                // What an older backup does not know belongs to other entries and users.
                foreach (array_diff(['photos', 'chats', 'chat_messages'], $tables) as $t) {
                    DB::table($t)->delete();
                }
                foreach (array_reverse($tables) as $table) {
                    DB::table($table)->delete();
                }
                foreach ($tables as $table) {
                    $h = $zip->getStream("tables/$table.jsonl");
                    $rows = [];
                    while (($line = fgets($h)) !== false) {
                        $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                        if ($old && $table === 'users') {
                            $row['role_id'] = $roles[$row['role']] ?? $roles['viewer'];
                            unset($row['role']);
                        }
                        $rows[] = $row;
                        if (count($rows) === 200) {
                            DB::table($table)->insert($rows);
                            $rows = [];
                        }
                    }
                    $rows && DB::table($table)->insert($rows);
                }
                $old && \App\Models\Department::fillEntries();
                if (! in_array('item_prices', $tables, true)) {
                    // Up to version 2.4 there was one rate per financial year.
                    Prices::fromYearRates();
                }
                Vouchers::fill();
                // Up to version 3.2 an entry had one file.
                \App\Models\Photo::fromAttachments();
                // Backups up to version 3.1 have the earlier departments.
                \App\Support\Tabs::apply();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        $dir = storage_path('app/attachments');
        is_dir($dir) || mkdir($dir, 0775, true);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (str_starts_with($n, 'attachments/') && basename($n) !== '') {
                file_put_contents($dir.'/'.basename($n), $zip->getFromIndex($i));
            }
        }
        $zip->close();
    }
}
