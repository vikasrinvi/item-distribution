<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\Issue;
use App\Models\Photo;
use App\Models\Vehicle;
use App\Services\Exporter;
use App\Services\Vouchers;
use App\Support\Fmt;
use App\Support\Search;
use App\Support\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Follows an approved gate pass out of the store: waiting, dispatched with a vehicle, delivered. */
class DispatchController extends Controller
{
    public function index(Request $request, Exporter $exporter)
    {
        $f = $request->validate(['text' => 'nullable|string|max:100', 'per' => 'nullable|integer', 'vr' => 'nullable|string|max:30', 'status' => ['nullable', Rule::in([...Issue::DISPATCH, 'all'])], 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'vehicle' => 'nullable|integer', 'driver' => 'nullable|integer', 'format' => 'nullable|string']);
        $status = $f['status'] ?? (empty($f['vr']) && empty($f['text']) ? 'pending' : 'all');
        $base = Issue::visibleTo($request->user())->where('status', 'approved')->whereNotNull('dispatch_status')
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('issued_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('issued_on', '<=', $v))
            ->when($f['text'] ?? null, fn ($q, $v) => Search::in($q, $v, ['gate_pass_no', 'remark', 'delivery_note'], ['destination', 'requester', 'receiver', 'vehicle', 'driver'], 'issued_on', true, $request->user()->itemIds()));
        $counts = (clone $base)->groupBy('dispatch_status')->selectRaw('dispatch_status s, COUNT(*) n')->pluck('n', 's');
        $q = $base->with('lines.item', 'destination', 'receiver', 'vehicle', 'driver', 'photos')
            ->when($f['vr'] ?? null, fn ($q, $v) => $q->whereHas('lines', fn ($l) => Vouchers::where($l, $v)))
            ->when($status !== 'all', fn ($q) => $q->where('dispatch_status', $status))
            ->when($f['vehicle'] ?? null, fn ($q, $v) => $q->where('vehicle_id', $v))->when($f['driver'] ?? null, fn ($q, $v) => $q->where('driver_id', $v))
            ->orderBy('issued_on', $status === 'pending' ? 'asc' : 'desc')->orderByDesc('id');
        if ($format = $f['format'] ?? null) {
            $t = (new Table(__('Dispatch and delivery'), '', 'dispatch'))->column('no', __('Gate pass number'))->column('date', __('Date'), 'date')->column('dest', __('Destination'))->column('vr', __('VR no.'))->column('items', __('Items'))
                ->column('vehicle', __('Vehicle'))->column('driver', __('Driver'))->column('out', __('Dispatched on'), 'date')->column('in', __('Delivered on'), 'date')->column('status', __('Status'))->column('note', __('Remark'));
            foreach ($q->get() as $i) {
                $t->row(['no' => $i->gate_pass_no, 'date' => $i->issued_on, 'dest' => $i->destination->name, 'vr' => Fmt::vrs($i->lines), 'items' => $i->lines->map(fn ($l) => $l->item->name.' '.Fmt::qty($l->quantity))->join(', '),
                    'vehicle' => $i->vehicle?->name, 'driver' => $i->driver?->name, 'out' => $i->dispatched_on, 'in' => $i->delivered_on, 'status' => __('dispatch.'.$i->dispatch_status), 'note' => $i->delivery_note]);
            }

            return $exporter->respond($t, $format) ?? abort(404);
        }

        return view('dispatch.index', ['issues' => $q->paginate(Search::perPage(20))->withQueryString(), 'status' => $status, 'counts' => $counts,
            'vehicles' => Vehicle::active()->orderBy('name_en')->get(), 'drivers' => Driver::active()->get()->sortBy('name')]);
    }

    public function update(Request $request, Issue $issue)
    {
        abort_unless($issue->whollyWithin($request->user()), 403, __('This entry has items of another department.'));
        abort_unless($issue->status === 'approved' && $issue->dispatch_status, 403);
        Photo::check($request);
        $step = $request->validate(['step' => ['required', Rule::in(['dispatch', 'deliver', 'undo'])]])['step'];
        $data = match ($step) {
            'dispatch' => $request->validate(['vehicle_id' => 'nullable|exists:vehicles,id', 'driver_id' => 'nullable|exists:drivers,id',
                'dispatched_on' => 'required|date|before_or_equal:today|after_or_equal:'.$issue->issued_on->toDateString()]) + ['dispatch_status' => 'dispatched'],
            'deliver' => $request->validate(['delivered_on' => 'required|date|before_or_equal:today|after_or_equal:'.($issue->dispatched_on ?? $issue->issued_on)->toDateString(), 'delivery_note' => 'nullable|string|max:250']) + ['dispatch_status' => 'delivered'],
            'undo' => $issue->dispatch_status === 'delivered' ? ['dispatch_status' => 'dispatched', 'delivered_on' => null, 'delivery_note' => null] : ['dispatch_status' => 'pending', 'dispatched_on' => null],
        };
        DB::transaction(function () use ($issue, $step, $data) {
            $now = Issue::lockForUpdate()->findOrFail($issue->id);
            $from = ['dispatch' => ['pending'], 'deliver' => ['dispatched'], 'undo' => ['dispatched', 'delivered']][$step];
            if (! in_array($now->dispatch_status, $from, true) || $now->status !== 'approved') {
                throw new \App\Exceptions\RegisterException(__('Someone has already changed this dispatch. Open the page again.'));
            }
            $now->update($data);
        });
        Photo::keep($request, $issue);

        return back()->with('done', __('Gate pass :no: :status.', ['no' => $issue->gate_pass_no, 'status' => __('dispatch.'.$data['dispatch_status'])]));
    }
}
