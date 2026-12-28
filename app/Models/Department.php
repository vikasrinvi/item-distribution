<?php

namespace App\Models;

use App\Models\Concerns\HasLocalName;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Department extends Model
{
    use HasLocalName, LogsActivity;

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
