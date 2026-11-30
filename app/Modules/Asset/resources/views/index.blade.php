@php use App\Modules\Asset\Models\Asset; use Illuminate\Support\Str; @endphp
<x-layouts.management :title="__('ast::ast.ui.title')" :description="__('ast::ast.ui.description')" :breadcrumbs="[['label' => __('common.nav.management.hr_administration')], ['label' => __('ast::ast.ui.title'), 'href' => route('ast.index')]]">
    <x-nav.administration />
    @include('ast::feedback')
    <form method="GET" action="{{ route('ast.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
        <div class="min-w-48 flex-1"><x-ui.input name="search" type="search" icon="magnifying-glass" :label="__('common.ui.search')" :value="$search" /></div>
        <div class="w-44"><x-ui.select name="kind" :label="__('ast::ast.ui.kind')" :placeholder="__('common.ui.all')">@foreach (Asset::KINDS as $k)<option value="{{ $k }}" @selected($kind === $k)>{{ __('ast::ast.kind.'.$k) }}</option>@endforeach</x-ui.select></div>
        <div class="w-44"><x-ui.select name="status" :label="__('ast::ast.ui.status')" :placeholder="__('common.ui.all')">@foreach (Asset::STATUSES as $s)<option value="{{ $s }}" @selected($status === $s)>{{ __('ast::ast.status.'.$s) }}</option>@endforeach</x-ui.select></div>
        <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        <x-ui.button :href="route('ast.index')" variant="secondary">{{ __('common.ui.reset_filters') }}</x-ui.button>
    </form>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><p class="text-sm text-muted">{{ __('ast::ast.ui.result_count', ['count' => $rows->total()]) }}</p><x-ui.button :href="route('ast.recap')" variant="secondary" icon="table-cells">{{ __('ast::ast.ui.recap') }}</x-ui.button></div>
    <div class="space-y-3">
        @forelse ($rows as $a)
            <x-ui.card :padded="false"><div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 text-sm"><div class="flex flex-wrap items-center gap-2"><h2 class="font-display text-base font-bold break-words">{{ $a->name }}</h2>@include('ast::status', ['status' => $a->status])</div>
                    <p class="text-muted break-words">{{ $a->code }} · {{ $a->type }} · {{ __('ast::ast.kind.'.$a->kind) }}@unless ($a->isUnit()) · {{ __('ast::ast.ui.stock_count', ['count' => $a->stock]) }}@endunless</p><p class="text-muted break-words">{{ $a->site?->name ?? __('ast::ast.ui.no_site') }}</p></div>
                <x-ui.button :href="route('ast.show', $a)" variant="secondary" size="sm" icon="arrow-right">{{ __('ast::ast.ui.open') }}</x-ui.button></div></x-ui.card>
        @empty
            <x-ui.card><x-ui.empty-state icon="archive-box" :title="$search !== '' || $status !== '' || $kind !== '' ? __('common.ui.empty_no_results_title') : __('ast::ast.ui.empty_title')" :description="__('ast::ast.ui.empty_body')" /></x-ui.card>
        @endforelse
        {{ $rows->links() }}
        @if ($canManage)
            <x-ui.card :title="__('ast::ast.ui.new')"><form method="POST" action="{{ route('ast.store') }}" class="grid gap-3 sm:grid-cols-3">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}">
                <x-ui.input name="code" :label="__('ast::ast.ui.code')" :value="old('code')" :required="true" maxlength="40" />
                <x-ui.input name="name" :label="__('ast::ast.ui.name')" :value="old('name')" :required="true" maxlength="150" />
                <x-ui.input name="type" :label="__('ast::ast.ui.type')" :value="old('type')" :required="true" maxlength="60" />
                <x-ui.select name="kind" :label="__('ast::ast.ui.kind')">@foreach (Asset::KINDS as $k)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ __('ast::ast.kind.'.$k) }}</option>@endforeach</x-ui.select>
                <x-ui.select name="site_id" :label="__('ast::ast.ui.site')" :placeholder="__('ast::ast.ui.no_site')">@foreach ($sites as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</x-ui.select>
                <div class="self-end"><x-ui.button type="submit" icon="plus">{{ __('ast::ast.ui.save') }}</x-ui.button></div></form></x-ui.card>
        @endif
    </div>
</x-layouts.management>
