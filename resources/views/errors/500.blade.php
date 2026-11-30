{{-- Galat server. Sengaja berdiri sendiri (tanpa layout, akun, atau database) agar tetap tampil saat bagian itu yang bermasalah.
     ID referensi = correlation ID request yang juga masuk log dan audit; rincian galat tidak pernah ditampilkan. --}}
@php $reference = app(\App\Support\Audit\CorrelationId::class)->get(); @endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('common.errors.500.title') }}</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen bg-surface text-navy">
        <main class="mx-auto flex min-h-screen max-w-md flex-col items-center justify-center gap-4 px-4 text-center">
            <h1 class="font-display text-2xl font-bold">{{ __('common.errors.500.title') }}</h1>
            <p class="text-muted">{{ __('common.errors.500.body') }}</p>
            <p class="break-all font-mono text-xs tabular-nums">{{ __('common.ui.reference_id', ['id' => $reference]) }}</p>
            <a href="{{ url('/') }}" class="inline-flex min-h-11 items-center rounded-control bg-light px-5 text-sm font-semibold text-royal">{{ __('common.errors.home') }}</a>
        </main>
    </body>
</html>
