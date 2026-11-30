@props(['title' => null, 'bodyClass' => '', 'viewportFit' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1{{ $viewportFit ? ', viewport-fit='.$viewportFit : '' }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- Judul halaman unik per halaman (PRD J.1). --}}
    <title>{{ $title ? $title.' · ' : '' }}{{ __('common.app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="{{ $bodyClass }}">
    {{ $slot }}
    @livewireScripts
</body>
</html>
