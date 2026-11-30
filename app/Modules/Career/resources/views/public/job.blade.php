@php use App\Support\Locale\DateText; @endphp
<x-layouts.career :title="$job['title']">
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-ui.card :title="__('car::car.ui.description')"><p class="whitespace-pre-line text-sm break-words">{{ $job['description'] }}</p></x-ui.card>
            <x-ui.card :title="__('car::car.ui.requirements')"><p class="whitespace-pre-line text-sm break-words">{{ $job['requirements'] }}</p></x-ui.card>
        </div>
        <x-ui.card class="lg:self-start">
            <dl class="space-y-2 text-sm">
                <div><dt class="text-muted">{{ __('car::car.ui.position') }}</dt><dd class="font-semibold break-words">{{ $job['position'] }}</dd></div>
                <div><dt class="text-muted">{{ __('car::car.ui.service') }}</dt><dd>{{ __('pro::pro.groups.'.$job['service']) }}</dd></div>
                <div><dt class="text-muted">{{ __('car::car.ui.location') }}</dt><dd class="break-words">{{ $job['location'] }}</dd></div>
                <div><dt class="text-muted">{{ __('car::car.ui.openings') }}</dt><dd class="tabular-nums">{{ $job['quantity'] }}</dd></div>
                <div><dt class="text-muted">{{ __('car::car.ui.closes_label') }}</dt><dd class="tabular-nums">{{ DateText::date($job['closes_on']) }}</dd></div>
            </dl>
            <x-ui.button :href="route('car.apply', $job['id'])" variant="accent" :arrow="true" class="mt-4 w-full justify-center">{{ __('car::car.ui.apply') }}</x-ui.button>
            @guest<p class="mt-2 text-center text-sm text-muted">{{ __('car::car.ui.need_account') }} <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center font-semibold text-royal">{{ __('car::car.ui.register') }}</a></p>@endguest
            <x-ui.button :href="route('career.public.jobs')" variant="secondary" icon="chevron-left" class="mt-2 w-full justify-center">{{ __('car::car.ui.all_jobs') }}</x-ui.button>
        </x-ui.card>
    </div>
</x-layouts.career>
