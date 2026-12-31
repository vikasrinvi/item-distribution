<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsLines;
use App\Exceptions\RegisterException;
use App\Models\Destination;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\Supplier;
use App\Services\Exporter;
use App\Services\Vouchers;
use App\Services\Import\Templates;
use App\Services\StockService;
use App\Support\Fmt;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ReceiptController extends Controller
{
    use ReadsLines;

    public function index(Request $request, Exporter $exporter)
    {
        $f = $request->validate(['text' => 'nullable|string|max:100', 'type' => 'nullable|in:'.implode(',', Receipt::TYPES), 'status' => 'nullable|in:posted,cancelled', 'per' => 'nullable|integer', 'vr' => 'nullable|string|max:30', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'item' => 'nullable|integer', 'supplier' => 'nullable|integer', 'missing' => 'nullable|boolean', 'format' => 'nullable|string']);
        $ids = $request->user()->itemIds();
        $q = Receipt::visibleTo($request->user())->with(['lines' => fn ($l) => $l->when($ids !== null, fn ($l) => $l->whereIn('item_id', $ids))->with('item'), 'supplier', 'destination', 'creator'])
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('received_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('received_on', '<=', $v))
            ->when($f['supplier'] ?? null, fn ($q, $v) => $q->where('supplier_id', $v))->when($f['item'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('item_id', $v)))
            ->when($f['vr'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => Vouchers::where($l, $v)))
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['text'] ?? null, fn ($q, $v) => Search::in($q, $v, ['invoice_no', 'remark'], ['supplier', 'destination', 'creator'], 'received_on', true, $ids))
            ->when($f['missing'] ?? null, fn ($q) => $q->where('type', 'purchase')->where('status', 'posted')->whereNull('supplier_id'))
            ->orderByDesc('received_on')->orderByDesc('id');
        if ($format = $f['format'] ?? null) {
            $t = Templates::table('receipts')->column('vr', __('VR no.'))->column('status', __('Status'))->column('by', __('Entered by'));
            foreach ($q->get() as $r) {
                foreach (Search::lines($r->lines, $f['text'] ?? null) as $l) {
                    $t->row(['date' => $r->received_on, 'item' => $l->item->name, 'quantity' => $l->quantity, 'type' => __('receipt.'.$r->type), 'supplier' => $r->supplier?->name,
                        'destination' => $r->destination?->name, 'invoice' => $r->invoice_no, 'bill_date' => $r->bill_date, 'remark' => $l->remark ?: $r->remark, 'vr' => $l->vr_no, 'status' => Fmt::status($r->status), 'by' => $r->enteredBy()]);
                }
            }

            return $exporter->respond($t, $format) ?? abort(404);
        }

        return view('receipts.index', ['receipts' => $q->paginate(Search::perPage(30))->withQueryString(), 'items' => Item::visibleTo($request->user())->orderBy('category_id')->orderBy('sort_order')->get(), 'suppliers' => Supplier::all()->sortBy('name')]);
    }

    public function create()
    {
        return view('receipts.create', $this->shelf() + ['suppliers' => $this->byUse(Supplier::class, 'receipts', 'supplier_id'), 'places' => $this->byUse(Destination::class, 'issues', 'destination_id')]);
    }

    public function store(Request $request, StockService $stock)
    {
        $data = $request->validate([
            'received_on' => 'required|date|before_or_equal:today|after:2000-01-01',
            'type' => ['required', Rule::in($request->user()->isWorker() ? ['purchase', 'return'] : Receipt::TYPES)],
            'destination_id' => 'nullable|required_if:type,return|exists:destinations,id',
            'remark' => 'nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:8192',
        ]);
        $lines = $this->lines($request);
        $data += $this->chosen($request, $data['received_on'], $lines);
        if ($data['type'] !== 'return') {
            $data['destination_id'] = null;
        }
        $data += $data['type'] === 'purchase' ? $this->bill($request) : ['supplier_id' => null, 'invoice_no' => null, 'bill_date' => null];
        if (! empty($data['invoice_no']) && ! empty($data['supplier_id']) && ! $request->boolean('same_invoice')
            && $old = Receipt::where(['supplier_id' => $data['supplier_id'], 'invoice_no' => $data['invoice_no'], 'status' => 'posted'])->first()) {
            return back()->withInput($request->except('attachment'))->with('repeat', $old->id)
                ->with('error', __('Bill :no was already entered on :date. Save again only if this is a different receipt.', ['no' => $old->invoice_no, 'date' => Fmt::date($old->received_on)]));
        }
        unset($data['attachment']);
        $receipt = $stock->createReceipt($this->withParty($data) + ['created_by' => $request->user()->id], $lines);
        if ($file = $request->file('attachment')) {
            $receipt->updateQuietly(['attachment' => $file->store('attachments', 'local')]);
        }

        return $request->user()->isWorker()
            ? redirect()->route('mine')->with('done', __('Saved. Stock is updated.'))
            : redirect()->route($request->user()->can('receipts.view') ? 'receipts.show' : 'mine', $request->user()->can('receipts.view') ? $receipt : [])->with('done', __('Saved. Stock is updated.'));
    }

    public function show(Request $request, Receipt $receipt)
    {
        $this->mayOpen($request, $receipt);

        return view('receipts.show', ['receipt' => $receipt->load('lines.item', 'supplier', 'destination', 'creator', 'canceller', 'department'),
            'whole' => $receipt->whollyWithin($request->user())]);
    }

    public function file(Request $request, Receipt $receipt)
    {
        $this->mayOpen($request, $receipt);
        abort_unless($receipt->attachment && Storage::disk('local')->exists($receipt->attachment), 404);

        return Storage::disk('local')->response($receipt->attachment);
    }

    public function cancel(Request $request, Receipt $receipt, StockService $stock)
    {
        $data = $request->validate(['reason' => 'required|string|max:250']);
        abort_unless($receipt->whollyWithin($request->user()), 403, __('This entry has items of another department.'));
        $stock->cancelReceipt($receipt, $data['reason'], $request->user()->id);

        return redirect()->route('receipts.show', $receipt)->with('done', __('Cancelled. Stock is corrected.'));
    }

    public function edit(Request $request, Receipt $receipt)
    {
        $this->mayCorrect($request, $receipt);

        return view('receipts.edit', $this->correcting($receipt->load('lines.item')) + ['receipt' => $receipt, 'suppliers' => Supplier::all()->sortBy('name')->filter(fn ($s) => $s->is_active || $s->id === $receipt->supplier_id),
            'places' => Destination::all()->sortBy('name')->filter(fn ($s) => $s->is_active || $s->id === $receipt->destination_id)]);
    }

    /** Corrects date, party, bill, items and quantities of a saved entry; the ledger follows. */
    public function update(Request $request, Receipt $receipt, StockService $stock)
    {
        $this->mayCorrect($request, $receipt);
        $data = $request->validate(['received_on' => 'required|date|before_or_equal:today|after:2000-01-01', 'remark' => 'nullable|string|max:1000']
            + ($receipt->type === 'return' ? ['destination_id' => 'required|exists:destinations,id'] : []));
        $data += $receipt->type === 'purchase' ? $this->bill($request) : [];
        $from = min($receipt->received_on->toDateString(), $data['received_on']);
        $lines = $this->correctedLines($request, $receipt);
        $receipt = DB::transaction(fn () => $stock->amend($receipt, $this->withParty($data), $lines), 10);

        return redirect()->route('receipts.show', $receipt)->with('done', $this->correctedMessage($receipt, $from));
    }

    private function mayCorrect(Request $request, Receipt $receipt): void
    {
        abort_unless($receipt->whollyWithin($request->user()), 403, __('This entry has items of another department.'));
        abort_unless($receipt->status === 'posted', 403);
    }

    /** The sheet for typing many lines at once, like Excel. */
    public function grid(Request $request)
    {
        $u = $request->user();
        $items = Item::with('category')->visibleTo($u)->where('is_active', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order, $i->id]);

        return view('receipts.grid', ['items' => $items->map(fn ($i) => ['id' => $i->id, 'name' => $i->name, 'find' => mb_strtolower($i->name_en.' '.$i->name_hi.' '.$i->category->name_en), 'unit' => __('unit.'.$i->unit), 'piece' => $i->unit === 'piece', 'pack' => $i->pack_size])->values(),
            'parties' => Supplier::active()->get()->sortBy('name')->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'find' => mb_strtolower($s->name_en.' '.$s->name_hi)])->values(),
            'newParty' => $u->allows('masters.people'), 'rows' => session('grid', []), 'wrong' => session('grid_wrong', []), 'repeat' => session('grid_repeat', [])]);
    }

    /** Lines with the same date, party and bill become one entry. Either every line is saved or none. */
    public function storeGrid(Request $request, StockService $stock)
    {
        $keys = ['date', 'party', 'bill', 'bill_date', 'item', 'cartons', 'quantity', 'remark'];
        $rows = json_decode((string) $request->input('rows'), true);
        $rows = collect(is_array($rows) ? array_slice($rows, 0, 1000) : [])->filter(fn ($r) => is_array($r))
            ->map(fn ($r) => array_map(fn ($k) => is_scalar($r[$k] ?? null) ? trim((string) $r[$k]) : '', array_combine($keys, $keys)))
            ->filter(fn ($r) => implode('', array_diff_key($r, ['date' => 1])) !== '')->values();
        $wrong = [];
        $items = $this->byName(Item::visibleTo($request->user())->where('is_active', true)->get());
        $parties = $this->byName(Supplier::all());
        $groups = [];
        foreach ($rows as $n => $r) {
            $v = Validator::make($r, ['date' => 'required|date_format:Y-m-d|before_or_equal:today|after:2000-01-01', 'party' => 'required|max:150', 'bill' => 'max:60', 'bill_date' => 'nullable|date_format:Y-m-d|before_or_equal:today|after:2000-01-01',
                'item' => 'required', 'cartons' => 'nullable|numeric|min:0|max:999999', 'quantity' => 'nullable|numeric|min:0|max:9999999', 'remark' => 'max:1000'], [],
                ['date' => __('Date'), 'party' => __('Party / supplier'), 'bill' => __('Bill number'), 'bill_date' => __('Bill date'), 'item' => __('Item'), 'cartons' => __('Cartons'), 'quantity' => __('Quantity'), 'remark' => __('Remark')]);
            $bad = array_map(fn ($m) => $m[0], $v->errors()->toArray());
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
            if (! $party && ! isset($bad['party']) && ! $request->user()->allows('masters.people')) {
                $bad['party'] = __('This party is not in the list. Ask the admin to add it.');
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
            $key = implode("\x1f", [$r['date'], Templates::norm($party?->name_en ?? $r['party']), Templates::norm($r['bill']), $r['bill_date']]);
            $groups[$key] ??= ['data' => ['received_on' => $r['date'], 'type' => 'purchase', 'supplier_id' => $party?->id, 'new_party' => $party ? null : $r['party'], 'invoice_no' => $r['bill'] ?: null, 'bill_date' => $r['bill_date'] ?: null], 'lines' => []];
            $groups[$key]['lines'][] = ['item_id' => $item->id, 'quantity' => $q, 'cartons' => $item->pack_size && $c > 0 ? $c : null, 'remark' => $r['remark'] ?: null];
        }
        $again = fn (string $say, array $more = []) => redirect()->route('receipts.grid')->with(['grid' => $rows->all(), 'grid_wrong' => $wrong, 'error' => $say] + $more);
        if ($rows->isEmpty()) {
            return $again(__('Nothing to save. Fill at least one row.'));
        }
        if ($wrong) {
            return $again(__('Nothing is saved yet. Correct the red rows (:n) and save again.', ['n' => count($wrong)]));
        }
        if (! $request->boolean('same_invoice')) {
            $repeat = [];
            foreach ($groups as $g) {
                if ($g['data']['supplier_id'] && $g['data']['invoice_no'] && $old = $this->sameBill($g['data']['supplier_id'], $g['data']['invoice_no'])) {
                    $repeat[] = __('Bill :no was already entered on :date.', ['no' => $old->invoice_no, 'date' => Fmt::date($old->received_on)]);
                }
            }
            if ($repeat) {
                return $again(implode(' ', array_unique($repeat)), ['grid_repeat' => $repeat]);
            }
        }
        try {
            $made = DB::transaction(function () use ($groups, $stock, $request) {
                $ids = [];
                foreach ($groups as $g) {
                    $ids[] = $stock->createReceipt($this->withParty($g['data']) + ['created_by' => $request->user()->id], $g['lines'])->id;
                }

                return $ids;
            }, 10);
        } catch (RegisterException $e) {
            return $again($e->getMessage());
        }
        $vr = Vouchers::span(DB::table('receipt_lines')->whereIn('receipt_id', $made)->orderBy('id')->pluck('vr_no')->all());

        return redirect()->route($request->user()->can('receipts.view') ? 'receipts.index' : 'mine')
            ->with('done', __(':n lines saved. VR numbers: :list. Stock is updated.', ['n' => $rows->count(), 'list' => $vr]));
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

    /** Bought goods name their party. The bill number and bill date may be left empty. */
    private function bill(Request $request): array
    {
        $new = $request->user()->allows('masters.people');

        return $request->validate([
            'supplier_id' => ($new ? 'nullable|required_without:new_party' : 'required').'|exists:suppliers,id',
            'new_party' => $new ? 'nullable|string|max:150' : 'prohibited',
            'invoice_no' => 'nullable|string|max:60',
            'bill_date' => 'nullable|date|before_or_equal:today|after:2000-01-01',
        ], ['supplier_id.required_without' => __('Choose the party, or type a new name.')], ['supplier_id' => __('Party / supplier'), 'invoice_no' => __('Bill number'), 'bill_date' => __('Bill date')]);
    }

    /** Turns a typed new name into a party of the list, once. */
    private function withParty(array $data): array
    {
        $name = trim((string) ($data['new_party'] ?? ''));
        unset($data['new_party']);
        if ($name !== '') {
            $data['supplier_id'] = ($this->byName(Supplier::all())[Templates::norm($name)] ?? Supplier::create(['name_en' => $name]))->id;
        }

        return $data;
    }

    private function sameBill(int $supplier, string $no): ?Receipt
    {
        return Receipt::where(['supplier_id' => $supplier, 'invoice_no' => $no, 'status' => 'posted'])->first();
    }

    private function mayOpen(Request $request, Receipt $receipt): void
    {
        $u = $request->user();
        abort_unless($receipt->created_by === $u->id || ($u->can('receipts.view') && $receipt->partlyWithin($u)), 403);
    }
}
