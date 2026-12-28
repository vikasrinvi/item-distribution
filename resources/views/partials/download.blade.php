@can('data.export')
@php($q = request()->except('format', 'page'))
<a class="btn small" href="{{ request()->url().'?'.http_build_query($q + ['format' => 'xlsx']) }}">{{ __('Excel') }}</a>
<a class="btn small" href="{{ request()->url().'?'.http_build_query($q + ['format' => 'pdf']) }}" target="_blank">{{ __('PDF') }}</a>
@endcan
