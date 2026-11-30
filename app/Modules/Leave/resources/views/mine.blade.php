@php use App\Support\Locale\DateText; use Illuminate\Support\Str; @endphp
{{-- UI-LEV-01 portal Employee. --}}
<x-layouts.employee :title="__('lev::lev.ui.mine_title')">
    <x-nav.requests />
    @include('lev::partials_feedback')
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('lev::lev.ui.unlinked_title')" :description="__('lev::lev.ui.unlinked_body')" /></x-ui.card>
    @else
        <ul class="space-y-2">
            @forelse ($balances as $b)
                <li class="rounded-card bg-white p-4 shadow-soft">
                    <p class="font-display font-bold break-words">{{ $b['balance']->type->name }}</p>
                    <p class="text-sm font-semibold">{{ __('lev::lev.ui.available', ['days' => $b['available']]) }}</p>
                    <p class="text-sm text-muted">{{ __('lev::lev.ui.balance_line', collect($b)->except('balance')->all()) }}</p>
                    <p class="text-xs text-muted tabular-nums">{{ DateText::date($b['balance']->period_start) }} – {{ DateText::date($b['balance']->period_end) }}</p>
                </li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="sun" :title="__('lev::lev.ui.no_balance_title')" :description="__('lev::lev.ui.no_balance_body')" /></x-ui.card></li>
            @endforelse
        </ul>

        <x-ui.card :title="__('lev::lev.ui.new_request')" class="mt-4">
            @if ($types->isEmpty())
                <p class="text-sm text-muted">{{ __('lev::lev.ui.types_none') }}</p>
            @else
                <form method="POST" action="{{ route('lev.mine.store') }}" enctype="multipart/form-data" class="space-y-3">@csrf
                    <input type="hidden" name="key" value="{{ Str::uuid() }}">
                    @include('lev::form_fields', ['leave' => null])
                    <x-ui.button type="submit" icon="paper-airplane" class="w-full justify-center">{{ __('lev::lev.ui.send') }}</x-ui.button>
                </form>
            @endif
        </x-ui.card>

        <h2 class="mb-2 mt-5 font-display text-lg font-bold">{{ __('lev::lev.ui.my_requests') }}</h2>
        <ul class="space-y-2">
            @forelse ($requests as $r)
                <li class="rounded-card bg-white p-4 text-sm shadow-soft">
                    <div class="flex flex-wrap items-center justify-between gap-2"><span class="font-semibold break-words">{{ $r->type->name }}</span>@include('lev::status', ['status' => $r->getAttribute('status')])</div>
                    <p class="mt-1 tabular-nums">{{ DateText::date($r->start_date) }} – {{ DateText::date($r->end_date) }} · {{ __('lev::lev.ui.day_count', ['count' => $r->days]) }}</p>
                    <p class="mt-1 text-muted break-words">{{ $r->number() }} · {{ $r->reason }}</p>
                    @if ($r->decision_note)<p class="mt-1 break-words"><span class="text-muted">{{ __('lev::lev.ui.decision_note') }}:</span> {{ $r->decision_note }}</p>@endif
                    @if ($r->status() === 'returned')<x-ui.button :href="route('lev.mine.edit', $r)" variant="secondary" size="sm" icon="pencil-square" class="mt-2">{{ __('lev::lev.ui.fix_and_resend') }}</x-ui.button>@endif
                    @if ($r->status() === 'in_review' && $withdrawable->has($r->id))
                        <x-ui.modal-confirm id="withdraw-{{ $r->id }}" class="mt-2" :name="$r->number()" :title="__('lev::lev.ui.withdraw_title')" :impact="__('lev::lev.ui.withdraw_impact')" :confirm-label="__('lev::lev.ui.withdraw')" :action="route('lev.mine.cancel', $r)" variant="danger" :fields="['key' => (string) Str::uuid()]">
                            <x-slot:trigger><x-ui.button type="button" variant="secondary" size="sm" icon="x-circle">{{ __('lev::lev.ui.withdraw') }}</x-ui.button></x-slot:trigger>
                        </x-ui.modal-confirm>
                    @endif
                </li>
            @empty
                <li><x-ui.card><x-ui.empty-state icon="paper-airplane" :title="__('lev::lev.ui.requests_empty')" :description="__('lev::lev.ui.requests_empty_body')" /></x-ui.card></li>
            @endforelse
        </ul>
    @endif
</x-layouts.employee>
