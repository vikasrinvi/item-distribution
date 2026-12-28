<?php

namespace App\Http\Controllers;

use App\Exceptions\RegisterException;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index()
    {
        return view('roles.index', ['roles' => Role::withCount(['users' => fn ($q) => $q->where('is_active', true)])->orderBy('id')->get()]);
    }

    public function create(Request $request)
    {
        $role = new Role;
        $copy = Role::find($request->input('copy'));

        return view('roles.form', ['role' => $role, 'granted' => $copy ? $copy->permissions() : []]);
    }

    public function edit(Request $request, Role $role)
    {
        return view('roles.form', ['role' => $role, 'granted' => $role->permissions()]);
    }

    public function store(Request $request)
    {
        $role = new Role;
        $this->save($request, $role);

        return redirect()->route('roles.index')->with('done', __('Saved.'));
    }

    public function update(Request $request, Role $role)
    {
        $this->save($request, $role);

        return redirect()->route('roles.index')->with('done', __('Saved.'));
    }

    private function save(Request $request, Role $role): void
    {
        $me = $request->user();
        if ($role->isAdmin()) {
            throw new RegisterException(__('The admin role always has every permission and cannot be changed.'));
        }
        // A person can only change roles that hold nothing beyond their own permissions, and never their own role.
        abort_if($role->exists && (! $me->mayGive($role) || (! $me->isAdmin() && $role->id === $me->role_id)), 403);
        $data = $request->validate(['name_en' => ['required', 'string', 'max:100', Rule::unique('roles')->ignore($role->id)], 'name_hi' => 'nullable|string|max:100', 'home' => 'required|in:office,worker',
            'permissions' => 'array', 'permissions.*' => ['string', Rule::in(Permissions::all())]]);
        $permissions = $data['permissions'] ?? [];
        abort_if(! $me->isAdmin() && array_diff($permissions, $me->role->permissions()), 403);
        if ($role->exists && $role->home !== $data['home'] && $role->users()->exists()) {
            throw new RegisterException(__('People already use this role, so its sign-in and home screen cannot change. Make a new role.'));
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($role, $data, $permissions) {
            $role->fill(['name_en' => $data['name_en'], 'name_hi' => $data['name_hi'] ?? null, 'home' => $data['home']])->save();
            $role->grant($permissions);
        });
    }
}
