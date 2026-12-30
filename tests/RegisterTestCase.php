<?php

namespace Tests;

use App\Models\Destination;
use App\Models\Department;
use App\Models\Item;
use App\Models\Role;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

abstract class RegisterTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $manager;

    protected User $worker;

    protected User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-28 10:00:00');
        $this->seed();
        // The step with a second person is off in a new system; most tests look at both halves of it.
        \App\Models\Setting::put('approval', '1');
        $make = fn ($r) => $this->person($r);
        [$this->manager, $this->worker, $this->viewer] = [$make('manager'), $make('operator'), $make('viewer')];
        $this->admin = tap(User::where('username', 'admin')->first())->update(['must_change_password' => false]);
    }

    /** A user with a standard role; every department unless some are named. */
    protected function person(string $role, ?array $departments = null, ?string $username = null): User
    {
        $u = User::create(['name' => ucfirst($username ?? $role), 'username' => $username ?? $role, 'role_id' => Role::named($role)->id, 'password' => $role === 'operator' ? '123456' : 'secret-pass', 'locale' => 'en']);
        $u->departments()->sync(Department::when($departments, fn ($q) => $q->whereIn('name_en', $departments))->pluck('id'));

        return $u;
    }

    protected function item(string $code = 'sari'): Item
    {
        return Item::where('code', $code)->firstOrFail();
    }

    protected function place(string $name = 'Lalitpur'): Destination
    {
        return Destination::where('name_en', $name)->firstOrFail();
    }

    protected function stock(): StockService
    {
        return app(StockService::class);
    }

    protected function receive(float $q, string $date = '2026-12-01', string $code = 'sari')
    {
        return $this->stock()->createReceipt(['received_on' => $date, 'type' => 'purchase'], [['item_id' => $this->item($code)->id, 'quantity' => $q]]);
    }

    protected function send(float $q, string $date = '2026-12-10', string $code = 'sari')
    {
        return $this->stock()->saveIssue(null, ['issued_on' => $date, 'destination_id' => $this->place()->id], [['item_id' => $this->item($code)->id, 'quantity' => $q]], true);
    }
}
