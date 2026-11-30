@props([
    'title',
    'description' => null,
    'breadcrumbs' => [], // [['label' => '...', 'href' => '...'], ..., ['label' => 'halaman ini']]
])

<header {{ $attributes->class('mb-5 flex flex-wrap items-end justify-between gap-x-4 gap-y-3') }}>
    <div class="min-w-0">
        @if ($breadcrumbs)
            <nav aria-label="{{ __('common.nav.breadcrumb') }}" class="mb-1.5">
                <ol class="flex flex-wrap items-center gap-1 text-sm text-muted">
                    @foreach ($breadcrumbs as $crumb)
                        <li class="flex items-center gap-1">
                            @if (! $loop->first)
                                <x-ui.icon name="chevron-right" class="size-3.5" />
                            @endif
                            @if (! $loop->last && ! empty($crumb['href']))
                                <a href="{{ $crumb['href'] }}" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded font-medium text-royal underline-offset-2 hover:underline sm:min-h-0 sm:min-w-0">{{ $crumb['label'] }}</a>
                            @else
                                <span @if ($loop->last) aria-current="page" class="font-medium text-navy" @endif>{{ $crumb['label'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <h1 class="font-display text-2xl font-extrabold leading-tight sm:text-3xl">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1 max-w-prose text-sm text-muted">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</header>
