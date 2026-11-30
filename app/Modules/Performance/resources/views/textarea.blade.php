{{-- Isian teks panjang pada formulir review. $name, $label, $value, $hint (opsional), $rows. --}}
<x-ui.field :label="$label" :id="$name" :hint="$hint ?? null" :error="$errors->first($name) ?: null">
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows ?? 3 }}" maxlength="{{ $max }}" @if ($errors->has($name)) aria-invalid="true" @endif
        class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base text-navy shadow-soft hover:border-royal sm:text-sm">{{ old($name, $value) }}</textarea>
</x-ui.field>
