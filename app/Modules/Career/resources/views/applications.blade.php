@php use App\Support\Locale\DateText; @endphp
<x-layouts.career :title="__('car::car.ui.applications_title')">
    @include('car::feedback')
    <ul class="space-y-2">
        @forelse ($rows as $a)
            <li><a href="{{ route('car.applications.show', $a) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft">
                <span class="min-w-0"><span class="block font-semibold break-words">{{ $a->vacancy->title }}</span><span class="text-muted tabular-nums">{{ $a->reference }} · {{ DateText::date($a->submitted_at) }}</span></span>
                @include('car::status', ['status' => $a->getAttribute('status')])</a></li>
        @empty
            <li><x-ui.card><x-ui.empty-state icon="clipboard-document-list" :title="__('car::car.ui.applications_empty_title')" :description="__('car::car.ui.applications_empty_body')" />
                <div class="text-center"><x-ui.button :href="route('career.public.jobs')" :arrow="true">{{ __('car::car.ui.all_jobs') }}</x-ui.button></div></x-ui.card></li>
        @endforelse
    </ul>
</x-layouts.career>
