<?php

namespace App\Models;

use App\Http\Controllers\MasterController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** A picture (or PDF) that belongs to an entry or to a name in one of the lists. */
class Photo extends Model
{
    public const TYPES = ['receipts' => Receipt::class, 'issues' => Issue::class, 'corrections' => StockCorrection::class, 'users' => User::class, 'items' => Item::class, 'categories' => ItemCategory::class,
        'departments' => Department::class, 'suppliers' => Supplier::class, 'people' => Person::class, 'destinations' => Destination::class, 'vehicles' => Vehicle::class, 'drivers' => Driver::class];

    public const MOST = 10;

    protected $fillable = ['owner_type', 'owner_id', 'path', 'name', 'created_by'];

    public static function typeOf($owner): string
    {
        return array_search($owner::class, self::TYPES, true);
    }

    public function owner()
    {
        return self::TYPES[$this->owner_type]::find($this->owner_id);
    }

    public function isPdf(): bool
    {
        return str_ends_with(strtolower($this->path), '.pdf');
    }

    /** Called before anything is saved, so a wrong file never leaves half an entry. */
    public static function check(Request $request): void
    {
        $request->validate(['photos' => 'nullable|array|max:'.self::MOST, 'photos.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:8192'],
            ['photos.max' => __('At most :n photos at a time.', ['n' => self::MOST]), 'photos.*.*' => __('Only photos (JPG, PNG, WebP) and PDF files up to 8 MB can be added.')]);
    }

    /** Stores the files once and gives them to every entry that was made together. */
    public static function keep(Request $request, $owners): int
    {
        $files = array_filter((array) $request->file('photos'));
        foreach ($files as $f) {
            $path = $f->store('attachments', 'local');
            foreach (is_iterable($owners) ? $owners : [$owners] as $o) {
                self::create(['owner_type' => self::typeOf($o), 'owner_id' => $o->id, 'path' => $path, 'name' => mb_substr($f->getClientOriginalName(), 0, 200), 'created_by' => $request->user()?->id]);
            }
        }

        return count($files);
    }

    public function remove(): void
    {
        $this->delete();
        // Entries made together share one file.
        if (! self::where('path', $this->path)->exists()) {
            Storage::disk('local')->delete($this->path);
        }
    }

    public static function maySee(User $u, string $type, $o): bool
    {
        return match ($type) {
            'receipts' => $o->created_by === $u->id || ($u->allows('receipts.view') && $o->partlyWithin($u)),
            'issues' => $o->created_by === $u->id || (($u->allows('issues.view') || $u->allows('dispatch.view')) && $o->partlyWithin($u)),
            'corrections' => $u->allows('stock.count') && $u->mayUse($o->item_id),
            'items' => $u->mayUse($o->id),
            'users' => $o->id === $u->id || $u->allows('users.manage'),
            default => ! $u->isWorker() || in_array($type, ['destinations', 'suppliers', 'categories', 'departments'], true),
        };
    }

    public static function mayChange(User $u, string $type, $o): bool
    {
        return match ($type) {
            'receipts' => $o->whollyWithin($u) && ($o->created_by === $u->id || $u->allows('receipts.cancel')),
            'issues' => $o->whollyWithin($u) && ($o->created_by === $u->id || $u->allows('issues.approve') || $u->allows('dispatch.manage')),
            'corrections' => $u->allows('stock.count') && $u->mayUse($o->item_id),
            'users' => $u->allows('users.manage'),
            default => $u->allows(MasterController::permission($type)) && ($type !== 'items' || $u->mayUse($o->id)) && ($type !== 'departments' || $u->allows('data.all')) && ! in_array($o->id, MasterController::usedElsewhere($type), true),
        };
    }

    /** Up to version 3.2 an entry of goods received had one file of its own. */
    public static function fromAttachments(): void
    {
        foreach (DB::table('receipts')->whereNotNull('attachment')->get(['id', 'attachment', 'created_by', 'created_at']) as $r) {
            $new = ['owner_type' => 'receipts', 'owner_id' => $r->id, 'path' => $r->attachment];
            DB::table('photos')->where($new)->exists() || DB::table('photos')->insert($new + ['created_by' => $r->created_by, 'created_at' => $r->created_at, 'updated_at' => $r->created_at]);
        }
    }
}
