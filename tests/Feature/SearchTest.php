<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Person;
use App\Models\Setting;
use App\Services\ReportBuilder;
use App\Support\Chart;
use Tests\RegisterTestCase;

class SearchTest extends RegisterTestCase
{
    public function test_lists_of_entries_are_searched_by_every_word(): void
    {
        Setting::put('approval', '0');
        $party = \App\Models\Supplier::create(['name_en' => 'Gupta Mill', 'name_hi' => 'गुप्ता मिल']);
        $this->receive(50, '2026-12-01')->update(['supplier_id' => $party->id, 'invoice_no' => 'B_77', 'remark' => '50% paid']);
        $this->receive(60, '2026-12-03', 'mask');
        $who = Person::create(['name_en' => 'Ramesh Verma']);
        $data = ['issued_on' => '2026-12-05', 'destination_id' => $this->place('Babina')->id, 'requested_by' => $who->id];
        $i = $this->stock()->approveIssue($this->stock()->saveIssue(null, $data, [['item_id' => $this->item()->id, 'quantity' => 5], ['item_id' => $this->item('mask')->id, 'quantity' => 6]], true), null);
        $this->sent('2026-12-06');
        $this->actingAs($this->admin);
        $has = fn (string $url, string $text, array $yes, array $no) => tap($this->get($url.(str_contains($url, '?') ? '&' : '?').'text='.urlencode($text))->assertOk(), function ($r) use ($yes, $no, $text) {
            foreach ($yes as $x) {
                $this->assertStringContainsString($x, $r->getContent(), "$text: $x");
            }
            foreach ($no as $x) {
                $this->assertStringNotContainsString($x, $r->getContent(), "$text: not $x");
            }
        });
        [$a, $b] = ['>GR2612-1<', '>GR2612-2<'];
        foreach (['gupta', 'गुप्ता', 'b_77', '50%', 'sari', 'साड़ी gupta', '1-12-2026', 'GR2612-1', 'mill  b_77'] as $t) {
            $has('/receipts', $t, [$a], [$b]);
        }
        $has('/receipts', 'gupta mask', ['No entries found'], [$a, $b]);
        $has('/receipts', 'b%77', ['No entries found'], [$a]);
        $has('/receipts?type=return', '', ['No entries found'], [$a]);
        $has('/receipts?status=posted', '', [$a, $b, '1 to 2 of 2'], []);
        // Of an entry with two goods, only the line that was looked for.
        $has('/issues', 'babina sari', ['>GS2612-1<'], ['>GS2612-2<', '>GS2612-3<']);
        $has('/issues', 'ramesh', ['>GS2612-1<', '>GS2612-2<'], ['>GS2612-3<']);
        $has('/dispatch', 'ramesh', ['#1<'], ['#2<']);
        $has('/dispatch?status=pending', 'lalitpur', ['#2<'], ['#1<']);
        $this->assertStringContainsString('spreadsheet', $this->get('/issues?text=sari&format=xlsx')->headers->get('content-type'));
        $this->post('/corrections', ['corrected_on' => '2026-12-20', 'item_id' => $this->item()->id, 'counted_quantity' => 40, 'reason' => 'moth damage']);
        $has('/corrections', 'moth', ['>SC2612-1<'], []);
        $has('/corrections', 'fire', [], ['>SC2612-1<']);
        $this->get('/receipts?text[]=x')->assertRedirect();

        // Goods of another department do not show through the search.
        $clothes = $this->person('manager', ['Plain clothes', 'Woolen clothes'], 'clothes');
        $this->actingAs($clothes);
        $has('/issues', 'mask', [], ['>GS2612-2<', '>GS2612-1<']);
        $has('/issues', 'sari', ['>GS2612-1<'], ['>GS2612-2<']);
        $i->update(['created_by' => $this->worker->id]);
        $this->actingAs($this->worker);
        $has('/my-entries', 'babina', ['Babina'], []);
        $has('/my-entries', 'lalitpur', ['No entries found'], []);
    }

    private function sent(string $day): void
    {
        $this->stock()->approveIssue($this->send(3, $day), null);
    }

    public function test_change_log_is_searched_in_hindi_too(): void
    {
        $this->actingAs($this->admin);
        $this->item()->update(['name_hi' => 'रेशमी साड़ी']);
        $this->item('mask')->update(['name_en' => 'Face mask']);
        foreach (['रेशमी' => 1, 'face' => 1, 'zebra' => 0] as $t => $n) {
            $r = $this->get('/activity?kind=items&text='.urlencode($t))->assertOk();
            $n ? $r->assertDontSee('No changes in this period') : $r->assertSee('No changes in this period');
        }
        $this->get('/activity?kind=items&text=face')->assertDontSee('रेशमी साड़ी</div>', false);
        $this->put('/prices', ['from' => '2026-12-28', 'rate' => [$this->item()->id => 512]]);
        $this->get('/activity?kind=prices&text=512')->assertSee('Rs. 512');
        $this->get('/activity?kind=prices&text=mask')->assertDontSee('Rs. 512');
    }

    public function test_long_lists_can_show_more_on_a_page(): void
    {
        for ($i = 0; $i < 35; $i++) {
            $this->receive(1, '2026-12-01');
        }
        $this->actingAs($this->admin)->get('/receipts')->assertSee('1 to 30 of 35')->assertSee('Page 1 of 2');
        $this->get('/receipts?per=100')->assertSee('1 to 35 of 35')->assertDontSee('Page 1 of');
        $this->get('/receipts?per=99999')->assertSee('1 to 30 of 35');
        foreach (['/reports/received', '/reports/ledger?item='.$this->item()->id, '/lists/items', '/users', '/roles', '/prices', '/stock', '/data', '/reports/sheet'] as $u) {
            $this->get($u)->assertOk()->assertSee('data-table', false);
        }
    }

    public function test_axes_can_be_changed_over_after_a_report_is_made(): void
    {
        $this->receive(500, '2026-10-01');
        $this->receive(500, '2026-10-01', 'coat');
        $this->sent('2026-10-05');
        $this->actingAs($this->admin)->post('/report-builder', ['name' => 'Mine', 'rows' => ['month'], 'col' => 'item', 'measures' => ['sent'], 'chart' => 'line', 'is_shared' => 1])->assertSessionHas('done');
        $id = \App\Models\SavedReport::value('id');
        // Someone who may only look can turn a finished report as well.
        $keeper = $this->person('store_keeper');
        $this->assertFalse($keeper->allows('reports.build'));
        $this->actingAs($keeper);
        $plain = $this->get("/report-builder?saved=$id")->assertOk()->assertSee('flip=1', false)->assertSee('Swap Month and Item')->getContent();
        $turned = $this->get("/report-builder?saved=$id&flip=1")->assertOk()->assertSee('flip=0', false)->getContent();
        preg_match('/<div class="plot">.*?<\/svg>/s', $plain, $p);
        preg_match('/<div class="plot">.*?<\/svg>/s', $turned, $t);
        $this->assertNotSame($p[0], $t[0]);
        $this->get("/report-builder?saved=$id&swap=1")->assertOk()->assertSee('Swap Item and Month');
        $this->get("/report-builder?saved=$id&chart=pie")->assertOk()->assertDontSee('flip=1', false);
        $this->get('/report-builder?preset=in_out&flip=1&chart=stacked')->assertOk();
        $this->get('/report-builder?ask=sari&flip=1')->assertOk()->assertSee('flip=0', false);
        $b = new ReportBuilder($this->admin);
        $this->assertSame([['item'], 'month'], array_values(array_intersect_key($b->clean(['rows' => ['month'], 'col' => 'item', 'swap' => 1]), ['rows' => 1, 'col' => 1])));
        $this->assertSame(['item', 'month'], $b->clean(['rows' => ['month', 'item'], 'swap' => 1])['rows']);
        foreach (['bar', 'column', 'stacked', 'line'] as $k) {
            $c = new Chart($k, 'x', ['a', 'b'], ['p' => [1, 2], 'q' => [3, null]]);
            $this->assertNotFalse(simplexml_load_string($c->turned()->svg()));
            $this->assertNotSame($c->svg(), $c->turned()->svg());
            $this->assertSame($c->svg(), $c->turned()->turned()->svg());
        }
        $this->assertNull((new Chart('pie', 'x', ['a'], ['p' => [1]]))->turned());
        $this->actingAs($this->admin)->get('/')->assertSee('data-turn', false);
        $this->get('/dashboard')->assertSee('data-turned', false);
    }
}
