<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Driver;
use App\Models\Issue;
use App\Models\Role;
use App\Models\SavedReport;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ReportBuilder;
use App\Services\SheetExporter;
use App\Support\Permissions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\RegisterTestCase;

class AccessTest extends RegisterTestCase
{
    /** One sari issue (Plain clothes) and one mask issue (Mukesh items), both approved. */
    private function twoDepartments(): array
    {
        $this->receive(100);
        $this->receive(500, '2026-12-01', 'mask');

        return [$this->stock()->approveIssue($this->send(10), null), $this->stock()->approveIssue($this->send(70, '2026-12-11', 'mask'), null)];
    }

    public function test_a_user_sees_only_the_goods_of_the_department(): void
    {
        [$sari, $mask] = $this->twoDepartments();
        $u = $this->person('manager', ['Plain clothes', 'Woolen clothes'], 'clothes');
        $this->actingAs($u);
        $this->get('/stock')->assertSee('Sari')->assertDontSee('Mask');
        $this->get('/issues')->assertSee('Sari</td><td class="n">10<', false)->assertDontSee('<td>Mask', false);
        $this->get("/issues/$sari->id")->assertOk();
        $this->get("/issues/$mask->id")->assertForbidden();
        $this->get("/issues/$mask->id/gate-pass")->assertForbidden();
        $this->post("/issues/$mask->id/cancel", ['reason' => 'x'])->assertForbidden();
        $this->get('/stock/'.$this->item('mask')->id)->assertForbidden();
        $this->get('/reports/ledger?item='.$this->item('mask')->id)->assertForbidden();
        $this->get('/lists/items/'.$this->item('mask')->id.'/edit')->assertForbidden();
        $this->post('/corrections', ['corrected_on' => '2026-12-28', 'item_id' => $this->item('mask')->id, 'counted_quantity' => 1, 'reason' => 'x'])->assertForbidden();
        $this->put("/dispatch/$mask->id", ['step' => 'dispatch', 'dispatched_on' => '2026-12-28'])->assertForbidden();
        foreach (['/', '/dispatch', '/reports/stock', '/reports/summary', '/reports/destinations', '/reports/gatepass', '/report-builder?preset=item_year', '/lists/items'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Mask');
        }
        foreach (['/issues?format=xlsx', '/data/export', '/data/export/sheet'] as $url) {
            $text = '';
            foreach (IOFactory::load($this->get($url)->assertOk()->baseResponse->getFile()->getPathname())->getAllSheets() as $s) {
                $s->getTitle() === 'mukesh  items' ? $this->assertEquals(0, $s->getCell('D5')->getValue()) : $text .= json_encode($s->toArray(null, false));
            }
            $this->assertStringNotContainsStringIgnoringCase('"mask"', $text);
        }
        // A typed-in item id of another department is ignored.
        $this->post('/issues', ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'quantity' => [$this->item('mask')->id => 5]])->assertSessionHas('error');
    }

    public function test_nothing_of_another_department_can_be_changed(): void
    {
        [$sari, $mask] = $this->twoDepartments();
        $both = $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => '2026-12-12', 'destination_id' => $this->place('Babina')->id], [['item_id' => $this->item('sari')->id, 'quantity' => 1], ['item_id' => $this->item('mask')->id, 'quantity' => 1]], true), null);
        $draft = $this->send(5, '2026-12-12', 'mask');
        $in = $this->receive(5, '2026-12-02', 'mask');
        $count = \App\Models\StockCorrection::create(['item_id' => $this->item('mask')->id, 'corrected_on' => '2026-12-28', 'system_quantity' => 1, 'counted_quantity' => 2, 'quantity' => 1, 'reason' => 'x', 'status' => 'submitted']);
        Role::named('manager')->grant([...Permissions::defaults('manager'), 'masters.rates']);
        $u = $this->person('manager', ['Plain clothes', 'Woolen clothes'], 'clothes');
        $moves = fn () => [\App\Models\StockMovement::count(), \App\Models\ItemPrice::orderBy('id')->get(['item_id', 'rate', 'from_date', 'to_date'])->toArray(), Issue::orderBy('id')->get(['destination_id', 'status', 'dispatch_status'])->toArray()];
        $before = $moves();
        $this->actingAs($u);
        $fix = ['issued_on' => '2026-12-12', 'destination_id' => $this->place()->id, 'quantity' => [$this->item('sari')->id => 1]];
        $this->get("/issues/$draft->id/edit")->assertForbidden();
        $this->put("/issues/$draft->id", $fix)->assertForbidden();
        $this->post("/issues/$draft->id/approve")->assertForbidden();
        $this->post("/issues/$draft->id/reject", ['reason' => 'x'])->assertForbidden();
        $this->post("/issues/$both->id/cancel", ['reason' => 'x'])->assertForbidden();
        $this->post("/receipts/$in->id/cancel", ['reason' => 'x'])->assertForbidden();
        $this->post("/corrections/$count->id/approve")->assertForbidden();
        $this->post("/corrections/$count->id/reject")->assertForbidden();
        $this->put("/dispatch/$both->id", ['step' => 'dispatch', 'dispatched_on' => '2026-12-28'])->assertForbidden();
        $this->get('/dispatch')->assertOk()->assertSee('Only a person of every department')->assertDontSee('value="undo"', false);

        // Rates: only the items of the department, and never the whole year.
        $fy = \App\Models\FinancialYear::forDate(now());
        $this->get('/prices')->assertOk()->assertSee('Sari')->assertDontSee('Printed blanket');
        $this->get('/years')->assertOk()->assertDontSee('Close this year');
        $this->put('/prices', ['from' => '2026-12-28', 'rate' => [$this->item('blanket_plain')->id => 1, $this->item('mask')->id => 9]])->assertForbidden();
        $other = \App\Models\ItemPrice::where('item_id', $this->item('blanket_plain')->id)->first();
        $this->get('/prices/'.$this->item('mask')->id)->assertForbidden();
        $this->delete("/prices/$other->item_id/$other->id")->assertForbidden();
        $this->put('/prices/'.$this->item()->id."/$other->id", ['rate' => 1, 'from_date' => '2026-04-01'])->assertForbidden();
        $this->get("/receipts/$in->id/edit")->assertForbidden();
        $this->put("/receipts/$in->id", ['received_on' => '2026-12-02'])->assertForbidden();
        $this->put("/issues/$both->id/correct", ['issued_on' => '2026-12-12'])->assertForbidden();
        $this->post("/years/$fy->id/close")->assertForbidden();
        $this->post("/years/$fy->id/reopen", ['reason' => 'x'])->assertForbidden();

        // Names that another department's entries use.
        $lal = $this->place();
        $new = \App\Models\Destination::create(['name_en' => 'Clothes only', 'type' => $lal->type]);
        $this->get("/lists/destinations/$lal->id/edit")->assertForbidden();
        $this->put("/lists/destinations/$lal->id", ['name_en' => 'Changed', 'type' => $lal->type, 'is_active' => 1])->assertForbidden();
        $this->post('/lists/destinations/merge', ['from' => $lal->id, 'to' => $new->id])->assertForbidden();
        $medical = $this->item('mask')->category_id;
        $this->put("/lists/categories/$medical", ['name_en' => 'Changed', 'is_active' => 1])->assertForbidden();
        $this->assertSame($before, $moves());

        // Their own work still goes through, and the admin may change everything.
        $this->put("/lists/destinations/$new->id", ['name_en' => 'Clothes place', 'type' => $lal->type, 'is_active' => 1])->assertSessionHas('done');
        $this->put('/lists/categories/'.$this->item()->category_id, ['name_en' => 'Plain', 'is_active' => 1])->assertSessionHas('done');
        $this->put('/prices', ['from' => '2026-12-28', 'rate' => [$this->item('sari')->id => 410]])->assertSessionHas('done');
        $this->put("/dispatch/$sari->id", ['step' => 'dispatch', 'dispatched_on' => '2026-12-28'])->assertSessionHas('done');
        $this->actingAs($this->admin);
        $this->put("/dispatch/$both->id", ['step' => 'dispatch', 'dispatched_on' => '2026-12-28'])->assertSessionHas('done');
        $this->put("/issues/$draft->id", ['quantity' => [$this->item('mask')->id => 4]] + $fix)->assertSessionHas('done');
        $this->post("/issues/$draft->id/approve")->assertSessionHas('done');
        $this->post("/receipts/$in->id/cancel", ['reason' => 'x'])->assertSessionHas('done');
        $count->update(['system_quantity' => $s = $this->stock()->balance($this->item('mask')->id), 'counted_quantity' => $s + 1]);
        $this->post("/corrections/$count->id/approve")->assertSessionHas('done');
        $this->put('/prices', ['from' => '2026-04-01', 'rate' => [$this->item('mask')->id => 9]])->assertSessionHas('done');
        $this->post('/lists/destinations/merge', ['from' => $lal->id, 'to' => $new->id])->assertSessionHas('done');
        $this->put("/lists/categories/$medical", ['name_en' => 'Medicine', 'is_active' => 1])->assertSessionHas('done');
        $this->assertSame(0, Issue::where('destination_id', $lal->id)->count());
    }

    public function test_an_update_gives_departments_to_nobody_but_those_who_see_all(): void
    {
        \Illuminate\Support\Facades\DB::table('issues')->delete();
        Department::query()->delete();
        $this->seed();
        $this->assertSame([], $this->manager->fresh()->itemIds());
        $this->assertSame([], $this->worker->fresh()->itemIds());
        $this->assertNull($this->admin->fresh()->itemIds());
        $this->actingAs($this->admin)->get('/')->assertSee('Choose departments for: Manager, Operator, Viewer');
        $this->actingAs($this->worker->fresh())->get('/')->assertOk()->assertSee('No department is set');
    }

    public function test_items_can_be_narrowed_for_one_user(): void
    {
        $this->twoDepartments();
        $u = $this->person('operator', ['Plain clothes', 'Woolen clothes'], 'narrow');
        $u->items()->sync([$this->item('sari')->id, $this->item('mask')->id]);
        $this->assertSame([$this->item('sari')->id], $u->fresh()->itemIds());
        $this->actingAs($u->fresh())->get('/issues/create')->assertSee('Sari')->assertDontSee('Pant &amp; shirt', false)->assertDontSee('Mask');
    }

    public function test_a_user_without_a_department_sees_no_goods(): void
    {
        $this->twoDepartments();
        $u = $this->person('manager', null, 'nobody');
        $u->departments()->detach();
        $this->actingAs($u->fresh())->get('/')->assertOk()->assertSee('No department is set');
        $this->get('/stock')->assertDontSee('Sari');
    }

    public function test_mixed_entry_needs_both_departments_to_approve(): void
    {
        $this->receive(50);
        $this->receive(50, '2026-12-01', 'mask');
        $i = $this->stock()->saveIssue(null, ['issued_on' => '2026-12-05', 'destination_id' => $this->place()->id], [['item_id' => $this->item('sari')->id, 'quantity' => 1], ['item_id' => $this->item('mask')->id, 'quantity' => 1]], true);
        $this->actingAs($this->person('manager', ['Plain clothes', 'Woolen clothes'], 'half'))->get("/issues/$i->id")->assertOk()->assertDontSee('Approve and give');
        $this->post("/issues/$i->id/approve")->assertForbidden();
        $this->actingAs($this->manager)->post("/issues/$i->id/approve")->assertSessionHas('done');
    }

    public function test_every_permission_guards_its_page(): void
    {
        $pages = ['receipts.view' => '/receipts', 'receipts.create' => '/receipts/create', 'issues.view' => '/issues', 'issues.create' => '/issues/create', 'stock.view' => '/stock', 'stock.count' => '/corrections', 'dispatch.view' => '/dispatch',
            'masters.dispatch' => '/lists/vehicles', 'masters.items' => '/lists/items', 'masters.people' => '/lists/people', 'masters.rates' => '/prices', 'reports.view' => '/report-builder', 'data.export' => '/data/export', 'data.import' => '/data/template/items',
            'users.manage' => '/users', 'roles.manage' => '/roles', 'activity.view' => '/activity', 'settings.manage' => '/settings'];
        $role = Role::create(['name_en' => 'Test role']);
        $u = User::create(['name' => 'T', 'username' => 't', 'role_id' => $role->id, 'password' => 'secret-pass']);
        foreach ($pages as $p => $url) {
            $role->grant([$p]);
            $this->actingAs($u->fresh())->get($url)->assertOk();
            foreach (array_diff_key($pages, [$p => 1]) as $other) {
                $this->get($other)->assertForbidden();
            }
        }
        // Departments also need sight of every department.
        $role->grant(['masters.departments']);
        $this->actingAs($u->fresh())->get('/lists/departments')->assertForbidden();
        $role->grant(['masters.departments', 'data.all']);
        $this->actingAs($u->fresh())->get('/lists/departments')->assertOk();
    }

    public function test_values_are_hidden_without_the_permission(): void
    {
        $this->twoDepartments();
        Role::named('viewer')->grant(['reports.view', 'reports.build', 'data.export', 'stock.view']);
        $this->actingAs($this->viewer->fresh());
        $this->get('/')->assertDontSee('Donation value');
        $this->get('/reports/summary')->assertOk()->assertDontSee('4,000')->assertDontSee('Amount');
        $this->get('/report-builder?rows[]=item&measures[]=value')->assertOk()->assertDontSee('4,000');
        $book = IOFactory::load($this->get('/data/export/sheet')->baseResponse->getFile()->getPathname());
        $this->assertFalse($book->sheetNameExists('SUMMARY'));
    }

    public function test_nobody_can_give_more_than_they_have(): void
    {
        $lead = Role::create(['name_en' => 'Team lead']);
        $lead->grant(['users.manage', 'roles.manage', 'stock.view', 'receipts.create', 'issues.create']);
        $u = $this->person('manager', ['Plain clothes', 'Woolen clothes'], 'lead');
        $u->update(['role_id' => $lead->id]);
        $this->actingAs($u->fresh());
        $d = fn ($n) => Department::where('name_en', $n)->value('id');
        $new = ['name' => 'N', 'username' => 'new', 'locale' => 'hi', 'is_active' => 1, 'password' => '123456', 'role_id' => Role::named('operator')->id, 'departments' => [$d('Plain clothes')]];
        $this->post('/users', ['role_id' => Role::named('admin')->id, 'password' => 'long-secret'] + $new)->assertSessionHasErrors('role_id');
        $this->post('/users', ['departments' => [$d('Mukesh items')]] + $new)->assertSessionHasErrors();
        $this->post('/users', $new)->assertSessionHasNoErrors();
        $this->get('/users/'.$this->admin->id.'/edit')->assertForbidden();
        $this->put('/users/'.$this->manager->id, $new)->assertForbidden();
        $this->post('/roles', ['name_en' => 'Big', 'home' => 'office', 'permissions' => ['data.all']])->assertForbidden();
        $this->put("/roles/$lead->id", ['name_en' => 'Team lead', 'home' => 'office', 'permissions' => ['stock.view']])->assertForbidden();
        $this->put('/roles/'.Role::named('admin')->id, ['name_en' => 'Admin', 'home' => 'office', 'permissions' => []])->assertSessionHas('error');
    }

    public function test_admin_makes_a_role_and_a_department_and_uses_them(): void
    {
        $this->actingAs($this->admin);
        $this->post('/roles', ['name_en' => 'Counter', 'name_hi' => 'गिनती', 'home' => 'office', 'permissions' => ['stock.view', 'stock.count']])->assertSessionHasNoErrors();
        $role = Role::where('name_en', 'Counter')->first();
        $this->assertEqualsCanonicalizing(['stock.view', 'stock.count'], $role->permissions());
        $this->post('/lists/departments', ['name_en' => 'Bags', 'items' => [$this->item('bag_425')->id], 'is_active' => 1])->assertSessionHasNoErrors();
        $dep = Department::where('name_en', 'Bags')->first();
        $this->post('/users', ['name' => 'C', 'username' => 'counter', 'locale' => 'en', 'is_active' => 1, 'password' => 'long-secret', 'role_id' => $role->id])->assertSessionHasErrors('departments');
        $this->post('/users', ['name' => 'C', 'username' => 'counter', 'locale' => 'en', 'is_active' => 1, 'password' => 'long-secret', 'role_id' => $role->id, 'departments' => [$dep->id]])->assertSessionHasNoErrors();
        $this->assertSame([$this->item('bag_425')->id], User::where('username', 'counter')->first()->itemIds());
        $this->post('/lists/items', ['name_en' => 'Umbrella', 'category_id' => $this->item()->category_id, 'unit' => 'piece', 'is_active' => 1, 'departments' => [$dep->id]])->assertSessionHasNoErrors();
        $this->assertCount(2, User::where('username', 'counter')->first()->itemIds());
    }

    public function test_dispatch_steps(): void
    {
        [$i] = $this->twoDepartments();
        $this->assertSame('pending', $i->dispatch_status);
        $v = Vehicle::create(['name_en' => 'UP 93 AB 1234']);
        $d = Driver::create(['name_en' => 'Mohan']);
        $u = $this->person('dispatcher');
        $this->actingAs($u)->get('/dispatch')->assertOk()->assertSee('UP 93 AB 1234');
        $this->put("/dispatch/$i->id", ['step' => 'deliver', 'delivered_on' => '2026-12-28'])->assertSessionHas('error');
        $this->put("/dispatch/$i->id", ['step' => 'dispatch', 'dispatched_on' => '2026-12-01'])->assertSessionHasErrors('dispatched_on');
        $this->put("/dispatch/$i->id", ['step' => 'dispatch', 'dispatched_on' => '2026-12-27', 'vehicle_id' => $v->id, 'driver_id' => $d->id])->assertSessionHas('done');
        $this->put("/dispatch/$i->id", ['step' => 'deliver', 'delivered_on' => '2026-12-28', 'delivery_note' => 'Given to office'])->assertSessionHas('done');
        $this->assertSame(['delivered', '2026-12-28'], [$i->fresh()->dispatch_status, $i->fresh()->delivered_on->toDateString()]);
        $this->put("/dispatch/$i->id", ['step' => 'undo'])->assertSessionHas('done');
        $this->assertSame('dispatched', $i->fresh()->dispatch_status);
        $this->get("/issues/$i->id/gate-pass")->assertOk();
        $this->post("/issues/$i->id/cancel", ['reason' => 'x'])->assertForbidden();
        $this->stock()->cancelIssue($i, 'x', null);
        $this->assertNull($i->fresh()->dispatch_status);
    }

    public function test_builder_agrees_with_the_register_in_every_combination(): void
    {
        $this->twoDepartments();
        $b = new ReportBuilder($this->admin);
        foreach (array_keys(ReportBuilder::dimensions()) as $row) {
            foreach ([null, 'item', 'month', 'destination'] as $col) {
                foreach (ReportBuilder::CHARTS as $chart) {
                    $r = $b->run(['rows' => [$row], 'col' => $col, 'measures' => ['sent', 'received', 'value', 'entries'], 'chart' => $chart]);
                    $t = end($r['table']->rows);
                    $this->assertEquals([80, 600, 4000, 4], [$t['total:sent'], $t['total:received'], $t['total:value'], $t['total:entries']], "$row / $col");
                    $r['chart'] && $this->assertNotFalse(simplexml_load_string($r['chart']->svg()));
                }
            }
        }
        $one = $b->run(['rows' => ['item'], 'measures' => ['sent'], 'items' => [$this->item('mask')->id], 'from' => '2026-12-11']);
        $this->assertEquals(70, end($one['table']->rows)['total:sent']);
        $this->assertCount(2, $one['table']->rows);
    }

    public function test_reports_are_saved_shared_and_guarded(): void
    {
        $this->twoDepartments();
        $save = ['name' => 'My report', 'rows' => ['destination', '<script>'], 'measures' => ['sent'], 'chart' => 'bar', 'is_shared' => 1];
        $this->actingAs($this->manager)->post('/report-builder', $save)->assertSessionHas('done');
        $r = SavedReport::first();
        $this->assertFalse($r->is_shared); // managers may not share
        $this->assertSame(['destination'], $r->config['rows']);
        $this->actingAs($this->viewer)->get("/report-builder?saved=$r->id")->assertNotFound();
        $this->actingAs($this->admin)->post('/report-builder', ['name' => 'Shared'] + $save);
        $s = SavedReport::where('name', 'Shared')->first();
        $this->actingAs($this->viewer)->get("/report-builder?saved=$s->id")->assertOk()->assertSee('Shared');
        $this->delete("/report-builder/$s->id")->assertForbidden();
        $this->actingAs($this->person('store_keeper'))->get('/report-builder?preset=month')->assertOk();
        $this->get('/report-builder?rows[]=item')->assertForbidden();
        $this->post('/report-builder', $save)->assertForbidden();
    }

    public function test_sheet_export_has_the_workbook_layout_and_right_totals(): void
    {
        $this->twoDepartments();
        $new = \App\Models\Item::create(['name_en' => 'Umbrella', 'category_id' => $this->item()->category_id]);
        $this->stock()->createReceipt(['received_on' => '2026-12-02', 'type' => 'purchase', 'remark' => '=1+1'], [['item_id' => $new->id, 'quantity' => 9]]);
        $book = app(SheetExporter::class)->build($this->admin);
        $this->assertSame(['plain clothes', 'woolen clothes', 'GANGA JAL', 'ANAND NOTE BOOK ITEMS', 'TILES DETAIL', 'ANAND TEE SHIRT', 'mukesh  items', 'kambal', 'anand bag', 'SUMMARY', 'Sheet1', 'Sheet2', 'mukesh kambal- OK', 'OTHER ITEMS'], $book->getSheetNames());
        $s = $book->getSheetByName('plain clothes');
        $this->assertSame(['Date', 'Pant & Shirt', 'Ladies Suit', 'Sari', 'Children Clothes', 'Sanitary Napkin'], $s->rangeToArray('A2:F2')[0]);
        $end = $s->getHighestRow();
        $this->assertEquals([100, 10, 90], [$s->getCell('D'.($end - 1))->getCalculatedValue(), $s->getCell('K'.($end - 1))->getCalculatedValue(), $s->getCell("K$end")->getCalculatedValue()]);
        $sum = $book->getSheetByName('SUMMARY');
        $this->assertEquals(4000, $sum->getCell('E'.$sum->getHighestRow())->getCalculatedValue());
        $this->assertSame('s', $book->getSheetByName('OTHER ITEMS')->getCell('G3')->getDataType());
    }

    public function test_sheet_export_uses_the_formulas_of_the_workbook(): void
    {
        foreach (['sari', 'blanket_plain', 't_shirt', 'bag_425'] as $code) {
            $this->receive(100, '2025-01-01', $code);
            foreach (['2025-01-02' => 10, '2025-06-01' => 20, '2025-06-02' => 5] as $d => $q) {
                $this->stock()->approveIssue($this->send($q, $d, $code), null);
            }
        }
        foreach (['2026-06-01' => [120, 2], '2026-06-02' => [100, 2]] as $d => [$q, $c]) {
            $this->stock()->approveIssue($this->stock()->saveIssue(null, ['issued_on' => $d, 'destination_id' => $this->place()->id], [['item_id' => $this->item('ganga_jal')->id, 'quantity' => $q, 'cartons' => $c]], true), null);
        }
        foreach (['t_shirt' => 70, 'sari' => 400] as $code => $rate) {
            \App\Services\Prices::set($this->item($code)->id, $rate, '2024-04-01', '2026-03-31');
        }
        $book = app(SheetExporter::class)->build($this->admin);
        $is = function (string $tab, array $cells) use (&$book) {
            foreach ($cells as $c => [$f, $v]) {
                $cell = $book->getSheetByName($tab)->getCell($c);
                $this->assertSame([$f, (float) $v], [$cell->getValue(), (float) $cell->getCalculatedValue()], "$tab $c");
            }
        };
        // The latest year has its own line, and TOTAL does not count it a second time.
        $is('plain clothes', ['K7' => ['=SUM(K5:K6)', 25], 'D8' => ['=SUM(D3:D3)', 100], 'K8' => ['=SUM(K3:K6)', 35], 'K9' => ['=D8-K8', 65]]);
        $is('kambal', ['C4' => ['=SUM(C3:C3)', 100], 'K4' => ['=C4-G4', 90], 'K5' => ['=K4-G5', 70], 'G7' => ['=SUM(G4:G6)', 35]]);
        $is('ANAND TEE SHIRT', ['F3' => ['=C3-E3', 100], 'F4' => ['=(F3+C4)-E4', 90]]);
        $is('anand bag', ['F4' => ['=C4', 100], 'F5' => ['=C5+(F4-E5)', 90]]);
        $is('GANGA JAL', ['C3' => ['=B3*$D$1', 120], 'C5' => ['=SUM(C3:C4)', 220]]);
        $this->assertEquals(100, $book->getSheetByName('GANGA JAL')->getCell('C4')->getValue());
        $is('SUMMARY', ['G6' => ['=C6*F6', 700], 'I21' => ['=H21*C21', 10000]]);

        // A price that changes during the year is written into the formula, part by part.
        \App\Services\Prices::set($this->item('sari')->id, 500, '2025-06-02', '2026-03-31');
        $book = app(SheetExporter::class)->build($this->admin);
        $is('SUMMARY', ['I21' => ['=20*400+5*500', 10500]]);
    }

    public function test_sheet_report_shows_every_tab_and_only_own_goods(): void
    {
        $this->twoDepartments();
        $names = app(SheetExporter::class)->build($this->admin)->getSheetNames();
        $this->actingAs($this->admin)->get('/')->assertSee('/reports/sheet');
        foreach ($names as $i => $n) {
            $this->get('/reports/sheet?sheet='.($i + 1))->assertOk()->assertSee(trim($n))->assertDontSee('#REF')->assertDontSee('#VALUE')->assertDontSee('=SUM');
        }
        $this->get('/reports/sheet')->assertSeeInOrder(['TOTAL', '100', 'BALANCE', '90'])->assertSee('Sent to Lalitpur');
        $this->get('/reports/sheet?sheet=999')->assertOk();
        $this->actingAs($this->person('manager', ['Plain clothes', 'Woolen clothes'], 'clothes'));
        $this->get('/reports/sheet?sheet=7')->assertOk()->assertDontSee('LALITPUR');
        $this->actingAs($this->worker)->get('/reports/sheet')->assertForbidden();
        Role::named('viewer')->grant(['reports.view']);
        $this->actingAs($this->viewer->fresh())->get('/reports/sheet')->assertOk()->assertDontSee('SUMMARY')->assertDontSee('Download all sheets');
    }

    public function test_permissions_of_standard_roles_exist(): void
    {
        foreach (Permissions::ROLES as $k => $_) {
            $this->assertSame([], array_diff(Permissions::defaults($k), Permissions::all()));
        }
        $this->assertSame(0, Issue::whereNotNull('dispatch_status')->count());
    }
}
