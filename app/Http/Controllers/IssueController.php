<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsLines;
use App\Models\Destination;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Setting;
use App\Services\Exporter;
use App\Services\Vouchers;
use App\Services\Import\Templates;
use App\Services\StockService;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class IssueController extends Controller
{
    use ReadsLines;

    public function index(Request $request, Exporter $exporter)
    {
        $f = $request->validate(['text' => 'nullable|string|max:100', 'per' => 'nullable|integer', 'vr' => 'nullable|string|max:30', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'item' => 'nullable|integer', 'destination' => 'nullable|integer', 'person' => 'nullable|integer', 'direct' => 'nullable|boolean',
            'status' => ['nullable', Rule::in(Issue::STATUSES)], 'format' => 'nullable|string']);
        $ids = $request->user()->itemIds();
        $q = Issue::visibleTo($request->user())->with(['lines' => fn ($l) => $l->when($ids !== null, fn ($l) => $l->whereIn('item_id', $ids))->with('item'), 'destination', 'requester', 'receiver', 'creator', 'approver'])
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('issued_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('issued_on', '<=', $v))
            ->when($f['vr'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => Vouchers::where($l, $v)))
            ->when($f['direct'] ?? null, fn ($q) => $q->whereNotNull('receipt_id'))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['destination'] ?? null, fn ($q, $v) => $q->where('destination_id', $v))
            ->when($f['person'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('requested_by', $v)->orWhere('received_by', $v)))
            ->when($f['item'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => $l->where('item_id', $v)))
            ->when($f['text'] ?? null, fn ($q, $v) => Search::in($q, $v, ['gate_pass_no', 'remark'], ['destination', 'requester', 'receiver', 'creator', 'vehicle', 'driver'], 'issued_on', true, $ids))
            ->orderByDesc('issued_on')->orderByDesc('id');
        if ($format = $f['format'] ?? null) {
            $t = Templates::table('issues')->column('vr', __('VR no.'))->column('no', __('Gate pass number'))->column('status', __('Status'))->column('by', __('Issued by'));
            Setting::approval() && $t->column('review', __('Reviewed by'));
            foreach ($q->get() as $i) {
                foreach (Search::lines($i->lines, $f['text'] ?? null) as $l) {
                    $t->row(['date' => $i->issued_on, 'destination' => $i->destination->name, 'item' => $l->item->name, 'quantity' => $l->quantity, 'requested_by' => $i->requester?->name,
                        'received_by' => $i->receiver?->name, 'remark' => $i->remark, 'no' => $i->gate_pass_no, 'status' => \App\Support\Fmt::status($i->status), 'by' => $i->issuedBy(), 'vr' => $l->vr_no, 'review' => $i->reviewedBy()]);
                }
            }

            return $exporter->respond($t, $format) ?? abort(404);
        }

        return view('issues.index', ['issues' => $q->paginate(Search::perPage(30))->withQueryString(), 'items' => Item::visibleTo($request->user())->orderBy('category_id')->orderBy('sort_order')->get(), 'places' => Destination::all()->sortBy('name'),
            'people' => Person::all()->sortBy('name'), 'counts' => Issue::visibleTo($request->user())->when($f['direct'] ?? null, fn ($q) => $q->whereNotNull('receipt_id'))->when($f['from'] ?? null, fn ($q, $v) => $q->where('issued_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('issued_on', '<=', $v))->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status')]);
    }

    public function create()
    {
        return $this->form(new Issue(['issued_on' => now()->toDateString()]));
    }

    public function edit(Request $request, Issue $issue)
    {
        $this->mayChange($request, $issue);

        return $this->form($issue->load('lines'));
    }

    private function form(Issue $issue)
    {
        return view('issues.form', $this->shelf($issue->lines->pluck('item_id')->all()) + ['issue' => $issue,
            'places' => $this->byUse(Destination::class, 'issues', 'destination_id'), 'people' => $this->byUse(Person::class, 'issues', 'requested_by')]);
    }

    public function store(Request $request, StockService $stock)
    {
        return $this->save($request, null, $stock);
    }

    public function update(Request $request, Issue $issue, StockService $stock)
    {
        $this->mayChange($request, $issue);

        return $this->save($request, $issue, $stock);
    }

    private function save(Request $request, ?Issue $issue, StockService $stock)
    {
        $data = $request->validate(['issued_on' => 'required|date|before_or_equal:today|after:2000-01-01'] + self::RULES);
        Photo::check($request);
        $lines = $this->lines($request);
        $data += $this->chosen($request, $data['issued_on'], $lines);
        $user = $request->user();
        $do = $request->input('do', 'submit');
        $data += $issue ? [] : ['created_by' => $user->id];
        if (! Setting::approval() && $do !== 'draft') {
            // No second person looks at it: the goods leave the stock at once.
            $issue = DB::transaction(fn () => $stock->approveIssue($stock->saveIssue($issue, $data, $lines, true), null), 10);
            Photo::keep($request, $issue);
            $done = __('Saved. Stock is updated. Gate pass number :no.', ['no' => $issue->gate_pass_no]);

            return $user->isWorker() || ! $user->can('issues.view') ? redirect()->route('mine')->with('done', $done) : redirect()->route('issues.show', $issue)->with('done', $done);
        }
        if ($do === 'approve') {
            abort_unless($user->can('issues.approve'), 403);
            $issue = DB::transaction(fn () => $stock->approveIssue($stock->saveIssue($issue, $data, $lines, true), $user->id));
            Photo::keep($request, $issue);

            return redirect()->route('issues.show', $issue)->with('done', __('Approved. Gate pass number :no.', ['no' => $issue->gate_pass_no]));
        }
        $issue = $stock->saveIssue($issue, $data, $lines, $do !== 'draft');
        Photo::keep($request, $issue);
        $msg = $do === 'draft' ? __('Draft saved.') : __('Saved. The manager will approve it.');

        return $user->isWorker() || ! $user->can('issues.view') ? redirect()->route('mine')->with('done', $msg) : redirect()->route('issues.show', $issue)->with('done', $msg);
    }

    /** An approved entry is corrected line by line, so its gate pass and VR numbers stay. */
    public function correct(Request $request, Issue $issue)
    {
        $this->mayCorrect($request, $issue);
        $of = fn (string $class, array $ids) => $class::all()->filter(fn ($x) => $x->is_active || in_array($x->id, $ids, true))->sortBy('name');

        return view('issues.correct', $this->correcting($issue->load('lines.item')) + ['issue' => $issue, 'places' => $of(Destination::class, [$issue->destination_id]), 'people' => $of(Person::class, [$issue->requested_by, $issue->received_by])]);
    }

    public function saveCorrection(Request $request, Issue $issue, StockService $stock)
    {
        $this->mayCorrect($request, $issue);
        $data = $request->validate(['issued_on' => 'required|date|after:2000-01-01|before_or_equal:'.($issue->dispatched_on?->toDateString() ?? 'today')] + self::RULES);
        $from = min($issue->issued_on->toDateString(), $data['issued_on']);
        $issue = $stock->amend($issue, $data, $this->correctedLines($request, $issue));

        return redirect()->route('issues.show', $issue)->with('done', $this->correctedMessage($issue, $from));
    }

    private const RULES = [
        'destination_id' => 'required|exists:destinations,id',
        'requested_by' => 'nullable|exists:people,id',
        'received_by' => 'nullable|exists:people,id',
        'remark' => 'nullable|string|max:1000',
    ];

    private function mayCorrect(Request $request, Issue $issue): void
    {
        $this->wholly($request, $issue);
        abort_unless($issue->status === 'approved', 403);
    }

    public function show(Request $request, Issue $issue, StockService $stock)
    {
        $this->mayOpen($request, $issue);

        return view('issues.show', ['issue' => $issue->load('lines.item', 'destination', 'requester', 'receiver', 'creator', 'approver', 'canceller', 'department', 'vehicle', 'driver', 'source'), 'whole' => $issue->whollyWithin($request->user()), 'balances' => $stock->balances()]);
    }

    public function approve(Request $request, Issue $issue, StockService $stock)
    {
        $this->wholly($request, $issue);
        $issue = $stock->approveIssue($issue, Setting::approval() ? $request->user()->id : null);

        return redirect()->route('issues.show', $issue)->with('done', ! Setting::approval() ? __('Saved. Stock is updated. Gate pass number :no.', ['no' => $issue->gate_pass_no]) : __('Approved. Gate pass number :no.', ['no' => $issue->gate_pass_no]));
    }

    public function reject(Request $request, Issue $issue, StockService $stock)
    {
        abort_unless(Setting::approval(), 404);
        $data = $request->validate(['reason' => 'required|string|max:250']);
        $this->wholly($request, $issue);
        $stock->rejectIssue($issue, $data['reason'], $request->user()->id);

        return redirect()->route('issues.show', $issue)->with('done', __('Sent back to the person who entered it.'));
    }

    public function cancel(Request $request, Issue $issue, StockService $stock)
    {
        $data = $request->validate(['reason' => 'required|string|max:250']);
        $this->wholly($request, $issue);
        $stock->cancelIssue($issue, $data['reason'], $request->user()->id);

        return redirect()->route('issues.show', $issue)->with('done', __('Cancelled. Stock is corrected.'));
    }

    public function gatePass(Request $request, Issue $issue, Exporter $exporter)
    {
        $this->mayOpen($request, $issue);
        abort_unless($issue->gate_pass_no && in_array($issue->status, ['approved', 'cancelled'], true), 404);
        $html = view('pdf.gatepass', ['issue' => $issue->load('lines.item', 'destination', 'requester', 'receiver', 'creator', 'approver', 'vehicle', 'driver'),
            'org' => Setting::organisation(), 'address' => Setting::get('address'), 'logo' => ($l = Setting::get('logo')) ? storage_path('app/'.$l) : null])->render();

        return $exporter->pdf($html, 'gate-pass-'.$issue->gate_pass_no);
    }

    private function mayOpen(Request $request, Issue $issue): void
    {
        $u = $request->user();
        abort_unless($issue->created_by === $u->id || (($u->can('issues.view') || $u->can('dispatch.view')) && $issue->partlyWithin($u)), 403);
    }

    private function wholly(Request $request, Issue $issue): void
    {
        abort_unless($issue->whollyWithin($request->user()), 403, __('This entry has items of another department.'));
    }

    private function mayChange(Request $request, Issue $issue): void
    {
        $u = $request->user();
        abort_unless($issue->created_by === $u->id || $u->can('issues.view'), 403);
        $this->wholly($request, $issue);
        abort_unless($issue->editable(), 403, __('This entry is already approved and cannot be changed.'));
    }
}
