<?php

namespace Tests\Feature;

use App\Models\StockCorrection;
use App\Services\ReportService;
use App\Support\Help;
use Tests\RegisterTestCase;

class HelpTest extends RegisterTestCase
{
    public function test_guide_names_only_buttons_that_exist_and_is_complete_in_both_languages(): void
    {
        $hi = json_decode(file_get_contents(lang_path('hi.json')), true);
        $code = '';
        foreach ([app_path(), resource_path('views')] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $code .= $f->getBasename() === 'Help.php' ? '' : file_get_contents($f);
            }
        }
        foreach (['en', 'hi'] as $l) {
            foreach (Help::labels($l) as $x) {
                $this->assertArrayHasKey($x, $hi, "$l: $x");
                $this->assertTrue(str_starts_with($x, 'receipt.') || str_starts_with($x, 'status.') || str_starts_with($x, 'chart.') || str_contains($code, "__('$x')"), "$l: no button {$x}");
            }
        }
        foreach (['1', '0'] as $approval) {
            \App\Models\Setting::put('approval', $approval);
            $en = Help::topics(null, 'en');
            $h = Help::topics(null, 'hi');
            $this->assertSame([array_keys($en), $approval === '1'], [array_keys($h), isset($en['review'])]);
            foreach ($en as $k => $t) {
                $this->assertSame([count($t['steps']), count($t['notes'])], [count($h[$k]['steps']), count($h[$k]['notes'])], $k);
            }
        }
    }

    public function test_everyone_gets_help_for_their_own_work(): void
    {
        $this->actingAs($this->admin)->get('/help')->assertOk()->assertSee('id="users"', false)->assertSee('<b>Save the donation</b>', false)->assertDontSee('{Save');
        $this->get('/bulk/add')->assertSee('/help#grid');
        $this->get('/bulk/donate')->assertSee('/help#donate');
        $this->get('/issues')->assertSee('/help#review');
        $this->actingAs($this->worker)->get('/help')->assertOk()->assertSee('id="received"', false)->assertDontSee('id="users"', false)->assertDontSee('id="review"', false);
        $this->get('/')->assertSee('/help#start')->assertSee('name="q"', false);
        $this->get('/help?all=1')->assertOk()->assertSee('id="users"', false);
        $this->post('/language/hi');
        $this->get('/help')->assertOk()->assertSee('वीआर नंबर और खोज');
        $this->assertStringContainsString('&lt;x&gt;', Help::html('<x>'));
    }

    public function test_a_vr_number_finds_its_entry_for_those_who_may_see_it(): void
    {
        $sari = $this->receive(50);
        $mask = $this->receive(20, '2026-12-02', 'mask');
        $out = $this->stock()->approveIssue($this->send(5), $this->manager->id);
        $this->assertSame('GS2612-1', $out->lines()->value('vr_no'));
        $this->actingAs($this->manager);
        foreach (['GR2612-2', 'gr2612-2', 'VR GR2612-002', '2612-2', '2', 'VR 2'] as $q) {
            $this->get('/find?q='.urlencode($q))->assertRedirect("/receipts/$mask->id?vr=GR2612-2");
        }
        $this->get("/receipts/$mask->id?vr=GR2612-2")->assertSee('<tr class="hit"', false)->assertSee('number 2 of that month');
        $this->get('/find?q=GS2612-1')->assertRedirect("/issues/$out->id?vr=GS2612-1");
        // 1 alone is received, sent and a gate pass; all are offered.
        $this->get('/find?q=1')->assertOk()->assertSee('GR2612-1')->assertSee('GS2612-1')->assertSee('#1');
        $this->get('/find?q=GR2612')->assertOk()->assertSee('GR2612-1')->assertSee('GR2612-2')->assertDontSee('GS2612');
        $this->get('/find?q=GR2612-1')->assertRedirect("/receipts/$sari->id?vr=GR2612-1");
        $this->get('/find?q=sar')->assertOk()->assertSee('Sari')->assertSee('Goods received');
        foreach (['', '999', 'zzz', '%', '0', '99999999999999'] as $q) {
            $this->get('/find?q='.urlencode($q))->assertOk();
        }
        $clothes = $this->person('manager', ['Plain clothes', 'Woolen clothes'], 'clothes');
        $this->actingAs($clothes)->get('/find?q=GR2612-2')->assertOk()->assertSee('Nothing found that you may see');
        $this->actingAs($this->worker)->get('/find?q=GR2612-1')->assertOk()->assertSee('Nothing found that you may see');
    }

    public function test_vr_numbers_are_on_every_list_and_export(): void
    {
        $this->receive(50);
        $this->stock()->approveIssue($this->send(5), $this->manager->id);
        $c = StockCorrection::create(['item_id' => $this->item()->id, 'corrected_on' => '2026-12-28', 'system_quantity' => 45, 'counted_quantity' => 44, 'quantity' => -1, 'reason' => 'torn', 'status' => 'submitted']);
        $this->stock()->approveCorrection($c, $this->admin->id);
        $this->assertSame('SC2612-1', $c->fresh()->vr_no);
        $this->actingAs($this->admin);
        foreach (['/', '/dispatch', '/my-entries', '/activity'] as $u) {
            $this->get($u)->assertOk();
        }
        $this->get('/')->assertSee('GR2612-1')->assertSee('GS2612-1');
        $this->get('/dispatch')->assertSee('GS2612-1<', false);
        $this->get('/dispatch?vr=GS2612-1')->assertSee('Lalitpur');
        $this->get('/dispatch?vr=GR2612-1')->assertDontSee('GS2612-1<', false);
        $this->get('/find?q=SC2612-1')->assertRedirect('/corrections?vr=SC2612-1');
        $this->get('/corrections?vr=SC2612-1')->assertSee('torn');
        $this->get('/receipts?vr=gr2612-1')->assertSee('class="hit"', false);
        $this->get('/receipts?vr=GS2612-1')->assertSee('No entries found.');
        $this->get('/issues?vr=1')->assertSee('class="hit"', false);
        $s = app(ReportService::class);
        $this->assertSame(['GR2612-1', 'GS2612-1', 'SC2612-1'], array_values(array_filter(array_column($s->build('ledger', ['item' => $this->item()->id])->rows, 'vr'))));
        $this->assertSame('GS2612-1', $s->build('gatepass', [])->rows[0]['vr']);
        $this->get('/reports/sent?vr=GS2612-1')->assertSee('Sari');
        $this->get('/reports/sent?vr=9')->assertSee('No entries found.');
        $this->get('/report-builder?rows[]=vr&rows[]=item&measures[]=sent')->assertOk()->assertSee('VR no.');
        $this->get('/reports/sheet?vr=1')->assertOk()->assertSee('GR2612-1');
        $this->get('/reports/sheet')->assertOk()->assertDontSee('GR2612-1');
        $this->get('/data/export')->assertOk();
    }

    public function test_ledger_gives_each_line_of_a_repeated_item_its_own_number(): void
    {
        $id = $this->item()->id;
        $r = $this->stock()->createReceipt(['received_on' => '2026-12-01', 'type' => 'purchase'], [['item_id' => $id, 'quantity' => 4], ['item_id' => $id, 'quantity' => 6]]);
        $this->stock()->cancelReceipt($r, 'x', null);
        $rows = array_slice(app(ReportService::class)->build('ledger', ['item' => $id])->rows, 1, 4);
        $this->assertSame([['GR2612-1', 4.0], ['GR2612-2', 6.0], ['GR2612-1', -4.0], ['GR2612-2', -6.0]], array_map(fn ($x) => [$x['vr'], (float) $x['received']], $rows));
    }
}
