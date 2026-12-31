<x-layout :title="__('Roles and permissions')">
<div class="head"><h1>{{ __('Roles and permissions') }}</h1><a class="btn main" href="{{ route('roles.create') }}">{{ __('New role') }}</a></div>
<p class="lead">{{ __('A role decides what a person may do. The departments and items on the user decide which goods they may do it with.') }}</p>
<div class="scroll"><table data-table><thead><tr><th>{{ __('Role') }}</th><th>{{ __('Home screen') }}</th><th class="n">{{ __('Users') }}</th><th class="n">{{ __('Permissions') }}</th><th></th></tr></thead><tbody>
@foreach($roles as $r)<tr><td><a href="{{ route('roles.edit', $r) }}">{{ $r->name }}</a></td><td>{{ $r->home === 'worker' ? __('Four large buttons, PIN') : __('Full menu, password') }}</td><td class="n">{{ $r->users_count }}</td><td class="n">{{ count($r->permissions()) }} / {{ count(\App\Support\Permissions::all()) }}</td><td><a href="{{ route('roles.create', ['copy' => $r->id]) }}">{{ __('Copy to a new role') }}</a></td></tr>@endforeach</tbody></table></div>
</x-layout>
