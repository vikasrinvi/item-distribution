<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\Issue;
use App\Models\Item;
use App\Services\BackupService;
use App\Services\Exporter;
use App\Services\Import\DateFixer;
use App\Services\Import\ImportService;
use App\Services\Import\Templates;
use App\Services\Prices;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\RegisterTestCase;

class ImportExportTest extends RegisterTestCase
{
    private function sheet(string $type, array $rows): UploadedFile
    {
        $t = Templates::table($type);
        array_map([$t, 'row'], $rows);
        $path = tempnam(sys_get_temp_dir(), 't').'.xlsx';
        (new Xlsx(app(Exporter::class)->workbook([$t], true)))->save($path);

        return new UploadedFile($path, "$type.xlsx", null, null, true);
    }

    private function import(string $type, UploadedFile $file): ImportBatch
    {
        $this->actingAs($this->admin)->post('/data/upload', ['type' => $type, 'file' => $file])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return ImportBatch::latest('id')->first();
    }

    public function test_entries_can_be_imported_in_hindi_or_english(): void
    {
        $this->app->setLocale('hi');
        $b = $this->import('receipts', $this->sheet('receipts', [
            ['date' => '2026-12-01', 'item' => 'साड़ी', 'quantity' => 50, 'supplier' => 'Naya Supplier'],
            ['date' => '2026-12-01', 'item' => 'Coat', 'quantity' => 5, 'supplier' => 'Naya Supplier'],
            ['date' => '2027-01-01', 'item' => 'Sari', 'quantity' => 5],
            ['date' => '2026-12-01', 'item' => 'Umbrella', 'quantity' => 5],
            ['date' => '2026-12-01', 'item' => 'Sari', 'quantity' => -5],
        ]));
        $this->assertSame(['check', 'check', 'error', 'error', 'error'], $b->rows()->orderBy('id')->pluck('level')->all());
        $this->get("/data/import/$b->id")->assertOk()->assertSee('Umbrella');
        $this->post("/data/import/$b->id/confirm")->assertSessionHas('done');
        $this->assertSame([50.0, 5.0], [$this->stock()->balance($this->item()->id), $this->stock()->balance($this->item('coat')->id)]);

        $b = $this->import('issues', $this->sheet('issues', [['date' => '2026-12-05', 'destination' => 'ललितपुर', 'item' => 'Sari', 'quantity' => 20]]));
        $this->post("/data/import/$b->id/confirm")->assertSessionHas('done');
        $this->assertSame(30.0, $this->stock()->balance($this->item()->id));
        $this->assertSame('Lalitpur', Issue::first()->destination->name_en);
        $this->assertSame(1, Issue::first()->gate_pass_no);
    }

    public function test_import_is_all_or_nothing(): void
    {
        $this->receive(10);
        $b = $this->import('issues', $this->sheet('issues', [['date' => '2026-12-05', 'destination' => 'Lalitpur', 'item' => 'Sari', 'quantity' => 4], ['date' => '2026-12-06', 'destination' => 'Babina', 'item' => 'Sari', 'quantity' => 7]]));
        $this->post("/data/import/$b->id/confirm")->assertSessionHas('error');
        $this->assertSame(0, Issue::count());
        $this->assertSame(10.0, $this->stock()->balance($this->item()->id));
        $this->assertSame('review', $b->fresh()->status);
    }

    public function test_exported_entries_import_back_and_repeats_are_left_out(): void
    {
        $this->receive(12);
        foreach (['en', 'hi'] as $l) {
            $this->admin->update(['locale' => $l]);
            $file = $this->actingAs($this->admin)->get('/receipts?format=xlsx')->assertOk()->baseResponse->getFile()->getPathname();
            copy($file, $copy = tempnam(sys_get_temp_dir(), 't').'.xlsx');
            $b = $this->import('receipts', new UploadedFile($copy, 'x.xlsx', null, null, true));
            $row = $b->rows()->first();
            $this->assertSame([12, '2026-12-01', false], [(int) $row->payload['quantity'], $row->payload['date'], $row->include]);
        }
    }

    public function test_items_import_adds_and_updates(): void
    {
        $b = $this->import('items', $this->sheet('items', [['name_en' => 'Umbrella', 'name_hi' => 'छाता', 'category' => 'Gifts', 'rate' => 90], ['name_en' => 'Sari', 'name_hi' => 'साड़ी', 'category' => 'Plain clothes', 'rate' => 420]]));
        $this->post("/data/import/$b->id/confirm")->assertSessionHas('done');
        $this->assertSame('छाता', Item::where('name_en', 'Umbrella')->value('name_hi'));
        // A changed price counts from today; a first price for the whole year.
        $p = new Prices;
        $this->assertSame([400.0, 420.0, 90.0], [$p->on($this->item()->id, '2026-12-27'), $p->on($this->item()->id, '2026-12-28'), $p->on(Item::where('name_en', 'Umbrella')->value('id'), '2026-04-01')]);
    }

    public function test_every_export_opens(): void
    {
        $this->receive(12);
        $this->stock()->approveIssue($this->send(2), null);
        foreach (['en', 'hi'] as $l) {
            $this->admin->update(['locale' => $l]);
            $this->actingAs($this->admin);
            foreach (['/reports/summary', '/reports/stock', '/reports/ledger?item='.$this->item()->id, '/reports/destinations', '/reports/people', '/reports/gatepass', '/receipts', '/issues', '/lists/items', '/lists/people', '/lists/suppliers', '/lists/departments', '/dispatch?status=all', '/report-builder?preset=cat_year', '/report-builder?preset=category'] as $u) {
                $s = str_contains($u, '?') ? '&' : '?';
                $f = $this->get($u.$s.'format=xlsx')->assertOk()->baseResponse->getFile()->getPathname();
                $this->assertGreaterThan(1, IOFactory::load($f)->getSheet(0)->getHighestRow());
                $this->assertStringStartsWith('%PDF', $this->get($u.$s.'format=pdf')->assertOk()->getContent());
            }
            $book = IOFactory::load($this->get('/data/export')->assertOk()->baseResponse->getFile()->getPathname());
            $this->assertSame(10, $book->getSheetCount());
            foreach (Templates::TYPES as $t) {
                $this->get("/data/template/$t")->assertOk();
            }
        }
    }

    public function test_formulas_in_text_are_not_run_by_excel(): void
    {
        $this->receive(5)->update(['remark' => '=1+1']);
        $f = $this->actingAs($this->admin)->get('/receipts?format=xlsx')->baseResponse->getFile()->getPathname();
        $cells = collect(IOFactory::load($f)->getSheet(0)->toArray(null, false))->flatten();
        $this->assertTrue($cells->contains('=1+1'));
        foreach (IOFactory::load($f)->getSheet(0)->getCoordinates() as $c) {
            $this->assertNotSame('f', IOFactory::load($f)->getSheet(0)->getCell($c)->getDataType());
            break;
        }
    }

    public function test_wrong_files_are_refused_politely(): void
    {
        $this->actingAs($this->admin);
        $this->post('/data/upload', ['type' => 'issues', 'file' => UploadedFile::fake()->createWithContent('a.csv', "x,y\n1,2\n")])->assertSessionHas('error');
        $this->post('/data/upload', ['type' => 'workbook', 'file' => $this->sheet('items', [['name_en' => 'a', 'category' => 'b']])])->assertSessionHas('error');
        $this->post('/data/upload', ['type' => 'issues', 'file' => UploadedFile::fake()->create('a.exe', 5)])->assertSessionHasErrors('file');
    }

    public function test_date_fixer(): void
    {
        $f = new DateFixer;
        $r = $f->fix([1 => ['text', '28/12/2024'], 2 => ['text', '30/12/2024'], 3 => ['real', '2025-01-01'], 4 => ['real', '2025-02-01'], 5 => ['real', '2025-10-01'], 6 => ['text', '14/01/2025'], 7 => ['blank', null], 8 => ['text', '15/01/2026'], 9 => ['text', '16/01/2025']], '2026-12-28');
        $this->assertSame(['2024-12-28', '2024-12-30', '2025-01-01', '2025-01-02', '2025-01-10', '2025-01-14', '2025-01-14', '2025-01-15', '2025-01-16'], array_values(array_column($r, 'date')));
        $this->assertSame(['fixed', 'fixed', 'check', 'check'], [$r[4]['level'], $r[5]['level'], $r[7]['level'], $r[8]['level']]);
        $this->assertSame('2023-08-31', $f->fix([1 => ['text', '28-08-2023'], 2 => ['text', '31-02-2023'], 3 => ['text', '02-09-2023']], '2026-12-28')[2]['date']);
    }

    public function test_backup_and_restore(): void
    {
        $this->receive(12);
        $made = app(BackupService::class)->make('test')['file'];
        try {
            $this->receive(5);
            app(BackupService::class)->restore($made);
            $this->assertSame(12.0, $this->stock()->balance($this->item()->id));
            $this->assertSame(4, \App\Models\User::count());

            // A backup of version 2.4 has one rate per financial year and no dated prices.
            [$sari, $coat] = [$this->item()->id, $this->item('coat')->id];
            $years = array_map(fn ($d) => \App\Models\FinancialYear::forDate($d)->id, ['2024-05-01', '2025-05-01', '2026-05-01']);
            $rows = [[$sari, 0, 380], [$sari, 1, 400], [$sari, 2, 400], [$coat, 0, 475]];
            \Illuminate\Support\Facades\DB::table('item_rates')->insert(array_map(fn ($r) => ['item_id' => $r[0], 'financial_year_id' => $years[$r[1]], 'rate' => $r[2]], $rows));
            $old = app(BackupService::class)->make('old')['file'];
            $zip = new \ZipArchive;
            $zip->open($old);
            $zip->deleteName('tables/item_prices.jsonl');
            $zip->deleteName('tables/item_price_logs.jsonl');
            $zip->close();
            app(BackupService::class)->restore($old);
            unlink($old);
            $this->assertSame([[$sari, 380.0, '2024-04-01', '2025-03-31'], [$sari, 400.0, '2025-04-01', null], [$coat, 475.0, '2024-04-01', '2025-03-31']],
                \App\Models\ItemPrice::orderBy('id')->get()->map(fn ($p) => [$p->item_id, $p->rate, $p->from_date->toDateString(), $p->to_date?->toDateString()])->all());
        } finally {
            unlink($made);
        }
    }

    /** Needs the real workbook: set OLD_WORKBOOK to its path. It holds names of real people, so it is not kept with the code. */
    public function test_old_workbook(): void
    {
        $path = getenv('OLD_WORKBOOK');
        if (! $path || ! is_file($path)) {
            $this->markTestSkipped('OLD_WORKBOOK is not set.');
        }
        copy($path, $copy = tempnam(sys_get_temp_dir(), 't').'.xls');
        $b = $this->import('workbook', new UploadedFile($copy, 'old.xls', null, null, true));
        foreach (['check', 'fixed', 'all'] as $s) {
            $this->get("/data/import/$b->id?show=$s")->assertOk();
        }
        $this->post("/data/import/$b->id/confirm", ['merge' => array_keys($b->options['merge'])])->assertSessionHas('done');

        $clothes = ['pant_shirt', 'ladies_suit', 'sari', 'children_cloth', 'gents_woolen', 'ladies_woolen', 'shawl', 'coat', 'children_woolen'];
        $names = Item::whereIn('code', $clothes)->pluck('name_en');
        $cmp = collect(app(ImportService::class)->comparison($b))->whereIn('item', $names);
        $this->assertCount(36, $cmp);
        $this->assertSame([], $cmp->where('diff', '!=', 0)->values()->all());

        $expect = ['pant_shirt' => 394, 'ladies_suit' => 1379, 'sari' => 409, 'children_cloth' => 1611, 'sanitary_napkin' => 1800, 'gents_woolen' => 558, 'ladies_woolen' => 37, 'shawl' => 28, 'coat' => 0, 'children_woolen' => 936,
            'blanket_plain' => 10, 'blanket_printed' => 0, 'note_book' => 156050, 't_shirt' => 1806, 'bag_425' => 31, 'bag_200_anurag' => 942, 'bag_200_trust' => 1011, 'mask' => 0, 'oximeter' => 53, 'bpep' => 0];
        foreach ($expect as $code => $q) {
            $this->assertSame((float) $q, $this->stock()->balance($this->item($code)->id), $code);
        }
        $this->assertSame('398', \App\Models\Setting::get('next_gate_pass'));
        $this->get("/data/import/$b->id")->assertOk()->assertSee('Compared with the SUMMARY tab');
        $this->post('/data/upload', ['type' => 'workbook', 'file' => new UploadedFile($path, 'old.xls', null, null, true)])->assertSessionHas('error');
    }
}
