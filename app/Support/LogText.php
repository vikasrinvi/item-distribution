<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Destination;
use App\Models\Driver;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemPriceLog;
use App\Models\Person;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;

/** Writes the change logs in words instead of column names and ids. */
class LogText
{
    private const LABELS = [
        'name_en' => 'Name in English', 'name_hi' => 'Name in Hindi', 'category_id' => 'Category', 'unit' => 'Unit', 'pack_size' => 'Pieces in a carton', 'mrp' => 'MRP', 'minimum_stock' => 'Minimum stock',
        'sort_order' => 'Order in lists', 'is_stock_tracked' => 'Keep stock of this item', 'is_active' => 'In use', 'departments' => 'Departments', 'items' => 'Items', 'received_on' => 'Date', 'issued_on' => 'Date',
        'corrected_on' => 'Date', 'type' => 'Type', 'supplier_id' => 'Party / supplier', 'destination_id' => 'Destination', 'invoice_no' => 'Bill number', 'bill_date' => 'Bill date', 'remark' => 'Remark', 'status' => 'Status',
        'reason' => 'Reason', 'cancel_reason' => 'Reason', 'requested_by' => 'Requested by', 'received_by' => 'Received by', 'approved_by' => 'Reviewed by', 'created_by' => 'Entered by', 'cancelled_by' => 'Cancelled by',
        'gate_pass_no' => 'Gate pass number', 'department_id' => 'Department', 'vehicle_id' => 'Vehicle', 'driver_id' => 'Driver', 'dispatch_status' => 'Dispatch', 'dispatched_on' => 'Dispatched on', 'delivered_on' => 'Delivered on',
        'lines' => 'Items', 'item_id' => 'Item', 'system_quantity' => 'In the register', 'counted_quantity' => 'Counted', 'quantity' => 'Difference', 'contact' => 'Contact', 'mobile' => 'Mobile', 'designation' => 'Designation',
        'district' => 'District', 'details' => 'Type or details', 'role_id' => 'Role', 'name' => 'Name', 'username' => 'Username', 'closed_at' => 'Closed', 'reopen_reason' => 'Reason to reopen', 'photos' => 'Photos',
    ];

    private const MODELS = ['category_id' => ItemCategory::class, 'supplier_id' => Supplier::class, 'destination_id' => Destination::class, 'requested_by' => Person::class, 'received_by' => Person::class,
        'approved_by' => User::class, 'created_by' => User::class, 'cancelled_by' => User::class, 'department_id' => Department::class, 'vehicle_id' => Vehicle::class, 'driver_id' => Driver::class, 'item_id' => Item::class, 'role_id' => Role::class];

    /** Not worth reading: working columns that follow from the others. */
    private const SKIP = ['id', 'code', 'import_batch_id', 'approved_at', 'attachment', 'receipt_id', 'closed_by', 'locale'];

    private array $names = [];

    /** @return array<int, array{0: string, 1: ?string, 2: ?string}> [what, before, after] */
    public function changes(ActivityLog $l): array
    {
        $out = [];
        $c = $l->changes ?? [];
        foreach ($c['new'] ?? [] as $k => $v) {
            $old = $c['old'][$k] ?? null;
            if (in_array($k, self::SKIP, true) || (($v === null || $v === '') && ($old === null || $old === ''))) {
                continue;
            }
            $out[] = [isset(self::LABELS[$k]) ? __(self::LABELS[$k]) : (string) $k, $this->value($k, $old), $this->value($k, $v)];
        }

        return $out;
    }

    private function value(string $k, $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_array($v)) {
            return json_encode($v, JSON_UNESCAPED_UNICODE);
        }
        if (isset(self::MODELS[$k])) {
            return $this->names[$k][$v] ??= self::MODELS[$k]::find($v)?->name ?? "#$v";
        }

        return match (true) {
            str_starts_with($k, 'is_') || is_bool($v) => $v ? __('Yes') : __('No'),
            str_ends_with($k, '_on') || $k === 'bill_date' => Fmt::date($v),
            $k === 'status' => Fmt::status($v),
            $k === 'dispatch_status' => __("dispatch.$v"),
            $k === 'unit' => __("unit.$v"),
            $k === 'type' && in_array($v, \App\Models\Receipt::TYPES, true) => __("receipt.$v"),
            default => (string) $v,
        };
    }

    /** "400 from 01-04-2026", or with the last day as well. */
    public static function price(ItemPriceLog $l, string $w): string
    {
        if ($l->{"{$w}_rate"} === null) {
            return '';
        }
        $x = ['price' => Fmt::money($l->{"{$w}_rate"}), 'from' => Fmt::date($l->{"{$w}_from"})];

        return $l->{"{$w}_to"} ? __('Rs. :price from :from to :to', $x + ['to' => Fmt::date($l->{"{$w}_to"})]) : __('Rs. :price from :from', $x);
    }

    public static function record(?string $type): string
    {
        return match ($type) {
            'Item' => __('Item'), 'ItemCategory' => __('Category'), 'Receipt' => __('Goods received'), 'Issue' => __('Goods sent'), 'StockCorrection' => __('Stock count'), 'Supplier' => __('Party / supplier'), 'Destination' => __('Destination'),
            'Person' => __('Person'), 'Department' => __('Department'), 'Vehicle' => __('Vehicle'), 'Driver' => __('Driver'), 'User' => __('User'), 'Role' => __('Role'), 'FinancialYear' => __('Financial year'), 'Setting' => __('Settings'), default => (string) $type,
        };
    }
}
