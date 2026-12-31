<?php

namespace App\Services\Import;

use App\Exceptions\RegisterException;
use App\Models\ActivityLog;
use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Issue;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Person;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\Prices;
use App\Services\StockService;
use App\Support\Fmt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Reads a file into a batch that a person reviews. Nothing reaches the register until confirm(). */
class ImportService
{
    public function __construct(private WorkbookReader $workbook, private StockService $stock)
    {
    }

    public function read(string $path, string $fileName, string $type, ?int $userId): ImportBatch
    {
        @set_time_limit(300);
        try {
            $book = IOFactory::load($path);
        } catch (\Throwable) {
            throw new RegisterException(__('This file could not be read. Use an Excel file (.xls or .xlsx) or a .csv file.'));
        }
        if ($type === 'workbook') {
            if (! WorkbookReader::recognises($book)) {
                throw new RegisterException(__('This is not the old distribution workbook. The tabs "plain clothes", "woolen clothes" and "SUMMARY" were not found.'));
            }
            if (ImportBatch::where(['type' => 'workbook', 'status' => 'confirmed'])->exists()) {
                throw new RegisterException(__('The old workbook is already imported. Importing it again would count everything twice.'));
            }
            $rows = $this->workbook->read($book, now()->toDateString());
        } else {
            $rows = $this->template($book->getSheet(0), $type);
        }
        if (! $rows) {
            throw new RegisterException(__('No entries were found in this file.'));
        }

        return DB::transaction(function () use ($rows, $fileName, $type, $userId) {
            $batch = ImportBatch::create(['type' => $type, 'file_name' => mb_substr($fileName, 0, 200), 'options' => ['merge' => $this->merges($rows)], 'created_by' => $userId]);
            foreach (array_chunk($rows, 200) as $chunk) {
                ImportRow::insert(array_map(fn ($r) => [
                    'import_batch_id' => $batch->id, 'sheet' => $r['sheet'], 'row_no' => $r['row'], 'kind' => $r['kind'], 'level' => $r['level'], 'include' => $r['include'],
                    'payload' => json_encode($r['payload'], JSON_UNESCAPED_UNICODE), 'problem' => $r['problem'] ? json_encode($r['problem'], JSON_UNESCAPED_UNICODE) : null,
                ], $chunk));
            }

            return $batch;
        });
    }

    /** Spellings that differ from the correct name: [as written => correct]. */
    private function merges(array $rows): array
    {
        $m = [];
        foreach ($rows as $r) {
            $p = $r['payload']['person'] ?? null;
            if (is_array($p) && $p['raw'] !== $p['name']) {
                $m[$p['raw']] = $p['name'];
            }
        }

        return $m;
    }

    private function template(Worksheet $s, string $type): array
    {
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($s->getHighestDataColumn());
        $fields = Templates::fields($type);
        $required = array_keys(array_filter($fields, fn ($f) => $f[2]));
        $map = [];
        $head = 0;
        for ($r = 1; $r <= min(12, $s->getHighestDataRow()); $r++) {
            $try = [];
            for ($c = 1; $c <= $lastCol; $c++) {
                $v = $s->getCell([$c, $r])->getValue();
                if ($f = Templates::fieldFor($type, (string) $v)) {
                    $try[$f] ??= $c;
                }
                if (in_array(Templates::norm((string) $v), [Templates::norm(__('Status', [], 'en')), Templates::norm(__('Status', [], 'hi'))], true)) {
                    $try['_status'] = $c;
                }
            }
            if (! array_diff($required, array_keys($try))) {
                [$map, $head] = [$try, $r];
                break;
            }
        }
        if (! $map) {
            throw new RegisterException(__('The headings do not match. Needed: :names. Download the empty sheet and fill it in.', ['names' => implode(', ', array_map(fn ($k) => __($fields[$k][0]), $required))]));
        }

        $lookups = $this->lookups();
        $out = [];
        for ($r = $head + 1; $r <= $s->getHighestDataRow(); $r++) {
            $v = [];
            foreach ($map as $f => $c) {
                $cell = $s->getCell([$c, $r]);
                $x = $cell->getValue();
                if (is_string($x) && str_starts_with($x, '=')) {
                    $x = $cell->getOldCalculatedValue();
                }
                $v[$f] = in_array($f, ['date', 'bill_date'], true) && is_numeric($x) && $x > 20000 ? XlsDate::excelToDateTimeObject($x)->format('d-m-Y') : trim((string) $x);
            }
            $status = $v['_status'] ?? '';
            unset($v['_status']);
            if (! array_filter($v, fn ($x) => $x !== '')) {
                continue;
            }
            [$payload, $problems] = in_array($type, ['receipts', 'issues'], true) ? $this->entry($type, $v, $lookups) : $this->master($type, $v, $lookups);
            $levels = array_column($problems, 0);
            $level = in_array('error', $levels, true) ? 'error' : ($levels ? 'check' : 'ok');
            $include = $level !== 'error' && ! in_array('skip', $levels, true);
            $dead = [];
            foreach (['cancelled', 'rejected', 'draft', 'submitted'] as $st) {
                array_push($dead, __("status.$st", [], 'en'), __("status.$st", [], 'hi'));
            }
            if (in_array($status, $dead, true)) {
                [$level, $include] = [$level === 'error' ? 'error' : 'check', false];
                $problems[] = ['skip', ['This entry was not approved, or was cancelled, so it is left out.', []]];
            }
            $out[] = ['sheet' => mb_substr($s->getTitle(), 0, 60), 'row' => $r, 'kind' => rtrim($type, 's'), 'payload' => $payload, 'level' => $level, 'problem' => array_column($problems, 1), 'include' => $include];
        }

        return $out;
    }

    private function lookups(): array
    {
        $by = function ($rows) {
            $m = [];
            foreach ($rows as $x) {
                foreach ([$x->name_en, $x->name_hi] as $n) {
                    $n && $m[Templates::norm($n)] = $x;
                }
            }

            return $m;
        };

        return ['item' => $by(Item::all()), 'destination' => $by(Destination::all()), 'person' => $by(Person::all()), 'supplier' => $by(Supplier::all()), 'category' => $by(ItemCategory::all())];
    }

    private function entry(string $type, array $v, array $look): array
    {
        $bad = [];
        $date = $this->date($v['date'] ?? '');
        if (! $date) {
            $bad[] = ['error', ['Date is missing or not readable. Use DD-MM-YYYY.', []]];
        } elseif ($date > now()->toDateString()) {
            $bad[] = ['error', ['Date is in the future.', []]];
        } elseif (FinancialYear::where('name', FinancialYear::nameFor($date))->whereNotNull('closed_at')->exists()) {
            $bad[] = ['error', ['Financial year :year is closed.', ['year' => FinancialYear::nameFor($date)]]];
        }
        $item = $look['item'][Templates::norm($v['item'] ?? '')] ?? null;
        if ($item && auth()->user() && ! auth()->user()->mayUse($item->id)) {
            $item = null;
        }
        if (! $item) {
            $bad[] = ['error', ['Item ":name" is not in the item list.', ['name' => $v['item'] ?? '']]];
        }
        $q = str_replace([',', ' '], '', $v['quantity'] ?? '');
        if (! is_numeric($q) || $q <= 0 || $q > 99999999) {
            $bad[] = ['error', ['Quantity must be a number greater than 0.', []]];
        }
        $p = ['date' => $date, 'item_id' => $item?->id, 'item' => $v['item'] ?? '', 'quantity' => is_numeric($q) ? round((float) $q, 2) : null, 'remark' => $v['remark'] ?? null];

        $links = $type === 'issues' ? ['destination' => 'destination', 'requested_by' => 'person', 'received_by' => 'person'] : ['supplier' => 'supplier', 'destination' => 'destination'];
        foreach ($links as $f => $list) {
            $name = $v[$f] ?? '';
            $p[$f] = $name === '' ? null : ($look[$list][Templates::norm($name)]->name_en ?? $name);
            if ($name !== '' && ! isset($look[$list][Templates::norm($name)])) {
                $bad[] = ['new', ['":name" is new and will be added to the list.', ['name' => $name]]];
            }
        }
        if ($type === 'issues') {
            if (! $p['destination']) {
                $bad[] = ['error', ['Destination is missing.', []]];
            }
        } else {
            $p['invoice'] = $v['invoice'] ?? null;
            $p['bill_date'] = $this->date($v['bill_date'] ?? '');
            $p['type'] = 'purchase';
            foreach (Receipt::TYPES as $k) {
                if (in_array(Templates::norm($v['type'] ?? ''), [$k, Templates::norm(__("receipt.$k", [], 'en')), Templates::norm(__("receipt.$k", [], 'hi'))], true)) {
                    $p['type'] = $k;
                }
            }
        }
        if ($type === 'receipts' && $p['type'] === 'purchase' && ! ($p['invoice'] && $p['bill_date'] && $p['supplier'])) {
            $bad[] = ['check', ['Party, bill number or bill date is missing.', []]];
        }
        if ($date && $item && is_numeric($q) && $this->alreadyThere($type, $p)) {
            $bad[] = ['skip', ['The same entry is already in the register, so it is left out.', []]];
        }

        return [$p, $bad];
    }

    private function alreadyThere(string $type, array $p): bool
    {
        $issue = $type === 'issues';
        $q = $issue
            ? Issue::whereDate('issued_on', $p['date'])->whereIn('status', ['submitted', 'approved'])->whereHas('destination', fn ($d) => $d->where('name_en', $p['destination']))
            : Receipt::whereDate('received_on', $p['date'])->where('status', 'posted')->when($p['invoice'] ?? null, fn ($q, $no) => $q->where(fn ($q) => $q->where('invoice_no', $no)->orWhereNull('invoice_no')));

        return $q->whereHas('lines', fn ($l) => $l->where('item_id', $p['item_id'])->where('quantity', $p['quantity']))->exists();
    }

    private function master(string $type, array $v, array $look): array
    {
        $bad = [];
        $list = ['items' => 'item', 'destinations' => 'destination', 'people' => 'person'][$type];
        if ($v['name_en'] === '') {
            $bad[] = ['error', ['Name in English is missing.', []]];
        } elseif (isset($look[$list][Templates::norm($v['name_en'])])) {
            $bad[] = ['same', ['Already in the list. Its details will be updated.', []]];
        }
        foreach (['pack_size', 'mrp', 'minimum_stock', 'rate'] as $n) {
            if (($v[$n] ?? '') !== '') {
                $v[$n] = str_replace([',', ' '], '', $v[$n]);
                if (! is_numeric($v[$n]) || $v[$n] < 0) {
                    $bad[] = ['error', ['":value" is not a number.', ['value' => $v[$n]]]];
                }
            }
        }
        $there = $look['item'][Templates::norm($v['name_en'])] ?? null;
        if ($type === 'items' && $there && auth()->user() && ! auth()->user()->mayUse($there->id)) {
            $bad[] = ['error', ['This item belongs to another department.', []]];
        }
        $old = $type === 'items' ? null : ($look[$list][Templates::norm($v['name_en'])] ?? null);
        if ($old && in_array($old->id, \App\Http\Controllers\MasterController::usedElsewhere($type), true)) {
            $bad[] = ['error', ['Another department also uses this name. Ask the admin to change it.', []]];
        }
        if ($type === 'items' && ($v['category'] ?? '') === '') {
            $bad[] = ['error', ['Category is missing.', []]];
        }

        return [$v, $bad];
    }

    public function date(string $s): ?string
    {
        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', trim($s), $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', trim($s), $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return "$m[1]-$m[2]-$m[3]";
        }

        return null;
    }

    /** All or nothing: one wrong row leaves the register as it was. */
    public function confirm(ImportBatch $batch, array $merge, ?int $userId): int
    {
        @set_time_limit(600);
        ActivityLog::$enabled = false;
        StockService::$allowNegativeHistory = true;
        try {
            $n = DB::transaction(function () use ($batch, $merge, $userId) {
                $batch = ImportBatch::lockForUpdate()->findOrFail($batch->id);
                if ($batch->status !== 'review') {
                    throw new RegisterException(__('This import is already finished.'));
                }
                $rows = $batch->rows()->where('include', true)->where('level', '!=', 'error')->orderBy('id')->get();
                if ($rows->isEmpty()) {
                    throw new RegisterException(__('No rows are selected.'));
                }
                $n = match ($batch->type) {
                    'workbook' => $this->postWorkbook($batch, $rows, $merge, $userId),
                    'receipts', 'issues' => $this->postEntries($batch, $rows, $userId),
                    default => $this->postMasters($batch->type, $rows),
                };
                if (in_array($batch->type, ['workbook', 'receipts', 'issues'], true)) {
                    $this->requireNoNegative();
                }
                $batch->update(['status' => 'confirmed', 'confirmed_at' => now(), 'options' => ['merge' => $batch->options['merge'] ?? [], 'merged' => $merge, 'posted' => $n]]);

                return $n;
            });
        } finally {
            ActivityLog::$enabled = true;
            StockService::$allowNegativeHistory = false;
        }
        ActivityLog::record('imported', $batch, ['new' => ['file' => $batch->file_name, 'entries' => $n]]);

        return $n;
    }

    private function requireNoNegative(): void
    {
        $bad = StockMovement::join('items', 'items.id', '=', 'stock_movements.item_id')->where('items.is_stock_tracked', true)
            ->groupBy('item_id')->havingRaw('SUM(quantity) < 0')->selectRaw('item_id, SUM(quantity) q')->pluck('q', 'item_id');
        if ($bad->isNotEmpty()) {
            $list = Item::findMany($bad->keys())->map(fn ($i) => $i->name.' '.Fmt::qty($bad[$i->id]))->join(', ');
            throw new RegisterException(__('Import stopped: more would be sent than received. :list', ['list' => $list]));
        }
    }

    private function postWorkbook(ImportBatch $batch, $rows, array $merge, ?int $userId): int
    {
        $codes = Item::whereNotNull('code')->pluck('id', 'code');
        $n = 0;
        foreach ($rows->where('kind', 'rate') as $r) {
            if ($years = array_keys($r->payload['summary'])) {
                $all = array_map(fn ($y) => FinancialYear::forDate(substr($y, 0, 4).'-04-01'), $years);
                [$from, $to] = [min(array_map(fn ($y) => $y->starts_on->toDateString(), $all)), max(array_map(fn ($y) => $y->ends_on->toDateString(), $all))];
                Prices::set($codes[$r->payload['code']], (float) $r->payload['rate'], $from, $to >= now()->toDateString() ? null : $to);
            }
        }
        foreach ($rows->whereIn('kind', ['receipt', 'issue'])->sortBy(fn ($r) => [$r->payload['date'], $r->kind === 'issue', $r->id]) as $r) {
            $p = $r->payload;
            $lines = [];
            foreach ($p['lines'] as $code => $q) {
                $lines[] = ['item_id' => $codes[$code], 'quantity' => $q, 'cartons' => $p['cartons'][$code] ?? null];
            }
            if ($r->kind === 'receipt') {
                $this->stock->createReceipt([
                    'received_on' => $p['date'], 'type' => $p['type'], 'supplier_id' => $this->link(Supplier::class, $p['supplier'] ?? null),
                    'destination_id' => $this->place($p['destination'] ?? null), 'invoice_no' => $p['invoice'] ?? null, 'remark' => ($p['remark'] ?? null) ?: null,
                    'created_by' => $userId, 'import_batch_id' => $batch->id,
                ], $lines);
            } else {
                $person = $p['person'] ?? null;
                $name = $person ? (in_array($person['raw'], $merge, true) || $person['raw'] === $person['name'] ? $person['name'] : $person['raw']) : null;
                $this->postIssue($batch, $p, $lines, ['requested_by' => $name], $userId, $p['gate_pass'] ?? null);
            }
            $n++;
        }
        Setting::put('next_gate_pass', (string) max((int) Setting::get('next_gate_pass', '1'), (int) Issue::max('gate_pass_no') + 1));

        return $n;
    }

    private function postEntries(ImportBatch $batch, $rows, ?int $userId): int
    {
        $groups = $rows->sortBy(fn ($r) => [$r->payload['date'], $r->id])->groupBy(fn ($r) => json_encode(array_diff_key($r->payload, ['item_id' => 1, 'item' => 1, 'quantity' => 1])));
        foreach ($groups as $g) {
            $p = $g->first()->payload;
            $sum = [];
            foreach ($g as $r) {
                $sum[$r->payload['item_id']] = ($sum[$r->payload['item_id']] ?? 0) + $r->payload['quantity'];
            }
            $lines = array_map(fn ($id, $q) => ['item_id' => $id, 'quantity' => $q], array_keys($sum), $sum);
            if ($batch->type === 'receipts') {
                $this->stock->createReceipt([
                    'received_on' => $p['date'], 'type' => $p['type'], 'supplier_id' => $this->link(Supplier::class, $p['supplier']), 'destination_id' => $this->place($p['destination']),
                    'invoice_no' => $p['invoice'] ?: null, 'bill_date' => $p['bill_date'] ?? null, 'remark' => $p['remark'] ?: null, 'created_by' => $userId, 'import_batch_id' => $batch->id,
                ], $lines);
            } else {
                $this->postIssue($batch, $p, $lines, $p, $userId, null, true);
            }
        }

        return $groups->count();
    }

    private function postIssue(ImportBatch $batch, array $p, array $lines, array $people, ?int $userId, ?int $gatePass, bool $numbered = false): void
    {
        $issue = Issue::create([
            'issued_on' => $p['date'], 'destination_id' => $this->place($p['destination']), 'requested_by' => $this->link(Person::class, $people['requested_by'] ?? null),
            'received_by' => $this->link(Person::class, $people['received_by'] ?? null), 'remark' => ($p['remark'] ?? null) ?: null, 'status' => 'submitted',
            'gate_pass_no' => $gatePass, 'created_by' => $userId, 'import_batch_id' => $batch->id, 'department_id' => Issue::departmentFor($lines, null),
        ]);
        $issue->lines()->createMany($lines);
        $this->stock->approveIssue($issue, $userId, $numbered);
    }

    private function postMasters(string $type, $rows): int
    {
        foreach ($rows as $r) {
            $v = array_map(fn ($x) => $x === '' ? null : $x, $r->payload);
            $class = ['items' => Item::class, 'destinations' => Destination::class, 'people' => Person::class][$type];
            $rate = $v['rate'] ?? null;
            if ($type === 'items') {
                $cat = ItemCategory::where('name_en', $v['category'])->orWhere('name_hi', $v['category'])->first() ?? ItemCategory::create(['name_en' => $v['category'], 'sort_order' => 99]);
                $v['category_id'] = $cat->id;
                $v['unit'] = in_array(Templates::norm($v['unit'] ?? ''), ['sqft', Templates::norm(__('unit.sqft', [], 'en')), Templates::norm(__('unit.sqft', [], 'hi'))], true) ? 'sqft' : 'piece';
                $no = ['no', 'n', '0', Templates::norm(__('No', [], 'hi'))];
                $v['is_stock_tracked'] = ! in_array(Templates::norm($v['is_stock_tracked'] ?? ''), $no, true);
            }
            if ($type === 'destinations') {
                $t = Templates::norm($v['type'] ?? '');
                $v['type'] = collect(Destination::TYPES)->first(fn ($k) => in_array($t, [$k, Templates::norm(__("place.$k", [], 'en')), Templates::norm(__("place.$k", [], 'hi'))], true)) ?? 'other';
            }
            unset($v['rate'], $v['category']);
            $row = $class::updateOrCreate(['name_en' => $v['name_en']], $v);
            if ($type === 'items' && ! $row->departments()->exists()) {
                // The department with the name of the category, if this person may use it.
                $me = auth()->user();
                $may = \App\Models\Department::orderBy('id')->when($me && ! $me->allows('data.all'), fn ($q) => $q->whereIn('id', $me->departments()->pluck('departments.id')));
                $row->departments()->attach((clone $may)->where('name_en', $cat->name_en)->value('id') ?? $may->value('id'));
            }
            if ($type === 'items' && $rate !== null && (! auth()->user() || auth()->user()->allows('masters.rates'))) {
                $today = now()->toDateString();
                if ((new Prices)->on($row->id, $today) !== round((float) $rate, 2)) {
                    // A first price counts for the whole year; a changed one from today, so earlier entries keep theirs.
                    Prices::set($row->id, (float) $rate, $row->prices()->exists() ? $today : FinancialYear::forDate($today)->starts_on->toDateString());
                }
            }
        }

        return $rows->count();
    }

    private function place(?string $name): ?int
    {
        return $name ? Destination::firstOrCreate(['name_en' => $name], Names::placeInfo($name))->id : null;
    }

    private function link(string $class, ?string $name): ?int
    {
        if (! $name) {
            return null;
        }

        return $class::firstOrCreate(['name_en' => $name], $class === Person::class ? ['name_hi' => Names::personHindi($name)] : [])->id;
    }

    /** SUMMARY quantities next to what the register now says. */
    public function comparison(ImportBatch $batch): array
    {
        $issued = StockMovement::where('source_type', 'issue')->join('financial_years as y', 'y.id', '=', 'stock_movements.financial_year_id')
            ->join('items as i', 'i.id', '=', 'stock_movements.item_id')->groupBy('i.code', 'y.name')->selectRaw('i.code c, y.name y, -SUM(quantity) q')->toBase()->get();
        $have = [];
        foreach ($issued as $r) {
            $have[$r->c][$r->y] = round((float) $r->q, 2);
        }
        $items = Item::whereNotNull('code')->get()->keyBy('code');
        $out = [];
        foreach ($batch->rows()->where('kind', 'rate')->orderBy('row_no')->get() as $r) {
            foreach ($r->payload['summary'] as $fy => $q) {
                $h = $have[$r->payload['code']][$fy] ?? 0;
                if ($q || $h) {
                    $out[] = ['item' => $items[$r->payload['code']]->name, 'year' => $fy, 'sheet' => $q, 'register' => $h, 'diff' => round($h - $q, 2)];
                }
            }
        }

        return $out;
    }
}
