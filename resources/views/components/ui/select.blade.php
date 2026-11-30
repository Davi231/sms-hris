@props([
    'label',
    'name',
    'id' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'loading' => false,
    'disabled' => false,
    'placeholder' => null, // teks opsi kosong; null = tanpa opsi kosong
])

@php
    $id ??= $name;
    $error ??= (isset($errors) && $errors->has($name)) ? $errors->first($name) : null;
    $describedBy = trim(($hint ? "{$id}-hint " : '').($error ? "{$id}-error" : ''));
@endphp

<x-ui.field :label="$label" :id="$id" :hint="$hint" :error="$error" :required="$required">
    <div class="relative">
        <select id="{{ $id }}" name="{{ $name }}"
                @disabled($disabled) @required($required)
                @if ($error) aria-invalid="true" @endif
                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
                @if ($loading) aria-busy="true" @endif
                {{ $attributes->class([
                    'min-h-11 w-full appearance-none rounded-control border bg-white py-2 pl-3.5 pr-10 text-base text-navy shadow-soft transition sm:text-sm',
                    'border-field hover:border-royal' => ! $error,
                    'border-danger bg-danger-bg' => $error,
                    'disabled:cursor-not-allowed disabled:bg-light disabled:text-muted disabled:shadow-none',
                ]) }}>
            @if ($placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif
            {{ $slot }}
        </select>
        <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-muted">
            @if ($loading)
                <x-ui.spinner />
            @else
                <x-ui.icon name="chevron-down" class="size-4" />
            @endif
        </span>
    </div>
</x-ui.field>
