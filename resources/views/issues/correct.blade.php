<x-layout :title="__('Correct goods sent')">
<div class="head"><h1 class="dir out">{{ __('Correct goods sent') }}@if($issue->gate_pass_no) #{{ $issue->gate_pass_no }}@endif</h1><a class="btn" href="{{ route('issues.show', $issue) }}">{{ __('Back') }}</a></div>
<p class="lead">{{ __('Change what is wrong and save. The stock of this date and of every later day follows by itself. The VR numbers stay, and the change is kept in the log.') }} {{ __('If the gate pass was already printed, print it again.') }}</p>
<form method="post" action="{{ route('issues.correct.save', $issue) }}" class="stack">@csrf @method('put')
<div class="sheet"><div class="fields">
<p><label for="d">{{ __('Date') }}</label><input id="d" type="date" name="issued_on" value="{{ old('issued_on', $issue->issued_on->toDateString()) }}" max="{{ ($issue->dispatched_on ?? now())->toDateString() }}" required></p>
@foreach(['destination_id' => [__('Where'), $places, true], 'requested_by' => [__('Requested by'), $people, false], 'received_by' => [__('Received by'), $people, false]] as $k => [$l, $os, $need])<p><label for="{{ $k }}">{{ $l }}</label><select id="{{ $k }}" name="{{ $k }}" data-search @required($need)><option value="">{{ $need ? __('Choose') : __('Not known') }}</option>@foreach($os as $o)<option value="{{ $o->id }}" data-find="{{ $o->seek() }}" @selected(old($k, $issue->$k) == $o->id)>{{ $o->name }}</option>@endforeach</select></p>@endforeach
<p class="wide"><label for="rem">{{ __('Remark') }}</label><input id="rem" name="remark" value="{{ old('remark', $issue->remark) }}" maxlength="1000"></p></div></div>
@include('partials.correct', ['doc' => $issue, 'remarks' => false])
<div class="savebar"><button class="btn main big">{{ __('Save the correction') }}</button></div></form>
</x-layout>
