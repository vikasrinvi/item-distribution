<?php

namespace App\Services\Import;

use App\Support\Table;

/** Column headings of the import sheets. Exports use the same headings, so an exported file can be corrected and imported again. */
class Templates
{
    public const TYPES = ['receipts', 'issues', 'items', 'destinations', 'people'];

    /** field => [English heading, column type, required] */
    private const COLUMNS = [
        'receipts' => ['date' => ['Date', 'date', true], 'item' => ['Item', 'text', true], 'quantity' => ['Quantity', 'qty', true], 'type' => ['Type', 'text', false], 'supplier' => ['Party / supplier', 'text', false], 'destination' => ['Returned from', 'text', false], 'invoice' => ['Bill number', 'text', false], 'bill_date' => ['Bill date', 'date', false], 'remark' => ['Remark', 'text', false]],
        'issues' => ['date' => ['Date', 'date', true], 'destination' => ['Destination', 'text', true], 'item' => ['Item', 'text', true], 'quantity' => ['Quantity', 'qty', true], 'requested_by' => ['Requested by', 'text', false], 'received_by' => ['Received by', 'text', false], 'remark' => ['Remark', 'text', false]],
        'items' => ['name_en' => ['Name in English', 'text', true], 'name_hi' => ['Name in Hindi', 'text', false], 'category' => ['Category', 'text', true], 'unit' => ['Unit', 'text', false], 'pack_size' => ['Pieces in a carton', 'qty', false], 'mrp' => ['MRP', 'money', false], 'is_stock_tracked' => ['Keep stock', 'text', false], 'minimum_stock' => ['Minimum stock', 'qty', false], 'rate' => ['Price today', 'money', false]],
        'destinations' => ['name_en' => ['Name in English', 'text', true], 'name_hi' => ['Name in Hindi', 'text', false], 'type' => ['Type', 'text', false], 'district' => ['District', 'text', false]],
        'people' => ['name_en' => ['Name in English', 'text', true], 'name_hi' => ['Name in Hindi', 'text', false], 'mobile' => ['Mobile', 'text', false], 'designation' => ['Designation', 'text', false]],
    ];

    /** Headings used by files made before version 2.2. */
    private const OLD = ['items' => ['rate' => 'Rate this year'], 'receipts' => ['supplier' => 'Supplier', 'invoice' => 'Invoice number']];

    public static function title(string $type): string
    {
        return match ($type) {
            'receipts' => __('Goods received'), 'issues' => __('Goods sent'), 'items' => __('Items'), 'destinations' => __('Destinations'), 'people' => __('People'),
        };
    }

    public static function fields(string $type): array
    {
        return self::COLUMNS[$type];
    }

    public static function table(string $type): Table
    {
        $t = new Table(self::title($type), '', $type);
        foreach (self::COLUMNS[$type] as $key => [$label, $kind]) {
            $t->column($key, __($label), $kind);
        }

        return $t;
    }

    /** Match a heading in either language to its field. */
    public static function fieldFor(string $type, string $heading): ?string
    {
        $h = self::norm($heading);
        foreach (self::COLUMNS[$type] as $key => [$label]) {
            foreach (['en', 'hi'] as $l) {
                if ($h === self::norm(__($label, [], $l)) || (isset(self::OLD[$type][$key]) && $h === self::norm(__(self::OLD[$type][$key], [], $l)))) {
                    return $key;
                }
            }
        }

        return null;
    }

    public static function norm(?string $s): string
    {
        return mb_strtolower(trim(preg_replace('/[\s*]+/u', ' ', (string) $s)));
    }
}
