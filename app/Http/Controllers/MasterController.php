<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Destination;
use App\Models\Driver;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Person;
use App\Models\Photo;
use App\Models\Supplier;
use App\Models\Vehicle;
use App\Services\Exporter;
use App\Services\Prices;
use App\Services\Import\Templates;
use App\Support\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** One screen for all master data and dispatch master lists. */
class MasterController extends Controller
{
    private const MODELS = ['items' => Item::class, 'categories' => ItemCategory::class, 'suppliers' => Supplier::class, 'destinations' => Destination::class, 'people' => Person::class, 'departments' => Department::class, 'vehicles' => Vehicle::class, 'drivers' => Driver::class];

    /** Where a merged row is used: table.column */
    private const USED = ['people' => ['issues.requested_by', 'issues.received_by'], 'destinations' => ['issues.destination_id', 'receipts.destination_id'], 'suppliers' => ['receipts.supplier_id'], 'vehicles' => ['issues.vehicle_id'], 'drivers' => ['issues.driver_id']];

    /** Lists shown together as tabs. */
    private const TABS = [['items', 'categories', 'departments', 'suppliers', 'people'], ['destinations', 'vehicles', 'drivers']];

    public static function permission(string $type): string
    {
        return match ($type) {
            'items', 'categories' => 'masters.items', 'suppliers', 'people' => 'masters.people', 'destinations', 'vehicles', 'drivers' => 'masters.dispatch', 'departments' => 'masters.departments', default => abort(404),
        };
    }

    public static function title(string $type): string
    {
        return match ($type) {
            'items' => __('Items'), 'categories' => __('Categories'), 'suppliers' => __('Suppliers'), 'destinations' => __('Destinations'), 'people' => __('People'),
            'departments' => __('Departments'), 'vehicles' => __('Vehicles'), 'drivers' => __('Drivers'),
        };
    }

    /** name => [label, input type, rules, options] */
    private function fields(string $type): array
    {
        $names = ['name_en' => [__('Name in English'), 'text', 'required|string|max:150'], 'name_hi' => [__('Name in Hindi'), 'text', 'nullable|string|max:150']];
        $active = ['is_active' => [__('In use'), 'check', 'boolean']];

        return match ($type) {
            'items' => $names + [
                'category_id' => [__('Category'), 'select', 'required|exists:item_categories,id', ItemCategory::orderBy('sort_order')->get()->pluck('name', 'id')->all()],
                'unit' => [__('Unit'), 'select', ['required', Rule::in(Item::UNITS)], ['piece' => __('unit.piece'), 'sqft' => __('unit.sqft')]],
                'pack_size' => [__('Pieces in a carton'), 'number', 'nullable|integer|min:2|max:100000'],
                'mrp' => [__('MRP'), 'number', 'nullable|numeric|min:0|max:99999999'],
                'minimum_stock' => [__('Minimum stock'), 'number', 'nullable|numeric|min:0|max:99999999'],
                'sort_order' => [__('Order in lists'), 'number', 'nullable|integer|min:0|max:9999'],
                'is_stock_tracked' => [__('Keep stock of this item'), 'check', 'boolean'],
                'departments' => [__('Departments'), 'many', 'required|array', $this->myDepartments()->pluck('name', 'id')->all()],
            ] + $active,
            'categories' => $names + ['sort_order' => [__('Order in lists'), 'number', 'nullable|integer|min:0|max:9999']] + $active,
            'suppliers' => $names + ['contact' => [__('Contact'), 'text', 'nullable|string|max:150']] + $active,
            'destinations' => $names + [
                'type' => [__('Type'), 'select', ['required', Rule::in(Destination::TYPES)], collect(Destination::TYPES)->mapWithKeys(fn ($t) => [$t => __("place.$t")])->all()],
                'district' => [__('District'), 'text', 'nullable|string|max:100'],
            ] + $active,
            'people' => $names + ['mobile' => [__('Mobile'), 'text', 'nullable|string|max:20'], 'designation' => [__('Designation'), 'text', 'nullable|string|max:100']] + $active,
            'departments' => $names + ['items' => [__('Items'), 'many', 'nullable|array', Item::orderBy('category_id')->orderBy('sort_order')->get()->pluck('name', 'id')->all()]] + $active,
            'vehicles' => ['name_en' => [__('Vehicle number'), 'text', 'required|string|max:150'], 'details' => [__('Type or details'), 'text', 'nullable|string|max:150']] + $active,
            'drivers' => $names + ['mobile' => [__('Mobile'), 'text', 'nullable|string|max:20']] + $active,
            default => abort(404),
        };
    }

    private function myDepartments()
    {
        $me = auth()->user();

        return Department::active()->when(! $me->allows('data.all'), fn ($q) => $q->whereIn('id', $me->departments()->pluck('departments.id')))->get();
    }

    /** The model of the list, after checking that the user may work with it. */
    private function model(string $type): string
    {
        $me = auth()->user();
        abort_unless($me->allows(self::permission($type)), 403);
        // Departments decide who sees which goods, so only a person who sees everything may change them.
        abort_if($type === 'departments' && ! $me->allows('data.all'), 403, __('Changing departments also needs the permission "See every department".'));

        return self::MODELS[$type];
    }

    /** Ids in a shared list that the goods or entries of another department use; changing those needs sight of every department. */
    public static function usedElsewhere(string $type): array
    {
        $mine = auth()->user()?->itemIds();
        if ($mine === null) {
            return [];
        }
        if ($type === 'categories') {
            return Item::whereNotIn('id', $mine)->distinct()->pluck('category_id')->map(fn ($i) => (int) $i)->all();
        }
        $ids = collect();
        foreach (self::USED[$type] ?? [] as $u) {
            [$t, $c] = explode('.', $u);
            $lines = ['issues' => ['issue_lines', 'issue_id'], 'receipts' => ['receipt_lines', 'receipt_id']][$t];
            $ids = $ids->merge(DB::table($t)->join("$lines[0] as l", "l.$lines[1]", '=', "$t.id")->whereNotIn('l.item_id', $mine)->whereNotNull("$t.$c")->distinct()->pluck("$t.$c"));
        }

        return $ids->map(fn ($i) => (int) $i)->unique()->values()->all();
    }

    private function find(string $type, int $id)
    {
        $row = $this->model($type)::findOrFail($id);
        abort_if($type === 'items' && ! auth()->user()->mayUse($id), 403);
        abort_if(in_array($id, self::usedElsewhere($type), true), 403, __('Another department also uses this name. Ask the admin to change it.'));

        return $row;
    }

    public function index(Request $request, string $type, Exporter $exporter)
    {
        $model = $this->model($type);
        $q = $model::query()->when($request->input('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('name_en', 'like', "%$s%")->orWhere('name_hi', 'like', "%$s%")));
        $type === 'items' && $q->visibleTo($request->user());
        $rows = $q->with('photos')->get();
        if ($format = $request->input('format')) {
            return $exporter->respond(self::export($type, $rows), $format) ?? abort(404);
        }
        $rows = $type === 'items' ? $rows->load('category', 'departments')->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]) : ($type === 'categories' ? $rows->sortBy('sort_order') : $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE));

        return view('masters.index', ['type' => $type, 'title' => self::title($type), 'types' => array_values(array_filter(collect(self::TABS)->first(fn ($g) => in_array($type, $g, true)), fn ($t) => $request->user()->allows(self::permission($t)) && ($t !== 'departments' || $request->user()->allows('data.all')))), 'rows' => $rows, 'fields' => $this->fields($type), 'mergeable' => isset(self::USED[$type]), 'locked' => array_flip(self::usedElsewhere($type))]);
    }

    /** Same headings as the import sheets where one exists. */
    public static function export(string $type, $rows): Table
    {
        if (! in_array($type, Templates::TYPES, true)) {
            $t = (new Table(self::title($type), '', $type))->column('name_en', __('Name in English'))->column('name_hi', __('Name in Hindi'));
            $type === 'departments' && $t->column('items', __('Items'));
            foreach ($rows as $r) {
                $t->row(['name_en' => $r->name_en, 'name_hi' => $r->name_hi, 'items' => $type === 'departments' ? $r->items->pluck('name')->join(', ') : null]);
            }

            return $t;
        }
        $t = Templates::table($type);
        if (! auth()->user()?->allows('values.view')) {
            $t->columns = array_values(array_filter($t->columns, fn ($c) => $c['key'] !== 'rate'));
        }
        $type === 'items' && $rows->load('category');
        $prices = new Prices;
        foreach ($rows as $r) {
            $row = $r->only(array_keys(Templates::fields($type)));
            if ($type === 'items') {
                $row = ['category' => $r->category->name, 'unit' => __('unit.'.$r->unit), 'is_stock_tracked' => $r->is_stock_tracked ? __('Yes') : __('No'), 'rate' => $prices->on($r->id, now()->toDateString())] + $row;
            }
            if ($type === 'destinations') {
                $row['type'] = __('place.'.$r->type);
            }
            $t->row($row);
        }

        return $t;
    }

    public function create(string $type)
    {
        return view('masters.form', ['type' => $type, 'title' => self::title($type), 'fields' => $this->fields($type), 'row' => new ($this->model($type))(['is_active' => true, 'is_stock_tracked' => true])]);
    }

    public function edit(string $type, int $id)
    {
        return view('masters.form', ['type' => $type, 'title' => self::title($type), 'fields' => $this->fields($type), 'row' => $this->find($type, $id)]);
    }

    public function store(Request $request, string $type)
    {
        $row = new ($this->model($type));
        Photo::check($request);
        $this->save($request, $type, $row);
        Photo::keep($request, $row);

        return redirect()->route('masters.index', $type)->with('done', __('Saved.'));
    }

    public function update(Request $request, string $type, int $id)
    {
        $this->save($request, $type, $this->find($type, $id));

        return redirect()->route('masters.index', $type)->with('done', __('Saved.'));
    }

    private function save(Request $request, string $type, $row): void
    {
        $data = $this->data($request, $type, $row);
        $many = array_intersect_key($data, ['departments' => 1, 'items' => 1]);
        $price = $type === 'items' && ! $row->exists && $request->user()->allows('masters.rates')
            ? $request->validate(['price' => 'nullable|numeric|min:0|max:99999999', 'price_from' => 'nullable|required_with:price|date|after:2000-01-01'], [], ['price' => __('Price (Rs.)'), 'price_from' => __('Price from')]) : [];
        DB::transaction(function () use ($row, $data, $many, $type, $price) {
            $row->fill(array_diff_key($data, $many))->save();
            if (isset($price['price'])) {
                Prices::set($row->id, (float) $price['price'], $price['price_from']);
            }
            foreach ($many + ($type === 'departments' ? ['items' => []] : []) as $rel => $ids) {
                // Departments the user cannot see keep the item.
                $hidden = $rel === 'departments' ? $row->departments()->pluck('departments.id')->diff($this->myDepartments()->pluck('id'))->all() : [];
                $changed = $row->$rel()->sync([...array_map('intval', $ids ?? []), ...$hidden]);
                if (array_filter($changed)) {
                    ActivityLog::record('updated', $row, ['new' => [$rel => $row->$rel()->pluck('name_en')->join(', ')]]);
                }
            }
        });
    }

    private function data(Request $request, string $type, $row = null): array
    {
        $fields = $this->fields($type);
        $rules = array_map(fn ($f) => $f[2], $fields);
        foreach ($fields as $k => $f) {
            $f[1] === 'many' && $rules["$k.*"] = ['integer', Rule::in(array_keys($f[3]))];
        }
        $rules['name_en'] = ['required', 'string', $type === 'categories' ? 'max:100' : 'max:150', Rule::unique((new ($this->model($type)))->getTable(), 'name_en')->ignore($row?->id)];
        $data = $request->validate($rules, [], array_map(fn ($f) => $f[0], $fields));
        foreach ($fields as $k => $f) {
            $f[1] === 'check' && $data[$k] = $request->boolean($k);
        }
        if (array_key_exists('sort_order', $data)) {
            $data['sort_order'] ??= 0;
        }

        return $data;
    }

    /** Move everything from one spelling to the other, then switch the old one off. */
    public function merge(Request $request, string $type)
    {
        $model = $this->model($type);
        abort_unless(isset(self::USED[$type]), 404);
        $table = (new $model)->getTable();
        $data = $request->validate(['from' => "required|different:to|exists:$table,id", 'to' => "required|exists:$table,id"]);
        [$from, $to] = [$model::findOrFail($data['from']), $model::findOrFail($data['to'])];
        abort_if(in_array($from->id, self::usedElsewhere($type), true), 403, __('Another department also uses this name. Ask the admin to change it.'));
        DB::transaction(function () use ($type, $from, $to) {
            foreach (self::USED[$type] as $u) {
                [$t, $c] = explode('.', $u);
                DB::table($t)->where($c, $from->id)->update([$c => $to->id]);
            }
            Photo::where(['owner_type' => $type, 'owner_id' => $from->id])->update(['owner_id' => $to->id]);
            $from->update(['is_active' => false]);
            ActivityLog::record('merged', $to, ['new' => ['from' => $from->name_en, 'into' => $to->name_en]]);
        });

        return back()->with('done', __(':from is now :to in every entry.', ['from' => $from->name, 'to' => $to->name]));
    }
}
