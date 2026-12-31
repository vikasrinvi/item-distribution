<x-layout :title="__('Import and export')">
<div class="head"><h1>{{ __('Import and export') }}</h1></div>
<div class="stack">
@can('data.export')
<section class="sheet"><h2>{{ __('Export in the layout of your Excel sheet') }}</h2><p class="lead" style="margin:6px 0 14px">{{ __('The same tabs, headings and columns as "FREE CLOTH DISTRIBUTION GIFT DETAILS", filled from the register up to today. Totals and balances are Excel formulas.') }}</p>
<div class="row"><a class="btn main" href="{{ route('data.sheet') }}">{{ __('Download .xlsx') }}</a><a class="btn" href="{{ route('data.sheet', ['type' => 'xls']) }}">{{ __('Download .xls (older Excel)') }}</a></div></section>
<section class="sheet"><h2>{{ __('Export all data') }}</h2><p class="lead" style="margin:6px 0 14px">{{ __('Download everything in one Excel file, in the language now on the screen. Every list and report also has its own Excel and PDF buttons.') }}</p>
<a class="btn main" href="{{ route('data.export') }}">{{ __('Export all data to Excel') }}</a></section>
@endcan
@can('data.import')
<section class="sheet"><h2>{{ __('Import') }}</h2><p class="lead" style="margin:6px 0 14px">{{ __('You check every row before anything is saved. A backup is made first.') }}</p>
<form method="post" action="{{ route('data.upload') }}" enctype="multipart/form-data">@csrf
<div class="fields"><p><label for="type">{{ __('What is in the file?') }}</label><select id="type" name="type">@if(! $workbookDone && auth()->user()->can('data.all'))<option value="workbook">{{ __('Old distribution workbook (all tabs)') }}</option>@endif @foreach($types as $t)<option value="{{ $t }}" @selected(old('type') === $t)>{{ \App\Services\Import\Templates::title($t) }}</option>@endforeach</select></p>
<p><label for="file">{{ __('File') }} <span class="hint">.xls, .xlsx, .csv</span></label><input id="file" type="file" name="file" accept=".xls,.xlsx,.csv" required></p></div>
<button class="btn main" style="margin-top:16px">{{ __('Read the file') }}</button></form></section>
<section class="sheet"><h2>{{ __('Empty sheets to fill in') }}</h2><p class="lead" style="margin:6px 0 14px">{{ __('Fill one row for each item. Write dates as DD-MM-YYYY.') }}</p><div class="row">@foreach(\App\Services\Import\Templates::TYPES as $t)<a class="btn small" href="{{ route('data.template', $t) }}">{{ \App\Services\Import\Templates::title($t) }}</a>@endforeach</div></section>
@if($batches->isNotEmpty())<section><h2 style="margin-bottom:10px">{{ __('Earlier imports') }}</h2><div class="scroll"><table data-table="search"><tbody>@foreach($batches as $b)<tr><td class="nw">@day($b->created_at)</td><td><a href="{{ route('data.review', $b) }}">{{ $b->file_name }}</a></td><td>{{ $b->creator?->name }}</td><td><span class="tag {{ $b->status }}">{{ __('import.'.$b->status) }}</span></td></tr>@endforeach</tbody></table></div></section>@endif
@endcan
@can('data.backup')<section><div class="head" style="margin-bottom:10px"><h2 style="margin-right:auto">{{ __('Backups') }}</h2><form method="post" action="{{ route('backup.make') }}">@csrf<button class="btn small">{{ __('Make a backup now') }}</button></form></div>
<p class="lead">{{ __('A backup is made by itself every day the system is used. Copy one to a USB drive every week.') }}</p>
<div class="scroll">@if(! $backups)<p class="empty">{{ __('No backup yet.') }}</p>@else<table data-table="search"><tbody>@foreach($backups as $b)<tr><td><a href="{{ route('backup.download', basename($b)) }}">{{ basename($b) }}</a></td><td class="n">{{ \App\Support\Fmt::qty(max(1, round(filesize($b) / 1024))) }} KB</td></tr>@endforeach</tbody></table>@endif</div></section>@endcan
</div></x-layout>
