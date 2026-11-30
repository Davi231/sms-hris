@php
    use App\Support\Concurrency\RecordVersion;
    use App\Support\Locale\DateText;
    use Illuminate\Support\Str;
@endphp
<x-layouts.management :title="__('att::att.ui.policies')" :description="__('att::att.ui.policies_description')" :breadcrumbs="[['label' => __('common.nav.management.time')], ['label' => __('att::att.ui.policies')]]">
    <x-nav.time /><x-nav.attendance />
    @include('att::partials_feedback')
    <div class="grid gap-4 xl:grid-cols-3">
        <div class="space-y-3 xl:col-span-2">
            @forelse ($sites as $site)
                @php $own = $versions->get($site->id, collect()); $today = $site->today(); $current = $own->filter(fn ($p) => $p->effective_from->toDateString() <= $today)->sortBy([['effective_from', 'desc'], ['version', 'desc']])->first(); @endphp
                <x-ui.card :title="$site->name">
                    <p class="text-sm font-semibold">{{ __($current?->selfie_required ? 'att::att.ui.selfie_on' : 'att::att.ui.selfie_off') }}</p>
                    @foreach ($own->sortByDesc('version') as $p)
                        <p class="text-xs text-muted break-words">{{ __('att::att.ui.version_line', ['version' => $p->version, 'date' => DateText::date($p->effective_from)]) }} · {{ __($p->selfie_required ? 'att::att.ui.selfie_on' : 'att::att.ui.selfie_off') }} · {{ $p->reason }}</p>
                    @endforeach
                    @if ($editable[$site->id])
                        <details class="mt-2">
                            <summary class="inline-flex min-h-11 cursor-pointer items-center text-sm font-semibold text-royal">{{ __('att::att.ui.change') }}</summary>
                            <form method="POST" action="{{ route('att.policies.store') }}" class="mt-2 grid gap-3 sm:grid-cols-2">@csrf
                                <input type="hidden" name="key" value="{{ Str::uuid() }}"><input type="hidden" name="site_id" value="{{ $site->id }}"><input type="hidden" name="version" value="{{ RecordVersion::of($own) }}">
                                <x-ui.select name="selfie_required" id="selfie-{{ $site->id }}" :label="__('att::att.ui.selfie')"><option value="1" @selected($current?->selfie_required)>{{ __('att::att.ui.selfie_on') }}</option><option value="0" @selected(! $current?->selfie_required)>{{ __('att::att.ui.selfie_off') }}</option></x-ui.select>
                                <x-ui.input name="effective_from" id="effective-{{ $site->id }}" type="date" :label="__('att::att.ui.effective_from')" :value="$today" :min="$today" :required="true" />
                                <div class="sm:col-span-2"><x-ui.input name="reason" id="reason-{{ $site->id }}" :label="__('common.ui.reason')" :required="true" /></div>
                                <div><x-ui.button type="submit" size="sm" icon="check">{{ __('att::att.ui.save') }}</x-ui.button></div>
                            </form>
                        </details>
                    @endif
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty-state icon="map-pin" :title="__('att::att.ui.sites_empty')" :description="__('att::att.ui.policies_description')" /></x-ui.card>
            @endforelse
        </div>
        <x-ui.card :title="__('att::att.ui.general')" class="xl:self-start">
            <dl class="space-y-2 text-sm">
                @foreach ($general as $key => $value)
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('att::att.parameter.'.str_replace('att.', '', $key)) }}</dt><dd class="font-semibold tabular-nums">{{ is_bool($value) ? __($value ? 'att::att.ui.yes' : 'att::att.ui.no') : ($key === 'att.outside_radius' ? __('att::att.ui.outside.'.$value) : $value) }}</dd></div>
                @endforeach
            </dl>
            <p class="mt-3 text-xs text-muted">{{ __('att::att.ui.general_note') }}</p>
        </x-ui.card>
    </div>
</x-layouts.management>
