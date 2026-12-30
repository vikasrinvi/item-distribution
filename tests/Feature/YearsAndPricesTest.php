<?php

namespace Tests\Feature;

use App\Exceptions\RegisterException;
use App\Models\FinancialYear;
use App\Models\ItemPrice;
use App\Models\ItemPriceLog;
use App\Models\StockCorrection;
use App\Models\StockMovement;
use App\Services\Prices;
use App\Services\ReportService;
use App\Services\Vouchers;
use Illuminate\Support\Facades\DB;
use Tests\RegisterTestCase;

class YearsAndPricesTest extends RegisterTestCase
{
    private function prices(): array
    {
        return ItemPrice::where('item_id', $this->item()->id)->orderBy('from_date')->get()->map(fn ($p) => [$p->from_date->toDateString(), $p->to_date?->toDateString(), $p->rate])->all();
    }

    /** item name => figures of one year of the year-wise report */
    private function year(string $name): array
    {
        $out = [];
        $on = false;
        foreach (app(ReportService::class)->build('years', [])->rows as $r) {
            if (($r['_kind'] ?? '') === 'group') {
                $on = str_contains($r['name'], $name);
            } elseif ($on) {
                $out[$r['name']] = [$r['opening'], $r['received'], $r['issued'], $r['closing']];
            }
        }

        return $out;
    }

    private function fix($doc, array $data, array $lines)
    {
        $kind = $doc instanceof \App\Models\Receipt ? 'receipts' : 'issues';

        return $this->actingAs($this->manager)->put("/$kind/$doc->id".($kind === 'issues' ? '/correct' : ''), $data + ['line' => $lines]);
    }

    public function test_closing_stock_opens_the_next_year_and_old_corrections_move_on(): void
    {
        $party = \App\Models\Supplier::create(['name_en' => 'Mill']);
        $old = $this->receive(100, '2024-06-01');
        $this->stock()->approveIssue($this->send(30, '2025-05-01'), null);
        $this->receive(20, '2026-05-01');
        $this->assertSame([[0.0, 100.0, 0.0, 100.0], [100.0, 0.0, 30.0, 70.0], [70.0, 20.0, 0.0, 90.0]], [$this->year('2024-25')['Sari'], $this->year('2025-26')['Sari'], $this->year('2026-27')['Sari']]);

        $l = $old->lines()->first();
        $this->fix($old, ['received_on' => '2024-06-05', 'supplier_id' => $party->id], [['id' => $l->id, 'item_id' => $l->item_id, 'quantity' => 80]])->assertSessionHasNoErrors()->assertSessionHas('done');
        $this->assertSame([[0.0, 80.0, 0.0, 80.0], [80.0, 0.0, 30.0, 50.0], [50.0, 20.0, 0.0, 70.0]], [$this->year('2024-25')['Sari'], $this->year('2025-26')['Sari'], $this->year('2026-27')['Sari']]);
        $this->assertSame('GR246-1', $l->fresh()->vr_no);

        // The ledger shows each year with its opening and closing stock, and only the corrected version of the entry.
        $rows = app(ReportService::class)->build('ledger', ['item' => $l->item_id])->rows;
        $this->assertSame([['2024-25: opening stock', 0.0], ['New goods', 80.0], ['2024-25: closing stock', 80.0], ['2025-26: opening stock', 80.0], ['Goods sent #1', 50.0], ['2025-26: closing stock', 50.0], ['2026-27: opening stock', 50.0], ['New goods', 70.0], ['2026-27: closing stock', 70.0]],
            array_map(fn ($r) => [$r['what'], (float) $r['balance']], $rows));
        $this->assertSame('GR246-1', $rows[1]['vr']);
        $this->assertSame(70.0, $this->stock()->balance($l->item_id));
        $this->get('/stock?fy='.FinancialYear::where('name', '2025-26')->value('id'))->assertOk()->assertSee('<td class="n">80</td><td class="n">0</td><td class="n">30</td>', false);
        $this->get('/stock?from=2025-04-01&to=2025-04-30')->assertOk()->assertSee('Closing stock on 30-04-2025');
        // Before and after are both in the log.
        $this->actingAs($this->admin)->get('/activity?kind=entries&item='.$l->item_id)->assertOk()->assertSee('<s>GR246-1 Sari 100</s>', false)->assertSee('GR246-1 Sari 80');
        $this->get('/activity?kind=entries&item='.$this->item('mask')->id)->assertDontSee('GR246-1');
        $this->get('/activity?kind=entries&format=xlsx')->assertOk();
    }

    public function test_sent_goods_can_be_corrected_line_by_line(): void
    {
        [$sari, $mask] = [$this->item()->id, $this->item('mask')->id];
        $this->receive(100);
        $this->receive(100, '2026-12-01', 'mask');
        $i = $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => '2026-12-10', 'destination_id' => $this->place()->id], [['item_id' => $sari, 'quantity' => 10], ['item_id' => $sari, 'quantity' => 5]], true), null);
        [$a, $b] = $i->lines()->orderBy('id')->get()->all();
        $head = ['issued_on' => '2026-12-09', 'destination_id' => $this->place('Babina')->id];
        $this->get("/issues/$i->id/correct")->assertRedirect('/login');
        $this->actingAs($this->manager)->get("/issues/$i->id/correct")->assertOk()->assertSee('GS2612-2');
        // The second line stays, the first becomes another item, a new one is added.
        $this->fix($i, $head, [['id' => $a->id, 'item_id' => $mask, 'quantity' => 7], ['id' => $b->id, 'item_id' => $sari, 'quantity' => 6], ['id' => '', 'item_id' => $sari, 'quantity' => 1]])->assertSessionHasNoErrors()->assertSessionHas('done');
        $this->assertSame([['GS2612-1', $mask, 7.0], ['GS2612-2', $sari, 6.0], ['GS2612-3', $sari, 1.0]], $i->lines()->orderBy('id')->get()->map(fn ($l) => [$l->vr_no, $l->item_id, $l->quantity])->all());
        $this->assertSame([93.0, 93.0, 1], [$this->stock()->balance($sari), $this->stock()->balance($mask), $i->fresh()->gate_pass_no]);
        $rows = app(ReportService::class)->build('ledger', ['item' => $sari])->rows;
        $this->assertSame(['GR2612-1', 'GS2612-2', 'GS2612-3'], array_values(array_filter(array_column($rows, 'vr'))));
        // Cancelling afterwards takes back exactly what is there now.
        $this->post("/issues/$i->id/cancel", ['reason' => 'x'])->assertSessionHas('done');
        $this->assertSame([100.0, 100.0], [$this->stock()->balance($sari), $this->stock()->balance($mask)]);
        $this->fix($i, $head, [['id' => $a->id, 'item_id' => $mask, 'quantity' => 7]])->assertForbidden();
        $this->actingAs($this->person('store_keeper'))->put("/issues/$i->id/correct", $head)->assertForbidden();
    }

    public function test_a_correction_may_not_make_any_day_negative_or_touch_a_closed_year(): void
    {
        $r = $this->receive(50, '2025-06-01');
        $i = $this->stock()->approveIssue($this->send(40, '2025-07-01'), null);
        $this->receive(100, '2026-06-01');
        $line = fn ($d, $q) => [['id' => $d->lines()->value('id'), 'item_id' => $this->item()->id, 'quantity' => $q]];
        $party = ['supplier_id' => \App\Models\Supplier::create(['name_en' => 'Mill'])->id];
        $n = StockMovement::count();
        $this->fix($r, ['received_on' => '2025-06-01'] + $party, $line($r, 30))->assertSessionHas('error');
        $this->fix($r, ['received_on' => '2025-07-02'] + $party, $line($r, 50))->assertSessionHas('error');
        $this->fix($i, ['issued_on' => '2025-07-01', 'destination_id' => $this->place()->id], $line($i, 60))->assertSessionHas('error');
        $this->fix($r, ['received_on' => '2025-06-01'] + $party, [['id' => $r->lines()->value('id'), 'item_id' => $this->item()->id, 'quantity' => '']])->assertSessionHas('error');
        $this->assertSame([$n, 110.0, '2025-06-01'], [StockMovement::count(), $this->stock()->balance($this->item()->id), $r->fresh()->received_on->toDateString()]);
        $this->fix($i, ['issued_on' => '2025-07-01', 'destination_id' => $this->place()->id], $line($i, 50))->assertSessionHas('done');

        FinancialYear::where('name', '2025-26')->update(['closed_at' => now()]);
        $this->fix($r, ['received_on' => '2025-06-01'] + $party, $line($r, 55))->assertSessionHas('error');
        $this->fix($r, ['received_on' => '2026-06-01'] + $party, $line($r, 50))->assertSessionHas('error');
        $this->assertSame(100.0, $this->stock()->balance($this->item()->id));
    }

    public function test_a_day_that_was_already_negative_does_not_block_an_improvement(): void
    {
        \App\Services\StockService::$allowNegativeHistory = true;
        $i = $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => '2026-05-01', 'destination_id' => $this->place()->id], [['item_id' => $this->item()->id, 'quantity' => 20]], false), null);
        \App\Services\StockService::$allowNegativeHistory = false;
        $this->receive(50, '2026-06-01');
        $l = [['id' => $i->lines()->value('id'), 'item_id' => $this->item()->id, 'quantity' => 15]];
        $this->fix($i, ['issued_on' => '2026-05-01', 'destination_id' => $this->place()->id], $l)->assertSessionHas('done');
        $l[0]['quantity'] = 51;
        $this->fix($i, ['issued_on' => '2026-05-01', 'destination_id' => $this->place()->id], $l)->assertSessionHas('error');
        $this->assertSame(35.0, $this->stock()->balance($this->item()->id));
    }

    public function test_every_entry_has_a_number_also_those_from_before(): void
    {
        $this->receive(100, '2026-11-01');
        $wait = $this->send(5);
        $back = $this->send(5, '2026-11-10');
        $this->stock()->rejectIssue($back, 'x', null);
        $this->actingAs($this->manager)->post('/corrections', ['corrected_on' => '2026-12-20', 'item_id' => $this->item()->id, 'counted_quantity' => 99, 'reason' => 'x'])->assertSessionHas('done');
        DB::table('issue_lines')->update(['vr_no' => null]);
        DB::table('stock_corrections')->update(['vr_no' => null]);
        DB::table('settings')->where('key', 'like', 'vr:%')->delete();
        Vouchers::fill();
        $this->assertSame(['GS2612-1', 'GS2611-1', 'SC2612-1'], [$wait->lines()->value('vr_no'), $back->lines()->value('vr_no'), StockCorrection::value('vr_no')]);
        // Changing a waiting entry keeps the number of the item that stays.
        $this->stock()->saveIssue($wait, ['issued_on' => '2026-12-10', 'destination_id' => $this->place()->id], [['item_id' => $this->item()->id, 'quantity' => 6]], true);
        $this->assertSame([['GS2612-1', 6.0]], $wait->lines()->get()->map(fn ($l) => [$l->vr_no, $l->quantity])->all());
        $this->get('/issues')->assertOk()->assertSee('GS2611-1');
    }

    public function test_a_count_of_an_earlier_day_is_compared_with_that_day(): void
    {
        $this->receive(50, '2026-12-01');
        $this->receive(10, '2026-12-20');
        $this->actingAs($this->manager)->post('/corrections', ['corrected_on' => '2026-12-05', 'item_id' => $this->item()->id, 'counted_quantity' => 48, 'reason' => 'x'])->assertSessionHas('done');
        $c = StockCorrection::first();
        $this->assertSame([50.0, -2.0], [$c->system_quantity, $c->quantity]);
        $this->post("/corrections/$c->id/approve")->assertSessionHas('done');
        $this->assertSame([48.0, 58.0], [$this->stock()->balance($c->item_id, '2026-12-05'), $this->stock()->balance($c->item_id)]);
        $this->get('/corrections?from=2026-12-06')->assertOk()->assertDontSee('SC2612-1');
        $this->get('/corrections?to=2026-12-05&status=approved')->assertSee('SC2612-1');
    }

    public function test_prices_have_dates_history_and_a_log_of_their_own(): void
    {
        $id = $this->item()->id;
        $this->actingAs($this->admin);
        $this->assertSame([['2026-04-01', null, 400.0]], $this->prices());
        $this->post("/prices/$id", ['rate' => 450, 'from_date' => '2026-12-10'])->assertSessionHas('done');
        $this->assertSame([['2026-04-01', '2026-12-09', 400.0], ['2026-12-10', null, 450.0]], $this->prices());
        // A period in the middle splits the price around it.
        $this->post("/prices/$id", ['rate' => 380, 'from_date' => '2026-06-01', 'to_date' => '2026-06-30']);
        $this->assertSame([['2026-04-01', '2026-05-31', 400.0], ['2026-06-01', '2026-06-30', 380.0], ['2026-07-01', '2026-12-09', 400.0], ['2026-12-10', null, 450.0]], $this->prices());
        // An earlier price without an end stops before the next one.
        $this->post("/prices/$id", ['rate' => 300, 'from_date' => '2025-04-01']);
        $this->assertSame(['2025-04-01', '2026-03-31', 300.0], $this->prices()[0]);
        // A later beginning leaves no days without a price.
        $last = ItemPrice::where('item_id', $id)->whereNull('to_date')->first();
        $this->put("/prices/$id/$last->id", ['rate' => 460, 'from_date' => '2026-12-15'])->assertSessionHas('done');
        $this->assertSame([['2026-07-01', '2026-12-14', 400.0], ['2026-12-15', null, 460.0]], array_slice($this->prices(), -2));
        $this->delete("/prices/$id/$last->id")->assertSessionHas('done');
        $this->assertSame([['2026-07-01', null, 400.0]], array_slice($this->prices(), -1));
        $this->post("/prices/$id", ['rate' => 5, 'from_date' => '2026-12-10', 'to_date' => '2026-12-01'])->assertSessionHasErrors('to_date');
        foreach (['2025-03-31' => null, '2025-04-01' => 300.0, '2026-06-30' => 380.0, '2026-07-01' => 400.0, '2027-05-01' => 400.0] as $d => $p) {
            $this->assertSame($p, (new Prices)->on($id, $d), $d);
        }
        $log = ItemPriceLog::where('item_id', $id)->where('action', 'changed')->where('old_rate', 450)->first();
        $this->assertSame([460.0, '2026-12-10', '2026-12-15', $this->admin->id], [$log->new_rate, $log->old_from->toDateString(), $log->new_from->toDateString(), $log->user_id]);
        $this->get('/activity?kind=prices')->assertOk()->assertSee('Rs. 460 from 15-12-2026')->assertSee('Rs. 450 from 10-12-2026');
        $this->get('/activity?kind=prices&to=2026-12-27')->assertDontSee('Rs. 460');
        $this->get('/activity?kind=prices&format=xlsx')->assertOk();
        $this->get('/activity?kind=items')->assertDontSee('Rs. 460');
        $this->get("/prices/$id")->assertOk()->assertSee('Price change log');
        $this->get('/prices?on=2026-06-15')->assertSee('380');
        $this->get('/prices?format=xlsx')->assertOk();
    }

    public function test_reports_value_each_entry_with_the_price_of_its_date(): void
    {
        $this->receive(100, '2026-04-02');
        $this->stock()->approveIssue($this->send(10, '2026-05-01'), null);
        $this->stock()->approveIssue($this->send(10, '2026-06-30'), null);
        $this->stock()->approveIssue($this->send(10, '2026-07-01'), null);
        $this->actingAs($this->admin)->put('/prices', ['from' => '2026-07-01', 'rate' => [$this->item()->id => 500]])->assertSessionHas('done');
        $want = 20 * 400 + 10 * 500.0;
        $r = app(ReportService::class);
        $sum = $r->build('summary', []);
        $this->assertSame($want, (float) end($sum->rows)['total']);
        $fy = FinancialYear::forDate(now());
        $this->assertSame('400 / 500', collect($sum->rows)->firstWhere('name', 'Sari')["r$fy->id"]);
        $dest = $r->build('destinations', [])->rows;
        $this->assertSame([$want, $want], [(float) end($dest)['amount'], $r->yearValue($fy)]);
        $this->get('/report-builder?rows[]=item&measures[]=value')->assertOk()->assertSee('13,000');
        // Correcting an old price is seen everywhere.
        $p = ItemPrice::where('item_id', $this->item()->id)->orderBy('from_date')->first();
        $this->put("/prices/$p->item_id/$p->id", ['rate' => 100, 'from_date' => '2026-04-01', 'to_date' => '2026-06-30']);
        $this->assertSame(7000.0, app(ReportService::class)->yearValue($fy));
    }

    public function test_prices_of_a_closed_year_stay(): void
    {
        $id = $this->item()->id;
        Prices::set($id, 300, '2025-04-01');
        FinancialYear::forDate('2025-05-01')->update(['closed_at' => now()]);
        foreach ([['2025-06-01', null], ['2026-03-31', null], ['2020-01-01', '2025-04-01']] as [$from, $to]) {
            try {
                Prices::set($id, 1, $from, $to);
                $this->fail($from);
            } catch (RegisterException) {
            }
        }
        $this->assertSame([['2025-04-01', '2026-03-31', 300.0], ['2026-04-01', null, 400.0]], $this->prices());
        Prices::set($id, 420, '2026-04-01');
        $this->assertSame([['2025-04-01', '2026-03-31', 300.0], ['2026-04-01', null, 420.0]], $this->prices());
    }

    public function test_a_new_item_gets_its_price_with_it(): void
    {
        $dep = \App\Models\Department::first()->id;
        $this->actingAs($this->admin)->post('/lists/items', ['name_en' => 'Umbrella', 'category_id' => $this->item()->category_id, 'unit' => 'piece', 'departments' => [$dep], 'price' => 90, 'price_from' => '2026-10-01'])->assertSessionHasNoErrors();
        $id = \App\Models\Item::where('name_en', 'Umbrella')->value('id');
        $this->assertSame([null, 90.0], [(new Prices)->on($id, '2026-09-30'), (new Prices)->on($id, '2026-10-01')]);
        $this->get('/activity?kind=items')->assertSee('Umbrella');
        $this->get('/lists/items/create')->assertSee('Price from');
    }

    public function test_lists_can_be_limited_by_date(): void
    {
        $this->receive(50, '2026-11-01');
        $this->stock()->approveIssue($this->send(5, '2026-12-01'), $this->manager->id);
        $this->actingAs($this->manager);
        foreach (['/receipts', '/issues', '/dispatch?status=all'] as $u) {
            $q = str_contains($u, '?') ? '&' : '?';
            $code = $u === '/receipts' ? 'GR2611-1' : 'GS2612-1';
            $day = $u === '/receipts' ? '2026-11-01' : '2026-12-01';
            $this->get("$u{$q}from=$day&to=$day")->assertOk()->assertSee($code);
            $this->get("$u{$q}from=2026-12-02&to=2026-12-03")->assertOk()->assertDontSee($code.'<', false);
        }
        \App\Models\Receipt::query()->update(['created_by' => $this->worker->id]);
        $this->actingAs($this->worker)->get('/my-entries?from=2026-11-01&to=2026-11-30')->assertSee('GR2611-1');
        $this->get('/my-entries?from=2026-12-01')->assertDontSee('GR2611-1');
        $this->get('/stock')->assertOk()->assertSee('45')->assertDontSee('Opening stock');
    }
}
