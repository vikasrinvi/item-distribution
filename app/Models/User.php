<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    use LogsActivity;

    use Concerns\HasPhotos;

    protected $fillable = ['name', 'username', 'mobile', 'role_id', 'password', 'locale', 'must_change_password', 'is_active'];

    protected $attributes = ['locale' => 'hi', 'is_active' => true, 'must_change_password' => false];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed', 'must_change_password' => 'boolean', 'is_active' => 'boolean'];

    /** [ids] or [null] for all; kept for the length of one request. */
    private ?array $itemIds = null;

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function departments()
    {
        return $this->belongsToMany(Department::class);
    }

    public function items()
    {
        return $this->belongsToMany(Item::class);
    }

    public function isWorker(): bool
    {
        return $this->role?->home === 'worker';
    }

    public function isAdmin(): bool
    {
        return (bool) $this->role?->isAdmin();
    }

    public function allows(string $permission): bool
    {
        return $this->role && $this->role->is_active && in_array($permission, $this->role->permissions(), true);
    }

    /**
     * Items this user may see and use: the items of the user's departments, narrowed to the
     * items picked for the user when there are any. Null means every item.
     */
    public function itemIds(): ?array
    {
        if ($this->itemIds === null) {
            $ids = null;
            if (! $this->allows('data.all')) {
                $ids = DB::table('department_item as di')->join('department_user as du', 'du.department_id', '=', 'di.department_id')->join('departments as d', 'd.id', '=', 'di.department_id')
                    ->where('du.user_id', $this->id)->where('d.is_active', true)->distinct()->pluck('di.item_id')->map(fn ($i) => (int) $i)->all();
                if ($own = DB::table('item_user')->where('user_id', $this->id)->pluck('item_id')->map(fn ($i) => (int) $i)->all()) {
                    $ids = array_values(array_intersect($ids, $own));
                }
            }
            $this->itemIds = [$ids];
        }

        return $this->itemIds[0];
    }

    public function mayUse(int $itemId): bool
    {
        return $this->itemIds() === null || in_array($itemId, $this->itemIds(), true);
    }

    public function forgetItems(): void
    {
        $this->itemIds = null;
    }

    /** True when this user may hand out the role: nobody can give more than they have. */
    public function mayGive(Role $role): bool
    {
        return $this->isAdmin() || (! $role->isAdmin() && ! array_diff($role->permissions(), $this->role?->permissions() ?? []));
    }
}
