<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * The guide inside the system. The texts are in resources/help/en.php and hi.php: topic => [title, why, steps, notes].
 * A button or menu name is written {Like this} and is shown exactly as it reads on the screen.
 */
class Help
{
    /** topic => [permission needed (null = everyone), page it explains, words shown on its button] */
    private const TOPICS = [
        'start' => [null, null], 'login' => [null, null],
        'received' => ['receipts.create', 'receipts.create'], 'donate' => [['receipts.create', 'issues.create'], 'bulk.show:donate'], 'grid' => [['receipts.create', 'issues.create'], 'bulk.show:add'], 'photos' => [null, null], 'vr' => [null, 'find'],
        'sent' => ['issues.create', 'issues.create'], 'review' => ['issues.approve', 'issues.index'], 'dispatch' => ['dispatch.view', 'dispatch.index'],
        'mistakes' => [null, 'mine'], 'search' => [null, null], 'stock' => ['stock.view', 'stock.index'], 'count' => ['stock.count', 'corrections.index'],
        'assistant' => [null, 'chat'], 'dashboard' => ['reports.view', 'dashboard'], 'reports' => ['reports.view', 'reports'], 'sheet' => ['reports.view', 'reports.sheet'],
        'lists' => [['masters.items', 'masters.people', 'masters.dispatch', 'masters.departments'], null], 'rates' => ['masters.rates', 'prices.index'],
        'users' => ['users.manage', 'users.index'], 'log' => ['activity.view', 'activity'], 'data' => [['data.import', 'data.backup'], 'data.index'], 'messages' => [null, null],
    ];

    /** Which topic explains which screen; the first match counts. */
    private const SCREENS = [
        'receipts.edit' => 'mistakes', 'issues.correct*' => 'mistakes', 'receipts.*' => 'received', 'issues.create' => 'sent', 'issues.edit' => 'sent', 'issues.*' => 'review', 'dispatch.*' => 'dispatch', 'corrections.*' => 'count',
        'dashboard' => 'dashboard', 'stock.show' => 'reports', 'stock.*' => 'stock', 'reports.sheet' => 'sheet', 'reports' => 'reports', 'builder*' => 'reports', 'masters.*' => 'lists', 'prices.*' => 'rates', 'years.*' => 'rates',
        'users.*' => 'users', 'roles.*' => 'users', 'activity' => 'log', 'data.*' => 'data', 'settings.*' => 'data', 'mine' => 'mistakes', 'find' => 'vr', 'chat*' => 'assistant', 'password.*' => 'login',
    ];

    /** @return array<string, array{title: string, why: string, steps: array, notes: array, url: ?string}> */
    public static function topics(?User $u, ?string $lang = null): array
    {
        $lang ??= app()->getLocale() === 'hi' ? 'hi' : 'en';
        $text = require resource_path("help/$lang.php");
        $approval = Setting::approval();
        $text = $approval ? array_replace_recursive($text, $text['with_approval']) : $text;
        $out = [];
        foreach (self::TOPICS as $key => [$need, $route]) {
            $may = fn (User $who) => $need === null || collect((array) $need)->contains(fn ($p) => $who->allows($p));
            if (($u && ! $may($u)) || ($key === 'review' && ! $approval)) {
                continue;
            }
            $me = auth()->user();
            $out[$key] = $text[$key] + ['steps' => [], 'notes' => [], 'url' => $route && $me && $may($me) && ! ($key === 'review' && ! $me->allows('issues.view')) ? self::url($route, $me) : null];
        }

        return $out;
    }

    /** "bulk.show:add" is the page of one kind, for those who may open it. */
    private static function url(string $route, User $me): ?string
    {
        [$name, $kind] = explode(':', $route) + [1 => null];

        return $kind === null ? route($name) : (\App\Http\Controllers\BulkController::allowed($me, $kind) ? route($name, $kind) : null);
    }

    public static function topicFor(): string
    {
        if (request()->routeIs('bulk.*')) {
            return request()->route('kind') === 'donate' ? 'donate' : 'grid';
        }
        foreach (self::SCREENS as $route => $topic) {
            if (request()->routeIs($route)) {
                return $topic === 'review' && ! Setting::approval() ? 'sent' : $topic;
            }
        }

        return 'start';
    }

    /** Safe HTML of one text, with the button names in bold. */
    public static function html(string $s): string
    {
        return preg_replace_callback('/\{([^}]+)\}/', fn ($m) => '<b>'.e(__(html_entity_decode($m[1], ENT_QUOTES))).'</b>', e($s));
    }

    /** Every button name used in a guide, for the tests. */
    public static function labels(string $lang): array
    {
        preg_match_all('/\{([^{}"]+)\}/', json_encode(require resource_path("help/$lang.php"), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $m);

        return array_values(array_unique($m[1]));
    }
}
