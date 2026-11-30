@php
    $layout = app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest';
    $layout = $layout === 'career' ? 'career' : $layout;
@endphp

<x-dynamic-component :component="'layouts.'.$layout" :title="__('ntf::ntf.ui.title')">
    <div class="mx-auto max-w-3xl space-y-4">
        @if (session('feedback'))
            <x-ui.alert variant="success">{{ session('feedback.message') }}</x-ui.alert>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav aria-label="{{ __('ntf::ntf.ui.filter') }}" class="flex gap-1">
                @foreach (['all' => 'ntf::ntf.ui.all', 'unread' => 'ntf::ntf.ui.only_unread'] as $key => $label)
                    <a href="{{ route('inbox.index', $key === 'all' ? [] : ['filter' => $key]) }}" @if ($filter === $key) aria-current="page" @endif
                       @class(['inline-flex min-h-11 items-center rounded-pill px-4 text-sm font-semibold', 'bg-royal text-white' => $filter === $key, 'bg-light text-royal hover:bg-line' => $filter !== $key])>{{ __($label) }}</a>
                @endforeach
            </nav>
            <form method="POST" action="{{ route('inbox.read-all') }}">@csrf
                <x-ui.button type="submit" variant="secondary" size="sm" icon="check">{{ __('ntf::ntf.ui.mark_all') }}</x-ui.button>
            </form>
        </div>

        @if (\Illuminate\Support\Facades\Route::has('approvals.index'))
            <a href="{{ route('approvals.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-control bg-light px-4 text-sm font-semibold text-royal hover:bg-line">
                <x-ui.icon name="clipboard-document-check" class="size-4" />{{ __('ntf::ntf.ui.approvals_link') }}
            </a>
        @endif

        @forelse ($messages as $message)
            @php $view = $message->render(); @endphp
            <x-ui.card :padded="false">
                <div class="flex items-start gap-3 p-4">
                    <span class="grid size-11 shrink-0 place-items-center rounded-control {{ $message->read_at ? 'bg-light text-muted' : 'bg-royal text-white' }}"><x-ui.icon :name="$view['icon']" class="size-6" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-base font-bold">{{ $view['title'] }}</h2>
                            @unless ($message->read_at)<x-ui.status-chip status="new" :label="__('ntf::ntf.ui.unread')" />@endunless
                        </div>
                        <p class="mt-0.5 text-sm text-muted">{{ $view['body'] }}</p>
                        <p class="mt-1 text-xs text-muted tabular-nums">{{ $message->created_at?->diffForHumans() }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @if ($message->link_route)
                                <x-ui.button :href="route('inbox.open', $message->public_id)" size="sm" icon="arrow-right">{{ __('ntf::ntf.ui.open') }}</x-ui.button>
                            @endif
                            @unless ($message->read_at)
                                <form method="POST" action="{{ route('inbox.read', $message->public_id) }}">@csrf
                                    <x-ui.button type="submit" variant="secondary" size="sm">{{ __('ntf::ntf.ui.mark_read') }}</x-ui.button>
                                </form>
                            @endunless
                        </div>
                    </div>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card>
                <x-ui.empty-state icon="inbox" :title="$filter === 'unread' ? __('ntf::ntf.ui.empty_unread_title') : __('ntf::ntf.ui.empty_title')"
                                  :description="$filter === 'unread' ? __('ntf::ntf.ui.empty_unread_body') : __('ntf::ntf.ui.empty_body')" />
            </x-ui.card>
        @endforelse

        @if ($messages->hasPages())
            <div class="flex items-center justify-between text-sm">
                <x-ui.button :href="$messages->previousPageUrl()" :disabled="$messages->onFirstPage()" variant="secondary" size="sm" icon="chevron-left">{{ __('common.ui.previous') }}</x-ui.button>
                <span class="tabular-nums text-muted">{{ __('common.ui.page_of', ['page' => $messages->currentPage(), 'last' => $messages->lastPage()]) }}</span>
                <x-ui.button :href="$messages->nextPageUrl()" :disabled="! $messages->hasMorePages()" variant="secondary" size="sm">{{ __('common.ui.next') }}</x-ui.button>
            </div>
        @endif
    </div>
</x-dynamic-component>
