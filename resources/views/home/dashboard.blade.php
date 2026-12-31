<x-layout :title="__('Home')">
<div class="head"><h1>{{ __('Home') }}</h1>@can('reports.view')<a class="btn" href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>@endcan
@can('receipts.create')<a class="btn in" href="{{ route('receipts.create') }}">{{ __('Goods received') }}</a>@endcan @can('issues.create')<a class="btn main" href="{{ route('issues.create') }}">{{ __('Goods sent') }}</a>@endcan</div>
@if($unset->isNotEmpty())<p class="msg warn">{{ __('Choose departments for: :names. They cannot see or enter any goods until then.', ['names' => $unset->pluck('name')->join(', ')]) }} <a href="{{ route('users.index') }}">{{ __('Users') }}</a></p>@endif
@can('data.import')
@if($fresh)<p class="msg warn">{{ __('The register is empty.') }} <a href="{{ route('data.index') }}">{{ __('Import the old workbook') }}</a></p>@endif
@endcan @can('data.backup')
@if($backupWarning)<p class="msg warn">{{ __(...$backupWarning) }}</p>@endif
@endcan
<div class="split">
<div class="stack">
  @if(auth()->user()->itemIds() === [])<p class="msg warn">{{ __('No department is set for you yet, so no goods are shown. Ask the admin.') }}</p>@endif
  @if($value !== null)<section class="value">{{ __('Donation value in :year', ['year' => $fy->name]) }}<strong>{{ __('Rs.') }} @money(round($value))</strong></section>@endif
  @foreach($charts as $chart)@include('partials.chart')@endforeach
  @php($approval = \App\Models\Setting::approval())
  @can('issues.approve')@if($approval || $corrections || $dispatch || $waiting->isNotEmpty())<section>
    <h2 style="margin-bottom:10px">{{ $approval ? __('Waiting for approval') : __('Still to do') }}</h2>
    @if($corrections)<p style="margin-bottom:10px"><a href="{{ route('corrections.index') }}">{{ __(':n stock counts are waiting', ['n' => $corrections]) }}</a></p>@endif
    @if($dispatch)<p style="margin-bottom:10px"><a href="{{ route('dispatch.index') }}">{{ __(':n gate passes are waiting for dispatch', ['n' => $dispatch]) }}</a></p>@endif
    @forelse($waiting as $d)
    <div class="entry"><div class="row"><span><b>{{ $d->destination->name }}</b> @day($d->issued_on)</span><a class="btn small main" href="{{ route('issues.show', $d) }}">{{ $approval ? __('Check') : __('Finish') }}</a></div>
      <p>@include('partials.lines', ['doc' => $d])</p><span class="hint">{{ __('Entered by') }} {{ $d->creator?->name }}</span></div>
    @empty @if($approval)<p class="sheet empty">{{ __('Nothing is waiting.') }}</p>@endif @endforelse
  </section>@endif @endcan
  @if(auth()->user()->can('receipts.view') && auth()->user()->can('issues.view'))<section>
    <h2 style="margin-bottom:10px">{{ __('Latest entries') }}</h2>
    <div class="scroll"><table><tbody>@forelse($recent as ['in' => $in, 'doc' => $d])<tr><td class="nw">@day($in ? $d->received_on : $d->issued_on)</td><td class="dir {{ $in ? 'in' : 'out' }} nw">{{ $in ? __('Received') : __('Sent') }}</td>
      <td><a href="{{ route($in ? 'receipts.show' : 'issues.show', $d) }}">@include('partials.lines', ['doc' => $d])</a></td></tr>@empty<tr><td class="empty">{{ __('No entries yet.') }}</td></tr>@endforelse</tbody></table></div>
  </section>@endif
</div>
@can('stock.view')<section>
  <h2 style="margin-bottom:10px">{{ __('Current stock') }}</h2>
  <div class="scroll"><table data-table="search"><tbody>@foreach($items as $i)<tr><td>@can('reports.view')<a href="{{ route('stock.show', $i) }}">{{ $i->name }}</a>@else{{ $i->name }}@endcan</td>
    <td class="n {{ $i->minimum_stock && ($balances[$i->id] ?? 0) < $i->minimum_stock ? 'low' : '' }}">@qty($balances[$i->id] ?? 0)</td></tr>@endforeach</tbody></table></div>
</section>@endcan
</div>
</x-layout>
