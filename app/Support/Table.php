<?php

namespace App\Support;

/** One table of data that can be shown on screen, printed, or exported to Excel and PDF. */
class Table
{
    /** @var array<int, array{key: string, label: string, type: string}> */
    public array $columns = [];

    public array $rows = [];

    public array $notes = [];

    public function __construct(public string $title, public string $subtitle = '', public string $file = 'export')
    {
    }

    /** Types: text, qty, money, date. */
    public function column(string $key, string $label, string $type = 'text'): static
    {
        $this->columns[] = compact('key', 'label', 'type');

        return $this;
    }

    /** A row may carry _kind (group, total) and _url for the screen. */
    public function row(array $row): static
    {
        $this->rows[] = $row;

        return $this;
    }

    public static function show($value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match (true) {
            $type === 'qty' && is_numeric($value) => Fmt::qty($value),
            $type === 'money' && is_numeric($value) => Fmt::money($value),
            $type === 'date' => Fmt::date($value),
            default => (string) $value,
        };
    }
}
