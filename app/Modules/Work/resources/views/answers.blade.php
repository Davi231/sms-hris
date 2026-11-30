@php use App\Modules\Work\AnswerText; @endphp
{{-- Isian satu revisi, hanya baca. $fields, $version (dengan photos), $links. --}}
<dl class="divide-y divide-line">
    @foreach ($fields as $field)
        @php $photos = $version->photos->where('field_key', $field->key); @endphp
        <div class="py-3 text-sm">
            <dt class="text-muted break-words">{{ $field->label }}</dt>
            <dd class="mt-0.5 font-semibold break-words">{{ AnswerText::of($field, $version->answers[$field->key] ?? null, $photos->count()) }}</dd>
            @if ($photos->isNotEmpty())
                <dd class="mt-2 grid grid-cols-3 gap-2">
                    @foreach ($photos as $photo)
                        <a href="{{ $links[$photo->id] }}" target="_blank" rel="noopener noreferrer" class="block">
                            <img src="{{ $links[$photo->id] }}" alt="{{ __('wrk::wrk.ui.photo_alt', ['field' => $field->label, 'number' => $loop->iteration]) }}" class="aspect-square w-full rounded-control object-cover" loading="lazy">
                        </a>
                    @endforeach
                </dd>
            @endif
        </div>
    @endforeach
</dl>
