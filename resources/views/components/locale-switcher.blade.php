@props(['portal', 'tone' => 'light']) {{-- tone: light | dark (di atas navy) --}}

{{-- Pengalih bahasa ID/EN. Aktif per layout lewat config('hris.locale_switcher'). --}}
@if (config("hris.locale_switcher.{$portal}", false))
    <form method="POST" action="{{ route('locale.update') }}" aria-label="{{ __('common.locale.switch') }}"
          {{ $attributes->class(['flex items-center gap-1 rounded-pill p-0.5', 'bg-light' => $tone === 'light', 'bg-white/10 on-dark' => $tone === 'dark']) }}>
        @csrf
        @foreach (config('hris.locales') as $code)
            @php $current = app()->getLocale() === $code; @endphp
            <button type="submit" name="locale" value="{{ $code }}"
                    @class([
                        'min-h-11 min-w-11 rounded-pill px-2.5 text-sm font-bold uppercase transition',
                        'bg-royal text-white' => $current && $tone === 'light',
                        'text-royal hover:bg-white' => ! $current && $tone === 'light',
                        'bg-white text-navy' => $current && $tone === 'dark',
                        'text-white hover:bg-white/10' => ! $current && $tone === 'dark',
                    ])
                    @if ($current) aria-current="true" @endif
                    lang="{{ $code }}" aria-label="{{ __('common.locale.'.$code) }}">{{ $code }}</button>
        @endforeach
    </form>
@endif
