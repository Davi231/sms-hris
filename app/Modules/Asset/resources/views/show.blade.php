@php use App\Support\Locale\DateText; use App\Support\Time\BusinessDate; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="$asset->code" :description="$asset->name" :breadcrumbs="[['label' => __('ast::ast.ui.title'), 'href' => route('ast.index')], ['label' => $asset->code]]">
    @include('ast::feedback')
    <div class="space-y-4">
        <x-ui.card><p class="flex flex-wrap items-center gap-2 text-sm">@include('ast::status', ['status' => $asset->status]) <span class="text-muted break-words">{{ $asset->type }} · {{ __('ast::ast.kind.'.$asset->kind) }} · {{ __('ast::ast.condition.'.$asset->condition) }} · {{ $asset->site?->name ?? __('ast::ast.ui.no_site') }}</span></p>
            @unless ($asset->isUnit())<p class="mt-2 font-display text-xl font-extrabold tabular-nums">{{ __('ast::ast.ui.stock_count', ['count' => $asset->stock]) }}</p>@endunless</x-ui.card>
        @if ($canManage && $asset->status !== 'retired')
            <x-ui.card :title="__('ast::ast.ui.edit')"><form method="POST" action="{{ route('ast.update', $asset) }}" class="grid gap-3 sm:grid-cols-4">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="version" value="{{ $version }}">
                <x-ui.input name="name" :label="__('ast::ast.ui.name')" :value="$asset->name" :required="true" /><x-ui.input name="type" :label="__('ast::ast.ui.type')" :value="$asset->type" :required="true" />
                <x-ui.select name="site_id" :label="__('ast::ast.ui.site')" :placeholder="__('ast::ast.ui.no_site')">@foreach ($sites as $id => $label)<option value="{{ $id }}" @selected($asset->site_id === $id)>{{ $label }}</option>@endforeach</x-ui.select>
                <div class="self-end"><x-ui.button type="submit" variant="secondary" icon="check">{{ __('ast::ast.ui.save') }}</x-ui.button></div></form></x-ui.card>
            @unless ($asset->isUnit())
                <x-ui.card :title="__('ast::ast.ui.stock')"><form method="POST" action="{{ route('ast.stock', $asset) }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.input name="change" type="number" :label="__('ast::ast.ui.change')" :required="true" /><x-ui.input name="reason" :label="__('ast::ast.ui.reason')" :required="true" maxlength="300" />
                    <div class="self-end"><x-ui.button type="submit" variant="secondary">{{ __('ast::ast.ui.save') }}</x-ui.button></div></form></x-ui.card>
            @endunless
            @if (($asset->isUnit() && $asset->status === 'available') || (! $asset->isUnit() && $asset->stock > 0))
                <x-ui.card :title="__('ast::ast.ui.handover')"><form method="POST" action="{{ route('ast.handover', $asset) }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.input name="employee_number" :label="__('ast::ast.ui.employee_number')" :value="old('employee_number')" :hint="__('ast::ast.ui.target_hint')" />
                    <x-ui.select name="site_id" :label="__('ast::ast.ui.or_site')" :placeholder="__('common.ui.choose')">@foreach ($sites as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</x-ui.select>
                    @unless ($asset->isUnit())<x-ui.input name="quantity" type="number" min="1" :label="__('ast::ast.ui.quantity')" :required="true" />@endunless
                    <x-ui.input name="assigned_on" type="date" :label="__('ast::ast.ui.assigned_on')" :value="BusinessDate::today()" :max="BusinessDate::today()" />
                    <x-ui.input name="note" :label="__('ast::ast.ui.note')" maxlength="500" />
                    <div class="self-end"><x-ui.button type="submit" icon="arrow-right">{{ __('ast::ast.ui.handover') }}</x-ui.button></div></form></x-ui.card>
            @endif
        @endif
        @foreach ($steps as $step)
            <x-ui.card><form method="POST" action="{{ route('ast.step', [$asset, $step]) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <div class="min-w-48 flex-1"><x-ui.input name="reason" :label="__('ast::ast.ui.reason')" :required="true" maxlength="500" /></div><x-ui.button type="submit" variant="secondary">{{ __('ast::ast.step.'.$step) }}</x-ui.button></form></x-ui.card>
        @endforeach
        <x-ui.card :title="__('ast::ast.ui.history')">
            @forelse ($handovers as $h)
                <div class="border-b border-field/20 py-3 text-sm last:border-0">
                    <p class="font-semibold break-words">{{ $h->employee?->full_name ?? $h->site?->name }} @if ($h->employee)<span class="text-muted">· {{ $h->employee->employee_number }}</span>@endif</p>
                    <p class="text-muted tabular-nums">{{ DateText::date($h->assigned_on) }} · ×{{ $h->quantity }} · {{ $h->outcome ? __('ast::ast.outcome.'.$h->outcome) : __('ast::ast.ui.held') }}@if ($h->returned_on) · {{ DateText::date($h->returned_on) }}@endif</p>
                    @if ($h->incident_report)<p class="mt-1 whitespace-pre-line break-words">{{ $h->incident_report }}</p>@endif
                    @if ($h->incident_path)<a href="{{ route('ast.incident', [$asset, $h]) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-royal break-all"><x-ui.icon name="paper-clip" class="size-5" />{{ $h->incident_name }}</a>@endif
                    @if ($canManage && $h->outcome === null)
                        <form method="POST" action="{{ route('ast.return', [$asset, $h]) }}" enctype="multipart/form-data" class="mt-2 grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                            <x-ui.select name="outcome" :label="__('ast::ast.ui.outcome')">@foreach (['returned', 'damaged', 'lost'] as $o)<option value="{{ $o }}">{{ __('ast::ast.outcome.'.$o) }}</option>@endforeach</x-ui.select>
                            <x-ui.input name="returned_on" type="date" :label="__('ast::ast.ui.returned_on')" :value="BusinessDate::today()" :max="BusinessDate::today()" />
                            <x-ui.input name="incident_report" :label="__('ast::ast.ui.incident')" maxlength="3000" />
                            <x-ui.input name="incident" type="file" :label="__('ast::ast.ui.incident_file')" accept=".pdf,.jpg,.jpeg,.png" />
                            <div class="self-end"><x-ui.button type="submit" variant="secondary">{{ __('ast::ast.ui.record_return') }}</x-ui.button></div></form>
                    @endif
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('ast::ast.ui.no_history') }}</p>
            @endforelse
        </x-ui.card>
    </div>
</x-layouts.management>
