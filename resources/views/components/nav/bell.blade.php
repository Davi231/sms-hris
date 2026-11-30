@props(['tone' => 'light', 'dot' => false]) {{-- dot: titik aksen tanpa angka (portal Employee) --}}

@php
    $live = \Illuminate\Support\Facades\Route::has('inbox.index') && auth()->check();
    $count = $live ? app(\App\Modules\Notification\Inbox::class)->unreadCount(auth()->user()) : 0;
    $classes = 'relative grid min-h-11 min-w-11 place-items-center rounded-full '.($tone === 'dark' ? 'bg-white/10 hover:bg-white/20' : 'text-navy hover:bg-light');
@endphp

{{-- Lonceng notifikasi: tautan ke inbox dengan lencana belum dibaca (angka + teks untuk pembaca layar). --}}
@if ($live)
    <a href="{{ route('inbox.index') }}" class="{{ $classes }}" aria-label="{{ __('common.ui.notifications') }}">
        <x-ui.icon name="bell" class="size-6" />
        @if ($count > 0)
            @if ($dot)
                <span class="absolute right-2.5 top-2.5 size-2.5 rounded-full bg-accent" aria-hidden="true"></span>
            @else
                <span class="absolute -right-0.5 -top-0.5 grid min-w-5 place-items-center rounded-pill bg-accent px-1 text-xs font-bold tabular-nums text-navy" aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span>
            @endif
            <span class="sr-only">{{ __('ntf::ntf.ui.unread_count', ['count' => $count]) }}</span>
        @endif
    </a>
@else
    <button type="button" disabled title="{{ __('common.nav.coming_soon') }}" aria-label="{{ __('common.ui.notifications') }}" class="{{ $classes }} disabled:cursor-not-allowed disabled:opacity-60">
        <x-ui.icon name="bell" class="size-6" />
    </button>
@endif
