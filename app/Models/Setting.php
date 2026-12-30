<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::query()->whereKey($key)->value('value') ?? $default;
    }

    private static ?bool $approval = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::$approval = null);
    }

    /** Must a second person approve goods sent and stock counts? Off until it is switched on in Settings. */
    public static function approval(): bool
    {
        return self::$approval ??= self::get('approval') === '1';
    }

    public static function put(string $key, ?string $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function organisation(): string
    {
        $en = self::get('organisation_en', '');

        return app()->getLocale() === 'hi' ? (self::get('organisation_hi') ?: $en) : $en;
    }
}
