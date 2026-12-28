@if(session('done'))<p class="msg done" role="status">{{ session('done') }}</p>@endif
@if(session('warning'))<p class="msg warn">{{ session('warning') }}</p>@endif
@if(session('error'))<p class="msg error" role="alert">{{ session('error') }}</p>@endif
@if($errors->any())<div class="msg error" role="alert"><ul>@foreach(array_unique($errors->all()) as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
