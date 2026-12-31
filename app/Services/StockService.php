<?php

namespace App\Services;

use App\Exceptions\RegisterException;
use App\Models\ActivityLog;
use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\StockCorrection;
use App\Models\StockMovement;
use App\Support\Fmt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The only place that writes to the stock ledger. */
class StockService
{
    /** Current balance of every item: [item_id => quantity]. */
    public function balances(): Collection
    {
        return StockMovement::query()->groupBy('item_id')->selectRaw('item_id, SUM(quantity) q')->pluck('q', 'item_id')->map(fn ($q) => round((float) $q, 2));
    }

    /** Balance of one item, today or at the end of a day. */
    public function balance(int $itemId, ?string $day = null): float
    {
        return round((float) StockMovement::where('item_id', $itemId)->when($day, fn ($q) => $q->where('moved_on', '<=', $day))->sum('quantity'), 2);
    }

    public function createReceipt(array $data, array $lines): Receipt
    {
        return DB::transaction(function () use ($data, $lines) {
            Vouchers::lock();
            $this->requireLines($lines);
            FinancialYear::openForDate($data['received_on']);
            $receipt = Receipt::create($data + ['status' => 'posted', 'department_id' => Receipt::departmentFor($lines, auth()->user())]);
            $receipt->lines()->createMany($lines);
            $this->post('receipt', $receipt->id, $data['received_on'], $lines, 1);
            Vouchers::give('receipt_lines', 'receipt_id', $receipt->id, $receipt->received_on->toDateString());

            return $receipt;
        }, 10);
    }

    /** Set while both halves of a direct donation are written: what comes in goes out again, so no day can fall short. */
    private bool $together = false;

    private function together(bool $on, \Closure $do)
    {
        $was = $this->together;
        $this->together = $was || $on;
        try {
            return $do();
        } finally {
            $this->together = $was;
        }
    }

    /**
     * Goods that are given away without having been in stock: one entry of goods received and one of goods sent, on the same day.
     *
     * @param array $in  party, bill and bill date of the goods, all optional
     * @param array $out place, people and remark
     */
    public function donate(string $day, array $in, array $out, array $lines, int $userId, bool $approve, bool $handedOver): Issue
    {
        return DB::transaction(fn () => $this->together(true, function () use ($day, $in, $out, $lines, $userId, $approve, $handedOver) {
            $plain = array_map(fn ($l) => array_diff_key($l, ['remark' => 1]), $lines);
            $receipt = $this->createReceipt($in + ['received_on' => $day, 'type' => 'purchase', 'remark' => $out['remark'] ?? null, 'created_by' => $userId], $lines);
            $issue = $this->saveIssue(null, $out + ['issued_on' => $day, 'created_by' => $userId, 'receipt_id' => $receipt->id], $plain, true);
            if ($approve) {
                $issue = $this->approveIssue($issue, Setting::approval() ? $userId : null);
                $handedOver && $issue->update(['dispatch_status' => 'delivered', 'dispatched_on' => $day, 'delivered_on' => $day]);
            }

            return $issue;
        }), 10);
    }

    /** The goods received of a direct donation follow every change of the goods sent. */
    private function follow(Issue $issue): void
    {
        $r = Receipt::findOrFail($issue->receipt_id);
        $this->amend($r, ['received_on' => $issue->issued_on->toDateString()], $this->linesOf($issue));
    }

    public function cancelReceipt(Receipt $receipt, string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($receipt, $reason, $userId) {
            $receipt = Receipt::lockForUpdate()->findOrFail($receipt->id);
            if (! $this->together && $receipt->donation()->where('status', 'approved')->exists()) {
                throw new RegisterException(__('These goods were given away directly. Cancel the entry of goods sent; this one is then cancelled with it.'));
            }
            if ($receipt->status !== 'posted') {
                throw new RegisterException(__('This entry is already cancelled.'));
            }
            $this->post('receipt', $receipt->id, $receipt->received_on, $this->linesOf($receipt), -1, true);
            $receipt->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancelled_by' => $userId]);
        }, 10);
    }

    /** Create or change an issue that has not been approved yet. */
    public function saveIssue(?Issue $issue, array $data, array $lines, bool $submit): Issue
    {
        return DB::transaction(function () use ($issue, $data, $lines, $submit) {
            Vouchers::lock();
            $this->requireLines($lines);
            FinancialYear::openForDate($data['issued_on']);
            $paired = $this->together || $issue?->isPaired();
            if ($submit && ! $paired) {
                $this->requireStock($lines, Carbon::parse($data['issued_on'])->toDateString());
            }
            $data += ['reason' => null];
            $data['status'] = $submit ? 'submitted' : 'draft';
            $data['department_id'] ??= Issue::departmentFor($lines, auth()->user());
            if ($issue) {
                $issue = Issue::lockForUpdate()->findOrFail($issue->id);
                if (! $issue->editable()) {
                    throw new RegisterException(__('This entry is already approved and cannot be changed.'));
                }
                $issue->update($data);
            } else {
                $issue = Issue::create($data);
            }
            $this->keepLines($issue, $lines);
            Vouchers::give('issue_lines', 'issue_id', $issue->id, $issue->issued_on->toDateString());
            if ($paired && ! $this->together) {
                $this->together(true, fn () => $this->follow($issue));
            }

            return $issue;
        }, 10);
    }

    /** Stock leaves only here. Items are locked so two people cannot send the same pieces. */
    public function approveIssue(Issue $issue, ?int $userId, bool $numbered = true): Issue
    {
        return DB::transaction(function () use ($issue, $userId, $numbered) {
            Vouchers::lock();
            $issue = Issue::lockForUpdate()->findOrFail($issue->id);
            if (! in_array($issue->status, ['draft', 'submitted'], true)) {
                throw new RegisterException(__('This entry is not waiting for approval.'));
            }
            $lines = $this->linesOf($issue);
            $this->requireLines($lines);
            $this->together($issue->isPaired(), fn () => $this->post('issue', $issue->id, $issue->issued_on, $lines, -1));
            $issue->update([
                'status' => 'approved',
                'approved_by' => $userId,
                'approved_at' => now(),
                'gate_pass_no' => $numbered ? $this->nextGatePass() : $issue->gate_pass_no,
                'dispatch_status' => $numbered ? 'pending' : null,
            ]);
            Vouchers::give('issue_lines', 'issue_id', $issue->id, $issue->issued_on->toDateString());

            return $issue;
        }, 10);
    }

    /**
     * Corrects a saved entry of any date: goods received, or goods sent that are already approved. The first version is
     * taken back in the ledger and the corrected one is written on its own date, so every later balance follows.
     *
     * @param array $lines each with item_id and quantity, and the id of the line it corrects
     */
    public function amend(Receipt|Issue $doc, array $data, array $lines): Receipt|Issue
    {
        return DB::transaction(function () use ($doc, $data, $lines) {
            Vouchers::lock();
            [$type, $dated, $live, $sign, $table] = $doc instanceof Receipt ? ['receipt', 'received_on', 'posted', 1, 'receipt_lines'] : ['issue', 'issued_on', 'approved', -1, 'issue_lines'];
            $doc = $doc::lockForUpdate()->findOrFail($doc->id);
            if ($doc->status !== $live) {
                throw new RegisterException(__('This entry is cancelled or not approved, so it cannot be corrected here.'));
            }
            $this->requireLines($lines);
            $paired = $doc instanceof Issue && $doc->isPaired();
            [$oldDay, $newDay] = [$doc->$dated->toDateString(), Carbon::parse($data[$dated])->toDateString()];
            FinancialYear::openForDate($oldDay);
            FinancialYear::openForDate($newDay);
            $was = $this->linesOf($doc);
            $wasText = $this->text($doc);
            $doc->update($data + ['department_id' => $doc::departmentFor($lines, auth()->user())]);
            $this->keepLines($doc, $lines);
            Vouchers::give($table, "{$type}_id", $doc->id, $newDay);
            $now = $this->linesOf($doc);
            if ($was != $now || $oldDay !== $newDay) {
                if ($doc instanceof Receipt && ! $this->together && $doc->donation()->whereIn('status', ['submitted', 'approved'])->exists()) {
                    throw new RegisterException(__('These goods were given away directly. Correct items, quantities and date in the entry of goods sent; this one follows.'));
                }
                $items = Item::whereIn('id', [...array_column($was, 'item_id'), ...array_column($now, 'item_id')])->orderBy('id')->lockForUpdate()->get();
                $before = $items->mapWithKeys(fn ($i) => [$i->id => $this->byDay($i->id)])->all();
                $this->write($type, $doc->id, $oldDay, $was, -$sign, true);
                DB::table('stock_movements')->where(['source_type' => $type, 'source_id' => $doc->id])->update(['is_replaced' => true]);
                $this->write($type, $doc->id, $newDay, $now, $sign);
                foreach ($paired || $this->together ? [] : $items->where('is_stock_tracked', true) as $i) {
                    $this->requireNoWorse($i, $before[$i->id], $this->byDay($i->id));
                }
            }
            if ($wasText !== $text = $this->text($doc)) {
                ActivityLog::record('corrected', $doc, ['old' => ['lines' => $wasText], 'new' => ['lines' => $text]]);
            }
            if ($paired) {
                $this->together(true, fn () => $this->follow($doc));
            }

            return $doc;
        }, 10);
    }

    /** Lines that stay keep their row and so their VR number; the rest is added or removed. */
    private function keepLines(Receipt|Issue $doc, array $lines): void
    {
        $have = $doc->lines()->orderBy('id')->get()->keyBy('id');
        $new = [];
        $named = array_filter(array_column($lines, 'id'));
        foreach ($lines as $l) {
            $id = $l['id'] ?? null;
            unset($l['id']);
            $row = $named ? $have->get($id) : $have->first(fn ($h) => $h->item_id === (int) $l['item_id']);
            if ($row) {
                $have->forget($row->id);
                $row->update($l);
            } else {
                $new[] = $l;
            }
        }
        $have->each->delete();
        $new && $doc->lines()->createMany($new);
    }

    private function text(Receipt|Issue $doc): string
    {
        return $doc->lines()->with('item')->orderBy('id')->get()->map(fn ($l) => trim("$l->vr_no {$l->item->name_en} ".Fmt::qty($l->quantity)))->join(', ');
    }

    /**
     * Stock in and out of an item per day, oldest first. It must be a locking read. MySQL otherwise answers from the snapshot
     * taken when the transaction began, and would miss goods that another user sent a moment ago.
     */
    private function byDay(int $item): array
    {
        return StockMovement::where('item_id', $item)->groupBy('moved_on')->orderBy('moved_on')->selectRaw('moved_on d, SUM(quantity) q')->lockForUpdate()->toBase()->get()
            ->mapWithKeys(fn ($r) => [substr($r->d, 0, 10) => (float) $r->q])->all();
    }

    /** A correction may not leave a day with less than nothing, except on days the old register already had below zero. */
    private function requireNoWorse(Item $item, array $before, array $after): void
    {
        $days = array_unique([...array_keys($before), ...array_keys($after)]);
        sort($days);
        $a = $b = 0.0;
        foreach ($days as $d) {
            $b = round($b + ($before[$d] ?? 0), 2);
            $a = round($a + ($after[$d] ?? 0), 2);
            if ($a < 0 && $a < $b && ($b >= 0 || $d === end($days))) {
                throw new RegisterException(__('Not saved: with this change the stock of :item would be :quantity on :date. More goods were sent than would be there.', ['item' => $item->name, 'quantity' => Fmt::qty($a), 'date' => Fmt::date($d)]));
            }
        }
    }

    public function rejectIssue(Issue $issue, string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($issue, $reason, $userId) {
            $issue = Issue::lockForUpdate()->findOrFail($issue->id);
            if ($issue->status !== 'submitted') {
                throw new RegisterException(__('This entry is not waiting for approval.'));
            }
            $issue->update(['status' => 'rejected', 'reason' => $reason, 'approved_by' => $userId]);
        });
    }

    public function cancelIssue(Issue $issue, string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($issue, $reason, $userId) {
            $issue = Issue::lockForUpdate()->findOrFail($issue->id);
            if ($issue->status !== 'approved') {
                throw new RegisterException(__('Only an approved entry can be cancelled.'));
            }
            $this->post('issue', $issue->id, $issue->issued_on, $this->linesOf($issue), 1, true);
            $paired = $issue->isPaired();
            $issue->update(['status' => 'cancelled', 'reason' => $reason, 'cancelled_by' => $userId, 'dispatch_status' => null]);
            $paired && $this->together(true, fn () => $this->cancelReceipt($issue->source, $reason, $userId));
        }, 10);
    }

    /** The difference is worked out again at approval, because stock may have moved since the count was typed. */
    public function approveCorrection(StockCorrection $c, ?int $userId): void
    {
        DB::transaction(function () use ($c, $userId) {
            Vouchers::lock();
            $c = StockCorrection::lockForUpdate()->findOrFail($c->id);
            if ($c->status !== 'submitted') {
                throw new RegisterException(__('This entry is not waiting for approval.'));
            }
            Item::lockForUpdate()->findOrFail($c->item_id);
            $now = (float) StockMovement::where('item_id', $c->item_id)->where('moved_on', '<=', $c->corrected_on->toDateString())->lockForUpdate()->sum('quantity');
            if (abs($now - $c->system_quantity) > 0.001) {
                throw new RegisterException(__('Stock has changed since this count was entered. Reject it and count again.'));
            }
            if ($c->quantity != 0) {
                $this->post('correction', $c->id, $c->corrected_on, [['item_id' => $c->item_id, 'quantity' => $c->quantity]], 1);
            }
            $c->update(['status' => 'approved', 'approved_by' => $userId]);
            $c->vr_no || Vouchers::giveCount($c->id, $c->corrected_on->toDateString());
        }, 10);
    }

    private function write(string $type, int $id, string $day, array $lines, int $sign, bool $reversal = false): void
    {
        $fy = FinancialYear::openForDate($day);
        foreach ($lines as $l) {
            StockMovement::create([
                'item_id' => $l['item_id'], 'financial_year_id' => $fy->id, 'moved_on' => $day, 'quantity' => round($sign * $l['quantity'], 2),
                'source_type' => $type, 'source_id' => $id, 'is_reversal' => $reversal,
            ]);
        }
    }

    private function post(string $type, int $id, $date, array $lines, int $sign, bool $reversal = false): void
    {
        $day = Carbon::parse($date)->toDateString();
        $items = Item::whereIn('id', array_column($lines, 'item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($lines as $l) {
            $item = $items[$l['item_id']];
            $q = round($sign * $l['quantity'], 2);
            if ($q < 0 && $item->is_stock_tracked && ! $this->together && ! self::$allowNegativeHistory) {
                $this->requireRoom($item, $day, -$q);
            }
            $this->write($type, $id, $day, [$l], $sign, $reversal);
        }
    }

    /** Only the import of old registers sets this: their day-by-day order is not reliable, so it checks final balances instead. */
    public static bool $allowNegativeHistory = false;

    /**
     * How much may still leave with a date: the lowest balance from that day until now, so later entries keep their goods.
     * Days that are below zero already are left out. The old register has a few, because its order within a month was not
     * reliable; they would otherwise block every earlier date. The balance of today always counts.
     *
     * @param array<string, float> $byDay
     */
    private static function room(array $byDay, string $day): float
    {
        $all = round(array_sum($byDay), 2);
        $room = $all;
        $running = 0.0;
        $open = false;
        foreach ($byDay as $d => $q) {
            if ($d > $day && ! $open) {
                $open = true;
                $running >= 0 && $room = min($room, $running);
            }
            $running = round($running + $q, 2);
            $d >= $day && $running >= 0 && $room = min($room, $running);
        }

        return $room;
    }

    /** What may leave with a date, for every item: [item_id => quantity]. */
    public function available(string $day): array
    {
        $by = [];
        foreach (StockMovement::groupBy('item_id', 'moved_on')->orderBy('moved_on')->selectRaw('item_id, moved_on d, SUM(quantity) q')->toBase()->get() as $r) {
            $by[$r->item_id][substr($r->d, 0, 10)] = (float) $r->q;
        }

        return array_map(fn ($x) => max(0.0, self::room($x, $day)), $by);
    }

    private function requireRoom(Item $item, string $day, float $asked): void
    {
        $room = self::room($this->byDay($item->id), $day);
        if ($asked > $room + 0.001) {
            $x = ['quantity' => Fmt::qty(max(0, $room)), 'item' => $item->name];
            throw new RegisterException($day < now()->toDateString() && $room < $this->balance($item->id)
                ? __('With the date :date only :quantity :item can be sent. The stock of that day and the entries after it count.', $x + ['date' => Fmt::date($day)])
                : __('Only :quantity :item available.', $x));
        }
    }

    private function requireStock(array $lines, string $day): void
    {
        $sum = [];
        foreach ($lines as $l) {
            $sum[$l['item_id']] = ($sum[$l['item_id']] ?? 0) + $l['quantity'];
        }
        foreach (Item::whereIn('id', array_keys($sum))->where('is_stock_tracked', true)->orderBy('id')->lockForUpdate()->get() as $item) {
            $this->requireRoom($item, $day, $sum[$item->id]);
        }
    }

    private function requireLines(array $lines): void
    {
        if (! $lines) {
            throw new RegisterException(__('Enter a quantity for at least one item.'));
        }
    }

    private function linesOf($doc): array
    {
        return $doc->lines()->orderBy('id')->get()->map(fn ($l) => ['item_id' => $l->item_id, 'quantity' => $l->quantity])->all();
    }

    /** Numbers come from one locked counter, so a cancelled number is never given out again. */
    private function nextGatePass(): int
    {
        $row = Setting::whereKey('next_gate_pass')->lockForUpdate()->first() ?? Setting::create(['key' => 'next_gate_pass', 'value' => '1']);
        $n = max((int) $row->value, (int) Issue::lockForUpdate()->max('gate_pass_no') + 1);
        $row->update(['value' => (string) ($n + 1)]);

        return $n;
    }
}
