<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Models\ImportBatch;
use App\Models\Issue;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\Person;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\StockCorrection;
use App\Models\Supplier;
use App\Services\BackupService;
use App\Services\Exporter;
use App\Services\Import\ImportService;
use App\Services\Import\Templates;
use App\Services\ReportService;
use App\Services\SheetExporter;
use App\Support\Table;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DataController extends Controller
{
    /** Importing a list needs the same permission as typing it in. */
    private const NEEDS = ['workbook' => 'data.all', 'receipts' => 'receipts.create', 'issues' => 'issues.approve', 'items' => 'masters.items', 'destinations' => 'masters.dispatch', 'people' => 'masters.people'];

    private function mayOpen(Request $request, ImportBatch $batch): void
    {
        $u = $request->user();
        abort_unless($u->allows(self::NEEDS[$batch->type]) && ($batch->created_by === $u->id || $u->allows('data.all')), 403);
    }

    /** The old workbook's own layout, filled from the register. */
    public function sheet(Request $request, SheetExporter $sheets)
    {
        @set_time_limit(300);
        $xls = $request->input('type') === 'xls';
        $path = tempnam(sys_get_temp_dir(), 'sht');
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'type' => 'nullable|string']);
        $book = $sheets->build($request->user(), $f['from'] ?? null, $f['to'] ?? null, $request->boolean('vr'));
        $period = ($f['from'] ?? null ? ' from '.$f['from'] : '').($f['to'] ?? null ? ' to '.$f['to'] : '') ?: ' '.now()->format('Y-m-d');
        ($xls ? new Xls($book) : new Xlsx($book))->save($path);

        return response()->download($path, 'FREE CLOTH DISTRIBUTION GIFT DETAILS'.$period.($xls ? '.xls' : '.xlsx'))->deleteFileAfterSend();
    }

    public function index(Request $request, BackupService $backups)
    {
        $u = $request->user();
        abort_unless($u->allows('data.export') || $u->allows('data.import') || $u->allows('data.backup'), 403);

        return view('data.index', ['types' => array_values(array_filter(Templates::TYPES, fn ($t) => $u->allows(self::NEEDS[$t]))),
            'batches' => ImportBatch::with('creator')->when(! $u->allows('data.all'), fn ($q) => $q->where('created_by', $u->id))->latest('id')->limit(15)->get(), 'backups' => array_slice($backups->list(), 0, 10),
            'workbookDone' => ImportBatch::where(['type' => 'workbook', 'status' => 'confirmed'])->exists()]);
    }

    /** An empty sheet with the right headings, a second tab listing the allowed names, and one example row. */
    public function template(string $type, Exporter $exporter)
    {
        abort_unless(in_array($type, Templates::TYPES, true), 404);
        $t = Templates::table($type);
        $tabs = [$t];
        if (in_array($type, ['receipts', 'issues'], true)) {
            $names = (new Table(__('Names to use')))->column('item', __('Item'))->column('place', __('Destination'))->column('person', __('Person'))->column('supplier', __('Party / supplier'));
            $cols = ['item' => Item::visibleTo(auth()->user())->active()->orderBy('category_id')->orderBy('sort_order')->get(), 'place' => Destination::active()->get()->sortBy('name')->values(), 'person' => Person::active()->get()->sortBy('name')->values(), 'supplier' => Supplier::active()->get()->sortBy('name')->values()];
            for ($i = 0; $i < max(array_map('count', $cols)); $i++) {
                $names->row(array_map(fn ($c) => isset($c[$i]) ? $c[$i]->name : null, $cols));
            }
            $tabs[] = $names;
        }
        $book = $exporter->workbook($tabs, true);
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        (new Xlsx($book))->save($path);

        return response()->download($path, "$type-empty.xlsx")->deleteFileAfterSend();
    }

    /** Everything in one workbook, one tab per list. */
    public function export(Request $request, Exporter $exporter, ReportService $reports)
    {
        @set_time_limit(300);
        $me = $request->user();
        $ids = $me->itemIds();
        $lines = ['lines' => fn ($l) => $l->when($ids !== null, fn ($l) => $l->whereIn('item_id', $ids))->with('item')];
        $receipts = Templates::table('receipts')->column('vr', __('VR no.'))->column('status', __('Status'));
        foreach (Receipt::visibleTo($me)->with($lines + ['supplier' => fn ($q) => $q, 'destination' => fn ($q) => $q])->orderBy('received_on')->orderBy('id')->get() as $r) {
            foreach ($r->lines as $l) {
                $receipts->row(['vr' => $l->vr_no, 'bill_date' => $r->bill_date, 'date' => $r->received_on, 'item' => $l->item->name, 'quantity' => $l->quantity, 'type' => __('receipt.'.$r->type), 'supplier' => $r->supplier?->name, 'destination' => $r->destination?->name, 'invoice' => $r->invoice_no, 'remark' => $l->remark ?: $r->remark, 'status' => \App\Support\Fmt::status($r->status)]);
            }
        }
        $issues = Templates::table('issues')->column('vr', __('VR no.'))->column('by', __('Issued by'))->column('no', __('Gate pass number'))->column('status', __('Status'));
        Setting::approval() && $issues->column('review', __('Reviewed by'));
        foreach (Issue::visibleTo($me)->with($lines + array_fill_keys(['destination', 'requester', 'receiver', 'creator', 'approver'], fn ($q) => $q))->orderBy('issued_on')->orderBy('id')->get() as $i) {
            foreach ($i->lines as $l) {
                $issues->row(['vr' => $l->vr_no, 'by' => $i->issuedBy(), 'review' => $i->reviewedBy(), 'date' => $i->issued_on, 'destination' => $i->destination->name, 'item' => $l->item->name, 'quantity' => $l->quantity, 'requested_by' => $i->requester?->name, 'received_by' => $i->receiver?->name, 'remark' => $i->remark, 'no' => $i->gate_pass_no, 'status' => \App\Support\Fmt::status($i->status)]);
            }
        }
        $corrections = (new Table(__('Stock corrections')))->column('vr', __('VR no.'))->column('date', __('Date'), 'date')->column('item', __('Item'))->column('system', __('In the register'), 'qty')->column('counted', __('Counted'), 'qty')->column('diff', __('Difference'), 'qty')->column('reason', __('Reason'))->column('status', __('Status'));
        foreach (StockCorrection::with('item')->when($ids !== null, fn ($q) => $q->whereIn('item_id', $ids))->orderBy('id')->get() as $c) {
            $corrections->row(['vr' => $c->vr_no, 'date' => $c->corrected_on, 'item' => $c->item->name, 'system' => $c->system_quantity, 'counted' => $c->counted_quantity, 'diff' => $c->quantity, 'reason' => $c->reason, 'status' => \App\Support\Fmt::status($c->status)]);
        }
        $rates = (new Table(__('Item prices')))->column('item', __('Item'))->column('rate', __('Price (Rs.)'), 'money')->column('from', __('From date'), 'date')->column('to', __('To date'), 'date');
        $all = ItemPrice::orderBy('from_date')->get()->groupBy('item_id');
        foreach (Item::visibleTo($me)->orderBy('category_id')->orderBy('sort_order')->get() as $i) {
            foreach ($all[$i->id] ?? [] as $p) {
                $rates->row(['item' => $i->name, 'rate' => $p->rate, 'from' => $p->from_date, 'to' => $p->to_date]);
            }
        }

        return $exporter->xlsx([$receipts, $issues, $corrections, $reports->build('years', []), $reports->build('summary', []), MasterController::export('items', Item::visibleTo($me)->get()), ...($me->allows('values.view') ? [$rates] : []),
            MasterController::export('destinations', Destination::all()), MasterController::export('people', Person::all()), MasterController::export('suppliers', Supplier::all())], 'all-data');
    }

    public function upload(Request $request, ImportService $imports)
    {
        $data = $request->validate(['type' => ['required', Rule::in(['workbook', ...Templates::TYPES])], 'file' => 'required|file|max:20480|extensions:xls,xlsx,csv']);
        abort_unless($request->user()->allows(self::NEEDS[$data['type']]), 403);
        $file = $request->file('file');
        // Keep the real extension: the reader uses it to tell .csv from the Excel formats.
        $path = $file->move(sys_get_temp_dir(), uniqid('imp').'.'.strtolower($file->getClientOriginalExtension()))->getPathname();
        try {
            $batch = $imports->read($path, $file->getClientOriginalName(), $data['type'], $request->user()->id);
        } finally {
            @unlink($path);
        }

        return redirect()->route('data.review', $batch);
    }

    public function review(Request $request, ImportBatch $batch, ImportService $imports)
    {
        $this->mayOpen($request, $batch);
        $counts = $batch->rows()->groupBy('level')->selectRaw('level, COUNT(*) n')->pluck('n', 'level');
        $show = $request->input('show', ($counts['error'] ?? 0) + ($counts['check'] ?? 0) ? 'check' : 'all');
        $rows = $batch->rows()->where('kind', '!=', 'rate')
            ->when($show === 'check', fn ($q) => $q->whereIn('level', ['check', 'error']))->when($show === 'fixed', fn ($q) => $q->where('level', 'fixed'))
            ->when((string) $request->input('text'), function ($q, $v) {
                foreach (Search::words(mb_substr($v, 0, 100)) as $w) {
                    $q->where(fn ($q) => array_map(fn ($x) => $q->orWhereRaw("payload like ? escape '!'", [$x]), [Search::like($w), Search::like(trim(json_encode($w), '"'))]));
                }
            })
            ->orderByRaw("CASE level WHEN 'error' THEN 0 ELSE 1 END")->orderBy('id')->paginate(Search::perPage(50))->withQueryString();

        return view('data.review', ['batch' => $batch, 'rows' => $rows, 'counts' => $counts, 'show' => $show, 'items' => Item::whereNotNull('code')->get()->keyBy('code'),
            'selected' => $batch->rows()->where('kind', '!=', 'rate')->where('include', true)->where('level', '!=', 'error')->count(),
            'comparison' => $batch->type === 'workbook' && $batch->status === 'confirmed' ? $imports->comparison($batch) : []]);
    }

    /** Save ticks and corrected dates of the rows shown on the page. */
    public function change(Request $request, ImportBatch $batch, ImportService $imports)
    {
        $this->mayOpen($request, $batch);
        abort_unless($batch->status === 'review', 422);
        $request->validate(['seen' => 'array', 'seen.*' => 'integer', 'date' => 'array', 'date.*' => 'nullable|date|before_or_equal:today|after:2000-01-01']);
        foreach ($batch->rows()->whereIn('id', $request->input('seen', []))->get() as $row) {
            $row->include = $row->level !== 'error' && $request->boolean("include.$row->id");
            $date = $request->input("date.$row->id");
            if ($date && isset($row->payload['date']) && $date !== $row->payload['date']) {
                $row->payload = ['date' => $date] + $row->payload;
            }
            $row->save();
        }

        return back()->with('done', __('Changes saved.'));
    }

    public function confirm(Request $request, ImportBatch $batch, ImportService $imports, BackupService $backups)
    {
        $this->mayOpen($request, $batch);
        $request->validate(['merge' => 'array', 'merge.*' => 'string']);
        $backups->make('before-import');
        $n = $imports->confirm($batch, $request->input('merge', []), $request->user()->id);

        return redirect()->route('data.review', $batch)->with('done', __('Import finished. :n entries added.', ['n' => $n]));
    }

    public function discard(Request $request, ImportBatch $batch)
    {
        $this->mayOpen($request, $batch);
        abort_unless($batch->status === 'review', 422);
        $batch->rows()->delete();
        $batch->update(['status' => 'discarded']);

        return redirect()->route('data.index')->with('done', __('Import discarded. Nothing was changed.'));
    }

    public function backup(BackupService $backups)
    {
        $made = $backups->make();
        cache()->forever('backup-warning', $made['warning']);

        return back()->with('done', __('Backup made.'))->with('warning', $made['warning'] ? __(...$made['warning']) : null);
    }

    public function downloadBackup(string $file, BackupService $backups)
    {
        $path = $backups->folder().'/'.basename($file);
        abort_unless(preg_match('/^backup-[\w-]+\.zip$/', $file) && is_file($path), 404);

        return response()->download($path);
    }
}
