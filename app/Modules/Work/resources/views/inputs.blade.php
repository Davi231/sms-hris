{{-- Isian laporan menurut versi template. $fields, $answers, $photos (koleksi), $links. --}}
@foreach ($fields as $field)
    @php
        $key = $field->key;
        $name = "answers[{$key}]";
        $value = old("answers.{$key}", $answers[$key] ?? null);
        $error = $errors->first("answers.{$key}") ?: null;
        $required = $field->required;
    @endphp
    <div class="rounded-card bg-white p-4 shadow-soft">
        @switch($field->type->value)
            @case('choice')
            @case('checklist')
                @php $many = $field->type->value === 'checklist'; @endphp
                <fieldset>
                    <legend class="mb-1 text-sm font-medium break-words">{{ $field->label }}@if ($required) <span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> {{ __('common.ui.required') }}</span>@endif</legend>
                    @foreach ($field->options ?? [] as $option)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                            <input type="{{ $many ? 'checkbox' : 'radio' }}" name="{{ $many ? $name.'[]' : $name }}" value="{{ $option['key'] }}"
                                   @checked($many ? in_array($option['key'], (array) $value, true) : $value === $option['key'])
                                   class="{{ $many ? 'ui-check rounded-md' : 'ui-radio rounded-full' }} size-5 shrink-0 appearance-none border border-field bg-white checked:border-royal checked:bg-royal">
                            <span class="break-words">{{ $option['label'] }}</span>
                        </label>
                    @endforeach
                    @if ($error)<p class="mt-1 text-sm font-medium text-danger">{{ $error }}</p>@endif
                </fieldset>
                @break
            @case('photo')
                @php $mine = $photos->where('field_key', $key); @endphp
                <p class="text-sm font-medium break-words">{{ $field->label }}@if ($required) <span class="text-danger" aria-hidden="true">*</span><span class="sr-only"> {{ __('common.ui.required') }}</span>@endif</p>
                <p class="text-xs text-muted">{{ __('wrk::wrk.ui.photo_rule', ['count' => $mine->count(), 'min' => $field->min_photos, 'max' => $field->max_photos]) }}</p>
                @if ($mine->isNotEmpty())
                    <ul class="mt-2 grid grid-cols-3 gap-2">
                        @foreach ($mine as $photo)
                            <li>
                                <img src="{{ $links[$photo->id] }}" alt="{{ __('wrk::wrk.ui.photo_alt', ['field' => $field->label, 'number' => $loop->iteration]) }}" class="aspect-square w-full rounded-control object-cover" loading="lazy">
                                <label class="flex min-h-11 items-center gap-2 text-xs"><input type="checkbox" name="remove[]" value="{{ $photo->id }}" class="ui-check size-5 appearance-none rounded-md border border-field bg-white checked:border-royal checked:bg-royal">{{ __('wrk::wrk.ui.remove_photo') }}</label>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <input type="file" name="photos[{{ $key }}][]" accept="image/*" multiple aria-label="{{ __('wrk::wrk.ui.add_photo', ['field' => $field->label]) }}"
                       class="mt-2 min-h-11 w-full rounded-control border border-field bg-white px-3 py-2 text-sm">
                @if ($error)<p class="mt-1 text-sm font-medium text-danger">{{ $error }}</p>@endif
                @break
            @case('text')
                <x-ui.field :label="$field->label" :id="'f-'.$key" :required="$required" :error="$error">
                    <textarea id="f-{{ $key }}" name="{{ $name }}" rows="2" maxlength="{{ $field->max_length ?? 2000 }}" class="w-full rounded-control border border-field bg-white px-3.5 py-2.5 text-base shadow-soft">{{ $value }}</textarea>
                </x-ui.field>
                @break
            @default
                {{-- Tanda wajib tanpa atribut `required`, agar draf yang belum lengkap tetap dapat disimpan. --}}
                <x-ui.field :label="$field->label" :id="'f-'.$key" :required="$required" :error="$error">
                    <input id="f-{{ $key }}" name="{{ $name }}" value="{{ $value }}" @if ($field->type->value === 'number') type="text" inputmode="decimal" @else type="date" @endif
                           @if ($error) aria-invalid="true" @endif class="min-h-11 w-full rounded-control border border-field bg-white px-3.5 py-2 text-base shadow-soft">
                </x-ui.field>
        @endswitch
        @if ($field->help)<p class="mt-1 text-xs text-muted break-words">{{ $field->help }}</p>@endif
    </div>
@endforeach
