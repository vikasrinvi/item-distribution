<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/** The tabs of the old Excel sheet: each is one department and one category, with the items found on it. */
class Tabs
{
    /** English, Hindi, item codes; in the order of the workbook. "Sheet1" and "Sheet2" are more bags. */
    public const ALL = [
        ['Plain clothes', 'सादे कपड़े', ['pant_shirt', 'ladies_suit', 'sari', 'children_cloth', 'sanitary_napkin']],
        ['Woolen clothes', 'ऊनी कपड़े', ['gents_woolen', 'ladies_woolen', 'shawl', 'coat', 'children_woolen']],
        ['Ganga Jal', 'गंगा जल', ['ganga_jal']],
        ['Anand note book items', 'आनंद नोटबुक सामान', ['note_book']],
        ['Tiles detail', 'टाइल्स विवरण', ['tiles', 'granite']],
        ['Anand tee shirt', 'आनंद टी-शर्ट', ['t_shirt']],
        // The dental chair is only on the SUMMARY tab; it is kept with the other medical goods.
        ['Mukesh items', 'मुकेश सामान', ['ayush_kwath', 'mask', 'oximeter', 'bpep', 'dental_chair']],
        ['Kambal', 'कंबल', ['blanket_plain', 'blanket_printed']],
        ['Anand bag', 'आनंद बैग', ['bag_425', 'bag_200_anurag', 'bag_200_trust']],
    ];

    /** Categories up to version 3.1 that hold exactly the goods of one tab. */
    private const RENAMED = ['Blankets' => 'Kambal', 'Medical' => 'Mukesh items'];

    private const DONE = 'departments_from_sheet';

    /**
     * Moves the items to the department and category of their tab. Entries, users and saved reports follow.
     * Runs once: what the admin changes afterwards stays.
     */
    public static function apply(): void
    {
        if (Setting::where('key', self::DONE)->exists() || ! Item::exists()) {
            return;
        }
        $log = ActivityLog::$enabled;
        ActivityLog::$enabled = false;
        try {
            DB::transaction(fn () => self::move());
        } finally {
            ActivityLog::$enabled = $log;
        }
    }

    private static function move(): void
    {
        $links = DB::table('department_item')->get();
        $oldDeps = Department::pluck('id');
        $oldCats = Item::pluck('category_id', 'id');
        // What each person sees now decides which of the new departments they get.
        $people = DB::table('department_user')->get()->groupBy('user_id')
            ->map(fn ($d) => $links->whereIn('department_id', $d->pluck('department_id'))->pluck('item_id')->unique());

        foreach (self::RENAMED as $from => $to) {
            $new = collect(self::ALL)->firstWhere(0, $to);
            ItemCategory::where('name_en', $to)->exists() || ItemCategory::where('name_en', $from)->update(['name_en' => $to, 'name_hi' => $new[1]]);
        }
        $deps = [];
        foreach (self::ALL as $n => [$en, $hi, $codes]) {
            $cat = ItemCategory::updateOrCreate(['name_en' => $en], ['name_hi' => $hi, 'sort_order' => $n + 1, 'is_active' => true]);
            // Always a new row, so the order is that of the workbook.
            $dep = Department::create(['name_en' => $en, 'name_hi' => $hi]);
            foreach (Item::whereIn('code', $codes)->get() as $i) {
                $i->update(['category_id' => $cat->id, 'sort_order' => array_search($i->code, $codes) + 1]);
            }
            // Items added by hand go along when their category is the tab.
            $items = Item::where('category_id', $cat->id)->pluck('id');
            DB::table('department_item')->whereIn('item_id', $items)->delete();
            $dep->items()->sync($items);
            $deps[$dep->id] = $items;
        }
        ItemCategory::whereNotIn('name_en', array_column(self::ALL, 0))->update(['sort_order' => 90]);

        $extra = Item::where('code', 'dental_chair')->value('id');
        foreach ($people as $user => $seen) {
            foreach ($deps as $d => $items) {
                // Nobody may see more goods than before, except the dental chair with the medical goods.
                $must = $items->reject(fn ($i) => $i === $extra);
                if ($must->isNotEmpty() && $must->diff($seen)->isEmpty()) {
                    DB::table('department_user')->insert(['user_id' => $user, 'department_id' => $d]);
                }
            }
        }
        foreach (['issue', 'receipt'] as $doc) {
            foreach ($deps as $d => $items) {
                $first = DB::table($doc.'_lines')->selectRaw('min(id)')->groupBy("{$doc}_id");
                DB::table($doc.'s')->where(fn ($q) => $q->whereNull('department_id')->orWhereIn('department_id', $oldDeps))
                    ->whereIn('id', DB::table($doc.'_lines')->whereIn('id', $first)->whereIn('item_id', $items)->select("{$doc}_id"))->update(['department_id' => $d]);
            }
        }
        // Saved reports that were limited to an old department or category keep the same goods.
        $now = DB::table('department_item')->get();
        foreach (DB::table('saved_reports')->get() as $r) {
            $c = json_decode($r->config, true) ?: [];
            if (! empty($c['departments'])) {
                $had = $links->whereIn('department_id', $c['departments'])->pluck('item_id');
                $c['departments'] = $now->whereIn('item_id', $had)->pluck('department_id')->unique()->values()->all();
            }
            if (! empty($c['categories'])) {
                $c['categories'] = Item::whereIn('id', $oldCats->filter(fn ($x) => in_array($x, $c['categories']))->keys())->pluck('category_id')->unique()->values()->all();
            }
            DB::table('saved_reports')->where('id', $r->id)->update(['config' => json_encode($c, JSON_UNESCAPED_UNICODE)]);
        }
        // Old ones go when nothing is left in them; any with goods of their own stay.
        foreach (Department::whereIn('id', $links->pluck('department_id')->unique())->doesntHave('items')->get() as $d) {
            if (! DB::table('issues')->where('department_id', $d->id)->exists() && ! DB::table('receipts')->where('department_id', $d->id)->exists()) {
                DB::table('department_user')->where('department_id', $d->id)->delete();
                $d->delete();
            }
        }
        ItemCategory::whereIn('id', $oldCats->unique())->doesntHave('items')->whereNotIn('name_en', array_column(self::ALL, 0))->delete();
        Setting::updateOrCreate(['key' => self::DONE], ['value' => '1']);
    }
}
