@php
    use Illuminate\Support\Str;
    $layout = app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest';
    $tone = ['quarantine' => 'pending', 'available' => 'approved', 'rejected' => 'rejected', 'superseded' => 'new', 'archived' => 'new'];
@endphp
<x-dynamic-component :component="'layouts.'.$layout" :title="__('doc::doc.ui.title')">
    <div class="mx-auto max-w-3xl space-y-4">
        @if ($layout === 'management')<x-nav.administration />@endif
        <div>
            <h1 class="font-display text-xl font-bold">{{ __('doc::doc.ui.title') }}</h1>
            <p class="text-sm text-muted">{{ __('doc::doc.ui.description') }}</p>
        </div>
        @include('doc::partials_feedback')

        @if ($canCreate)
            <x-ui.card :title="__('doc::doc.ui.upload')">
                <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                    <x-ui.select name="category" :label="__('doc::doc.ui.category')" :required="true">
                        @foreach ($categories as $c)<option value="{{ $c }}" @selected(old('category') === $c)>{{ __('doc::doc.categories.'.$c) }}</option>@endforeach
                    </x-ui.select>
                    <x-ui.input name="title" :label="__('doc::doc.ui.doc_title')" :value="old('title')" :hint="__('doc::doc.ui.title_hint')" />
                    <label class="block text-sm font-medium">{{ __('doc::doc.ui.file') }} <span class="text-danger" aria-hidden="true">*</span>
                        <input type="file" name="file" required class="mt-1 block min-h-11 w-full rounded-control border border-field bg-white p-2 text-sm file:mr-3 file:min-h-8 file:rounded-control file:border-0 file:bg-light file:px-3 file:font-semibold file:text-royal">
                    </label>
                    <p class="text-sm text-muted">{{ __('doc::doc.ui.file_hint', ['max' => (int) app(\App\Modules\Config\Parameters::class)->get('doc.max_size_kb') / 1024]) }}</p>
                    <details class="rounded-control bg-surface p-3 text-sm">
                        <summary class="min-h-11 cursor-pointer py-2 font-medium">{{ __('doc::doc.ui.advanced') }}</summary>
                        <div class="mt-2 grid gap-3 sm:grid-cols-2">
                            <x-ui.input name="owner_email" type="email" :label="__('doc::doc.ui.owner_email')" :value="old('owner_email')" :hint="__('doc::doc.ui.owner_hint')" />
                            <x-ui.input name="unit_id" type="number" :label="__('doc::doc.ui.unit_id')" :value="old('unit_id')" />
                            <x-ui.input name="region_id" type="number" :label="__('doc::doc.ui.region_id')" :value="old('region_id')" />
                            <x-ui.input name="project_id" type="number" :label="__('doc::doc.ui.project_id')" :value="old('project_id')" />
                            <x-ui.input name="site_id" type="number" :label="__('doc::doc.ui.site_id')" :value="old('site_id')" />
                        </div>
                    </details>
                    <x-ui.button type="submit" icon="arrow-up-tray">{{ __('doc::doc.ui.upload_button') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endif

        <form method="GET" action="{{ route('documents.index') }}" role="search" aria-label="{{ __('common.ui.search') }}" class="flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
            <div class="min-w-40 flex-1"><x-ui.input name="search" :label="__('common.ui.search')" :value="$search" icon="magnifying-glass" type="search" :placeholder="__('doc::doc.ui.search_placeholder')" /></div>
            <div class="w-40">
                <x-ui.select name="category" :label="__('doc::doc.ui.category')" :placeholder="__('common.ui.all')">
                    @foreach ($categories as $c)<option value="{{ $c }}" @selected($category === $c)>{{ __('doc::doc.categories.'.$c) }}</option>@endforeach
                </x-ui.select>
            </div>
            <div class="w-36">
                <x-ui.select name="state" :label="__('doc::doc.ui.state')">
                    <option value="active" @selected($state === 'active')>{{ __('doc::doc.state.active') }}</option>
                    <option value="archived" @selected($state === 'archived')>{{ __('doc::doc.state.archived') }}</option>
                </x-ui.select>
            </div>
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
                <input type="checkbox" name="retention_due" value="1" @checked($expired) class="ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">
                {{ __('doc::doc.ui.retention_due') }}
            </label>
            <div class="flex items-center gap-2">
                <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
                @if ($search !== '' || $category !== '' || $state !== 'active' || $expired)<x-ui.button :href="route('documents.index')" variant="secondary" icon="x-mark">{{ __('common.ui.reset_filters') }}</x-ui.button>@endif
            </div>
        </form>

        @forelse ($rows as $d)
            @php $v = $d->current ?? $d->versions()->first(); @endphp
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-base font-bold break-words">{{ $d->title }}</h2>
                            @if ($v)<x-ui.status-chip :status="$tone[$v->status]" :label="__('doc::doc.status.'.$v->status)" />@endif
                        </div>
                        <p class="mt-0.5 text-muted">{{ __('doc::doc.categories.'.$d->category) }}@if ($v) · {{ __('doc::doc.ui.version_n', ['n' => $v->version]) }} · <span class="tabular-nums">{{ Number::fileSize($v->size) }}</span>@endif</p>
                        @if ($d->retention_until)<p class="text-xs text-muted tabular-nums">{{ __('doc::doc.ui.retention_until') }} {{ \App\Support\Locale\DateText::date($d->retention_until) }}</p>@endif
                    </div>
                    <x-ui.button :href="route('documents.show', $d)" variant="secondary" size="sm" icon="arrow-right" class="shrink-0">{{ __('doc::doc.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card>
                @if ($search !== '' || $category !== '' || $state !== 'active' || $expired)
                    <x-ui.empty-state icon="document" :title="__('common.ui.empty_no_results_title')" :description="__('common.ui.empty_no_results_body')" />
                @else
                    <x-ui.empty-state icon="document" :title="__('doc::doc.ui.empty_title')" :description="__('doc::doc.ui.empty_body')" />
                @endif
            </x-ui.card>
        @endforelse

        @if ($rows->hasPages())
            <div class="flex items-center justify-between text-sm">
                <x-ui.button :href="$rows->previousPageUrl()" :disabled="$rows->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $rows->currentPage(), 'last' => $rows->lastPage()]) }}</span>
                <x-ui.button :href="$rows->nextPageUrl()" :disabled="! $rows->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
            </div>
        @endif
    </div>
</x-dynamic-component>
