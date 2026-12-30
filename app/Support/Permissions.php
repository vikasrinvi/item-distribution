<?php

namespace App\Support;

/** The full list of permissions. Roles are built from these on the Roles screen. */
class Permissions
{
    /** group => [permission => label] */
    public const GROUPS = [
        'Transactions' => [
            'receipts.view' => 'See all goods received',
            'receipts.create' => 'Enter goods received',
            'receipts.cancel' => 'Correct or cancel goods received',
            'issues.view' => 'See all goods sent',
            'issues.create' => 'Enter goods sent',
            'issues.approve' => 'Approve, send back, correct or cancel goods sent',
            'stock.view' => 'See stock',
            'stock.count' => 'Enter a stock count',
            'stock.approve' => 'Approve a stock count',
        ],
        'Dispatch' => [
            'dispatch.view' => 'See dispatches',
            'dispatch.manage' => 'Dispatch goods and mark them delivered',
            'masters.dispatch' => 'Change destinations, vehicles and drivers',
        ],
        'Master data' => [
            'masters.items' => 'Change items and categories',
            'masters.people' => 'Change suppliers and people',
            'masters.departments' => 'Change departments and their items',
            'masters.rates' => 'Change item prices and close years',
        ],
        'Reports' => [
            'reports.view' => 'See reports',
            'reports.build' => 'Build and save reports',
            'reports.share' => 'Share saved reports with everyone',
            'values.view' => 'See prices and donation values',
            'data.export' => 'Export to Excel and PDF',
        ],
        'Administration' => [
            'data.all' => 'See every department',
            'data.import' => 'Import data',
            'data.backup' => 'Make and download backups',
            'users.manage' => 'Add and change users',
            'roles.manage' => 'Add and change roles',
            'activity.view' => 'See the activity log',
            'settings.manage' => 'Change settings',
        ],
    ];

    /** Wording and choice follow the approval step: [permission => label] of a group, without those that have no use now. */
    public static function shown(string $group): array
    {
        $all = self::GROUPS[$group];
        if (! \App\Models\Setting::approval()) {
            unset($all['stock.approve']);
            isset($all['issues.approve']) && $all['issues.approve'] = 'Correct or cancel goods sent';
        }

        return $all;
    }

    /** Roles made on a new system. The admin role always has every permission. */
    public const ROLES = [
        'admin' => ['Admin', 'एडमिन', 'office', '*'],
        'manager' => ['Manager', 'मैनेजर', 'office', [
            'receipts.view', 'receipts.create', 'receipts.cancel', 'issues.view', 'issues.create', 'issues.approve', 'stock.view', 'stock.count', 'stock.approve',
            'dispatch.view', 'dispatch.manage', 'masters.dispatch', 'masters.items', 'masters.people', 'reports.view', 'reports.build', 'values.view', 'data.export',
        ]],
        'store_keeper' => ['Store keeper', 'स्टोर कीपर', 'office', ['receipts.view', 'receipts.create', 'issues.view', 'issues.create', 'stock.view', 'stock.count', 'dispatch.view', 'reports.view', 'data.export']],
        'dispatcher' => ['Dispatch officer', 'डिस्पैच अधिकारी', 'office', ['issues.view', 'stock.view', 'dispatch.view', 'dispatch.manage', 'masters.dispatch', 'reports.view', 'data.export']],
        'operator' => ['Factory worker', 'फैक्ट्री कर्मचारी', 'worker', ['receipts.create', 'issues.create', 'stock.view']],
        'viewer' => ['Can only view', 'सिर्फ देख सकते हैं', 'office', ['receipts.view', 'issues.view', 'stock.view', 'dispatch.view', 'reports.view', 'reports.build', 'values.view', 'data.export']],
    ];

    public static function all(): array
    {
        return array_merge(...array_values(array_map('array_keys', self::GROUPS)));
    }

    public static function defaults(string $key): array
    {
        return self::ROLES[$key][3] === '*' ? self::all() : self::ROLES[$key][3];
    }
}
