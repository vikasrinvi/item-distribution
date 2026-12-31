<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsLines;
use App\Models\Destination;
use App\Models\Item;
use App\Models\Photo;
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
            ->when($f['missing'] ?? null, fn ($q) => $q->where('type', 'purchase')->where('status', 'posted')->whereNull('supplier_id')->whereDoesntHave('donation'))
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
        ]);
        Photo::check($request);
        $lines = $this->lines($request);
        $data += $this->chosen($request, $data['received_on'], $lines);
        if ($data['type'] !== 'return') {
            $data['destination_id'] = null;
        }
        $data += $data['type'] === 'purchase' ? $this->bill($request) : ['supplier_id' => null, 'invoice_no' => null, 'bill_date' => null];
        if (! empty($data['invoice_no']) && ! empty($data['supplier_id']) && ! $request->boolean('same_invoice')
            && $old = Receipt::where(['supplier_id' => $data['supplier_id'], 'invoice_no' => $data['invoice_no'], 'status' => 'posted'])->first()) {
            return back()->withInput($request->except('photos'))->with('repeat', $old->id)
                ->with('error', __('Bill :no was already entered on :date. Save again only if this is a different receipt.', ['no' => $old->invoice_no, 'date' => Fmt::date($old->received_on)]));
        }
        $receipt = $stock->createReceipt($this->withParty($data) + ['created_by' => $request->user()->id], $lines);
        Photo::keep($request, $receipt);

        return $request->user()->isWorker()
            ? redirect()->route('mine')->with('done', __('Saved. Stock is updated.'))
            : redirect()->route($request->user()->can('receipts.view') ? 'receipts.show' : 'mine', $request->user()->can('receipts.view') ? $receipt : [])->with('done', __('Saved. Stock is updated.'));
    }

    public function show(Request $request, Receipt $receipt)
    {
        $this->mayOpen($request, $receipt);

        return view('receipts.show', ['receipt' => $receipt->load('lines.item', 'supplier', 'destination', 'creator', 'canceller', 'department', 'donation'),
            'whole' => $receipt->whollyWithin($request->user())]);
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

    private function mayOpen(Request $request, Receipt $receipt): void
    {
        $u = $request->user();
        abort_unless($receipt->created_by === $u->id || ($u->can('receipts.view') && $receipt->partlyWithin($u)), 403);
    }
}
