@php use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('ctr::ctr.ui.generate')" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('ctr::ctr.ui.title'), 'href' => route('ctr.index')]]">
    @include('ctr::feedback')
    @if ($templates->isEmpty())<x-ui.card><x-ui.empty-state icon="document-text" :title="__('ctr::ctr.ui.no_template')" :description="__('ctr::ctr.ui.no_template_body')" /></x-ui.card>
    @else
        <form method="POST" action="{{ route('ctr.generate.store') }}" class="space-y-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
            <x-ui.card><div class="grid gap-3 sm:grid-cols-2">
                <x-ui.select name="template_id" :label="__('ctr::ctr.ui.template')" :required="true">@foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->code }} · {{ $t->name }}</option>@endforeach</x-ui.select>
                <x-ui.input name="salary" :label="__('ctr::ctr.ui.salary')" :value="old('salary')" inputmode="decimal" :hint="__('ctr::ctr.ui.salary_hint')" />
                <x-ui.input name="start_date" type="date" :label="__('ctr::ctr.ui.start')" :value="old('start_date')" :required="true" />
                <x-ui.input name="end_date" type="date" :label="__('ctr::ctr.ui.end')" :value="old('end_date')" /></div></x-ui.card>
            <x-ui.card :title="__('ctr::ctr.ui.employees')"><ul class="grid gap-x-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($employees as $e)<li><label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm"><input type="checkbox" name="employee_ids[]" value="{{ $e->id }}" class="ui-check size-5 shrink-0 appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal"><span class="break-words">{{ $e->full_name }} <span class="text-muted">{{ $e->employee_number }}</span></span></label></li>@endforeach
            </ul></x-ui.card>
            <x-ui.button type="submit" icon="check">{{ __('ctr::ctr.ui.generate') }}</x-ui.button>
        </form>
    @endif
</x-layouts.management>
