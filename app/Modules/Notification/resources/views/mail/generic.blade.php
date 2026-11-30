<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: sans-serif;">
    {{-- Email minimal: judul event + tautan ke inbox. Tidak memuat parameter, nominal, atau dokumen. --}}
    <h1 style="font-size: 18px;">{{ $title }}</h1>
    <p>{{ __('ntf::ntf.mail.body') }}</p>
    <p><a href="{{ $url }}">{{ __('ntf::ntf.mail.action') }}</a></p>
</body>
</html>
