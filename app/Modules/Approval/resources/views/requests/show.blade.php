@php
    use Illuminate\Support\Str;
    $layout = app(\App\Modules\Auth\Support\PortalResolver::class)->portalFor(auth()->user()) ?? 'guest';
    $types = app(\App\Modules\Approval\ApprovalTypes::class);
    $snapshot = $approval->workflow_snapshot;
    $positions = $approval->positions();
    $approved = $approval->decisions->where('decision', 'approve');
    $version = $approval->lock_version;
    $stepState = function (int $position, int $slot) use ($approval, $approved) {
        return $approved->first(fn ($d) => $d->position === $position && $d->slot === $slot);
    };
@endphp

<x-dynamic-component :component="'layouts.'.$layout" :title="$approval->subject_label ?: $types->label($approval->transaction_type)">
    <div class="mx-auto max-w-3xl space-y-4">
        <a href="{{ route('approvals.index') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-royal"><x-ui.icon name="chevron-left" class="size-4" />{{ __('apr::apr.ui.title') }}</a>

        @include('apr::partials.feedback')

        <x-ui.card :title="__('apr::apr.ui.detail')">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-muted">{{ __('apr::apr.ui.type') }}</dt><dd class="font-semibold">{{ $types->label($approval->transaction_type) }}</dd></div>
                <div><dt class="text-muted">{{ __('apr::apr.ui.status') }}</dt><dd>@include('apr::partials.status', ['status' => $approval->status])</dd></div>
                <div><dt class="text-muted">{{ __('apr::apr.ui.requester') }}</dt><dd class="font-semibold">{{ $approval->requester?->name }}</dd></div>
                <div><dt class="text-muted">{{ __('apr::apr.ui.submitted') }}</dt><dd class="tabular-nums">{{ \App\Support\Locale\DateText::dateTime($approval->submitted_at) }}</dd></div>
                <div><dt class="text-muted">{{ __('apr::apr.ui.workflow') }}</dt><dd>{{ $snapshot['workflow']['name'] ?? '' }} · {{ __('apr::apr.ui.version_short', ['v' => $snapshot['workflow']['version'] ?? 1]) }}</dd></div>
                <div><dt class="text-muted">{{ __('apr::apr.ui.version') }}</dt><dd class="tabular-nums">{{ $approval->subject_version }}</dd></div>
            </dl>
            <p class="mt-3 text-xs text-muted tabular-nums">ID: {{ $approval->public_id }}</p>
        </x-ui.card>

        @if ($task)
            <x-ui.card :title="__('apr::apr.ui.decide')">
                <p class="mb-1 text-sm">{{ __('apr::apr.ui.position', ['n' => $approval->current_position]) }}: <strong>{{ $task['step']['name'] }}</strong>
                    @if ($task['via'] === 'delegated') · {{ __('apr::apr.ui.via_delegated') }}@elseif ($task['via'] === 'fallback') · {{ __('apr::apr.ui.fallback_note') }}@endif</p>
                <p class="mb-3 text-sm text-muted">{{ __('apr::apr.ui.reason_hint') }}</p>
                <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    @foreach ([
                        ['approve', 'primary', false, 'check'],
                        ['reject', 'danger', true, 'x-mark'],
                        ['return', 'secondary', true, 'arrow-uturn-left'],
                    ] as [$decision, $variant, $needsReason, $icon])
                        <x-ui.modal-confirm :id="'apr-'.$decision" :name="$approval->subject_label ?: $types->label($approval->transaction_type)"
                                            :title="__('apr::apr.ui.'.$decision.'_title')" :impact="__('apr::apr.ui.'.$decision.'_impact')" :confirm-label="__('apr::apr.ui.'.$decision)"
                                            :action="route('approvals.decide', $approval->public_id)" :variant="$decision === 'reject' ? 'danger' : 'primary'" :reason="$needsReason"
                                            :fields="['decision' => $decision, 'key' => (string) Str::uuid(), 'version' => $version]">
                            <x-slot:trigger>
                                <x-ui.button type="button" :variant="$variant" :icon="$icon">{{ __('apr::apr.ui.'.$decision) }}</x-ui.button>
                            </x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endforeach
                </div>
            </x-ui.card>
        @endif

        <x-ui.card :title="__('apr::apr.ui.snapshot')">
            <ol class="space-y-3">
                @foreach ($positions as $position)
                    <li class="rounded-control bg-surface p-3">
                        <p class="text-sm font-semibold">{{ __('apr::apr.ui.position', ['n' => $position]) }}
                            @if ($approval->isOpen() && $position === $approval->current_position)<x-ui.status-chip status="pending" :label="__('apr::apr.status.in_review')" class="ml-1" />@endif</p>
                        <ul class="mt-1 space-y-1 text-sm">
                            @foreach ($approval->stepsAt($position) as $step)
                                @php $d = $stepState($position, $step['slot']); @endphp
                                <li class="flex flex-wrap items-center gap-2"><span>{{ $step['name'] }}</span>
                                    @if ($d)<x-ui.status-chip status="approved" :label="__('apr::apr.decision.approve').' · '.($actors[$d->actor_id] ?? '')" />@endif</li>
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ol>
        </x-ui.card>

        <x-ui.card :title="__('apr::apr.ui.decisions')">
            @forelse ($approval->decisions as $d)
                <div class="border-b border-line py-3 first:pt-0 last:border-0 last:pb-0">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <x-ui.status-chip :status="['approve' => 'approved', 'reject' => 'rejected', 'return' => 'new', 'cancel' => 'rejected'][$d->decision]" :label="__('apr::apr.decision.'.$d->decision)" />
                        <strong>{{ $actors[$d->actor_id] ?? '' }}</strong>
                        @if ($d->on_behalf_of)<span class="text-muted">{{ __('apr::apr.ui.on_behalf', ['name' => $actors[$d->on_behalf_of] ?? '']) }}</span>@endif
                        @if ($d->via_fallback)<span class="text-muted">{{ __('apr::apr.ui.fallback_note') }}</span>@endif
                    </div>
                    <p class="mt-1 text-xs text-muted tabular-nums">{{ __('apr::apr.ui.position', ['n' => $d->position]) }} · {{ \App\Support\Locale\DateText::dateTime($d->decided_at) }}</p>
                    @if ($d->reason)<p class="mt-1 text-sm break-words">{{ $d->reason }}</p>@endif
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('apr::apr.ui.no_decisions') }}</p>
            @endforelse
        </x-ui.card>

        @if ($canCancel)
            <div>
                <x-ui.modal-confirm id="apr-cancel" :name="$approval->subject_label ?: $types->label($approval->transaction_type)" :title="__('apr::apr.ui.cancel_title')" :impact="__('apr::apr.ui.cancel_impact')"
                                    :confirm-label="__('apr::apr.ui.cancel')" :action="route('approvals.cancel', $approval->public_id)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                    <x-slot:trigger><x-ui.button type="button" variant="secondary" icon="no-symbol">{{ __('apr::apr.ui.cancel') }}</x-ui.button></x-slot:trigger>
                </x-ui.modal-confirm>
            </div>
        @endif
    </div>
</x-dynamic-component>
