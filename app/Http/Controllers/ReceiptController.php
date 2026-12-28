<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsLines;
use App\Models\Destination;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\Supplier;
use App\Services\Exporter;
use App\Services\Import\Templates;
use App\Services\StockService;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ReceiptController extends Controller
{
    use ReadsLines;

    public function index(Request $request, Exporter $exporter)
    {
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'item' => 'nullable|integer', 'supplier' => 'nullable|integer', 'format' => 'nullable|string']);
        $ids = $request->user()->itemIds();
        $q = Receipt::visibleTo($request->user())->with(['lines' => fn ($l) => $l->when($ids !== null, fn ($l) => $l->whereIn('item_id', $ids))->with('item'), 'supplier', 'destination', 'creator'])
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('received_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('received_on', '<=', $v))
            ->when($f['supplier'] ?? null, fn ($q, $v) => $q->where('supplier_id', $v))->when($f['item'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('item_id', $v)))
            ->orderByDesc('received_on')->orderByDesc('id');
        if ($format = $f['format'] ?? null) {
            $t = Templates::table('receipts')->column('status', __('Status'))->column('by', __('Entered by'));
            foreach ($q->get() as $r) {
                foreach ($r->lines as $l) {
                    $t->row(['date' => $r->received_on, 'item' => $l->item->name, 'quantity' => $l->quantity, 'type' => __('receipt.'.$r->type), 'supplier' => $r->supplier?->name,
                        'destination' => $r->destination?->name, 'invoice' => $r->invoice_no, 'remark' => $r->remark, 'status' => __('status.'.$r->status), 'by' => $r->creator?->name]);
                }
            }

            return $exporter->respond($t, $format) ?? abort(404);
        }

        return view('receipts.index', ['receipts' => $q->paginate(30)->withQueryString(), 'items' => Item::visibleTo($request->user())->orderBy('category_id')->orderBy('sort_order')->get(), 'suppliers' => Supplier::all()->sortBy('name')]);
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
            'supplier_id' => 'nullable|exists:suppliers,id',
            'destination_id' => 'nullable|required_if:type,return|exists:destinations,id',
            'invoice_no' => 'nullable|string|max:60',
            'remark' => 'nullable|string|max:1000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:8192',
        ]);
        $lines = $this->lines($request);
        if ($data['type'] !== 'return') {
            $data['destination_id'] = null;
        } else {
            $data['supplier_id'] = null;
        }
        if (! empty($data['invoice_no']) && ! empty($data['supplier_id']) && ! $request->boolean('same_invoice')
            && $old = Receipt::where(['supplier_id' => $data['supplier_id'], 'invoice_no' => $data['invoice_no'], 'status' => 'posted'])->first()) {
            return back()->withInput($request->except('attachment'))->with('repeat', $old->id)
                ->with('error', __('Invoice :no was already entered on :date. Save again only if this is a different receipt.', ['no' => $old->invoice_no, 'date' => Fmt::date($old->received_on)]));
        }
        unset($data['attachment']);
        $receipt = $stock->createReceipt($data + ['created_by' => $request->user()->id], $lines);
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

        return view('receipts.show', ['receipt' => $receipt->load('lines.item', 'supplier', 'destination', 'creator', 'canceller')]);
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

    private function mayOpen(Request $request, Receipt $receipt): void
    {
        $u = $request->user();
        abort_unless($receipt->created_by === $u->id || ($u->can('receipts.view') && $receipt->partlyWithin($u)), 403);
    }
}
