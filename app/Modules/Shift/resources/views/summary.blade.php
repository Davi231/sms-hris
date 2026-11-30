{{-- Isi satu baris jadwal: jam dibaca di zona site; shift lintas tengah malam diberi tanda. --}}
@if ($entry->kind === 'shift')
    <span class="font-semibold">{{ $entry->shift_code }}</span>
    <span class="tabular-nums">{{ \App\Support\Locale\DateText::clock($entry->localStart()) }}–{{ \App\Support\Locale\DateText::clock($entry->localEnd()) }}</span>
    @if ($entry->crossesMidnight())<span class="text-xs font-semibold text-royal">{{ __('shf::shf.ui.next_day') }}</span>@endif
@elseif ($entry->kind === 'off')
    <span class="font-semibold">{{ __('shf::shf.kind.off') }}</span>@if ($entry->note)<span class="text-xs text-muted">{{ $entry->note }}</span>@endif
@else
    <span class="font-semibold">{{ __('shf::shf.kind.none') }}</span>
@endif
