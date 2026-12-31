<x-layout :title="__('Users')">
<div class="head"><h1>{{ __('Users') }}</h1><a class="btn main" href="{{ route('users.create') }}">{{ __('Add new') }}</a></div>
<div class="scroll"><table data-table><thead><tr><th>{{ __('Name') }}</th><th>{{ __('Username') }}</th><th>{{ __('Role') }}</th><th>{{ __('Departments') }}</th><th>{{ __('Items') }}</th><th>{{ __('Language') }}</th><th></th></tr></thead><tbody>
@foreach($users as $u)@php($all = $u->allows('data.all'))<tr><td>@if(! $u->role || auth()->user()->mayGive($u->role))<a href="{{ route('users.edit', $u) }}">{{ $u->name }}</a>@else{{ $u->name }}@endif</td><td>{{ $u->username }}</td><td>{{ $u->role?->name }}</td>
<td>{{ $all ? __('Every department') : $u->departments->pluck('name')->join(', ') }}@if(! $all && $u->departments->isEmpty())<span class="low">{{ __('None: this person sees no goods') }}</span>@endif</td><td>{{ $all || ! $u->items_count ? __('All of the department') : __(':n items', ['n' => $u->items_count]) }}</td>
<td>{{ $u->locale === 'hi' ? 'हिन्दी' : 'English' }}</td><td>@unless($u->is_active)<span class="tag">{{ __('Not in use') }}</span>@endunless</td></tr>@endforeach</tbody></table></div>
</x-layout>
