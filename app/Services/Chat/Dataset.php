<?php

namespace App\Services\Chat;

use App\Models\Department;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Services\Analytics;
use App\Services\BackupService;
use App\Services\Prices;
use App\Services\StockService;
use App\Support\Help;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;

/**
 * The part of the register one user may see, as plain tables for the Python assistant. What is left out here cannot be
 * asked for there: goods of other departments, values, stock, and entries of others for those who see only their own.
 */
class Dataset
{
    private array $tables = [];

    public function __construct(private User $user)
    {
    }

    /** @return array<string, array{columns: string[], rows: array}> */
    public function tables(): array
    {
        $u = $this->user;
        $ids = $u->itemIds();
        $items = Item::with('category', 'departments')->visibleTo($u)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order])->keyBy('id');
        $prices = new Prices;
        $values = $u->allows('values.view');
        $dep = Department::ofLine();
        $deps = Department::pluck('name_en', 'id');
        $people = DB::table('people')->pluck('name_en', 'id');
        $users = DB::table('users')->pluck('name', 'id');
        $today = now()->toDateString();
        $time = fn (string $d) => [substr($d, 0, 10), FinancialYear::nameFor(substr($d, 0, 10)), substr($d, 0, 7)];
        $goods = fn ($r) => [$items[$r->item_id]->name_en, $items[$r->item_id]->category->name_en, $deps[$dep($r->item_id, $r->department_id)] ?? null];

        $out = DB::table('issue_lines as l')->join('issues as d', 'd.id', '=', 'l.issue_id')->join('destinations as p', 'p.id', '=', 'd.destination_id')
            ->leftJoin('vehicles as v', 'v.id', '=', 'd.vehicle_id')->leftJoin('drivers as w', 'w.id', '=', 'd.driver_id')
            ->when($ids !== null, fn ($q) => $q->whereIn('l.item_id', $ids))->when(! $u->allows('issues.view') && ! $u->allows('reports.view'), fn ($q) => $q->where('d.created_by', $u->id));
        $rows = [];
        foreach ((clone $out)->where('d.status', 'approved')->orderBy('d.issued_on')->orderBy('l.id')->get(['l.*', 'd.issued_on', 'd.gate_pass_no', 'd.department_id', 'd.requested_by', 'd.received_by', 'd.created_by', 'd.receipt_id', 'd.remark', 'd.dispatch_status', 'p.name_en as place', 'p.type as ptype', 'p.district', 'v.name_en as vehicle', 'w.name_en as driver']) as $r) {
            $price = $values ? $prices->on($r->item_id, substr($r->issued_on, 0, 10)) : null;
            [$a, $b] = [$people[$r->requested_by] ?? null, $people[$r->received_by] ?? null];
            $rows[] = [$r->issue_id, ...$time($r->issued_on), $r->vr_no, $r->gate_pass_no, ...$goods($r), $r->place, $r->ptype, $r->district, $a, $b, $a ?? $b, (float) $r->quantity, $items[$r->item_id]->unit,
                $price, $price === null ? null : round($price * $r->quantity, 2), $r->vehicle, $r->driver, $r->dispatch_status, $users[$r->created_by] ?? null, $r->receipt_id ? 1 : 0, $r->remark];
        }
        $this->add('sent', ['id', 'date', 'fy', 'month', 'vr', 'gate_pass', 'item', 'category', 'department', 'place', 'place_type', 'district', 'requested_by', 'received_by', 'person', 'quantity', 'unit', 'price', 'value', 'vehicle', 'driver', 'delivery', 'entered_by', 'direct', 'remark'], $rows);

        $rows = [];
        foreach ((clone $out)->whereIn('d.status', ['draft', 'submitted', 'rejected'])->orderByDesc('d.id')->get(['l.*', 'd.issued_on', 'd.status', 'p.name_en as place']) as $r) {
            $rows[] = [$r->issue_id, substr($r->issued_on, 0, 10), $r->status, $r->place, $items[$r->item_id]->name_en, (float) $r->quantity];
        }
        $this->add('drafts', ['id', 'date', 'status', 'place', 'item', 'quantity'], $rows);

        $rows = [];
        foreach (DB::table('receipt_lines as l')->join('receipts as d', 'd.id', '=', 'l.receipt_id')->leftJoin('suppliers as s', 's.id', '=', 'd.supplier_id')->leftJoin('destinations as p', 'p.id', '=', 'd.destination_id')->where('d.status', 'posted')
            ->when($ids !== null, fn ($q) => $q->whereIn('l.item_id', $ids))->when(! $u->allows('receipts.view') && ! $u->allows('reports.view'), fn ($q) => $q->where('d.created_by', $u->id))
            ->orderBy('d.received_on')->orderBy('l.id')->get(['l.*', 'd.received_on', 'd.type', 'd.invoice_no', 'd.department_id', 'd.created_by', 'd.remark as said', 's.name_en as supplier', 'p.name_en as place']) as $r) {
            $rows[] = [$r->receipt_id, ...$time($r->received_on), $r->vr_no, $r->type, ...$goods($r), $r->supplier, $r->place, $r->invoice_no, (float) $r->quantity, $items[$r->item_id]->unit, $users[$r->created_by] ?? null, $r->remark ?: $r->said];
        }
        $this->add('received', ['id', 'date', 'fy', 'month', 'vr', 'kind', 'item', 'category', 'department', 'supplier', 'place', 'bill_no', 'quantity', 'unit', 'entered_by', 'remark'], $rows);

        if ($u->allows('stock.view')) {
            $have = app(StockService::class)->balances();
            $kept = $items->where('is_stock_tracked', true);
            $this->add('stock', ['item', 'category', 'department', 'in_stock', 'minimum', 'unit', 'price', 'pack', 'active'], $kept->map(fn ($i) => [$i->name_en, $i->category->name_en, $i->departments->first()?->name_en, (float) ($have[$i->id] ?? 0), $i->minimum_stock, $i->unit, $values ? $prices->on($i->id, $today) : null, $i->pack_size, (int) $i->is_active])->values()->all());
            $this->add('moves', ['date', 'item', 'quantity'], DB::table('stock_movements')->whereIn('item_id', $kept->keys())->groupBy('moved_on', 'item_id')->orderBy('moved_on')->selectRaw('moved_on, item_id, SUM(quantity) q')->get()->map(fn ($r) => [substr($r->moved_on, 0, 10), $items[$r->item_id]->name_en, (float) $r->q])->all());
        }
        if ($values) {
            $this->add('prices', ['item', 'price', 'from_date', 'to_date'], DB::table('item_prices')->whereIn('item_id', $items->keys())->orderBy('item_id')->orderBy('from_date')->get()->map(fn ($p) => [$items[$p->item_id]->name_en, (float) $p->rate, substr($p->from_date, 0, 10), $p->to_date ? substr($p->to_date, 0, 10) : null])->all());
        }
        $this->analysis();
        $this->names($items);
        if ($u->allows('reports.view') && $u->allows('stock.view')) {
            $this->sheets($items);
        }
        $this->guide();
        $this->add('info', ['key', 'value'], [['organisation', Setting::get('organisation_en')], ['values', $values ? '1' : ''], ['stock', $u->allows('stock.view') ? '1' : ''], ['reports', $u->allows('reports.view') ? '1' : ''], ['own', $u->allows('issues.view') || $u->allows('reports.view') ? '' : '1'], ...$this->person()]);

        return $this->tables;
    }

    /** Who asks, for "who am I" and "what can I do here". No username, mobile or password. */
    private function person(): array
    {
        $u = $this->user;
        $may = [];
        foreach (array_keys(Permissions::GROUPS) as $group) {
            foreach (Permissions::shown($group) as $key => $label) {
                $u->allows($key) && $may[] = __($label);
            }
        }
        $files = $u->allows('data.backup') ? app(BackupService::class)->list() : null;

        return [
            ['me_name', $u->name], ['me_role', $u->role?->name], ['me_admin', $u->isAdmin() ? '1' : ''], ['me_all', $u->allows('data.all') ? '1' : ''],
            ['me_departments', $u->departments->where('is_active', true)->pluck('name_en')->implode("\n")], ['me_may', implode("\n", $may)],
            ['admins', User::where('is_active', true)->whereHas('role', fn ($q) => $q->where('key', 'admin'))->orderBy('name')->limit(5)->pluck('name')->implode("\n")],
            ['users', $u->allows('users.manage') ? User::where('is_active', true)->count() : null], ['version', config('app.version')],
            ['backup', $files === null ? null : ($files ? date('d-m-Y H:i', filemtime($files[0])) : '')],
        ];
    }

    private function add(string $name, array $columns, array $rows): void
    {
        $this->tables[$name] = ['columns' => $columns, 'rows' => array_map('array_values', array_values($rows))];
    }

    /** What the dashboard already works out and tests: the same figures here, not a second opinion. */
    private function analysis(): void
    {
        if (! $this->user->allows('reports.view')) {
            return;
        }
        $a = new Analytics($this->user, FinancialYear::forDate(now()));
        if ($a->isEmpty()) {
            return;
        }
        $this->add('outlook', ['item', 'have', 'need', 'lasts_until', 'to_order', 'state'], array_map(fn ($s) => [$s['item']->name_en, $s['have'], round($s['use']), $s['until'], max(0, round($s['use'] - $s['have'])), $s['state']], $a->stock()));
        $f = $a->forecast();
        $m = now()->startOfMonth();
        $this->add('forecast', ['month', 'expected', 'low', 'high', 'figure', 'error'], array_map(fn ($n, $i) => [$m->copy()->addMonths($i + 1)->format('Y-m'), round($n['n']), round($n['low']), round($n['high']), $a->money ? 'value' : 'quantity', round($f['error'], 3)], $f['next'] ?? [], array_keys($f['next'] ?? [])));
        $this->add('findings', ['kind', 'text', 'more'], array_map(fn ($x) => [$x[0], $x[1], $x[2] ?? ''], $a->all()['findings']));
    }

    /**
     * The rows of the imported Excel files with their tab and row number, so that a problem can be shown in the sheet itself;
     * and the quantities of the tab SUMMARY next to the sum of the other tabs.
     */
    private function sheets($items): void
    {
        $codes = $items->whereNotNull('code')->keyBy('code');
        $rows = $sum = $tabs = [];
        foreach (DB::table('import_rows as r')->join('import_batches as b', 'b.id', '=', 'r.import_batch_id')->where('b.status', 'confirmed')->whereIn('r.kind', ['receipt', 'issue', 'rate'])
            ->orderBy('r.id')->get(['r.*', 'b.file_name', 'b.type']) as $r) {
            $p = json_decode($r->payload, true) ?: [];
            if ($r->kind === 'rate') {
                if ($i = $codes[$p['code'] ?? ''] ?? null) {
                    foreach ($p['summary'] ?? [] as $fy => $q) {
                        $sum[] = [$i->name_en, $fy, (float) $q, $r->row_no];
                    }
                }
                continue;
            }
            $used = $r->include && $r->level !== 'error';
            $note = implode(' ', array_map(fn ($x) => __($x[0], $x[1] ?? []), json_decode((string) $r->problem, true) ?: []));
            $lines = isset($p['lines']) ? array_map(null, array_map(fn ($c) => $codes[$c] ?? null, array_keys($p['lines'])), array_values($p['lines'])) : [[$items[$p['item_id'] ?? 0] ?? null, $p['quantity'] ?? null]];
            foreach ($lines as [$i, $q]) {
                if ($i) {
                    $rows[] = [$r->file_name, $r->sheet, $r->row_no, $r->kind === 'issue' ? 'sent' : 'received', $p['date'] ?? null, $i->name_en, (float) $q, $p['destination'] ?? null, $p['gate_pass'] ?? null, $r->level, $used ? 1 : 0, $note];
                    if ($used && $r->type === 'workbook' && $r->kind === 'issue' && ! empty($p['date'])) {
                        $fy = FinancialYear::nameFor($p['date']);
                        $tabs[$i->name_en][$fy] = ($tabs[$i->name_en][$fy] ?? 0) + $q;
                    }
                }
            }
        }
        if ($rows) {
            $this->add('sheet_rows', ['file', 'tab', 'row_no', 'side', 'date', 'item', 'quantity', 'place', 'gate_pass', 'level', 'used', 'note'], $rows);
        }
        if ($sum) {
            $this->add('sheet_summary', ['item', 'fy', 'quantity', 'row_no', 'tabs'], array_map(fn ($s) => [...$s, round($tabs[$s[0]][$s[1]] ?? 0, 2)], $sum));
        }
    }

    private function names($items): void
    {
        $rows = $items->map(fn ($i) => ['item', $i->name_en, $i->name_hi, (int) $i->is_active])->values()->all();
        foreach (['place' => 'destinations', 'category' => 'item_categories', 'supplier' => 'suppliers', 'department' => 'departments', 'person' => 'people', 'vehicle' => 'vehicles', 'driver' => 'drivers'] as $kind => $table) {
            foreach (DB::table($table)->orderBy('id')->get(['name_en', 'name_hi', 'is_active']) as $r) {
                if ($kind === 'category' && ! $items->contains(fn ($i) => $i->category->name_en === $r->name_en)) {
                    continue;
                }
                $rows[] = [$kind, $r->name_en, $r->name_hi, (int) $r->is_active];
            }
        }
        foreach (DB::table('users')->pluck('name') as $n) {
            $rows[] = ['user', $n, null, 1];
        }
        foreach (DB::table('destinations')->whereNotNull('district')->distinct()->pluck('district') as $n) {
            $rows[] = ['district', $n, null, 1];
        }
        $this->add('names', ['kind', 'name', 'hindi', 'active'], $rows);
    }

    private function guide(): void
    {
        $plain = fn (string $s, string $l) => preg_replace_callback('/\{([^}]+)\}/', fn ($m) => '**'.__($m[1], [], $l).'**', $s);
        $lang = app()->getLocale();
        [$en, $hi] = [Help::topics($this->user, 'en'), Help::topics($this->user, 'hi')];
        $rows = [];
        foreach ($lang === 'hi' ? $hi : $en as $k => $t) {
            $find = implode(' ', [$k, $en[$k]['title'], $en[$k]['title'], $en[$k]['why'], ...$en[$k]['steps'], ...$en[$k]['notes'], $hi[$k]['title'], $hi[$k]['title'], ...$hi[$k]['steps']]);
            $rows[] = [$k, $t['title'], implode("\n", array_map(fn ($s) => $plain($s, $lang), $t['steps'])), implode("\n", array_map(fn ($s) => $plain($s, $lang), $t['notes'])), $t['url'], str_replace(['{', '}'], '', $find)];
        }
        $this->add('guide', ['key', 'title', 'steps', 'notes', 'url', 'find'], $rows);
    }
}
