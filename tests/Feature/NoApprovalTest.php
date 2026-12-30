<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\Setting;
use App\Models\StockCorrection;
use App\Services\ReportService;
use App\Services\StockService;
use Tests\RegisterTestCase;

/** The usual setting: nobody approves, and entries may carry an earlier date. */
class NoApprovalTest extends RegisterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('approval', '0');
    }

    private function out(string $day, float $q, array $more = [])
    {
        return $this->post('/issues', $more + ['issued_on' => $day, 'destination_id' => $this->place()->id, 'quantity' => [$this->item()->id => $q]]);
    }

    public function test_it_is_off_until_somebody_switches_it_on(): void
    {
        Setting::whereKey('approval')->first()->delete();
        $this->assertNull(Setting::get('approval'));
        $s = ['organisation_en' => 'X', 'next_gate_pass' => 50];
        $this->actingAs($this->admin)->put('/settings', $s + ['approval' => '1'])->assertSessionHas('done');
        $this->assertTrue(Setting::approval());
        $this->put('/settings', $s + ['approval' => '0']);
        $this->assertFalse(Setting::approval());
        $this->get('/settings')->assertOk()->assertSee('A second person must approve');
    }

    public function test_a_worker_receives_and_sends_with_an_earlier_date_at_once(): void
    {
        $party = \App\Models\Supplier::create(['name_en' => 'Mill']);
        $id = $this->item()->id;
        $this->actingAs($this->worker);
        $this->post('/receipts', ['received_on' => '2025-02-10', 'type' => 'purchase', 'supplier_id' => $party->id, 'quantity' => [$id => 100]])->assertSessionHas('done');
        $this->out('2025-02-12', 30)->assertRedirect('/my-entries')->assertSessionHas('done', 'Saved. Stock is updated. Gate pass number 1.');
        $i = Issue::first();
        $this->assertSame(['approved', 1, null, 'GS252-1', '2025-02-12', 70.0], [$i->status, $i->gate_pass_no, $i->approved_by, $i->lines()->value('vr_no'), $i->issued_on->toDateString(), $this->stock()->balance($id)]);
        $this->get('/my-entries')->assertOk()->assertSee('Saved')->assertDontSee('Approved')->assertSee('Print gate pass');
        $this->get("/issues/$i->id/gate-pass")->assertOk();
        // The vehicle left on that earlier day too.
        $this->actingAs($this->manager)->put("/dispatch/$i->id", ['step' => 'dispatch', 'dispatched_on' => '2025-02-12'])->assertSessionHas('done');
        $this->put("/dispatch/$i->id", ['step' => 'deliver', 'delivered_on' => '2025-02-13'])->assertSessionHas('done');
        $year = collect(app(ReportService::class)->build('stock', ['from' => '2024-04-01', 'to' => '2025-03-31'])->rows)->firstWhere('name', 'Sari');
        $this->assertSame([100.0, 30.0, 70.0], [$year['received'], $year['issued'], $year['closing']]);
        $this->out('2026-12-29', 1)->assertSessionHasErrors('issued_on');
    }

    public function test_year_department_item_and_date_lead_to_the_stock_of_that_date(): void
    {
        $sari = $this->item()->id;
        $dep = \App\Models\Department::where('name_en', 'Clothes')->value('id');
        $extra = \App\Models\Department::where('name_en', 'Gifts and other goods')->first();
        $extra->items()->attach($sari);
        \App\Models\FinancialYear::forDate('2023-05-01')->update(['closed_at' => now()]);
        $this->actingAs($this->manager);
        foreach (['/receipts/create', '/issues/create'] as $u) {
            $this->get($u)->assertOk()->assertSeeInOrder(['1. Financial year', '2023-24', '2. Department', 'Clothes', '3. Items', 'Sari', '4. Date', '5. Quantity'])->assertSee('2023-24 (Closed)')->assertSee("data-of=\"$extra->id\" data-pick=\"$sari\"", false);
        }
        $in = ['type' => 'purchase', 'supplier_id' => \App\Models\Supplier::create(['name_en' => 'Mill'])->id, 'quantity' => [$sari => 50], 'year' => '2024-25'];
        $this->post('/receipts', $in + ['received_on' => '2025-04-01', 'department_id' => $extra->id])->assertSessionHasErrors('year');
        $this->post('/receipts', $in + ['received_on' => '2024-08-10', 'department_id' => $extra->id])->assertSessionHasNoErrors()->assertSessionHas('done');
        $this->out('2024-09-01', 20, ['year' => '2024-25', 'department_id' => $extra->id])->assertSessionHas('done');
        // A department without the item is not believed.
        $this->out('2025-06-01', 5, ['year' => '2025-26', 'department_id' => \App\Models\Department::where('name_en', 'Blankets and medical')->value('id')])->assertSessionHas('done');
        $this->assertSame([$extra->id, $extra->id, $dep], [\App\Models\Receipt::value('department_id'), ...Issue::orderBy('id')->pluck('department_id')->all()]);

        // The day itself, both years, the ledger and the value all follow.
        foreach (['2024-08-09' => 0.0, '2024-08-10' => 50.0, '2024-09-01' => 30.0, '2025-03-31' => 30.0, '2025-06-01' => 25.0] as $d => $q) {
            $this->assertSame($q, $this->stock()->balance($sari, $d), $d);
        }
        $r = app(ReportService::class);
        $of = fn ($a, $z) => $r->figures($a, $z)[$sari];
        $this->assertSame([[0.0, 50.0, 20.0, 30.0], [30.0, 0.0, 5.0, 25.0], [25.0, 0.0, 0.0, 25.0]], array_map(fn ($x) => [$x['opening'], $x['received'], $x['issued'], $x['closing']], [$of('2024-04-01', '2025-03-31'), $of('2025-04-01', '2026-03-31'), $of('2026-04-01', '2027-03-31')]));
        $this->get('/issues/'.Issue::value('id'))->assertSee('/stock?from=2024-04-01&amp;to=2024-09-01', false);
        $this->get('/stock?from=2024-04-01&to=2024-09-01')->assertSee('<b>30</b>', false);
    }

    public function test_an_earlier_date_needs_goods_of_that_day_and_leaves_enough_for_later(): void
    {
        $id = $this->item()->id;
        $this->receive(50, '2026-06-01');
        $this->receive(100, '2026-10-01');
        $this->actingAs($this->manager);
        $this->out('2026-07-01', 20);
        foreach (['2026-05-31' => 0.0, '2026-06-01' => 30.0, '2026-06-15' => 30.0, '2026-07-01' => 30.0, '2026-09-30' => 30.0, '2026-10-01' => 130.0, '2026-12-28' => 130.0] as $d => $q) {
            $this->assertSame($q, (float) $this->get("/stock/available?date=$d")->assertOk()->json("$id.q"), $d);
        }
        $this->out('2026-05-31', 1)->assertSessionHas('error');
        $this->out('2026-06-15', 31)->assertSessionHas('error', 'With the date 15-06-2026 only 30 Sari can be sent. The stock of that day and the entries after it count.');
        $this->assertSame(1, Issue::count());
        $this->out('2026-06-15', 30)->assertSessionHas('done');
        $this->out('2026-12-28', 101)->assertSessionHas('error', 'Only 100 Sari available.');
        $this->assertSame(100.0, $this->stock()->balance($id));
        $clothes = $this->person('manager', ['Blankets and medical'], 'other');
        $this->assertArrayNotHasKey($id, $this->actingAs($clothes)->get('/stock/available?date=2026-12-28')->json());
        $this->actingAs($this->viewer)->get('/stock/available?date=2026-12-28')->assertForbidden();
    }

    public function test_old_days_below_zero_do_not_block_earlier_dates(): void
    {
        StockService::$allowNegativeHistory = true;
        $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => '2024-05-01', 'destination_id' => $this->place()->id], [['item_id' => $this->item()->id, 'quantity' => 5]], false), null);
        StockService::$allowNegativeHistory = false;
        $this->receive(50, '2024-06-01');
        $this->receive(20, '2024-04-05', 'coat');
        $this->actingAs($this->manager);
        $this->receive(3, '2024-04-10');
        $this->out('2024-04-12', 3)->assertSessionHas('done');
        $this->out('2024-04-12', 1)->assertSessionHas('error');
        $this->assertSame(45.0, $this->stock()->balance($this->item()->id));
    }

    public function test_screens_do_not_speak_of_approval(): void
    {
        $this->receive(50);
        $this->actingAs($this->manager);
        $this->out('2026-12-10', 5);
        $i = Issue::first();
        foreach (['/', '/issues', '/issues/create', "/issues/$i->id", '/corrections', '/reports/sent', '/my-entries', '/report-builder', '/help'] as $u) {
            $html = strip_tags(preg_replace('/<script.*?<\/script>/s', '', $this->get($u)->assertOk()->getContent()));
            $this->assertDoesNotMatchRegularExpression('/approv|reject|send back|reviewed by<\/th>/i', $html, $u);
        }
        $this->get('/issues')->assertDontSee('Reviewed by')->assertSee('/help#sent');
        $this->post("/issues/$i->id/reject", ['reason' => 'x'])->assertNotFound();
        $this->actingAs($this->admin)->get('/roles/create')->assertSee('Correct or cancel goods sent')->assertDontSee('Approve a stock count');
        // The hidden right is not lost when a role is saved.
        $role = \App\Models\Role::named('manager');
        $this->get("/roles/$role->id/edit")->assertSee('type="hidden" name="permissions[]" value="stock.approve"', false);
    }

    public function test_a_count_corrects_the_stock_at_once(): void
    {
        $this->receive(50);
        $this->actingAs($this->manager)->post('/corrections', ['corrected_on' => '2026-12-05', 'item_id' => $this->item()->id, 'counted_quantity' => 47, 'reason' => 'x'])->assertSessionHas('done', 'Count saved. Stock is corrected.');
        $this->assertSame([47.0, 'approved'], [$this->stock()->balance($this->item()->id), StockCorrection::value('status')]);
    }

    public function test_entries_that_were_waiting_can_be_finished(): void
    {
        $this->receive(50);
        [$a, $b] = [$this->send(5), $this->send(6)];
        $a->update(['created_by' => $this->worker->id]);
        $this->actingAs($this->manager)->get('/')->assertSee('Still to do')->assertSee('Finish');
        $this->get("/issues/$b->id")->assertSee('not finished');
        $this->post("/issues/$b->id/approve")->assertSessionHas('done');
        $this->actingAs($this->worker)->get('/')->assertSee('1 not finished');
        $this->put("/issues/$a->id", ['issued_on' => '2026-12-10', 'destination_id' => $this->place()->id, 'quantity' => [$this->item()->id => 4]])->assertSessionHas('done');
        $this->assertSame([40.0, 'GS2612-1'], [$this->stock()->balance($this->item()->id), $a->lines()->value('vr_no')]);
        $this->actingAs($this->manager)->out('2026-12-10', 1, ['do' => 'draft'])->assertSessionHas('done', 'Draft saved.');
        $this->assertSame(40.0, $this->stock()->balance($this->item()->id));
    }
}
