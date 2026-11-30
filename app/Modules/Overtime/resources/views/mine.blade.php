@php use Illuminate\Support\Str; @endphp
{{-- UI-OVT-01 portal Employee. --}}
<x-layouts.employee :title="__('ovt::ovt.ui.mine_title')">
    <x-nav.requests />
    @include('ovt::partials_feedback')
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('ovt::ovt.ui.unlinked_title')" :description="__('ovt::ovt.ui.unlinked_body')" /></x-ui.card>
    @else
        <p class="mb-3 rounded-card bg-light p-3 text-sm">{{ __('ovt::ovt.ui.pay_notice') }}</p>
        <x-ui.card :title="__('ovt::ovt.ui.new_request')">
            <form method="POST" action="{{ route('ovt.mine.store') }}" class="space-y-3">@csrf
                <input type="hidden" name="key" value="{{ Str::uuid() }}">
                @include('ovt::form_fields', ['overtime' => null, 'times' => []])
                <x-ui.button type="submit" icon="paper-airplane" class="w-full justify-center">{{ __('ovt::ovt.ui.send') }}</x-ui.button>
            </form>
        </x-ui.card>

        <h2 class="mb-2 mt-5 font-display text-lg font-bold">{{ __('ovt::ovt.ui.my_requests') }}</h2>
        <ul class="space-y-2">
            @forelse ($requests as $r)
                <li class="rounded-card bg-white p-4 text-sm shadow-soft">
                    <div class="flex flex-wrap items-center justify-between gap-2"><span class="font-semibold">{{ $r->number() }}</span>@include('ovt::status', ['status' => $r->getAttribute('status')])</div>
                    <p class="mt-1">@include('ovt::plan', ['overtime' => $r])</p>
                    <p class="mt-1 text-muted break-words">{{ $r->reason }}</p>
                    @include('ovt::flags', ['overtime' => $r])
                    @if ($r->counted_minutes !== null)<p class="mt-1">{{ __('ovt::ovt.ui.counted_line', ['counted' => $r->counted_minutes, 'excess' => $r->excess_minutes]) }}</p>@endif
                    @if ($r->verified_at)<p class="mt-1 font-semibold">{{ __('ovt::ovt.ui.verified_line', ['count' => $r->verified_minutes]) }}</p>@endif
                    @if ($r->verification_note)<p class="mt-1 break-words"><span class="text-muted">{{ __('ovt::ovt.ui.verification_note') }}:</span> {{ $r->verification_note }}</p>@endif
                    @if ($r->decision_note)<p class="mt-1 break-words"><span class="text-muted">{{ __('ovt::ovt.ui.decision_note') }}:</span> {{ $r->decision_note }}</p>@endif
                    @if ($r->cancel_reason)<p class="mt-1 break-words"><span class="text-muted">{{ __('ovt::ovt.ui.cancel_reason') }}:</span> {{ $r->cancel_reason }}</p>@endif
                    <div class="mt-2 flex flex-wrap gap-2 empty:hidden">
                        @if ($r->status() === 'returned')<x-ui.button :href="route('ovt.mine.edit', $r)" variant="secondary" size="sm" icon="pencil-square">{{ __('ovt::ovt.ui.fix_and_resend') }}</x-ui.button>@endif
                        @if (in_array($r->getAttribute('status'), ['approved', 'realized'], true))<x-ui.button :href="route('ovt.mine.realize.form', $r)" variant="secondary" size="sm" icon="clock">{{ __('ovt::ovt.ui.record_actual') }}</x-ui.button>@endif
                        @if ($r->status() === 'in_review' && $withdrawable->has($r->id))
                            <x-ui.modal-confirm id="withdraw-{{ $r->id }}" :name="$r->number()" :title="__('ovt::ovt.ui.withdraw_title')" :impact="__('ovt::ovt.ui.withdraw_impact')" :confirm-label="__('ovt::ovt.ui.withdraw')" :action="route('ovt.mine.cancel', $r)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                                <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="x-circle">{{ __('ovt::ovt.ui.withdraw') }}</x-ui.button></x-slot:trigger>
                            </x-ui.modal-confirm>
                        @endif
                    </div>
                </li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="clock" :title="__('ovt::ovt.ui.requests_empty')" :description="__('ovt::ovt.ui.requests_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
    @endif
</x-layouts.employee>
