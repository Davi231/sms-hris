@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('ben::ben.ui.title')" :description="__('ben::ben.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.compensation')], ['label' => __('ben::ben.ui.title')]]">
    <x-nav.compensation />
    @include('ben::feedback')
    @can('BEN.reconcile')<div class="mb-3 flex justify-end"><x-ui.button :href="route('ben.reconciliation')" variant="secondary" icon="scale">{{ __('ben::ben.ui.reconciliation') }}</x-ui.button></div>@endcan
    <x-ui.card class="mb-4" :title="__('ben::ben.ui.programs')">
        @forelse ($programs as $p)
            <div class="border-b border-line py-2 text-sm last:border-0"><p class="font-semibold break-words">{{ $p->code }} · {{ $p->name }}</p>
                @foreach ($p->versions as $v)<p class="text-muted tabular-nums break-words">v{{ $v->version }} · {{ DateText::date($v->effective_from) }} · {{ __('ben::ben.basis.'.$v->basis) }} · {{ __('ben::ben.ui.rates', ['ep' => $v->employee_percent, 'ef' => $v->employee_fixed, 'rp' => $v->employer_percent, 'rf' => $v->employer_fixed]) }}</p>@endforeach</div>
        @empty<p class="text-sm text-muted">{{ __('ben::ben.ui.no_program') }}</p>@endforelse
        @if ($canManage)
            <form method="POST" action="{{ route('ben.programs') }}" class="mt-3 grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="code" :label="__('ben::ben.ui.code')" :required="true" /><x-ui.input name="name" :label="__('ben::ben.ui.name')" :required="true" />
                <x-ui.select name="basis" :label="__('ben::ben.ui.basis')">@foreach (['basic', 'gross'] as $b)<option value="{{ $b }}">{{ __('ben::ben.basis.'.$b) }}</option>@endforeach</x-ui.select>
                <x-ui.input name="effective_from" type="date" :label="__('ben::ben.ui.effective')" :required="true" />
                @foreach (['employee_percent', 'employee_fixed', 'employer_percent', 'employer_fixed', 'basis_cap'] as $field)<x-ui.input :name="$field" :label="__('ben::ben.ui.'.$field)" inputmode="decimal" />@endforeach
                <div><x-ui.button type="submit" icon="check">{{ __('ben::ben.ui.save_program') }}</x-ui.button></div></form>
        @endif
    </x-ui.card>
    <x-ui.card :title="__('ben::ben.ui.enrollments')">
        @if ($canMaintain && $programs->isNotEmpty())
            <form method="POST" action="{{ route('ben.enrollments') }}" class="mb-3 grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="employee_number" :label="__('ben::ben.ui.employee_number')" :required="true" />
                <x-ui.select name="program_id" :label="__('ben::ben.ui.program')">@foreach ($programs as $p)<option value="{{ $p->id }}">{{ $p->code }}</option>@endforeach</x-ui.select>
                <x-ui.input name="member_number" :label="__('ben::ben.ui.member_number')" />
                <x-ui.select name="status" :label="__('ben::ben.ui.status')">@foreach (['active', 'inactive'] as $s)<option value="{{ $s }}">{{ __('ben::ben.status.'.$s) }}</option>@endforeach</x-ui.select>
                <x-ui.input name="effective_from" id="enroll-from" type="date" :label="__('ben::ben.ui.effective')" :required="true" />
                <div class="self-end"><x-ui.button type="submit" icon="check">{{ __('ben::ben.ui.save_enrollment') }}</x-ui.button></div></form>
        @endif
        @forelse ($rows as $r)<p class="border-b border-line py-2 text-sm last:border-0 break-words tabular-nums"><strong>{{ $r->employee->full_name }}</strong> · {{ $r->program->code }} · {{ $r->member_number ?? __('ben::ben.ui.no_number') }} · {{ __('ben::ben.status.'.$r->status) }} · {{ DateText::date($r->effective_from) }} – {{ DateText::date($r->effective_to) ?? '…' }}</p>
        @empty<x-ui.empty-state icon="heart" :title="__('ben::ben.ui.empty_title')" :description="__('ben::ben.ui.empty_body')" />@endforelse
        {{ $rows->links() }}
    </x-ui.card>
</x-layouts.management>
