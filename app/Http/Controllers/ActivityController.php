<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Item;
use App\Models\ItemPriceLog;
use App\Models\User;
use App\Services\Exporter;
use App\Support\LogText;
use App\Support\Search;
use App\Support\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Who changed what: items, item prices (a log of their own), entries, and everything else. */
class ActivityController extends Controller
{
    public const KINDS = ['all', 'items', 'prices', 'entries'];

    private const ENTRIES = ['Receipt' => ['receipt_lines', 'receipt_id'], 'Issue' => ['issue_lines', 'issue_id'], 'StockCorrection' => ['stock_corrections', 'id']];

    public function index(Request $request, Exporter $exporter)
    {
        $f = $request->validate(['kind' => 'nullable|in:'.implode(',', self::KINDS), 'text' => 'nullable|string|max:100', 'per' => 'nullable|integer', 'user' => 'nullable|integer', 'item' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'format' => 'nullable|string']);
        $kind = $f['kind'] ?? 'all';
        $me = $request->user();
        abort_if($kind === 'prices' && ! $me->allows('values.view') && ! $me->allows('masters.rates'), 403);
        $ids = $me->itemIds();
        $q = ($kind === 'prices' ? ItemPriceLog::with('user', 'item')->when($ids !== null, fn ($q) => $q->whereIn('item_id', $ids))->when($f['item'] ?? null, fn ($q, $v) => $q->where('item_id', $v)) : $this->activity($kind, $f['item'] ?? null, $ids))
            ->when($f['text'] ?? null, fn ($q, $v) => $kind === 'prices' ? Search::in($q, $v, ['old_rate', 'new_rate'], ['item', 'user'], 'created_at') : $this->find($q, $v))
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))->latest('id');
        if ($format = $f['format'] ?? null) {
            return $exporter->respond($this->table($kind, $this->rows($kind, $q->limit(20000)->get())), $format) ?? abort(404);
        }
        $log = $q->paginate(Search::perPage(50))->withQueryString();

        return view('users.activity', ['kind' => $kind, 'users' => User::orderBy('name')->get(), 'items' => Item::visibleTo($me)->orderBy('category_id')->orderBy('sort_order')->get(), 'log' => $log, 'rows' => $this->rows($kind, $log->getCollection()),
            'kinds' => array_filter(['all' => __('All changes'), 'items' => __('Items'), 'prices' => $me->allows('values.view') || $me->allows('masters.rates') ? __('Item prices') : null, 'entries' => __('Entries')])]);
    }

    /** Looks in the old and new values, the user, the item and the VR number. */
    private function find($q, string $text)
    {
        foreach (Search::words($text) as $w) {
            // Hindi is kept in the log as codes, so the word is looked for in that form too.
            $like = [Search::like($w), Search::like(trim(json_encode($w), '"'))];
            $q->where(function ($q) use ($w, $like) {
                foreach (array_unique($like) as $x) {
                    $q->orWhereRaw("changes like ? escape '!'", [$x]);
                }
                $q->orWhere(fn ($q) => Search::in($q, $w, ['record_type'], ['user'], 'created_at'));
                $names = Item::whereRaw("name_en like ? escape '!'", [$like[0]])->orWhereRaw("name_hi like ? escape '!'", [$like[0]])->pluck('id');
                $q->orWhere(fn ($q) => $q->where('record_type', 'Item')->whereIn('record_id', $names));
                foreach (self::ENTRIES as $type => [$table, $key]) {
                    $q->orWhere(fn ($q) => $q->where('record_type', $type)->whereIn('record_id', DB::table($table)->where(fn ($t) => $t->whereIn('item_id', $names)->orWhereRaw("vr_no like ? escape '!'", [$like[0]]))->select($key)));
                }
            });
        }

        return $q;
    }

    private function activity(string $kind, ?int $item, ?array $ids)
    {
        $of = fn ($q, string $type, $some) => $q->where('record_type', $type)->whereIn('record_id', $some);
        $lines = fn (string $type, $which) => DB::table(self::ENTRIES[$type][0])->when(is_array($which), fn ($q) => $q->whereIn('item_id', $which), fn ($q) => $q->where('item_id', $which))->select(self::ENTRIES[$type][1]);
        $touching = fn ($q, $which) => $q->where(function ($q) use ($which, $of, $lines) {
            $q->where(fn ($q) => $of($q, 'Item', (array) $which));
            foreach (array_keys(self::ENTRIES) as $t) {
                $q->orWhere(fn ($q) => $of($q, $t, $lines($t, $which)));
            }
        });

        return ActivityLog::with('user')
            ->when($kind === 'items', fn ($q) => $q->whereIn('record_type', ['Item', 'ItemCategory']))
            ->when($kind === 'entries', fn ($q) => $q->whereIn('record_type', array_keys(self::ENTRIES)))
            ->when($item, fn ($q) => $touching($q, $item))
            // Goods of other departments stay out; users, settings and lists shared by all are shown.
            ->when($ids !== null, fn ($q) => $q->where(fn ($q) => $touching($q, $ids)->orWhereNull('record_type')->orWhereNotIn('record_type', ['Item', ...array_keys(self::ENTRIES)])));
    }

    private function rows(string $kind, $log): array
    {
        if ($kind === 'prices') {
            return $log->map(fn ($l) => ['time' => $l->created_at->format('d-m-Y H:i'), 'user' => $l->user?->name, 'item' => $l->item->name, 'action' => __("price.$l->action"), 'old' => LogText::price($l, 'old'), 'new' => LogText::price($l, 'new'), 'url' => auth()->user()->allows('masters.rates') ? route('prices.show', $l->item_id) : null])->all();
        }
        $vr = [];
        foreach (self::ENTRIES as $type => [$table, $key]) {
            foreach ($log->where('record_type', $type)->pluck('record_id')->unique()->chunk(500) as $some) {
                foreach (DB::table($table)->whereIn($key, $some)->whereNotNull('vr_no')->orderBy('id')->get([$key.' as k', 'vr_no']) as $x) {
                    $vr["$type $x->k"][] = $x->vr_no;
                }
            }
        }
        $names = Item::findMany($log->where('record_type', 'Item')->pluck('record_id'))->keyBy('id');
        $text = new LogText;

        return $log->map(function ($l) use ($vr, $names, $text) {
            $codes = $vr["$l->record_type $l->record_id"] ?? [];

            return ['time' => $l->created_at->format('d-m-Y H:i'), 'user' => $l->user?->name, 'action' => __('action.'.str_replace(' ', '_', $l->action)), 'record' => LogText::record($l->record_type),
                'which' => $l->record_type === 'Item' ? $names[$l->record_id]?->name : ($codes ? implode(', ', array_slice($codes, 0, 6)).(count($codes) > 6 ? '…' : '') : ($l->record_id ? "#$l->record_id" : '')),
                'changes' => $text->changes($l), 'url' => match ($l->record_type) { 'Receipt' => route('receipts.show', $l->record_id), 'Issue' => route('issues.show', $l->record_id), default => null }];
        })->all();
    }

    private function table(string $kind, array $rows): Table
    {
        $t = (new Table($kind === 'prices' ? __('Price change log') : __('Change log'), '', $kind === 'prices' ? 'price-log' : 'change-log'))->column('time', __('Time'))->column('user', __('User'));
        if ($kind === 'prices') {
            $t->column('item', __('Item'))->column('action', __('Action'))->column('old', __('Before'))->column('new', __('After'));
            array_map([$t, 'row'], array_map(fn ($r) => array_diff_key($r, ['url' => 1]), $rows));

            return $t;
        }
        $t->column('action', __('Action'))->column('record', __('Record'))->column('which', __('Which'))->column('what', __('What changed'))->column('old', __('Before'))->column('new', __('After'));
        foreach ($rows as $r) {
            foreach ($r['changes'] ?: [[null, null, null]] as [$what, $old, $new]) {
                $t->row(array_diff_key($r, ['changes' => 1, 'url' => 1]) + ['what' => $what, 'old' => $old, 'new' => $new]);
            }
        }

        return $t;
    }
}
