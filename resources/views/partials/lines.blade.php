{{ $doc->lines->map(fn ($l) => $l->item->name.' '.\App\Support\Fmt::qty($l->quantity))->join(', ') }}
