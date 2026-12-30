<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\Person;
use App\Models\Receipt;
use App\Models\User;
use Tests\RegisterTestCase;

class ScreensTest extends RegisterTestCase
{
    public function test_worker_enters_and_manager_approves(): void
    {
        $this->receive(100);
        $id = $this->item()->id;
        $this->actingAs($this->worker)->get('/')->assertOk()->assertSee('See stock');
        $this->get('/issues/create')->assertOk()->assertSee('100 in stock');
        $this->post('/issues', ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'quantity' => [$id => 30], 'do' => 'submit'])->assertRedirect('/my-entries');
        $issue = Issue::first();
        $this->assertSame('submitted', $issue->status);
        $this->put("/issues/$issue->id", ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'quantity' => [$id => 25]])->assertRedirect('/my-entries');
        $this->post("/issues/$issue->id/approve")->assertForbidden();
        $this->post('/issues', ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'quantity' => [$id => 1], 'do' => 'approve'])->assertForbidden();

        $this->actingAs($this->manager)->post("/issues/$issue->id/reject", ['reason' => 'Count again'])->assertSessionHas('done');
        $this->actingAs($this->worker)->get('/my-entries')->assertSee('Count again');
        $this->put("/issues/$issue->id", ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'quantity' => [$id => 20]]);
        $this->actingAs($this->manager)->post("/issues/$issue->id/approve")->assertSessionHas('done');
        $this->assertSame(80.0, $this->stock()->balance($id));
        $this->actingAs($this->worker)->put("/issues/$issue->id", ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'quantity' => [$id => 1]])->assertForbidden();
        $this->get("/issues/$issue->id/gate-pass")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_workers_never_see_office_pages_or_other_peoples_entries(): void
    {
        $this->receive(10);
        $issue = $this->send(1);
        $this->actingAs($this->worker);
        foreach (['/reports', '/receipts', '/issues', '/corrections', '/lists/items', '/data', '/prices', '/years', '/users', '/activity', '/settings', "/issues/$issue->id", '/receipts/'.Receipt::first()->id] as $u) {
            $this->get($u)->assertForbidden();
        }
    }

    public function test_every_role_page_matrix(): void
    {
        $this->receive(10);
        $pages = [
            'reports' => ['/reports', '/reports/stock', '/reports/years', '/reports/years?from=2026-05-01&to=2026-06-01', '/reports/ledger?item='.$this->item()->id, '/reports/destinations', '/reports/people', '/reports/gatepass', '/receipts', '/issues', '/stock/'.$this->item()->id],
            'shared' => ['/data', '/dispatch', '/report-builder', '/reports'],
            'approve' => ['/corrections', '/lists/items', '/lists/items/create', '/lists/categories', '/lists/suppliers', '/lists/destinations', '/lists/people', '/lists/vehicles', '/lists/drivers'],
            'admin' => ['/prices', '/prices/'.$this->item()->id, '/years', '/activity?kind=items', '/activity?kind=prices', '/activity?kind=entries&from=2026-12-01&to=2026-12-31&item='.$this->item()->id, '/users', '/users/create', '/roles', '/roles/create', '/activity', '/settings', '/lists/departments', '/lists/departments/create'],
        ];
        $may = ['viewer' => ['reports', 'shared'], 'manager' => ['reports', 'shared', 'approve'], 'admin' => ['reports', 'shared', 'approve', 'admin']];
        foreach (['en', 'hi'] as $l) {
            foreach ($may as $role => $groups) {
                $u = $this->$role;
                $u = $u->fresh();
                $u->update(['locale' => $l]);
                foreach ($pages as $g => $urls) {
                    foreach ($urls as $url) {
                        $this->actingAs($u)->get($url)->assertStatus(in_array($g, $groups) ? 200 : 403);
                    }
                }
                $this->get('/')->assertOk();
                $this->get('/stock')->assertOk();
            }
        }
        $this->actingAs($this->viewer)->get('/issues/create')->assertForbidden();
    }

    public function test_language_switch_changes_the_screen_and_is_remembered(): void
    {
        $this->actingAs($this->worker)->get('/')->assertSee('Goods sent')->assertDontSee('माल भेजा');
        $this->post('/language/hi');
        $this->get('/')->assertSee('माल भेजा')->assertDontSee('Goods sent');
        $this->assertSame('hi', $this->worker->fresh()->locale);
        $this->get('/stock')->assertSee('साड़ी');
        $this->post('/language/en');
        $this->get('/stock')->assertSee('Sari');
        $this->post('/language/fr')->assertNotFound();
    }

    public function test_every_text_has_a_hindi_translation(): void
    {
        $hi = json_decode(file_get_contents(lang_path('hi.json')), true);
        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        $this->assertNotNull($hi);
        foreach (array_keys($en) as $k) {
            $this->assertArrayHasKey($k, $hi);
        }
        $files = new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app'))), '/\.php$/');
        foreach (\App\Support\Permissions::GROUPS as $g => $ps) {
            foreach ([$g, ...$ps] as $k) {
                $this->assertArrayHasKey($k, $hi);
            }
        }
        $views = new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))), '/\.php$/');
        foreach ([...iterator_to_array($files), ...iterator_to_array($views)] as $f) {
            $src = file_get_contents($f);
            preg_match_all("/__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*[,)]/", $src, $m);
            // Import problems are stored as [text, values] and translated when shown.
            preg_match_all("/\\['((?:[^'\\\\]|\\\\.)*[.])', \\[/", $src, $p);
            foreach ([...$m[1], ...$p[1]] as $k) {
                $k = stripslashes(str_replace('D:\\', 'D:\\\\', $k));
                if (! preg_match('/^\w+\.\$?\w*$/', $k)) {
                    $this->assertArrayHasKey($k, $hi, "No Hindi for \"$k\" in $f");
                }
            }
        }
        foreach ($hi as $k => $v) {
            preg_match_all('/:[a-z]+/', $k, $a);
            foreach ($a[0] as $ph) {
                $this->assertStringContainsString($ph, $v, "Placeholder $ph missing in Hindi of \"$k\"");
            }
        }
    }

    public function test_sign_in_with_pin_and_lockout(): void
    {
        $this->get('/login')->assertOk()->assertSee('Operator');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['worker' => $this->worker->id, 'password' => '000000'])->assertSessionHas('error', 'Wrong PIN. Try again.');
        }
        $this->post('/login', ['worker' => $this->worker->id, 'password' => '123456'])->assertSessionHas('error');
        $this->assertGuest();
        $this->travel(6)->minutes();
        $this->post('/login', ['worker' => $this->worker->id, 'password' => '123456'])->assertRedirect('/');
        $this->assertAuthenticatedAs($this->worker);
    }

    public function test_office_account_cannot_be_opened_through_the_worker_list(): void
    {
        $this->post('/login', ['worker' => $this->admin->id, 'password' => 'admin123'])->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_first_admin_must_choose_a_password(): void
    {
        $this->admin->update(['must_change_password' => true]);
        $this->actingAs($this->admin)->get('/')->assertRedirect('/password');
        $this->put('/password', ['current' => 'admin123', 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])->assertRedirect('/');
        $this->get('/')->assertOk();
    }

    public function test_switched_off_user_is_signed_out(): void
    {
        $this->actingAs($this->worker);
        User::whereKey($this->worker->id)->update(['is_active' => false]);
        $this->worker->refresh();
        $this->get('/')->assertRedirect('/login');
    }

    public function test_users_need_the_right_kind_of_secret_and_one_admin_stays(): void
    {
        $this->actingAs($this->admin);
        $role = fn ($k) => \App\Models\Role::named($k)->id;
        $base = ['name' => 'R', 'username' => 'ramu', 'role_id' => $role('operator'), 'departments' => \App\Models\Department::pluck('id')->all(), 'locale' => 'hi', 'is_active' => 1];
        $this->post('/users', $base + ['password' => '12345'])->assertSessionHasErrors('password');
        $this->post('/users', $base + ['password' => '654321'])->assertSessionHasNoErrors();
        $u = User::where('username', 'ramu')->first();
        $this->put("/users/$u->id", ['role_id' => $role('manager')] + $base)->assertSessionHasErrors('password');
        $this->put('/users/'.$this->admin->id, ['name' => 'A', 'username' => 'admin', 'role_id' => $role('viewer'), 'departments' => \App\Models\Department::pluck('id')->all(), 'locale' => 'en', 'is_active' => 1])->assertSessionHas('error');
    }

    public function test_receipt_rules(): void
    {
        $this->actingAs($this->manager);
        $s = \App\Models\Supplier::create(['name_en' => 'Panipat']);
        $d = ['received_on' => '2026-12-28', 'type' => 'purchase', 'supplier_id' => $s->id, 'invoice_no' => 'A1', 'bill_date' => '2026-12-27', 'quantity' => [$this->item()->id => 5]];
        $this->post('/receipts', $d)->assertSessionHasNoErrors()->assertSessionHas('done');
        $this->post('/receipts', $d)->assertSessionHas('repeat');
        $this->post('/receipts', $d + ['same_invoice' => 1])->assertSessionHas('done');
        $this->post('/receipts', ['received_on' => '2026-12-29'] + $d)->assertSessionHasErrors('received_on');
        $this->post('/receipts', ['supplier_id' => null] + $d)->assertSessionHasErrors('supplier_id');
        $this->post('/receipts', ['type' => 'return'] + $d)->assertSessionHasErrors('destination_id');
        $this->post('/receipts', ['quantity' => []] + $d + ['same_invoice' => 1])->assertSessionHas('error');
        $this->assertSame(10.0, $this->stock()->balance($this->item()->id));
        // The bill is not needed, and two receipts without one are not taken for the same bill.
        foreach ([1, 2] as $_) {
            $this->post('/receipts', ['invoice_no' => null, 'bill_date' => null] + $d)->assertSessionHasNoErrors()->assertSessionHas('done')->assertSessionMissing('repeat');
        }
        $this->assertSame(20.0, $this->stock()->balance($this->item()->id));
    }

    public function test_cartons_become_pieces_and_actual_pieces_win(): void
    {
        $g = $this->item('ganga_jal');
        $post = fn ($c, $q) => $this->actingAs($this->manager)->post('/issues', ['issued_on' => '2026-12-28', 'destination_id' => $this->place()->id, 'cartons' => [$g->id => $c], 'quantity' => [$g->id => $q], 'do' => 'approve'])->assertSessionHas('done');
        $post(2, null);
        $post(2, 115);
        $this->assertSame([120.0, 115.0], \App\Models\IssueLine::orderBy('id')->pluck('quantity')->all());
    }

    public function test_joining_two_names_moves_the_entries(): void
    {
        $this->receive(5);
        [$a, $b] = [Person::create(['name_en' => 'Dikhit']), Person::create(['name_en' => 'Dixit'])];
        $i = $this->send(1);
        $i->update(['requested_by' => $a->id]);
        $this->actingAs($this->admin)->post('/lists/people/merge', ['from' => $a->id, 'to' => $b->id])->assertSessionHas('done');
        $this->assertSame($b->id, $i->fresh()->requested_by);
        $this->assertFalse($a->fresh()->is_active);
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/data/export')->assertRedirect('/login');
    }

    public function test_no_page_loads_anything_from_the_internet(): void
    {
        $this->receive(5);
        foreach (['/', '/issues/create', '/receipts/create', '/data', '/reports'] as $u) {
            $html = $this->actingAs($this->admin)->get($u)->getContent();
            preg_match_all('/(?:src|href|action)="(https?:)?\/\/([^\/"]+)/', $html, $m);
            $this->assertSame([], array_diff($m[2], [parse_url(config('app.url'), PHP_URL_HOST).':'.parse_url(config('app.url'), PHP_URL_PORT), 'localhost']));
        }
        $this->assertDoesNotMatchRegularExpression('/https?:\/\//', file_get_contents(public_path('app.css')).file_get_contents(public_path('app.js')));
    }
}
