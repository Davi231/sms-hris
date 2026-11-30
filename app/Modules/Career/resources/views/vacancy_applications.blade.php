@php use App\Support\Locale\DateText; @endphp
{{-- Management, halaman lowongan: lamaran yang masuk. $applications dari composer. Penyaringan dan tahap menyusul (ATS). --}}
<x-ui.card :title="__('car::car.ui.incoming', ['count' => $applications->count()])">
    @if ($applications->isEmpty())
        <p class="text-sm text-muted">{{ __('car::car.ui.incoming_empty') }}</p>
    @else
        <ul>
            @foreach ($applications as $a)
                <li class="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-sm last:border-0">
                    <span class="min-w-0"><span class="block font-semibold break-words">{{ $a['name'] }}</span><span class="text-muted tabular-nums">{{ $a['reference'] }} · {{ $a['city'] }} · {{ DateText::date($a['submitted_at']) }}</span></span>
                    @include('car::status', ['status' => $a['status']])
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
