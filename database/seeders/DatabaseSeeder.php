<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Setting;
use App\Models\Role;
use App\Models\User;
use App\Services\Prices;
use App\Support\Tabs;
use Illuminate\Database\Seeder;

/** Safe to run again: it only adds what is missing. */
class DatabaseSeeder extends Seeder
{
    /** code, English, Hindi, rate from the SUMMARY tab, extra columns */
    private const ITEMS = [
        ['Plain clothes', 'सादे कपड़े', [
            ['pant_shirt', 'Pant & shirt', 'पैंट-शर्ट', 200], ['ladies_suit', 'Ladies suit', 'लेडीज़ सूट', 250], ['sari', 'Sari', 'साड़ी', 400],
            ['children_cloth', 'Children clothes', 'बच्चों के कपड़े', 350], ['sanitary_napkin', 'Sanitary napkin', 'सैनिटरी नैपकिन', null],
        ]],
        ['Woolen clothes', 'ऊनी कपड़े', [
            ['gents_woolen', 'Gents woolen', 'पुरुष ऊनी', 350], ['ladies_woolen', 'Ladies woolen', 'महिला ऊनी', 450], ['shawl', 'Shawl', 'शॉल', 250],
            ['coat', 'Coat', 'कोट', 475], ['children_woolen', 'Children woolen', 'बच्चों के ऊनी', 275],
        ]],
        ['Blankets', 'कंबल', [
            ['blanket_plain', 'Blanket', 'कंबल', 166], ['blanket_printed', 'Printed blanket', 'प्रिंटेड कंबल', 190],
        ]],
        ['Gifts', 'उपहार सामग्री', [
            ['note_book', 'Note book', 'नोटबुक', 2.6], ['t_shirt', 'T-shirt', 'टी-शर्ट', 70], ['bag_425', 'Bag, MRP 425', 'बैग, MRP 425', 410, ['mrp' => 425]],
            ['bag_200_anurag', 'Bag, MRP 200 (Anurag Sharma)', 'बैग, MRP 200 (अनुराग शर्मा)', 200, ['mrp' => 200]], ['bag_200_trust', 'Bag, MRP 200 (Trust)', 'बैग, MRP 200 (ट्रस्ट)', 200, ['mrp' => 200]],
        ]],
        ['Other goods', 'अन्य सामान', [
            ['ganga_jal', 'Ganga Jal 200 ml', 'गंगा जल 200 ml', 20, ['pack_size' => 60, 'is_stock_tracked' => false]],
            ['tiles', 'Tiles', 'टाइल्स', 40, ['unit' => 'sqft', 'is_stock_tracked' => false]], ['granite', 'Granite', 'ग्रेनाइट', 145, ['unit' => 'sqft', 'is_stock_tracked' => false]],
            ['dental_chair', 'Dental chair', 'डेंटल चेयर', 250000, ['is_stock_tracked' => false]],
        ]],
        ['Medical', 'चिकित्सा सामग्री', [
            ['ayush_kwath', 'Ayush Kwath 450 ml', 'आयुष क्वाथ 450 ml', null, ['pack_size' => 24, 'is_stock_tracked' => false]], ['mask', 'Mask', 'मास्क', null],
            ['oximeter', 'Oximeter', 'ऑक्सीमीटर', null], ['bpep', 'B-PEP machine', 'बी-पेप मशीन', null],
        ]],
    ];

    public function run(): void
    {
        ActivityLog::$enabled = false;
        $fy = FinancialYear::forDate(now());
        foreach (self::ITEMS as $c => [$en, $hi, $items]) {
            if (Item::whereIn('code', array_column($items, 0))->count() === count($items)) {
                continue; // all there; the category may have another name by now
            }
            $cat = ItemCategory::firstOrCreate(['name_en' => $en], ['name_hi' => $hi, 'sort_order' => $c + 1]);
            foreach ($items as $n => $i) {
                $item = Item::firstOrCreate(['code' => $i[0]], ['category_id' => $cat->id, 'name_en' => $i[1], 'name_hi' => $i[2], 'sort_order' => $n + 1] + ($i[4] ?? []));
                if ($i[3] !== null && ! $item->prices()->exists()) {
                    Prices::set($item->id, $i[3], $fy->starts_on->toDateString());
                }
            }
        }
        foreach (['Sansadiya Karyalay', 'Lalitpur', 'Mauranipur', 'Babina', 'Chirgaon', 'Manglam', 'Tehroli', 'Talbehat', 'Baruasagar'] as $d) {
            Destination::firstOrCreate(['name_en' => $d], \App\Services\Import\Names::placeInfo($d));
        }
        foreach (['organisation_en' => 'Pt. Vishwanath Sharma Dharmarth Trust, Jhansi', 'organisation_hi' => 'पं. विश्वनाथ शर्मा धर्मार्थ ट्रस्ट, झांसी', 'next_gate_pass' => '1'] as $k => $v) {
            Setting::firstOrCreate(['key' => $k], ['value' => $v]);
        }
        if (! User::exists()) {
            User::create(['name' => 'Admin', 'username' => 'admin', 'password' => 'admin123', 'role_id' => Role::named('admin')->id, 'locale' => 'en', 'must_change_password' => true]);
        }
        // Departments and categories are the tabs of the Excel sheet.
        $new = ! Department::exists();
        Tabs::apply();
        if ($new) {
            foreach (User::all()->filter(fn ($u) => $u->allows('data.all')) as $u) {
                $u->departments()->sync(Department::pluck('id'));
            }
            Department::fillEntries();
        }
        ActivityLog::$enabled = true;
    }
}
