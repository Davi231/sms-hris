@php use App\Support\Concurrency\RecordVersion; use Illuminate\Support\Str; @endphp
<x-layouts.employee :title="__('ovt::ovt.ui.fix_and_resend')">
    @include('ovt::partials_feedback')
    @if ($overtime->decision_note)<x-ui.alert variant="info" class="mb-3">{{ __('ovt::ovt.ui.decision_note') }}: {{ $overtime->decision_note }}</x-ui.alert>@endif
    <x-ui.card :title="$overtime->number()">
        <form method="POST" action="{{ route('ovt.mine.update', $overtime) }}" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($overtime->withoutRelations()) }}">
            @include('ovt::form_fields')
            <x-ui.button type="submit" icon="paper-airplane" class="w-full justify-center">{{ __('ovt::ovt.ui.send') }}</x-ui.button>
            <x-ui.button :href="route('ovt.mine')" variant="secondary" icon="arrow-left" class="w-full justify-center">{{ __('ovt::ovt.ui.back') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layouts.employee>
