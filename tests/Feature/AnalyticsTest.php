<?php

namespace Tests\Feature;

use App\Models\FinancialYear;
use App\Services\Analytics;
use App\Services\Ask;
use App\Services\Forecast;
use App\Services\Prices;
use App\Services\ReportBuilder;
use App\Services\ReportService;
use Tests\RegisterTestCase;

class AnalyticsTest extends RegisterTestCase
{
    private function sent(string $code, float $q, string $day, string $place = 'Lalitpur'): \App\Models\Issue
    {
        return $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => $day, 'destination_id' => $this->place($place)->id], [['item_id' => $this->item($code)->id, 'quantity' => $q]], true), null);
    }

    private function look(string $day = '2026-12-01', ...$x): Analytics
    {
        $this->actingAs($this->admin);

        return new Analytics($this->admin, FinancialYear::forDate($day), ...$x);
    }

    public function test_forecast_finds_a_season_and_is_honest_about_its_error(): void
    {
        $season = [5, 5, 5, 5, 5, 10, 20, 60, 100, 80, 20, 5];
        $f = Forecast::run([...$season, ...$season, ...$season, ...$season], 4);
        $this->assertSame([5.0, 5.0, 5.0, 5.0, 5.0, 10.0], array_map(fn ($x) => (float) $x['n'], $f['next']));
        $this->assertSame([0.0, 'good'], [(float) $f['error'], $f['trust']]);
        $this->assertSame('average', Forecast::run(array_fill(0, 48, 7), 1)['method']);
        $this->assertNull(Forecast::run(array_fill(0, 35, 7), 1));
        $this->assertNull(Forecast::run([...array_fill(0, 36, 7), ...array_fill(0, 12, 0)], 1));
        mt_srand(4);
        $wild = array_map(fn () => mt_rand(0, 9) ? 0 : 1000, range(1, 60));
        $r = Forecast::run($wild, 1);
        $this->assertTrue($r === null || $r['trust'] === 'rough');
        foreach ($f['next'] as $x) {
            $this->assertTrue($x['low'] <= $x['n'] && $x['n'] <= $x['high'] && $x['low'] >= 0);
        }
    }

    public function test_dashboard_figures_agree_with_the_reports(): void
    {
        Prices::set($this->item()->id, 300, '2025-04-01', '2026-03-31');
        $this->receive(1000, '2025-04-01');
        $this->receive(1000, '2025-04-01', 'mask');
        $this->sent('sari', 50, '2025-06-01');
        $this->sent('sari', 90, '2026-02-01'); // after the same day of last year, so not part of the comparison
        $this->sent('sari', 100, '2026-06-01');
        $this->sent('sari', 10, '2026-07-01', 'Babina');
        $a = $this->look();
        $h = $a->head();
        $this->assertSame([44000.0, 15000.0, true], [$h['n'], $h['before'], $h['up']]);
        $this->assertSame(app(ReportService::class)->yearValue($a->fy), $h['n']);
        $x = $a->all();
        $this->assertSame(['110', '2', '2', '1'], array_column($x['cards'], 'n'));
        $this->assertSame([42000.0], array_map(fn ($y) => (float) $y, [$this->look('2025-12-01')->head()['n']]));
        // A year that is over is compared with a whole year.
        $this->assertFalse($this->look('2025-12-01')->running());
        $this->assertSame(1, count($x['main']));
        $this->assertSame('A', $x['main'][0]['class']);
        $this->assertSame(0.0, (float) $this->look('2026-12-01', null, $this->item('mask')->id)->head()['n']);
        foreach ([$x['weave']['svg'], $x['years']->svg(), $x['largest']->svg()] as $svg) {
            $this->assertNotFalse(simplexml_load_string($svg));
        }
    }

    public function test_main_goods_pairs_unusual_entries_and_stock_that_runs_out(): void
    {
        foreach (['sari', 'mask', 'coat'] as $c) {
            $this->receive(5000, '2024-04-01', $c);
        }
        for ($i = 1; $i <= 14; $i++) {
            $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => sprintf('2026-%02d-05', 1 + $i % 12), 'destination_id' => $this->place()->id], [['item_id' => $this->item()->id, 'quantity' => 9 + $i % 3], ['item_id' => $this->item('coat')->id, 'quantity' => 2]], true), null);
            $this->sent('mask', 5, '2026-05-0'.(1 + $i % 9), 'Babina');
        }
        $big = $this->sent('sari', 900, '2026-11-20', 'Babina');
        $x = $this->look()->all();
        $this->assertSame([$big->id], array_column($x['unusual'], 'doc'));
        $this->assertSame([['Coat', 'Sari', 14]], array_map(fn ($t) => [$t['a'], $t['b'], $t['count']], $x['together']));
        $this->assertSame('Sari', $x['main'][0]['name']);
        $this->assertEqualsWithDelta(1, end($x['main'])['run'], .0001);
        // 5,000 coats at 28 a year last; the mask is used up when the stock is counted down to three.
        $state = fn () => collect($this->look()->stock())->mapWithKeys(fn ($s) => [$s['item']->code => $s['state']]);
        $this->assertSame('enough', $state()['coat']);
        $this->sent('coat', 4972 - 1, '2026-12-28');
        $this->assertSame('soon', $state()['coat']);
        $this->assertSame('still', $state()['blanket_plain']);
        $this->assertStringContainsString('needs new stock', json_encode($this->look()->all()['findings']));
    }

    public function test_dashboard_respects_rights_and_departments(): void
    {
        $this->receive(100);
        $this->receive(100, '2026-12-01', 'mask');
        $this->sent('sari', 10, '2026-12-05');
        $this->sent('mask', 20, '2026-12-05');
        $this->actingAs($this->admin)->get('/dashboard')->assertOk()->assertSee('What the figures say')->assertSee('Donation value')->assertSee('Mask');
        $this->get('/')->assertSee(route('dashboard'));
        $this->get('/dashboard?item='.$this->item()->id.'&fy=999&department=1')->assertOk();
        $clothes = $this->person('manager', ['Plain clothes', 'Woolen clothes'], 'clothes');
        $this->actingAs($clothes)->get('/dashboard')->assertOk()->assertSee('Sari')->assertDontSee('Mask');
        $keeper = $this->person('store_keeper');
        $this->assertFalse($keeper->allows('values.view'));
        $this->actingAs($keeper)->get('/dashboard')->assertOk()->assertSee('Quantity sent')->assertDontSee('Rs. ')->assertDontSee('Donation value,');
        $this->actingAs($this->worker)->get('/dashboard')->assertForbidden();
        $this->post('/language/hi');
        $this->actingAs($this->admin)->post('/language/hi');
        $this->get('/dashboard')->assertOk()->assertSee('सेवार्थ')->assertSee('आंकड़े क्या कहते हैं');
        \App\Models\Issue::query()->update(['status' => 'draft']);
        $this->get('/dashboard')->assertOk();
    }

    public function test_builder_shows_every_chosen_item_and_every_figure(): void
    {
        $this->receive(500, '2026-10-01');
        $this->receive(500, '2026-10-01', 'coat');
        $this->sent('sari', 10, '2026-10-05');
        $this->sent('coat', 30, '2026-11-05');
        $this->actingAs($this->admin);
        $b = new ReportBuilder($this->admin);
        $two = [$this->item()->id, $this->item('coat')->id];
        $r = $b->run(['rows' => ['month'], 'measures' => ['sent', 'value'], 'items' => $two, 'chart' => 'bar']);
        $this->assertSame('item', $r['config']['col']);
        $this->assertSame([false, true], array_column($r['charts'], 'money'));
        $this->assertSame([['Sari' => [10.0, null], 'Coat' => [null, 30.0]]], [$r['charts'][0]->series]);
        $this->assertSame(['Sari', 'Coat'], array_column($r['charts'][0]->legend(), 0));
        $this->assertStringContainsString('Together: 10', $r['charts'][0]->svg());
        // Adding up is still possible, and is kept in the link.
        $sum = $b->run(['rows' => ['month'], 'measures' => ['sent'], 'items' => $two, 'chart' => 'bar', 'col' => 'none']);
        $this->assertSame([null, true, 1], [$sum['config']['col'], $sum['config']['together'], count($sum['charts'][0]->series)]);
        $this->assertNull($b->run($sum['config'])['config']['col']);
        // Switched axes: the same values, the drawing turned.
        $lie = $b->run(['rows' => ['month'], 'measures' => ['sent'], 'items' => $two, 'chart' => 'stacked', 'flip' => 1]);
        $stand = $b->run(['rows' => ['month'], 'measures' => ['sent'], 'items' => $two, 'chart' => 'stacked']);
        $this->assertNotSame($lie['chart']->svg(), $stand['chart']->svg());
        $this->assertSame($lie['chart']->series, $stand['chart']->series);
        $small = $b->run(['rows' => ['month'], 'measures' => ['sent'], 'items' => $two, 'chart' => 'small']);
        $this->assertSame([['Sari', 30.0], ['Coat', 30.0]], array_map(fn ($c) => [$c->title, $c->max()], $small['charts']));
        $this->assertStringContainsString('The largest is Nov 2026 with 30 (75%).', implode(' ', $small['insights']));
        $q = 'rows[]=month&measures[]=sent&measures[]=value&items[]='.implode('&items[]=', $two).'&chart=bar';
        $this->get("/report-builder?$q")->assertOk()->assertSee('Switch X and Y axis')->assertSee('Swap Month and Item')->assertSee('In short');
        foreach (['xlsx', 'pdf'] as $f) {
            $this->get("/report-builder?$q&format=$f")->assertOk();
        }
    }

    public function test_questions_are_understood_in_two_languages(): void
    {
        $this->actingAs($this->admin);
        $ask = fn (string $q) => (new Ask($this->admin))->read($q)['config'];
        $babina = $this->place('Babina')->id;
        $c = $ask('How much Sari and Coat did we send to Babina by month in 2025-26?');
        $this->assertEqualsCanonicalizing([$this->item()->id, $this->item('coat')->id], $c['items']);
        $this->assertSame([[$babina], ['month'], '2025-04-01', '2026-03-31', ['sent']], [$c['destinations'], $c['rows'], $c['from'], $c['to'], $c['measures']]);
        $c = $ask('Top 5 places by value this year');
        $this->assertSame([['destination'], 5, 'high', ['value'], '2026-04-01'], [$c['rows'], $c['limit'], $c['sort'], $c['measures'], $c['from']]);
        $c = $ask('blanket received by year');
        $this->assertSame([1, ['fy'], ['received']], [count($c['items']), $c['rows'], $c['measures']]);
        $c = $ask('साड़ी दिसंबर 2025 में कहाँ भेजी');
        $this->assertSame([[$this->item()->id], '2025-12-01', '2025-12-31', ['destination']], [$c['items'], $c['from'], $c['to'], $c['rows']]);
        $this->assertSame(['2026-10-01', '2026-12-28'], array_values(array_intersect_key($ask('last 3 months'), ['from' => 1, 'to' => 1])));
        $this->assertContains(['?', 'xyzzy'], (new Ask($this->admin))->read('sari xyzzy')['words']);
        $this->get('/report-builder?ask='.urlencode("sari' <script>alert(1)</script>"))->assertOk()->assertDontSee('<script>alert', false);
        foreach (['Top 10 places this year', 'Blanket received by year', 'Value by department last year', 'इस साल टॉप 10 जगहों', 'हर साल कंबल आया', 'पिछले साल विभाग के अनुसार मूल्य', '?', '2025'] as $q) {
            $this->assertNotContains('?', array_column((new Ask($this->admin))->read($q)['words'], 0), $q);
            $this->get('/report-builder?ask='.urlencode($q))->assertOk();
        }
        // Whoever may see reports may ask, but not about rupees without the right to see them.
        $keeper = $this->person('store_keeper');
        $this->assertSame(['sent'], (new Ask($keeper))->read('value by month')['config']['measures']);
        $this->actingAs($keeper)->get('/report-builder?ask=sari')->assertOk();
    }
}
