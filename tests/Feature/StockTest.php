<?php

namespace Tests\Feature;

use App\Exceptions\RegisterException;
use App\Models\FinancialYear;
use App\Models\StockCorrection;
use App\Models\StockMovement;
use App\Services\ReportService;
use App\Support\Fmt;
use Tests\RegisterTestCase;

class StockTest extends RegisterTestCase
{
    public function test_stock_leaves_only_on_approval_and_gets_a_gate_pass(): void
    {
        $this->receive(100);
        $issue = $this->send(60);
        $this->assertSame(100.0, $this->stock()->balance($this->item()->id));
        $issue = $this->stock()->approveIssue($issue, $this->manager->id);
        $this->assertSame(40.0, $this->stock()->balance($this->item()->id));
        $this->assertSame(1, $issue->gate_pass_no);
    }

    public function test_cannot_send_more_than_stock(): void
    {
        $this->receive(10);
        $this->expectExceptionMessage('Only 10 Sari available.');
        $this->send(11);
    }

    public function test_second_approval_of_the_same_last_pieces_is_refused(): void
    {
        $this->receive(10);
        [$a, $b] = [$this->send(8), $this->send(8)];
        $this->stock()->approveIssue($a, null);
        try {
            $this->stock()->approveIssue($b, null);
            $this->fail('Second approval should be refused.');
        } catch (RegisterException $e) {
            $this->assertSame('Only 2 Sari available.', $e->getMessage());
        }
        $this->assertSame('submitted', $b->fresh()->status);
        $this->assertNull($b->fresh()->gate_pass_no);
        $this->assertSame(2.0, $this->stock()->balance($this->item()->id));
    }

    public function test_backdated_issue_may_not_make_a_later_balance_negative(): void
    {
        $this->receive(10, '2026-12-01');
        $this->stock()->approveIssue($this->send(10, '2026-12-20'), null);
        $this->receive(5, '2026-12-22');
        $this->expectException(RegisterException::class);
        $this->stock()->approveIssue($this->send(5, '2026-12-05'), null);
    }

    public function test_cancelling_returns_stock_and_keeps_the_entry_and_number(): void
    {
        $this->receive(50);
        $i = $this->stock()->approveIssue($this->send(20), null);
        $this->stock()->cancelIssue($i, 'Wrong place', null);
        $this->assertSame(50.0, $this->stock()->balance($this->item()->id));
        $this->assertSame(['cancelled', 1], [$i->fresh()->status, $i->fresh()->gate_pass_no]);
        $this->assertSame(2, $this->stock()->approveIssue($this->send(5), null)->gate_pass_no);
        $this->assertCount(4, StockMovement::all());
    }

    public function test_receipt_whose_goods_have_left_cannot_be_cancelled(): void
    {
        $r = $this->receive(50);
        $this->stock()->approveIssue($this->send(20), null);
        $this->expectException(RegisterException::class);
        $this->stock()->cancelReceipt($r, 'x', null);
    }

    public function test_movements_cannot_be_changed(): void
    {
        $this->receive(5);
        $this->expectException(\LogicException::class);
        StockMovement::first()->update(['quantity' => 9]);
    }

    public function test_count_correction_needs_approval_and_a_fresh_balance(): void
    {
        $this->receive(50);
        $this->actingAs($this->manager)->post('/corrections', ['corrected_on' => '2026-12-28', 'item_id' => $this->item()->id, 'counted_quantity' => 47, 'reason' => 'Count'])->assertSessionHasNoErrors();
        $c = StockCorrection::first();
        $this->assertSame(50.0, $this->stock()->balance($this->item()->id));
        $this->receive(1);
        $this->post("/corrections/$c->id/approve")->assertSessionHas('error');
        $c->update(['system_quantity' => 51, 'quantity' => -4]);
        $this->post("/corrections/$c->id/approve")->assertSessionHas('done');
        $this->assertSame(47.0, $this->stock()->balance($this->item()->id));
    }

    public function test_closed_year_refuses_entries_until_reopened(): void
    {
        $this->receive(5, '2025-06-01');
        $fy = FinancialYear::where('name', '2025-26')->first();
        $this->actingAs($this->admin)->post("/years/$fy->id/close")->assertSessionHas('done');
        try {
            $this->receive(5, '2025-06-02');
            $this->fail();
        } catch (RegisterException) {
        }
        $this->post("/years/$fy->id/reopen", ['reason' => 'Late bill'])->assertSessionHas('done');
        $this->receive(5, '2025-06-02');
        $this->assertSame(10.0, $this->stock()->balance($this->item()->id));
    }

    public function test_current_year_cannot_be_closed(): void
    {
        $fy = FinancialYear::where('name', '2026-27')->first();
        $this->actingAs($this->admin)->post("/years/$fy->id/close")->assertSessionHas('error');
    }

    public function test_financial_year_edges_and_indian_numbers(): void
    {
        $this->assertSame('2025-26', FinancialYear::nameFor('2026-03-31'));
        $this->assertSame('2026-27', FinancialYear::nameFor('2026-04-01'));
        $this->assertSame('3,46,10,970', Fmt::money(34610970));
        $this->assertSame('2.60', Fmt::money(2.6));
        $this->assertSame('-1,75,000', Fmt::qty(-175000));
        $this->assertSame('83.33', Fmt::qty(83.33));
    }

    public function test_donation_value_uses_the_rate_of_the_year(): void
    {
        $this->receive(100, '2026-03-01');
        $this->stock()->approveIssue($this->send(10, '2026-03-10'), null);
        $this->stock()->approveIssue($this->send(10, '2026-04-10'), null);
        $t = app(ReportService::class)->build('summary', []);
        $this->assertSame(4000.0, (float) end($t->rows)['total']);
        $this->assertNotEmpty($t->notes);
        $this->actingAs($this->admin)->put('/prices', ['from' => '2025-04-01', 'to' => '2026-03-31', 'rate' => [$this->item()->id => 350]])->assertSessionHas('done');
        $t = app(ReportService::class)->build('summary', []);
        $this->assertSame(7500.0, (float) end($t->rows)['total']);
    }
}
