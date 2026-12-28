<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Role extends Model
{
    use HasLocalName, LogsActivity;

    protected $fillable = ['key', 'name_en', 'name_hi', 'home', 'is_active'];

    protected $attributes = ['home' => 'office', 'is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    private ?array $granted = null;

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function isAdmin(): bool
    {
        return $this->key === 'admin';
    }

    /** @return string[] */
    public function permissions(): array
    {
        return $this->granted ??= $this->isAdmin() ? Permissions::all()
            : DB::table('role_permissions')->where('role_id', $this->id)->pluck('permission')->all();
    }

    public function grant(array $permissions): void
    {
        $new = array_values(array_intersect(Permissions::all(), $permissions));
        $old = $this->permissions();
        if (array_diff($new, $old) || array_diff($old, $new)) {
            DB::table('role_permissions')->where('role_id', $this->id)->delete();
            DB::table('role_permissions')->insert(array_map(fn ($p) => ['role_id' => $this->id, 'permission' => $p], $new));
            ActivityLog::record('updated', $this, ['new' => ['allowed' => implode(', ', array_diff($new, $old)), 'removed' => implode(', ', array_diff($old, $new))]]);
        }
        $this->granted = $new;
    }

    public static function named(string $key): self
    {
        return self::where('key', $key)->firstOrFail();
    }
}
