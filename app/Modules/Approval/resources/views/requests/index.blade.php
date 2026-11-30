@php
    $layout = app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest';
    $tabs = ['tasks' => 'apr::apr.ui.tasks', 'mine' => 'apr::apr.ui.mine'] + ($canHistory ? ['history' => 'apr::apr.ui.history'] : []);
@endphp

<x-dynamic-component :component="'layouts.'.$layout" :title="__('apr::apr.ui.title')">
    <div class="mx-auto max-w-3xl space-y-4">
        @include('apr::partials.feedback')

        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav aria-label="{{ __('apr::apr.ui.title') }}" class="flex flex-wrap gap-1">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('approvals.index', $key === 'tasks' ? [] : ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                       @class(['inline-flex min-h-11 items-center rounded-pill px-4 text-sm font-semibold', 'bg-royal text-white' => $tab === $key, 'bg-light text-royal hover:bg-line' => $tab !== $key])>{{ __($label) }}
                        @if ($key === 'tasks' && $tab === 'tasks' && $rows->count())<span class="ml-2 rounded-pill bg-white px-2 text-xs text-royal tabular-nums">{{ $rows->count() }}</span>@endif</a>
                @endforeach
            </nav>
            @access('APR.delegate')
                <x-ui.button :href="route('approvals.delegations')" variant="secondary" size="sm" icon="users">{{ __('apr::apr.ui.delegations') }}</x-ui.button>
            @endaccess
        </div>

        @forelse ($rows as $row)
            @php $r = $row['request']; @endphp
            <x-ui.card :padded="false">
                <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-display text-base font-bold break-words">{{ $r->subject_label ?: app(\App\Modules\Approval\ApprovalTypes::class)->label($r->transaction_type) }}</h2>
                            @include('apr::partials.status', ['status' => $r->status])
                        </div>
                        <p class="mt-0.5 text-sm text-muted">{{ app(\App\Modules\Approval\ApprovalTypes::class)->label($r->transaction_type) }} · {{ $r->requester?->name }}</p>
                        <p class="mt-1 text-xs text-muted tabular-nums">{{ $r->submitted_at?->diffForHumans() }}
                            @if ($row['step']) · {{ __('apr::apr.ui.step') }}: {{ $row['step']['name'] }} · {{ __('apr::apr.ui.via_'.$row['via']) }}@endif</p>
                    </div>
                    <x-ui.button :href="route('approvals.show', $r->public_id)" size="sm" icon="arrow-right" class="shrink-0">{{ __('apr::apr.ui.open') }}</x-ui.button>
                </div>
            </x-ui.card>
        @empty
            <x-ui.card>
                <x-ui.empty-state icon="clipboard-document-check" :title="__('apr::apr.ui.empty_'.$tab.'_title')" :description="__('apr::apr.ui.empty_'.$tab.'_body')" />
            </x-ui.card>
        @endforelse
    </div>
</x-dynamic-component>
