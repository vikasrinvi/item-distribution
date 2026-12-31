<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Department extends Model
{
    use HasLocalName, LogsActivity;

    use Concerns\HasPhotos;

    protected $fillable = ['name_en', 'name_hi', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function items()
    {
        return $this->belongsToMany(Item::class);
    }

    public function users()
    {
        return $this->belongsToMany(User::class);
    }

    /**
     * The department of one line: that of the entry when the item belongs to it, otherwise the item's own.
     * One entry may hold goods of several departments.
     */
    public static function ofLine(): \Closure
    {
        $of = DB::table('department_item')->orderBy('department_id')->get()->groupBy('item_id')->map(fn ($r) => $r->pluck('department_id')->all())->all();

        return fn ($item, $entry) => in_array($entry, $of[$item] ?? [$entry]) ? $entry : $of[$item][0];
    }

    /** Keeps the lines (l) of entries (d) that belong to these departments, by the same rule. */
    public static function keepLines($q, array $ids): void
    {
        $first = DB::table('department_item')->selectRaw('item_id, min(department_id) as f')->groupBy('item_id')->get()->whereIn('f', $ids)->pluck('item_id');
        $own = fn ($q) => $q->from('department_item as z')->whereColumn('z.department_id', 'd.department_id')->whereColumn('z.item_id', 'l.item_id');
        $q->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereIn('d.department_id', $ids)->where(fn ($q) => $q->whereExists($own)->orWhereNotIn('l.item_id', DB::table('department_item')->select('item_id'))))
            ->orWhere(fn ($q) => $q->whereNotExists($own)->whereIn('l.item_id', $first)));
    }

    /** Gives a department to entries that have none, from the items on them. */
    public static function fillEntries(): void
    {
        foreach (['issue', 'receipt'] as $doc) {
            foreach (self::pluck('id') as $d) {
                DB::table($doc.'s')->whereNull('department_id')->whereIn('id', DB::table($doc.'_lines as l')->join('department_item as di', 'di.item_id', '=', 'l.item_id')
                    ->where('di.department_id', $d)->select("l.{$doc}_id"))->update(['department_id' => $d]);
            }
        }
    }
}
