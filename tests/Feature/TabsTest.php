<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\SavedReport;
use App\Models\Setting;
use App\Services\ReportBuilder;
use App\Services\StockService;
use App\Support\Tabs;
use Illuminate\Support\Facades\DB;
use Tests\RegisterTestCase;

/** Departments and categories are the tabs of the Excel sheet. */
class TabsTest extends RegisterTestCase
{
    public function test_every_tab_is_a_department_and_a_category_with_its_items(): void
    {
        $this->assertSame(array_column(Tabs::ALL, 0), Department::orderBy('id')->pluck('name_en')->all());
        $this->assertSame(array_column(Tabs::ALL, 0), ItemCategory::orderBy('sort_order')->pluck('name_en')->all());
        foreach (Tabs::ALL as [$en, , $codes]) {
            $this->assertEqualsCanonicalizing($codes, Department::where('name_en', $en)->first()->items()->pluck('code')->all());
            $this->assertEqualsCanonicalizing($codes, Item::whereRelation('category', 'name_en', $en)->pluck('code')->all());
        }
    }

    public function test_an_earlier_version_is_changed_over_with_its_entries_people_and_reports(): void
    {
        $this->actingAs($this->person('admin', null, 'boss'));
        $cat = fn ($n) => ItemCategory::firstOrCreate(['name_en' => $n], ['name_hi' => $n]);
        // The layout of version 3.1
        DB::table('department_user')->delete();
        DB::table('department_item')->delete();
        Department::query()->delete();
        Setting::where('key', 'departments_from_sheet')->delete();
        ItemCategory::where('name_en', 'Kambal')->update(['name_en' => 'Blankets']);
        ItemCategory::where('name_en', 'Mukesh items')->update(['name_en' => 'Medical']);
        Item::whereIn('code', ['note_book', 't_shirt', 'bag_425', 'bag_200_anurag', 'bag_200_trust'])->update(['category_id' => $cat('Gifts')->id]);
        Item::whereIn('code', ['ganga_jal', 'tiles', 'granite', 'dental_chair'])->update(['category_id' => $cat('Other goods')->id]);
        ItemCategory::whereIn('name_en', ['Ganga Jal', 'Anand note book items', 'Tiles detail', 'Anand tee shirt', 'Anand bag'])->delete();
        $scarf = Item::create(['name_en' => 'Scarf', 'name_hi' => 'मफलर', 'category_id' => $cat('Woolen clothes')->id]);
        $cup = Item::create(['name_en' => 'Cup', 'name_hi' => 'कप', 'category_id' => $cat('Gifts')->id]);
        $dep = [];
        foreach (['Clothes' => ['Plain clothes', 'Woolen clothes'], 'Blankets and medical' => ['Blankets', 'Medical'], 'Gifts and other goods' => ['Gifts', 'Other goods']] as $n => $cats) {
            $dep[$n] = Department::create(['name_en' => $n, 'name_hi' => $n]);
            $dep[$n]->items()->sync(Item::whereHas('category', fn ($q) => $q->whereIn('name_en', $cats))->pluck('id'));
        }
        $clothes = $this->person('manager', ['Clothes'], 'clothes');
        $gifts = $this->person('manager', ['Gifts and other goods'], 'gifts');
        $goods = app(StockService::class)->createReceipt(['received_on' => '2026-06-01', 'type' => 'opening', 'created_by' => auth()->id()], [['item_id' => $this->item('coat')->id, 'quantity' => 50], ['item_id' => $this->item('sari')->id, 'quantity' => 40]]);
        $this->assertSame($dep['Clothes']->id, (int) $goods->department_id);
        $saved = SavedReport::create(['user_id' => auth()->id(), 'name' => 'Old', 'config' => ['rows' => ['item'], 'measures' => ['received'], 'departments' => [$dep['Clothes']->id], 'categories' => [$cat('Other goods')->id]]]);
        $before = [$clothes->itemIds(), app(StockService::class)->balances()];

        Tabs::apply();

        $names = fn ($u) => $u->departments()->orderBy('departments.id')->pluck('name_en')->all();
        $this->assertSame([...array_column(Tabs::ALL, 0)], Department::whereIn('name_en', array_column(Tabs::ALL, 0))->orderBy('id')->pluck('name_en')->all());
        $this->assertFalse(Department::whereIn('name_en', ['Clothes', 'Blankets and medical'])->exists());
        $this->assertSame(['Cup'], Department::where('name_en', 'Gifts and other goods')->first()->items()->pluck('name_en')->all(), 'goods the sheet does not know keep their department');
        $this->assertSame('Woolen clothes', $scarf->departments()->value('name_en'));
        $this->assertSame(['Plain clothes', 'Woolen clothes'], $names($clothes));
        $clothes->forgetItems();
        $this->assertEqualsCanonicalizing($before[0], $clothes->itemIds());
        $this->assertNotContains('Mukesh items', $names($gifts), 'the dental chair must not open the medical goods');
        $this->assertContains('Anand bag', $names($gifts));
        $this->assertContains('Gifts and other goods', $names($gifts));
        $this->assertEquals($before[1], app(StockService::class)->balances());
        $this->assertSame('Woolen clothes', $goods->refresh()->department->name_en);
        $this->assertSame('Plain clothes, Woolen clothes', $goods->departmentNames());
        $c = $saved->refresh()->config;
        $this->assertSame(['Plain clothes', 'Woolen clothes'], Department::whereIn('id', $c['departments'])->orderBy('id')->pluck('name_en')->all());
        $this->assertSame(['Ganga Jal', 'Tiles detail', 'Mukesh items'], ItemCategory::whereIn('id', $c['categories'])->orderBy('sort_order')->pluck('name_en')->all());

        // The admin's later changes stay, also when the setup runs again
        Department::where('name_en', 'Kambal')->first()->update(['name_en' => 'Blanket store']);
        ItemCategory::where('name_en', 'Kambal')->first()->update(['name_en' => 'Warm blankets']);
        $n = [Department::count(), ItemCategory::count()];
        $this->seed();
        $this->assertSame($n, [Department::count(), ItemCategory::count()]);
    }

    public function test_a_line_counts_for_the_department_of_its_item(): void
    {
        $this->actingAs($this->person('admin', null, 'boss'));
        app(StockService::class)->createReceipt(['received_on' => '2026-06-01', 'type' => 'purchase', 'created_by' => auth()->id()], [['item_id' => $this->item('coat')->id, 'quantity' => 50], ['item_id' => $this->item('sari')->id, 'quantity' => 40]]);
        $id = fn ($n) => Department::where('name_en', $n)->value('id');
        $page = fn ($q) => $this->get('/report-builder?rows[]=department&measures[]=received'.$q)->assertOk();
        $page('')->assertSeeInOrder(['Plain clothes', '40', 'Woolen clothes', '50']);
        $page('&departments[]='.$id('Plain clothes'))->assertSee('40')->assertDontSee('>50<', false);
    }

    public function test_choice_lists_can_be_searched_by_both_languages_and_the_department(): void
    {
        $this->actingAs($this->person('admin', null, 'boss'));
        $this->get('/receipts')->assertOk()->assertSee('data-live', false)->assertSee('साड़ी')->assertSee('data-find="Coat कोट coat', false);
        $this->get('/issues/create')->assertOk()->assertSee('data-anyitem', false)->assertSeeInOrder(['Plain clothes', 'Woolen clothes', 'Ganga Jal', 'Anand note book items', 'Tiles detail', 'Anand tee shirt', 'Mukesh items', 'Kambal', 'Anand bag']);
    }

    public function test_entries_are_found_by_department_quantity_and_month(): void
    {
        $this->actingAs($this->person('admin', null, 'boss'));
        $this->receive(275, '2026-06-01', 'mask');
        $this->receive(80, '2026-07-02', 'sari');
        foreach (['mukesh' => true, 'मुकेश' => true, '275' => true, '06-2026' => true, '2026' => true, 'plain' => false, '07-2026' => false, '27' => false, '2025' => false] as $w => $found) {
            $r = $this->get('/receipts?text='.urlencode($w))->assertOk();
            $found ? $r->assertSee('<td>Mask</td>', false) : $r->assertDontSee('<td>Mask</td>', false);
        }
    }

    public function test_hindi_letters_with_a_dot_are_found_in_either_spelling(): void
    {
        $this->actingAs($this->person('admin', null, 'boss'));
        $this->receive(80, '2026-07-02', 'sari');
        foreach (["सा\u{095C}ी", "सा\u{0921}\u{093C}ी"] as $w) {
            $this->get('/receipts?text='.urlencode($w))->assertSee('<td>Sari</td>', false);
            $this->get('/find?q='.urlencode($w))->assertSee('Sari');
        }
    }
}
