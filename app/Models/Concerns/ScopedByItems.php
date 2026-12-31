<?php

namespace App\Models\Concerns;

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Goods received and goods sent are visible to a user through the items on them. */
trait ScopedByItems
{
    /** At least one item belongs to the user. */
    public function scopeVisibleTo($q, ?User $u)
    {
        $ids = $u?->itemIds();

        return $ids === null ? $q : $q->whereHas('lines', fn ($l) => $l->whereIn('item_id', $ids));
    }

    /** Every item belongs to the user, which is needed to approve, cancel or change. */
    public function whollyWithin(User $u): bool
    {
        $ids = $u->itemIds();

        return $ids === null || ! $this->lines()->whereNotIn('item_id', $ids)->exists();
    }

    public function partlyWithin(User $u): bool
    {
        $ids = $u->itemIds();

        return $ids === null || $this->lines()->whereIn('item_id', $ids)->exists();
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /** Every department with goods on this entry. */
    public function departmentNames(): string
    {
        $of = Department::ofLine();
        $ids = $this->lines->map(fn ($l) => $of($l->item_id, $this->department_id))->filter()->unique();

        return Department::whereIn('id', $ids)->orderBy('id')->get()->pluck('name')->join(', ');
    }

    /** The department is the one the first item belongs to; the user's own departments come first. */
    public static function departmentFor(array $lines, ?User $u): ?int
    {
        $of = DB::table('department_item')->where('item_id', $lines[0]['item_id'] ?? 0)->orderBy('department_id')->pluck('department_id');
        $own = $u ? $u->departments()->pluck('departments.id') : collect();

        return $of->first(fn ($d) => $own->contains($d)) ?? $of->first();
    }
}
