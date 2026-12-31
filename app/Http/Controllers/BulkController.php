<?php

namespace App\Http\Controllers;

use App\Exceptions\RegisterException;
use App\Models\Department;
use App\Models\Destination;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\Supplier;
use App\Services\Import\Templates;
use App\Services\StockService;
use App\Services\Vouchers;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Many items in one table: goods that come in, goods that go out, and goods given away directly (in and out together).
 * What stands above the table counts for every row that has nothing of its own.
 */
class BulkController extends Controller
{
    /** kind => permissions it needs */
    public const KINDS = ['add' => ['receipts.create'], 'dispatch' => ['issues.create'], 'donate' => ['receipts.create', 'issues.create']];

    private const ROW = ['date', 'party', 'bill', 'bill_date', 'place', 'item', 'cartons', 'quantity', 'remark'];

    public static function allowed($user, string $kind): bool
    {
        return collect(self::KINDS[$kind])->every(fn ($p) => $user->allows($p));
    }

    public static function title(string $kind): string
    {
        return ['add' => __('Bulk stock add'), 'dispatch' => __('Bulk stock dispatch'), 'donate' => __('Donate directly')][$kind];
    }

    public function show(Request $request, string $kind, StockService $stock)
    {
        abort_unless(self::allowed($request->user(), $kind), 403);
        $u = $request->user();
        $items = Item::with('category', 'departments', 'photos')->visibleTo($u)->where('is_active', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order, $i->id]);
        $have = $stock->balances();
        $names = fn ($list) => $list->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->map(fn ($x) => ['name' => $x->name, 'find' => $x->seek()])->values();
        $used = $items->flatMap(fn ($i) => $i->departments->pluck('id'))->unique();

        return view('bulk.show', ['kind' => $kind, 'data' => [
            'kind' => $kind,
            'items' => $items->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'find' => $i->seek(), 'unit' => __('unit.'.$i->unit), 'pack' => $i->pack_size, 'cat' => $i->category_id, 'deps' => $i->departments->pluck('id')->all() ?: [0],
                'have' => $i->is_stock_tracked ? (float) ($have[$i->id] ?? 0) : null, 'photo' => ($p = $i->photos->first(fn ($p) => ! $p->isPdf())) ? route('photos.show', $p) : null])->values(),
            'departments' => Department::active()->whereIn('id', $used)->orderBy('id')->get()->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'find' => $d->seek()])
                ->when($items->contains(fn ($i) => $i->departments->isEmpty()), fn ($c) => $c->push(['id' => 0, 'name' => __('Others'), 'find' => '']))->values(),
            'categories' => $items->pluck('category')->unique('id')->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'find' => $c->seek()])->values(),
            'parties' => $kind === 'dispatch' ? [] : $names(Supplier::active()->get()),
            'places' => $kind === 'add' ? [] : $names(Destination::active()->get()),
            'newParty' => $u->allows('masters.people'), 'newPlace' => $u->allows('masters.dispatch'),
            'rows' => session('bulk', []), 'wrong' => (object) session('bulk_wrong', []), 'today' => now()->toDateString(), 'available' => route('stock.available'),
        ], 'people' => $kind === 'add' ? collect() : Person::active()->get()->sortBy('name'), 'types' => $u->isWorker() ? ['purchase'] : ['purchase', 'opening'], 'repeat' => session('bulk_repeat', false)]);
    }

    public function store(Request $request, string $kind, StockService $stock)
    {
        $user = $request->user();
        abort_unless(self::allowed($user, $kind), 403);
        $head = $request->validate(['date' => 'nullable|string|max:20', 'party' => 'nullable|string|max:150', 'bill' => 'nullable|string|max:60', 'bill_date' => 'nullable|string|max:20', 'place' => 'nullable|string|max:150', 'remark' => 'nullable|string|max:1000',
            'type' => 'nullable|in:'.($user->isWorker() ? 'purchase' : 'purchase,opening'), 'requested_by' => 'nullable|exists:people,id', 'received_by' => 'nullable|exists:people,id', 'handed_over' => 'nullable|boolean']);
        Photo::check($request);
        $opening = $kind === 'add' && ($head['type'] ?? '') === 'opening';
        $typed = json_decode((string) $request->input('rows'), true);
        $typed = collect(is_array($typed) ? array_slice($typed, 0, 1000) : [])->filter(fn ($r) => is_array($r))
            ->map(fn ($r) => array_map(fn ($k) => is_scalar($r[$k] ?? null) ? trim((string) $r[$k]) : '', array_combine(self::ROW, self::ROW)))
            ->filter(fn ($r) => implode('', array_diff_key($r, ['date' => 1])) !== '')->values();
        [$groups, $wrong] = $this->read($typed, $head, $kind, $opening, $user);

        $again = function (string $say, array $more = []) use ($request, $kind, $typed, $wrong) {
            return $request->expectsJson() ? response()->json(['error' => $say, 'wrong' => (object) $wrong] + $more, 422)
                : redirect()->route('bulk.show', $kind)->withInput($request->except('photos', 'rows'))->with(['bulk' => $typed->all(), 'bulk_wrong' => $wrong, 'error' => $say] + (isset($more['repeat']) ? ['bulk_repeat' => true] : []));
        };
        if ($typed->isEmpty()) {
            return $again(__('Nothing to save. Fill at least one row.'));
        }
        if ($wrong) {
            return $again(__('Nothing is saved yet. Correct the red rows (:n) and save again.', ['n' => count($wrong)]));
        }
        if ($kind !== 'dispatch' && ! $request->boolean('same_invoice')) {
            $repeat = [];
            foreach ($groups as $g) {
                if ($g['party'] && $g['bill'] && $old = Receipt::where(['supplier_id' => $g['party']->id, 'invoice_no' => $g['bill'], 'status' => 'posted'])->first()) {
                    $repeat[] = __('Bill :no was already entered on :date.', ['no' => $old->invoice_no, 'date' => Fmt::date($old->received_on)]);
                }
            }
            if ($repeat) {
                return $again(implode(' ', array_unique($repeat)), ['repeat' => true]);
            }
        }
        $people = ['requested_by' => $head['requested_by'] ?? null, 'received_by' => $head['received_by'] ?? null, 'remark' => $head['remark'] ?? null];
        // With the approval step on, goods leave only when somebody who may approve has saved or checked them.
        $approve = ! Setting::approval() || $user->allows('issues.approve');
        try {
            $made = DB::transaction(function () use ($groups, $kind, $opening, $stock, $user, $people, $approve, $request) {
                $out = [];
                foreach ($groups as $g) {
                    $in = ['supplier_id' => $opening ? null : $this->party($g), 'invoice_no' => $opening ? null : $g['bill'], 'bill_date' => $opening ? null : $g['bill_date']];
                    $place = $kind === 'add' ? null : $this->place($g);
                    $plain = array_map(fn ($l) => array_diff_key($l, ['remark' => 1]), $g['lines']);
                    $out[] = match ($kind) {
                        'add' => $stock->createReceipt($in + ['received_on' => $g['date'], 'type' => $opening ? 'opening' : 'purchase', 'remark' => $people['remark'], 'created_by' => $user->id], $g['lines']),
                        'dispatch' => tap($stock->saveIssue(null, $people + ['issued_on' => $g['date'], 'destination_id' => $place, 'created_by' => $user->id], $plain, true),
                            fn ($i) => $approve && $stock->approveIssue($i, Setting::approval() ? $user->id : null)),
                        'donate' => $stock->donate($g['date'], $in, $people + ['destination_id' => $place], $g['lines'], $user->id, $approve, $request->boolean('handed_over')),
                    };
                }

                return $out;
            }, 10);
        } catch (RegisterException $e) {
            return $again($e->getMessage());
        }
        Photo::keep($request, $made);
        $say = $this->said($kind, $made, $typed->count(), $approve);
        $url = $this->next($kind, $made, $user);

        return $request->expectsJson() ? tap(response()->json(['url' => $url]), fn () => session()->flash('done', $say)) : redirect($url)->with('done', $say);
    }

    /** Checks every row and puts rows of the same day, party, bill and place together. @return array{0: array, 1: array} */
    private function read($typed, array $head, string $kind, bool $opening, $user): array
    {
        $items = $this->byName(Item::visibleTo($user)->where('is_active', true)->get());
        $parties = $this->byName(Supplier::all());
        $places = $this->byName(Destination::all());
        $own = ['date', 'bill_date', ...($kind === 'dispatch' || $opening ? [] : ['party', 'bill']), ...($kind === 'add' ? [] : ['place'])];
        $label = ['date' => __('Date'), 'party' => __('Party / supplier'), 'bill' => __('Bill number'), 'bill_date' => __('Bill date'), 'place' => __('Where'), 'item' => __('Item'), 'cartons' => __('Cartons'), 'quantity' => __('Quantity'), 'remark' => __('Remark')];
        $rules = ['date' => 'required|date_format:Y-m-d|before_or_equal:today|after:2000-01-01', 'bill' => 'max:60', 'bill_date' => 'nullable|date_format:Y-m-d|before_or_equal:today|after:2000-01-01',
            'party' => ($kind === 'add' && ! $opening ? 'required|' : '').'max:150', 'place' => ($kind === 'add' ? '' : 'required|').'max:150', 'item' => 'required', 'cartons' => 'nullable|numeric|min:0|max:999999', 'quantity' => 'nullable|numeric|min:0|max:9999999', 'remark' => 'max:1000'];
        $groups = $wrong = [];
        foreach ($typed as $n => $r) {
            // A party of its own means a bill of its own; the bill above the table then does not count.
            $ownParty = $r['party'] !== '' && Templates::norm($r['party']) !== Templates::norm((string) ($head['party'] ?? ''));
            foreach ($own as $k) {
                if ($r[$k] === '' && ! ($ownParty && in_array($k, ['bill', 'bill_date'], true))) {
                    $r[$k] = trim((string) ($head[$k] ?? ''));
                }
            }
            $bad = array_map(fn ($m) => $m[0], Validator::make($r, $rules, [], $label)->errors()->toArray());
            foreach (['date', 'bill_date'] as $d) {
                if ($r[$d] !== '' && ! preg_match('/^\d{4}-\d\d-\d\d$/', $r[$d])) {
                    $bad[$d] = __('Write the date as DD-MM-YYYY');
                }
            }
            $item = $items[Templates::norm($r['item'])] ?? null;
            if (! $item && ! isset($bad['item'])) {
                $bad['item'] = __('This item is not in your list.');
            }
            $party = $parties[Templates::norm($r['party'])] ?? null;
            if ($r['party'] !== '' && ! $party && ! isset($bad['party']) && ! $user->allows('masters.people')) {
                $bad['party'] = __('This party is not in the list. Ask the admin to add it.');
            }
            $place = $places[Templates::norm($r['place'])] ?? null;
            if ($r['place'] !== '' && ! $place && ! isset($bad['place']) && ! $user->allows('masters.dispatch')) {
                $bad['place'] = __('This place is not in the list. Ask the admin to add it.');
            }
            $c = isset($bad['cartons']) ? 0 : (float) $r['cartons'];
            $q = isset($bad['quantity']) ? 0 : round((float) $r['quantity'], 2);
            if ($item && $item->pack_size && $q == 0 && $c > 0) {
                $q = round($c * $item->pack_size);
            }
            if (! isset($bad['quantity'])) {
                if ($q <= 0) {
                    $bad['quantity'] = __('Enter a quantity.');
                } elseif ($item && $item->unit === 'piece' && abs($q - round($q)) > 0.001) {
                    $bad['quantity'] = __('Pieces must be a whole number.');
                }
            }
            if ($bad) {
                $wrong[$n] = $bad;

                continue;
            }
            $key = implode("\x1f", [$r['date'], Templates::norm($party?->name_en ?? $r['party']), Templates::norm($r['bill']), $r['bill_date'], Templates::norm($place?->name_en ?? $r['place'])]);
            $groups[$key] ??= ['date' => $r['date'], 'party' => $party, 'new_party' => $r['party'], 'bill' => $r['bill'] ?: null, 'bill_date' => $r['bill_date'] ?: null, 'place' => $place, 'new_place' => $r['place'], 'lines' => []];
            $groups[$key]['lines'][] = ['item_id' => $item->id, 'quantity' => $q, 'cartons' => $item->pack_size && $c > 0 ? $c : null, 'remark' => $r['remark'] ?: null];
        }

        return [$groups, $wrong];
    }

    private function party(array $g): ?int
    {
        return $g['party']?->id ?? ($g['new_party'] === '' ? null : ($this->byName(Supplier::all())[Templates::norm($g['new_party'])] ?? Supplier::create(['name_en' => $g['new_party']]))->id);
    }

    private function place(array $g): int
    {
        return $g['place']?->id ?? ($this->byName(Destination::all())[Templates::norm($g['new_place'])] ?? Destination::create(['name_en' => $g['new_place'], 'type' => 'other']))->id;
    }

    /** Names in both languages, for finding what was typed. */
    private function byName($models): array
    {
        $out = [];
        foreach ($models as $m) {
            foreach (array_filter([$m->name_hi, $m->name_en]) as $n) {
                $out[Templates::norm($n)] = $m;
            }
        }

        return $out;
    }

    private function said(string $kind, array $made, int $n, bool $approve): string
    {
        $ids = array_map(fn ($d) => $d->id, $made);
        $table = $kind === 'add' ? ['receipt_lines', 'receipt_id'] : ['issue_lines', 'issue_id'];
        $vr = Vouchers::span(DB::table($table[0])->whereIn($table[1], $ids)->orderBy('id')->pluck('vr_no')->all());
        if ($kind === 'add') {
            return __(':n lines saved. VR numbers: :list. Stock is updated.', ['n' => $n, 'list' => $vr]);
        }
        if (! $approve) {
            return __(':n lines saved. VR numbers: :list. The manager will approve it.', ['n' => $n, 'list' => $vr]);
        }
        $pass = Issue::whereIn('id', $ids)->orderBy('gate_pass_no')->pluck('gate_pass_no')->join(', ');

        return $kind === 'donate'
            ? __(':n lines donated. They are in the register as received and as sent. Gate pass number: :pass.', ['n' => $n, 'pass' => $pass])
            : __(':n lines sent. VR numbers: :list. Gate pass number: :pass. Stock is updated.', ['n' => $n, 'list' => $vr, 'pass' => $pass]);
    }

    /** One entry is opened; of several the list is shown. */
    private function next(string $kind, array $made, $user): string
    {
        [$may, $what] = $kind === 'add' ? ['receipts.view', 'receipts'] : ['issues.view', 'issues'];
        if ($user->isWorker() || ! $user->allows($may)) {
            return route('mine');
        }

        return count($made) === 1 ? route("$what.show", $made[0]) : route("$what.index", $kind === 'donate' ? ['direct' => 1] : []);
    }
}
