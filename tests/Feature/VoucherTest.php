<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\Supplier;
use App\Services\SheetExporter;
use App\Services\Vouchers;
use Illuminate\Support\Facades\DB;
use Tests\RegisterTestCase;

class VoucherTest extends RegisterTestCase
{
    private function row(array $x = []): array
    {
        return $x + ['date' => '2026-12-28', 'party' => 'Panipat Mills', 'bill' => 'B-7', 'bill_date' => '2026-12-20', 'item' => 'Sari', 'cartons' => '', 'quantity' => '10', 'remark' => ''];
    }

    private function grid(array $rows, array $more = [])
    {
        return $this->post('/bulk/add', ['rows' => json_encode($rows)] + $more);
    }

    public function test_number_tells_kind_year_month_and_serial(): void
    {
        $vr = fn ($doc) => $doc->lines()->orderBy('id')->pluck('vr_no')->all();
        $a = $this->receive(50, '2026-12-01');
        $april = $this->receive(5, '2026-04-30');
        $i = $this->stock()->saveIssue(null, ['issued_on' => '2026-12-10', 'destination_id' => $this->place()->id], [['item_id' => $this->item()->id, 'quantity' => 5], ['item_id' => $this->item()->id, 'quantity' => 1]], true);
        // Numbered at once, although it still waits for approval; approval keeps the number.
        $this->assertSame(['GS2612-1', 'GS2612-2'], $vr($i));
        $b = $this->receive(20, '2026-12-02', 'mask');
        $this->stock()->approveIssue($i, null);
        $this->stock()->cancelReceipt($b, 'x', null);
        $c = $this->receive(5, '2026-12-01');
        $jan = $this->receive(5, '2026-01-05');
        $this->assertSame([['GR2612-1'], ['GR264-1'], ['GR2612-2'], ['GR2612-3'], ['GS2612-1', 'GS2612-2'], ['GR261-1']], [$vr($a), $vr($april), $vr($b), $vr($c), $vr($i), $vr($jan)]);

        // Plain numbers of the versions before become new ones, by date.
        foreach (['receipt_lines', 'issue_lines'] as $t) {
            foreach (DB::table($t)->pluck('id') as $id) {
                DB::table($t)->where('id', $id)->update(['vr_no' => ($t === 'issue_lines' ? 100 : 0) + $id]);
            }
        }
        \App\Models\Setting::where('key', 'like', 'vr%')->delete();
        Vouchers::fill();
        $this->assertSame([['GR2612-1'], ['GR2612-2'], ['GR2612-3'], ['GR264-1'], ['GS2612-1', 'GS2612-2']], [$vr($a), $vr($c), $vr($b), $vr($april), $vr($i)]);
        Vouchers::fill();
        $this->assertSame(['GR2612-4'], $vr($this->receive(1, '2026-12-28')));

        // New letters count for new entries only.
        $this->actingAs($this->admin)->put('/settings', ['organisation_en' => 'X', 'next_gate_pass' => 50, 'vr_in' => 'bl', 'vr_out' => 'GS', 'vr_count' => 'SC'])->assertSessionHasNoErrors();
        $this->assertSame([['BL2612-1'], ['GR2612-1']], [$vr($this->receive(1, '2026-12-28')), $vr($a)]);
        $this->put('/settings', ['organisation_en' => 'X', 'next_gate_pass' => 50, 'vr_in' => 'GS', 'vr_out' => 'GS', 'vr_count' => 'S1'])->assertSessionHasErrors(['vr_in', 'vr_count']);
        $this->get('/settings')->assertOk()->assertSee('BL2612-15');
    }

    public function test_typed_numbers_are_understood(): void
    {
        foreach (['GR2612-15' => 'GR2612-15', ' gr 2612 / 015 ' => 'GR2612-15', 'VR GR2612-15' => 'GR2612-15', 'वीआर GR२६१२-१५' => 'GR2612-15', 'GR2604-7' => 'GR264-7', 'GR2610-7' => 'GR2610-7', '264-418' => '%264-418', '418' => '%-418', 'VR 418' => '%-418', 'GR2612' => 'GR2612-%',
            'sari' => null, '%' => null, '' => null, '0' => null, 'GR2612-0' => null] as $typed => $want) {
            $this->assertSame($want, Vouchers::pattern((string) $typed), $typed);
        }
        $this->assertTrue(Vouchers::hit('GR2612-15', '15'));
        $this->assertFalse(Vouchers::hit('GR2612-115', '15'));
        $x = ['GS2612-2', 'GR2612-10', 'GR264-3', 'GR2612-2', 'GR2712-1'];
        usort($x, fn ($a, $b) => Vouchers::order($a) <=> Vouchers::order($b));
        $this->assertSame(['GR264-3', 'GR2612-2', 'GR2612-10', 'GS2612-2', 'GR2712-1'], $x);
        $this->assertSame('GR2612-1 to GR2612-3, GR2611-9', Vouchers::span(['GR2612-1', 'GR2612-3', 'GR2611-9']));
        $this->assertSame('Goods received, Apr 2026, number 418 of that month', Vouchers::explain('GR264-418', 'in'));
    }

    public function test_grid_saves_rows_as_bills_or_nothing_at_all(): void
    {
        $this->actingAs($this->manager);
        $this->get('/receipts/grid')->assertRedirect('/bulk/add');
        $this->get('/bulk/add')->assertOk()->assertSee('bulkdata');
        $this->grid([])->assertSessionHas('error');
        $bad = [$this->row(), $this->row(['bill_date' => '31-31']), $this->row(['party' => '']), $this->row(['item' => 'Umbrella']), $this->row(['quantity' => '']), $this->row(['quantity' => '2.5']), $this->row(['date' => '2026-12-29']), $this->row(['quantity' => '-4'])];
        $this->grid($bad)->assertRedirect('/bulk/add')->assertSessionHas('bulk_wrong', fn ($w) => array_map(fn ($x) => array_keys($x), $w) === [1 => ['bill_date'], 2 => ['party'], 3 => ['item'], 4 => ['quantity'], 5 => ['quantity'], 6 => ['date'], 7 => ['quantity']]);
        $this->assertSame([0, 0], [Receipt::count(), Supplier::where('name_en', 'Panipat Mills')->count()]);
        $this->followingRedirects()->grid($bad)->assertOk()->assertSee('Umbrella')->assertSee('This item is not in your list.');

        $this->grid([$this->row(), $this->row(['item' => 'साड़ी', 'quantity' => '3', 'remark' => 'torn box']), $this->row(['item' => 'mask', 'party' => ' panipat  mills ']), $this->row(['bill' => 'B-8', 'item' => 'Ganga Jal 200 ml', 'cartons' => '2', 'quantity' => '']), ['date' => '2026-12-28']])
            ->assertSessionHas('done', fn ($d) => str_contains($d, '4 lines saved. VR numbers: GR2612-1 to GR2612-4.'));
        $this->assertSame([2, 1], [Receipt::count(), Supplier::where('name_en', 'Panipat Mills')->count()]);
        $r = Receipt::orderBy('id')->first();
        $this->assertSame(['B-7', '2026-12-20', $this->manager->id, 3], [$r->invoice_no, $r->bill_date->toDateString(), $r->created_by, $r->lines()->count()]);
        $this->assertSame([13.0, 10.0, 120.0], [$this->stock()->balance($this->item()->id), $this->stock()->balance($this->item('mask')->id), (float) ReceiptLine::where('vr_no', 'GR2612-4')->value('quantity')]);
        $this->assertSame(13, (int) app(SheetExporter::class)->build($this->admin)->getSheetByName('plain clothes')->getCell('D3')->getValue());

        $this->grid([$this->row()])->assertSessionHas('bulk_repeat');
        $this->grid([$this->row()], ['same_invoice' => 1])->assertSessionHas('done');
        $this->get('/receipts')->assertOk()->assertSee('Panipat Mills')->assertSee('torn box')->assertSee('20-12-2026');
    }

    public function test_grid_respects_departments_and_the_party_list(): void
    {
        $this->actingAs($this->person('store_keeper', ['Plain clothes', 'Woolen clothes'], 'keeper'));
        $this->grid([$this->row(['item' => 'Mask'])])->assertSessionHas('bulk_wrong', fn ($w) => array_keys($w[0]) === ['item', 'party']);
        Supplier::create(['name_en' => 'Panipat Mills']);
        $this->grid([$this->row()])->assertSessionHas('done');
        $this->post('/receipts', ['received_on' => '2026-12-28', 'type' => 'purchase', 'new_party' => 'X', 'invoice_no' => '1', 'bill_date' => '2026-12-28', 'quantity' => [$this->item()->id => 1]])->assertSessionHasErrors(['supplier_id', 'new_party']);
        $this->put('/receipts/'.Receipt::first()->id, ['received_on' => '2026-12-28', 'supplier_id' => 1])->assertForbidden();
        $this->actingAs($this->viewer)->get('/bulk/add')->assertForbidden();
        $this->grid([$this->row()])->assertForbidden();
        $this->actingAs($this->worker)->get('/bulk/add')->assertOk();
    }

    public function test_a_missing_party_can_be_completed_without_touching_stock(): void
    {
        $r = $this->receive(50);
        $this->actingAs($this->manager);
        $this->get('/receipts?missing=1')->assertOk()->assertSee('Sari');
        $this->get("/receipts/$r->id")->assertSee('The party of this entry is missing');
        $line = $r->lines()->first();
        $this->get("/receipts/$r->id/edit")->assertOk()->assertSee('GR2612-1');
        $this->put("/receipts/$r->id", ['received_on' => '2026-12-01', 'new_party' => 'Savita Ji', 'invoice_no' => '55', 'line' => [['id' => $line->id, 'item_id' => $line->item_id, 'quantity' => 50], ['id' => '', 'item_id' => '', 'quantity' => '']]])->assertSessionHasNoErrors()->assertSessionHas('done');
        $this->assertSame(1, \App\Models\StockMovement::count());
        $this->assertSame(['Savita Ji', '55'], [$r->fresh()->supplier->name_en, $r->fresh()->invoice_no]);
        $this->assertSame(50.0, $this->stock()->balance($this->item()->id));
        $this->get('/receipts?missing=1')->assertDontSee('<td>Sari', false);
        $clothes = $this->person('manager', ['Plain clothes', 'Woolen clothes'], 'clothes');
        $mask = $this->receive(5, '2026-12-01', 'mask');
        $this->actingAs($clothes)->put("/receipts/$mask->id", ['received_on' => '2026-12-01', 'new_party' => 'Q'])->assertForbidden();
    }

    public function test_issuer_and_reviewer_are_shown_everywhere(): void
    {
        $this->receive(50);
        $keeper = $this->person('store_keeper', null, 'keeper');
        $this->actingAs($keeper)->post('/issues', ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'quantity' => [$this->item()->id => 5], 'do' => 'submit'])->assertSessionHas('done');
        $i = Issue::first();
        $this->get("/issues/$i->id")->assertSee('Issued by')->assertSee('Keeper')->assertSee('Waiting for review');
        $this->actingAs($this->manager)->post("/issues/$i->id/approve");
        foreach (["/issues/$i->id", '/issues', '/reports/sent'] as $u) {
            $this->get($u)->assertOk()->assertSee('Issued by')->assertSee('Keeper')->assertSee('Reviewed by')->assertSee('<td', false)->assertSee('Manager');
        }
        $t = (new \App\Services\ReportBuilder($this->manager))->run(['rows' => ['entered_by', 'reviewed_by'], 'measures' => ['sent']])['table'];
        $this->assertSame(['Keeper', 'Manager', 5.0], [$t->rows[0]['entered_by'], $t->rows[0]['reviewed_by'], $t->rows[0]['total:sent']]);
        $this->get("/issues/$i->id/gate-pass")->assertOk();
    }

    public function test_reports_run_from_date_to_date(): void
    {
        $this->receive(100, '2026-11-01');
        foreach (['2026-11-10' => 10, '2026-12-05' => 20, '2026-12-20' => 7] as $d => $q) {
            $this->stock()->approveIssue($this->send($q, $d), null);
        }
        $this->receive(4, '2026-12-06');
        $q = 'from=2026-12-01&to=2026-12-10';
        $sum = fn ($name) => collect(app(\App\Services\ReportService::class)->build($name, ['from' => '2026-12-01', 'to' => '2026-12-10', 'fy' => \App\Models\FinancialYear::forDate('2025-05-01')->id])->rows)->last()['qty'];
        $this->actingAs($this->admin);
        $this->assertSame([4.0, 20.0], [$sum('received'), $sum('sent')]);
        foreach (['received', 'sent', 'summary', 'stock', 'destinations', 'people', 'gatepass', 'ledger'] as $n) {
            $this->get("/reports/$n?$q&item=".$this->item()->id)->assertOk();
            $this->get("/reports/$n?$q&format=xlsx&item=".$this->item()->id)->assertOk();
        }
        $this->get('/reports/sent?from=2026-12-10&to=2026-12-01')->assertSessionHasErrors('to');
        $this->get("/reports/sheet?$q")->assertOk()->assertSee('Opening balance');
        $this->get("/data/export/sheet?$q")->assertOk()->assertDownload('FREE CLOTH DISTRIBUTION GIFT DETAILS from 2026-12-01 to 2026-12-10.xlsx');
        $s = app(SheetExporter::class)->build($this->admin, '2026-12-01', '2026-12-10')->getSheetByName('plain clothes');
        $last = collect($s->toArray(null, true, false))->last();
        $this->assertEquals(100 - 10 + 4 - 20, $last[10]);
    }
}
