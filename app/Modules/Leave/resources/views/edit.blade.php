@php use App\Support\Concurrency\RecordVersion; use Illuminate\Support\Str; @endphp
<x-layouts.employee :title="__('lev::lev.ui.fix_and_resend')">
    @include('lev::partials_feedback')
    @if ($leave->decision_note)<x-ui.alert variant="info" class="mb-3">{{ __('lev::lev.ui.decision_note') }}: {{ $leave->decision_note }}</x-ui.alert>@endif
    <x-ui.card :title="$leave->number()">
        <form method="POST" action="{{ route('lev.mine.update', $leave) }}" enctype="multipart/form-data" class="space-y-3">@csrf
            <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ RecordVersion::of($leave->withoutRelations()) }}">
            @include('lev::form_fields')
            <x-ui.button type="submit" icon="paper-airplane" class="w-full justify-center">{{ __('lev::lev.ui.send') }}</x-ui.button>
            <x-ui.button :href="route('lev.mine')" variant="secondary" icon="arrow-left" class="w-full justify-center">{{ __('lev::lev.ui.back') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-layouts.employee>
