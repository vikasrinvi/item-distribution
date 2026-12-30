<?php

namespace App\Services;

use App\Exceptions\RegisterException;
use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\StockCorrection;
use App\Models\StockMovement;
use App\Support\Fmt;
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

    public function balance(int $itemId): float
    {
        return round((float) StockMovement::where('item_id', $itemId)->sum('quantity'), 2);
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

    public function cancelReceipt(Receipt $receipt, string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($receipt, $reason, $userId) {
            $receipt = Receipt::lockForUpdate()->findOrFail($receipt->id);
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
            $this->requireLines($lines);
            FinancialYear::openForDate($data['issued_on']);
            if ($submit) {
                $this->requireStock($lines);
            }
            $data += ['reason' => null];
            $data['status'] = $submit ? 'submitted' : 'draft';
            $data['department_id'] = Issue::departmentFor($lines, auth()->user());
            if ($issue) {
                $issue = Issue::lockForUpdate()->findOrFail($issue->id);
                if (! $issue->editable()) {
                    throw new RegisterException(__('This entry is already approved and cannot be changed.'));
                }
                $issue->update($data);
                $issue->lines()->delete();
            } else {
                $issue = Issue::create($data);
            }
            $issue->lines()->createMany($lines);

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
            $this->post('issue', $issue->id, $issue->issued_on, $lines, -1);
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
            $issue->update(['status' => 'cancelled', 'reason' => $reason, 'cancelled_by' => $userId, 'dispatch_status' => null]);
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
            $now = (float) StockMovement::where('item_id', $c->item_id)->lockForUpdate()->sum('quantity');
            if (abs($now - $c->system_quantity) > 0.001) {
                throw new RegisterException(__('Stock has changed since this count was entered. Reject it and count again.'));
            }
            if ($c->quantity != 0) {
                $this->post('correction', $c->id, $c->corrected_on, [['item_id' => $c->item_id, 'quantity' => $c->quantity]], 1);
            }
            $c->update(['status' => 'approved', 'approved_by' => $userId]);
            Vouchers::giveCount($c->id, $c->corrected_on->toDateString());
        }, 10);
    }

    private function post(string $type, int $id, $date, array $lines, int $sign, bool $reversal = false): void
    {
        $fy = FinancialYear::openForDate($date);
        $day = \Illuminate\Support\Carbon::parse($date)->toDateString();
        $items = Item::whereIn('id', array_column($lines, 'item_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($lines as $l) {
            $item = $items[$l['item_id']];
            $q = round($sign * $l['quantity'], 2);
            StockMovement::create([
                'item_id' => $item->id, 'financial_year_id' => $fy->id, 'moved_on' => $day, 'quantity' => $q,
                'source_type' => $type, 'source_id' => $id, 'is_reversal' => $reversal,
            ]);
            if ($q < 0 && $item->is_stock_tracked && ! self::$allowNegativeHistory) {
                $this->requireNeverNegative($item, $day, -$q);
            }
        }
    }

    /** Only the import of old registers sets this: their day-by-day order is not reliable, so it checks final balances instead. */
    public static bool $allowNegativeHistory = false;

    /**
     * These sums must be locking reads. MySQL otherwise answers from the snapshot taken when the
     * transaction began, and would miss goods that another user sent a moment ago.
     */
    private function requireNeverNegative(Item $item, string $day, float $asked): void
    {
        $running = (float) StockMovement::where('item_id', $item->id)->where('moved_on', '<', $day)->lockForUpdate()->sum('quantity');
        $lowest = INF;
        $days = StockMovement::where('item_id', $item->id)->where('moved_on', '>=', $day)
            ->groupBy('moved_on')->orderBy('moved_on')->selectRaw('moved_on d, SUM(quantity) q')->lockForUpdate()->toBase()->get();
        foreach ($days as $row) {
            $running = round($running + $row->q, 2);
            $lowest = min($lowest, $running);
        }
        if ($lowest < 0) {
            throw new RegisterException(__('Only :quantity :item available.', ['quantity' => Fmt::qty(max(0, $lowest + $asked)), 'item' => $item->name]));
        }
    }

    private function requireStock(array $lines): void
    {
        $have = $this->balances();
        $items = Item::whereIn('id', array_column($lines, 'item_id'))->get()->keyBy('id');
        foreach ($lines as $l) {
            $item = $items[$l['item_id']];
            if ($item->is_stock_tracked && $l['quantity'] > ($have[$item->id] ?? 0)) {
                throw new RegisterException(__('Only :quantity :item available.', ['quantity' => Fmt::qty(max(0, $have[$item->id] ?? 0)), 'item' => $item->name]));
            }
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
        return $doc->lines()->get()->map(fn ($l) => ['item_id' => $l->item_id, 'quantity' => $l->quantity])->all();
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
