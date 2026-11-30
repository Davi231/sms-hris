{{-- Satu topik: ringkasan, langkah berurutan, hal yang perlu diketahui, dan tombol menuju menunya. --}}
<x-dynamic-component :component="'layouts.'.$portal" :title="$topic['text']['title']" :breadcrumbs="[['label' => __('guide::guide.ui.title'), 'href' => route($prefix.'index')], ['label' => $topic['text']['title']]]">
    <div class="max-w-3xl space-y-4">
        <a href="{{ route($prefix.'index') }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-royal"><x-ui.icon name="arrow-left" class="size-4" />{{ __('guide::guide.ui.back') }}</a>

        <x-ui.card>
            <p class="break-words">{{ $topic['text']['summary'] }}</p>

            <h2 class="mb-3 mt-5 font-display text-base font-bold">{{ __('guide::guide.ui.steps') }}</h2>
            <ol class="space-y-3">
                @foreach ($topic['text']['steps'] as $number => $step)
                    <li class="flex gap-3 text-sm"><span class="grid size-7 shrink-0 place-items-center rounded-full bg-light font-semibold text-royal tabular-nums" aria-hidden="true">{{ $number + 1 }}</span><span class="min-w-0 break-words pt-1">{{ $step }}</span></li>
                @endforeach
            </ol>

            @if (! empty($topic['text']['notes']))
                <h2 class="mb-2 mt-5 font-display text-base font-bold">{{ __('guide::guide.ui.notes') }}</h2>
                <ul class="list-disc space-y-2 pl-5 text-sm">
                    @foreach ($topic['text']['notes'] as $note)<li class="break-words">{{ $note }}</li>@endforeach
                </ul>
            @endif

            @if ($topic['href'])
                <div class="mt-5"><x-ui.button :href="$topic['href']" icon="arrow-right">{{ __('guide::guide.ui.open_menu') }}</x-ui.button></div>
            @endif
        </x-ui.card>

        <nav aria-label="{{ __('guide::guide.ui.other_topics') }}" class="flex flex-wrap justify-between gap-3">
            @if ($previous)<x-ui.button :href="route($prefix.'show', ['topic' => $previous['key']])" variant="secondary" size="sm" icon="arrow-left">{{ $previous['title'] }}</x-ui.button>@else<span></span>@endif
            @if ($next)<x-ui.button :href="route($prefix.'show', ['topic' => $next['key']])" variant="secondary" size="sm" icon="arrow-right">{{ $next['title'] }}</x-ui.button>@endif
        </nav>
    </div>
</x-dynamic-component>
