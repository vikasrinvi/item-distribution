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
        return $this->post('/receipts/grid', ['rows' => json_encode($rows)] + $more);
    }

    public function test_every_item_line_gets_one_running_number_that_is_never_reused(): void
    {
        $a = $this->receive(50);
        $i = $this->stock()->saveIssue(null, ['issued_on' => '2026-12-10', 'destination_id' => $this->place()->id], [['item_id' => $this->item()->id, 'quantity' => 5]], true);
        $this->assertNull($i->lines()->first()->vr_no);
        $b = $this->receive(20, '2026-12-02', 'mask');
        $this->stock()->approveIssue($i, null);
        $this->stock()->cancelReceipt($b, 'x', null);
        $c = $this->receive(5);
        $this->assertSame([1, 2, 3, 4], array_map('intval', [$a->lines()->value('vr_no'), $b->lines()->value('vr_no'), $i->lines()->value('vr_no'), $c->lines()->value('vr_no')]));

        // Entries from before this version are numbered by date.
        foreach (['receipt_lines', 'issue_lines'] as $t) {
            DB::table($t)->update(['vr_no' => null]);
        }
        \App\Models\Setting::whereKey('next_vr_no')->delete();
        Vouchers::fill();
        $this->assertSame([1, 2, 3, 4], array_map('intval', [$a->lines()->value('vr_no'), $c->lines()->value('vr_no'), $b->lines()->value('vr_no'), $i->lines()->value('vr_no')]));
        $this->assertSame(5, (int) $this->receive(1)->lines()->value('vr_no'));
    }

    public function test_grid_saves_rows_as_bills_or_nothing_at_all(): void
    {
        $this->actingAs($this->manager);
        $this->get('/receipts/grid')->assertOk()->assertSee('griddata');
        $this->grid([])->assertSessionHas('error');
        $bad = [$this->row(), $this->row(['bill' => '']), $this->row(['bill_date' => '']), $this->row(['party' => '']), $this->row(['item' => 'Umbrella']), $this->row(['quantity' => '']), $this->row(['quantity' => '2.5']), $this->row(['date' => '2026-12-29']), $this->row(['quantity' => '-4'])];
        $this->grid($bad)->assertRedirect('/receipts/grid')->assertSessionHas('grid_wrong', fn ($w) => array_map(fn ($x) => array_keys($x), $w) === [1 => ['bill'], 2 => ['bill_date'], 3 => ['party'], 4 => ['item'], 5 => ['quantity'], 6 => ['quantity'], 7 => ['date'], 8 => ['quantity']]);
        $this->assertSame([0, 0], [Receipt::count(), Supplier::where('name_en', 'Panipat Mills')->count()]);
        $this->followingRedirects()->grid($bad)->assertOk()->assertSee('Umbrella')->assertSee('This item is not in your list.');

        $this->grid([$this->row(), $this->row(['item' => 'साड़ी', 'quantity' => '3', 'remark' => 'torn box']), $this->row(['item' => 'mask', 'party' => ' panipat  mills ']), $this->row(['bill' => 'B-8', 'item' => 'Ganga Jal 200 ml', 'cartons' => '2', 'quantity' => '']), ['date' => '2026-12-28']])
            ->assertSessionHas('done', fn ($d) => str_contains($d, '4 lines saved. VR numbers 1 to 4.'));
        $this->assertSame([2, 1], [Receipt::count(), Supplier::where('name_en', 'Panipat Mills')->count()]);
        $r = Receipt::orderBy('id')->first();
        $this->assertSame(['B-7', '2026-12-20', $this->manager->id, 3], [$r->invoice_no, $r->bill_date->toDateString(), $r->created_by, $r->lines()->count()]);
        $this->assertSame([13.0, 10.0, 120.0], [$this->stock()->balance($this->item()->id), $this->stock()->balance($this->item('mask')->id), (float) ReceiptLine::where('vr_no', 4)->value('quantity')]);
        $this->assertSame(13, (int) app(SheetExporter::class)->build($this->admin)->getSheetByName('plain clothes')->getCell('D3')->getValue());

        $this->grid([$this->row()])->assertSessionHas('grid_repeat');
        $this->grid([$this->row()], ['same_invoice' => 1])->assertSessionHas('done');
        $this->get('/receipts')->assertOk()->assertSee('Panipat Mills')->assertSee('torn box')->assertSee('20-12-2026');
    }

    public function test_grid_respects_departments_and_the_party_list(): void
    {
        $this->actingAs($this->person('store_keeper', ['Clothes'], 'keeper'));
        $this->grid([$this->row(['item' => 'Mask'])])->assertSessionHas('grid_wrong', fn ($w) => array_keys($w[0]) === ['item', 'party']);
        Supplier::create(['name_en' => 'Panipat Mills']);
        $this->grid([$this->row()])->assertSessionHas('done');
        $this->post('/receipts', ['received_on' => '2026-12-28', 'type' => 'purchase', 'new_party' => 'X', 'invoice_no' => '1', 'bill_date' => '2026-12-28', 'quantity' => [$this->item()->id => 1]])->assertSessionHasErrors(['supplier_id', 'new_party']);
        $this->put('/receipts/'.Receipt::first()->id.'/bill', ['supplier_id' => 1, 'invoice_no' => 'Z', 'bill_date' => '2026-12-28'])->assertForbidden();
        $this->actingAs($this->viewer)->get('/receipts/grid')->assertForbidden();
        $this->grid([$this->row()])->assertForbidden();
        $this->actingAs($this->worker)->get('/receipts/grid')->assertOk();
    }

    public function test_missing_bill_details_can_be_completed_without_touching_stock(): void
    {
        $r = $this->receive(50);
        $this->actingAs($this->manager);
        $this->get('/receipts?missing=1')->assertOk()->assertSee('Sari');
        $this->get("/receipts/$r->id")->assertSee('The party, bill number or bill date is missing');
        $this->put("/receipts/$r->id/bill", ['new_party' => 'Savita Ji', 'invoice_no' => '55', 'bill_date' => '2026-12-01'])->assertSessionHas('done');
        $this->assertSame(['Savita Ji', '55'], [$r->fresh()->supplier->name_en, $r->fresh()->invoice_no]);
        $this->assertSame(50.0, $this->stock()->balance($this->item()->id));
        $this->get('/receipts?missing=1')->assertDontSee('<td>Sari', false);
        $clothes = $this->person('manager', ['Clothes'], 'clothes');
        $mask = $this->receive(5, '2026-12-01', 'mask');
        $this->actingAs($clothes)->put("/receipts/$mask->id/bill", ['new_party' => 'Q', 'invoice_no' => '1', 'bill_date' => '2026-12-01'])->assertForbidden();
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
