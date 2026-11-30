@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('trn::trn.ui.certificates')" :breadcrumbs="[['label' => __('trn::trn.ui.title'), 'href' => route('trn.index')], ['label' => __('trn::trn.ui.certificates')]]">
    @include('trn::feedback')
    @include('trn::tabs')
    <div class="space-y-3">
        @forelse ($rows as $c)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"><div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $c->employee->full_name }}</h2>@include('trn::status', ['status' => $c->validity($days)])</div>
                <p class="text-muted break-words">{{ $c->course->name }} · {{ $c->number }}</p><p class="text-muted tabular-nums">{{ DateText::date($c->issued_on) }} – {{ DateText::date($c->expires_on) ?? __('trn::trn.ui.no_expiry') }}</p></div>
                @if ($canDownload)<x-ui.button :href="route('trn.download', $c)" variant="secondary" size="sm" icon="arrow-down-tray">{{ __('trn::trn.ui.download') }}</x-ui.button>@endif</div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="academic-cap" :title="__('trn::trn.ui.no_certificate_title')" :description="__('trn::trn.ui.no_certificate_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
        @if ($canManage && $courses->isNotEmpty())
            <x-ui.card :title="__('trn::trn.ui.issue')"><form method="POST" action="{{ route('trn.certificates.store') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="employee_number" :label="__('trn::trn.ui.employee_number')" :value="old('employee_number')" :required="true" />
                <x-ui.select name="course_id" :label="__('trn::trn.ui.course')">@foreach ($courses as $course)<option value="{{ $course->id }}">{{ $course->code }} · {{ $course->name }}</option>@endforeach</x-ui.select>
                <x-ui.input name="number" :label="__('trn::trn.ui.certificate_number')" :required="true" maxlength="80" />
                <x-ui.input name="issued_on" type="date" :label="__('trn::trn.ui.issued_on')" :required="true" /><x-ui.input name="expires_on" type="date" :label="__('trn::trn.ui.expires_on')" />
                <x-ui.input name="file" type="file" :label="__('trn::trn.ui.file')" :required="true" accept=".pdf,.jpg,.jpeg,.png" />
                <div><x-ui.button type="submit" icon="check">{{ __('trn::trn.ui.save') }}</x-ui.button></div></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
