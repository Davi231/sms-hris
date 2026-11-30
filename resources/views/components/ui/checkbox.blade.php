@props(['wrapperClass' => null, 'label', 'name', 'id' => null, 'value' => '1', 'hint' => null, 'error' => null, 'required' => false, 'disabled' => false])

@php
    $id ??= $name;
    $error ??= (isset($errors) && $errors->has($name)) ? $errors->first($name) : null;
    $describedBy = trim(($hint ? "{$id}-hint " : '').($error ? "{$id}-error" : ''));
@endphp

<x-ui.field :label="$label" :id="$id" :hint="$hint" :error="$error" :required="$required" :inline="true" :class="$wrapperClass">
    <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}"
           @disabled($disabled) @required($required)
           @if ($error) aria-invalid="true" @endif
           @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
           {{ $attributes->class([
               'ui-check size-5 shrink-0 cursor-pointer appearance-none rounded-md border bg-white transition',
               'border-field hover:border-royal checked:border-royal checked:bg-royal' => ! $error,
               'border-danger bg-danger-bg checked:bg-danger' => $error,
               'disabled:cursor-not-allowed disabled:bg-light disabled:opacity-60',
           ]) }}>
</x-ui.field>
