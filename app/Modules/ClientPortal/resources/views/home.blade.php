@php use App\Support\Locale\DateText; use Illuminate\Support\Str; $query = $project ? array_filter(['project' => $project->id] + $filters) : []; @endphp
<x-layouts.client :title="__('cpt::cpt.ui.title')">
    @include('cpt::feedback')
    @if ($project === null)
        <x-ui.card><x-ui.empty-state icon="building-office-2" :title="__('cpt::cpt.ui.no_project_title')" :description="__('cpt::cpt.ui.no_project_body')" /></x-ui.card>
    @else
        <form method="GET" action="{{ route('cpt.home') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-card bg-white p-4 shadow-soft">
            <div class="w-full sm:w-64"><x-ui.select name="project" :label="__('cpt::cpt.ui.project')">@foreach ($projects as $p)<option value="{{ $p->id }}" @selected($p->id === $project->id)>{{ $p->name }}</option>@endforeach</x-ui.select></div>
            <div class="w-full sm:w-48"><x-ui.select name="site" :label="__('cpt::cpt.ui.site')" :placeholder="__('common.ui.all')">@foreach ($sites as $id => $label)<option value="{{ $id }}" @selected($filters['site'] === $id)>{{ $label }}</option>@endforeach</x-ui.select></div>
            <div class="w-40"><x-ui.input name="from" type="date" :label="__('cpt::cpt.ui.from')" :value="$filters['from']" /></div>
            <div class="w-40"><x-ui.input name="to" type="date" :label="__('cpt::cpt.ui.to')" :value="$filters['to']" /></div>
            <x-ui.button type="submit" variant="secondary" icon="funnel">{{ __('common.ui.apply') }}</x-ui.button>
        </form>
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card :title="__('cpt::cpt.ui.fulfillment')">
                @forelse ($fulfillment as $line)
                    <p class="flex flex-wrap justify-between gap-2 border-b border-field/20 py-2 text-sm last:border-0"><span class="min-w-0 break-words">{{ $line['position'] }} · {{ $line['site'] ?? __('cpt::cpt.ui.all_sites') }}</span><span class="font-semibold tabular-nums">{{ $line['filled'] }} / {{ $line['quota'] ?? __('common.ui.unavailable') }}</span></p>
                @empty
                    <p class="text-sm text-muted">{{ __('common.ui.unavailable') }}</p>
                @endforelse
            </x-ui.card>
            <x-ui.card :title="__('cpt::cpt.ui.attendance')">
                @forelse ($attendance as $line)
                    <p class="flex flex-wrap justify-between gap-2 border-b border-field/20 py-2 text-sm last:border-0"><span class="min-w-0 break-words">{{ $line['site'] }}</span><span class="font-semibold tabular-nums">{{ __('cpt::cpt.ui.present_of', ['present' => $line['present'], 'scheduled' => $line['scheduled']]) }}</span></p>
                @empty
                    <p class="text-sm text-muted">{{ __('common.ui.unavailable') }}</p>
                @endforelse
            </x-ui.card>
        </div>
        <x-ui.card :title="__('cpt::cpt.ui.placements', ['count' => $placements->count()])" class="mt-4">
            <div class="mb-2 flex justify-end"><x-ui.button :href="route('cpt.export', $query)" variant="secondary" size="sm" icon="arrow-down-tray">{{ __('cpt::cpt.ui.export') }}</x-ui.button></div>
            @forelse ($placements as $line)
                <p class="flex flex-wrap justify-between gap-2 border-b border-field/20 py-2 text-sm last:border-0"><span class="min-w-0 break-words font-semibold">{{ $line['employee'] }}</span><span class="text-muted break-words">{{ $line['position'] }} · {{ $line['site'] }}</span></p>
            @empty
                <p class="text-sm text-muted">{{ __('common.ui.empty_no_results_title') }}</p>
            @endforelse
        </x-ui.card>
        <x-ui.card :title="__('cpt::cpt.ui.reports')" class="mt-4">
            @forelse ($reports as $line)
                <p class="flex flex-wrap justify-between gap-2 border-b border-field/20 py-2 text-sm last:border-0"><span class="min-w-0 break-words">{{ $line['title'] }} · {{ $line['site'] }}</span><span class="text-muted tabular-nums">{{ DateText::date($line['date']) }} · {{ $line['employee'] }}</span></p>
            @empty
                <p class="text-sm text-muted">{{ __('cpt::cpt.ui.no_reports') }}</p>
            @endforelse
        </x-ui.card>
        @if ($canFeedback)
            <x-ui.card :title="__('cpt::cpt.ui.feedback')" class="mt-4">
                <form method="POST" action="{{ route('cpt.feedback') }}" class="grid gap-3 sm:grid-cols-2">@csrf<input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="project_id" value="{{ $project->id }}">
                    <x-ui.select name="site_id" :id="'feedback-site'" :label="__('cpt::cpt.ui.site')" :placeholder="__('cpt::cpt.ui.all_sites')">@foreach ($sites as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</x-ui.select>
                    <x-ui.select name="rating" :label="__('cpt::cpt.ui.rating')" :placeholder="__('cpt::cpt.ui.no_rating')">@foreach ([5, 4, 3, 2, 1] as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach</x-ui.select>
                    <div class="sm:col-span-2"><x-ui.input name="message" :label="__('cpt::cpt.ui.message')" :value="old('message')" :required="true" maxlength="2000" /></div>
                    <div><x-ui.button type="submit" icon="paper-airplane">{{ __('cpt::cpt.ui.send') }}</x-ui.button></div></form>
                @foreach ($feedback as $item)
                    <div class="mt-3 border-t border-field/20 pt-3 text-sm"><p>@include('cpt::status', ['status' => $item->status]) <span class="text-muted tabular-nums">{{ DateText::date($item->created_at) }}</span></p><p class="break-words">{{ $item->message }}</p>@if ($item->response)<p class="mt-1 break-words text-muted">{{ __('cpt::cpt.ui.response') }}: {{ $item->response }}</p>@endif</div>
                @endforeach
            </x-ui.card>
        @endif
    @endif
</x-layouts.client>
