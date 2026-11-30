@php use App\Support\Locale\DateText; use App\Support\Time\BusinessDate; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$session->course->name" :description="DateText::date($session->starts_on).' – '.DateText::date($session->ends_on)" :breadcrumbs="[['label' => __('trn::trn.ui.title'), 'href' => route('trn.index')], ['label' => $session->course->code]]">
    @include('trn::feedback')
    <div class="space-y-4">
        @if ($canManage)
            <x-ui.card><form method="POST" action="{{ route('trn.assign', $session) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><div class="min-w-48 flex-1"><x-ui.input name="employee_numbers" :label="__('trn::trn.ui.numbers')" :value="old('employee_numbers')" :required="true" /></div><x-ui.button type="submit" icon="user-plus">{{ __('trn::trn.ui.assign') }}</x-ui.button></form></x-ui.card>
        @endif
        <x-ui.card :title="__('trn::trn.ui.participants')">
            @forelse ($participants as $p)
                <div class="border-b border-field/20 py-3 text-sm last:border-0"><p class="flex flex-wrap items-center justify-between gap-2"><span class="min-w-0 break-words font-semibold">{{ $p->employee->full_name }} <span class="text-muted">· {{ $p->employee->employee_number }}</span></span>@include('trn::status', ['status' => $p->status])</p>
                    @if ($p->completed_on)<p class="text-muted tabular-nums">{{ DateText::date($p->completed_on) }}@if ($p->score) · {{ __('trn::trn.ui.score') }}: {{ $p->score }}@endif</p>@endif
                    @if ($canManage && in_array($p->status, ['assigned', 'in_progress'], true))
                        <form method="POST" action="{{ route('trn.result', [$session, $p]) }}" enctype="multipart/form-data" class="mt-2 grid gap-3 sm:grid-cols-5">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.select name="status" :id="'status-'.$p->id" :label="__('trn::trn.ui.result')">@foreach (['in_progress', 'completed', 'failed'] as $s)<option value="{{ $s }}">{{ __('trn::trn.status.'.$s) }}</option>@endforeach</x-ui.select>
                            <x-ui.input name="score" :id="'score-'.$p->id" :label="__('trn::trn.ui.score')" maxlength="20" /><x-ui.input name="completed_on" :id="'done-'.$p->id" type="date" :label="__('trn::trn.ui.completed_on')" :max="BusinessDate::today()" /><x-ui.input name="evidence" :id="'file-'.$p->id" type="file" :label="__('trn::trn.ui.evidence')" accept=".pdf,.jpg,.jpeg,.png" />
                            <div class="self-end"><x-ui.button type="submit" variant="secondary">{{ __('trn::trn.ui.save') }}</x-ui.button></div></form>
                    @endif
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('trn::trn.ui.no_participants') }}</p>
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.management>
