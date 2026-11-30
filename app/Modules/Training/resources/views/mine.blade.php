@php use App\Support\Locale\DateText; @endphp
<x-layouts.employee :title="__('trn::trn.ui.mine_title')">
    @if ($employee === null)
        <x-ui.card><x-ui.empty-state icon="user" :title="__('common.home.unlinked_title')" :description="__('common.home.unlinked_body')" /></x-ui.card>
    @else
        <h2 class="mb-2 font-display text-lg font-bold">{{ __('trn::trn.ui.certificates') }}</h2>
        <ul class="mb-5 space-y-2">
            @forelse ($certificates as $c)
                <li><a href="{{ route('trn.mine.download', $c) }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft"><span class="min-w-0"><span class="block font-semibold break-words">{{ $c->course->name }}</span><span class="text-muted tabular-nums break-words">{{ $c->number }} · {{ DateText::date($c->expires_on) ?? __('trn::trn.ui.no_expiry') }}</span></span>@include('trn::status', ['status' => $c->validity($days)])</a></li>
            @empty
                <li class="rounded-card bg-white p-4 text-sm text-muted shadow-soft">{{ __('trn::trn.ui.no_certificate_title') }}</li>
            @endforelse
        </ul>
        <h2 class="mb-2 font-display text-lg font-bold">{{ __('trn::trn.ui.sessions') }}</h2>
        <ul class="space-y-2">
            @forelse ($participations as $p)
                <li class="flex flex-wrap items-center justify-between gap-2 rounded-card bg-white p-4 text-sm shadow-soft"><span class="min-w-0"><span class="block font-semibold break-words">{{ $p->session->course->name }}</span><span class="text-muted tabular-nums">{{ DateText::date($p->session->starts_on) }} – {{ DateText::date($p->session->ends_on) }}</span></span>@include('trn::status', ['status' => $p->status])</li>
            @empty
                <li class="rounded-card bg-white p-4 text-sm text-muted shadow-soft">{{ __('trn::trn.ui.mine_empty') }}</li>
            @endforelse
        </ul>
    @endif
</x-layouts.employee>
