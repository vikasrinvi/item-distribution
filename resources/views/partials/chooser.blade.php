{{-- Steps 1 to 3 of an entry: year, department, items. $years, $departments: [id => [name, items by category]] --}}
<section class="sheet" data-chooser hidden>
  <h2>{{ __('1. Financial year') }}</h2>
  <div class="chips years" role="group" aria-label="{{ __('Financial year') }}">@foreach($years as $y)<button type="button" data-year="{{ $y['name'] }}" data-min="{{ $y['from'] }}" data-max="{{ $y['to'] }}" aria-pressed="false" @disabled($y['closed'])>{{ $y['name'] }}@if($y['closed']) ({{ __('Closed') }})@endif</button>@endforeach</div>
  <input type="hidden" name="year" value="{{ old('year') }}" disabled><input type="hidden" name="department_id" value="{{ old('department_id', $department ?? '') }}" disabled>
  <h2>{{ __('2. Department') }}</h2>
  <input type="search" class="anyitem" data-anyitem autocomplete="off" placeholder="{{ __('Find an item in any department') }}" aria-label="{{ __('Find an item in any department') }}">
  <div class="cats" role="group" aria-label="{{ __('Department') }}">@foreach($departments as $d => [$name, $kinds])<button type="button" data-cat="{{ $d }}" aria-pressed="false">{{ $name }}</button>@endforeach</div>
  <div data-items hidden><h2>{{ __('3. Items') }}</h2>
  @foreach($departments as $d => [$name, $kinds])<div data-dep="{{ $d }}" hidden>@foreach($kinds as $items)<h3>{{ $items->first()->category->name }}</h3><div class="chips">@foreach($items as $i)<button type="button" data-of="{{ $d }}" data-pick="{{ $i->id }}" data-find="{{ $i->seek() }}" aria-pressed="false">{{ $i->name }}</button>@endforeach</div>@endforeach</div>@endforeach
  <p class="empty" data-noitem hidden>{{ __('Nothing found. Try another word.') }}</p>
  <p class="hint">{{ __('You can choose several items, also from another department.') }}</p></div>
</section>
