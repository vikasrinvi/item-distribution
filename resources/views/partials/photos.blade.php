{{-- A box for photos inside a form. $label is optional. app.js adds the preview and makes big photos smaller. --}}
<div class="photobox" data-photos data-remove="{{ __('Remove photo') }}" data-most="{{ \App\Models\Photo::MOST }}">
  <span class="label" id="ph-{{ $k = \Illuminate\Support\Str::random(5) }}">{{ $label ?? __('Photos') }} <span class="hint">{{ __('if you have any') }}</span></span>
  <label class="dropzone"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3.500" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 14h9l4-6h12l4 6h9v26H5zM24 34a8 8 0 1 0 0-16 8 8 0 0 0 0 16z"/></svg><span><b>{{ __('Take or choose photos') }}</b><span class="hint">{{ __('Or drop them here. JPG, PNG or PDF.') }}</span></span>
  <input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" aria-labelledby="ph-{{ $k }}"></label>
  <div class="shots" data-shots></div>
</div>
