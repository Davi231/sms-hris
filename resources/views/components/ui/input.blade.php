@props([
    'label',
    'name',
    'id' => null,
    'type' => 'text',
    'hint' => null,
    'error' => null,
    'required' => false,
    'loading' => false,
    'icon' => null,
    'disabled' => false,
])

@php
    $id ??= $name;
    $error ??= (isset($errors) && $errors->has($name)) ? $errors->first($name) : null;
    $describedBy = trim(($hint ? "{$id}-hint " : '').($error ? "{$id}-error" : ''));
    $isPassword = $type === 'password';
@endphp

<x-ui.field :label="$label" :id="$id" :hint="$hint" :error="$error" :required="$required"
            x-data="{ show: false }">
    <div class="relative">
        @if ($icon)
            <x-ui.icon :name="$icon" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
        @endif

        <input id="{{ $id }}" name="{{ $name }}"
               @if ($isPassword) x-bind:type="show ? 'text' : 'password'" type="password" @else type="{{ $type }}" @endif
               @disabled($disabled)
               @required($required)
               @if ($error) aria-invalid="true" @endif
               @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
               @if ($loading) aria-busy="true" @endif
               {{ $attributes->class([
                   'min-h-11 w-full rounded-control border bg-white py-2 text-base text-navy shadow-soft transition placeholder:text-muted sm:text-sm',
                   'pl-10' => $icon, 'pl-3.5' => ! $icon,
                   'pr-12' => $isPassword || $loading, 'pr-3.5' => ! ($isPassword || $loading),
                   'border-field hover:border-royal' => ! $error,
                   'border-danger bg-danger-bg' => $error,
                   'disabled:cursor-not-allowed disabled:bg-light disabled:text-muted disabled:shadow-none',
               ]) }}>

        @if ($isPassword)
            <button type="button" x-on:click="show = !show" x-bind:aria-pressed="show.toString()"
                    x-bind:aria-label="show ? '{{ __('common.ui.hide_password') }}' : '{{ __('common.ui.show_password') }}'"
                    class="absolute right-1 top-1/2 grid min-h-11 min-w-11 -translate-y-1/2 place-items-center rounded-control text-muted hover:text-navy">
                <x-ui.icon name="eye" x-show="! show" />
                <x-ui.icon name="eye-slash" x-cloak x-show="show" />
            </button>
        @elseif ($loading)
            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-muted">
                <x-ui.spinner />
                <span class="sr-only">{{ __('common.ui.loading') }}</span>
            </span>
        @endif
    </div>
</x-ui.field>
