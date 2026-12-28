<?php

namespace App\Http\Controllers;

use App\Exceptions\RegisterException;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Item;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', ['users' => User::with('role', 'departments')->withCount('items')->orderByDesc('is_active')->orderBy('role_id')->orderBy('name')->get()]);
    }

    public function create(Request $request)
    {
        return $this->form($request, new User(['locale' => 'hi', 'is_active' => true, 'role_id' => Role::where('key', 'operator')->value('id')]));
    }

    public function edit(Request $request, User $user)
    {
        return $this->form($request, $user);
    }

    private function form(Request $request, User $user)
    {
        $this->mayChange($request->user(), $user);

        return view('users.form', ['user' => $user, 'roles' => Role::where('is_active', true)->orderBy('id')->get()->filter(fn ($r) => $request->user()->mayGive($r)),
            'departments' => Department::with(['items' => fn ($q) => $q->orderBy('category_id')->orderBy('sort_order')])->active()->get()->filter(fn ($d) => $this->mine($request->user())->contains($d->id))]);
    }

    /** Departments the acting user may hand out: their own, or all. */
    private function mine(User $me)
    {
        return $me->allows('data.all') ? Department::pluck('id') : $me->departments()->pluck('departments.id');
    }

    private function mayChange(User $me, User $user): void
    {
        abort_if($user->exists && $user->role && ! $me->mayGive($user->role), 403);
    }

    public function store(Request $request)
    {
        $this->save($request, new User);

        return redirect()->route('users.index')->with('done', __('Saved.'));
    }

    public function update(Request $request, User $user)
    {
        $this->mayChange($request->user(), $user);
        $this->save($request, $user);

        return redirect()->route('users.index')->with('done', __('Saved.'));
    }

    private function save(Request $request, User $user): void
    {
        $me = $request->user();
        $role = Role::find($request->input('role_id'));
        if (! $role || ! $me->mayGive($role)) {
            throw ValidationException::withMessages(['role_id' => __('Choose a role from the list.')]);
        }
        $worker = $role->home === 'worker';
        // Changing between worker and office needs a new secret, because one uses a PIN and the other a password.
        $need = ! $user->exists || $user->isWorker() !== $worker ? 'required' : 'nullable';
        $seesAll = in_array('data.all', $role->permissions(), true);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users')->ignore($user->id)],
            'mobile' => 'nullable|string|max:20',
            'locale' => 'required|in:en,hi',
            'password' => $worker ? [$need, 'digits:6'] : [$need, 'string', 'min:8'],
            'departments' => [$seesAll ? 'nullable' : 'required', 'array'],
            'departments.*' => ['integer', Rule::in($this->mine($me)->all())],
            'items' => 'nullable|array', 'items.*' => 'integer|exists:items,id',
        ], ['departments.required' => __('Choose at least one department.')], ['password' => $worker ? __('PIN') : __('Password')]);

        $active = $request->boolean('is_active');
        if ($user->exists && $user->isAdmin() && $user->is_active && (! $role->isAdmin() || ! $active)
            && User::whereHas('role', fn ($q) => $q->where('key', 'admin'))->where('is_active', true)->count() === 1) {
            throw new RegisterException(__('At least one admin must stay in use.'));
        }
        $departments = array_map('intval', $data['departments'] ?? []);
        $possible = DB::table('department_item')->whereIn('department_id', $departments)->pluck('item_id')->unique();
        $items = $request->input('all_items', '1') === '1' ? collect() : $possible->intersect(array_map('intval', $data['items'] ?? []));
        if ($request->input('all_items', '1') === '0' && $items->isEmpty() && ! $seesAll) {
            throw ValidationException::withMessages(['items' => __('Choose at least one item, or allow all items of the departments.')]);
        }
        // Departments the acting user cannot see stay as they were.
        $hidden = $user->exists ? $user->departments()->pluck('departments.id')->diff($this->mine($me)) : collect();

        DB::transaction(function () use ($user, $me, $role, $data, $active, $worker, $departments, $items, $hidden) {
            $new = ! $user->exists;
            $user->fill(['name' => $data['name'], 'username' => $data['username'], 'mobile' => $data['mobile'] ?? null, 'locale' => $data['locale'], 'role_id' => $role->id, 'is_active' => $active]);
            if (! empty($data['password'])) {
                $user->password = $data['password'];
                if ($new || $user->id !== $me->id) {
                    $user->must_change_password = ! $worker;
                }
            }
            $user->save();
            $user->setRelation('role', $role);
            $d = $user->departments()->sync($hidden->merge($departments)->all());
            $i = $user->items()->sync($items->all());
            $user->forgetItems();
            if (array_filter($d) || array_filter($i)) {
                ActivityLog::record('updated', $user, ['new' => ['departments' => $user->departments()->pluck('name_en')->join(', '), 'items' => $user->items()->pluck('name_en')->join(', ') ?: 'all of the departments']]);
            }
        });
    }
}
